<?php
/**
 * Tests for wp-content/themes/vance-health-hub/inc/daily-calm-rewards.php: the B-Vance waitlist and
 * saved points for the Daily Calm game. Also the mail limit in the recipes subscribe handler in
 * inc/daily-calm.php.
 *
 * Plain PHP. Nothing here loads WordPress. Both files are included with stubs for the WordPress
 * functions they call. The stubs record what the code did, so each check reads a stored effect
 * (an option, a transient, a mail, a CRM call), not only a return value.
 *
 * vance_dc_page() ends the request with exit. The confirm link is therefore run in a child PHP
 * process (this file run with --child=<case> --out=<file>). The child writes a JSON snapshot of
 * what was stored from a shutdown function, and the parent reads it.
 *
 * WHAT IS COVERED
 *   1  the switch: off refuses join and save, config hides the consent text, on shows it
 *   2  join validation: email, consent (boolean true only), key shape, honeypot, rate limit,
 *      level and points clamps, friend code cleaning, the pending record holds the key hash
 *   3  before the button press: nothing stored against the address, no CRM call, no consent row
 *   4  mail limits: 3 a day per inbox (gmail dots, +tags, googlemail), 300 a day for the site,
 *      the same limits applied by the recipes subscribe handler, the counters and their expiry
 *   5  the button press (child process): GET shows the button and confirms nothing, POST confirms
 *   6  confirm: player, key map, code map, consent row, key cap of 5, existing player kept,
 *      friend credit once, not for self, friend cap of 30, CRM new and existing contact, CRM error
 *   7  add_run: score cap 5000, daily cap 10000, 20 runs, streak bonus, one level a day, reset
 *   8  save: a bad or unknown key, the read-only call, a run, the response never has the email
 *   9  tiers: the same thresholds as TIERS in the game's logic.js
 *  10  the dashboard card: hidden when off, for an unverified email, without a player; shown with
 *      the friend link and no address
 *  11  export and erase; both are registered as privacy callbacks
 *  12  security points of 22 December 2026: the mail counter per form, reserve and release
 *      (failed send, lock not obtained, fake $wpdb), the switch on the confirm link, the
 *      linked and unlinked confirm, the friend inbox counted once, the double press,
 *      erase of waiting requests
 *
 * Run: php tests/daily-calm-rewards.test.php   (exits 1 when any check fails)
 */

define( 'ABSPATH', true );
define( 'DAY_IN_SECONDS', 86400 );
date_default_timezone_set( 'UTC' );
ini_set( 'error_log', sys_get_temp_dir() . '/vance-dc-rewards-test-errors.log' );

$ROOT    = dirname( __DIR__ );
$SUT_DC  = $ROOT . '/wp-content/themes/vance-health-hub/inc/daily-calm.php';
$SUT_RW  = $ROOT . '/wp-content/themes/vance-health-hub/inc/daily-calm-rewards.php';
$CHILD   = null;
$OUT     = null;
$STATE   = '';
foreach ( $argv as $arg ) {
	if ( 0 === strpos( $arg, '--child=' ) ) {
		$CHILD = substr( $arg, strlen( '--child=' ) );
	}
	if ( 0 === strpos( $arg, '--out=' ) ) {
		$OUT = substr( $arg, strlen( '--out=' ) );
	}
	if ( 0 === strpos( $arg, '--state=' ) ) {
		$STATE = substr( $arg, strlen( '--state=' ) );
	}
}

set_error_handler( function ( $no, $str, $file, $line ) {
	if ( ! ( error_reporting() & $no ) ) {
		return false;
	}
	throw new ErrorException( $str, 0, $no, $file, $line );
} );

/* ---- state the stubs read and write; reset_state() clears it ---------------- */

$GLOBALS['OPT']         = array(); // option name => value.
$GLOBALS['TR']          = array(); // transient key => value.
$GLOBALS['TR_TTL']      = array(); // transient key => expiration passed to set_transient().
$GLOBALS['MAIL']        = array(); // each wp_mail() call: to, subject, body.
$GLOBALS['MAIL_OK']     = true;    // what wp_mail() returns.
$GLOBALS['CRM_CALLS']   = array(); // FluentCRM calls, in order.
$GLOBALS['CRM_PAYLOAD'] = array(); // data given to createOrUpdate().
$GLOBALS['CRM_EXISTING'] = false;  // whether getContact() finds a contact.
$GLOBALS['CRM_THROWS']  = false;   // whether createOrUpdate() throws.
$GLOBALS['RATE_OK']     = true;    // what vance_rate_limit() returns.
$GLOBALS['USERMETA']    = array(); // user id => meta key => value.
$GLOBALS['NEXT_TOKEN']  = '';      // what wp_generate_password() returns, cut to the length asked.
$GLOBALS['LOCK_GRANT']  = true;    // what GET_LOCK() returns: true gives '1' (lock obtained), false gives '0'.
$GLOBALS['LOCK_CALLS']  = array(); // each lock call, in order: op (get or release) and lock name.

function reset_state() {
	$GLOBALS['LOCK_GRANT']   = true;
	$GLOBALS['LOCK_CALLS']   = array();
	$GLOBALS['OPT']          = array();
	$GLOBALS['TR']           = array();
	$GLOBALS['TR_TTL']       = array();
	$GLOBALS['MAIL']         = array();
	$GLOBALS['MAIL_OK']      = true;
	$GLOBALS['CRM_CALLS']    = array();
	$GLOBALS['CRM_PAYLOAD']  = array();
	$GLOBALS['CRM_EXISTING'] = false;
	$GLOBALS['CRM_THROWS']   = false;
	$GLOBALS['RATE_OK']      = true;
	$GLOBALS['USERMETA']     = array();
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
	$GLOBALS['OPT'][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['OPT'][ $name ] );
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
// As WordPress: returns the length asked for. The test sets the start of the string.
function wp_generate_password( $length = 12, $special = true, $extra = false ) {
	return substr( $GLOBALS['NEXT_TOKEN'], 0, $length );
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
function __( $text, $domain = '' ) {
	return $text;
}
// As WordPress in English: thousands separated by a comma.
function number_format_i18n( $number ) {
	return number_format( (float) $number, 0, '.', ',' );
}
function get_user_meta( $id, $key = '', $single = false ) {
	return isset( $GLOBALS['USERMETA'][ $id ][ $key ] ) ? $GLOBALS['USERMETA'][ $id ][ $key ] : '';
}
// The client address also comes from functions.php. Empty unless a test sets it.
function vance_get_client_ip() {
	return isset( $GLOBALS['CLIENT_IP'] ) ? $GLOBALS['CLIENT_IP'] : '';
}
// The rate limiter lives in functions.php. This stub returns the value the test sets.
function vance_rate_limit( $action, $max = 10, $window = 900 ) {
	return $GLOBALS['RATE_OK'];
}
// The B-Vance consent wording lives in inc/waitlist.php. This stub keeps that file out of the test.
function vance_waitlist_consent_text() {
	return 'WAITLIST-CONSENT';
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
function is_page( $page ) {
	return false;
}
function get_posts( $args ) {
	return array();
}
// Runs every callback added with add_filter() for one hook, in order, as WordPress does.
function run_filter( $hook, $value ) {
	foreach ( isset( $GLOBALS['FILTERS'][ $hook ] ) ? $GLOBALS['FILTERS'][ $hook ] : array() as $callback ) {
		$value = $callback( $value );
	}
	return $value;
}

function do_action() {}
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
		return $GLOBALS['CRM_EXISTING'] ? (object) array( 'email' => $email, 'status' => $GLOBALS['CRM_EXISTING'] ) : false;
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

// Stand-in for $wpdb. Only the lock calls the code makes are answered. GET_LOCK gives '1' when
// LOCK_GRANT is true and '0' when it is false. RELEASE_LOCK gives '1'. Each call is recorded.
class FakeWpdb {
	public function prepare( $query, ...$args ) {
		return array( 'query' => $query, 'args' => $args );
	}
	public function get_var( $prepared ) {
		if ( 0 === strpos( $prepared['query'], 'SELECT GET_LOCK' ) ) {
			$GLOBALS['LOCK_CALLS'][] = array( 'op' => 'get', 'name' => $prepared['args'][0] );
			return $GLOBALS['LOCK_GRANT'] ? '1' : '0';
		}
		$GLOBALS['LOCK_CALLS'][] = array( 'op' => 'release', 'name' => $prepared['args'][0] );
		return '1';
	}
}
$wpdb = new FakeWpdb();

/* ---- load the code under test ---------------------------------------------- */

require $SUT_DC;
require $SUT_RW;

/* ---- helpers for the checks ------------------------------------------------ */

// A 32 character lower-case hex key made of one repeated hex digit.
function raw_key( $digit ) {
	return str_repeat( $digit, 32 );
}

function join_request( $overrides = array() ) {
	return new WP_REST_Request( array_merge( array(
		'email'   => 'pat@example.com',
		'consent' => true,
		'key'     => raw_key( 'a' ),
		'website' => '',
		'source'  => 'tiktok',
		'friend'  => '',
		'level'   => 2,
		'points'  => 300,
	), $overrides ) );
}

// The pending record that the join stores under the token it mailed.
function pending_key() {
	return 'vance_dc_w_' . hash( 'sha256', $GLOBALS['NEXT_TOKEN'] );
}

function pending( $email, $key_digit, $overrides = array() ) {
	return array_merge( array(
		'email'  => $email,
		'key'    => hash( 'sha256', raw_key( $key_digit ) ),
		'source' => 'tiktok',
		'friend' => '',
		'level'  => 2,
		'points' => 300,
		'at'     => '2026-12-22T10:00:00+00:00',
	), $overrides );
}

function player_id( $email ) {
	return md5( strtolower( $email ) );
}

function stored_player( $email ) {
	return get_option( 'vance_dc_pl_' . player_id( $email ), null );
}

// A new player, created as the button press does. $code is 8 characters, upper case.
function confirm_new( $email, $code, $overrides = array(), $key_digit = 'a' ) {
	$GLOBALS['NEXT_TOKEN'] = $code . str_repeat( 'x', 32 );
	vance_dc_join_confirm( pending( $email, $key_digit, $overrides ) );
}

function player( $overrides = array() ) {
	return array_merge( array(
		'email'   => 'pat@example.com',
		'code'    => 'ABCD2345',
		'points'  => 0,
		'level'   => 1,
		'friends' => 0,
		'keys'    => array(),
		'streak'  => 0,
		'day'     => '',
		'runs'    => 0,
		'today'   => 0,
		'joined'  => '2026-12-01T10:00:00+00:00',
	), $overrides );
}

function keys_with_prefix( $prefix ) {
	return array_values( array_filter( array_keys( $GLOBALS['OPT'] ), function ( $k ) use ( $prefix ) {
		return 0 === strpos( $k, $prefix );
	} ) );
}

// The option keys in a child snapshot that start with a prefix.
function keys_with_child( $snapshot, $prefix ) {
	return array_values( array_filter( array_keys( $snapshot['options'] ), function ( $k ) use ( $prefix ) {
		return 0 === strpos( $k, $prefix );
	} ) );
}

function sent_to( $email ) {
	return array_values( array_filter( $GLOBALS['MAIL'], function ( $m ) use ( $email ) {
		return $m['to'] === $email;
	} ) );
}

function today_key( $prefix ) {
	return $prefix . gmdate( 'Ymd' );
}

/* ---- child process: the confirm link, one case, then a snapshot ------------ */

// The cases: join-get and join-post (no device sent, so the confirm is not linked), join-post-linked
// (the device sent is the one that asked), join-post-ticked (the tick box is ticked), and
// join-switch-off (POST with the switch off). With $state_file, the stored options and transients
// are read from that file instead of the default pending record, so a second press can follow a first.
function run_child( $case, $out, $state_file ) {
	reset_state();
	if ( '' !== $state_file ) {
		$saved                = json_decode( (string) file_get_contents( $state_file ), true );
		$GLOBALS['OPT']       = $saved['options'];
		$GLOBALS['TR']        = $saved['transients'];
	} else {
		$GLOBALS['TR']['vance_dc_w_' . hash( 'sha256', 'TokChild' )] = pending( 'pat@example.com', 'a' );
	}
	if ( 'join-switch-off' === $case ) {
		update_option( 'vance_dc_waitlist_on', '0' );
	} else {
		update_option( 'vance_dc_waitlist_on', '1' );
	}
	register_shutdown_function( function () use ( $out ) {
		file_put_contents( $out, json_encode( array(
			'options'          => $GLOBALS['OPT'],
			'transients'       => array_keys( $GLOBALS['TR'] ),
			'transient_values' => $GLOBALS['TR'],
			'mail'             => count( $GLOBALS['MAIL'] ),
			'crm'              => $GLOBALS['CRM_CALLS'],
		) ) );
	} );
	$GLOBALS['NEXT_TOKEN'] = str_repeat( 'Z', 40 );
	$_GET['vance_dc_join'] = 'TokChild';
	$_SERVER['REQUEST_METHOD'] = 'GET';
	if ( in_array( $case, array( 'join-post', 'join-post-linked', 'join-post-ticked', 'join-switch-off' ), true ) ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST['vance_dc_go']      = '1';
	}
	if ( 'join-post-linked' === $case ) {
		$_POST['vance_dc_device'] = raw_key( 'a' );
	}
	if ( 'join-post-ticked' === $case ) {
		$_POST['vance_dc_mine'] = '1';
	}
	vance_dc_join_link();
}

// Runs one case in a child process. $state, when given, is the stored state a previous child left.
// The result holds the snapshot and what the page printed (stdout).
function run_child_process( $case, $state = null ) {
	$out   = sys_get_temp_dir() . '/vance-dc-rewards-' . $case . '-' . getmypid() . '.json';
	$state_file = sys_get_temp_dir() . '/vance-dc-rewards-state-' . $case . '-' . getmypid() . '.json';
	@unlink( $out );
	$state_arg = '';
	if ( null !== $state ) {
		file_put_contents( $state_file, json_encode( $state ) );
		$state_arg = ' --state=' . escapeshellarg( $state_file );
	}
	$cmd = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --child=' . $case . ' --out=' . escapeshellarg( $out ) . $state_arg . ' 2>&1';
	$lines = array();
	exec( $cmd, $lines );
	$json = is_file( $out ) ? file_get_contents( $out ) : '';
	@unlink( $out );
	@unlink( $state_file );
	$data = json_decode( (string) $json, true );
	$data = is_array( $data ) ? $data : array();
	$data['stdout'] = implode( "\n", $lines );
	return $data;
}

if ( null !== $CHILD ) {
	run_child( $CHILD, (string) $OUT, $STATE );
	exit( 0 );
}

/* ---- the checks ------------------------------------------------------------ */

$RESULTS = array();
$DONE    = false;
function check( $name, $ok ) {
	global $RESULTS;
	$RESULTS[] = array( 'name' => $name, 'ok' => (bool) $ok );
}
// A check that reads a missing key ends the run with an error. This prints the checks that ran
// before it, so the failure is still visible, and the run exits 1.
register_shutdown_function( function () {
	global $RESULTS, $DONE, $CHILD;
	if ( $DONE || null !== $CHILD ) {
		return; // A child process (the confirm link) writes its own snapshot instead.
	}
	foreach ( $RESULTS as $r ) {
		echo ( $r['ok'] ? 'ok - ' : 'not ok - ' ) . $r['name'] . "\n";
	}
	echo 'FAIL - the run stopped early after ' . count( $RESULTS ) . " checks, with an error.\n";
	exit( 1 );
} );

// 1. The switch ----------------------------------------------------------------

reset_state();
check( 'switch off: the config hides the consent text', vance_dc_rest_config()->data['consent'] === '' );
check( 'switch off: the config says the waitlist is closed', vance_dc_rest_config()->data['waitlist'] === false );

reset_state();
$r = vance_dc_rest_join( join_request() );
check( 'switch off: join is refused with 403', 403 === $r->status );
check( 'switch off: join sends no mail', 0 === count( $GLOBALS['MAIL'] ) );
check( 'switch off: join stores no pending record', array() === array_filter( array_keys( $GLOBALS['TR'] ), function ( $k ) {
	return 0 === strpos( $k, 'vance_dc_w_' );
} ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request() );
vance_dc_join_confirm( pending( 'pat@example.com', 'a' ) ); // Player exists while the switch is on.
update_option( 'vance_dc_waitlist_on', '0' );
$r = vance_dc_rest_save( new WP_REST_Request( array( 'key' => raw_key( 'a' ), 'score' => 900, 'level' => 3 ) ) );
check( 'switch off: save returns confirmed false for a stored player', false === $r->data['confirmed'] );
check( 'switch off: save does not change the stored points', 300 === stored_player( 'pat@example.com' )['points'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
check( 'switch on: the config shows the consent text', vance_dc_rest_config()->data['consent'] === vance_dc_join_consent() );
check( 'switch on: the consent text is the B-Vance wording plus the points sentence', false !== strpos( vance_dc_join_consent(), 'WAITLIST-CONSENT Also save my Daily Calm points' ) );
check( 'switch on: the config says the waitlist is open', vance_dc_rest_config()->data['waitlist'] === true );

// 2. Join validation ------------------------------------------------------------

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$r = vance_dc_rest_join( join_request( array( 'email' => 'not-an-email' ) ) );
check( 'join: an invalid address gives 422', 422 === $r->status );
check( 'join: an invalid address sends no mail', 0 === count( $GLOBALS['MAIL'] ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$r = vance_dc_rest_join( join_request( array( 'consent' => null ) ) );
check( 'join: a missing consent gives 422', 422 === $r->status );
check( 'join: a missing consent asks for the tick box', false !== strpos( $r->data['message'], 'Please tick the box' ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$r = vance_dc_rest_join( join_request( array( 'consent' => 'true' ) ) );
check( 'join: consent given as the text "true" is refused, only boolean true counts', 422 === $r->status );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$r = vance_dc_rest_join( join_request( array( 'key' => strtoupper( raw_key( 'a' ) ) ) ) );
check( 'join: an upper-case key is refused with 422', 422 === $r->status );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$r = vance_dc_rest_join( join_request( array( 'key' => str_repeat( 'a', 31 ) ) ) );
check( 'join: a 31 character key is refused with 422', 422 === $r->status );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$r = vance_dc_rest_join( join_request( array( 'key' => array( 'a' ) ) ) );
check( 'join: a key that is an array is refused with 422', 422 === $r->status );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$r = vance_dc_rest_join( join_request( array( 'website' => 'spam.example' ) ) );
check( 'join: a filled honeypot gets the normal success message', 200 === $r->status && false !== strpos( $r->data['message'], 'Check your email' ) );
check( 'join: a filled honeypot sends no mail and stores nothing', 0 === count( $GLOBALS['MAIL'] ) && array() === $GLOBALS['TR'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$GLOBALS['RATE_OK'] = false;
$r = vance_dc_rest_join( join_request() );
check( 'join: the rate limit gives 429', 429 === $r->status );
check( 'join: the rate limit sends no mail', 0 === count( $GLOBALS['MAIL'] ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$r = vance_dc_rest_join( join_request( array( 'email' => '  pat@example.com  ' ) ) );
check( 'join: spaces around the address are removed before mailing', 1 === count( sent_to( 'pat@example.com' ) ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request( array( 'level' => 99, 'points' => 300 ) ) );
$days = max( 1, 1 + (int) floor( ( time() - strtotime( '2026-12-22 00:00:00 UTC' ) ) / 86400 ) );
check( 'join: a level of 99 is cut to the days since launch, at most 30', min( 30, $days ) === $GLOBALS['TR'][ pending_key() ]['level'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request( array( 'level' => -4 ) ) );
check( 'join: a negative level is stored as 0', 0 === $GLOBALS['TR'][ pending_key() ]['level'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request( array( 'level' => 2, 'points' => 999999 ) ) );
check( 'join: carried points stay below Silver', 9999 === $GLOBALS['TR'][ pending_key() ]['points'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request( array( 'level' => 0, 'points' => 999999 ) ) );
check( 'join: the carried points cap does not depend on the level', 9999 === $GLOBALS['TR'][ pending_key() ]['points'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request( array( 'points' => -50 ) ) );
check( 'join: negative points are stored as 0', 0 === $GLOBALS['TR'][ pending_key() ]['points'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request( array( 'friend' => 'XY-99 zz' ) ) );
check( 'join: a friend code keeps only the upper-case letters and digits', 'XY99' === $GLOBALS['TR'][ pending_key() ]['friend'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request( array( 'friend' => 'ABCDEFGHIJKL' ) ) );
check( 'join: a friend code is cut to 8 characters', 'ABCDEFGH' === $GLOBALS['TR'][ pending_key() ]['friend'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request() );
$stored = $GLOBALS['TR'][ pending_key() ];
check( 'join: the pending record holds the hash of the key, never the key', hash( 'sha256', raw_key( 'a' ) ) === $stored['key'] && raw_key( 'a' ) !== $stored['key'] );
check( 'join: the pending record lasts two days', 2 * DAY_IN_SECONDS === $GLOBALS['TR_TTL'][ pending_key() ] );

// 3. Before the button press -----------------------------------------------------

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$r = vance_dc_rest_join( join_request() );
check( 'before the press: a valid join gets the success message', 200 === $r->status );
check( 'before the press: the confirm email is sent once', 1 === count( sent_to( 'pat@example.com' ) ) );
check( 'before the press: no player record is stored', array() === keys_with_prefix( 'vance_dc_pl_' ) );
check( 'before the press: no key map or code map is stored', array() === keys_with_prefix( 'vance_dc_key_' ) && array() === keys_with_prefix( 'vance_dc_code_' ) );
check( 'before the press: no consent row is stored', ! isset( $GLOBALS['OPT']['vance_waitlist_consents'] ) );
check( 'before the press: the CRM is not called', array() === $GLOBALS['CRM_CALLS'] );
check( 'before the press: the mail link carries the token and the consent wording', false !== strpos( $GLOBALS['MAIL'][0]['body'], 'vance_dc_join=' . $GLOBALS['NEXT_TOKEN'] ) && false !== strpos( $GLOBALS['MAIL'][0]['body'], 'WAITLIST-CONSENT' ) );

// The button press, in a child process, because vance_dc_page() exits.
$get = run_child_process( 'join-get' );
check( 'button press: the GET child wrote a snapshot (so the checks below read a real run)', isset( $get['options'], $get['transients'], $get['crm'] ) );
check( 'button press: a GET shows the page and confirms nothing (no player stored)', array() === keys_with_child( $get, 'vance_dc_pl_' ) );
check( 'button press: a GET leaves the pending record in place', in_array( 'vance_dc_w_' . hash( 'sha256', 'TokChild' ), $get['transients'], true ) );
check( 'button press: a GET sends no CRM call', array() === $get['crm'] );

$post = run_child_process( 'join-post' );
check( 'button press: the POST child wrote a snapshot (so the checks below read a real run)', isset( $post['options'], $post['transients'], $post['crm'] ) );
check( 'button press: a POST stores the player', isset( $post['options']['vance_dc_pl_' . md5( 'pat@example.com' )] ) );
check( 'button press: a POST removes the pending record', ! in_array( 'vance_dc_w_' . hash( 'sha256', 'TokChild' ), $post['transients'], true ) );
check( 'button press: a POST stores the consent row', isset( $post['options']['vance_waitlist_consents'][0]['email'] ) && 'pat@example.com' === $post['options']['vance_waitlist_consents'][0]['email'] );

// 4. Mail limits -----------------------------------------------------------------

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request( array( 'email' => 'pat.s+1@gmail.com' ) ) );
vance_dc_rest_join( join_request( array( 'email' => 'pats@gmail.com' ) ) );
vance_dc_rest_join( join_request( array( 'email' => 'P.A.T.S+news@GoogleMail.com' ) ) );
check( 'mail limit: three addresses that are one gmail inbox each get a mail', 3 === count( $GLOBALS['MAIL'] ) );
$before = $GLOBALS['TR'];
$r = vance_dc_rest_join( join_request( array( 'email' => 'p.a.t.s+4@gmail.com' ) ) );
check( 'mail limit: the fourth address for the same inbox sends no mail', 3 === count( $GLOBALS['MAIL'] ) );
check( 'mail limit: the fourth address still gets the normal message, so the limit cannot be read', 200 === $r->status && false !== strpos( $r->data['message'], 'Check your email' ) );
check( 'mail limit: the fourth address changes no transient, so no pending record is made', $before === $GLOBALS['TR'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
for ( $i = 0; $i < 3; $i++ ) {
	vance_dc_rest_join( join_request( array( 'email' => 'pat+' . $i . '@example.com' ) ) );
}
vance_dc_rest_join( join_request( array( 'email' => 'pat+9@example.com' ) ) );
check( 'mail limit: plus tags on a non-gmail address count as one inbox, so the fourth is blocked', 3 === count( $GLOBALS['MAIL'] ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request( array( 'email' => 'pat@example.com' ) ) );
vance_dc_rest_join( join_request( array( 'email' => 'p.at@example.com' ) ) );
check( 'mail limit: dots count on a non-gmail address, so p.at is a different inbox', 2 === count( $GLOBALS['MAIL'] ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
for ( $i = 0; $i < 3; $i++ ) {
	vance_dc_rest_join( join_request( array( 'email' => 'pat.s@gmail.com' ) ) );
}
vance_dc_rest_join( join_request( array( 'email' => 'other.person@gmail.com' ) ) );
check( 'mail limit: a full inbox does not block a different inbox', 4 === count( $GLOBALS['MAIL'] ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request() );
check( 'mail limit: a sent mail counts one for the inbox for today', 1 === $GLOBALS['TR'][ today_key( 'vance_dc_mi_' ) . md5( 'pat@example.com' ) ] );
check( 'mail limit: a sent mail counts one for the join form for today', 1 === $GLOBALS['TR'][ today_key( 'vance_dc_ms_join_' ) ] );
check( 'mail limit: the counters last one day', DAY_IN_SECONDS === $GLOBALS['TR_TTL'][ today_key( 'vance_dc_ms_join_' ) ] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$GLOBALS['TR'][ today_key( 'vance_dc_ms_join_' ) ] = 300;
$r = vance_dc_rest_join( join_request() );
check( 'mail limit: 300 mails for the join form today gives 503 for a new address', 503 === $r->status );
check( 'mail limit: at the form limit no mail is sent', 0 === count( $GLOBALS['MAIL'] ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$GLOBALS['TR'][ today_key( 'vance_dc_ms_join_' ) ] = 299;
$r = vance_dc_rest_join( join_request() );
check( 'mail limit: 299 mails so far today still lets one more go out', 200 === $r->status && 1 === count( $GLOBALS['MAIL'] ) );
check( 'mail limit: the form count reaches 300 after the last one', 300 === $GLOBALS['TR'][ today_key( 'vance_dc_ms_join_' ) ] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$GLOBALS['MAIL_OK'] = false;
$r = vance_dc_rest_join( join_request() );
check( 'mail failure: the join gets 500 and says the mail could not go', 500 === $r->status );
check( 'mail failure: a failed mail does not use up a limit', 0 === $GLOBALS['TR'][ today_key( 'vance_dc_ms_join_' ) ] );

// The recipes subscribe handler in inc/daily-calm.php shares the same limits.
reset_state();
update_option( 'vance_dc_waitlist_on', '1' ); // The game join needs the switch on.
function subscribe_request( $email ) {
	return new WP_REST_Request( array( 'email' => $email, 'consent' => true, 'website' => '', 'source' => 'tiktok' ) );
}
function clear_quiet_period( $email ) {
	unset( $GLOBALS['TR'][ 'vance_dc_q_' . md5( strtolower( $email ) ) ] );
}
vance_dc_rest_subscribe( subscribe_request( 'pat@gmail.com' ) );
clear_quiet_period( 'pat@gmail.com' );
vance_dc_rest_subscribe( subscribe_request( 'pat@gmail.com' ) );
check( 'recipes limit: two recipe mails to one inbox both go out', 2 === count( sent_to( 'pat@gmail.com' ) ) );
clear_quiet_period( 'pat@gmail.com' );
vance_dc_rest_join( join_request( array( 'email' => 'pat@gmail.com' ) ) );
check( 'recipes limit: a game join counts against the same inbox', 3 === count( sent_to( 'pat@gmail.com' ) ) );
clear_quiet_period( 'pat@gmail.com' );
$before = $GLOBALS['TR'];
$r = vance_dc_rest_subscribe( subscribe_request( 'p.a.t@googlemail.com' ) );
// Every mail in this block counts, because the fourth attempt uses another spelling of the inbox.
check( 'recipes limit: the fourth mail to the inbox is blocked for the recipes form too', 3 === count( $GLOBALS['MAIL'] ) );
check( 'recipes limit: the blocked recipes request gets the normal message', 200 === $r->status );
check( 'recipes limit: the blocked recipes request changes no transient, so no pending record is made', $before === $GLOBALS['TR'] );

reset_state();
$GLOBALS['TR'][ today_key( 'vance_dc_ms_recipes_' ) ] = 300;
$r = vance_dc_rest_subscribe( subscribe_request( 'pat@example.com' ) );
check( 'recipes limit: the site limit gives 503 on the recipes form', 503 === $r->status && 0 === count( $GLOBALS['MAIL'] ) );

// 5. Confirm --------------------------------------------------------------------

reset_state();
confirm_new( 'pat@example.com', 'ALICE001', array( 'points' => 300, 'level' => 2 ) );
$p = stored_player( 'pat@example.com' );
check( 'confirm: creates the player with the points and level from the join', 300 === $p['points'] && 2 === $p['level'] );
check( 'confirm: a new player has no friends and no run yet', 0 === $p['friends'] && 0 === $p['runs'] && '' === $p['day'] );
check( 'confirm: the friend code is 8 upper-case characters from the generator', 'ALICE001' === $p['code'] );
check( 'confirm: the code map points to the player id', player_id( 'pat@example.com' ) === get_option( 'vance_dc_code_ALICE001' ) );
check( 'confirm: the key map points to the player id by the hash of the key', player_id( 'pat@example.com' ) === get_option( 'vance_dc_key_' . hash( 'sha256', raw_key( 'a' ) ) ) );
check( 'confirm: the player keeps the hash of the key, not the key', array( hash( 'sha256', raw_key( 'a' ) ) ) === $p['keys'] );
$row = $GLOBALS['OPT']['vance_waitlist_consents'][0];
check( 'confirm: the consent row has the address, the join wording version and the source', 'pat@example.com' === $row['email'] && 'dc-join-draft-1' === $row['version'] && 'tiktok' === $row['source'] );
check( 'confirm: the consent row is marked confirmed with the join time', true === $row['confirmed'] && '2026-12-22T10:00:00+00:00' === $row['at'] );

reset_state();
confirm_new( 'pat@example.com', 'ALICE001' );
confirm_new( 'pat@example.com', 'ALICE001', array( 'at' => '2026-12-23T10:00:00+00:00' ), 'b' );
check( 'confirm: a second confirm for the same address keeps the first confirmed row', 2 === count( $GLOBALS['OPT']['vance_waitlist_consents'] ) && '2026-12-22T10:00:00+00:00' === $GLOBALS['OPT']['vance_waitlist_consents'][0]['at'] && true === $GLOBALS['OPT']['vance_waitlist_consents'][0]['confirmed'] );
check( 'confirm: a second confirm appends its own confirmed row with the newer time', '2026-12-23T10:00:00+00:00' === $GLOBALS['OPT']['vance_waitlist_consents'][1]['at'] && true === $GLOBALS['OPT']['vance_waitlist_consents'][1]['confirmed'] );

reset_state();
confirm_new( 'pat@example.com', 'ALICE001', array( 'points' => 300 ) );
$GLOBALS['OPT']['vance_dc_pl_' . player_id( 'pat@example.com' )]['points'] = 800;
confirm_new( 'pat@example.com', 'ALICE001', array( 'points' => 2500 ), 'b' );
check( 'confirm: an existing player keeps the points already stored, the join points are not added', 800 === stored_player( 'pat@example.com' )['points'] );

reset_state();
confirm_new( 'pat@example.com', 'ALICE001' );
confirm_new( 'pat@example.com', 'ALICE001', array(), 'b' );
confirm_new( 'pat@example.com', 'ALICE001', array(), 'c' );
confirm_new( 'pat@example.com', 'ALICE001', array(), 'd' );
confirm_new( 'pat@example.com', 'ALICE001', array(), 'e' );
confirm_new( 'pat@example.com', 'ALICE001', array(), 'f' );
$keys = stored_player( 'pat@example.com' )['keys'];
check( 'confirm: a sixth device key drops the oldest, so 5 are kept', 5 === count( $keys ) );
check( 'confirm: the oldest key map entry is deleted with its key', ! isset( $GLOBALS['OPT']['vance_dc_key_' . hash( 'sha256', raw_key( 'a' ) )] ) );
check( 'confirm: the newest key map entry is kept', player_id( 'pat@example.com' ) === get_option( 'vance_dc_key_' . hash( 'sha256', raw_key( 'f' ) ) ) );

// Friend credit.
reset_state();
confirm_new( 'alice@gmail.com', 'ALICE001', array( 'points' => 1000 ) );
confirm_new( 'bo@example.com', 'BOBBB002', array( 'friend' => 'ALICE001' ), 'b' );
$alice = stored_player( 'alice@gmail.com' );
check( 'friend: a new player who used a friend link gives the friend 1 friend', 1 === $alice['friends'] );
check( 'friend: the friend gets 1000 points', 2000 === $alice['points'] );

reset_state();
confirm_new( 'alice@gmail.com', 'ALICE001', array( 'points' => 1000 ) );
confirm_new( 'bo@example.com', 'BOBBB002', array( 'friend' => 'ALICE001' ), 'b' );
confirm_new( 'bo@example.com', 'BOBBB002', array( 'friend' => 'ALICE001' ), 'c' );
check( 'friend: the same person joining again does not credit the friend a second time', 1 === stored_player( 'alice@gmail.com' )['friends'] && 2000 === stored_player( 'alice@gmail.com' )['points'] );

reset_state();
confirm_new( 'alice@gmail.com', 'ALICE001', array( 'points' => 1000 ) );
confirm_new( 'a.lice+news@gmail.com', 'ALICE002', array( 'friend' => 'ALICE001' ), 'b' );
check( 'friend: a second address for the same gmail inbox does not credit the friend (not for self)', 0 === stored_player( 'alice@gmail.com' )['friends'] && 1000 === stored_player( 'alice@gmail.com' )['points'] );

reset_state();
confirm_new( 'alice@gmail.com', 'ALICE001', array( 'points' => 1000 ) );
confirm_new( 'pat@example.com', 'PATXX003', array( 'friend' => 'NOSUCH99' ), 'b' );
check( 'friend: an unknown friend code does not stop the join', null !== stored_player( 'pat@example.com' ) );
check( 'friend: an unknown friend code credits nobody', 0 === stored_player( 'alice@gmail.com' )['friends'] );

reset_state();
confirm_new( 'alice@gmail.com', 'ALICE001', array( 'points' => 1000, 'friends' => 0 ) );
$GLOBALS['OPT']['vance_dc_pl_' . player_id( 'alice@gmail.com' )]['friends'] = 30;
confirm_new( 'bo@example.com', 'BOBBB002', array( 'friend' => 'ALICE001' ), 'b' );
check( 'friend: a friend who already has 30 friends gets no more credit', 30 === stored_player( 'alice@gmail.com' )['friends'] && 1000 === stored_player( 'alice@gmail.com' )['points'] );

// CRM.
reset_state();
confirm_new( 'pat@example.com', 'ALICE001' );
$payload = $GLOBALS['CRM_PAYLOAD'][0];
check( 'CRM: a new contact is set to subscribed with the game as source', 'subscribed' === $payload['status'] && 'daily-calm' === $payload['source'] );
check( 'CRM: a new contact gets the waitlist tags and list', array( 'waitlist-b-vance', 'game-daily-calm' ) === $payload['tags'] && array( 'B-Vance Waitlist' ) === $payload['lists'] );
check( 'CRM: the lookup happens before the write', array( 'getContact', 'createOrUpdate' ) === $GLOBALS['CRM_CALLS'] );

reset_state();
$GLOBALS['CRM_EXISTING'] = true;
confirm_new( 'pat@example.com', 'ALICE001' );
$payload = $GLOBALS['CRM_PAYLOAD'][0];
check( 'CRM: an existing contact keeps its status, so an unsubscribe stands', ! array_key_exists( 'status', $payload ) && ! array_key_exists( 'source', $payload ) );
check( 'CRM: an existing contact still gets the waitlist tags', array( 'waitlist-b-vance', 'game-daily-calm' ) === $payload['tags'] );

reset_state();
$GLOBALS['CRM_THROWS'] = true;
confirm_new( 'pat@example.com', 'ALICE001', array( 'points' => 300 ) );
check( 'CRM error: the CRM error does not stop the player being saved', 300 === stored_player( 'pat@example.com' )['points'] );
check( 'CRM error: the consent row is still saved when the CRM fails', 'pat@example.com' === $GLOBALS['OPT']['vance_waitlist_consents'][0]['email'] );

// 6. Add a run -------------------------------------------------------------------

$TODAY = '2026-12-22';
$YESTERDAY = '2026-12-21';

$p = vance_dc_add_run( player( array( 'day' => $TODAY, 'streak' => 3, 'runs' => 1, 'today' => 500, 'points' => 500 ) ), 300, 2, $TODAY );
check( 'run: a second run of the day adds only its score, with no bonus', 800 === $p['points'] && 800 === $p['today'] && 2 === $p['runs'] );

$p = vance_dc_add_run( player( array( 'day' => $YESTERDAY, 'streak' => 4 ) ), 300, 1, $TODAY );
check( 'run: the first run of the day adds the score plus 500 and 100 for each streak day', 1300 === $p['points'] && 1300 === $p['today'] );
check( 'run: the first run of the day moves the streak on by one', 5 === $p['streak'] && $TODAY === $p['day'] && 1 === $p['runs'] );

$p = vance_dc_add_run( player( array( 'day' => $YESTERDAY, 'streak' => 14 ) ), 0, 1, $TODAY );
check( 'run: the streak bonus stops at 10 days, so a streak of 15 gives 1500', 1500 === $p['points'] );

$p = vance_dc_add_run( player( array( 'day' => '2026-12-19', 'streak' => 9 ) ), 0, 1, $TODAY );
check( 'run: a missed day starts the streak again at 1, with a bonus of 600', 1 === $p['streak'] && 600 === $p['points'] );

$p = vance_dc_add_run( player( array( 'day' => $YESTERDAY, 'streak' => 2 ) ), 0, 1, $TODAY );
check( 'run: a run on the day after the last one continues the streak to 3', 3 === $p['streak'] );

$p = vance_dc_add_run( player( array( 'day' => $TODAY, 'runs' => 1, 'today' => 0, 'points' => 0 ) ), 9000, 1, $TODAY );
check( 'run: one run adds at most 5000 points', 5000 === $p['points'] );

$p = vance_dc_add_run( player( array( 'day' => $TODAY, 'runs' => 1 ) ), -400, 1, $TODAY );
check( 'run: a negative score adds nothing, and the run is still counted', 0 === $p['points'] && 2 === $p['runs'] );

$p = vance_dc_add_run( player( array( 'day' => $TODAY, 'runs' => 1 ) ), 'abc', 1, $TODAY );
check( 'run: a score that is not a number adds nothing', 0 === $p['points'] );

$p = vance_dc_add_run( player( array( 'day' => $TODAY, 'runs' => 1, 'today' => 9000, 'points' => 9000 ) ), 5000, 1, $TODAY );
check( 'run: the day total is capped at 10000, so a run near the cap adds only the rest', 10000 === $p['today'] && 10000 === $p['points'] );

$p = vance_dc_add_run( player( array( 'day' => $TODAY, 'runs' => 1, 'today' => 10000, 'points' => 10000 ) ), 5000, 1, $TODAY );
check( 'run: a run after the 10000 day cap adds nothing but is counted', 10000 === $p['points'] && 2 === $p['runs'] );

$p = vance_dc_add_run( player( array( 'day' => $TODAY, 'runs' => 20, 'points' => 4000, 'today' => 4000 ) ), 300, 1, $TODAY );
check( 'run: the 21st run of the day adds nothing', 4000 === $p['points'] && 20 === $p['runs'] );

$p = vance_dc_add_run( player( array( 'day' => $TODAY, 'runs' => 19, 'points' => 4000, 'today' => 4000 ) ), 300, 1, $TODAY );
check( 'run: the 20th run of the day still adds its score', 4300 === $p['points'] && 20 === $p['runs'] );

$p = vance_dc_add_run( player( array( 'day' => $YESTERDAY, 'runs' => 20, 'today' => 10000, 'points' => 10000 ) ), 0, 1, $TODAY );
check( 'run: a new day resets the run count and the day total', 1 === $p['runs'] && 600 === $p['today'] );

$p = vance_dc_add_run( player( array( 'day' => $YESTERDAY, 'level' => 3 ) ), 0, 30, $TODAY );
check( 'level: a new day opens one new level, even when the game sends 30', 4 === $p['level'] );

$p = vance_dc_add_run( player( array( 'day' => $YESTERDAY, 'level' => 3 ) ), 0, 2, $TODAY );
check( 'level: a new day with a lower level from the game keeps the stored level', 3 === $p['level'] );

$p = vance_dc_add_run( player( array( 'day' => '2026-12-10', 'level' => 3 ) ), 0, 30, $TODAY );
check( 'level: a missed day still opens only one new level', 4 === $p['level'] );

$p = vance_dc_add_run( player( array( 'day' => $TODAY, 'level' => 3 ) ), 0, 30, $TODAY );
check( 'level: a second run on the same day does not open a level', 3 === $p['level'] );

$p = vance_dc_add_run( player( array( 'day' => $YESTERDAY, 'level' => 30 ) ), 0, 30, $TODAY );
check( 'level: level 30 is the last, so a new day stays at 30', 30 === $p['level'] );

$p = vance_dc_add_run( player( array( 'day' => $YESTERDAY, 'level' => 3 ) ), 0, 0, $TODAY );
check( 'level: a game that sends level 0 does not lower the stored level', 3 === $p['level'] );

// 7. Tiers -----------------------------------------------------------------------

check( 'tier: 1999 points is not yet a tier', '' === vance_dc_tier( 1999 ) );
check( 'tier: 2000 points is Bronze', 'Bronze' === vance_dc_tier( 2000 ) );
check( 'tier: 9999 points is still Bronze', 'Bronze' === vance_dc_tier( 9999 ) );
check( 'tier: 10000 points is Silver', 'Silver' === vance_dc_tier( 10000 ) );
check( 'tier: 24999 points is still Silver', 'Silver' === vance_dc_tier( 24999 ) );
check( 'tier: 25000 points is Gold', 'Gold' === vance_dc_tier( 25000 ) );

// 8. Save ------------------------------------------------------------------------

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
confirm_new( 'pat@example.com', 'ALICE001', array( 'points' => 300, 'level' => 2 ) );
$r = vance_dc_rest_save( new WP_REST_Request( array( 'key' => 'not-a-key' ) ) );
check( 'save: a key of the wrong shape gives confirmed false', false === $r->data['confirmed'] );

$r = vance_dc_rest_save( new WP_REST_Request( array( 'key' => raw_key( 'f' ), 'score' => 500 ) ) );
check( 'save: a key that no player holds gives confirmed false and changes nothing', false === $r->data['confirmed'] && 300 === stored_player( 'pat@example.com' )['points'] );

$GLOBALS['RATE_OK'] = false;
$r = vance_dc_rest_save( new WP_REST_Request( array( 'key' => raw_key( 'a' ), 'score' => 500 ) ) );
check( 'save: the rate limit gives confirmed false and changes nothing', false === $r->data['confirmed'] && 300 === stored_player( 'pat@example.com' )['points'] );
$GLOBALS['RATE_OK'] = true;

$r = vance_dc_rest_save( new WP_REST_Request( array( 'key' => raw_key( 'a' ) ) ) );
check( 'save: with no score the call only reads, and the points do not move', 300 === $r->data['points'] && 300 === stored_player( 'pat@example.com' )['points'] );
check( 'save: a read does not count a run', 0 === stored_player( 'pat@example.com' )['runs'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
confirm_new( 'pat@example.com', 'ALICE001', array( 'points' => 300, 'level' => 2 ) );
$r = vance_dc_rest_save( new WP_REST_Request( array( 'key' => raw_key( 'a' ), 'score' => 300, 'level' => 2 ) ) );
// 300 points came with the join, then the run adds 300 plus the first-run bonus of 600 (streak 1).
check( 'save: a run adds its score and the first-run bonus on the server, on top of the join points', 1200 === $r->data['points'] && 1200 === stored_player( 'pat@example.com' )['points'] );
$fields = array_keys( $r->data );
sort( $fields );
check( 'save: the response carries exactly the public fields', array( 'code', 'confirmed', 'friends', 'level', 'points' ) === $fields );
check( 'save: the response never has the email address, in any field', ! array_key_exists( 'email', $r->data ) && false === strpos( json_encode( $r->data ), 'pat@example.com' ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '0' );
confirm_new( 'pat@example.com', 'ALICE001' );
$r = vance_dc_rest_save( new WP_REST_Request( array( 'key' => raw_key( 'a' ), 'score' => 300 ) ) );
check( 'save: with the switch off, a valid key gets confirmed false', false === $r->data['confirmed'] );

// 9. Dashboard card --------------------------------------------------------------

function card_output( $user ) {
	ob_start();
	vance_dc_dashboard_card( $user );
	return ob_get_clean();
}

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
confirm_new( 'pat@example.com', 'ALICE001', array( 'points' => 2500, 'level' => 4 ) );
$user = (object) array( 'ID' => 7, 'user_email' => 'pat@example.com' );

$GLOBALS['USERMETA'][7]['_vance_email_verified'] = '0';
check( 'card: hidden for a member whose email is not verified', '' === card_output( $user ) );

$GLOBALS['USERMETA'][7]['_vance_email_verified'] = '1';
$html = card_output( $user );
check( 'card: shown for a verified member, with the points', false !== strpos( $html, '2,500 points' ) );
check( 'card: shows the level out of 30 and the Bronze tier', false !== strpos( $html, 'level 4 of 30' ) && false !== strpos( $html, 'Bronze tier' ) );
check( 'card: the friend link carries the friend code', false !== strpos( $html, 'https://vancehealthhub.co.uk/play/?friend=ALICE001' ) );
check( 'card: never shows the email address', false === strpos( $html, 'pat@example.com' ) );

unset( $GLOBALS['USERMETA'][7]['_vance_email_verified'] );
check( 'card: shown when the verified flag was never set (legacy members count as verified)', '' !== card_output( $user ) );

$stranger = (object) array( 'ID' => 8, 'user_email' => 'nobody@example.com' );
check( 'card: nothing is shown to a member with no game player record', '' === card_output( $stranger ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '0' );
confirm_new( 'pat@example.com', 'ALICE001' );
check( 'card: hidden while the switch is off, even for a verified player', '' === card_output( $user ) );

// 10. Export and erase -------------------------------------------------------------

reset_state();
confirm_new( 'pat@example.com', 'ALICE001', array( 'points' => 1234, 'level' => 5 ) );
confirm_new( 'other@example.com', 'OTHER001' );
$export = vance_dc_player_export( 'pat@example.com' );
check( 'export: a player gets one item in the points group', 1 === count( $export['data'] ) && 'vance-daily-calm-rewards' === $export['data'][0]['group_id'] );
check( 'export: the points field carries the stored value', array( 'name' => 'Points', 'value' => '1234' ) === $export['data'][0]['data'][1] );
check( 'export: the friend code is in the export', array( 'name' => 'Friend code', 'value' => 'ALICE001' ) === $export['data'][0]['data'][4] );
check( 'export: an address with no player gives no data', array() === vance_dc_player_export( 'nobody@example.com' )['data'] );
check( 'export: the export is marked done', true === $export['done'] );

$erased = vance_dc_player_erase( 'pat@example.com' );
check( 'erase: reports that a record was removed', true === $erased['items_removed'] );
check( 'erase: removes the player record', ! isset( $GLOBALS['OPT']['vance_dc_pl_' . player_id( 'pat@example.com' )] ) );
check( 'erase: removes the code map and the key map', ! isset( $GLOBALS['OPT']['vance_dc_code_ALICE001'] ) && ! isset( $GLOBALS['OPT']['vance_dc_key_' . hash( 'sha256', raw_key( 'a' ) )] ) );
check( 'erase: leaves another player untouched', null !== stored_player( 'other@example.com' ) && 'OTHER001' === stored_player( 'other@example.com' )['code'] );
check( 'erase: a second erase reports nothing to remove', false === vance_dc_player_erase( 'pat@example.com' )['items_removed'] );

$exporters = run_filter( 'wp_privacy_personal_data_exporters', array() );
check( 'privacy: the points exporter is registered with its callback', 'vance_dc_player_export' === $exporters['vance-daily-calm-rewards']['callback'] );
$erasers = run_filter( 'wp_privacy_personal_data_erasers', array() );
check( 'privacy: the points eraser is registered with its callback', 'vance_dc_player_erase' === $erasers['vance-daily-calm-rewards']['callback'] );

// Review fixes --------------------------------------------------------------------

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request( array( 'points' => 300 ) ) );
$waiting = pending_key();
vance_dc_rest_save( new WP_REST_Request( array( 'key' => raw_key( 'a' ), 'score' => 1000, 'level' => 1 ) ) );
check( 'waiting: a run before the press is added to the waiting request', 300 < $GLOBALS['TR'][ $waiting ]['points'] && 1 === $GLOBALS['TR'][ $waiting ]['runs'] );
$held = $GLOBALS['TR'][ $waiting ]['points'];
vance_dc_rest_save( new WP_REST_Request( array( 'key' => raw_key( 'b' ), 'score' => 1000, 'level' => 1 ) ) );
check( 'waiting: another key does not change it', $held === $GLOBALS['TR'][ $waiting ]['points'] );
vance_dc_join_confirm( $GLOBALS['TR'][ $waiting ] );
check( 'waiting: the confirmed player starts with those points', $held === stored_player( 'pat@example.com' )['points'] && 1 === stored_player( 'pat@example.com' )['runs'] );

reset_state();
$GLOBALS['CRM_EXISTING'] = 'pending';
confirm_new( 'pat@example.com', 'ALICE001' );
check( 'CRM: a contact still pending is set to subscribed', 'subscribed' === $GLOBALS['CRM_PAYLOAD'][0]['status'] );
reset_state();
$GLOBALS['CRM_EXISTING'] = 'unsubscribed';
confirm_new( 'pat@example.com', 'ALICE001' );
check( 'CRM: an unsubscribed contact keeps that status', ! isset( $GLOBALS['CRM_PAYLOAD'][0]['status'] ) );

// 12. Security points of 22 December 2026 ----------------------------------------

// The token that the join or subscribe handler mailed, as its pending record key.
function pending_key_for( $token ) {
	return 'vance_dc_w_' . hash( 'sha256', $token );
}

// Confirm one request as the link handler does: $linked says whether the device asked.
function confirm_as( $email, $code, $overrides, $key_digit, $linked ) {
	$GLOBALS['NEXT_TOKEN'] = $code . str_repeat( 'x', 32 );
	vance_dc_join_confirm( pending( $email, $key_digit, $overrides ), $linked );
}

$MAIL_LOCK = 'vance_dc_mail_' . md5( home_url( '/' ) );

// Mail counter per form -----------------------------------------------------------

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request() );
check( 'form counter: a game join counts on the join form counter only', 1 === $GLOBALS['TR'][ today_key( 'vance_dc_ms_join_' ) ] && ! isset( $GLOBALS['TR'][ today_key( 'vance_dc_ms_recipes_' ) ] ) );

reset_state();
vance_dc_rest_subscribe( subscribe_request( 'pat@gmail.com' ) );
check( 'form counter: a recipes mail counts on the recipes form counter only', 1 === $GLOBALS['TR'][ today_key( 'vance_dc_ms_recipes_' ) ] && ! isset( $GLOBALS['TR'][ today_key( 'vance_dc_ms_join_' ) ] ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$GLOBALS['TR'][ today_key( 'vance_dc_ms_recipes_' ) ] = 300;
$r = vance_dc_rest_join( join_request() );
check( 'form counter: a full recipes form does not stop a game join', 200 === $r->status && 1 === count( sent_to( 'pat@example.com' ) ) );

reset_state();
$GLOBALS['TR'][ today_key( 'vance_dc_ms_join_' ) ] = 300;
$r = vance_dc_rest_subscribe( subscribe_request( 'pat@gmail.com' ) );
check( 'form counter: a full game join form does not stop a recipes mail', 200 === $r->status && 1 === count( sent_to( 'pat@gmail.com' ) ) );

// Reserve and release -------------------------------------------------------------

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
vance_dc_rest_join( join_request() );
check( 'lock: a join takes the mail lock and gives it back before it sends', array( array( 'op' => 'get', 'name' => $MAIL_LOCK ), array( 'op' => 'release', 'name' => $MAIL_LOCK ) ) === $GLOBALS['LOCK_CALLS'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$GLOBALS['MAIL_OK'] = false;
$r = vance_dc_rest_join( join_request() );
check( 'failed send: the join still gets 500', 500 === $r->status );
check( 'failed send: the inbox count is taken back to zero', 0 === $GLOBALS['TR'][ today_key( 'vance_dc_mi_' ) . md5( 'pat@example.com' ) ] );
check( 'failed send: the join form count is taken back to zero', 0 === $GLOBALS['TR'][ today_key( 'vance_dc_ms_join_' ) ] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$GLOBALS['MAIL_OK'] = false;
vance_dc_rest_join( join_request( array( 'email' => 'pat.s@gmail.com' ) ) );
vance_dc_rest_join( join_request( array( 'email' => 'pat.s@gmail.com' ) ) );
vance_dc_rest_join( join_request( array( 'email' => 'pat.s@gmail.com' ) ) );
$GLOBALS['MAIL_OK'] = true;
$r = vance_dc_rest_join( join_request( array( 'email' => 'p.a.t.s@gmail.com' ) ) );
check( 'failed send: three failed mails to one inbox do not block its next mail', 200 === $r->status && 1 === count( sent_to( 'p.a.t.s@gmail.com' ) ) );

reset_state();
$GLOBALS['MAIL_OK'] = false;
$r = vance_dc_rest_subscribe( subscribe_request( 'pat@gmail.com' ) );
check( 'failed recipes send: the recipes mail gets 500', 500 === $r->status );
check( 'failed recipes send: the recipes form count is taken back to zero', 0 === $GLOBALS['TR'][ today_key( 'vance_dc_ms_recipes_' ) ] );
check( 'failed recipes send: the inbox count is taken back to zero', 0 === $GLOBALS['TR'][ today_key( 'vance_dc_mi_' ) . md5( vance_dc_inbox( 'pat@gmail.com' ) ) ] );
check( 'failed recipes send: the ten minute quiet period is not started, so a retry can go', ! isset( $GLOBALS['TR'][ 'vance_dc_q_' . md5( 'pat@gmail.com' ) ] ) );

reset_state();
vance_dc_mail_release( 'pat@example.com', 'join' );
check( 'release: a count is never taken below zero', 0 === $GLOBALS['TR'][ today_key( 'vance_dc_ms_join_' ) ] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$GLOBALS['LOCK_GRANT'] = false;
$r = vance_dc_rest_join( join_request() );
check( 'lock not obtained: the join gets 503', 503 === $r->status );
check( 'lock not obtained: no mail is sent, and no count or pending record is made', 0 === count( $GLOBALS['MAIL'] ) && array() === $GLOBALS['TR'] );

reset_state();
$GLOBALS['LOCK_GRANT'] = false;
$r = vance_dc_rest_subscribe( subscribe_request( 'pat@gmail.com' ) );
check( 'lock not obtained: the recipes mail gets 503', 503 === $r->status );
check( 'lock not obtained: no recipes mail is sent, and no quiet period is started', 0 === count( $GLOBALS['MAIL'] ) && array() === $GLOBALS['TR'] );

// Confirm: unlinked and linked ----------------------------------------------------

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
confirm_as( 'pat@example.com', 'ALICE001', array( 'points' => 300, 'level' => 2 ), 'a', false );
$p = stored_player( 'pat@example.com' );
check( 'unlinked confirm: the player is saved with no points and no level', 0 === $p['points'] && 0 === $p['level'] );
check( 'unlinked confirm: the player holds no device key', array() === $p['keys'] );
check( 'unlinked confirm: no key map entry is written for the device', ! isset( $GLOBALS['OPT'][ 'vance_dc_key_' . hash( 'sha256', raw_key( 'a' ) ) ] ) );
check( 'unlinked confirm: the consent row is still saved and marked confirmed', true === $GLOBALS['OPT']['vance_waitlist_consents'][0]['confirmed'] );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
confirm_as( 'alice@gmail.com', 'ALICE001', array( 'points' => 1000 ), 'a', true );
confirm_as( 'bo@example.com', 'BOBBB002', array( 'friend' => 'ALICE001', 'points' => 300, 'level' => 2 ), 'b', false );
check( 'unlinked confirm: a friend link gives the friend no credit', 0 === stored_player( 'alice@gmail.com' )['friends'] && 1000 === stored_player( 'alice@gmail.com' )['points'] );
confirm_as( 'bo@example.com', 'BOBBB002', array( 'friend' => 'ALICE001', 'points' => 300, 'level' => 2 ), 'c', true );
$bo = stored_player( 'bo@example.com' );
check( 'first linked confirm after unlinked: brings the points and the level', 300 === $bo['points'] && 2 === $bo['level'] );
check( 'first linked confirm after unlinked: stores the device key', array( hash( 'sha256', raw_key( 'c' ) ) ) === $bo['keys'] );
check( 'first linked confirm after unlinked: credits the friend once', 1 === stored_player( 'alice@gmail.com' )['friends'] && 2000 === stored_player( 'alice@gmail.com' )['points'] );
confirm_as( 'bo@example.com', 'BOBBB002', array( 'friend' => 'ALICE001', 'points' => 300, 'level' => 2 ), 'd', true );
check( 'second linked device: the points are not brought again', 300 === stored_player( 'bo@example.com' )['points'] );
check( 'second linked device: the friend is not credited again', 1 === stored_player( 'alice@gmail.com' )['friends'] && 2000 === stored_player( 'alice@gmail.com' )['points'] );
check( 'second linked device: the second key is added beside the first', 2 === count( stored_player( 'bo@example.com' )['keys'] ) );

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
confirm_new( 'alice@gmail.com', 'ALICE001', array( 'points' => 1000 ) );
confirm_as( 'bo@gmail.com', 'BOBBB002', array( 'friend' => 'ALICE001' ), 'b', true );
confirm_as( 'b.o+news@gmail.com', 'BOBBB003', array( 'friend' => 'ALICE001' ), 'c', true );
check( 'friend inbox: two spellings of one gmail inbox credit the friend once', 1 === stored_player( 'alice@gmail.com' )['friends'] && 2000 === stored_player( 'alice@gmail.com' )['points'] );

// Confirm link: the switch, the double press, the linked page -----------------------

$off = run_child_process( 'join-switch-off' );
check( 'switch off link: the page says the waitlist is closed', false !== strpos( $off['stdout'], 'The waitlist is closed' ) );
check( 'switch off link: no player is saved', array() === keys_with_child( $off, 'vance_dc_pl_' ) );
check( 'switch off link: no consent row is saved', ! isset( $off['options']['vance_waitlist_consents'] ) );
check( 'switch off link: no device key is saved', array() === keys_with_child( $off, 'vance_dc_key_' ) );

$linked = run_child_process( 'join-post-linked' );
check( 'linked press: the page says the points are saved (control for the switch check)', false !== strpos( $linked['stdout'], 'Your points are saved' ) );
check( 'linked press: the device key is saved on the player', array( hash( 'sha256', raw_key( 'a' ) ) ) === $linked['options'][ 'vance_dc_pl_' . md5( 'pat@example.com' ) ]['keys'] );
check( 'linked press: the points come with the device', 300 === $linked['options'][ 'vance_dc_pl_' . md5( 'pat@example.com' ) ]['points'] );

$ticked = run_child_process( 'join-post-ticked' );
check( 'ticked box: the page says the points are saved', false !== strpos( $ticked['stdout'], 'Your points are saved' ) );
check( 'ticked box: the player gets the points', 300 === $ticked['options'][ 'vance_dc_pl_' . md5( 'pat@example.com' ) ]['points'] );

$unlinked = run_child_process( 'join-post' );
check( 'unlinked press: the page says the game is not linked yet', false !== strpos( $unlinked['stdout'], 'Your game points are not linked yet' ) );
check( 'unlinked press: the player has no points and no key', 0 === $unlinked['options'][ 'vance_dc_pl_' . md5( 'pat@example.com' ) ]['points'] && array() === $unlinked['options'][ 'vance_dc_pl_' . md5( 'pat@example.com' ) ]['keys'] );

$first  = run_child_process( 'join-post-linked' );
$second = run_child_process( 'join-post-linked', array( 'options' => $first['options'], 'transients' => $first['transient_values'] ) );
check( 'double press: the second press finds the link used up', false !== strpos( $second['stdout'], 'This link has expired' ) );
check( 'double press: the second press adds no points', 300 === $second['options'][ 'vance_dc_pl_' . md5( 'pat@example.com' ) ]['points'] );
check( 'double press: the second press adds no consent row', 1 === count( $second['options']['vance_waitlist_consents'] ) );
check( 'double press: the second press adds no device key', 1 === count( $second['options'][ 'vance_dc_pl_' . md5( 'pat@example.com' ) ]['keys'] ) );
check( 'double press: the second press makes no CRM call', array() === $second['crm'] );

// Erase removes the waiting requests -------------------------------------------------

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
$TOK_1 = str_repeat( 'Q', 40 );
$TOK_2 = str_repeat( 'R', 40 );
$TOK_3 = str_repeat( 'S', 40 );
$GLOBALS['NEXT_TOKEN'] = $TOK_1;
vance_dc_rest_join( join_request() );
$GLOBALS['NEXT_TOKEN'] = $TOK_2;
vance_dc_rest_join( join_request( array( 'key' => raw_key( 'b' ) ) ) );
$GLOBALS['NEXT_TOKEN'] = $TOK_3;
vance_dc_rest_join( join_request( array( 'email' => 'other@example.com' ) ) );
check( 'erase: two waiting requests for an address are stored before the erase', isset( $GLOBALS['TR'][ pending_key_for( $TOK_1 ) ] ) && isset( $GLOBALS['TR'][ pending_key_for( $TOK_2 ) ] ) );
vance_dc_player_erase( 'pat@example.com' );
check( 'erase: the first waiting request is removed', ! isset( $GLOBALS['TR'][ pending_key_for( $TOK_1 ) ] ) );
check( 'erase: the second waiting request is removed', ! isset( $GLOBALS['TR'][ pending_key_for( $TOK_2 ) ] ) );
check( 'erase: the index of waiting requests for the address is removed', ! isset( $GLOBALS['TR'][ 'vance_dc_wa_' . md5( 'pat@example.com' ) ] ) );
check( 'erase: another address keeps its waiting request', isset( $GLOBALS['TR'][ pending_key_for( $TOK_3 ) ] ) );

// Recipe requests and IPv6 senders -----------------------------------------------

$GLOBALS['CLIENT_IP'] = '203.0.113.9';
check( 'network: an IPv4 sender has no /64 key', '' === vance_dc_network() );
$GLOBALS['CLIENT_IP'] = '2001:db8:1:2::1';
$first                = vance_dc_network();
$GLOBALS['CLIENT_IP'] = '2001:db8:1:2:ffff:ffff:ffff:ffff';
check( 'network: two addresses in one /64 are one sender', '' !== $first && vance_dc_network() === $first );
reset_state();
for ( $i = 0; $i < 10; $i++ ) {
	$GLOBALS['CLIENT_IP'] = '2001:db8:1:2::' . dechex( $i + 1 );
	vance_dc_mail_reserve( "p$i@example.com", 'join' );
}
$GLOBALS['CLIENT_IP'] = '2001:db8:1:2::abc';
check( 'network: the 11th mail from one /64 is refused', 'ip' === vance_dc_mail_reserve( 'p11@example.com', 'join' ) );
$GLOBALS['CLIENT_IP'] = '2001:db8:1:3::1';
check( 'network: another /64 may still send', '' === vance_dc_mail_reserve( 'p12@example.com', 'join' ) );

// 13. Hub card for every member (vance_dc_hubcard_on) -----------------------------------

reset_state();
update_option( 'vance_dc_waitlist_on', '1' );
confirm_new( 'pat@example.com', 'ALICE001', array( 'points' => 2500, 'level' => 4 ) );
$HUB_VERIFIED   = (object) array( 'ID' => 7, 'user_email' => 'pat@example.com' );
$GLOBALS['USERMETA'][7]['_vance_email_verified'] = '1';
$HUB_STRANGER   = (object) array( 'ID' => 8, 'user_email' => 'nobody@example.com' );
$HUB_PLAY_LINK  = 'href="https://vancehealthhub.co.uk/play/?utm_source=hub"';

update_option( 'vance_dc_hubcard_on', '0' );
check( 'hub card off: a member with no player record sees no card', '' === card_output( $HUB_STRANGER ) );

update_option( 'vance_dc_hubcard_on', '1' );
$html = card_output( $HUB_STRANGER );
check( 'hub card on: a member with no player record sees the play card', false !== strpos( $html, 'Daily Calm' ) );
check( 'hub card on: the play card says what the game is, with no points', false !== strpos( $html, 'A free daily maze game with 30 levels. A new maze each day.' ) && false === strpos( $html, 'points' ) );
check( 'hub card on: the play button goes to /play/ with utm_source=hub', false !== strpos( $html, $HUB_PLAY_LINK ) );
check( 'hub card on: the play button text is shown', false !== strpos( $html, "Play today's level" ) );
check( 'hub card on: no friend link is shown without a player record', false === strpos( $html, 'friend=' ) );

$html = card_output( $HUB_VERIFIED );
check( 'hub card on: a verified joiner sees the points, the level and the friend link', false !== strpos( $html, '2,500 points' ) && false !== strpos( $html, 'friend=ALICE001' ) );
check( 'hub card on: the verified joiner\'s play button still carries utm_source=hub', false !== strpos( $html, $HUB_PLAY_LINK ) );

$GLOBALS['USERMETA'][7]['_vance_email_verified'] = '0';
$html = card_output( $HUB_VERIFIED );
check( 'hub card on: an unverified member with a player record sees the card but no points', false !== strpos( $html, 'A free daily maze game' ) && false === strpos( $html, '2,500' ) );
check( 'hub card on: an unverified member gets no friend link', false === strpos( $html, 'friend=' ) );
$GLOBALS['USERMETA'][7]['_vance_email_verified'] = '1';

update_option( 'vance_dc_waitlist_on', '0' );
$html = card_output( $HUB_VERIFIED );
check( 'hub card on, waitlist off: a verified player sees the card but no points', false !== strpos( $html, 'A free daily maze game' ) && false === strpos( $html, '2,500' ) );
check( 'hub card on, waitlist off: no friend link either', false === strpos( $html, 'friend=' ) );
update_option( 'vance_dc_waitlist_on', '1' );

$GLOBALS['USERMETA'][7]['_vance_dc_email_changed'] = '1';
$html = card_output( $HUB_VERIFIED );
check( 'hub card on: a member who changed the game email sees the card but no points', false !== strpos( $html, 'A free daily maze game' ) && false === strpos( $html, '2,500' ) );
unset( $GLOBALS['USERMETA'][7]['_vance_dc_email_changed'] );

update_option( 'vance_dc_hubcard_on', '0' );
$GLOBALS['USERMETA'][7]['_vance_email_verified'] = '0';
check( 'hub card off: an unverified player still sees nothing (the old rule holds with the switch off)', '' === card_output( $HUB_VERIFIED ) );
$GLOBALS['USERMETA'][7]['_vance_email_verified'] = '1';
check( 'hub card off: a verified player still sees the points card (the old rule holds with the switch off)', false !== strpos( card_output( $HUB_VERIFIED ), '2,500 points' ) );
check( 'hub card on and off: the stored value "0" is off', '' === card_output( $HUB_STRANGER ) );

// Report -------------------------------------------------------------------------

$DONE   = true;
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
