<?php
/**
 * Tests (no WordPress) for the server-log line of a caught error (includes/db/run-log.php, insightweb_si_exception_log):
 *
 * 1. A key passed as an argument to a function on the trace never appears in the log line.
 * 2. A key in the error's own message is removed.
 * 3. The line names the class and the place, and each trace frame gives file, line and function only.
 *
 * Usage: php plugins/insightweb/tests/run-log-trace-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function insightweb_key_registry() { return array( array( 'id' => 'demo_key' ) ); }
function insightweb_key( $id ) { return 'demo_key' === $id ? 'SECRET-KEY-123' : ''; }
require_once dirname( __DIR__ ) . '/includes/db/run-log.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

function fetch_remote( $key, $url ) {
	throw new RuntimeException( 'Request to https://site.test/x?token=abc&api=SECRET-KEY-123 failed' );
}
function job( $key ) {
	return fetch_remote( $key, 'https://site.test/x?k=' . $key );
}

try {
	job( 'SECRET-KEY-123' );
} catch ( Throwable $e ) {
	$line = insightweb_si_exception_log( 'demo', $e );
	t( false === strpos( $line, 'SECRET-KEY-123' ), '1: the key passed as an argument never appears in the log line' );
	t( false === strpos( $line, 'token=abc' ) && false !== strpos( $line, 'token=' ), '2: a query value in the message is removed, the name kept' );
	t( 0 === strpos( $line, 'InsightWeb demo: RuntimeException: ' ), '3: the line starts with the source and the class' );
	t( false !== strpos( $line, ' in ' . __FILE__ . ':' ) || false !== strpos( $line, basename( __FILE__ ) . ':' ), '3: the place of the error is named' );
	t( false !== strpos( $line, 'fetch_remote()' ) && false !== strpos( $line, 'job()' ), '3: each trace frame names its function' );
	t( 0 === preg_match( "/\\(\\s*'|\\(\\s*\\d/", $line ), '3: no argument values are printed' );
}

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
