<?php
/**
 * Member dashboard on phones, version 3: five areas and a "Today" screen.
 *
 * WHAT THIS DOES
 * --------------
 * The phone bar from version 2 (inc/dashboard-mobile.php) listed four tabs and
 * a "More" button over a 13-item side menu. Version 3 groups those tabs into
 * four areas the member can find with a thumb:
 *
 *   Today      home
 *   My Health  health-profile, documents, notes, messages
 *   Eat        my-recipes, tools, discounts
 *   Learn      reading-list, courses, searches, ai-chats
 *   More       opens the existing side menu, so every tab (profile included)
 *              stays reachable
 *
 * Inside an area, a row of chips switches between its tabs. On the home tab a
 * "Today" block sits on top: a greeting, a bell for unread messages, the
 * member's next step, an "Ask VANCE-Ai" bar and, only when set, one member
 * offer.
 *
 * SWITCH
 * ------
 * Appearance, Customize, "Bottom navigation & phone components", "Mobile
 * dashboard: Today screen and five areas". OFF by default. It needs the version
 * 2 phone layout to be on too. Off removes the body class, the stylesheet, the
 * chips and the Today block, and the bar goes back to version 2.
 *
 * WHAT IT DOES NOT DO
 * -------------------
 * It reads no health data beyond what the dashboard home already reads (the
 * next step comes from vance_hub_dashboard_progress()). It writes nothing. It
 * has no streaks, badges or scores, and the next step carries no judgement.
 * The daily check-in from the design prototype is left out on purpose: it
 * would store health data, which needs the privacy policy to cover it first.
 *
 * @package vance-health-hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The areas, in bar order. 'tab' is the tab the bar item links to; 'tabs' are
 * the tabs that count as being inside the area.
 *
 * @return array<string,array{label:string,tab:string,tabs:string[],icon:string}>
 */
function vance_dashboard_mobile_v3_groups() {
	return array(
		'today'  => array(
			'label' => 'Today',
			'tab'   => 'home',
			'tabs'  => array( 'home' ),
			'icon'  => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
		),
		'health' => array(
			'label' => 'My Health',
			'tab'   => 'health-profile',
			'tabs'  => array( 'health-profile', 'documents', 'notes', 'messages' ),
			'icon'  => '<path d="M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.5-7 10-7 10z"/>',
		),
		'eat'    => array(
			'label' => 'Eat',
			'tab'   => 'my-recipes',
			'tabs'  => array( 'my-recipes', 'tools', 'discounts' ),
			'icon'  => '<path d="M6 3v8a3 3 0 0 0 3 3v7"/><path d="M9 3v6"/><path d="M12 3v8a3 3 0 0 1-3 3"/><path d="M18 3c-2 1-3 3.5-3 7 0 2 1 3 3 3v8"/>',
		),
		'learn'  => array(
			'label' => 'Learn',
			'tab'   => 'reading-list',
			'tabs'  => array( 'reading-list', 'courses', 'searches', 'ai-chats' ),
			'icon'  => '<path d="M4 5a2 2 0 0 1 2-2h12v16H6a2 2 0 0 0-2 2z"/><path d="M4 21V5"/><path d="M8 7h6"/>',
		),
	);
}

/**
 * Which area a tab belongs to, or '' when it is in none (profile, for one).
 *
 * @param string $tab Tab slug.
 * @return string Area id.
 */
function vance_dashboard_mobile_v3_group_for( $tab ) {
	foreach ( vance_dashboard_mobile_v3_groups() as $id => $group ) {
		if ( in_array( $tab, $group['tabs'], true ) ) {
			return $id;
		}
	}
	return '';
}

/**
 * The saved mode: 'off', 'test' (only the listed accounts) or 'all'. A boolean
 * true or '1' from an earlier save of the checkbox reads as 'all'.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function vance_dashboard_mobile_v3_mode( $value ) {
	if ( true === $value || '1' === $value || 1 === $value ) {
		return 'all';
	}
	return in_array( $value, array( 'test', 'all' ), true ) ? $value : 'off';
}

/**
 * Is this account on the tester list? The list holds email addresses or user
 * names, separated by commas, spaces or new lines. Case is ignored.
 *
 * @param object $user WP_User (needs user_email and user_login).
 * @param string $list Saved list.
 * @return bool
 */
function vance_dashboard_mobile_v3_listed( $user, $list ) {
	$want = array_filter( array_map( 'strtolower', preg_split( '/[\s,;]+/', (string) $list ) ) );
	if ( ! $user || ! $want ) {
		return false;
	}
	$mine = array_filter( array( strtolower( (string) $user->user_email ), strtolower( (string) $user->user_login ) ) );
	return (bool) array_intersect( $want, $mine );
}

/**
 * Is version 3 on, on the dashboard, for this viewer?
 */
function vance_dashboard_mobile_v3_active() {
	if ( ! function_exists( 'vance_dashboard_mobile_active' ) || ! vance_dashboard_mobile_active() ) {
		return false;
	}
	$mode = vance_dashboard_mobile_v3_mode( vance_get_theme_mod( 'vance_mobile_dashboard_v3', 'off' ) );
	if ( 'all' === $mode ) {
		return true;
	}
	if ( 'test' === $mode ) {
		return vance_dashboard_mobile_v3_listed( wp_get_current_user(), (string) vance_get_theme_mod( 'vance_mobile_dashboard_v3_testers', '' ) );
	}
	return false;
}

function vance_dashboard_mobile_v3_body_class( $classes ) {
	if ( vance_dashboard_mobile_v3_active() ) {
		$classes[] = 'vhd-mob3';
	}
	return $classes;
}
add_filter( 'body_class', 'vance_dashboard_mobile_v3_body_class' );

function vance_dashboard_mobile_v3_enqueue() {
	if ( ! vance_dashboard_mobile_v3_active() ) {
		return;
	}
	$file = get_template_directory() . '/assets/css/dashboard-mobile-v3.css';
	wp_enqueue_style(
		'vance-dashboard-mobile-v3',
		get_template_directory_uri() . '/assets/css/dashboard-mobile-v3.css',
		array( 'vance-dashboard-mobile' ),
		@filemtime( $file ) ?: '1.0.0'
	);
}
add_action( 'wp_enqueue_scripts', 'vance_dashboard_mobile_v3_enqueue', 23 );

/**
 * Swap the bar's four tabs for the four areas. Each entry keeps the tab slug
 * as its key (so vance_dashboard_feature_enabled() still gates it) and gains
 * 'tabs', which the bar uses to mark the area as current.
 *
 * @param array $tabs Version 2 tabs.
 * @return array
 */
function vance_dashboard_mobile_v3_bar_tabs( $tabs ) {
	if ( ! vance_dashboard_mobile_v3_active() ) {
		return $tabs;
	}
	$out = array();
	foreach ( vance_dashboard_mobile_v3_groups() as $group ) {
		$out[ $group['tab'] ] = array(
			'label' => $group['label'],
			'icon'  => $group['icon'],
			'tabs'  => $group['tabs'],
		);
	}
	return $out;
}
add_filter( 'vance_dashboard_mobile_bar_tabs', 'vance_dashboard_mobile_v3_bar_tabs' );

/**
 * A link a site owner typed: an http(s) address with a host, or a path that
 * starts with one slash. Anything else is empty.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function vance_dashboard_mobile_v3_clean_link( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$value = trim( $value );
	if ( '' === $value || preg_match( '/[\s\\\\\x00-\x1f]/', $value ) ) {
		return '';
	}
	if ( 0 === strpos( $value, '/' ) && 0 !== strpos( $value, '//' ) ) {
		return $value;
	}
	if ( preg_match( '#^https?://[^/]+#i', $value ) ) {
		return $value;
	}
	return '';
}

/**
 * The member offer for the Today screen. Empty until a title is saved, so
 * nothing shows by default.
 *
 * @return array{title:string,text:string,button:string,href:string}|null
 */
function vance_dashboard_mobile_v3_offer() {
	$title = trim( (string) vance_get_theme_mod( 'vance_mobile_today_offer_title', '' ) );
	if ( '' === $title ) {
		return null;
	}
	$href = vance_dashboard_mobile_v3_clean_link( (string) vance_get_theme_mod( 'vance_mobile_today_offer_link', '' ) );
	return array(
		'title'  => $title,
		'text'   => trim( (string) vance_get_theme_mod( 'vance_mobile_today_offer_text', '' ) ),
		'button' => trim( (string) vance_get_theme_mod( 'vance_mobile_today_offer_button', '' ) ),
		'href'   => '' === $href ? '' : ( 0 === strpos( $href, '/' ) ? home_url( $href ) : $href ),
	);
}

/**
 * Chips that switch between the tabs of the current area. Prints nothing
 * outside an area, or when the area has fewer than two enabled tabs.
 *
 * @param string   $current_tab Tab being shown.
 * @param callable $tab_href    Slug => href.
 */
function vance_dashboard_mobile_v3_subnav( $current_tab, $tab_href ) {
	if ( ! vance_dashboard_mobile_v3_active() ) {
		return;
	}
	$id = vance_dashboard_mobile_v3_group_for( $current_tab );
	if ( '' === $id ) {
		return;
	}
	$groups = vance_dashboard_mobile_v3_groups();
	$chips  = array();
	foreach ( $groups[ $id ]['tabs'] as $slug ) {
		if ( ! vance_dashboard_feature_enabled( $slug ) ) {
			continue;
		}
		$chips[ $slug ] = vance_dashboard_feature_label( $slug );
	}
	if ( count( $chips ) < 2 ) {
		return;
	}
	?>
	<nav class="vhd-subnav" aria-label="<?php echo esc_attr( $groups[ $id ]['label'] ); ?>">
		<?php foreach ( $chips as $slug => $label ) : ?>
			<a class="vhd-subnav__chip<?php echo $slug === $current_tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( call_user_func( $tab_href, $slug ) ); ?>"<?php echo $slug === $current_tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>
	<?php
}

/**
 * How many admin messages this member has not read.
 *
 * @param int $uid User id.
 * @return int
 */
function vance_dashboard_mobile_v3_unread( $uid ) {
	if ( ! function_exists( 'vance_admin_messages_for_user' ) ) {
		return 0;
	}
	$count = 0;
	foreach ( (array) vance_admin_messages_for_user( $uid, true ) as $msg ) {
		$read = (array) get_post_meta( $msg->ID, '_sla_msg_read_by', true );
		if ( ! in_array( (int) $uid, array_map( 'intval', $read ), true ) ) {
			$count++;
		}
	}
	return $count;
}

/**
 * The next step for a member, in the same words the VanceHubClub home uses, or
 * null when everything is done or the helpers are missing.
 *
 * @param int $uid User id.
 * @return array{title:string,text:string,cta:string,href:string}|null
 */
function vance_dashboard_mobile_v3_next_step( $uid ) {
	if ( ! function_exists( 'vance_hub_dashboard_progress' ) || ! function_exists( 'vance_hub_dashboard_next_step' ) || ! function_exists( 'vance_hub_dashboard_steps' ) || ! function_exists( 'vance_hub_dashboard_tools_by_mod' ) ) {
		return null;
	}
	$progress = vance_hub_dashboard_progress( $uid );
	$key      = vance_hub_dashboard_next_step( $progress['state'], $progress['enabled'] );
	if ( '' === $key ) {
		return null;
	}
	$steps = vance_hub_dashboard_steps( vance_hub_dashboard_tools_by_mod() );
	if ( empty( $steps[ $key ] ) || empty( $steps[ $key ]['href'] ) ) {
		return null;
	}
	return $steps[ $key ];
}

/**
 * The Today block. Print it at the top of the home tab. It is hidden on wide
 * screens by the stylesheet.
 *
 * @param WP_User  $user     Signed-in member.
 * @param callable $tab_href Slug => href.
 */
function vance_dashboard_mobile_v3_today( $user, $tab_href ) {
	if ( ! vance_dashboard_mobile_v3_active() ) {
		return;
	}
	$name   = trim( (string) $user->first_name );
	$name   = '' === $name ? trim( (string) $user->display_name ) : $name;
	$unread = vance_dashboard_feature_enabled( 'messages' ) ? vance_dashboard_mobile_v3_unread( (int) $user->ID ) : 0;
	$step   = vance_dashboard_mobile_v3_next_step( (int) $user->ID );
	$offer  = vance_dashboard_mobile_v3_offer();
	?>
	<section class="vhd-today" aria-label="<?php esc_attr_e( 'Today', 'vance-health-hub' ); ?>">
		<div class="vhd-today__top">
			<h2 class="vhd-today__hello"><?php echo esc_html( '' === $name ? __( 'Welcome back', 'vance-health-hub' ) : sprintf( /* translators: %s: first name */ __( 'Hello, %s', 'vance-health-hub' ), $name ) ); ?></h2>
			<?php if ( vance_dashboard_feature_enabled( 'messages' ) ) : ?>
				<a class="vhd-today__bell" href="<?php echo esc_url( call_user_func( $tab_href, 'messages' ) ); ?>" aria-label="<?php echo esc_attr( $unread > 0 ? sprintf( /* translators: %d: unread messages */ _n( 'Messages, %d new', 'Messages, %d new', $unread, 'vance-health-hub' ), $unread ) : __( 'Messages', 'vance-health-hub' ) ); ?>">
					<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H8l-4 4z"/></svg>
					<?php if ( $unread > 0 ) : ?><span class="vhd-today__dot" aria-hidden="true"></span><?php endif; ?>
				</a>
			<?php endif; ?>
		</div>

		<?php if ( $step ) : ?>
			<div class="vhd-today__step">
				<span class="vhd-today__eyebrow"><?php esc_html_e( 'Your next step', 'vance-health-hub' ); ?></span>
				<strong class="vhd-today__steptitle"><?php echo esc_html( $step['title'] ); ?></strong>
				<span class="vhd-today__steptext"><?php echo esc_html( $step['text'] ); ?></span>
				<a class="vhd-today__btn" href="<?php echo esc_url( $step['href'] ); ?>"><?php echo esc_html( $step['cta'] ); ?></a>
			</div>
		<?php endif; ?>

		<?php if ( vance_dashboard_feature_enabled( 'ai-chats' ) ) : ?>
			<button type="button" class="vhd-today__ask" data-vance-askai-open="new">
				<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l2 5 5 2-5 2-2 5-2-5-5-2 5-2z"/></svg>
				<?php esc_html_e( 'Ask VANCE-Ai anything', 'vance-health-hub' ); ?>
			</button>
		<?php endif; ?>

		<?php
		// The Daily Calm card sits on the old home, which phones no longer show.
		// It prints nothing unless the member is on the game or the hub card is on.
		if ( function_exists( 'vance_dc_dashboard_card' ) ) {
			vance_dc_dashboard_card( $user );
		}
		?>

		<?php if ( $offer ) : ?>
			<div class="vhd-today__offer">
				<span class="vhd-today__eyebrow vhd-today__eyebrow--offer"><?php esc_html_e( 'Member offer', 'vance-health-hub' ); ?></span>
				<strong><?php echo esc_html( $offer['title'] ); ?></strong>
				<?php if ( '' !== $offer['text'] ) : ?><span><?php echo esc_html( $offer['text'] ); ?></span><?php endif; ?>
				<?php if ( '' !== $offer['href'] && '' !== $offer['button'] ) : ?>
					<a class="vhd-today__offerlink" href="<?php echo esc_url( $offer['href'] ); ?>"><?php echo esc_html( $offer['button'] ); ?></a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * The old home content (heading, summary cards) is wrapped so phones can hide
 * it while v3 is on. Every tab those cards pointed to is in the bar, the chips
 * or the More menu. Desktop shows the wrapper as before. Open on the home tab
 * only; close after the tab switch.
 *
 * @param string $current_tab Tab being shown.
 */
function vance_dashboard_mobile_v3_home_open( $current_tab ) {
	if ( 'home' === $current_tab && vance_dashboard_mobile_v3_active() ) {
		echo '<div class="vhd-home-old">';
	}
}

function vance_dashboard_mobile_v3_home_close( $current_tab ) {
	if ( 'home' === $current_tab && vance_dashboard_mobile_v3_active() ) {
		echo '</div>';
	}
}

function vance_dashboard_mobile_v3_customize_register( $wp_customize ) {
	$wp_customize->add_setting( 'vance_mobile_dashboard_v3', array(
		'default'           => 'off',
		'sanitize_callback' => 'vance_dashboard_mobile_v3_mode',
	) );
	$wp_customize->add_control( 'vance_mobile_dashboard_v3', array(
		'label'       => __( 'Mobile dashboard: Today screen and five areas', 'vance-health-hub' ),
		'description' => __( 'On phones: the bottom bar shows Today, My Health, Eat, Learn and More. Each area has chips for its tabs, and the home tab starts with a Today block that replaces the old home cards. Needs the new phone layout above to be on. Choose "Only the accounts listed below" to try it before members see it.', 'vance-health-hub' ),
		'section'     => 'vance_mobile_experience',
		'type'        => 'radio',
		'choices'     => array(
			'off'  => __( 'Off (members see the previous phone layout)', 'vance-health-hub' ),
			'test' => __( 'Only the accounts listed below', 'vance-health-hub' ),
			'all'  => __( 'Everyone', 'vance-health-hub' ),
		),
	) );
	$wp_customize->add_setting( 'vance_mobile_dashboard_v3_testers', array(
		'default'           => '',
		'sanitize_callback' => 'sanitize_textarea_field',
	) );
	$wp_customize->add_control( 'vance_mobile_dashboard_v3_testers', array(
		'label'       => __( 'Accounts that see it when set to "Only the accounts listed"', 'vance-health-hub' ),
		'description' => __( 'Email addresses or user names, separated by commas or new lines.', 'vance-health-hub' ),
		'section'     => 'vance_mobile_experience',
		'type'        => 'textarea',
	) );
	$fields = array(
		'vance_mobile_today_offer_title'  => array( __( 'Today offer: title (empty hides the offer)', 'vance-health-hub' ), 'text' ),
		'vance_mobile_today_offer_text'   => array( __( 'Today offer: text', 'vance-health-hub' ), 'textarea' ),
		'vance_mobile_today_offer_button' => array( __( 'Today offer: button words', 'vance-health-hub' ), 'text' ),
		'vance_mobile_today_offer_link'   => array( __( 'Today offer: link (a site path such as /gastro-discounts/ or a full address)', 'vance-health-hub' ), 'text' ),
	);
	foreach ( $fields as $id => $field ) {
		$wp_customize->add_setting( $id, array(
			'default'           => '',
			'sanitize_callback' => ( 'vance_mobile_today_offer_link' === $id ) ? 'vance_dashboard_mobile_v3_clean_link' : 'sanitize_text_field',
		) );
		$wp_customize->add_control( $id, array(
			'label'   => $field[0],
			'section' => 'vance_mobile_experience',
			'type'    => $field[1],
		) );
	}
}
add_action( 'customize_register', 'vance_dashboard_mobile_v3_customize_register', 21 );
