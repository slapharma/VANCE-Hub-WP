<?php
/**
 * inc/seo-sitemap-unattached-images.php — vance_sitemap_skip_unattached_image(), and its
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
expect_same( '6c  returns false for a negative parent; only exactly 0 skips', false, vance_sitemap_skip_unattached_image( false, $image ) );


/* ===================================================================== */
section( '7. the filter is registered where the file says it is' );
/* ===================================================================== */

expect_same(
	'7a  registers vance_sitemap_skip_unattached_image on jetpack_sitemap_image_skip_post at priority 10 with 2 accepted args, and nothing else',
	array( array( 'tag' => 'jetpack_sitemap_image_skip_post', 'callback' => 'vance_sitemap_skip_unattached_image', 'priority' => 10, 'args' => 2 ) ),
	$STUB_FILTERS
);


/* ===================================================================== */
echo "\n";
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK - $PASS checks passed.\n";
