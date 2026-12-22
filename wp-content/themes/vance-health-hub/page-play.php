<?php
/**
 * The /play/ page: the Daily Calm game in a frame. WordPress uses this file for
 * the page with the slug "play". Server side: inc/daily-calm.php.
 *
 * @package Vance_Health_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="main-content" class="vdc">
	<style>
		.vdc { max-width: 1240px; margin: 0 auto; padding: 24px 12px 48px; }
		.vdc h1 { margin: 0 0 6px; text-align: center; }
		.vdc__lead { text-align: center; margin: 0 auto 16px; max-width: 60ch; }
		.vdc__frame { display: block; width: 100%; height: 860px; border: 0; border-radius: var(--radius-surface, 14px); }
		@media (max-width: 1000px) { .vdc { padding: 16px 0 32px; } .vdc__frame { height: 1150px; border-radius: 0; } }
	</style>
	<h1><?php esc_html_e( 'Daily Calm', 'vance-health-hub' ); ?></h1>
	<p class="vdc__lead"><?php esc_html_e( 'A new maze every day, the same for everyone. Clear it, keep your streak and send a friend your score.', 'vance-health-hub' ); ?></p>
	<iframe class="vdc__frame" id="vance-daily-calm" data-src="<?php echo esc_url( vance_dc_game_url() ); ?>" title="<?php esc_attr_e( 'Daily Calm maze game', 'vance-health-hub' ); ?>" allow="clipboard-write; web-share" scrolling="auto"></iframe>
</main>
<script>
// The query is added here, not in PHP, so a cached copy of this page cannot
// give one visitor another visitor's source or challenge. The game checks each value.
(function () {
	var frame = document.getElementById('vance-daily-calm');
	if (frame) frame.src = frame.getAttribute('data-src') + window.location.search;
}());
window.addEventListener('message', function (e) {
	var frame = document.getElementById('vance-daily-calm');
	if (e.origin !== window.location.origin || !frame || e.source !== frame.contentWindow) return;
	if (!e.data || e.data.type !== 'VANCE_GAME_EVENT') return;
	if (['load', 'game_start', 'game_over', 'share_click', 'hub_click', 'reward_view', 'email_submit'].indexOf(e.data.event) === -1) return;
	window.dataLayer = window.dataLayer || [];
	window.dataLayer.push({ event: 'vance_game', game_event: e.data.event });
});
</script>
<?php
get_footer();
