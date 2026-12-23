<?php
/**
 * Tests for the transparent flag that vance_discount_hero_image() returns, and
 * for the two CSS source rules that the Latest by section thumbnails and the
 * transparent discount logos depend on.
 *
 * Loads the real inc/discount-data.php and reads the real logo files in
 * assets/img/discounts/. The CSS checks read the real hub-home.css as text and
 * work out which rule sits inside an @media block by counting braces. Nothing
 * here loads WordPress.
 *
 * The template side (front-page-hub.php and vance_hub_more_columns()) is in
 * hub-layout.test.php, because that file has the page renderer.
 *
 * WHAT IS COVERED
 *   1  the real helper: the transparent flag, the bg values, the shape, null
 *   2  the flag against the real files (known bugs listed, not counted)
 *   3  hub-home.css: the thumbnail flex rule, the purple icon tile, the tint rule
 *
 * Run: cd tests && php discount-logo-transparent.test.php
 * Exits 1 when a check fails. A KNOWN BUG is a check the code fails today. It
 * is listed after the results and is not counted as a failure.
 */

define( 'ABSPATH', true );
date_default_timezone_set( 'UTC' );

$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';

/* The two WordPress calls the helper makes. They point at the real theme folder. */
$GLOBALS['THEME_DIR'] = $THEME;
function get_stylesheet_directory() { return $GLOBALS['THEME_DIR']; }
function get_stylesheet_directory_uri() { return 'https://example.test/wp-content/themes/vance-health-hub'; }

require_once $THEME . '/inc/discount-data.php';

$PASS = 0; $FAIL = array(); $KNOWN = array();
function check( $label, $cond ) {
	global $PASS, $FAIL;
	if ( $cond ) { $PASS++; return; }
	$FAIL[] = $label;
}
function known_bug( $label, $cond ) {
	global $KNOWN;
	if ( ! $cond ) { $KNOWN[] = $label; }
}
function section( $t ) { echo "\n-- $t\n"; }

/* ---- 1. the real helper: the transparent flag, pure --------------------- */
section( '1. The real helper: the transparent flag' );

$BLUE    = vance_discount_hero_image( 'blue-light-card' );
$PSR     = vance_discount_hero_image( 'priority-services-register' );
$CARERS  = vance_discount_hero_image( 'carers-allowance' );
$CCUK    = vance_discount_hero_image( 'ccuk-cant-wait-card' );
$WATER   = vance_discount_hero_image( 'watersure' );
$MOTA    = vance_discount_hero_image( 'motability-scheme' );
$BADGE   = vance_discount_hero_image( 'blue-badge' );
$NIMBUS  = vance_discount_hero_image( 'nimbus-access-card' );
$UNKNOWN = vance_discount_hero_image( 'no-such-scheme' );

check( 'transparent: a default-background PNG with no colour of its own is true (blue-light-card)', isset( $BLUE['transparent'] ) && true === $BLUE['transparent'] );
check( 'transparent: a default-background SVG is true (priority-services-register)', isset( $PSR['transparent'] ) && true === $PSR['transparent'] );
check( 'transparent: a default-background SVG is true (carers-allowance)', isset( $CARERS['transparent'] ) && true === $CARERS['transparent'] );
check( 'transparent: a JPG is false even with no colour of its own (ccuk-cant-wait-card)', isset( $CCUK['transparent'] ) && false === $CCUK['transparent'] );
check( 'transparent: a JPG is false even with no colour of its own (watersure)', isset( $WATER['transparent'] ) && false === $WATER['transparent'] );
check( 'transparent: a scheme with its own colour is false (motability-scheme, svg)', isset( $MOTA['transparent'] ) && false === $MOTA['transparent'] );
check( 'transparent: a scheme with its own colour is false (blue-badge, png)', isset( $BADGE['transparent'] ) && false === $BADGE['transparent'] );
check( 'transparent: a scheme with its own colour is false (nimbus-access-card, svg)', isset( $NIMBUS['transparent'] ) && false === $NIMBUS['transparent'] );
check( 'transparent: the flag is a real boolean, not a string or null', is_bool( $BLUE['transparent'] ) && is_bool( $MOTA['transparent'] ) );

check( 'bg: a scheme with no colour of its own keeps the white default (blue-light-card)', isset( $BLUE['bg'] ) && '#fff' === $BLUE['bg'] );
check( 'bg: a scheme with no colour of its own keeps the white default (priority-services-register)', isset( $PSR['bg'] ) && '#fff' === $PSR['bg'] );
check( 'bg: a scheme with its own colour keeps that colour (motability-scheme)', isset( $MOTA['bg'] ) && '#0052BD' === $MOTA['bg'] );
check( 'bg: a scheme with its own colour keeps that colour (blue-badge)', isset( $BADGE['bg'] ) && '#1D70B8' === $BADGE['bg'] );
check( 'bg: a scheme with its own colour keeps that colour (nimbus-access-card)', isset( $NIMBUS['bg'] ) && '#3BA545' === $NIMBUS['bg'] );

check( 'shape: the result holds exactly url, alt, bg and transparent, in that order', is_array( $BLUE ) && array( 'url', 'alt', 'bg', 'transparent' ) === array_keys( $BLUE ) );
check( 'shape: the alt text is the scheme logo name, unchanged by the new key', isset( $BLUE['alt'] ) && 'Blue Light Card logo' === $BLUE['alt'] );
check( 'shape: the url still points at the real file with a cache-busting version', isset( $BLUE['url'] ) && false !== strpos( $BLUE['url'], '/assets/img/discounts/blue-light-card.png?v=' ) );
check( 'shape: an unknown scheme still returns null', null === $UNKNOWN );
check( 'shape: control, a result without the key would fail the exact-keys check', array( 'url', 'alt', 'bg' ) !== array_keys( array( 'url' => 1, 'alt' => 2, 'bg' => 3, 'transparent' => 4 ) ) );

/* ---- 2. the flag against the real files ----------------------------------
 * Two SVGs paint their whole canvas in an opaque colour (a white square path,
 * and a white rectangle under a green one). A tint behind them never shows, so
 * the helper names them in its $opaque list and their flag is false. The list
 * of clear marks below comes from a pixel count of every default-background
 * logo on a canvas (2026-12-23): each of the 17 had clear pixels, these two
 * had none.
 */
section( '2. The flag against the real files' );

$EH   = vance_discount_hero_image( 'english-heritage-companion' );
$CADW = vance_discount_hero_image( 'cadw-free-entry' );
check( 'opaque svg: english-heritage-companion paints a full white square, so transparent is false and bg stays #fff', isset( $EH['transparent'] ) && false === $EH['transparent'] && '#fff' === $EH['bg'] );
check( 'opaque svg: cadw-free-entry paints a full-canvas rect, so transparent is false and bg stays #fff', isset( $CADW['transparent'] ) && false === $CADW['transparent'] && '#fff' === $CADW['bg'] );

$CLEAR_SLUGS = array(
	'access-to-work', 'attendance-allowance', 'blue-light-card', 'carers-allowance', 'cea-card',
	'chessington-carer-ticket', 'disabled-persons-railcard', 'kew-gardens-companion',
	'london-zoo-concession-carer', 'madame-tussauds-carer-ticket', 'merlin-companion-ticket',
	'national-trust-essential-companion', 'pip', 'priority-services-register', 'rhs-gardens-companion',
	'tfl-congestion-ulez-disability-exemption', 'uc-health-element',
);
/** The slugs in $slugs that the real helper does not flag transparent. */
function slugs_not_flagged_clear( $slugs ) {
	$out = array();
	foreach ( $slugs as $slug ) {
		$row = vance_discount_hero_image( $slug );
		if ( ! is_array( $row ) || true !== $row['transparent'] ) { $out[] = $slug; }
	}
	return $out;
}
$NOT_CLEAR = slugs_not_flagged_clear( $CLEAR_SLUGS );
check( 'clear marks: each of the 17 logos with clear pixels is flagged transparent (not flagged: ' . implode( ', ', $NOT_CLEAR ) . ')', array() === $NOT_CLEAR );
$OPAQUE_SLUGS = array( 'english-heritage-companion', 'cadw-free-entry', 'watersure' );
check( 'clear marks: control, the same function reports the two opaque SVGs and a JPG as not clear', $OPAQUE_SLUGS === slugs_not_flagged_clear( $OPAQUE_SLUGS ) );

/* ---- 3. hub-home.css: source checks -------------------------------------
 * css_blocks() lists every rule with its selector, whether an @media block
 * encloses it, and its declarations. Comments are removed first. Braces are
 * counted, so a rule moved into a media block changes its "media" value.
 */
function css_blocks( $css ) {
	$css   = preg_replace( '#/\*.*?\*/#s', '', $css );
	$out   = array();
	$stack = array();
	$start = 0;
	$len   = strlen( $css );
	for ( $i = 0; $i < $len; $i++ ) {
		$c = $css[ $i ];
		if ( '{' === $c ) {
			$prelude  = trim( preg_replace( '/\s+/', ' ', substr( $css, $start, $i - $start ) ) );
			$in_media = false;
			foreach ( $stack as $open ) {
				if ( 0 === strpos( $open['prelude'], '@media' ) ) {
					$in_media = true;
				}
			}
			$out[]   = array( 'selector' => $prelude, 'media' => $in_media, 'body' => '' );
			$stack[] = array( 'prelude' => $prelude, 'index' => count( $out ) - 1, 'from' => $i + 1 );
			$start   = $i + 1;
		} elseif ( '}' === $c ) {
			$open = array_pop( $stack );
			$out[ $open['index'] ]['body'] = substr( $css, $open['from'], $i - $open['from'] );
			$start = $i + 1;
		} elseif ( ';' === $c ) {
			$start = $i + 1;
		}
	}
	return $out;
}

/**
 * Every block whose selector is exactly $selector, in source order. $media is
 * null for any block, false for blocks outside @media, true for blocks inside it.
 */
function css_find( $css, $selector, $media = null ) {
	return array_values( array_filter( css_blocks( $css ), function ( $b ) use ( $selector, $media ) {
		return $b['selector'] === $selector && ( null === $media || $media === $b['media'] );
	} ) );
}

/** Position of the first block with exactly $selector, or false. */
function css_position( $css, $selector ) {
	return array_search( $selector, array_column( css_blocks( $css ), 'selector' ), true );
}

section( '3. hub-home.css: the thumbnail flex rule' );

$CSS  = file_get_contents( $THEME . '/assets/css/hub-home.css' );
$WRAP = css_find( $CSS, '.vhub-sec-card > .vhh-img-wrap' );

check( 'img wrap: the flex rule appears exactly once in hub-home.css', count( $WRAP ) === 1 );
check( 'img wrap: the rule sets flex: none', isset( $WRAP[0] ) && 1 === preg_match( '/^\s*flex:\s*none;\s*$/', $WRAP[0]['body'] ) );
check( 'img wrap: the rule is not inside any @media block', isset( $WRAP[0] ) && false === $WRAP[0]['media'] );

// Control: the same check on the old placement (origin/main), where the rule
// sat inside the phone media block. It must report the block as inside @media.
$OLD_CSS  = "@media (max-width: 768px) {\n\t.vhub-sec-card__img { flex-basis: 76px; width: 76px; height: 76px; }\n\t.vhub-sec-card > .vhh-img-wrap { flex: none; }\n}\n";
$OLD_WRAP = css_find( $OLD_CSS, '.vhub-sec-card > .vhh-img-wrap' );
check( 'img wrap: control, the same check on the old placement reports it inside a media block', count( $OLD_WRAP ) === 1 && true === $OLD_WRAP[0]['media'] );

section( '3b. hub-home.css: the purple icon tile and the transparent-logo tint' );

// The phone media block has a second .vhub-more-item__icon rule, which sets
// only the size. The colours are read from the rule outside @media.
$ICON = css_find( $CSS, '.vhub-more-item__icon', false );
check( 'icon tile: exactly one rule outside @media for .vhub-more-item__icon', count( $ICON ) === 1 );
check( 'icon tile: background is the purple tint token', isset( $ICON[0] ) && 1 === preg_match( '/(?<![\w-])background:\s*var\(--vhub-purple-tint-b\);/', $ICON[0]['body'] ) );
check( 'icon tile: text colour is the purple token', isset( $ICON[0] ) && 1 === preg_match( '/(?<![\w-])color:\s*var\(--vhub-purple\);/', $ICON[0]['body'] ) );
check( 'icon tile: no teal token is left in the rule', isset( $ICON[0] ) && false === strpos( $ICON[0]['body'], '--vhub-teal' ) );

// Control: the old teal body (origin/main) must fail the no-teal check.
$OLD_ICON_BODY = "\n\tbackground: var(--vhub-teal-tint, #E6F2F2);\n\tcolor: var(--vhub-teal);\n";
check( 'icon tile: control, the old teal body would fail the no-teal check', false !== strpos( $OLD_ICON_BODY, '--vhub-teal' ) );

$TINT = css_find( $CSS, '.vhub-more-item__img--tint' );
check( 'tint rule: exactly one rule for .vhub-more-item__img--tint', count( $TINT ) === 1 );
check( 'tint rule: background is the wash token (the pale teal tile)', isset( $TINT[0] ) && 1 === preg_match( '/(?<![\w-])background:\s*var\(--vhub-wash\);/', $TINT[0]['body'] ) );
check( 'tint rule: border is transparent, so the box keeps its size', isset( $TINT[0] ) && 1 === preg_match( '/(?<![\w-])border-color:\s*transparent;/', $TINT[0]['body'] ) );
check( 'tint rule: it comes after the logo rule, so its border-color wins', css_position( $CSS, '.vhub-more-item__img--tint' ) > css_position( $CSS, '.vhub-more-item__img--logo' ) );

section( '3c. hub-home.css: the tokens the new rules read' );

$VHUB = css_find( $CSS, '.vhub' );
check( 'tokens: the .vhub block declares --vhub-wash', isset( $VHUB[0] ) && 1 === preg_match( '/--vhub-wash:\s*#/', $VHUB[0]['body'] ) );
check( 'tokens: the .vhub block declares --vhub-purple', isset( $VHUB[0] ) && 1 === preg_match( '/--vhub-purple:\s*#/', $VHUB[0]['body'] ) );
check( 'tokens: the .vhub block declares --vhub-purple-tint-b', isset( $VHUB[0] ) && 1 === preg_match( '/--vhub-purple-tint-b:\s*#/', $VHUB[0]['body'] ) );
check( 'tokens: control, a block that lacks --vhub-purple would fail the check', 1 !== preg_match( '/--vhub-purple:\s*#/', '--vhub-purple-tint-b: #EDE7F6;' ) );

/* ===================================================================== */
echo "\n";
if ( $KNOWN ) {
	echo "KNOWN BUG (listed, not counted as failures):\n";
	foreach ( $KNOWN as $k ) { echo "  !  $k\n"; }
}
if ( $FAIL ) {
	echo count( $FAIL ) . " FAILED of " . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK — $PASS checks passed.\n";
