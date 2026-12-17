<?php
/**
 * Two more popups for visitors who are not signed in, on articles only.
 *
 *   Free guide      one Patient Downloads guide, sent by email
 *   Save for later  an offer to save the article with a free account, when the
 *                   mouse leaves the page (desktop only)
 *
 * Both are off by default. When each one opens is decided in
 * assets/js/vance-popups.js, what the buttons do in vance-visitor-popups.js.
 *
 * Rules this file keeps for the guide:
 * - The address is used to send the guide. It goes to FluentCRM only when the
 *   reader ticks the separate updates box, which is never ticked for them.
 * - The same guide is free on the site without an address, and the popup says so.
 * - No health data. The CRM tag says "asked for a guide" and not which one: a
 *   tag such as "flare guide" on an address would say something about a person's
 *   health.
 * - Nobody has proved they own the address, so a new contact is "pending" until
 *   they follow the link in the confirmation email. A contact who is already
 *   subscribed, or who unsubscribed, is not changed.
 *
 * Visitor pages come from the page cache. The markup is therefore the same for
 * every visitor and holds no nonce: the script asks for a fresh one.
 *
 * @package vance-health-hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option: the agreements to get updates (rows) and the wordings agreed to (texts). */
const VANCE_GUIDE_CONSENTS = 'vance_guide_consents';

/** The most agreements kept. After this, a guide is still sent but no one is added. */
const VANCE_GUIDE_MAX_RECORDS = 5000;

/** Guide emails one address can get in a day, and all addresses together. */
const VANCE_GUIDE_PER_ADDRESS = 2;
const VANCE_GUIDE_PER_DAY     = 300;

/* =========================================================================
 * Settings
 * ====================================================================== */

/**
 * Built-in texts: setting id => default. An empty setting uses the default.
 *
 * @return array
 */
function vance_visitor_popup_texts() {
	return array(
		'vance_guide_popup_title'  => __( 'Get this guide by email', 'vance-health-hub' ),
		'vance_guide_popup_text'   => __( 'We will email you a link to the free PDF. You can print it or keep it on your phone.', 'vance-health-hub' ),
		'vance_guide_popup_button' => __( 'Email me the guide', 'vance-health-hub' ),
		'vance_guide_popup_agree'  => __( 'Vance Medical Ltd may also email me updates about new guides and tools. This is optional, and I can unsubscribe at any time.', 'vance-health-hub' ),
		'vance_save_popup_title'   => __( 'Save this article for later?', 'vance-health-hub' ),
		'vance_save_popup_text'    => __( 'Create a free account and we will keep this article in your reading list.', 'vance-health-hub' ),
		'vance_save_popup_button'  => __( 'Save it with a free account', 'vance-health-hub' ),
	);
}

/**
 * One text, or its default.
 *
 * @param string $id Setting id.
 * @return string
 */
function vance_visitor_popup_text( $id ) {
	$saved = vance_get_theme_mod( $id, '' );
	$saved = is_string( $saved ) ? trim( $saved ) : '';
	$texts = vance_visitor_popup_texts();
	return '' !== $saved ? $saved : $texts[ $id ];
}

/**
 * Keep a frequency inside the list.
 *
 * @param mixed $value Raw value.
 * @return string 'weekly' or 'monthly'.
 */
function vance_visitor_popup_sanitize_frequency( $value ) {
	return 'weekly' === $value ? 'weekly' : 'monthly';
}

/**
 * Days before the same popup may return.
 *
 * @param string $id Frequency setting id.
 * @return int
 */
function vance_visitor_popup_days( $id ) {
	return 'weekly' === vance_visitor_popup_sanitize_frequency( vance_get_theme_mod( $id, 'monthly' ) ) ? 7 : 30;
}

/* =========================================================================
 * The guide and the page
 * ====================================================================== */

/**
 * A Patient Downloads guide that can be sent: a published article with a PDF
 * that exists in the theme.
 *
 * @param int $post_id Post id.
 * @return array|null id, title, pdf, page.
 */
function vance_guide_popup_guide( $post_id ) {
	$post = $post_id > 0 ? get_post( $post_id ) : null;
	if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
		return null;
	}
	$file = sanitize_file_name( (string) get_post_meta( $post->ID, '_vpd_pdf_file', true ) );
	if ( '' === $file || ! is_file( get_template_directory() . '/assets/downloads/' . $file ) ) {
		return null;
	}
	return array(
		'id'    => (int) $post->ID,
		'title' => wp_strip_all_tags( get_the_title( $post ) ),
		'pdf'   => get_template_directory_uri() . '/assets/downloads/' . $file,
		'page'  => get_permalink( $post ),
	);
}

/**
 * The guide chosen in the Customizer, when the popup is on and it can be sent.
 *
 * @return array|null
 */
function vance_guide_popup_current() {
	if ( ! (bool) vance_get_theme_mod( 'vance_guide_popup', false ) ) {
		return null;
	}
	return vance_guide_popup_guide( absint( vance_get_theme_mod( 'vance_guide_popup_guide', 0 ) ) );
}

/**
 * True on an article, for a visitor. The Customizer preview counts as a
 * visitor, so an administrator can see the popups there.
 *
 * A Patient Downloads article has its own download button and no Save button,
 * so neither popup shows there.
 *
 * @return bool
 */
function vance_visitor_popups_page_ok() {
	if ( ( is_user_logged_in() && ! is_customize_preview() ) || ! is_singular( 'post' ) || vance_is_tool_embed() ) {
		return false;
	}
	return '' === (string) get_post_meta( get_queried_object_id(), '_vpd_pdf_file', true );
}

/* =========================================================================
 * Output
 * ====================================================================== */

/**
 * A fingerprint of the updates wording. The browser sends it back, so an old
 * cached page cannot record agreement to words the reader did not see.
 *
 * @param string $text Wording.
 * @return string
 */
function vance_guide_wording_id( $text ) {
	return substr( md5( $text ), 0, 12 );
}

/**
 * The guide card. Hidden until the script opens it.
 *
 * @param array $guide   vance_guide_popup_guide().
 * @param bool  $preview True in the Customizer preview: nothing is sent.
 * @return string
 */
function vance_guide_popup_html( $guide, $preview ) {
	$agree = vance_visitor_popup_text( 'vance_guide_popup_agree' );
	ob_start();
	?>
<section class="vance-gpop" id="vance-guide-popup" role="dialog" aria-labelledby="vance-gpop-title" hidden
	data-guide="<?php echo esc_attr( $guide['id'] ); ?>"
	data-days="<?php echo esc_attr( vance_visitor_popup_days( 'vance_guide_popup_frequency' ) ); ?>"
	data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php', 'relative' ) ); ?>"
	data-wording="<?php echo esc_attr( vance_guide_wording_id( $agree ) ); ?>"
	data-preview="<?php echo $preview ? '1' : '0'; ?>"
	data-preview-text="<?php esc_attr_e( 'Preview only. Nothing was sent.', 'vance-health-hub' ); ?>"
	data-announce="<?php esc_attr_e( 'A free guide is offered at the end of this page.', 'vance-health-hub' ); ?>"
	data-error="<?php esc_attr_e( 'We could not send the guide. Please try again, or open it on the site.', 'vance-health-hub' ); ?>">
	<p class="vance-vpop__offscreen" role="status" data-vpop-announce></p>
	<button type="button" class="vance-vpop__close" data-vpop-close aria-label="<?php esc_attr_e( 'Close', 'vance-health-hub' ); ?>"><span aria-hidden="true">&times;</span></button>
	<h2 class="vance-vpop__title" id="vance-gpop-title"><?php echo esc_html( vance_visitor_popup_text( 'vance_guide_popup_title' ) ); ?></h2>
	<p class="vance-vpop__name"><?php echo esc_html( $guide['title'] ); ?></p>
	<form novalidate>
		<p class="vance-vpop__text"><?php echo esc_html( vance_visitor_popup_text( 'vance_guide_popup_text' ) ); ?></p>
		<label class="vance-vpop__label" for="vance-gpop-email"><?php esc_html_e( 'Email address', 'vance-health-hub' ); ?></label>
		<input class="vance-vpop__input" type="email" id="vance-gpop-email" name="email" required maxlength="190" autocomplete="email" inputmode="email" aria-describedby="vance-gpop-message" data-invalid="<?php esc_attr_e( 'Please enter a valid email address.', 'vance-health-hub' ); ?>">
		<div class="vance-vpop__offscreen" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off" value=""></div>
		<label class="vance-vpop__check"><input type="checkbox" name="updates" value="1"><span><?php echo esc_html( $agree ); ?></span></label>
		<button type="submit" class="vance-vpop__button" data-busy="<?php esc_attr_e( 'Sending…', 'vance-health-hub' ); ?>"><?php echo esc_html( vance_visitor_popup_text( 'vance_guide_popup_button' ) ); ?></button>
	</form>
	<p class="vance-vpop__message" id="vance-gpop-message" role="status" tabindex="-1" data-vpop-message></p>
	<p class="vance-vpop__small"><?php esc_html_e( 'We use your address to send this guide. We add you to our list only if you tick the box.', 'vance-health-hub' ); ?> <a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>"><?php esc_html_e( 'Privacy policy', 'vance-health-hub' ); ?></a>. <a href="<?php echo esc_url( $guide['page'] ); ?>"><?php esc_html_e( 'Open the guide now without an email address', 'vance-health-hub' ); ?></a>.</p>
</section>
	<?php
	return (string) ob_get_clean();
}

/**
 * The "save this for later" dialog. Closed until the script opens it.
 *
 * Sign-up and sign-in both return to the article. single.php then saves it.
 *
 * @param int  $post_id Article.
 * @param bool $preview True in the Customizer preview.
 * @return string
 */
function vance_save_popup_html( $post_id, $preview ) {
	$back = rawurlencode( get_permalink( $post_id ) );
	ob_start();
	?>
<dialog class="vance-spop" id="vance-save-popup" aria-labelledby="vance-spop-title" tabindex="-1"
	data-post="<?php echo esc_attr( $post_id ); ?>"
	data-days="<?php echo esc_attr( vance_visitor_popup_days( 'vance_save_popup_frequency' ) ); ?>"
	data-preview="<?php echo $preview ? '1' : '0'; ?>">
	<div class="vance-spop__card">
		<button type="button" class="vance-vpop__close" data-vpop-close aria-label="<?php esc_attr_e( 'Close', 'vance-health-hub' ); ?>"><span aria-hidden="true">&times;</span></button>
		<h2 class="vance-vpop__title" id="vance-spop-title"><?php echo esc_html( vance_visitor_popup_text( 'vance_save_popup_title' ) ); ?></h2>
		<p class="vance-vpop__text"><?php echo esc_html( vance_visitor_popup_text( 'vance_save_popup_text' ) ); ?></p>
		<a class="vance-vpop__button" data-vpop-join href="<?php echo esc_url( home_url( '/login/?tab=signup&redirect_to=' . $back ) ); ?>"><?php echo esc_html( vance_visitor_popup_text( 'vance_save_popup_button' ) ); ?></a>
		<div class="vance-vpop__row">
			<a data-vpop-join href="<?php echo esc_url( home_url( '/login/?redirect_to=' . $back ) ); ?>"><?php esc_html_e( 'I have an account', 'vance-health-hub' ); ?></a>
			<button type="button" class="vance-vpop__later" data-vpop-close><?php esc_html_e( 'No thanks', 'vance-health-hub' ); ?></button>
		</div>
	</div>
</dialog>
	<?php
	return (string) ob_get_clean();
}

/**
 * Load the script and styles and print the popups that are on.
 */
function vance_visitor_popups_enqueue() {
	if ( ! vance_visitor_popups_page_ok() ) {
		return;
	}
	$guide = vance_guide_popup_current();
	$save  = (bool) vance_get_theme_mod( 'vance_save_popup', false );
	if ( null === $guide && ! $save ) {
		return;
	}

	$dir = get_template_directory();
	$uri = get_template_directory_uri();
	$css = '/assets/css/vance-visitor-popups.css';
	$js  = '/assets/js/vance-visitor-popups.js';
	wp_enqueue_style( 'vance-visitor-popups', $uri . $css, array( 'vance-main-style' ), @filemtime( $dir . $css ) ?: '1.0.0' );
	wp_enqueue_script( 'vance-visitor-popups', $uri . $js, array( 'vance-popups' ), @filemtime( $dir . $js ) ?: '1.0.0', true );

	$post_id = get_queried_object_id();
	add_action(
		'wp_footer',
		function () use ( $guide, $save, $post_id ) {
			$preview = is_customize_preview();
			// Both functions escape what they print.
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
			echo null !== $guide ? vance_guide_popup_html( $guide, $preview ) : '';
			echo $save ? vance_save_popup_html( $post_id, $preview ) : '';
			// phpcs:enable
		}
	);
}
add_action( 'wp_enqueue_scripts', 'vance_visitor_popups_enqueue', 20 );

/* =========================================================================
 * Sending the guide
 * ====================================================================== */

/**
 * Count one event against a limit for the next 24 hours.
 *
 * @param string $key   Transient name.
 * @param int    $limit Most events in the window.
 * @return bool False when the limit is reached.
 */
function vance_guide_count( $key, $limit ) {
	$hits = (int) get_transient( $key );
	if ( $hits >= $limit ) {
		return false;
	}
	set_transient( $key, $hits + 1, DAY_IN_SECONDS );
	return true;
}

/**
 * Send the guide. Plain text, and nothing from the request is in it.
 *
 * @param string $email   Address.
 * @param array  $guide   vance_guide_popup_guide().
 * @param bool   $updates True when the reader ticked the updates box.
 * @return bool
 */
function vance_guide_send( $email, $guide, $updates ) {
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$title = html_entity_decode( $guide['title'], ENT_QUOTES, 'UTF-8' );
	$lines = array(
		__( 'Hello,', 'vance-health-hub' ),
		/* translators: %s: site name. */
		sprintf( __( 'You asked %s for this guide:', 'vance-health-hub' ), $site ),
		$title . "\n" . $guide['pdf'],
		/* translators: %s: address of the summary article. */
		sprintf( __( 'Read the summary on the site: %s', 'vance-health-hub' ), $guide['page'] ),
		$updates
			? __( 'You also asked for updates. If you are new to our list, we will send you one more email to confirm it. You get no updates until you confirm.', 'vance-health-hub' )
			: __( 'This email does not add you to a mailing list.', 'vance-health-hub' ),
		__( 'If you did not ask for this guide, you can ignore this email.', 'vance-health-hub' ),
	);
	/* translators: %s: guide title. */
	return (bool) wp_mail( $email, sprintf( __( 'Your guide: %s', 'vance-health-hub' ), $title ), implode( "\n\n", $lines ) );
}

/**
 * Keep the agreement as evidence: the address, the time and the exact words.
 *
 * @param string $email Address.
 * @param string $text  Wording agreed to.
 * @return bool False when the list is full.
 */
function vance_guide_record_consent( $email, $text ) {
	$store = get_option( VANCE_GUIDE_CONSENTS, array() );
	$rows  = isset( $store['rows'] ) && is_array( $store['rows'] ) ? $store['rows'] : array();
	$texts = isset( $store['texts'] ) && is_array( $store['texts'] ) ? $store['texts'] : array();
	$key   = strtolower( $email );
	if ( ! isset( $rows[ $key ] ) && count( $rows ) >= VANCE_GUIDE_MAX_RECORDS ) {
		return false;
	}
	$id           = vance_guide_wording_id( $text );
	$texts[ $id ] = $text;
	$rows[ $key ] = array( 'at' => gmdate( 'c' ), 'wording' => $id );
	update_option( VANCE_GUIDE_CONSENTS, array( 'rows' => $rows, 'texts' => $texts ), false );
	return true;
}

/**
 * Add a new or unconfirmed contact to FluentCRM and ask them to confirm.
 *
 * @param string $email Address.
 */
function vance_guide_add_contact( $email ) {
	if ( ! function_exists( 'FluentCrmApi' ) ) {
		return;
	}
	try {
		$contacts = FluentCrmApi( 'contacts' );
		$existing = $contacts->getContact( $email );
		if ( $existing && 'pending' !== $existing->status ) {
			return;
		}
		$contact = $contacts->createOrUpdate( array(
			'email'  => $email,
			'status' => 'pending',
			'tags'   => array( 'guide-request' ),
			'lists'  => array( 'Guide Requests' ),
			'source' => 'guide-popup',
		) );
		// FluentCRM does not send the confirmation email by itself.
		if ( $contact ) {
			$contact->sendDoubleOptinEmail();
		}
	} catch ( \Throwable $e ) {
		// The guide was sent and the agreement is kept, so the reader sees no error.
		error_log( 'vance guide popup: FluentCRM call failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/**
 * AJAX: send the guide, and add the reader to the list when they ticked the box.
 *
 * The reply is the same for a new address, a known one and one that had the
 * guide twice today, so it says nothing about who is on the list.
 */
function vance_guide_request_ajax() {
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'vance_guide_request' ) ) {
		wp_send_json_error( array( 'message' => __( 'This page is out of date. Reload it and try again.', 'vance-health-hub' ) ), 403 );
	}
	$sent = array( 'message' => __( 'Thank you. Check your inbox for the guide. If it is not there in a few minutes, look in your junk folder.', 'vance-health-hub' ) );
	if ( ! empty( $_POST['website'] ) ) {
		wp_send_json_success( $sent ); // Honeypot: drop silently.
	}
	if ( ! vance_rate_limit( 'guide_popup', 5, 900 ) ) {
		wp_send_json_error( array( 'message' => __( 'Too many tries. Please wait a few minutes.', 'vance-health-hub' ) ), 429 );
	}
	$email = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	if ( ! is_email( $email ) || strlen( $email ) > 190 ) {
		wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'vance-health-hub' ) ), 422 );
	}
	$guide = vance_guide_popup_current();
	if ( null === $guide ) {
		wp_send_json_error( array( 'message' => __( 'This guide is not available now.', 'vance-health-hub' ) ), 404 );
	}
	$updates = isset( $_POST['updates'] ) && '1' === $_POST['updates'];
	$agree   = vance_visitor_popup_text( 'vance_guide_popup_agree' );
	$seen    = isset( $_POST['wording'] ) && is_string( $_POST['wording'] ) ? sanitize_key( wp_unslash( $_POST['wording'] ) ) : '';
	if ( $updates && vance_guide_wording_id( $agree ) !== $seen ) {
		wp_send_json_error( array( 'message' => __( 'This page is out of date. Reload it and try again.', 'vance-health-hub' ) ), 409 );
	}

	// The address is hashed, so the counter does not store it.
	if ( ! vance_guide_count( 'vance_guide_to_' . md5( wp_salt() . strtolower( $email ) ), VANCE_GUIDE_PER_ADDRESS ) ) {
		wp_send_json_success( $sent );
	}
	if ( ! vance_guide_count( 'vance_guide_today', VANCE_GUIDE_PER_DAY ) || ! vance_guide_send( $email, $guide, $updates ) ) {
		wp_send_json_error( array( 'message' => __( 'We could not send the guide. Please try again later, or open it on the site.', 'vance-health-hub' ) ), 503 );
	}
	if ( $updates && vance_guide_record_consent( $email, $agree ) ) {
		vance_guide_add_contact( $email );
	}
	wp_send_json_success( $sent );
}
add_action( 'wp_ajax_nopriv_vance_guide_request', 'vance_guide_request_ajax' );

/* =========================================================================
 * Personal data: export and erase
 * ====================================================================== */

/**
 * Export the agreement held for an address.
 *
 * @param string $email Address.
 * @param int    $page  Page.
 * @return array
 */
function vance_guide_export( $email, $page = 1 ) {
	unset( $page );
	$store = get_option( VANCE_GUIDE_CONSENTS, array() );
	$key   = strtolower( $email );
	$data  = array();
	if ( isset( $store['rows'][ $key ] ) ) {
		$row    = $store['rows'][ $key ];
		$data[] = array(
			'group_id'    => 'vance-guide-popup',
			'group_label' => __( 'Email updates agreed to in the guide popup', 'vance-health-hub' ),
			'item_id'     => 'vance-guide-' . md5( $key ),
			'data'        => array(
				array( 'name' => __( 'Email address', 'vance-health-hub' ), 'value' => $key ),
				array( 'name' => __( 'Agreed at', 'vance-health-hub' ), 'value' => (string) $row['at'] ),
				array( 'name' => __( 'Wording agreed to', 'vance-health-hub' ), 'value' => isset( $store['texts'][ $row['wording'] ] ) ? $store['texts'][ $row['wording'] ] : '' ),
			),
		);
	}
	return array( 'data' => $data, 'done' => true );
}

/**
 * Erase the agreement held for an address.
 *
 * @param string $email Address.
 * @param int    $page  Page.
 * @return array
 */
function vance_guide_erase( $email, $page = 1 ) {
	unset( $page );
	$store   = get_option( VANCE_GUIDE_CONSENTS, array() );
	$key     = strtolower( $email );
	$removed = isset( $store['rows'][ $key ] );
	if ( $removed ) {
		unset( $store['rows'][ $key ] );
		update_option( VANCE_GUIDE_CONSENTS, $store, false );
	}
	return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true );
}

add_filter( 'wp_privacy_personal_data_exporters', function ( $exporters ) {
	$exporters['vance-guide-popup'] = array(
		'exporter_friendly_name' => __( 'Guide popup', 'vance-health-hub' ),
		'callback'               => 'vance_guide_export',
	);
	return $exporters;
} );
add_filter( 'wp_privacy_personal_data_erasers', function ( $erasers ) {
	$erasers['vance-guide-popup'] = array(
		'eraser_friendly_name' => __( 'Guide popup', 'vance-health-hub' ),
		'callback'             => 'vance_guide_erase',
	);
	return $erasers;
} );

/* =========================================================================
 * Customizer
 * ====================================================================== */

/**
 * The guides an administrator can choose.
 *
 * @return array post id => title
 */
function vance_guide_popup_choices() {
	$choices = array( 0 => __( 'Choose a guide', 'vance-health-hub' ) );
	$posts   = get_posts( array(
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'posts_per_page' => 100,
		'orderby'        => 'title',
		'order'          => 'ASC',
		'meta_key'       => '_vpd_pdf_file', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Customizer only.
	) );
	foreach ( $posts as $post ) {
		$guide = vance_guide_popup_guide( $post->ID );
		if ( null !== $guide ) {
			$choices[ $guide['id'] ] = html_entity_decode( $guide['title'], ENT_QUOTES, 'UTF-8' );
		}
	}
	return $choices;
}

/**
 * The controls, in the "Popups" section of inc/hub-popups.php: the guide popup
 * at 40 and the save popup at 50, after the VANCE-Ai popup at 30.
 *
 * @param WP_Customize_Manager $wp_customize Manager.
 */
function vance_visitor_popups_customize_register( $wp_customize ) {
	$texts = vance_visitor_popup_texts();
	$add   = function ( $id, $priority, $setting, $control ) use ( $wp_customize ) {
		$wp_customize->add_setting( $id, $setting );
		$wp_customize->add_control( $id, $control + array( 'section' => 'vance_popups_settings', 'priority' => $priority ) );
	};
	$text  = function ( $id, $priority, $label, $type = 'text' ) use ( $add, $texts ) {
		$add(
			$id,
			$priority,
			array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
			array(
				'label'       => $label,
				/* translators: %s: the built-in text. */
				'description' => sprintf( __( 'Blank uses "%s"', 'vance-health-hub' ), $texts[ $id ] ),
				'type'        => $type,
			)
		);
	};
	$often = array(
		'weekly'  => __( 'Once a week', 'vance-health-hub' ),
		'monthly' => __( 'Once a month', 'vance-health-hub' ),
	);

	$add(
		'vance_guide_popup',
		40,
		array( 'default' => false, 'sanitize_callback' => 'wp_validate_boolean' ),
		array(
			'label'       => __( 'Show the free guide popup', 'vance-health-hub' ),
			'description' => __( 'Offers visitors one Patient Downloads guide by email, after half of an article. It shows only when a guide is chosen below. Before you turn it on: the privacy policy must cover it, and the confirmation email must be set up in FluentCRM.', 'vance-health-hub' ),
			'type'        => 'checkbox',
		)
	);
	$add(
		'vance_guide_popup_guide',
		40,
		array( 'default' => 0, 'sanitize_callback' => 'absint' ),
		array(
			'label'   => __( 'Guide popup: which guide', 'vance-health-hub' ),
			'type'    => 'select',
			'choices' => vance_guide_popup_choices(),
		)
	);
	$add(
		'vance_guide_popup_frequency',
		40,
		array( 'default' => 'monthly', 'sanitize_callback' => 'vance_visitor_popup_sanitize_frequency' ),
		array(
			'label'       => __( 'Guide popup: how often one visitor sees it', 'vance-health-hub' ),
			'description' => __( 'A visitor who asks for the guide does not see it again.', 'vance-health-hub' ),
			'type'        => 'select',
			'choices'     => $often,
		)
	);
	$text( 'vance_guide_popup_title', 40, __( 'Guide popup: heading', 'vance-health-hub' ) );
	$text( 'vance_guide_popup_text', 40, __( 'Guide popup: text', 'vance-health-hub' ), 'textarea' );
	$text( 'vance_guide_popup_button', 40, __( 'Guide popup: button', 'vance-health-hub' ) );
	$text( 'vance_guide_popup_agree', 40, __( 'Guide popup: words next to the updates box', 'vance-health-hub' ), 'textarea' );

	$add(
		'vance_save_popup',
		50,
		array( 'default' => false, 'sanitize_callback' => 'wp_validate_boolean' ),
		array(
			'label'       => __( 'Show the save for later popup', 'vance-health-hub' ),
			'description' => __( 'Offers visitors a free account to save the article, when the mouse leaves the page at the top. Desktop only.', 'vance-health-hub' ),
			'type'        => 'checkbox',
		)
	);
	$add(
		'vance_save_popup_frequency',
		50,
		array( 'default' => 'monthly', 'sanitize_callback' => 'vance_visitor_popup_sanitize_frequency' ),
		array(
			'label'   => __( 'Save popup: how often one visitor sees it', 'vance-health-hub' ),
			'type'    => 'select',
			'choices' => $often,
		)
	);
	$text( 'vance_save_popup_title', 50, __( 'Save popup: heading', 'vance-health-hub' ) );
	$text( 'vance_save_popup_text', 50, __( 'Save popup: text', 'vance-health-hub' ), 'textarea' );
	$text( 'vance_save_popup_button', 50, __( 'Save popup: button', 'vance-health-hub' ) );
}
add_action( 'customize_register', 'vance_visitor_popups_customize_register', 20 );
