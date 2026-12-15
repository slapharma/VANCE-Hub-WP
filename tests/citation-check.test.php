<?php
/**
 * inc/citation-check.php: vance_check_post_citations() and vance_extract_citations(),
 * run through the real path with CrossRef stubbed.
 *
 * The verdict now reads the first author, the year and the first page as well as
 * the title. Each wrong DOI below resolved cleanly on the old code, which compared
 * titles only, so each must now be a mismatch. Each correct reference must stay ok.
 *
 * The CrossRef answers are fixtures. They copy the facts given for each case and
 * were not fetched live. The DOIs in the wrong-DOI cases are the ones quoted in
 * the audit notes; the others are invented.
 *
 * Same shape as the other suites in this directory: hand-written WP stubs, no
 * WordPress, no database.
 */

define( 'ABSPATH', true );
define( 'DAY_IN_SECONDS', 86400 );

$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';

/* ---- state the stubs read and write ------------------------------------ */

$POSTS        = array();
$META         = array();
$TRANSIENTS   = array();
$CROSSREF     = array();
$CALLS        = array();
$WARNINGS     = array();
$ALL_WARNINGS = array();

// Any PHP warning or notice counts as a failure, wherever it is raised.
set_error_handler( static function ( $errno, $message ) {
	global $WARNINGS, $ALL_WARNINGS;
	$WARNINGS[]     = $message;
	$ALL_WARNINGS[] = $message;
	return true;
} );

/* ---- WordPress stubs --------------------------------------------------- */

class WP_Error {}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {}
function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {}

function remove_accents( $text ) {
	return strtr( (string) $text, array(
		"\u{e9}" => 'e',
		"\u{e8}" => 'e',
		"\u{eb}" => 'e',
		"\u{e7}" => 'c',
		"\u{f6}" => 'o',
		"\u{fc}" => 'u',
		"\u{e1}" => 'a',
	) );
}

function wp_strip_all_tags( $text ) {
	return strip_tags( (string) $text );
}

function get_transient( $key ) {
	global $TRANSIENTS;
	return isset( $TRANSIENTS[ $key ] ) ? $TRANSIENTS[ $key ] : false;
}

function set_transient( $key, $value, $expiration ) {
	global $TRANSIENTS;
	$TRANSIENTS[ $key ] = $value;
	return true;
}

function wp_remote_get( $url, $args = array() ) {
	global $CROSSREF, $CALLS;
	$CALLS[] = $url;
	return isset( $CROSSREF[ $url ] ) ? $CROSSREF[ $url ] : array( 'code' => 500, 'body' => '' );
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function wp_remote_retrieve_response_code( $response ) {
	return $response['code'];
}

function wp_remote_retrieve_body( $response ) {
	return $response['body'];
}

function get_post( $id ) {
	global $POSTS;
	return isset( $POSTS[ $id ] ) ? $POSTS[ $id ] : null;
}

function update_post_meta( $id, $key, $value ) {
	global $META;
	$META[ $id ][ $key ] = $value;
	return true;
}

function delete_post_meta( $id, $key ) {
	global $META;
	unset( $META[ $id ][ $key ] );
	return true;
}

function home_url( $path = '' ) {
	return 'https://example.test' . $path;
}

function get_option( $name, $default = false ) {
	return 'editor@example.test';
}

// Load order matches the theme: citation-links first, then citation-check.
require_once $THEME . '/inc/citation-links.php';
require_once $THEME . '/inc/citation-check.php';

/* ---- the runner --------------------------------------------------------- */

$PASS = 0; $FAIL = array();
function check( $label, $cond ) {
	global $PASS, $FAIL;
	if ( $cond ) { $PASS++; return; }
	$FAIL[] = $label;
}
function section( $t ) { echo "\n-- $t\n"; }

/* ---- fixtures ----------------------------------------------------------- */

// Clears every stub store. Each test calls this first, so no test depends on another.
function world_reset() {
	global $POSTS, $META, $TRANSIENTS, $CROSSREF, $CALLS, $WARNINGS;
	$POSTS = array(); $META = array(); $TRANSIENTS = array(); $CROSSREF = array(); $CALLS = array(); $WARNINGS = array();
}

function post_set( $id, $title, $content ) {
	global $POSTS;
	$POSTS[ $id ] = (object) array(
		'ID'           => $id,
		'post_title'   => $title,
		'post_content' => $content,
		'post_status'  => 'publish',
	);
}

function crossref_url( $doi ) {
	return 'https://api.crossref.org/works/' . rawurlencode( $doi );
}

// The message CrossRef returns for a DOI. An empty $family means no author; an empty $page means no page.
function crossref_record( $title, $family, $year, $page ) {
	$message = array(
		'title'           => array( $title ),
		'container-title' => array( 'Journal' ),
		'issued'          => array( 'date-parts' => array( array( $year ) ) ),
	);
	if ( '' !== $family ) {
		$message['author'] = array( array( 'family' => $family ) );
	}
	if ( '' !== $page ) {
		$message['page'] = $page;
	}
	return $message;
}

function crossref_answer( $doi, $message ) {
	global $CROSSREF;
	$CROSSREF[ crossref_url( $doi ) ] = array( 'code' => 200, 'body' => json_encode( array( 'message' => $message ) ) );
}

function crossref_status( $doi, $code ) {
	global $CROSSREF;
	$CROSSREF[ crossref_url( $doi ) ] = array( 'code' => $code, 'body' => '' );
}

function crossref_transport_error( $doi ) {
	global $CROSSREF;
	$CROSSREF[ crossref_url( $doi ) ] = new WP_Error();
}

// Post body of the first wrong DOI. Shared by the state and transport tests.
$ECCO_ITEM = '<li>Kucharzik T, Ellul P, Poullenot G, et al. ECCO guidelines on the prevention, diagnosis, and management of infections in inflammatory bowel disease. J Crohns Colitis. 2021;15(6):879-913. doi:10.1093/ecco-jcc/jjab029</li>';

/* ===================================================================== */
section( '1. Wrong DOIs that the old code passed: each must be a mismatch' );
/* ===================================================================== */

world_reset();
crossref_answer( '10.1093/ecco-jcc/jjab029', crossref_record( 'The Burden of Inflammatory Bowel Disease in Europe in 2020', 'Zhao', 2021, '1573-1587' ) );
post_set( 1, 'Patient guide', $ECCO_ITEM );
$report = vance_check_post_citations( 1 );
check( '1a ECCO guidelines by Kucharzik, DOI opens a Zhao paper: mismatch', 'mismatch' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1016/j.ejphar.2015.08.051', crossref_record( 'Fatty acids, endocannabinoids and inflammation', 'Witkamp', 2016, '96-107' ) );
post_set( 2, 'Patient guide', '<li>Marion-Letellier R, Savoye G, Ghosh S. Fatty acids, eicosanoids and PPAR gamma in inflammatory bowel diseases. Eur J Pharmacol. 2016;785:44-49. doi:10.1016/j.ejphar.2015.08.051</li>' );
$report = vance_check_post_citations( 2 );
check( '1b Marion-Letellier fatty acids paper, DOI opens a Witkamp paper: mismatch', 'mismatch' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1097/00042737-200308000-00005', crossref_record( 'Assessment of the risk of fracture in patients with gastrointestinal disease', 'Arden', 2003, '865-868' ) );
post_set( 3, 'Patient guide', '<li>Bernstein CN, Leslie WD. The pathophysiology of bone disease in gastrointestinal disease. Eur J Gastroenterol Hepatol. 2003;15(8):857-864. doi:10.1097/00042737-200308000-00005</li>' );
$report = vance_check_post_citations( 3 );
check( '1c Bernstein bone disease paper, DOI opens an Arden fracture paper: mismatch', 'mismatch' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1097/meg.0b013e328344019c', crossref_record( 'Oral medication adherence and disease severity in pediatric inflammatory bowel disease', 'Hommel', 2011, '250-254' ) );
post_set( 4, 'Patient guide', '<li>Hommel KA, Hente E, Odell S, et al. Association of barriers and coping strategies with medication adherence in pediatric patients with inflammatory bowel disease. Eur J Gastroenterol Hepatol. 2011;23(9):1160-1165. doi:10.1097/meg.0b013e328344019c</li>' );
$report = vance_check_post_citations( 4 );
check( '1d same first author, different paper (Hommel): mismatch', 'mismatch' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1001/jama.2015.0498', crossref_record( 'Irritable Bowel Syndrome', 'Chey', 2015, '949' ) );
post_set( 5, 'Patient guide', '<li>Ford AC, Sperber AD, Corsetti M, Camilleri M. Irritable bowel syndrome. N Engl J Med. 2017;376(26):2566-2578. doi:10.1001/jama.2015.0498</li>' );
$report = vance_check_post_citations( 5 );
check( '1e short general title (Irritable Bowel Syndrome), DOI opens a Chey paper: mismatch', 'mismatch' === $report[0]['status'] );

world_reset();
crossref_status( '10.9999/fixture.404', 404 );
post_set( 6, 'Patient guide', '<li>Smith J. Bowel disease and diet in adults. Gut. 2019;68(1):1-5. doi:10.9999/fixture.404</li>' );
$report = vance_check_post_citations( 6 );
check( '1f DOI that CrossRef answers with 404: missing', 'missing' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1093/ecco-jcc/jjab029', crossref_record( 'The Burden of Inflammatory Bowel Disease in Europe in 2020', 'Zhao', 2021, '1573-1587' ) );
post_set( 7, 'Patient guide', $ECCO_ITEM );
$report = vance_check_post_citations( 7 );
check( '1g the report is stored as post meta under the citation key', $META[7][ VANCE_CITATION_META ] === $report );

world_reset();
crossref_answer( '10.1136/gutjnl-2019-000009', crossref_record( 'Management of inflammatory bowel disease in adults', '', 2011, '571-607' ) );
post_set( 8, 'Patient guide', '<li>Lamb CA, Kennedy NA, Raine T, et al. Management of inflammatory bowel disease in adults. Gut. 2019;68(3):s1-s106. doi:10.1136/gutjnl-2019-000009</li>' );
$report = vance_check_post_citations( 8 );
check( '1h CrossRef has no author, same title but another year: mismatch', 'mismatch' === $report[0]['status'] );

/* ===================================================================== */
section( '2. Correct references that must stay ok' );
/* ===================================================================== */

world_reset();
crossref_answer( '10.1136/gutjnl-2019-000001', crossref_record( 'Infliximab dosing strategies in Crohn disease', "D\u{2019}Haens", 2019, '1234-1240' ) );
post_set( 10, 'Patient guide', "<li>D'Haens G, Sandborn WJ, Vermeire S. Infliximab dosing strategies in Crohn disease. Gut. 2019;68(4):1234-1240. doi:10.1136/gutjnl-2019-000001</li>" );
$report = vance_check_post_citations( 10 );
check( '2a curly apostrophe in CrossRef (D\u{2019}Haens), straight one in the reference: ok', 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2020-000002', crossref_record( 'Fecal microbiota transplantation in irritable bowel syndrome', "Simr\u{e9}n", 2020, '5678' ) );
post_set( 11, 'Patient guide', "<li>Simr\u{e9}n M, Tack J. Fecal microbiota transplantation in irritable bowel syndrome. Gut. 2020;69(5):5678-5685. doi:10.1136/gutjnl-2020-000002</li>" );
$report = vance_check_post_citations( 11 );
check( '2b accented family name (Simren) in both CrossRef and the reference: ok', 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2018-000003', crossref_record( 'Iron deficiency anaemia in inflammatory bowel disease', 'Domenica Cappellini', 2018, '2034-2040' ) );
post_set( 12, 'Patient guide', '<li>Cappellini MD, Santini A. Iron deficiency anaemia in inflammatory bowel disease. Gut. 2018;67(2):2034-2040. doi:10.1136/gutjnl-2018-000003</li>' );
$report = vance_check_post_citations( 12 );
check( '2c CrossRef "Domenica Cappellini" against reference "Cappellini MD": ok', 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2010-000004', crossref_record( 'Assessment of bone density in inflammatory bowel disease', '', 2010, '412-420' ) );
post_set( 13, 'Patient guide', '<li>Smith J. Assessment of bone density in inflammatory bowel disease. Gut. 2010;59(3):412-420. doi:10.1136/gutjnl-2010-000004</li>' );
$report = vance_check_post_citations( 13 );
check( '2d CrossRef has no author, full title, year and page agree: ok', 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2010-000005', crossref_record( 'Assessment of bone density in inflammatory bowel disease', 'Jones', 2010, '412-420' ) );
post_set( 14, 'Patient guide', '<li>Brown K. Assessment of bone density in inflammatory bowel disease. Gut. 2010;59(3):412-420. doi:10.1136/gutjnl-2010-000005</li>' );
$report = vance_check_post_citations( 14 );
check( '2e wrong authors, exact title, year and page (right paper, sloppy reference): ok', 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2019-000006', crossref_record( 'Infliximab dosing strategies in Crohn disease: a randomised trial in adults', 'Vermeire', 2019, '1234-1240' ) );
post_set( 15, 'Patient guide', '<li>Vermeire S, Sandborn WJ. Infliximab dosing in Crohn disease. Gut. 2019;68(4):1234-1240. doi:10.1136/gutjnl-2019-000006</li>' );
$report = vance_check_post_citations( 15 );
check( '2f shortened title, right author and page: ok', 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2019-000007', crossref_record( 'Infliximab dosing strategies in Crohn disease', 'Jones', 2019, '1234-1240' ) );
post_set( 16, 'Patient guide', '<li>Brown K, Sandborn WJ. Infliximab dosing strategies in Crohn disease. Gut. 2020;68(4):1234-1240. doi:10.1136/gutjnl-2019-000007</li>' );
$report = vance_check_post_citations( 16 );
check( '2g online year one year before print year, wrong author: ok', 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2024-333565', crossref_record( 'Faecal calprotectin as a predictor of relapse in ulcerative colitis: a prospective cohort study', 'Lee', 2024, '' ) );
post_set( 17, 'Faecal calprotectin as a predictor of relapse in ulcerative colitis', '<p>DOI: 10.1136/gutjnl-2024-333565</p>' );
$report = vance_check_post_citations( 17 );
check( '2h clinical abstract "DOI:" with the paper title in the post title: ok', 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2024-333565', crossref_record( 'Faecal calprotectin as a predictor of relapse in ulcerative colitis: a prospective cohort study', 'Lee', 2024, '' ) );
post_set( 18, 'Faecal calprotectin as a predictor of relapse in ulcerative colitis', '<p>DOI: https://doi.org/10.1136/gutjnl-2024-333565</p>' );
$report = vance_check_post_citations( 18 );
check( '2i clinical abstract "DOI: https://doi.org/" with the paper title in the post title: ok', 'ok' === $report[0]['status'] );

$HOMMEL_ITEM = '<li>Hommel KA, Hente E, Odell S, et al. Association of barriers and coping strategies with medication adherence in pediatric patients with inflammatory bowel disease. Eur J Gastroenterol Hepatol. 2011;23(9):1160-1165. doi:10.1097/meg.0b013e328344019c</li>';
$HOMMEL_HIT  = array(
	'status'  => 'found',
	'title'   => 'Oral medication adherence and disease severity in pediatric inflammatory bowel disease',
	'journal' => 'Journal',
	'year'    => 2011,
	'author'  => 'Hommel',
);

world_reset();
$TRANSIENTS[ 'vance_cr_' . md5( '10.1097/meg.0b013e328344019c' ) ] = $HOMMEL_HIT;
crossref_answer( '10.1097/meg.0b013e328344019c', crossref_record( $HOMMEL_HIT['title'], 'Hommel', 2011, '250-254' ) );
post_set( 19, 'Patient guide', $HOMMEL_ITEM );
$report = vance_check_post_citations( 19 );
check( '2j a cached hit without a page is asked for again', 1 === count( $CALLS ) );
check( '2j and the page it was missing decides the verdict: mismatch', 'mismatch' === $report[0]['status'] );

world_reset();
$TRANSIENTS[ 'vance_cr_' . md5( '10.1097/meg.0b013e328344019c' ) ] = $HOMMEL_HIT + array( 'page' => '1160' );
post_set( 20, 'Patient guide', $HOMMEL_ITEM );
$report = vance_check_post_citations( 20 );
check( '2k a cached hit with a page is used, CrossRef is not asked', 0 === count( $CALLS ) && 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2024-333565', crossref_record( 'Faecal calprotectin as a predictor of relapse in ulcerative colitis', 'Lee', 2024, '' ) );
post_set( 21, 'Faecal calprotectin as a predictor of relapse in ulcerative colitis', "Methods: patients recruited 2015-2019 at three centres. Outcome was relapse.\nDOI: 10.1136/gutjnl-2024-333565" );
$report = vance_check_post_citations( 21 );
check( '2l abstract text with study years straight above "DOI:": ok', 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2019-000001', crossref_record( 'Infliximab dosing strategies in Crohn disease', 'Vermeire', 2019, '1234-1240' ) );
post_set( 22, 'Patient guide', '<p>Since 2010 several guidelines have covered infliximab dosing. <a href="https://doi.org/10.1136/gutjnl-2019-000001">Source</a></p>' );
$report = vance_check_post_citations( 22 );
check( '2m a sentence with a year that links to its source is not a reference: ok', 'ok' === $report[0]['status'] );

world_reset();
crossref_answer( '10.1136/gutjnl-2019-000010', crossref_record( 'Guideline on infliximab dosing strategies for adults living with Crohn disease', '', 2019, '1234-1240' ) );
post_set( 23, 'Patient guide', '<li>World Health Organization. Infliximab dosing in Crohn disease. Gut. 2019;68(4):1234-1240. doi:10.1136/gutjnl-2019-000010</li>' );
$report = vance_check_post_citations( 23 );
check( '2n group author (no family name in CrossRef), shortened title: ok', 'ok' === $report[0]['status'] );

/* ===================================================================== */
section( '3. vance_extract_citations(): each reference holds only its own text' );
/* ===================================================================== */

$found = vance_extract_citations( '<ol><li>Kucharzik T, Ellul P, Poullenot G, et al. ECCO guidelines on the prevention, diagnosis, and management of infections in inflammatory bowel disease. J Crohns Colitis. 2021;15(6):879-913. doi:10.1093/ecco-jcc/jjab029</li><li>Hommel KA, Hente E, Odell S, et al. Association of barriers and coping strategies with medication adherence in pediatric patients with inflammatory bowel disease. Eur J Gastroenterol Hepatol. 2011;23(9):1160-1165. doi:10.1097/meg.0b013e328344019c</li></ol>' );
check( '3a reference of the second li is its own text only', 'Hommel KA, Hente E, Odell S, et al. Association of barriers and coping strategies with medication adherence in pediatric patients with inflammatory bowel disease. Eur J Gastroenterol Hepatol. 2011;23(9):1160-1165. doi:' === $found[1]['reference'] );

$found = vance_extract_citations( '<p>Kucharzik T, Ellul P, Poullenot G, et al. ECCO guidelines on the prevention, diagnosis, and management of infections in inflammatory bowel disease. J Crohns Colitis. 2021;15(6):879-913. doi:10.1093/ecco-jcc/jjab029 Hommel KA, Hente E, Odell S, et al. Association of barriers and coping strategies with medication adherence in pediatric patients with inflammatory bowel disease. Eur J Gastroenterol Hepatol. 2011;23(9):1160-1165. doi:10.1097/meg.0b013e328344019c</p>' );
check( '3b two references in one paragraph are split at the previous DOI', 'Hommel KA, Hente E, Odell S, et al. Association of barriers and coping strategies with medication adherence in pediatric patients with inflammatory bowel disease. Eur J Gastroenterol Hepatol. 2011;23(9):1160-1165. doi:' === $found[1]['reference'] );

$found = vance_extract_citations( "<li>D&#8217;Haens G, Sandborn WJ, Vermeire S. Infliximab dosing strategies in Crohn disease. Gut. 2019;68(4):1234-1240. doi:10.1136/gutjnl-2019-000008</li>" );
check( '3c numeric entity &#8217; is decoded to the right single quote in the reference', "D\u{2019}Haens G, Sandborn WJ, Vermeire S. Infliximab dosing strategies in Crohn disease. Gut. 2019;68(4):1234-1240. doi:" === $found[0]['reference'] );

$found = vance_extract_citations( '<li>Hommel KA, Hente E, Odell S, et al. Association of barriers and coping strategies with medication adherence in pediatric patients with inflammatory bowel disease. Eur J Gastroenterol Hepatol. 2011;23(9):1160-1165. doi: <a href="https://doi.org/10.1097/meg.0b013e328344019c">10.1097/meg.0b013e328344019c</a></li>' );
check( '3d DOI inside a doi.org href: the bare DOI is extracted, with no URL or quote in it', '10.1097/meg.0b013e328344019c' === $found[0]['doi'] );
check( '3e DOI inside a doi.org href: the reference is the text before the link', 'Hommel KA, Hente E, Odell S, et al. Association of barriers and coping strategies with medication adherence in pediatric patients with inflammatory bowel disease. Eur J Gastroenterol Hepatol. 2011;23(9):1160-1165. doi:' === $found[0]['reference'] );

/* ===================================================================== */
section( '4. Transport failures are unchecked, never mismatch' );
/* ===================================================================== */

world_reset();
crossref_transport_error( '10.1093/ecco-jcc/jjab029' );
post_set( 30, 'Patient guide', $ECCO_ITEM );
$report = vance_check_post_citations( 30 );
check( '4a WP_Error from the request on a citation that would be a mismatch: unchecked', 'unchecked' === $report[0]['status'] );

world_reset();
crossref_transport_error( '10.1093/ecco-jcc/jjab029' );
post_set( 31, 'Patient guide', $ECCO_ITEM );
$report = vance_check_post_citations( 31 );
check( '4b transport failure is not written to the transient cache', 0 === count( $TRANSIENTS ) );

world_reset();
crossref_status( '10.1093/ecco-jcc/jjab029', 503 );
post_set( 32, 'Patient guide', $ECCO_ITEM );
$report = vance_check_post_citations( 32 );
check( '4c HTTP 503 from CrossRef: unchecked', 'unchecked' === $report[0]['status'] );

world_reset();
$CROSSREF[ crossref_url( '10.1093/ecco-jcc/jjab029' ) ] = array( 'code' => 200, 'body' => '<html>Service Unavailable</html>' );
post_set( 33, 'Patient guide', $ECCO_ITEM );
$report = vance_check_post_citations( 33 );
check( '4d HTTP 200 with a body that is not JSON: unchecked, not ok', 'unchecked' === $report[0]['status'] );
check( '4d and it is not written to the transient cache', 0 === count( $TRANSIENTS ) );

/* ===================================================================== */
section( '5. Whole run' );
/* ===================================================================== */

check( '5a no PHP warning or notice was raised anywhere in the run', $ALL_WARNINGS === array() );

echo "\n";
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK: $PASS checks passed.\n";
