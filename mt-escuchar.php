<?php
/**
 * Plugin Name:       MT Escuchar
 * Plugin URI:        https://github.com/MasterTutoriales/mt-plugins
 * Description:       Reproductor «Escuchar este artículo» que lee en voz alta solo el título y el texto del artículo con las voces en español del dispositivo del lector. Barra de progreso, reproductor flotante, ajustes de qué se lee y dónde, estadísticas anónimas. Sin servicios externos ni cookies.
 * Version:           1.4.1
 * Author:            Angel I. Matos Rivas
 * Author URI:        https://mastertutoriales.com/
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:        false
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Text Domain:       mt-escuchar
 *
 * SPDX-FileCopyrightText: 2026 Angel I. Matos Rivas <https://mastertutoriales.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * MT Escuchar - Lectura en voz alta de los artículos de MasterTutoriales
 * Copyright (C) 2026 Angel I. Matos Rivas <https://mastertutoriales.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'MT_Escuchar' ) ) :

	final class MT_Escuchar {

		const VERSION = '1.4.1';
		const OPCION  = 'mt_escuchar_opciones';
		const META    = '_mt_escuchar_ocultar';
		const STATS   = '_mt_escuchar_stats';

		/** Máximo de eventos que se cuentan cada 10 minutos, por entrada y en total (la ruta es pública). */
		const LIMITE_ENTRADA = 60;
		const LIMITE_TOTAL   = 300;

		/** @var MT_Escuchar */
		private static $instancia;

		/** @var bool */
		private $pintado = false;

		public static function iniciar() {
			if ( ! self::$instancia ) {
				self::$instancia = new self();
			}
			return self::$instancia;
		}

		private function __construct() {
			add_action( 'wp_enqueue_scripts', array( $this, 'recursos' ) );
			add_filter( 'render_block_core/post-content', array( $this, 'reproductor' ), 10, 3 );
			add_action( 'rest_api_init', array( $this, 'rutas' ) );

			if ( is_admin() ) {
				add_action( 'admin_menu', array( $this, 'menu' ) );
				add_action( 'admin_init', array( $this, 'registrar_ajustes' ) );
				add_action( 'add_meta_boxes', array( $this, 'cajas_meta' ) );
				add_action( 'save_post', array( $this, 'guardar_meta' ), 10, 2 );
				add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'enlace_ajustes' ) );
				add_filter( 'plugin_row_meta', array( $this, 'enlaces_fila' ), 10, 2 );
			}
		}

		/* ---------------------------------------------------------------------
		 * Opciones
		 * ------------------------------------------------------------------- */

		public static function predeterminadas() {
			return array(
				'activo'         => 1,
				'tipos'          => array( 'post' ),
				'excluir_cats'   => array(),
				'excluir_ids'    => '',
				'min_palabras'   => 120,
				'leer_titulo'    => 1,
				'leer_tablas'    => 1,
				'leer_listas'    => 1,
				'leer_faq'       => 1,
				'leer_leyendas'  => 0,
				'parar_en'       => "Más códigos de\nArtículos relacionados",
				'saltar'         => '',
				'acento'         => 'auto',
				'velocidad'      => '0.9',
				'genero'         => 'femenina',
				'nube'           => 0,
				'flotante'       => 1,
				'resaltar'       => 1,
				'color'          => '#EC0008',
				'txt_invitacion' => '🎧 ¿Prefieres escucharlo? Dale al play: son unos {min} minutos.',
				'txt_corto'      => '🎧 ¿Prefieres escucharlo? Dale al play y en un minuto lo tienes.',
				'txt_final'      => '¡Listo! Has escuchado el artículo completo.',
				'estadisticas'   => 1,
				'eventos_ga'     => 1,
				'borrar_datos'   => 0,
			);
		}

		public function opciones() {
			$o = get_option( self::OPCION, array() );
			return wp_parse_args( is_array( $o ) ? $o : array(), self::predeterminadas() );
		}

		public function sanear( $e ) {
			$e   = is_array( $e ) ? $e : array();
			$p   = self::predeterminadas();
			$out = array();

			foreach ( array( 'activo', 'leer_titulo', 'leer_tablas', 'leer_listas', 'leer_faq', 'leer_leyendas', 'nube', 'flotante', 'resaltar', 'estadisticas', 'eventos_ga', 'borrar_datos' ) as $c ) {
				$out[ $c ] = empty( $e[ $c ] ) ? 0 : 1;
			}

			$tipos         = isset( $e['tipos'] ) && is_array( $e['tipos'] ) ? array_map( 'sanitize_key', wp_unslash( $e['tipos'] ) ) : array();
			$out['tipos']  = array_values( array_intersect( $tipos, array_keys( $this->tipos_disponibles() ) ) );
			$out['excluir_cats'] = isset( $e['excluir_cats'] ) && is_array( $e['excluir_cats'] ) ? array_values( array_filter( array_map( 'absint', $e['excluir_cats'] ) ) ) : array();
			$ids                 = isset( $e['excluir_ids'] ) ? preg_split( '/[^0-9]+/', (string) $e['excluir_ids'] ) : array();
			$out['excluir_ids']  = implode( ', ', array_filter( array_map( 'absint', (array) $ids ) ) );
			$out['min_palabras'] = isset( $e['min_palabras'] ) ? max( 0, min( 5000, absint( $e['min_palabras'] ) ) ) : $p['min_palabras'];

			$out['parar_en'] = isset( $e['parar_en'] ) ? sanitize_textarea_field( wp_unslash( $e['parar_en'] ) ) : '';
			$saltar          = isset( $e['saltar'] ) ? sanitize_textarea_field( wp_unslash( $e['saltar'] ) ) : '';
			$out['saltar']   = preg_replace( '/[^A-Za-z0-9_\-\.#\[\]="\'\s,:>*]/', '', $saltar );

			$out['acento']    = isset( $e['acento'] ) && in_array( $e['acento'], array( 'auto', 'es', 'latam' ), true ) ? $e['acento'] : 'auto';
			$out['velocidad'] = isset( $e['velocidad'] ) && in_array( (string) $e['velocidad'], self::velocidades(), true ) ? (string) $e['velocidad'] : '0.9';
			$out['genero']    = isset( $e['genero'] ) && in_array( $e['genero'], array( 'femenina', 'masculina', 'cualquiera' ), true ) ? $e['genero'] : 'femenina';
			$color            = isset( $e['color'] ) ? sanitize_hex_color( $e['color'] ) : '';
			$out['color']     = $color ? $color : $p['color'];

			foreach ( array( 'txt_invitacion', 'txt_corto', 'txt_final' ) as $c ) {
				$t         = isset( $e[ $c ] ) ? sanitize_text_field( wp_unslash( $e[ $c ] ) ) : '';
				$out[ $c ] = '' === $t ? $p[ $c ] : $t;
			}

			if ( ! empty( $e['reiniciar_stats'] ) ) {
				delete_post_meta_by_key( self::STATS );
				delete_option( 'mt_escuchar_totales' );
			}

			return $out;
		}

		public static function velocidades() {
			return array( '0.8', '0.9', '1', '1.25', '1.5' );
		}

		public function tipos_disponibles() {
			$lista = array();
			foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $tipo ) {
				if ( 'attachment' === $tipo->name ) {
					continue;
				}
				$lista[ $tipo->name ] = $tipo->labels->name;
			}
			return $lista;
		}

		/* ---------------------------------------------------------------------
		 * Dónde se muestra
		 * ------------------------------------------------------------------- */

		private function mostrar_en( $id ) {
			$o = $this->opciones();
			if ( empty( $o['activo'] ) || is_admin() || is_feed() || is_embed() || ! $id ) {
				return false;
			}
			if ( ! is_singular( (array) $o['tipos'] ) || (int) get_queried_object_id() !== (int) $id ) {
				return false;
			}
			if ( get_post_meta( $id, self::META, true ) ) {
				return false;
			}
			$ids = array_filter( array_map( 'absint', explode( ',', (string) $o['excluir_ids'] ) ) );
			if ( in_array( (int) $id, $ids, true ) ) {
				return false;
			}
			if ( $o['excluir_cats'] && has_category( array_map( 'intval', (array) $o['excluir_cats'] ), $id ) ) {
				return false;
			}
			if ( $o['min_palabras'] > 0 ) {
				$texto = wp_strip_all_tags( strip_shortcodes( (string) get_post_field( 'post_content', $id ) ) );
				if ( str_word_count( remove_accents( $texto ) ) < (int) $o['min_palabras'] ) {
					return false;
				}
			}
			return true;
		}

		public function recursos() {
			if ( ! $this->mostrar_en( get_queried_object_id() ) ) {
				return;
			}
			$o   = $this->opciones();
			$url = plugin_dir_url( __FILE__ );

			wp_enqueue_style( 'mt-escuchar', $url . 'assets/mt-escuchar.css', array(), self::VERSION );
			if ( strtoupper( $o['color'] ) !== '#EC0008' ) {
				wp_add_inline_style( 'mt-escuchar', ':root{--mt-tts-color:' . $o['color'] . ';}' );
			}
			wp_enqueue_script(
				'mt-escuchar',
				$url . 'assets/mt-escuchar.js',
				array(),
				self::VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);

			$parar = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $o['parar_en'] ) ) ) );
			$cfg   = array(
				'post'       => (int) get_queried_object_id(),
				'titulo'     => (bool) $o['leer_titulo'],
				'tablas'     => (bool) $o['leer_tablas'],
				'listas'     => (bool) $o['leer_listas'],
				'faq'        => (bool) $o['leer_faq'],
				'leyendas'   => (bool) $o['leer_leyendas'],
				'parar'      => $parar,
				'saltar'     => trim( preg_replace( '/\s*\n\s*/', ',', (string) $o['saltar'] ), ', ' ),
				'acento'     => $o['acento'],
				'velocidad'  => $o['velocidad'],
				'genero'     => $o['genero'],
				'nube'       => (bool) $o['nube'],
				'flotante'   => (bool) $o['flotante'],
				'resaltar'   => (bool) $o['resaltar'],
				'textos'     => array(
					'invitacion' => $o['txt_invitacion'],
					'corto'      => $o['txt_corto'],
					'final'      => $o['txt_final'],
				),
				'ga'         => (bool) $o['eventos_ga'],
				'stats'      => $o['estadisticas'] ? esc_url_raw( rest_url( 'mt-escuchar/v1/evento' ) ) : '',
			);
			wp_add_inline_script( 'mt-escuchar', 'window.mtEscuchar=' . wp_json_encode( $cfg ) . ';', 'before' );
		}

		/**
		 * Reproductor justo antes del bloque «Contenido de la entrada» (fuera del texto).
		 */
		public function reproductor( $html, $block, $instance = null ) {
			if ( $this->pintado ) {
				return $html;
			}
			$id = ( $instance instanceof WP_Block && isset( $instance->context['postId'] ) ) ? (int) $instance->context['postId'] : (int) get_the_ID();
			if ( ! $this->mostrar_en( $id ) ) {
				return $html;
			}
			$this->pintado = true;
			$o             = $this->opciones();

			$r  = '<div class="mt-tts" data-mt-tts role="region" aria-label="Escuchar este artículo">';
			$r .= '<button type="button" class="mt-tts__play" aria-pressed="false" disabled>';
			$r .= '<span class="mt-tts__icon" aria-hidden="true">▶</span>';
			$r .= '<span class="mt-tts__label">Escuchar este artículo</span>';
			$r .= '</button>';
			$r .= '<div class="mt-tts__info">';
			$r .= '<p class="mt-tts__estado" aria-live="polite">Preparando el reproductor…</p>';
			$r .= '<div class="mt-tts__progreso" hidden>';
			$r .= '<div class="mt-tts__barra" role="slider" tabindex="0" aria-label="Progreso de la lectura" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-valuetext="0 %">';
			$r .= '<span class="mt-tts__relleno"></span><span class="mt-tts__pct">0 %</span>';
			$r .= '</div>';
			$r .= '<span class="mt-tts__tiempo">00:00 / 00:00</span>';
			$r .= '</div>';
			$r .= '<div class="mt-tts__controles" hidden>';
			$r .= '<button type="button" class="mt-tts__stop">■ Detener</button>';
			$r .= '<label class="mt-tts__rate">Velocidad <select>';
			foreach ( self::velocidades() as $v ) {
				$r .= '<option value="' . esc_attr( $v ) . '"' . selected( $v, $o['velocidad'], false ) . '>' . esc_html( str_replace( '.', ',', $v ) ) . '×</option>';
			}
			$r .= '</select></label>';
			$r .= '</div>';
			$r .= '</div>';
			$r .= '<noscript><p class="mt-tts__estado">Activa JavaScript para escuchar este artículo.</p></noscript>';
			$r .= '</div>';

			return $r . $html;
		}

		/* ---------------------------------------------------------------------
		 * Estadísticas anónimas (sin cookies, sin IP): cuántas veces se pulsa
		 * «Escuchar» y cuántas se llega al final, por entrada.
		 * ------------------------------------------------------------------- */

		public function rutas() {
			register_rest_route(
				'mt-escuchar/v1',
				'/evento',
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'args'                => array(
						'post' => array(
							'type'     => 'integer',
							'required' => true,
						),
						'tipo' => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'play', 'fin' ),
						),
					),
					'callback'            => array( $this, 'registrar_evento' ),
				)
			);
		}

		public function registrar_evento( WP_REST_Request $req ) {
			$o = $this->opciones();
			if ( empty( $o['estadisticas'] ) ) {
				return new WP_REST_Response( null, 204 );
			}
			$id = absint( $req['post'] );
			if ( ! $id || 'publish' !== get_post_status( $id ) || ! in_array( get_post_type( $id ), (array) $o['tipos'], true ) || get_post_meta( $id, self::META, true ) ) {
				return new WP_REST_Response( null, 204 );
			}
			if ( ! $this->dentro_del_limite( $id ) ) {
				return new WP_REST_Response( null, 204 ); // Demasiados eventos: no se cuentan (sin guardar IP ni nada del lector).
			}
			$tipo  = 'fin' === $req['tipo'] ? 'fin' : 'play';
			$stats = get_post_meta( $id, self::STATS, true );
			$stats = wp_parse_args( is_array( $stats ) ? $stats : array(), array( 'play' => 0, 'fin' => 0 ) );
			++$stats[ $tipo ];
			update_post_meta( $id, self::STATS, $stats );

			$tot = get_option( 'mt_escuchar_totales', array() );
			$tot = wp_parse_args( is_array( $tot ) ? $tot : array(), array( 'play' => 0, 'fin' => 0, 'desde' => current_time( 'Y-m-d' ) ) );
			++$tot[ $tipo ];
			update_option( 'mt_escuchar_totales', $tot, false );

			return new WP_REST_Response( null, 204 );
		}

		/**
		 * Límite de escrituras: ventanas fijas de 10 minutos, por entrada y en total.
		 * Así nadie puede llenar la base de datos ni inflar las cifras llamando a la ruta en bucle.
		 *
		 * @param int $id Entrada.
		 * @return bool
		 */
		private function dentro_del_limite( $id ) {
			$ventana = (int) floor( time() / ( 10 * MINUTE_IN_SECONDS ) );
			$claves  = array(
				'mt_escuchar_lim_' . $id . '_' . $ventana => self::LIMITE_ENTRADA,
				'mt_escuchar_lim_' . $ventana             => self::LIMITE_TOTAL,
			);
			foreach ( $claves as $clave => $max ) {
				if ( (int) get_transient( $clave ) >= $max ) {
					return false;
				}
			}
			foreach ( array_keys( $claves ) as $clave ) {
				set_transient( $clave, (int) get_transient( $clave ) + 1, 10 * MINUTE_IN_SECONDS );
			}
			return true;
		}

		/* ---------------------------------------------------------------------
		 * Casilla en el editor de cada entrada
		 * ------------------------------------------------------------------- */

		public function cajas_meta() {
			foreach ( (array) $this->opciones()['tipos'] as $tipo ) {
				add_meta_box( 'mt-escuchar', 'MT Escuchar', array( $this, 'pintar_caja_meta' ), $tipo, 'side', 'default' );
			}
		}

		public function pintar_caja_meta( $post ) {
			wp_nonce_field( 'mt_escuchar_meta', 'mt_escuchar_nonce' );
			$stats = get_post_meta( $post->ID, self::STATS, true );
			printf(
				'<label><input type="checkbox" name="mt_escuchar_ocultar" value="1" %s> No mostrar el reproductor en esta página</label>',
				checked( (bool) get_post_meta( $post->ID, self::META, true ), true, false )
			);
			if ( is_array( $stats ) ) {
				printf( '<p class="description">🎧 %d escuchas · %d hasta el final</p>', (int) $stats['play'], (int) $stats['fin'] );
			}
		}

		public function guardar_meta( $post_id, $post ) {
			if ( ! isset( $_POST['mt_escuchar_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['mt_escuchar_nonce'] ) ), 'mt_escuchar_meta' ) ) {
				return;
			}
			if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}
			if ( ! empty( $_POST['mt_escuchar_ocultar'] ) ) {
				update_post_meta( $post_id, self::META, 1 );
			} else {
				delete_post_meta( $post_id, self::META );
			}
		}

		/* ---------------------------------------------------------------------
		 * Pantalla de ajustes
		 * ------------------------------------------------------------------- */

		public function menu() {
			$hook = add_options_page( 'MT Escuchar', 'MT Escuchar', 'manage_options', 'mt-escuchar', array( $this, 'pagina' ) );
			add_action( 'admin_print_footer_scripts-' . $hook, array( $this, 'script_pagina' ) );
		}

		public function registrar_ajustes() {
			register_setting(
				'mt_escuchar_grupo',
				self::OPCION,
				array(
					'type'              => 'array',
					'sanitize_callback' => array( $this, 'sanear' ),
					'default'           => self::predeterminadas(),
				)
			);
		}

		public function enlace_ajustes( $enlaces ) {
			array_unshift( $enlaces, '<a href="' . esc_url( admin_url( 'options-general.php?page=mt-escuchar' ) ) . '">Ajustes</a>' );
			return $enlaces;
		}

		public function enlaces_fila( $enlaces, $archivo ) {
			if ( plugin_basename( __FILE__ ) === $archivo ) {
				$enlaces[] = '<a href="https://mastertutoriales.com/" target="_blank" rel="noopener">MasterTutoriales</a>';
				$enlaces[] = '<a href="https://github.com/MasterTutoriales/mt-plugins" target="_blank" rel="noopener">GitHub</a>';
			}
			return $enlaces;
		}

		private function casilla( $clave, $texto ) {
			printf(
				'<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> %4$s</label>',
				esc_attr( self::OPCION ),
				esc_attr( $clave ),
				checked( ! empty( $this->opciones()[ $clave ] ), true, false ),
				esc_html( $texto )
			);
		}

		private function texto( $clave, $clase = 'large-text' ) {
			printf(
				'<input id="mt-%2$s" type="text" class="%4$s" name="%1$s[%2$s]" value="%3$s">',
				esc_attr( self::OPCION ),
				esc_attr( $clave ),
				esc_attr( $this->opciones()[ $clave ] ),
				esc_attr( $clase )
			);
		}

		private function marca() {
			$logo = get_site_icon_url( 80 );
			?>
			<div class="mt-marca">
				<?php if ( $logo ) : ?>
					<img class="mt-marca__logo" src="<?php echo esc_url( $logo ); ?>" width="40" height="40" alt="">
				<?php endif; ?>
				<div class="mt-marca__texto">
					<strong>MasterTutoriales</strong>
					<span><?php echo esc_html( 'MT Escuchar ' . self::VERSION ); ?></span>
				</div>
				<nav class="mt-marca__enlaces" aria-label="Enlaces de MasterTutoriales">
					<a href="https://mastertutoriales.com/" target="_blank" rel="noopener">mastertutoriales.com</a>
					<a href="https://github.com/MasterTutoriales/mt-plugins" target="_blank" rel="noopener">GitHub</a>
				</nav>
			</div>
			<style>
				.mt-marca{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:16px 0 8px;padding:12px 16px;background:#fff;border:1px solid #dcdcde;border-left:4px solid #EC0008;border-radius:4px;max-width:1100px;box-sizing:border-box}
				.mt-marca__logo{border-radius:8px;flex:0 0 auto}
				.mt-marca__texto{display:flex;flex-direction:column;line-height:1.3}
				.mt-marca__texto strong{font-size:15px}
				.mt-marca__texto span{color:#50575e}
				.mt-marca__enlaces{margin-left:auto;display:flex;gap:16px}
				.mt-marca__enlaces a{text-decoration:none;font-weight:600}
				.mt-esc-cifras{display:flex;gap:12px;flex-wrap:wrap;margin:12px 0 4px;max-width:1100px}
				.mt-esc-cifra{flex:1 1 160px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 16px}
				.mt-esc-cifra b{display:block;font-size:26px;line-height:1.2;color:#1d2327}
				.mt-esc-cifra span{color:#50575e}
				.mt-esc-top{max-width:700px}
				.mt-esc-top td,.mt-esc-top th{padding:6px 10px}
				#mt-esc-voces{margin:.5em 0 0;padding-left:1.2em}
				#mt-esc-voces li{margin:.2em 0}
				.mt-esc-ok{color:#008a20;font-weight:600}
				.mt-esc-no{color:#b32d2e;font-weight:600}
			</style>
			<?php
		}

		private function cifras() {
			$tot = get_option( 'mt_escuchar_totales', array() );
			$tot = wp_parse_args( is_array( $tot ) ? $tot : array(), array( 'play' => 0, 'fin' => 0, 'desde' => '' ) );
			$pct = $tot['play'] ? round( $tot['fin'] / $tot['play'] * 100 ) : 0;

			$q   = new WP_Query(
				array(
					'post_type'           => (array) $this->opciones()['tipos'],
					'posts_per_page'      => 200,
					'meta_key'            => self::STATS, // phpcs:ignore WordPress.DB.SlowDBQuery
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
					'fields'              => 'ids',
				)
			);
			$top = array();
			foreach ( $q->posts as $id ) {
				$s = get_post_meta( $id, self::STATS, true );
				if ( is_array( $s ) && ! empty( $s['play'] ) ) {
					$top[ $id ] = $s;
				}
			}
			uasort(
				$top,
				function ( $a, $b ) {
					return (int) $b['play'] - (int) $a['play'];
				}
			);
			$top = array_slice( $top, 0, 5, true );
			?>
			<div class="mt-esc-cifras">
				<div class="mt-esc-cifra"><b><?php echo esc_html( number_format_i18n( $tot['play'] ) ); ?></b><span>escuchas iniciadas</span></div>
				<div class="mt-esc-cifra"><b><?php echo esc_html( number_format_i18n( $tot['fin'] ) ); ?></b><span>escuchadas hasta el final</span></div>
				<div class="mt-esc-cifra"><b><?php echo esc_html( $pct ); ?> %</b><span>terminan de escuchar</span></div>
			</div>
			<p class="description">
				<?php echo $tot['desde'] ? esc_html( 'Desde el ' . mysql2date( 'j/n/Y', $tot['desde'] ) . '. ' ) : ''; ?>Datos anónimos: no se guardan cookies, IP ni datos del lector.
			</p>
			<?php if ( $top ) : ?>
				<table class="widefat striped mt-esc-top">
					<thead><tr><th>Lo más escuchado</th><th>Escuchas</th><th>Hasta el final</th></tr></thead>
					<tbody>
					<?php foreach ( $top as $id => $s ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( get_the_title( $id ) ); ?></a></td>
							<td><?php echo esc_html( number_format_i18n( (int) $s['play'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $s['fin'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<?php
		}

		public function pagina() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$o      = $this->opciones();
			$nombre = self::OPCION;
			?>
<div class="wrap">
	<?php $this->marca(); ?>
	<h1>MT Escuchar</h1>
	<p>Reproductor «Escuchar este artículo». Lee en voz alta solo el artículo con las voces en español del dispositivo del lector: gratis, sin servicios externos y sin cookies.</p>

	<?php $this->cifras(); ?>

	<form method="post" action="options.php">
		<?php settings_fields( 'mt_escuchar_grupo' ); ?>

		<h2 class="title">General</h2>
		<table class="form-table">
			<tr>
				<th scope="row">Estado</th>
				<td><?php $this->casilla( 'activo', 'Mostrar el reproductor en el sitio' ); ?></td>
			</tr>
			<tr>
				<th scope="row">Reproductor flotante</th>
				<td>
					<?php $this->casilla( 'flotante', 'Mientras suena, mostrar una barra fija abajo cuando el reproductor sale de la pantalla' ); ?>
					<p class="description">Con pausa, progreso y tiempo. Mientras se ve, se oculta el botón flotante «Suscribirse» de Jetpack para que no se tapen.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">Resaltado</th>
				<td><?php $this->casilla( 'resaltar', 'Resaltar el párrafo que se está leyendo y seguirlo al desplazarse' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-color">Color</label></th>
				<td><input id="mt-color" type="color" name="<?php echo esc_attr( $nombre ); ?>[color]" value="<?php echo esc_attr( $o['color'] ); ?>"> <span class="description">Botón y barra de progreso (por defecto, el rojo de MT).</span></td>
			</tr>
		</table>

		<h2 class="title">Dónde se muestra</h2>
		<table class="form-table">
			<tr>
				<th scope="row">Tipos de contenido</th>
				<td>
					<fieldset>
						<?php foreach ( $this->tipos_disponibles() as $tipo => $etq ) : ?>
							<label style="margin-right:1.2em"><input type="checkbox" name="<?php echo esc_attr( $nombre ); ?>[tipos][]" value="<?php echo esc_attr( $tipo ); ?>" <?php checked( in_array( $tipo, (array) $o['tipos'], true ) ); ?>> <?php echo esc_html( $etq ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description">Recomendado: solo «Entradas». Las páginas legales o de contacto no suelen necesitarlo.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">Categorías excluidas</th>
				<td>
					<?php foreach ( get_categories( array( 'hide_empty' => false ) ) as $cat ) : ?>
						<label style="margin-right:1.2em"><input type="checkbox" name="<?php echo esc_attr( $nombre ); ?>[excluir_cats][]" value="<?php echo esc_attr( $cat->term_id ); ?>" <?php checked( in_array( (int) $cat->term_id, array_map( 'intval', (array) $o['excluir_cats'] ), true ) ); ?>> <?php echo esc_html( $cat->name ); ?></label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-excluir_ids">Entradas excluidas</label></th>
				<td>
					<?php $this->texto( 'excluir_ids', 'regular-text' ); ?>
					<p class="description">IDs separados por comas. También hay una casilla «No mostrar el reproductor» en el editor de cada entrada.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-min">Textos cortos</label></th>
				<td>
					<label for="mt-min">No mostrarlo con menos de <input id="mt-min" type="number" class="small-text" min="0" max="5000" name="<?php echo esc_attr( $nombre ); ?>[min_palabras]" value="<?php echo esc_attr( $o['min_palabras'] ); ?>"> palabras</label>
				</td>
			</tr>
		</table>

		<h2 class="title">Qué se lee</h2>
		<p>Nunca se leen anuncios, índice, formularios de suscripción, botones para compartir, bloques de código, menú, barra lateral ni pie.</p>
		<table class="form-table">
			<tr>
				<th scope="row">Partes del artículo</th>
				<td>
					<fieldset>
						<?php $this->casilla( 'leer_titulo', 'Título' ); ?><br>
						<?php $this->casilla( 'leer_tablas', 'Tablas (fila a fila, p. ej. «EXERCISE 819, 1 Pet Egg»)' ); ?><br>
						<?php $this->casilla( 'leer_listas', 'Listas' ); ?><br>
						<?php $this->casilla( 'leer_faq', 'Preguntas frecuentes' ); ?><br>
						<?php $this->casilla( 'leer_leyendas', 'Leyendas de imágenes' ); ?>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-parar">Dejar de leer al llegar a</label></th>
				<td>
					<textarea id="mt-parar" class="large-text" rows="3" name="<?php echo esc_attr( $nombre ); ?>[parar_en]"><?php echo esc_textarea( $o['parar_en'] ); ?></textarea>
					<p class="description">Un título por línea: la lectura termina en el primer subtítulo que empiece así (p. ej. «Más códigos de» corta antes de la lista de enlaces a otros juegos).</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-saltar">Saltar también</label></th>
				<td>
					<textarea id="mt-saltar" class="large-text code" rows="2" name="<?php echo esc_attr( $nombre ); ?>[saltar]" placeholder=".mi-clase, #mi-bloque"><?php echo esc_textarea( $o['saltar'] ); ?></textarea>
					<p class="description">Selectores CSS separados por comas o líneas. En el editor puedes añadir a cualquier bloque la clase adicional <code>mt-tts-saltar</code>.</p>
				</td>
			</tr>
		</table>

		<h2 class="title">Voz</h2>
		<table class="form-table">
			<tr>
				<th scope="row"><label for="mt-acento">Acento preferido</label></th>
				<td>
					<select id="mt-acento" name="<?php echo esc_attr( $nombre ); ?>[acento]">
						<option value="auto" <?php selected( $o['acento'], 'auto' ); ?>>Automático (según el idioma del lector)</option>
						<option value="es" <?php selected( $o['acento'], 'es' ); ?>>España</option>
						<option value="latam" <?php selected( $o['acento'], 'latam' ); ?>>Latinoamérica</option>
					</select>
					<p class="description">Si el dispositivo no tiene ese acento, se usa otra voz en español.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-genero">Tipo de voz</label></th>
				<td>
					<select id="mt-genero" name="<?php echo esc_attr( $nombre ); ?>[genero]">
						<option value="femenina" <?php selected( $o['genero'], 'femenina' ); ?>>Femenina</option>
						<option value="masculina" <?php selected( $o['genero'], 'masculina' ); ?>>Masculina</option>
						<option value="cualquiera" <?php selected( $o['genero'], 'cualquiera' ); ?>>La mejor disponible</option>
					</select>
					<p class="description">Los navegadores no indican si una voz es femenina o masculina: el plugin lo deduce por el nombre (Mónica, Paulina, Helena, Laura, Sabina…). Si no encuentra ninguna, usa la mejor voz en español disponible. Siempre prefiere las voces «mejoradas» o «premium».</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-vel">Velocidad inicial</label></th>
				<td>
					<select id="mt-vel" name="<?php echo esc_attr( $nombre ); ?>[velocidad]">
						<?php foreach ( self::velocidades() as $v ) : ?>
							<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $o['velocidad'], $v ); ?>><?php echo esc_html( str_replace( '.', ',', $v ) ); ?>×</option>
						<?php endforeach; ?>
					</select>
					<span class="description">El lector puede cambiarla y se recuerda en su navegador.</span>
				</td>
			</tr>
			<tr>
				<th scope="row">Voces en la nube</th>
				<td>
					<?php $this->casilla( 'nube', 'Si el dispositivo no tiene voz en español, usar una voz en la nube del navegador' ); ?>
					<p class="description">Desactivado (recomendado): solo voces instaladas, el texto no sale del dispositivo. Activado: navegadores como Chrome envían el texto a su servicio de voz.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">Prueba en este navegador</th>
				<td>
					<button type="button" class="button" id="mt-esc-probar">🔊 Escuchar una prueba</button>
					<span id="mt-esc-estado" class="description"></span>
					<ul id="mt-esc-voces"></ul>
				</td>
			</tr>
		</table>

		<h2 class="title">Textos</h2>
		<table class="form-table">
			<tr>
				<th scope="row"><label for="mt-txt_invitacion">Invitación</label></th>
				<td><?php $this->texto( 'txt_invitacion' ); ?><p class="description"><code>{min}</code> se cambia por los minutos de escucha.</p></td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-txt_corto">Invitación (1 minuto)</label></th>
				<td><?php $this->texto( 'txt_corto' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-txt_final">Al terminar</label></th>
				<td><?php $this->texto( 'txt_final' ); ?></td>
			</tr>
		</table>

		<h2 class="title">Estadísticas</h2>
		<table class="form-table">
			<tr>
				<th scope="row">Contador</th>
				<td>
					<?php $this->casilla( 'estadisticas', 'Contar escuchas y escuchas completas (anónimo, sin cookies ni IP)' ); ?><br>
					<?php $this->casilla( 'eventos_ga', 'Enviar los eventos mt_escuchar_play y mt_escuchar_fin a Google Analytics, si ya está cargado' ); ?>
					<p class="description">El plugin no carga Analytics: solo usa el que ya hay en la página, que respeta el consentimiento del lector.</p>
					<label><input type="checkbox" name="<?php echo esc_attr( $nombre ); ?>[reiniciar_stats]" value="1"> Poner las estadísticas a cero al guardar</label>
				</td>
			</tr>
		</table>

		<h2 class="title">Desinstalación</h2>
		<table class="form-table">
			<tr>
				<th scope="row">Datos del plugin</th>
				<td>
					<?php $this->casilla( 'borrar_datos', 'Al eliminar el plugin, borrar sus ajustes, estadísticas y casillas de las entradas' ); ?>
					<p class="description">Desactivar o actualizar el plugin no borra nada.</p>
				</td>
			</tr>
		</table>

		<?php submit_button( 'Guardar cambios' ); ?>
	</form>

	<?php mt_escuchar_seccion_json(); ?>
</div>
			<?php
		}

		/**
		 * Prueba de voz en la pantalla de ajustes: lista las voces en español
		 * de este navegador e indica cuáles son del dispositivo.
		 */
		public function script_pagina() {
			?>
<script>
( function () {
	var b = document.getElementById( 'mt-esc-probar' );
	var est = document.getElementById( 'mt-esc-estado' );
	var ul = document.getElementById( 'mt-esc-voces' );
	if ( ! b ) { return; }
	var s = window.speechSynthesis;
	function listar() {
		if ( ! s ) { est.textContent = 'Este navegador no puede leer en voz alta.'; b.disabled = true; return []; }
		var v = s.getVoices().filter( function ( x ) { return /^es([-_]|$)/i.test( x.lang ); } );
		ul.innerHTML = '';
		v.forEach( function ( x ) {
			var li = document.createElement( 'li' );
			var t = document.createElement( 'span' );
			t.className = x.localService ? 'mt-esc-ok' : 'mt-esc-no';
			t.textContent = x.localService ? '✔ dispositivo' : '☁ nube';
			li.appendChild( document.createTextNode( x.name + ' (' + x.lang + ') — ' ) );
			li.appendChild( t );
			ul.appendChild( li );
		} );
		est.textContent = v.length ? v.filter( function ( x ) { return x.localService; } ).length + ' voces en español del dispositivo en este navegador.' : 'No hay voces en español en este navegador.';
		return v;
	}
	if ( s && s.addEventListener ) { s.addEventListener( 'voiceschanged', listar ); }
	setTimeout( listar, 300 );
	b.addEventListener( 'click', function () {
		var v = listar().filter( function ( x ) { return x.localService; } );
		var f = v.filter( function ( x ) { return /m[oó]nica|paulina|marisol|ang[eé]lica|soledad|francisca|helena|laura|sabina|elvira|dalia|flo|sandy|shelley/i.test( x.name ); } );
		if ( f.length ) { v = f; }
		if ( ! v.length ) { return; }
		s.cancel();
		var u = new SpeechSynthesisUtterance( 'Hola, soy la voz de MasterTutoriales. Así sonarán los artículos en este dispositivo.' );
		u.voice = v[ 0 ];
		u.lang = v[ 0 ].lang;
		s.speak( u );
	} );
}() );
</script>
			<?php
		}
	}

	MT_Escuchar::iniciar();

endif;

/**
 * Desinstalación: borra los datos solo si se ha marcado la casilla.
 */
function mt_escuchar_desinstalar() {
	$o = get_option( MT_Escuchar::OPCION, array() );
	if ( is_array( $o ) && ! empty( $o['borrar_datos'] ) ) {
		delete_option( MT_Escuchar::OPCION );
		delete_option( 'mt_escuchar_totales' );
		delete_post_meta_by_key( MT_Escuchar::META );
		delete_post_meta_by_key( MT_Escuchar::STATS );
	}
}
register_uninstall_hook( __FILE__, 'mt_escuchar_desinstalar' );

/* -------------------------------------------------------------------------
 * Exportar e importar los ajustes en un archivo JSON.
 * ---------------------------------------------------------------------- */

add_action( 'admin_post_mt_escuchar_exportar', 'mt_escuchar_exportar' );
add_action( 'admin_post_mt_escuchar_importar', 'mt_escuchar_importar' );

/** Descarga los ajustes del plugin como archivo JSON. */
function mt_escuchar_exportar() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado', 403 );
	}
	check_admin_referer( 'mt_escuchar_exportar' );
	$datos = array(
		'plugin'    => 'mt-escuchar',
		'version'   => MT_Escuchar::VERSION,
		'exportado' => gmdate( 'c' ),
		'sitio'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		'ajustes'   => mt_escuchar_ajustes_exportables(),
	);
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="mt-escuchar-ajustes-' . gmdate( 'Y-m-d' ) . '.json"' );
	header( 'X-Content-Type-Options: nosniff' );
	echo wp_json_encode( $datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON descargado como archivo adjunto.
	exit;
}

/** Lee un archivo JSON exportado por este plugin y aplica sus ajustes (siempre saneados). */
function mt_escuchar_importar() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado', 403 );
	}
	check_admin_referer( 'mt_escuchar_importar' );
	$error   = '';
	$archivo = isset( $_FILES['mt_escuchar_archivo'] ) && is_array( $_FILES['mt_escuchar_archivo'] ) ? $_FILES['mt_escuchar_archivo'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Solo se lee el archivo temporal; su contenido se valida abajo.
	$tmp     = isset( $archivo['tmp_name'] ) ? (string) $archivo['tmp_name'] : '';

	if ( '' === $tmp || ! isset( $archivo['error'] ) || UPLOAD_ERR_OK !== (int) $archivo['error'] || ! is_uploaded_file( $tmp ) ) {
		$error = 'No se ha recibido ningún archivo.';
	} elseif ( (int) $archivo['size'] > 1048576 ) {
		$error = 'El archivo es demasiado grande (máximo 1 MB).';
	} else {
		$json = json_decode( (string) file_get_contents( $tmp ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Archivo temporal de la subida.
		if ( ! is_array( $json ) || ! isset( $json['plugin'], $json['ajustes'] ) || ! is_array( $json['ajustes'] ) ) {
			$error = 'El archivo no es una exportación válida de MT Escuchar.';
		} elseif ( 'mt-escuchar' !== $json['plugin'] ) {
			$error = 'Este archivo es de otro plugin (' . sanitize_key( (string) $json['plugin'] ) . '), no de MT Escuchar.';
		} else {
			$error = (string) mt_escuchar_ajustes_importar( $json['ajustes'] );
		}
	}

	set_transient(
		'mt_escuchar_json_aviso_' . get_current_user_id(),
		'' === $error ? array( 'success', 'Ajustes importados. Revísalos antes de seguir.' ) : array( 'error', $error ),
		120
	);
	wp_safe_redirect( admin_url( 'options-general.php?page=mt-escuchar' ) . '#mt_escuchar-json' );
	exit;
}

/** Sección «Exportar e importar ajustes» de la pantalla de ajustes (fuera de otros formularios). */
function mt_escuchar_seccion_json() {
	$aviso = get_transient( 'mt_escuchar_json_aviso_' . get_current_user_id() );
	delete_transient( 'mt_escuchar_json_aviso_' . get_current_user_id() );
	?>
	<h2 class="title" id="mt_escuchar-json">Exportar e importar ajustes</h2>
	<?php if ( is_array( $aviso ) && 2 === count( $aviso ) ) : ?>
		<div class="notice notice-<?php echo 'success' === $aviso[0] ? 'success' : 'error'; ?> inline"><p><?php echo esc_html( $aviso[1] ); ?></p></div>
	<?php endif; ?>
	<p>Guarda una copia de los ajustes en un archivo <code>.json</code> o cárgala en otro sitio. Las estadísticas de escucha no se incluyen.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:16px">
		<?php wp_nonce_field( 'mt_escuchar_exportar' ); ?>
		<input type="hidden" name="action" value="mt_escuchar_exportar">
		<button type="submit" class="button">Descargar ajustes (.json)</button>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="display:inline-block" onsubmit="return confirm('Los ajustes actuales se sustituirán por los del archivo. ¿Seguir?');">
		<?php wp_nonce_field( 'mt_escuchar_importar' ); ?>
		<input type="hidden" name="action" value="mt_escuchar_importar">
		<label for="mt_escuchar-archivo" class="screen-reader-text">Archivo de ajustes</label>
		<input id="mt_escuchar-archivo" type="file" name="mt_escuchar_archivo" accept=".json,application/json" required>
		<button type="submit" class="button">Importar</button>
	</form>
	<p class="description">Solo se aceptan archivos exportados por MT Escuchar (máximo 1 MB). Todo se vuelve a validar al importar, como si lo guardaras a mano.</p>
	<?php
}

/** Ajustes que se exportan (sin estadísticas). */
function mt_escuchar_ajustes_exportables() {
	$o = get_option( MT_Escuchar::OPCION, array() );
	return wp_parse_args( is_array( $o ) ? $o : array(), MT_Escuchar::predeterminadas() );
}

/**
 * Aplica los ajustes importados. update_option() los pasa por MT_Escuchar::sanear(),
 * igual que al guardar el formulario. Un archivo nunca puede borrar las estadísticas.
 *
 * @param array $datos Ajustes del archivo.
 * @return string Error o ''.
 */
function mt_escuchar_ajustes_importar( $datos ) {
	if ( ! has_filter( 'sanitize_option_' . MT_Escuchar::OPCION ) ) {
		return 'No se han podido validar los ajustes: no se ha importado nada.';
	}
	// Solo las claves conocidas y con el tipo esperado (lista o valor simple); nunca «reiniciar_stats».
	$pre    = MT_Escuchar::predeterminadas();
	$limpio = array();
	foreach ( $pre as $clave => $valor ) {
		if ( ! array_key_exists( $clave, $datos ) ) {
			continue;
		}
		if ( is_array( $valor ) ? is_array( $datos[ $clave ] ) : is_scalar( $datos[ $clave ] ) ) {
			$limpio[ $clave ] = is_array( $valor ) ? $datos[ $clave ] : wp_slash( (string) $datos[ $clave ] );
		}
	}
	update_option( MT_Escuchar::OPCION, wp_parse_args( $limpio, $pre ) );
	return '';
}
