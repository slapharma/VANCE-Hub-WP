<?php
/**
 * A small "play Daily Calm" card for visitors who are not signed in.
 *
 * Off until "Show the popup" is ticked under Tools, Daily Calm. It shows only
 * on the home page, articles, category pages and recipes, so it never covers a
 * health tool, a condition page or a sign-up form. It stores one date in the
 * browser and sends nothing to the server.
 *
 * @package Vance_Health_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * True when this request may show the popup.
 *
 * @return bool
 */
function vance_dc_popup_here() {
	if ( '1' !== (string) get_option( 'vance_dc_popup_on', '0' ) || is_user_logged_in() || is_customize_preview() || vance_is_tool_embed() ) {
		return false;
	}
	// An allow list: a new page stays quiet until it is added here.
	return is_front_page() || is_singular( array( 'post', 'vance_recipe' ) ) || is_category() || is_page( 'gastro-meal-planner' );
}

/**
 * Load the script.
 */
function vance_dc_popup_assets() {
	if ( ! vance_dc_popup_here() ) {
		return;
	}
	$file = get_template_directory() . '/assets/js/daily-calm-popup.js';
	wp_enqueue_script( 'vance-dc-popup', get_template_directory_uri() . '/assets/js/daily-calm-popup.js', array( 'vance-popups' ), file_exists( $file ) ? filemtime( $file ) : '1', true );
}
add_action( 'wp_enqueue_scripts', 'vance_dc_popup_assets' );

/**
 * Print the card, hidden until the script shows it.
 */
function vance_dc_popup_markup() {
	if ( ! vance_dc_popup_here() ) {
		return;
	}
	$play = add_query_arg( 'utm_source', 'popup', home_url( '/play/' ) );
	// Bottom left: the chat button sits bottom right. Below the cookie banner.
	echo '<aside id="vdc-pop" hidden role="dialog" aria-label="Daily Calm game" style="position:fixed;left:16px;bottom:16px;z-index:9990;width:min(320px,calc(100vw - 32px));background:#fff;color:#0A1929;border:1px solid #E2E8F0;border-radius:var(--radius-surface, 14px);box-shadow:0 10px 30px rgba(10,25,41,.18);padding:18px">'
		. '<strong style="display:block;font-size:17px;margin-bottom:4px">Can you clear today\'s maze?</strong>'
		. '<p style="margin:0 0 12px;font-size:15px">A free daily game. No account needed.</p>'
		. '<a href="' . esc_url( $play ) . '" style="display:inline-block;background:#006666;color:#fff;text-decoration:none;border-radius:var(--radius-control, 6px);padding:10px 18px;font-weight:600">Play now</a> '
		. '<button type="button" data-vdc-close style="background:none;border:0;color:#4b5f6b;padding:10px 12px;cursor:pointer;font:inherit">Not now</button>'
		. '</aside>';
}
add_action( 'wp_footer', 'vance_dc_popup_markup' );
