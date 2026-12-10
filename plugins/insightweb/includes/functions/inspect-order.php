<?php
/**
 * The order URL Inspection checks pages in (indexing project, phase 1, task 2, 11 Dec 2026). Pure: the caller passes the
 * pages and what is stored for them, so the order is tested without WordPress.
 *
 * Priority, filled up to the day's allowance:
 *   1. pages changed since their last check (a page changed every day comes up at most once in three days);
 *   2. pages in a "recheck due" list;
 *   3. never checked;
 *   4. not indexed, with impressions (most first);
 *   5. a sample of indexed pages: at least a tenth of the allowance and at least one per section, taken round the sections;
 *   6. the oldest checks of the rest.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The order pages are inspected in. Pure.
 *
 * @param array<string, array{modified: int, section: string}> $pages   Path => when it last changed (Unix) and its first path section.
 * @param array<string, array{value: int, fetched: int, impr: int}> $known Path => its last check: value 1 indexed, 0 not; the Unix time of the check; 28-day impressions.
 * @param string[]                                              $recheck Paths due a recheck (phase 3b; empty until that lands).
 * @param int                                                   $allowance Pages to return at most (the day's allowance).
 * @param int                                                   $now     Current Unix time.
 * @return string[] Paths, in the order to inspect them, at most $allowance long, no path twice.
 */
function insightweb_inspect_order( array $pages, array $known, array $recheck, int $allowance, int $now ): array {
	if ( $allowance <= 0 ) {
		return array();
	}
	$gap = 3 * DAY_IN_SECONDS;

	// A page changed since its check, and checked less than three days ago, waits: it is not taken again yet.
	$waiting = array();
	foreach ( $pages as $path => $m ) {
		$k = $known[ $path ] ?? null;
		if ( null !== $k && (int) $m['modified'] > (int) $k['fetched'] && $now - (int) $k['fetched'] < $gap ) {
			$waiting[ $path ] = true;
		}
	}

	// The sample of indexed pages is reserved first, so the earlier steps cannot use every slot.
	$indexed_by_section = array();
	foreach ( $known as $path => $k ) {
		if ( isset( $waiting[ $path ] ) || empty( $k['value'] ) || ! isset( $pages[ $path ] ) ) {
			continue;
		}
		$indexed_by_section[ (string) $pages[ $path ]['section'] ][] = $path;
	}
	ksort( $indexed_by_section );
	foreach ( $indexed_by_section as $section => $paths ) {
		usort( $paths, fn( $a, $b ) => (int) $known[ $a ]['fetched'] <=> (int) $known[ $b ]['fetched'] );
		$indexed_by_section[ $section ] = $paths;
	}
	$reserve = min( $allowance, max( (int) ceil( 0.1 * $allowance ), count( $indexed_by_section ) ) );
	$room    = $allowance - $reserve;

	$out   = array();
	$taken = array();
	$add   = function ( string $path ) use ( &$out, &$taken, &$room ) {
		if ( $room > 0 && ! isset( $taken[ $path ] ) ) {
			$out[ $path ]   = true;
			$taken[ $path ] = true;
			--$room;
		}
	};

	// 1. Changed since the last check.
	$changed = array();
	foreach ( $pages as $path => $m ) {
		if ( isset( $waiting[ $path ] ) || ! isset( $known[ $path ] ) || (int) $m['modified'] <= (int) $known[ $path ]['fetched'] ) {
			continue;
		}
		$changed[ $path ] = (int) $m['modified'];
	}
	arsort( $changed );
	foreach ( array_keys( $changed ) as $path ) {
		$add( (string) $path );
	}

	// 2. Recheck due.
	foreach ( $recheck as $path ) {
		if ( ! isset( $waiting[ $path ] ) ) {
			$add( (string) $path );
		}
	}

	// 3. Never checked: newest first.
	$never = array();
	foreach ( $pages as $path => $m ) {
		if ( ! isset( $known[ $path ] ) && ! isset( $waiting[ $path ] ) ) {
			$never[ $path ] = (int) $m['modified'];
		}
	}
	arsort( $never );
	foreach ( array_keys( $never ) as $path ) {
		$add( (string) $path );
	}

	// 4. Not indexed, with impressions: most impressions first.
	$unindexed = array();
	foreach ( $known as $path => $k ) {
		if ( empty( $k['value'] ) && (int) ( $k['impr'] ?? 0 ) > 0 && isset( $pages[ $path ] ) && ! isset( $waiting[ $path ] ) ) {
			$unindexed[ $path ] = (int) $k['impr'];
		}
	}
	arsort( $unindexed );
	foreach ( array_keys( $unindexed ) as $path ) {
		$add( (string) $path );
	}

	// 5. The reserved sample: indexed pages round the sections, oldest check first within each.
	$sample_slots = $reserve;
	$sections     = array_keys( $indexed_by_section );
	$round        = 0;
	while ( $sample_slots > 0 && $sections ) {
		$any = false;
		foreach ( $sections as $section ) {
			if ( $sample_slots <= 0 ) {
				break;
			}
			$path = $indexed_by_section[ $section ][ $round ] ?? null;
			if ( null === $path ) {
				continue;
			}
			$any = true;
			if ( ! isset( $taken[ $path ] ) ) {
				$out[ $path ]   = true;
				$taken[ $path ] = true;
				--$sample_slots;
			}
		}
		if ( ! $any ) {
			break;
		}
		++$round;
	}
	$room += $sample_slots; // Any slot the sample could not fill goes back to the oldest-first step.

	// 6. The oldest checks of the rest.
	$rest = array();
	foreach ( $pages as $path => $m ) {
		if ( ! isset( $waiting[ $path ] ) && ! isset( $taken[ $path ] ) ) {
			$rest[ $path ] = isset( $known[ $path ] ) ? (int) $known[ $path ]['fetched'] : 0; // Never checked counts as oldest.
		}
	}
	asort( $rest );
	foreach ( array_keys( $rest ) as $path ) {
		$add( (string) $path );
	}

	return array_slice( array_keys( $out ), 0, $allowance );
}
