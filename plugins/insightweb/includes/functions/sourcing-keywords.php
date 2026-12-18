<?php
/**
 * The Sourcing keywords sub-tab of Keywords: the columns, the join of InsightWeb's keyword rows with SourceWeb's report, the
 * sums, the sort and the cell text. Pure functions (tests/sourcing-keywords-*-test.php); the screen is admin/pages/sourcing-keywords.php.
 *
 * Back in InsightWeb (owner, 18 Dec 2026): the tab, its table and its Search Console columns are InsightWeb's. Only the Fetched and
 * Published counts are SourceWeb's data: read through sourceweb_sourcing_kw_report() behind function_exists, its documented shape pinned
 * by tests/sourcing-keywords-contract-test.php. Without SourceWeb they read "Not available: needs SourceWeb", never 0.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The columns, key => one-word title (no period, no number). Search is SourceWeb's On/Off and only shows when SourceWeb has real
 * records; the same word is used for the keyword's impressions and the pages' impressions, the head's two groups tell them apart.
 *
 * @param bool $records SourceWeb's report carries real records.
 */
function insightweb_si_sk_columns( bool $records ): array {
	$cols = array(
		'term'  => __( 'Keyword', 'insightweb' ),
		'roles' => __( 'Roles', 'insightweb' ),
	);
	if ( $records ) {
		$cols['search'] = __( 'Search', 'insightweb' );
	}
	return $cols + array(
		'fetched'   => __( 'Fetched', 'insightweb' ),
		'published' => __( 'Published', 'insightweb' ),
		'kw_impr'   => __( 'Impressions', 'insightweb' ),
		'impr'      => __( 'Impressions', 'insightweb' ),
		'clicks'    => __( 'Clicks', 'insightweb' ),
	);
}

/**
 * The two-level head: [ [ group label, [ column keys ] ], ... ].
 *
 * @param bool $records As insightweb_si_sk_columns().
 */
function insightweb_si_sk_groups( bool $records ): array {
	$keys = array_keys( insightweb_si_sk_columns( $records ) );
	$page = array( 'impr', 'clicks' );
	return array(
		array( __( 'Keyword', 'insightweb' ), array_values( array_diff( $keys, $page ) ) ),
		array( __( 'Pages', 'insightweb' ), $page ),
	);
}

/** The columns that sort: the counts and the keyword, not the role and search labels. */
function insightweb_si_sk_sortable( bool $records ): array {
	return array_values( array_diff( array_keys( insightweb_si_sk_columns( $records ) ), array( 'roles', 'search' ) ) );
}

/** The first sort: items fetched, high first. */
function insightweb_si_sk_default_sort(): string {
	return 'fetched';
}

/** The two windows, key => words. */
function insightweb_si_sk_periods(): array {
	return array(
		'28d' => __( '28 days', 'insightweb' ),
		'3m'  => __( '3 months', 'insightweb' ),
	);
}

/**
 * The window asked for in the address; anything else is 28 days.
 *
 * @param mixed $raw The request value.
 */
function insightweb_si_sk_period( $raw ): string {
	return '3m' === $raw ? '3m' : '28d';
}

/** Days behind a window key (3 months is the 90 days the page figures keep). */
function insightweb_si_sk_days( string $period ): int {
	return '3m' === $period ? 90 : 28;
}

/**
 * The address of the sub-tab for a window: the choice is in the address, 28 days leaves it out.
 *
 * @param string $base   The Keywords address.
 * @param string $period '28d' or '3m'.
 */
function insightweb_si_sk_url( string $base, string $period ): string {
	$url = $base . ( false === strpos( $base, '?' ) ? '?' : '&' ) . 'sub=sourcing';
	return '3m' === $period ? $url . '&period=3m' : $url;
}

/**
 * The documented shape of sourceweb_sourcing_kw_report(): {records: bool, rows: list of {label, roles, is_search, search_on,
 * dismissed, estimated, news_f, legal_f, news_p, legal_p, pub_ids}}. Any row off the shape makes the whole report invalid.
 *
 * @param mixed $report What the function returned.
 */
function insightweb_si_sk_report_valid( $report ): bool {
	if ( ! is_array( $report ) || ! array_key_exists( 'records', $report ) || ! isset( $report['rows'] ) || ! is_array( $report['rows'] ) ) {
		return false;
	}
	foreach ( $report['rows'] as $row ) {
		if ( ! is_array( $row ) || ! isset( $row['label'] ) || ! is_string( $row['label'] ) ) {
			return false;
		}
		foreach ( array( 'roles', 'news_f', 'legal_f', 'news_p', 'legal_p' ) as $k ) {
			if ( ! isset( $row[ $k ] ) || ! is_numeric( $row[ $k ] ) ) {
				return false;
			}
		}
		foreach ( array( 'is_search', 'search_on', 'dismissed', 'estimated' ) as $k ) {
			if ( ! array_key_exists( $k, $row ) ) {
				return false;
			}
		}
		if ( ! isset( $row['pub_ids'] ) || ! is_array( $row['pub_ids'] ) ) {
			return false;
		}
	}
	return true;
}

/**
 * SourceWeb's report, or why there is none: state absent (no function), invalid (the shape changed) or ok.
 *
 * @param int $days Days back for the item counts.
 * @return array{state: string, records: bool, rows: array}
 */
function insightweb_si_sk_report( int $days = 30 ): array {
	if ( ! function_exists( 'sourceweb_sourcing_kw_report' ) ) {
		return array( 'state' => 'absent', 'records' => false, 'rows' => array() );
	}
	$report = sourceweb_sourcing_kw_report( $days );
	if ( ! insightweb_si_sk_report_valid( $report ) ) {
		return array( 'state' => 'invalid', 'records' => false, 'rows' => array() );
	}
	return array( 'state' => 'ok', 'records' => (bool) $report['records'], 'rows' => array_values( $report['rows'] ) );
}

/** SourceWeb gave real records, so the Search column shows. */
function insightweb_si_sk_has_records( array $state ): bool {
	return 'ok' === ( $state['state'] ?? '' ) && ! empty( $state['records'] );
}

/**
 * The rows: InsightWeb's Sourcing keywords, joined to SourceWeb's records on InsightWeb's normal form, then SourceWeb-only records.
 *
 * @param array      $own   InsightWeb's rows: label, roles, impr28 (28-day keyword impressions or null).
 * @param array      $state insightweb_si_sk_report().
 * @param array|null $pages Post id => {impr, clicks} for the chosen window, or null when Search Console has no fresh data.
 * @return array[]
 */
function insightweb_si_sk_rows( array $own, array $state, ?array $pages ): array {
	$sw = array();
	if ( 'ok' === ( $state['state'] ?? '' ) ) {
		foreach ( (array) $state['rows'] as $r ) {
			$sw[ insightweb_si_norm( (string) $r['label'] ) ] = $r;
		}
	}
	$rows = array();
	$seen = array();
	$make = function ( string $label, int $roles, ?int $kw_impr, ?array $r ) use ( $state, $pages ): array {
		$ids = $r ? array_values( array_unique( array_map( 'intval', (array) $r['pub_ids'] ) ) ) : array();
		$i   = 0;
		$c   = 0;
		foreach ( $ids as $id ) {
			$i += (int) ( $pages[ $id ]['impr'] ?? 0 );
			$c += (int) ( $pages[ $id ]['clicks'] ?? 0 );
		}
		$page_ok = null !== $pages;
		return array(
			'term'          => $label,
			'roles'         => $roles,
			'is_search'     => $r ? (bool) $r['is_search'] : false,
			'search_on'     => $r ? (bool) $r['search_on'] : false,
			'dismissed'     => $r ? (bool) $r['dismissed'] : false,
			'estimated'     => $r ? (bool) $r['estimated'] : false,
			'fetched'       => $r ? (int) $r['news_f'] + (int) $r['legal_f'] : null,
			'published'     => $r ? (int) $r['news_p'] + (int) $r['legal_p'] : null,
			'fetched_split' => $r ? array( 'news' => (int) $r['news_f'], 'library' => (int) $r['legal_f'] ) : null,
			'published_split' => $r ? array( 'news' => (int) $r['news_p'], 'library' => (int) $r['legal_p'] ) : null,
			'kw_impr'       => $kw_impr,
			'impr'          => $page_ok && $r ? $i : null,
			'clicks'        => $page_ok && $r ? $c : null,
			'state'         => (string) ( $state['state'] ?? 'absent' ),
		);
	};
	foreach ( $own as $k ) {
		$label = (string) $k['label'];
		$norm  = insightweb_si_norm( $label );
		if ( isset( $seen[ $norm ] ) ) {
			continue;
		}
		$seen[ $norm ] = true;
		$rows[]        = $make( $label, (int) $k['roles'], isset( $k['impr28'] ) && null !== $k['impr28'] ? (int) $k['impr28'] : null, $sw[ $norm ] ?? null );
	}
	foreach ( $sw as $norm => $r ) {
		if ( ! isset( $seen[ $norm ] ) ) {
			$seen[ $norm ] = true;
			$rows[]        = $make( (string) $r['label'], (int) $r['roles'], null, $r );
		}
	}
	return $rows;
}

/**
 * Sort the rows; a missing count sorts last, ties by keyword A to Z.
 *
 * @param array[] $rows The rows.
 * @param string  $by   Column key.
 * @param bool    $asc  Ascending.
 */
function insightweb_si_sk_sort( array $rows, string $by, bool $asc ): array {
	usort(
		$rows,
		function ( $a, $b ) use ( $by, $asc ) {
			if ( 'term' === $by ) {
				$c = strcasecmp( (string) $a['term'], (string) $b['term'] );
				return $asc ? $c : -$c;
			}
			$x = $a[ $by ] ?? null;
			$y = $b[ $by ] ?? null;
			if ( null === $x || null === $y ) {
				if ( null === $x && null === $y ) {
					return strcasecmp( (string) $a['term'], (string) $b['term'] );
				}
				return null === $x ? 1 : -1; // not available last, whichever way it sorts
			}
			$c = (int) $x <=> (int) $y;
			if ( $c ) {
				return $asc ? $c : -$c;
			}
			return strcasecmp( (string) $a['term'], (string) $b['term'] );
		}
	);
	return $rows;
}

/**
 * Rows whose keyword contains the search words (any part, upper or lower case); an empty search keeps every row.
 *
 * @param array[] $rows   The rows.
 * @param string  $search What the user typed.
 */
function insightweb_si_sk_filter( array $rows, string $search ): array {
	$search = trim( $search );
	if ( '' === $search ) {
		return $rows;
	}
	$out = array();
	foreach ( $rows as $r ) {
		if ( false !== mb_stripos( (string) $r['term'], $search ) ) {
			$out[] = $r;
		}
	}
	return $out;
}

/**
 * How many pages the rows take.
 *
 * @param int $total Rows.
 * @param int $per   Rows per page.
 */
function insightweb_si_sk_pages( int $total, int $per ): int {
	return $per < 1 ? 1 : max( 1, (int) ceil( $total / $per ) );
}

/**
 * One page of the rows; a page past the end is the last page, and page 0 is page 1.
 *
 * @param array[] $rows  The rows.
 * @param int     $paged Page number, from 1.
 * @param int     $per   Rows per page.
 */
function insightweb_si_sk_slice( array $rows, int $paged, int $per ): array {
	$per   = max( 1, $per );
	$paged = min( max( 1, $paged ), insightweb_si_sk_pages( count( $rows ), $per ) );
	return array_slice( $rows, ( $paged - 1 ) * $per, $per );
}

/**
 * The value of a row's checkbox: the keyword.
 *
 * @param array $row A row.
 */
function insightweb_si_sk_row_id( array $row ): string {
	return (string) $row['term'];
}

/**
 * The CSV of rows: the column titles, then one line per row. Text a spreadsheet would run as a formula gets a leading quote.
 *
 * @param array<string,string> $columns Column key => title, the shown columns in order.
 * @param array[]              $rows    The rows.
 * @param callable             $cell    ( row, column key ) => the cell's plain text.
 */
function insightweb_si_sk_csv( array $columns, array $rows, callable $cell ): string {
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- an in-memory buffer.
	$safe = function ( string $v ): string {
		return '' !== $v && false !== strpos( "=+-@\t\r", $v[0] ) ? "'" . $v : $v;
	};
	fputcsv( $fh, array_map( $safe, array_values( $columns ) ), ",", "\"", "" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	foreach ( $rows as $r ) {
		$line = array();
		foreach ( array_keys( $columns ) as $c ) {
			$line[] = $safe( (string) call_user_func( $cell, $r, $c ) );
		}
		fputcsv( $fh, $line, ",", "\"", "" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	rewind( $fh );
	$out = (string) stream_get_contents( $fh );
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $out;
}

/**
 * The download's file name.
 *
 * @param string $date Y-m-d.
 */
function insightweb_si_sk_csv_name( string $date ): string {
	return 'sourcing-keywords-' . $date . '.csv';
}

/**
 * The notes beside a keyword.
 *
 * @param array $row A row.
 * @return string[]
 */
function insightweb_si_sk_notes( array $row ): array {
	$notes = array();
	if ( ! empty( $row['dismissed'] ) ) {
		$notes[] = __( 'Suggestion dismissed', 'insightweb' );
	}
	if ( ! empty( $row['estimated'] ) ) {
		$notes[] = __( 'Estimated', 'insightweb' );
	}
	return $notes;
}

/**
 * Plain text of a number cell: the number, a dash for no figure, or what is missing and why for the SourceWeb counts.
 *
 * @param array  $row   A row.
 * @param string $col   Column key.
 * @param bool   $_unused Kept for the caller's readability: not used.
 */
function insightweb_si_sk_cell( array $row, string $col, bool $_unused = false ): string {
	$v = $row[ $col ] ?? null;
	if ( null !== $v ) {
		return number_format_i18n( (int) $v );
	}
	if ( in_array( $col, array( 'fetched', 'published' ), true ) ) {
		return 'invalid' === ( $row['state'] ?? '' ) ? __( 'Not available: SourceWeb changed its report', 'insightweb' ) : ( 'ok' === ( $row['state'] ?? '' ) ? '—' : __( 'Not available: needs SourceWeb', 'insightweb' ) );
	}
	return '—';
}
