<?php
/**
 * Diverticular disease headline figures.
 *
 * The condition page (page-gi-condition.php, $cp_facts) and its MedicalCondition
 * schema (inc/medical-schema.php, 'epidemiology') must state the same two
 * figures, and both must match NICE NG147 (Context section):
 *   - prevalence "up to 65%" in people aged over 65
 *   - "10 to 15%" of people with diverticulosis develop symptomatic disease
 *
 * The earlier tiles said "50%+ of people over 50" and "~25% will develop
 * symptoms". NICE does not support either. The 10 to 25% range is the old
 * guideline figure that Shahedi 2013 (PMID 23856358) called poorly founded.
 *
 * Same shape as the other suites in this directory: no WordPress, no database.
 */

define( 'ABSPATH', true );
$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';

function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function add_filter() {}
// Not defining vance_gi_condition_cards(): the schema file guards that call.
require $THEME . '/inc/medical-schema.php';

$PASS = 0; $FAIL = array();
function check( $label, $cond ) {
	global $PASS, $FAIL;
	if ( $cond ) { $PASS++; return; }
	$FAIL[] = $label;
}

$page = file_get_contents( $THEME . '/page-gi-condition.php' );
check( 'page source is readable', is_string( $page ) && $page !== '' );

// The diverticular row of $cp_facts, as one line of source.
preg_match( "/'diverticular-disease'\\s+=> \\[ 3, (.+?) \\] \\],/", (string) $page, $m );
$row = $m[1] ?? '';
check( 'tile row for diverticular-disease is found', $row !== '' );

/* ---- page tiles ------------------------------------------------------------- */
check( 'tile: prevalence is "Up to 65%" for people over 65', strpos( $row, "'Up to 65%', 'Of people over 65 have diverticula'" ) !== false );
check( 'tile: symptoms share is 10-15% of people with diverticula', strpos( $row, "'10–15%', 'Of people with diverticula develop symptoms'" ) !== false );
check( 'tile: the old "50%+" claim is gone', strpos( $row, '50%+' ) === false );
check( 'tile: the old "over 50" claim is gone', strpos( $row, 'over 50' ) === false );
check( 'tile: the old "~25%" claim is gone', strpos( $row, '25%' ) === false );
check( 'tile: still three tiles', 3 === substr_count( $row, "], [" ) + 1 );

/* ---- schema line ------------------------------------------------------------ */
$all = vance_gi_condition_medical();
$epi = $all['diverticular-disease']['epidemiology'] ?? '';
check( 'schema: epidemiology names up to 65% over 65', strpos( $epi, 'Up to 65% of people over 65 have diverticula' ) !== false );
check( 'schema: epidemiology names 10 to 15% with symptoms', strpos( $epi, '10 to 15% of people with diverticula develop symptoms' ) !== false );
check( 'schema: the old "over 50" claim is gone', strpos( $epi, 'over 50' ) === false );
check( 'schema: the old "quarter" claim is gone', stripos( $epi, 'quarter' ) === false );
check( 'schema: no em dash in the line', strpos( $epi, '—' ) === false );

/* ---- the two surfaces agree ------------------------------------------------- */
check( 'page and schema use the same two numbers',
	strpos( $row, '65%' ) !== false && strpos( $epi, '65%' ) !== false
	&& strpos( $row, '10–15%' ) !== false && strpos( $epi, '10 to 15%' ) !== false );

echo "\n";
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK — $PASS checks passed.\n";
