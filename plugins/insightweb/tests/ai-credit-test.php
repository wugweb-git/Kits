<?php
/**
 * Tests (no WordPress) for the AI address's refusal for lack of credit (includes/integrations/ai.php), branch iw/key-openrouter-card:
 *
 * 1. A 402 from an OpenRouter address says to add credit at openrouter.ai, Credits, and that the key is fine.
 * 2. A 402 from another address says to add credit to the account that owns the key (no provider named).
 * 3. Other failures keep the plain "did not answer (HTTP n)" message, and a success returns the text.
 *
 * Usage: php plugins/insightweb/tests/ai-credit-test.php
 *
 * @package insightweb
 */

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- stands in for WordPress's own.
}

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );

function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_http_validate_url( $u ) { return (bool) filter_var( $u, FILTER_VALIDATE_URL ); }
function insightweb_key_scrub( string $m, string $v ): string { return str_replace( $v, '…', $m ); }
function insightweb_key( string $id ): string { return $GLOBALS['K'][ $id ] ?? ''; }
class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_remote_post( $url, $args = array() ) { $GLOBALS['POSTED'][] = $url; return $GLOBALS['REPLY']; }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }

$GLOBALS['K'] = array();
$GLOBALS['POSTED'] = array();
require_once INSIGHTWEB_DIR . 'includes/integrations/ai.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
function ask( $url, $reply ) {
	$GLOBALS['K'] = array( 'INSIGHTWEB_AI_URL' => $url, 'INSIGHTWEB_AI_MODEL' => 'm', 'INSIGHTWEB_AI_KEY' => 'stub-ai-key' );
	$GLOBALS['REPLY'] = $reply;
	return insightweb_ai_generate_text( 'hello' );
}

// 1. OpenRouter.
$r = ask( 'https://openrouter.ai/api/v1', array( 'code' => 402, 'body' => '{"error":{"message":"Insufficient credits"}}' ) );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'No credit on this account' ) && false !== strpos( $r->get_error_message(), 'openrouter.ai' ) && false !== strpos( $r->get_error_message(), 'Credits' ) && false === strpos( $r->get_error_message(), 'key is fine' ), '1: OpenRouter 402 says there is no credit on this account and where to add it, without claiming the key is fine' );
t( is_wp_error( $r ) && false === strpos( $r->get_error_message(), 'stub-ai-key' ), '1: the key is not echoed' );

// 2. Another address.
$r = ask( 'https://ai.example.com/v1', array( 'code' => 402, 'body' => '{}' ) );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'No credit on this account' ) && false === strpos( $r->get_error_message(), 'key is fine' ) && false === strpos( $r->get_error_message(), 'openrouter' ), '2: another provider 402 says to add credit to the account, without naming OpenRouter' );

// 3. Other failures and success.
$r = ask( 'https://ai.example.com/v1', array( 'code' => 500, 'body' => '' ) );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'HTTP 500' ), '3: other failures keep the plain message' );
$r = ask( 'https://ai.example.com/v1', array( 'code' => 200, 'body' => '{"choices":[{"message":{"content":"Hi"}}]}' ) );
t( 'Hi' === $r, '3: a 200 returns the text' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
