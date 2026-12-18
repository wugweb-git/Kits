<?php
/**
 * The order URL Inspection checks pages in (indexing project, phase 1, task 2, 11 Dec 2026; bounded 11 Dec 2026).
 * Pure: the caller streams the published pages, each with its stored check and 28-day impressions, so the order is
 * tested without WordPress. Memory does not grow with the page count: each group keeps only its top entries.
 *
 * Priority, filled up to the day's allowance:
 *   1. pages changed since their last check (a page changed every day comes up at most once in three days); at most
 *      half the room, so a bulk edit cannot take the whole day;
 *   2. pages in a "recheck due" list;
 *   3. never checked: newest first;
 *   4. not indexed, with impressions (most first);
 *   5. a sample of indexed pages: at least a tenth of the allowance, round the sections, oldest check first;
 *   6. the oldest checks of the rest.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The order pages are inspected in. Pure, and bounded: one pass over the records, each group kept to its top entries.
 *
 * @param iterable<string, array{modified: int, section: string, known: ?array{value: int, fetched: int}, impr: int}> $records
 *        Path => its last change (Unix), its first path section, its stored check (or null) and its 28-day impressions.
 *        Read once, so a generator may be passed.
 * @param string[] $recheck  Paths due a recheck (phase 3b; empty until that lands).
 * @param int      $allowance Pages to return at most (the day's allowance).
 * @param int      $now      Current Unix time.
 * @return string[] Paths, in the order to inspect them, at most $allowance long, no path twice.
 */
function insightweb_inspect_order( iterable $records, array $recheck, int $allowance, int $now ): array {
	$gap     = 3 * DAY_IN_SECONDS;
	$reserve = min( max( 0, $allowance ), max( 1, (int) ceil( 0.1 * $allowance ) ) ); // The sample's share.
	$keep    = max( 0, $allowance ); // The most of any one group that can be used.
	$cmp     = static fn( array $a, array $b ): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1] ?: strcmp( (string) $a[2], (string) $b[2] );
	// Keeps the best $n of a group: sorted and cut only once the list has grown to twice that, so memory stays flat.
	$cut     = static function ( array &$list, int $n ) use ( $cmp ): void {
		if ( count( $list ) > 2 * $n ) {
			usort( $list, $cmp );
			$list = array_slice( $list, 0, $n );
		}
	};

	$changed   = array(); // [-modified, 0, path]
	$never     = array(); // [-modified, 0, path]
	$unindexed = array(); // [-impressions, 0, path]
	$sample    = array(); // section => [fetched, 0, path], indexed pages
	$rest      = array(); // [fetched, 0, path]
	$recheck_due = array_flip( array_map( 'strval', $recheck ) );
	$recheck_hit = array();

	foreach ( $records as $path => $r ) {
		$path  = (string) $path;
		$known = $r['known'] ?? null;
		$mod   = (int) $r['modified'];
		$sec   = (string) $r['section'];
		$fetch = $known ? (int) $known['fetched'] : 0;
		if ( $known && $mod > $fetch && $now - $fetch < $gap ) {
			continue; // Changed, and checked less than three days ago: it waits.
		}
		if ( isset( $recheck_due[ $path ] ) ) {
			$recheck_hit[ $path ] = true;
		}
		if ( null === $known ) {
			$never[] = array( -$mod, 0, $path );
			$cut( $never, $keep );
		} else {
			if ( $mod > $fetch ) {
				$changed[] = array( -$mod, 0, $path );
				$cut( $changed, $keep );
			}
			if ( (int) round( (float) $known['value'] ) > 0 ) {
				$sample[ $sec ][] = array( $fetch, 0, $path );
				$cut( $sample[ $sec ], $reserve );
			} elseif ( (int) ( $r['impr'] ?? 0 ) > 0 ) {
				$unindexed[] = array( -(int) $r['impr'], 0, $path );
				$cut( $unindexed, $keep );
			}
		}
		$rest[] = array( $fetch, 0, $path );
		$cut( $rest, $keep );
	}

	foreach ( array( &$changed, &$never, &$unindexed, &$rest ) as &$list ) {
		usort( $list, $cmp );
		$list = array_slice( $list, 0, $keep );
	}
	unset( $list );
	foreach ( $sample as &$list ) {
		usort( $list, $cmp );
		$list = array_slice( $list, 0, $reserve );
	}
	unset( $list );
	ksort( $sample );

	$room  = $keep - $reserve;
	$out   = array();
	$taken = array();
	$take  = function ( string $path ) use ( &$out, &$taken, &$room ): void {
		if ( $room > 0 && ! isset( $taken[ $path ] ) ) {
			$out[ $path ]   = true;
			$taken[ $path ] = true;
			--$room;
		}
	};

	// 1. Changed since the last check: at most half the room.
	$changed_cap = (int) ceil( $room / 2 );
	$changed_now = 0;
	foreach ( $changed as $e ) {
		if ( $changed_now >= $changed_cap ) {
			break;
		}
		if ( ! isset( $taken[ $e[2] ] ) ) {
			$take( $e[2] );
			++$changed_now;
		}
	}

	// 2. Recheck due, in the order given.
	foreach ( $recheck as $path ) {
		if ( isset( $recheck_hit[ (string) $path ] ) ) {
			$take( (string) $path );
		}
	}

	// 3. Never checked, newest first.
	foreach ( $never as $e ) {
		$take( $e[2] );
	}

	// 4. Not indexed, with impressions: most first.
	foreach ( $unindexed as $e ) {
		$take( $e[2] );
	}

	// 5. The sample: indexed pages round the sections, oldest check first within each. Slots it cannot fill go back.
	$slots = $reserve;
	$round = 0;
	while ( $slots > 0 && $sample ) {
		$any = false;
		foreach ( $sample as $list ) {
			if ( $slots <= 0 ) {
				break;
			}
			$e = $list[ $round ] ?? null;
			if ( null === $e ) {
				continue;
			}
			$any = true;
			if ( ! isset( $taken[ $e[2] ] ) ) {
				$out[ $e[2] ]   = true;
				$taken[ $e[2] ] = true;
				--$slots;
			}
		}
		if ( ! $any ) {
			break;
		}
		++$round;
	}
	$room += $slots;

	// 6. The oldest checks of the rest (a page never checked counts as the oldest).
	foreach ( $rest as $e ) {
		$take( $e[2] );
	}

	return array_slice( array_keys( $out ), 0, $keep );
}
