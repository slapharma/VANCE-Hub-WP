<?php
/**
 * Member dashboard on phones: bottom tab bar, tidy header, calmer cards.
 *
 * WHAT THIS DOES
 * --------------
 * Under 769px wide the dashboard used to be a desktop sidebar squeezed behind a
 * small hamburger, with desktop-sized cards stacked one after another. This
 * file adds the phone layout on top of it, without touching what the tabs
 * contain:
 *
 *   - a bottom tab bar (Home, Recipes, Library, VANCE-Ai, More). "More" opens
 *     the existing side menu, so every tab stays reachable;
 *   - a dimmed backdrop behind the side menu that closes it when tapped;
 *   - a compact header, bigger tap targets, no hover lift, no zoom on form fields.
 *
 * It is CSS plus one small markup block. Desktop is not changed: every rule is
 * inside a max-width: 768px query, and the bar and backdrop are display:none
 * above that.
 *
 * SWITCH
 * ------
 * Appearance → Customize → Mobile experience → "Mobile dashboard: new phone
 * layout". On by default. Off removes the body class, the stylesheet and the
 * markup, so the dashboard looks as it did before.
 *
 * Nothing here reads or writes member data.
 *
 * @package vance-health-hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is the new phone layout on, and are we on the member dashboard?
 *
 * The dashboard page has no assigned template: WordPress finds
 * page-dashboard.php by its slug, so the slug is tested as well.
 */
function vance_dashboard_mobile_active() {
	if ( ! function_exists( 'is_page' ) || ! ( is_page( 'dashboard' ) || is_page_template( 'page-dashboard.php' ) ) ) {
		return false;
	}
	if ( ! is_user_logged_in() ) {
		return false;
	}
	return (bool) vance_get_theme_mod( 'vance_mobile_dashboard_v2', true );
}

function vance_dashboard_mobile_body_class( $classes ) {
	if ( vance_dashboard_mobile_active() ) {
		$classes[] = 'vhd-mob';
	}
	return $classes;
}
add_filter( 'body_class', 'vance_dashboard_mobile_body_class' );

function vance_dashboard_mobile_enqueue() {
	if ( ! vance_dashboard_mobile_active() ) {
		return;
	}
	$file = get_template_directory() . '/assets/css/dashboard-mobile.css';
	// Priority 22: after the main, hub-dashboard (20) and tabs (21) stylesheets.
	wp_enqueue_style(
		'vance-dashboard-mobile',
		get_template_directory_uri() . '/assets/css/dashboard-mobile.css',
		array( 'vance-main-style' ),
		@filemtime( $file ) ?: '1.0.0'
	);
}
add_action( 'wp_enqueue_scripts', 'vance_dashboard_mobile_enqueue', 22 );

/**
 * The tabs that get a place in the bar. Each one shows only when that tab is
 * switched on in Customize → Member Dashboard, so the bar never links to a tab
 * that would bounce back to home.
 *
 * @return array<string,array{label:string,icon:string}>
 */
function vance_dashboard_mobile_bar_tabs() {
	/**
	 * Lets inc/dashboard-mobile-v3.php swap in its five areas. An entry may carry
	 * 'tabs': the tab slugs that count as being inside it (default: its own key).
	 */
	return apply_filters( 'vance_dashboard_mobile_bar_tabs', array(
		'home'         => array(
			'label' => 'Home',
			'icon'  => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
		),
		'my-recipes'   => array(
			'label' => 'Recipes',
			'icon'  => '<path d="M6 3v8a3 3 0 0 0 3 3v7"/><path d="M9 3v6"/><path d="M12 3v8a3 3 0 0 1-3 3"/><path d="M18 3c-2 1-3 3.5-3 7 0 2 1 3 3 3v8"/>',
		),
		'reading-list' => array(
			'label' => 'Library',
			'icon'  => '<path d="M4 5a2 2 0 0 1 2-2h12v16H6a2 2 0 0 0-2 2z"/><path d="M4 21V5"/><path d="M8 7h6"/>',
		),
		'ai-chats'     => array(
			'label' => 'VANCE-Ai',
			'icon'  => '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/>',
		),
	) );
}

/**
 * Print the bottom bar and the side-menu backdrop. Called once from
 * page-dashboard.php, after </main>. $tab_href turns a tab slug into its link
 * (the same closure the side menu uses, so a preview keeps its query string).
 *
 * @param string   $current_tab The tab being shown.
 * @param callable $tab_href    Slug => href.
 */
function vance_dashboard_mobile_render( $current_tab, $tab_href ) {
	if ( ! vance_dashboard_mobile_active() ) {
		return;
	}
	// A tab is "current" in its own bar item, or in the bar item whose 'tabs'
	// list holds it. "More" is lit when no bar item is.
	$bar_tabs   = vance_dashboard_mobile_bar_tabs();
	$tab_active = function ( $slug, $tab ) use ( $current_tab ) {
		return in_array( $current_tab, isset( $tab['tabs'] ) ? $tab['tabs'] : array( $slug ), true );
	};
	$more_open  = true;
	foreach ( $bar_tabs as $slug => $tab ) {
		if ( vance_dashboard_feature_enabled( $slug ) && $tab_active( $slug, $tab ) ) {
			$more_open = false;
		}
	}
	?>
	<div class="vhd-mob-backdrop" id="vhd-mob-backdrop" hidden></div>
	<nav class="vhd-mob-bar" aria-label="<?php esc_attr_e( 'Dashboard', 'vance-health-hub' ); ?>">
		<?php foreach ( $bar_tabs as $slug => $tab ) :
			if ( ! vance_dashboard_feature_enabled( $slug ) ) {
				continue;
			}
			$active = $tab_active( $slug, $tab );
			?>
			<a class="vhd-mob-bar__item<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( call_user_func( $tab_href, $slug ) ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
				<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $tab['icon']; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed literals above. ?></svg>
				<span><?php echo esc_html( $tab['label'] ); ?></span>
			</a>
		<?php endforeach; ?>
		<button type="button" class="vhd-mob-bar__item vhd-mob-bar__more<?php echo $more_open ? ' is-active' : ''; ?>" id="vhd-mob-more" aria-controls="sidebar" aria-expanded="false">
			<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
			<span><?php esc_html_e( 'More', 'vance-health-hub' ); ?></span>
		</button>
	</nav>
	<script>
	( function () {
		var side = document.getElementById( 'sidebar' );
		var back = document.getElementById( 'vhd-mob-backdrop' );
		var more = document.getElementById( 'vhd-mob-more' );
		if ( ! side || ! back || ! more ) { return; }
		function sync() {
			var open = side.classList.contains( 'active' );
			back.hidden = ! open;
			more.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			document.documentElement.classList.toggle( 'vhd-mob-lock', open );
		}
		more.addEventListener( 'click', function () { side.classList.toggle( 'active' ); sync(); } );
		back.addEventListener( 'click', function () { side.classList.remove( 'active' ); sync(); } );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && side.classList.contains( 'active' ) ) { side.classList.remove( 'active' ); sync(); }
		} );
		// The existing ☰ and ✕ buttons call toggleSidebar(); follow along.
		if ( 'MutationObserver' in window ) {
			new MutationObserver( sync ).observe( side, { attributes: true, attributeFilter: [ 'class' ] } );
		}
		// A tap on a menu link moves to another page; nothing to close.
		sync();
	} )();
	</script>
	<?php
}

function vance_dashboard_mobile_customize_register( $wp_customize ) {
	$wp_customize->add_setting( 'vance_mobile_dashboard_v2', array(
		'default'           => true,
		'sanitize_callback' => 'rest_sanitize_boolean',
	) );
	$wp_customize->add_control( 'vance_mobile_dashboard_v2', array(
		'label'       => __( 'Mobile dashboard: new phone layout', 'vance-health-hub' ),
		'description' => __( 'On phones, the member dashboard gets a bottom tab bar, a compact header and larger tap targets. Turn off to go back to the previous layout. Desktop is not affected.', 'vance-health-hub' ),
		'section'     => 'vance_mobile_experience',
		'type'        => 'checkbox',
	) );
}
add_action( 'customize_register', 'vance_dashboard_mobile_customize_register', 20 );
