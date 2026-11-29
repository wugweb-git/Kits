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
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['O'] ) ? $GLOBALS['O'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['O'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['O'][ $k ] ); return true; }
function get_transient( $k ) { return false; }
function set_transient() { return true; }
function delete_transient() { return true; }
function get_current_user_id() { return 1; }
function home_url( $p = '' ) { return 'https://site.example' . $p; }
function plugins_url( $p = '', $f = '' ) { return 'https://site.example/wp-content/plugins/insightweb/' . $p; }
function content_url() { return 'https://site.example/wp-content'; }
function add_query_arg( $a, $u = '' ) { $q = is_array( $a ) ? http_build_query( $a ) : $a . '=' . $u; return is_array( $a ) ? $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . $q : $q; }
function insightweb_si_url( $t = '' ) { return 'https://site.example/wp-admin/admin.php?page=insightweb&tab=' . $t; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_remote_get( $url, $args = array() ) { $GLOBALS['HTTP']['seen'][] = array( $url, $args ); return array( 'code' => $GLOBALS['HTTP']['code'], 'body' => $GLOBALS['HTTP']['body'] ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function current_user_can( $c ) { return true; }
function admin_url( $p = '' ) { return 'https://site.example/wp-admin/' . $p; }
function wp_nonce_url( $u, $a ) { return $u . "&_wpnonce=x"; }
function wp_date( $f, $t ) { return gmdate( $f, $t ); }
function submit_button( $t = '' ) { echo '<button class="button button-primary">' . esc_html( $t ) . '</button>'; }
function insightweb_si_runs() { return array(); }
function wp_get_attachment_image_url() { return ''; }
function insightweb_logo_controls() { return ''; } // the Media Library buttons are tested in brand-logos-wp-test.php
function wp_kses( $s ) { return $s; }

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
function rows_html( $hook ) { ob_start(); foreach ( $GLOBALS['A'][ $hook ] ?? array() as $cb ) { if ( $cb ) { $cb(); } } return (string) ob_get_clean(); }

const INSIGHTWEB_REST = 'insightweb/v1';
require_once INSIGHTWEB_DIR . 'includes/insightweb-icons.php';
require_once INSIGHTWEB_DIR . 'includes/insightweb-ui.php';
require_once INSIGHTWEB_DIR . 'includes/insightweb-keys.php';
require_once INSIGHTWEB_DIR . 'includes/insightweb-custom-integrations.php';
require_once INSIGHTWEB_DIR . 'includes/insightweb-connections.php';

$SECRET = 'sk_live_0123456789ABCDEFGHIJ';
$panel  = function () { return rows_html( 'insightweb_si_settings_rows' ); };

/* The form is there, built from the bundled icons. */
$html = $panel();
t( false !== strpos( $html, '<details class="iw-add"' ) && false !== strpos( $html, 'Add integration</summary>' ), 'form: an Add integration button opens a details element' );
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
preg_match_all( '#<li class="insightweb-row">(?:(?!</li>).)*Demo Service.*?</li>#s', $html, $rows );
$row = '';
foreach ( $rows[0] as $cand ) {
	if ( false === strpos( $cand, 'form="iw-rm-' ) ) {
		$row = $cand; // the Connections row: its Remove form sits inside it
	}
}
t( false !== strpos( $row, 'Test</span></button>' ) && false !== strpos( $row, 'aria-label="Edit Demo Service"' ) && false !== strpos( $row, 'Remove</span></button>' ), 'add: its row has Test, Edit and Remove buttons' );
t( false !== strpos( $row, 'data-insightweb-confirm' ), 'add: Remove asks first' );
t( isset( insightweb_key_fields()['INSIGHTWEB_CUSTOM_DEMO_SERVICE'] ) && false !== strpos( $html, 'name="keys[INSIGHTWEB_CUSTOM_DEMO_SERVICE]"' ), 'add: it is in the Keys table with a Replace field' );
preg_match( '#<li class="insightweb-row">(?:(?!</li>).)*<h3 class="insightweb-row__name">Demo Service</h3>.*?</li>#s', $html, $kr );
$kr = $kr[0] ?? '';
t( false !== strpos( $kr, 'name="insightweb_test"' ) && false !== strpos( $kr, 'aria-label="Edit Demo Service"' ) && false !== strpos( $kr, 'form="iw-rm-demo-service"' ) && false !== strpos( $html, 'id="iw-rm-demo-service"' ), 'add: Keys row has Test, Edit and Remove (Remove outside the keys form)' );
t( false !== strpos( $kr, '••••••••GHIJ' ), 'masked: dots and only the last four characters shown' );
t( false === strpos( $html, $SECRET ) && false === strpos( json_encode( insightweb_conn_rows() ), $SECRET ) && false === strpos( json_encode( $GLOBALS['O']['insightweb_custom_integrations'] ), $SECRET ), 'masked: the saved key is never printed in full' );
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
t( false !== strpos( $html, 'name="do" value="edit"' ) && false !== strpos( $html, 'value="Demo Service"' ) && false !== strpos( $html, '<details class="iw-add" id="iw-add" open' ), 'edit: the same form opens filled in' );
t( false === strpos( $html, $SECRET ) && false !== strpos( $html, 'Leave empty to keep it' ), 'edit: the key is not shown, empty keeps it' );
unset( $_GET['iw_edit'] );
$r = insightweb_custom_handle( 'edit', 'demo-service', array( 'label' => 'Renamed', 'type' => 'key', 'value' => '', 'icon' => 'key', 'test_url' => 'https://api.example/ping' ) );
t( 'saved' === $r && $SECRET === insightweb_key( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' ) && 'Renamed' === insightweb_custom_all()['demo-service']['label'], 'edit: saved, key kept, id kept' );
t( 0 === strpos( insightweb_custom_handle( 'edit', 'nope', array( 'label' => 'x', 'type' => 'key', 'icon' => 'key' ) ), 'error:' ), 'edit: an unknown integration is refused' );

/* Test (no real network). */
$GLOBALS['HTTP']['code'] = 200;
$st = insightweb_key_test( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' );
t( $st['ok'] && 'https://api.example/ping' === end( $GLOBALS['HTTP']['seen'] )[0], 'Test: one request to the test address' );

/* Remove. */
t( 'removed' === insightweb_custom_handle( 'remove', 'demo-service', array() ), 'remove: done' );
$html = $panel();
t( false === strpos( $html, 'Renamed' ) && '' === insightweb_key( 'INSIGHTWEB_CUSTOM_DEMO_SERVICE' ), 'remove: gone from Connections and Keys, key deleted' );
t( 0 === strpos( insightweb_custom_handle( 'remove', 'demo-service', array() ), 'error:' ), 'remove again: says it is unknown' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
