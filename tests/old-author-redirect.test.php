<?php
/**
 * Tests for inc/retired-redirects.php: vance_old_author_redirect().
 * An author address that uses a retired user_nicename gets a 301 to the
 * current author archive of the user that holds the old slug in its meta.
 * Plain PHP, no WordPress. Run: cd tests; php old-author-redirect.test.php
 * Exits 1 when any check fails.
 */

define( 'ABSPATH', true );
$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';

/* ---- stubs ---------------------------------------------------------------- */
$GLOBALS['ACTIONS']         = array();
$GLOBALS['IS_AUTHOR']       = false;
$GLOBALS['QV']              = array();
$GLOBALS['META']            = array();
$GLOBALS['CURRENT']         = array();
$GLOBALS['AUTHOR_URLS']     = array();
$GLOBALS['GET_USERS_CALLS'] = array();
$GLOBALS['wp_rewrite']      = (object) array( 'pagination_base' => 'page' );

class WP_User {
	public $ID;
	public $user_nicename;
	public function __construct( $id, $nicename ) { $this->ID = $id; $this->user_nicename = $nicename; }
}

class Redirected extends Exception {
	public $url;
	public $status;
	public function __construct( $url, $status ) { parent::__construct( 'redirect' ); $this->url = $url; $this->status = $status; }
}
function add_action( $tag, $cb, $priority = 10 ) { $GLOBALS['ACTIONS'][] = array( 'tag' => $tag, 'cb' => $cb, 'priority' => $priority ); }
// The code under test must not depend on is_author(): it is false after set_404().
function is_author() { return $GLOBALS['IS_AUTHOR']; }
function get_query_var( $var ) { return $GLOBALS['QV'][ $var ] ?? ''; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function wp_unslash( $v ) { return stripslashes( $v ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function user_trailingslashit( $s, $type = '' ) { return trailingslashit( $s ); }
// Lower case, every run of characters outside a-z 0-9 becomes one hyphen, ends trimmed.
function sanitize_title( $title ) { return trim( preg_replace( '/[^a-z0-9-]+/', '-', strtolower( (string) $title ) ), '-' ); }
// A user whose CURRENT nicename is $value, or false.
function get_user_by( $field, $value ) {
	if ( 'slug' !== $field ) { return false; }
	return $GLOBALS['CURRENT'][ $value ] ?? false;
}
// Records every call. Returns the IDs stored under the meta key and value, capped at 'number'.
function get_users( $args ) {
	$GLOBALS['GET_USERS_CALLS'][] = $args;
	$ids = $GLOBALS['META'][ $args['meta_key'] ?? '' ][ $args['meta_value'] ?? '' ] ?? array();
	return array_slice( $ids, 0, $args['number'] ?? count( $ids ) );
}
function get_author_posts_url( $id ) { return $GLOBALS['AUTHOR_URLS'][ $id ] ?? ''; }
// Core: the default feed gives .../feed/, a named feed gives .../feed/<name>/.
function get_author_feed_link( $id, $feed = '' ) {
	return trailingslashit( get_author_posts_url( $id ) ) . 'feed/' . ( '' === $feed ? '' : $feed . '/' );
}
function wp_safe_redirect( $url, $status = 302 ) { throw new Redirected( $url, $status ); }

/* ---- load the code under test ------------------------------------------------ */
require $THEME . '/inc/retired-redirects.php';

/* ---- harness ---------------------------------------------------------------- */
$GLOBALS['PASS']  = 0;
$GLOBALS['FAILS'] = array();
function check( $label, $ok ) {
	if ( $ok ) { $GLOBALS['PASS']++; return; }
	$GLOBALS['FAILS'][] = $label;
}
function section( $t ) { echo "\n-- $t\n"; }
// Runs the author redirect with the given request path (null = no REQUEST_URI).
// Returns the Redirected exception, or null when the callback did not redirect.
function run_hook( $uri ) {
	if ( null === $uri ) { unset( $_SERVER['REQUEST_URI'] ); } else { $_SERVER['REQUEST_URI'] = $uri; }
	try {
		vance_old_author_redirect();
	} catch ( Redirected $r ) {
		return $r;
	}
	return null;
}

// Fixtures. user 7 used to be 'old-slug-example' and is now 'new-name'.
// User 9 holds 'shared-slug' as an OLD slug, while user 3 has it as its CURRENT slug.
// User 8 holds 'other-slug-example' under a different meta key, which must not match.
function reset_state() {
	$GLOBALS['IS_AUTHOR']       = false;
	$GLOBALS['QV']              = array();
	$GLOBALS['GET_USERS_CALLS'] = array();
	$GLOBALS['META'] = array(
		'_vance_old_nicename' => array(
			'old-slug-example' => array( 7 ),
			'shared-slug'      => array( 9 ),
		),
		'other_meta_key' => array(
			'other-slug-example' => array( 8 ),
		),
	);
	$GLOBALS['CURRENT'] = array(
		'shared-slug' => new WP_User( 3, 'shared-slug' ),
		'new-name'    => new WP_User( 7, 'new-name' ),
	);
	$GLOBALS['AUTHOR_URLS'] = array(
		3 => 'https://example.test/author/shared-slug/',
		7 => 'https://example.test/author/new-name/',
		8 => 'https://example.test/author/other-name/',
		9 => 'https://example.test/author/shared-name/',
	);
	$GLOBALS['wp_rewrite'] = (object) array( 'pagination_base' => 'page' );
}
// An author archive request for $slug, as WordPress sees it before any 404.
function arrange_author_archive( $slug ) {
	reset_state();
	$GLOBALS['IS_AUTHOR']         = true;
	$GLOBALS['QV']['author_name'] = $slug;
}
// The same request after WP::handle_404() called set_404(): is_author is false,
// the query vars are kept.
function arrange_after_404( $slug ) {
	arrange_author_archive( $slug );
	$GLOBALS['IS_AUTHOR'] = false;
}

/* ---- 1. the normal case ----------------------------------------------------------- */
section( '1. An old author slug gets a 301 to the current author archive' );
arrange_author_archive( 'old-slug-example' );
$r = run_hook( '/author/old-slug-example/' );
check( 'redirect: an old author slug is redirected', null !== $r );
check( 'redirect: the status is 301', $r && 301 === $r->status );
check( 'redirect: the target is the author archive of the user who holds the old slug', $r && 'https://example.test/author/new-name/' === $r->url );

/* ---- 2. query string ----------------------------------------------------------------- */
section( '2. The query string is kept on the target' );
arrange_author_archive( 'old-slug-example' );
$r = run_hook( '/author/old-slug-example/?utm_source=x&page=2' );
check( 'query: the query string is appended to the target', $r && 'https://example.test/author/new-name/?utm_source=x&page=2' === $r->url );

/* ---- 3. the user lookup ------------------------------------------------------------------ */
section( '3. The user lookup asks for one ID on the right meta key and value' );
arrange_author_archive( 'old-slug-example' );
run_hook( '/author/old-slug-example/' );
$calls = $GLOBALS['GET_USERS_CALLS'];
check( 'lookup: get_users() is called exactly once', 1 === count( $calls ) );
check( 'lookup: the meta key is _vance_old_nicename', 1 === count( $calls ) && '_vance_old_nicename' === $calls[0]['meta_key'] );
check( 'lookup: the meta value is the sanitised slug', 1 === count( $calls ) && 'old-slug-example' === $calls[0]['meta_value'] );
check( 'lookup: exactly one user is asked for', 1 === count( $calls ) && 1 === $calls[0]['number'] );
check( 'lookup: only the ID field is asked for', 1 === count( $calls ) && 'ID' === $calls[0]['fields'] );

/* ---- 4. sanitising the slug before the lookup ---------------------------------------------- */
section( '4. The slug is sanitised before the lookup' );
arrange_author_archive( 'Old Slug Example!' );
$r = run_hook( '/author/old-slug-example/' );
check( 'sanitise: a slug with capitals, spaces and punctuation still redirects', $r && 'https://example.test/author/new-name/' === $r->url );
$calls = $GLOBALS['GET_USERS_CALLS'];
check( 'sanitise: the lookup value is the sanitised slug', 1 === count( $calls ) && 'old-slug-example' === $calls[0]['meta_value'] );

arrange_author_archive( 'OLD-SLUG-EXAMPLE' );
$r = run_hook( '/author/old-slug-example/' );
check( 'sanitise: an upper case slug still redirects', $r && 'https://example.test/author/new-name/' === $r->url );

/* ---- 5. no author_name, and the state after set_404() --------------------------------------- */
section( '5. author_name decides, not is_author()' );
reset_state();
$GLOBALS['IS_AUTHOR'] = true;
$r = run_hook( '/some-page/' );
check( 'no author_name: a request with no author_name query var is not redirected, even with is_author true', null === $r );
check( 'no author_name: no user lookup runs', 0 === count( $GLOBALS['GET_USERS_CALLS'] ) );

arrange_after_404( 'old-slug-example' );
$r = run_hook( '/author/old-slug-example/' );
check( 'after 404: an old slug is still redirected when set_404() has cleared is_author', $r && 'https://example.test/author/new-name/' === $r->url );

/* ---- 6. a slug that is some user's CURRENT nicename ------------------------------------------- */
section( '6. Nothing happens when the slug is a current nicename' );
arrange_author_archive( 'shared-slug' );
$r = run_hook( '/author/shared-slug/' );
check( 'current slug: a current slug that is also another user old slug is not redirected (no loop)', null === $r );
check( 'current slug: no user lookup runs', 0 === count( $GLOBALS['GET_USERS_CALLS'] ) );

arrange_after_404( 'shared-slug' );
$GLOBALS['QV']['paged'] = 99;
$r = run_hook( '/author/shared-slug/page/99/' );
check( 'current slug: a 404 page of a current slug is not sent to the user who holds it as an old slug', null === $r );

arrange_author_archive( 'new-name' );
$r = run_hook( '/author/new-name/' );
check( 'current slug: a current slug with no old-slug match is not redirected', null === $r );

/* ---- 7. empty author_name ---------------------------------------------------------------------- */
section( '7. Nothing happens when author_name is empty after sanitising' );
arrange_author_archive( '' );
$r = run_hook( '/author/' );
check( 'empty: an empty author_name is not redirected', null === $r );
check( 'empty: no user lookup runs for an empty author_name', 0 === count( $GLOBALS['GET_USERS_CALLS'] ) );

arrange_author_archive( '!!!' );
$r = run_hook( '/author/!!!/' );
check( 'empty: an author_name that sanitises to empty is not redirected', null === $r );
check( 'empty: no user lookup runs for an author_name that sanitises to empty', 0 === count( $GLOBALS['GET_USERS_CALLS'] ) );

/* ---- 8. no user holds the slug ----------------------------------------------------------------- */
section( '8. Nothing happens when no user holds the slug' );
arrange_author_archive( 'no-such-slug' );
$r = run_hook( '/author/no-such-slug/' );
check( 'no match: a slug no user holds is not redirected', null === $r );
check( 'no match: the lookup ran once', 1 === count( $GLOBALS['GET_USERS_CALLS'] ) );

arrange_author_archive( 'other-slug-example' );
$r = run_hook( '/author/other-slug-example/' );
check( 'no match: a slug held under a different meta key is not redirected', null === $r );

/* ---- 9. page number ---------------------------------------------------------------------------- */
section( '9. The page number is kept' );
arrange_after_404( 'old-slug-example' );
$GLOBALS['QV']['paged'] = 2;
$r = run_hook( '/author/old-slug-example/page/2/' );
check( 'paged: page 2 of an old slug goes to page 2 of the new archive', $r && 'https://example.test/author/new-name/page/2/' === $r->url );
check( 'paged: the status is 301', $r && 301 === $r->status );

arrange_after_404( 'old-slug-example' );
$GLOBALS['QV']['paged'] = 2;
$r = run_hook( '/author/old-slug-example/page/2/?utm_source=x' );
check( 'paged: the query string is kept after the page number', $r && 'https://example.test/author/new-name/page/2/?utm_source=x' === $r->url );

arrange_author_archive( 'old-slug-example' );
$GLOBALS['QV']['paged'] = 1;
$r = run_hook( '/author/old-slug-example/' );
check( 'paged: page 1 goes to the bare archive, not /page/1/', $r && 'https://example.test/author/new-name/' === $r->url );

arrange_after_404( 'old-slug-example' );
$GLOBALS['QV']['paged'] = 3;
$GLOBALS['wp_rewrite']  = (object) array( 'pagination_base' => 'seite' );
$r = run_hook( '/author/old-slug-example/seite/3/' );
check( 'paged: the site pagination base is used', $r && 'https://example.test/author/new-name/seite/3/' === $r->url );

arrange_after_404( 'old-slug-example' );
$GLOBALS['QV']['paged'] = 2;
$GLOBALS['wp_rewrite']  = (object) array( 'pagination_base' => '' );
$r = run_hook( '/author/old-slug-example/page/2/' );
check( 'paged: an empty pagination base falls back to page', $r && 'https://example.test/author/new-name/page/2/' === $r->url );

/* ---- 10. feed ---------------------------------------------------------------------------------- */
section( '10. The feed is kept' );
arrange_after_404( 'old-slug-example' );
$GLOBALS['QV']['feed'] = 'feed';
$r = run_hook( '/author/old-slug-example/feed/' );
check( 'feed: the default feed goes to the new default feed', $r && 'https://example.test/author/new-name/feed/' === $r->url );

arrange_after_404( 'old-slug-example' );
$GLOBALS['QV']['feed'] = 'rss2';
$r = run_hook( '/author/old-slug-example/feed/rss2/' );
check( 'feed: a named feed keeps its name', $r && 'https://example.test/author/new-name/feed/rss2/' === $r->url );

arrange_after_404( 'old-slug-example' );
$GLOBALS['QV']['feed']  = 'feed';
$GLOBALS['QV']['paged'] = 2;
$r = run_hook( '/author/old-slug-example/feed/' );
check( 'feed: a feed with a page number goes to the feed', $r && 'https://example.test/author/new-name/feed/' === $r->url );

/* ---- 11. registration and constant ------------------------------------------------------------ */
section( '11. The hook and the meta key constant' );
check( 'hook: vance_old_author_redirect is on template_redirect at priority 1', in_array( array( 'tag' => 'template_redirect', 'cb' => 'vance_old_author_redirect', 'priority' => 1 ), $GLOBALS['ACTIONS'], true ) );
check( 'constant: VANCE_OLD_NICENAME_META is _vance_old_nicename', '_vance_old_nicename' === VANCE_OLD_NICENAME_META );

/* ---- result -------------------------------------------------------------------------------------------- */
if ( $GLOBALS['FAILS'] ) {
	echo count( $GLOBALS['FAILS'] ) . " FAILED of " . ( $GLOBALS['PASS'] + count( $GLOBALS['FAILS'] ) ) . ":\n";
	foreach ( $GLOBALS['FAILS'] as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "\nOK - {$GLOBALS['PASS']} checks passed.\n";
