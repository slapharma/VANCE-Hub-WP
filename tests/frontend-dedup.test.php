<?php
/**
 * Characterization tests for two groups of duplicated frontend code. They pass
 * against the code as it is today, and they must still pass after the refactorer
 * merges the duplicates. A check that changes on purpose after the merge is a
 * decision to make consciously, not a bug.
 *
 * WHAT IS COVERED
 *   A  signup opener (group 10): the join button ids are analytics hooks and must
 *      each appear exactly once in their template; each join button carries
 *      data-vance-signup; the one shared click handler and the modal it calls are
 *      present once each in inc/register-modal.php. The behaviour of the handler is
 *      tested in tests/signup-opener.test.js.
 *   B  html2pdf (group 13): the number and the exact CDN URL and version of every
 *      html2pdf script declaration, per file and in the whole theme. These are
 *      counts on purpose: the merge must change them consciously.
 *   C  guard, before and after the merge: no health-record code loads html2pdf.
 *      The flare plan must never go through a CDN PDF library.
 *
 * Source-structure only. No WordPress is loaded. Exit 1 when any check fails.
 */

$ROOT  = dirname( __DIR__ );
$THEME = $ROOT . '/wp-content/themes/vance-health-hub';

$PASS = 0;
$FAIL = array();
function check( $label, $cond ) {
	global $PASS, $FAIL;
	if ( $cond ) {
		$PASS++;
		return;
	}
	$FAIL[] = $label;
}
function section( $t ) {
	echo "\n-- $t\n";
}

/** Read a theme file. Returns '' when it is missing, so a missing file fails its checks. */
function theme_src( $rel ) {
	global $THEME;
	$s = @file_get_contents( $THEME . '/' . $rel );
	return false === $s ? '' : $s;
}

/* ============================================================================
 * A. Signup opener (group 10)
 * ========================================================================== */

section( 'A. signup opener: the evidence page' );
$EVD = theme_src( 'page-turn-evidence-into-action.php' );
check( 'evidence: file is readable', '' !== $EVD );
check( 'evidence: id="evd-hero-join-btn" appears exactly once', 1 === substr_count( $EVD, 'id="evd-hero-join-btn"' ) );
check( 'evidence: id="evd-cta-join-btn" appears exactly once', 1 === substr_count( $EVD, 'id="evd-cta-join-btn"' ) );
check( 'evidence: template has no inline VanceRegisterModal call (moved to the shared handler)', 0 === substr_count( $EVD, 'VanceRegisterModal' ) );
check( 'evidence: template has no inline preventDefault (moved to the shared handler)', 0 === substr_count( $EVD, 'preventDefault' ) );
check( 'evidence: hero join button keeps its id and carries data-vance-signup', 1 === substr_count( $EVD, 'id="evd-hero-join-btn" data-vance-signup>' ) );
check( 'evidence: CTA join button keeps its id and carries data-vance-signup', 1 === substr_count( $EVD, 'id="evd-cta-join-btn" data-vance-signup>' ) );

section( 'A. signup opener: the user guide' );
$VUG = theme_src( 'page-user-guide.php' );
check( 'user guide: file is readable', '' !== $VUG );
check( 'user guide: id="vug-onboarding-join-btn" appears exactly once', 1 === substr_count( $VUG, 'id="vug-onboarding-join-btn"' ) );
check( 'user guide: id="vug-cta-join-btn" appears exactly once', 1 === substr_count( $VUG, 'id="vug-cta-join-btn"' ) );
// Logged-in members must follow the link to /dashboard/. The old inline script bound by id,
// and the id was printed for visitors only, so nothing was bound for them. The attribute
// is the new binding, so it must sit in the SAME visitors-only branch as the id.
check( 'user guide: onboarding data-vance-signup and id are printed for visitors only (logged-in gate)', 1 === substr_count( $VUG, '$vug_is_logged_in ? \'\' : \' data-vance-signup id="vug-onboarding-join-btn"\'' ) );
check( 'user guide: closing CTA data-vance-signup and id are printed for visitors only (logged-in gate)', 1 === substr_count( $VUG, '$vug_is_logged_in ? \'\' : \' data-vance-signup id="vug-cta-join-btn"\'' ) );
check( 'user guide: data-vance-signup is never printed outside that gate (a bare attribute would bind logged-in members)', 2 === substr_count( $VUG, 'data-vance-signup' ) );
check( 'user guide: template has no inline VanceRegisterModal call (moved to the shared handler)', 0 === substr_count( $VUG, 'VanceRegisterModal' ) );
check( 'user guide: template has no inline preventDefault (moved to the shared handler)', 0 === substr_count( $VUG, 'preventDefault' ) );

section( 'A. signup opener: the modal both scripts call' );
$REG = theme_src( 'inc/register-modal.php' );
$FTR = theme_src( 'footer.php' );
check( 'register modal: file is readable', '' !== $REG );
check( 'register modal: publishes window.VanceRegisterModal = { open, close } once', 1 === substr_count( $REG, 'window.VanceRegisterModal = { open: open, close: close };' ) );
check( 'register modal: one delegated click listener on document, keyed by data-vance-signup', 1 === substr_count( $REG, "document.addEventListener('click', function (e) {" ) && 1 === substr_count( $REG, "closest('[data-vance-signup]')" ) );
check( 'register modal: the handler looks VanceRegisterModal up at click time', 1 === substr_count( $REG, 'var modal = window.VanceRegisterModal;' ) );
check( 'register modal: the handler calls preventDefault then modal.open({}) once (the form submit handler also has preventDefault, so the pair is matched)', 1 === preg_match_all( '/e\\.preventDefault\\(\\);\\s*modal\\.open\\(\\{\\}\\);/', $REG ) );
check( 'register modal: the handler is printed before the logged-in return (logged-in pages keep the no-op stub)', false !== strpos( $REG, "closest('[data-vance-signup]')" ) && strpos( $REG, "closest('[data-vance-signup]')" ) < strpos( $REG, 'if ( is_user_logged_in() ) {' ) );
check( 'footer: includes the register modal once', 1 === substr_count( $FTR, "get_template_part( 'inc/register-modal' )" ) );

/* ============================================================================
 * B. html2pdf declarations (group 13). Counts are the facts today.
 * ========================================================================== */

$CDN = 'https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js';

section( 'B. html2pdf: functions.php' );
$FN = theme_src( 'functions.php' );
check( 'functions.php: file is readable', '' !== $FN );
check( 'functions.php: one wp_enqueue_script( \'html2pdf\' ) declaration (the shared helper)', 1 === preg_match_all( "/wp_enqueue_script\\(\\s*'html2pdf'/", $FN ) );
check( 'functions.php: the CDN URL appears exactly once', 1 === substr_count( $FN, $CDN ) );
preg_match_all( "/wp_enqueue_script\\(\\s*'html2pdf',\\s*'([^']*)',\\s*array\\(\\s*\\),\\s*'([^']*)'/", $FN, $ENQ );
check( 'functions.php: the helper passes the exact CDN URL', 1 === count( $ENQ[1] ) && $ENQ[1][0] === $CDN );
check( 'functions.php: the helper passes version 0.10.1', 1 === count( $ENQ[2] ) && $ENQ[2][0] === '0.10.1' );
check( 'functions.php: the handle string \'html2pdf\' appears twice (the helper declaration, one dependency list)', 2 === substr_count( $FN, "'html2pdf'" ) );
check( 'functions.php: vance_enqueue_html2pdf() is called at four sites (recipe, discounts, my-notes, dashboard my-recipes)', 4 === substr_count( $FN, 'vance_enqueue_html2pdf();' ) );
check( 'functions.php: the dashboard gate reads ?tab= the way page-dashboard.php does (sanitize_text_field)', 1 === substr_count( $FN, "'my-recipes' === sanitize_text_field( \$_GET['tab'] )" ) );
// The dashboard page has no _wp_page_template meta (WP picks page-dashboard.php by the
// page-{slug}.php filename rule), so is_page_template('page-dashboard.php') is always false
// there and the gate would never fire. The gate has to use the slug.
check( 'functions.php: the dashboard html2pdf gate tests the slug is_page( \'dashboard\' ), with the tab test on the same line', 1 === preg_match( "/if \\( is_page\\( 'dashboard' \\) && isset\\( \\\$_GET\\['tab'\\] \\) && 'my-recipes' === sanitize_text_field/", $FN ) );
// The older gates use the safe pairing "is_page( 'dashboard' ) || is_page_template( ... )". A
// template test on its own is the bug, so every template test must follow the slug test.
check( 'functions.php: every is_page_template( \'page-dashboard.php\' ) is paired with the is_page( \'dashboard\' ) slug test', substr_count( $FN, "is_page_template( 'page-dashboard.php' )" ) === substr_count( $FN, "is_page( 'dashboard' ) || is_page_template( 'page-dashboard.php' )" ) );
check( 'functions.php: the my-notes html2pdf gate accepts the slug as well as the template', 1 === substr_count( $FN, "if ( is_page( 'my-notes' ) || is_page_template( 'page-my-notes.php' ) ) {" ) );
check( 'functions.php: one dependency list names html2pdf (recipe single)', 1 === substr_count( $FN, "array( 'html2pdf', 'vance-recipe-scale' )" ) );

section( 'B. html2pdf: page-dashboard.php (raw script tag)' );
$DASH = theme_src( 'page-dashboard.php' );
check( 'page-dashboard.php: file is readable', '' !== $DASH );
check( 'page-dashboard.php: no raw <script src> for html2pdf (the my-recipes tab enqueues it)', 0 === preg_match_all( '/<script\s+src="[^"]*html2pdf[^"]*"/i', $DASH ) );
check( 'page-dashboard.php: the CDN URL appears nowhere in the template', 0 === substr_count( $DASH, $CDN ) );

section( 'B. html2pdf: page-my-notes.php (raw script tag)' );
$NOTES = theme_src( 'page-my-notes.php' );
check( 'page-my-notes.php: file is readable', '' !== $NOTES );
check( 'page-my-notes.php: no raw <script src> for html2pdf (the template enqueues it)', 0 === preg_match_all( '/<script\s+src="[^"]*html2pdf[^"]*"/i', $NOTES ) );
check( 'page-my-notes.php: the CDN URL appears nowhere in the template', 0 === substr_count( $NOTES, $CDN ) );

section( 'B. html2pdf: the whole theme' );
// Every php, js and html file under the theme. After the merge the only place
// the CDN URL appears is the helper in functions.php.
$HITS = array();
if ( is_dir( $THEME ) ) {
	$IT = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $THEME, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $IT as $f ) {
		if ( ! in_array( strtolower( $f->getExtension() ), array( 'php', 'js', 'html' ), true ) ) {
			continue;
		}
		$body = file_get_contents( $f->getPathname() );
		$n    = substr_count( (string) $body, 'html2pdf.bundle.min.js' );
		if ( $n > 0 ) {
			$HITS[ str_replace( '\\', '/', substr( $f->getPathname(), strlen( $THEME ) + 1 ) ) ] = $n;
		}
	}
}
ksort( $HITS );
check( 'theme: html2pdf.bundle.min.js appears in exactly one place', 1 === array_sum( $HITS ) );
check( 'theme: that one place is the helper in functions.php', array( 'functions.php' => 1 ) === $HITS );

/* ============================================================================
 * C. Guard: no health-record code loads html2pdf. Must hold before and after.
 * ========================================================================== */

section( 'C. guard: flare plan and its data sources never use html2pdf' );
$GUARD = array(
	'inc/hub-flare-plan.php',
	'inc/hub-flare-plan-sources.php',
	'assets/js/hub-flare-plan.js',
	'inc/hub-dashboard-features.php',
);
foreach ( $GUARD as $rel ) {
	$body = theme_src( $rel );
	// Readable first: a missing file would otherwise pass the word check trivially.
	check( "guard: $rel is readable and not empty", '' !== $body );
	check( "guard: $rel does not mention html2pdf", false === stripos( $body, 'html2pdf' ) );
}

echo "\n$PASS passed, " . count( $FAIL ) . " failed\n";
foreach ( $FAIL as $f ) {
	echo "FAIL: $f\n";
}
exit( $FAIL ? 1 : 0 );
