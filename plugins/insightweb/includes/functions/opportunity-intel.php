<?php
/**
 * Opportunity Intelligence correlation layer (Section 14.4.1).
 * Correlates existing signals (demand, visibility, engagement, outcome, action/result, coverage/competition)
 * into evidence-backed opportunity records without duplicating or replacing P1/P2 rules.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Correlate existing signal bundles into structured Opportunity records. Pure & read-only.
 *
 * @param array<string,mixed> $signals Keys: topic, page, rising_trend, impr_delta_pct, click_delta_pct,
 *                                     ga4_sessions, key_events, clarity_rage_pct, clarity_scroll_pct,
 *                                     last_action_days, post_action_delta, competing_pages.
 * @return array<int,array{type:string,topic:string,page:string,hypothesis:string,next_action:string,evidence:array<string,mixed>}>
 */
function insightweb_opportunity_correlate( array $signals ): array {
	$topic = trim( (string) ( $signals['topic'] ?? '' ) );
	$page  = trim( (string) ( $signals['page'] ?? '' ) );
	$out   = array();

	$rising      = ! empty( $signals['rising_trend'] );
	$impr_delta  = isset( $signals['impr_delta_pct'] ) && is_numeric( $signals['impr_delta_pct'] ) ? (float) $signals['impr_delta_pct'] : null;
	$click_delta = isset( $signals['click_delta_pct'] ) && is_numeric( $signals['click_delta_pct'] ) ? (float) $signals['click_delta_pct'] : null;
	$sessions    = isset( $signals['ga4_sessions'] ) && is_numeric( $signals['ga4_sessions'] ) ? (int) $signals['ga4_sessions'] : null;
	$key_events  = isset( $signals['key_events'] ) && is_numeric( $signals['key_events'] ) ? (int) $signals['key_events'] : null;
	$rage_pct    = isset( $signals['clarity_rage_pct'] ) && is_numeric( $signals['clarity_rage_pct'] ) ? (float) $signals['clarity_rage_pct'] : null;
	$scroll_pct  = isset( $signals['clarity_scroll_pct'] ) && is_numeric( $signals['clarity_scroll_pct'] ) ? (float) $signals['clarity_scroll_pct'] : null;
	$action_days = isset( $signals['last_action_days'] ) && is_numeric( $signals['last_action_days'] ) ? (int) $signals['last_action_days'] : null;
	$action_d    = isset( $signals['post_action_delta'] ) && is_numeric( $signals['post_action_delta'] ) ? (float) $signals['post_action_delta'] : null;
	$competing   = isset( $signals['competing_pages'] ) && is_numeric( $signals['competing_pages'] ) ? (int) $signals['competing_pages'] : 0;

	// 1. Demand vs visibility mismatch.
	if ( $rising && ( '' === $page || ( null !== $impr_delta && $impr_delta <= 0 ) ) ) {
		$out[] = array(
			'type'        => 'demand_visibility',
			'topic'       => $topic,
			'page'        => $page,
			'hypothesis'  => 'Market demand is rising while site visibility is missing or flat.',
			'next_action' => 'Review target coverage and decide whether to create or expand a dedicated page.',
			'evidence'    => array( 'rising_trend' => true, 'impr_delta_pct' => $impr_delta ),
		);
	}

	// 2. Visibility vs engagement mismatch.
	if ( null !== $impr_delta && $impr_delta > 0 && null !== $click_delta && $click_delta < ( $impr_delta * 0.5 ) ) {
		$out[] = array(
			'type'        => 'visibility_engagement',
			'topic'       => $topic,
			'page'        => $page,
			'hypothesis'  => 'Search impressions are growing faster than clicks, suggesting an intent, snippet, or content mismatch.',
			'next_action' => 'Inspect query-to-page match, title/snippet relevance, and above-the-fold clarity.',
			'evidence'    => array( 'impr_delta_pct' => $impr_delta, 'click_delta_pct' => $click_delta, 'clarity_rage_pct' => $rage_pct, 'clarity_scroll_pct' => $scroll_pct ),
		);
	}

	// 3. Engagement vs outcome mismatch.
	if ( null !== $sessions && $sessions >= 20 && null !== $key_events && 0 === $key_events ) {
		$out[] = array(
			'type'        => 'engagement_outcome',
			'topic'       => $topic,
			'page'        => $page,
			'hypothesis'  => 'Visitors reach the page but complete zero key events.',
			'next_action' => 'Verify CTA placement, UX friction signals, and key-event tracking coverage.',
			'evidence'    => array( 'ga4_sessions' => $sessions, 'key_events' => $key_events, 'clarity_rage_pct' => $rage_pct ),
		);
	}

	// 4. Action vs result mismatch.
	if ( null !== $action_days && $action_days >= 21 && null !== $action_d && $action_d <= 0 ) {
		$out[] = array(
			'type'        => 'action_result',
			'topic'       => $topic,
			'page'        => $page,
			'hypothesis'  => 'A prior change completed over 21 days ago without measurable uplift.',
			'next_action' => 'Re-check SERP intent, crawl/index state, and whether the hypothesis addressed the real blocker.',
			'evidence'    => array( 'last_action_days' => $action_days, 'post_action_delta' => $action_d ),
		);
	}

	// 5. Coverage vs competition mismatch.
	if ( $competing >= 2 ) {
		$out[] = array(
			'type'        => 'coverage_competition',
			'topic'       => $topic,
			'page'        => $page,
			'hypothesis'  => 'Multiple site pages appear to compete for the same search intent.',
			'next_action' => 'Audit canonical ownership and consolidate or differentiate competing pages.',
			'evidence'    => array( 'competing_pages' => $competing ),
		);
	}

	return $out;
}
