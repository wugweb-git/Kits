<?php
/**
 * Opportunity Intelligence for recommendations (includes/functions/rec-patterns.php): the thresholds, the seven patterns on
 * two 28-day windows, the checks before a pattern counts (days stored, fresh sources, minimums, site changes), the
 * evidence and decision the rules allow, and the rule that the trigger is never overridden. Also the pure helpers of the
 * context builder (monthly approximation, aggregation, Clarity averages), which need no database.
 *
 * Usage: php plugins/insightweb/tests/rec-patterns-test.php (also run by tests/run.php)
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
if ( ! function_exists( '__' ) ) {
	/** Stub: translation passthrough. */
	function __( $s, $d = '' ) {
		unset( $d );
		return $s;
	}
}
require_once dirname( __DIR__ ) . '/includes/functions/rec-patterns.php';
if ( ! function_exists( 'insightweb_si_clarity_flagged' ) ) {
	/** Test stand-in for clarity.php (not loaded here): the documented flag rule, sessions 20 or more and a share at its limit. */
	function insightweb_si_clarity_flagged( array $m ): bool {
		if ( (float) ( $m['sessions'] ?? 0 ) < 20 ) {
			return false;
		}
		return (float) ( $m['rage'] ?? 0 ) >= 5 || (float) ( $m['dead'] ?? 0 ) >= 10 || (float) ( $m['quickback'] ?? 0 ) >= 10;
	}
}

$GLOBALS['rp_fail'] = 0;
$GLOBALS['rp_n']    = 0;

/** One check. */
function rp_check( bool $ok, string $what ): void {
	++$GLOBALS['rp_n'];
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$GLOBALS['rp_fail'];
	}
}

/** Clarity figures for one window. */
function rp_clar( int $sessions, float $active, int $flags = 0, float $rage = 1.0, float $dead = 2.0, float $quick = 3.0 ): array {
	return array(
		'sessions'  => $sessions,
		'active'    => $active,
		'flag_days' => $flags,
		'rage'      => $rage,
		'dead'      => $dead,
		'quickback' => $quick,
	);
}

/** A context of two windows, with every source fresh and 60 days stored unless overridden. */
function rp_ctx( array $cur, array $prev, array $over = array() ): array {
	return array_merge(
		array(
			'current'  => $cur,
			'previous' => $prev,
			'days'     => array(
				'gsc'     => 60,
				'ga4'     => 60,
				'clarity' => 60,
			),
			'status'   => array(
				'gsc'     => 'fresh',
				'ga4'     => 'fresh',
				'clarity' => 'fresh',
			),
			'events'   => array(),
			'seasonal' => null,
		),
		$over
	);
}

/** A page item of a cohort. */
function rp_item( string $type, string $cohort = '', array $extra = array() ): array {
	return array_merge(
		array(
			'id'           => 'abc123def456',
			'type'         => $type,
			'cohort'       => $cohort,
			'target'       => '/guide/',
			'title'        => 'Few people click /guide/',
			'detail'       => 'Detail',
			'facts'        => 'Facts',
			'score'        => 50,
			'rule_id'      => 'low-ctr',
			'rule_version' => '1',
			'na'           => array(),
		),
		$extra
	);
}

/* ---------- Thresholds and the pattern list (Notion, Data dictionary, "OI pattern thresholds") ---------- */
$t = insightweb_rec_oi_thresholds();
rp_check( 28 === $t['window'] && 56 === $t['min_days'], 'thresholds: 28-day windows and 56 days of rows' );
rp_check( 100 === $t['min_impr'] && 20 === $t['min_sessions'], 'thresholds: 100 impressions (Search Console) and 20 sessions (GA4 and Clarity) in both windows' );
rp_check( abs( $t['impr_up'] - 0.20 ) < 1e-9 && abs( $t['ctr_down'] + 0.10 ) < 1e-9 && abs( $t['ctr_up'] - 0.10 ) < 1e-9, 'thresholds: impressions +20%, CTR down 10%, CTR up 10% (relative)' );
rp_check( 1.0 === $t['position_stable'] && 1.0 === $t['position_worse'], 'thresholds: position within 1.0 place (absolute)' );
rp_check( 3 === $t['flag_days'] && abs( $t['share_points'] - 2.0 ) < 1e-9 && 10 === $t['flat_impr'], 'thresholds: Clarity flag on 3 days, shares up 2 points, flat under 10 impressions' );
rp_check( abs( $t['outcome_band'] - 0.05 ) < 1e-9 && abs( $t['flat_band'] - 0.10 ) < 1e-9, 'thresholds: outcome within 5%, demand flat within 10%' );
rp_check( array_keys( insightweb_rec_oi_patterns() ) === array( 'impressions_up_position_stable', 'position_down_ctr_up', 'ctr_down_engagement_up', 'visibility_up_sessions_down', 'traffic_up_quality_down', 'demand_up_visibility_flat', 'visibility_up_outcome_flat' ), 'patterns: the seven keys of the Notion table, in order' );

/* ---------- Helpers ---------- */
rp_check( null === insightweb_rec_oi_rel( null, 5 ) && null === insightweb_rec_oi_rel( 0, 5 ) && null === insightweb_rec_oi_rel( 100, null ), 'relative change: a missing or zero earlier figure is not available, never 0' );
rp_check( abs( insightweb_rec_oi_rel( 100, 130 ) - 0.3 ) < 1e-9 && abs( insightweb_rec_oi_rel( 200, 150 ) + 0.25 ) < 1e-9, 'relative change: +30% and -25%' );
rp_check( '+20%' === insightweb_rec_oi_pct( 0.2 ) && '-25%' === insightweb_rec_oi_pct( -0.25 ), 'percent sentences: signed, whole' );
$w = insightweb_rec_oi_window( array( 'impr' => null, 'clicks' => 5, 'pos' => '4.5' ) );
rp_check( null === $w['impr'] && null === $w['ctr'] && 5 === $w['clicks'] && 4.5 === $w['pos'], 'window: a missing impression count stays null, so CTR is not available (not 0)' );
rp_check( null === $w['clarity']['active'] && null === $w['sessions'], 'window: missing Clarity and session figures are null' );

/* ---------- Candidates by cohort and type ---------- */
rp_check( array( 'impressions_up_position_stable', 'position_down_ctr_up' ) === insightweb_rec_oi_candidates( array( 'cohort' => 'REC-C1' ) ), 'candidates: REC-C1 shows the two visibility patterns' );
rp_check( array( 'ctr_down_engagement_up', 'visibility_up_sessions_down' ) === insightweb_rec_oi_candidates( array( 'type' => 'low-ctr' ) ), 'candidates: a low-ctr item with no cohort uses its type, REC-C2' );
rp_check( array( 'demand_up_visibility_flat' ) === insightweb_rec_oi_candidates( array( 'type' => 'duplicate' ) ), 'candidates: a duplicate uses REC-C3' );
rp_check( 7 === count( insightweb_rec_oi_candidates( array( 'type' => 'other' ) ) ), 'candidates: an unknown type tries all seven patterns' );

/* ---------- Pattern 1: impressions up, position stable ---------- */
$item = rp_item( 'striking', 'REC-C1' );
$r    = insightweb_rec_oi_evaluate( $item, rp_ctx( array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.4 ), array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ) ) );
rp_check( 'impressions_up_position_stable' === $r['pattern'] && 'monitor' === $r['decision'] && 'supported' === $r['evidence_state'], 'impressions up 30%, position within a place: fires, monitor, supported' );
rp_check( array() === $r['counter_signals'], 'impressions up with a stable position: no counter signal' );
$r = insightweb_rec_oi_evaluate( $item, rp_ctx( array( 'impr' => 1100, 'clicks' => 50, 'pos' => 6.0 ), array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ) ) );
rp_check( null === $r['pattern'], 'impressions up only 10%: the pattern does not fire' );
$r = insightweb_rec_oi_evaluate( $item, rp_ctx( array( 'impr' => 1300, 'clicks' => 60, 'pos' => 7.6 ), array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ) ) );
rp_check( null === $r['pattern'] && 'investigate' === $r['decision'] && array() !== $r['counter_signals'], 'position moved 1.6 places: not stable, the pattern is off and the move is a counter signal' );

/* ---------- Pattern 2: position worse, CTR up ---------- */
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), rp_ctx( array( 'impr' => 1000, 'clicks' => 25, 'pos' => 5.5 ), array( 'impr' => 1000, 'clicks' => 20, 'pos' => 4.0 ) ) );
rp_check( 'position_down_ctr_up' === $r['pattern'] && 'investigate' === $r['decision'], 'position 1.5 places worse and click rate +25%: fires, investigate (query mix or relevance)' );
rp_check( false !== strpos( $r['recommended_action'], 'query mix' ), 'position pattern: the action names the query mix, not a title rewrite' );
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), rp_ctx( array( 'impr' => 1000, 'clicks' => 21, 'pos' => 5.5 ), array( 'impr' => 1000, 'clicks' => 20, 'pos' => 4.0 ) ) );
rp_check( null === $r['pattern'], 'position worse but click rate only +5%: the pattern does not fire' );

/* ---------- Pattern 3: CTR down, engagement up (the worked case, Notion section 3) ---------- */
$worked = rp_ctx(
	array( 'impr' => 8000, 'clicks' => 144, 'pos' => 5.9, 'sessions' => 420, 'clarity' => rp_clar( 300, 46.0 ) ),
	array( 'impr' => 5000, 'clicks' => 120, 'pos' => 6.1, 'sessions' => 400, 'clarity' => rp_clar( 290, 40.0 ) )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C2' ), $worked );
rp_check( 'ctr_down_engagement_up' === $r['pattern'], 'worked case: CTR falls while impressions rise and engagement holds: the pattern fires' );
rp_check( 'investigate' === $r['decision'] && 'supported' === $r['evidence_state'], 'worked case: investigate, and the evidence is supported' );
rp_check( false !== strpos( $r['recommended_action'], 'Do not rewrite the title only' ) && false === strpos( $r['recommended_action'], 'Rewrite the title' ), 'worked case: the action does not rewrite the title for CTR and asks for the query mix' );
rp_check( false !== strpos( $r['recommended_action'], 'queries' ), 'worked case: the action names the queries to check' );
rp_check( false !== strpos( $r['hold_reason'], 'Do not rewrite the title' ), 'worked case: the hold reason says why the title is not rewritten' );
rp_check( false !== strpos( $r['interpretation'], 'does not establish' ) || false !== strpos( $r['interpretation'], 'do not establish' ), 'worked case: the interpretation does not claim the title is bad' );
rp_check( 'Rule low-ctr, version 1: low-ctr' === $r['trigger'], 'worked case: the trigger is kept, with its rule and version' );
rp_check( 'Few people click /guide/' === rp_item( 'low-ctr' )['title'], 'worked case: the rule title is left as the rule wrote it' );

// Clarity flags going up, and active time falling, are counter signals: the same figures challenge the pattern.
$r = insightweb_rec_oi_evaluate(
	rp_item( 'low-ctr', 'REC-C2' ),
	rp_ctx(
		array( 'impr' => 8000, 'clicks' => 144, 'pos' => 5.9, 'sessions' => 420, 'clarity' => rp_clar( 300, 46.0, 0 ) ),
		array( 'impr' => 5000, 'clicks' => 120, 'pos' => 6.1, 'sessions' => 400, 'clarity' => rp_clar( 290, 40.0, 0 ) )
	)
);
rp_check( 'ctr_down_engagement_up' === $r['pattern'] && array() === $r['counter_signals'], 'control: the same case without a challenge has no counter signal' );
$r = insightweb_rec_oi_evaluate(
	rp_item( 'low-ctr', 'REC-C2' ),
	rp_ctx(
		array( 'impr' => 8000, 'clicks' => 144, 'pos' => 5.9, 'sessions' => 420, 'clarity' => rp_clar( 300, 36.0, 3 ) ),
		array( 'impr' => 5000, 'clicks' => 120, 'pos' => 6.1, 'sessions' => 400, 'clarity' => rp_clar( 290, 40.0, 0 ) )
	)
);
rp_check( null === $r['pattern'] && 'investigate' === $r['decision'] && count( $r['counter_signals'] ) >= 2, 'active time down 10% and quality flags on 3 days: the pattern is off, two counter signals, investigate' );
rp_check( 'contradicted' === $r['evidence_state'], 'two counter signals outweigh the one supporting trigger: contradicted' );

/* ---------- Confounders: a relevant site change sends the pattern to investigate ---------- */
$imp_case = rp_ctx(
	array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.4 ),
	array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ),
	array( 'events' => array( array( 'window' => 'current', 'signal' => 'impr', 'page' => '', 'text' => 'Site note on 2026-11-20: new menu' ) ) )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $imp_case );
rp_check( 'impressions_up_position_stable' === $r['pattern'] && 'investigate' === $r['decision'], 'a site note on impressions inside the window (a confounder) sends the pattern to investigate' );
rp_check( array( 'Site note on 2026-11-20: new menu' ) === $r['counter_signals'], 'the confounder is named in counter_signals' );
$imp_case['events'] = array( array( 'window' => 'current', 'signal' => 'ctr', 'page' => '/other/', 'text' => 'Site note on 2026-11-20: unrelated' ) );
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $imp_case );
rp_check( 'monitor' === $r['decision'] && array() === $r['counter_signals'], 'a note on another page and another signal is context only: the decision stays monitor' );
$imp_case['events'] = array( array( 'window' => 'none', 'signal' => 'any', 'page' => '', 'text' => 'Outside both windows' ) );
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $imp_case );
rp_check( array() === $r['counter_signals'], 'a note outside both windows does not count' );
$sw = rp_ctx(
	array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.4 ),
	array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ),
	array( 'events' => array( array( 'window' => 'current', 'signal' => '', 'page' => '', 'text' => 'Site note on 2026-11-20: new menu' ) ) )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $sw );
rp_check( 'monitor' === $r['decision'] && array() === $r['counter_signals'], 'a site-wide note that names nothing does not change the decision: monitor' );
rp_check( isset( $r['context']['site_note_0'] ) && false !== strpos( $r['context']['site_note_0']['text'], 'context only' ), 'a site-wide note is listed in context, marked as context only' );
$sw['events'] = array( array( 'window' => 'previous', 'signal' => '', 'page' => '', 'text' => 'Site note on 2026-10-20: site-wide redesign' ) );
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $sw );
rp_check( 'monitor' === $r['decision'] && array() === $r['counter_signals'], 'a site-wide note in the earlier window does not change the decision either' );
$sw['events'] = array( array( 'window' => 'current', 'signal' => '', 'page' => '/guide/', 'text' => 'Site note on 2026-11-20: rewrote /guide/' ) );
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $sw );
rp_check( 'investigate' === $r['decision'] && array( 'Site note on 2026-11-20: rewrote /guide/' ) === $r['counter_signals'], 'a note naming the item page counts against the pattern: investigate' );
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1', array( 'target' => 'other term' ) ), $sw );
rp_check( array() === $r['counter_signals'], 'the same note does not count for an item it does not name' );

/* ---------- Pattern 4: impressions up, organic sessions down ---------- */
$vs = rp_ctx(
	array( 'impr' => 1300, 'clicks' => 100, 'pos' => 6.0, 'sessions' => 340 ),
	array( 'impr' => 1000, 'clicks' => 100, 'pos' => 6.0, 'sessions' => 400 )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C2' ), $vs );
rp_check( 'visibility_up_sessions_down' === $r['pattern'] && 'investigate' === $r['decision'], 'impressions +30% and organic sessions -15%: fires, investigate (click capture or query mix)' );
$vs['current']['clicks'] = 140;
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C2' ), $vs );
rp_check( 'visibility_up_sessions_down' === $r['pattern'] && array() !== $r['counter_signals'], 'clicks up 40% while sessions fell: the sources disagree and that is a counter signal' );
$vs['current']['sessions'] = 380;
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C2' ), $vs );
rp_check( null === $r['pattern'], 'sessions down only 5%: the pattern does not fire' );

/* ---------- Pattern 5: organic traffic up, quality down ---------- */
$tq = rp_ctx(
	array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0, 'sessions' => 500, 'clarity' => rp_clar( 400, 40.0, 3 ) ),
	array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0, 'sessions' => 400, 'clarity' => rp_clar( 390, 41.0, 0 ) )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C4' ), $tq );
rp_check( 'traffic_up_quality_down' === $r['pattern'] && 'investigate' === $r['decision'], 'organic sessions +25% and a Clarity flag on 3 days: fires, investigate' );
$tq['current']['clarity']['flag_days'] = 0;
$tq['current']['clarity']['active']    = 42.0;
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C4' ), $tq );
rp_check( null === $r['pattern'], 'sessions up with no quality drop (no flag, active time steady): the pattern does not fire' );
$tq['current']['clarity']['active'] = 30.0;
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C4' ), $tq );
rp_check( 'traffic_up_quality_down' === $r['pattern'], 'active time down 25% alone is a quality drop: fires' );
$tq['current']['clarity']['active'] = 50.0;
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C4' ), $tq );
rp_check( array() !== $r['counter_signals'] && null === $r['pattern'], 'Clarity active time up 25% and no other drop: the growth is engaging, and the pattern is off' );
$tq['current']['clarity']['flag_days'] = 3;
$tq['current']['clarity']['active'] = 40.0;
$tq['days']['clarity'] = 30;
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C4' ), $tq );
rp_check( null === $r['pattern'] && false !== strpos( implode( ' ', array_column( array_values( $r['context'] ), 'text' ) ), '30 days of rows' ), 'Clarity with 30 days of rows (56 needed): the Clarity side is not available, so the pattern stays off' );

/* ---------- Pattern 6: demand up, visibility flat ---------- */
$dm = rp_ctx(
	array( 'impr' => 1020, 'clicks' => 20, 'pos' => 9.0, 'demand' => 130.0 ),
	array( 'impr' => 1000, 'clicks' => 20, 'pos' => 9.0, 'demand' => 100.0 )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C3', array( 'target' => 'topic-x' ) ), $dm );
rp_check( 'demand_up_visibility_flat' === $r['pattern'] && 'act' === $r['decision'], 'demand +30% and impressions within 10%: fires, act (a content or ranking opportunity)' );
$dm = rp_ctx(
	array( 'impr' => 4, 'clicks' => 0, 'pos' => 30.0, 'demand' => 130.0 ),
	array( 'impr' => 6, 'clicks' => 0, 'pos' => 30.0, 'demand' => 100.0 )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C3', array( 'target' => 'topic-y' ) ), $dm );
rp_check( 'demand_up_visibility_flat' === $r['pattern'], 'under 10 impressions in both windows counts as flat: fires' );
$dm = rp_ctx(
	array( 'impr' => 1500, 'clicks' => 20, 'pos' => 9.0, 'demand' => 130.0 ),
	array( 'impr' => 1000, 'clicks' => 20, 'pos' => 9.0, 'demand' => 100.0 )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C3', array( 'target' => 'topic-z' ) ), $dm );
rp_check( null === $r['pattern'], 'impressions up 50%: not flat, the pattern does not fire' );
$dm = rp_ctx( array( 'impr' => 1020, 'clicks' => 20, 'pos' => 9.0 ), array( 'impr' => 1000, 'clicks' => 20, 'pos' => 9.0 ) );
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C3', array( 'target' => 'topic-n' ) ), $dm );
rp_check( null === $r['pattern'] && 'monitor' === $r['decision'] && false !== strpos( $r['hold_reason'], 'demand' ), 'demand not available in both windows (a striking term): not read, and the hold reason names it' );

/* ---------- Duplicates: the decision is structural; patterns add context only ---------- */
$du = rp_ctx(
	array( 'impr' => 1020, 'clicks' => 20, 'pos' => 9.0, 'demand' => 130.0 ),
	array( 'impr' => 1000, 'clicks' => 20, 'pos' => 9.0, 'demand' => 100.0 )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'duplicate', 'REC-C3', array( 'target' => '/dup-a/' ) ), $du );
rp_check( 'investigate' === $r['decision'] && 'inconclusive' === $r['evidence_state'], 'duplicate with no redirect recorded: investigate, even when the demand pattern fires' );
rp_check( false !== strpos( $r['hold_reason'], 'canonical' ) && false !== strpos( $r['hold_reason'], 'redirect' ) && false === stripos( $r['hold_reason'], 'demand' ), 'duplicate unconfirmed: the hold reason names a canonical address and a redirect, never demand' );
rp_check( array() === $r['counter_signals'], 'duplicate: no pattern is listed as a counter signal' );
$du['redirect'] = true;
$r = insightweb_rec_oi_evaluate( rp_item( 'duplicate', 'REC-C3', array( 'target' => '/dup-a/' ) ), $du );
rp_check( 'act' === $r['decision'] && '' === $r['hold_reason'] && 'supported' === $r['evidence_state'], 'duplicate confirmed by a redirect: act, with no hold' );
rp_check( false !== strpos( $r['recommended_action'], 'canonical' ) && false === strpos( $r['recommended_action'], 'Write or improve' ), 'duplicate confirmed: the action is the canonical or redirect step, not the demand text' );
$dup_na = rp_ctx( array( 'impr' => 1000, 'clicks' => 20, 'pos' => 9.0 ), array( 'impr' => 1000, 'clicks' => 20, 'pos' => 9.0 ) );
$r = insightweb_rec_oi_evaluate( rp_item( 'duplicate', 'REC-C3', array( 'target' => '/dup-b/' ) ), $dup_na );
rp_check( 'investigate' === $r['decision'] && false !== strpos( $r['hold_reason'], 'canonical' ), 'duplicate with demand not available: still decided by structure (investigate), not monitor' );
rp_check( 'investigate' === $r['decision'] && false === strpos( $r['recommended_action'], 'demand' ), 'duplicate unconfirmed with demand missing: the action does not mention demand' );
// An engine-shaped duplicate item (as recommendations.php builds it): 'confirmed' comes from the group's redirect evidence.
$engine_dup = array(
	'id'           => 'abc123def456',
	'type'         => 'duplicate',
	'cohort'       => 'REC-C3',
	'target'       => '/dup-c/',
	'title'        => 'Several addresses for /dup-c/',
	'detail'       => 'Detail',
	'rule_id'      => 'duplicate',
	'rule_version' => '1',
	'confirmed'    => true,
	'place'        => 'ranked',
	'na'           => array(),
	'sources'      => array( 'search_console' ),
);
$du_plain = rp_ctx( array( 'impr' => 1000, 'clicks' => 20, 'pos' => 9.0 ), array( 'impr' => 1000, 'clicks' => 20, 'pos' => 9.0 ) );
$r        = insightweb_rec_oi_evaluate( $engine_dup, $du_plain );
rp_check( 'act' === $r['decision'] && '' === $r['hold_reason'], 'engine item with confirmed true (a redirect between addresses): act, with no hold, and no ctx redirect needed' );
$engine_dup['confirmed'] = false;
$r = insightweb_rec_oi_evaluate( $engine_dup, $du_plain );
rp_check( 'investigate' === $r['decision'] && false !== strpos( $r['hold_reason'], 'canonical' ), 'engine item with confirmed false: investigate with the canonical and redirect hold reason' );

/* ---------- Pattern 7: visibility up, outcome flat (off without organic key events) ---------- */
$oc = rp_ctx( array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.0, 'sessions' => 500 ), array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0, 'sessions' => 400 ) );
$r  = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C4' ), $oc );
rp_check( null === $r['pattern'], 'organic key events not collected: visibility_up_outcome_flat stays off' );
$ctx_names = array_column( array_values( $r['context'] ), 'text', 'label' );
rp_check( isset( $ctx_names['Organic key events'] ) && false !== strpos( $ctx_names['Organic key events'], 'not collected' ), 'organic key events: a not-available entry says it is not collected (never 0)' );
$oc['current']['outcome']  = 203.0;
$oc['previous']['outcome'] = 200.0;
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C4' ), $oc );
rp_check( 'visibility_up_outcome_flat' === $r['pattern'] && 'investigate' === $r['decision'], 'with key events: visibility up 30% and the outcome within 5%: fires, investigate' );

/* ---------- Checks before a pattern counts ---------- */
$short = rp_ctx(
	array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.4 ),
	array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ),
	array( 'days' => array( 'gsc' => 40, 'ga4' => 60, 'clarity' => 60 ) )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $short );
rp_check( null === $r['pattern'] && 'monitor' === $r['decision'] && 'inconclusive' === $r['evidence_state'], 'Search Console with 40 days of rows (56 needed): not read, monitor, inconclusive' );
rp_check( false !== strpos( $r['hold_reason'], '40 days of rows, 56 are needed' ), 'short history: the hold reason states the days stored and the days needed' );

$late = rp_ctx(
	array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.4 ),
	array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ),
	array( 'status' => array( 'gsc' => 'late', 'ga4' => 'fresh', 'clarity' => 'fresh' ) )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $late );
rp_check( 'hold' === $r['decision'] && null === $r['pattern'] && false !== strpos( $r['hold_reason'], 'late' ), 'Search Console late (Site Health): the decision is hold and no pattern is read' );

$failed_ga = rp_ctx(
	array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.4, 'sessions' => 500 ),
	array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0, 'sessions' => 400 ),
	array( 'status' => array( 'gsc' => 'fresh', 'ga4' => 'failed', 'clarity' => 'fresh' ) )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $failed_ga );
rp_check( 'impressions_up_position_stable' === $r['pattern'], 'GA4 failed does not hold a Search Console pattern: it fires' );
$r = insightweb_rec_oi_evaluate( rp_item( 'low-ctr', 'REC-C4' ), $failed_ga );
rp_check( 'hold' === $r['decision'] && null === $r['pattern'], 'GA4 failed holds the GA4 and Clarity patterns: the decision is hold' );

$unknown = rp_ctx(
	array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.4 ),
	array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ),
	array( 'status' => array( 'gsc' => 'unknown', 'ga4' => 'unknown', 'clarity' => 'unknown' ) )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $unknown );
rp_check( null === $r['pattern'] && 'monitor' === $r['decision'], 'a source never run here (unknown status): not read, monitor' );

/* ---------- Not available, never 0 ---------- */
$na = rp_ctx( array( 'impr' => null, 'clicks' => null, 'pos' => null ), array( 'impr' => null, 'clicks' => null, 'pos' => null ) );
$r  = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1', array( 'target' => 'term' ) ), $na );
rp_check( 'none' === $r['decision'] && null === $r['pattern'] && 'inconclusive' === $r['evidence_state'], 'no figures at all: decision none, no pattern, inconclusive' );
$na_vals = array();
foreach ( $r['context'] as $e ) {
	if ( 'not_available' === $e['state'] ) {
		$na_vals[] = $e['current'];
	}
}
rp_check( array() !== $na_vals && ! in_array( 0, $na_vals, true ) && ! in_array( 0.0, $na_vals, true ), 'no figures: no not-available entry shows 0' );
$inc = rp_ctx( array( 'impr' => 1300, 'clicks' => null, 'pos' => 6.4 ), array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ) );
$r   = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $inc );
$ctx_text = array_column( array_values( $r['context'] ), 'text', 'label' );
rp_check( isset( $ctx_text['Click rate'] ) && false !== strpos( $ctx_text['Click rate'], 'not available' ), 'clicks missing: click rate is a not-available entry, not 0' );

/* ---------- Seasonality: shown beside the change ---------- */
$seas = rp_ctx(
	array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.4 ),
	array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ),
	array( 'seasonal' => array(
		'current'  => array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.4 ),
		'previous' => array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ),
		'basis'    => 'monthly approximation',
	) )
);
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), $seas );
rp_check( false !== strpos( $r['context']['seasonal']['text'], 'seasonal' ) && false !== strpos( $r['context']['seasonal']['text'], 'monthly approximation' ), 'seasonality: the same pattern a year earlier is marked, with its basis' );
$r = insightweb_rec_oi_evaluate( rp_item( 'striking', 'REC-C1' ), rp_ctx( array( 'impr' => 1300, 'clicks' => 60, 'pos' => 6.4 ), array( 'impr' => 1000, 'clicks' => 50, 'pos' => 6.0 ) ) );
rp_check( 'missing' === $r['context']['seasonal']['role'] && 'not_available' === $r['context']['seasonal']['state'], 'seasonality with less than 13 months stored: not available' );

/* ---------- Trigger and existing keys are never overridden ---------- */
$existing = rp_item( 'low-ctr', 'REC-C2', array( 'trigger' => 'Kept from the rule: 100 impressions, click rate below half', 'facts' => 'Original facts' ) );
$with     = insightweb_rec_oi_attach( $existing, $worked );
rp_check( 'Kept from the rule: 100 impressions, click rate below half' === $with['trigger'], 'attach: an existing trigger is kept as it was' );
rp_check( 'Original facts' === $with['facts'] && 'low-ctr' === $with['type'] && 'abc123def456' === $with['id'], 'attach: every existing key is unchanged' );
rp_check( 'ctr_down_engagement_up' === $with['pattern'] && 'investigate' === $with['decision'] && isset( $with['verification_plan'] ), 'attach: the new keys are added (pattern, decision, verification plan)' );
$plain = insightweb_rec_oi_attach( rp_item( 'low-ctr', 'REC-C2' ), $worked );
rp_check( 0 === strpos( $plain['trigger'], 'Rule low-ctr' ) && 'REC-C2' === $plain['cohort'], 'attach: with no trigger on the item, the trigger is written from the rule' );
$added_keys = array( 'trigger', 'context', 'pattern', 'interpretation', 'counter_signals', 'evidence_state', 'recommended_action', 'hold_reason', 'verification_plan', 'decision' );
$all_there  = true;
foreach ( $added_keys as $k ) {
	$all_there = $all_there && array_key_exists( $k, $plain );
}
rp_check( $all_there, 'attach: all ten added keys are present' );
rp_check( in_array( $plain['evidence_state'], array( 'supported', 'mixed', 'inconclusive', 'contradicted' ), true ) && in_array( $plain['decision'], array( 'none', 'act', 'investigate', 'monitor', 'hold' ), true ), 'attach: evidence_state and decision use only the allowed values' );

/* ---------- Action and verification text come from rules; prompt text is built from them ---------- */
$v = insightweb_rec_oi_verification( 'ctr_down_engagement_up' );
rp_check( false !== strpos( $v, '28 days' ) && false !== strpos( $v, 'deliberate hold' ), 'verification: 28 days after the decision, and a deliberate hold is judged the same way' );
$prompt = insightweb_rec_oi_prompt_text( $with );
rp_check( false !== strpos( $prompt, 'Rule decision: investigate.' ) && false !== strpos( $prompt, 'Pattern found by the rules: ctr_down_engagement_up.' ), 'prompt text: carries the decision and the pattern the rules found' );
rp_check( false !== strpos( $prompt, 'Do not rewrite the title only' ), 'prompt text: carries the action the rules allow' );
rp_check( '' === insightweb_rec_oi_prompt_text( rp_item( 'low-ctr' ) ), 'prompt text: an item the rules have not evaluated adds nothing' );

/* ---------- Builder helpers that need no database: split, monthly approximation, aggregation, Clarity ---------- */
$row = static function ( string $d, string $src, string $metric, array $f = array(), string $period = 'day' ): object {
	return (object) array_merge(
		array(
			'd'      => $d,
			'period' => $period,
			'src'    => $src,
			'metric' => $metric,
			'clicks' => null,
			'impr'   => null,
			'pos'    => null,
			'value'  => null,
		),
		$f
	);
};
$rows = array(
	$row( '2026-10-01', 'gsc', 'p', array( 'impr' => 100, 'clicks' => 5, 'pos' => 4.0 ) ),
	$row( '2026-11-20', 'gsc', 'p', array( 'impr' => 200, 'clicks' => 10, 'pos' => 6.0 ) ),
	$row( '2026-11-25', 'ga4', 'organic', array( 'value' => 40 ) ),
	$row( '2026-11-30', 'clarity', 'sessions', array( 'value' => 20 ) ),
	$row( '2026-11-30', 'clarity', 'active', array( 'value' => 40 ) ),
	$row( '2026-11-30', 'clarity', 'rage', array( 'value' => 1 ) ),
	$row( '2026-11-30', 'clarity', 'dead', array( 'value' => 1 ) ),
	$row( '2026-11-30', 'clarity', 'quickback', array( 'value' => 1 ) ),
	$row( '2027-01-02', 'gsc', 'p', array( 'impr' => 9, 'clicks' => 9 ) ), // outside both windows
);
$sp = insightweb_rec_oi_split( $rows, '2026-11-15', '2026-09-30', '2026-12-13' );
rp_check( array_key_exists( 'gsc', $sp['current'] ) && 1 === count( $sp['current']['gsc'] ) && 1 === count( $sp['previous']['gsc'] ), 'split: rows go to the window their day falls in; the row outside both is dropped' );
$agg = insightweb_rec_oi_aggregate( $sp['current'] );
rp_check( 200 === $agg['impr'] && 10 === $agg['clicks'] && 6.0 === $agg['pos'], 'aggregate: impressions and clicks summed, position weighted by impressions' );
rp_check( 40 === $agg['sessions'] && 0 === $agg['clarity']['flag_days'] && 40.0 === $agg['clarity']['active'], 'aggregate: GA4 sessions and Clarity active seconds read; no flag on this day' );
rp_check( ! isset( $sp['previous']['clarity'] ) && ! isset( $sp['previous']['ga4'] ), 'aggregate: a source with no rows in a window is left out, not 0' );
$agg_prev = insightweb_rec_oi_aggregate( $sp['previous'] );
rp_check( null === insightweb_rec_oi_window( $agg_prev )['sessions'] && null === insightweb_rec_oi_window( $agg_prev )['clarity']['active'], 'aggregate: the missing previous-window sources are not available in the window (null)' );

$monthly = array( $row( '2025-11-01', 'gsc', 'p', array( 'impr' => 3000, 'clicks' => 300, 'pos' => 5.0 ), 'month' ) );
$sp2     = insightweb_rec_oi_split( $monthly, '2025-11-01', '2025-10-05', '2025-11-30' );
rp_check( 'monthly approximation' === $sp2['basis'], 'monthly rows are labelled as an approximation' );
$days_in_nov = 30;
$sum_imp     = array_sum( array_map( static fn( $r ) => (float) $r->impr, $sp2['current']['gsc'] ) );
rp_check( abs( $sum_imp - 3000 ) < 1e-6 && count( $sp2['current']['gsc'] ?? array() ) === $days_in_nov && count( $sp2['previous']['gsc'] ?? array() ) === 0, 'monthly approximation: the month spreads evenly over its days, so the window sums to the month' );

$cl = insightweb_rec_oi_clarity( array(
	$row( '2026-11-01', 'clarity', 'sessions', array( 'value' => 100 ) ),
	$row( '2026-11-01', 'clarity', 'active', array( 'value' => 30 ) ),
	$row( '2026-11-01', 'clarity', 'rage', array( 'value' => 6 ) ), // flags: rage at 5% or over with 100 sessions
	$row( '2026-11-02', 'clarity', 'sessions', array( 'value' => 300 ) ),
	$row( '2026-11-02', 'clarity', 'active', array( 'value' => 60 ) ),
) );
rp_check( 400 === $cl['sessions'] && 1 === $cl['flag_days'], 'Clarity: sessions summed and a flagged day counted' );
rp_check( abs( $cl['active'] - 52.5 ) < 1e-9, 'Clarity: active seconds weighted by each day\'s sessions (30 x 100 + 60 x 300 over 400)' );

/* ---------- Summary ---------- */
echo $GLOBALS['rp_fail'] ? $GLOBALS['rp_fail'] . " of " . $GLOBALS['rp_n'] . " failed\n" : 'all ' . $GLOBALS['rp_n'] . " ok\n";
if ( __FILE__ === realpath( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) ) {
	exit( $GLOBALS['rp_fail'] ? 1 : 0 );
}
// Included by tests/run.php: report the result to its exit code instead.
if ( $GLOBALS['rp_fail'] ) {
	$GLOBALS['iw_fail'] = 1;
}
