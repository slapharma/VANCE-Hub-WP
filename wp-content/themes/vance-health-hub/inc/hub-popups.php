<?php
/**
 * Popups: who sees which one, and the rest time between them.
 *
 * Visitors who are not signed in see the VANCE-Ai popup
 * (vance_askai_script_data() in functions.php, showIntro() in vance-askai.js).
 * Signed-in members never see that one. They see the popup in this file: the
 * first step they have not done yet, in the words the member dashboard uses.
 *
 * The browser side is assets/js/vance-popups.js. Every popup registers there,
 * and it opens at most one per page view. After a popup, a DIFFERENT popup
 * waits for the rest time. How often the SAME popup returns is that popup's
 * own frequency setting.
 *
 * The member popup is off by default. It shows the name of a step only, never
 * an answer, a score or a result. The one thing it stores is the time it was
 * last shown (VANCE_MEMBER_POPUP_META), in user meta, so it follows the member
 * to another device.
 *
 * Layout: pure helpers first (tests/hub-popups.test.php), then the settings,
 * the model, the output, the AJAX handler and the Customizer controls.
 *
 * @package vance-health-hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** User meta: Unix time the member popup was last shown to this member. */
const VANCE_MEMBER_POPUP_META = '_vance_member_popup_seen';

/** How long after sign-up a member still counts as new, for the welcome line. */
const VANCE_MEMBER_POPUP_NEW_DAYS = 7;

/* =========================================================================
 * Pure helpers
 * ====================================================================== */

/**
 * Frequency choices: value => days between two showings.
 *
 * @return array
 */
function vance_member_popup_periods() {
	return array(
		'daily'   => 1,
		'weekly'  => 7,
		'monthly' => 30,
	);
}

/**
 * True when the member popup may show again.
 *
 * @param int    $last      Unix time it was last shown, 0 for never.
 * @param string $frequency A key of vance_member_popup_periods().
 * @param int    $now       Unix time now.
 * @return bool
 */
function vance_member_popup_due( $last, $frequency, $now ) {
	$last = (int) $last;
	if ( $last <= 0 ) {
		return true;
	}
	$periods = vance_member_popup_periods();
	$days    = isset( $periods[ $frequency ] ) ? $periods[ $frequency ] : $periods['weekly'];
	return ( (int) $now - $last ) >= $days * DAY_IN_SECONDS;
}

/**
 * True for the first popup after sign-up: never shown before, joined in the
 * last week, and the Self-Assessment is still the next step.
 *
 * @param int    $last       Unix time it was last shown, 0 for never.
 * @param string $registered user_registered, a UTC date string.
 * @param string $step       Next step key.
 * @param int    $now        Unix time now.
 * @return bool
 */
function vance_member_popup_is_welcome( $last, $registered, $step, $now ) {
	if ( (int) $last > 0 || 'survey' !== $step ) {
		return false;
	}
	// An empty date parses as "now" and the zero date as a negative year.
	$registered = trim( (string) $registered );
	$joined     = '' === $registered ? false : strtotime( $registered . ' UTC' );
	if ( false === $joined || $joined <= 0 ) {
		return false;
	}
	return ( (int) $now - $joined ) <= VANCE_MEMBER_POPUP_NEW_DAYS * DAY_IN_SECONDS;
}

/**
 * A URL's path without slashes at the ends, for "is this the page the button
 * goes to?".
 *
 * @param string $url URL or path.
 * @return string
 */
function vance_popup_path( $url ) {
	$path = wp_parse_url( (string) $url, PHP_URL_PATH );
	return is_string( $path ) ? trim( $path, '/' ) : '';
}

/* =========================================================================
 * Settings
 * ====================================================================== */

/**
 * Keep a frequency value inside the list.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function vance_member_popup_sanitize_frequency( $value ) {
	return is_string( $value ) && array_key_exists( $value, vance_member_popup_periods() ) ? $value : 'weekly';
}

/**
 * Keep a placement value inside the list.
 *
 * @param mixed $value Raw value.
 * @return string 'articles' or 'all'.
 */
function vance_member_popup_sanitize_where( $value ) {
	return 'all' === $value ? 'all' : 'articles';
}

/**
 * Keep the rest time between 0 hours (no rest) and 168 (one week).
 *
 * @param mixed $value Raw value.
 * @return int
 */
function vance_popup_sanitize_rest_hours( $value ) {
	return is_numeric( $value ) ? max( 0, min( 168, (int) $value ) ) : 24;
}

/**
 * Hours a different popup waits after any popup.
 *
 * @return int
 */
function vance_popup_rest_hours() {
	return vance_popup_sanitize_rest_hours( vance_get_theme_mod( 'vance_popup_rest_hours', 24 ) );
}

/** The built-in welcome line. */
function vance_member_popup_welcome_default() {
	return __( 'Welcome to the Hub. Start here.', 'vance-health-hub' );
}

/**
 * True when this page may show the member popup.
 *
 * vance_ai_source_post_types() includes 'page', so the VANCE-Ai popup also
 * shows on ordinary pages. For members, "articles" means articles only: a
 * member on the dashboard or a tool is already doing something.
 *
 * @return bool
 */
function vance_member_popup_page_ok() {
	if ( is_404() || vance_is_tool_embed() ) {
		return false;
	}
	if ( 'all' === vance_member_popup_sanitize_where( vance_get_theme_mod( 'vance_member_popup_where', 'articles' ) ) ) {
		return ! is_page_template( 'page-dashboard.php' ) && ! is_page( array( 'dashboard', 'login', 'ask-ai' ) );
	}
	$types = array_values( array_diff( vance_ai_source_post_types(), array( 'page' ) ) );
	return array() !== $types && is_singular( $types );
}

/* =========================================================================
 * Model
 * ====================================================================== */

/**
 * What the member popup shows on this request, or null for no popup.
 *
 * The cheap checks come first, so a page view where nothing is due reads no
 * tool history.
 *
 * @return array|null member, label, welcome (bool), welcome_text, title, text, cta, href.
 */
function vance_member_popup_model() {
	if ( ! is_user_logged_in() || ! (bool) vance_get_theme_mod( 'vance_member_popup', false ) || ! vance_member_popup_page_ok() ) {
		return null;
	}
	$user = wp_get_current_user();
	$now  = time();
	$last = (int) get_user_meta( $user->ID, VANCE_MEMBER_POPUP_META, true );
	$freq = vance_member_popup_sanitize_frequency( vance_get_theme_mod( 'vance_member_popup_frequency', 'weekly' ) );
	if ( ! vance_member_popup_due( $last, $freq, $now ) ) {
		return null;
	}

	$progress = vance_hub_dashboard_progress( $user->ID );
	$key      = vance_hub_dashboard_next_step( $progress['state'], $progress['enabled'] );
	if ( '' === $key ) {
		return null;
	}
	$steps = vance_hub_dashboard_steps( vance_hub_dashboard_tools_by_mod() );
	$step  = $steps[ $key ];
	if ( 'profile' === $key ) {
		// The dashboard's own link is relative to the dashboard page.
		$step['href'] = home_url( '/dashboard/?tab=health-profile' );
	}
	if ( '' === $step['href'] ) {
		return null;
	}

	// Do not send a member to the page they are on.
	$here = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	if ( '' !== vance_popup_path( $step['href'] ) && vance_popup_path( $here ) === vance_popup_path( $step['href'] ) ) {
		return null;
	}

	$welcome = trim( (string) vance_get_theme_mod( 'vance_member_popup_welcome', '' ) );
	return array(
		// Tells two members on one browser apart, without showing the user id.
		'member'       => substr( wp_hash( 'vance_member_popup_' . $user->ID ), 0, 12 ),
		'label'        => function_exists( 'vance_hub_look_text' ) ? vance_hub_look_text( 'vance_hub_text_dash_step_label' ) : __( 'Your next step', 'vance-health-hub' ),
		'welcome'      => vance_member_popup_is_welcome( $last, $user->user_registered, $key, $now ),
		'welcome_text' => '' !== $welcome ? $welcome : vance_member_popup_welcome_default(),
		'title'        => $step['title'],
		'text'         => $step['text'],
		'cta'          => $step['cta'],
		'href'         => $step['href'],
	);
}

/* =========================================================================
 * Output
 * ====================================================================== */

/**
 * The popup markup. It stays hidden until vance-popups.js opens it, so a
 * browser without JavaScript never shows it.
 *
 * @param array  $m      vance_member_popup_model().
 * @param string $record AJAX address that records the showing, '' to record nothing.
 * @param string $nonce  Nonce for that address.
 * @return string
 */
function vance_member_popup_html( $m, $record, $nonce ) {
	// A native dialog: closed until vance-popups.js calls showModal().
	$html  = '<dialog class="vance-mpop" id="vance-member-popup" aria-labelledby="vance-mpop-title" tabindex="-1"';
	$html .= ' data-welcome="' . ( $m['welcome'] ? '1' : '0' ) . '" data-member="' . esc_attr( $m['member'] ) . '"';
	$html .= ' data-record="' . esc_url( $record ) . '" data-nonce="' . esc_attr( $nonce ) . '">';
	$html .= '<span class="vance-mpop__burst" aria-hidden="true">';
	for ( $i = 0; $i < 20; $i++ ) {
		$html .= '<i style="--a:' . ( $i * 18 ) . 'deg"></i>';
	}
	$html .= '</span><div class="vance-mpop__card">';
	$html .= '<button type="button" class="vance-mpop__close" data-mpop-close aria-label="' . esc_attr__( 'Close', 'vance-health-hub' ) . '"><span aria-hidden="true">&times;</span></button>';
	$html .= '<p class="vance-mpop__label">' . esc_html( $m['label'] ) . '</p>';
	if ( $m['welcome'] ) {
		$html .= '<p class="vance-mpop__welcome">' . esc_html( $m['welcome_text'] ) . '</p>';
	}
	$html .= '<h2 class="vance-mpop__title" id="vance-mpop-title">' . esc_html( $m['title'] ) . '</h2>';
	$html .= '<p class="vance-mpop__text">' . esc_html( $m['text'] ) . '</p>';
	$html .= '<div class="vance-mpop__row"><a class="vance-mpop__cta" href="' . esc_url( $m['href'] ) . '">' . esc_html( $m['cta'] ) . '</a>';
	$html .= '<button type="button" class="vance-mpop__later" data-mpop-close>' . esc_html__( 'Not now', 'vance-health-hub' ) . '</button></div>';
	return $html . '</div></dialog>';
}

/**
 * Decide whether the member popup can open on this page view. If it can, keep
 * the page out of every page cache, load the stylesheet and print the markup.
 *
 * The page then holds one member's next step and nonce, so a shared cache must
 * never store it. This runs on template_redirect because headers must go out
 * before the page starts to print: wp_enqueue_scripts is already too late.
 */
function vance_member_popup_setup() {
	$model = vance_member_popup_model();
	if ( null === $model ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	// No-op when LiteSpeed is inactive.
	do_action( 'litespeed_control_set_nocache', 'member popup' );

	add_action(
		'wp_enqueue_scripts',
		function () {
			$file = '/assets/css/vance-popups.css';
			wp_enqueue_style(
				'vance-popups',
				get_template_directory_uri() . $file,
				array( 'vance-main-style' ),
				@filemtime( get_template_directory() . $file ) ?: '1.0.0'
			);
		},
		20
	);
	add_action(
		'wp_footer',
		function () use ( $model ) {
			// The Customizer preview shows the popup but must not use up the
			// administrator's own showing.
			// A relative address keeps the request on the page's own host. On another
			// host (www or not) the browser would not send the login cookie.
			$record = is_customize_preview() ? '' : admin_url( 'admin-ajax.php', 'relative' );
			echo vance_member_popup_html( $model, $record, wp_create_nonce( 'vance_member_popup' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in vance_member_popup_html().
		}
	);
}
add_action( 'template_redirect', 'vance_member_popup_setup', 20 );

/* =========================================================================
 * AJAX
 * ====================================================================== */

/**
 * Record that the current member saw the popup. It takes no value from the
 * request: the member is the session, the time is the server's.
 */
function vance_member_popup_seen() {
	if ( ! check_ajax_referer( 'vance_member_popup', 'nonce', false ) || ! is_user_logged_in() ) {
		wp_send_json_error( null, 403 );
		return;
	}
	update_user_meta( get_current_user_id(), VANCE_MEMBER_POPUP_META, time() );
	wp_send_json_success();
}
add_action( 'wp_ajax_vance_member_popup_seen', 'vance_member_popup_seen' );

/* =========================================================================
 * Customizer
 * ====================================================================== */

/**
 * The "Popups" section. Its panel and order are set in
 * inc/customizer-structure.php. In the section: the shared rest time (5), the
 * member popup (10), then the visitor popup (30), whose controls are
 * registered with the rest of VANCE-Ai in functions.php, then the guide popup
 * (40) and the save popup (50) from inc/visitor-popups.php.
 *
 * @param WP_Customize_Manager $wp_customize Manager.
 */
function vance_popups_customize_register( $wp_customize ) {
	$wp_customize->add_section( 'vance_popups_settings', array(
		'title'       => __( 'Popups', 'vance-health-hub' ),
		'description' => __( 'Signed-in members see the member popup. Visitors who are not signed in see the visitor popup, which introduces VANCE-Ai. Visitors can also see the free guide popup and the save for later popup, on articles. Only one popup opens in a page view. When more than one can open, they take turns.', 'vance-health-hub' ),
		'panel'       => 'vance_advanced_panel',
	) );

	$wp_customize->add_setting( 'vance_member_popup', array(
		'default'           => false,
		'sanitize_callback' => 'wp_validate_boolean',
	) );
	$wp_customize->add_control( 'vance_member_popup', array(
		'label'       => __( 'Show the member popup', 'vance-health-hub' ),
		'description' => __( 'Shows a signed-in member the first step they have not done: Self-Assessment, Health Profile, meal plan or nutrition check. The wording comes from VanceHubClub, "Member dashboard: text". It stops when every step is done.', 'vance-health-hub' ),
		'section'     => 'vance_popups_settings',
		'type'        => 'checkbox',
	) );

	$wp_customize->add_setting( 'vance_member_popup_where', array(
		'default'           => 'articles',
		'sanitize_callback' => 'vance_member_popup_sanitize_where',
	) );
	$wp_customize->add_control( 'vance_member_popup_where', array(
		'label'   => __( 'Member popup: where it shows', 'vance-health-hub' ),
		'section' => 'vance_popups_settings',
		'type'    => 'select',
		'choices' => array(
			'articles' => __( 'Articles only', 'vance-health-hub' ),
			'all'      => __( 'Every page except the dashboard, sign-in and VANCE-Ai', 'vance-health-hub' ),
		),
	) );

	$wp_customize->add_setting( 'vance_member_popup_frequency', array(
		'default'           => 'weekly',
		'sanitize_callback' => 'vance_member_popup_sanitize_frequency',
	) );
	$wp_customize->add_control( 'vance_member_popup_frequency', array(
		'label'   => __( 'Member popup: how often one member sees it', 'vance-health-hub' ),
		'section' => 'vance_popups_settings',
		'type'    => 'select',
		'choices' => array(
			'daily'   => __( 'Once a day', 'vance-health-hub' ),
			'weekly'  => __( 'Once a week', 'vance-health-hub' ),
			'monthly' => __( 'Once a month', 'vance-health-hub' ),
		),
	) );

	$wp_customize->add_setting( 'vance_member_popup_welcome', array(
		'default'           => '',
		'sanitize_callback' => 'sanitize_text_field',
	) );
	$wp_customize->add_control( 'vance_member_popup_welcome', array(
		'label'       => __( 'Member popup: welcome line', 'vance-health-hub' ),
		/* translators: %s: the built-in welcome line. */
		'description' => sprintf( __( 'Shows once, to a member who joined in the last seven days. Blank uses "%s"', 'vance-health-hub' ), vance_member_popup_welcome_default() ),
		'section'     => 'vance_popups_settings',
		'type'        => 'text',
	) );

	$wp_customize->add_setting( 'vance_popup_rest_hours', array(
		'default'           => 24,
		'sanitize_callback' => 'vance_popup_sanitize_rest_hours',
	) );
	$wp_customize->add_control( 'vance_popup_rest_hours', array(
		'label'       => __( 'Rest time between two different popups (hours)', 'vance-health-hub' ),
		'description' => __( 'From 0 (no rest) to 168 (one week). The welcome popup after sign-up does not wait.', 'vance-health-hub' ),
		'section'     => 'vance_popups_settings',
		'priority'    => 5,
		'type'        => 'number',
		'input_attrs' => array( 'min' => 0, 'max' => 168, 'step' => 1 ),
	) );
}
add_action( 'customize_register', 'vance_popups_customize_register', 20 );
