<?php
/**
 * Daily Calm: the B-Vance waitlist and saved points.
 *
 * Off until "Waitlist and rewards" is ticked under Tools, Daily Calm. While it
 * is off, the join route refuses and nothing about B-Vance is shown.
 *
 * Rules this file keeps:
 * - No health data. It never reads or writes _sla_ keys.
 * - Nothing is stored against an address until the person confirms from their inbox.
 * - The browser holds a random key. The server keeps only its hash.
 * - Points added by the server are capped, because the score comes from the browser.
 * - No discount or price is promised. Tiers give early access and a launch reward.
 *
 * Needs inc/daily-calm.php and inc/waitlist.php.
 *
 * @package Vance_Health_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * True when the waitlist and rewards are switched on.
 *
 * @return bool
 */
function vance_dc_waitlist_on() {
	return '1' === (string) get_option( 'vance_dc_waitlist_on', '0' );
}

/**
 * The agreement wording for joining from the game. DRAFT until legal review.
 *
 * @return string
 */
function vance_dc_join_consent() {
	return vance_waitlist_consent_text() . ' Also save my Daily Calm points and level with my email address.';
}

/**
 * Version of that wording. Raise it when either sentence changes.
 *
 * @return string
 */
function vance_dc_join_version() {
	return 'dc-join-draft-1';
}

/**
 * Tier name for a points total. Keep equal to TIERS in the game's logic.js.
 *
 * @param int $points Points.
 * @return string
 */
function vance_dc_tier( $points ) {
	if ( $points >= 25000 ) {
		return 'Gold';
	}
	if ( $points >= 10000 ) {
		return 'Silver';
	}
	return $points >= 2000 ? 'Bronze' : '';
}

/**
 * One inbox written in different ways gives one value. Used only to limit mail
 * and to stop a person counting as their own friend, never to store data.
 *
 * @param string $email Address.
 * @return string
 */
function vance_dc_inbox( $email ) {
	$parts = explode( '@', strtolower( trim( $email ) ), 2 );
	if ( 2 !== count( $parts ) ) {
		return strtolower( trim( $email ) );
	}
	$local = explode( '+', $parts[0], 2 )[0];
	if ( 'gmail.com' === $parts[1] || 'googlemail.com' === $parts[1] ) {
		return str_replace( '.', '', $local ) . '@gmail.com';
	}
	return $local . '@' . $parts[1];
}

/**
 * Take a database lock, so parallel requests are handled one at a time.
 *
 * @param string $name Lock name.
 * @return bool False when it could not be had in five seconds.
 */
function vance_dc_lock( $name ) {
	global $wpdb;
	if ( ! is_object( $wpdb ) ) {
		return true;
	}
	// Lock names are shared by every site on the database server.
	$id = 'vance_dc_' . $name . '_' . md5( home_url( '/' ) );
	return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $id ) );
}

/**
 * Give the lock back.
 *
 * @param string $name Lock name.
 */
function vance_dc_unlock( $name ) {
	global $wpdb;
	if ( is_object( $wpdb ) ) {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'vance_dc_' . $name . '_' . md5( home_url( '/' ) ) ) );
	}
}

/**
 * The /64 network of an IPv6 sender, or '' for IPv4.
 *
 * @return string
 */
function vance_dc_network() {
	$ip     = function_exists( 'vance_get_client_ip' ) ? vance_get_client_ip() : '';
	$packed = false !== strpos( $ip, ':' ) ? inet_pton( $ip ) : false;
	return false === $packed ? '' : bin2hex( substr( $packed, 0, 8 ) );
}

/**
 * Count a confirm email BEFORE it is sent, if the limits allow it.
 *
 * @param string $email Address.
 * @param string $form  'join' or 'recipes'.
 * @return string '' when a mail may go, else 'busy', 'ip', 'inbox' or 'site'.
 */
function vance_dc_mail_reserve( $email, $form ) {
	if ( ! vance_dc_lock( 'mail' ) ) {
		return 'busy';
	}
	$network = vance_dc_network();
	$net_key = 'vance_dc_mn_' . gmdate( 'Ymd' ) . md5( $network );
	if ( ( '' !== $network && (int) get_transient( $net_key ) >= 10 )
		|| ( function_exists( 'vance_rate_limit' ) && ! vance_rate_limit( 'dc_mail_day', 10, DAY_IN_SECONDS ) ) ) {
		$blocked = 'ip';
	} else {
		$blocked = vance_dc_mail_blocked( $email, $form );
		if ( '' === $blocked ) {
			vance_dc_mail_sent( $email, $form );
			if ( '' !== $network ) {
				set_transient( $net_key, 1 + (int) get_transient( $net_key ), DAY_IN_SECONDS );
			}
		}
	}
	vance_dc_unlock( 'mail' );
	return $blocked;
}

/**
 * Take back the count for a mail that was not sent.
 *
 * @param string $email Address.
 * @param string $form  'join' or 'recipes'.
 */
function vance_dc_mail_release( $email, $form ) {
	if ( vance_dc_lock( 'mail' ) ) {
		$day = gmdate( 'Ymd' );
		foreach ( array( 'vance_dc_mi_' . $day . md5( vance_dc_inbox( $email ) ), 'vance_dc_ms_' . $form . '_' . $day ) as $key ) {
			set_transient( $key, max( 0, (int) get_transient( $key ) - 1 ), DAY_IN_SECONDS );
		}
		vance_dc_unlock( 'mail' );
	}
}

/**
 * Limits on confirm emails: 3 a day to one inbox, 300 a day for each form.
 *
 * @param string $email Address.
 * @param string $form  'join' or 'recipes'.
 * @return string '' when a mail may go, else 'inbox' or 'site'.
 */
function vance_dc_mail_blocked( $email, $form = 'join' ) {
	$day = gmdate( 'Ymd' );
	if ( (int) get_transient( 'vance_dc_mi_' . $day . md5( vance_dc_inbox( $email ) ) ) >= 3 ) {
		return 'inbox';
	}
	return (int) get_transient( 'vance_dc_ms_' . $form . '_' . $day ) >= 300 ? 'site' : '';
}

/**
 * Count one sent confirm email.
 *
 * @param string $email Address.
 * @param string $form  'join' or 'recipes'.
 */
function vance_dc_mail_sent( $email, $form = 'join' ) {
	$day = gmdate( 'Ymd' );
	foreach ( array( 'vance_dc_mi_' . $day . md5( vance_dc_inbox( $email ) ), 'vance_dc_ms_' . $form . '_' . $day ) as $key ) {
		set_transient( $key, 1 + (int) get_transient( $key ), DAY_IN_SECONDS );
	}
}

/**
 * The stored player for an id, or null.
 *
 * @param string $id md5 of the lower-case address.
 * @return array|null
 */
function vance_dc_player( $id ) {
	$player = '' === $id ? null : get_option( 'vance_dc_pl_' . $id, null );
	return is_array( $player ) ? $player : null;
}

/**
 * What the browser and the Hub may show. Never the address.
 *
 * @param array $player Stored player.
 * @return array
 */
function vance_dc_public( $player ) {
	return array(
		'confirmed' => true,
		'points'    => (int) $player['points'],
		'level'     => (int) $player['level'],
		'friends'   => (int) $player['friends'],
		'code'      => (string) $player['code'],
	);
}

/**
 * Add one run to a player. Pure, so it can be tested.
 *
 * @param array  $player Stored player.
 * @param int    $score  Run score from the browser.
 * @param int    $level  Level the browser has reached.
 * @param string $today  Y-m-d.
 * @return array
 */
function vance_dc_add_run( $player, $score, $level, $today ) {
	if ( $player['day'] !== $today ) {
		$yesterday           = gmdate( 'Y-m-d', strtotime( $today . ' 12:00:00 UTC' ) - 86400 );
		$player['streak']    = $player['day'] === $yesterday ? (int) $player['streak'] + 1 : 1;
		$player['day']       = $today;
		$player['runs']      = 0;
		$player['today']     = 0;
		// At most one new level for each day.
		$player['level'] = max( (int) $player['level'], min( 30, (int) $player['level'] + 1, max( 0, (int) $level ) ) );
	}
	if ( $player['runs'] >= 20 ) {
		return $player;
	}
	$add = max( 0, min( 5000, (int) $score ) );
	if ( 0 === (int) $player['runs'] ) {
		$add += 500 + 100 * min( 10, (int) $player['streak'] );
	}
	$add               = max( 0, min( $add, 10000 - (int) $player['today'] ) );
	$player['runs']    = (int) $player['runs'] + 1;
	$player['today']   = (int) $player['today'] + $add;
	$player['points']  = (int) $player['points'] + $add;
	return $player;
}

/**
 * REST: tell the game what to show.
 *
 * @return WP_REST_Response
 */
function vance_dc_rest_config() {
	$on       = vance_dc_waitlist_on();
	$response = new WP_REST_Response(
		array(
			'waitlist' => $on,
			'consent'  => $on ? vance_dc_join_consent() : '',
		),
		200
	);
	// A cached answer would hide a change of the switch.
	do_action( 'litespeed_control_set_nocache', 'daily calm config' );
	if ( method_exists( $response, 'header' ) ) {
		$response->header( 'Cache-Control', 'no-store' );
	}
	return $response;
}

/**
 * REST: take a waitlist request and send the confirm email.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function vance_dc_rest_join( $request ) {
	$fail = function ( $message, $status ) {
		return new WP_REST_Response( array( 'message' => $message ), $status );
	};
	$ok   = new WP_REST_Response( array( 'message' => 'Check your email and press the confirm button. Look in your junk folder too.' ), 200 );

	if ( ! vance_dc_waitlist_on() ) {
		return $fail( 'The waitlist is not open yet.', 403 );
	}
	if ( ! vance_dc_same_origin() ) {
		return $fail( 'This request is not allowed.', 403 );
	}
	if ( '' !== (string) $request->get_param( 'website' ) ) {
		return $ok; // Honeypot: drop silently.
	}
	if ( function_exists( 'vance_rate_limit' ) && ! vance_rate_limit( 'dc_join', 5, 900 ) ) {
		return $fail( 'Too many tries. Please wait a few minutes.', 429 );
	}
	$raw   = $request->get_param( 'email' );
	$email = is_string( $raw ) ? sanitize_email( $raw ) : '';
	if ( ! is_email( $email ) ) {
		return $fail( 'Please enter a valid email address.', 422 );
	}
	if ( true !== $request->get_param( 'consent' ) ) {
		return $fail( 'Please tick the box. We cannot add you without it.', 422 );
	}
	$key = $request->get_param( 'key' );
	if ( ! is_string( $key ) || ! preg_match( '/\A[a-f0-9]{32}\z/', $key ) ) {
		return $fail( 'Please reload the game and try again.', 422 );
	}
	$blocked = vance_dc_mail_reserve( $email, 'join' );
	if ( 'ip' === $blocked ) {
		return $fail( 'Too many tries today. Please try again tomorrow.', 429 );
	}
	if ( 'inbox' === $blocked ) {
		return $ok;
	}
	if ( '' !== $blocked ) {
		return $fail( 'The list is busy. Please try again tomorrow.', 503 );
	}

	// Levels went live on 22 December 2026. Nobody can be further on than the days since then.
	$days  = 1 + (int) floor( ( time() - strtotime( '2026-12-22 00:00:00 UTC' ) ) / 86400 );
	$level = max( 0, min( 30, max( 1, $days ), (int) $request->get_param( 'level' ) ) );
	$token = wp_generate_password( 40, false );
	set_transient(
		'vance_dc_w_' . hash( 'sha256', $token ),
		array(
			'email'  => $email,
			'key'    => hash( 'sha256', $key ),
			'source' => vance_dc_source( $request->get_param( 'source' ) ),
			'friend' => substr( (string) preg_replace( '/[^A-Z0-9]/', '', (string) $request->get_param( 'friend' ) ), 0, 8 ),
			'level'  => $level,
			// Points earned before joining. The browser sends them, so they stay below Silver.
			'points' => max( 0, min( (int) $request->get_param( 'points' ), 9999 ) ),
			'streak' => 0,
			'day'    => '',
			'runs'   => 0,
			'today'  => 0,
			'at'     => gmdate( 'c' ),
		),
		2 * DAY_IN_SECONDS
	);

	set_transient( 'vance_dc_wk_' . hash( 'sha256', $key ), hash( 'sha256', $token ), 2 * DAY_IN_SECONDS );
	$index   = 'vance_dc_wa_' . md5( strtolower( $email ) );
	$waiting = (array) get_transient( $index );
	$waiting[] = hash( 'sha256', $token );
	set_transient( $index, array_values( array_filter( $waiting ) ), 2 * DAY_IN_SECONDS );

	$link = add_query_arg( 'vance_dc_join', $token, home_url( '/' ) );
	$body = "You asked to join the B-Vance waitlist from the Daily Calm game.\n\n"
		. "To confirm, open this page and press the button:\n" . $link . "\n\n"
		. "You agreed to this: \"" . vance_dc_join_consent() . "\"\n\n"
		. "If this was not you, do nothing. We will not add you.\n";
	if ( ! wp_mail( $email, 'Confirm your place on the B-Vance waitlist', $body ) ) {
		vance_dc_mail_release( $email, 'join' );
		return $fail( 'We could not send the email. Please try again later.', 500 );
	}
	return $ok;
}

/**
 * Act on a confirmed request.
 *
 * @param array $pending Stored request.
 * @param bool  $linked  True when the device that asked belongs to the person
 *                       who confirmed.
 */
function vance_dc_join_confirm( $pending, $linked = true ) {
	$email  = $pending['email'];
	$id     = md5( strtolower( $email ) );
	$player = vance_dc_player( $id );
	$is_new = null === $player;

	if ( $is_new ) {
		$code   = strtoupper( wp_generate_password( 8, false ) );
		$player = array(
			'email'   => $email,
			'code'    => $code,
			'points'  => 0,
			'level'   => 0,
			'friends' => 0,
			'seen'    => array(),
			'keys'    => array(),
			'streak'  => 0,
			'day'     => '',
			'runs'    => 0,
			'today'   => 0,
			'joined'  => gmdate( 'c' ),
		);
		update_option( 'vance_dc_code_' . $code, $id, false );
	}

	// The first device linked to an entry brings its own game with it.
	$first_link = $linked && empty( $player['keys'] );
	if ( $first_link ) {
		$player['points'] = max( (int) $player['points'], (int) $pending['points'] );
		$player['level']  = max( (int) $player['level'], (int) $pending['level'] );
		$player['streak'] = (int) ( $pending['streak'] ?? 0 );
		$player['day']    = (string) ( $pending['day'] ?? '' );
		$player['runs']   = (int) ( $pending['runs'] ?? 0 );
		$player['today']  = (int) ( $pending['today'] ?? 0 );
	}

	if ( $linked && ! in_array( $pending['key'], $player['keys'], true ) ) {
		$player['keys'][] = $pending['key'];
		while ( count( $player['keys'] ) > 5 ) {
			delete_option( 'vance_dc_key_' . array_shift( $player['keys'] ) );
		}
	}
	if ( $linked ) {
		update_option( 'vance_dc_key_' . $pending['key'], $id, false );
	}
	update_option( 'vance_dc_pl_' . $id, $player, false );

	// Credit the friend whose link was used, once for each inbox.
	if ( $first_link && '' !== $pending['friend'] ) {
		$friend_id = (string) get_option( 'vance_dc_code_' . $pending['friend'], '' );
		$friend    = vance_dc_player( $friend_id );
		$mark      = hash_hmac( 'sha256', vance_dc_inbox( $email ), wp_salt() );
		$seen      = $friend ? (array) ( $friend['seen'] ?? array() ) : array();
		if ( $friend && vance_dc_inbox( $friend['email'] ) !== vance_dc_inbox( $email ) && ! in_array( $mark, $seen, true ) && (int) $friend['friends'] < 30 ) {
			$friend['seen']    = array_merge( $seen, array( $mark ) );
			$friend['friends'] = (int) $friend['friends'] + 1;
			$friend['points']  = (int) $friend['points'] + 1000;
			update_option( 'vance_dc_pl_' . $friend_id, $friend, false );
		}
	}

	// The same consent store as the waitlist page, so export and erase cover it.
	$records = get_option( 'vance_waitlist_consents', array() );
	$records = is_array( $records ) ? $records : array();
	$row     = array(
		'email'     => $email,
		'at'        => $pending['at'],
		'version'   => vance_dc_join_version(),
		'source'    => $pending['source'],
		'confirmed' => true,
	);
	$records   = array_values(
		array_filter(
			$records,
			function ( $old ) use ( $email ) {
				return ! empty( $old['confirmed'] ) || ! isset( $old['email'] ) || 0 !== strcasecmp( $old['email'], $email );
			}
		)
	);
	$records[] = $row;
	update_option( 'vance_waitlist_consents', $records, false );

	if ( function_exists( 'FluentCrmApi' ) ) {
		try {
			$contacts = FluentCrmApi( 'contacts' );
			$contact  = array(
				'email' => $email,
				'tags'  => array( 'waitlist-b-vance', 'game-daily-calm' ),
				'lists' => array( 'B-Vance Waitlist' ),
			);
			// An existing contact keeps their status, so an unsubscribe stands.
			$existing = $contacts->getContact( $email );
			if ( ! $existing ) {
				$contact['status'] = 'subscribed';
				$contact['source'] = 'daily-calm';
			} elseif ( 'pending' === ( $existing->status ?? '' ) ) {
				$contact['status'] = 'subscribed';
			}
			$contacts->createOrUpdate( $contact );
		} catch ( \Throwable $e ) {
			error_log( 'vance daily calm: FluentCRM waitlist call failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	vance_dc_count( 'email_confirm', $pending['source'] );
}

/**
 * REST: save a run, or with no score just read, for a confirmed player.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function vance_dc_rest_save( $request ) {
	$none = new WP_REST_Response( array( 'confirmed' => false ), 200 );
	$key  = $request->get_param( 'key' );
	if ( ! vance_dc_waitlist_on() || ! vance_dc_same_origin() || ! is_string( $key ) || ! preg_match( '/\A[a-f0-9]{32}\z/', $key )
		|| ( function_exists( 'vance_rate_limit' ) && ! vance_rate_limit( 'dc_save', 120, 3600 ) ) ) {
		return $none;
	}
	$id     = (string) get_option( 'vance_dc_key_' . hash( 'sha256', $key ), '' );
	$player = vance_dc_player( $id );
	if ( ! $player ) {
		// Not confirmed yet: keep the run with the waiting request.
		$waiting = 'vance_dc_w_' . (string) get_transient( 'vance_dc_wk_' . hash( 'sha256', $key ) );
		$pending = get_transient( $waiting );
		if ( is_array( $pending ) && null !== $request->get_param( 'score' ) ) {
			$pending = vance_dc_add_run( $pending, (int) $request->get_param( 'score' ), (int) $request->get_param( 'level' ), gmdate( 'Y-m-d' ) );
			$left    = 2 * DAY_IN_SECONDS - ( time() - (int) strtotime( $pending['at'] ) );
			set_transient( $waiting, $pending, max( 60, $left ) );
		}
		return $none;
	}
	$score = (int) $request->get_param( 'score' );
	if ( null !== $request->get_param( 'score' ) ) {
		$player = vance_dc_add_run( $player, $score, (int) $request->get_param( 'level' ), gmdate( 'Y-m-d' ) );
		update_option( 'vance_dc_pl_' . $id, $player, false );
	}
	return new WP_REST_Response( vance_dc_public( $player ), 200 );
}

add_action(
	'rest_api_init',
	function () {
		foreach ( array( 'config' => 'GET', 'join' => 'POST', 'save' => 'POST' ) as $route => $method ) {
			register_rest_route(
				'vance-health/v1',
				'/game/' . $route,
				array(
					'methods'             => $method,
					'callback'            => 'vance_dc_rest_' . $route,
					// Public by design: players are not signed in.
					'permission_callback' => '__return_true',
				)
			);
		}
	}
);

/**
 * The extra fields on the confirm page. When this browser is the one that asked,
 * the box is hidden and the key proves it. Otherwise the person decides.
 *
 * @param string $key_hash sha256 of the key that asked.
 * @return string
 */
function vance_dc_device_fields( $key_hash ) {
	$key_hash = preg_replace( '/[^a-f0-9]/', '', (string) $key_hash );
	return '<input type="hidden" name="vance_dc_device" id="vdc-device">'
		. '<p id="vdc-mine" style="text-align:left"><label><input type="checkbox" name="vance_dc_mine" value="1"> '
		. 'I asked for this email myself on another device or app. Link that game to my email address. If you did not ask for this email, do not tick.</label></p>'
		. '<script>(async function(){try{var k=JSON.parse(localStorage.getItem("vance_daily_calm_v2")||"{}").key;if(!k){return;}'
		. 'document.getElementById("vdc-device").value=k;var d=await crypto.subtle.digest("SHA-256",new TextEncoder().encode(k));'
		. 'var h=Array.from(new Uint8Array(d),function(b){return b.toString(16).padStart(2,"0");}).join("");'
		. 'if(h==="' . $key_hash . '"){document.getElementById("vdc-mine").hidden=true;}}catch(e){}})();</script>';
}

/**
 * The confirm link. It needs a button press, so a mail scanner does not act.
 */
function vance_dc_join_link() {
	// phpcs:disable WordPress.Security.NonceVerification -- the token is the proof.
	if ( ! isset( $_GET['vance_dc_join'] ) || ! is_string( $_GET['vance_dc_join'] ) ) {
		return;
	}
	if ( ! vance_dc_waitlist_on() ) {
		vance_dc_page( 'The waitlist is closed', 'Nothing was saved. Please try again when it opens.' );
	}
	$token   = preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_GET['vance_dc_join'] ) );
	$key     = 'vance_dc_w_' . hash( 'sha256', $token );
	$pending = get_transient( $key );
	if ( ! is_array( $pending ) ) {
		vance_dc_page( 'This link has expired', 'If you already confirmed, you are on the list. If not, play again and join once more.' );
	}
	if ( ! isset( $_SERVER['REQUEST_METHOD'], $_POST['vance_dc_go'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		vance_dc_page( 'One more step', 'Press the button to join the B-Vance waitlist and save your points.', 'Confirm my place', vance_dc_device_fields( $pending['key'] ) );
	}
	$device = isset( $_POST['vance_dc_device'] ) && is_string( $_POST['vance_dc_device'] ) ? wp_unslash( $_POST['vance_dc_device'] ) : '';
	$linked = ! empty( $_POST['vance_dc_mine'] ) || hash_equals( (string) $pending['key'], hash( 'sha256', $device ) );

	// A double press must not count twice.
	if ( ! vance_dc_lock( 'confirm' ) ) {
		vance_dc_page( 'Please try again', 'We are busy. Open the link in the email once more.' );
	}
	$pending = get_transient( $key );
	// WordPress remembers the first read, so the delete decides who goes on.
	if ( is_array( $pending ) && delete_transient( $key ) ) {
		vance_dc_join_confirm( $pending, $linked );
	}
	vance_dc_unlock( 'confirm' );
	if ( $linked ) {
		vance_dc_page( 'You are on the list', 'Your points are saved. Play each day to climb from Bronze to Gold.' );
	}
	vance_dc_page( 'You are on the list', 'Your game points are not linked yet. To save them, join once more from the game, then tick the box on the page that opens.' );
	// phpcs:enable
}
add_action( 'template_redirect', 'vance_dc_join_link', 1 );

/**
 * The Daily Calm card on the Hub dashboard. With "every member" on, all members
 * see it. Points show only to a member whose own email address is verified and
 * has joined from the game.
 *
 * @param WP_User $user Current user.
 */
function vance_dc_dashboard_card( $user ) {
	if ( ! $user || empty( $user->user_email ) ) {
		return;
	}
	$player = null;
	if ( vance_dc_waitlist_on()
		&& '0' !== (string) get_user_meta( $user->ID, '_vance_email_verified', true )
		&& ! get_user_meta( $user->ID, '_vance_dc_email_changed', true ) ) {
		$player = vance_dc_player( md5( strtolower( $user->user_email ) ) );
	}
	if ( ! $player && '1' !== (string) get_option( 'vance_dc_hubcard_on', '0' ) ) {
		return;
	}
	echo '<section style="background:#fff;border:1px solid #E2E8F0;border-radius:var(--radius-surface, 14px);padding:20px;margin:0 0 24px">'
		. '<h3 style="margin:0 0 8px">Daily Calm</h3>';
	if ( $player ) {
		$tier = vance_dc_tier( (int) $player['points'] );
		$link = add_query_arg( 'friend', $player['code'], home_url( '/play/' ) );
		echo '<p style="margin:0 0 8px"><strong>' . esc_html( number_format_i18n( (int) $player['points'] ) ) . ' points</strong> &middot; level ' . (int) $player['level'] . ' of 30'
			. ( $tier ? ' &middot; ' . esc_html( $tier ) . ' tier' : '' ) . ' &middot; friends joined: ' . (int) $player['friends'] . '</p>'
			. '<p style="margin:0 0 12px;word-break:break-all">Your friend link: <a href="' . esc_url( $link ) . '">' . esc_html( $link ) . '</a></p>';
	} else {
		echo '<p style="margin:0 0 12px">A free daily maze game with 30 levels. A new maze each day.</p>';
	}
	echo '<a href="' . esc_url( add_query_arg( 'utm_source', 'hub', home_url( '/play/' ) ) ) . '" style="display:inline-block;background:#006666;color:#fff;text-decoration:none;border-radius:var(--radius-control, 6px);padding:10px 18px;font-weight:600">Play today\'s level</a>'
		. '</section>';
}

/**
 * Note that a member changed their account email after joining.
 *
 * @param int     $user_id  User id.
 * @param WP_User $old_user The user before the change.
 */
function vance_dc_email_changed( $user_id, $old_user ) {
	$user = get_userdata( $user_id );
	if ( $user && $old_user && 0 !== strcasecmp( (string) $user->user_email, (string) $old_user->user_email ) ) {
		update_user_meta( $user_id, '_vance_dc_email_changed', 1 );
	}
}
add_action( 'profile_update', 'vance_dc_email_changed', 10, 2 );

/**
 * Personal data export of the game record.
 *
 * @param string $email Address.
 * @return array
 */
function vance_dc_player_export( $email ) {
	$id     = md5( strtolower( $email ) );
	$player = vance_dc_player( $id );
	$data   = array();
	if ( $player ) {
		$fields = array();
		foreach ( array( 'joined' => 'Joined at', 'points' => 'Points', 'level' => 'Level', 'friends' => 'Friends joined', 'code' => 'Friend code', 'day' => 'Last played' ) as $k => $label ) {
			$fields[] = array( 'name' => $label, 'value' => (string) $player[ $k ] );
		}
		$data[] = array(
			'group_id'    => 'vance-daily-calm-rewards',
			'group_label' => 'Daily Calm points',
			'item_id'     => 'vance-daily-calm-rewards-' . $id,
			'data'        => $fields,
		);
	}
	return array( 'data' => $data, 'done' => true );
}

/**
 * Personal data erase of the game record.
 *
 * @param string $email Address.
 * @return array
 */
function vance_dc_player_erase( $email ) {
	$id     = md5( strtolower( $email ) );
	$player = vance_dc_player( $id );
	foreach ( array_filter( (array) get_transient( 'vance_dc_wa_' . $id ) ) as $token_hash ) {
		delete_transient( 'vance_dc_w_' . $token_hash );
	}
	delete_transient( 'vance_dc_wa_' . $id );
	if ( $player ) {
		foreach ( (array) $player['keys'] as $hash ) {
			delete_option( 'vance_dc_key_' . $hash );
		}
		delete_option( 'vance_dc_code_' . $player['code'] );
		delete_option( 'vance_dc_pl_' . $id );
	}
	return array( 'items_removed' => (bool) $player, 'items_retained' => false, 'messages' => array(), 'done' => true );
}

add_filter(
	'wp_privacy_personal_data_exporters',
	function ( $exporters ) {
		$exporters['vance-daily-calm-rewards'] = array( 'exporter_friendly_name' => 'Daily Calm points', 'callback' => 'vance_dc_player_export' );
		return $exporters;
	}
);
add_filter(
	'wp_privacy_personal_data_erasers',
	function ( $erasers ) {
		$erasers['vance-daily-calm-rewards'] = array( 'eraser_friendly_name' => 'Daily Calm points', 'callback' => 'vance_dc_player_erase' );
		return $erasers;
	}
);
