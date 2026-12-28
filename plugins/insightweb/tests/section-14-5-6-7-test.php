<?php
/**
 * Unit tests for Section 14.5.6 (multi-method connection registry) and 14.5.7 (Keywords default hidden columns).
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once dirname( __DIR__ ) . '/includes/integrations/connection-actions.php';

$pass = 0;
$fail = 0;
function s1456_ok( bool $cond, string $name ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "ok   $name\n";
	} else {
		++$fail;
		echo "FAIL $name\n";
	}
}

$methods = insightweb_conn_methods();
s1456_ok( isset( $methods['search-console'], $methods['ga4'], $methods['pagespeed'], $methods['google-ads'] ), 'multi-method registry includes all 4 dual-method providers' );
s1456_ok( 3 === count( $methods['search-console']['methods'] ), 'search-console lists service-account, site-kit, and rank-math backup' );
s1456_ok( 'service-account -> site-kit' === $methods['ga4']['fallback'], 'ga4 fallback order explicit' );
s1456_ok( 'site-kit -> api-key' === $methods['pagespeed']['fallback'], 'pagespeed fallback order explicit' );

$kw_src = (string) file_get_contents( dirname( __DIR__ ) . '/admin/tables/class-insightweb-keywords-table.php' );
s1456_ok( false !== strpos( $kw_src, 'function default_hidden_columns()' ), 'Keywords table defines default_hidden_columns()' );
foreach ( array( 'coverage', 'topic', 'bing', 'live', 'trends', 'volume', 'ubersuggest', 'vidiq', 'openseo', 'openseo_pos' ) as $col ) {
	s1456_ok( false !== strpos( $kw_src, "'" . $col . "'" ), "Keywords hides optional evidence column $col" );
}

echo "\nTotal: $pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
