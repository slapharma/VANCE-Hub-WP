<?php
/**
 * Characterization tests for the patient handout PDF lookup (group 8).
 *
 * Three places answer "does this post have a downloadable handout PDF":
 *   1. single.php                          (the $vpd_is_download_post gate)
 *   2. vance_hub_article_is_download()     inc/hub-article.php
 *   3. vance_render_patient_download_hero() inc/patient-download-hero.php
 *
 * These tests pin what the CURRENT code does, so a refactor that merges the
 * copies must leave every check passing. They assert exact results. They do
 * not decide what the right answer is: where the current answer looks wrong,
 * the check says so in its label and in the report under "worth knowing".
 *
 * A fourth copy, vance_guide_popup_guide() in inc/visitor-popups.php, is
 * stricter on purpose (sanitize_file_name, is_file, published, no password).
 * It is deliberately NOT covered here. Only its existence is checked.
 *
 * WHAT IS COVERED
 *   1  vance_hub_article_is_download(): real handout, missing file, '' meta,
 *      no meta, '0', ' ', and two values that point at a path rather than a
 *      file (pinned as they are today)
 *   2  vance_render_patient_download_hero(): the same inputs, read from what
 *      it prints (nothing printed means it returned early)
 *   3  single.php: a SOURCE check that it asks the shared helper
 *      vance_patient_download_is_handout() and no longer tests the file
 *      itself. The template is not rendered here (too many WordPress
 *      calls); this is the weak point. 3b checks the helper's callers.
 *   4  the stricter visitor-popups copy still exists
 *
 * The real theme folder is used. The fixture PDF is a file the repo tracks:
 * Vance-Health-Hub-User-Guide.pdf in assets/downloads/. No temp file is made.
 *
 * Run:  cd tests && php patient-download-dedup.test.php
 * Exits 1 when a check fails.
 */

define( 'ABSPATH', true );

$ROOT  = dirname( __DIR__ );
$THEME = $ROOT . '/wp-content/themes/vance-health-hub';
$REAL_PDF = 'Vance-Health-Hub-User-Guide.pdf';

/* ---- WordPress stubs ------------------------------------------------------- */

$GLOBALS['THEME_DIR'] = $THEME;
$GLOBALS['META']      = array();

function get_template_directory() { return $GLOBALS['THEME_DIR']; }
function get_template_directory_uri() { return 'https://example.test/wp-content/themes/vance-health-hub'; }
function get_post_meta( $post_id, $key = '', $single = false ) {
	return isset( $GLOBALS['META'][ $post_id ][ $key ] ) ? $GLOBALS['META'][ $post_id ][ $key ] : '';
}
function add_action( $tag, $callback, $priority = 10, $accepted = 1 ) {}
function add_filter( $tag, $callback, $priority = 10, $accepted = 1 ) {}
function home_url( $path = '/' ) { return 'https://example.test' . $path; }
function __( $text, $domain = '' ) { return $text; }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_html_e( $t, $d = '' ) { echo esc_html( $t ); }
function wp_kses_post( $t ) { return (string) $t; }
function get_the_title( $id = 0 ) { return 'Handout title'; }
function get_the_excerpt( $id = 0 ) { return 'Handout intro'; }
function has_post_thumbnail( $id = 0 ) { return false; }
function get_the_post_thumbnail_url( $id = 0, $size = '' ) { return ''; }
function get_post_thumbnail_id( $id = 0 ) { return 0; }
// Stand-ins for the helpers defined in inc/hero-spotlight.php and
// inc/page-hero-spotlight.php. The render function is what is under test.
function vance_hex_to_rgb_triple( $hex, $fallback = '255, 255, 255' ) { return $fallback; }
function vance_page_hero_spotlight_motif() { return ''; }

/* ---- code under test ------------------------------------------------------- */

require_once $THEME . '/inc/hub-article.php';
require_once $THEME . '/inc/patient-download-hero.php';

/* ---- helpers --------------------------------------------------------------- */

$PASS = 0;
$FAIL = array();
function check( $label, $cond ) {
	global $PASS, $FAIL;
	if ( $cond ) { $PASS++; return; }
	$FAIL[] = $label;
}
function section( $t ) { echo "\n-- $t\n"; }

/** Set the handout meta for post 4905 (the only post these tests use). */
function set_handout_meta( $value ) {
	$GLOBALS['META'] = array( 4905 => array( '_vpd_pdf_file' => $value ) );
}
function clear_meta() {
	$GLOBALS['META'] = array();
}
/** What vance_render_patient_download_hero() prints for post 4905. */
function render_hero() {
	ob_start();
	vance_render_patient_download_hero( 4905 );
	return ob_get_clean();
}

/* ---- 1. vance_hub_article_is_download() ------------------------------------ */
section( '1. vance_hub_article_is_download()' );

set_handout_meta( $REAL_PDF );
check( 'article: a real handout in assets/downloads is a download', vance_hub_article_is_download( 4905 ) === true );

set_handout_meta( 'no-such-handout.pdf' );
check( 'article: a meta value with no file is not a download', vance_hub_article_is_download( 4905 ) === false );

set_handout_meta( '' );
check( 'article: an empty meta value is not a download', vance_hub_article_is_download( 4905 ) === false );

clear_meta();
check( 'article: a post with no meta key at all is not a download', vance_hub_article_is_download( 4905 ) === false );

// Recorded: '0' is not '', so the function reaches file_exists() on
// assets/downloads/0. No such file exists, so the answer is false.
set_handout_meta( '0' );
check( 'article: meta "0" gives false (recorded, no file named 0)', vance_hub_article_is_download( 4905 ) === false );

// Recorded: ' ' is not '', so file_exists() runs on assets/downloads/ .
// No such file exists, so the answer is false.
set_handout_meta( ' ' );
check( 'article: meta " " gives false (recorded, no file named space)', vance_hub_article_is_download( 4905 ) === false );

// Worth knowing: file_exists() also accepts a directory. The value '.' points
// at assets/downloads/., which is the folder itself, so this returns true.
set_handout_meta( '.' );
check( 'article: meta "." gives true today, because file_exists() accepts the folder (worth knowing)', vance_hub_article_is_download( 4905 ) === true );

// Worth knowing: the meta is joined onto the folder path with no check for
// "..". This value reaches theme/functions.php, which exists, so it is true.
set_handout_meta( '../../functions.php' );
check( 'article: a meta value with ".." reaches a file outside the folder today (worth knowing)', vance_hub_article_is_download( 4905 ) === true );

clear_meta();

/* ---- 2. vance_render_patient_download_hero() ------------------------------- */
section( '2. vance_render_patient_download_hero()' );

set_handout_meta( $REAL_PDF );
$H = render_hero();
check( 'hero: a real handout prints the hero', $H !== '' );
check( 'hero: the download link points at the real handout', strpos( $H, 'href="https://example.test/wp-content/themes/vance-health-hub/assets/downloads/' . $REAL_PDF . '" download' ) !== false );

set_handout_meta( 'no-such-handout.pdf' );
check( 'hero: a meta value with no file prints nothing', render_hero() === '' );

set_handout_meta( '' );
check( 'hero: an empty meta value prints nothing', render_hero() === '' );

clear_meta();
check( 'hero: a post with no meta key prints nothing', render_hero() === '' );

// Recorded: '0' is not '', so the shared helper reaches file_exists() on
// assets/downloads/0. (Before the merge the hero skipped '0' without touching
// the disk; only a file literally named 0 would now change the answer.)
// No such file exists, so nothing is printed.
set_handout_meta( '0' );
check( 'hero: meta "0" prints nothing (recorded, no file named 0)', render_hero() === '' );

// Recorded: ' ' is truthy, so file_exists() runs on assets/downloads/ .
// No such file exists, so nothing is printed.
set_handout_meta( ' ' );
check( 'hero: meta " " prints nothing (recorded, no file named space)', render_hero() === '' );

// Worth knowing: same as the article check. The folder itself passes, so the
// hero prints with a link to the folder.
set_handout_meta( '.' );
check( 'hero: meta "." prints a hero today, because file_exists() accepts the folder (worth knowing)', render_hero() !== '' );

clear_meta();

/* ---- 3. single.php: source check only ------------------------------------- */
section( '3. single.php lookup (source check, not rendered)' );

$SINGLE = file_get_contents( $THEME . '/single.php' );
check( 'single.php: reads the _vpd_pdf_file meta key (the URL still needs it)', strpos( $SINGLE, "'_vpd_pdf_file'" ) !== false );
check( 'single.php: asks the shared helper vance_patient_download_is_handout()', strpos( $SINGLE, 'vance_patient_download_is_handout(' ) !== false );
check( 'single.php: no longer calls file_exists() itself', strpos( $SINGLE, 'file_exists(' ) === false );
check( 'single.php: does not depend on hub-article.php (backout-safe)', strpos( $SINGLE, 'vance_hub_article_is_download' ) === false );
check( 'single.php: the gate variable is still $vpd_is_download_post', strpos( $SINGLE, '$vpd_is_download_post' ) !== false );

/* ---- 3b. the shared helper and its callers -------------------------------- */
section( '3b. shared helper and its callers (source check)' );

check( 'helper: vance_patient_download_is_handout() is defined', function_exists( 'vance_patient_download_is_handout' ) );
$HERO_SRC    = file_get_contents( $THEME . '/inc/patient-download-hero.php' );
$ARTICLE_SRC = file_get_contents( $THEME . '/inc/hub-article.php' );
check( 'helper: the hero asks vance_patient_download_is_handout()', strpos( $HERO_SRC, 'vance_patient_download_is_handout( $post_id )' ) !== false );
check( 'helper: hub-article.php asks vance_patient_download_is_handout()', strpos( $ARTICLE_SRC, 'return vance_patient_download_is_handout( $post_id );' ) !== false );
check( 'helper: hub-article.php no longer calls file_exists() on the meta', strpos( $ARTICLE_SRC, "'_vpd_pdf_file'" ) === false );

/* ---- 4. the stricter fourth copy exists, nothing more --------------------- */
section( '4. visitor-popups copy (existence only)' );

$POPUPS = file_get_contents( $THEME . '/inc/visitor-popups.php' );
check( 'visitor-popups: vance_guide_popup_guide() is still defined', strpos( $POPUPS, 'function vance_guide_popup_guide(' ) !== false );

/* ===================================================================== */
echo "\n";
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK - $PASS checks passed.\n";
