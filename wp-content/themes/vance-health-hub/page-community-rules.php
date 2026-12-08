<?php
/**
 * Community rules (/community-rules/).
 *
 * WordPress picks this file by the page slug. The built-in rules below are the
 * wording to review. Publishing the page is the approval: a reviewer reads the
 * page as a draft (an editor sees it in preview), then publishes it. The
 * Community page shows its rules link only once the page is published
 * (vance_community_rules_url()).
 *
 * Text written in the page body in wp-admin replaces the built-in rules.
 *
 * The rules promise only what the Community does today: every post is read
 * before it shows, a report hides a post at once, and a post that is not
 * published shows its reason to its author. Do not add a response time, a
 * retention period or a contact rule here before the business has decided it.
 *
 * @package Vance_Health_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$vmp_own    = '';
$vmp_status = '';
while ( have_posts() ) {
	the_post();
	$vmp_own    = trim( (string) get_the_content() );
	$vmp_status = (string) get_post_status();
}
?>
<main id="main-content" class="vmp">
	<div class="vmp__wrap">
		<h1><?php esc_html_e( 'Community rules', 'vance-health-hub' ); ?></h1>

		<?php if ( 'publish' !== $vmp_status && current_user_can( 'edit_pages' ) ) : ?>
			<p class="vmp__draft"><?php esc_html_e( 'Editors only: this page is not published. Publish it when a reviewer has approved the wording. Text written in the page body replaces the built-in wording.', 'vance-health-hub' ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $vmp_own ) : ?>
			<div class="vmp__card"><?php echo apply_filters( 'the_content', $vmp_own ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core content filter, editor-written page. ?></div>
		<?php else : ?>
			<p class="vmp__lead"><?php esc_html_e( 'The Community is a place to share what living with a gut condition is like. Please read these rules before you post.', 'vance-health-hub' ); ?></p>

			<div class="vmp__urgent">
				<p><strong><?php esc_html_e( 'If you need help now', 'vance-health-hub' ); ?></strong></p>
				<p><?php esc_html_e( 'The Community is not an emergency service. For urgent medical advice, call NHS 111. In an emergency, call 999.', 'vance-health-hub' ); ?></p>
			</div>

			<section class="vmp__card">
				<h2><?php esc_html_e( 'Privacy', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'Only signed-in members can read discussions and see member profiles. Search engines do not list the Community page. Anything you post can be read by other members and by our moderators, so share only what you are happy for them to read.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'Do not post other people\'s details, such as names, phone numbers, addresses or photos. Do not post your own contact details.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'Never copy what a member wrote to another place. We do not use a member\'s post in our marketing without that member\'s separate written permission.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( 'Names and nicknames', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'You can post with your first name or a nickname. A nickname is not always anonymity. People who know you may still recognise you from what you write. Choose a nickname that does not include your full name, your email address or your workplace.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( 'Be kind', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'Treat every member with respect. No abuse, no harassment, no hate, and no selling. Members share experience. They do not give medical advice.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( 'Medical information and misinformation', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'Talk about what happened to you. Do not tell another member what to take, stop or change. Do not post claims that a food, supplement or product treats, prevents or cures a condition. Do not post advice that tells someone to stop a treatment their clinician gave them.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'A moderator may remove a post that gives medical advice or makes a health claim. Please speak to your own doctor, nurse, pharmacist or dietitian about your care.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( 'Moderation', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'A moderator reads every post before it shows. You can see the state of your latest posts under "Your posts" on the Community page.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'If a moderator does not publish your post, you see the reason there. The reasons are: gives medical advice, product or health claim, unkind or abusive, shares personal details, or off topic. We may remove a member who keeps breaking these rules.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( 'Reporting a post', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'Use the Report link on any post or reply and say what is wrong: medical advice, unkind or abusive, spam or selling, or personal details. Your report hides the post until a moderator has checked it. The moderator then decides whether it can stay.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( 'If a post worries you', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'Moderators do not give medical advice in the Community. If you are worried about your own health, or about another member, use the NHS 111 and 999 details at the top of this page.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( 'Complaints', 'vance-health-hub' ); ?></h2>
				<p>
					<?php esc_html_e( 'If you disagree with a moderator\'s decision, or you have another complaint, contact us.', 'vance-health-hub' ); ?>
					<a href="<?php echo esc_url( home_url( '/contact-us/' ) ); ?>"><?php esc_html_e( 'Contact us', 'vance-health-hub' ); ?></a>.
				</p>
			</section>
		<?php endif; ?>

		<p><a class="vmp__btn" href="<?php echo esc_url( function_exists( 'vance_community_page_url' ) ? vance_community_page_url() : home_url( '/community/' ) ); ?>"><?php esc_html_e( 'Back to the Community', 'vance-health-hub' ); ?></a></p>
	</div>
</main>
<?php
get_footer();
