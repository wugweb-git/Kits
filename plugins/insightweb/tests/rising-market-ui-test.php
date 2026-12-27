<?php
/**
 * Unit tests for Bug 27 Rising/Trending market selector sanitizer & option override.
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter() {}
}
$GLOBALS['rm_filters'] = array();
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $h, $v = null ) {
		return isset( $GLOBALS['rm_filters'][ $h ] ) ? $GLOBALS['rm_filters'][ $h ]( $v ) : $v;
	}
}
if ( ! function_exists( 'get_locale' ) ) {
	function get_locale() {
		return 'en_US';
	}
}
if ( ! function_exists( 'wp_timezone_string' ) ) {
	function wp_timezone_string() {
		return 'UTC';
	}
}
$GLOBALS['rm_opts'] = array();
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $k, $default = false ) {
		return $GLOBALS['rm_opts'][ $k ] ?? $default;
	}
}

require_once dirname( __DIR__ ) . '/includes/functions/rising.php';

$pass = 0;
$fail = 0;
function rm_ok( bool $cond, string $name ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "ok   $name\n";
	} else {
		++$fail;
		echo "FAIL $name\n";
	}
}

$s1 = insightweb_si_rising_market_sanitize( array( 'country' => 'in', 'language' => 'EN' ) );
rm_ok( 'IN' === $s1['country'] && 'en' === $s1['language'] && 'en-IN' === $s1['hl'] && 'IN:en' === $s1['ceid'], 'sanitizer normalizes country/language and derives hl & ceid' );

$s2 = insightweb_si_rising_market_sanitize( array( 'country' => 'us-ca', 'language' => 'es' ) );
rm_ok( 'US-CA' === $s2['country'] && 'es-US' === $s2['hl'] && 'US:es' === $s2['ceid'], 'sanitizer supports region suffix like US-CA' );

$s3 = insightweb_si_rising_market_sanitize( array( 'country' => '123', 'language' => 'bad!' ) );
rm_ok( array() === $s3, 'sanitizer rejects invalid country and language values' );

$def = insightweb_si_rising_market();
rm_ok( 'US' === $def['country'] && 'en' === $def['language'], 'defaults to site locale en_US' );

$GLOBALS['rm_opts'][ INSIGHTWEB_SI_RISING_MARKET_OPT ] = array( 'country' => 'GB', 'language' => 'en' );
$opt = insightweb_si_rising_market();
rm_ok( 'GB' === $opt['country'] && 'en-GB' === $opt['hl'] && 'GB:en' === $opt['ceid'], 'saved option overrides site locale default' );

$GLOBALS['rm_filters']['insightweb_si_rising_market'] = fn() => array( 'country' => 'de' );
$flt = insightweb_si_rising_market();
rm_ok( 'DE' === $flt['country'], 'filter still overrides saved option' );

echo "\nTotal: $pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
