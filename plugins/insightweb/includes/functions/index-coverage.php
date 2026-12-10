<?php
/**
 * How much the not-indexed numbers cover (indexing project, phase 1, task 1, 11 Dec 2026). Two pure functions and one
 * line of words: every not-indexed figure says how many pages it counts, how many were never inspected, and how old the
 * checks are, so a small sample is never read as the whole site.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Totals over the inspected pages. Pure.
 *
 * @param array<string, array{indexed: bool, fetched: int}> $states    Path => its last inspection: indexed, and the Unix time it was checked.
 * @param int                                              $published Published pages in the site (including those never inspected).
 * @param int                                              $now       Current Unix time.
 * @return array{inspected: int, indexed: int, not_indexed: int, never: int, age_p90_days: int}
 *         age_p90_days is the 90th percentile age of the checks in whole days, so one forgotten page does not set it.
 */
function insightweb_index_coverage( array $states, int $published, int $now ): array {
	$inspected = count( $states );
	$indexed   = 0;
	$ages      = array();
	foreach ( $states as $state ) {
		$indexed += ! empty( $state['indexed'] ) ? 1 : 0;
		$ages[]   = max( 0, (int) floor( ( $now - (int) ( $state['fetched'] ?? 0 ) ) / DAY_IN_SECONDS ) );
	}
	$p90 = 0;
	if ( $ages ) {
		sort( $ages );
		$p90 = $ages[ (int) ceil( 0.9 * count( $ages ) ) - 1 ];
	}
	return array(
		'inspected'    => $inspected,
		'indexed'      => $indexed,
		'not_indexed'  => $inspected - $indexed,
		'never'        => max( 0, $published - $inspected ),
		'age_p90_days' => $p90,
	);
}

/**
 * The indexed share among inspected pages, with a 95% Wilson interval. Pure. No inspected pages: no share.
 *
 * @param int $indexed   Pages inspected and indexed.
 * @param int $inspected Pages inspected.
 * @return array{share: ?float, low: ?float, high: ?float} Fractions from 0 to 1; all null when nothing was inspected.
 */
function insightweb_index_share( int $indexed, int $inspected ): array {
	if ( $inspected <= 0 ) {
		return array( 'share' => null, 'low' => null, 'high' => null );
	}
	$z   = 1.959964;
	$n   = (float) $inspected;
	$p   = min( 1.0, max( 0.0, $indexed / $n ) );
	$den = 1 + $z * $z / $n;
	$mid = ( $p + $z * $z / ( 2 * $n ) ) / $den;
	$half = $z * sqrt( $p * ( 1 - $p ) / $n + $z * $z / ( 4 * $n * $n ) ) / $den;
	return array( 'share' => $p, 'low' => max( 0.0, $mid - $half ), 'high' => min( 1.0, $mid + $half ) );
}

/**
 * The line every not-indexed figure carries (task 1): "N not indexed of M inspected (K published pages never inspected;
 * checks are up to D days old)", and when coverage is under 90%, "about X% indexed (± Y)". Pure: the caller gives the
 * already-translated words through $words (%1$s …) so the copy stays in the screens' language.
 *
 * @param array  $cov   The result of insightweb_index_coverage().
 * @param string $line    Translated format: "%1$d not indexed of %2$d inspected (%3$d published pages never inspected; checks are up to %4$s old)".
 *                        %4$s is the age phrase: $day_one or $day_many with the number in it.
 * @param string $about   Translated format for the share: "about %1$d%% indexed (± %2$d)".
 * @param string $day_one  Translated age for one day, e.g. "%d day".
 * @param string $day_many Translated age for other counts, e.g. "%d days".
 * @return string
 */
function insightweb_index_coverage_line( array $cov, string $line, string $about, string $day_one = '%d day', string $day_many = '%d days', ?callable $num = null ): string {
	$n    = static fn( $x ) => null === $num ? (string) (int) $x : (string) $num( (int) $x );
	$days = (int) $cov['age_p90_days'];
	$age  = sprintf( 1 === $days ? $day_one : $day_many, $n( $days ) );
	$out  = sprintf( $line, $n( $cov['not_indexed'] ), $n( $cov['inspected'] ), $n( $cov['never'] ), $age );
	$s    = insightweb_index_share( (int) $cov['indexed'], (int) $cov['inspected'] );
	$published = (int) $cov['inspected'] + (int) $cov['never'];
	if ( null !== $s['share'] && $published > 0 && $cov['inspected'] / $published < 0.9 ) {
		$out .= ' ' . sprintf( $about, (int) round( 100 * $s['share'] ), (int) round( 100 * max( $s['share'] - $s['low'], $s['high'] - $s['share'] ) ) );
	}
	return $out;
}

/**
 * The coverage of the whole site, from the stored URL Inspection states (path => [indexed, state text, fetched time])
 * and the published pages the site has now. Reads the post counts only; no request is made.
 *
 * @param array $states insightweb_si_index_states().
 * @return array The result of insightweb_index_coverage().
 */
function insightweb_index_coverage_site( array $states ): array {
	$published = 0;
	if ( function_exists( 'get_post_types' ) && function_exists( 'wp_count_posts' ) ) {
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			$counts     = wp_count_posts( $type );
			$published += (int) ( $counts->publish ?? 0 );
		}
	}
	$norm = array();
	foreach ( $states as $path => $st ) {
		$norm[ (string) $path ] = array( 'indexed' => (bool) ( $st[0] ?? false ), 'fetched' => (int) strtotime( (string) ( $st[2] ?? '' ) ) );
	}
	return insightweb_index_coverage( $norm, $published, time() );
}

/**
 * The coverage of one site section (the first path segment) from the stored URL Inspection states (path => [indexed,
 * state text, fetched time]). An empty section means the whole site. Pure.
 *
 * @param array  $states  insightweb_si_index_states().
 * @param string $section Section name, e.g. "blog"; '' for the whole site.
 * @return array{inspected: int, indexed: int, not_indexed: int, share: ?float, low: ?float, high: ?float}
 */
function insightweb_index_section_coverage( array $states, string $section ): array {
	$inspected = 0;
	$indexed   = 0;
	foreach ( $states as $path => $st ) {
		if ( '' !== $section ) {
			$first = explode( '/', trim( (string) $path, '/' ) )[0] ?? '';
			if ( $first !== $section ) {
				continue;
			}
		}
		++$inspected;
		$indexed += ! empty( $st[0] ) ? 1 : 0;
	}
	return array_merge(
		array( 'inspected' => $inspected, 'indexed' => $indexed, 'not_indexed' => $inspected - $indexed ),
		insightweb_index_share( $indexed, $inspected )
	);
}

/**
 * The line a not-indexed group carries for its section: how many of its inspected pages are indexed, with the interval.
 * Pure. Empty when nothing in the section was inspected.
 *
 * @param array  $cov   insightweb_index_section_coverage().
 * @param string $line  Translated: "%1$d not indexed of %2$d inspected in this section".
 * @param string $about Translated: "about %1$d%% indexed (± %2$d)".
 * @return string
 */
function insightweb_index_section_line( array $cov, string $line, string $about ): string {
	if ( (int) $cov['inspected'] <= 0 || null === $cov['share'] ) {
		return '';
	}
	return sprintf( $line, (int) $cov['not_indexed'], (int) $cov['inspected'] ) . ' ' . sprintf( $about, (int) round( 100 * $cov['share'] ), (int) round( 100 * max( $cov['share'] - $cov['low'], $cov['high'] - $cov['share'] ) ) );
}
