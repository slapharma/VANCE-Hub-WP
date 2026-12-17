<?php
/**
 * inc/seo-title-override.php — vance_seo_title_override(), the per-post hand-written
 * search title read from the meta key _vance_seo_title, and its add_filter() call.
 *
 * Same shape as the other suites in this directory: hand-written WP stubs, no
 * WordPress, no database. Each test sets every stub it depends on, so no test
 * relies on a previous one.
 */

define( 'ABSPATH', true );

$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';

/* ---- WordPress stubs --------------------------------------------------- */

$STUB_SINGULAR = true;
$STUB_QUERIED  = 0;
$STUB_META     = array();  // [ post id => [ meta key => value ] ]
$STUB_FILTERS  = array();  // every add_filter() call, in order

function is_singular() {
	global $STUB_SINGULAR;
	return $STUB_SINGULAR;
}

function get_queried_object_id() {
	global $STUB_QUERIED;
	return $STUB_QUERIED;
}

function get_post_meta( $post_id, $key = '', $single = false ) {
	global $STUB_META;
	if ( isset( $STUB_META[ $post_id ][ $key ] ) ) {
		return $STUB_META[ $post_id ][ $key ];
	}
	return '';
}

/* Mirrors the parts of wp_strip_all_tags() that matter here: tags out, whitespace runs to one space, trimmed. */
function wp_strip_all_tags( $text ) {
	$text = strip_tags( (string) $text );
	$text = preg_replace( '/[\r\n\t ]+/', ' ', $text );
	return trim( $text );
}

$STUB_FRONT = false;

function is_front_page() {
	global $STUB_FRONT;
	return $STUB_FRONT;
}

/* Mirror WordPress: esc_html() encodes & < > and both quote marks; wp_specialchars_decode() reverses that. */
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function wp_specialchars_decode( $text, $flags = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( (string) $text, $flags );
}

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	global $STUB_FILTERS;
	$STUB_FILTERS[] = array( 'tag' => $tag, 'callback' => $callback, 'priority' => $priority );
}

require_once $THEME . '/inc/seo-title-override.php';

/* ---- the runner --------------------------------------------------------- */
$PASS = 0; $FAIL = array();

function expect_same( $label, $expected, $actual ) {
	global $PASS, $FAIL;
	if ( $expected === $actual ) { $PASS++; return; }
	$FAIL[] = $label . "\n      expected: " . var_export( $expected, true ) . "\n      actual:   " . var_export( $actual, true );
}

function section( $t ) { echo "\n-- $t\n"; }


/* ===================================================================== */
section( '1. not a single post: the title is returned unchanged' );
/* ===================================================================== */

$STUB_SINGULAR = false;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_vance_seo_title' => 'Hand written title' ) );
$out = vance_seo_title_override( 'Archive title - Vance Health Hub' );
expect_same( '1a  returns the title unchanged on an archive, even when the id has a saved title', 'Archive title - Vance Health Hub', $out );


/* ===================================================================== */
section( '2. no usable post id: the title is returned unchanged' );
/* ===================================================================== */

$STUB_SINGULAR = true;
$STUB_QUERIED  = 0;
$STUB_META     = array( 0 => array( '_vance_seo_title' => 'Hand written title' ) );
$out = vance_seo_title_override( 'Page title - Vance Health Hub' );
expect_same( '2a  returns the title unchanged when the queried object id is zero', 'Page title - Vance Health Hub', $out );

$STUB_SINGULAR = true;
$STUB_QUERIED  = -5;
$STUB_META     = array( -5 => array( '_vance_seo_title' => 'Hand written title' ) );
$out = vance_seo_title_override( 'Page title - Vance Health Hub' );
expect_same( '2b  returns the title unchanged when the queried object id is negative', 'Page title - Vance Health Hub', $out );


/* ===================================================================== */
section( '3. meta value missing, empty, blank or not a string: the title is returned unchanged' );
/* ===================================================================== */

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array();
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '3a  returns the title unchanged when the meta key is missing', 'Article title - Vance Health Hub', $out );

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_vance_seo_title' => '' ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '3b  returns the title unchanged when the meta value is an empty string', 'Article title - Vance Health Hub', $out );

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_vance_seo_title' => " \t  " ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '3c  returns the title unchanged when the meta value is only spaces and tabs', 'Article title - Vance Health Hub', $out );

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_vance_seo_title' => array( 'Hand written title' ) ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '3d  returns the title unchanged when the meta value is an array', 'Article title - Vance Health Hub', $out );

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_vance_seo_title' => 42 ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '3e  returns the title unchanged when the meta value is an integer', 'Article title - Vance Health Hub', $out );


/* ===================================================================== */
section( '4. HTML in the meta value is removed' );
/* ===================================================================== */

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_vance_seo_title' => '<strong>Gut</strong> health <em>guide</em>' ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '4a  strips tags and keeps the text between them', 'Gut health guide', $out );

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_vance_seo_title' => '<br><br>' ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '4b  returns the title unchanged when the value is only tags', 'Article title - Vance Health Hub', $out );


/* ===================================================================== */
section( '5. a normal value is returned as the whole title' );
/* ===================================================================== */

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_vance_seo_title' => 'Gut Health Basics for Adults' ) );
$out = vance_seo_title_override( 'Gut Health Basics for Adults - Vance Health Hub' );
expect_same( '5a  returns the saved value with no site-name suffix', 'Gut Health Basics for Adults', $out );

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_vance_seo_title' => '  Gut health guide  ' ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '5b  trims spaces around the saved value', 'Gut health guide', $out );

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_vance_seo_title' => 'Crohn’s & colitis: what to eat' ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '5c  keeps a curly apostrophe and encodes the ampersand for the title tag', 'Crohn’s &amp; colitis: what to eat', $out );

$STUB_META = array( 7 => array( '_vance_seo_title' => 'Crohn&amp;s and colitis' ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '5d  an entity typed by an editor is not encoded twice', 'Crohn&amp;s and colitis', $out );

$STUB_META = array( 7 => array( '_vance_seo_title' => 'IBD < 40: what "normal" looks like' ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '5e  a less-than sign and quotes are encoded', 'IBD &lt; 40: what &quot;normal&quot; looks like', $out );

$STUB_FRONT    = true;
$STUB_META     = array( 7 => array( '_vance_seo_title' => 'Hand written title' ) );
$out = vance_seo_title_override( 'Vance Health Hub - IBD, IBS & Gut Health Information UK' );
expect_same( '5f  the front page keeps its brand-first title even when the meta is set', 'Vance Health Hub - IBD, IBS & Gut Health Information UK', $out );
$STUB_FRONT    = false;

$STUB_SINGULAR = true;
$STUB_QUERIED  = 7;
$STUB_META     = array( 7 => array( '_other_key' => 'Wrong title', '_vance_seo_title' => 'Right title' ) );
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '5d  reads the _vance_seo_title key and ignores other meta keys', 'Right title', $out );

$STUB_SINGULAR = true;
$STUB_QUERIED  = 8;
$STUB_META     = array(
	7 => array( '_vance_seo_title' => 'Post seven title' ),
	8 => array( '_vance_seo_title' => 'Post eight title' ),
);
$out = vance_seo_title_override( 'Article title - Vance Health Hub' );
expect_same( '5e  reads the meta of the queried post, not another post', 'Post eight title', $out );


/* ===================================================================== */
section( '6. the filter is registered where the file says it is' );
/* ===================================================================== */

expect_same(
	'6a  registers vance_seo_title_override on pre_get_document_title at priority 100002, and nothing else',
	array( array( 'tag' => 'pre_get_document_title', 'callback' => 'vance_seo_title_override', 'priority' => 100002 ) ),
	$STUB_FILTERS
);


/* ===================================================================== */
echo "\n";
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK — $PASS checks passed.\n";
