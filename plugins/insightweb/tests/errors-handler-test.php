<?php
/**
 * Plain-PHP unit tests for unified integration error handler (includes/integrations/errors.php).
 */

define( 'ABSPATH', __DIR__ . '/../' );

$GLOBALS['_iw_opts']      = array();
$GLOBALS['_iw_autoload']  = array();
$GLOBALS['_iw_scheduled'] = array();

function sanitize_key( $k ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) );
}
function get_option( $k, $default = false ) {
	return array_key_exists( $k, $GLOBALS['_iw_opts'] ) ? $GLOBALS['_iw_opts'][ $k ] : $default;
}
function update_option( $k, $v, $autoload = null ) {
	$GLOBALS['_iw_opts'][ $k ]     = $v;
	$GLOBALS['_iw_autoload'][ $k ] = $autoload;
	return true;
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_html__( $s ) {
	return esc_html( $s );
}
function __( $s ) {
	return (string) $s;
}
function esc_url( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function insightweb_si_url( $tab ) {
	return 'https://example.test/wp-admin/admin.php?page=insightweb&tab=' . $tab;
}

require_once __DIR__ . '/../includes/integrations/errors.php';

$passed = 0;
$failed = 0;
function err_ok( bool $cond, string $label ): void {
	global $passed, $failed;
	if ( $cond ) {
		echo "ok   {$label}\n";
		++$passed;
	} else {
		echo "FAIL {$label}\n";
		++$failed;
	}
}

err_ok( 3600 === insightweb_backoff_delay( -2 ), 'negative failures clamp to 1h' );
err_ok( 3600 === insightweb_backoff_delay( 0 ), '0 failures => 1h' );
err_ok( 10800 === insightweb_backoff_delay( 1 ), '1 failure => 3h' );
err_ok( 21600 === insightweb_backoff_delay( 2 ), '2 failures => 6h' );
err_ok( 43200 === insightweb_backoff_delay( 3 ), '3 failures => 12h' );
err_ok( 86400 === insightweb_backoff_delay( 9 ), 'high failures cap at 24h' );

$html = insightweb_integration_error( 'Clarity!', '401', '<script>alert(1)</script>' );
err_ok( false !== strpos( $html, 'role="alert"' ), 'error card includes role=alert' );
err_ok( false !== strpos( $html, 'tab=settings#iw-conn' ), '401 links to real Connections tab URL' );
err_ok( false === strpos( $html, 'page=insightweb-settings' ), 'does not use wrong insightweb-settings URL' );
err_ok( false === ( $GLOBALS['_iw_autoload'][ INSIGHTWEB_OPT_CONN_STATUS ] ?? true ), 'status option is non-autoloaded' );

$st = insightweb_get_connection_status( 'clarity' );
err_ok( is_array( $st ) && 1 === (int) $st['failures'] && 3600 === (int) $st['retry_in'], 'first error records failures=1 and retry_in=3600' );

insightweb_integration_error( 'clarity', '429', 'Rate limited' );
$st2 = insightweb_get_connection_status( 'clarity' );
err_ok( is_array( $st2 ) && 2 === (int) $st2['failures'] && 10800 === (int) $st2['retry_in'], 'second error increments failures=2 and retry_in=10800' );

$xss = insightweb_format_error_message( 'bing', '500', '<script>bad()</script>' );
err_ok( false === strpos( $xss, '<script>' ), 'unknown error message is HTML-escaped' );

insightweb_reset_error_count( 'clarity' );
err_ok( null === insightweb_get_connection_status( 'clarity' ), 'reset clears stored status and failure count' );

echo "\nTotal: {$passed} passed, {$failed} failed\n";
exit( $failed > 0 ? 1 : 0 );
