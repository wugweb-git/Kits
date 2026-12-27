<?php
/**
 * Runtime unit tests for O9 Phase 3b recheck verdict (insightweb_index_recheck_verdict)
 * and B11 GSC brandedClassification helpers (insightweb_si_gsc_shape_branded, insightweb_si_gsc_sa_branded_query).
 *
 * Usage: php plugins/insightweb/tests/o9-b11-verdict-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- CLI test with minimal WordPress stubs.
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );

class WP_Error {
	public string $code;
	public string $message;
	public function __construct( string $c = '', string $m = '' ) { $this->code = $c; $this->message = $m; }
	public function get_error_message(): string { return $this->message; }
}
function is_wp_error( $v ): bool { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function add_filter( $h, $cb, $p = 10, $a = 1 ) {}
function add_action( $h, $cb, $p = 10, $a = 1 ) {}
function apply_filters( $h, $v ) { return $v; }

require_once dirname( __DIR__ ) . '/includes/functions/index-queue.php';
require_once dirname( __DIR__ ) . '/includes/integrations/search-console.php';

$fails = 0;
function eq( $expected, $actual, string $label ): void {
	global $fails;
	if ( $expected === $actual ) {
		echo "ok   $label\n";
	} else {
		echo "FAIL $label (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n";
		++$fails;
	}
}

// O9 Phase 3b verdict tests (exact Notion Plan O9 cases).
eq( 'helped', insightweb_index_recheck_verdict( 0, 50, 0, 200 ), 'O9 3b: 0 to 50 of 200 (25%) is helped' );
eq( 'helped', insightweb_index_recheck_verdict( 0, 40, 0, 200 ), 'O9 3b: 0 to 40 of 200 (exactly 20%) is helped' );
eq( 'same', insightweb_index_recheck_verdict( 0, 10, 0, 200 ), 'O9 3b: 0 to 10 of 200 (5%) is same' );
eq( 'worse', insightweb_index_recheck_verdict( 0, 100, 1, 200 ), 'O9 3b: any error is worse' );
eq( 'unclear', insightweb_index_recheck_verdict( 0, 5, 0, 5 ), 'O9 3b: 5 rechecked (<10) is unclear' );

// B11 brandedClassification runtime tests.
$shaped = insightweb_si_gsc_shape_branded(
	array(
		(object) array( 'keys' => array( 'BRANDED' ), 'clicks' => 80, 'impressions' => 400 ),
		array( 'keys' => array( 'non_branded' ), 'clicks' => 120, 'impressions' => 2000 ),
		array( 'keys' => array( 'UNKNOWN' ), 'clicks' => 999, 'impressions' => 999 ),
		array( 'keys' => array( 'BRANDED' ), 'clicks' => 20, 'impressions' => 100 ),
		'malformed',
	)
);
eq( 100, $shaped['BRANDED']['clicks'] ?? -1, 'B11 shape: sums BRANDED clicks (object + array)' );
eq( 500, $shaped['BRANDED']['impressions'] ?? -1, 'B11 shape: sums BRANDED impressions' );
eq( 120, $shaped['NON_BRANDED']['clicks'] ?? -1, 'B11 shape: normalizes lowercase non_branded' );
eq( false, isset( $shaped['UNKNOWN'] ), 'B11 shape: drops unknown classification keys' );

$captured = null;
$mock_ok  = new class() {
	public function get_data( string $type, array $args ) {
		$GLOBALS['captured'] = array( $type, $args );
		return array(
			array( 'keys' => array( 'BRANDED' ), 'clicks' => 15, 'impressions' => 90 ),
		);
	}
};
$res_ok = insightweb_si_gsc_sa_branded_query( $mock_ok, '2026-12-01', '2026-12-26' );
eq( 15, $res_ok['BRANDED']['clicks'] ?? -1, 'B11 query: returns normalized BRANDED clicks' );
eq( array( 'brandedClassification' ), $captured[1]['dimensions'] ?? array(), 'B11 query: requests brandedClassification dimension' );
eq( false, isset( $captured[1]['dimensionFilterGroups'] ), 'B11 query: never sends query filter alongside brandedClassification' );

$mock_err = new class() {
	public function get_data( string $type, array $args ) {
		return new WP_Error( 'ineligible', 'Not enough volume' );
	}
};
eq( true, is_wp_error( insightweb_si_gsc_sa_branded_query( $mock_err, '2026-12-01', '2026-12-26' ) ), 'B11 query: propagates WP_Error for ineligible property' );
eq( true, is_wp_error( insightweb_si_gsc_sa_branded_query( (object) array(), '2026-12-01', '2026-12-26' ) ), 'B11 query: returns WP_Error if client lacks get_data()' );

echo $fails ? "$fails failed\n" : "all ok\n";
exit( $fails ? 1 : 0 );
