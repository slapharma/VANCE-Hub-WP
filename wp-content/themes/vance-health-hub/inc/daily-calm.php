<?php
/**
 * Daily Calm game (/play/): the server side of the growth engine.
 *
 * Four jobs:
 * 1. Count funnel events (name and source label only, no person, no score).
 * 2. Take an email address for the recipe reward, with a confirm step.
 * 3. Send the recipes, and let the person stop.
 * 4. Show the funnel to an administrator (Tools, Daily Calm).
 *
 * Rules this file keeps:
 * - No health question and no health data. It never reads or writes _sla_ keys.
 * - One consent for this purpose only. It does not add a person to the
 *   newsletter or the waitlist.
 * - Nothing is added to the CRM until the person confirms from their inbox.
 * - Public answers are the same for a new and a known address.
 *
 * The game itself is built from /games/daily-calm/ in the repository.
 *
 * @package Vance_Health_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The events that are counted, in funnel order.
 *
 * @return array<string,string> id => label
 */
function vance_dc_events() {
	return array(
		'load'          => 'Game opened',
		'game_start'    => 'Run started',
		'game_over'     => 'Run finished',
		'share_click'   => 'Share pressed',
		'hub_click'     => 'Hub link pressed',
		'reward_view'   => 'Recipe offer opened',
		'email_submit'  => 'Email given',
		'email_confirm' => 'Email confirmed',
	);
}

/**
 * The agreement wording. DRAFT until legal review. Keep it equal to
 * CONSENT_TEXT in games/daily-calm/src/modals/RecipesModal.jsx, and raise the
 * version when it changes.
 *
 * @return string
 */
function vance_dc_consent_text() {
	return 'I agree that Vance Medical Ltd may email me gut-friendly recipes and Daily Calm news. I can unsubscribe at any time.';
}

/**
 * Version of the wording.
 *
 * @return string
 */
function vance_dc_consent_version() {
	return 'dc-draft-1';
}

/**
 * True when the email reward accepts addresses.
 *
 * @return bool
 */
function vance_dc_email_on() {
	return '0' !== (string) get_option( 'vance_dc_email_on', '1' );
}

/**
 * A source label reduced to a short safe token.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function vance_dc_source( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	return substr( (string) preg_replace( '/[^a-z0-9_.-]/', '', strtolower( trim( $value ) ) ), 0, 40 );
}

/**
 * Add one to a counter. Only event names in the list are counted. At most 25
 * sources are kept for one day; later new ones are counted as "other", so a
 * flood of made-up labels cannot grow the option.
 *
 * @param array  $stats  Stored counters.
 * @param string $day    Y-m-d.
 * @param string $event  Event id.
 * @param string $source Source label.
 * @return array
 */
function vance_dc_add( $stats, $day, $event, $source ) {
	$stats = is_array( $stats ) ? $stats : array();
	if ( ! array_key_exists( $event, vance_dc_events() ) ) {
		return $stats;
	}
	$source = vance_dc_source( $source );
	if ( '' === $source ) {
		$source = 'direct';
	}
	if ( ! isset( $stats[ $day ][ $source ] ) && isset( $stats[ $day ] ) && count( $stats[ $day ] ) >= 25 ) {
		$source = 'other';
	}
	$stats[ $day ][ $source ][ $event ] = 1 + ( isset( $stats[ $day ][ $source ][ $event ] ) ? (int) $stats[ $day ][ $source ][ $event ] : 0 );

	// Keep 120 days.
	if ( count( $stats ) > 120 ) {
		ksort( $stats );
		$stats = array_slice( $stats, -120, null, true );
	}
	return $stats;
}

/**
 * Totals by source for the last $days days.
 *
 * @param array  $stats Stored counters.
 * @param string $today Y-m-d.
 * @param int    $days  Window.
 * @return array<string,array<string,int>>
 */
function vance_dc_totals( $stats, $today, $days ) {
	$from = gmdate( 'Y-m-d', strtotime( $today . ' 12:00:00 UTC' ) - ( $days - 1 ) * 86400 );
	$out  = array();
	foreach ( (array) $stats as $day => $sources ) {
		if ( $day < $from || $day > $today ) {
			continue;
		}
		foreach ( (array) $sources as $source => $events ) {
			foreach ( (array) $events as $event => $n ) {
				$out[ $source ][ $event ] = ( isset( $out[ $source ][ $event ] ) ? $out[ $source ][ $event ] : 0 ) + (int) $n;
			}
		}
	}
	return $out;
}

/**
 * Record one event.
 *
 * @param string $event  Event id.
 * @param string $source Source label.
 */
function vance_dc_count( $event, $source ) {
	$stats = vance_dc_add( get_option( 'vance_dc_stats', array() ), gmdate( 'Y-m-d' ), $event, $source );
	update_option( 'vance_dc_stats', $stats, false );
}

/**
 * Refuse a browser request that comes from another site. A request with no
 * Origin header is allowed, because some browsers omit it on the same site.
 *
 * @return bool
 */
function vance_dc_same_origin() {
	$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
	if ( '' === $origin ) {
		return true;
	}
	return strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

/**
 * REST: count an event.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function vance_dc_rest_event( $request ) {
	$event = (string) $request->get_param( 'event' );
	// The confirm count comes only from the confirm page.
	if ( 'email_confirm' !== $event && array_key_exists( $event, vance_dc_events() ) && vance_dc_same_origin()
		&& ( ! function_exists( 'vance_rate_limit' ) || vance_rate_limit( 'dc_event', 200, 3600 ) ) ) {
		vance_dc_count( $event, $request->get_param( 'source' ) );
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

/**
 * REST: take an address and send the confirm email.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function vance_dc_rest_subscribe( $request ) {
	$fail = function ( $message, $status ) {
		return new WP_REST_Response( array( 'message' => $message ), $status );
	};
	$ok   = new WP_REST_Response( array( 'message' => 'Check your email and press the confirm button. Look in your junk folder too.' ), 200 );

	if ( ! vance_dc_email_on() ) {
		return $fail( 'The email reward is closed for now.', 403 );
	}
	if ( ! vance_dc_same_origin() ) {
		return $fail( 'This request is not allowed.', 403 );
	}
	if ( '' !== (string) $request->get_param( 'website' ) ) {
		return $ok; // Honeypot: drop silently.
	}
	if ( function_exists( 'vance_rate_limit' ) && ! vance_rate_limit( 'dc_subscribe', 5, 900 ) ) {
		return $fail( 'Too many tries. Please wait a few minutes.', 429 );
	}
	$raw   = $request->get_param( 'email' );
	$email = is_string( $raw ) ? sanitize_email( $raw ) : '';
	if ( ! is_email( $email ) ) {
		return $fail( 'Please enter a valid email address.', 422 );
	}
	if ( true !== $request->get_param( 'consent' ) ) {
		return $fail( 'Please tick the box. We cannot email you without it.', 422 );
	}

	// One confirm email for each address in ten minutes, so the form cannot be
	// used to fill somebody's inbox.
	$quiet = 'vance_dc_q_' . md5( strtolower( $email ) );
	if ( get_transient( $quiet ) ) {
		return $ok;
	}
	$blocked = function_exists( 'vance_dc_mail_reserve' ) ? vance_dc_mail_reserve( $email, 'recipes' ) : '';
	if ( 'ip' === $blocked ) {
		return $fail( 'Too many tries today. Please try again tomorrow.', 429 );
	}
	if ( 'inbox' === $blocked ) {
		return $ok;
	}
	if ( '' !== $blocked ) {
		return $fail( 'The form is busy. Please try again tomorrow.', 503 );
	}
	set_transient( $quiet, 1, 600 );

	$token = wp_generate_password( 40, false );
	set_transient(
		'vance_dc_p_' . hash( 'sha256', $token ),
		array(
			'email'  => $email,
			'source' => vance_dc_source( $request->get_param( 'source' ) ),
			'at'     => gmdate( 'c' ),
		),
		2 * DAY_IN_SECONDS
	);

	// Listed by address, so an erase can remove the waiting request.
	$index   = 'vance_dc_pa_' . md5( strtolower( $email ) );
	$waiting = array_filter( (array) get_transient( $index ) );
	$waiting[] = hash( 'sha256', $token );
	set_transient( $index, array_values( $waiting ), 2 * DAY_IN_SECONDS );

	$link = add_query_arg( 'vance_dc_confirm', $token, home_url( '/' ) );
	$body = "You asked VANCE HealthHub to email you recipes after playing Daily Calm.\n\n"
		. "To confirm, open this page and press the button:\n" . $link . "\n\n"
		. "You agreed to this: \"" . vance_dc_consent_text() . "\"\n\n"
		. "If this was not you, do nothing. We will not email you again.\n";
	if ( ! wp_mail( $email, 'Confirm your email to get your recipes', $body ) ) {
		delete_transient( $quiet );
		if ( function_exists( 'vance_dc_mail_release' ) ) {
			vance_dc_mail_release( $email, 'recipes' );
		}
		return $fail( 'We could not send the email. Please try again later.', 500 );
	}
	return $ok;
}

add_action(
	'rest_api_init',
	function () {
		foreach ( array( 'event', 'subscribe' ) as $route ) {
			register_rest_route(
				'vance-health/v1',
				'/game/' . $route,
				array(
					'methods'             => 'POST',
					'callback'            => 'vance_dc_rest_' . $route,
					// Public by design: players are not signed in.
					'permission_callback' => '__return_true',
				)
			);
		}
	}
);

/**
 * The signature that lets an address stop its own emails.
 *
 * @param string $email Address.
 * @return string
 */
function vance_dc_sig( $email ) {
	return hash_hmac( 'sha256', strtolower( $email ), wp_salt( 'auth' ) );
}

/**
 * Keep the evidence of consent: one row for each address.
 *
 * @param array $records Stored rows.
 * @param array $row     New row.
 * @return array
 */
function vance_dc_put_record( $records, $row ) {
	$records = is_array( $records ) ? $records : array();
	foreach ( $records as $i => $old ) {
		if ( isset( $old['email'] ) && 0 === strcasecmp( $old['email'], $row['email'] ) ) {
			$records[ $i ] = $row;
			return $records;
		}
	}
	$records[] = $row;
	return array_slice( $records, -5000 );
}

/**
 * The recipes email, as HTML.
 *
 * @param string $email Recipient.
 * @return string
 */
function vance_dc_recipes_email( $email ) {
	$recipes = get_posts(
		array(
			'post_type'   => 'vance_recipe',
			'post_status' => 'publish',
			'numberposts' => 7,
			'orderby'     => 'rand',
		)
	);
	$items = '';
	foreach ( $recipes as $recipe ) {
		$url    = add_query_arg( array( 'utm_source' => 'daily-calm', 'utm_medium' => 'email' ), get_permalink( $recipe ) );
		$items .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $recipe ) ) . '</a></li>';
	}
	$stop = add_query_arg(
		array(
			'vance_dc_stop' => rawurlencode( $email ),
			'sig'           => vance_dc_sig( $email ),
		),
		home_url( '/' )
	);
	$play = add_query_arg( array( 'utm_source' => 'daily-calm', 'utm_medium' => 'email' ), home_url( '/play/' ) );

	return '<p>Thank you for playing Daily Calm. Here are your recipes:</p><ul>' . $items . '</ul>'
		. '<p><a href="' . esc_url( home_url( '/gastro-meal-planner/' ) ) . '">See every recipe and plan your week</a></p>'
		. '<p><a href="' . esc_url( $play ) . '">Play today\'s maze</a></p>'
		. '<p style="font-size:12px;color:#555">Vance Medical Ltd. You get this because you confirmed your address. '
		. '<a href="' . esc_url( $stop ) . '">Stop these emails</a>.</p>';
}

/**
 * Act on a confirmed address.
 *
 * @param array $pending Stored request.
 * @return bool True when the recipes were sent.
 */
function vance_dc_confirm( $pending ) {
	$email = $pending['email'];
	update_option(
		'vance_dc_consents',
		vance_dc_put_record(
			get_option( 'vance_dc_consents', array() ),
			array(
				'email'        => $email,
				'at'           => $pending['at'],
				'confirmed_at' => gmdate( 'c' ),
				'version'      => vance_dc_consent_version(),
				'source'       => $pending['source'],
				'stopped_at'   => '',
			)
		),
		false
	);

	if ( function_exists( 'FluentCrmApi' ) ) {
		try {
			$contacts = FluentCrmApi( 'contacts' );
			$contact  = array(
				'email' => $email,
				'tags'  => array( 'game-daily-calm' ),
				'lists' => array( 'Daily Calm' ),
			);
			// A contact who already exists keeps their status: someone who
			// unsubscribed from the newsletter is not signed up to it again.
			if ( ! $contacts->getContact( $email ) ) {
				$contact['status'] = 'subscribed';
				$contact['source'] = 'daily-calm';
			}
			$contacts->createOrUpdate( $contact );
		} catch ( \Throwable $e ) {
			error_log( 'vance daily calm: FluentCRM call failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	vance_dc_count( 'email_confirm', $pending['source'] );
	return (bool) wp_mail( $email, 'Your recipes from VANCE HealthHub', vance_dc_recipes_email( $email ), array( 'Content-Type: text/html; charset=UTF-8' ) );
}

/**
 * Stop: mark the record and take the address off the Daily Calm list and tag.
 *
 * @param string $email Address.
 */
function vance_dc_stop( $email ) {
	$records = get_option( 'vance_dc_consents', array() );
	foreach ( is_array( $records ) ? $records : array() as $i => $row ) {
		if ( isset( $row['email'] ) && 0 === strcasecmp( $row['email'], $email ) ) {
			$records[ $i ]['stopped_at'] = gmdate( 'c' );
		}
	}
	update_option( 'vance_dc_consents', $records, false );

	if ( function_exists( 'FluentCrmApi' ) && class_exists( '\FluentCrm\App\Models\Lists' ) ) {
		try {
			$contact = FluentCrmApi( 'contacts' )->getContact( $email );
			if ( $contact ) {
				$list = \FluentCrm\App\Models\Lists::where( 'title', 'Daily Calm' )->first();
				$tag  = \FluentCrm\App\Models\Tag::where( 'title', 'game-daily-calm' )->first();
				if ( $list ) {
					$contact->detachLists( array( $list->id ) );
				}
				if ( $tag ) {
					$contact->detachTags( array( $tag->id ) );
				}
			}
		} catch ( \Throwable $e ) {
			error_log( 'vance daily calm: FluentCRM stop failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}

/**
 * A small standalone page for the confirm and stop links.
 *
 * @param string $title  Heading.
 * @param string $text   One paragraph.
 * @param string $button Button label, or '' for no form.
 */
function vance_dc_page( $title, $text, $button = '', $fields = '' ) {
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );
	$form = '' === $button ? '' : '<form method="post">' . $fields . '<button style="font:600 16px sans-serif;background:#006666;color:#fff;border:0;border-radius:6px;padding:12px 22px;cursor:pointer" type="submit" name="vance_dc_go" value="1">' . esc_html( $button ) . '</button></form>';
	echo '<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $title ) . '</title></head>'
		. '<body style="font:16px/1.6 sans-serif;color:#0a1929;background:#f4ffff;margin:0;padding:48px 20px;text-align:center"><main style="max-width:460px;margin:0 auto"><h1 style="color:#006666">' . esc_html( $title ) . '</h1><p>' . esc_html( $text ) . '</p>'
		. $form // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts.
		. '<p><a href="' . esc_url( home_url( '/play/' ) ) . '">Play Daily Calm</a></p></main></body></html>';
	exit;
}

/**
 * The confirm and stop links. Each needs a button press, so a mail scanner that
 * opens the link does not act for the person. The token or signature in the
 * address is the proof, so no nonce is used.
 */
function vance_dc_links() {
	// phpcs:disable WordPress.Security.NonceVerification
	$pressed = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['vance_dc_go'] );

	if ( isset( $_GET['vance_dc_confirm'] ) && is_string( $_GET['vance_dc_confirm'] ) ) {
		$token   = preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_GET['vance_dc_confirm'] ) );
		$key     = 'vance_dc_p_' . hash( 'sha256', $token );
		$pending = get_transient( $key );
		if ( ! vance_dc_email_on() ) {
			vance_dc_page( 'The recipe reward is closed', 'Nothing was saved.' );
		}
		if ( ! is_array( $pending ) ) {
			vance_dc_page( 'This link has expired', 'Play again and ask for the recipes once more. If you already confirmed, check your inbox.' );
		}
		if ( ! $pressed ) {
			vance_dc_page( 'One more step', 'Press the button to confirm your email address and get your recipes.', 'Confirm and send my recipes' );
		}
		delete_transient( $key );
		if ( vance_dc_confirm( $pending ) ) {
			vance_dc_page( 'Done', 'Your recipes are on the way. Check your inbox and your junk folder.' );
		}
		// Free the ten minute quiet period, so asking again sends a new link.
		delete_transient( 'vance_dc_q_' . md5( strtolower( $pending['email'] ) ) );
		vance_dc_page( 'We could not send the email', 'Your address is confirmed, but the email did not go. Play again and ask for the recipes once more.' );
	}

	if ( isset( $_GET['vance_dc_stop'], $_GET['sig'] ) && is_string( $_GET['vance_dc_stop'] ) && is_string( $_GET['sig'] ) ) {
		$email = sanitize_email( rawurldecode( wp_unslash( $_GET['vance_dc_stop'] ) ) );
		if ( ! is_email( $email ) || ! hash_equals( vance_dc_sig( $email ), (string) wp_unslash( $_GET['sig'] ) ) ) {
			vance_dc_page( 'This link is not valid', 'Contact us and we will stop the emails for you.' );
		}
		if ( ! $pressed ) {
			vance_dc_page( 'Stop these emails?', 'Press the button to stop Daily Calm emails.', 'Stop the emails' );
		}
		vance_dc_stop( $email );
		vance_dc_page( 'Stopped', 'You will get no more Daily Calm emails.' );
	}
	// phpcs:enable
}
add_action( 'template_redirect', 'vance_dc_links', 1 );

/**
 * Personal data export.
 *
 * @param string $email Address.
 * @return array
 */
function vance_dc_export( $email ) {
	$data = array();
	foreach ( (array) get_option( 'vance_dc_consents', array() ) as $row ) {
		if ( isset( $row['email'] ) && 0 === strcasecmp( $row['email'], $email ) ) {
			$fields = array();
			foreach ( array( 'at' => 'Agreed at', 'confirmed_at' => 'Confirmed at', 'version' => 'Wording version', 'source' => 'Source', 'stopped_at' => 'Stopped at' ) as $k => $label ) {
				$fields[] = array( 'name' => $label, 'value' => isset( $row[ $k ] ) ? (string) $row[ $k ] : '' );
			}
			$data[] = array(
				'group_id'    => 'vance-daily-calm',
				'group_label' => 'Daily Calm recipe emails',
				'item_id'     => 'vance-daily-calm-' . md5( strtolower( $email ) ),
				'data'        => $fields,
			);
		}
	}
	return array( 'data' => $data, 'done' => true );
}

/**
 * Personal data erase.
 *
 * @param string $email Address.
 * @return array
 */
function vance_dc_erase( $email ) {
	$all  = (array) get_option( 'vance_dc_consents', array() );
	$kept = array_values(
		array_filter(
			$all,
			function ( $row ) use ( $email ) {
				return ! isset( $row['email'] ) || 0 !== strcasecmp( $row['email'], $email );
			}
		)
	);
	$removed = count( $kept ) !== count( $all );
	if ( $removed ) {
		update_option( 'vance_dc_consents', $kept, false );
	}
	delete_transient( 'vance_dc_q_' . md5( strtolower( $email ) ) );
	foreach ( array_filter( (array) get_transient( 'vance_dc_pa_' . md5( strtolower( $email ) ) ) ) as $token_hash ) {
		delete_transient( 'vance_dc_p_' . $token_hash );
	}
	delete_transient( 'vance_dc_pa_' . md5( strtolower( $email ) ) );
	return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true );
}

add_filter(
	'wp_privacy_personal_data_exporters',
	function ( $exporters ) {
		$exporters['vance-daily-calm'] = array( 'exporter_friendly_name' => 'Daily Calm', 'callback' => 'vance_dc_export' );
		return $exporters;
	}
);
add_filter(
	'wp_privacy_personal_data_erasers',
	function ( $erasers ) {
		$erasers['vance-daily-calm'] = array( 'eraser_friendly_name' => 'Daily Calm', 'callback' => 'vance_dc_erase' );
		return $erasers;
	}
);

/**
 * Tools, Daily Calm: the funnel, the email switch and the tagged links.
 */
function vance_dc_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['vance_dc_save'] ) && check_admin_referer( 'vance_dc_admin' ) ) {
		update_option( 'vance_dc_email_on', isset( $_POST['email_on'] ) ? '1' : '0', false );
		update_option( 'vance_dc_waitlist_on', isset( $_POST['waitlist_on'] ) ? '1' : '0', false );
		$popup = isset( $_POST['popup_on'] ) ? '1' : '0';
		if ( (string) get_option( 'vance_dc_popup_on', '0' ) !== $popup ) {
			update_option( 'vance_dc_popup_on', $popup );
			// The card is part of the cached page, so cached copies must go.
			do_action( 'litespeed_purge_all' );
		}
		update_option( 'vance_dc_hubcard_on', isset( $_POST['hubcard_on'] ) ? '1' : '0', false );
		echo '<div class="notice notice-success"><p>Saved.</p></div>';
	}
	$stats = get_option( 'vance_dc_stats', array() );
	echo '<div class="wrap"><h1>Daily Calm</h1><p>Counts only. No player is identified. Days are UTC.</p>';
	foreach ( array( 7, 30 ) as $days ) {
		$totals = vance_dc_totals( $stats, gmdate( 'Y-m-d' ), $days );
		echo '<h2>Last ' . (int) $days . ' days</h2><table class="widefat striped" style="max-width:1100px"><thead><tr><th>Source</th>';
		foreach ( vance_dc_events() as $label ) {
			echo '<th>' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $totals ) {
			echo '<tr><td colspan="9">No plays yet.</td></tr>';
		}
		$sum = array();
		foreach ( $totals as $source => $events ) {
			echo '<tr><td>' . esc_html( $source ) . '</td>';
			foreach ( array_keys( vance_dc_events() ) as $id ) {
				$n          = isset( $events[ $id ] ) ? $events[ $id ] : 0;
				$sum[ $id ] = ( isset( $sum[ $id ] ) ? $sum[ $id ] : 0 ) + $n;
				echo '<td>' . (int) $n . '</td>';
			}
			echo '</tr>';
		}
		if ( $totals ) {
			echo '<tr><th>All</th>';
			foreach ( array_keys( vance_dc_events() ) as $id ) {
				echo '<th>' . (int) $sum[ $id ] . '</th>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	echo '<h2>Links to use</h2><p>Use one link for each channel, so the table above shows which one works.</p><table class="widefat striped" style="max-width:800px"><tbody>';
	foreach ( array( 'tiktok', 'instagram', 'youtube', 'facebook', 'linkedin', 'qr-clinic', 'partner-name' ) as $source ) {
		echo '<tr><td>' . esc_html( $source ) . '</td><td><code>' . esc_html( add_query_arg( 'utm_source', $source, home_url( '/play/' ) ) ) . '</code></td></tr>';
	}
	echo '</tbody></table><h2>Email reward</h2><form method="post">';
	wp_nonce_field( 'vance_dc_admin' );
	echo '<label><input type="checkbox" name="email_on" value="1" ' . checked( vance_dc_email_on(), true, false ) . '> Accept email addresses for the recipe reward</label>';
	if ( function_exists( 'vance_dc_waitlist_on' ) ) {
		global $wpdb;
		$players = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'vance_dc_pl_' ) . '%' ) );
		echo '<h2>B-Vance waitlist and rewards</h2><p>Leave this off until the wording is cleared by legal and regulatory review.</p><label><input type="checkbox" name="waitlist_on" value="1" ' . checked( vance_dc_waitlist_on(), true, false ) . '> Show the waitlist, saved points and tiers in the game and the Hub</label>';
		echo '<p>Players who joined: ' . (int) $players . '</p>';
	}
	echo '<h2>On the site</h2>'
		. '<p><label><input type="checkbox" name="popup_on" value="1" ' . checked( '1', (string) get_option( 'vance_dc_popup_on', '0' ), false ) . '> Show the popup to visitors who are not signed in (home page, articles, categories and recipes)</label></p>'
		. '<p><label><input type="checkbox" name="hubcard_on" value="1" ' . checked( '1', (string) get_option( 'vance_dc_hubcard_on', '0' ), false ) . '> Show the Daily Calm card in My Hub to every member</label></p>';
	$confirmed = count( (array) get_option( 'vance_dc_consents', array() ) );
	echo '<p>Confirmed addresses on record: ' . (int) $confirmed . '</p><p><button class="button button-primary" name="vance_dc_save" value="1">Save</button></p></form></div>';
}

add_action(
	'admin_menu',
	function () {
		add_management_page( 'Daily Calm', 'Daily Calm', 'manage_options', 'vance-daily-calm', 'vance_dc_admin_page' );
	}
);

/**
 * The address of the built game.
 *
 * @return string
 */
function vance_dc_game_url() {
	return get_template_directory_uri() . '/assets/games/pacman-vance/index.html';
}

/**
 * Title, description and share image for /play/. AIOSEO is off on this site,
 * so the page prints its own.
 */
function vance_dc_head() {
	if ( ! is_page( 'play' ) || function_exists( 'aioseo' ) ) {
		return;
	}
	$desc  = 'A free daily maze game with 30 levels. A new maze each day. Keep your streak and challenge a friend.';
	$image = get_template_directory_uri() . '/assets/img/daily-calm-og.jpg';
	echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
	echo '<meta property="og:title" content="Daily Calm: can you clear today\'s maze?">' . "\n";
	echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
	echo '<meta property="og:url" content="' . esc_url( home_url( '/play/' ) ) . '">' . "\n";
	echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n";
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
}
add_action( 'wp_head', 'vance_dc_head', 5 );
