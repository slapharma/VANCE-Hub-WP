<?php
/**
 * Let an editor set the search title of one post by hand.
 *
 * All in One SEO is switched off on this site (2026-11-30), so its per-post
 * title box does nothing. This file gives one narrow replacement: the post meta
 * key `_vance_seo_title`. When a single post or page has a value in that key,
 * the document title is exactly that value. It has no site-name suffix.
 *
 * Why it exists: three articles ranked at positions 5 to 8 with a click rate
 * under 1.1% (Search Console, 18 Sep to 15 Dec 2026). Their titles were the
 * article headings, which are long and not written for a search result.
 *
 * Rules:
 * - Only a single post or page is changed. Archives and the front page are not.
 * - An empty or missing value changes nothing, so every other page keeps its
 *   current title.
 * - The value is plain text. Tags are removed.
 * - The filter runs after seo-title.php (priority 100000) and
 *   seo-meta-length.php (priority 100001), so the hand-written title is final.
 *   An editor owns the length of a title set this way. Keep it at 60 characters
 *   or fewer.
 *
 * Back it out by deleting the require line in functions.php. The saved meta
 * values stay in the database and do no harm.
 *
 * @package Vance_Health_Hub
 * @since   2026-12-17
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return the hand-written title for the current post, or the title unchanged.
 *
 * @param string $title The finished document title.
 * @return string
 */
function vance_seo_title_override( $title ) {
	// The front page keeps its brand-first title, as in seo-title.php.
	if ( is_front_page() || ! is_singular() ) {
		return $title;
	}

	$post_id = (int) get_queried_object_id();
	if ( $post_id <= 0 ) {
		return $title;
	}

	$custom = get_post_meta( $post_id, '_vance_seo_title', true );
	if ( ! is_string( $custom ) ) {
		return $title;
	}

	$custom = trim( wp_strip_all_tags( $custom ) );
	if ( '' === $custom ) {
		return $title;
	}

	// WordPress prints a title from this filter as it is, with no escaping.
	// Decode first so an entity typed by an editor is not encoded twice.
	return esc_html( wp_specialchars_decode( $custom, ENT_QUOTES ) );
}
add_filter( 'pre_get_document_title', 'vance_seo_title_override', 100002 );
