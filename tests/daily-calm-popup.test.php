<?php
/**
 * Tests for wp-content/themes/vance-health-hub/inc/daily-calm-popup.php: the
 * "play Daily Calm" card for visitors who are not signed in.
 *
 * Plain PHP. Nothing here loads WordPress. The file is included with stubs for
 * the WordPress functions it calls. The stubs record what the code asked for
 * (the script it enqueued, the hooks it added, the markup it printed), so each
 * check reads an effect, not only a return value.
 *
 * WHAT IS COVERED
 *   1  off by default: no option, and the option stored as "0", print nothing and
 *      enqueue nothing; stored "1" turns it on
 *   2  signed-in users and the Customizer preview never see the card
 *   3  the allow list: the home page, a post, a recipe, a category and the
 *      gastro-meal-planner page; not another page, another post type, a tag
 *      archive, the blog index or a page with no match
 *   4  the markup: one hidden dialog, the "Play now" link with utm_source=popup
 *      and no other utm value, the "Not now" button, the text of the card
 *   5  the script: enqueued only on allowed pages, in the footer, with its file
 *      version; the two hooks are registered
 *   6  contract with assets/js/daily-calm-popup.js: the id and the close
 *      attribute the script looks for are in the markup, and the storage key
 *      matches
 *
 * Run: php tests/daily-calm-popup.test.php   (exits 1 when any check fails)
 */

define( 'ABSPATH', true );
date_default_timezone_set( 'UTC' );

$ROOT    = dirname( __DIR__ );
$THEME   = $ROOT . '/wp-content/themes/vance-health-hub';
$SUT     = $THEME . '/inc/daily-calm-popup.php';
$JS_FILE = $THEME . '/assets/js/daily-calm-popup.js';

/* ---- state the stubs read and write ---------------------------------------- */

$GLOBALS['OPT']       = array(); // option name => stored value.
$GLOBALS['CTX']       = array(); // what the page is: see ctx_reset().
$GLOBALS['ENQUEUED']  = array(); // each wp_enqueue_script() call.
$GLOBALS['ACTIONS']   = array(); // each add_action() call: hook => callback.

function ctx_reset() {
	$GLOBALS['CTX'] = array(
		'logged_in'  => false,
		'preview'    => false,
		'front'      => false,
		'singular'   => '',   // post type of the single view, '' when not singular.
		'page_slug'  => '',   // slug of the queried page, '' when none.
		'category'   => false,
	);
}

function state_reset() {
	$GLOBALS['OPT']      = array();
	$GLOBALS['ENQUEUED'] = array();
	ctx_reset();
}

/* ---- WordPress stubs -------------------------------------------------------- */

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['OPT'] ) ? $GLOBALS['OPT'][ $name ] : $default;
}
function vance_is_tool_embed() { return ! empty( $GLOBALS['dc_embed'] ); }
function is_user_logged_in() {
	return (bool) $GLOBALS['CTX']['logged_in'];
}
function is_customize_preview() {
	return (bool) $GLOBALS['CTX']['preview'];
}
function is_front_page() {
	return (bool) $GLOBALS['CTX']['front'];
}
// WordPress: true when the single view's post type is one of the given types.
function is_singular( $post_types = '' ) {
	$types = is_array( $post_types ) ? $post_types : array( $post_types );
	return '' !== $GLOBALS['CTX']['singular'] && in_array( $GLOBALS['CTX']['singular'], $types, true );
}
// WordPress: true when the queried page has the given slug.
function is_page( $slug = '' ) {
	return '' !== $GLOBALS['CTX']['page_slug'] && $GLOBALS['CTX']['page_slug'] === $slug;
}
function is_category() {
	return (bool) $GLOBALS['CTX']['category'];
}
function get_template_directory() {
	return $GLOBALS['THEME_DIR'];
}
function get_template_directory_uri() {
	return 'https://example.test/wp-content/themes/vance-health-hub';
}
function home_url( $path = '' ) {
	return 'https://example.test' . $path;
}
function add_query_arg( $key, $value = null, $url = '' ) {
	$sep = false === strpos( $url, '?' ) ? '?' : '&';
	return $url . $sep . http_build_query( array( $key => $value ), '', '&', PHP_QUERY_RFC3986 );
}
function esc_url( $url ) {
	return $url;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	$GLOBALS['ENQUEUED'][] = array( 'handle' => $handle, 'src' => $src, 'ver' => $ver, 'in_footer' => $in_footer, 'deps' => $deps );
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['ACTIONS'][ $hook ] = array( 'callback' => $callback, 'priority' => $priority );
}

$GLOBALS['THEME_DIR'] = $THEME;
require $SUT;

/* ---- runner and helpers ----------------------------------------------------- */

$RESULTS = array();
function check( $name, $ok ) {
	global $RESULTS;
	$RESULTS[] = array( 'name' => $name, 'ok' => (bool) $ok );
}

// Set the page the visitor is looking at.
function on_home() {
	$GLOBALS['CTX']['front'] = true;
}
function on_post() {
	$GLOBALS['CTX']['singular'] = 'post';
}
function on_recipe() {
	$GLOBALS['CTX']['singular'] = 'vance_recipe';
}
function on_category() {
	$GLOBALS['CTX']['category'] = true;
}
function on_meal_planner() {
	$GLOBALS['CTX']['singular'] = 'page';
	$GLOBALS['CTX']['page_slug'] = 'gastro-meal-planner';
}
function on_other_page( $slug ) {
	$GLOBALS['CTX']['singular'] = 'page';
	$GLOBALS['CTX']['page_slug'] = $slug;
}
function switch_on() {
	$GLOBALS['OPT']['vance_dc_popup_on'] = '1';
}

// What vance_dc_popup_markup() prints for the current state.
function markup() {
	ob_start();
	vance_dc_popup_markup();
	return ob_get_clean();
}

/* ===================================================================== */
/* 1. Off by default                                                      */
/* ===================================================================== */

state_reset();
switch_on();
on_meal_planner();
$GLOBALS['dc_embed'] = true;
check( 'tool window: the meal planner inside the tool modal gets no card', false === vance_dc_popup_here() );
$GLOBALS['dc_embed'] = false;
check( 'tool window: the same page outside the modal does (negative control)', true === vance_dc_popup_here() );

state_reset();
on_home();
check( 'off by default: no option stored, the home page gets no card', false === vance_dc_popup_here() );
check( 'off by default: the markup is empty on the home page', '' === markup() );

state_reset();
on_post();
$GLOBALS['OPT']['vance_dc_popup_on'] = '0';
check( 'off: stored "0" gives no card on a post', false === vance_dc_popup_here() );
check( 'off: stored "0" prints nothing', '' === markup() );

state_reset();
on_home();
$GLOBALS['OPT']['vance_dc_popup_on'] = 'yes';
check( 'off: only the exact value "1" switches it on (stored "yes" stays off)', false === vance_dc_popup_here() );

state_reset();
on_home();
switch_on();
check( 'on: stored "1" shows the card on the home page (negative control for the checks above)', true === vance_dc_popup_here() );
check( 'on: stored "1" prints the card on the home page', '' !== markup() );

state_reset();
switch_on();
on_home();
vance_dc_popup_assets();
check( 'the script loads after the site popup scheduler', array( 'vance-popups' ) === $GLOBALS['ENQUEUED'][0]['deps'] );

/* ===================================================================== */
/* 2. Signed-in users and the Customizer preview never see it             */
/* ===================================================================== */

state_reset();
switch_on();
on_home();
$GLOBALS['CTX']['logged_in'] = true;
check( 'signed in: a member on the home page gets no card', false === vance_dc_popup_here() );
check( 'signed in: a member gets no markup', '' === markup() );

state_reset();
switch_on();
on_post();
$GLOBALS['CTX']['logged_in'] = true;
check( 'signed in: a member on an article gets no card', false === vance_dc_popup_here() );

state_reset();
switch_on();
on_home();
$GLOBALS['CTX']['preview'] = true;
check( 'customizer: the preview gets no card, even for a visitor on the home page', false === vance_dc_popup_here() );
check( 'customizer: the preview prints no markup', '' === markup() );

state_reset();
switch_on();
on_home();
check( 'customizer: the same page outside the preview does get the card (negative control)', true === vance_dc_popup_here() );

/* ===================================================================== */
/* 3. Allow list                                                          */
/* ===================================================================== */

state_reset();
switch_on();
on_home();
check( 'allow list: the home page is allowed', true === vance_dc_popup_here() );

state_reset();
switch_on();
on_post();
check( 'allow list: a single post is allowed', true === vance_dc_popup_here() );

state_reset();
switch_on();
on_recipe();
check( 'allow list: a single recipe is allowed', true === vance_dc_popup_here() );

state_reset();
switch_on();
on_category();
check( 'allow list: a category archive is allowed', true === vance_dc_popup_here() );

state_reset();
switch_on();
on_meal_planner();
check( 'allow list: the gastro-meal-planner page is allowed', true === vance_dc_popup_here() );

state_reset();
switch_on();
on_other_page( 'about-us' );
check( 'allow list: another page (about-us) is refused', false === vance_dc_popup_here() );
check( 'allow list: another page prints no markup', '' === markup() );

state_reset();
switch_on();
on_other_page( 'gastro-meal-planner-old' );
check( 'allow list: a page whose slug only starts with the allowed one is refused', false === vance_dc_popup_here() );

state_reset();
switch_on();
$GLOBALS['CTX']['singular'] = 'attachment';
check( 'allow list: an attachment page is refused', false === vance_dc_popup_here() );

state_reset();
switch_on();
$GLOBALS['CTX']['singular'] = 'vance_hub_card';
check( 'allow list: an unlisted custom post type is refused', false === vance_dc_popup_here() );

state_reset();
switch_on();
$GLOBALS['CTX']['singular'] = 'post_extra';
check( 'allow list: a type that only starts with "post" is refused (exact match, not a prefix)', false === vance_dc_popup_here() );

state_reset();
switch_on();
check( 'allow list: a search, 404 or tag page with no match is refused', false === vance_dc_popup_here() );

/* ===================================================================== */
/* 4. Markup                                                              */
/* ===================================================================== */

state_reset();
switch_on();
on_home();
$HTML = markup();
check( 'markup: exactly one popup element is printed', 1 === substr_count( $HTML, 'id="vdc-pop"' ) );
check( 'markup: the popup starts hidden (the script shows it)', 1 === preg_match( '/^<aside id="vdc-pop" hidden /', $HTML ) );
check( 'markup: the popup is a dialog with a label', false !== strpos( $HTML, 'role="dialog" aria-label="Daily Calm game"' ) );
check( 'markup: the popup has the card text', false !== strpos( $HTML, 'Can you clear today&#039;s maze?' ) || false !== strpos( $HTML, "Can you clear today's maze?" ) );
check( 'markup: the play link goes to /play/ with utm_source=popup', 1 === preg_match( '/<a href="https:\/\/example\.test\/play\/\?utm_source=popup" [^>]*>Play now<\/a>/', $HTML ) );
check( 'markup: the only link in the card carries utm_source=popup (no hub or article value)', 1 === substr_count( $HTML, '<a ' ) && false === strpos( $HTML, 'utm_source=hub' ) && false === strpos( $HTML, 'utm_source=article' ) );
check( 'markup: the "Not now" button has the close attribute the script looks for', 1 === preg_match( '/<button type="button" data-vdc-close [^>]*>Not now<\/button>/', $HTML ) );

state_reset();
switch_on();
on_post();
check( 'markup: an article prints the same card, with the same link', 1 === substr_count( markup(), 'href="https://example.test/play/?utm_source=popup"' ) );

/* ===================================================================== */
/* 5. Script and hooks                                                    */
/* ===================================================================== */

state_reset();
switch_on();
on_home();
vance_dc_popup_assets();
check( 'script: one script is enqueued on an allowed page', 1 === count( $GLOBALS['ENQUEUED'] ) );
$SCRIPT = $GLOBALS['ENQUEUED'][0];
check( 'script: the handle is vance-dc-popup', 'vance-dc-popup' === $SCRIPT['handle'] );
check( 'script: the source is the theme file assets/js/daily-calm-popup.js', 'https://example.test/wp-content/themes/vance-health-hub/assets/js/daily-calm-popup.js' === $SCRIPT['src'] );
check( 'script: the version is the file time (a number, not the fallback string)', is_int( $SCRIPT['ver'] ) && $SCRIPT['ver'] > 0 );
check( 'script: it loads in the footer', true === $SCRIPT['in_footer'] );

state_reset();
switch_on();
on_other_page( 'about-us' );
vance_dc_popup_assets();
check( 'script: nothing is enqueued on a page outside the allow list', array() === $GLOBALS['ENQUEUED'] );

state_reset();
switch_on();
on_home();
$GLOBALS['CTX']['logged_in'] = true;
vance_dc_popup_assets();
check( 'script: nothing is enqueued for a signed-in member', array() === $GLOBALS['ENQUEUED'] );

check( 'hook: the script is added to wp_enqueue_scripts', isset( $GLOBALS['ACTIONS']['wp_enqueue_scripts'] ) && 'vance_dc_popup_assets' === $GLOBALS['ACTIONS']['wp_enqueue_scripts']['callback'] );
check( 'hook: the card is printed on wp_footer', isset( $GLOBALS['ACTIONS']['wp_footer'] ) && 'vance_dc_popup_markup' === $GLOBALS['ACTIONS']['wp_footer']['callback'] );

/* ===================================================================== */
/* 6. Contract with the script                                            */
/* ===================================================================== */

$JS = file_get_contents( $JS_FILE );
check( 'contract: the script looks up the element by the id the markup prints', false !== strpos( $JS, "getElementById('vdc-pop')" ) );
check( 'contract: the script finds the close button by the attribute the markup prints', false !== strpos( $JS, "querySelector('[data-vdc-close]')" ) );
check( 'contract: the storage key is the one the script reads', false !== strpos( $JS, "KEY = 'vance_dc_pop'" ) );

/* ---- report ----------------------------------------------------------------- */

$failed = array_filter( $RESULTS, function ( $r ) {
	return ! $r['ok'];
} );
foreach ( $RESULTS as $r ) {
	echo ( $r['ok'] ? 'ok - ' : 'not ok - ' ) . $r['name'] . "\n";
}
echo "\n";
if ( $failed ) {
	echo 'FAIL - ' . count( $failed ) . ' of ' . count( $RESULTS ) . " checks failed.\n";
	exit( 1 );
}
echo 'OK - ' . count( $RESULTS ) . " checks passed.\n";
exit( 0 );
