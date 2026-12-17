<?php
/**
 * Tests for inc/hub-popups.php: the member "next step" popup, its frequency
 * and welcome rules, where it may show, its markup, its AJAX record and its
 * Customizer section. Also the static facts it relies on in functions.php.
 *
 * Same shape as hub-dashboard.test.php, and on purpose the SAME stubs: the stub
 * block of hub-layout.test.php (everything before its first $FRONT_PAGE line)
 * is lifted and evaluated. If that block cannot be found, this suite stops with
 * exit 2 rather than passing on nothing.
 *
 * Run:  cd tests && php hub-popups.test.php
 *
 * WHAT IS COVERED
 *   1  vance_member_popup_due: never shown, each period at and just before its
 *      limit, an unknown frequency, a damaged last time
 *   2  vance_member_popup_is_welcome: new, exactly seven days, past seven days,
 *      already shown, another step, empty and zero dates
 *   3  the sanitisers, vance_popup_rest_hours(), vance_popup_path()
 *   4  vance_member_popup_page_ok: articles, a normal page, 'all', 404, tool embed
 *   5  vance_member_popup_model: signed out, switch off, each step, the step
 *      order, the welcome line, the frequency, the page the button goes to
 *   6  vance_member_popup_html: escaping, closed dialog, burst, welcome line, buttons
 *   7  vance_member_popup_seen: the AJAX handler and what it writes
 *   8  hooks and the Customizer section
 *   9  functions.php and askai-functions.php by static inspection
 *  10  negative controls: the boundary and the static guards can fail
 *
 * @package vance-health-hub
 */

/* ---- load the hub-layout harness's stubs and the code under test ---------- */

$ROOT = dirname( __DIR__ );
$SRC  = file_get_contents( __DIR__ . '/hub-layout.test.php' );
$CUT  = strpos( $SRC, '$FRONT_PAGE = ' );
if ( false === $CUT ) {
	fwrite( STDERR, "could not find the stub block in hub-layout.test.php\n" );
	exit( 2 );
}
$DEFS = substr( $SRC, 0, $CUT );
$DEFS = str_replace( 'dirname( __DIR__ )', var_export( $ROOT, true ), $DEFS );
$DEFS = str_replace( '__DIR__', var_export( __DIR__, true ), $DEFS );
$DEFS = preg_replace( '/^<\?php/', '', $DEFS );
eval( $DEFS );

/* ---- stubs this suite adds ------------------------------------------------- */

define( 'DAY_IN_SECONDS', 86400 );

class WP_User {
	public $ID              = 0;
	public $display_name    = '';
	public $user_registered = '';
	public function exists() {
		return $this->ID > 0;
	}
}

class MP_Customize {
	public $sections = array();
	public $settings = array();
	public $controls = array();
	public function add_section( $id, $args = array() ) {
		$this->sections[ $id ] = $args;
	}
	public function add_setting( $id, $args = array() ) {
		$this->settings[ $id ] = $args;
	}
	public function add_control( $id, $args = array() ) {
		$this->controls[ $id ] = $args;
	}
}

function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function esc_attr__( $text, $domain = '' ) { return esc_attr( $text ); }
function esc_url_raw( $url ) { return (string) $url; }

function is_404() { return (bool) $GLOBALS['IS_404']; }
function is_singular( $post_types = '' ) { return in_array( $GLOBALS['POST_TYPE'], (array) $post_types, true ); }
function is_page( $page = '' ) { return in_array( $GLOBALS['SLUG'], (array) $page, true ); }
function is_page_template( $template ) { return $GLOBALS['TEMPLATE'] === $template; }
function is_customize_preview() { return (bool) $GLOBALS['IS_PREVIEW']; }

function wp_get_current_user() { return $GLOBALS['CURRENT_USER']; }
function get_current_user_id() { return $GLOBALS['LOGGED_IN'] ? (int) $GLOBALS['CURRENT_USER']->ID : 0; }

// WordPress returns '' for a meta key that was never written.
function get_user_meta( $user_id, $key = '', $single = false ) {
	return isset( $GLOBALS['USER_META'][ $user_id ][ $key ] ) ? $GLOBALS['USER_META'][ $user_id ][ $key ] : '';
}
function update_user_meta( $user_id, $key, $value, $prev = '' ) {
	$GLOBALS['WRITES'][]                          = array( (int) $user_id, $key, $value );
	$GLOBALS['USER_META'][ $user_id ][ $key ]     = $value;
	return true;
}

// Feature registry. An unknown or unset slug is on, as in the real function.
function vance_dashboard_feature_enabled( $slug ) {
	return array_key_exists( $slug, $GLOBALS['FEATURE_ON'] ) ? (bool) $GLOBALS['FEATURE_ON'][ $slug ] : true;
}
function vance_dashboard_feature_label( $slug ) { return ''; }

// Tool history, newest first as the real function returns it.
function vance_get_tool_history( $user_id, $tool_slug, $limit = 0 ) {
	return isset( $GLOBALS['HISTORY'][ $tool_slug ] ) ? $GLOBALS['HISTORY'][ $tool_slug ] : array();
}
function vance_admin_messages_for_user( $user_id, $include_read = false ) { return array(); }

// The AJAX nonce check. Records what it was asked, and answers from a flag.
function check_ajax_referer( $action = -1, $query_arg = false, $die = true ) {
	$GLOBALS['NONCE_CALLS'][] = array( $action, $query_arg );
	return (bool) $GLOBALS['NONCE_OK'];
}
// Real WordPress stops the request here. The stub records and returns, and the
// handler under test returns straight after each call.
function wp_send_json_error( $data = null, $status_code = null ) { $GLOBALS['JSON'][] = array( 'error', $data, $status_code ); }
function wp_send_json_success( $data = null, $status_code = null ) { $GLOBALS['JSON'][] = array( 'success', $data, $status_code ); }
function wp_create_nonce( $action = -1 ) { return 'nonce:' . $action; }
// As in WordPress: the 'relative' scheme gives the path with no host.
function admin_url( $path = '', $scheme = 'admin' ) { return ( 'relative' === $scheme ? '' : 'https://example.test' ) . '/wp-admin/' . $path; }
function wp_hash( $data ) { return hash( 'sha256', 'salt' . $data ); }
function nocache_headers() { $GLOBALS['NOCACHE_CALLS']++; }
function do_action( $tag, ...$args ) { $GLOBALS['ACTIONS'][] = $tag; }

require_once $THEME . '/inc/hub-dashboard.php';

// Lift the two functions this suite calls from the theme's own files, the same
// way the other suites lift theirs, so the real code runs.
$MP_FUNCS = file_get_contents( $THEME . '/functions.php' );
preg_match( '/function vance_is_tool_embed\(\) \{.*?\r?\n\}\r?\n/s', $MP_FUNCS, $MP_LIFT_EMBED );
if ( empty( $MP_LIFT_EMBED[0] ) ) {
	fwrite( STDERR, "could not lift vance_is_tool_embed() from functions.php\n" );
	exit( 2 );
}
eval( $MP_LIFT_EMBED[0] );

$MP_ASKAI = file_get_contents( $THEME . '/inc/askai-functions.php' );
preg_match( '/function vance_ai_source_post_types\(\) \{.*?\r?\n\}\r?\n/s', $MP_ASKAI, $MP_LIFT_TYPES );
if ( empty( $MP_LIFT_TYPES[0] ) ) {
	fwrite( STDERR, "could not lift vance_ai_source_post_types() from askai-functions.php\n" );
	exit( 2 );
}
eval( $MP_LIFT_TYPES[0] );

require_once $THEME . '/inc/hub-popups.php';

$MP_POPUPS = file_get_contents( $THEME . '/inc/hub-popups.php' );

/* ---- helpers ---------------------------------------------------------------- */

$PASS = 0;
$FAIL = array();
function check( $label, $cond ) {
	global $PASS, $FAIL;
	if ( $cond ) { $PASS++; return; }
	$FAIL[] = $label;
}
function section( $t ) { echo "\n-- $t\n"; }

/** A member row. */
function mp_user( $id, $registered, $display_name = 'Ruth' ) {
	$user                  = new WP_User();
	$user->ID              = $id;
	$user->display_name    = $display_name;
	$user->user_registered = $registered;
	return $user;
}

/** Reset every global this suite reads. A signed-in member is user 7. */
function mp_arrange( array $mods = array(), $logged_in = true, array $get = array() ) {
	arrange( $mods, false, array(), $get );
	$GLOBALS['LOGGED_IN']        = $logged_in;
	$GLOBALS['TEMPLATE']         = '';
	$GLOBALS['SLUG']             = '';
	$GLOBALS['POST_TYPE']        = 'post';
	$GLOBALS['IS_404']           = false;
	$GLOBALS['IS_PREVIEW']       = false;
	$GLOBALS['NONCE_OK']         = true;
	$GLOBALS['NONCE_CALLS']      = array();
	$GLOBALS['JSON']             = array();
	$GLOBALS['WRITES']           = array();
	$GLOBALS['NOCACHE_CALLS']    = 0;
	$GLOBALS['ACTIONS']          = array();
	$GLOBALS['USER_META']        = array();
	$GLOBALS['HISTORY']          = array();
	$GLOBALS['FEATURE_ON']       = array();
	$GLOBALS['FILTER_RETURNS']   = array();
	$GLOBALS['CURRENT_USER']     = mp_user( 7, '' );
	$_SERVER['REQUEST_URI']      = '/a-long-read/';
	$_POST                       = array();
}

/** The model's value, or null. Reads one field without a notice when it is null. */
function mp_field( $model, $key ) {
	return ( is_array( $model ) && isset( $model[ $key ] ) ) ? $model[ $key ] : null;
}

/** Give member 7 a survey answer, a profile, a saved plan and a nutrition check. */
function mp_done_survey() { $GLOBALS['USER_META'][7]['_sla_healthcare_quiz_results'] = array( 'age' => array( '25-34' ) ); }
function mp_done_profile() { $GLOBALS['USER_META'][7]['_sla_clinical_profile'] = array( 'condition' => 'x' ); }
function mp_made_plan() { $GLOBALS['HISTORY']['ibd-recipes'] = array( array( 'ts' => time(), 'payload' => array() ) ); }
function mp_made_check() { $GLOBALS['HISTORY']['malnutrition-calculator'] = array( array( 'ts' => time(), 'payload' => array() ) ); }

/** The switch on, as the Customizer saves it. */
function mp_on( array $extra = array() ) {
	return array_merge( array( 'vance_member_popup' => true ), $extra );
}

/* ===================================================================== */
section( '1. vance_member_popup_due: the frequency limit' );

$MP_NOW = 1800000000;
$MP_DAY = DAY_IN_SECONDS;

check( 'due: never shown (last 0) is due at once', vance_member_popup_due( 0, 'weekly', $MP_NOW ) === true );
check( 'due: a damaged last time (negative) counts as never shown', vance_member_popup_due( -5, 'weekly', $MP_NOW ) === true );
check( 'due: a string zero counts as never shown', vance_member_popup_due( '0', 'daily', $MP_NOW ) === true );

check( 'due daily: one second short of a day is not due', vance_member_popup_due( $MP_NOW - $MP_DAY + 1, 'daily', $MP_NOW ) === false );
check( 'due daily: exactly a day later is due', vance_member_popup_due( $MP_NOW - $MP_DAY, 'daily', $MP_NOW ) === true );

check( 'due weekly: one second short of seven days is not due', vance_member_popup_due( $MP_NOW - 7 * $MP_DAY + 1, 'weekly', $MP_NOW ) === false );
check( 'due weekly: exactly seven days later is due', vance_member_popup_due( $MP_NOW - 7 * $MP_DAY, 'weekly', $MP_NOW ) === true );

check( 'due monthly: one second short of thirty days is not due', vance_member_popup_due( $MP_NOW - 30 * $MP_DAY + 1, 'monthly', $MP_NOW ) === false );
check( 'due monthly: exactly thirty days later is due', vance_member_popup_due( $MP_NOW - 30 * $MP_DAY, 'monthly', $MP_NOW ) === true );

check( 'due: an unknown frequency falls back to weekly (six days: not due)', vance_member_popup_due( $MP_NOW - 6 * $MP_DAY, 'yearly', $MP_NOW ) === false );
check( 'due: an unknown frequency falls back to weekly (seven days: due)', vance_member_popup_due( $MP_NOW - 7 * $MP_DAY, 'yearly', $MP_NOW ) === true );

/* ===================================================================== */
section( '2. vance_member_popup_is_welcome: the first popup after sign-up' );

$MP_JOINED = strtotime( '2026-12-10 10:00:00 UTC' );
$MP_REG    = '2026-12-10 10:00:00';

check( 'welcome: a member who joined a day ago and was never shown gets it', vance_member_popup_is_welcome( 0, $MP_REG, 'survey', $MP_JOINED + $MP_DAY ) === true );
check( 'welcome: exactly seven days after sign-up still counts as new', vance_member_popup_is_welcome( 0, $MP_REG, 'survey', $MP_JOINED + 7 * $MP_DAY ) === true );
check( 'welcome: one second past seven days is no longer new', vance_member_popup_is_welcome( 0, $MP_REG, 'survey', $MP_JOINED + 7 * $MP_DAY + 1 ) === false );
check( 'welcome: a member already shown the popup gets no welcome line', vance_member_popup_is_welcome( 1, $MP_REG, 'survey', $MP_JOINED + $MP_DAY ) === false );
check( 'welcome: only the Self-Assessment step is a welcome', vance_member_popup_is_welcome( 0, $MP_REG, 'profile', $MP_JOINED + $MP_DAY ) === false );
check( 'welcome: an empty join date is not a welcome', vance_member_popup_is_welcome( 0, '', 'survey', $MP_JOINED + $MP_DAY ) === false );
check( 'welcome: the zero date is not a welcome', vance_member_popup_is_welcome( 0, '0000-00-00 00:00:00', 'survey', $MP_JOINED + $MP_DAY ) === false );
check( 'welcome: a join date that does not parse is not a welcome', vance_member_popup_is_welcome( 0, 'not a date', 'survey', $MP_JOINED + $MP_DAY ) === false );

/* ===================================================================== */
section( '3. sanitisers and the rest-time reader' );

check( 'frequency: a known value is kept', vance_member_popup_sanitize_frequency( 'daily' ) === 'daily' );
check( 'frequency: monthly is kept', vance_member_popup_sanitize_frequency( 'monthly' ) === 'monthly' );
check( 'frequency: an unknown value becomes weekly', vance_member_popup_sanitize_frequency( 'yearly' ) === 'weekly' );
check( 'frequency: the match is exact (upper case becomes weekly)', vance_member_popup_sanitize_frequency( 'DAILY' ) === 'weekly' );
check( 'frequency: a number becomes weekly', vance_member_popup_sanitize_frequency( 7 ) === 'weekly' );
check( 'frequency: an array becomes weekly, not a fatal', vance_member_popup_sanitize_frequency( array( 'daily' ) ) === 'weekly' );
check( 'frequency: null becomes weekly', vance_member_popup_sanitize_frequency( null ) === 'weekly' );

check( 'where: all is kept', vance_member_popup_sanitize_where( 'all' ) === 'all' );
check( 'where: articles is kept', vance_member_popup_sanitize_where( 'articles' ) === 'articles' );
check( 'where: ALL (upper case) becomes articles', vance_member_popup_sanitize_where( 'ALL' ) === 'articles' );
check( 'where: an empty value becomes articles', vance_member_popup_sanitize_where( '' ) === 'articles' );

check( 'rest: zero means no rest', vance_popup_sanitize_rest_hours( 0 ) === 0 );
check( 'rest: a numeric string is read', vance_popup_sanitize_rest_hours( '6' ) === 6 );
check( 'rest: a fraction is cut to whole hours', vance_popup_sanitize_rest_hours( 6.9 ) === 6 );
check( 'rest: a negative value becomes zero', vance_popup_sanitize_rest_hours( -5 ) === 0 );
check( 'rest: above one week is capped at 168', vance_popup_sanitize_rest_hours( 500 ) === 168 );
check( 'rest: exactly one week is kept', vance_popup_sanitize_rest_hours( '168' ) === 168 );
check( 'rest: text becomes the default 24', vance_popup_sanitize_rest_hours( 'abc' ) === 24 );
check( 'rest: an empty value becomes the default 24', vance_popup_sanitize_rest_hours( '' ) === 24 );
check( 'rest: null becomes the default 24', vance_popup_sanitize_rest_hours( null ) === 24 );

mp_arrange( array( 'vance_popup_rest_hours' => '12' ) );
check( 'rest reader: the saved value is used', vance_popup_rest_hours() === 12 );
mp_arrange( array( 'vance_popup_rest_hours' => 'abc' ) );
check( 'rest reader: a damaged saved value gives 24', vance_popup_rest_hours() === 24 );
mp_arrange( array() );
check( 'rest reader: nothing saved gives 24', vance_popup_rest_hours() === 24 );

check( 'path: a page path has no slashes at the ends', vance_popup_path( '/gastro-health-survey/' ) === 'gastro-health-survey' );
check( 'path: a full address gives its path only', vance_popup_path( 'https://example.test/dashboard/?tab=health-profile' ) === 'dashboard' );
check( 'path: the front page has an empty path', vance_popup_path( '/' ) === '' );

/* ===================================================================== */
section( '4. vance_member_popup_page_ok: where the popup may show' );

mp_arrange( array() );
$GLOBALS['POST_TYPE'] = 'post';
check( 'placement: an article shows the popup (articles setting, the default)', vance_member_popup_page_ok() === true );

mp_arrange( array() );
$GLOBALS['POST_TYPE'] = 'news';
check( 'placement: another article type in the VANCE-Ai list shows it too', vance_member_popup_page_ok() === true );

mp_arrange( array() );
$GLOBALS['POST_TYPE'] = 'product';
check( 'placement: a post type outside the list does not show it', vance_member_popup_page_ok() === false );

mp_arrange( array() );
$GLOBALS['POST_TYPE'] = 'page';
$GLOBALS['SLUG']      = 'about-us';
check( 'placement: a normal page is NOT an article under the articles setting', vance_member_popup_page_ok() === false );

mp_arrange( array() );
$GLOBALS['POST_TYPE'] = 'post';
$GLOBALS['IS_404']    = true;
check( 'placement: a 404 never shows it', vance_member_popup_page_ok() === false );

mp_arrange( array(), true, array( 'tool_embed' => '1' ) );
$GLOBALS['POST_TYPE'] = 'post';
check( 'placement: a tool embed never shows it', vance_member_popup_page_ok() === false );

mp_arrange( array( 'vance_member_popup_where' => 'all' ) );
$GLOBALS['POST_TYPE'] = 'page';
$GLOBALS['SLUG']      = 'about-us';
check( 'placement "all": an ordinary page shows it', vance_member_popup_page_ok() === true );

mp_arrange( array( 'vance_member_popup_where' => 'all' ) );
$GLOBALS['POST_TYPE'] = 'page';
$GLOBALS['TEMPLATE']  = 'page-dashboard.php';
check( 'placement "all": the dashboard template does not show it', vance_member_popup_page_ok() === false );

mp_arrange( array( 'vance_member_popup_where' => 'all' ) );
$GLOBALS['POST_TYPE'] = 'page';
$GLOBALS['SLUG']      = 'dashboard';
check( 'placement "all": the dashboard page by slug does not show it', vance_member_popup_page_ok() === false );

mp_arrange( array( 'vance_member_popup_where' => 'all' ) );
$GLOBALS['POST_TYPE'] = 'page';
$GLOBALS['SLUG']      = 'login';
check( 'placement "all": the sign-in page does not show it', vance_member_popup_page_ok() === false );

mp_arrange( array( 'vance_member_popup_where' => 'all' ) );
$GLOBALS['POST_TYPE'] = 'page';
$GLOBALS['SLUG']      = 'ask-ai';
check( 'placement "all": the VANCE-Ai page does not show it', vance_member_popup_page_ok() === false );

mp_arrange( array( 'vance_member_popup_where' => 'all' ) );
$GLOBALS['POST_TYPE'] = 'page';
$GLOBALS['SLUG']      = 'about-us';
$GLOBALS['IS_404']    = true;
check( 'placement "all": a 404 still does not show it', vance_member_popup_page_ok() === false );

mp_arrange( array( 'vance_member_popup_where' => 'bogus' ) );
$GLOBALS['POST_TYPE'] = 'page';
$GLOBALS['SLUG']      = 'about-us';
check( 'placement: a damaged setting value falls back to articles only', vance_member_popup_page_ok() === false );

/* ===================================================================== */
section( '5. vance_member_popup_model: who gets it and which step' );

// Signed out, and switched off.
mp_arrange( mp_on(), false );
check( 'model: a signed-out visitor gets no member popup', vance_member_popup_model() === null );

mp_arrange( array() );
check( 'model: the switch is off when it was never saved', vance_member_popup_model() === null );

mp_arrange( array( 'vance_member_popup' => false ) );
check( 'model: a saved "off" gives no popup', vance_member_popup_model() === null );

// Each step, in the order the dashboard uses.
mp_arrange( mp_on() );
$M_SURVEY = vance_member_popup_model();
check( 'model: nothing done shows the Self-Assessment step', mp_field( $M_SURVEY, 'title' ) === 'Do the Gastro Self-Assessment' );
check( 'model: the Self-Assessment step links to the survey page', mp_field( $M_SURVEY, 'href' ) === 'https://example.test/gastro-health-survey/' );
check( 'model: the Self-Assessment step has its button text', mp_field( $M_SURVEY, 'cta' ) === 'Start the survey' );
check( 'model: the Self-Assessment step has its text', mp_field( $M_SURVEY, 'text' ) === 'Your answers go into your Health Profile. The Hub then shows what fits you.' );
check( 'model: the label is the dashboard step label', mp_field( $M_SURVEY, 'label' ) === 'Your next step' );
check( 'model: a member with no join date gets no welcome line', mp_field( $M_SURVEY, 'welcome' ) === false );

mp_arrange( mp_on() );
mp_done_survey();
$M_PROFILE = vance_member_popup_model();
check( 'model: after the survey the Health Profile step shows', mp_field( $M_PROFILE, 'title' ) === 'Complete your Health Profile' );
check( 'model: the Health Profile link is absolute, to the dashboard tab', mp_field( $M_PROFILE, 'href' ) === 'https://example.test/dashboard/?tab=health-profile' );
check( 'model: the Health Profile button text', mp_field( $M_PROFILE, 'cta' ) === 'Open my Health Profile' );

mp_arrange( mp_on() );
mp_done_survey();
mp_done_profile();
$M_PLAN = vance_member_popup_model();
check( 'model: after the profile the meal plan step shows', mp_field( $M_PLAN, 'title' ) === 'Build your first meal plan' );
check( 'model: the meal plan step links to the planner', mp_field( $M_PLAN, 'href' ) === 'https://example.test/gastro-meal-planner/' );

mp_arrange( mp_on() );
mp_done_survey();
mp_done_profile();
mp_made_plan();
$M_CHECK = vance_member_popup_model();
check( 'model: after a plan the nutrition check step shows', mp_field( $M_CHECK, 'title' ) === 'Check your nutrition risk' );
check( 'model: the nutrition check step links to the check', mp_field( $M_CHECK, 'href' ) === 'https://example.test/malnutrition-calculator/' );

mp_arrange( mp_on() );
mp_done_survey();
mp_done_profile();
mp_made_plan();
mp_made_check();
check( 'model: every step done gives no popup', vance_member_popup_model() === null );

mp_arrange( mp_on(), true );
$GLOBALS['FEATURE_ON'] = array( 'my-recipes' => false );
mp_done_survey();
mp_done_profile();
$M_NOPLAN = vance_member_popup_model();
check( 'model: a meal plan tab that is switched off is skipped, the check shows', mp_field( $M_NOPLAN, 'title' ) === 'Check your nutrition risk' );

mp_arrange( mp_on() );
$GLOBALS['FEATURE_ON'] = array( 'health-profile' => false );
$M_NOPROFILE = vance_member_popup_model();
check( 'model: with the Health Profile tab off, the survey and profile steps are skipped', mp_field( $M_NOPROFILE, 'title' ) === 'Build your first meal plan' );

// The welcome line.
mp_arrange( mp_on() );
$GLOBALS['CURRENT_USER'] = mp_user( 7, gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) );
$M_NEW = vance_member_popup_model();
check( 'model: a member who joined two days ago gets the welcome line', mp_field( $M_NEW, 'welcome' ) === true );
check( 'model: the welcome line has the built-in wording', mp_field( $M_NEW, 'welcome_text' ) === 'Welcome to the Hub. Start here.' );

mp_arrange( mp_on( array( 'vance_member_popup_welcome' => '  Hello new member  ' ) ) );
$GLOBALS['CURRENT_USER'] = mp_user( 7, gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) );
$M_WELCOME_TEXT = vance_member_popup_model();
check( 'model: a Customizer welcome line is used, trimmed', mp_field( $M_WELCOME_TEXT, 'welcome_text' ) === 'Hello new member' );

mp_arrange( mp_on() );
$GLOBALS['CURRENT_USER'] = mp_user( 7, gmdate( 'Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS ) );
$M_OLD = vance_member_popup_model();
check( 'model: a member who joined eight days ago gets no welcome line', mp_field( $M_OLD, 'welcome' ) === false );

mp_arrange( mp_on( array( 'vance_member_popup_frequency' => 'daily' ) ) );
$GLOBALS['CURRENT_USER']                    = mp_user( 7, gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) );
$GLOBALS['USER_META'][7]['_vance_member_popup_seen'] = time() - 2 * DAY_IN_SECONDS;
$M_SEEN = vance_member_popup_model();
check( 'model: a member who has seen the popup gets no welcome line, even when new', mp_field( $M_SEEN, 'welcome' ) === false );
check( 'model: and the popup is still due again after a day (daily)', mp_field( $M_SEEN, 'title' ) === 'Do the Gastro Self-Assessment' );

// The frequency.
mp_arrange( mp_on() );
$GLOBALS['USER_META'][7]['_vance_member_popup_seen'] = time() - 3600;
check( 'model: shown an hour ago (weekly) gives no popup', vance_member_popup_model() === null );

mp_arrange( mp_on() );
$GLOBALS['USER_META'][7]['_vance_member_popup_seen'] = time() - 8 * DAY_IN_SECONDS;
check( 'model: shown eight days ago (weekly) is due again', mp_field( vance_member_popup_model(), 'title' ) === 'Do the Gastro Self-Assessment' );

mp_arrange( mp_on( array( 'vance_member_popup_frequency' => 'monthly' ) ) );
$GLOBALS['USER_META'][7]['_vance_member_popup_seen'] = time() - 8 * DAY_IN_SECONDS;
check( 'model: shown eight days ago (monthly) gives no popup', vance_member_popup_model() === null );

// The page the button goes to.
mp_arrange( mp_on() );
$_SERVER['REQUEST_URI'] = '/gastro-health-survey/';
check( 'model: no popup on the page its button goes to', vance_member_popup_model() === null );

mp_arrange( mp_on() );
$GLOBALS['POST_TYPE'] = 'page';
$GLOBALS['SLUG']      = 'about-us';
check( 'model: no popup on a normal page under the articles setting', vance_member_popup_model() === null );

mp_arrange( mp_on( array( 'vance_member_popup_where' => 'all' ) ) );
$GLOBALS['POST_TYPE'] = 'page';
$GLOBALS['SLUG']      = 'about-us';
check( 'model: the "all" setting shows it on a normal page', mp_field( vance_member_popup_model(), 'title' ) === 'Do the Gastro Self-Assessment' );

// The member key: different for each member, the same each time, never the raw id.
mp_arrange( mp_on() );
$MP_KEY_7       = mp_field( vance_member_popup_model(), 'member' );
$MP_KEY_7_AGAIN = mp_field( vance_member_popup_model(), 'member' );
$GLOBALS['CURRENT_USER'] = mp_user( 8, '' );
$MP_KEY_8       = mp_field( vance_member_popup_model(), 'member' );
check( 'model: the member key is 12 characters and stable', is_string( $MP_KEY_7 ) && 12 === strlen( $MP_KEY_7 ) && $MP_KEY_7 === $MP_KEY_7_AGAIN );
check( 'model: two members have different keys', is_string( $MP_KEY_8 ) && $MP_KEY_7 !== $MP_KEY_8 );

/* ===================================================================== */
section( '6. vance_member_popup_html: markup and escaping' );

$HTML_M = array(
	'member'       => 'abc123',
	'label'        => 'Your next step',
	'welcome'      => false,
	'welcome_text' => 'Welcome to the Hub. Start here.',
	'title'        => 'Complete your Health Profile',
	'text'         => 'Add your condition.',
	'cta'          => 'Open my Health Profile',
	'href'         => 'https://example.test/dashboard/?tab=health-profile',
);
$HTML = vance_member_popup_html( $HTML_M, 'https://example.test/wp-admin/admin-ajax.php', 'n-1' );

check( 'html: the popup is a closed dialog, with the welcome flag off', strpos( $HTML, '<dialog class="vance-mpop" id="vance-member-popup" ' ) === 0 && preg_match( '/<dialog[^>]* open[ >=]/', $HTML ) === 0 && strpos( $HTML, ' data-welcome="0"' ) !== false && substr( $HTML, -15 ) === '</div></dialog>' );
check( 'html: the burst is 20 sparks that a screen reader skips', strpos( $HTML, '<span class="vance-mpop__burst" aria-hidden="true"><i style="--a:0deg"></i>' ) !== false && substr_count( $HTML, '<i style="--a:' ) === 20 );
check( 'html: the member key is printed', strpos( $HTML, ' data-member="abc123"' ) !== false );
check( 'html: the record address and the nonce are printed', strpos( $HTML, 'data-record="https://example.test/wp-admin/admin-ajax.php" data-nonce="n-1"' ) !== false );
check( 'html: the title is the heading', strpos( $HTML, '<h2 class="vance-mpop__title" id="vance-mpop-title">Complete your Health Profile</h2>' ) !== false );
check( 'html: the button goes to the absolute link', strpos( $HTML, 'href="https://example.test/dashboard/?tab=health-profile"' ) !== false );
check( 'html: there is no welcome line when the flag is off', strpos( $HTML, 'vance-mpop__welcome' ) === false );
check( 'html: there are two close controls (the x and Not now)', substr_count( $HTML, 'data-mpop-close' ) === 2 );

$HTML_W = vance_member_popup_html( array_merge( $HTML_M, array( 'welcome' => true ) ), 'https://example.test/wp-admin/admin-ajax.php', 'n-1' );
check( 'html: the welcome flag is set to 1', strpos( $HTML_W, ' data-welcome="1"' ) !== false );
check( 'html: the welcome line is printed when the flag is on', strpos( $HTML_W, '<p class="vance-mpop__welcome">Welcome to the Hub. Start here.</p>' ) !== false );

$HTML_NOREC = vance_member_popup_html( $HTML_M, '', 'n-1' );
check( 'html: an empty record address prints an empty data-record', strpos( $HTML_NOREC, 'data-record=""' ) !== false );

$HTML_HOSTILE = vance_member_popup_html( array_merge( $HTML_M, array( 'title' => '<img src=x onerror=alert(1)>' ) ), 'https://example.test/wp-admin/admin-ajax.php', 'n-1' );
check( 'html: markup in the step title is escaped, no raw tag', strpos( $HTML_HOSTILE, '<img' ) === false );
check( 'html: markup in the step title is shown as text', strpos( $HTML_HOSTILE, '&lt;img src=x onerror=alert(1)&gt;' ) !== false );

$HTML_NONCE = vance_member_popup_html( $HTML_M, 'https://example.test/wp-admin/admin-ajax.php', '"><script>' );
check( 'html: a nonce with markup cannot break out of the attribute', strpos( $HTML_NONCE, '<script>' ) === false );

$HTML_WTEXT = vance_member_popup_html( array_merge( $HTML_M, array( 'welcome' => true, 'welcome_text' => 'Hi <b>x</b>' ) ), 'https://example.test/wp-admin/admin-ajax.php', 'n-1' );
check( 'html: the welcome text is escaped', strpos( $HTML_WTEXT, 'Hi &lt;b&gt;x&lt;/b&gt;' ) !== false );

$HTML_BADHREF = vance_member_popup_html( array_merge( $HTML_M, array( 'href' => 'javascript:alert(1)' ) ), 'https://example.test/wp-admin/admin-ajax.php', 'n-1' );
check( 'html: a javascript: button address is dropped to an empty href', strpos( $HTML_BADHREF, 'href=""' ) !== false );

/* ===================================================================== */
section( '7. vance_member_popup_seen: the AJAX record' );

mp_arrange( array(), true );
$GLOBALS['NONCE_OK'] = false;
vance_member_popup_seen();
check( 'ajax: a bad nonce gives a 403 error', isset( $GLOBALS['JSON'][0] ) && 'error' === $GLOBALS['JSON'][0][0] && 403 === $GLOBALS['JSON'][0][2] );
check( 'ajax: a bad nonce writes nothing', $GLOBALS['WRITES'] === array() );

mp_arrange( array(), false );
vance_member_popup_seen();
check( 'ajax: a signed-out request gives a 403 error', isset( $GLOBALS['JSON'][0] ) && 'error' === $GLOBALS['JSON'][0][0] && 403 === $GLOBALS['JSON'][0][2] );
check( 'ajax: a signed-out request writes nothing', $GLOBALS['WRITES'] === array() );

mp_arrange( array(), true );
$GLOBALS['NONCE_OK'] = true;
$_POST = array( 'time' => 5, 'value' => 'x', 'user_id' => 999 );
$MP_BEFORE = time();
vance_member_popup_seen();
$MP_AFTER = time();
check( 'ajax: the nonce is checked against the vance_member_popup action and the nonce field', isset( $GLOBALS['NONCE_CALLS'][0] ) && $GLOBALS['NONCE_CALLS'][0] === array( 'vance_member_popup', 'nonce' ) );
check( 'ajax: a good request writes exactly one meta row', count( $GLOBALS['WRITES'] ) === 1 );
check( 'ajax: the row is the member\'s own (user 7), not the request user_id 999', isset( $GLOBALS['WRITES'][0] ) && 7 === $GLOBALS['WRITES'][0][0] );
check( 'ajax: the row key is _vance_member_popup_seen', isset( $GLOBALS['WRITES'][0] ) && '_vance_member_popup_seen' === $GLOBALS['WRITES'][0][1] );
check( 'ajax: the value is the server time, not the request value 5', isset( $GLOBALS['WRITES'][0] ) && $GLOBALS['WRITES'][0][2] >= $MP_BEFORE && $GLOBALS['WRITES'][0][2] <= $MP_AFTER );
check( 'ajax: a good request answers success', isset( $GLOBALS['JSON'][0] ) && 'success' === $GLOBALS['JSON'][0][0] );

/* ===================================================================== */
section( '8. hooks and the Customizer section' );

check( 'hook: the AJAX record is registered for signed-in members', isset( $GLOBALS['HOOKS']['wp_ajax_vance_member_popup_seen'][10] ) && in_array( 'vance_member_popup_seen', $GLOBALS['HOOKS']['wp_ajax_vance_member_popup_seen'][10], true ) );
check( 'hook: the AJAX record has no nopriv hook (signed-out requests are not served)', ! isset( $GLOBALS['HOOKS']['wp_ajax_nopriv_vance_member_popup_seen'] ) );
check( 'hook: the member popup is set up on template_redirect, before any output', isset( $GLOBALS['HOOKS']['template_redirect'][20] ) && in_array( 'vance_member_popup_setup', $GLOBALS['HOOKS']['template_redirect'][20], true ) );
check( 'hook: the setup is not on wp_enqueue_scripts, where headers are too late', ! in_array( 'vance_member_popup_setup', $GLOBALS['HOOKS']['wp_enqueue_scripts'][20] ?? array(), true ) );
check( 'hook: the Customizer controls are added at customize_register priority 20', isset( $GLOBALS['HOOKS']['customize_register'][20] ) && in_array( 'vance_popups_customize_register', $GLOBALS['HOOKS']['customize_register'][20], true ) );

$MP_C = new MP_Customize();
vance_popups_customize_register( $MP_C );

check( 'customizer: the Popups section sits in the Website Functions panel', isset( $MP_C->sections['vance_popups_settings']['panel'] ) && 'vance_advanced_panel' === $MP_C->sections['vance_popups_settings']['panel'] );
check( 'customizer: the Popups section is titled Popups', isset( $MP_C->sections['vance_popups_settings']['title'] ) && 'Popups' === $MP_C->sections['vance_popups_settings']['title'] );
check( 'customizer: exactly five controls are registered', count( $MP_C->controls ) === 5 );
check( 'customizer: the member popup switch is in the Popups section', isset( $MP_C->controls['vance_member_popup']['section'] ) && 'vance_popups_settings' === $MP_C->controls['vance_member_popup']['section'] );
check( 'customizer: the rest time is in the Popups section', isset( $MP_C->controls['vance_popup_rest_hours']['section'] ) && 'vance_popups_settings' === $MP_C->controls['vance_popup_rest_hours']['section'] );
check( 'customizer: the frequency uses its sanitiser', isset( $MP_C->settings['vance_member_popup_frequency']['sanitize_callback'] ) && 'vance_member_popup_sanitize_frequency' === $MP_C->settings['vance_member_popup_frequency']['sanitize_callback'] );
check( 'customizer: the where setting uses its sanitiser', isset( $MP_C->settings['vance_member_popup_where']['sanitize_callback'] ) && 'vance_member_popup_sanitize_where' === $MP_C->settings['vance_member_popup_where']['sanitize_callback'] );
check( 'customizer: the rest time uses its sanitiser', isset( $MP_C->settings['vance_popup_rest_hours']['sanitize_callback'] ) && 'vance_popup_sanitize_rest_hours' === $MP_C->settings['vance_popup_rest_hours']['sanitize_callback'] );
check( 'customizer: the switch is off by default', isset( $MP_C->settings['vance_member_popup']['default'] ) && false === $MP_C->settings['vance_member_popup']['default'] );
check( 'customizer: the rest time defaults to 24 hours', isset( $MP_C->settings['vance_popup_rest_hours']['default'] ) && 24 === $MP_C->settings['vance_popup_rest_hours']['default'] );

/* ===================================================================== */
section( '9. functions.php and askai-functions.php by static inspection' );

check( 'static: introEnabled is off for a signed-in member',
	1 === preg_match( '/\'introEnabled\'\s*=>\s*!\s*is_user_logged_in\(\)\s*&&\s*\(bool\)\s*vance_get_theme_mod\(\s*\'vance_askai_intro_popup\'/', $MP_FUNCS ) );
check( 'static: VANCE-Ai script depends on vance-popups, so the popup rule loads first',
	1 === preg_match( '/wp_enqueue_script\(\s*\'vance-askai\',.*?array\(\s*\'vance-popups\'\s*\)/s', $MP_FUNCS ) );
check( 'static: the popup rule is dropped from the tool embed with the other scripts',
	false !== strpos( $MP_FUNCS, "array( 'vance-askai', 'vance-popups', 'google-gsi', 'vance-header-search' )" ) );
check( 'static: hub-popups.php is required in functions.php after hub-dashboard.php',
	false !== strpos( $MP_FUNCS, "require_once get_template_directory() . '/inc/hub-popups.php';" )
	&& strpos( $MP_FUNCS, "'/inc/hub-dashboard.php';" ) < strpos( $MP_FUNCS, "'/inc/hub-popups.php';" ) );

check( 'static: the retired logged-in enable setting is still registered',
	false !== strpos( $MP_FUNCS, "add_setting( 'vance_askai_intro_loggedin_enable'" ) );
check( 'static: the retired logged-in image setting is still registered',
	false !== strpos( $MP_FUNCS, "add_setting( 'vance_askai_intro_loggedin_image'" ) );
check( 'static: the five retired logged-in text settings are still registered in their loop',
	false !== strpos( $MP_FUNCS, "'vance_askai_intro_loggedin_' . \$retired" )
	&& false !== strpos( $MP_FUNCS, "array( 'title', 'subtitle', 'lead', 'cta', 'cta2' ) as \$retired" ) );
check( 'static: no retired logged-in setting has a control',
	0 === preg_match( '/add_control\s*\([^;]*vance_askai_intro_loggedin_/s', $MP_FUNCS ) );

// One piece of source per add_setting() call; keep the visitor popup's pieces that add a control.
$MP_INTRO = array_filter(
	explode( 'add_setting( ', $MP_FUNCS ),
	function ( $piece ) {
		return 0 === strpos( $piece, "'vance_askai_intro_" ) && false !== strpos( $piece, 'add_control(' );
	}
);
$MP_INTRO_PLACED = array_filter(
	$MP_INTRO,
	function ( $piece ) {
		return 1 === preg_match( '/\'section\'\s*=>\s*\'vance_popups_settings\',\s*\'priority\'\s*=>\s*30,/', $piece );
	}
);
check( 'static: all 18 visitor popup controls are in the Popups section, after the member popup',
	18 === count( $MP_INTRO ) && 18 === count( $MP_INTRO_PLACED ) );

/* ===================================================================== */
section( '9b. a page that holds the popup stays out of page caches' );

// hub-preview.php also hooks wp_footer (priority 100), so count priority 10 only.
function mp_footer_count() { return count( $GLOBALS['HOOKS']['wp_footer'][10] ?? array() ); }
$MP_FOOTER_BEFORE = mp_footer_count();

// The "not due" case comes first: a constant cannot be undefined again.
mp_arrange( mp_on() );
$GLOBALS['USER_META'][7]['_vance_member_popup_seen'] = time();
vance_member_popup_setup();
check( 'cache: no popup sends no no-cache headers', 0 === $GLOBALS['NOCACHE_CALLS'] && array() === $GLOBALS['ACTIONS'] );
check( 'cache: no popup leaves DONOTCACHEPAGE undefined', ! defined( 'DONOTCACHEPAGE' ) );
check( 'cache: no popup queues no footer markup', mp_footer_count() === $MP_FOOTER_BEFORE );

mp_arrange( mp_on(), false );
vance_member_popup_setup();
check( 'cache: a visitor page stays cacheable', 0 === $GLOBALS['NOCACHE_CALLS'] && ! defined( 'DONOTCACHEPAGE' ) );

mp_arrange( mp_on() );
vance_member_popup_setup();
check( 'cache: a page with the popup sends no-cache headers once', 1 === $GLOBALS['NOCACHE_CALLS'] );
check( 'cache: a page with the popup sets DONOTCACHEPAGE', defined( 'DONOTCACHEPAGE' ) && true === constant( 'DONOTCACHEPAGE' ) );
check( 'cache: a page with the popup tells LiteSpeed not to store it', array( 'litespeed_control_set_nocache' ) === $GLOBALS['ACTIONS'] );
check( 'cache: a page with the popup queues its footer markup once', mp_footer_count() === $MP_FOOTER_BEFORE + 1 );

// Run the queued footer callback, so the real record address is checked.
function mp_footer_html() {
	$queued = $GLOBALS['HOOKS']['wp_footer'][10] ?? array();
	ob_start();
	if ( $queued ) { call_user_func( end( $queued ) ); }
	return ob_get_clean();
}
$MP_FOOTER = mp_footer_html();
check( 'footer: the record address has no host, so it stays on the page host', false !== strpos( $MP_FOOTER, 'data-record="/wp-admin/admin-ajax.php"' ) );
check( 'negative control: the default admin_url() has a host, so the check above would fail on it', '/wp-admin/admin-ajax.php' !== admin_url( 'admin-ajax.php' ) );
$GLOBALS['IS_PREVIEW'] = true;
check( 'footer: the Customizer preview prints an empty record address', false !== strpos( mp_footer_html(), 'data-record=""' ) );

/* ===================================================================== */
section( '10. negative controls: each guard must be able to fail' );

// A ">" in place of ">=" at the limit: the boundary check above must catch it.
$MP_DUE_SRC = array();
preg_match( '/function vance_member_popup_due\(.*?\r?\n\}\r?\n/s', $MP_POPUPS, $MP_DUE_SRC );
$MP_MUTANT = str_replace( array( 'function vance_member_popup_due(', '>= $days' ), array( 'function vance_member_popup_due_mutant(', '> $days' ), isset( $MP_DUE_SRC[0] ) ? $MP_DUE_SRC[0] : '' );
check( 'negative control: the mutant of the due rule was really built (">=" is gone)', false === strpos( $MP_MUTANT, '>= $days' ) && false !== strpos( $MP_MUTANT, '> $days' ) );
eval( $MP_MUTANT );
check( 'negative control: a ">" mutant says "not due" at exactly seven days, so the boundary check would fail on it', vance_member_popup_due_mutant( $MP_NOW - 7 * $MP_DAY, 'weekly', $MP_NOW ) === false );
check( 'negative control: the real rule says "due" at exactly seven days', vance_member_popup_due( $MP_NOW - 7 * $MP_DAY, 'weekly', $MP_NOW ) === true );

// The static guard must match the line it guards, and must not match the old line.
$MP_OLD_INTRO = "'introEnabled'  => (bool) vance_get_theme_mod( 'vance_askai_intro_popup', true ),";
check( 'negative control: the introEnabled guard pattern does NOT match the old line (no logged-in test)',
	0 === preg_match( '/\'introEnabled\'\s*=>\s*!\s*is_user_logged_in\(\)\s*&&\s*\(bool\)\s*vance_get_theme_mod\(\s*\'vance_askai_intro_popup\'/', $MP_OLD_INTRO ) );
check( 'negative control: the retired-control pattern DOES match a control on a retired setting',
	1 === preg_match( '/add_control\s*\([^;]*vance_askai_intro_loggedin_/s', "\$wp_customize->add_control( 'vance_askai_intro_loggedin_title', array( 'label' => 'x' ) );" ) );

/* ===================================================================== */
echo "\n";
if ( $FAIL ) {
	echo count( $FAIL ) . ' FAILED of ' . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK - $PASS checks passed.\n";
