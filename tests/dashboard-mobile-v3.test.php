<?php
/**
 * Tests for inc/dashboard-mobile-v3.php (and the bar change in
 * inc/dashboard-mobile.php). Plain PHP, no WordPress: tiny stubs below.
 * Run: cd tests && php dashboard-mobile-v3.test.php   (exit 1 on any failure)
 */
define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['mods']     = array( 'vance_mobile_dashboard_v2' => true, 'vance_mobile_dashboard_v3' => 'all' );
$GLOBALS['me']       = (object) array( 'ID' => 7, 'user_email' => 'Clifton@Example.test', 'user_login' => 'clifton' );
$GLOBALS['disabled'] = array();
$GLOBALS['filters']  = array();
$GLOBALS['unread']   = 0;
$GLOBALS['step']     = null;

function add_filter( $tag, $fn ) { $GLOBALS['filters'][ $tag ][] = $fn; }
function add_action( $tag, $fn ) {}
function apply_filters( $tag, $value ) {
	foreach ( isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ] : array() as $fn ) { $value = $fn( $value ); }
	return $value;
}
function vance_get_theme_mod( $k, $d = '' ) { return array_key_exists( $k, $GLOBALS['mods'] ) ? $GLOBALS['mods'][ $k ] : $d; }
function wp_get_current_user() { return $GLOBALS['me']; }
function is_page() { return true; }
function is_page_template() { return true; }
function is_user_logged_in() { return true; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html_e( $s ) { echo esc_html( $s ); }
function esc_attr_e( $s ) { echo esc_attr( $s ); }
function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === $n ? $a : $b; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function get_template_directory() { return __DIR__; }
function get_template_directory_uri() { return ''; }
function wp_enqueue_style() {}
function get_post_meta() { return array(); }
function vance_dashboard_feature_enabled( $slug ) { return ! in_array( $slug, $GLOBALS['disabled'], true ); }
function vance_dashboard_feature_label( $slug ) { return ucfirst( str_replace( '-', ' ', $slug ) ); }
function vance_admin_messages_for_user() {
	$out = array();
	for ( $i = 0; $i < $GLOBALS['unread']; $i++ ) { $o = new stdClass(); $o->ID = $i + 1; $out[] = $o; }
	return $out;
}
function vance_hub_dashboard_progress() { return array( 'state' => array(), 'enabled' => array() ); }
function vance_hub_dashboard_next_step() { return $GLOBALS['step'] ? 'profile' : ''; }
function vance_hub_dashboard_tools_by_mod() { return array(); }
function vance_hub_dashboard_steps() { return array( 'profile' => $GLOBALS['step'] ); }

require dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub/inc/dashboard-mobile.php';
require dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub/inc/dashboard-mobile-v3.php';

$pass = 0; $fail = array();
function check( $label, $ok ) { global $pass, $fail; if ( $ok ) { $pass++; } else { $fail[] = $label; } }
function cap( $fn ) { ob_start(); $fn(); return ob_get_clean(); }
$href = function ( $s ) { return '?tab=' . $s; };
$user = (object) array( 'ID' => 7, 'first_name' => 'Ana <b>', 'display_name' => 'Ana D' );

/* 1 areas */
$g = vance_dashboard_mobile_v3_groups();
check( 'four areas in order', array_keys( $g ) === array( 'today', 'health', 'eat', 'learn' ) );
check( 'documents is in health', 'health' === vance_dashboard_mobile_v3_group_for( 'documents' ) );
check( 'ai-chats is in learn', 'learn' === vance_dashboard_mobile_v3_group_for( 'ai-chats' ) );
check( 'profile is in no area', '' === vance_dashboard_mobile_v3_group_for( 'profile' ) );
$all = array();
foreach ( $g as $x ) { $all = array_merge( $all, $x['tabs'] ); }
check( 'no tab sits in two areas', count( $all ) === count( array_unique( $all ) ) );
check( 'each bar target is inside its own area', (bool) array_filter( array( 1 ), function () use ( $g ) { foreach ( $g as $x ) { if ( ! in_array( $x['tab'], $x['tabs'], true ) ) { return false; } } return true; } ) );

/* 2 switch */
check( 'v3 on when both switches on', vance_dashboard_mobile_v3_active() );
$GLOBALS['mods']['vance_mobile_dashboard_v3'] = 'off';
check( 'v3 off when its switch is off', ! vance_dashboard_mobile_v3_active() );
check( 'off: bar tabs are the v2 four', array_keys( vance_dashboard_mobile_bar_tabs() ) === array( 'home', 'my-recipes', 'reading-list', 'ai-chats' ) );
check( 'off: no body class', ! in_array( 'vhd-mob3', vance_dashboard_mobile_v3_body_class( array() ), true ) );
check( 'off: subnav prints nothing', '' === trim( cap( function () use ( $href ) { vance_dashboard_mobile_v3_subnav( 'documents', $href ); } ) ) );
check( 'off: today prints nothing', '' === trim( cap( function () use ( $user, $href ) { vance_dashboard_mobile_v3_today( $user, $href ); } ) ) );
$GLOBALS['mods']['vance_mobile_dashboard_v3'] = 'all';
/* 2b tester mode */
check( 'mode: unknown value is off', 'off' === vance_dashboard_mobile_v3_mode( 'maybe' ) );
check( 'mode: old checkbox true reads as all', 'all' === vance_dashboard_mobile_v3_mode( true ) && 'all' === vance_dashboard_mobile_v3_mode( '1' ) );
check( 'mode: old checkbox false reads as off', 'off' === vance_dashboard_mobile_v3_mode( false ) && 'off' === vance_dashboard_mobile_v3_mode( '' ) );
$GLOBALS['mods']['vance_mobile_dashboard_v3'] = 'test';
$GLOBALS['mods']['vance_mobile_dashboard_v3_testers'] = '';
check( 'test mode with an empty list shows nobody', ! vance_dashboard_mobile_v3_active() );
$GLOBALS['mods']['vance_mobile_dashboard_v3_testers'] = "someone@else.test,\n clifton@example.test ";
check( 'test mode: listed email (any case) sees it', vance_dashboard_mobile_v3_active() );
$GLOBALS['mods']['vance_mobile_dashboard_v3_testers'] = 'CLIFTON; other';
check( 'test mode: listed user name sees it', vance_dashboard_mobile_v3_active() );
$GLOBALS['mods']['vance_mobile_dashboard_v3_testers'] = 'cliftonx@example.test other';
check( 'test mode: a different account does not see it', ! vance_dashboard_mobile_v3_active() );
check( 'test mode: other account gets the v2 bar', array_keys( vance_dashboard_mobile_bar_tabs() ) === array( 'home', 'my-recipes', 'reading-list', 'ai-chats' ) );
check( 'test mode: other account gets no wrapper', '' === cap( function () { vance_dashboard_mobile_v3_home_open( 'home' ); } ) );
$GLOBALS['mods']['vance_mobile_dashboard_v3_testers'] = 'clifton@example.test';
check( 'wrapper opens on home for a tester', '<div class="vhd-home-old">' === cap( function () { vance_dashboard_mobile_v3_home_open( 'home' ); } ) );
check( 'wrapper closes on home for a tester', '</div>' === cap( function () { vance_dashboard_mobile_v3_home_close( 'home' ); } ) );
check( 'no wrapper on other tabs', '' === cap( function () { vance_dashboard_mobile_v3_home_open( 'notes' ); } ) . cap( function () { vance_dashboard_mobile_v3_home_close( 'notes' ); } ) );
$GLOBALS['mods']['vance_mobile_dashboard_v3'] = 'off';
check( 'off: no wrapper', '' === cap( function () { vance_dashboard_mobile_v3_home_open( 'home' ); } ) );
$GLOBALS['mods']['vance_mobile_dashboard_v3'] = 'all';
$GLOBALS['mods']['vance_mobile_dashboard_v2'] = false;
check( 'v2 off turns v3 off', ! vance_dashboard_mobile_v3_active() );
$GLOBALS['mods']['vance_mobile_dashboard_v2'] = true;
check( 'on: body class added', in_array( 'vhd-mob3', vance_dashboard_mobile_v3_body_class( array() ), true ) );
check( 'on: bar tabs are the four areas', array_keys( vance_dashboard_mobile_bar_tabs() ) === array( 'home', 'health-profile', 'my-recipes', 'reading-list' ) );

/* 3 bar */
$bar = cap( function () use ( $href ) { vance_dashboard_mobile_render( 'documents', $href ); } );
check( 'bar: My Health lit for documents', 1 === preg_match( '/is-active"[^>]*href="\?tab=health-profile"/', $bar ) );
check( 'bar: More not lit for documents', false === strpos( $bar, 'vhd-mob-bar__more is-active' ) );
$bar = cap( function () use ( $href ) { vance_dashboard_mobile_render( 'profile', $href ); } );
check( 'bar: More lit for profile', false !== strpos( $bar, 'vhd-mob-bar__more is-active' ) );
check( 'bar: five items', 5 === substr_count( $bar, 'vhd-mob-bar__item' ) - substr_count( $bar, 'vhd-mob-bar__item__' ) - 0 || 5 === preg_match_all( '/class="vhd-mob-bar__item/', $bar ) );
$GLOBALS['disabled'] = array( 'my-recipes' );
$bar = cap( function () use ( $href ) { vance_dashboard_mobile_render( 'home', $href ); } );
check( 'bar: a disabled tab drops its item', false === strpos( $bar, 'tab=my-recipes' ) );
$GLOBALS['disabled'] = array();

/* 4 subnav */
$nav = cap( function () use ( $href ) { vance_dashboard_mobile_v3_subnav( 'notes', $href ); } );
check( 'subnav: chips for health area', 4 === substr_count( $nav, 'vhd-subnav__chip ' ) + substr_count( $nav, 'vhd-subnav__chip"' ) );
check( 'subnav: current chip marked', 1 === preg_match( '/is-active" href="\?tab=notes" aria-current="page"/', $nav ) );
check( 'subnav: nothing on home', '' === trim( cap( function () use ( $href ) { vance_dashboard_mobile_v3_subnav( 'home', $href ); } ) ) );
check( 'subnav: nothing on profile', '' === trim( cap( function () use ( $href ) { vance_dashboard_mobile_v3_subnav( 'profile', $href ); } ) ) );
$GLOBALS['disabled'] = array( 'documents', 'notes', 'messages' );
check( 'subnav: one enabled tab prints nothing', '' === trim( cap( function () use ( $href ) { vance_dashboard_mobile_v3_subnav( 'health-profile', $href ); } ) ) );
$GLOBALS['disabled'] = array();

/* 5 link cleaner and offer */
foreach ( array( 'javascript:alert(1)', '//evil.test', 'http://', "/a b", '/a\\b', 5, null, '' ) as $bad ) {
	check( 'link refused: ' . var_export( $bad, true ), '' === vance_dashboard_mobile_v3_clean_link( $bad ) );
}
check( 'link ok: path', '/gastro-discounts/' === vance_dashboard_mobile_v3_clean_link( ' /gastro-discounts/ ' ) );
check( 'link ok: https', 'https://a.test/x' === vance_dashboard_mobile_v3_clean_link( 'https://a.test/x' ) );
check( 'offer hidden by default', null === vance_dashboard_mobile_v3_offer() );
$GLOBALS['mods']['vance_mobile_today_offer_title'] = 'Save 10%';
$GLOBALS['mods']['vance_mobile_today_offer_link']  = '/gastro-discounts/';
$GLOBALS['mods']['vance_mobile_today_offer_button'] = 'See offers';
$o = vance_dashboard_mobile_v3_offer();
check( 'offer shows once titled', $o && 'Save 10%' === $o['title'] );
check( 'offer path goes through home_url', $o && 'https://example.test/gastro-discounts/' === $o['href'] );

/* 6 today */
$GLOBALS['unread'] = 2;
$GLOBALS['step']   = array( 'title' => 'Finish <i>profile</i>', 'text' => 'T', 'cta' => 'Go', 'href' => '/p/' );
$t = cap( function () use ( $user, $href ) { vance_dashboard_mobile_v3_today( $user, $href ); } );
check( 'today: name is escaped', false !== strpos( $t, 'Hello, Ana &lt;b&gt;' ) && false === strpos( $t, '<b>' ) );
check( 'today: step title escaped', false !== strpos( $t, 'Finish &lt;i&gt;profile' ) );
check( 'today: bell says 2 new', false !== strpos( $t, 'Messages, 2 new' ) );
check( 'today: ask bar present', false !== strpos( $t, 'data-vance-askai-open="new"' ) );
check( 'today: offer present', false !== strpos( $t, 'Save 10%' ) && false !== strpos( $t, 'See offers' ) );
check( 'today: no streak or score wording', ! preg_match( '/streak|badge|score|points/i', $t ) );
$GLOBALS['unread'] = 0; $GLOBALS['step'] = null; $GLOBALS['mods']['vance_mobile_today_offer_title'] = '';
$t = cap( function () use ( $user, $href ) { vance_dashboard_mobile_v3_today( $user, $href ); } );
check( 'today: no step card when all done', false === strpos( $t, 'Your next step' ) );
check( 'today: no offer when untitled', false === strpos( $t, 'Member offer' ) );
check( 'today: no unread dot at zero', false === strpos( $t, 'vhd-today__dot' ) );
$GLOBALS['disabled'] = array( 'messages', 'ai-chats' );
$t = cap( function () use ( $user, $href ) { vance_dashboard_mobile_v3_today( $user, $href ); } );
check( 'today: bell hidden when messages off', false === strpos( $t, 'vhd-today__bell' ) );
check( 'today: ask bar hidden when VANCE-Ai off', false === strpos( $t, 'vhd-today__ask' ) );


/* 7 the trimmed old home on phones: what stays, in the CSS */
$css = (string) file_get_contents( dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub/assets/css/dashboard-mobile-v3.css' );
check( 'css: old home is no longer wholly hidden', false === strpos( $css, '.vhd-home-old { display: none; }' ) );
check( 'css: keeps the daily check-in card', false !== strpos( $css, ':not(.vhd-checkin)' ) );
check( 'css: keeps the check-in pop-up without forcing it open', false !== strpos( $css, ':not(.vhd-modal)' ) && ! preg_match( '/\.vhd-modal[^{]*\{[^}]*display\s*:\s*(block|flex)/', $css ) );
check( 'css: keeps newest articles and saved articles', false !== strpos( $css, 'vhd-fresh-title' ) && false !== strpos( $css, ':not(.vhd-cols)' ) );
check( 'css: still scoped to phones and vhd-mob3', 0 === preg_match( '/^body\.vhd-mob3 \.vhd-home-old/m', $css ) && false !== strpos( $css, '@media (max-width: 768px)' ) );

if ( $fail ) { echo "FAILED:\n - " . implode( "\n - ", $fail ) . "\n"; exit( 1 ); }
echo "OK - $pass checks passed.\n";
