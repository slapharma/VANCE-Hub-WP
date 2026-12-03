<?php
/**
 * Tests for vance_get_client_ip() and vance_rate_limit() in functions.php.
 *
 * Plain PHP. Nothing here loads WordPress: functions.php calls WordPress at load, so it
 * is not included. The two functions are copied out of its source with token_get_all()
 * and eval'd. If either one cannot be found, the run stops before any check, so a rename
 * cannot make the test pass by doing nothing.
 *
 * WHAT IS COVERED
 *   1  vance_get_client_ip: REMOTE_ADDR is returned as it is (IPv4, IPv6); spaces are trimmed
 *   2  vance_get_client_ip: missing, empty, non-string, invalid REMOTE_ADDR give 0.0.0.0
 *   3  vance_get_client_ip: forged CF-Connecting-IP, X-Forwarded-For and X-Real-IP are ignored
 *   4  vance_rate_limit: the header bypass is closed end to end (forged headers do not
 *      give a new bucket on each call)
 *   5  vance_rate_limit: separate buckets per IP and per action key; the bucket key, the
 *      window, the default allowance and a zero allowance
 *
 * Run: php tests/client-ip.test.php   (exits 1 when any check fails)
 */

define( 'ABSPATH', true );
date_default_timezone_set( 'UTC' );

$THEME     = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';
$FUNCTIONS = $THEME . '/functions.php';

set_error_handler( function ( $no, $str, $file, $line ) {
	if ( ! ( error_reporting() & $no ) ) {
		return false;
	}
	throw new ErrorException( $str, 0, $no, $file, $line );
} );

/* ---- state the stubs read and write; reset_state() clears it ---------------- */

$GLOBALS['TRANSIENTS']    = array(); // key => value, as stored by set_transient().
$GLOBALS['TRANSIENT_TTL'] = array(); // key => expiration passed to set_transient().

function reset_state() {
	$GLOBALS['TRANSIENTS']    = array();
	$GLOBALS['TRANSIENT_TTL'] = array();
	unset( $_SERVER['REMOTE_ADDR'] );
	unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );
	unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
	unset( $_SERVER['HTTP_X_REAL_IP'] );
}

/* ---- WordPress stubs ------------------------------------------------------ */

function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['TRANSIENTS'] ) ? $GLOBALS['TRANSIENTS'][ $key ] : false;
}
function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['TRANSIENTS'][ $key ]    = $value;
	$GLOBALS['TRANSIENT_TTL'][ $key ] = $expiration;
	return true;
}

/* ---- extract the two functions from functions.php -------------------------- */

/**
 * Source text of one top-level function, from its "function" keyword to its closing
 * brace. Uses the tokenizer, so braces inside comments and strings do not confuse it.
 * Returns an empty string when the function is not declared in the file.
 */
function extract_function_source( $file, $name ) {
	$tokens = token_get_all( file_get_contents( $file ) );
	$count  = count( $tokens );
	$source = '';
	$depth  = 0;
	$inside = false;
	for ( $i = 0; $i < $count; $i++ ) {
		$tok  = $tokens[ $i ];
		$text = is_array( $tok ) ? $tok[1] : $tok;
		if ( ! $inside ) {
			if ( ! is_array( $tok ) || $tok[0] !== T_FUNCTION ) {
				continue;
			}
			$next = $i + 1;
			while ( $next < $count && is_array( $tokens[ $next ] ) && $tokens[ $next ][0] === T_WHITESPACE ) {
				$next++;
			}
			if ( $next >= $count || ! is_array( $tokens[ $next ] ) || $tokens[ $next ][1] !== $name ) {
				continue;
			}
			$inside = true;
		}
		$source .= $text;
		if ( $tok === '{' || ( is_array( $tok ) && ( $tok[0] === T_CURLY_OPEN || $tok[0] === T_DOLLAR_OPEN_CURLY_BRACES ) ) ) {
			$depth++;
		}
		if ( $tok === '}' ) {
			$depth--;
			if ( $depth === 0 ) {
				return $source;
			}
		}
	}
	return '';
}

$SOURCE_CLIENT_IP = extract_function_source( $FUNCTIONS, 'vance_get_client_ip' );
$SOURCE_RATE      = extract_function_source( $FUNCTIONS, 'vance_rate_limit' );
if ( $SOURCE_CLIENT_IP === '' || $SOURCE_RATE === '' ) {
	echo "ABORT - vance_get_client_ip or vance_rate_limit was not found in functions.php.\n";
	echo "The function may have been renamed or moved. The test does not pass without them.\n";
	exit( 1 );
}
eval( $SOURCE_CLIENT_IP );
eval( $SOURCE_RATE );

$PASS = 0; $FAIL = array();
function check( $label, $cond ) {
	global $PASS, $FAIL;
	if ( $cond ) { $PASS++; return; }
	$FAIL[] = $label;
}
function section( $t ) { echo "\n-- $t\n"; }

/* ===================================================================== */

section( '1. vance_get_client_ip: REMOTE_ADDR is returned as it is' );

reset_state();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$R = vance_get_client_ip();
check( 'IPv4 REMOTE_ADDR is returned unchanged', $R === '203.0.113.7' );

reset_state();
$_SERVER['REMOTE_ADDR'] = '2001:4860:4860::8888';
$R = vance_get_client_ip();
check( 'IPv6 REMOTE_ADDR is returned unchanged', $R === '2001:4860:4860::8888' );

reset_state();
$_SERVER['REMOTE_ADDR'] = "  198.51.100.9 \t";
$R = vance_get_client_ip();
check( 'spaces and tabs around REMOTE_ADDR are trimmed', $R === '198.51.100.9' );

/* ===================================================================== */

section( '2. vance_get_client_ip: bad REMOTE_ADDR gives 0.0.0.0' );

reset_state();
$R = vance_get_client_ip();
check( 'missing REMOTE_ADDR gives 0.0.0.0', $R === '0.0.0.0' );

reset_state();
$_SERVER['REMOTE_ADDR'] = '';
$R = vance_get_client_ip();
check( 'empty REMOTE_ADDR gives 0.0.0.0', $R === '0.0.0.0' );

reset_state();
$_SERVER['REMOTE_ADDR'] = "   ";
$R = vance_get_client_ip();
check( 'REMOTE_ADDR of spaces only gives 0.0.0.0', $R === '0.0.0.0' );

reset_state();
$_SERVER['REMOTE_ADDR'] = null;
$R = vance_get_client_ip();
check( 'null REMOTE_ADDR gives 0.0.0.0', $R === '0.0.0.0' );

reset_state();
$_SERVER['REMOTE_ADDR'] = 42;
$R = vance_get_client_ip();
check( 'integer REMOTE_ADDR gives 0.0.0.0', $R === '0.0.0.0' );

reset_state();
$_SERVER['REMOTE_ADDR'] = 'not-an-ip';
$R = vance_get_client_ip();
check( 'non-IP text gives 0.0.0.0', $R === '0.0.0.0' );

reset_state();
$_SERVER['REMOTE_ADDR'] = '1.2.3.4, 5.6.7.8';
$R = vance_get_client_ip();
check( 'a comma list in REMOTE_ADDR gives 0.0.0.0 (it does not take the first entry)', $R === '0.0.0.0' );

reset_state();
$_SERVER['REMOTE_ADDR'] = '1.2.3.4:8080';
$R = vance_get_client_ip();
check( 'an address with a port gives 0.0.0.0', $R === '0.0.0.0' );

reset_state();
$_SERVER['REMOTE_ADDR'] = '256.1.1.1';
$R = vance_get_client_ip();
check( 'an out-of-range IPv4 octet gives 0.0.0.0', $R === '0.0.0.0' );

reset_state();
$_SERVER['REMOTE_ADDR'] = '[2001:db8::1]';
$R = vance_get_client_ip();
check( 'a bracketed IPv6 address gives 0.0.0.0', $R === '0.0.0.0' );

reset_state();
$_SERVER['REMOTE_ADDR'] = str_repeat( '1', 5000 );
$R = vance_get_client_ip();
check( 'a very long string gives 0.0.0.0', $R === '0.0.0.0' );

/* ===================================================================== */

section( '3. vance_get_client_ip: forged headers are ignored' );

reset_state();
$_SERVER['REMOTE_ADDR']         = '203.0.113.7';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.1';
$R = vance_get_client_ip();
check( 'CF-Connecting-IP is ignored; REMOTE_ADDR is returned', $R === '203.0.113.7' );

reset_state();
$_SERVER['REMOTE_ADDR']          = '203.0.113.7';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.2';
$R = vance_get_client_ip();
check( 'a single X-Forwarded-For value is ignored; REMOTE_ADDR is returned', $R === '203.0.113.7' );

reset_state();
$_SERVER['REMOTE_ADDR']          = '203.0.113.7';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.3, 10.0.0.1';
$R = vance_get_client_ip();
check( 'an X-Forwarded-For list is ignored; REMOTE_ADDR is returned', $R === '203.0.113.7' );

reset_state();
$_SERVER['REMOTE_ADDR']     = '203.0.113.7';
$_SERVER['HTTP_X_REAL_IP']  = '198.51.100.4';
$R = vance_get_client_ip();
check( 'X-Real-IP is ignored; REMOTE_ADDR is returned', $R === '203.0.113.7' );

reset_state();
$_SERVER['REMOTE_ADDR']           = '203.0.113.7';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.5';
$_SERVER['HTTP_X_FORWARDED_FOR']  = '198.51.100.6';
$_SERVER['HTTP_X_REAL_IP']        = '198.51.100.7';
$R = vance_get_client_ip();
check( 'all three forwarding headers together are ignored; REMOTE_ADDR is returned', $R === '203.0.113.7' );

reset_state();
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.8';
$R = vance_get_client_ip();
check( 'a forged header with no REMOTE_ADDR gives 0.0.0.0, not the header', $R === '0.0.0.0' );

/* ===================================================================== */

section( '4. vance_rate_limit: forged headers cannot reset the count' );

reset_state();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.10';
$R1 = vance_rate_limit( 'login', 3, 300 );

unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.11';
$R2 = vance_rate_limit( 'login', 3, 300 );

unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
$_SERVER['HTTP_X_REAL_IP'] = '198.51.100.12';
$R3 = vance_rate_limit( 'login', 3, 300 );

$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.13';
$_SERVER['HTTP_X_FORWARDED_FOR']  = '198.51.100.14';
$R4 = vance_rate_limit( 'login', 3, 300 );

check( 'call 1 with a forged CF-Connecting-IP is allowed', $R1 === true );
check( 'call 2 with a forged X-Forwarded-For is allowed', $R2 === true );
check( 'call 3 with a forged X-Real-IP is allowed', $R3 === true );
check( 'call 4 is blocked even though every call sent a different forged header', $R4 === false );
check( 'only one bucket exists: the forged addresses did not create their own', count( $GLOBALS['TRANSIENTS'] ) === 1 );
check( 'the one bucket holds the three allowed hits', ( $GLOBALS['TRANSIENTS'][ 'vance_rl_' . md5( 'login|203.0.113.7' ) ] ?? null ) === 3 );

/* ===================================================================== */

section( '5. vance_rate_limit: buckets, key, window and boundaries' );

reset_state();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
vance_rate_limit( 'login', 3, 300 );
vance_rate_limit( 'login', 3, 300 );
vance_rate_limit( 'login', 3, 300 );
$_SERVER['REMOTE_ADDR'] = '203.0.113.8';
$R = vance_rate_limit( 'login', 3, 300 );
check( 'a different REMOTE_ADDR gets its own bucket after another IP is used up', $R === true );

reset_state();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
vance_rate_limit( 'login', 3, 300 );
vance_rate_limit( 'login', 3, 300 );
vance_rate_limit( 'login', 3, 300 );
$R = vance_rate_limit( 'register', 3, 300 );
check( 'a different action key gets its own bucket for the same IP', $R === true );

reset_state();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
vance_rate_limit( 'login', 3, 300 );
vance_rate_limit( 'login', 3, 300 );
vance_rate_limit( 'login', 3, 300 );
vance_rate_limit( 'register', 3, 300 );
$R = vance_rate_limit( 'login', 3, 300 );
check( 'the first action key stays blocked after another action key is used', $R === false );

reset_state();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
vance_rate_limit( 'login', 3, 300 );
check( 'the bucket key is md5 of action|ip, prefixed vance_rl_, and holds 1 after one call', ( $GLOBALS['TRANSIENTS'][ 'vance_rl_' . md5( 'login|203.0.113.7' ) ] ?? null ) === 1 );

reset_state();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
vance_rate_limit( 'login', 3, 300 );
check( 'the window is passed to set_transient as the expiration', ( $GLOBALS['TRANSIENT_TTL'][ 'vance_rl_' . md5( 'login|203.0.113.7' ) ] ?? null ) === 300 );

reset_state();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
vance_rate_limit( 'login', 3, 300 );
vance_rate_limit( 'login', 3, 300 );
vance_rate_limit( 'login', 3, 300 );
vance_rate_limit( 'login', 3, 300 );
check( 'a blocked call does not raise the stored count above the allowance', ( $GLOBALS['TRANSIENTS'][ 'vance_rl_' . md5( 'login|203.0.113.7' ) ] ?? null ) === 3 );

reset_state();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$R = vance_rate_limit( 'login', 0, 300 );
check( 'an allowance of zero blocks the first call', $R === false );

reset_state();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$GLOBALS['TRANSIENTS'][ 'vance_rl_' . md5( 'login|203.0.113.7' ) ] = 9;
$R10 = vance_rate_limit( 'login' );
$R11 = vance_rate_limit( 'login' );
check( 'the default allowance is 10 attempts: the 10th call (after 9 hits) is allowed', $R10 === true );
check( 'the default allowance is 10 attempts: the 11th call is blocked', $R11 === false );

/* ===================================================================== */
echo "\n";
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK - $PASS checks passed.\n";
