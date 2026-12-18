<?php
/**
 * Tests (no WordPress, no network) for the Semrush read (includes/integrations/semrush-read.php). Every HTTP reply is a fixture in
 * tests/fixtures/semrush/, shaped from Semrush's v4 Domain Analytics documentation (the Monthly Domain Summaries sample). These are
 * not live replies: the first live read is the check of the reply's shape.
 *
 * Usage: php plugins/insightweb/tests/semrush-read-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['O']     = array();
$GLOBALS['K']     = array();
$GLOBALS['HOOKS'] = array();
$GLOBALS['CALLS'] = array();
$GLOBALS['REPLY'] = null;
$GLOBALS['NOW']   = 1796947200; // 11 Dec 2026, 00:00 UTC.
$GLOBALS['T']     = array();

function __( $s ) { return $s; }
function esc_html( $s ) { return $s; }
function esc_attr( $s ) { return $s; }
function esc_html__( $s, $d = '' ) { return $s; }
function sanitize_text_field( $s ) { return $s; }
function wp_unslash( $s ) { return $s; }
function wp_verify_nonce( $n, $a ) { return true; }
function wp_die( ...$a ) {}
function wp_safe_redirect( $u ) {}
function wp_get_referer() { return false; }
function wp_salt( $scheme = 'auth' ) { return 'salt-' . $scheme; }
function current_user_can( $cap ) { return true; }
function get_current_user_id() { return 1; }
function admin_url( $p = '' ) { return 'https://site.example/wp-admin/' . $p; }
function esc_url( $u ) { return $u; }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $e = true ) { return '<input type="hidden" name="' . $n . '" value="x">'; }
function get_transient( $k ) { return $GLOBALS['T'][ $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['T'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['T'][ $k ] ); return true; }
function home_url( $p = '' ) { return 'https://example.com' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['O'] ) ? $GLOBALS['O'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['O'][ $k ] = $v; return true; }
function insightweb_key( string $id ): string { return $GLOBALS['K'][ $id ] ?? ''; }
function insightweb_key_scrub( string $m, string $v ): string { return '' === $v ? $m : str_replace( $v, '…', $m ); }
function add_action( $hook, $cb, $p = 10, $n = 1 ) { $GLOBALS['HOOKS'][ $hook ][] = $cb; }
function do_action( $hook, ...$args ) { foreach ( $GLOBALS['HOOKS'][ $hook ] ?? array() as $cb ) { $cb( ...$args ); } }
class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_remote_get( $url, $args = array() ) { $GLOBALS['CALLS'][] = array( $url, $args ); return $GLOBALS['REPLY']; }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }

function fixture( string $name ): string {
	return (string) file_get_contents( __DIR__ . '/fixtures/semrush/' . $name );
}

require_once INSIGHTWEB_DIR . 'includes/integrations/semrush-read.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
function reset_state( string $key = 'stub-semrush-key' ): void {
	$GLOBALS['O']     = array();
	$GLOBALS['K']     = array( 'INSIGHTWEB_SEMRUSH_KEY' => $key );
	$GLOBALS['CALLS'] = array();
	$GLOBALS['REPLY'] = array( 'code' => 200, 'body' => fixture( 'summary-200.json' ) );
}
function pass_key(): void { do_action( 'insightweb_key_test_passed', 'INSIGHTWEB_SEMRUSH_KEY' ); }

reset_state();
t( ! insightweb_semrush_verified(), '1: a saved key that has not passed its test is not verified' );
$r = insightweb_semrush_read_now( 'example.com', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && 0 === count( $GLOBALS['CALLS'] ), '1: an unverified key sends nothing' );
t( 0 === insightweb_semrush_used( $GLOBALS['NOW'] ), '1: a refused read spends no units' );

pass_key();
t( insightweb_semrush_verified(), '2: after the key passes its test, the read is on' );
t( false === strpos( (string) $GLOBALS['O']['insightweb_semrush_verified'], 'stub-semrush-key' ), '2: the stored fingerprint is not the key' );
$GLOBALS['K']['INSIGHTWEB_SEMRUSH_KEY'] = 'stub-semrush-key-2';
t( ! insightweb_semrush_verified(), '3: a changed key is off again until it passes' );
$GLOBALS['K']['INSIGHTWEB_SEMRUSH_KEY'] = 'stub-semrush-key';
t( insightweb_semrush_verified(), '3: the same key again is on again' );
do_action( 'insightweb_key_test_passed', 'INSIGHTWEB_AHREFS_KEY' );
t( insightweb_semrush_verified(), '3: another key passing its test does not change this one' );

t( insightweb_semrush_can_spend( 0, 100 ) && insightweb_semrush_can_spend( 90, 100 ) && ! insightweb_semrush_can_spend( 91, 100 ), '4: one request (10 units) fits while the total stays within the cap' );
t( 100 === insightweb_semrush_cap(), '4: the default cap is 100 units a month' );
$GLOBALS['O']['insightweb_semrush_ledger'] = array( 'month' => '2026-11', 'units' => 90 );
t( 0 === insightweb_semrush_used( $GLOBALS['NOW'] ), '4: a ledger from another month counts as none' );

reset_state();
pass_key();
$r = insightweb_semrush_read_now( 'example.com', $GLOBALS['NOW'] );
t( is_array( $r ) && 1250000 === $r['traffic'] && 84210 === $r['keywords'] && 10 === $r['units'], '5: a verified read returns the traffic, keywords and units' );
$url = $GLOBALS['CALLS'][0][0] ?? '';
t( 0 === strpos( $url, 'https://api.semrush.com/apis/v4/domain-analytics/v1/domain-summaries/monthly?' ), '5: the read uses the v4 Monthly Domain Summaries endpoint' );
t( false !== strpos( $url, 'url=example.com' ) && false !== strpos( $url, 'scope=domain' ) && false !== strpos( $url, 'country=us' ) && false !== strpos( $url, 'device_type=desktop' ), '5: the URL carries the host and the required parameters' );
t( false === strpos( $url, 'stub-semrush-key' ) && false === strpos( $url, 'key=' ), '5: the key is not in the URL' );
t( 'Apikey stub-semrush-key' === ( $GLOBALS['CALLS'][0][1]['headers']['Authorization'] ?? '' ), '5: the key is sent in the Authorization header as Apikey' );
t( 10 === ( $GLOBALS['O']['insightweb_semrush_ledger']['units'] ?? 0 ), '5: the request counts 10 units' );
t( false !== strpos( (string) $GLOBALS['O']['insightweb_semrush_last']['date'], '2026-12-11' ), '5: the last read is dated' );

reset_state();
pass_key();
$GLOBALS['REPLY'] = array( 'code' => 200, 'body' => fixture( 'summary-object-200.json' ) );
$r = insightweb_semrush_read_now( 'example.com', $GLOBALS['NOW'] );
t( is_array( $r ) && 980 === $r['traffic'] && 41 === $r['keywords'], '6: a reply whose data is one object (not a list) is read too' );

reset_state();
pass_key();
$GLOBALS['REPLY'] = array( 'code' => 200, 'body' => fixture( 'summary-no-traffic.json' ) );
$r = insightweb_semrush_read_now( 'example.com', $GLOBALS['NOW'] );
t( is_wp_error( $r ), '7: a reply with no traffic figure is an error, never a zero' );
t( 10 === ( $GLOBALS['O']['insightweb_semrush_ledger']['units'] ?? 0 ), '7: the request that was sent still counts' );
t( ! isset( $GLOBALS['O']['insightweb_semrush_last'] ), '7: the last read is not written' );

reset_state();
pass_key();
$GLOBALS['REPLY'] = array( 'code' => 401, 'body' => '{"message":"Unauthorized"}' );
$r = insightweb_semrush_read_now( 'example.com', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), '401' ), '8: a 401 says the key was refused' );
$GLOBALS['REPLY'] = array( 'code' => 403, 'body' => '' );
$r = insightweb_semrush_read_now( 'example.com', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), '403' ), '8: a 403 says the plan or units have no access' );
$GLOBALS['REPLY'] = array( 'code' => 429, 'body' => '' );
$r = insightweb_semrush_read_now( 'example.com', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), '429' ), '8: a 429 says the key is rate limited' );
$GLOBALS['REPLY'] = array( 'code' => 500, 'body' => '' );
$r = insightweb_semrush_read_now( 'example.com', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'answered 500' ), '8: any other status is shown as Semrush answering it' );

reset_state();
pass_key();
$GLOBALS['O']['insightweb_semrush_ledger'] = array( 'month' => '2026-12', 'units' => 100 );
$r = insightweb_semrush_read_now( 'example.com', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && 0 === count( $GLOBALS['CALLS'] ), '9: at the cap, the read is refused with nothing sent' );
t( 100 === ( $GLOBALS['O']['insightweb_semrush_ledger']['units'] ?? 0 ), '9: a refused read does not add units' );

reset_state();
pass_key();
$GLOBALS['O']['insightweb_semrush_ledger'] = array( 'month' => '2026-12', 'units' => 0 );
$html = insightweb_semrush_card_html( $GLOBALS['NOW'] );
t( false !== strpos( $html, 'One domain summary a month' ) || false !== strpos( $html, 'one monthly domain summary per press' ), '10: the card says what one press does' );
t( false !== strpos( $html, 'Read now' ) && false !== strpos( $html, '0 of 100 API units' ), '10: once verified, the card offers the read and the units against the cap' );
insightweb_semrush_read_now( 'example.com', $GLOBALS['NOW'] );
$html = insightweb_semrush_card_html( $GLOBALS['NOW'] );
t( false !== strpos( $html, '1,250,000 organic visits' ) && false !== strpos( $html, '10 of 100 API units' ), '10: the card shows the last read and the units used' );
t( false === strpos( $html, 'stub-semrush-key' ), '10: the card never shows the key' );

reset_state( '' );
$html = insightweb_semrush_card_html( $GLOBALS['NOW'] );
t( false !== strpos( $html, 'Off: save the Semrush key first' ), '10: with no key saved, the card says so and offers no button' );
t( false === strpos( $html, 'Read now' ), '10: no button without a key' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
