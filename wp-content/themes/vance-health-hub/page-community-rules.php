<?php
/**
 * Community rules (/community-rules/).
 *
 * WordPress picks this file by the page slug. The built-in guidelines below are
 * the wording to review. Publishing the page is the approval: a reviewer reads
 * the page as a draft (an editor sees it in preview), then publishes it. The
 * Community page shows its rules link only once the page is published
 * (vance_community_rules_url()).
 *
 * The heading is the title of the WordPress page, so the owner can rename it
 * (for example "Community guidelines") in wp-admin. Text written in the page
 * body in wp-admin replaces the built-in guidelines.
 *
 * Source of the wording: "VANCE Health Hub Community Guidelines", draft of
 * 8 December 2026. The guidelines promise only what the Community does today:
 * every post and reply is read before it shows, a report may hide a post, and a
 * post that is not published shows its reason to its author. Do not add a
 * response time, a retention period or a contact rule here before the business
 * has decided it.
 *
 * @package Vance_Health_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$vmp_own    = '';
$vmp_status = '';
$vmp_title  = '';
while ( have_posts() ) {
	the_post();
	$vmp_own    = trim( (string) get_the_content() );
	$vmp_status = (string) get_post_status();
	$vmp_title  = trim( (string) get_the_title() );
}
if ( '' === $vmp_title ) {
	$vmp_title = __( 'Community rules', 'vance-health-hub' );
}
?>
<main id="main-content" class="vmp">
	<div class="vmp__wrap">
		<h1><?php echo esc_html( $vmp_title ); ?></h1>

		<?php if ( 'publish' !== $vmp_status && current_user_can( 'edit_pages' ) ) : ?>
			<p class="vmp__draft"><?php esc_html_e( 'Editors only: this page is not published. Publish it when a reviewer has approved the wording. Text written in the page body replaces the built-in wording.', 'vance-health-hub' ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $vmp_own ) : ?>
			<div class="vmp__card"><?php echo apply_filters( 'the_content', $vmp_own ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core content filter, editor-written page. ?></div>
		<?php else : ?>
			<p class="vmp__lead"><strong><?php esc_html_e( 'Connect. Share. Support.', 'vance-health-hub' ); ?></strong></p>
			<p><?php esc_html_e( 'Living with a gut condition can sometimes feel isolating. The VANCE Community is a place to ask questions, share experiences, learn from others and connect with people who understand. Whether you are newly diagnosed, have been managing a condition for years or are supporting someone you care about, you are welcome here.', 'vance-health-hub' ); ?></p>
			<p><?php esc_html_e( 'To help keep our Community supportive, respectful and safe, please follow these simple guidelines.', 'vance-health-hub' ); ?></p>

			<div class="vmp__urgent">
				<p><strong><?php esc_html_e( 'If you need help now', 'vance-health-hub' ); ?></strong></p>
				<p><?php esc_html_e( 'The Community is not a medical service and is not monitored as an emergency support service. For urgent medical help, see section 7. In a life-threatening emergency, call 999.', 'vance-health-hub' ); ?></p>
			</div>

			<section class="vmp__card">
				<h2><?php esc_html_e( '1. Be kind and supportive', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'Everyone\'s health journey is different. Respect other people\'s experiences, opinions and choices, even when they differ from your own.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'There is no place here for bullying, harassment, discrimination, abusive language or deliberately misleading content.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( '2. Share experiences, not medical advice', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'We encourage you to talk about your personal experiences, including symptoms, treatments, food, nutrition and everyday challenges. However, what works for one person may not work for another.', 'vance-health-hub' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Share what has or has not worked for you.', 'vance-health-hub' ); ?></li>
					<li><?php esc_html_e( 'Do not diagnose another member or recommend specific treatments or dosages.', 'vance-health-hub' ); ?></li>
					<li><?php esc_html_e( 'Do not encourage anyone to start, stop or change their medication.', 'vance-health-hub' ); ?></li>
					<li><?php esc_html_e( 'Do not make unsupported or misleading claims that a food, supplement or product can treat, prevent or cure a condition.', 'vance-health-hub' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'The Community is for peer support, not professional medical advice. Always speak to a qualified healthcare professional about decisions affecting your health.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( '3. Protect your privacy', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'Community discussions and member profiles are only accessible to signed-in members and authorised members of the VANCE team.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'You can use your first name or a nickname. However, using a nickname does not guarantee anonymity. Choose one that does not reveal your full name, email address or workplace.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'Please do not share:', 'vance-health-hub' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Your full name, address, email address or telephone number.', 'vance-health-hub' ); ?></li>
					<li><?php esc_html_e( 'Information that could identify another person.', 'vance-health-hub' ); ?></li>
					<li><?php esc_html_e( 'Medical documents containing personal information.', 'vance-health-hub' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'Only share information you feel comfortable sharing with other members. Respect the privacy of others. Do not copy, screenshot or share another member\'s posts outside the Community without their permission.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'VANCE will not use your posts in marketing materials without your separate written permission.', 'vance-health-hub' ); ?>
					<?php esc_html_e( 'For more information, please see our', 'vance-health-hub' ); ?>
					<a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>"><?php esc_html_e( 'Privacy Policy', 'vance-health-hub' ); ?></a>.</p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( '4. Keep it relevant and genuine', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'The Community is here to support people living with digestive health conditions.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'Please do not post advertisements, promotional content, affiliate links, fundraising requests, spam or unsolicited commercial offers.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'You are welcome to discuss your genuine experiences with products and services, but please do not use the Community to promote or sell them.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( '5. How we moderate', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'To help maintain a safe and supportive environment, all posts and replies are reviewed by a moderator before publication.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'You can check the status of your latest posts under "Your posts" on the Community page.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'We may decline or remove content that breaks these guidelines. If your post is not published, you will be able to see the reason.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'Members who repeatedly or seriously breach these guidelines may have their Community access restricted or removed.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'Moderation does not mean that VANCE endorses or medically verifies the information shared by members.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( '6. Report a concern', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'If you see something that concerns you, please use the Report link on each post or reply.', 'vance-health-hub' ); ?></p>
				<p><?php esc_html_e( 'You can report content that includes:', 'vance-health-hub' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Unsafe medical advice or misleading health claims.', 'vance-health-hub' ); ?></li>
					<li><?php esc_html_e( 'Abusive, harmful or illegal content.', 'vance-health-hub' ); ?></li>
					<li><?php esc_html_e( 'Spam or commercial promotion.', 'vance-health-hub' ); ?></li>
					<li><?php esc_html_e( 'Personal or confidential information.', 'vance-health-hub' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'Reported content may be temporarily hidden while our moderation team reviews it.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( '7. Know when to seek professional help', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'The Community is not a medical service and is not monitored as an emergency support service. Please do not wait for a Community response if you need urgent medical attention.', 'vance-health-hub' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Urgent medical help: call 111 in England, Scotland or Wales. In Northern Ireland, contact your GP or local out-of-hours service.', 'vance-health-hub' ); ?></li>
					<li><?php esc_html_e( 'Life-threatening emergency: call 999.', 'vance-health-hub' ); ?></li>
					<li><?php esc_html_e( 'Outside the UK: contact your local urgent care or emergency service.', 'vance-health-hub' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'If you are concerned about another member\'s wellbeing, report the post and encourage them to seek appropriate professional support.', 'vance-health-hub' ); ?></p>
			</section>

			<section class="vmp__card">
				<h2><?php esc_html_e( '8. Questions, feedback and complaints', 'vance-health-hub' ); ?></h2>
				<p><?php esc_html_e( 'We want the Community to be a positive experience for everyone.', 'vance-health-hub' ); ?></p>
				<p>
					<?php esc_html_e( 'If you have a concern, disagree with a moderation decision or would like to make a complaint, please', 'vance-health-hub' ); ?>
					<a href="<?php echo esc_url( home_url( '/contact-us/' ) ); ?>"><?php esc_html_e( 'contact us', 'vance-health-hub' ); ?></a>.
				</p>
				<p><?php esc_html_e( 'Your experiences matter. Your questions are welcome. Together, we can make living with a gut condition a little less isolating.', 'vance-health-hub' ); ?></p>
			</section>
		<?php endif; ?>

		<p><a class="vmp__btn" href="<?php echo esc_url( function_exists( 'vance_community_page_url' ) ? vance_community_page_url() : home_url( '/community/' ) ); ?>"><?php esc_html_e( 'Back to the Community', 'vance-health-hub' ); ?></a></p>
	</div>
</main>
<?php
get_footer();
