<?php
/**
 * Tests for inc/hub-admin.php: the read-only VanceHubClub admin screen.
 *
 * Same shape as hub-layout.test.php: WordPress stubs, a bag of globals the stubs
 * read, check() lines, and exit 1 on any failure. Nothing here loads WordPress.
 *
 * The screen only reads. Its switch defaults must equal the Customizer
 * registrations, so this suite runs the real register functions against a
 * stub customizer and compares. hub-layout.php, hub-article.php,
 * hub-dashboard-features.php and hub-admin.php are all loaded for real.
 *
 * WHAT IS COVERED
 *   1  defaults: each switch default equals the registered default; each switch
 *      mod is a setting in the VanceHubClub section it belongs to
 *   2  status: an unsaved mod gives the default; saved true/false/'1'/''/0 give
 *      on/off; a default-true switch saved false reads Off; no mutation of the mods
 *   3  the menu: parent, capability, slug, callback, hook and priority
 *   4  preview links: home always; article only when a published post exists;
 *      dashboard only when the page exists; vhh_layout=hub on each; a false
 *      permalink leaves its link out; the Customizer panel and section addresses
 *   5  render: no output without manage_options; escaping of labels and URLs;
 *      On/Off matches the status; the layout line matches vance_hub_saved_layout()
 *   6  the Customizer: section vance_home_layout is section 1 of vance_hub_panel
 *
 * The row numbers in sections 2 and 7 follow the order of
 * vance_hub_customizer_switches() in inc/hub-layout.php.
 */

define( 'ABSPATH', true );
define( 'HOUR_IN_SECONDS', 3600 );
date_default_timezone_set( 'UTC' );

$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';

/* ---- state the stubs read; every section resets it first ------------------- */

$GLOBALS['HOOKS'] = array();

function reset_admin_state() {
	$GLOBALS['MODS']              = array();
	$GLOBALS['CAPS']              = array();
	$GLOBALS['PUBLISHED']         = array();
	$GLOBALS['PERMALINKS']        = array();
	$GLOBALS['CURRENT_PERMALINK'] = 'https://example.test/current/';
	$GLOBALS['DASH_PAGE']         = null;
	$GLOBALS['GET_POSTS_ARGS']    = null;
	$GLOBALS['SUBMENU_CALLS']     = array();
	$GLOBALS['I18N']              = array();
}

function arrange_admin( array $mods, array $caps ) {
	reset_admin_state();
	$GLOBALS['MODS'] = $mods;
	$GLOBALS['CAPS'] = $caps;
}

reset_admin_state();

/* ---- error handling: a notice in the code under test is a failure, not a pass */

set_error_handler( function ( $no, $str, $file, $line ) {
	if ( ! ( error_reporting() & $no ) ) {
		return false;
	}
	throw new ErrorException( $str, 0, $no, $file, $line );
} );

/* ---- WordPress stubs ------------------------------------------------------ */

function __( $text, $domain = '' ) {
	// A test can swap a label for one with markup in it, to prove the screen escapes it.
	return array_key_exists( $text, $GLOBALS['I18N'] ) ? $GLOBALS['I18N'][ $text ] : $text;
}
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false ); }
function esc_url( $url ) {
	// Mirrors the part of WordPress esc_url() that matters here: a scheme outside
	// the allowlist is dropped and the attribute is left empty.
	$url = (string) $url;
	if ( preg_match( '#^([a-z][a-z0-9+.\-]*):#i', $url, $m ) && ! in_array( strtolower( $m[1] ), array( 'http', 'https', 'mailto', 'tel' ), true ) ) {
		return '';
	}
	return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8', false );
}
function esc_html_e( $text, $domain = '' ) { echo esc_html( $text ); }
function esc_attr_e( $text, $domain = '' ) { echo esc_attr( $text ); }
function current_user_can( $cap ) { return ! empty( $GLOBALS['CAPS'][ $cap ] ); }
function vance_get_theme_mod( $key, $default = '' ) {
	return array_key_exists( $key, $GLOBALS['MODS'] ) ? $GLOBALS['MODS'][ $key ] : $default;
}
function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['HOOKS'][ $tag ][ $priority ][] = $callback;
	return true;
}
function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	return add_action( $tag, $callback, $priority, $accepted_args );
}
function add_submenu_page( $parent, $page_title, $menu_title, $capability, $menu_slug, $callback = '', $position = null ) {
	$GLOBALS['SUBMENU_CALLS'][] = array(
		'parent'     => $parent,
		'page_title' => $page_title,
		'menu_title' => $menu_title,
		'capability' => $capability,
		'menu_slug'  => $menu_slug,
		'callback'   => $callback,
	);
	return 'toplevel_page_' . $menu_slug;
}
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function home_url( $path = '/' ) { return 'https://example.test' . $path; }
function add_query_arg( $key, $value = null, $url = '' ) {
	// Both WordPress forms: (key, value, url) and (array of pairs, url).
	if ( is_array( $key ) ) {
		$pairs = $key;
		$url   = $value;
	} else {
		$pairs = array( $key => $value );
	}
	$parts = array();
	foreach ( $pairs as $k => $v ) {
		$parts[] = rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v );
	}
	return $url . ( strpos( $url, '?' ) === false ? '?' : '&' ) . implode( '&', $parts );
}
function get_posts( $args ) {
	$GLOBALS['GET_POSTS_ARGS'] = $args;
	return array_slice( $GLOBALS['PUBLISHED'], 0, (int) $args['posts_per_page'] );
}
function get_page_by_path( $slug ) {
	return 'dashboard' === $slug ? $GLOBALS['DASH_PAGE'] : null;
}
function get_permalink( $post = 0 ) {
	// WordPress: an empty post argument means the current post, not false.
	if ( is_object( $post ) ) {
		$id = (int) $post->ID;
	} elseif ( is_int( $post ) && $post > 0 ) {
		$id = $post;
	} else {
		return $GLOBALS['CURRENT_PERMALINK'];
	}
	return array_key_exists( $id, $GLOBALS['PERMALINKS'] ) ? $GLOBALS['PERMALINKS'][ $id ] : false;
}

// The go-live line of the screen (inc/hub-golive.php) needs the site zone and the date formats.
// The site zone is Europe/London, a zone that is not UTC, so a wrong zone shows.
function wp_timezone() { return new DateTimeZone( 'Europe/London' ); }
function wp_timezone_string() { return 'Europe/London'; }
function get_option( $key, $default = false ) {
	$options = array( 'date_format' => 'j F Y', 'time_format' => 'H:i' );
	return array_key_exists( $key, $options ) ? $options[ $key ] : $default;
}
function wp_date( $format, $timestamp = null, $timezone = null ) {
	$date = new DateTimeImmutable( '@' . ( null === $timestamp ? time() : (int) $timestamp ) );
	return $date->setTimezone( $timezone instanceof DateTimeZone ? $timezone : wp_timezone() )->format( $format );
}
function is_customize_preview() { return false; }

/** Stand-in for WP_Customize_Manager: records what each register function adds. */
class HubAdminCustomizeFake {
	public $panels   = array();
	public $sections = array();
	public $settings = array();
	public $controls = array();
	public function add_panel( $id, $args = array() ) { $this->panels[ $id ] = $args; }
	public function add_section( $id, $args = array() ) { $this->sections[ $id ] = $args; }
	public function add_setting( $id, $args = array() ) { $this->settings[ $id ] = $args; }
	public function add_control( $id, $args = array() ) { $this->controls[ $id ] = $args; }
}

/* ---- load the code under test and the register functions it mirrors ------- */

require_once $THEME . '/inc/hub-layout.php';
require_once $THEME . '/inc/hub-home-settings.php';
require_once $THEME . '/inc/hub-golive.php';
require_once $THEME . '/inc/patient-download-hero.php';
require_once $THEME . '/inc/hub-article.php';
require_once $THEME . '/inc/hub-dashboard-features.php';
require_once $THEME . '/inc/hub-tool-result.php';
require_once $THEME . '/inc/hub-header.php';
require_once $THEME . '/inc/hub-admin.php';
require_once $THEME . '/inc/hub-community.php';
require_once $THEME . '/inc/hub-community-settings.php';

/* Row order in vance_hub_admin_status(), as the tests index it. */
// 0 header, 1 member bar, 2 articles, 3 Try this now prompt, 4 survey result, 5 dashboard home, 6 tab look,
// 7 member no, 8 chart, 9 community hub, 10 weekly poll, 11 check-in, 12 flare plan.
// (The promo, sections and more switches were rows 0 to 2 before the block order replaced them.)

/** The full status text the screen prints for one switch label ("On", "Off", "Off (master switch is off)"), or 'missing'. */
function switch_cell( $html, $escaped_label ) {
	$pattern = '/<td>' . preg_quote( $escaped_label, '/' ) . '<\/td>\s*<td><strong>([^<]*)<\/strong><\/td>/';
	return preg_match( $pattern, $html, $m ) ? $m[1] : 'missing';
}

/** The output of vance_hub_admin_render(). */
function render_screen() {
	ob_start();
	vance_hub_admin_render();
	return ob_get_clean();
}

/* ===================================================================== */

$PASS = 0; $FAIL = array();
function check( $label, $cond ) {
	global $PASS, $FAIL;
	if ( $cond ) { $PASS++; return; }
	$FAIL[] = $label;
}
function section( $t ) { echo "\n-- $t\n"; }

/* The registered defaults, from the real register functions. */
$WC = new HubAdminCustomizeFake();
vance_hub_customize_register( $WC );
vance_hub_article_customize_register( $WC );
vance_hub_dash_features_customize( $WC );
vance_hub_tool_result_customize_register( $WC );
vance_hub_header_customize_register( $WC );
vance_hub_community_customize_register( $WC );
vance_hub_community_settings_customize_register( $WC );

/* ---- 1. defaults equal the Customizer registrations ----------------------- */
section( '1. Switch defaults against the Customizer registrations' );

$ROWS = array_column( vance_hub_admin_switches(), 'default', 'mod' );

check( 'switches: the screen lists exactly thirteen switches', count( vance_hub_admin_switches() ) === 13 );
check( 'defaults: the weekly poll and the Try this now prompt equal their registered defaults, and are on by default', isset( $ROWS['vance_hub_community_poll'], $ROWS['vance_hub_article_prompt'], $WC->settings['vance_hub_community_poll']['default'], $WC->settings['vance_hub_article_prompt']['default'] ) && $ROWS['vance_hub_community_poll'] === $WC->settings['vance_hub_community_poll']['default'] && $ROWS['vance_hub_article_prompt'] === $WC->settings['vance_hub_article_prompt']['default'] && true === $ROWS['vance_hub_community_poll'] && true === $ROWS['vance_hub_article_prompt'] );
check( 'registered: the weekly poll is a checkbox in section vance_hub_sec_community and the prompt a checkbox in section vance_hub_sec_pages', isset( $WC->controls['vance_hub_community_poll'], $WC->controls['vance_hub_article_prompt'] ) && $WC->controls['vance_hub_community_poll']['section'] === 'vance_hub_sec_community' && $WC->controls['vance_hub_community_poll']['type'] === 'checkbox' && $WC->controls['vance_hub_article_prompt']['section'] === 'vance_hub_sec_pages' && $WC->controls['vance_hub_article_prompt']['type'] === 'checkbox' );
check( 'defaults: vance_hub_community equals its registered default', isset( $ROWS['vance_hub_community'], $WC->settings['vance_hub_community']['default'] ) && $ROWS['vance_hub_community'] === $WC->settings['vance_hub_community']['default'] );
check( 'defaults: vance_hub_community is on by default', isset( $ROWS['vance_hub_community'] ) && true === $ROWS['vance_hub_community'] );
check( 'registered: vance_hub_community is a checkbox in section vance_hub_sec_community', isset( $WC->settings['vance_hub_community'], $WC->controls['vance_hub_community'] ) && $WC->controls['vance_hub_community']['section'] === 'vance_hub_sec_community' && $WC->controls['vance_hub_community']['type'] === 'checkbox' );
check( 'defaults: vance_hub_dashboard_tabs equals its registered default', isset( $ROWS['vance_hub_dashboard_tabs'], $WC->settings['vance_hub_dashboard_tabs']['default'] ) && $ROWS['vance_hub_dashboard_tabs'] === $WC->settings['vance_hub_dashboard_tabs']['default'] );
check( 'defaults: vance_hub_dashboard_tabs is on by default', isset( $ROWS['vance_hub_dashboard_tabs'] ) && true === $ROWS['vance_hub_dashboard_tabs'] );
check( 'registered: vance_hub_dashboard_tabs is a checkbox in section vance_hub_sec_dashboard with the checkbox sanitiser', isset( $WC->settings['vance_hub_dashboard_tabs'], $WC->controls['vance_hub_dashboard_tabs'] ) && $WC->controls['vance_hub_dashboard_tabs']['section'] === 'vance_hub_sec_dashboard' && $WC->controls['vance_hub_dashboard_tabs']['type'] === 'checkbox' && $WC->settings['vance_hub_dashboard_tabs']['sanitize_callback'] === 'vance_hub_sanitize_checkbox' );
check( 'registered: vance_hub_dashboard_tabs has the agreed label', isset( $WC->controls['vance_hub_dashboard_tabs'] ) && $WC->controls['vance_hub_dashboard_tabs']['label'] === 'Use the VanceHubClub look on every tab' );
check( 'defaults: vance_hub_tool_result equals its registered default', isset( $ROWS['vance_hub_tool_result'], $WC->settings['vance_hub_tool_result']['default'] ) && $ROWS['vance_hub_tool_result'] === $WC->settings['vance_hub_tool_result']['default'] );
check( 'registered: vance_hub_tool_result is a setting in section vance_hub_sec_pages', isset( $WC->settings['vance_hub_tool_result'], $WC->controls['vance_hub_tool_result'] ) && $WC->controls['vance_hub_tool_result']['section'] === 'vance_hub_sec_pages' );
check( 'defaults: the retired promo, sections and more switches are not rows on the screen any more', ! isset( $ROWS['vance_hub_show_promo'] ) && ! isset( $ROWS['vance_hub_show_sections'] ) && ! isset( $ROWS['vance_hub_show_more'] ) );
check( 'defaults: the retired switches keep their setting, default on (so a saved value stays valid)', true === $WC->settings['vance_hub_show_promo']['default'] && true === $WC->settings['vance_hub_show_sections']['default'] && true === $WC->settings['vance_hub_show_more']['default'] );
check( 'defaults: vance_hub_articles equals its registered default', isset( $ROWS['vance_hub_articles'], $WC->settings['vance_hub_articles']['default'] ) && $ROWS['vance_hub_articles'] === $WC->settings['vance_hub_articles']['default'] );
check( 'defaults: vance_hub_show_dashboard equals its registered default', isset( $ROWS['vance_hub_show_dashboard'], $WC->settings['vance_hub_show_dashboard']['default'] ) && $ROWS['vance_hub_show_dashboard'] === $WC->settings['vance_hub_show_dashboard']['default'] );
check( 'defaults: vance_hub_dash_member_no equals its registered default', isset( $ROWS['vance_hub_dash_member_no'], $WC->settings['vance_hub_dash_member_no']['default'] ) && $ROWS['vance_hub_dash_member_no'] === $WC->settings['vance_hub_dash_member_no']['default'] );
check( 'defaults: vance_hub_dash_chart equals its registered default', isset( $ROWS['vance_hub_dash_chart'], $WC->settings['vance_hub_dash_chart']['default'] ) && $ROWS['vance_hub_dash_chart'] === $WC->settings['vance_hub_dash_chart']['default'] );
check( 'defaults: vance_hub_dash_checkin equals its registered default', isset( $ROWS['vance_hub_dash_checkin'], $WC->settings['vance_hub_dash_checkin']['default'] ) && $ROWS['vance_hub_dash_checkin'] === $WC->settings['vance_hub_dash_checkin']['default'] );

check( 'registered: vance_hub_show_promo, vance_hub_show_sections and vance_hub_show_more are settings with no control', isset( $WC->settings['vance_hub_show_promo'], $WC->settings['vance_hub_show_sections'], $WC->settings['vance_hub_show_more'] ) && ! isset( $WC->controls['vance_hub_show_promo'] ) && ! isset( $WC->controls['vance_hub_show_sections'] ) && ! isset( $WC->controls['vance_hub_show_more'] ) );
check( 'registered: vance_hub_articles is a setting in section vance_hub_sec_pages', isset( $WC->settings['vance_hub_articles'], $WC->controls['vance_hub_articles'] ) && $WC->controls['vance_hub_articles']['section'] === 'vance_hub_sec_pages' );
check( 'registered: vance_hub_show_dashboard is a setting in section vance_hub_sec_dashboard', isset( $WC->settings['vance_hub_show_dashboard'], $WC->controls['vance_hub_show_dashboard'] ) && $WC->controls['vance_hub_show_dashboard']['section'] === 'vance_hub_sec_dashboard' );
check( 'registered: vance_hub_dash_member_no is a setting in section vance_hub_sec_dashboard', isset( $WC->settings['vance_hub_dash_member_no'], $WC->controls['vance_hub_dash_member_no'] ) && $WC->controls['vance_hub_dash_member_no']['section'] === 'vance_hub_sec_dashboard' );
check( 'registered: vance_hub_dash_chart is a setting in section vance_hub_sec_dashboard', isset( $WC->settings['vance_hub_dash_chart'], $WC->controls['vance_hub_dash_chart'] ) && $WC->controls['vance_hub_dash_chart']['section'] === 'vance_hub_sec_dashboard' );
check( 'registered: vance_hub_dash_checkin is a setting in section vance_hub_sec_checkin', isset( $WC->settings['vance_hub_dash_checkin'], $WC->controls['vance_hub_dash_checkin'] ) && $WC->controls['vance_hub_dash_checkin']['section'] === 'vance_hub_sec_checkin' );
check( 'defaults: vance_hub_header equals its registered default', isset( $ROWS['vance_hub_header'], $WC->settings['vance_hub_header']['default'] ) && $ROWS['vance_hub_header'] === $WC->settings['vance_hub_header']['default'] );
check( 'registered: vance_hub_header is a setting in section vance_hub_sec_header', isset( $WC->settings['vance_hub_header'], $WC->controls['vance_hub_header'] ) && $WC->controls['vance_hub_header']['section'] === 'vance_hub_sec_header' );

/* ---- 2. status: saved values and defaults --------------------------------- */
section( '2. Status: saved values and defaults' );

arrange_admin( array(), array() );
$ST = vance_hub_admin_status();
check( 'status: one row per switch (thirteen)', count( $ST ) === 13 );
check( 'status: the member bar switch is row 1, right after the header, and is on by default', isset( $ST[1] ) && $ST[1]['label'] === 'Show the member bar' && $ST[1]['on'] === true );
check( 'status: the Try this now prompt switch is row 3, right after the article layout, and is on by default', isset( $ST[3] ) && $ST[3]['label'] === 'Show the Try this now prompt' && $ST[3]['on'] === true );
check( 'status: the tab-look switch is row 6 and is on by default', isset( $ST[6] ) && $ST[6]['label'] === 'Use the VanceHubClub look on every tab' && $ST[6]['on'] === true );
check( 'status: the survey result switch is row 4 and is on by default', isset( $ST[4] ) && $ST[4]['label'] === 'Show the Self-Assessment result page' && $ST[4]['on'] === true );
check( 'status: the site header switch is row 0 and is on by default', isset( $ST[0] ) && $ST[0]['label'] === 'Use the VanceHubClub header' && $ST[0]['on'] === true );
check( 'status: row 9 is "Turn on the Community hub" and is on by default', isset( $ST[9] ) && $ST[9]['label'] === 'Turn on the Community hub' && $ST[9]['on'] === true );
check( 'status: row 10 is "Show the weekly poll", right after the Community hub, and is on by default', isset( $ST[10] ) && $ST[10]['label'] === 'Show the weekly poll' && $ST[10]['on'] === true );
check( 'status: with the master switch classic, a default-on row is not live', isset( $ST[9] ) && $ST[9]['live'] === false );
check( 'status: the flare plan switch is the last row', ! isset( $ST[13] ) && 12 === max( array_keys( $ST ) ) && isset( $ST[12] ) && $ST[12]['label'] === 'Show the flare plan' );
check( 'status: row 0 is the header switch, in display order (the home switches are gone)', isset( $ST[0] ) && $ST[0]['label'] === 'Use the VanceHubClub header' );
check( 'status: an unsaved default-true switch reads On', isset( $ST[0] ) && $ST[0]['on'] === true );
check( 'status: an unsaved article switch reads On (its default is on)', isset( $ST[2] ) && $ST[2]['on'] === true );
check( 'status: an unsaved dashboard switch reads On (its default is on)', isset( $ST[5] ) && $ST[5]['label'] === 'Use the VanceHubClub dashboard home' && $ST[5]['on'] === true );
check( 'status: an unsaved check-in switch reads Off (health data, default off)', isset( $ST[11] ) && $ST[11]['label'] === 'Show the daily check-in' && $ST[11]['on'] === false );
check( 'status: an unsaved flare plan switch (row 12) reads Off (health data, default off)', isset( $ST[12] ) && $ST[12]['label'] === 'Show the flare plan' && $ST[12]['on'] === false );

// The checkbox-sanitiser checks below used the promo switch (row 0) before it was retired. They now use the header switch, also a default-true checkbox in row 0.
arrange_admin( array( 'vance_hub_header' => true ), array() );
$ST = vance_hub_admin_status();
check( 'status: header saved true reads On', isset( $ST[0] ) && $ST[0]['on'] === true );

arrange_admin( array( 'vance_hub_header' => false ), array() );
$ST = vance_hub_admin_status();
check( 'status: header saved false reads Off (a default-true switch turned off)', isset( $ST[0] ) && $ST[0]['on'] === false );

arrange_admin( array( 'vance_hub_header' => '1' ), array() );
$ST = vance_hub_admin_status();
check( 'status: header saved the string "1" reads On', isset( $ST[0] ) && $ST[0]['on'] === true );

arrange_admin( array( 'vance_hub_header' => '' ), array() );
$ST = vance_hub_admin_status();
check( 'status: header saved the empty string (an unticked box) reads Off', isset( $ST[0] ) && $ST[0]['on'] === false );

arrange_admin( array( 'vance_hub_header' => '0' ), array() );
$ST = vance_hub_admin_status();
check( 'status: header saved the string "0" reads Off', isset( $ST[0] ) && $ST[0]['on'] === false );

arrange_admin( array( 'vance_hub_header' => 0 ), array() );
$ST = vance_hub_admin_status();
check( 'status: header saved the integer 0 reads Off', isset( $ST[0] ) && $ST[0]['on'] === false );

arrange_admin( array( 'vance_home_layout' => 'hub', 'vance_hub_articles' => '1' ), array() );
$ST = vance_hub_admin_status();
check( 'status: articles saved "1" reads On (a default-true switch kept on)', isset( $ST[2] ) && $ST[2]['on'] === true );

arrange_admin( array( 'vance_home_layout' => 'hub', 'vance_hub_show_dashboard' => true ), array() );
$ST = vance_hub_admin_status();
check( 'status: dashboard saved true reads On', isset( $ST[5] ) && $ST[5]['label'] === 'Use the VanceHubClub dashboard home' && $ST[5]['on'] === true );

arrange_admin( array( 'vance_hub_header' => array( '1' ) ), array() );
$ST = vance_hub_admin_status();
check( 'status: an array saved in a switch does not throw and reads Off', isset( $ST[0] ) && $ST[0]['on'] === false );

arrange_admin( array( 'vance_hub_header' => '0' ), array() );
vance_hub_admin_status();
check( 'status: reading the switches does not change the saved mods', $GLOBALS['MODS'] === array( 'vance_hub_header' => '0' ) );

arrange_admin( array( 'vance_hub_show_promo' => false, 'vance_hub_show_sections' => false, 'vance_hub_show_more' => false ), array() );
check( 'status: the retired switches saved off do not add a row or change a row', count( vance_hub_admin_status() ) === 13 && vance_hub_admin_status()[0]['on'] === true );

/* ---- 3. the menu item ----------------------------------------------------- */
section( '3. The admin menu item' );

arrange_admin( array(), array() );
vance_hub_admin_menu();
check( 'menu: exactly one submenu page is added', count( $GLOBALS['SUBMENU_CALLS'] ) === 1 );
$MENU = isset( $GLOBALS['SUBMENU_CALLS'][0] ) ? $GLOBALS['SUBMENU_CALLS'][0] : array();
check( 'menu: the parent is vance-content-hub', isset( $MENU['parent'] ) && $MENU['parent'] === 'vance-content-hub' );
check( 'menu: the capability is manage_options', isset( $MENU['capability'] ) && $MENU['capability'] === 'manage_options' );
check( 'menu: the slug is vance-hub-club', isset( $MENU['menu_slug'] ) && $MENU['menu_slug'] === 'vance-hub-club' );
check( 'menu: the callback is vance_hub_admin_render', isset( $MENU['callback'] ) && $MENU['callback'] === 'vance_hub_admin_render' );
check( 'menu: the callback is a function that exists', isset( $MENU['callback'] ) && function_exists( $MENU['callback'] ) );
check( 'menu: the menu title is Vance Club Layout', isset( $MENU['menu_title'] ) && $MENU['menu_title'] === 'Vance Club Layout' );
check( 'menu: the page title is Vance Club Layout', isset( $MENU['page_title'] ) && $MENU['page_title'] === 'Vance Club Layout' );
check( 'menu: vance_hub_admin_menu is hooked to admin_menu at priority 1000', isset( $GLOBALS['HOOKS']['admin_menu'][1000] ) && in_array( 'vance_hub_admin_menu', $GLOBALS['HOOKS']['admin_menu'][1000], true ) );
check( 'menu: the hook is not at priority 999, where the parent menu is added', ! isset( $GLOBALS['HOOKS']['admin_menu'][999] ) );

/* ---- 4. preview links ----------------------------------------------------- */
section( '4. Preview links' );

arrange_admin( array(), array() );
$LINKS = vance_hub_admin_preview_links();
check( 'preview: with no published post and no dashboard, only the home link is listed', count( $LINKS ) === 1 );
check( 'preview: the home link label is Home page', isset( $LINKS[0] ) && $LINKS[0]['label'] === 'Home page' );
check( 'preview: the home link is the home address with vhh_layout=hub', isset( $LINKS[0] ) && $LINKS[0]['url'] === 'https://example.test/?vhh_layout=hub' );
check( 'preview: the article query asks for published posts only', isset( $GLOBALS['GET_POSTS_ARGS']['post_status'] ) && $GLOBALS['GET_POSTS_ARGS']['post_status'] === 'publish' );
check( 'preview: the article query asks for posts, not pages', isset( $GLOBALS['GET_POSTS_ARGS']['post_type'] ) && $GLOBALS['GET_POSTS_ARGS']['post_type'] === 'post' );

arrange_admin( array(), array() );
$GLOBALS['PUBLISHED']  = array( 42 );
$GLOBALS['PERMALINKS'] = array( 42 => 'https://example.test/p/42/' );
$LINKS = vance_hub_admin_preview_links();
check( 'preview: a published post adds the article link', count( $LINKS ) === 2 );
check( 'preview: the article link label is Newest article', isset( $LINKS[1] ) && $LINKS[1]['label'] === 'Newest article' );
check( 'preview: the article link carries vhh_layout=hub', isset( $LINKS[1] ) && $LINKS[1]['url'] === 'https://example.test/p/42/?vhh_layout=hub' );

arrange_admin( array(), array() );
$GLOBALS['DASH_PAGE']  = (object) array( 'ID' => 77 );
$GLOBALS['PERMALINKS'] = array( 77 => 'https://example.test/dashboard/' );
$LINKS = vance_hub_admin_preview_links();
check( 'preview: an existing dashboard page adds the dashboard link', count( $LINKS ) === 2 );
check( 'preview: the dashboard link label is Member dashboard', isset( $LINKS[1] ) && $LINKS[1]['label'] === 'Member dashboard' );
check( 'preview: the dashboard link carries vhh_layout=hub', isset( $LINKS[1] ) && $LINKS[1]['url'] === 'https://example.test/dashboard/?vhh_layout=hub' );

arrange_admin( array(), array() );
$GLOBALS['PUBLISHED']  = array( 42 );
$GLOBALS['DASH_PAGE']  = (object) array( 'ID' => 77 );
$GLOBALS['PERMALINKS'] = array( 42 => 'https://example.test/p/42/', 77 => 'https://example.test/dashboard/' );
$LINKS = vance_hub_admin_preview_links();
check( 'preview: with a post and a dashboard, all three links are listed', count( $LINKS ) === 3 );
check( 'preview: the home link is first', isset( $LINKS[0] ) && $LINKS[0]['label'] === 'Home page' );
check( 'preview: the article link is second', isset( $LINKS[1] ) && $LINKS[1]['label'] === 'Newest article' );
check( 'preview: the dashboard link is third', isset( $LINKS[2] ) && $LINKS[2]['label'] === 'Member dashboard' );
check( 'preview: the article link holds vhh_layout=hub', isset( $LINKS[1] ) && strpos( $LINKS[1]['url'], 'vhh_layout=hub' ) !== false );
check( 'preview: the dashboard link holds vhh_layout=hub', isset( $LINKS[2] ) && strpos( $LINKS[2]['url'], 'vhh_layout=hub' ) !== false );

arrange_admin( array(), array() );
$GLOBALS['PUBLISHED']  = array( 42 );
$GLOBALS['DASH_PAGE']  = null;
$GLOBALS['PERMALINKS'] = array( 42 => 'https://example.test/p/42/' );
$LINKS = vance_hub_admin_preview_links();
check( 'preview: a missing dashboard page adds no dashboard link (two links, not three)', count( $LINKS ) === 2 );
check( 'preview: a missing dashboard page leaves no Member dashboard label', isset( $LINKS[1] ) && $LINKS[1]['label'] === 'Newest article' );

arrange_admin( array(), array() );
$GLOBALS['PUBLISHED']  = array( 42 );
$GLOBALS['PERMALINKS'] = array( 42 => false );
$LINKS = vance_hub_admin_preview_links();
check( 'preview: a false article permalink leaves the article link out', count( $LINKS ) === 1 );

arrange_admin( array(), array() );
$GLOBALS['DASH_PAGE']  = (object) array( 'ID' => 77 );
$GLOBALS['PERMALINKS'] = array( 77 => false );
$LINKS = vance_hub_admin_preview_links();
check( 'preview: a false dashboard permalink leaves the dashboard link out', count( $LINKS ) === 1 );

arrange_admin( array(), array() );
check( 'preview: the Customizer address opens the VanceHubClub panel', vance_hub_admin_customizer_url() === 'https://example.test/wp-admin/customize.php?autofocus%5Bpanel%5D=vance_hub_panel' );
check( 'preview: the section address opens the named section', vance_hub_admin_section_url( 'vance_hub_sec_flare' ) === 'https://example.test/wp-admin/customize.php?autofocus%5Bsection%5D=vance_hub_sec_flare' );

/* ---- 5. render ------------------------------------------------------------ */
section( '5. Render: capability, escaping, On/Off, layout line' );

arrange_admin( array(), array() );
check( 'render: a user with no capability gets no output', render_screen() === '' );

arrange_admin( array(), array( 'edit_theme_options' => true ) );
check( 'render: a user who can edit the theme but not manage_options gets no output', render_screen() === '' );

arrange_admin( array(), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'render: a user with manage_options gets the screen heading', strpos( $OUT, '<h1>Vance Club Layout</h1>' ) !== false );

arrange_admin( array( 'vance_hub_header' => false, 'vance_home_layout' => 'hub', 'vance_hub_articles' => '1' ), array( 'manage_options' => true ) );
$OUT = render_screen();
$ST  = vance_hub_admin_status();
check( 'render: the header row reads Off, as the status does', switch_cell( $OUT, 'Use the VanceHubClub header' ) === 'Off' && $ST[0]['on'] === false );
check( 'render: the article row reads On, as the status does', switch_cell( $OUT, 'Use the VanceHubClub article layout' ) === 'On' && $ST[2]['on'] === true );
check( 'render: the retired promo, sections and more rows are not on the screen', switch_cell( $OUT, 'Show the promo block' ) === 'missing' && switch_cell( $OUT, 'Show &quot;Latest by section&quot;' ) === 'missing' && switch_cell( $OUT, 'Show &quot;More to read&quot;' ) === 'missing' );
check( 'render: the dashboard row reads On by default under the master switch, as the status does', switch_cell( $OUT, 'Use the VanceHubClub dashboard home' ) === 'On' && $ST[5]['on'] === true );
check( 'render: the member number row reads On by default under the master switch, as the status does', switch_cell( $OUT, 'Show the member number' ) === 'On' && $ST[7]['on'] === true );
check( 'render: the Community hub row reads On by default under the master switch, as the status does', switch_cell( $OUT, 'Turn on the Community hub' ) === 'On' && $ST[9]['on'] === true );
check( 'render: the weekly poll row reads On by default under the master switch, as the status does', switch_cell( $OUT, 'Show the weekly poll' ) === 'On' && $ST[10]['on'] === true );
check( 'render: the Try this now prompt row reads On by default under the master switch, as the status does', switch_cell( $OUT, 'Show the Try this now prompt' ) === 'On' && $ST[3]['on'] === true );
check( 'render: the check-in row reads Off, its own default is off', switch_cell( $OUT, 'Show the daily check-in' ) === 'Off' && $ST[11]['on'] === false );

// The "Home page blocks" line above the groups.
arrange_admin( array(), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'blocks line: with nothing saved every block is listed in default order, none hidden', strpos( $OUT, 'Home page blocks:' ) !== false && strpos( $OUT, '<strong>Tools, Inside the Hub, Conditions, Community and recipes, Promo block, From the library, Latest by section, More to read, Join block</strong>' ) !== false && strpos( $OUT, '(hidden:' ) === false );
check( 'blocks line: it comes above the first switch group', strpos( $OUT, 'Home page blocks:' ) < strpos( $OUT, 'Header and member bar' ) );
check( 'blocks line: it links to the blocks section', strpos( $OUT, 'autofocus%5Bsection%5D=vance_hub_sec_home"' ) !== false );

arrange_admin( array( 'vance_hub_block_order' => 'join,tools' ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'blocks line: a saved order lists the blocks that are on, in order', strpos( $OUT, '<strong>Join block, Tools</strong>' ) !== false );
check( 'blocks line: the hidden blocks are listed after "(hidden:"', strpos( $OUT, '(hidden: Inside the Hub, Conditions, Community and recipes, Promo block, From the library, Latest by section, More to read)' ) !== false );

arrange_admin( array( 'vance_hub_show_promo' => false ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'blocks line: a retired switch saved off shows its block as hidden (nothing saved for the order)', strpos( $OUT, '(hidden: Promo block)' ) !== false && strpos( $OUT, 'Community and recipes, From the library' ) !== false );

arrange_admin( array( 'vance_hub_block_order' => '' ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'blocks line: a saved empty order shows "none" and hides all nine', strpos( $OUT, '<strong>none</strong>' ) !== false && strpos( $OUT, '(hidden: Tools, Inside the Hub, Conditions, Community and recipes, Promo block, From the library, Latest by section, More to read, Join block)' ) !== false );

arrange_admin( array(), array( 'manage_options' => true ) );
$GLOBALS['I18N'] = array( 'Tools' => '<i>x</i>' );
$OUT = render_screen();
check( 'blocks line: a block label with markup is escaped', strpos( $OUT, '<i>x</i>' ) === false && strpos( $OUT, '&lt;i&gt;x&lt;/i&gt;' ) !== false );

arrange_admin( array( 'vance_home_layout' => 'hub', 'vance_hub_community' => true ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'render: the Community hub row reads On once the switch is saved on', switch_cell( $OUT, 'Turn on the Community hub' ) === 'On' );

arrange_admin( array( 'vance_home_layout' => 'hub' ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'render: the master line says "VanceHubClub: on" when the saved layout is hub', strpos( $OUT, '<strong>VanceHubClub: on</strong>' ) !== false && vance_hub_saved_layout() === 'hub' );

arrange_admin( array(), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'render: the master line says every part is off when nothing is saved', strpos( $OUT, '<strong>VanceHealthHub (classic): every VanceHubClub part is off</strong>' ) !== false && vance_hub_saved_layout() === 'classic' );

arrange_admin( array( 'vance_home_layout' => 'junk' ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'render: a garbage saved layout shows the classic master line, matching vance_hub_saved_layout()', strpos( $OUT, '<strong>VanceHealthHub (classic): every VanceHubClub part is off</strong>' ) !== false && vance_hub_saved_layout() === 'classic' );

arrange_admin( array( 'vance_home_layout' => 'HUB' ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'render: a saved layout in upper case shows "VanceHubClub: on", matching vance_hub_saved_layout()', strpos( $OUT, '<strong>VanceHubClub: on</strong>' ) !== false && vance_hub_saved_layout() === 'hub' );

arrange_admin( array(), array( 'manage_options' => true ) );
$GLOBALS['I18N']       = array( 'Newest article' => '<b>bold</b>' );
$GLOBALS['PUBLISHED']  = array( 42 );
$GLOBALS['PERMALINKS'] = array( 42 => 'https://example.test/p/42/' );
$OUT = render_screen();
check( 'escape: a preview label with markup is escaped, not raw', strpos( $OUT, '&lt;b&gt;bold&lt;/b&gt;' ) !== false );
check( 'escape: a preview label with markup does not reach the HTML raw', strpos( $OUT, '<b>bold</b>' ) === false );

arrange_admin( array(), array( 'manage_options' => true ) );
$GLOBALS['PUBLISHED']  = array( 42 );
$GLOBALS['PERMALINKS'] = array( 42 => 'https://example.test/p/"><img src=x onerror=alert(1)>/' );
$OUT = render_screen();
check( 'escape: an article URL with markup does not break out of its href', strpos( $OUT, '<img src=x' ) === false );
check( 'escape: an article URL with markup keeps its quote encoded', strpos( $OUT, '&quot;&gt;&lt;img' ) !== false );

arrange_admin( array(), array( 'manage_options' => true ) );
$GLOBALS['DASH_PAGE']  = (object) array( 'ID' => 77 );
$GLOBALS['PERMALINKS'] = array( 77 => 'javascript:alert(1)' );
$OUT = render_screen();
check( 'escape: a javascript: dashboard URL does not reach the HTML', strpos( $OUT, 'javascript:' ) === false );

arrange_admin( array(), array( 'manage_options' => true ) );
$GLOBALS['I18N'] = array( 'Show the daily check-in' => '<script>x</script>' );
$OUT = render_screen();
check( 'escape: a switch label with markup is escaped, not raw', strpos( $OUT, '<script>' ) === false );
check( 'escape: a switch label with markup is shown as text', strpos( $OUT, '&lt;script&gt;x&lt;/script&gt;' ) !== false );

/* ---- 6. the Customizer: section 1 of the VanceHubClub panel ---------------- */
section( '6. The Customizer: section vance_home_layout in vance_hub_panel' );

check( 'panel: vance_hub_panel is registered', isset( $WC->panels['vance_hub_panel'] ) );
check( 'section: vance_home_layout is registered', isset( $WC->sections['vance_home_layout'] ) );
check( 'section: vance_home_layout sits in vance_hub_panel', isset( $WC->sections['vance_home_layout']['panel'] ) && $WC->sections['vance_home_layout']['panel'] === 'vance_hub_panel' );
check( 'section: vance_home_layout is titled "1. On or off"', isset( $WC->sections['vance_home_layout']['title'] ) && $WC->sections['vance_home_layout']['title'] === '1. On or off' );
check( 'section: the home layout radio is still in vance_home_layout', isset( $WC->controls['vance_home_layout']['section'] ) && $WC->controls['vance_home_layout']['section'] === 'vance_home_layout' );

/* ---- 7. master switch: the live value and the three row texts ------------- */
section( '7. Master switch: live values and row texts' );

// Master classic: nothing is live, whatever each part says.
arrange_admin( array(), array( 'manage_options' => true ) );
$ST = vance_hub_admin_status();
check( 'master classic, nothing saved: every row is not live', array_column( $ST, 'live' ) === array_fill( 0, 13, false ) );
check( 'master classic, nothing saved: the article row is on by default but not live', $ST[2]['on'] === true && $ST[2]['live'] === false );

arrange_admin( array( 'vance_hub_articles' => true, 'vance_hub_show_dashboard' => true ), array( 'manage_options' => true ) );
$ST = vance_hub_admin_status();
check( 'master classic, parts saved on: the article row is on but not live', $ST[2]['on'] === true && $ST[2]['live'] === false );
check( 'master classic, parts saved on: the dashboard row is on but not live', $ST[5]['on'] === true && $ST[5]['live'] === false );

// Master hub: a part is live when its own switch is on.
arrange_admin( array( 'vance_home_layout' => 'hub' ), array( 'manage_options' => true ) );
$ST = vance_hub_admin_status();
check( 'master hub, nothing saved: default-on rows are live', $ST[0]['live'] === true && $ST[1]['live'] === true && $ST[2]['live'] === true && $ST[3]['live'] === true && $ST[9]['live'] === true && $ST[10]['live'] === true );
check( 'master hub, nothing saved: the check-in row is not live (its default is off)', $ST[11]['live'] === false );

arrange_admin( array( 'vance_home_layout' => 'hub', 'vance_hub_articles' => false ), array( 'manage_options' => true ) );
$ST = vance_hub_admin_status();
check( 'master hub, article saved off: the article row is not live', $ST[2]['on'] === false && $ST[2]['live'] === false );
check( 'master hub, article saved off: the dashboard row stays live', $ST[5]['live'] === true );

// Live is always on AND master on. A part that is on has live equal to the master.
arrange_admin( array( 'vance_home_layout' => 'hub', 'vance_hub_header' => '0' ), array( 'manage_options' => true ) );
$ST = vance_hub_admin_status();
check( 'master hub, header saved "0": the header row reads not live and not on', $ST[0]['on'] === false && $ST[0]['live'] === false );

// The three row texts on the screen.
arrange_admin( array( 'vance_home_layout' => 'hub' ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'row text: a live part reads "On" (master hub, unsaved default-on)', switch_cell( $OUT, 'Use the VanceHubClub article layout' ) === 'On' );

arrange_admin( array( 'vance_hub_articles' => true ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'row text: a part on but under a classic master reads "Off (master switch is off)"', switch_cell( $OUT, 'Use the VanceHubClub article layout' ) === 'Off (master switch is off)' );

arrange_admin( array( 'vance_home_layout' => 'hub', 'vance_hub_articles' => '0' ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'row text: a part saved off reads "Off" under a hub master', switch_cell( $OUT, 'Use the VanceHubClub article layout' ) === 'Off' );

arrange_admin( array( 'vance_hub_dash_checkin' => false ), array( 'manage_options' => true ) );
$OUT = render_screen();
check( 'row text: a part off under a classic master reads "Off", not the master text', switch_cell( $OUT, 'Show the daily check-in' ) === 'Off' );

section( '8. The go-live line' );

$CAN = array( 'manage_options' => true );

arrange_admin( array(), $CAN );
$OUT = render_screen();
check( 'go-live: no date and no record prints no go-live line', false === strpos( $OUT, 'Go-live' ) && false === strpos( $OUT, 'went live' ) );
check( 'go-live: the helper gives state none and an empty text with nothing saved', vance_hub_admin_golive() === array( 'state' => 'none', 'text' => '' ) );

arrange_admin( array( 'vance_hub_golive_at' => '2099-07-01T09:30' ), $CAN );
$OUT = render_screen();
check( 'go-live: a future date prints "planned for" with the date, the time and the zone name', false !== strpos( $OUT, 'Go-live: planned for 1 July 2099 09:30 (Europe/London).' ) );
check( 'go-live: the planned line has a Change link to section vance_home_layout', 1 === preg_match( '/Europe\/London\)\.\s*<a href="[^"]*autofocus%5Bsection%5D=vance_home_layout">Change<\/a>/', $OUT ) );
check( 'go-live: the planned line sits after the master switch line and before the settings button', strpos( $OUT, 'Master switch' ) < strpos( $OUT, 'Go-live:' ) && strpos( $OUT, 'Go-live:' ) < strpos( $OUT, 'Change VanceHubClub settings' ) );

arrange_admin( array( 'vance_hub_golive_at' => '2099-01-15T09:30' ), $CAN );
check( 'go-live: a winter date shows the same wall-clock time (no summer hour added)', vance_hub_admin_golive( 0 )['text'] === 'Go-live: planned for 15 January 2099 09:30 (Europe/London).' );
check( 'go-live: the helper takes "now": a date that has passed at that time gives state none', vance_hub_admin_golive( gmmktime( 10, 0, 0, 1, 15, 2099 ) )['state'] === 'none' );
check( 'go-live: the helper takes "now": the same date, one minute earlier, gives state planned', vance_hub_admin_golive( gmmktime( 9, 29, 0, 1, 15, 2099 ) )['state'] === 'planned' );

arrange_admin( array( 'vance_hub_golive_at' => '2020-07-01T09:30' ), $CAN );
$OUT = render_screen();
check( 'go-live: a date in the past, with the layout still classic, prints nothing', false === strpos( $OUT, 'Go-live' ) && false === strpos( $OUT, 'went live' ) );

arrange_admin( array( 'vance_hub_golive_at' => '2099-07-01T09:30', 'vance_home_layout' => 'hub' ), $CAN );
$OUT = render_screen();
check( 'go-live: a future date with the layout already hub prints no planned line', false === strpos( $OUT, 'Go-live' ) );

arrange_admin( array( 'vance_home_layout' => 'hub', 'vance_hub_golive_done_at' => gmmktime( 8, 30, 0, 7, 1, 2026 ) ), $CAN );
$OUT = render_screen();
check( 'go-live: layout hub and a record print "went live by schedule" in the site zone (08:30 UTC is 09:30 in London)', false !== strpos( $OUT, 'VanceHubClub went live by schedule on 1 July 2026 09:30.' ) );
check( 'go-live: the went-live line has no Change link', 1 === preg_match( '/went live by schedule on [^<]*\.\s*<\/p>/', $OUT ) );

arrange_admin( array( 'vance_home_layout' => 'classic', 'vance_hub_golive_done_at' => gmmktime( 8, 30, 0, 7, 1, 2026 ) ), $CAN );
$OUT = render_screen();
check( 'go-live: a record with the layout back on classic prints nothing', false === strpos( $OUT, 'went live' ) );

arrange_admin( array( 'vance_home_layout' => 'hub' ), $CAN );
$OUT = render_screen();
check( 'go-live: layout hub with no record prints nothing (a manual switch is not a scheduled one)', false === strpos( $OUT, 'went live' ) );

// Invalid saved dates print no go-live line, on the screen or from the helper.
arrange_admin( array( 'vance_hub_golive_at' => 'garbage' ), $CAN );
$OUT = render_screen();
check( 'go-live: a saved value that is not a date prints no go-live line', false === strpos( $OUT, 'Go-live' ) && false === strpos( $OUT, 'went live' ) );
check( 'go-live: a saved value that is not a date gives state none from the helper', vance_hub_admin_golive( 0 ) === array( 'state' => 'none', 'text' => '' ) );

arrange_admin( array( 'vance_hub_golive_at' => '2026-02-31T10:00' ), $CAN );
$OUT = render_screen();
check( 'go-live: an impossible date (31 February) prints no go-live line', false === strpos( $OUT, 'Go-live' ) );

// Home page blocks: unknown and repeated ids are dropped, and the rest are listed once, in order.
arrange_admin( array( 'vance_hub_block_order' => 'bogus,join,join,tools,nope' ), $CAN );
$OUT = render_screen();
check( 'blocks line: unknown and repeated ids are dropped, the two blocks left are listed in saved order', strpos( $OUT, '<strong>Join block, Tools</strong>' ) !== false );
check( 'blocks line: the seven blocks not printed are listed once each as hidden', strpos( $OUT, '(hidden: Inside the Hub, Conditions, Community and recipes, Promo block, From the library, Latest by section, More to read)' ) !== false );

/* ===================================================================== */
echo "\n";
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK — $PASS checks passed.\n";
