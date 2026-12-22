<?php
/**
 * Tests for the organic social plan code:
 *   inc/attribution.php, inc/marketing-pages.php, inc/waitlist.php and the plan
 *   page templates. Plain PHP, no WordPress. Run: php tests/marketing.test.php
 * Exits 1 when any check fails.
 */

define( 'ABSPATH', true );
define( 'DAY_IN_SECONDS', 86400 );
$THEME = dirname( __DIR__ ) . '/wp-content/themes/vance-health-hub';

/* ---- stubs ---------------------------------------------------------------- */
$GLOBALS['META']    = array();
$GLOBALS['OPTIONS'] = array();
$GLOBALS['CRM']     = array();
$GLOBALS['FILTERS'] = array();
class JsonReply extends Exception {
	public $ok; public $data; public $status;
	public function __construct( $ok, $data, $status ) { parent::__construct( 'json' ); $this->ok = $ok; $this->data = $data; $this->status = $status; }
}
function add_action() {}
function add_filter( $tag, $cb ) { $GLOBALS['FILTERS'][ $tag ][] = $cb; }
function apply_filters( $tag, $value ) { return $value; }
function __( $s ) { return $s; }
function wp_unslash( $v ) { return $v; }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_email( $v ) { return trim( (string) $v ); }
function is_email( $v ) { return (bool) preg_match( '/^[^@\s]+@[^@\s]+\.[^@\s]+$/', (string) $v ); }
function update_user_meta( $id, $k, $v ) { $GLOBALS['META'][ $id ][ $k ] = $v; }
function get_user_meta( $id, $k, $single = true ) { return $GLOBALS['META'][ $id ][ $k ] ?? ''; }
function get_option( $k, $d = false ) { return $GLOBALS['OPTIONS'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['OPTIONS'][ $k ] = $v; return true; }
function wp_verify_nonce( $n, $a ) { return 'good' === $n && 'vance_waitlist' === $a; }
function vance_rate_limit() { return true; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wp_send_json_success( $d = null, $s = 200 ) { throw new JsonReply( true, $d, $s ); }
function wp_send_json_error( $d = null, $s = 400 ) { throw new JsonReply( false, $d, $s ); }
$GLOBALS['CRM_EXISTING'] = array();
function FluentCrmApi() {
	return new class() {
		public function createOrUpdate( $data ) { $GLOBALS['CRM'][] = $data; return true; }
		public function getContact( $email ) { return in_array( strtolower( $email ), $GLOBALS['CRM_EXISTING'], true ) ? (object) array( 'email' => $email ) : null; }
	};
}
$GLOBALS['GET_POSTS_ARGS'] = array();
function get_posts( $args ) { $GLOBALS['GET_POSTS_ARGS'][] = $args; return array(); }

require $THEME . '/inc/attribution.php';
require $THEME . '/inc/marketing-pages.php';
require $THEME . '/inc/waitlist.php';

/* ---- harness ---------------------------------------------------------------- */
$GLOBALS['PASS'] = 0;
$GLOBALS['FAILS'] = array();
function check( $label, $ok ) {
	if ( $ok ) { $GLOBALS['PASS']++; return; }
	$GLOBALS['FAILS'][] = $label;
}
function section( $t ) { echo "\n-- $t\n"; }
function waitlist_call( array $post ) {
	$_POST = $post;
	try {
		vance_waitlist_signup_ajax();
	} catch ( JsonReply $r ) {
		return $r;
	}
	return null;
}
$good = array( 'nonce' => 'good', 'email' => 'a@example.test', 'first_name' => 'Ann', 'consent' => '1' );

/* ---- 1. attribution values ----------------------------------------------------- */
section( '1. Campaign values are short safe labels' );
check( 'clean: lower case, junk stripped', 'instagram' === vance_attribution_clean( ' Instagram!! ' ) );
check( 'clean: markup and quotes removed', 'scriptalert1script' === vance_attribution_clean( '<script>alert(1)</script>' ) );
check( 'clean: capped at 40 characters', 40 === strlen( vance_attribution_clean( str_repeat( 'a', 90 ) ) ) );
check( 'clean: a non-string gives an empty string', '' === vance_attribution_clean( array( 'x' ) ) );
check( 'clean: hyphen, dot and underscore are kept', 'bio-link_2.0' === vance_attribution_clean( 'bio-link_2.0' ) );
$ex = vance_attribution_extract( array( 'utm_source' => 'TikTok', 'utm_medium' => 'bio', 'utm_term' => 'ibs', 'q' => 'x' ) );
check( 'extract: keeps only the four campaign keys', array( 'utm_source' => 'tiktok', 'utm_medium' => 'bio' ) === $ex );
check( 'extract: an empty value is dropped', array() === vance_attribution_extract( array( 'utm_source' => '!!!' ) ) );

/* ---- 2. sign-up record ------------------------------------------------------------ */
section( '2. The source is copied to the member on sign-up' );
$_COOKIE = array( 'vance_utm' => 'utm_source=instagram&utm_medium=bio&utm_campaign=wk1' );
vance_attribution_record_signup( 11 );
check( 'record: source, medium and campaign are stored', 'instagram' === get_user_meta( 11, '_vance_signup_source' ) && 'bio' === get_user_meta( 11, '_vance_signup_medium' ) && 'wk1' === get_user_meta( 11, '_vance_signup_campaign' ) );
$_COOKIE = array();
vance_attribution_record_signup( 12 );
check( 'record: no cookie means no meta is written', empty( $GLOBALS['META'][12] ) );
$_COOKIE = array( 'vance_utm' => 'utm_medium=bio' );
vance_attribution_record_signup( 13 );
check( 'record: no source means nothing is written', empty( $GLOBALS['META'][13] ) );
$_COOKIE = array( 'vance_utm' => 'utm_source=%3Cb%3Eevil%3C%2Fb%3E&condition=ibs' );
vance_attribution_record_signup( 14 );
check( 'record: markup in the cookie is reduced to a token', 'bevilb' === get_user_meta( 14, '_vance_signup_source' ) );
check( 'record: an unknown cookie key (such as a condition) is never stored', ! isset( $GLOBALS['META'][14]['_vance_signup_condition'] ) && 1 === count( $GLOBALS['META'][14] ) );

/* ---- 3. CRM fields -------------------------------------------------------------------- */
section( '3. FluentCRM gets the source tag and value' );
$contact = vance_attribution_crm_contact( array( 'email' => 'a@example.test', 'tags' => array( 'member' ), 'custom_values' => array( 'wp_user_id' => 11 ) ), 11 );
check( 'crm: the utm tag is added next to the existing tags', array( 'member', 'utm-instagram' ) === $contact['tags'] );
check( 'crm: the custom value is added and the old value kept', 'instagram' === $contact['custom_values']['utm_source'] && 11 === $contact['custom_values']['wp_user_id'] );
$same = array( 'email' => 'b@example.test', 'tags' => array( 'member' ) );
check( 'crm: a member with no source gets the contact unchanged', $same === vance_attribution_crm_contact( $same, 12 ) );
check( 'crm: a different source gives a different tag (control)', in_array( 'utm-bevilb', vance_attribution_crm_contact( array( 'tags' => array() ), 14 )['tags'], true ) );

/* ---- 4. tool links on the landing page -------------------------------------------------- */
section( '4. Landing page links keep the tags and use exact slugs' );
$_GET = array( 'utm_source' => 'Instagram', 'utm_medium' => 'bio', 'utm_campaign' => 'wk1', 'evil' => '<x>' );
$tools = vance_marketing_tools();
check( 'tools: exactly three tools', 3 === count( $tools ) );
check( 'tools: the paths are the exact slugs with the final slash', array( '/ask-ai/', '/gastro-meal-planner/', '/gastro-health-survey/' ) === array_column( $tools, 'path' ) );
foreach ( $tools as $t ) {
	$u = vance_marketing_tool_url( $t['path'] );
	check( 'link ' . $t['path'] . ': keeps the three utm tags', false !== strpos( $u, 'utm_source=instagram' ) && false !== strpos( $u, 'utm_medium=bio' ) && false !== strpos( $u, 'utm_campaign=wk1' ) );
	check( 'link ' . $t['path'] . ': passes no other parameter on', false === strpos( $u, 'evil' ) );
	check( 'link ' . $t['path'] . ': the path is followed by the query with the final slash intact', 0 === strpos( $u, 'https://example.test' . $t['path'] . '?' ) );
}
$_GET = array();
check( 'link: with no tags the link is the bare path', 'https://example.test/ask-ai/' === vance_marketing_tool_url( '/ask-ai/' ) );

/* ---- 5. waitlist handler ------------------------------------------------------------------ */
section( '5. The waitlist asks for consent and for no health information' );
$r = waitlist_call( $good );
check( 'waitlist: a good request succeeds', $r && $r->ok );
check( 'waitlist: the consent is recorded with the version id (not the text), a time and confirmed=false', 1 === count( $GLOBALS['OPTIONS']['vance_waitlist_consents'] ) && empty( $GLOBALS['OPTIONS']['vance_waitlist_consents'][0]['text'] ) && false === $GLOBALS['OPTIONS']['vance_waitlist_consents'][0]['confirmed'] && 'draft-2' === $GLOBALS['OPTIONS']['vance_waitlist_consents'][0]['version'] && ! empty( $GLOBALS['OPTIONS']['vance_waitlist_consents'][0]['at'] ) );
check( 'waitlist: the CRM contact is pending and tagged for the waitlist', 1 === count( $GLOBALS['CRM'] ) && 'pending' === $GLOBALS['CRM'][0]['status'] && in_array( 'waitlist-b-vance', $GLOBALS['CRM'][0]['tags'], true ) );
$crm_text = json_encode( $GLOBALS['CRM'][0] );
check( 'waitlist: the contact is NOT added to a newsletter list or tag', false === stripos( $crm_text, 'newsletter' ) && false === stripos( $crm_text, 'Members' ) && false === stripos( $crm_text, 'marketing-opt-in' ) );
check( 'waitlist: the contact holds no health field', array( 'email', 'first_name', 'status', 'tags', 'lists', 'source' ) === array_keys( $GLOBALS['CRM'][0] ) );

/* existing contact: not touched */
$n = count( $GLOBALS['CRM'] );
$GLOBALS['CRM_EXISTING'] = array( 'member@example.test' );
$ex = $good; $ex['email'] = 'member@example.test';
$r = waitlist_call( $ex );
check( 'waitlist: an address that is already a CRM contact is NOT updated, listed or tagged', $r && $r->ok && $n === count( $GLOBALS['CRM'] ) );
check( 'waitlist: the local consent record is still written for that address', 2 === count( $GLOBALS['OPTIONS']['vance_waitlist_consents'] ) );
$r = waitlist_call( $good );
check( 'waitlist: the same address twice keeps one row (no growth)', 2 === count( $GLOBALS['OPTIONS']['vance_waitlist_consents'] ) );
$forged = array( 'utm_source' => 'zzz-random' );
$_COOKIE = array( 'vance_utm' => http_build_query( $forged ) );
$f = $good; $f['email'] = 'forged@example.test';
$n = count( $GLOBALS['CRM'] );
waitlist_call( $f );
check( 'waitlist: a forged source cookie does not create a CRM tag', $n + 1 === count( $GLOBALS['CRM'] ) && array( 'waitlist-b-vance' ) === $GLOBALS['CRM'][ $n ]['tags'] );
$_COOKIE = array( 'vance_utm' => 'utm_source=tiktok' );
$f['email'] = 'known@example.test';
waitlist_call( $f );
check( 'waitlist: a known source (tiktok) becomes a tag (control)', in_array( 'utm-tiktok', $GLOBALS['CRM'][ $n + 1 ]['tags'], true ) );
$_COOKIE = array();
$GLOBALS['OPTIONS']['vance_waitlist_consents'] = array_fill( 0, vance_waitlist_max_records(), array( 'email' => 'x@example.test', 'at' => '', 'version' => 'v', 'source' => '', 'confirmed' => false ) );
$f['email'] = 'overflow@example.test';
$r = waitlist_call( $f );
check( 'waitlist: past the cap a new address is refused with 503', $r && ! $r->ok && 503 === $r->status );
$GLOBALS['OPTIONS']['vance_waitlist_consents'] = array();
waitlist_call( $good ); // put the first address back for the checks below

$before = count( $GLOBALS['OPTIONS']['vance_waitlist_consents'] );
$bad = $good; unset( $bad['consent'] );
$r = waitlist_call( $bad );
check( 'waitlist: no consent is refused', $r && ! $r->ok && 422 === $r->status && $before === count( $GLOBALS['OPTIONS']['vance_waitlist_consents'] ) );
$bad = $good; $bad['consent'] = '0';
$r = waitlist_call( $bad );
check( 'waitlist: consent "0" is refused', $r && ! $r->ok );
$bad = $good; $bad['email'] = 'not-an-email';
$r = waitlist_call( $bad );
check( 'waitlist: a bad address is refused', $r && ! $r->ok && 422 === $r->status );
$bad = $good; $bad['nonce'] = 'bad';
$r = waitlist_call( $bad );
check( 'waitlist: a bad nonce is refused', $r && ! $r->ok && 403 === $r->status );
$n = count( $GLOBALS['CRM'] );
$bad = $good; $bad['website'] = 'http://spam.test';
$r = waitlist_call( $bad );
check( 'waitlist: the honeypot is dropped silently, with no record and no CRM call', $r && $r->ok && $n === count( $GLOBALS['CRM'] ) && $before === count( $GLOBALS['OPTIONS']['vance_waitlist_consents'] ) );
$ext = vance_waitlist_export( 'a@example.test' );
check( 'privacy: the export returns the record', 1 === count( $ext['data'] ) );
vance_waitlist_erase( 'a@example.test' );
check( 'privacy: the eraser removes the record', 0 === count( vance_waitlist_export( 'a@example.test' )['data'] ) );

/* ---- 6. templates and scripts, read as text ---------------------------------------------------- */
section( '6. Templates: no health question, no link from the tools, noindex rules' );
$wl  = file_get_contents( $THEME . '/page-waitlist.php' );
$wl  = substr( $wl, strpos( $wl, 'get_header' ) ); // the rendered part, not the file comment
$wljs = file_get_contents( $THEME . '/assets/js/waitlist.js' );
check( 'waitlist page: no textarea, no select, no radio, no condition or symptom word', ! preg_match( '/<textarea|<select|type="radio"|symptom|condition|diagnos|ibs|crohn|colitis/i', $wl ) );
check( 'waitlist page: the form has exactly email, first name, honeypot and consent', 4 === preg_match_all( '/<input /', $wl ) && false !== strpos( $wl, 'name="email"' ) && false !== strpos( $wl, 'name="consent"' ) );
check( 'waitlist page: the consent box is not ticked by default', ! preg_match( '/name="consent"[^>]*checked/', $wl ) );
check( 'waitlist page: the only checkbox is the product consent (no newsletter box)', 1 === preg_match_all( '/type="checkbox"/', $wl ) );
preg_match_all( "/body\\.set\\('([a-z_]+)'/", $wljs, $m );
check( 'waitlist script: posts only action, nonce, email, first_name, website and consent', array( 'action', 'nonce', 'email', 'first_name', 'website', 'consent' ) === $m[1] );
$linked = false;
foreach ( glob( $THEME . '/*.php' ) as $f ) {
	if ( basename( $f ) === 'page-waitlist.php' ) { continue; }
	if ( false !== strpos( file_get_contents( $f ), '/waitlist/' ) ) { $linked = true; }
}
foreach ( glob( $THEME . '/inc/*.php' ) as $f ) {
	if ( in_array( basename( $f ), array( 'marketing-pages.php', 'waitlist.php' ), true ) ) { continue; }
	if ( false !== strpos( file_get_contents( $f ), '/waitlist/' ) ) { $linked = true; }
}
check( 'waitlist: no other theme file links to /waitlist/', ! $linked );
$tpl = file_get_contents( $THEME . '/page-ibs-tools.php' );
check( 'ibs-tools page: no sign-up form and no redirect', ! preg_match( '/<form|wp_redirect|header\( *.Location/i', $tpl ) );
$ev = file_get_contents( $THEME . '/assets/js/vance-events.js' );
check( 'events script: the tool list matches vance_event_tools()', 1 === preg_match( '/ask_ai: 1, meal_planner: 1, self_assessment: 1/', $ev ) && array( 'ask_ai', 'meal_planner', 'self_assessment' ) === vance_event_tools() );
check( 'events script: the pushed object has only an event name and a tool name', 1 === preg_match( '/push\(\{ event: .vance_tool_. \+ stage, vance_tool: tool \}\)/', $ev ) );

/* ---- 7. pages the code keeps ----------------------------------------------------------------------- */
section( '7. The page registry' );
$pages = vance_marketing_pages();
check( 'registry: the four pages', array( 'community', 'community-rules', 'ibs-tools', 'waitlist' ) === array_keys( $pages ) );
check( 'registry: the waitlist and the rules are made as drafts, the others published', 'draft' === $pages['waitlist']['status'] && 'draft' === $pages['community-rules']['status'] && 'publish' === $pages['ibs-tools']['status'] && 'publish' === $pages['community']['status'] );
vance_marketing_page_exists( 'waitlist' );
$last = end( $GLOBALS['GET_POSTS_ARGS'] );
check( 'page exists check: looks in the bin (trash is in the statuses asked for)', in_array( 'trash', (array) $last['post_status'], true ) && 'any' !== $last['post_status'] );
foreach ( array( 'page-community-rules.php', 'page-ibs-tools.php', 'page-waitlist.php' ) as $f ) {
	check( 'template file exists: ' . $f, is_file( $THEME . '/' . $f ) );
}

/* ---- 8. the templates, rendered logged out ------------------------------------------------------------ */
section( '8. Rendered as a visitor: content, links, robots' );
function get_header() {}
function get_footer() {}
// A template reads one post. A check sets $GLOBALS['VMP_POST'] = array( 'status' => ..., 'content' => ... ) before a render.
function have_posts() { return ! empty( $GLOBALS['VMP_POST'] ) && empty( $GLOBALS['VMP_POST_USED'] ); }
function the_post() { $GLOBALS['VMP_POST_USED'] = true; }
function get_the_content() { return isset( $GLOBALS['VMP_POST']['content'] ) ? $GLOBALS['VMP_POST']['content'] : ''; }
function get_post_status() { return isset( $GLOBALS['VMP_POST']['status'] ) ? $GLOBALS['VMP_POST']['status'] : ''; }
function get_the_title() { return isset( $GLOBALS['VMP_POST']['title'] ) ? $GLOBALS['VMP_POST']['title'] : ''; }
function is_page( $slug = '' ) { return isset( $GLOBALS['IS_PAGE'] ) && $GLOBALS['IS_PAGE'] === $slug; }
function esc_html_e( $s ) { echo htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_url( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function current_user_can() { return ! empty( $GLOBALS['VMP_CAN'] ); }
function render_template( $file ) {
	global $THEME;
	$GLOBALS['VMP_POST_USED'] = false;
	ob_start();
	include $THEME . '/' . $file;
	return ob_get_clean();
}
$_GET = array( 'utm_source' => 'instagram', 'utm_medium' => 'bio' );
$tools_html = render_template( 'page-ibs-tools.php' );
check( 'render ibs-tools: a heading and the three tools by name', false !== strpos( $tools_html, '<h1>' ) && false !== strpos( $tools_html, 'VANCE-Ai' ) && false !== strpos( $tools_html, 'Gastro Meal Planner' ) && false !== strpos( $tools_html, 'Gastro Self-Assessment' ) );
check( 'render ibs-tools: three links, each exact slug, each with the utm tags', 3 === preg_match_all( '#href="https://example.test/(ask-ai|gastro-meal-planner|gastro-health-survey)/\?utm_source=instagram&amp;utm_medium=bio"#', $tools_html ) );
check( 'render ibs-tools: the page names NHS 111 and 999', false !== strpos( $tools_html, 'NHS 111' ) && false !== strpos( $tools_html, '999' ) );
check( 'render ibs-tools: no waitlist link, no sign-up form', false === strpos( $tools_html, 'waitlist' ) && false === strpos( $tools_html, '<form' ) );
check( 'render ibs-tools: no cure, heal or prevent promise, and "treat" only in a denial', ! preg_match( '/\b(cure|heal|prevent|relieve)\b/i', $tools_html ) && 1 === substr_count( strtolower( $tools_html ), 'treat' ) && false !== strpos( $tools_html, 'do not diagnose or treat' ) );
$_GET = array();
$rules_html = render_template( 'page-community-rules.php' );
foreach ( array( '1. Be kind and supportive', '2. Share experiences, not medical advice', '3. Protect your privacy', '4. Keep it relevant and genuine', '5. How we moderate', '6. Report a concern', '7. Know when to seek professional help', '8. Questions, feedback and complaints', 'call 111, or contact your GP or local out-of-hours service', '999', 'is not monitored as an emergency support service', 'does not guarantee anonymity' ) as $needle ) {
	check( 'render rules: contains "' . $needle . '"', false !== strpos( $rules_html, $needle ) );
}
// A clinician has not confirmed which UK nations have a 111 service, so the page makes no claim about any nation.
check( 'render rules: no claim about a single UK nation and 111', false === strpos( $rules_html, 'Northern Ireland' ) && false === strpos( $rules_html, 'England' ) && false === strpos( $rules_html, 'Scotland' ) && false === strpos( $rules_html, 'Wales' ) );
check( 'render rules: the heading falls back to "Community rules" when the page has no title', false !== strpos( $rules_html, '<h1>Community rules</h1>' ) );
$GLOBALS['VMP_POST'] = array( 'status' => 'publish', 'content' => '', 'title' => 'Community guidelines' );
check( 'render rules: the heading is the page title, so wp-admin can rename it', false !== strpos( render_template( 'page-community-rules.php' ), '<h1>Community guidelines</h1>' ) );
unset( $GLOBALS['VMP_POST'] );
// The built-in rules are final wording: no open decision, no draft notice for a visitor.
check( 'render rules: no square-bracket text and no "Decide:" note left in the wording', false === strpos( $rules_html, '[' ) && false === stripos( $rules_html, 'decide:' ) );
check( 'render rules: no draft notice for a visitor', false === stripos( $rules_html, 'DRAFT' ) && false === strpos( $rules_html, 'Editors only' ) );
// The wording promises only what the Community does (see inc/hub-community.php): posts and replies are read first, a report may hide a post, the author sees a reason.
check( 'render rules: posts AND replies are reviewed before publication', false !== strpos( $rules_html, 'all posts and replies are reviewed by a moderator before publication' ) );
check( 'render rules: the author sees the reason a post is not published', false !== strpos( $rules_html, 'you will be able to see the reason' ) );
check( 'render rules: a report may hide a post, with no promise that it always does', false !== strpos( $rules_html, 'may be temporarily hidden while our moderation team reviews it' ) );
check( 'render rules: moderation is not an endorsement', false !== strpos( $rules_html, 'does not mean that VANCE endorses or medically verifies' ) );
check( 'render rules: links to the privacy policy', false !== strpos( $rules_html, 'href="https://example.test/privacy-policy/"' ) );
// "out-of-hours" names a kind of GP service in section 7. It is not a promised timescale.
check( 'render rules: promises no timescale', ! preg_match( '/\b(within|days?|weeks?|quickly|promptly|immediately|at once|as soon as)\b|(?<!of-)\bhours?\b/i', $rules_html ) );
check( 'render rules (control): the timescale check does catch a promise', 1 === preg_match( '/\b(within|days?|weeks?|quickly|promptly|immediately|at once|as soon as)\b|(?<!of-)\bhours?\b/i', 'We reply within 24 hours.' ) && 0 === preg_match( '/\b(within|days?|weeks?|quickly|promptly|immediately|at once|as soon as)\b|(?<!of-)\bhours?\b/i', 'your local out-of-hours service' ) );
check( 'render rules: links to the contact page and back to the Community', false !== strpos( $rules_html, 'href="https://example.test/contact-us/"' ) && false !== strpos( $rules_html, 'href="https://example.test/community/"' ) );
// The editors-only notice: only an editor, only while the page is not published.
$GLOBALS['VMP_CAN'] = true;
$GLOBALS['VMP_POST'] = array( 'status' => 'draft', 'content' => '' );
check( 'render rules: an editor sees the notice while the page is a draft', false !== strpos( render_template( 'page-community-rules.php' ), 'Editors only: this page is not published' ) );
$GLOBALS['VMP_POST'] = array( 'status' => 'publish', 'content' => '' );
check( 'render rules: an editor does not see the notice once the page is published', false === strpos( render_template( 'page-community-rules.php' ), 'Editors only' ) );
$GLOBALS['VMP_CAN']  = false;
$GLOBALS['VMP_POST'] = array( 'status' => 'draft', 'content' => '' );
check( 'render rules: a visitor never sees the notice, even on a draft', false === strpos( render_template( 'page-community-rules.php' ), 'Editors only' ) );
// Control: the same draft with an editor must show it, or the three checks above prove nothing.
$GLOBALS['VMP_CAN'] = true;
check( 'render rules (control): the notice does show for an editor on a draft', false !== strpos( render_template( 'page-community-rules.php' ), 'Editors only' ) );
$GLOBALS['VMP_CAN'] = false;
// Page-body text written in wp-admin replaces the built-in rules.
$GLOBALS['VMP_POST'] = array( 'status' => 'publish', 'content' => 'Reviewed rules text.' );
$own_html = render_template( 'page-community-rules.php' );
check( 'render rules: text in the page body replaces the built-in rules', false !== strpos( $own_html, 'Reviewed rules text.' ) && false === strpos( $own_html, '3. Protect your privacy' ) );
unset( $GLOBALS['VMP_POST'] );
// Robots: the waitlist stays noindex. The rules page is indexable once published.
$GLOBALS['IS_PAGE'] = 'waitlist';
$r = vance_marketing_wp_robots( array( 'index' => true, 'follow' => true ) );
check( 'robots: the waitlist sends noindex', ! empty( $r['noindex'] ) && ! isset( $r['index'] ) );
check( 'robots (aioseo): the waitlist sends noindex', 'noindex' === ( vance_marketing_aioseo_robots( array() )['noindex'] ?? '' ) );
$GLOBALS['IS_PAGE'] = 'community-rules';
$r = vance_marketing_wp_robots( array( 'index' => true, 'follow' => true ) );
check( 'robots: the rules page is left indexable', empty( $r['noindex'] ) && ! empty( $r['index'] ) );
check( 'robots (aioseo): the rules page is left alone', array() === vance_marketing_aioseo_robots( array() ) );
unset( $GLOBALS['IS_PAGE'] );
$wl_html = render_template( 'page-waitlist.php' );
check( 'render waitlist: the consent wording is on the page', false !== strpos( $wl_html, htmlspecialchars( vance_waitlist_consent_text(), ENT_QUOTES ) ) );
check( 'render waitlist: the draft banner is hidden from a visitor', false === strpos( $wl_html, 'Editors only' ) );
check( 'render waitlist: says it is not an order and asks no health question', false !== strpos( $wl_html, 'not an order' ) && false !== strpos( $wl_html, 'will not ask about your health' ) );
if ( getenv( 'MARKETING_RENDER_DIR' ) ) {
	$css = file_get_contents( $THEME . '/assets/css/marketing-pages.css' );
	foreach ( array( 'ibs-tools' => $tools_html, 'community-rules' => $rules_html, 'waitlist' => $wl_html ) as $name => $body ) {
		file_put_contents( getenv( 'MARKETING_RENDER_DIR' ) . '/' . $name . '.html', '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font-family:sans-serif}' . $css . '</style>' . $body );
	}
}

/* ---- 5b. a confirmed row is never replaced by this form ----------------------------------------------- */
section( '5b. The /waitlist/ form never replaces a row the inbox owner confirmed' );
$GLOBALS['OPTIONS']['vance_waitlist_consents'] = array( array( 'email' => 'c@example.test', 'at' => '2026-12-20T09:00:00+00:00', 'version' => 'dc-join-draft-1', 'source' => 'tiktok', 'confirmed' => true ) );
$r = waitlist_call( array( 'nonce' => 'good', 'email' => 'c@example.test', 'first_name' => 'Cy', 'consent' => '1' ) );
check( 'waitlist confirmed row: a form request for that address still gets the success answer', $r && $r->ok );
check( 'waitlist confirmed row: the confirmed row is not replaced (time, version, source and flag stay)', array( array( 'email' => 'c@example.test', 'at' => '2026-12-20T09:00:00+00:00', 'version' => 'dc-join-draft-1', 'source' => 'tiktok', 'confirmed' => true ) ) === $GLOBALS['OPTIONS']['vance_waitlist_consents'] );
$r = waitlist_call( array( 'nonce' => 'good', 'email' => 'n@example.test', 'first_name' => 'Nia', 'consent' => '1' ) );
check( 'waitlist confirmed row: a different address is still added beside the confirmed row', 2 === count( $GLOBALS['OPTIONS']['vance_waitlist_consents'] ) && 'c@example.test' === $GLOBALS['OPTIONS']['vance_waitlist_consents'][0]['email'] && 'n@example.test' === $GLOBALS['OPTIONS']['vance_waitlist_consents'][1]['email'] );
$GLOBALS['OPTIONS']['vance_waitlist_consents'] = array( array( 'email' => 'u@example.test', 'at' => '2026-12-20T09:00:00+00:00', 'version' => 'draft-1', 'source' => '', 'confirmed' => false ) );
waitlist_call( array( 'nonce' => 'good', 'email' => 'u@example.test', 'first_name' => 'Uma', 'consent' => '1' ) );
check( 'waitlist unconfirmed row: a repeat form request still replaces the unconfirmed row (control)', 1 === count( $GLOBALS['OPTIONS']['vance_waitlist_consents'] ) && 'draft-2' === $GLOBALS['OPTIONS']['vance_waitlist_consents'][0]['version'] && false === $GLOBALS['OPTIONS']['vance_waitlist_consents'][0]['confirmed'] );

/* ---- result -------------------------------------------------------------------------------------------- */
if ( $GLOBALS['FAILS'] ) {
	echo count( $GLOBALS['FAILS'] ) . " FAILED of " . ( $GLOBALS['PASS'] + count( $GLOBALS['FAILS'] ) ) . ":\n";
	foreach ( $GLOBALS['FAILS'] as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "\nOK — {$GLOBALS['PASS']} checks passed.\n";
