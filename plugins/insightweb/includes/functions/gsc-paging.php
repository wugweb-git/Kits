<?php
/**
 * Paging for one Search Console report read through the service account (B11). Pure: the request and the clock are
 * passed in, so the loop is tested with recorded replies and no live call.
 *
 * - One page is one request of INSIGHTWEB_GSC_PAGE_ROWS rows (the API maximum, which google-sa.php clamps to).
 * - At most INSIGHTWEB_GSC_PAGES pages per report per day, so one day reads at most 50,000 rows.
 * - A page after the first starts only before the deadline (the clock the Discover reader uses).
 * - No retries. A failed page keeps the rows read before it; the day is marked truncated (never complete).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_GSC_PAGE_ROWS = 25000; // Rows per request: the Search Console maximum.
const INSIGHTWEB_GSC_PAGES     = 2;     // Pages per report per day: 50,000 rows at most.

/**
 * Read one report's pages for one day.
 *
 * @param callable $fetch    fn( int $start_row, int $row_limit ): array|string. Rows of one page, or the error message.
 * @param callable $clock    Takes true and returns the time (like microtime).
 * @param float    $deadline The time after which no further page starts.
 * @return array{rows: array, pages: int, truncated: bool, error: string}
 */
function insightweb_gsc_page_loop( callable $fetch, callable $clock, float $deadline ): array {
	$rows      = array();
	$pages     = 0;
	$truncated = false;
	$error     = '';
	for ( $p = 0; $p < INSIGHTWEB_GSC_PAGES; $p++ ) {
		if ( $p > 0 && (float) call_user_func( $clock, true ) >= $deadline ) {
			$truncated = true; // out of time: the rows read so far are kept, the day is marked truncated
			break;
		}
		$got = $fetch( $p * INSIGHTWEB_GSC_PAGE_ROWS, INSIGHTWEB_GSC_PAGE_ROWS );
		if ( is_string( $got ) ) {
			$error     = $got;
			$truncated = true; // a failed page: the rows before it are kept, never stored as complete
			break;
		}
		$rows = array_merge( $rows, $got );
		++$pages;
		if ( count( $got ) < INSIGHTWEB_GSC_PAGE_ROWS ) {
			break; // a short page is the last one
		}
		if ( $p === INSIGHTWEB_GSC_PAGES - 1 ) {
			$truncated = true; // the last allowed page was full: rows may remain past it
		}
	}
	return array(
		'rows'      => $rows,
		'pages'     => $pages,
		'truncated' => $truncated,
		'error'     => $error,
	);
}
