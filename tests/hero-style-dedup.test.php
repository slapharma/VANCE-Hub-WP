<?php
/**
 * Characterization tests for two duplicated code groups, written BEFORE the
 * refactorer merges them. They pin what the code does today, so the merge
 * must keep every assertion green.
 *
 *   Group 7  page-about.php and page-contact-us.php each defined a copy of the
 *            same style helper inside the template. Both copies now live in
 *            inc/page-hero-spotlight.php as vance_page_style_overrides(). The
 *            literal assertions below are unchanged; they are run against
 *            the one function for both names.
 *
 *   Group 12 inc/hero-spotlight.php      vance_render_hero_spotlight()
 *            inc/page-hero-spotlight.php vance_render_page_hero_spotlight()
 *            Both build the same --vhh-hs-* style attribute. Rendered through
 *            their public entry points and compared with exact strings.
 *
 * RETARGETING AFTER THE MERGE: only the block marked RETARGET below should
 * need editing. If the merged function moves to a new file, change the file
 * constant and the function name there. Nothing else in this file names a
 * function.
 *
 * No WordPress needed. Stubs are hand-written, as in hero-render.test.php.
 */

define( 'ABSPATH', true );

$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';
$GLOBALS['THEME_DIR'] = $THEME;

/* ---- RETARGET: the functions under test -------------------------------- */
// Group 7: both names now point at the one shared function. The equality
// checks in 7.12 and 7.13 compare it with itself, so they are trivially true;
// they stay so the literal assertions still run for both names.
$STYLE_FILE_ABOUT   = $THEME . '/inc/page-hero-spotlight.php';
$STYLE_FILE_CONTACT = $THEME . '/page-contact-us.php';
$FN_STYLE_ABOUT     = 'vance_page_style_overrides';
$FN_STYLE_CONTACT   = 'vance_page_style_overrides';
$FN_RENDER_HOME     = 'vance_render_hero_spotlight';
$FN_RENDER_PAGE     = 'vance_render_page_hero_spotlight';
/* ------------------------------------------------------------------------ */

/* ---- the bags the stubs read ------------------------------------------ */
// get_theme_mod() (plain) reads MODS. vance_get_theme_mod() reads VMODS.
// Group 7 must only ever see MODS, so a merge that switches it to the
// vance_ reader fails here.
$GLOBALS['MODS']  = array();
$GLOBALS['VMODS'] = array();

function set_mods( array $m )  { $GLOBALS['MODS']  = $m; }
function set_vmods( array $m ) { $GLOBALS['VMODS'] = $m; }

/* ---- WordPress stubs --------------------------------------------------- */
function get_theme_mod( $key, $default = '' ) {
	return array_key_exists( $key, $GLOBALS['MODS'] ) ? $GLOBALS['MODS'][ $key ] : $default;
}
function vance_get_theme_mod( $key, $default = '' ) {
	return array_key_exists( $key, $GLOBALS['VMODS'] ) ? $GLOBALS['VMODS'][ $key ] : $default;
}
function get_template_directory() { return $GLOBALS['THEME_DIR']; }
function get_template_directory_uri() { return 'https://example.test/wp-content/themes/vance-health-hub'; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function get_page_by_path( $slug ) { return null; }
function get_permalink( $p ) { return 'https://example.test/' . $p . '/'; }
function get_search_query() { return ''; }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr_e( $t, $d = '' ) { echo esc_attr( $t ); }
function esc_html_e( $t, $d = '' ) { echo esc_html( $t ); }
function esc_html__( $t, $d = '' ) { return esc_html( $t ); }
function wp_kses_post( $t ) { return (string) $t; }
function __( $t, $d = '' ) { return $t; }
function _e( $t, $d = '' ) { echo $t; }
function _n( $s, $p, $n, $d = '' ) { return $n === 1 ? $s : $p; }
function sanitize_hex_color( $c ) { return $c; }
function absint( $n ) { return abs( (int) $n ); }
function add_action( $tag, $cb, $prio = 10, $args = 1 ) {}
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {}
function apply_filters( $tag, $value ) { return $value; }
function wp_unslash( $v ) { return $v; }
function add_query_arg( $k, $v, $url ) {
	return $url . ( strpos( $url, '?' ) === false ? '?' : '&' ) . $k . '=' . rawurlencode( $v );
}

/* ---- load the real source ---------------------------------------------- */
// Both the group 7 and group 12 functions come from these two files. The
// group 7 helper is no longer lifted out of a template: it is loaded here.
require_once $THEME . '/inc/hero-spotlight.php';
require_once $THEME . '/inc/page-hero-spotlight.php';

/* ---- tiny assertion runner (same shape as hero-render.test.php) -------- */
$PASS = 0; $FAIL = 0;
function check( $name, $got, $want = true ) {
	global $PASS, $FAIL;
	$ok = ( $want === true ) ? ( $got === true ) : ( $got === $want );
	if ( $ok ) { $PASS++; echo "  ok   $name\n"; }
	else {
		$FAIL++;
		echo "  FAIL $name\n";
		echo "       expected: " . var_export( $want, true ) . "\n";
		echo "       got     : " . var_export( $got, true ) . "\n";
	}
}

/* =======================================================================
 * GROUP 7 - vance_page_style_overrides() (both names, see RETARGET above)
 * ======================================================================= */

echo "\n=== GROUP 7. Section style helpers (about and contact) ===\n";

// 7.0 The helper is defined once, in the shared file, and neither template
// still carries its own copy. A second copy would be a fatal redeclaration.
check( '7.0a vance_page_style_overrides() is defined once, in inc/page-hero-spotlight.php',
	function_exists( $FN_STYLE_ABOUT ) && substr_count( file_get_contents( $STYLE_FILE_ABOUT ), 'function vance_page_style_overrides(' ) === 1 );
check( '7.0b neither template still defines a vance_get_style_* helper',
	strpos( file_get_contents( $THEME . '/page-about.php' ), 'function vance_get_style_' ) === false
	&& strpos( file_get_contents( $STYLE_FILE_CONTACT ), 'function vance_get_style_' ) === false );

// 7.1 Normal case: every key saved, one exact result from each function.
set_mods( array(
	'sec_bg'          => '#0A1929',
	'sec_title_color' => '#FFFFFF',
	'sec_title_size'  => '32',
	'sec_text_color'  => '#1F2937',
	'sec_text_size'   => '18',
	'sec_tag_bg'      => '#008080',
	'sec_tag_color'   => '#FFFFFF',
) );
$mix_want = array(
	'section' => 'background:#0A1929;',
	'title'   => 'color:#FFFFFF !important;font-size:32px !important;',
	'text'    => 'color:#1F2937 !important;font-size:18px !important;',
	'tag'     => 'background:#008080 !important;color:#FFFFFF !important;',
);
check( 'about: full set of saved values gives the exact four strings',
	$FN_STYLE_ABOUT( 'sec' ), $mix_want );
check( 'contact: full set of saved values gives the exact four strings',
	$FN_STYLE_CONTACT( 'sec' ), $mix_want );

// 7.2 Bare number size gets px and the !important rule.
set_mods( array( 'sec_title_size' => '40' ) );
$bare_want = array( 'section' => '', 'title' => 'font-size:40px !important;', 'text' => '', 'tag' => '' );
check( 'about: bare number title size 40 becomes font-size:40px !important;',
	$FN_STYLE_ABOUT( 'sec' ), $bare_want );
check( 'contact: bare number title size 40 becomes font-size:40px !important;',
	$FN_STYLE_CONTACT( 'sec' ), $bare_want );

// 7.3 Bare integer (not a string) for the text size.
set_mods( array( 'sec_text_size' => 36 ) );
$int_want = array( 'section' => '', 'title' => '', 'text' => 'font-size:36px !important;', 'tag' => '' );
check( 'about: integer text size 36 becomes font-size:36px !important;',
	$FN_STYLE_ABOUT( 'sec' ), $int_want );
check( 'contact: integer text size 36 becomes font-size:36px !important;',
	$FN_STYLE_CONTACT( 'sec' ), $int_want );

// 7.4 Decimal bare number keeps its decimal and gets px.
set_mods( array( 'sec_title_size' => '1.5' ) );
check( 'about: decimal bare size 1.5 becomes font-size:1.5px !important;',
	$FN_STYLE_ABOUT( 'sec' )['title'], 'font-size:1.5px !important;' );
check( 'contact: decimal bare size 1.5 becomes font-size:1.5px !important;',
	$FN_STYLE_CONTACT( 'sec' )['title'], 'font-size:1.5px !important;' );

// 7.5 A size with a unit is kept exactly as typed.
set_mods( array( 'sec_title_size' => '2.5rem' ) );
check( 'about: size with rem unit is kept as 2.5rem',
	$FN_STYLE_ABOUT( 'sec' )['title'], 'font-size:2.5rem !important;' );
check( 'contact: size with rem unit is kept as 2.5rem',
	$FN_STYLE_CONTACT( 'sec' )['title'], 'font-size:2.5rem !important;' );

// 7.6 A size that already ends in px does not get a second px.
set_mods( array( 'sec_text_size' => '12px' ) );
check( 'about: size 12px is kept without a second px',
	$FN_STYLE_ABOUT( 'sec' )['text'], 'font-size:12px !important;' );
check( 'contact: size 12px is kept without a second px',
	$FN_STYLE_CONTACT( 'sec' )['text'], 'font-size:12px !important;' );

// 7.7 Zero is falsy, so a zero size prints nothing (current behaviour).
set_mods( array( 'sec_title_size' => '0' ) );
check( 'about: size "0" prints no font-size rule',
	$FN_STYLE_ABOUT( 'sec' )['title'], '' );
check( 'contact: size "0" prints no font-size rule',
	$FN_STYLE_CONTACT( 'sec' )['title'], '' );

// 7.8 Nothing saved and no default: four empty strings, in key order.
set_mods( array() );
$empty_want = array( 'section' => '', 'title' => '', 'text' => '', 'tag' => '' );
check( 'about: nothing saved and no default gives four empty strings',
	$FN_STYLE_ABOUT( 'sec' ), $empty_want );
check( 'contact: nothing saved and no default gives four empty strings',
	$FN_STYLE_CONTACT( 'sec' ), $empty_want );

// 7.9 Nothing saved, but a default background is passed in.
set_mods( array() );
check( 'about: unset background uses the default passed in',
	$FN_STYLE_ABOUT( 'sec', '#FFFFFF' )['section'], 'background:#FFFFFF;' );
check( 'contact: unset background uses the default passed in',
	$FN_STYLE_CONTACT( 'sec', '#FFFFFF' )['section'], 'background:#FFFFFF;' );

// 7.10 A saved background wins over the default passed in.
set_mods( array( 'sec_bg' => '#0A1929' ) );
check( 'about: saved background overrides the default',
	$FN_STYLE_ABOUT( 'sec', '#FFFFFF' )['section'], 'background:#0A1929;' );
check( 'contact: saved background overrides the default',
	$FN_STYLE_CONTACT( 'sec', '#FFFFFF' )['section'], 'background:#0A1929;' );

// 7.11 Key order is part of the contract: section, title, text, tag.
set_mods( array( 'sec_bg' => '#0A1929' ) );
check( 'about: returns keys in the order section, title, text, tag',
	implode( ',', array_keys( $FN_STYLE_ABOUT( 'sec' ) ) ), 'section,title,text,tag' );
check( 'contact: returns keys in the order section, title, text, tag',
	implode( ',', array_keys( $FN_STYLE_CONTACT( 'sec' ) ) ), 'section,title,text,tag' );

// 7.12 The two names agree on the same input, for the full mix. After the
// merge both names are the same function, so this is trivially true. Kept on
// purpose: it still runs the full mix through both call paths.
set_mods( array(
	'sec_bg'          => '#0A1929',
	'sec_title_color' => '#FFFFFF',
	'sec_title_size'  => '32',
	'sec_text_color'  => '#1F2937',
	'sec_text_size'   => '18',
	'sec_tag_bg'      => '#008080',
	'sec_tag_color'   => '#FFFFFF',
) );
check( 'about and contact return equal arrays for the full mix',
	$FN_STYLE_ABOUT( 'sec' ) === $FN_STYLE_CONTACT( 'sec' ) );

// 7.13 The two names agree on empty input too (trivially true after the merge, see 7.12).
set_mods( array() );
check( 'about and contact return equal arrays when nothing is saved',
	$FN_STYLE_ABOUT( 'sec', '#FFFFFF' ) === $FN_STYLE_CONTACT( 'sec', '#FFFFFF' ) );

// 7.14 Reads the plain get_theme_mod() bag only. A value that sits only in
// the vance_get_theme_mod() bag must not reach the output.
set_mods( array() );
set_vmods( array( 'sec_title_size' => '40' ) );
check( 'about: ignores a value that is only in the vance_ bag',
	$FN_STYLE_ABOUT( 'sec' )['title'], '' );
check( 'contact: ignores a value that is only in the vance_ bag',
	$FN_STYLE_CONTACT( 'sec' )['title'], '' );
set_vmods( array() );

/* =======================================================================
 * GROUP 12 - the spotlight hero style attribute (home and page renderers)
 * ======================================================================= */

echo "\n=== GROUP 12. Spotlight hero style attribute (home and page) ===\n";

// 12.0 The --vhh-hs-* string is built in one place only, across both renderers.
// Each renderer calls vance_hero_spotlight_style_attr(), which holds the sprintf.
check( '12.0 the --vhh-hs-* sprintf appears once across the two hero files',
	substr_count( file_get_contents( $THEME . '/inc/hero-spotlight.php' ), '--vhh-hs-from: %1' )
	+ substr_count( file_get_contents( $THEME . '/inc/page-hero-spotlight.php' ), '--vhh-hs-from: %1' ) === 1 );

function render_home() {
	ob_start();
	$FN = $GLOBALS['FN_RENDER_HOME'];
	$FN();
	return ob_get_clean();
}
function render_page( $page ) {
	ob_start();
	$FN = $GLOBALS['FN_RENDER_PAGE'];
	$FN( $page );
	return ob_get_clean();
}

// The fixed input, as vance_get_theme_mod() keys for the home hero.
$HOME_MODS = array(
	'vance_hero_spotlight_image'          => 'https://example.test/hero.webp',
	'vance_hero_spotlight_bg_from'        => '#102030',
	'vance_hero_spotlight_bg_to'          => '#AABBCC',
	'vance_hero_spotlight_title_color'    => '#123456',
	'vance_hero_spotlight_intro_color'    => '#654321',
	'vance_hero_spotlight_btn1_bg_color'  => '#ABCDEF',
	'vance_hero_spotlight_btn1_text_color'=> '#000000',
	'vance_hero_spotlight_btn1_hover_bg'  => '#111111',
	'vance_hero_spotlight_card_bg_color'  => '#EEEEEE',
	'vance_hero_spotlight_btn1_link'      => 'https://example.test/one/',
	'vance_hero_spotlight_btn2_link'      => 'https://example.test/two/',
);

// The same fixed input, under the page hero's own key prefix for 'about'.
$ABOUT_MODS = array(
	'vance_about_hero_spot_image'          => 'https://example.test/hero.webp',
	'vance_about_hero_spot_bg_from'        => '#102030',
	'vance_about_hero_spot_bg_to'          => '#AABBCC',
	'vance_about_hero_spot_title_color'    => '#123456',
	'vance_about_hero_spot_intro_color'    => '#654321',
	'vance_about_hero_spot_btn1_bg_color'  => '#ABCDEF',
	'vance_about_hero_spot_btn1_text_color'=> '#000000',
	'vance_about_hero_spot_btn1_hover_bg'  => '#111111',
	'vance_about_hero_spot_card_bg_color'  => '#EEEEEE',
	'vance_about_hero_spot_btn1_link'      => 'https://example.test/one/',
	'vance_about_hero_spot_btn2_link'      => 'https://example.test/two/',
);

// The exact style value for the fixed input above. bg_from #102030 is
// 16, 32, 48. bg_to #AABBCC is 170, 187, 204.
$STYLE_FIXED = '--vhh-hs-from: #102030; --vhh-hs-to: #AABBCC; --vhh-hs-from-rgb: 16, 32, 48; --vhh-hs-to-rgb: 170, 187, 204; --vhh-hs-title: #123456; --vhh-hs-intro: #654321; --vhh-hs-cta-bg: #ABCDEF; --vhh-hs-cta-fg: #000000; --vhh-hs-cta-hover: #111111; --vhh-hs-card-bg: #EEEEEE;';

// 12.1 Home renderer: exact style attribute for the fixed input.
set_vmods( $HOME_MODS );
$home_html = render_home();
check( 'home: style attribute is the exact fixed string',
	strpos( $home_html, 'style="' . $STYLE_FIXED . '"' ) !== false );

// 12.2 Page renderer (about): the same exact style attribute.
set_vmods( $ABOUT_MODS );
$page_html = render_page( 'about' );
check( 'page (about): style attribute is the exact fixed string',
	strpos( $page_html, 'style="' . $STYLE_FIXED . '"' ) !== false );

// 12.3 Home renderer: changing bg_from changes only its rgb triple.
$home_changed = $HOME_MODS;
$home_changed['vance_hero_spotlight_bg_from'] = '#000000';
set_vmods( $home_changed );
$home_html2 = render_home();
check( 'home: bg_from #000000 gives from-rgb 0, 0, 0 and leaves to-rgb alone',
	strpos( $home_html2, '--vhh-hs-from-rgb: 0, 0, 0; --vhh-hs-to-rgb: 170, 187, 204;' ) !== false );
check( 'home: bg_from change makes the style attribute differ from the fixed string',
	strpos( $home_html2, 'style="' . $STYLE_FIXED . '"' ) === false );

// 12.4 Page renderer (about): changing bg_from changes only its rgb triple.
$about_changed = $ABOUT_MODS;
$about_changed['vance_about_hero_spot_bg_from'] = '#000000';
set_vmods( $about_changed );
$page_html2 = render_page( 'about' );
check( 'page (about): bg_from #000000 gives from-rgb 0, 0, 0 and leaves to-rgb alone',
	strpos( $page_html2, '--vhh-hs-from-rgb: 0, 0, 0; --vhh-hs-to-rgb: 170, 187, 204;' ) !== false );

// 12.5 Home renderer: an unparseable bg_from falls back to the home literal.
$home_bad = $HOME_MODS;
$home_bad['vance_hero_spotlight_bg_from'] = 'nope';
set_vmods( $home_bad );
check( 'home: unparseable bg_from falls back to from-rgb 236, 245, 245',
	strpos( render_home(), '--vhh-hs-from-rgb: 236, 245, 245;' ) !== false );

// 12.6 Page renderer (about): an unparseable bg_from falls back to its literal.
$about_bad = $ABOUT_MODS;
$about_bad['vance_about_hero_spot_bg_from'] = 'nope';
set_vmods( $about_bad );
check( 'page (about): unparseable bg_from falls back to from-rgb 236, 245, 245',
	strpos( render_page( 'about' ), '--vhh-hs-from-rgb: 236, 245, 245;' ) !== false );

set_vmods( array() );

echo "\n" . str_repeat( '-', 58 ) . "\n";
echo "  PASSED $PASS   FAILED $FAIL\n";
exit( $FAIL === 0 ? 0 : 1 );
