<?php
/**
 * Retired pages — send a withdrawn URL somewhere useful instead of nowhere.
 *
 * When a page is taken out of service its WP Page is trashed, which makes its
 * URL 404. That is fine for a page nobody ever linked to and wrong for one
 * anybody might have bookmarked, so each retired slug gets a permanent home
 * here and a 301 to it.
 *
 * A 301 is cached hard by browsers and by search engines. Adding a slug here
 * is therefore close to irreversible from the visitor's side: if the page is
 * ever brought back, remove its row FIRST and expect the redirect to keep
 * firing for people who have already seen it. That is also why the redirect
 * runs on the request path rather than on the post — an untrashed page would
 * otherwise still be swallowed by its own redirect.
 *
 * @package vance-health-hub
 * @since   2026-08-28
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * retired slug => the SLUG of the page that replaces it.
 *
 * A slug, not a path, and resolved through get_page_by_path() below, because a
 * hard-coded path lands one hop short. The first version of this file sent
 * /our-heritage/ to '/about/' -- which is not the About page, it is a slug
 * WordPress itself 301s to /about-us/. That made a two-hop chain out of a
 * redirect whose whole job is to be the last one. Letting WordPress name the
 * destination also means a future slug change carries the redirect with it.
 *
 * @return array<string, array{slug: string, path: string}>
 */
function vance_retired_redirects() {
	return array(
		/*
		 * Our Heritage, retired 2026-08-28. An unlinked clone of About Us:
		 * nothing on the site pointed at it — not the menus, not the footer,
		 * not the homepage — so About is both the honest destination and
		 * where its content already lives in a maintained form.
		 *
		 * Its ~200 Customizer settings were deleted from customizer-pages.php,
		 * but the saved `vance_heritage_*` theme mods are deliberately left in
		 * the database. They cost nothing, and they are the only copy of what
		 * that page said.
		 */
		'our-heritage' => array( 'slug' => 'about-us', 'path' => '/about-us/' ),

		/*
		 * Deleted 2026-09-01 as a duplicate. Two articles covered the same
		 * Guts UK "Let's Talk Guts" campaign, running the same 13–19 July
		 * dates, published a day apart: this one and the one it now points at.
		 * They were competing with each other for the same story, and the
		 * related-post widget was giving both the same 15 inbound links.
		 *
		 * The surviving article is the destination rather than the other way
		 * round because that is the one that was kept; this one is trashed,
		 * not deleted outright, so its text is recoverable from the WP trash
		 * if the wrong one turns out to have been kept.
		 */
		'new-uk-campaign-launches-to-break-the-silence-around-digestive-symptoms' => array(
			'slug' => 'guts-uk-launches-week-long-campaign-to-break-digestive-health-taboo',
			'path' => '/guts-uk-launches-week-long-campaign-to-break-digestive-health-taboo/',
		),

		/*
		 * Renamed 2026-12-01, not retired. The site moved from an IBD focus to
		 * a Gastro one, so the discounts page slug went from ibd-discounts to
		 * gastro-discounts. Same page, same template (page-ibd-discounts.php,
		 * whose file name is internal and was kept). The scheme pages under
		 * /ibd-discount/<name>/ are redirected in inc/discount-cpt.php.
		 */
		'ibd-discounts' => array( 'slug' => 'gastro-discounts', 'path' => '/gastro-discounts/' ),
	);
}

/**
 * Add the current request's query string to a redirect target.
 *
 * Shared with the old scheme-address redirect in inc/discount-cpt.php.
 *
 * @param string $target Absolute URL to redirect to.
 * @return string
 */
function vance_redirect_keep_query( $target ) {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return $target;
	}
	$query = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_QUERY );
	if ( ! is_string( $query ) || '' === $query ) {
		return $target;
	}
	return $target . ( false === strpos( $target, '?' ) ? '?' : '&' ) . $query;
}

/**
 * 301 a retired slug to its replacement.
 *
 * Runs on the request path, not on the queried object, so it works whether the
 * page is trashed, deleted, or still published.
 *
 * @return void
 */
function vance_retired_redirect() {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}

	$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
	if ( ! is_string( $path ) ) {
		return;
	}

	$slug = trim( $path, '/' );
	// Only ever a top-level slug. A deeper path that merely starts with one
	// is somebody else's URL.
	if ( $slug === '' || strpos( $slug, '/' ) !== false ) {
		return;
	}

	$map = vance_retired_redirects();
	if ( ! isset( $map[ $slug ] ) ) {
		return;
	}

	// Resolve to the canonical permalink so this is the only hop. The literal
	// path is a last resort for a site where that page has been renamed or
	// removed -- it will chain through WordPress's own canonical redirect, which
	// is still better than a 404.
	// Posts as well as pages: a retired URL can be replaced by either, and
	// get_page_by_path() looks only at pages unless told otherwise. Without
	// this a post destination silently falls through to the literal path
	// below, which happens to be right today only because permalinks are
	// /%postname%/ — it would break the day that setting changes.
	$dest   = $map[ $slug ];
	$page   = get_page_by_path( $dest['slug'], OBJECT, array( 'page', 'post' ) );

	// A RENAMED page (not a retired one) can sit here before its slug change
	// reaches the database: the code is deployed, the page still answers at the
	// old slug, and the new slug does not exist yet. A 301 to the literal path
	// would then send visitors to a 404, and browsers cache a 301 hard. While
	// the destination is missing and the old page is still published, serve it.
	if ( ! $page ) {
		$current = get_page_by_path( $slug, OBJECT, array( 'page', 'post' ) );
		if ( $current && 'publish' === $current->post_status ) {
			return;
		}
	}

	$target = $page ? get_permalink( $page ) : home_url( $dest['path'] );

	// A row whose destination is its own slug would loop the browser. Checked
	// before the query string is added, so the comparison is path to path.
	if ( untrailingslashit( $target ) === untrailingslashit( home_url( $path ) ) ) {
		return;
	}

	// Keep the visitor's query string: a filtered link such as ?cat=... or a
	// campaign tag must survive the hop.
	wp_safe_redirect( vance_redirect_keep_query( $target ), 301 );
	exit;
}
add_action( 'template_redirect', 'vance_retired_redirect', 1 );
