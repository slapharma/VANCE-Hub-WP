<?php
/**
 * Tests for inc/seo-archive-robots.php: which URLs get noindex, and that the core
 * wp_robots filter and the two AIOSEO filters agree on every case.
 *
 * Plain PHP. Nothing here loads WordPress. The WordPress functions the file calls
 * are stubbed below, and the context (tag, date, author, page, taxonomy, queried
 * object) is set by hand before each case. add_filter() records each call, so the
 * registrations can be checked too.
 *
 * WHAT IS COVERED
 *   1  registrations: wp_robots at priority 20, aioseo_robots_meta twice
 *   2  core filter, noindex cases: tag, date, author with no bio (empty, whitespace,
 *      tags-only), placeholder page with empty or whitespace content, undescribed
 *      recipe term in each of the two recipe taxonomies
 *   3  core filter, unchanged cases: author with a bio, written placeholder page,
 *      page not on the list, post with a placeholder slug, described recipe term,
 *      term in another taxonomy, normal post, front page, non-array input
 *   4  existing directives (max-image-preview) survive, and follow is set on noindex
 *   5  the two AIOSEO filters give the same answer as the core filter for every case
 *   6  the placeholder list holds its eleven slugs
 *
 * Run: cd tests; php seo-archive-robots.test.php   (exits 1 when any check fails)
 */

define( 'ABSPATH', __DIR__ );

$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';

set_error_handler( function ( $no, $str, $file, $line ) {
	if ( ! ( error_reporting() & $no ) ) {
		return false;
	}
	throw new ErrorException( $str, 0, $no, $file, $line );
} );

/* ---- WordPress classes the file type-checks against ------------------------ */

class WP_Post {
	public $post_type    = 'post';
	public $post_name    = '';
	public $post_content = '';
}
class WP_User {
	public $description = '';
}
class WP_Term {
	public $taxonomy    = '';
	public $description = '';
}

/* ---- state the stubs read; ctx_set() replaces it before every case --------- */

$GLOBALS['CTX']     = array();
$GLOBALS['FILTERS'] = array(); // each add_filter() call: array( tag, callback, priority ).

/**
 * Sets what the request is. Anything not named in $flags is false, and $queried is
 * what get_queried_object() returns. No flags and no object is a normal post or the
 * front page as far as this file is concerned.
 */
function ctx_set( array $flags = array(), $queried = null ) {
	$GLOBALS['CTX'] = array_merge(
		array( 'tag' => false, 'date' => false, 'author' => false, 'page' => false, 'tax' => '' ),
		$flags
	);
	$GLOBALS['CTX']['queried'] = $queried;
}

/* ---- WordPress stubs ------------------------------------------------------- */

function is_tag() {
	return $GLOBALS['CTX']['tag'];
}
function is_date() {
	return $GLOBALS['CTX']['date'];
}
function is_author() {
	return $GLOBALS['CTX']['author'];
}
function is_page( $page = '' ) {
	return $GLOBALS['CTX']['page'];
}
function is_tax( $taxonomy = '' ) {
	$current = $GLOBALS['CTX']['tax'];
	if ( '' === $current ) {
		return false;
	}
	if ( is_array( $taxonomy ) ) {
		return in_array( $current, $taxonomy, true );
	}
	return $current === $taxonomy;
}
function get_queried_object() {
	return $GLOBALS['CTX']['queried'];
}
// Real wp_strip_all_tags() also collapses whitespace; for these tests strip + trim is the same.
function wp_strip_all_tags( $text, $remove_breaks = false ) {
	return trim( strip_tags( (string) $text ) );
}
function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['FILTERS'][] = array( $tag, $callback, $priority );
	return true;
}

require_once $THEME . '/inc/seo-archive-robots.php';

/* ---- fixtures -------------------------------------------------------------- */

function user_with_bio( $bio ) {
	$user              = new WP_User();
	$user->description = $bio;
	return $user;
}
function page_named( $slug, $content ) {
	$page               = new WP_Post();
	$page->post_type    = 'page';
	$page->post_name    = $slug;
	$page->post_content = $content;
	return $page;
}
function post_named( $slug, $content ) {
	$post               = new WP_Post();
	$post->post_type    = 'post';
	$post->post_name    = $slug;
	$post->post_content = $content;
	return $post;
}
function term_in( $taxonomy, $description ) {
	$term              = new WP_Term();
	$term->taxonomy    = $taxonomy;
	$term->description = $description;
	return $term;
}
/** Input the core filter normally receives: index on, plus WordPress's image preview directive. */
function core_input() {
	return array( 'index' => true, 'max-image-preview' => 'large' );
}
/** True when the core filter sets noindex to true for this input in the current context. */
function core_says_noindex( array $input ) {
	$out = vance_noindex_core_robots( $input );
	return true === ( $out['noindex'] ?? null );
}
/** True when both AIOSEO filters, run in their real order, set noindex to 'noindex'. */
function aioseo_says_noindex( array $input ) {
	$out = vance_noindex_unwritten_urls( vance_noindex_thin_archives( $input ) );
	return 'noindex' === ( $out['noindex'] ?? null );
}
/** True when exactly one add_filter() call matches tag, callback and priority. */
function filter_registered( $tag, $callback, $priority ) {
	$hits = array_filter(
		$GLOBALS['FILTERS'],
		function ( $f ) use ( $tag, $callback, $priority ) {
			return $f[0] === $tag && $f[1] === $callback && $f[2] === $priority;
		}
	);
	return 1 === count( $hits );
}

/* ---- harness --------------------------------------------------------------- */

$PASS = 0; $FAIL = array();
function check( $label, $cond ) {
	global $PASS, $FAIL;
	if ( $cond ) { $PASS++; return; }
	$FAIL[] = $label;
}
function section( $t ) { echo "\n-- $t\n"; }

/* ===================================================================== */

section( '1 registrations' );
check( 'wp_robots: core filter is registered at priority 20', filter_registered( 'wp_robots', 'vance_noindex_core_robots', 20 ) );
check( 'aioseo_robots_meta: thin-archive filter is registered at priority 10', filter_registered( 'aioseo_robots_meta', 'vance_noindex_thin_archives', 10 ) );
check( 'aioseo_robots_meta: unwritten-URL filter is registered at priority 10', filter_registered( 'aioseo_robots_meta', 'vance_noindex_unwritten_urls', 10 ) );

section( '2 core filter: noindex cases' );

ctx_set( array( 'tag' => true ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: tag archive gets noindex true', true === ( $out['noindex'] ?? null ) );
check( 'core: tag archive gets follow true', true === ( $out['follow'] ?? null ) );
check( 'core: tag archive drops the index key', ! array_key_exists( 'index', $out ) );

ctx_set( array( 'date' => true ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: date archive gets noindex true', true === ( $out['noindex'] ?? null ) );
check( 'core: date archive drops the index key', ! array_key_exists( 'index', $out ) );

ctx_set( array( 'author' => true ), user_with_bio( '' ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: author with an empty bio gets noindex true', true === ( $out['noindex'] ?? null ) );
check( 'core: author with an empty bio drops the index key', ! array_key_exists( 'index', $out ) );

ctx_set( array( 'author' => true ), user_with_bio( "  \n\t  " ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: author with a whitespace-only bio gets noindex true', true === ( $out['noindex'] ?? null ) );

ctx_set( array( 'author' => true ), user_with_bio( '<p></p><br />' ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: author with a tags-only bio gets noindex true', true === ( $out['noindex'] ?? null ) );

ctx_set( array( 'page' => true ), page_named( 'contribute', '' ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: unwritten placeholder page (empty content) gets noindex true', true === ( $out['noindex'] ?? null ) );
check( 'core: unwritten placeholder page drops the index key', ! array_key_exists( 'index', $out ) );

ctx_set( array( 'page' => true ), page_named( 'register-as-a-practitioner', "  \n " ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: placeholder page with whitespace-only content gets noindex true', true === ( $out['noindex'] ?? null ) );

ctx_set( array( 'tax' => 'vance_recipe_cat' ), term_in( 'vance_recipe_cat', '' ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: undescribed vance_recipe_cat term gets noindex true', true === ( $out['noindex'] ?? null ) );

ctx_set( array( 'tax' => 'vance_recipe_tag' ), term_in( 'vance_recipe_tag', '' ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: undescribed vance_recipe_tag term gets noindex true', true === ( $out['noindex'] ?? null ) );

ctx_set( array( 'tax' => 'vance_recipe_tag' ), term_in( 'vance_recipe_tag', '   ' ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: vance_recipe_tag term with a whitespace-only description gets noindex true', true === ( $out['noindex'] ?? null ) );

section( '3 core filter: unchanged cases' );

$in = core_input();
ctx_set( array( 'author' => true ), user_with_bio( 'Dr Jane Smith, consultant gastroenterologist.' ) );
check( 'core: author with a real bio is returned unchanged', $in === vance_noindex_core_robots( $in ) );

$in = core_input();
ctx_set( array( 'page' => true ), page_named( 'contribute', '<p>Write to the editor about your story.</p>' ) );
check( 'core: written placeholder page is returned unchanged', $in === vance_noindex_core_robots( $in ) );

$in = core_input();
ctx_set( array( 'page' => true ), page_named( 'about-us', '' ) );
check( 'core: empty page not on the placeholder list is returned unchanged', $in === vance_noindex_core_robots( $in ) );

$in = core_input();
ctx_set( array( 'page' => true ), post_named( 'contribute', '' ) );
check( 'core: empty post (not a page) with a placeholder slug is returned unchanged', $in === vance_noindex_core_robots( $in ) );

$in = core_input();
ctx_set( array( 'tax' => 'vance_recipe_cat' ), term_in( 'vance_recipe_cat', 'Gluten-free recipes for a sensitive gut.' ) );
check( 'core: described recipe category term is returned unchanged', $in === vance_noindex_core_robots( $in ) );

$in = core_input();
ctx_set( array( 'tax' => 'vance_recipe_tag' ), term_in( 'vance_recipe_tag', 'Low-FODMAP recipes.' ) );
check( 'core: described recipe tag term is returned unchanged', $in === vance_noindex_core_robots( $in ) );

$in = core_input();
ctx_set( array( 'tax' => 'category' ), term_in( 'category', '' ) );
check( 'core: undescribed term in another taxonomy (category) is returned unchanged', $in === vance_noindex_core_robots( $in ) );

$in = core_input();
ctx_set( array( 'tax' => 'post_tag' ), term_in( 'post_tag', '' ) );
check( 'core: undescribed term in post_tag is returned unchanged', $in === vance_noindex_core_robots( $in ) );

$in = core_input();
ctx_set( array(), post_named( 'a-normal-article', '<p>Body copy.</p>' ) );
check( 'core: a normal single post is returned unchanged', $in === vance_noindex_core_robots( $in ) );

$in = core_input();
ctx_set();
check( 'core: the front page (nothing queried) is returned unchanged', $in === vance_noindex_core_robots( $in ) );

ctx_set( array( 'tag' => true ) );
check( 'core: a string input is returned as it was', 'not-an-array' === vance_noindex_core_robots( 'not-an-array' ) );
check( 'core: a null input is returned as null', null === vance_noindex_core_robots( null ) );

section( '4 existing directives survive' );

ctx_set( array( 'tag' => true ) );
$out = vance_noindex_core_robots( core_input() );
check( 'core: max-image-preview survives on a noindexed tag archive', 'large' === ( $out['max-image-preview'] ?? null ) );

$in = array( 'max-image-preview' => 'large' );
ctx_set();
check( 'core: max-image-preview is kept on an unchanged front page', 'large' === vance_noindex_core_robots( $in )['max-image-preview'] );

section( '5 AIOSEO filters agree with the core filter' );

ctx_set( array( 'tag' => true ) );
check( 'agree (noindex): tag archive, core and AIOSEO both say noindex', core_says_noindex( array() ) && aioseo_says_noindex( array() ) );

ctx_set( array( 'date' => true ) );
check( 'agree (noindex): date archive, core and AIOSEO both say noindex', core_says_noindex( array() ) && aioseo_says_noindex( array() ) );

ctx_set( array( 'author' => true ), user_with_bio( '' ) );
check( 'agree (noindex): author with empty bio, core and AIOSEO both say noindex', core_says_noindex( array() ) && aioseo_says_noindex( array() ) );

ctx_set( array( 'author' => true ), user_with_bio( "  \n\t  " ) );
check( 'agree (noindex): author with whitespace bio, core and AIOSEO both say noindex', core_says_noindex( array() ) && aioseo_says_noindex( array() ) );

ctx_set( array( 'author' => true ), user_with_bio( '<p></p><br />' ) );
check( 'agree (noindex): author with tags-only bio, core and AIOSEO both say noindex', core_says_noindex( array() ) && aioseo_says_noindex( array() ) );

ctx_set( array( 'page' => true ), page_named( 'contribute', '' ) );
check( 'agree (noindex): empty placeholder page, core and AIOSEO both say noindex', core_says_noindex( array() ) && aioseo_says_noindex( array() ) );

ctx_set( array( 'page' => true ), page_named( 'register-as-a-practitioner', "  \n " ) );
check( 'agree (noindex): whitespace placeholder page, core and AIOSEO both say noindex', core_says_noindex( array() ) && aioseo_says_noindex( array() ) );

ctx_set( array( 'tax' => 'vance_recipe_cat' ), term_in( 'vance_recipe_cat', '' ) );
check( 'agree (noindex): undescribed vance_recipe_cat term, core and AIOSEO both say noindex', core_says_noindex( array() ) && aioseo_says_noindex( array() ) );

ctx_set( array( 'tax' => 'vance_recipe_tag' ), term_in( 'vance_recipe_tag', '' ) );
check( 'agree (noindex): undescribed vance_recipe_tag term, core and AIOSEO both say noindex', core_says_noindex( array() ) && aioseo_says_noindex( array() ) );

ctx_set( array( 'author' => true ), user_with_bio( 'Dr Jane Smith, consultant gastroenterologist.' ) );
check( 'agree (index): author with a real bio, core and AIOSEO both say index', ! core_says_noindex( array() ) && ! aioseo_says_noindex( array() ) );

ctx_set( array( 'page' => true ), page_named( 'contribute', '<p>Write to the editor about your story.</p>' ) );
check( 'agree (index): written placeholder page, core and AIOSEO both say index', ! core_says_noindex( array() ) && ! aioseo_says_noindex( array() ) );

ctx_set( array( 'page' => true ), page_named( 'about-us', '' ) );
check( 'agree (index): empty page not on the list, core and AIOSEO both say index', ! core_says_noindex( array() ) && ! aioseo_says_noindex( array() ) );

ctx_set( array( 'page' => true ), post_named( 'contribute', '' ) );
check( 'agree (index): empty post with a placeholder slug, core and AIOSEO both say index', ! core_says_noindex( array() ) && ! aioseo_says_noindex( array() ) );

ctx_set( array( 'tax' => 'vance_recipe_cat' ), term_in( 'vance_recipe_cat', 'Gluten-free recipes for a sensitive gut.' ) );
check( 'agree (index): described recipe term, core and AIOSEO both say index', ! core_says_noindex( array() ) && ! aioseo_says_noindex( array() ) );

ctx_set( array( 'tax' => 'category' ), term_in( 'category', '' ) );
check( 'agree (index): undescribed category term, core and AIOSEO both say index', ! core_says_noindex( array() ) && ! aioseo_says_noindex( array() ) );

ctx_set( array(), post_named( 'a-normal-article', '<p>Body copy.</p>' ) );
check( 'agree (index): normal single post, core and AIOSEO both say index', ! core_says_noindex( array() ) && ! aioseo_says_noindex( array() ) );

ctx_set();
check( 'agree (index): front page, core and AIOSEO both say index', ! core_says_noindex( array() ) && ! aioseo_says_noindex( array() ) );

ctx_set( array( 'page' => true ), page_named( 'contribute', '' ) );
$aio_in = array( 'max-image-preview' => 'large' );
$aio_out = vance_noindex_unwritten_urls( vance_noindex_thin_archives( $aio_in ) );
check( 'AIOSEO: max-image-preview survives the noindex it adds', 'large' === ( $aio_out['max-image-preview'] ?? null ) && 'noindex' === ( $aio_out['noindex'] ?? null ) );

ctx_set( array( 'tag' => true ) );
check( 'AIOSEO: a non-array input to the thin-archive filter is returned as it was', 'x' === vance_noindex_thin_archives( 'x' ) );

ctx_set( array( 'page' => true ), page_named( 'contribute', '' ) );
check( 'AIOSEO: a non-array input to the unwritten-URL filter is returned as it was', 'x' === vance_noindex_unwritten_urls( 'x' ) );

section( '6 placeholder list' );
check( 'the placeholder list holds exactly eleven slugs', 11 === count( vance_placeholder_pages() ) );
check( 'the placeholder list names /contribute/', in_array( 'contribute', vance_placeholder_pages(), true ) );
check( 'the placeholder list names /register-as-a-practitioner/', in_array( 'register-as-a-practitioner', vance_placeholder_pages(), true ) );

/* ===================================================================== */
echo "\n";
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK - $PASS checks passed.\n";
