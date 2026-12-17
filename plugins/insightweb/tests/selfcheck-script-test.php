<?php
/**
 * Test (no WordPress): the WebMCP script address the Server self-check takes from the home page. Same host and port as the
 * site: fetched as before ('same', so local and intranet sites keep working); any other host: fetched with the safe
 * function ('safe'); not http or https: not fetched ('skip'). A relative or protocol-relative address is resolved against
 * the home address first.
 *
 * Usage: php plugins/insightweb/tests/selfcheck-script-test.php
 *
 * @package insightweb
 */

define( 'ABSPATH', '/' );
const INSIGHTWEB_SI_CRON_DAILY = 'x';
function add_action() {}
function add_filter() {}
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
require_once dirname( __DIR__ ) . '/includes/core/selfcheck.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$home = 'https://example.test';
$cases = array(
	array( 'https://example.test/wp-content/webmcp.js', 'same', 'same host' ),
	array( 'https://EXAMPLE.test/a/webmcp.js', 'same', 'same host, other letter case' ),
	array( 'https://example.test:8443/webmcp.js', 'safe', 'same host, other port' ),
	array( 'https://cdn.other.test/webmcp.js', 'safe', 'other host' ),
	array( 'http://192.168.1.5/webmcp.js', 'safe', 'private IP on another host' ),
	array( 'http://127.0.0.1:8080/webmcp.js', 'safe', 'loopback on another host' ),
	array( '/wp-content/webmcp.js', 'same', 'root-relative path' ),
	array( 'js/webmcp.js', 'same', 'relative path' ),
	array( '//example.test/webmcp.js', 'same', '//host/path, the site\'s host' ),
	array( '//cdn.other.test/webmcp.js', 'safe', '//host/path, another host' ),
	array( 'javascript:alert(1)', 'skip', 'javascript: address' ),
	array( 'data:text/javascript,registerTool', 'skip', 'data: address' ),
	array( 'ftp://example.test/webmcp.js', 'skip', 'ftp: address' ),
	array( '', 'skip', 'empty address' ),
);
foreach ( $cases as $c ) {
	t( $c[1] === insightweb_si_chk_script_mode( $c[0], $home ), $c[2] . ' → ' . $c[1] );
}
t( 'https://example.test/wp-content/webmcp.js' === insightweb_si_chk_script_url( '/wp-content/webmcp.js', $home ), 'a root-relative address resolves against the home address' );
t( 'https://example.test/js/webmcp.js' === insightweb_si_chk_script_url( 'js/webmcp.js', $home ), 'a relative address resolves against the home address' );
t( 'https://cdn.other.test/webmcp.js' === insightweb_si_chk_script_url( '//cdn.other.test/webmcp.js', $home ), '//host/path takes the home scheme' );
t( 'same' === insightweb_si_chk_script_mode( 'http://localhost:8888/webmcp.js', 'http://localhost:8888' ), 'a local site with a non-standard port keeps working (same host and port)' );
t( 'safe' === insightweb_si_chk_script_mode( 'http://localhost:9999/webmcp.js', 'http://localhost:8888' ), 'the same local host on another port is not trusted' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
