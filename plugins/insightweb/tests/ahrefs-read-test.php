<?php
/**
 * Tests (no WordPress, no network) for the Ahrefs read (includes/integrations/ahrefs-read.php). Every HTTP reply is a recorded
 * fixture in tests/fixtures/ahrefs/, shaped from Ahrefs' documented output schema; no live call is made.
 *
 * Usage: php plugins/insightweb/tests/ahrefs-read-test.php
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
$GLOBALS['NOW']   = 1765411200;
$GLOBALS['T']     = array(); // 11 Dec 2026, 00:00 UTC.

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
	return (string) file_get_contents( __DIR__ . '/fixtures/ahrefs/' . $name );
}

require_once INSIGHTWEB_DIR . 'includes/integrations/ahrefs-read.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
function reset_state( string $key = 'stub-ahrefs-key' ): void {
	$GLOBALS['O']     = array();
	$GLOBALS['K']     = array( 'INSIGHTWEB_AHREFS_KEY' => $key );
	$GLOBALS['CALLS'] = array();
	$GLOBALS['REPLY'] = array( 'code' => 200, 'body' => fixture( 'domain-rating-200.json' ) );
}
function pass_key(): void { do_action( 'insightweb_key_test_passed', 'INSIGHTWEB_AHREFS_KEY' ); }

// 1. Parsing the recorded replies.
$p = insightweb_ahrefs_parse_dr( fixture( 'domain-rating-200.json' ) );
t( is_array( $p ) && 71.0 === $p['dr'] && 1234 === $p['rank'], '1: a recorded 200 reply gives the domain rating and the rank' );
$p = insightweb_ahrefs_parse_dr( fixture( 'domain-rating-null-rank.json' ) );
t( is_array( $p ) && 12.0 === $p['dr'] && null === $p['rank'], '2: a null rank is kept as null, the rating still read' );
$p = insightweb_ahrefs_parse_dr( fixture( 'no-domain-rating.json' ) );
t( is_wp_error( $p ), '3: a reply with no domain rating is an error, not a zero' );

// 4. Off until a key is saved.
reset_state( '' );
$GLOBALS['K']['INSIGHTWEB_AHREFS_KEY'] = '';
$r = insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && empty( $GLOBALS['CALLS'] ), '4: no key saved: refused, nothing sent' );

// 5. Off until the key passes its test.
reset_state();
$r = insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'Check' ) && empty( $GLOBALS['CALLS'] ), '5: a saved key that has not passed its test: refused, nothing sent' );
t( false === insightweb_ahrefs_verified(), '5: not verified before a pass' );

// 6. On after a pass: one request, to the documented endpoint, with the key in the header only.
reset_state();
pass_key();
t( insightweb_ahrefs_verified(), '6: a pass records the verified key' );
$r = insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
$c = $GLOBALS['CALLS'][0] ?? array( '', array() );
t( is_array( $r ) && 71.0 === $r['dr'] && 1234 === $r['rank'], '6: a read after a pass returns the domain rating' );
t( 1 === count( $GLOBALS['CALLS'] ) && 0 === strpos( $c[0], 'https://api.ahrefs.com/v3/site-explorer/domain-rating?' ), '6: one request, to the documented endpoint' );
t( false !== strpos( $c[0], 'target=example.com' ) && false !== strpos( $c[0], 'date=2026-12-11' ), '6: the target and the date are in the query, encoded once' );
t( false === strpos( $c[0], 'stub-ahrefs-key' ) && 'Bearer stub-ahrefs-key' === ( $c[1]['headers']['Authorization'] ?? '' ), '6: the key goes in the Authorization header, never the URL' );

// 7. The ledger and the last read.
t( 50 === insightweb_ahrefs_used( $GLOBALS['NOW'] ), '7: a read counts 50 units (Ahrefs\' minimum per call)' );
t( 'example.com' === ( $GLOBALS['O']['insightweb_ahrefs_last']['domain'] ?? '' ) && 50 === ( $GLOBALS['O']['insightweb_ahrefs_last']['units'] ?? 0 ), '7: the last read is kept with its domain and units' );

// 8. The monthly cap: 100 units means two reads; a third is refused before any request.
reset_state();
pass_key();
update_option( 'insightweb_ahrefs_cap', 100, false );
insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
$n = count( $GLOBALS['CALLS'] );
$r = insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
t( 2 === $n && is_wp_error( $r ) && 2 === count( $GLOBALS['CALLS'] ), '8: the cap stops the third read before any request' );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'cap' ) && false !== strpos( $r->get_error_message(), '100' ), '8: the refusal says the cap is reached and gives the figure' );

// 9. A request that fails still counts, and the reply does not echo the key.
reset_state();
pass_key();
$GLOBALS['REPLY'] = array( 'code' => 401, 'body' => '{"error":"Unauthorized"}' );
$r = insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && 50 === insightweb_ahrefs_used( $GLOBALS['NOW'] ), '9: a 401 is refused and still counts the 50 units sent' );
t( is_wp_error( $r ) && false === strpos( $r->get_error_message(), 'stub-ahrefs-key' ) && false !== strpos( $r->get_error_message(), 'Check' ), '9: the 401 says to check the key, and the key is not echoed' );
$GLOBALS['REPLY'] = array( 'code' => 403, 'body' => '{"error":"Forbidden"}' );
$r = insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'plan' ), '9: a 403 says the plan has no API access' );

// 10. A changed key is off again until it passes its test.
reset_state();
pass_key();
$GLOBALS['K']['INSIGHTWEB_AHREFS_KEY'] = 'another-key';
$GLOBALS['CALLS'] = array();
$r = insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
t( is_wp_error( $r ) && empty( $GLOBALS['CALLS'] ) && false === insightweb_ahrefs_verified(), '10: a changed key is off until it passes its test again' );

// 11. Only the Ahrefs key's pass counts.
reset_state();
do_action( 'insightweb_key_test_passed', 'INSIGHTWEB_PSI_KEY' );
t( false === insightweb_ahrefs_verified(), '11: another key passing does not turn Ahrefs on' );

// 12. A new month starts the cap again.
reset_state();
pass_key();
$GLOBALS['O']['insightweb_ahrefs_ledger'] = array( 'month' => '2026-11', 'units' => 100 );
update_option( 'insightweb_ahrefs_cap', 100, false );
t( 0 === insightweb_ahrefs_used( $GLOBALS['NOW'] ), '12: units from last month do not count this month' );
$r = insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
t( is_array( $r ), '12: a read is allowed in the new month' );

// 13. The card: off states and the last read.
reset_state();
$html = insightweb_ahrefs_card_html( $GLOBALS['NOW'] );
t( false !== strpos( $html, 'Off until the key passes its test' ) && false === strpos( $html, 'Read domain rating now' ), '13: the card says the read is off, and offers no button' );
pass_key();
$html = insightweb_ahrefs_card_html( $GLOBALS['NOW'] );
t( false !== strpos( $html, 'Read domain rating now' ) && false !== strpos( $html, '0 of 100 API units' ), '13: once verified, the card offers the read and shows the units against the cap' );
insightweb_ahrefs_read_now( 'example.com', '2026-12-11', $GLOBALS['NOW'] );
$html = insightweb_ahrefs_card_html( $GLOBALS['NOW'] );
t( false !== strpos( $html, 'domain rating 71' ) && false !== strpos( $html, '50 of 100 API units' ), '13: the card shows the last read and the units used' );
t( false === strpos( $html, 'stub-ahrefs-key' ), '13: the card never shows the key' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
