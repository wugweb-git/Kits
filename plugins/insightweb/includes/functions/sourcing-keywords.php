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
 * The rows: the keywords SourceWeb's report returns that carry a sourcing role, one row per keyword (InsightWeb's normal form), each joined
 * to InsightWeb's own record of the same keyword for the 28-day keyword impressions. An InsightWeb keyword that SourceWeb has no record
 * for is never listed, whatever its role bits; with SourceWeb absent, or its report invalid, there are no rows.
 *
 * @param array      $own   InsightWeb's records to join to: label, impr28 (28-day keyword impressions or null). Never rows of their own.
 * @param array      $state insightweb_si_sk_report().
 * @param array|null $pages Post id => {impr, clicks} for the chosen window, or null when Search Console has no fresh data.
 * @return array[]
 */
function insightweb_si_sk_rows( array $own, array $state, ?array $pages ): array {
	if ( 'ok' !== ( $state['state'] ?? '' ) ) {
		return array();
	}
	$mine = array();
	foreach ( $own as $k ) {
		$mine[ insightweb_si_norm( (string) $k['label'] ) ] = array(
			'label' => (string) $k['label'],
			'impr'  => isset( $k['impr28'] ) && null !== $k['impr28'] ? (int) $k['impr28'] : null,
		);
	}
	$rows = array();
	$seen = array();
	foreach ( (array) $state['rows'] as $r ) {
		$norm = insightweb_si_norm( (string) $r['label'] );
		// SourceWeb's report also holds worker records that are not sourcing (a Press-only keyword): this view lists sourcing roles only.
		if ( isset( $seen[ $norm ] ) || ! ( (int) $r['roles'] & INSIGHTWEB_KW_SOURCING_ROLES ) ) {
			continue;
		}
		$seen[ $norm ] = true;
		$ids           = array_values( array_unique( array_map( 'intval', (array) $r['pub_ids'] ) ) );
		$i             = 0;
		$c             = 0;
		foreach ( $ids as $id ) {
			$i += (int) ( $pages[ $id ]['impr'] ?? 0 );
			$c += (int) ( $pages[ $id ]['clicks'] ?? 0 );
		}
		$rows[] = array(
			'term'            => isset( $mine[ $norm ] ) ? $mine[ $norm ]['label'] : (string) $r['label'], // InsightWeb's spelling when it has the keyword.
			'roles'           => (int) $r['roles'],
			'is_search'       => (bool) $r['is_search'],
			'search_on'       => (bool) $r['search_on'],
			'dismissed'       => (bool) $r['dismissed'],
			'estimated'       => (bool) $r['estimated'],
			'fetched'         => (int) $r['news_f'] + (int) $r['legal_f'],
			'published'       => (int) $r['news_p'] + (int) $r['legal_p'],
			'fetched_split'   => array( 'news' => (int) $r['news_f'], 'library' => (int) $r['legal_f'] ),
			'published_split' => array( 'news' => (int) $r['news_p'], 'library' => (int) $r['legal_p'] ),
			'kw_impr'         => $mine[ $norm ]['impr'] ?? null,
			'impr'            => null !== $pages ? $i : null,
			'clicks'          => null !== $pages ? $c : null,
			'state'           => 'ok',
		);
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
 * @param array  $row A row.
 * @param string $col Column key.
 */
function insightweb_si_sk_cell( array $row, string $col ): string {
	$v = $row[ $col ] ?? null;
	if ( null !== $v ) {
		return number_format_i18n( (int) $v );
	}
	if ( in_array( $col, array( 'fetched', 'published' ), true ) ) {
		return 'invalid' === ( $row['state'] ?? '' ) ? __( 'Not available: SourceWeb changed its report', 'insightweb' ) : ( 'ok' === ( $row['state'] ?? '' ) ? '—' : __( 'Not available: needs SourceWeb', 'insightweb' ) );
	}
	return '—';
}
