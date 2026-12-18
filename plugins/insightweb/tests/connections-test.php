<?php
/**
 * Tests (no WordPress) for Connections, Keys, the Schedule table and the owner's own integrations:
 *
 * 1. The state machine: Needs Site Kit (install / activate), Not connected, Finish sign-in, Connected, Error, Needs a key.
 * 2. The connection registry: the built-in services, a service added by the filter appears, bad entries are dropped.
 * 3. The on/off flag: Disconnect blocks reading and keeps stored data; defaults keep a working site working.
 * 4. Handlers reject a bad nonce and a missing capability, an unknown id and an unknown action.
 * 5. The key registry: filter entry, masking (no value in any payload), the Test button with stubbed HTTP OK and failure.
 * 6. The Schedule table is built from job definitions and the real (here: faked) cron events.
 * 7. The owner's integrations: add, edit (empty value keeps the saved one), remove, invalid input rejected, appear in
 *    the registries, read through the documented filter only while connected.
 *
 * Usage: php plugins/insightweb/tests/connections-test.php
 *
 * @package insightweb
 */

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- stands in for WordPress's own.
}

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
const DAY_IN_SECONDS  = 86400;
const HOUR_IN_SECONDS = 3600;

$GLOBALS['O']    = array();
$GLOBALS['F']    = array();
$GLOBALS['HTTP'] = array( 'code' => 200, 'body' => '{"d":[]}', 'seen' => array() );
class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function add_action() {}
function add_filter( $t, $cb, $p = 10, $n = 1 ) { $GLOBALS['F'][ $t ][] = $cb; }
function apply_filters( $t, $v, ...$a ) { foreach ( $GLOBALS['F'][ $t ] ?? array() as $cb ) { $v = $cb( $v, ...$a ); } return $v; }
function did_action( $t ) { return 1; }
function do_action( $t, ...$a ) {} // WordPress's action runner: no listeners in these tests.
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['O'] ) ? $GLOBALS['O'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['O'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['O'][ $k ] ); return true; }
function home_url( $p = '' ) { return 'https://site.example' . $p; }
function plugins_url( $p = '', $f = '' ) { return 'https://site.example/wp-content/plugins/insightweb/' . $p; }
function content_url() { return 'https://site.example/wp-content'; }
function add_query_arg( $a, $b, $c = null ) { if ( null === $c ) { $u = $b; $pairs = (array) $a; } else { $u = $c; $pairs = array( $a => $b ); } $q = array(); foreach ( $pairs as $k => $x ) { $q[] = $k . '=' . urlencode( (string) $x ); } /* values encoded, as WordPress's build_query does */ return $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . implode( '&', $q ); } // As WordPress's build_query: no encoding; the caller encodes.
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_safe_remote_get( $url, $args = array() ) { return wp_remote_get( $url, $args ); }
function wp_remote_get( $url, $args = array() ) { $GLOBALS['HTTP']['seen'][] = array( $url, $args ); return $GLOBALS['HTTP']['error'] ?? array( 'code' => $GLOBALS['HTTP']['code'], 'body' => $GLOBALS['HTTP']['body'] ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function current_user_can( $c ) { return true; }
function admin_url( $p = '' ) { return 'https://site.example/wp-admin/' . $p; }
function wp_nonce_url( $u, $a ) { return $u . '&_wpnonce=x'; }
function wp_date( $f, $t ) { return gmdate( $f, $t ); }
function insightweb_si_runs() { return $GLOBALS['RUNS'] ?? array(); }
function insightweb_si_cap() { return 'manage_options'; }

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

const INSIGHTWEB_REST = 'insightweb/v1';
require_once INSIGHTWEB_DIR . 'admin/sections/settings/keys.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/rest-reader.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/custom-integrations.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/connection-actions.php';
require_once INSIGHTWEB_DIR . 'admin/sections/settings/connections.php';
require_once INSIGHTWEB_DIR . 'admin/sections/settings/schedule.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/bing.php'; // The key test uses its refusal words, as the bootstrap loads it.
require_once INSIGHTWEB_DIR . 'includes/integrations/alerts.php'; // The feed key test uses the feed address rule, as the bootstrap loads it.

/* 1. State machine */
$sk = array( 'provider_label' => 'Site Kit', 'plugin' => 'active' );
$r  = insightweb_conn_resolve( array( 'plugin' => 'missing', 'provider_label' => 'Site Kit' ) );
t( 'Needs Site Kit' === $r['label'] && 'install' === $r['button']['kind'] && 'Install Site Kit' === $r['button']['label'], 'missing: Needs Site Kit with one Install button' );
$r = insightweb_conn_resolve( array( 'plugin' => 'missing', 'provider_label' => 'Site Kit', 'can_install' => false ) );
t( null === $r['button'] && '' !== $r['note'], 'missing, user may not install: no button, a plain note' );
$r = insightweb_conn_resolve( array( 'plugin' => 'inactive', 'provider_label' => 'Site Kit' ) );
t( 'Needs Site Kit' === $r['label'] && 'activate' === $r['button']['kind'] && 'Activate Site Kit' === $r['button']['label'], 'inactive: Activate button' );
$r = insightweb_conn_resolve( $sk + array( 'enabled' => false ) );
t( 'not_connected' === $r['state'] && 'connect' === $r['button']['kind'], 'active, off: Not connected with Connect' );
$r = insightweb_conn_resolve( $sk + array( 'enabled' => false, 'last' => 5 ) );
t( false !== stripos( $r['note'], 'paused' ), 'disconnected with stored data says the data is kept' );
$r = insightweb_conn_resolve( $sk + array( 'enabled' => true, 'authed' => false ) );
t( 'signin' === $r['state'] && 'Finish sign-in in Site Kit' === $r['button']['label'], 'enabled but not signed in: Finish sign-in button' );
$r = insightweb_conn_resolve( $sk + array( 'enabled' => true, 'authed' => true ) );
t( 'connected' === $r['state'] && 'disconnect' === $r['button']['kind'], 'enabled and signed in: Connected with Disconnect' );
$r = insightweb_conn_resolve( $sk + array( 'enabled' => true, 'authed' => null ) );
t( 'connected' === $r['state'], 'sign-in state unknown: not blocked, Connected' );
$r = insightweb_conn_resolve( $sk + array( 'enabled' => true, 'authed' => true, 'error' => 'Quota used up' ) );
t( 'error' === $r['state'] && 'Quota used up' === $r['note'] && 'disconnect' === $r['button']['kind'], 'error carries its message' );
$r = insightweb_conn_resolve( array( 'plugin' => 'none', 'needs_key' => true, 'key_set' => false, 'provider_label' => 'Own key' ) );
t( 'needs_key' === $r['state'] && 'keys' === $r['button']['kind'], 'key service without a key: Add key' );
$r = insightweb_conn_resolve( array( 'plugin' => 'none', 'needs_key' => true, 'key_set' => true, 'enabled' => true ) );
t( 'connected' === $r['state'], 'key service with a key, on: Connected' );

/* 2. Registry */
$all = insightweb_connections( true );
foreach ( array( 'gsc', 'ga4', 'psi', 'rankmath', 'clarity', 'bing', 'alerts', 'adsense', 'ahrefs', 'semrush' ) as $id ) {
	t( isset( $all[ $id ] ), "built-in connection $id is registered" );
}
t( 'sitekit' === $all['gsc']['provider'] && 'search-console' === $all['gsc']['module'], 'Search Console goes through Site Kit' );
t( 'rankmath' === $all['rankmath']['provider'], 'Rank Math has its own provider' );
add_filter(
	'insightweb_connections',
	function ( $l ) {
		$l[] = array( 'id' => 'newsvc', 'label' => 'New service', 'provider' => 'key', 'keys' => array( 'INSIGHTWEB_NEWSVC_KEY' ) );
		$l[] = array( 'id' => 'nolabel' );
		$l[] = array( 'id' => 'gsc', 'label' => 'Duplicate' );
		return $l;
	}
);
$all = insightweb_connections( true );
t( isset( $all['newsvc'] ) && 'New service' === $all['newsvc']['label'], 'a service added by the filter appears (one entry)' );
t( ! isset( $all['nolabel'] ), 'an entry without a label is dropped' );
t( 'Search Console' === $all['gsc']['label'], 'a duplicate id does not replace the first' );
t( 'key' === $all['newsvc']['icon'], 'defaults filled (generic icon)' );
foreach ( glob( INSIGHTWEB_DIR . 'assets/admin/icons/*.svg' ) as $f ) {
	$svg = file_get_contents( $f );
	t( false === strpos( $svg, 'href=' ) && false === strpos( $svg, '<image' ) && false === strpos( $svg, '<script' ), 'icon ' . basename( $f ) . ' is plain inline vector, loads nothing' );
}
foreach ( $all as $e ) {
	t( file_exists( INSIGHTWEB_DIR . 'assets/admin/icons/' . $e['icon'] . '.svg' ), 'icon file exists for ' . $e['id'] );
}

/* 3. Flags */
t( false === insightweb_conn_enabled( 'gsc' ), 'Site Kit service that never supplied data is off until Connect' );
$GLOBALS['RUNS'] = array( 'gsc' => array( 'ok' => 100 ) );
t( true === insightweb_conn_enabled( 'gsc' ), 'default on when Site Kit already supplied data (no migration write needed)' );
t( ! isset( $GLOBALS['O']['insightweb_conn_gsc'] ), 'the default writes nothing' );
insightweb_conn_set( 'gsc', false );
t( true === insightweb_conn_blocked( 'gsc' ), 'Disconnect blocks reading' );
$GLOBALS['O']['insightweb_obs_rows'] = array( 'kept' );
insightweb_conn_set( 'gsc', true );
t( false === insightweb_conn_blocked( 'gsc' ) && array( 'kept' ) === $GLOBALS['O']['insightweb_obs_rows'], 'Connect reads again; stored data untouched' );
t( true === insightweb_conn_enabled( 'unknown-id' ), 'an id the registry does not know is not blocked' );
t( false === insightweb_conn_enabled( 'clarity' ), 'key service with no key is not on' );
$GLOBALS['O']['insightweb_keys'] = array( 'INSIGHTWEB_CLARITY_TOKEN' => 'abc' );
t( true === insightweb_conn_enabled( 'clarity' ), 'key service whose key is set was already running: on by default (migration keeps it)' );
insightweb_conn_set( 'clarity', false );
t( true === insightweb_conn_blocked( 'clarity' ), 'Disconnect turns a key service off even with its key set' );

/* 4. Handlers */
$known = array_keys( $all );
$e = insightweb_conn_request_ok( 'gsc', 'connect', false, true, $known );
t( is_wp_error( $e ) && 403 === $e->data['status'], 'bad nonce rejected' );
$e = insightweb_conn_request_ok( 'gsc', 'connect', true, false, $known );
t( is_wp_error( $e ) && 'insightweb_forbidden' === $e->code, 'missing capability rejected' );
$e = insightweb_conn_request_ok( 'gsc', 'wipe', true, true, $known );
t( is_wp_error( $e ) && 400 === $e->data['status'], 'unknown action rejected' );
$e = insightweb_conn_request_ok( 'nope', 'connect', true, true, $known );
t( is_wp_error( $e ) && 404 === $e->data['status'], 'unknown id rejected' );
t( true === insightweb_conn_request_ok( 'gsc', 'disconnect', true, true, $known ), 'a good request passes' );
t( is_wp_error( insightweb_custom_request_ok( false, true ) ), 'custom integration: bad nonce rejected' );
t( is_wp_error( insightweb_custom_request_ok( true, false ) ), 'custom integration: missing capability rejected' );
t( is_wp_error( insightweb_key_test_request_ok( 'INSIGHTWEB_PSI_KEY', false, true, array( 'INSIGHTWEB_PSI_KEY' ) ) ), 'key test: bad nonce rejected' );
t( is_wp_error( insightweb_key_test_request_ok( 'INSIGHTWEB_PSI_KEY', true, false, array( 'INSIGHTWEB_PSI_KEY' ) ) ), 'key test: missing capability rejected' );
$e = insightweb_key_test_request_ok( 'OTHER', true, true, array( 'INSIGHTWEB_PSI_KEY' ) );
t( is_wp_error( $e ) && 404 === $e->data['status'], 'key test: unknown key rejected' );

/* 5. Keys */
$keys = insightweb_key_registry();
foreach ( array( 'INSIGHTWEB_CLARITY_TOKEN', 'INSIGHTWEB_BING_WEBMASTER_KEY', 'INSIGHTWEB_PSI_KEY', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_2', 'INSIGHTWEB_AHREFS_KEY', 'INSIGHTWEB_SEMRUSH_KEY' ) as $id ) {
	t( isset( $keys[ $id ] ) && is_callable( $keys[ $id ]['test'] ), "key $id is registered with a Test" );
}
t( array_keys( insightweb_key_fields() ) === array_keys( $keys ), 'the Keys screen list is drawn from the registry' );
add_filter(
	'insightweb_keys',
	function ( $l ) {
		$l[] = array( 'id' => 'INSIGHTWEB_NEWSVC_KEY', 'label' => 'New service key', 'used_by' => 'newsvc' );
		$l[] = array( 'label' => 'no id' );
		return $l;
	}
);
$keys = insightweb_key_registry();
t( isset( $keys['INSIGHTWEB_NEWSVC_KEY'] ) && ! isset( $keys[''] ), 'a key added by the filter appears; one without an id is dropped' );
t( INSIGHTWEB_KEYS_OPTION === $keys['INSIGHTWEB_NEWSVC_KEY']['option'], 'every key is stored in the one keys option' );
$GLOBALS['O']['insightweb_keys'] = array( 'INSIGHTWEB_CLARITY_TOKEN' => 'SECRET-TOKEN-777', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1' => 'https://www.google.com/alerts/feeds/1/2' );
$pay = json_encode( insightweb_keys_payload() );
t( false === strpos( $pay, 'SECRET-TOKEN-777' ) && false === strpos( $pay, 'alerts/feeds/1/2' ), 'masking: the keys payload never holds a value' );
$st = insightweb_key_test( 'INSIGHTWEB_CLARITY_TOKEN' );
t( $st['ok'] && 'OK' === $st['message'], 'Test with a good answer: OK' );
$seen = end( $GLOBALS['HTTP']['seen'] );
t( false !== strpos( $seen[1]['headers']['Authorization'], 'SECRET-TOKEN-777' ), 'Test sends the saved value (never one from the browser)' );
$GLOBALS['HTTP']['code'] = 401;
$st = insightweb_key_test( 'INSIGHTWEB_CLARITY_TOKEN' );
t( ! $st['ok'] && false !== strpos( $st['message'], '401' ) && false === strpos( $st['message'], 'SECRET' ), 'Test with 401: the exact error, no secret in it' );
$GLOBALS['HTTP']['error'] = new WP_Error( 'http', 'cURL failed for https://x/?key=SECRET-TOKEN-777' );
$st = insightweb_key_test( 'INSIGHTWEB_CLARITY_TOKEN' );
t( ! $st['ok'] && false === strpos( $st['message'], 'SECRET-TOKEN-777' ), 'a transport error is scrubbed of the key' );
unset( $GLOBALS['HTTP']['error'] );
$GLOBALS['HTTP']['code'] = 200;
$GLOBALS['HTTP']['body'] = '<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"></feed>';
t( insightweb_key_test( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1' )['ok'], 'feed: a real feed answers OK' );
$GLOBALS['HTTP']['body'] = '<html>nope</html>';
$st = insightweb_key_test( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1' );
t( ! $st['ok'] && false !== stripos( $st['message'], 'not with a feed' ), 'feed: a page that is not a feed fails with the reason' );
$GLOBALS['O']['insightweb_keys']['INSIGHTWEB_GOOGLE_ALERTS_FEED_2'] = 'https://example.com/rss';
$st = insightweb_key_test( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_2' );
t( ! $st['ok'] && false !== stripos( $st['message'], 'not a Google Alerts' ), 'feed: a foreign address is refused before any request' );
$st = insightweb_key_test( 'INSIGHTWEB_PSI_KEY' );
t( ! $st['ok'] && false !== stripos( $st['message'], 'Not set' ), 'a key that is not set says so' );
t( 'a…b' === insightweb_key_scrub( 'asecretb', 'secret' ), 'scrub replaces the secret' );
/* Ahrefs: a refused key says what the owner must change. */
$GLOBALS['HTTP']['code'] = 401;
$GLOBALS['HTTP']['body'] = '{"error":"Unauthorized"}';
$GLOBALS['HTTP']['error'] = null;
$st = insightweb_key_test_ahrefs( 'stub-ahrefs' );
t( is_wp_error( $st ) && false !== strpos( $st->get_error_message(), 'Account settings' ) && false !== strpos( $st->get_error_message(), 'API keys' ), 'ahrefs: a 401 says to make a new key under Account settings, API keys' );
$GLOBALS['HTTP']['code'] = 403;
$st = insightweb_key_test_ahrefs( 'stub-ahrefs' );
t( is_wp_error( $st ) && false !== strpos( $st->get_error_message(), 'plan' ), 'ahrefs: a 403 says the plan or workspace does not include the API' );
$GLOBALS['HTTP']['code'] = 200;
$GLOBALS['HTTP']['body'] = '{"subscription":"x"}';
t( true === insightweb_key_test_ahrefs( 'stub-ahrefs' ), 'ahrefs: a 200 passes' );
/* Bing: a plain-text refusal keeps its reason, and NotAuthorized says what the owner must change. */
$GLOBALS['HTTP']['code'] = 400;
$GLOBALS['HTTP']['body'] = 'ERROR!!! NotAuthorized';
$st = insightweb_key_test_bing( 'stub-bing-key' );
t( is_wp_error( $st ) && false !== strpos( $st->get_error_message(), 'Bing refused the API key' ) && false !== strpos( $st->get_error_message(), 'verified' ), 'bing: a plain-text NotAuthorized, with the account not readable here, says the key was refused and the site must be verified in the account that made the key' );
t( is_wp_error( $st ) && false === strpos( $st->get_error_message(), 'stub-bing-key' ), 'bing: the key is not echoed' );
$GLOBALS['HTTP']['code'] = 200;
$GLOBALS['HTTP']['body'] = '{"d":[]}';
t( true === insightweb_key_test_bing( 'stub-bing-key' ), 'bing: a 200 with d passes' );
/* PageSpeed: Google's two common refusals say what to change. */
$GLOBALS['HTTP']['code'] = 400;
$GLOBALS['HTTP']['body'] = '{"error":{"code":400,"message":"API key not valid. Please pass a valid API key."}}';
$st = insightweb_key_test_psi( 'stub-psi-key' );
t( is_wp_error( $st ) && false !== strpos( $st->get_error_message(), 'PageSpeed Insights API' ) && false !== strpos( $st->get_error_message(), 'restriction' ), 'psi: an invalid key says to enable the PageSpeed Insights API for the key project and check its restrictions' );
$GLOBALS['HTTP']['code'] = 403;
$GLOBALS['HTTP']['body'] = '{"error":{"code":403,"message":"PageSpeed Insights API has not been used in project 123 before or it is disabled."}}';
$st = insightweb_key_test_psi( 'stub-psi-key' );
t( is_wp_error( $st ) && false !== strpos( $st->get_error_message(), 'Enable' ), 'psi: a disabled API says to enable it under APIs and services' );
t( is_wp_error( $st ) && false === strpos( $st->get_error_message(), 'stub-psi-key' ), 'psi: the key is not echoed' );
/* OpenAI: a 403 that names a missing scope means the key authenticated (a restricted key); a 401 is a bad key, and a plain 403 is refused.
   The check reads the body's error text, not only the status. */
$oa = array( 'kind' => '', 'type' => 'key', 'test_url' => 'https://api.openai.com/v1/models' );
$GLOBALS['HTTP']['code'] = 403;
$GLOBALS['HTTP']['body'] = '{"error":{"message":"You have insufficient permissions for this operation. Missing scopes: api.model.read.","type":"invalid_request_error","param":null,"code":null}}';
$r = insightweb_custom_test( $oa, 'stub-openai-key' );
t( is_array( $r ) && true === $r['ok'] && false !== strpos( $r['message'], 'Key accepted. It is a restricted key without model-list permission. Text generation is not checked by this test.' ) && false === strpos( $r['message'], 'fine for reads' ), 'openai: a 403 that names a missing scope is accepted for the model list, and says text generation is not checked' );
$GLOBALS['HTTP']['body'] = '{"error":{"message":"You do not have permission to call this endpoint.","type":"invalid_request_error","code":"permission_denied"}}';
$r = insightweb_custom_test( $oa, 'stub-openai-key' );
t( is_wp_error( $r ) && false === strpos( $r->get_error_message(), 'Key accepted' ) && false !== strpos( $r->get_error_message(), 'refused' ) && false !== strpos( $r->get_error_message(), 'project' ) && false !== strpos( $r->get_error_message(), 'permissions' ), 'openai: a 403 with permission_denied and no missing scope is a refused key that says to check the project and permissions' );
$GLOBALS['HTTP']['body'] = '{"error":{"message":"Forbidden","type":"invalid_request_error","code":"forbidden"}}';
$r = insightweb_custom_test( $oa, 'stub-openai-key' );
t( is_wp_error( $r ), 'openai: a 403 with no scope or permission in its body is still a failure' );
$GLOBALS['HTTP']['code'] = 401;
$GLOBALS['HTTP']['body'] = '{"error":{"message":"Incorrect API key provided: stub-openai-key.","type":"invalid_request_error","code":"invalid_api_key"}}';
$r = insightweb_custom_test( $oa, 'stub-openai-key' );
t( is_wp_error( $r ) && false === strpos( $r->get_error_message(), 'stub-openai-key' ), 'openai: a 401 is a bad key and the key is not echoed' );
$GLOBALS['HTTP']['code'] = 403;
$GLOBALS['HTTP']['body'] = '{"error":{"message":"Missing scopes: api.model.read.","code":null}}';
$r = insightweb_custom_test( array( 'kind' => '', 'type' => 'key', 'test_url' => 'https://api.example.com/v1/models' ), 'stub-openai-key' );
t( is_wp_error( $r ), 'openai: the scope rule applies to OpenAI only, not to another host' );
$GLOBALS['HTTP']['code'] = 200;
$GLOBALS['HTTP']['body'] = '{"data":[]}';
$r = insightweb_custom_test( $oa, 'stub-openai-key' );
t( true === $r, 'openai: a 200 passes as before' );
add_filter( 'insightweb_keys', function ( $l ) { $l[] = array( 'id' => 'INSIGHTWEB_OPENAI_STUB', 'label' => 'OpenAI stub', 'test' => static fn( string $v ) => $GLOBALS['STUB_RET'] ); return $l; } );
$GLOBALS['O']['insightweb_keys']['INSIGHTWEB_OPENAI_STUB'] = 'stub-openai-key';
$GLOBALS['STUB_RET'] = 'Key accepted. Some note, as a bare string.';
$st = insightweb_key_test( 'INSIGHTWEB_OPENAI_STUB' );
t( false === $st['ok'], 'key test: a bare string is never OK' );
t( false === strpos( $st['message'], 'Some note' ), 'key test: a bare string is not shown as the answer' );
$GLOBALS['STUB_RET'] = array( 'ok' => true, 'message' => 'Key accepted. It is a restricted key without model-list permission. Text generation is not checked by this test.' );
$st = insightweb_key_test( 'INSIGHTWEB_OPENAI_STUB' );
t( true === $st['ok'] && false !== strpos( $st['message'], 'Key accepted. It is a restricted key' ), 'key test: an explicit ok array passes and shows its message' );
$GLOBALS['STUB_RET'] = array( 'ok' => false, 'message' => 'no' );
$st = insightweb_key_test( 'INSIGHTWEB_OPENAI_STUB' );
t( false === $st['ok'], 'key test: an array with ok false is not OK' );
$GLOBALS['STUB_RET'] = true;
$st = insightweb_key_test( 'INSIGHTWEB_OPENAI_STUB' );
t( true === $st['ok'], 'key test: true passes' );
$GLOBALS['STUB_RET'] = null;
$st = insightweb_key_test( 'INSIGHTWEB_OPENAI_STUB' );
t( false === $st['ok'], 'key test: null is not OK' );

/* Pinterest: a 401 says what the error code means (2 expired token, 3 app on trial access). */
$pt = array( 'kind' => '', 'type' => 'key', 'test_url' => 'https://api.pinterest.com/v5/user_account' );
$GLOBALS['HTTP']['code'] = 401;
$GLOBALS['HTTP']['body'] = '{"code":2,"message":"Authentication failed"}';
$r = insightweb_custom_test( $pt, 'stub-pinterest-key' );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'code 2' ) && false !== strpos( $r->get_error_message(), 'expired' ), 'pinterest: code 2 is shown as an expired access token' );
$GLOBALS['HTTP']['body'] = '{"code":3,"message":"Your application consumer type is not supported"}';
$r = insightweb_custom_test( $pt, 'stub-pinterest-key' );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'code 3' ) && false !== strpos( $r->get_error_message(), 'trial' ), 'pinterest: code 3 is shown as an app on trial access' );
t( is_wp_error( $r ) && false === strpos( $r->get_error_message(), 'stub-pinterest-key' ), 'pinterest: the key is not echoed' );
$r = insightweb_custom_test( array( 'kind' => '', 'type' => 'key', 'test_url' => 'https://api.example.com/v5/user_account' ), 'stub-pinterest-key' );
t( is_wp_error( $r ) && false === strpos( $r->get_error_message(), 'trial' ), 'pinterest: the code meanings apply to Pinterest only' );

/* Semrush: the key is in the query string, so it can come back in an error, an echoed URL or a cut body. A key with a space
   differs between urlencode and rawurlencode, so both forms are checked. */
$sk = 'Sec ret/K=1';
$GLOBALS['HTTP']['error'] = new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve https://www.semrush.com/users/countapiunits.html?key=' . urlencode( $sk ) );
$st = insightweb_key_test_semrush( $sk );
t( is_wp_error( $st ) && false === strpos( $st->get_error_message(), 'Sec' ) && false === strpos( $st->get_error_message(), 'K%3D' ), 'semrush: a request error that carries the key in urlencode form shows no part of the key' );
unset( $GLOBALS['HTTP']['error'] );
$GLOBALS['HTTP']['code'] = 400;
$GLOBALS['HTTP']['body'] = 'ERROR 50 :: bad key ' . urlencode( $sk ) . ' sent';
$st = insightweb_key_test_semrush( $sk );
t( is_wp_error( $st ) && false === strpos( $st->get_error_message(), 'Sec' ) && false === strpos( $st->get_error_message(), 'K%3D' ), 'semrush: a reply that echoes the key in urlencode form shows no part of it' );
$GLOBALS['HTTP']['body'] = str_repeat( 'x', 110 ) . 'SecretKey123';
$st = insightweb_key_test_semrush( 'SecretKey123' );
t( is_wp_error( $st ) && false === strpos( $st->get_error_message(), 'Secret' ), 'semrush: a reply cut at 120 characters does not leave the start of the key' );
$GLOBALS['HTTP']['code'] = 200;
$GLOBALS['HTTP']['body'] = '42';
$GLOBALS['HTTP']['seen'] = array();
insightweb_key_test_semrush( $sk );
$u = $GLOBALS['HTTP']['seen'][0][0] ?? '';
t( false !== strpos( $u, 'key=' . urlencode( $sk ) ) && false === strpos( $u, '%2520' ), 'semrush: the key goes in the URL encoded once, as WordPress expects' );

/* 6. Schedule table */
$jobs   = array(
	array( 'id' => 'a', 'hook' => 'h_daily', 'source' => 's1', 'group' => 'daily', 'label' => 'Daily thing', 'needs' => '' ),
	array( 'id' => 'b', 'hook' => 'h_week', 'source' => 's2', 'group' => 'weekly', 'label' => 'Weekly thing', 'needs' => '' ),
	array( 'id' => 'c', 'hook' => 'h_month', 'source' => 's3', 'group' => 'monthly', 'label' => 'Monthly thing', 'needs' => '' ),
	array( 'id' => 'd', 'hook' => 'h_none', 'source' => 's4', 'group' => 'daily', 'label' => 'Unbooked', 'needs' => '' ),
	array( 'id' => 'e', 'hook' => 'h_daily', 'source' => 's5', 'group' => 'daily', 'label' => 'Off one', 'needs' => 'x' ),
);
$tz     = new DateTimeZone( 'Asia/Kolkata' );
$events = array(
	'h_daily' => array( 'timestamp' => ( new DateTimeImmutable( '2026-12-01 07:10', $tz ) )->getTimestamp(), 'schedule' => 'daily' ),
	'h_week'  => array( 'timestamp' => ( new DateTimeImmutable( '2026-11-30 06:45', $tz ) )->getTimestamp(), 'schedule' => 'weekly' ),
	'h_month' => array( 'timestamp' => ( new DateTimeImmutable( '2026-12-02 07:40', $tz ) )->getTimestamp(), 'schedule' => false ),
);
$facts  = function ( $job ) {
	return array(
		's1' => array( 'run' => array( 'ok' => 1764500000 ), 'stale' => false, 'problem' => '', 'off' => '' ),
		's2' => array( 'run' => array( 'ok' => 1764500000 ), 'stale' => true, 'problem' => '', 'off' => '' ),
		's3' => array( 'run' => array(), 'stale' => false, 'problem' => 'Bing answered 401', 'off' => '' ),
		's4' => array( 'run' => array(), 'stale' => false, 'problem' => '', 'off' => '' ),
		's5' => array( 'run' => array(), 'stale' => false, 'problem' => '', 'off' => 'off' ),
	)[ $job['source'] ] + array( 'label' => '' );
};
$table  = insightweb_jobs_table( $jobs, fn( $h ) => $events[ $h ] ?? null, $facts, $tz );
$by     = array();
foreach ( $table as $g ) {
	foreach ( $g['rows'] as $row ) {
		$by[ $row['id'] ] = $row + array( 'group' => $g['key'] );
	}
}
t( array( 'daily', 'weekly', 'monthly' ) === array_column( $table, 'key' ), 'grouped Daily / Weekly / Monthly' );
t( 'Every day at 07:10' === $by['a']['when'], 'daily time comes from the real event (site time)' );
t( 'Mondays at 06:45' === $by['b']['when'] && 'weekly' === $by['b']['group'], 'weekly: weekday and time from the event' );
t( '2nd of the month at 07:40' === $by['c']['when'] && 'monthly' === $by['c']['group'], 'monthly: day of month from the booked single event' );
t( 'OK' === $by['a']['status'] && 'Late' === $by['b']['status'] && 'Failed' === $by['c']['status'], 'status: OK / Late / Failed from the run log' );
t( 'Bing answered 401' === $by['c']['why'], 'the failed run\'s message is kept for the row' );
t( 'Not scheduled' === $by['d']['status'] && 'Not booked: never run' === $by['d']['when'], 'no booked event: Not scheduled, a reason in place of a time' );
t( 'Off (disconnected)' === $by['e']['status'], 'a job of a disconnected connection shows Off' );
t( 'Not run yet' === $by['c']['last'], 'no run: no invented last-run time, said in words' );
$p = insightweb_jobs();
t( isset( $p['gsc'], $p['ga4'], $p['psi'], $p['bing'], $p['rollup'] ), 'the built-in jobs are defined' );
add_filter( 'insightweb_jobs', function ( $l ) { $l[] = array( 'id' => 'extra', 'hook' => 'h_extra', 'label' => 'Extra' ); return $l; } );
t( isset( insightweb_jobs()['extra'] ), 'a job added by the filter appears' );

/* 7. The owner's integrations (the icon list is the shipped files) */
$icons = array_keys( insightweb_conn_icon_choices() );
$bad   = fn( $in, $taken = array() ) => insightweb_custom_validate( $in + array( 'label' => 'A', 'type' => 'key', 'value' => 'k', 'icon' => 'key' ), $icons, true, $taken )[1];
t( $bad( array( 'label' => '' ) ), 'invalid: empty name rejected' );
t( $bad( array( 'type' => 'weird' ) ), 'invalid: unknown type rejected' );
t( $bad( array( 'value' => '' ) ), 'invalid: a key type with no key rejected when adding' );
t( $bad( array( 'type' => 'url', 'value' => 'javascript:alert(1)' ) ), 'invalid: an address that is not http(s) rejected' );
t( $bad( array( 'icon' => 'https://evil.example/i.png' ) ), 'invalid: an icon outside the bundled set (a remote image) rejected' );
t( $bad( array( 'header' => "X Bad\r\nHeader" ) ), 'invalid: a header name with spaces or line breaks rejected' );
t( $bad( array( 'test_url' => 'ftp://x' ) ), 'invalid: a test address that is not http(s) rejected' );
t( $bad( array( 'label' => 'Dup' ), array( 'dup' ) ), 'invalid: a name already used rejected' );
t( $bad( array( 'type' => 'sitekit', 'module' => '' ) ), 'invalid: a Site Kit service needs its service name' );
t( ! $bad( array( 'type' => 'sitekit', 'module' => 'adsense', 'value' => '' ) ), 'valid: a Site Kit service with its name' );

$GLOBALS['O']['insightweb_keys'] = array();
$r = insightweb_custom_save( array( 'label' => 'Demo Service', 'type' => 'key', 'value' => 'TOKEN-XYZ', 'icon' => 'key', 'test_url' => 'https://api.example/ping', 'header' => 'X-API-Key' ) );
t( ! is_wp_error( $r ) && 'custom-demo-service' === $r['id'], 'add: saved under a slug of its name' );
t( isset( insightweb_connections( true )['custom-demo-service'] ), 'add: appears in the connection registry' );
t( isset( insightweb_key_registry()['INSIGHTWEB_CUSTOM_DEMO_SERVICE'] ), 'add: appears in the key registry' );
t( false === strpos( json_encode( $GLOBALS['O']['insightweb_custom_integrations'] ), 'TOKEN-XYZ' ), 'the definition option holds no secret' );
$rows = insightweb_conn_rows();
t( false === strpos( json_encode( insightweb_keys_payload() ) . json_encode( $rows ), 'TOKEN-XYZ' ), 'masking: no payload holds the key' );
$row = null;
foreach ( $rows as $x ) {
	if ( 'custom-demo-service' === $x['id'] ) {
		$row = $x;
	}
}
t( $row && $row['custom'] && true === $row['edit']['hasValue'] && ! isset( $row['edit']['value'] ), 'the row says a value exists, never what it is' );
t( $row && false === strpos( $row['summary'] . $row['note'], 'insightweb_custom_integration_data' ) && 'Connected' !== $row['status'], 'the row repeats no machine text, and never says Connected without a read' );
add_filter( 'insightweb_custom_integration_data', 'insightweb_custom_integration_data', 10, 2 );
$data = apply_filters( 'insightweb_custom_integration_data', array(), 'custom-demo-service' );
t( 'TOKEN-XYZ' === ( $data['value'] ?? '' ), 'code reads it through the documented filter while connected' );
insightweb_conn_set( 'custom-demo-service', false );
t( array() === apply_filters( 'insightweb_custom_integration_data', array(), 'custom-demo-service' ), 'disconnected: the filter hands out nothing' );
insightweb_conn_set( 'custom-demo-service', true );
$GLOBALS['HTTP']['code'] = 200;
$st   = insightweb_key_test( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' );
$seen = end( $GLOBALS['HTTP']['seen'] );
t( $st['ok'] && 'https://api.example/ping' === $seen[0] && 'TOKEN-XYZ' === $seen[1]['headers']['X-API-Key'], 'Test calls the test address with the named header' );
$GLOBALS['HTTP']['code'] = 403;
$st = insightweb_key_test( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' );
t( ! $st['ok'] && false !== strpos( $st['message'], '403' ), 'Test failure shows the status' );
$r = insightweb_custom_save( array( 'label' => 'Ignored', 'type' => 'key', 'value' => '', 'icon' => 'bing', 'test_url' => '' ), 'demo-service' );
t( ! is_wp_error( $r ) && 'TOKEN-XYZ' === insightweb_key( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' ), 'edit: an empty value keeps the saved key' );
t( 'Ignored' === insightweb_custom_all()['demo-service']['label'] && 'bing' === insightweb_custom_all()['demo-service']['icon'] && isset( insightweb_custom_all()['demo-service'] ), 'edit: label and icon change; the slug (and so the id) stays' );
insightweb_custom_save( array( 'label' => 'x', 'type' => 'key', 'value' => 'NEW-VALUE', 'icon' => 'key' ), 'demo-service' );
t( 'NEW-VALUE' === insightweb_key( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' ), 'edit: a new value replaces it' );
t( is_wp_error( insightweb_custom_save( array(), 'nope' ) ), 'edit: an unknown integration is refused' );
t( true === insightweb_custom_remove( 'demo-service' ) && ! isset( insightweb_connections( true )['custom-demo-service'] ) && '' === insightweb_key( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' ), 'remove: gone from the registry and its key deleted' );
t( false === insightweb_custom_remove( 'demo-service' ), 'remove again: says it was not there' );

// Keys screen save (A13): a value is kept whole up to 2,048 characters, the custom integration limit; it was cut at 512.
$kept = insightweb_keys_sanitize( array( 'INSIGHTWEB_AHREFS_KEY' => str_repeat( 'k', 600 ) ) );
t( 600 === strlen( $kept['INSIGHTWEB_AHREFS_KEY'] ?? '' ), 'save: a 600-character value is kept whole, not cut at 512' );
$kept = insightweb_keys_sanitize( array( 'INSIGHTWEB_AHREFS_KEY' => str_repeat( 'k', 2100 ) ) );
t( 2048 === strlen( $kept['INSIGHTWEB_AHREFS_KEY'] ?? '' ), 'save: a value longer than 2,048 is cut at 2,048' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
