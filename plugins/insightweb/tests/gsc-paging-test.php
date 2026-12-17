<?php
/**
 * The paged Search Console read through the service account (B11): the loop helper, with recorded replies and a clock
 * driven by hand. No live call. Usage: php plugins/insightweb/tests/gsc-paging-test.php
 *
 * 1. A short page is the last page: one request, its rows kept, not truncated.
 * 2. Two full pages: two requests, 50,000 rows kept, the day marked truncated (more may be left).
 * 3. Each request asks for 25,000 rows from the right start row, never more than 25,000.
 * 4. The deadline stops a page after the first: one request, the day marked truncated.
 * 5. A failed page keeps the rows before it and marks the day truncated, with the error.
 * 6. A failure on the first page keeps nothing and marks the day truncated.
 * 7. The constants: 25,000 rows a page (the maximum) and 2 pages.
 * 8. The Site Kit path is unchanged: its request still asks for 5,000 rows and sends no start row.
 * 9. A truncated country read is a failed run, as the Discover read records it (freshness follows the run log).
 * 10. The service-account request sends the start row it is given.
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
$fail = 0;
$chk  = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};
$root = dirname( __DIR__ ) . '/';
require_once $root . 'includes/functions/gsc-paging.php';

$clock_at = function ( array &$t ) {
	return function ( $_ ) use ( &$t ) {
		return $t[0];
	};
};
$rows_of = function ( int $n ): array {
	return array_fill( 0, $n, 'row' );
};

// 7. Constants.
$chk( 25000 === INSIGHTWEB_GSC_PAGE_ROWS && 2 === INSIGHTWEB_GSC_PAGES, 'constants: 25,000 rows a page and 2 pages a day' );

// 1. A short page.
$calls = array();
$fetch = function ( int $s, int $l ) use ( &$calls, $rows_of ) {
	$calls[] = array( $s, $l );
	return $rows_of( 300 );
};
$t = array( 0.0 );
$r = insightweb_gsc_page_loop( $fetch, function ( $_ ) use ( &$t ) { return $t[0]; }, INF );
$chk( 1 === count( $calls ) && 300 === count( $r['rows'] ) && false === $r['truncated'] && '' === $r['error'], 'a short page is the last: one request, 300 rows, not truncated' );

// 2. Two full pages.
$calls = array();
$fetch = function ( int $s, int $l ) use ( &$calls, $rows_of ) {
	$calls[] = array( $s, $l );
	return $rows_of( 25000 );
};
$r = insightweb_gsc_page_loop( $fetch, function ( $_ ) { return 0.0; }, INF );
$chk( 2 === count( $calls ) && 50000 === count( $r['rows'] ) && true === $r['truncated'], 'two full pages: two requests, 50,000 rows, truncated' );

// 3. Start rows and limits.
$chk( array( 0, 25000 ) === $calls[0] && array( 25000, 25000 ) === $calls[1], 'requests: start row 0 then 25,000, each asking 25,000 rows' );
$chk( max( array_column( $calls, 1 ) ) <= 25000, 'no request asks for more than 25,000 rows' );

// 4. Deadline between pages.
$calls = array();
$now   = array( 0.0 );
$fetch = function ( int $s, int $l ) use ( &$calls, &$now, $rows_of ) {
	$calls[] = array( $s, $l );
	$now[0]  = 100.0; // time passes during the first page
	return $rows_of( 25000 );
};
$r = insightweb_gsc_page_loop( $fetch, function ( $_ ) use ( &$now ) { return $now[0]; }, 50.0 );
$chk( 1 === count( $calls ) && 25000 === count( $r['rows'] ) && true === $r['truncated'], 'deadline passed: one request, its rows kept, truncated' );

// 5. A failed second page.
$calls = array();
$fetch = function ( int $s, int $l ) use ( &$calls, $rows_of ) {
	$calls[] = array( $s, $l );
	return 1 === count( $calls ) ? $rows_of( 25000 ) : 'quota exceeded';
};
$r = insightweb_gsc_page_loop( $fetch, function ( $_ ) { return 0.0; }, INF );
$chk( 25000 === count( $r['rows'] ) && true === $r['truncated'] && 'quota exceeded' === $r['error'], 'failed second page: the first page is kept, truncated, with the error' );

// 6. A failed first page.
$r = insightweb_gsc_page_loop( function ( int $s, int $l ) { return 'down'; }, function ( $_ ) { return 0.0; }, INF );
$chk( array() === $r['rows'] && 0 === $r['pages'] && true === $r['truncated'] && 'down' === $r['error'], 'failed first page: nothing kept, truncated, with the error' );

// 8. Site Kit path unchanged: its query function keeps its 5,000-row limit and sends no start row.
$sc = (string) file_get_contents( $root . 'includes/integrations/search-console.php' );
$q  = strstr( $sc, 'function insightweb_si_gsc_query(' );
$q  = false === $q ? '' : substr( $q, 0, (int) strpos( $q, "\n}\n" ) );
$chk( false !== strpos( $q, 'int $limit = INSIGHTWEB_SI_GSC_LIMIT' ) && false !== strpos( $q, 'if ( $start_row > 0 )' ), 'Site Kit: the query function defaults to INSIGHTWEB_SI_GSC_LIMIT rows and adds a start row only above 0' );

// 9. A truncated country read marks the run failed, as Discover does (freshness reads the run log).
$run = strstr( $sc, 'function insightweb_si_gsc_run(' );
$run = false === $run ? '' : substr( $run, 0, (int) strpos( $run, "\n}\n" ) );
$chk( false !== strpos( $run, 'country_truncated' ) && 1 === preg_match( "/country_truncated.*insightweb_si_run_fail\\(\\s*'gsc'/s", $run ), 'a truncated country read fails the run log (as Discover does)' );

// 11. Only the country totals are marked truncated; cp and cq keep their 500 most-shown rows by design (as before).
$chk( false !== strpos( $sc, '&& $paged[\'truncated\'] && \'c\' === $key' ), 'cp and cq are not marked truncated (only c is)' );

// 10. Service-account request sends the start row.
$ga = (string) file_get_contents( $root . 'includes/integrations/google-sa.php' );
$chk( false !== strpos( $ga, "\$body['startRow'] = (int) \$args['startRow'];" ), 'service account: the request body carries startRow' );


// 12. The paged fetch and the single request share one query and one row shape (made-up replies, no live call).
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $message;
		public function __construct( $code = '', $message = '' ) {
			$this->message = $message;
		}
		public function get_error_message() {
			return $this->message;
		}
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $x ) {
		return $x instanceof WP_Error;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		return $value;
	}
}
require_once $root . 'includes/integrations/search-console.php';
class FakeShapeModule {
	public $calls = array();
	public $reply = array();
	public function get_data( $type, $args ) {
		$this->calls[] = $args;
		return $this->reply;
	}
}
class FakeShapeRow {
	public function getKeys() {
		return array( 'q', '/p' );
	}
	public function getClicks() {
		return 3;
	}
	public function getImpressions() {
		return 40;
	}
	public function getPosition() {
		return 2.5;
	}
}
$m = new FakeShapeModule();
insightweb_si_gsc_query( $m, array( 'date', 'query' ), '2026-01-01', '2026-01-01' );
$chk( array( 'dimensions' => array( 'date', 'query' ), 'startDate' => '2026-01-01', 'endDate' => '2026-01-01', 'limit' => 5000 ) === $m->calls[0], 'default call sends exactly today\'s arguments (no startRow, limit 5000)' );

$m = new FakeShapeModule();
insightweb_si_gsc_query( $m, array( 'date' ), '2026-01-01', '2026-01-01', '', 25000, 25000 );
$chk( 25000 === ( $m->calls[0]['startRow'] ?? null ) && 25000 === $m->calls[0]['limit'], 'a paged call sends startRow 25000 and limit 25000' );

$reply_both = array( new FakeShapeRow(), array( 'keys' => array( 'q', '/p' ), 'clicks' => 3, 'impressions' => 40, 'position' => 2.5 ) );
$m = new FakeShapeModule();
$m->reply = $reply_both;
$single = insightweb_si_gsc_query( $m, array( 'date', 'query', 'page' ), '2026-01-01', '2026-01-01' );
$m = new FakeShapeModule();
$m->reply = $reply_both;
$paged = insightweb_si_gsc_rows_paged( $m, array( 'date', 'query', 'page' ), '2026-01-01', 0.0 );
$chk( is_array( $single ) && 2 === count( $single ) && ! is_wp_error( $paged ) && $single === $paged['rows'], 'a paged row has the same shape as a single-request row (object and array forms)' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
