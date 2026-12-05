=== MT Escuchar ===
Contributors: mastertutoriales
Tags: text to speech, accessibility, read aloud, speech synthesis
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.4.1
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

"Listen to this article" player that reads posts aloud with the Spanish voices installed on the reader's device.

== Description ==

MT Escuchar adds a player above the text of each post. It reads the title and the content of the article aloud, highlights the paragraph being read, and offers pause, stop, a progress bar and speed (0.8× to 1.5×). A floating bar stays at the bottom of the screen while it plays.

* It only reads the article: never ads, table of contents, subscription forms, share buttons, code blocks, sidebar, menu or footer.
* It uses the Spanish voices installed on the device (localService). Cloud voices, which send the text to the browser vendor's servers, are only used if you enable that option (off by default).
* If the browser cannot speak or has no Spanish voice, the player still shows and explains why.
* No external services and no cookies. The speed chosen by the reader is stored in localStorage.
* Anonymous statistics (plays and full listens per post): no IP address, cookies or reader data. The public endpoint that counts them is capped (60 events per post and 300 in total every 10 minutes), so it cannot be used to flood the database.
* Google Analytics events are only sent if Analytics is already loaded on the page (so the reader's consent is respected).

Settings in Settings › MT Escuchar: where it shows (content types, categories, IDs, minimum words), what is read (title, tables, lists, FAQ, captions, "stop reading at…", extra CSS selectors), voice (accent, type, speed, cloud voices), texts, colour, floating player, statistics, Google Analytics events, export and import of settings, and data removal on uninstall. Each post has a "do not show the player" box in the editor. To skip a block, add the CSS class `mt-tts-saltar` to it.

== Changelog ==

= 1.4.1 =
* Statistics endpoint capped at 60 events per post and 300 in total every 10 minutes (fixed windows, no IP stored); posts with the player hidden are not counted.
* Import: only known settings with the expected type are read from the file; anything else is ignored.
* Readme in English with "Tested up to" (Plugin Check). Asset headers show the current version.
* LICENSE file included in the zip.

= 1.4.0 =
* Export and import settings as a JSON file (Ajustes › MT Escuchar › Exportar e importar ajustes). Imported values go through the same validation as the settings form. Listening statistics are not exported, and an imported file can never reset them.

= 1.3.0 =
* Female voice by default (Mónica, Paulina, Helena, Laura, Sabina…), with a "voice type" setting: female, male or best available.
* Enhanced/premium voices are preferred and macOS novelty voices (Eddy, Grandpa…) are avoided.
* Default speed 0.9× (new option) instead of 1×.
* The paragraph being read gets a frame in the player colour and the label "🔊 Leyendo en voz alta" (table rows: frame only).

= 1.2.0 =
* Settings screen (Settings › MT Escuchar) with the MasterTutoriales header, like the other plugins.
* Content types, excluded categories and posts, minimum words.
* What is read and where reading stops ("Más códigos de…").
* Floating player at the bottom while playing.
* Anonymous statistics (plays, full listens, most listened) and Google Analytics events.
* Voice test and list of the browser's voices in the settings.
* "Do not show the player" box on each post; optional data removal on uninstall.

= 1.1.0 =
* Progress bar with percentage and time (00:00 / 03:00); click or use the arrow keys to jump.
* Friendlier texts; shorter voice name.
* Time adjusts to the real pace of the voice.

= 1.0.0 =
* First version.
