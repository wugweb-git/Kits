<?php
/**
 * The not-indexed queue order (O9 phase 2, the pure part). Each not-indexed group is an entry; its value says how much
 * the group is worth looking at first: the 28-day impressions of its pages plus the role weight times the page count
 * (capped at 50), so a large group with no impressions does not outrank pages people already see. The weights are a
 * guess the owner has not set yet; the filter insightweb_index_role_weights changes them. Pure: no site data is read.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The role weights of the queue: hub 3, article 2, listing 1, other 1 (filter insightweb_index_role_weights).
 *
 * @return array<string,int|float>
 */
function insightweb_index_role_weights(): array {
	return (array) apply_filters( 'insightweb_index_role_weights', array( 'hub' => 3, 'article' => 2, 'listing' => 1, 'other' => 1 ) );
}

/**
 * The value of one group (pure): impressions (unknown counts as 0) plus its role weight times min(pages, 50).
 *
 * @param int                  $impr    Impressions in 28 days, all pages of the group together.
 * @param string               $role    hub, article, listing or other; an unknown role uses the other weight.
 * @param int                  $pages   Pages in the group.
 * @param array<string,int|float> $weights insightweb_index_role_weights().
 */
function insightweb_index_value( int $impr, string $role, int $pages, array $weights ): float {
	$w = (float) ( $weights[ $role ] ?? $weights['other'] ?? 1 );
	return (float) max( 0, $impr ) + $w * min( max( 0, $pages ), 50 );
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
 * The queue: each item with its value, sorted by value (highest first, ties by id); intended groups listed apart and
 * never in the queue (pure). An item has id, class, impr, role and pages; any other key is carried through.
 *
 * @param array[]                 $items   Groups.
 * @param array<string,int|float> $weights insightweb_index_role_weights().
 * @return array{queue: array[], intended: array[]}
 */
function insightweb_index_queue( array $items, array $weights ): array {
	$queue    = array();
	$intended = array();
	foreach ( $items as $it ) {
		$row          = $it;
		$row['value'] = insightweb_index_value( (int) ( $it['impr'] ?? 0 ), (string) ( $it['role'] ?? 'other' ), (int) ( $it['pages'] ?? 0 ), $weights );
		if ( 'intended' === ( $it['class'] ?? '' ) ) {
			$intended[] = $row;
		} else {
			$queue[] = $row;
		}
	}
	$by_value = static function ( array $a, array $b ): int {
		return ( $b['value'] <=> $a['value'] ) ?: strcmp( (string) $a['id'], (string) $b['id'] );
	};
	usort( $queue, $by_value );
	usort( $intended, $by_value );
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
