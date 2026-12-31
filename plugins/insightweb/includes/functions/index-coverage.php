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
 * The line every not-indexed figure carries: how many checked pages are indexed, how many published pages are not
 * checked yet, and how old the checks are. No interval: the checked pages are chosen by priority, not sampled at random,
 * so a share of them does not describe the site. Pure: the caller gives the translated format and the age words.
 *
 * @param array    $cov     The result of insightweb_index_coverage().
 * @param string   $line    Translated format: "%1$s of %2$s checked pages are indexed (%3$s published pages not checked yet; checks are up to %4$s old)".
 * @param string   $day_one Translated age for one day, e.g. "%d day".
 * @param string   $day_many Translated age for other counts, e.g. "%d days".
 * @param callable $num     Formats a count for the screen (number_format_i18n); plain digits when null.
 * @return string
 */
function insightweb_index_coverage_line( array $cov, string $line, string $day_one = '%d day', string $day_many = '%d days', ?callable $num = null ): string {
	$n    = static fn( $x ) => null === $num ? (string) (int) $x : (string) $num( (int) $x );
	$days = (int) $cov['age_p90_days'];
	$age  = sprintf( 1 === $days ? $day_one : $day_many, $n( $days ) );
	return sprintf( $line, $n( $cov['indexed'] ), $n( $cov['inspected'] ), $n( $cov['never'] ), $age );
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
 * @param ?array $live    Paths (as keys) still published; a state for any other path is left out. Null: no check.
 * @return array{inspected: int, indexed: int, not_indexed: int, share: ?float, low: ?float, high: ?float}
 */
function insightweb_index_section_coverage( array $states, string $section, ?array $live = null ): array {
	$inspected = 0;
	$indexed   = 0;
	foreach ( $states as $path => $st ) {
		if ( '' !== $section ) {
			$first = explode( '/', trim( (string) $path, '/' ) )[0] ?? '';
			if ( $first !== $section ) {
				continue;
			}
		}
		if ( null !== $live && ! isset( $live[ (string) $path ] ) ) {
			continue; // Checked once, but no longer published: not part of the site any more.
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
 * The line a not-indexed group carries for its section: how many of its checked pages are indexed. No interval (see
 * insightweb_index_coverage_line()). Pure. Empty when nothing in the section was checked.
 *
 * @param array  $cov  insightweb_index_section_coverage().
 * @param string $line Translated: "%1$d of %2$d checked pages in this section are indexed".
 * @return string
 */
function insightweb_index_section_line( array $cov, string $line ): string {
	if ( (int) $cov['inspected'] <= 0 ) {
		return '';
	}
	return sprintf( $line, (int) $cov['indexed'], (int) $cov['inspected'] );
}

/**
 * O9 Phase 3b recheck schedule metadata (pure): computes deterministic day-7 and day-21 check dates (Y-m-d)
 * from the date an action was taken. Never calls Google's Indexing API.
 *
 * @param string $group_id    Not-indexed group ID.
 * @param string $action_date Action date (Y-m-d).
 * @return array{group_id: string, action_date: string, day_7: string, day_21: string}
 */
function insightweb_index_recheck_schedule_meta( string $group_id, string $action_date ): array {
	$ts = strtotime( $action_date . ' 00:00:00 UTC' );
	if ( false === $ts ) {
		return array(
			'group_id'    => $group_id,
			'action_date' => '',
			'day_7'       => '',
			'day_21'      => '',
		);
	}
	return array(
		'group_id'    => $group_id,
		'action_date' => gmdate( 'Y-m-d', $ts ),
		'day_7'       => gmdate( 'Y-m-d', $ts + 7 * 86400 ),
		'day_21'      => gmdate( 'Y-m-d', $ts + 21 * 86400 ),
	);
}

/**
 * O9 Phase 3b recheck sample cap (pure): preserves caller ordering and caps at 200 unique pages.
 * Does not invent or apply role weights.
 *
 * @param string[] $pages Candidate URLs/paths in caller order.
 * @param int      $cap   Max sample size (default 200, hard max 200).
 * @return string[]
 */
function insightweb_index_recheck_sample( array $pages, int $cap = 200 ): array {
	$limit = max( 0, min( 200, $cap ) );
	$seen  = array();
	$out   = array();
	foreach ( $pages as $p ) {
		$v = trim( (string) $p );
		if ( '' === $v || isset( $seen[ $v ] ) ) {
			continue;
		}
		$seen[ $v ] = true;
		$out[]      = $v;
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

/**
 * O9 Phase 3b sitemap membership check (pure): compares normalized URL path against a list of sitemap URLs.
 *
 * @param string   $url          Page URL or path.
 * @param string[] $sitemap_urls URLs present in the site's sitemap(s).
 * @return bool
 */
function insightweb_index_url_in_sitemap( string $url, array $sitemap_urls ): bool {
	$norm = static function ( string $u ): string {
		$p = (string) ( ( function_exists( 'wp_parse_url' ) ? wp_parse_url( trim( $u ), PHP_URL_PATH ) : parse_url( trim( $u ), PHP_URL_PATH ) ) ?: '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback for plain-PHP tests.
		if ( '' === $p ) {
			return '';
		}
		return '/' . ltrim( strtolower( rtrim( $p, '/' ) ) . '/', '/' );
	};
	$target = $norm( $url );
	if ( '' === $target ) {
		return false;
	}
	foreach ( $sitemap_urls as $sm ) {
		if ( $norm( (string) $sm ) === $target ) {
			return true;
		}
	}
	return false;
}

/** Non-autoloaded option holding O9 Phase 3b day-7 / day-21 recheck queue entries. */
const INSIGHTWEB_INDEX_RECHECK_QUEUE_OPT = 'insightweb_index_recheck_queue';

/**
 * Enqueue a URL/path for O9 Phase 3b day-7 and day-21 rechecks (pure when passed $queue).
 * Never calls Google's Indexing API or requests automated indexing.
 *
 * @param array<string,array<string,mixed>> $queue Existing queue keyed by path.
 * @param string                            $path  Site-relative path.
 * @param int                               $now   Unix timestamp when marked requested/fixed.
 * @return array<string,array<string,mixed>> Updated queue.
 */
function insightweb_index_recheck_enqueue( array $queue, string $path, int $now, bool $before_indexed = false ): array {
	$path = trim( $path );
	if ( '' === $path ) {
		return $queue;
	}
	// Idempotent: if already queued and not yet indexed, keep original enqueued_at/day_7/day_21 baseline.
	if ( isset( $queue[ $path ] ) && is_array( $queue[ $path ] ) && 'indexed' !== (string) ( $queue[ $path ]['verdict'] ?? '' ) ) {
		return $queue;
	}
	$day = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
	$queue[ $path ] = array(
		'path'           => $path,
		'enqueued_at'    => $now,
		'day_7'          => $now + 7 * $day,
		'day_21'         => $now + 21 * $day,
		'before_indexed' => $before_indexed,
		'verdict'        => 'pending',
		'checked_at'     => 0,
	);
	return $queue;
}

/**
 * Persist a path into the O9 Phase 3b recheck queue option (non-autoloaded).
 *
 * @param string $path           Site-relative path.
 * @param int    $now            Optional Unix timestamp (0 = now).
 * @param bool   $before_indexed Whether the path was indexed when enqueued.
 * @return array<string,array<string,mixed>>
 */
function insightweb_index_recheck_add( string $path, int $now = 0, bool $before_indexed = false ): array {
	$queue = (array) get_option( INSIGHTWEB_INDEX_RECHECK_QUEUE_OPT, array() );
	$queue = insightweb_index_recheck_enqueue( $queue, $path, $now > 0 ? $now : time(), $before_indexed );
	update_option( INSIGHTWEB_INDEX_RECHECK_QUEUE_OPT, $queue, false );
	return $queue;
}

/**
 * Apply stored insightweb_si_index_states() tuples (path => [bool indexed, string reason, string fetched])
 * to all due entries in the O9 Phase 3b recheck queue (pure).
 *
 * @param array<string,array<string,mixed>> $queue  Queue keyed by path.
 * @param array<string,array<int,mixed>>    $states Map from insightweb_si_index_states().
 * @param int                               $now    Current Unix timestamp.
 * @return array<string,array<string,mixed>>
 */
function insightweb_index_recheck_apply_states( array $queue, array $states, int $now ): array {
	$due = insightweb_index_recheck_due( $queue, $now );
	foreach ( $due as $entry ) {
		$path = (string) ( $entry['path'] ?? '' );
		if ( '' === $path || ! isset( $queue[ $path ] ) ) {
			continue;
		}
		if ( ! array_key_exists( $path, $states ) || ! is_array( $states[ $path ] ) ) {
			$queue[ $path ]['checked_at'] = $now;
			$queue[ $path ]['verdict']    = 'error';
			continue;
		}
		$st                           = $states[ $path ];
		$queue[ $path ]['checked_at'] = $now;
		$queue[ $path ]['verdict']    = ! empty( $st[0] ) ? 'indexed' : 'not_indexed';
		$queue[ $path ]['reason']     = (string) ( $st[1] ?? '' );
	}
	return $queue;
}

/**
 * Summarize O9 Phase 3b queue state counts and overall verdict using each entry's before_indexed baseline (pure).
 *
 * @param array<string,array<string,mixed>> $queue Queue keyed by path.
 * @param int                               $now   Current Unix timestamp.
 * @return array{total:int,pending:int,before_indexed:int,indexed:int,not_indexed:int,errors:int,due_now:int,verdict:string}
 */
function insightweb_index_recheck_summary( array $queue, int $now = 0 ): array {
	$now     = $now > 0 ? $now : time();
	$pending = 0;
	$before  = 0;
	$indexed = 0;
	$not_idx = 0;
	$errors  = 0;
	foreach ( $queue as $e ) {
		if ( ! is_array( $e ) ) {
			continue;
		}
		$v = (string) ( $e['verdict'] ?? 'pending' );
		if ( 'indexed' === $v ) {
			++$indexed;
			if ( ! empty( $e['before_indexed'] ) ) {
				++$before;
			}
		} elseif ( 'not_indexed' === $v ) {
			++$not_idx;
			if ( ! empty( $e['before_indexed'] ) ) {
				++$before;
			}
		} elseif ( 'error' === $v ) {
			++$errors;
		} else {
			++$pending;
		}
	}
	$checked = $indexed + $not_idx;
	$verdict = function_exists( 'insightweb_index_recheck_verdict' )
		? insightweb_index_recheck_verdict( $before, $indexed, $errors, $checked + $errors )
		: ( $checked > 0 && $indexed > $before ? 'helped' : 'pending' );
	return array(
		'total'          => $pending + $checked + $errors,
		'pending'        => $pending,
		'before_indexed' => $before,
		'indexed'        => $indexed,
		'not_indexed'    => $not_idx,
		'errors'         => $errors,
		'due_now'        => count( insightweb_index_recheck_due( $queue, $now ) ),
		'verdict'        => $verdict,
	);
}

/**
 * Return queued O9 recheck paths whose day_7 or day_21 window is due (pure).
 *
 * @param array<string,array<string,mixed>> $queue Queue keyed by path.
 * @param int                               $now   Current Unix timestamp.
 * @return array<int,array<string,mixed>> Due entries.
 */
function insightweb_index_recheck_due( array $queue, int $now ): array {
	$due = array();
	foreach ( $queue as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$d7  = (int) ( $entry['day_7'] ?? 0 );
		$d21 = (int) ( $entry['day_21'] ?? 0 );
		$chk = (int) ( $entry['checked_at'] ?? 0 );
		if ( ( $d7 > 0 && $now >= $d7 && $chk < $d7 ) || ( $d21 > 0 && $now >= $d21 && $chk < $d21 ) ) {
			$due[] = $entry;
		}
	}
	return $due;
}

if ( function_exists( 'add_action' ) ) {
	add_action(
		'insightweb_index_recheck_daily',
		function () {
			$queue = (array) get_option( INSIGHTWEB_INDEX_RECHECK_QUEUE_OPT, array() );
			if ( ! $queue ) {
				return;
			}
			$now = time();
			if ( ! insightweb_index_recheck_due( $queue, $now ) ) {
				return;
			}
			$states = function_exists( 'insightweb_si_index_states' ) ? (array) insightweb_si_index_states() : array();
			$queue  = insightweb_index_recheck_apply_states( $queue, $states, $now );
			update_option( INSIGHTWEB_INDEX_RECHECK_QUEUE_OPT, $queue, false );
		}
	);
	add_action(
		'init',
		function () {
			if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( 'insightweb_index_recheck_daily' ) ) {
				wp_schedule_event( time() + 1200, 'daily', 'insightweb_index_recheck_daily' );
			}
		}
	);
}
