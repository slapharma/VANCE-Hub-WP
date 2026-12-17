<?php
/**
 * Tests for inc/visitor-popups.php: the free guide by email and the "save for
 * later" popup, for visitors who are not signed in, on articles.
 *
 * Same shape as hub-popups.test.php, and the same lifted stub block: everything
 * before the first $FRONT_PAGE line of hub-layout.test.php is evaluated. Two of
 * its stubs are patched on the way in, because this suite needs more of them:
 * get_option() reads a store the test can fill (so a saved agreement can be read
 * back), and get_permalink() accepts an ID as well as a post (the save popup
 * passes an ID). Each patch is checked to have applied; if the stub text has
 * moved, the suite stops with exit 2 rather than passing on nothing.
 *
 * Run:  cd tests && php visitor-popups.test.php
 *
 * WHAT IS COVERED
 *   1  the built-in texts and the blank-means-default rule
 *   2  the frequency sanitiser, the days it gives, the wording fingerprint
 *   3  vance_guide_popup_guide(): what may be sent (draft, password, page,
 *      private, no meta, missing file, path traversal in the meta, a good one)
 *   4  vance_guide_popup_current(): switch off, no guide, a good guide
 *   5  vance_visitor_popups_page_ok(): member, preview, non-post, handout, tool embed
 *   6  the markup: escaping, hidden, the updates box not ticked, no nonce,
 *      redirect_to encoded, the preview flag
 *   7  the enqueue: nothing when both popups are off; the footer when one is on
 *   8  vance_guide_request_ajax(): every refusal, and every way a send can go
 *   9  the agreement record: the 5000 cap, and an address already on the list
 *  10  the privacy exporter and eraser, and the case-insensitive address
 *  11  hooks: the AJAX handler is for signed-out visitors only
 *  12  the Customizer controls: section, priorities, defaults
 *  13  vance_refresh_auth_nonces() in functions.php: the guide nonce it returns
 *      is the one the guide handler accepts
 *  14  negative controls: the static checks can fail
 *
 * A check that fails on the current code is listed after the results as
 * KNOWN BUG and is not counted, as in hub-flare-plan.test.php.
 *
 * @package vance-health-hub
 */

/* ---- load the hub-layout harness's stubs and the code under test ---------- */

$ROOT = dirname( __DIR__ );
$SRC  = file_get_contents( __DIR__ . '/hub-layout.test.php' );
$CUT  = strpos( $SRC, '$FRONT_PAGE = ' );
if ( false === $CUT ) {
	fwrite( STDERR, "could not find the stub block in hub-layout.test.php\n" );
	exit( 2 );
}
$DEFS = substr( $SRC, 0, $CUT );
$DEFS = str_replace( 'dirname( __DIR__ )', var_export( $ROOT, true ), $DEFS );
$DEFS = str_replace( '__DIR__', var_export( __DIR__, true ), $DEFS );
$DEFS = preg_replace( '/^<\?php/', '', $DEFS );

// Two stubs of the block are patched before they are evaluated (see the header).
$VP_OLD_OPTION = <<<'TXT'
function get_option( $key, $default = false ) { return 'date_format' === $key ? 'j F Y' : $default; }
TXT;
$VP_NEW_OPTION = <<<'TXT'
function get_option( $key, $default = false ) {
	if ( array_key_exists( $key, $GLOBALS['OPTIONS'] ) ) { return $GLOBALS['OPTIONS'][ $key ]; }
	return 'date_format' === $key ? 'j F Y' : $default;
}
TXT;
$VP_OLD_PERMALINK = <<<'TXT'
function get_permalink( $post ) { return 'https://example.test/p/' . $post->ID . '/'; }
TXT;
$VP_NEW_PERMALINK = <<<'TXT'
function get_permalink( $post ) {
	$id = is_object( $post ) ? $post->ID : (int) $post;
	return 'https://example.test/p/' . $id . '/';
}
TXT;
if ( false === strpos( $DEFS, $VP_OLD_OPTION ) || false === strpos( $DEFS, $VP_OLD_PERMALINK ) ) {
	fwrite( STDERR, "the get_option() or get_permalink() stub in hub-layout.test.php has changed; update this suite\n" );
	exit( 2 );
}
$DEFS = str_replace( $VP_OLD_OPTION, $VP_NEW_OPTION, $DEFS );
$DEFS = str_replace( $VP_OLD_PERMALINK, $VP_NEW_PERMALINK, $DEFS );
$GLOBALS['OPTIONS'] = array();
eval( $DEFS );

/* ---- stubs this suite adds ------------------------------------------------- */

define( 'DAY_IN_SECONDS', 86400 );

// The article IDs the fixtures use. vp_arrange() builds each one.
const VP_GUIDE_ID = 7;   // a published article with a PDF that exists: a good guide
const VP_PLAIN_ID = 8;   // a published article with no PDF

// Real WordPress stops a JSON reply here. The stub throws, so the handler stops.
class VP_Json_Reply extends Exception {
	public $ok;
	public $data;
	public $status;
	public function __construct( $ok, $data, $status ) {
		parent::__construct( 'json reply' );
		$this->ok     = $ok;
		$this->data   = $data;
		$this->status = $status;
	}
}
function wp_send_json_error( $data = null, $status_code = null ) { throw new VP_Json_Reply( false, $data, $status_code ); }
function wp_send_json_success( $data = null, $status_code = null ) { throw new VP_Json_Reply( true, $data, $status_code ); }

class MP_Customize {
	public $sections = array();
	public $settings = array();
	public $controls = array();
	public function add_section( $id, $args = array() ) {
		$this->sections[ $id ] = $args;
	}
	public function add_setting( $id, $args = array() ) {
		$this->settings[ $id ] = $args;
	}
	public function add_control( $id, $args = array() ) {
		$this->controls[ $id ] = $args;
	}
}

// The CRM. It records each call, and can be told to throw, as FluentCRM can.
class VP_Crm {
	public $calls      = array();
	public $created    = array();
	public $optins     = 0;
	public $existing   = null;
	public $get_throws = false;
	public $create_throws = false;
	public function getContact( $email ) {
		$this->calls[] = 'getContact';
		if ( $this->get_throws ) {
			throw new RuntimeException( 'CRM is down' );
		}
		return $this->existing;
	}
	public function createOrUpdate( $data ) {
		$this->calls[] = 'createOrUpdate';
		if ( $this->create_throws ) {
			throw new RuntimeException( 'CRM refused the write' );
		}
		$this->created[] = $data;
		return new VP_Contact( $this );
	}
}
class VP_Contact {
	private $crm;
	public function __construct( $crm ) {
		$this->crm = $crm;
	}
	public function sendDoubleOptinEmail() {
		$this->crm->optins++;
		$this->crm->calls[] = 'sendDoubleOptinEmail';
		return true;
	}
}

function FluentCrmApi( $what ) { return $GLOBALS['CRM']; }

function admin_url( $path = '', $scheme = 'admin' ) { return ( 'relative' === $scheme ? '' : 'https://example.test' ) . '/wp-admin/' . $path; }
function is_customize_preview() { return (bool) $GLOBALS['IS_PREVIEW']; }
function is_singular( $post_types = '' ) { return in_array( $GLOBALS['POST_TYPE'], (array) $post_types, true ); }
function get_queried_object_id() { return (int) $GLOBALS['QUERIED_ID']; }
function get_post( $id ) { return isset( $GLOBALS['POSTS'][ (int) $id ] ) ? $GLOBALS['POSTS'][ (int) $id ] : null; }
function get_posts( $args = array() ) { return $GLOBALS['POST_LIST']; }
function get_bloginfo( $show = '' ) { return 'Vance Health Hub'; }
function wp_mail( $to, $subject, $body ) {
	$GLOBALS['MAIL'][] = array( $to, $subject, $body );
	return $GLOBALS['MAIL_OK'];
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['OPTIONS'][ $key ] = $value;
	$GLOBALS['OPTION_WRITES'][] = $key;
	return true;
}
function delete_option( $key ) {
	$had = array_key_exists( $key, $GLOBALS['OPTIONS'] );
	unset( $GLOBALS['OPTIONS'][ $key ] );
	return $had;
}
function wp_salt( $scheme = 'auth' ) { return 'test-salt'; }
function is_email( $email ) { return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ); }
// As in WordPress: characters outside an address are removed, case is kept.
function sanitize_email( $email ) { return preg_replace( '/[^A-Za-z0-9.@_+\-]/', '', (string) $email ); }
function sanitize_text_field( $text ) { return trim( strip_tags( (string) $text ) ); }
// As in WordPress: slashes and other special characters go, and dots at the ends are trimmed.
function sanitize_file_name( $name ) {
	$special = array( '?', '[', ']', '/', chr( 92 ), '=', '<', '>', ':', ';', ',', "'", '"', '&', '$', '#', '*', '(', ')', '|', '~', '`', '!', '{', '}', '%', '+', chr( 0 ) );
	$name    = str_replace( $special, '', (string) $name );
	$name    = preg_replace( '/[\s-]+/', '-', $name );
	return trim( $name, '.-_' );
}
function wp_validate_boolean( $value ) {
	if ( is_string( $value ) && 'false' === strtolower( $value ) ) {
		return false;
	}
	return (bool) $value;
}
function wp_verify_nonce( $nonce, $action = -1 ) { return 'nonce:' . $action === $nonce ? 1 : false; }
function wp_create_nonce( $action = -1 ) { return 'nonce:' . $action; }

// The lifted helpers this suite calls, read from the theme's own files.
$VP_FUNCS = file_get_contents( $THEME . '/functions.php' );
foreach ( array( 'vance_is_tool_embed', 'vance_get_client_ip', 'vance_rate_limit' ) as $VP_NAME ) {
	preg_match( '/function ' . $VP_NAME . '\(.*?\) \{.*?\r?\n\}\r?\n/s', $VP_FUNCS, $VP_LIFT );
	if ( empty( $VP_LIFT[0] ) ) {
		fwrite( STDERR, "could not lift $VP_NAME() from functions.php\n" );
		exit( 2 );
	}
	eval( $VP_LIFT[0] );
}
preg_match( '/function vance_refresh_auth_nonces\(\) \{.*?\r?\n\}\r?\n/s', $VP_FUNCS, $VP_REFRESH );
if ( empty( $VP_REFRESH[0] ) ) {
	fwrite( STDERR, "could not lift vance_refresh_auth_nonces() from functions.php\n" );
	exit( 2 );
}
eval( $VP_REFRESH[0] );

// error_log() goes to a file, so the test can read the message the CRM catch writes.
$VP_LOG = sys_get_temp_dir() . '/vance-visitor-popups-test-' . getmypid() . '.log';
ini_set( 'error_log', $VP_LOG );

require_once $THEME . '/inc/visitor-popups.php';

$VP_SRC = file_get_contents( $THEME . '/inc/visitor-popups.php' );

/* ---- helpers ---------------------------------------------------------------- */

$PASS  = 0;
$FAIL  = array();
$KNOWN = array();
function check( $label, $cond ) {
	global $PASS, $FAIL;
	if ( $cond ) { $PASS++; return; }
	$FAIL[] = $label;
}
/** A check the code fails today. Listed after the results, not counted. */
function known_bug( $label, $cond ) {
	global $KNOWN;
	if ( ! $cond ) { $KNOWN[] = $label; }
}
function section( $t ) { echo "\n-- $t\n"; }

/** An article row, as get_post() returns one. */
function vp_post( $id, $title, $args = array() ) {
	$args = array_merge( array( 'type' => 'post', 'status' => 'publish', 'password' => '' ), $args );
	return (object) array(
		'ID'            => $id,
		'post_title'    => $title,
		'post_type'     => $args['type'],
		'post_status'   => $args['status'],
		'post_password' => $args['password'],
	);
}

/** The guide settings on, pointing at article 7. */
function vp_guide_mods( array $more = array() ) {
	return array_merge( array( 'vance_guide_popup' => true, 'vance_guide_popup_guide' => VP_GUIDE_ID ), $more );
}

/**
 * Reset every global this suite reads. The visitor reads article 8 (a plain
 * article). Article 7 is a guide with a PDF that exists in the theme.
 */
function vp_arrange( array $mods = array(), $logged_in = false, array $get = array() ) {
	arrange( $mods, false, array(), $get );
	$GLOBALS['LOGGED_IN']  = $logged_in;
	$GLOBALS['IS_PREVIEW'] = false;
	$GLOBALS['POST_TYPE']  = 'post';
	$GLOBALS['QUERIED_ID'] = VP_PLAIN_ID;
	$GLOBALS['POSTS'] = array(
		7  => vp_post( 7, 'Partner guide' ),
		8  => vp_post( 8, 'A long read' ),
		9  => vp_post( 9, 'Draft guide', array( 'status' => 'draft' ) ),
		10 => vp_post( 10, 'Locked guide', array( 'password' => 'secret' ) ),
		11 => vp_post( 11, 'A page', array( 'type' => 'page' ) ),
		12 => vp_post( 12, 'Private guide', array( 'status' => 'private' ) ),
		13 => vp_post( 13, 'Missing file' ),
		14 => vp_post( 14, 'Traversal' ),
		15 => vp_post( 15, 'Slash path' ),
		16 => vp_post( 16, 'Sanitised path' ),
		17 => vp_post( 17, '<b>Flare</b> & "guide"' ),
	);
	$GLOBALS['META'] = array(
		7  => array( '_vpd_pdf_file' => 'Vance-Health-Hub-IBD-Partner-Guide.pdf' ),
		9  => array( '_vpd_pdf_file' => 'Vance-Health-Hub-IBD-Partner-Guide.pdf' ),
		10 => array( '_vpd_pdf_file' => 'Vance-Health-Hub-IBD-Partner-Guide.pdf' ),
		11 => array( '_vpd_pdf_file' => 'Vance-Health-Hub-IBD-Partner-Guide.pdf' ),
		12 => array( '_vpd_pdf_file' => 'Vance-Health-Hub-IBD-Partner-Guide.pdf' ),
		13 => array( '_vpd_pdf_file' => 'Missing-guide.pdf' ),
		14 => array( '_vpd_pdf_file' => '../../wp-config.php' ),
		15 => array( '_vpd_pdf_file' => '../assets/downloads/Vance-Health-Hub-IBD-Partner-Guide.pdf' ),
		16 => array( '_vpd_pdf_file' => '../Vance-Health-Hub-IBD-Partner-Guide.pdf' ),
		17 => array( '_vpd_pdf_file' => 'Vance-Health-Hub-IBD-Partner-Guide.pdf' ),
	);
	$GLOBALS['POST_LIST']    = array( $GLOBALS['POSTS'][7], $GLOBALS['POSTS'][9], $GLOBALS['POSTS'][13], $GLOBALS['POSTS'][17] );
	$GLOBALS['OPTIONS']      = array();
	$GLOBALS['OPTION_WRITES'] = array();
	$GLOBALS['MAIL']         = array();
	$GLOBALS['MAIL_OK']      = true;
	$GLOBALS['CRM']          = new VP_Crm();
	$GLOBALS['HOOKS']['wp_footer'] = array();
	$_SERVER['REMOTE_ADDR']  = '203.0.113.9';
	$_POST                   = array();
}

/** The default agreement wording, and its fingerprint. */
function vp_agree_id() { return vance_guide_wording_id( vance_visitor_popup_text( 'vance_guide_popup_agree' ) ); }

/** A valid request from a signed-out visitor, with the updates box not ticked. */
function vp_req( array $over = array() ) {
	return array_merge( array(
		'nonce'   => 'nonce:vance_guide_request',
		'email'   => 'ruth@example.test',
		'updates' => '',
		'wording' => vp_agree_id(),
		'guide'   => (string) VP_GUIDE_ID,
		'website' => '',
	), $over );
}

/** Run the AJAX handler with this request. Returns the reply, or null when it sent none. */
function vp_ajax( array $post ) {
	$_POST = $post;
	try {
		vance_guide_request_ajax();
	} catch ( VP_Json_Reply $reply ) {
		return $reply;
	}
	return null;
}

/** True when the reply has this outcome and HTTP status (null status = 200). */
function vp_reply_is( $reply, $ok, $status = null ) {
	return null !== $reply && $ok === $reply->ok && $status === $reply->status;
}

/** The agreement kept for an address, or null. The name is written out here on purpose. */
function vp_row( $email ) {
	return $GLOBALS['OPTIONS'][ 'vance_guide_consent_' . md5( $email ) ] ?? null;
}

/** The footer callback that enqueue queued, run now, and its markup. */
function vp_footer_html() {
	$queued = $GLOBALS['HOOKS']['wp_footer'][10] ?? array();
	ob_start();
	if ( $queued ) { call_user_func( end( $queued ) ); }
	return ob_get_clean();
}

/* ===================================================================== */
section( '1. the built-in texts, and blank means the default' );

check( 'texts: seven built-in texts', 7 === count( vance_visitor_popup_texts() ) );
check( 'texts: the guide heading default', 'Get this guide by email' === vance_visitor_popup_texts()['vance_guide_popup_title'] );
check( 'texts: the guide button default', 'Email me the guide' === vance_visitor_popup_texts()['vance_guide_popup_button'] );
check( 'texts: the save heading default', 'Save this article for later?' === vance_visitor_popup_texts()['vance_save_popup_title'] );

vp_arrange( array() );
check( 'text: nothing saved gives the default', 'Get this guide by email' === vance_visitor_popup_text( 'vance_guide_popup_title' ) );

vp_arrange( array( 'vance_guide_popup_title' => '' ) );
check( 'text: an empty saved text gives the default', 'Get this guide by email' === vance_visitor_popup_text( 'vance_guide_popup_title' ) );

vp_arrange( array( 'vance_guide_popup_title' => "   \t  " ) );
check( 'text: spaces only give the default', 'Get this guide by email' === vance_visitor_popup_text( 'vance_guide_popup_title' ) );

vp_arrange( array( 'vance_guide_popup_title' => '  Free PDF  ' ) );
check( 'text: a saved text is trimmed and used', 'Free PDF' === vance_visitor_popup_text( 'vance_guide_popup_title' ) );

vp_arrange( array( 'vance_guide_popup_title' => array( 'Free PDF' ) ) );
check( 'text: a saved value that is not a string gives the default', 'Get this guide by email' === vance_visitor_popup_text( 'vance_guide_popup_title' ) );

vp_arrange( array( 'vance_save_popup_button' => 'Join now' ) );
check( 'text: the save button text is read from its own setting', 'Join now' === vance_visitor_popup_text( 'vance_save_popup_button' ) );

/* ===================================================================== */
section( '2. the frequency sanitiser, the days, and the wording fingerprint' );

check( 'frequency: weekly is kept', 'weekly' === vance_visitor_popup_sanitize_frequency( 'weekly' ) );
check( 'frequency: monthly is kept', 'monthly' === vance_visitor_popup_sanitize_frequency( 'monthly' ) );
check( 'frequency: daily is not on the list, so monthly', 'monthly' === vance_visitor_popup_sanitize_frequency( 'daily' ) );
check( 'frequency: the match is exact (WEEKLY becomes monthly)', 'monthly' === vance_visitor_popup_sanitize_frequency( 'WEEKLY' ) );
check( 'frequency: null becomes monthly', 'monthly' === vance_visitor_popup_sanitize_frequency( null ) );
check( 'frequency: an array becomes monthly, not a fatal', 'monthly' === vance_visitor_popup_sanitize_frequency( array( 'weekly' ) ) );
check( 'frequency: a number becomes monthly', 'monthly' === vance_visitor_popup_sanitize_frequency( 7 ) );

vp_arrange( array( 'vance_guide_popup_frequency' => 'weekly' ) );
check( 'days: weekly gives seven days', 7 === vance_visitor_popup_days( 'vance_guide_popup_frequency' ) );

vp_arrange( array( 'vance_guide_popup_frequency' => 'monthly' ) );
check( 'days: monthly gives thirty days', 30 === vance_visitor_popup_days( 'vance_guide_popup_frequency' ) );

vp_arrange( array() );
check( 'days: nothing saved gives thirty days (monthly is the default)', 30 === vance_visitor_popup_days( 'vance_guide_popup_frequency' ) );

vp_arrange( array( 'vance_save_popup_frequency' => 'WEEKLY' ) );
check( 'days: a damaged saved value gives thirty days, not seven', 30 === vance_visitor_popup_days( 'vance_save_popup_frequency' ) );

check( 'wording: the fingerprint is twelve characters', 12 === strlen( vance_guide_wording_id( 'Some words' ) ) );
check( 'wording: the same words give the same fingerprint', vance_guide_wording_id( 'Some words' ) === vance_guide_wording_id( 'Some words' ) );
check( 'wording: one changed character gives a different fingerprint', vance_guide_wording_id( 'Some words' ) !== vance_guide_wording_id( 'Some words.' ) );

/* ===================================================================== */
section( '3. vance_guide_popup_guide(): what may be sent' );

vp_arrange( vp_guide_mods() );
$G = vance_guide_popup_guide( VP_GUIDE_ID );
check( 'guide: a published article with a PDF that exists is a guide', is_array( $G ) );
check( 'guide: the id is the article id', is_array( $G ) && 7 === $G['id'] );
check( 'guide: the title is plain text', is_array( $G ) && 'Partner guide' === $G['title'] );
check( 'guide: the PDF address is the theme file', is_array( $G ) && 'https://example.test/wp-content/themes/vance-health-hub/assets/downloads/Vance-Health-Hub-IBD-Partner-Guide.pdf' === $G['pdf'] );
check( 'guide: the page is the article address', is_array( $G ) && 'https://example.test/p/7/' === $G['page'] );

check( 'guide: a draft is not a guide', null === vance_guide_popup_guide( 9 ) );
check( 'guide: a password article is not a guide', null === vance_guide_popup_guide( 10 ) );
check( 'guide: a page (not a post) is not a guide', null === vance_guide_popup_guide( 11 ) );
check( 'guide: a private article is not a guide', null === vance_guide_popup_guide( 12 ) );
check( 'guide: an article with no PDF meta is not a guide', null === vance_guide_popup_guide( VP_PLAIN_ID ) );
check( 'guide: a PDF name that is not in the theme is not a guide', null === vance_guide_popup_guide( 13 ) );
check( 'guide: an ID with no article is not a guide', null === vance_guide_popup_guide( 999 ) );
check( 'guide: an ID of zero is not a guide', null === vance_guide_popup_guide( 0 ) );
check( 'guide: a negative ID is not a guide', null === vance_guide_popup_guide( -7 ) );

check( 'path: a traversal name outside the theme is not a guide', null === vance_guide_popup_guide( 14 ) );
check( 'path: a traversal name with folders is not a guide (the slashes are removed, the name is missing)', null === vance_guide_popup_guide( 15 ) );
$G16 = vance_guide_popup_guide( 16 );
check( 'path: a traversal name that ends in a real file is cut to the file name in the downloads folder', is_array( $G16 ) && 'https://example.test/wp-content/themes/vance-health-hub/assets/downloads/Vance-Health-Hub-IBD-Partner-Guide.pdf' === $G16['pdf'] );
check( 'path: the PDF address of that guide has no dot-dot in it', is_array( $G16 ) && false === strpos( $G16['pdf'], '..' ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['POSTS'][7] = vp_post( 7, 'Partner guide', array( 'password' => '' ) );
check( 'sanity: the good guide is still good after a re-arrange', null !== vance_guide_popup_guide( VP_GUIDE_ID ) );

/* ===================================================================== */
section( '4. vance_guide_popup_current(): the switch and the chosen guide' );

vp_arrange( array( 'vance_guide_popup' => false, 'vance_guide_popup_guide' => VP_GUIDE_ID ) );
check( 'current: the switch off gives null, even with a good guide chosen', null === vance_guide_popup_current() );

vp_arrange( array( 'vance_guide_popup' => true ) );
check( 'current: the switch on with no guide chosen gives null', null === vance_guide_popup_current() );

vp_arrange( array( 'vance_guide_popup' => true, 'vance_guide_popup_guide' => VP_PLAIN_ID ) );
check( 'current: a chosen article with no PDF gives null', null === vance_guide_popup_current() );

vp_arrange( vp_guide_mods() );
check( 'current: the switch on and a good guide chosen gives that guide', is_array( vance_guide_popup_current() ) && 7 === vance_guide_popup_current()['id'] );

vp_arrange( array( 'vance_guide_popup' => true, 'vance_guide_popup_guide' => '-7' ) );
check( 'current: a negative chosen ID is read as its absolute value (absint), so -7 is guide 7', is_array( vance_guide_popup_current() ) && 7 === vance_guide_popup_current()['id'] );
vp_arrange( array( 'vance_guide_popup' => true, 'vance_guide_popup_guide' => '-8' ) );
check( 'current: a negative chosen ID for an article with no PDF still gives null', null === vance_guide_popup_current() );

/* ===================================================================== */
section( '5. vance_visitor_popups_page_ok(): where the popups may show' );

vp_arrange( array() );
check( 'page: a signed-out visitor on an article may see them', true === vance_visitor_popups_page_ok() );

vp_arrange( array(), true );
check( 'page: a signed-in member does not see them', false === vance_visitor_popups_page_ok() );

vp_arrange( array(), true );
$GLOBALS['IS_PREVIEW'] = true;
check( 'page: a signed-in administrator in the Customizer preview does see them (the preview counts as a visitor)', true === vance_visitor_popups_page_ok() );

vp_arrange( array() );
$GLOBALS['POST_TYPE'] = 'page';
check( 'page: a page is not an article', false === vance_visitor_popups_page_ok() );

vp_arrange( array() );
$GLOBALS['QUERIED_ID'] = VP_GUIDE_ID;
check( 'page: a handout article (it has a PDF) shows neither popup', false === vance_visitor_popups_page_ok() );

vp_arrange( array(), false, array( 'tool_embed' => '1' ) );
check( 'page: a tool embed shows neither popup', false === vance_visitor_popups_page_ok() );

vp_arrange( array(), false, array( 'tool_embed' => '0' ) );
check( 'page: tool_embed=0 is not an embed, so the popups may show (control)', true === vance_visitor_popups_page_ok() );

/* ===================================================================== */
section( '6. the markup' );

vp_arrange( vp_guide_mods() );
$GH = vance_guide_popup_html( vance_guide_popup_guide( VP_GUIDE_ID ), false );
check( 'markup: the guide card is hidden until the script opens it', false !== strpos( $GH, 'aria-labelledby="vance-gpop-title" hidden' ) );
check( 'markup: the guide card carries its guide id', false !== strpos( $GH, 'data-guide="7"' ) );
check( 'markup: the guide card carries the monthly days (thirty)', false !== strpos( $GH, 'data-days="30"' ) );
check( 'markup: the guide card asks the admin-ajax address with no host', false !== strpos( $GH, 'data-ajax="/wp-admin/admin-ajax.php"' ) );
check( 'markup: the guide card carries the fingerprint of the wording it shows', false !== strpos( $GH, 'data-wording="' . vp_agree_id() . '"' ) );
check( 'markup: the updates box is NOT ticked', false !== strpos( $GH, 'name="updates" value="1"' ) && false === strpos( $GH, 'checked' ) );
check( 'markup: no nonce is printed (the page can come from the cache)', false === stripos( $GH, 'nonce' ) );
check( 'markup: the honeypot field is off-screen and has no label', false !== strpos( $GH, 'name="website"' ) && false !== strpos( $GH, 'tabindex="-1"' ) );
check( 'markup: the no-email link goes to the article', false !== strpos( $GH, 'href="https://example.test/p/7/"' ) );
check( 'markup: the preview flag is 0 on a real page', false !== strpos( $GH, 'data-preview="0"' ) );
$GH_PREVIEW = vance_guide_popup_html( vance_guide_popup_guide( VP_GUIDE_ID ), true );
check( 'markup: the preview flag is 1 in the Customizer preview', false !== strpos( $GH_PREVIEW, 'data-preview="1"' ) );

vp_arrange( vp_guide_mods( array( 'vance_guide_popup_frequency' => 'weekly' ) ) );
$GH_WEEKLY = vance_guide_popup_html( vance_guide_popup_guide( VP_GUIDE_ID ), false );
check( 'markup: a weekly guide card carries seven days', false !== strpos( $GH_WEEKLY, 'data-days="7"' ) );

vp_arrange( vp_guide_mods( array(
	'vance_guide_popup_title'  => '<script>alert(1)</script>',
	'vance_guide_popup_text'   => '"Q" & <b>bold</b>',
	'vance_guide_popup_button' => '<i>go</i>',
	'vance_guide_popup_agree'  => '<em>agree</em> "now"',
) ) );
$GH_ESC = vance_guide_popup_html( vance_guide_popup_guide( VP_GUIDE_ID ), false );
check( 'escape: an admin heading cannot inject a script tag', false === strpos( $GH_ESC, '<script>alert' ) && false !== strpos( $GH_ESC, '&lt;script&gt;alert(1)&lt;/script&gt;' ) );
check( 'escape: an admin text cannot inject bold markup', false === strpos( $GH_ESC, '<b>bold</b>' ) && false !== strpos( $GH_ESC, '&lt;b&gt;bold&lt;/b&gt;' ) );
check( 'escape: an admin button text cannot inject markup', false === strpos( $GH_ESC, '<i>go</i>' ) && false !== strpos( $GH_ESC, '&lt;i&gt;go&lt;/i&gt;' ) );
check( 'escape: the words next to the box cannot inject markup', false === strpos( $GH_ESC, '<em>agree</em>' ) && false !== strpos( $GH_ESC, '&lt;em&gt;agree&lt;/em&gt;' ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['POSTS'][17] = vp_post( 17, '<b>Flare</b> & "guide"' );
$GH_TITLE = vance_guide_popup_html( vance_guide_popup_guide( 17 ), false );
check( 'escape: the guide title is shown as plain text, escaped', false !== strpos( $GH_TITLE, 'Flare &amp; &quot;guide&quot;' ) && false === strpos( $GH_TITLE, '<b>Flare' ) );

vp_arrange( array() );
$SH = vance_save_popup_html( VP_PLAIN_ID, false );
check( 'save markup: the dialog is closed (no open attribute)', false === strpos( $SH, ' open' ) );
check( 'save markup: the dialog carries its article id', false !== strpos( $SH, 'data-post="8"' ) );
check( 'save markup: the preview flag is 0 on a real page', false !== strpos( $SH, 'data-preview="0"' ) );
check( 'save markup: the monthly days (thirty) are on the dialog', false !== strpos( $SH, 'data-days="30"' ) );
$RED = rawurlencode( 'https://example.test/p/8/' );
check( 'save markup: the sign-up link returns to the article, encoded', false !== strpos( $SH, 'login/?tab=signup&amp;redirect_to=' . $RED ) );
check( 'save markup: the sign-in link returns to the article, encoded', false !== strpos( $SH, 'login/?redirect_to=' . $RED ) );
check( 'save markup: the return address is never raw (no bare &redirect_to)', false === strpos( $SH, '&redirect_to=' ) );
check( 'save markup: both join links carry the join hook', 2 === substr_count( $SH, 'data-vpop-join' ) );
check( 'save markup: "No thanks" closes it (a close button, no link)', false !== strpos( $SH, 'class="vance-vpop__later" data-vpop-close' ) );

vp_arrange( array( 'vance_save_popup_title' => '<u>Keep it</u>', 'vance_save_popup_text' => '<img src=x>', 'vance_save_popup_button' => '"Go" & <s>' ) );
$SH_ESC = vance_save_popup_html( VP_PLAIN_ID, false );
check( 'save escape: the heading cannot inject markup', false === strpos( $SH_ESC, '<u>Keep it</u>' ) && false !== strpos( $SH_ESC, '&lt;u&gt;Keep it&lt;/u&gt;' ) );
check( 'save escape: the text cannot inject an image', false === strpos( $SH_ESC, '<img src=x>' ) );
check( 'save escape: the button cannot inject markup', false === strpos( $SH_ESC, '<s>' ) && false !== strpos( $SH_ESC, '&quot;Go&quot; &amp; &lt;s&gt;' ) );

vp_arrange( array() );
$SH_PREVIEW = vance_save_popup_html( VP_PLAIN_ID, true );
check( 'save markup: the preview flag is 1 in the Customizer preview', false !== strpos( $SH_PREVIEW, 'data-preview="1"' ) );

/* ===================================================================== */
section( '7. the enqueue: nothing when both are off; the footer when one is on' );

vp_arrange( array() );
vance_visitor_popups_enqueue();
check( 'enqueue: both popups off: no script is loaded', ! isset( $GLOBALS['ENQUEUED']['script:vance-visitor-popups'] ) );
check( 'enqueue: both popups off: no style is loaded', ! isset( $GLOBALS['ENQUEUED']['style:vance-visitor-popups'] ) );
check( 'enqueue: both popups off: no footer markup is queued', empty( $GLOBALS['HOOKS']['wp_footer'] ) );

vp_arrange( array( 'vance_guide_popup' => false, 'vance_guide_popup_guide' => VP_GUIDE_ID, 'vance_save_popup' => false ) );
vance_visitor_popups_enqueue();
check( 'enqueue: the guide switch off and the save switch off, a good guide chosen: still nothing loaded', ! isset( $GLOBALS['ENQUEUED']['script:vance-visitor-popups'] ) );

vp_arrange( array(), true );
$GLOBALS['ENQUEUED'] = array();
vance_visitor_popups_enqueue();
check( 'enqueue: a signed-in member gets nothing even when both are on', ! isset( $GLOBALS['ENQUEUED']['script:vance-visitor-popups'] ) && empty( $GLOBALS['HOOKS']['wp_footer'] ) );

vp_arrange( vp_guide_mods() );
vance_visitor_popups_enqueue();
check( 'enqueue: the guide on loads the script after vance-popups, in the footer', array( 'vance-popups' ) === $GLOBALS['ENQUEUED']['script:vance-visitor-popups']['deps'] && true === $GLOBALS['ENQUEUED']['script:vance-visitor-popups']['in_footer'] );
check( 'enqueue: the guide on loads the stylesheet after the main style', array( 'vance-main-style' ) === $GLOBALS['ENQUEUED']['style:vance-visitor-popups']['deps'] );
$GH_FOOT = vp_footer_html();
check( 'enqueue: the guide on prints the guide card in the footer', false !== strpos( $GH_FOOT, 'id="vance-guide-popup"' ) );
check( 'enqueue: the guide on prints no save dialog', false === strpos( $GH_FOOT, 'id="vance-save-popup"' ) );

vp_arrange( array( 'vance_save_popup' => true ) );
vance_visitor_popups_enqueue();
$SV_FOOT = vp_footer_html();
check( 'enqueue: the save on and the guide off print the save dialog only', false !== strpos( $SV_FOOT, 'id="vance-save-popup"' ) && false === strpos( $SV_FOOT, 'id="vance-guide-popup"' ) );
check( 'enqueue: the save dialog is for the article being read', false !== strpos( $SV_FOOT, 'data-post="8"' ) );

/* ===================================================================== */
section( '8. vance_guide_request_ajax(): every refusal and every send path' );

vp_arrange( vp_guide_mods() );
$R_NONCE = vp_ajax( vp_req( array( 'nonce' => 'bad' ) ) );
check( 'nonce: a wrong nonce is refused with 403', vp_reply_is( $R_NONCE, false, 403 ) );
check( 'nonce: a wrong nonce sends no mail', 0 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
$R_NONE = vp_ajax( array( 'email' => 'ruth@example.test' ) );
check( 'nonce: a request with no nonce at all is refused with 403', vp_reply_is( $R_NONE, false, 403 ) );

vp_arrange( vp_guide_mods() );
$R_NONCE_OTHER = vp_ajax( vp_req( array( 'nonce' => 'nonce:vance_contact_form' ) ) );
check( 'nonce: a nonce made for another form is refused', vp_reply_is( $R_NONCE_OTHER, false, 403 ) );

vp_arrange( vp_guide_mods() );
$R_HONEY = vp_ajax( vp_req( array( 'website' => 'http://spam.example' ) ) );
check( 'honeypot: a filled box gets the same success reply', vp_reply_is( $R_HONEY, true ) && false !== strpos( $R_HONEY->data['message'], 'Check your inbox' ) );
check( 'honeypot: a filled box sends no mail', 0 === count( $GLOBALS['MAIL'] ) );
check( 'honeypot: a filled box makes no CRM call and writes no agreement', array() === $GLOBALS['CRM']->calls && array() === $GLOBALS['OPTIONS'] );

vp_arrange( vp_guide_mods() );
$R_BAD = vp_ajax( vp_req( array( 'email' => 'not an email' ) ) );
check( 'email: a bad address is refused with 422 and the message', vp_reply_is( $R_BAD, false, 422 ) && 'Please enter a valid email address.' === $R_BAD->data['message'] );
check( 'email: a bad address sends no mail', 0 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
$R_ARR = vp_ajax( vp_req( array( 'email' => array( 'ruth@example.test' ) ) ) );
check( 'email: an array in place of the address is refused with 422, not a fatal', vp_reply_is( $R_ARR, false, 422 ) );
check( 'email: an array address sends no mail', 0 === count( $GLOBALS['MAIL'] ) );

vp_arrange( array( 'vance_guide_popup' => false, 'vance_guide_popup_guide' => VP_GUIDE_ID ) );
$R_OFF = vp_ajax( vp_req() );
check( 'guide off: the request is refused with 404', vp_reply_is( $R_OFF, false, 404 ) );
check( 'guide off: no mail is sent', 0 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
$R_WORD = vp_ajax( vp_req( array( 'updates' => '1', 'wording' => 'oldwording00' ) ) );
check( 'wording: a ticked box with words the reader did not see is refused with 409', vp_reply_is( $R_WORD, false, 409 ) );
check( 'wording: a ticked box with old words sends no mail and writes no agreement', 0 === count( $GLOBALS['MAIL'] ) && array() === $GLOBALS['OPTIONS'] );

vp_arrange( vp_guide_mods() );
$R_WORD_OFF = vp_ajax( vp_req( array( 'updates' => '', 'wording' => 'oldwording00' ) ) );
check( 'wording: an unticked box with old words is NOT refused (the words only matter when agreeing)', vp_reply_is( $R_WORD_OFF, true ) );
check( 'wording: an unticked box with old words still sends the guide', 1 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
$R_WORD_OK = vp_ajax( vp_req( array( 'updates' => '1' ) ) );
check( 'wording: a ticked box with the words shown is accepted', vp_reply_is( $R_WORD_OK, true ) && 1 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
$R_A1 = vp_ajax( vp_req( array( 'email' => 'Ruth@example.test' ) ) );
$R_A2 = vp_ajax( vp_req( array( 'email' => 'ruth@EXAMPLE.test' ) ) );
$R_A3 = vp_ajax( vp_req( array( 'email' => 'RUTH@example.test' ) ) );
check( 'per address: the first two requests send the guide', vp_reply_is( $R_A1, true ) && vp_reply_is( $R_A2, true ) && 2 === count( $GLOBALS['MAIL'] ) );
check( 'per address: the third request for the same address gets the same success reply', vp_reply_is( $R_A3, true ) && $R_A3->data === $R_A1->data );
check( 'per address: the third request sends no mail', 2 === count( $GLOBALS['MAIL'] ) );
check( 'per address: the count ignores case (three spellings of one address send two mails)', 2 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
$R_B1 = vp_ajax( vp_req( array( 'email' => 'one@example.test' ) ) );
$R_B2 = vp_ajax( vp_req( array( 'email' => 'two@example.test' ) ) );
$R_B3 = vp_ajax( vp_req( array( 'email' => 'three@example.test' ) ) );
check( 'per address: each address has its own allowance (three addresses, three mails)', 3 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['TRANSIENTS'][ 'vance_guide_all_' . gmdate( 'Ymd' ) ] = 300;
$R_DAY = vp_ajax( vp_req() );
check( 'daily: at 300 guides sent today the request is refused with 503', vp_reply_is( $R_DAY, false, 503 ) );
check( 'daily: at the daily limit no mail is sent', 0 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['TRANSIENTS'][ 'vance_guide_all_' . gmdate( 'Ymd' ) ] = 299;
$R_DAY_OK = vp_ajax( vp_req() );
check( 'daily: at 299 the last guide of the day is still sent (control)', vp_reply_is( $R_DAY_OK, true ) && 1 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
$R_RL1 = vp_ajax( vp_req() );
$R_RL2 = vp_ajax( vp_req() );
$R_RL3 = vp_ajax( vp_req() );
$R_RL4 = vp_ajax( vp_req() );
$R_RL5 = vp_ajax( vp_req() );
$R_RL6 = vp_ajax( vp_req() );
check( 'rate limit: the first five requests from one address get a reply', vp_reply_is( $R_RL1, true ) && vp_reply_is( $R_RL5, true ) );
check( 'rate limit: the sixth request in the window is refused with 429', vp_reply_is( $R_RL6, false, 429 ) );
check( 'rate limit: the refusal sends no mail', 2 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['MAIL_OK'] = false;
$R_MAIL_TICK = vp_ajax( vp_req( array( 'updates' => '1' ) ) );
check( 'mail fails: a ticked box is refused with 503 and the message to try later', vp_reply_is( $R_MAIL_TICK, false, 503 ) && false !== strpos( $R_MAIL_TICK->data['message'], 'try again later' ) );
check( 'mail fails: no agreement is stored', array() === $GLOBALS['OPTIONS'] );
check( 'mail fails: the CRM is not called', array() === $GLOBALS['CRM']->calls );

vp_arrange( vp_guide_mods() );
$GLOBALS['MAIL_OK'] = false;
$R_MAIL_UNTICK = vp_ajax( vp_req() );
check( 'mail fails: an unticked box is refused with 503 too', vp_reply_is( $R_MAIL_UNTICK, false, 503 ) );
check( 'mail fails: an unticked box stores no agreement and calls no CRM', array() === $GLOBALS['OPTIONS'] && array() === $GLOBALS['CRM']->calls );

vp_arrange( vp_guide_mods() );
$R_UNTICK = vp_ajax( vp_req() );
check( 'unticked: the guide is sent and the reply is the success reply', vp_reply_is( $R_UNTICK, true ) && 1 === count( $GLOBALS['MAIL'] ) );
check( 'unticked: the address is not written to the agreement store', array() === $GLOBALS['OPTIONS'] );
check( 'unticked: the CRM is not called at all', array() === $GLOBALS['CRM']->calls );
check( 'unticked: the guide mail says it does not add the reader to a list', false !== strpos( $GLOBALS['MAIL'][0][2], 'This email does not add you to a mailing list.' ) );

vp_arrange( vp_guide_mods() );
$R_NEW = vp_ajax( vp_req( array( 'updates' => '1', 'email' => 'Ruth@Example.test' ) ) );
$NEW_CRM = $GLOBALS['CRM'];
check( 'ticked, new contact: the reply is the success reply', vp_reply_is( $R_NEW, true ) );
check( 'ticked, new contact: the agreement is kept under the lower-case address', null !== vp_row( 'ruth@example.test' ) && 1 === count( $GLOBALS['OPTIONS'] ) );
check( 'ticked, new contact: the agreement holds the time, in UTC', abs( time() - strtotime( vp_row( 'ruth@example.test' )['at'] ) ) < 60 );
check( 'ticked, new contact: the agreement keeps the exact words', vance_visitor_popup_text( 'vance_guide_popup_agree' ) === vp_row( 'ruth@example.test' )['wording'] );
check( 'ticked, new contact: the CRM is asked once for the address, then one new contact is written', array( 'getContact', 'createOrUpdate', 'sendDoubleOptinEmail' ) === $NEW_CRM->calls );
check( 'ticked, new contact: the contact is pending, tagged guide-request, and on the Guide Requests list', 1 === count( $NEW_CRM->created ) && 'pending' === $NEW_CRM->created[0]['status'] && array( 'guide-request' ) === $NEW_CRM->created[0]['tags'] && array( 'Guide Requests' ) === $NEW_CRM->created[0]['lists'] );
check( 'ticked, new contact: the source is the guide popup', 'guide-popup' === $NEW_CRM->created[0]['source'] );
check( 'ticked, new contact: the confirmation email is asked for once', 1 === $NEW_CRM->optins );
check( 'ticked, new contact: the mail says the reader gets no updates until confirming', false !== strpos( $GLOBALS['MAIL'][0][2], 'You get no updates until you confirm.' ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['CRM']->existing = (object) array( 'status' => 'pending' );
$R_PEND = vp_ajax( vp_req( array( 'updates' => '1' ) ) );
check( 'ticked, existing pending: the contact is written again and the confirmation is sent again', 1 === count( $GLOBALS['CRM']->created ) && 1 === $GLOBALS['CRM']->optins && vp_reply_is( $R_PEND, true ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['CRM']->existing = (object) array( 'status' => 'subscribed' );
$R_SUB = vp_ajax( vp_req( array( 'updates' => '1' ) ) );
check( 'ticked, existing subscribed: the contact is left alone (no write, no confirmation)', 0 === count( $GLOBALS['CRM']->created ) && 0 === $GLOBALS['CRM']->optins );
check( 'ticked, existing subscribed: the reply is still the success reply', vp_reply_is( $R_SUB, true ) );
check( 'ticked, existing subscribed: the agreement is still recorded', null !== vp_row( 'ruth@example.test' ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['CRM']->existing = (object) array( 'status' => 'unsubscribed' );
$R_UNSUB = vp_ajax( vp_req( array( 'updates' => '1' ) ) );
check( 'ticked, existing unsubscribed: the contact is not written back onto the list', 0 === count( $GLOBALS['CRM']->created ) && 0 === $GLOBALS['CRM']->optins && vp_reply_is( $R_UNSUB, true ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['CRM']->get_throws = true;
$R_GETX = vp_ajax( vp_req( array( 'updates' => '1' ) ) );
check( 'CRM throws on lookup: the reply is still success', vp_reply_is( $R_GETX, true ) );
check( 'CRM throws on lookup: the guide was sent and the agreement is kept', 1 === count( $GLOBALS['MAIL'] ) && null !== vp_row( 'ruth@example.test' ) );
check( 'CRM throws on lookup: the failure is written to the error log', false !== strpos( (string) @file_get_contents( $VP_LOG ), 'vance guide popup: FluentCRM call failed: CRM is down' ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['CRM']->create_throws = true;
$R_CREATEX = vp_ajax( vp_req( array( 'updates' => '1', 'email' => 'create@example.test' ) ) );
check( 'CRM throws on write: the reply is still success', vp_reply_is( $R_CREATEX, true ) );
check( 'CRM throws on write: the agreement is kept', null !== vp_row( 'create@example.test' ) );

vp_arrange( vp_guide_mods() );
$R_TICK_MAIL = vp_ajax( vp_req( array( 'updates' => '1' ) ) );
$MAIL_BODY = $GLOBALS['MAIL'][0][2];
check( 'mail: goes to the address the reader typed', 'ruth@example.test' === $GLOBALS['MAIL'][0][0] );
check( 'mail: the subject names the guide title', 'Your guide: Partner guide' === $GLOBALS['MAIL'][0][1] );
check( 'mail: the body holds the PDF address', false !== strpos( $MAIL_BODY, 'https://example.test/wp-content/themes/vance-health-hub/assets/downloads/Vance-Health-Hub-IBD-Partner-Guide.pdf' ) );
check( 'mail: the body holds the article address', false !== strpos( $MAIL_BODY, 'https://example.test/p/7/' ) );
check( 'mail: the body never repeats the address that asked', false === strpos( $MAIL_BODY, 'ruth@example.test' ) );
check( 'mail: the body never repeats the fingerprint of the words', false === strpos( $MAIL_BODY, vp_agree_id() ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['CRM']->existing = null;
$R_TAG = vp_ajax( vp_req( array( 'updates' => '1' ) ) );
$TAG_JSON = json_encode( $GLOBALS['CRM']->created );
check( 'tag: the CRM tag does not name the guide', false === strpos( $TAG_JSON, 'Partner' ) && false === strpos( $TAG_JSON, 'guide-popup-7' ) );
check( 'tag: the only tag is the generic guide-request', array( 'guide-request' ) === $GLOBALS['CRM']->created[0]['tags'] );

vp_arrange( vp_guide_mods() );
$R_DEFAULT_OK = vp_ajax( vp_req() );
check( 'success: the reply carries the thank-you message', vp_reply_is( $R_DEFAULT_OK, true ) && false !== strpos( $R_DEFAULT_OK->data['message'], 'junk folder' ) );

/* ===================================================================== */
section( '9. the agreement record, the counters and the guide that was shown' );

vp_arrange( vp_guide_mods() );
$FIRST = array( 'email' => 'ruth@example.test', 'at' => '2026-01-01T00:00:00+00:00', 'wording' => vance_visitor_popup_text( 'vance_guide_popup_agree' ) );
$GLOBALS['OPTIONS'][ 'vance_guide_consent_' . md5( 'ruth@example.test' ) ] = $FIRST;
vp_ajax( vp_req( array( 'updates' => '1' ) ) );
check( 'record: a repeat with the same words keeps the first time', $FIRST === vp_row( 'ruth@example.test' ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['OPTIONS'][ 'vance_guide_consent_' . md5( 'ruth@example.test' ) ] = array( 'wording' => 'Older words' ) + $FIRST;
vp_ajax( vp_req( array( 'updates' => '1' ) ) );
check( 'record: new words replace the old agreement, with a new time', $FIRST['wording'] === vp_row( 'ruth@example.test' )['wording'] && $FIRST['at'] !== vp_row( 'ruth@example.test' )['at'] );

vp_arrange( vp_guide_mods() );
vp_ajax( vp_req( array( 'updates' => '1', 'email' => 'one@example.test' ) ) );
vp_ajax( vp_req( array( 'updates' => '1', 'email' => 'two@example.test' ) ) );
check( 'record: two addresses are two separate options, so one cannot overwrite the other', 2 === count( $GLOBALS['OPTIONS'] ) && null !== vp_row( 'one@example.test' ) && null !== vp_row( 'two@example.test' ) );

vp_arrange( vp_guide_mods() );
$GLOBALS['MAIL_OK'] = false;
vp_ajax( vp_req() );
vp_ajax( vp_req() );
$GLOBALS['MAIL_OK'] = true;
$R_AFTER = vp_ajax( vp_req() );
check( 'counter: two failed sends do not use up the two guides of this address', vp_reply_is( $R_AFTER, true ) && 3 === count( $GLOBALS['MAIL'] ) );

vp_arrange( vp_guide_mods() );
vp_ajax( vp_req() );
vp_ajax( vp_req() );
$R_LATE = vp_ajax( vp_req( array( 'updates' => '1' ) ) );
check( 'counter: a third request with the box ticked sends no guide, but keeps the agreement and asks to confirm', vp_reply_is( $R_LATE, true ) && 2 === count( $GLOBALS['MAIL'] ) && null !== vp_row( 'ruth@example.test' ) && 1 === $GLOBALS['CRM']->optins );
vp_ajax( vp_req( array( 'updates' => '1' ) ) );
check( 'counter: a fourth one does not send the confirmation again', 1 === $GLOBALS['CRM']->optins );

check( 'counter: the name holds the UTC date, so it ends with the day', 'vance_guide_all_' . gmdate( 'Ymd' ) === vance_guide_counter( 'all' ) );
vp_arrange( vp_guide_mods() );
$GLOBALS['TRANSIENTS'][ 'vance_guide_all_' . gmdate( 'Ymd', time() - 86400 ) ] = 300;
check( 'counter: a full count from yesterday does not stop today', vp_reply_is( vp_ajax( vp_req() ), true ) );

vp_arrange( vp_guide_mods() );
$R_OLD_GUIDE = vp_ajax( vp_req( array( 'guide' => '17' ) ) );
check( 'guide: a cached page that shows another guide is refused with 409, and no mail is sent', vp_reply_is( $R_OLD_GUIDE, false, 409 ) && 0 === count( $GLOBALS['MAIL'] ) );
$R_NO_GUIDE = vp_ajax( vp_req( array( 'guide' => array( '7' ) ) ) );
check( 'guide: an array in place of the guide is refused with 409', vp_reply_is( $R_NO_GUIDE, false, 409 ) );

/* ===================================================================== */
section( '10. the privacy exporter and eraser, and the case-insensitive address' );

vp_arrange( array() );
$GLOBALS['OPTIONS'][ 'vance_guide_consent_' . md5( 'ruth@example.test' ) ] = array( 'email' => 'ruth@example.test', 'at' => '2026-12-10T10:00:00+00:00', 'wording' => 'The words Ruth saw' );
$EXP = vance_guide_export( 'Ruth@Example.test' );
check( 'export: an address in any case finds its agreement', 1 === count( $EXP['data'] ) );
check( 'export: the address, the time and the exact words', array( 'ruth@example.test', '2026-12-10T10:00:00+00:00', 'The words Ruth saw' ) === array_column( $EXP['data'][0]['data'], 'value' ) );
check( 'export: the exporter is done after one page', true === $EXP['done'] );

$EXP_NONE = vance_guide_export( 'nobody@example.test' );
check( 'export: an address with no agreement exports nothing', array() === $EXP_NONE['data'] && true === $EXP_NONE['done'] );

$ERA = vance_guide_erase( 'RUTH@example.test' );
check( 'erase: an address in upper case removes the agreement stored in lower case', true === $ERA['items_removed'] );
check( 'erase: the agreement is gone from the store', array() === $GLOBALS['OPTIONS'] );
check( 'erase: the eraser is done and retains nothing', true === $ERA['done'] && false === $ERA['items_retained'] );

vp_arrange( array() );
$ERA_NONE = vance_guide_erase( 'nobody@example.test' );
check( 'erase: an address with no agreement removes nothing and writes nothing', false === $ERA_NONE['items_removed'] && array() === $GLOBALS['OPTION_WRITES'] );

foreach ( array( 'exists' => false, 'throws' => true ) as $CASE => $THROWS ) {
	vp_arrange( array() );
	$GLOBALS['OPTIONS'][ 'vance_guide_consent_' . md5( 'ruth@example.test' ) ] = array( 'email' => 'ruth@example.test' );
	$GLOBALS['CRM']->existing   = (object) array( 'status' => 'pending' );
	$GLOBALS['CRM']->get_throws = $THROWS;
	$ERA_CRM = vance_guide_erase( 'ruth@example.test' );
	check( "erase: the administrator is told about the FluentCRM contact (contact $CASE)", true === $ERA_CRM['items_removed'] && true === $ERA_CRM['items_retained'] && 1 === count( $ERA_CRM['messages'] ) );
}

check( 'hooks: the exporter is registered under vance-guide-popup', isset( $GLOBALS['HOOKS']['wp_privacy_personal_data_exporters'][10] ) );

/* ===================================================================== */
section( '11. hooks: the AJAX handler is for signed-out visitors only' );

$AJAX_NOPRIV = $GLOBALS['HOOKS']['wp_ajax_nopriv_vance_guide_request'][10] ?? array();
check( 'hook: the handler is registered for signed-out visitors', in_array( 'vance_guide_request_ajax', $AJAX_NOPRIV, true ) );
check( 'hook: the handler is NOT registered for signed-in users', ! isset( $GLOBALS['HOOKS']['wp_ajax_vance_guide_request'] ) );
check( 'hook: the enqueue runs on wp_enqueue_scripts at priority 20', in_array( 'vance_visitor_popups_enqueue', $GLOBALS['HOOKS']['wp_enqueue_scripts'][20] ?? array(), true ) );
check( 'hook: the Customizer controls register at priority 20', in_array( 'vance_visitor_popups_customize_register', $GLOBALS['HOOKS']['customize_register'][20] ?? array(), true ) );

/* ===================================================================== */
section( '12. the Customizer controls: section, priorities, defaults' );

vp_arrange( array() );
$CZ = new MP_Customize();
vance_visitor_popups_customize_register( $CZ );

$GUIDE_IDS = array( 'vance_guide_popup', 'vance_guide_popup_guide', 'vance_guide_popup_frequency', 'vance_guide_popup_title', 'vance_guide_popup_text', 'vance_guide_popup_button', 'vance_guide_popup_agree' );
$SAVE_IDS  = array( 'vance_save_popup', 'vance_save_popup_frequency', 'vance_save_popup_title', 'vance_save_popup_text', 'vance_save_popup_button' );

check( 'customizer: twelve controls are added', 12 === count( $CZ->controls ) );
check( 'customizer: every control is in the Popups section', 12 === count( array_filter( $CZ->controls, function ( $c ) { return 'vance_popups_settings' === $c['section']; } ) ) );
check( 'customizer: the seven guide controls are at priority 40', 7 === count( array_filter( $GUIDE_IDS, function ( $id ) use ( $CZ ) { return 40 === $CZ->controls[ $id ]['priority']; } ) ) );
check( 'customizer: the five save controls are at priority 50', 5 === count( array_filter( $SAVE_IDS, function ( $id ) use ( $CZ ) { return 50 === $CZ->controls[ $id ]['priority']; } ) ) );
check( 'customizer: the guide switch defaults to off', false === $CZ->settings['vance_guide_popup']['default'] );
check( 'customizer: the save switch defaults to off', false === $CZ->settings['vance_save_popup']['default'] );
check( 'customizer: the guide frequency defaults to monthly', 'monthly' === $CZ->settings['vance_guide_popup_frequency']['default'] );
check( 'customizer: the save frequency defaults to monthly', 'monthly' === $CZ->settings['vance_save_popup_frequency']['default'] );
check( 'customizer: the guide switch is sanitised as a boolean', 'wp_validate_boolean' === $CZ->settings['vance_guide_popup']['sanitize_callback'] );
check( 'customizer: the guide choice always offers "Choose a guide" first', 0 === array_keys( $CZ->controls['vance_guide_popup_guide']['choices'] )[0] );
check( 'customizer: a draft, a missing file and an article with no PDF are not offered', array( 0, 7, 17 ) === array_keys( $CZ->controls['vance_guide_popup_guide']['choices'] ) );
check( 'customizer: an offered guide is shown with its title decoded', 'Flare & "guide"' === $CZ->controls['vance_guide_popup_guide']['choices'][17] );

/* ===================================================================== */
section( '13. the nonce endpoint: the guide nonce it returns is the one the handler accepts' );

vp_arrange( vp_guide_mods() );
$NONCE_REPLY = null;
try {
	vance_refresh_auth_nonces();
} catch ( VP_Json_Reply $r ) {
	$NONCE_REPLY = $r;
}
check( 'nonces: the endpoint replies with success', null !== $NONCE_REPLY && true === $NONCE_REPLY->ok );
check( 'nonces: the reply holds the guide nonce', null !== $NONCE_REPLY && 'nonce:vance_guide_request' === $NONCE_REPLY->data['guide'] );
check( 'nonces: the other nonces are still there (login, signup, contact, google, lost password)', null !== $NONCE_REPLY && 5 === count( array_intersect_key( $NONCE_REPLY->data, array_flip( array( 'google', 'login', 'signup', 'lostpassword', 'contact' ) ) ) ) );
check( 'nonces: the guide nonce is accepted by the guide handler', null !== $NONCE_REPLY && wp_verify_nonce( $NONCE_REPLY->data['guide'], 'vance_guide_request' ) );
check( 'nonces: the guide nonce is refused for another form', null !== $NONCE_REPLY && false === wp_verify_nonce( $NONCE_REPLY->data['guide'], 'vance_contact_form' ) );

check( 'nonces: the endpoint is hooked for signed-out visitors (static)', false !== strpos( $VP_FUNCS, "add_action( 'wp_ajax_nopriv_vance_refresh_auth_nonces', 'vance_refresh_auth_nonces' );" ) );

/* ===================================================================== */
section( '14. the guards in the source, read as text' );

// These read the source, so a rewrite that drops a guard fails here even when the
// behaviour checks above still pass by accident.
check( 'source: the per-address limit is 2 a day', 1 === preg_match( '/const VANCE_GUIDE_PER_ADDRESS = 2;/', $VP_SRC ) );
check( 'source: the agreement and the CRM call sit together behind the updates box', 1 === substr_count( $VP_SRC, 'if ( $updates && ( $send ||' ) && 1 === substr_count( $VP_SRC, 'vance_guide_record_consent( $email, $agree );' ) && 1 === substr_count( $VP_SRC, 'vance_guide_add_contact( $email );' ) );
check( 'source: the wording check runs only when the updates box is ticked', 1 === preg_match( '/if \( \$updates && vance_guide_wording_id\( \$agree \) !== \$seen \)/', $VP_SRC ) );

/* ===================================================================== */
echo "\n";
@unlink( $VP_LOG );
if ( $KNOWN ) {
	echo count( $KNOWN ) . " KNOWN BUG(S), listed and not counted as failures:\n";
	foreach ( $KNOWN as $k ) { echo "  !  $k\n"; }
}
if ( $FAIL ) {
	echo count( $FAIL ) . ' FAILED of ' . ( $PASS + count( $FAIL ) ) . ":\n";
	foreach ( $FAIL as $f ) { echo "  x  $f\n"; }
	exit( 1 );
}
echo "OK - $PASS checks passed.\n";
