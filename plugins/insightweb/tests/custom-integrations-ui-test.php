<?php
/**
 * Tests (no WordPress) for the native "Add integration" screen on Settings:
 *
 * - the form is rendered (Add integration button, name, type, masked key field, bundled icons only);
 * - add a valid integration: it is in the Connections list (icon, Test, Edit, Remove) and in the Keys table
 *   (masked value, Test, Edit, Remove);
 * - an empty name, a duplicate and a bad type are refused with a message and add nothing;
 * - edit keeps the saved key when the field is left empty; remove asks first and deletes the key;
 * - built-in rows have no Remove; the saved key is never printed in full; no "Kits Core" text anywhere.
 *
 * Usage: php plugins/insightweb/tests/custom-integrations-ui-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
const DAY_IN_SECONDS  = 86400;
const HOUR_IN_SECONDS = 3600;

$GLOBALS['O']    = array();
$GLOBALS['F']    = array();
$GLOBALS['A']    = array();
$GLOBALS['HTTP'] = array( 'code' => 200, 'body' => '{}', 'seen' => array() );
$GLOBALS['GET']  = array();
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
function esc_html__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_attr__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_js( $s ) { return addslashes( (string) $s ); }
function selected( $a, $b, $echo = true ) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }
function checked( $a, $b, $echo = true ) { return (string) $a === (string) $b ? ' checked="checked"' : ''; }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $echo = true ) { return '<input type="hidden" name="' . $n . '" value="nonce-' . $a . '">'; }
function wp_unslash( $v ) { return $v; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function add_action( $t, $cb = null ) { $GLOBALS['A'][ $t ][] = $cb; }
function add_filter( $t, $cb, $p = 10, $n = 1 ) { $GLOBALS['F'][ $t ][] = $cb; }
function apply_filters( $t, $v, ...$a ) { foreach ( $GLOBALS['F'][ $t ] ?? array() as $cb ) { $v = $cb( $v, ...$a ); } return $v; }
function did_action( $t ) { return 1; }
function do_action( $t, ...$a ) {} // WordPress's action runner: no listeners in these tests.
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['O'] ) ? $GLOBALS['O'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['O'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['O'][ $k ] ); return true; }
$GLOBALS['T'] = array();
function get_transient( $k ) { return $GLOBALS['T'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['T'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['T'][ $k ] ); return true; }
function get_current_user_id() { return 1; }
function home_url( $p = '' ) { return 'https://site.example' . $p; }
function plugins_url( $p = '', $f = '' ) { return 'https://site.example/wp-content/plugins/insightweb/' . $p; }
function content_url() { return 'https://site.example/wp-content'; }
function add_query_arg( $a, $u = '' ) { $q = is_array( $a ) ? http_build_query( $a ) : $a . '=' . $u; return is_array( $a ) ? $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . $q : $q; }
function insightweb_si_url( $t = '' ) { return 'https://site.example/wp-admin/admin.php?page=insightweb&tab=' . $t; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_remote_get( $url, $args = array() ) { $GLOBALS['HTTP']['seen'][] = array( $url, $args ); return array( 'code' => $GLOBALS['HTTP']['code'], 'body' => $GLOBALS['HTTP']['body'] ); }
function wp_safe_remote_get( $url, $args = array() ) { $args['safe'] = true; return wp_remote_get( $url, $args ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function current_user_can( $c ) { return true; }
function admin_url( $p = '' ) { return 'https://site.example/wp-admin/' . $p; }
function wp_nonce_url( $u, $a ) { return $u . "&_wpnonce=x"; }
function wp_date( $f, $t ) { return gmdate( $f, $t ); }
function submit_button( $t = '' ) { echo '<button class="button button-primary">' . esc_html( $t ) . '</button>'; }
function insightweb_si_runs() { return array(); }
function wp_get_attachment_image_url() { return ''; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_kses( $s ) { return $s; }

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
function rows_html( $hook ) { ob_start(); foreach ( $GLOBALS['A'][ $hook ] ?? array() as $cb ) { if ( $cb ) { $cb(); } } return (string) ob_get_clean(); }

const INSIGHTWEB_REST = 'insightweb/v1';
require_once INSIGHTWEB_DIR . 'includes/insightweb-icons.php';
require_once INSIGHTWEB_DIR . 'admin/components.php';
require_once INSIGHTWEB_DIR . 'admin/sections/settings/icons.php';
require_once INSIGHTWEB_DIR . 'admin/sections/settings/keys.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/integration-drivers.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/rest-reader.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/custom-integrations.php';
require_once INSIGHTWEB_DIR . 'admin/sections/settings/connections.php';

$SECRET = 'sk_live_0123456789ABCDEFGHIJ';
$panel  = function () { return rows_html( 'insightweb_si_settings_rows' ); };

/* The form is there, built from the bundled icons. */
$html = $panel();
$add  = (string) strstr( $html, '<div class="iw-add"' );
t( '' !== $add && false !== strpos( $add, 'Add integration</p>' ) && false === strpos( substr( $add, 0, (int) strpos( $add, '</form>' ) ), '<details' ), 'form: the Add integration form is on the page, not folded' );
t( false !== strpos( $html, 'name="label"' ) && false !== strpos( $html, 'name="type"' ) && false !== strpos( $html, 'type="password" name="value"' ), 'form: name, type and a masked key field' );
t( false !== strpos( $html, 'value="insightweb_custom"' ) && false !== strpos( $html, 'nonce-insightweb_custom' ), 'form: posts to admin-post with its nonce' );
preg_match_all( '#type="radio" name="icon" value="([^"]+)"#', $html, $m );
t( $m[1] && ! array_diff( $m[1], array_keys( insightweb_conn_icon_choices() ) ) && false === strpos( preg_replace( '#xmlns="[^"]*"#', '', $html ), 'http://' ), 'form: only bundled icons, no remote image' );
t( 0 === substr_count( $html, '>Remove<' ) && substr_count( $html, 'class="insightweb-row"' ) >= 5, 'built-in rows have no Remove' );

/* Add a valid one. */
$msg = insightweb_custom_handle( 'add', '', array( 'label' => 'Demo Service', 'type' => 'key', 'value' => $SECRET, 'icon' => 'bing', 'test_url' => 'https://api.example/ping', 'header' => 'X-API-Key' ) );
t( 'added' === $msg, 'add: valid integration is accepted' );
$html = $panel();
t( false !== strpos( $html, 'Demo Service' ) && false !== strpos( $html, 'icons/bing.svg' ), 'add: it is in the Connections list with its icon' );
preg_match_all( '#<li class="insightweb-row[^"]*"[^>]*>(?:(?!</li>).)*Demo Service.*?</li>#s', $html, $rows );
t( 1 === count( $rows[0] ) && 1 === substr_count( $html, 'Demo Service</h3>' ), 'shown once: one row for the new integration, not one in Connections and one in Credentials' );
$row = $rows[0][0] ?? '';
t( false !== strpos( $row, 'Check</span></button>' ) && false !== strpos( $row, 'aria-label="Edit Demo Service"' ) && false !== strpos( $row, 'Remove</span></button>' ), 'add: its row has Check, Edit and Remove buttons' );
t( false !== strpos( $row, 'data-insightweb-confirm' ), 'add: Remove asks first' );
t( false !== strpos( $row, 'Import a file instead' ) && false !== strpos( $row, '&amp;kind=custom-demo-service#iw-import' ), 'add: its row has Import a file instead, pointing at #iw-import with its id' );
t( false === strpos( $html, 'insightweb-logo' ) && false === strpos( $html, 'Choose logo' ) && false === strpos( $html, 'Replace logo' ), 'no logo controls anywhere' );
t( false === strpos( $html, 'name="keys[INSIGHTWEB_CUSTOM_DEMO_SERVICE]"' ) && isset( insightweb_key_fields()['INSIGHTWEB_CUSTOM_DEMO_SERVICE'] ), 'its key is stored with the others but not listed twice' );
t( '••••••••' === insightweb_custom_mask( 'short-token' ) && '' === insightweb_custom_mask( '' ), 'masked: a short key shows dots only' );
t( false === stripos( $html . json_encode( $GLOBALS['O'] ), 'Kits Core' ), 'no "Kits Core" text' );

/* Refused. */
$before = $GLOBALS['O']['insightweb_custom_integrations'];
foreach ( array(
	'empty name' => array( 'label' => '', 'type' => 'key', 'value' => 'abc', 'icon' => 'key' ),
	'duplicate'  => array( 'label' => 'Demo Service', 'type' => 'key', 'value' => 'abc', 'icon' => 'key' ),
	'bad type'   => array( 'label' => 'Other', 'type' => 'weird', 'value' => 'abc', 'icon' => 'key' ),
	'bad icon'   => array( 'label' => 'Other', 'type' => 'key', 'value' => 'abc', 'icon' => 'https://evil.example/x.png' ),
	'no key'     => array( 'label' => 'Other', 'type' => 'key', 'value' => '', 'icon' => 'key' ),
) as $name => $in ) {
	$r = insightweb_custom_handle( 'add', '', $in );
	t( 0 === strpos( $r, 'error:' ) && strlen( $r ) > 8, "refused with a message: $name" );
}
t( $before === $GLOBALS['O']['insightweb_custom_integrations'], 'refused: nothing was added' );
t( 0 === strpos( insightweb_custom_handle( 'nonsense', '', array() ), 'error:' ), 'an unknown action is refused' );

/* Edit: the form opens filled in; empty key keeps the saved one. */
$GLOBALS['GET'] = array();
$_GET['iw_edit'] = 'demo-service';
$html = $panel();
t( false !== strpos( $html, 'name="do" value="edit"' ) && false !== strpos( $html, 'value="Demo Service"' ) && false !== strpos( $html, '<div class="iw-add" id="iw-add"' ), 'edit: the same form is filled in' );
t( false === strpos( $html, $SECRET ) && false !== strpos( $html, 'Leave empty to keep it' ), 'edit: the key is not shown, empty keeps it' );
unset( $_GET['iw_edit'] );
$r = insightweb_custom_handle( 'edit', 'demo-service', array( 'label' => 'Renamed', 'type' => 'key', 'value' => '', 'icon' => 'key', 'test_url' => 'https://api.example/ping' ) );
t( 'saved' === $r && $SECRET === insightweb_key( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' ) && 'Renamed' === insightweb_custom_all()['demo-service']['label'], 'edit: saved, key kept, id kept' );
t( 0 === strpos( insightweb_custom_handle( 'edit', 'nope', array( 'label' => 'x', 'type' => 'key', 'icon' => 'key' ) ), 'error:' ), 'edit: an unknown integration is refused' );

/* Test (no real network). */
$GLOBALS['HTTP']['code'] = 200;
$st = insightweb_key_test( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' );
t( $st['ok'] && 'https://api.example/ping' === end( $GLOBALS['HTTP']['seen'] )[0], 'Test: one request to the test address' );
$req = end( $GLOBALS['HTTP']['seen'] )[1];
t( ! empty( $req['safe'] ) && 0 === $req['redirection'], 'Test: the safe request, with no redirects (the key is never sent on)' );
t( 0 === strpos( (string) insightweb_custom_handle( 'edit', 'demo-service', array( 'label' => 'Renamed', 'type' => 'key', 'value' => '', 'icon' => 'key', 'test_url' => 'http://169.254.169.254/latest/' ) ), 'error:' ), 'Test address: http is refused on save' );
t( 0 === strpos( (string) insightweb_custom_handle( 'add', '', array( 'label' => 'Plain feed', 'type' => 'url', 'value' => 'http://feed.example/rss', 'icon' => 'key' ) ), 'error:' ), 'Address value: http is refused on save (Keys would drop it)' );
$all = (array) get_option( 'insightweb_custom_integrations', array() );
$all['demo-service']['test_url'] = 'http://10.0.0.1/admin'; // saved by an earlier version
update_option( 'insightweb_custom_integrations', $all );
$n  = count( $GLOBALS['HTTP']['seen'] );
$st = insightweb_key_test( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' );
t( ! $st['ok'] && count( $GLOBALS['HTTP']['seen'] ) === $n, 'Test: an http test address saved earlier is not called' );
$all['demo-service']['test_url'] = 'https://api.example/ping';
update_option( 'insightweb_custom_integrations', $all );

/* Remove. */
t( 'removed' === insightweb_custom_handle( 'remove', 'demo-service', array() ), 'remove: done' );
$html = $panel();
t( false === strpos( $html, 'Renamed' ) && '' === insightweb_key( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' ), 'remove: gone from Connections and Keys, key deleted' );
t( 0 === strpos( insightweb_custom_handle( 'remove', 'demo-service', array() ), 'error:' ), 'remove again: says it is unknown' );

/* Kinds, website, a refused form that keeps what was typed, the driver registry, the import link, one id everywhere. */
t( 0 === strpos( insightweb_custom_handle( 'add', '', array( 'label' => 'Odd Kind', 'type' => 'key', 'kind' => 'weird', 'value' => 'abc', 'icon' => 'key' ) ), 'error:' ), 'kind: an unknown kind is refused' );
t( 0 === strpos( insightweb_custom_handle( 'add', '', array( 'label' => 'Odd Site', 'type' => 'key', 'value' => 'abc', 'site' => 'not a site', 'icon' => 'key' ) ), 'error:' ), 'website: a value that is not a site name is refused' );
t( 'added' === insightweb_custom_handle( 'add', '', array( 'label' => 'Open Rush', 'type' => 'key', 'kind' => 'openrush', 'value' => 'abc', 'site' => 'https://www.Brand.example/x', 'icon' => 'key' ) ), 'kind and website: accepted' );
$d = insightweb_custom_all()['open-rush'] ?? array();
t( 'openrush' === ( $d['kind'] ?? '' ) && 'brand.example' === ( $d['domain'] ?? '' ), 'website: reduced to its domain; kind stored' );
t( 'brand.example' === insightweb_domain_of( 'https://api.brand.example/v1/ping' ) && 'brand.example' === insightweb_domain_of( 'www.brand.example' ) && '' === insightweb_domain_of( 'localhost' ) && '' === insightweb_domain_of( '' ), 'domain: www. and api. dropped, a single-label name refused' );
t( 'gsc' === insightweb_service_canon( 'search-console' ) && 'ga4' === insightweb_service_canon( 'analytics' ) && 'psi' === insightweb_service_canon( 'pagespeed' ) && 'rankmath' === insightweb_service_canon( 'rank-math' ) && 'gsc' === insightweb_service_canon( 'gsc' ), 'one id: the long names map to the connection ids' );
foreach ( array( 'gsc', 'search-console', 'ga4', 'analytics', 'psi', 'pagespeed', 'rankmath', 'rank-math' ) as $id ) {
	t( 'tile' === insightweb_logo_source( $id ), "icon: $id has its shipped icon" );
}
$html = $panel();
t( false !== strpos( $html, 'class="iw-form__line"' ) && false !== strpos( $html, 'class="iw-more"' ) && 1 === substr_count( $html, 'name="kind"' ), 'form: one line (name, what for, key, Add) and the rest under More options' );
t( false !== strpos( $html, 'Open Rush' ) && false !== strpos( $html, 'Key saved' ) && false === strpos( $html, 'Stored and tested' ) && false === strpos( $html, 'Connected' ), 'row: a kind with no driver shows Key saved, never Connected or the old wording' );
$GLOBALS['GET']['iw_draft'] = '1';
$_GET['iw_draft'] = '1';
insightweb_custom_draft_set( array( 'label' => 'Kept Name', 'type' => 'url', 'kind' => 'serp', 'value' => $SECRET, 'site' => 'kept.example' ) );
$html = $panel();
t( false !== strpos( $html, 'value="Kept Name"' ) && false !== strpos( $html, 'value="kept.example"' ) && false === strpos( $html, $SECRET ) && false !== strpos( $html, '<div class="iw-add" id="iw-add"' ), 'a refused add: the form shows again with what was typed, never the key' );
unset( $_GET['iw_draft'] );
t( false !== strpos( insightweb_import_url( 'custom-open-rush' ), '&kind=custom-open-rush#iw-import' ), 'import link: #iw-import with the integration' );
$rows = array( array( 'keyword' => 'alpha', 'position' => '4.5', 'date' => '2026-11-01', 'clicks' => 3 ), array( 'keyword' => 'beta', 'position' => 'n/a' ), array( 'keyword' => 'gamma', 'position' => 2 ) );
$put  = array();
$r    = insightweb_integration_ingest( $rows, 'ext_serp', true, static fn( array $l ) => array_combine( $l, range( 1, count( $l ) ) ), static function ( ...$a ) use ( &$put ) { $put[] = $a; return true; } );
t( 2 === $r['rows'] && 1 === $r['skipped'] && 3 === count( $put ) && 'position' === $put[0][3] && 'month' === $put[0][4] && '2026-11-01' === $put[0][5] && 4.5 === $put[0][6]['value'], 'ingest: positions (and clicks) are written through the ids and put functions; a non-number is skipped' );
$asked = array();
insightweb_integration_ingest( $rows, 'ext_serp', true, static function ( array $l ) use ( &$asked ) { $asked = array_merge( $asked, $l ); return array_combine( $l, range( 1, count( $l ) ) ); }, static fn( ...$a ) => true );
t( in_array( 'alpha', $asked, true ) && ! in_array( 'beta', $asked, true ), 'ingest (A12): a row that will be skipped (bad position) creates no keyword; a good row does' );
t( is_wp_error( insightweb_integration_run( 'custom-open-rush', array( 'id' => 'custom-open-rush', 'kind' => 'openrush' ) ) ), 'run: a kind with no driver writes nothing and says so' );
$GLOBALS['F']['insightweb_integration_kinds'][] = static function ( $k ) { $k['test'] = array( 'label' => 'Test', 'provides' => array( 'positions' ), 'driver' => static fn( $data ) => array(), 'src' => 'ext_test', 'note' => '' ); return $k; };
t( is_callable( insightweb_integration_kinds()['test']['driver'] ) && 'generic' === insightweb_integration_kind( 'nonsense' ) && is_callable( insightweb_integration_kinds()['test']['driver'] ) && null === insightweb_integration_kinds()['openseo']['driver'] && null === insightweb_integration_kinds()['openrush']['driver'], 'registry: a driver can be added by filter; OpenSEO and OpenRush ship none' );


echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
