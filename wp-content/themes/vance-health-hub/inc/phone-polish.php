<?php
/**
 * Phone polish for the public site: shorter pages, clearer layout.
 *
 * Off by default. One Customizer checkbox ("Phone polish") adds the body class
 * `vhh-phone-polish` and loads assets/css/phone-polish.css. Every rule in that
 * file sits under the class AND a phone-width media query, so with the checkbox
 * off nothing changes, and desktop and tablet never change.
 *
 * What it does on phones (768px and below):
 * - Home page: the seven condition tiles and the community quotes become
 *   swipe rows instead of tall stacks.
 * - Recipe hub: recipe tags, labels and facts get a readable size, and the
 *   "+" button gets a 44px tap area.
 * - Articles: the site header scrolls away so only the Save bar stays pinned
 *   at the top (saves about 60px of screen).
 * - Register page: the header "Join free" button is hidden, because the visitor
 *   is already on the sign-up form.
 *
 * Back it out: untick the box, or delete the require line in functions.php.
 *
 * @package Vance_Health_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is the phone polish switched on?
 *
 * @return bool
 */
function vance_phone_polish_active() {
	return (bool) vance_get_theme_mod( 'vance_phone_polish', false );
}

function vance_phone_polish_body_class( $classes ) {
	if ( vance_phone_polish_active() ) {
		$classes[] = 'vhh-phone-polish';
		if ( is_page_template( 'page-register.php' ) ) {
			$classes[] = 'vhh-phone-polish-register';
		}
	}
	return $classes;
}
add_filter( 'body_class', 'vance_phone_polish_body_class' );

function vance_phone_polish_enqueue() {
	if ( ! vance_phone_polish_active() ) {
		return;
	}
	$rel = '/assets/css/phone-polish.css';
	wp_enqueue_style(
		'vance-phone-polish',
		get_template_directory_uri() . $rel,
		array(),
		(string) ( @filemtime( get_template_directory() . $rel ) ?: '1' )
	);
}
// Late, so it follows every other stylesheet on the page.
add_action( 'wp_enqueue_scripts', 'vance_phone_polish_enqueue', 40 );

function vance_phone_polish_customize_register( $wp_customize ) {
	$wp_customize->add_setting( 'vance_phone_polish', array(
		'default'           => false,
		'sanitize_callback' => 'rest_sanitize_boolean',
	) );
	$wp_customize->add_control( 'vance_phone_polish', array(
		'label'       => __( 'Phone polish: shorter pages, clearer layout', 'vance-health-hub' ),
		'description' => __( 'On phones only: condition tiles and community quotes on the home page become swipe rows, recipe labels get a readable size, articles keep one bar pinned at the top instead of two, and the register page drops the header Join button. Untick to go back.', 'vance-health-hub' ),
		'section'     => 'vance_mobile_experience',
		'type'        => 'checkbox',
	) );
}
add_action( 'customize_register', 'vance_phone_polish_customize_register', 21 );
