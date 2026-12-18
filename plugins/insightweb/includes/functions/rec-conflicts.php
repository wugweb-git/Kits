<?php
/**
 * Real conflicts (B8, rule set 2): two of this site's addresses share one query's clicks, the leading address swaps
 * between them, and their titles share the query's head term. Two pages that rank for one term are no problem by
 * themselves; this rule fires only when the clicks are split and the lead keeps changing. Pure: the caller passes the
 * clicks, the daily leaders' clicks and the titles (the feed is insightweb_rec_feed_query_pages() in rec-sources.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_REC_CONFLICT_MIN_CLICKS = 20; // Clicks on the query in the 28 days; smaller samples never fire.
const INSIGHTWEB_REC_CONFLICT_MAX_LEAD   = 65; // Percent of the query's clicks the leading address may hold (over this: not a split).
const INSIGHTWEB_REC_CONFLICT_MIN_CHANGES = 2; // Changes of the leading address by day in the window.
const INSIGHTWEB_REC_CONFLICT_CAP        = 100; // Queries read for the feed each run (the most clicked ones).

/**
 * The head words of a query: lower case, stop words and the site's brand words left out, each word once.
 *
 * @param string        $query    The search term as written.
 * @param callable|null $is_brand Word => bool: the site's brand word. Null: none.
 * @return string[]
 */
function insightweb_rec_head_words( string $query, ?callable $is_brand = null ): array {
	static $stop = array( 'a', 'an', 'and', 'are', 'at', 'by', 'for', 'from', 'how', 'in', 'is', 'it', 'of', 'on', 'or', 'the', 'to', 'vs', 'what', 'when', 'where', 'which', 'who', 'why', 'with' );
	$words = array();
	foreach ( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $query ), -1, PREG_SPLIT_NO_EMPTY ) as $w ) {
		if ( in_array( $w, $stop, true ) || in_array( $w, $words, true ) || ( null !== $is_brand && $is_brand( $w ) ) ) {
			continue;
		}
		$words[] = $w;
	}
	return $words;
}

/**
 * Whether two titles share the query's head term (pure). Every head word must be in both titles when the query has two
 * words or fewer; at least two of them when it has three or more.
 *
 * @param string        $query    The search term.
 * @param string        $title_a  The title of one address.
 * @param string        $title_b  The title of the other.
 * @param callable|null $is_brand As insightweb_rec_head_words().
 */
function insightweb_rec_head_term_shared( string $query, string $title_a, string $title_b, ?callable $is_brand = null ): bool {
	$words = insightweb_rec_head_words( $query, $is_brand );
	$n     = count( $words );
	if ( 0 === $n ) {
		return false;
	}
	$need = $n <= 2 ? $n : 2;
	$in_a = count( array_intersect( $words, insightweb_rec_title_words( $title_a ) ) );
	$in_b = count( array_intersect( $words, insightweb_rec_title_words( $title_b ) ) );
	return min( $in_a, $in_b ) >= $need;
}

/** The distinct lower-case words of a title. */
function insightweb_rec_title_words( string $title ): array {
	return array_values( array_unique( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $title ), -1, PREG_SPLIT_NO_EMPTY ) ) );
}

/**
 * The rule for one query (pure). Returns null when it does not fire, or what the item needs: the leading address, the
 * addresses with clicks, the clicks, the leader's share, the changes of the leader and the impact (the clicks outside
 * the leader over 28 days).
 *
 * @param string                              $query    The search term.
 * @param array<string,int>                   $clicks   Address => clicks in the window.
 * @param array<string,array<string,int>>     $daily    Day (Y-m-d) => address => clicks that day.
 * @param array<string,string>                $titles   Address => title.
 * @param callable|null                       $is_brand As insightweb_rec_head_words().
 * @return array{query: string, leader: string, pages: string[], total: int, changes: int, impact: float}|null
 */
function insightweb_rec_real_conflict( string $query, array $clicks, array $daily, array $titles, ?callable $is_brand = null ): ?array {
	$by_page = array();
	foreach ( $clicks as $page => $c ) {
		if ( (int) $c > 0 ) {
			$by_page[ (string) $page ] = (int) $c;
		}
	}
	$total = array_sum( $by_page );
	if ( $total < INSIGHTWEB_REC_CONFLICT_MIN_CLICKS || count( $by_page ) < 2 ) {
		return null;
	}
	$pages = array_keys( $by_page );
	usort( $pages, static fn( $a, $b ) => ( $by_page[ $b ] <=> $by_page[ $a ] ) ?: strcmp( $a, $b ) );
	$lead = $pages[0];
	if ( $by_page[ $lead ] * 100 > INSIGHTWEB_REC_CONFLICT_MAX_LEAD * $total ) {
		return null;
	}

	// The leader of each day with rows: the most clicks that day, ties to the smaller address. Days with no rows are skipped.
	ksort( $daily );
	$prev    = null;
	$changes = 0;
	foreach ( $daily as $day_pages ) {
		$best = null;
		foreach ( (array) $day_pages as $page => $c ) {
			$page = (string) $page;
			if ( (int) $c <= 0 ) {
				continue;
			}
			if ( null === $best || (int) $c > (int) $day_pages[ $best ] || ( (int) $c === (int) $day_pages[ $best ] && strcmp( $page, $best ) < 0 ) ) {
				$best = $page;
			}
		}
		if ( null === $best ) {
			continue;
		}
		if ( null !== $prev && $best !== $prev ) {
			++$changes;
		}
		$prev = $best;
	}
	if ( $changes < INSIGHTWEB_REC_CONFLICT_MIN_CHANGES ) {
		return null;
	}

	$second = $pages[1];
	$ta     = (string) ( $titles[ $lead ] ?? '' );
	$tb     = (string) ( $titles[ $second ] ?? '' );
	if ( '' === $ta || '' === $tb || ! insightweb_rec_head_term_shared( $query, $ta, $tb, $is_brand ) ) {
		return null;
	}

	return array(
		'query'   => $query,
		'leader'  => $lead,
		'pages'   => $pages,
		'total'   => $total,
		'changes' => $changes,
		'impact'  => (float) ( $total - $by_page[ $lead ] ),
	);
}
