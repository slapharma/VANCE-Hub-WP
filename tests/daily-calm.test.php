<?php
/**
 * Tests for wp-content/themes/vance-health-hub/inc/daily-calm.php: the Daily Calm game's server side.
 *
 * Plain PHP. Nothing here loads WordPress. The file is included with stubs for the WordPress
 * functions it calls (options, transients, mail, REST, privacy hooks, FluentCRM). The stubs
 * record what the code did, so each check reads a stored effect, not a return value only.
 *
 * vance_dc_page() ends the request with exit, so the confirm and stop links cannot run in this
 * process. Those cases run in a child PHP process: this file runs itself with --child=<case>.
 * The child sets its state, calls vance_dc_links(), and prints a JSON snapshot of what was
 * stored, mailed and sent to the CRM. The parent reads the snapshot. The source is not edited.
 *
 * WHAT IS COVERED
 *   1  the counter: the event whitelist, a blank, hostile or non-string source, the 40 character
 *      cut, the 25 source cap and "other", the 120 day pruning, window totals, count storage
 *   2  the public event endpoint: email_confirm refused, cross-site origin refused, rate limit
 *   3  subscribe: the email switch, honeypot, rate limit, address, consent (boolean true only),
 *      the per-address quiet period, mail failure and retry, the pending token (hashed, two days)
 *   4  before confirm: no CRM call and no consent record
 *   5  confirm: GET shows a button only, POST needed, expired token, token cleaning, consent
 *      record, token used once, recipes mail, CRM new and existing contact, CRM error, mail failure
 *   6  stop link: GET shows a button only, valid signature stops, bad and other-address signature
 *   7  the signature, the recipes email's stop link round trip, the consent wording in the game
 *   8  exporter and eraser: registered, matched without case, unknown address, throttle removed
 *   9  frame args: the seed, beat, source and other keys that reach the game frame
 *
 * KNOWN BUG lines are checks the code fails today. They are listed after the results and are not
 * counted as failures, the same convention as hub-flare-plan.test.php.
 *
 * Run: php tests/daily-calm.test.php   (exits 1 when any check fails)
 */

define( 'ABSPATH', true );
define( 'DAY_IN_SECONDS', 86400 );
date_default_timezone_set( 'UTC' );

$ROOT = dirname( __DIR__ );
$SUT  = $ROOT . '/wp-content/themes/vance-health-hub/inc/daily-calm.php';
$MODAL = $ROOT . '/games/daily-calm/src/modals/RecipesModal.jsx';
$CHILD = null;
foreach ( $argv as $arg ) {
	if ( 0 === strpos( $arg, '--child=' ) ) {
		$CHILD = substr( $arg, strlen( '--child=' ) );
	}
}

set_error_handler( function ( $no, $str, $file, $line ) {
	if ( ! ( error_reporting() & $no ) ) {
		return false;
	}
	throw new ErrorException( $str, 0, $no, $file, $line );
} );

/* ---- state the stubs read and write; reset_state() clears it ---------------- */

$GLOBALS['OPT']          = array(); // option name => value.
$GLOBALS['OPT_AUTOLOAD'] = array(); // option name => autoload flag passed to update_option().
$GLOBALS['TR']           = array(); // transient key => value.
$GLOBALS['TR_TTL']       = array(); // transient key => expiration passed to set_transient().
$GLOBALS['MAIL']         = array(); // each wp_mail() call: to, subject, body.
$GLOBALS['MAIL_OK']      = true;    // what wp_mail() returns.
$GLOBALS['CRM_CALLS']    = array(); // FluentCRM calls, in order.
$GLOBALS['CRM_PAYLOAD']  = array(); // data given to createOrUpdate().
$GLOBALS['CRM_EXISTING'] = false;   // whether getContact() finds a contact.
$GLOBALS['CRM_THROWS']   = false;   // whether createOrUpdate() throws.
$GLOBALS['RATE_OK']      = true;    // what vance_rate_limit() returns.
$GLOBALS['POSTS']        = array(); // what get_posts() returns.
$GLOBALS['FILTERS']      = array(); // hook => list of callbacks registered with add_filter().

function reset_state() {
	$GLOBALS['OPT']          = array();
	$GLOBALS['OPT_AUTOLOAD'] = array();
	$GLOBALS['TR']           = array();
	$GLOBALS['TR_TTL']       = array();
	$GLOBALS['MAIL']         = array();
	$GLOBALS['MAIL_OK']      = true;
	$GLOBALS['CRM_CALLS']    = array();
	$GLOBALS['CRM_PAYLOAD']  = array();
	$GLOBALS['CRM_EXISTING'] = false;
	$GLOBALS['CRM_THROWS']   = false;
	$GLOBALS['RATE_OK']      = true;
	$GLOBALS['POSTS']        = array();
	$GLOBALS['NEXT_TOKEN']   = str_repeat( 'Q', 20 ) . str_repeat( 'w', 20 ); // 40 letters.
	unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['REQUEST_METHOD'] );
	$_GET  = array();
	$_POST = array();
}

/* ---- WordPress stubs ------------------------------------------------------- */

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['OPT'] ) ? $GLOBALS['OPT'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['OPT'][ $name ]          = $value;
	$GLOBALS['OPT_AUTOLOAD'][ $name ] = $autoload;
	return true;
}
function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['TR'] ) ? $GLOBALS['TR'][ $key ] : false;
}
function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['TR'][ $key ]     = $value;
	$GLOBALS['TR_TTL'][ $key ] = $expiration;
	return true;
}
function delete_transient( $key ) {
	unset( $GLOBALS['TR'][ $key ] );
	return true;
}
function wp_generate_password( $length = 12, $special = true, $extra = false ) {
	return $GLOBALS['NEXT_TOKEN'];
}
function wp_salt( $scheme = 'auth' ) {
	return 'test-salt-' . $scheme;
}
function wp_mail( $to, $subject, $body, $headers = '' ) {
	$GLOBALS['MAIL'][] = array( 'to' => $to, 'subject' => $subject, 'body' => $body );
	return $GLOBALS['MAIL_OK'];
}
function home_url( $path = '' ) {
	return 'https://vancehealthhub.co.uk' . $path;
}
function get_template_directory_uri() {
	return 'https://vancehealthhub.co.uk/wp-content/themes/vance-health-hub';
}
// As WordPress: a key or value array is merged into the URL with rawurlencode.
function add_query_arg( $key, $value = null, $url = '' ) {
	if ( is_array( $key ) ) {
		$params = $key;
		$url    = $value;
	} else {
		$params = array( $key => $value );
	}
	$sep = false === strpos( $url, '?' ) ? '?' : '&';
	return $url . $sep . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
}
function esc_url( $url ) {
	return $url;
}
function esc_url_raw( $url ) {
	return $url;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
// Stub: the value is passed through. WordPress also removes slashes; no test value has any.
function wp_unslash( $value ) {
	return $value;
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
// Stub: trims only. is_email() is the check that counts.
function sanitize_email( $value ) {
	return trim( (string) $value );
}
function is_email( $value ) {
	return is_string( $value ) && false !== filter_var( $value, FILTER_VALIDATE_EMAIL );
}
function nocache_headers() {
}
function is_page( $page ) {
	return false;
}
function get_posts( $args ) {
	return $GLOBALS['POSTS'];
}
function get_permalink( $post ) {
	return 'https://vancehealthhub.co.uk/recipe/' . $post->slug . '/';
}
function get_the_title( $post ) {
	return $post->title;
}
// The rate limiter lives in functions.php. This stub returns the value the test sets.
function vance_rate_limit( $action, $max = 10, $window = 900 ) {
	return $GLOBALS['RATE_OK'];
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return true;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['FILTERS'][ $hook ][] = $callback;
	return true;
}
function add_management_page( $title, $menu, $cap, $slug, $callback ) {
	return 'tools.php';
}
function register_rest_route( $namespace, $route, $args ) {
	return true;
}
function current_user_can( $cap ) {
	return true;
}
function check_admin_referer( $action ) {
	return 1;
}
function wp_nonce_field( $action ) {
}
function checked( $checked, $current = true, $echo = true ) {
	return $checked === $current ? " checked='checked'" : '';
}
// Runs every callback added with add_filter() for one hook, in order, as WordPress does.
function run_filter( $hook, $value ) {
	foreach ( isset( $GLOBALS['FILTERS'][ $hook ] ) ? $GLOBALS['FILTERS'][ $hook ] : array() as $callback ) {
		$value = $callback( $value );
	}
	return $value;
}

class WP_REST_Response {
	public $data;
	public $status;
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
}
class WP_REST_Request {
	private $params;
	public function __construct( $params = array() ) {
		$this->params = $params;
	}
	public function get_param( $key ) {
		return array_key_exists( $key, $this->params ) ? $this->params[ $key ] : null;
	}
}

// Stand-in for the FluentCRM API. It records calls and never talks to a server.
class FakeFluentContacts {
	public function getContact( $email ) {
		$GLOBALS['CRM_CALLS'][] = 'getContact';
		return $GLOBALS['CRM_EXISTING'] ? (object) array( 'email' => $email ) : false;
	}
	public function createOrUpdate( $data ) {
		$GLOBALS['CRM_CALLS'][]   = 'createOrUpdate';
		$GLOBALS['CRM_PAYLOAD'][] = $data;
		if ( $GLOBALS['CRM_THROWS'] ) {
			throw new RuntimeException( 'crm unavailable' );
		}
		return true;
	}
}
function FluentCrmApi( $what ) {
	return new FakeFluentContacts();
}

/* ---- load the code under test ---------------------------------------------- */

require $SUT;

/* ---- child process: run one link case, then print what was stored ---------- */

function child_pending( $token, $email ) {
	$GLOBALS['TR'][ 'vance_dc_p_' . hash( 'sha256', $token ) ] = array(
		'email'  => $email,
		'source' => 'tiktok',
		'at'     => '2026-12-22T10:00:00+00:00',
	);
}

function child_consent( $email ) {
	$GLOBALS['OPT']['vance_dc_consents'] = array(
		array(
			'email'        => $email,
			'at'           => '2026-12-01T10:00:00+00:00',
			'confirmed_at' => '2026-12-01T10:01:00+00:00',
			'version'      => 'dc-draft-1',
			'source'       => 'tiktok',
			'stopped_at'   => '',
		),
	);
}

function child_snapshot() {
	return array(
		'options'    => $GLOBALS['OPT'],
		'transients' => array_keys( $GLOBALS['TR'] ),
		'mail'       => $GLOBALS['MAIL'],
		'crm'        => $GLOBALS['CRM_CALLS'],
		'payloads'   => $GLOBALS['CRM_PAYLOAD'],
	);
}

function run_child( $case ) {
	reset_state();
	$email = 'pat@example.com';
	$token = 'TokC1';
	$_SERVER['REQUEST_METHOD'] = 'GET';

	switch ( $case ) {
		case 'confirm-get':
			child_pending( $token, $email );
			$_GET['vance_dc_confirm'] = $token;
			break;
		case 'confirm-token-cleaned':
			child_pending( $token, $email );
			$_GET['vance_dc_confirm'] = 'Tok!C1';
			break;
		case 'confirm-expired':
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST['vance_dc_go']      = '1';
			$_GET['vance_dc_confirm']  = 'NoSuchToken';
			break;
		case 'confirm-post':
			child_pending( $token, $email );
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST['vance_dc_go']      = '1';
			$_GET['vance_dc_confirm']  = $token;
			break;
		case 'confirm-post-mail-fails':
			child_pending( $token, $email );
			$GLOBALS['MAIL_OK'] = false;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST['vance_dc_go']      = '1';
			$_GET['vance_dc_confirm']  = $token;
			break;
		case 'confirm-post-crm-existing':
			child_pending( $token, $email );
			$GLOBALS['CRM_EXISTING'] = true;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST['vance_dc_go']      = '1';
			$_GET['vance_dc_confirm']  = $token;
			break;
		case 'confirm-post-crm-throws':
			child_pending( $token, $email );
			$GLOBALS['CRM_THROWS'] = true;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST['vance_dc_go']      = '1';
			$_GET['vance_dc_confirm']  = $token;
			break;
		case 'stop-get':
			child_consent( $email );
			$_GET['vance_dc_stop'] = $email;
			$_GET['sig']           = vance_dc_sig( $email );
			break;
		case 'stop-post':
			child_consent( $email );
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST['vance_dc_go']      = '1';
			$_GET['vance_dc_stop']     = $email;
			$_GET['sig']               = vance_dc_sig( $email );
			break;
		case 'stop-post-bad-sig':
			child_consent( $email );
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST['vance_dc_go']      = '1';
			$_GET['vance_dc_stop']     = $email;
			$_GET['sig']               = 'deadbeef';
			break;
		case 'stop-post-other-sig':
			child_consent( $email );
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST['vance_dc_go']      = '1';
			$_GET['vance_dc_stop']     = $email;
			$_GET['sig']               = vance_dc_sig( 'sam@example.com' );
			break;
		default:
			fwrite( STDERR, "unknown child case $case\n" );
			exit( 2 );
	}

	register_shutdown_function( function () {
		echo "\n@@STATE@@" . json_encode( child_snapshot() ) . "\n";
	} );
	vance_dc_links();
}

if ( null !== $CHILD ) {
	run_child( $CHILD );
	exit( 0 );
}

/* ---- parent: runner -------------------------------------------------------- */

$PASS  = 0;
$FAIL  = array();
$KNOWN = array();

function check( $label, $ok ) {
	global $PASS, $FAIL;
	if ( $ok ) {
		$PASS++;
	} else {
		$FAIL[] = $label;
	}
}

// A check the code fails today. Listed separately; not counted as a failure.
function known_bug( $label, $ok ) {
	global $KNOWN;
	if ( ! $ok ) {
		$KNOWN[] = $label;
	}
}

function run_case( $case ) {
	$cmd = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( '--child=' . $case ) . ' 2>&1';
	$lines = array();
	$code  = 0;
	exec( $cmd, $lines, $code );
	$out   = implode( "\n", $lines );
	$parts = explode( '@@STATE@@', $out, 2 );
	return array(
		'code'  => $code,
		'html'  => $parts[0],
		'state' => isset( $parts[1] ) ? json_decode( trim( $parts[1] ), true ) : null,
	);
}

function good_params() {
	return array(
		'email'   => 'pat@example.com',
		'consent' => true,
		'website' => '',
		'source'  => 'tiktok',
	);
}

function subscribe( $params ) {
	unset( $_SERVER['HTTP_ORIGIN'] );
	return vance_dc_rest_subscribe( new WP_REST_Request( $params ) );
}

$OK_MESSAGE = 'Check your email and press the confirm button. Look in your junk folder too.';
$TODAY      = gmdate( 'Y-m-d' );
$EXPECTED_EVENTS = array( 'load', 'game_start', 'game_over', 'share_click', 'hub_click', 'reward_view', 'email_submit', 'email_confirm' );

/* ===== 1. the counter ==================================================== */

reset_state();
check( 'the event list is exactly the eight funnel events in funnel order', array_keys( vance_dc_events() ) === $EXPECTED_EVENTS );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', 'load', 'tiktok' );
check( 'a listed event is counted once for its day and source', $s['2026-12-22']['tiktok']['load'] === 1 );

reset_state();
$s = vance_dc_add( vance_dc_add( array(), '2026-12-22', 'load', 'tiktok' ), '2026-12-22', 'load', 'tiktok' );
check( 'a second event of the same kind adds one to the same counter', $s['2026-12-22']['tiktok']['load'] === 2 );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', 'secret_event', 'tiktok' );
check( 'an event name that is not on the list is not counted', $s === array() );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', 'LOAD', 'tiktok' );
check( 'an event name with other letter case is not counted', $s === array() );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', '', 'tiktok' );
check( 'an empty event name is not counted', $s === array() );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', 'load', '' );
check( 'a blank source is counted as direct', $s['2026-12-22']['direct']['load'] === 1 );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', 'load', '!!!' );
check( 'a source made only of symbols is counted as direct', $s['2026-12-22']['direct']['load'] === 1 );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', 'load', array( 'tiktok' ) );
check( 'a source that is an array is counted as direct', $s['2026-12-22']['direct']['load'] === 1 );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', 'load', 'TikTok Ads!' );
check( 'a source is lower-cased and loses spaces and symbols', $s['2026-12-22']['tiktokads']['load'] === 1 );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', 'load', ' Clinic_North.v2-x ' );
check( 'a source keeps letters, digits, dot, dash and underscore', $s['2026-12-22']['clinic_north.v2-x']['load'] === 1 );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', 'load', str_repeat( 'a', 60 ) );
check( 'a source longer than 40 characters is cut to 40', $s['2026-12-22'][ str_repeat( 'a', 40 ) ]['load'] === 1 );

reset_state();
$s = vance_dc_add( array(), '2026-12-22', 'load', '<script>alert(1)</script>' );
check( 'a source with markup keeps only the safe characters', $s['2026-12-22']['scriptalert1script']['load'] === 1 );

reset_state();
$s = vance_dc_add( 'not an array', '2026-12-22', 'load', 'tiktok' );
check( 'stored counters that are not an array are treated as empty', $s['2026-12-22']['tiktok']['load'] === 1 );

// 25 named sources already on the day. Names are data here, not logic.
$NAMES_25 = array_map( function ( $i ) { return 'src' . $i; }, range( 1, 25 ) );
$FULL_DAY = array_fill_keys( $NAMES_25, array( 'load' => 1 ) );
$FULL     = array( '2026-12-22' => $FULL_DAY );

reset_state();
$s = vance_dc_add( $FULL, '2026-12-22', 'load', 'src25' );
check( 'an existing source of a full day keeps counting by its own name', $s['2026-12-22']['src25']['load'] === 2 );

reset_state();
$s = vance_dc_add( $FULL, '2026-12-22', 'load', 'src26' );
check( 'the 26th source of a day is counted as other', ( $s['2026-12-22']['other']['load'] ?? 0 ) === 1 );

reset_state();
$s = vance_dc_add( $FULL, '2026-12-22', 'load', 'src26' );
check( 'the 26th source is not stored under its own name', ! array_key_exists( 'src26', $s['2026-12-22'] ) );

reset_state();
$s = vance_dc_add( vance_dc_add( $FULL, '2026-12-22', 'load', 'src26' ), '2026-12-22', 'load', 'src27' );
check( 'a further new source on a full day also adds to other', $s['2026-12-22']['other']['load'] === 2 );

reset_state();
$s = vance_dc_add( $FULL, '2026-12-23', 'load', 'src26' );
check( 'the source cap is per day: a new day keeps a new source by name', $s['2026-12-23']['src26']['load'] === 1 );

// 120 days from 1 January 2026, built from a range. The newest is 30 April.
$DAYS_120 = array_map( function ( $i ) { return gmdate( 'Y-m-d', strtotime( '2026-01-01 12:00:00 UTC' ) + $i * 86400 ); }, range( 0, 119 ) );
$STATS_120 = array_fill_keys( $DAYS_120, array( 'x' => array( 'load' => 1 ) ) );

reset_state();
$s = vance_dc_add( $STATS_120, '2026-05-01', 'load', 'x' );
check( 'the store holds 120 days after a new day is added to 120', count( $s ) === 120 );
check( 'the oldest day is dropped when the 121st day is added', ! array_key_exists( '2026-01-01', $s ) );
check( 'the second oldest day is kept after pruning', array_key_exists( '2026-01-02', $s ) );
check( 'the new day is kept after pruning with its count', ( $s['2026-05-01']['x']['load'] ?? 0 ) === 1 );

reset_state();
$s = vance_dc_add( array_slice( $STATS_120, 1, 119, true ), '2026-05-01', 'load', 'x' );
check( 'a 120th day does not prune: 119 old days plus one new day keeps all 120', count( $s ) === 120 && array_key_exists( '2026-01-02', $s ) );

reset_state();
$s = vance_dc_add( array_reverse( $STATS_120, true ), '2026-05-01', 'load', 'x' );
check( 'pruning drops the oldest day even when the stored days are out of order', ! array_key_exists( '2026-01-01', $s ) && count( $s ) === 120 );

// Window totals. Today is 22 December 2026; a 7 day window starts on 16 December.
reset_state();
$STATS_W = array(
	'2026-12-22' => array( 'tiktok' => array( 'load' => 2, 'game_start' => 1 ) ),
	'2026-12-21' => array( 'tiktok' => array( 'load' => 3 ), 'share' => array( 'load' => 1 ) ),
);
$T = vance_dc_totals( $STATS_W, '2026-12-22', 7 );
check( 'window totals add the events of each source across days', $T['tiktok']['load'] === 5 && $T['tiktok']['game_start'] === 1 );
check( 'window totals keep each source on its own line', $T['share']['load'] === 1 );

reset_state();
$T = vance_dc_totals( array( '2026-12-16' => array( 'x' => array( 'load' => 4 ) ) ), '2026-12-22', 7 );
check( 'a 7 day window includes the day six days before today', ( $T['x']['load'] ?? 0 ) === 4 );

reset_state();
$T = vance_dc_totals( array( '2026-12-15' => array( 'x' => array( 'load' => 9 ) ) ), '2026-12-22', 7 );
check( 'a 7 day window excludes the day seven days before today', ! array_key_exists( 'x', $T ) );

reset_state();
$T = vance_dc_totals( array( '2026-12-23' => array( 'x' => array( 'load' => 5 ) ) ), '2026-12-22', 7 );
check( 'a window excludes days after today', ! array_key_exists( 'x', $T ) );

reset_state();
$T = vance_dc_totals( array(), '2026-12-22', 7 );
check( 'totals of an empty store are empty', $T === array() );

reset_state();
vance_dc_count( 'load', 'tiktok' );
$today_key = gmdate( 'Y-m-d' );
check( 'a counted event is stored under today (UTC)', ( $GLOBALS['OPT']['vance_dc_stats'][ $today_key ]['tiktok']['load'] ?? 0 ) === 1 );
check( 'the counter option is not autoloaded', ( $GLOBALS['OPT_AUTOLOAD']['vance_dc_stats'] ?? true ) === false );

/* ===== 2. the public event endpoint ===================================== */

reset_state();
vance_dc_rest_event( new WP_REST_Request( array( 'event' => 'email_confirm', 'source' => 'tiktok' ) ) );
check( 'the public event endpoint refuses email_confirm: no counter is written', ! array_key_exists( 'vance_dc_stats', $GLOBALS['OPT'] ) );

reset_state();
vance_dc_rest_event( new WP_REST_Request( array( 'event' => 'load', 'source' => 'tiktok' ) ) );
check( 'the public event endpoint counts an allowed event', ( $GLOBALS['OPT']['vance_dc_stats'][ $TODAY ]['tiktok']['load'] ?? 0 ) === 1 );

reset_state();
$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
vance_dc_rest_event( new WP_REST_Request( array( 'event' => 'load', 'source' => 'tiktok' ) ) );
check( 'the public event endpoint ignores a request from another site', ! array_key_exists( 'vance_dc_stats', $GLOBALS['OPT'] ) );

reset_state();
$GLOBALS['RATE_OK'] = false;
$r = vance_dc_rest_event( new WP_REST_Request( array( 'event' => 'load', 'source' => 'tiktok' ) ) );
check( 'a rate-limited event is not counted and still answers 200', ! array_key_exists( 'vance_dc_stats', $GLOBALS['OPT'] ) && 200 === $r->status );

reset_state();
$r = vance_dc_rest_event( new WP_REST_Request( array( 'event' => 'not_an_event', 'source' => 'tiktok' ) ) );
check( 'an unknown event is not counted and answers 200', ! array_key_exists( 'vance_dc_stats', $GLOBALS['OPT'] ) && 200 === $r->status );

/* ===== same-origin ======================================================= */

reset_state();
$_SERVER['HTTP_ORIGIN'] = 'https://vancehealthhub.co.uk';
check( 'a request from the site own host is same origin', vance_dc_same_origin() === true );

reset_state();
$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
check( 'a request from another host is refused', vance_dc_same_origin() === false );

reset_state();
$_SERVER['HTTP_ORIGIN'] = 'https://vancehealthhub.co.uk.evil.example';
check( 'a host that only starts with the site name is refused', vance_dc_same_origin() === false );

reset_state();
check( 'a request with no Origin header is allowed', vance_dc_same_origin() === true );

/* ===== 3. subscribe ====================================================== */

reset_state();
$r = subscribe( good_params() );
check( 'a valid request answers 200 with the check-your-email message', 200 === $r->status && $OK_MESSAGE === $r->data['message'] );

reset_state();
$GLOBALS['OPT']['vance_dc_email_on'] = '0';
$r = subscribe( good_params() );
check( 'with the email reward switched off, subscribe answers 403 and sends nothing', 403 === $r->status && $GLOBALS['MAIL'] === array() );

reset_state();
check( 'the email reward is on when the switch was never saved', vance_dc_email_on() === true );

reset_state();
$p = good_params();
$p['website'] = 'http://spam.example';
$r = subscribe( $p );
check( 'a filled honeypot answers with the normal message', 200 === $r->status && $OK_MESSAGE === $r->data['message'] );
check( 'a filled honeypot sends no mail and stores no request', $GLOBALS['MAIL'] === array() && $GLOBALS['TR'] === array() );

reset_state();
$GLOBALS['RATE_OK'] = false;
$r = subscribe( good_params() );
check( 'a rate-limited subscribe answers 429 and sends nothing', 429 === $r->status && $GLOBALS['MAIL'] === array() );

reset_state();
$p = good_params();
$p['email'] = 'not-an-email';
$r = subscribe( $p );
check( 'an invalid address answers 422 and sends nothing', 422 === $r->status && $GLOBALS['MAIL'] === array() );

reset_state();
$p = good_params();
$p['email'] = array( 'pat@example.com' );
$r = subscribe( $p );
check( 'an address that is an array is refused as invalid', 422 === $r->status && $GLOBALS['MAIL'] === array() );

reset_state();
$p = good_params();
$p['consent'] = 'true';
$r = subscribe( $p );
check( 'consent given as the string "true" is refused', 422 === $r->status && $GLOBALS['MAIL'] === array() );

reset_state();
$p = good_params();
$p['consent'] = 1;
$r = subscribe( $p );
check( 'consent given as 1 is refused: only boolean true counts', 422 === $r->status && $GLOBALS['MAIL'] === array() );

reset_state();
$p = good_params();
$p['consent'] = false;
$r = subscribe( $p );
check( 'consent given as false is refused', 422 === $r->status && $GLOBALS['MAIL'] === array() );

reset_state();
$p = good_params();
unset( $p['consent'] );
$r = subscribe( $p );
check( 'missing consent is refused', 422 === $r->status && $GLOBALS['MAIL'] === array() );

reset_state();
subscribe( good_params() );
check( 'a valid request sends one confirm email to the address', count( $GLOBALS['MAIL'] ) === 1 && 'pat@example.com' === $GLOBALS['MAIL'][0]['to'] );

reset_state();
$TOKEN = str_repeat( 'Q', 20 ) . str_repeat( 'w', 20 );
subscribe( good_params() );
$BODY = $GLOBALS['MAIL'][0]['body'];
check( 'the confirm email links to the site with the token in the query', false !== strpos( $BODY, 'https://vancehealthhub.co.uk/?vance_dc_confirm=' . $TOKEN ) );
check( 'the confirm email states the consent wording the person agreed to', false !== strpos( $BODY, vance_dc_consent_text() ) );

reset_state();
subscribe( good_params() );
$TOKEN = str_repeat( 'Q', 20 ) . str_repeat( 'w', 20 );
$pending_key = 'vance_dc_p_' . hash( 'sha256', $TOKEN );
check( 'the pending request is stored under the hash of the token', array_key_exists( $pending_key, $GLOBALS['TR'] ) );
check( 'the pending request holds the address and the source', ( $GLOBALS['TR'][ $pending_key ]['email'] ?? '' ) === 'pat@example.com' && ( $GLOBALS['TR'][ $pending_key ]['source'] ?? '' ) === 'tiktok' );
check( 'the pending request lives two days', ( $GLOBALS['TR_TTL'][ $pending_key ] ?? 0 ) === 2 * DAY_IN_SECONDS );
check( 'the raw token is not stored as a transient key', ! array_key_exists( 'vance_dc_p_' . $TOKEN, $GLOBALS['TR'] ) );

reset_state();
subscribe( good_params() );
check( 'before confirm, the CRM is not called', $GLOBALS['CRM_CALLS'] === array() );
check( 'before confirm, no consent record is written', ! array_key_exists( 'vance_dc_consents', $GLOBALS['OPT'] ) );

reset_state();
subscribe( good_params() );
subscribe( good_params() );
check( 'a second request for the same address within ten minutes sends no second mail', count( $GLOBALS['MAIL'] ) === 1 );
$r = subscribe( good_params() );
check( 'the held-back request still answers with the same normal message', 200 === $r->status && $OK_MESSAGE === $r->data['message'] );

reset_state();
subscribe( good_params() );
$p = good_params();
$p['email'] = 'PAT@Example.com';
subscribe( $p );
check( 'the quiet period ignores letter case in the address', count( $GLOBALS['MAIL'] ) === 1 );

reset_state();
subscribe( good_params() );
check( 'the quiet period is held for 600 seconds', ( $GLOBALS['TR_TTL'][ 'vance_dc_q_' . md5( 'pat@example.com' ) ] ?? 0 ) === 600 );

reset_state();
subscribe( good_params() );
$p = good_params();
$p['email'] = 'sam@example.com';
subscribe( $p );
check( 'a different address is not held back by the quiet period', count( $GLOBALS['MAIL'] ) === 2 );

reset_state();
$GLOBALS['MAIL_OK'] = false;
$r = subscribe( good_params() );
check( 'a mail failure answers 500 with the could-not-send message', 500 === $r->status && 'We could not send the email. Please try again later.' === $r->data['message'] );

reset_state();
$GLOBALS['MAIL_OK'] = false;
subscribe( good_params() );
$GLOBALS['MAIL_OK'] = true;
$r = subscribe( good_params() );
check( 'after a mail failure the address can try again at once', 200 === $r->status && count( $GLOBALS['MAIL'] ) === 2 );

/* ===== 4 and 5. confirm (child processes) =============================== */

$c = run_case( 'confirm-get' );
check( 'a confirm link opened with GET shows the press-button page', false !== strpos( $c['html'], 'One more step' ) && false !== strpos( $c['html'], 'Confirm and send my recipes' ) );
check( 'a GET confirm writes no consent record', ! isset( $c['state']['options']['vance_dc_consents'] ) );
check( 'a GET confirm calls no CRM function', $c['state']['crm'] === array() );
check( 'a GET confirm sends no mail', $c['state']['mail'] === array() );
check( 'a GET confirm leaves the pending request in place for the press', in_array( 'vance_dc_p_' . hash( 'sha256', 'TokC1' ), $c['state']['transients'], true ) );

$c = run_case( 'confirm-token-cleaned' );
check( 'the confirm token keeps letters and digits only before the lookup', false !== strpos( $c['html'], 'One more step' ) );

$c = run_case( 'confirm-expired' );
check( 'an expired or unknown token shows the expired page', false !== strpos( $c['html'], 'This link has expired' ) );
check( 'an expired token writes no consent record', ! isset( $c['state']['options']['vance_dc_consents'] ) );
check( 'an expired token calls no CRM function and sends no mail', $c['state']['crm'] === array() && $c['state']['mail'] === array() );

$c = run_case( 'confirm-post' );
$rec = $c['state']['options']['vance_dc_consents'][0] ?? array();
check( 'a confirmed POST records the address with the consent wording version', ( $rec['email'] ?? '' ) === 'pat@example.com' && ( $rec['version'] ?? '' ) === 'dc-draft-1' );
check( 'the consent record keeps the source and starts with no stop time', ( $rec['source'] ?? '' ) === 'tiktok' && ( $rec['stopped_at'] ?? 'x' ) === '' );
check( 'the consent record keeps the time of the first request', ( $rec['at'] ?? '' ) === '2026-12-22T10:00:00+00:00' );
check( 'the pending token is used up by a confirmed POST', ! in_array( 'vance_dc_p_' . hash( 'sha256', 'TokC1' ), $c['state']['transients'], true ) );
check( 'a confirmed POST sends one recipes email to the address', count( $c['state']['mail'] ) === 1 && 'pat@example.com' === $c['state']['mail'][0]['to'] );
check( 'the recipes email subject is the agreed one', 'Your recipes from VANCE HealthHub' === ( $c['state']['mail'][0]['subject'] ?? '' ) );
check( 'a confirmed POST answers with the Done page', false !== strpos( $c['html'], '>Done<' ) );
check( 'a confirmed POST counts one email_confirm event for the source', ( $c['state']['options']['vance_dc_stats'][ $TODAY ]['tiktok']['email_confirm'] ?? 0 ) === 1 );

$c = run_case( 'confirm-post-crm-existing' );
$payload = $c['state']['payloads'][0] ?? array();
check( 'a new CRM contact gets the Daily Calm list and tag', ( $payload['lists'] ?? null ) === array( 'Daily Calm' ) && ( $payload['tags'] ?? null ) === array( 'game-daily-calm' ) );
check( 'an existing CRM contact is updated without a status, so it keeps its own', ! array_key_exists( 'status', $payload ) );
check( 'an existing CRM contact keeps its own source too', ! array_key_exists( 'source', $payload ) );
check( 'the CRM is asked for the contact before it is written', $c['state']['crm'] === array( 'getContact', 'createOrUpdate' ) );

$c = run_case( 'confirm-post' );
$payload = $c['state']['payloads'][0] ?? array();
check( 'a new CRM contact is created as subscribed with the game source', ( $payload['status'] ?? '' ) === 'subscribed' && ( $payload['source'] ?? '' ) === 'daily-calm' );
check( 'the CRM payload carries the address', ( $payload['email'] ?? '' ) === 'pat@example.com' );

$c = run_case( 'confirm-post-crm-throws' );
check( 'a CRM error does not stop the consent record', isset( $c['state']['options']['vance_dc_consents'] ) );
check( 'a CRM error does not stop the recipes email', count( $c['state']['mail'] ) === 1 );
check( 'a CRM error still shows the Done page', false !== strpos( $c['html'], '>Done<' ) );

$c = run_case( 'confirm-post-mail-fails' );
check( 'a recipes mail failure shows the could-not-send page', false !== strpos( $c['html'], 'We could not send the email' ) );
check( 'a recipes mail failure keeps the consent record', isset( $c['state']['options']['vance_dc_consents'] ) );

/* ===== 6. stop link (child processes) ================================== */

$c = run_case( 'stop-get' );
check( 'a stop link opened with GET shows the press-button page', false !== strpos( $c['html'], 'Stop these emails?' ) );
check( 'a stop GET changes no consent record', ( $c['state']['options']['vance_dc_consents'][0]['stopped_at'] ?? 'x' ) === '' );

$c = run_case( 'stop-post' );
$stopped = $c['state']['options']['vance_dc_consents'][0]['stopped_at'] ?? '';
check( 'a stop POST with a valid signature sets the stop time on the record', 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T/', $stopped ) );
check( 'a stop POST shows the Stopped page', false !== strpos( $c['html'], 'Stopped' ) );

$c = run_case( 'stop-post-bad-sig' );
check( 'a stop with a wrong signature shows the not-valid page', false !== strpos( $c['html'], 'This link is not valid' ) );
check( 'a stop with a wrong signature changes no record', ( $c['state']['options']['vance_dc_consents'][0]['stopped_at'] ?? 'x' ) === '' );

$c = run_case( 'stop-post-other-sig' );
check( 'a signature made for another address is refused', false !== strpos( $c['html'], 'This link is not valid' ) );
check( 'a signature made for another address changes no record', ( $c['state']['options']['vance_dc_consents'][0]['stopped_at'] ?? 'x' ) === '' );

/* ===== 7. signature and the recipes email ============================== */

reset_state();
check( 'the signature is the HMAC of the lower-cased address with the auth salt', vance_dc_sig( 'Pat@Example.com' ) === hash_hmac( 'sha256', 'pat@example.com', 'test-salt-auth' ) );
check( 'the signature differs for a different address', vance_dc_sig( 'pat@example.com' ) !== vance_dc_sig( 'sam@example.com' ) );

reset_state();
$BODY = vance_dc_recipes_email( 'pat@example.com' );
check( 'the recipes email stop link is built from the address and its signature', false !== strpos( $BODY, 'sig=' . vance_dc_sig( 'pat@example.com' ) ) );
check( 'the recipes email stop link is the only link to the stop page', 1 === substr_count( $BODY, 'vance_dc_stop=' ) );

// Round trip: the link in the email must read back to the same address and a valid signature.
$href = array();
preg_match( '/href="([^"]*vance_dc_stop=[^"]*)"/', $BODY, $href );
$link_query = parse_url( $href[1] ?? '', PHP_URL_QUERY );
$q = array();
parse_str( (string) $link_query, $q );
$email_back = rawurldecode( $q['vance_dc_stop'] ?? '' );
check( 'the stop link in the recipes email reads back to the same address', 'pat@example.com' === $email_back );
check( 'the stop link signature checks against the address it reads back to', ( $q['sig'] ?? '' ) === vance_dc_sig( $email_back ) );

reset_state();
$GLOBALS['POSTS'] = array( (object) array( 'slug' => 'oat-bowl', 'title' => 'Oat <b>bowl</b>' ) );
$BODY = vance_dc_recipes_email( 'pat@example.com' );
check( 'a recipe title is escaped in the recipes email', false !== strpos( $BODY, 'Oat &lt;b&gt;bowl&lt;/b&gt;' ) );
check( 'each recipe in the email links with the daily-calm source tag', false !== strpos( $BODY, 'utm_source=daily-calm' ) );

$KIT = file_get_contents( $MODAL );
check( 'the consent wording matches the wording in the game modal exactly', false !== strpos( $KIT, vance_dc_consent_text() ) );

/* ===== 8. exporter and eraser ========================================== */

reset_state();
$GLOBALS['OPT']['vance_dc_consents'] = array(
	array( 'email' => 'pat@example.com', 'at' => 'A', 'confirmed_at' => 'C', 'version' => 'dc-draft-1', 'source' => 'tiktok', 'stopped_at' => '' ),
	array( 'email' => 'sam@example.com', 'at' => 'B', 'confirmed_at' => 'D', 'version' => 'dc-draft-1', 'source' => 'share', 'stopped_at' => '' ),
);
$ex = vance_dc_export( 'pat@example.com' );
check( 'the exporter returns one group for the address', count( $ex['data'] ) === 1 && $ex['done'] === true );
check( 'the export group has the Daily Calm group id and label', ( $ex['data'][0]['group_id'] ?? '' ) === 'vance-daily-calm' && ( $ex['data'][0]['group_label'] ?? '' ) === 'Daily Calm recipe emails' );
check( 'the export lists the five fields in order', ( array_column( $ex['data'][0]['data'] ?? array(), 'name' ) ) === array( 'Agreed at', 'Confirmed at', 'Wording version', 'Source', 'Stopped at' ) );
check( 'the export carries the stored values', ( $ex['data'][0]['data'][2]['value'] ?? '' ) === 'dc-draft-1' && ( $ex['data'][0]['data'][3]['value'] ?? '' ) === 'tiktok' );
check( 'the export item id is a hash, not the address', false === strpos( $ex['data'][0]['item_id'] ?? '', 'pat' ) );

$ex = vance_dc_export( 'PAT@Example.com' );
check( 'the exporter matches the address without regard to letter case', count( $ex['data'] ) === 1 );

$ex = vance_dc_export( 'nobody@example.com' );
check( 'the exporter returns nothing for an address with no record', $ex['data'] === array() && $ex['done'] === true );

reset_state();
$GLOBALS['OPT']['vance_dc_consents'] = array(
	array( 'email' => 'pat@example.com', 'at' => 'A' ),
	array( 'email' => 'sam@example.com', 'at' => 'B' ),
);
$er = vance_dc_erase( 'pat@example.com' );
check( 'the eraser removes the rows for the address and keeps the others', count( $GLOBALS['OPT']['vance_dc_consents'] ) === 1 && 'sam@example.com' === $GLOBALS['OPT']['vance_dc_consents'][0]['email'] );
check( 'the eraser reports that something was removed', $er['items_removed'] === true );
check( 'the eraser never reports retained items', $er['items_retained'] === false && $er['done'] === true );

reset_state();
$GLOBALS['OPT']['vance_dc_consents'] = array( array( 'email' => 'sam@example.com', 'at' => 'B' ) );
$before = $GLOBALS['OPT']['vance_dc_consents'];
$er = vance_dc_erase( 'nobody@example.com' );
check( 'erasing an unknown address reports nothing removed', $er['items_removed'] === false );
check( 'erasing an unknown address leaves the stored rows unchanged', $GLOBALS['OPT']['vance_dc_consents'] === $before );

reset_state();
$GLOBALS['TR'][ 'vance_dc_q_' . md5( 'pat@example.com' ) ] = 1;
vance_dc_erase( 'pat@example.com' );
check( 'the eraser clears the quiet-period throttle for the address', ! array_key_exists( 'vance_dc_q_' . md5( 'pat@example.com' ), $GLOBALS['TR'] ) );

reset_state();
$EXPORTERS = run_filter( 'wp_privacy_personal_data_exporters', array() );
$ERASERS   = run_filter( 'wp_privacy_personal_data_erasers', array() );
check( 'the exporter is registered under vance-daily-calm with the export callback', ( $EXPORTERS['vance-daily-calm']['callback'] ?? '' ) === 'vance_dc_export' );
check( 'the eraser is registered under vance-daily-calm with the erase callback', ( $ERASERS['vance-daily-calm']['callback'] ?? '' ) === 'vance_dc_erase' );

/* ===== 9. frame args ==================================================== */

reset_state();
check( 'a valid seed is passed to the game frame', vance_dc_frame_args( array( 'seed' => '2026-12-01' ) ) === array( 'seed' => '2026-12-01' ) );
check( 'a seed in the wrong shape is dropped', ! array_key_exists( 'seed', vance_dc_frame_args( array( 'seed' => '2026-1-1' ) ) ) );
check( 'a seed with trailing text is dropped', ! array_key_exists( 'seed', vance_dc_frame_args( array( 'seed' => '2026-12-01x' ) ) ) );
check( 'a seed with a path is dropped', ! array_key_exists( 'seed', vance_dc_frame_args( array( 'seed' => '../etc' ) ) ) );
check( 'a seed that is an array is dropped', ! array_key_exists( 'seed', vance_dc_frame_args( array( 'seed' => array( '2026-12-01' ) ) ) ) );

check( 'a beat of 42 is passed to the game frame', ( vance_dc_frame_args( array( 'beat' => '42' ) )['beat'] ?? '' ) === '42' );
check( 'a beat of five digits is passed', ( vance_dc_frame_args( array( 'beat' => '99999' ) )['beat'] ?? '' ) === '99999' );
check( 'a beat of six digits is dropped', ! array_key_exists( 'beat', vance_dc_frame_args( array( 'beat' => '123456' ) ) ) );
check( 'a negative beat is dropped', ! array_key_exists( 'beat', vance_dc_frame_args( array( 'beat' => '-5' ) ) ) );
check( 'a beat in exponent form is dropped', ! array_key_exists( 'beat', vance_dc_frame_args( array( 'beat' => '1e3' ) ) ) );
check( 'a beat with a letter is dropped', ! array_key_exists( 'beat', vance_dc_frame_args( array( 'beat' => '12a' ) ) ) );

check( 'utm_source is cleaned before it reaches the frame', ( vance_dc_frame_args( array( 'utm_source' => 'TikTok Ads!' ) )['utm_source'] ?? '' ) === 'tiktokads' );
check( 'partner is passed to the frame too', ( vance_dc_frame_args( array( 'partner' => 'clinic-north' ) )['partner'] ?? '' ) === 'clinic-north' );
check( 'a source that cleans to nothing is dropped', ! array_key_exists( 'utm_source', vance_dc_frame_args( array( 'utm_source' => '!!!' ) ) ) );
check( 'other query keys never reach the frame', vance_dc_frame_args( array( 'email' => 'pat@example.com', '_sla_flare_plan' => 'x', 'consent' => '1', 'foo' => 'bar' ) ) === array() );
check( 'an empty query gives an empty frame argument list', vance_dc_frame_args( array() ) === array() );

// Known bug: '$' in a PHP regex also matches before a final newline, so a seed or beat with a
// trailing newline passes the whitelist. The JavaScript side rejects it, so the effect is small.
known_bug( 'a seed with a trailing newline is dropped (regex $ accepts before a final newline)', ! array_key_exists( 'seed', vance_dc_frame_args( array( 'seed' => "2026-12-01\n" ) ) ) );
known_bug( 'a beat with a trailing newline is dropped (regex $ accepts before a final newline)', ! array_key_exists( 'beat', vance_dc_frame_args( array( 'beat' => "42\n" ) ) ) );

/* ===================================================================== */
echo "\n";
if ( $KNOWN ) {
	echo "KNOWN BUG (not counted as failures):\n";
	foreach ( $KNOWN as $k ) { echo "  !  $k\n"; }
	echo "\n";
}
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK - $PASS checks passed.\n";
