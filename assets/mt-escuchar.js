/*!
 * MT Escuchar 1.4.1
 * Lee en voz alta solo el artículo con las voces del dispositivo.
 * SPDX-FileCopyrightText: 2026 Angel I. Matos Rivas <https://mastertutoriales.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
( function () {
	'use strict';

	var caja = document.querySelector( '[data-mt-tts]' );
	if ( ! caja ) {
		return;
	}

	var cfg = window.mtEscuchar || {};
	var textos = cfg.textos || {};
	var $ = function ( s, r ) {
		return ( r || caja ).querySelector( s );
	};
	var boton = $( '.mt-tts__play' );
	var icono = $( '.mt-tts__icon' );
	var etiqueta = $( '.mt-tts__label' );
	var estado = $( '.mt-tts__estado' );
	var progreso = $( '.mt-tts__progreso' );
	var controles = $( '.mt-tts__controles' );
	var detener = $( '.mt-tts__stop' );
	var velocidad = $( '.mt-tts__rate select' );
	var CLAVE = 'mt-tts-velocidad';

	// Partes que NO se leen nunca, aunque estén dentro del artículo.
	var excluir = [
		'.mt-tts', '.mt-anuncio', 'ins.adsbygoogle', '.sharedaddy', '.sd-sharing-enabled',
		'.jp-relatedposts', '.wp-block-jetpack-subscriptions', '.mt-suscripcion-codigos',
		'#rank-math-toc', '.wp-block-rank-math-toc-block', '.wp-block-buttons', '.wp-block-embed',
		'script', 'style', 'noscript', 'iframe', 'form', 'button', 'select', 'svg', 'pre',
		'.screen-reader-text', '[aria-hidden="true"]', '[hidden]', '[data-mt-tts-saltar]', '.mt-tts-saltar'
	];
	if ( cfg.tablas === false ) {
		excluir.push( 'table', '.wp-block-table' );
	}
	if ( cfg.listas === false ) {
		excluir.push( 'ul', 'ol' );
	}
	if ( cfg.faq === false ) {
		excluir.push( '#rank-math-faq', '.rank-math-faq-item', '.wp-block-rank-math-faq-block', '.schema-faq' );
	}
	if ( ! cfg.leyendas ) {
		excluir.push( 'figcaption' );
	}
	if ( cfg.saltar ) {
		cfg.saltar.split( ',' ).forEach( function ( s ) {
			s = s.trim();
			if ( s ) {
				try {
					document.querySelector( s );
					excluir.push( s );
				} catch ( e ) {} // Selector no válido: se ignora.
			}
		} );
	}
	var EXCLUIR = excluir.join( ',' );
	var BLOQUES = 'h2,h3,h4,h5,h6,p,li,tr,dt,dd,blockquote,figcaption';
	var PALABRAS_SEG = 2.6; // Ritmo inicial a 1× (≈ 156 palabras por minuto); luego se mide.
	var parar = ( cfg.parar || [] ).map( function ( p ) {
		return normal( p );
	} ).filter( Boolean );

	var sintesis = window.speechSynthesis;
	var voz = null;
	var trozos = [];
	var acum = [ 0 ];
	var total = 0;
	var indice = 0;
	var modo = 'parado'; // parado | leyendo | pausa
	var actual = null;
	var inicioTrozo = 0;
	var reloj = null;
	var medidas = { palabras: 0, segundos: 0 };
	var flotante = null;
	var visible = true;
	var avisado = { play: false, fin: false };
	var barras = [ { barra: $( '.mt-tts__barra' ), relleno: $( '.mt-tts__relleno' ), pct: $( '.mt-tts__pct' ), tiempo: $( '.mt-tts__tiempo' ) } ];

	function limpio( t ) {
		return String( t || '' ).replace( /\s+/g, ' ' ).trim();
	}

	function normal( t ) {
		return limpio( t ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
	}

	function poner( texto ) {
		estado.textContent = texto;
		estado.hidden = ! texto;
	}

	function ritmo() {
		var base = medidas.segundos > 4 ? medidas.palabras / medidas.segundos : PALABRAS_SEG;
		return base * parseFloat( velocidad.value || '1' );
	}

	function mmss( seg ) {
		seg = Math.max( 0, Math.round( seg ) );
		var m = Math.floor( seg / 60 );
		var s = seg % 60;
		return ( m < 10 ? '0' : '' ) + m + ':' + ( s < 10 ? '0' : '' ) + s;
	}

	function avisar( tipo ) {
		if ( avisado[ tipo ] ) {
			return;
		}
		avisado[ tipo ] = true;
		if ( cfg.ga && typeof window.gtag === 'function' ) {
			window.gtag( 'event', 'mt_escuchar_' + tipo, { post_id: cfg.post } );
		}
		// No se cuentan las escuchas de quien gestiona el sitio.
		if ( cfg.stats && cfg.post && ! document.body.classList.contains( 'admin-bar' ) && window.fetch ) {
			window.fetch( cfg.stats, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( { post: cfg.post, tipo: tipo } ),
				credentials: 'omit',
				keepalive: true
			} ).catch( function () {} );
		}
	}

	/* ---------- Texto que se lee ---------- */

	function oculto( el ) {
		var cs = window.getComputedStyle( el );
		return cs.display === 'none' || cs.visibility === 'hidden';
	}

	function texto( el ) {
		if ( el.tagName === 'TR' ) {
			return limpio( Array.prototype.map.call( el.children, function ( c ) {
				return limpio( c.textContent );
			} ).filter( Boolean ).join( ', ' ) );
		}
		var copia = el.cloneNode( true );
		Array.prototype.forEach.call( copia.querySelectorAll( EXCLUIR + ',ul,ol' ), function ( n ) {
			n.parentNode.removeChild( n );
		} );
		return limpio( copia.textContent );
	}

	function frases( t ) {
		if ( t.length <= 220 ) {
			return [ t ];
		}
		var partes = t.match( /[^.!?…:;]+[.!?…:;]*\s*/g ) || [ t ];
		var out = [];
		var buf = '';
		partes.forEach( function ( p ) {
			if ( ( buf + p ).length > 220 && buf ) {
				out.push( buf.trim() );
				buf = '';
			}
			buf += p;
		} );
		if ( buf.trim() ) {
			out.push( buf.trim() );
		}
		return out;
	}

	function esParada( el, t ) {
		if ( ! parar.length || ! /^H[2-4]$/.test( el.tagName ) ) {
			return false;
		}
		var n = normal( t );
		return parar.some( function ( p ) {
			return n.indexOf( p ) === 0;
		} );
	}

	function preparar() {
		if ( trozos.length ) {
			return;
		}
		var contenido = caja.nextElementSibling;
		if ( ! contenido || ! contenido.classList.contains( 'wp-block-post-content' ) ) {
			contenido = document.querySelector( 'main .wp-block-post-content, main .entry-content' );
		}
		var titulo = document.querySelector( 'main h1.wp-block-post-title, main h1' );
		if ( cfg.titulo !== false && titulo && limpio( titulo.textContent ) ) {
			trozos.push( { el: titulo, t: limpio( titulo.textContent ) } );
		}
		if ( contenido ) {
			var bloques = contenido.querySelectorAll( BLOQUES );
			for ( var i = 0; i < bloques.length; i++ ) {
				var el = bloques[ i ];
				if ( el.closest( EXCLUIR ) || oculto( el ) ) {
					continue;
				}
				if ( el.tagName !== 'LI' && el.tagName !== 'TR' && el.querySelector( BLOQUES ) ) {
					continue; // Se lee el bloque de dentro (p. ej. el <p> de un <blockquote>).
				}
				if ( el.tagName !== 'TR' && el.closest( 'tr' ) ) {
					continue;
				}
				var t = texto( el );
				if ( ! t ) {
					continue;
				}
				if ( esParada( el, t ) ) {
					break;
				}
				frases( t ).forEach( function ( f ) {
					trozos.push( { el: el, t: f } );
				} );
			}
		}
		acum = [ 0 ];
		trozos.forEach( function ( x ) {
			x.n = x.t.split( ' ' ).length;
			acum.push( acum[ acum.length - 1 ] + x.n );
		} );
		total = acum[ acum.length - 1 ];
	}

	/* ---------- Progreso ---------- */

	function posicion() {
		var p = acum[ Math.min( indice, trozos.length ) ] || 0;
		if ( modo === 'leyendo' && inicioTrozo && trozos[ indice ] ) {
			p += Math.min( trozos[ indice ].n, ( ( Date.now() - inicioTrozo ) / 1000 ) * ritmo() );
		}
		return Math.min( p, total );
	}

	function pintar() {
		if ( ! total ) {
			return;
		}
		var p = posicion();
		var r = ritmo();
		var porcentaje = Math.round( ( p / total ) * 100 );
		var t = mmss( p / r ) + ' / ' + mmss( total / r );
		barras.forEach( function ( b ) {
			b.relleno.style.width = porcentaje + '%';
			b.pct.textContent = porcentaje + ' %';
			b.barra.setAttribute( 'aria-valuenow', String( porcentaje ) );
			b.barra.setAttribute( 'aria-valuetext', porcentaje + ' %, ' + t.replace( ' / ', ' de ' ) );
			b.tiempo.textContent = t;
		} );
	}

	function marcar( el ) {
		if ( actual && actual !== el ) {
			actual.classList.remove( 'mt-tts-current' );
		}
		actual = el;
		if ( el && cfg.resaltar !== false ) {
			el.classList.add( 'mt-tts-current' );
			var r = el.getBoundingClientRect();
			var tapa = flotante && ! flotante.hidden ? flotante.offsetHeight + 16 : 0;
			if ( r.top < 0 || r.bottom > window.innerHeight - tapa ) {
				el.scrollIntoView( { block: 'center', behavior: 'smooth' } );
			}
		}
	}

	/* ---------- Reproductor flotante ---------- */

	function crearFlotante() {
		if ( ! cfg.flotante || flotante ) {
			return;
		}
		flotante = document.createElement( 'div' );
		flotante.className = 'mt-tts-flotante';
		flotante.hidden = true;
		flotante.setAttribute( 'role', 'region' );
		flotante.setAttribute( 'aria-label', 'Reproductor del artículo' );
		flotante.innerHTML =
			'<button type="button" class="mt-tts-flotante__play" aria-label="Pausa"><span aria-hidden="true">❚❚</span></button>' +
			'<div class="mt-tts__barra" role="slider" tabindex="0" aria-label="Progreso de la lectura" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span class="mt-tts__relleno"></span><span class="mt-tts__pct">0 %</span></div>' +
			'<span class="mt-tts__tiempo">00:00 / 00:00</span>' +
			'<button type="button" class="mt-tts-flotante__cerrar" aria-label="Detener la lectura">✕</button>';
		document.body.appendChild( flotante );
		barras.push( { barra: $( '.mt-tts__barra', flotante ), relleno: $( '.mt-tts__relleno', flotante ), pct: $( '.mt-tts__pct', flotante ), tiempo: $( '.mt-tts__tiempo', flotante ) } );
		$( '.mt-tts-flotante__play', flotante ).addEventListener( 'click', alternar );
		$( '.mt-tts-flotante__cerrar', flotante ).addEventListener( 'click', function () {
			terminar();
		} );
		escucharBarra( barras[ barras.length - 1 ].barra );
		if ( 'IntersectionObserver' in window ) {
			new window.IntersectionObserver( function ( e ) {
				visible = e[ 0 ].isIntersecting;
				mostrarFlotante();
			} ).observe( caja );
		}
	}

	function mostrarFlotante() {
		if ( ! flotante ) {
			return;
		}
		var ver = modo !== 'parado' && ! visible;
		flotante.hidden = ! ver;
		document.documentElement.classList.toggle( 'mt-tts-flotando', ver );
		var p = $( '.mt-tts-flotante__play', flotante );
		p.firstChild.textContent = modo === 'leyendo' ? '❚❚' : '▶';
		p.setAttribute( 'aria-label', modo === 'leyendo' ? 'Pausa' : 'Continuar' );
	}

	/* ---------- Lectura ---------- */

	function aspecto() {
		var leyendo = modo === 'leyendo';
		boton.setAttribute( 'aria-pressed', leyendo ? 'true' : 'false' );
		icono.textContent = leyendo ? '❚❚' : '▶';
		etiqueta.textContent = leyendo ? 'Pausa' : ( modo === 'pausa' ? 'Continuar' : 'Escuchar este artículo' );
		controles.hidden = modo === 'parado';
		progreso.hidden = modo === 'parado';
		if ( leyendo && ! reloj ) {
			reloj = window.setInterval( pintar, 250 );
		} else if ( ! leyendo && reloj ) {
			window.clearInterval( reloj );
			reloj = null;
		}
		mostrarFlotante();
		pintar();
	}

	function hablar() {
		if ( modo !== 'leyendo' ) {
			return;
		}
		if ( indice >= trozos.length ) {
			avisar( 'fin' );
			terminar( textos.final || '¡Listo! Has escuchado el artículo completo.' );
			return;
		}
		var trozo = trozos[ indice ];
		var u = new window.SpeechSynthesisUtterance( trozo.t );
		u.voice = voz;
		u.lang = voz.lang;
		u.rate = parseFloat( velocidad.value || '1' );
		u.onstart = function () {
			inicioTrozo = Date.now();
			marcar( trozo.el );
		};
		u.onend = function () {
			if ( modo !== 'leyendo' || u !== hablar.ultimo ) {
				return;
			}
			if ( inicioTrozo ) {
				var seg = ( Date.now() - inicioTrozo ) / 1000;
				if ( seg > 0.3 ) { // Se aprende el ritmo real de la voz para afinar el tiempo.
					medidas.palabras += trozo.n;
					medidas.segundos += seg * u.rate;
				}
			}
			inicioTrozo = 0;
			indice++;
			hablar();
		};
		u.onerror = function ( e ) {
			if ( e && ( e.error === 'interrupted' || e.error === 'canceled' ) ) {
				return;
			}
			terminar( 'Vaya, tu navegador no ha podido leer este artículo.' );
		};
		hablar.ultimo = u;
		sintesis.speak( u );
	}

	function reanudar() {
		hablar.ultimo = null;
		inicioTrozo = 0;
		sintesis.cancel();
		window.setTimeout( hablar, 60 ); // Algunos navegadores ignoran speak() justo después de cancel().
	}

	function empezar() {
		preparar();
		if ( ! trozos.length ) {
			poner( 'No hay texto que leer en esta página.' );
			return;
		}
		if ( indice >= trozos.length ) {
			indice = 0;
		}
		avisar( 'play' );
		modo = 'leyendo';
		poner( '' );
		crearFlotante();
		aspecto();
		reanudar();
	}

	function pausar() {
		// Pausa «segura»: se corta y luego se retoma desde el mismo trozo (funciona en todos los navegadores).
		modo = 'pausa';
		hablar.ultimo = null;
		inicioTrozo = 0;
		sintesis.cancel();
		aspecto();
		poner( 'En pausa. Sigue cuando quieras.' );
	}

	function alternar() {
		if ( ! voz ) {
			return;
		}
		if ( modo === 'leyendo' ) {
			pausar();
		} else {
			empezar();
		}
	}

	function terminar( msg ) {
		modo = 'parado';
		hablar.ultimo = null;
		inicioTrozo = 0;
		indice = 0;
		if ( sintesis ) {
			sintesis.cancel();
		}
		marcar( null );
		aspecto();
		poner( msg || invitacion() );
	}

	function ir( fraccion ) {
		preparar();
		if ( ! total ) {
			return;
		}
		var objetivo = Math.max( 0, Math.min( 1, fraccion ) ) * total;
		var k = 0;
		while ( k < trozos.length - 1 && acum[ k + 1 ] <= objetivo ) {
			k++;
		}
		indice = k;
		if ( modo === 'leyendo' ) {
			reanudar();
		} else {
			modo = 'pausa';
			crearFlotante();
			marcar( trozos[ k ].el );
			aspecto();
			poner( 'Listo para seguir desde aquí.' );
		}
	}

	function escucharBarra( barra ) {
		barra.addEventListener( 'click', function ( e ) {
			var r = barra.getBoundingClientRect();
			ir( ( e.clientX - r.left ) / r.width );
		} );
		barra.addEventListener( 'keydown', function ( e ) {
			var ahora = total ? posicion() / total : 0;
			var mapa = { ArrowRight: ahora + 0.05, ArrowLeft: ahora - 0.05, Home: 0, End: 0.999 };
			if ( Object.prototype.hasOwnProperty.call( mapa, e.key ) ) {
				e.preventDefault();
				ir( mapa[ e.key ] );
			}
		} );
	}

	/* ---------- Voz ---------- */

	function nombreVoz( v ) {
		return limpio( v.name.replace( /\s*\(.*$/, '' ).replace( /\s+-\s+.*$/, '' ).replace( /^(Microsoft|Google|Apple)\s+/i, '' ) ) || v.name;
	}

	function invitacion() {
		preparar();
		var min = Math.max( 1, Math.round( total / ritmo() / 60 ) );
		if ( min === 1 ) {
			return textos.corto || '🎧 ¿Prefieres escucharlo? Dale al play y en un minuto lo tienes.';
		}
		return ( textos.invitacion || '🎧 ¿Prefieres escucharlo? Dale al play: son unos {min} minutos.' ).replace( '{min}', String( min ) );
	}

	// Los navegadores no dicen si una voz es femenina o masculina: se deduce por el nombre.
	var FEMENINAS = /\b(m[oó]nica|paulina|marisol|ang[eé]lica|soledad|francisca|isabela|helena|laura|sabina|elvira|dalia|paloma|luc[ií]a|ximena|valentina|camila|carmen|elena|esperanza|gabriela|paula|sof[ií]a|flo|sandy|shelley|grandma)\b/i;
	var MASCULINAS = /\b(jorge|juan|diego|carlos|pablo|ra[uú]l|[aá]lvaro|enrique|eddy|reed|rocko|grandpa|gonzalo|tom[aá]s|alonso|jaime|manuel|mateo|andr[eé]s|jos[eé])\b/i;
	// Voces «de juguete» de macOS/iOS: suenan robóticas, solo si no hay otra.
	var JUGUETE = /\b(eddy|flo|grandma|grandpa|reed|rocko|sandy|shelley|albert|bahh|bells|boing|bubbles|cellos|jester|organ|superstar|trinoids|whisper|wobble|zarvox|fred|junior|kathy|ralph)\b/i;
	var CALIDAD = /premium|mejorad|enhanced|neural|natural/i;

	function elegirVoz( voces ) {
		var es = voces.filter( function ( v ) {
			return /^es([-_]|$)/i.test( v.lang );
		} );
		var locales = es.filter( function ( v ) {
			return v.localService;
		} );
		var lista = locales.length ? locales : ( cfg.nube ? es : [] );
		if ( ! lista.length ) {
			return null;
		}
		var nav = ( navigator.language || '' ).toLowerCase().replace( '_', '-' );
		var latam = [ 'es-mx', 'es-us', 'es-419', 'es-co', 'es-ar', 'es-cl', 'es-pe', 'es-do' ];
		var orden;
		if ( cfg.acento === 'es' ) {
			orden = [ 'es-es' ].concat( latam );
		} else if ( cfg.acento === 'latam' ) {
			orden = ( /^es-/.test( nav ) && nav !== 'es-es' ? [ nav ] : [] ).concat( latam, [ 'es-es' ] );
		} else {
			// Automático: lectores de Latinoamérica, voz latinoamericana; si no, la de España.
			orden = /^es-/.test( nav ) && nav !== 'es-es' ? [ nav ].concat( latam, [ 'es-es' ] ) : [ nav, 'es-es' ].concat( latam );
		}
		var genero = cfg.genero || 'femenina';
		var mejor = null;
		var puntos = -Infinity;
		lista.forEach( function ( v ) {
			var nombre = v.name + ' ' + ( v.voiceURI || '' );
			var p = 0;
			var fem = FEMENINAS.test( v.name );
			var mas = MASCULINAS.test( v.name );
			if ( genero === 'femenina' ) {
				p += fem ? 100 : ( mas ? -60 : 0 );
			} else if ( genero === 'masculina' ) {
				p += mas ? 100 : ( fem ? -60 : 0 );
			}
			p += JUGUETE.test( v.name ) ? 0 : 40;
			p += CALIDAD.test( nombre ) ? 15 : 0;
			var rango = orden.indexOf( v.lang.toLowerCase().replace( '_', '-' ) );
			p += rango > -1 ? Math.max( 0, 35 - rango * 3 ) : 0; // El acento pesa más que la calidad.
			if ( p > puntos ) {
				puntos = p;
				mejor = v;
			}
		} );
		return mejor;
	}

	function sinSoporte( msg ) {
		caja.classList.add( 'mt-tts--sin-soporte' );
		boton.disabled = true;
		etiqueta.textContent = 'Escuchar no disponible';
		poner( msg );
	}

	function iniciar() {
		if ( ! sintesis || typeof window.SpeechSynthesisUtterance !== 'function' ) {
			sinSoporte( 'Tu navegador no puede leer en voz alta. Prueba con Safari, Chrome, Edge o Firefox actualizados.' );
			return;
		}
		var intentos = 0;
		function probar() {
			var voces = sintesis.getVoices() || [];
			if ( ! voces.length && intentos++ < 10 ) {
				window.setTimeout( probar, 300 );
				return;
			}
			voz = elegirVoz( voces );
			if ( ! voz ) {
				sinSoporte( 'Tu dispositivo no tiene una voz en español instalada. Añádela en los ajustes de voz del sistema y podrás escuchar los artículos.' );
				return;
			}
			var guardada = null;
			try {
				guardada = window.localStorage.getItem( CLAVE );
			} catch ( e ) {}
			if ( guardada && velocidad.querySelector( 'option[value="' + guardada + '"]' ) ) {
				velocidad.value = guardada;
			}
			var linea = document.createElement( 'p' );
			linea.className = 'mt-tts__voz';
			linea.textContent = 'Voz: ' + nombreVoz( voz );
			controles.appendChild( linea );
			caja.classList.add( 'mt-tts--listo' );
			boton.disabled = false;
			poner( invitacion() );
		}
		if ( typeof sintesis.addEventListener === 'function' ) {
			sintesis.addEventListener( 'voiceschanged', function () {
				if ( ! voz && ! caja.classList.contains( 'mt-tts--sin-soporte' ) ) {
					intentos = 99;
					probar();
				}
			} );
		}
		probar();
	}

	boton.addEventListener( 'click', alternar );
	detener.addEventListener( 'click', function () {
		terminar();
	} );
	velocidad.addEventListener( 'change', function () {
		try {
			window.localStorage.setItem( CLAVE, velocidad.value );
		} catch ( e ) {}
		if ( modo === 'leyendo' ) {
			reanudar();
		} else if ( modo === 'parado' && voz ) {
			poner( invitacion() );
		}
		pintar();
	} );
	escucharBarra( barras[ 0 ].barra );
	window.addEventListener( 'pagehide', function () {
		if ( sintesis ) {
			sintesis.cancel();
		}
	} );

	iniciar();
}() );
