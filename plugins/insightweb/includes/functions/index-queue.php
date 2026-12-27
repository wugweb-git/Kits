<?php
/**
 * The not-indexed queue order (O9 phase 2, approved 5-signal deterministic model).
 *
 * Replaces the rejected hub:3 / article:2 / listing:1 / other:1 weighting model and filter override.
 * Each group is evaluated on five separate, measurable signals (never summing incompatible units like
 * impressions + page count, and never overriding via filter):
 *   1. existence   - eligible/indexable (2), unknown (1), or excluded/intended/redirect/noindex (0)
 *   2. function    - commercial/service/home (3), case_study/portfolio/product (2), content/post (1), utility/other (0)
 *   3. consumption - clicks & impressions kept separate, with unknown (null) distinct from zero (0)
 *   4. discovery   - full (3: sitemap + linked), partial (2: one of the two), unknown (1), orphaned (0: neither)
 *   5. importance  - supports a meaningful active site entity/service/project (1) vs none/unknown (0)
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deprecated stub kept for caller signature compatibility.
 * The rejected hub:3 / article:2 / listing:1 / other:1 weights and filter override have been removed.
 *
 * @return array<string,int|float> Always empty.
 */
function insightweb_index_role_weights(): array {
	return array();
}

/**
 * Compute the five separate, measurable O9 signals for a not-indexed group or URL item (pure).
 * No arbitrary multipliers, no filter override, no incompatible-unit addition.
 *
 * @param array<string,mixed> $item Group/URL attributes.
 * @return array{
 *     existence: int,
 *     function: int,
 *     consumption_known: bool,
 *     has_traffic: int,
 *     clicks: int|null,
 *     impr: int|null,
 *     discovery: int,
 *     importance: int
 * }
 */
function insightweb_index_five_signals( array $item ): array {
	// 1. Existence gate.
	if ( isset( $item['existence'] ) && is_numeric( $item['existence'] ) ) {
		$existence = max( 0, min( 2, (int) $item['existence'] ) );
	} else {
		$cls       = (string) ( $item['class'] ?? '' );
		$existence = 'intended' === $cls ? 0 : 2;
	}

	// 2. Function (hardcoded deterministic IA role; never post-type multiplier).
	$fn_map = array(
		'commercial' => 3,
		'service'    => 3,
		'services'   => 3,
		'home'       => 3,
		'landing'    => 3,
		'case_study' => 2,
		'portfolio'  => 2,
		'product'    => 2,
		'content'    => 1,
		'article'    => 1,
		'post'       => 1,
		'guide'      => 1,
		'utility'    => 0,
		'other'      => 0,
	);
	$fn_key   = strtolower( trim( (string) ( $item['function'] ?? $item['role'] ?? 'other' ) ) );
	$function = $fn_map[ $fn_key ] ?? 0;

	// 3. Consumption (keeps null/unknown strictly distinct from 0).
	$clicks_known = array_key_exists( 'clicks', $item ) && null !== $item['clicks'];
	$impr_known   = array_key_exists( 'impr', $item ) && null !== $item['impr'];
	$clicks       = $clicks_known ? max( 0, (int) $item['clicks'] ) : null;
	$impr         = $impr_known ? max( 0, (int) $item['impr'] ) : null;
	$has_traffic  = ( ( $clicks ?? 0 ) > 0 || ( $impr ?? 0 ) > 0 ) ? 1 : 0;

	// 4. Discovery (full=3, partial=2, unknown=1, orphaned=0).
	$disc_map = array(
		'full'     => 3,
		'partial'  => 2,
		'unknown'  => 1,
		'orphaned' => 0,
	);
	if ( isset( $item['discovery'] ) && is_string( $item['discovery'] ) ) {
		$discovery = $disc_map[ strtolower( trim( $item['discovery'] ) ) ] ?? 1;
	} elseif ( array_key_exists( 'in_sitemap', $item ) && array_key_exists( 'linked', $item ) && null !== $item['in_sitemap'] && null !== $item['linked'] ) {
		$sm        = (bool) $item['in_sitemap'];
		$lk        = (bool) $item['linked'];
		$discovery = ( $sm && $lk ) ? 3 : ( ( $sm || $lk ) ? 2 : 0 );
	} else {
		$discovery = 1; // unknown stays distinct from orphaned (0).
	}

	// 5. Importance (only true when tied to a meaningful active site entity/service/project).
	$importance = ! empty( $item['active_entity'] ) ? 1 : 0;

	return array(
		'existence'         => $existence,
		'function'          => $function,
		'consumption_known' => ( $clicks_known || $impr_known ),
		'has_traffic'       => $has_traffic,
		'clicks'            => $clicks,
		'impr'              => $impr,
		'discovery'         => $discovery,
		'importance'        => $importance,
	);
}

/**
 * Deterministic lexicographic comparator for two items using the approved 5-signal tuple (pure).
 * Precedence: existence -> function -> consumption (traffic, clicks, impr, known) -> discovery -> importance -> id.
 *
 * @param array<string,mixed> $a First row (must carry 'signals' and 'id').
 * @param array<string,mixed> $b Second row (must carry 'signals' and 'id').
 */
function insightweb_index_compare_five_signals( array $a, array $b ): int {
	$sa = $a['signals'];
	$sb = $b['signals'];
	return ( $sb['existence'] <=> $sa['existence'] )
		?: ( $sb['function'] <=> $sa['function'] )
		?: ( $sb['has_traffic'] <=> $sa['has_traffic'] )
		?: ( ( $sb['clicks'] ?? -1 ) <=> ( $sa['clicks'] ?? -1 ) )
		?: ( ( $sb['impr'] ?? -1 ) <=> ( $sa['impr'] ?? -1 ) )
		?: ( (int) $sb['consumption_known'] <=> (int) $sa['consumption_known'] )
		?: ( $sb['discovery'] <=> $sa['discovery'] )
		?: ( $sb['importance'] <=> $sa['importance'] )
		?: strcmp( (string) ( $a['id'] ?? '' ), (string) ( $b['id'] ?? '' ) );
}

/**
 * The recommended action for a group, by its not-indexed class (pure). An unknown class reads as "other".
 *
 * @param string $class unknown, google_choice, intended or other.
 */
function insightweb_index_action( string $class ): string {
	$t = array(
		'unknown'       => __( 'Check the page is in your sitemap, and link to it from an indexed page in its section.', 'insightweb' ),
		'google_choice' => __( 'Improve the page or its template, or thin out or merge near-duplicates. Noindex only the pages that should not be indexed (your choice).', 'insightweb' ),
		'intended'      => __( 'Left out on purpose by the site: confirm that this is meant.', 'insightweb' ),
		'other'         => __( 'Read the reason Search Console gives, and decide.', 'insightweb' ),
	);
	return $t[ $class ] ?? $t['other'];
}

/**
 * The queue: each item carries its 5 separate signals and is sorted deterministically by the approved 5-signal
 * precedence tuple (ties by id); intended groups are listed apart and never in the queue (pure).
 *
 * @param array[]                 $items   Groups.
 * @param array<string,int|float> $unused  Retained for signature compatibility; ignored (no role weights).
 * @return array{queue: array[], intended: array[]}
 */
function insightweb_index_queue( array $items, array $unused = array() ): array {
	unset( $unused );
	$queue    = array();
	$intended = array();
	foreach ( $items as $it ) {
		$row            = $it;
		$row['signals'] = insightweb_index_five_signals( $it );
		if ( 'intended' === ( $it['class'] ?? '' ) ) {
			$intended[] = $row;
		} else {
			$queue[] = $row;
		}
	}
	usort( $queue, 'insightweb_index_compare_five_signals' );
	usort( $intended, 'insightweb_index_compare_five_signals' );
	return array( 'queue' => $queue, 'intended' => $intended );
}

/**
 * O9 Phase 3b recheck verdict (pure): judges whether a not-indexed group's action helped after day-21 / full recheck.
 * Spec: unclear when fewer than 10 pages rechecked; worse when any page became an error; helped when at least 20%
 * (filter insightweb_index_recheck_helped) of rechecked pages became indexed; otherwise same.
 *
 * @param int $before_indexed Pages indexed before the action.
 * @param int $after_indexed  Pages indexed at recheck.
 * @param int $errors         Pages that became an error at recheck.
 * @param int $n              Total pages rechecked.
 * @return string 'unclear'|'worse'|'helped'|'same'.
 */
function insightweb_index_recheck_verdict( int $before_indexed, int $after_indexed, int $errors, int $n ): string {
	if ( $n < 10 ) {
		return 'unclear';
	}
	if ( $errors > 0 ) {
		return 'worse';
	}
	$threshold = (float) ( function_exists( 'apply_filters' ) ? apply_filters( 'insightweb_index_recheck_helped', 0.20 ) : 0.20 );
	$gained    = $after_indexed - $before_indexed;
	return ( $gained / $n ) >= $threshold ? 'helped' : 'same';
}
