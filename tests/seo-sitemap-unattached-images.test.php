<?php
/**
 * inc/seo-sitemap-unattached-images.php - vance_sitemap_skip_unattached_image(), and its
 * add_filter() call on jetpack_sitemap_image_skip_post.
 *
 * Same shape as the other suites in this directory: hand-written WP stubs, no
 * WordPress, no database. Each test sets what it needs, so no test relies on a previous one.
 */

define( 'ABSPATH', true );

$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';

/* ---- WordPress stubs --------------------------------------------------- */

$STUB_FILTERS = array();  // every add_filter() call, in order

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	global $STUB_FILTERS;
	$STUB_FILTERS[] = array( 'tag' => $tag, 'callback' => $callback, 'priority' => $priority, 'args' => $accepted_args );
}

$STUB_POSTS = array();    // id => stdClass with post_type and post_status; an id not listed has no post
$STUB_GET_POST_CALLS = 0; // how many times the code under test looked up a parent

function get_post( $id ) {
	global $STUB_POSTS, $STUB_GET_POST_CALLS;
	$STUB_GET_POST_CALLS++;
	return isset( $STUB_POSTS[ $id ] ) ? $STUB_POSTS[ $id ] : null;
}

$STUB_NON_VIEWABLE_TYPES = array( 'vance_secret' ); // post types with no public page; every other type is viewable

// The source calls is_post_type_viewable() only when function_exists() says it exists. This stub
// defines it for the whole process, so every check below takes that path.
function is_post_type_viewable( $type ) {
	global $STUB_NON_VIEWABLE_TYPES;
	return ! in_array( $type, $STUB_NON_VIEWABLE_TYPES, true );
}

function stub_post( $post_type, $post_status ) {
	$post = new stdClass();
	$post->post_type = $post_type;
	$post->post_status = $post_status;
	return $post;
}

$STUB_POSTS[1]  = stub_post( 'post', 'publish' );
$STUB_POSTS[5]  = stub_post( 'post', 'publish' );
$STUB_POSTS[42] = stub_post( 'post', 'publish' );

require_once $THEME . '/inc/seo-sitemap-unattached-images.php';

/* ---- the runner --------------------------------------------------------- */
$PASS = 0; $FAIL = array();

function expect_same( $label, $expected, $actual ) {
	global $PASS, $FAIL;
	if ( $expected === $actual ) { $PASS++; return; }
	$FAIL[] = $label . "\n      expected: " . var_export( $expected, true ) . "\n      actual:   " . var_export( $actual, true );
}

function section( $t ) { echo "\n-- $t\n"; }


/* ===================================================================== */
section( '1. an image with post_parent 0 is skipped' );
/* ===================================================================== */

$image = new stdClass();
$image->post_parent = 0;
expect_same( '1a  returns true for an image with no parent post', true, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '2. an image attached to a post is not skipped' );
/* ===================================================================== */

$image = new stdClass();
$image->post_parent = 42;
expect_same( '2a  returns false for an image whose parent is post 42', false, vance_sitemap_skip_unattached_image( false, $image ) );

$image = new stdClass();
$image->post_parent = 1;
expect_same( '2b  returns false for the smallest real parent id, 1', false, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '3. an earlier callback that already skipped stays skipped' );
/* ===================================================================== */

$image = new stdClass();
$image->post_parent = 42;
expect_same( '3a  returns true when $skip is already true, even for an attached image', true, vance_sitemap_skip_unattached_image( true, $image ) );


/* ===================================================================== */
section( '4. no post object: the earlier value is returned unchanged' );
/* ===================================================================== */

expect_same( '4a  returns false for a null post when $skip is false', false, vance_sitemap_skip_unattached_image( false, null ) );
expect_same( '4b  returns true for a null post when $skip is already true', true, vance_sitemap_skip_unattached_image( true, null ) );
expect_same( '4c  returns false when the post argument is left out', false, vance_sitemap_skip_unattached_image( false ) );
expect_same( '4d  returns false for a string post, not treated as a parent', false, vance_sitemap_skip_unattached_image( false, 'abc' ) );
expect_same( '4e  returns false for the integer 0 post, not read as a parent id of 0', false, vance_sitemap_skip_unattached_image( false, 0 ) );


/* ===================================================================== */
section( '5. an object with no post_parent value: the earlier value is returned unchanged' );
/* ===================================================================== */

expect_same( '5a  returns false for an object with no post_parent property', false, vance_sitemap_skip_unattached_image( false, new stdClass() ) );

$image = new stdClass();
$image->post_parent = null;
expect_same( '5b  returns false for an object whose post_parent is null', false, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '6. parent given as a string' );
/* ===================================================================== */

$image = new stdClass();
$image->post_parent = '0';
expect_same( '6a  returns true for the string parent "0"', true, vance_sitemap_skip_unattached_image( false, $image ) );

$image = new stdClass();
$image->post_parent = '5';
expect_same( '6b  returns false for the string parent "5"', false, vance_sitemap_skip_unattached_image( false, $image ) );

$image = new stdClass();
$image->post_parent = -1;
expect_same( '6c  returns true for a negative parent -1: no post has that id, so it reads as a deleted parent', true, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '7. the filter is registered where the file says it is' );
/* ===================================================================== */

expect_same(
	'7a  registers vance_sitemap_skip_unattached_image on jetpack_sitemap_image_skip_post at priority 10 with 2 accepted args, and nothing else',
	array( array( 'tag' => 'jetpack_sitemap_image_skip_post', 'callback' => 'vance_sitemap_skip_unattached_image', 'priority' => 10, 'args' => 2 ) ),
	$STUB_FILTERS
);


/* ===================================================================== */
section( '8. a parent that was deleted skips the image' );
/* ===================================================================== */

$image = new stdClass();
$image->post_parent = 99;  // no entry for 99 in $STUB_POSTS, so get_post() returns null
expect_same( '8a  returns true when the parent post id has no post (deleted)', true, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '9. a parent that is an attachment skips the image' );
/* ===================================================================== */

$STUB_POSTS[77] = stub_post( 'attachment', 'inherit' );
$image = new stdClass();
$image->post_parent = 77;
expect_same( '9a  returns true when the parent is an attachment with status inherit', true, vance_sitemap_skip_unattached_image( false, $image ) );

$STUB_POSTS[78] = stub_post( 'attachment', 'publish' );
$image = new stdClass();
$image->post_parent = 78;
expect_same( '9b  returns true when the parent is an attachment even if its status is publish', true, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '10. a parent whose status is not publish skips the image' );
/* ===================================================================== */

$STUB_POSTS[201] = stub_post( 'post', 'draft' );
$image = new stdClass();
$image->post_parent = 201;
expect_same( '10a  returns true when the parent post status is draft', true, vance_sitemap_skip_unattached_image( false, $image ) );

$STUB_POSTS[202] = stub_post( 'post', 'private' );
$image = new stdClass();
$image->post_parent = 202;
expect_same( '10b  returns true when the parent post status is private', true, vance_sitemap_skip_unattached_image( false, $image ) );

$STUB_POSTS[203] = stub_post( 'post', 'trash' );
$image = new stdClass();
$image->post_parent = 203;
expect_same( '10c  returns true when the parent post status is trash', true, vance_sitemap_skip_unattached_image( false, $image ) );

$STUB_POSTS[204] = stub_post( 'post', 'pending' );
$image = new stdClass();
$image->post_parent = 204;
expect_same( '10d  returns true when the parent post status is pending', true, vance_sitemap_skip_unattached_image( false, $image ) );

$STUB_POSTS[205] = stub_post( 'post', 'future' );
$image = new stdClass();
$image->post_parent = 205;
expect_same( '10e  returns true when the parent post status is future (scheduled)', true, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '11. a published page or post parent does not skip the image' );
/* ===================================================================== */

$STUB_POSTS[301] = stub_post( 'page', 'publish' );
$image = new stdClass();
$image->post_parent = 301;
expect_same( '11a  returns false when the parent is a published page', false, vance_sitemap_skip_unattached_image( false, $image ) );

$STUB_POSTS[302] = stub_post( 'post', 'publish' );
$image = new stdClass();
$image->post_parent = 302;
expect_same( '11b  returns false when the parent is a published post', false, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '12. an earlier skip returns true without looking up the parent' );
/* ===================================================================== */

$STUB_POSTS[401] = stub_post( 'post', 'publish' );
$image = new stdClass();
$image->post_parent = 401;
$STUB_GET_POST_CALLS = 0;
expect_same( '12a  returns true when $skip is already true for a published parent', true, vance_sitemap_skip_unattached_image( true, $image ) );
expect_same( '12b  does not call get_post() when $skip is already true', 0, $STUB_GET_POST_CALLS );


/* ===================================================================== */
section( '13. a parent id given as a numeric string is looked up' );
/* ===================================================================== */

$image = new stdClass();
$image->post_parent = '301';  // published page with id 301
expect_same( '13a  returns false for the numeric-string parent "301" (published page)', false, vance_sitemap_skip_unattached_image( false, $image ) );

$STUB_POSTS[303] = stub_post( 'post', 'draft' );
$image = new stdClass();
$image->post_parent = '303';  // draft post with id 303
expect_same( '13b  returns true for the numeric-string parent "303" (draft post), so the string is resolved', true, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '14. a parent whose post type has no public page skips the image' );
/* ===================================================================== */

// The fallback for when is_post_type_viewable() does not exist is NOT tested. Once the stub
// above is defined, function_exists() is true for the whole process. Faking its absence would
// need a second PHP process, so that branch is left untested on purpose.

$STUB_POSTS[501] = stub_post( 'vance_secret', 'publish' );
$image = new stdClass();
$image->post_parent = 501;
expect_same( '14a  returns true when a published parent has a post type with no public page', true, vance_sitemap_skip_unattached_image( false, $image ) );

$STUB_POSTS[502] = stub_post( 'vance_recipe', 'publish' );
$image = new stdClass();
$image->post_parent = 502;
expect_same( '14b  returns false when a published parent has the viewable custom type vance_recipe', false, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '15. a parent object missing post_type or post_status skips the image' );
/* ===================================================================== */

$parent_without_type = new stdClass();
$parent_without_type->post_status = 'publish';
$STUB_POSTS[503] = $parent_without_type;
$image = new stdClass();
$image->post_parent = 503;
expect_same( '15a  returns true for a published-looking parent with no post_type property', true, vance_sitemap_skip_unattached_image( false, $image ) );

$parent_without_status = new stdClass();
$parent_without_status->post_type = 'post';
$STUB_POSTS[504] = $parent_without_status;
$image = new stdClass();
$image->post_parent = 504;
expect_same( '15b  returns true for a post-type parent with no post_status property', true, vance_sitemap_skip_unattached_image( false, $image ) );

$STUB_POSTS[505] = stub_post( 'revision', 'inherit' );
$image = new stdClass();
$image->post_parent = 505;
expect_same( '15c  returns true for a non-attachment parent (revision) whose status is inherit', true, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
echo "\n";
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK - $PASS checks passed.\n";
