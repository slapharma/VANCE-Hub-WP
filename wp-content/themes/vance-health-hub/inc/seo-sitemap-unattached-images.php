<?php
/**
 * Keep unattached images out of the Jetpack image sitemap.
 *
 * Why: for an image that belongs to no post, Jetpack writes the image's own
 * attachment page as the <loc>. This site redirects every attachment page to
 * the image file, so each of those entries is a sitemap URL that returns a 301.
 * On 2026-12-18 that was 2,131 of the 2,135 "3XX redirect in sitemap" URLs that
 * Ahrefs reported. An image attached to a published post is not affected: its
 * <loc> is the post address, which returns 200.
 *
 * What it does: the filter `jetpack_sitemap_image_skip_post` tells Jetpack to
 * leave out any image with no parent post. Nothing is stored or rewritten, so
 * backing it out is deleting the require line in functions.php. Jetpack then
 * rebuilds the sitemap on its own schedule (cron hook jp_sitemap_cron_hook).
 *
 * Trade-off: the whole entry is dropped, including the direct file address in
 * <image:loc>. That includes featured images, which WordPress links through
 * _thumbnail_id and leaves with no parent post. Search engines still find an
 * image that a crawlable page shows in an ordinary <img> tag. They can miss an
 * image used only in CSS, or an original file that pages show only as resized
 * copies. Before this filter those entries were redirecting addresses, which
 * search engines ignore, so no working hint is lost.
 *
 * Not covered: an image whose parent post was deleted still falls back to the
 * attachment page. If a later crawl still shows 301 sitemap URLs, also skip
 * when get_post( $post->post_parent ) is empty.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param bool         $skip Whether an earlier callback already skips this post.
 * @param WP_Post|null $post The image attachment Jetpack is about to list.
 * @return bool True to leave the image out of the sitemap.
 */
function vance_sitemap_skip_unattached_image( $skip, $post = null ) {
	if ( $skip ) {
		return true;
	}
	if ( ! is_object( $post ) || ! isset( $post->post_parent ) ) {
		return $skip;
	}
	return 0 === (int) $post->post_parent;
}
add_filter( 'jetpack_sitemap_image_skip_post', 'vance_sitemap_skip_unattached_image', 10, 2 );
