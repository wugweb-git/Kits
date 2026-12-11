<?php
/**
 * Tests (no WordPress, no network) for what a Bing refusal says about the account (includes/integrations/bing.php).
 * On NotAuthorized, GetUserSites is asked once and the words say which sites the account holds and whether this site is
 * one of them. Live fact (owner, 12 Dec 2026): the account lists https://wugweb.com/ only, so test.wugweb.com is not in it.
 *
 * Usage: php plugins/insightweb/tests/bing-account-words-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
class WP_Error {
	public $c;
	public $m;
	public function __construct( $c = '', $m = '' ) { $this->c = $c; $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function insightweb_si_key() { return 'TESTKEY-0123456789'; }
function home_url() { return 'https://test.wugweb.com/'; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
$GLOBALS['calls']  = array();
$GLOBALS['method'] = array( 'GetQueryStats' => array( 'code' => 400, 'body' => json_encode( array( 'Message' => 'NotAuthorized' ) ) ) );
$GLOBALS['sites']  = array( 'code' => 200, 'body' => json_encode( array( 'd' => array( array( 'Url' => 'https://wugweb.com/', 'IsVerified' => true ) ) ) ) );
function wp_remote_get( $url, $args = array() ) {
	$name = strtok( substr( $url, strpos( $url, 'json/' ) + 5 ), '?' );
	$GLOBALS['calls'][] = $name;
	if ( 'GetUserSites' === $name ) {
		return $GLOBALS['sites'];
	}
	return $GLOBALS['method'][ $name ];
}
require dirname( __DIR__ ) . '/includes/integrations/bing.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// Hosts from a site URL, and from GetUserSites' answer (an object with a Url, or a plain string).
chk( 'wugweb.com' === insightweb_si_bing_host( 'https://wugweb.com/' ), 'a site URL gives its host' );
chk( 'wugweb.com' === insightweb_si_bing_host( 'WUGWEB.com' ), 'a bare host is lower-cased and needs no scheme' );
chk( '' === insightweb_si_bing_host( '' ), 'an empty URL gives no host' );
chk( array( 'wugweb.com' ) === insightweb_si_bing_hosts_of( array( array( 'Url' => 'https://wugweb.com/', 'IsVerified' => true ) ) ), 'GetUserSites answer: the Url of each site' );
chk( array( 'a.com', 'b.com' ) === insightweb_si_bing_hosts_of( array( 'https://a.com/', array( 'Url' => 'https://b.com/' ), 'https://a.com/' ) ), 'plain strings too; a repeated site is listed once' );

// The words, given the account's sites and this site's host.
chk( 'This Bing account has: wugweb.com. This site (test.wugweb.com) is not in it; add and verify it in Bing Webmaster Tools, or this read stays off.' === insightweb_si_bing_account_words( array( 'wugweb.com' ), 'test.wugweb.com' ), 'a site not in the account: the sites it has, and what to do' );
chk( 'This Bing account has no sites. This site (test.wugweb.com) is not in it; add and verify it in Bing Webmaster Tools, or this read stays off.' === insightweb_si_bing_account_words( array(), 'test.wugweb.com' ), 'an account with no sites says so' );
chk( false !== strpos( insightweb_si_bing_account_words( array( 'wugweb.com' ), 'wugweb.com' ), 'is in it, but Bing refused this read' ), 'this site is in the account: the words say the read was refused, not that the site is missing' );

// The refusal: one GetUserSites call, the words in the error, and the key never shown.
$GLOBALS['calls'] = array();
$r = insightweb_si_bing_call( 'GetQueryStats' );
chk( is_wp_error( $r ) && 'This Bing account has: wugweb.com. This site (test.wugweb.com) is not in it; add and verify it in Bing Webmaster Tools, or this read stays off.' === $r->get_error_message(), 'a NotAuthorized read says the account\'s sites and that this site is not one of them' );
chk( 1 === count( array_keys( $GLOBALS['calls'], 'GetUserSites', true ) ), 'GetUserSites is asked once per refusal' );
chk( is_wp_error( $r ) && false === strpos( $r->get_error_message(), 'TESTKEY' ), 'the key is not in the message' );

// When GetUserSites cannot answer, the refusal keeps the plain wording.
$GLOBALS['sites'] = array( 'code' => 400, 'body' => json_encode( array( 'Message' => 'NotAuthorized' ) ) );
$r = insightweb_si_bing_call( 'GetQueryStats' );
chk( is_wp_error( $r ) && 'Bing refused the API key. Check the key in Bing Webmaster Tools and that this site is verified there.' === $r->get_error_message(), 'if the account cannot be read, the plain refusal wording is kept' );

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
