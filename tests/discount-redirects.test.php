<?php
/**
 * Tests for the discount scheme redirects:
 *   inc/discount-cpt.php     old /ibd-discount/<name>/ addresses, CPT rewrite slug, rewrite flush
 *   inc/retired-redirects.php  the ibd-discounts -> gastro-discounts row
 * Plain PHP, no WordPress. Run: cd tests; php discount-redirects.test.php
 * Exits 1 when any check fails.
 */

define( 'ABSPATH', true );
define( 'OBJECT', 'OBJECT' );
$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';

/* ---- stubs ---------------------------------------------------------------- */
$GLOBALS['ACTIONS']  = array();
$GLOBALS['OPTIONS']  = array();
$GLOBALS['POSTS']    = array();
$GLOBALS['GPBP']     = array();
$GLOBALS['CPT']      = array();
$GLOBALS['FLUSHES']  = 0;
$GLOBALS['IS_ADMIN'] = false;
$GLOBALS['IS_AJAX']  = false;

class Redirected extends Exception {
	public $url;
	public $status;
	public function __construct( $url, $status ) { parent::__construct( 'redirect' ); $this->url = $url; $this->status = $status; }
}
function add_action( $tag, $cb, $priority = 10 ) { $GLOBALS['ACTIONS'][] = array( 'tag' => $tag, 'cb' => $cb, 'priority' => $priority ); }
function add_filter() {}
function __( $s ) { return $s; }
function is_admin() { return $GLOBALS['IS_ADMIN']; }
function wp_doing_ajax() { return $GLOBALS['IS_AJAX']; }
function wp_unslash( $v ) { return stripslashes( $v ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
// Lower case, every run of characters outside a-z 0-9 becomes one hyphen, ends trimmed.
function sanitize_title( $title ) { return trim( preg_replace( '/[^a-z0-9-]+/', '-', strtolower( (string) $title ) ), '-' ); }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function get_option( $k, $d = false ) { return $GLOBALS['OPTIONS'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['OPTIONS'][ $k ] = $v; return true; }
function get_page_by_path( $path, $output = OBJECT, $post_type = 'page' ) {
	$GLOBALS['GPBP'][] = array( 'path' => $path, 'type' => $post_type );
	if ( '' === $path ) { return null; }
	foreach ( (array) $post_type as $type ) {
		if ( isset( $GLOBALS['POSTS'][ $type ][ $path ] ) ) { return $GLOBALS['POSTS'][ $type ][ $path ]; }
	}
	return null;
}
// The fixture carries the permalink it should get. The tests check that the
// redirect uses get_permalink()'s answer, not a URL built by the code.
function get_permalink( $post ) { return $post->link; }
function wp_safe_redirect( $url, $status = 302 ) { throw new Redirected( $url, $status ); }
function register_post_type( $type, $args ) { $GLOBALS['CPT'][ $type ] = $args; }
function register_taxonomy() {}
function flush_rewrite_rules() { $GLOBALS['FLUSHES']++; }
function make_post( $id, $name, $status, $link ) {
	return (object) array( 'ID' => $id, 'post_name' => $name, 'post_status' => $status, 'link' => $link );
}

/* ---- load the code under test ------------------------------------------------ */
// Fixtures. Every test that changes one of these puts the exact value back.
$GLOBALS['POSTS'] = array(
	'vance_discount' => array(
		'blue-badge'     => make_post( 1, 'blue-badge', 'publish', 'https://example.test/gastro-discount/blue-badge/' ),
		'draft-scheme'   => make_post( 2, 'draft-scheme', 'draft', 'https://example.test/gastro-discount/draft-scheme/' ),
		'private-scheme' => make_post( 3, 'private-scheme', 'private', 'https://example.test/gastro-discount/private-scheme/' ),
	),
	'page'           => array(
		'gastro-discounts' => make_post( 10, 'gastro-discounts', 'publish', 'https://example.test/gastro-discounts-hub/' ),
		'about-us'         => make_post( 11, 'about-us', 'publish', 'https://example.test/about-us/' ),
	),
	'post'           => array(
		'guts-uk-launches-week-long-campaign-to-break-digestive-health-taboo' => make_post( 12, 'guts-uk-launches-week-long-campaign-to-break-digestive-health-taboo', 'publish', 'https://example.test/guts-uk-launches-week-long-campaign-to-break-digestive-health-taboo/' ),
	),
);
$gd_page = $GLOBALS['POSTS']['page']['gastro-discounts'];

require $THEME . '/inc/discount-cpt.php';
require $THEME . '/inc/retired-redirects.php';
vance_discount_register_cpt();

/* ---- harness ---------------------------------------------------------------- */
$GLOBALS['PASS']  = 0;
$GLOBALS['FAILS'] = array();
function check( $label, $ok ) {
	if ( $ok ) { $GLOBALS['PASS']++; return; }
	$GLOBALS['FAILS'][] = $label;
}
function section( $t ) { echo "\n-- $t\n"; }
// Runs one redirect callback with the given request path (null = no REQUEST_URI).
// Returns the Redirected exception, or null when the callback did not redirect.
function run_hook( $fn, $uri ) {
	if ( null === $uri ) { unset( $_SERVER['REQUEST_URI'] ); } else { $_SERVER['REQUEST_URI'] = $uri; }
	try {
		$fn();
	} catch ( Redirected $r ) {
		return $r;
	}
	return null;
}

/* ---- 1. old address -> scheme name -------------------------------------------- */
section( '1. An old /ibd-discount/<name>/ address gives the scheme name' );
check( 'name: a two-segment address gives the name', 'blue-badge' === vance_discount_old_slug_name( '/ibd-discount/blue-badge/' ) );
check( 'name: the address without a trailing slash gives the name', 'blue-badge' === vance_discount_old_slug_name( '/ibd-discount/blue-badge' ) );
check( 'name: the scheme folder alone gives an empty string', '' === vance_discount_old_slug_name( '/ibd-discount/' ) );
check( 'name: the root gives an empty string', '' === vance_discount_old_slug_name( '/' ) );
check( 'name: an empty path gives an empty string', '' === vance_discount_old_slug_name( '' ) );
check( 'name: a third segment gives an empty string', '' === vance_discount_old_slug_name( '/ibd-discount/a/b/' ) );
check( 'name: another section gives an empty string', '' === vance_discount_old_slug_name( '/gastro-discount/x/' ) );
check( 'name: a plural section gives an empty string', '' === vance_discount_old_slug_name( '/ibd-discounts/x/' ) );
check( 'name: a section with a prefix gives an empty string', '' === vance_discount_old_slug_name( '/xibd-discount/x/' ) );
check( 'name: a section with a suffix gives an empty string', '' === vance_discount_old_slug_name( '/ibd-discount-x/y/' ) );
check( 'name: an upper case name with a space and a mark is sanitised', 'blue-badge' === vance_discount_old_slug_name( '/ibd-discount/Blue Badge!/' ) );
check( 'name: a name made only of marks gives an empty string', '' === vance_discount_old_slug_name( '/ibd-discount/!!!/' ) );
check( 'name: a numeric name is kept as text', '2024' === vance_discount_old_slug_name( '/ibd-discount/2024/' ) );

/* ---- 2. hook registration ------------------------------------------------------ */
section( '2. Both redirects run on template_redirect at priority 1' );
check( 'hook: the scheme redirect is on template_redirect at priority 1', in_array( array( 'tag' => 'template_redirect', 'cb' => 'vance_discount_old_slug_redirect', 'priority' => 1 ), $GLOBALS['ACTIONS'], true ) );
check( 'hook: the retired-page redirect is on template_redirect at priority 1', in_array( array( 'tag' => 'template_redirect', 'cb' => 'vance_retired_redirect', 'priority' => 1 ), $GLOBALS['ACTIONS'], true ) );
check( 'hook: the rewrite flush is on init at priority 30', in_array( array( 'tag' => 'init', 'cb' => 'vance_discount_maybe_flush_rewrite', 'priority' => 30 ), $GLOBALS['ACTIONS'], true ) );

/* ---- 3. old scheme address redirect ------------------------------------------------ */
section( '3. A published scheme at an old address gets a 301 to its permalink' );
$r = run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/blue-badge/' );
check( 'scheme redirect: a published scheme is redirected', null !== $r );
check( 'scheme redirect: the target is the permalink from get_permalink()', $r && 'https://example.test/gastro-discount/blue-badge/' === $r->url );
check( 'scheme redirect: the status is 301', $r && 301 === $r->status );
$last = end( $GLOBALS['GPBP'] );
check( 'scheme redirect: the lookup is by name in the vance_discount type', $last && 'blue-badge' === $last['path'] && 'vance_discount' === $last['type'] );
$r = run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/blue-badge' );
check( 'scheme redirect: the address without a trailing slash is redirected', $r && 'https://example.test/gastro-discount/blue-badge/' === $r->url );
$r = run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/BLUE-BADGE/' );
check( 'scheme redirect: an upper case address finds the same scheme', $r && 'https://example.test/gastro-discount/blue-badge/' === $r->url );
$r = run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/blue-badge/?utm_source=x' );
check( 'scheme redirect: a query string is ignored for the lookup and kept on the target', $r && 'https://example.test/gastro-discount/blue-badge/?utm_source=x' === $r->url );

section( '3b. Anything that is not a published scheme at an old address gets no redirect' );
check( 'scheme redirect: a draft scheme is not redirected', null === run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/draft-scheme/' ) );
check( 'scheme redirect: a private scheme is not redirected', null === run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/private-scheme/' ) );
check( 'scheme redirect: an unknown scheme is not redirected', null === run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/no-such-scheme/' ) );
check( 'scheme redirect: the scheme folder alone is not redirected', null === run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/' ) );
check( 'scheme redirect: a third segment is not redirected', null === run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/blue-badge/extra/' ) );
check( 'scheme redirect: the new gastro-discount address is not redirected', null === run_hook( 'vance_discount_old_slug_redirect', '/gastro-discount/blue-badge/' ) );
check( 'scheme redirect: an empty request URI is not redirected', null === run_hook( 'vance_discount_old_slug_redirect', '' ) );
check( 'scheme redirect: a missing request URI is not redirected', null === run_hook( 'vance_discount_old_slug_redirect', null ) );

$GLOBALS['IS_ADMIN'] = true;
$r = run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/blue-badge/' );
$GLOBALS['IS_ADMIN'] = false;
check( 'scheme redirect: nothing happens inside wp-admin', null === $r );

$GLOBALS['IS_AJAX'] = true;
$r = run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/blue-badge/' );
$GLOBALS['IS_AJAX'] = false;
check( 'scheme redirect: nothing happens on an admin-ajax request', null === $r );

/* ---- 4. post type and rewrite slug ---------------------------------------------------- */
section( '4. The scheme post type uses the gastro-discount rewrite slug' );
check( 'cpt: VANCE_DISCOUNT_REWRITE_VER is 2', 2 === VANCE_DISCOUNT_REWRITE_VER );
check( 'cpt: register_post_type gets the rewrite slug gastro-discount', 'gastro-discount' === $GLOBALS['CPT']['vance_discount']['rewrite']['slug'] );
check( 'cpt: the rewrite does not add the front base', false === $GLOBALS['CPT']['vance_discount']['rewrite']['with_front'] );

section( '5. The rewrite rules flush when the stored version differs' );
$GLOBALS['OPTIONS']['vance_discount_rewrite_ver'] = 1;
$GLOBALS['FLUSHES'] = 0;
vance_discount_maybe_flush_rewrite();
check( 'flush: a stored version of 1 flushes the rules once', 1 === $GLOBALS['FLUSHES'] );
check( 'flush: the stored version becomes 2', 2 === $GLOBALS['OPTIONS']['vance_discount_rewrite_ver'] );

$GLOBALS['OPTIONS']['vance_discount_rewrite_ver'] = 2;
$GLOBALS['FLUSHES'] = 0;
vance_discount_maybe_flush_rewrite();
check( 'flush: a stored version of 2 does not flush', 0 === $GLOBALS['FLUSHES'] );

unset( $GLOBALS['OPTIONS']['vance_discount_rewrite_ver'] );
$GLOBALS['FLUSHES'] = 0;
vance_discount_maybe_flush_rewrite();
check( 'flush: no stored version flushes', 1 === $GLOBALS['FLUSHES'] );

/* ---- 6. retired row: ibd-discounts -> gastro-discounts ------------------------------------ */
section( '6. The retired row sends /ibd-discounts/ to the gastro-discounts page' );
check( 'row: ibd-discounts maps to gastro-discounts at /gastro-discounts/', array( 'slug' => 'gastro-discounts', 'path' => '/gastro-discounts/' ) === vance_retired_redirects()['ibd-discounts'] );

$r = run_hook( 'vance_retired_redirect', '/ibd-discounts/' );
check( 'row: /ibd-discounts/ is redirected', null !== $r );
check( 'row: the target is the gastro-discounts page permalink', $r && 'https://example.test/gastro-discounts-hub/' === $r->url );
check( 'row: the status is 301', $r && 301 === $r->status );

$r = run_hook( 'vance_retired_redirect', '/ibd-discounts' );
check( 'row: /ibd-discounts without a trailing slash is redirected to the same target', $r && 'https://example.test/gastro-discounts-hub/' === $r->url && 301 === $r->status );

check( 'row: /ibd-discounts/x/ is not redirected', null === run_hook( 'vance_retired_redirect', '/ibd-discounts/x/' ) );
check( 'row: the new /gastro-discounts/ address is not redirected', null === run_hook( 'vance_retired_redirect', '/gastro-discounts/' ) );

unset( $GLOBALS['POSTS']['page']['gastro-discounts'] );
$r = run_hook( 'vance_retired_redirect', '/ibd-discounts/' );
$GLOBALS['POSTS']['page']['gastro-discounts'] = $gd_page;
check( 'row: with no page or post, the literal path is the target', $r && 'https://example.test/gastro-discounts/' === $r->url );

unset( $GLOBALS['POSTS']['page']['gastro-discounts'] );
$GLOBALS['POSTS']['post']['gastro-discounts'] = make_post( 20, 'gastro-discounts', 'publish', 'https://example.test/gastro-discounts-post/' );
$r = run_hook( 'vance_retired_redirect', '/ibd-discounts/' );
unset( $GLOBALS['POSTS']['post']['gastro-discounts'] );
$GLOBALS['POSTS']['page']['gastro-discounts'] = $gd_page;
check( 'row: a post with the destination slug is used when no page matches', $r && 'https://example.test/gastro-discounts-post/' === $r->url );

$GLOBALS['POSTS']['page']['gastro-discounts'] = make_post( 10, 'gastro-discounts', 'publish', 'https://example.test/ibd-discounts' );
$r = run_hook( 'vance_retired_redirect', '/ibd-discounts/' );
$GLOBALS['POSTS']['page']['gastro-discounts'] = $gd_page;
check( 'row: no redirect when the destination is the requested address (loop guard)', null === $r );

// Query string survives the hop, and the loop guard still compares paths only.
$r = run_hook( 'vance_retired_redirect', '/ibd-discounts/?cat=toilet-access' );
check( 'row: a ?cat= filter link keeps its query string', $r && 'https://example.test/gastro-discounts-hub/?cat=toilet-access' === $r->url );
$GLOBALS['POSTS']['page']['gastro-discounts'] = make_post( 10, 'gastro-discounts', 'publish', 'https://example.test/ibd-discounts' );
$r = run_hook( 'vance_retired_redirect', '/ibd-discounts/?cat=x' );
$GLOBALS['POSTS']['page']['gastro-discounts'] = $gd_page;
check( 'row: the loop guard still fires when the request has a query string', null === $r );

// Deploy window: code is live, the page still has its old slug, the new slug does not exist yet.
unset( $GLOBALS['POSTS']['page']['gastro-discounts'] );
$GLOBALS['POSTS']['page']['ibd-discounts'] = make_post( 10, 'ibd-discounts', 'publish', 'https://example.test/ibd-discounts/' );
$r = run_hook( 'vance_retired_redirect', '/ibd-discounts/' );
check( 'row: while the old page is published and the new one is missing, the old page is served (no 301 to a 404)', null === $r );
$GLOBALS['POSTS']['page']['ibd-discounts'] = make_post( 10, 'ibd-discounts', 'trash', 'https://example.test/ibd-discounts/' );
$r = run_hook( 'vance_retired_redirect', '/ibd-discounts/' );
check( 'row: an old page that is not published does not block the redirect', $r && 'https://example.test/gastro-discounts/' === $r->url );
unset( $GLOBALS['POSTS']['page']['ibd-discounts'] );
$GLOBALS['POSTS']['page']['gastro-discounts'] = $gd_page;

section( '6b. The existing retired rows still work' );
$r = run_hook( 'vance_retired_redirect', '/our-heritage/' );
check( 'existing: /our-heritage/ goes to the About Us permalink with 301', $r && 'https://example.test/about-us/' === $r->url && 301 === $r->status );
$r = run_hook( 'vance_retired_redirect', '/new-uk-campaign-launches-to-break-the-silence-around-digestive-symptoms/' );
check( 'existing: the Guts UK row goes to its article permalink', $r && 'https://example.test/guts-uk-launches-week-long-campaign-to-break-digestive-health-taboo/' === $r->url );
check( 'existing: an unknown top-level path is not redirected', null === run_hook( 'vance_retired_redirect', '/unknown-page/' ) );

section( '6c. The retired-page redirect also stays out of wp-admin and admin-ajax' );
$GLOBALS['IS_ADMIN'] = true;
$r = run_hook( 'vance_retired_redirect', '/ibd-discounts/' );
$GLOBALS['IS_ADMIN'] = false;
check( 'retired: nothing happens inside wp-admin', null === $r );
$GLOBALS['IS_AJAX'] = true;
$r = run_hook( 'vance_retired_redirect', '/ibd-discounts/' );
$GLOBALS['IS_AJAX'] = false;
check( 'retired: nothing happens on an admin-ajax request', null === $r );

/* ---- 7. REST (last: REST_REQUEST cannot be undefined once set) ------------------------------ */
section( '7. Neither redirect runs on a REST request (must be the last section)' );
define( 'REST_REQUEST', true );
check( 'rest: the scheme redirect does nothing on a REST request', null === run_hook( 'vance_discount_old_slug_redirect', '/ibd-discount/blue-badge/' ) );
check( 'rest: the retired-page redirect does nothing on a REST request', null === run_hook( 'vance_retired_redirect', '/ibd-discounts/' ) );

/* ---- result -------------------------------------------------------------------------------------------- */
if ( $GLOBALS['FAILS'] ) {
	echo count( $GLOBALS['FAILS'] ) . " FAILED of " . ( $GLOBALS['PASS'] + count( $GLOBALS['FAILS'] ) ) . ":\n";
	foreach ( $GLOBALS['FAILS'] as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "\nOK - {$GLOBALS['PASS']} checks passed.\n";
