<?php
/**
 * Recommendations on the Overview: the things worth doing on the site, worked out from stored rows by rules, with no AI
 * and no request. One unit ranks them all: the Priority = Impact x Confidence x Ease x m_c, where Impact is the estimated
 * extra clicks in 28 days. Each item is in one of three places:
 *  - fix_first: pages that cannot be reached or indexed (first), then page-quality flags, then duplicate addresses. These
 *    have no click figure, so they are not ranked by it.
 *  - ranked: sorted by Priority (highest first).
 *  - investigate: the impact cannot be worked out (a missing input). Unranked, and never given an impact of 0.
 * The score (0 to 100) is the old per-type score, kept for display only. It never sorts anything.
 *
 * Rule set (see insightweb_rec_registry()): striking (REC-C1), low-ctr (REC-C2), duplicate and gap (REC-C3),
 * real-conflict (REC-C3, rule set 2), not-indexed, crawler-access, bing-crawl, clarity-flag and pagespeed-flag (REC-C4). The rule set version is
 * INSIGHTWEB_REC_RULE_SET_VERSION; the live list reads it through the filter insightweb_rec_rule_set_version.
 *
 * Pure builder: insightweb_rec_build() reads no site data, options, database or network. The caller passes the rows,
 * the curves and the source states. Titles and details go through __() and number_format_i18n() only.
 *
 * Feeds, plain arrays under these keys in $opt, in the shapes the sources feed (rec-sources.php, insightweb_rec_feeds())
 * gives. The live list passes that array's keys straight through; the old key names (volume28, days_flagged, page,
 * code without problem) are read as fallbacks:
 *  gaps             target, impr, volume_28d (float|null; a measured 0 is 0), position (float|null), has_page (optional)
 *  rising           target, impr (always null: a rising term has no figures of its own), growth, state (new|noted|dismissed;
 *                   dismissed is left out), matching_page (site path|null). With a page: evidence on the striking item of
 *                   the same term. Without one: a gap item; no volume, so investigate unless a gap row gives one.
 *  not_indexed      target, reason, checked, impr
 *  crawler_access   target ('/' is the home page), crawler, kind, problem (challenge|http|no_answer), code, runner,
 *                   site_wide (bool), impr. Flagged when problem is set, or the code is not 200.
 *  bing_crawl       target (null means the site), site_wide, finding (code-4xx|code-5xx|robots-blocked), days_with, impr (null)
 *  clarity_flags    target, flagged_days (3 or more to flag), impr
 *  pagespeed_flags  target, flagged_runs, mobile_score (null: no run, not flagged), impr
 *  duplicate_evidence  canonical_available (bool), redirect_available, rows: target, redirects_to, canonical, impr. A
 *                   redirect between two addresses confirms their group. Canonicals are used only when available.
 * Source states: $opt['source_states'] as the sources feed gives them (gsc, inspect, crawl_inside, crawl_outside, bing_crawl,
 * bing_kw, clarity, psi, rising, redirects; each a state string or {state, fresh}), mapped by insightweb_rec_norm_states().
 * States: not_installed and off (switched_off) stop a rule; not_connected, failed and no_data (not_yet) are NA. Late
 * with rows is ok. Fresh is not used by the rules.
 *
 * Duplicate pages read redirect_to and canonical from the page figures too, so a caller can pass them there.
 *
 * Freshness: each item has a freshness map (source => bool). Late is not NA: a late source stays in use, and only the
 * missing-data states put a source in na. The ease filter (hook insightweb_rec_ease, keyed by rule id, default 1) is applied
 * before the sorts, so it changes Priority and the order.
 *
 * Opportunity Intelligence adds evidence to these items; it is not a second ranking. Its patterns are not built here. The
 * live list attaches it after the sort (insightweb_rec_attach_oi), and the Explain prompt carries its text.
 *
 * An "Explain with AI" button under each item uses insightweb_ai_generate_text() and only exists while an AI connection
 * is set up. It sends only that item's own text and figures, built here on the server, and only when pressed.
 *
 * Hooks: the box is added with the filter insightweb_overview_sections (callback insightweb_section_overview_recommendations()),
 * and the item list can be changed with the filter insightweb_recommendations. The live list reads the sources feed through
 * the filter insightweb_rec_feeds and its source states through the filter insightweb_rec_source_states.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/rec-sources.php'; // insightweb_rec_path() and insightweb_rec_keep_query(), used by the path key below.

/** The rule set version: one number for the whole rule set, raised when any rule, threshold, formula, weight or input changes. */
const INSIGHTWEB_REC_RULE_SET_VERSION = 4; // 4: brand terms (the Brand role) leave the REC-C1 striking list and the gap list; they stay on the Keywords table and are scored (Keyword Rank F8). 3: Keyword Rank F11 (a zero usual click rate is Missing, so the item has no impact and goes to Investigate, never a 0 impact) and F8 (branded terms are left out of the ranked list, REC-C1 and REC-C3, and out of the usual click curve); a content gap's volume is the one volume rule (Keyword Rank F5, volume.php): Keyword Planner or Glimpse only, the newest dated month, Keyword Planner wins a same-date tie, monthly × 28 ÷ days in that month, no Bing and no age cut-off (replaces bug 24's Bing fallback, 30-day divisor and 92-day cut); 2: crawler access reads the inside and the outside check together (bug 26); the term curve leaves out brand terms, and a question-shaped term's facts say its click estimate may be high (B10); a content gap takes its volume from Glimpse or Keyword Planner when stored, else Bing (bug 24); conflicting signals list under Investigate (bug 22); only confirmed duplicates are fix first (bug 23); intended no-index pages are not counted as unknown (bug 12, wired on its own branch).

/** Source states that stop a rule from running at all. */
const INSIGHTWEB_REC_OFF_STATES = array( 'not_installed', 'switched_off' );

/** Source states that make a source's inputs NA for the run. */
const INSIGHTWEB_REC_NA_STATES = array( 'not_connected', 'failed', 'not_yet' );

/**
 * The rule registry: one entry per rule id, with its cohort, purpose, inputs, thresholds, the sources it depends on (and
 * which of them feed the impact or only support it), its status and the rule set version in which it last changed.
 *
 * Status: live (the daily run judges it from its source feeds) or ready (the engine is built; it runs once its source feed is wired).
 *
 * @return array<string, array<string, mixed>>
 */
function insightweb_rec_registry(): array {
	$v = 1;
	return array(
		'striking'       => array(
			'cohort'          => 'REC-C1',
			'purpose'         => 'A search term that ranks just off page one and is shown often: push it onto page one.',
			'inputs'          => array( 'impr', 'pos', 'clicks', 'term curve (position 5)' ),
			'thresholds'      => array( 'position' => '8 to 20 in the builder, 4 to 20 on the live list', 'min_impr' => 50 ),
			'sources'         => array( 'search_console' ),
			'impact_sources'  => array( 'search_console' ),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => $v,
		),
		'low-ctr'        => array(
			'cohort'          => 'REC-C2',
			'purpose'         => 'A page in the top 10 that is clicked far less than its position usually is.',
			'inputs'          => array( 'impr', 'pos', 'clicks', 'page curve (its position)' ),
			'thresholds'      => array( 'max_pos' => 10, 'min_page_impr' => 100, 'fires_below' => '0.5 x usual click rate' ),
			'sources'         => array( 'search_console' ),
			'impact_sources'  => array( 'search_console' ),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => $v,
		),
		'duplicate'      => array(
			'cohort'          => 'REC-C3',
			'purpose'         => 'One page that Search Console reports under more than one address, so its figures are split.',
			'inputs'          => array( 'addresses', 'impr', 'canonical', 'redirect_to' ),
			'thresholds'      => array( 'min_addresses' => 2, 'min_page_impr' => 100 ),
			'sources'         => array( 'search_console', 'redirects' ),
			'impact_sources'  => array(),
			'support_sources' => array( 'redirects' ),
			'status'          => 'live',
			'version'         => $v,
		),
		'decay'          => array(
			'cohort'          => 'REC-C9',
			'purpose'         => 'A page getting fewer search clicks than it did: its last three full months against its earlier level (the same months a year before when the site has 15 months of history, else its best earlier three months), when the page fell more than the site did. Not shown when a not-indexed, crawler-access or duplicate issue, or a redirect from the page, is open, or when the page is young or has too little history.',
			'inputs'          => array( 'monthly page clicks', 'site clicks by month', 'monthly search terms', 'redirects', 'not-indexed, crawler-access and duplicate issues' ),
			'thresholds'      => array( 'recent_max_ratio' => 0.8, 'min_earlier_per_month' => 30, 'page_vs_site_gap' => 0.10, 'min_stored_months' => 6, 'min_age_months' => 6, 'min_site_months_for_year_earlier' => 15 ),
			'sources'         => array( 'search_console', 'redirects' ),
			'impact_sources'  => array( 'search_console' ),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => $v,
		),
		'real-conflict'  => array(
			'cohort'          => 'REC-C3',
			'purpose'         => 'Two of this site\'s addresses share one query\'s clicks, the leading address swaps between them, and their titles share the head term: merge or link them.',
			'inputs'          => array( 'query clicks by address', 'daily leader', 'titles' ),
			'thresholds'      => array( 'min_clicks' => 20, 'max_lead_share_pct' => 65, 'min_changes' => 2, 'head_term' => 'every word for two words or fewer, two for three or more' ),
			'sources'         => array( 'search_console' ),
			'impact_sources'  => array( 'search_console' ),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => 2,
		),
		'gap'            => array(
			'cohort'          => 'REC-C3',
			'purpose'         => 'A term people search for that no page of this site ranks for in the top 20.',
			'inputs'          => array( 'volume28', 'pos', 'impr', 'term curve (position 5)' ),
			'thresholds'      => array( 'position_for_impact' => 5, 'no_volume' => 'investigate' ),
			'sources'         => array( 'volume' ),
			'impact_sources'  => array( 'volume' ),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => $v,
		),
		'rising'         => array(
			'cohort'          => 'REC-C1 and REC-C3',
			'purpose'         => 'A rising term: evidence on a matching striking item, or a gap when no page matches.',
			'inputs'          => array( 'growth', 'page', 'volume28' ),
			'thresholds'      => array(),
			'sources'         => array( 'rising' ),
			'impact_sources'  => array(),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => $v,
		),
		'not-indexed'    => array(
			'cohort'          => 'REC-C4',
			'purpose'         => 'Pages Google reports as not indexed, classed by its reason: an error is one fix-first item per page; pages Google chose not to index and addresses it does not know are one fix-first group per site section; pages left out on purpose and other reasons are one Investigate group per section (a left-out page with impressions also gets its own item).',
			'inputs'          => array( 'reason', 'impr' ),
			'thresholds'      => array(),
			'sources'         => array( 'url_inspection' ),
			'impact_sources'  => array(),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => $v,
		),
		'crawler-access' => array(
			'cohort'          => 'REC-C4',
			'purpose'         => 'A page that a search or AI crawler cannot get a normal answer for. Site-wide when the home page fails.',
			'inputs'          => array( 'crawler', 'status', 'challenge', 'impr' ),
			'thresholds'      => array( 'ok_status' => 200 ),
			'sources'         => array( 'crawler_access' ),
			'impact_sources'  => array(),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => $v,
		),
		'bing-crawl'     => array(
			'cohort'          => 'REC-C4',
			'purpose'         => 'Bing reports server errors, broken addresses or a robots.txt block on a page.',
			'inputs'          => array( 'kind', 'count', 'impr' ),
			'thresholds'      => array( 'kinds' => array( '4xx', '5xx', 'blocked' ) ),
			'sources'         => array( 'bing_crawl' ),
			'impact_sources'  => array(),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => $v,
		),
		'clarity-flag'   => array(
			'cohort'          => 'REC-C4',
			'purpose'         => 'Visitors struggle on a page: Clarity flags it on several days in 28.',
			'inputs'          => array( 'days_flagged', 'impr' ),
			'thresholds'      => array( 'days_flagged' => 3 ),
			'sources'         => array( 'clarity' ),
			'impact_sources'  => array(),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => $v,
		),
		'pagespeed-flag' => array(
			'cohort'          => 'REC-C4',
			'purpose'         => 'A page whose mobile PageSpeed score is low.',
			'inputs'          => array( 'mobile_score', 'impr' ),
			'thresholds'      => array( 'mobile_score_below' => 50 ),
			'sources'         => array( 'pagespeed' ),
			'impact_sources'  => array(),
			'support_sources' => array(),
			'status'          => 'live',
			'version'         => $v,
		),
	);
}

/** The feed keys the builder accepts (see the top of this file). */
function insightweb_rec_feed_keys(): array {
	return array( 'gaps', 'rising', 'not_indexed', 'crawler_access', 'bing_crawl', 'clarity_flags', 'pagespeed_flags', 'duplicate_evidence', 'query_pages', 'decay' );
}

/**
 * Crawler access from the two raw checks (pure, bug 26): the inside check and the outside check. A check that has never
 * run (state no_data or not_yet) counts as absent. With one check present its state and freshness are the answer; with
 * both present the state is the inside one (the outside one only when the inside check has not run), and the result is
 * fresh only when both are. Neither present: the inside state, or the outside one when no inside state is given. Used by the live and the
 * daily paths, so they agree.
 *
 * @param array $raw Raw source key => state string or array with state and fresh.
 * @return array{state: string, fresh: bool}|null Null when neither check is given.
 */
function insightweb_rec_crawler_access( array $raw ): ?array {
	$parts = array();
	foreach ( array( 'crawl_inside', 'crawl_outside' ) as $k ) {
		if ( ! array_key_exists( $k, $raw ) || null === $raw[ $k ] ) {
			continue;
		}
		$v          = $raw[ $k ];
		$parts[ $k ] = array(
			'state' => is_array( $v ) ? (string) ( $v['state'] ?? '' ) : (string) $v,
			'fresh' => is_array( $v ) ? (bool) ( $v['fresh'] ?? true ) : true,
		);
	}
	if ( ! $parts ) {
		return null;
	}
	$present = array_filter( $parts, static fn( array $p ): bool => ! in_array( $p['state'], array( 'no_data', 'not_yet' ), true ) );
	if ( ! $present ) {
		return $parts['crawl_inside'] ?? reset( $parts );
	}
	$state = ( $present['crawl_inside'] ?? reset( $present ) )['state']; // the inside check's state when it has run, else the outside one
	$fresh = true;
	foreach ( $present as $p ) {
		$fresh = $fresh && $p['fresh'];
	}
	return array( 'state' => $state, 'fresh' => $fresh );
}

/**
 * Source states as the engine uses them. Accepts the sources feed's own states (gsc, inspect, crawl_inside, crawl_outside,
 * bing_crawl, bing_kw, clarity, psi, rising, redirects; each a state string or an array with state and fresh) and maps
 * them to the engine's names: not_installed, switched_off, not_connected, failed, not_yet (no data yet), ok. Late with
 * rows is ok. Engine names already given are kept. A state it does not know is not_yet (NA), never ok.
 *
 * @param array<string,mixed> $raw Source key => state.
 * @return array<string,string> Engine source => engine state.
 */
function insightweb_rec_norm_states( array $raw ): array {
	$map  = array(
		'not_installed' => 'not_installed',
		'off'           => 'switched_off',
		'switched_off'  => 'switched_off',
		'not_connected' => 'not_connected',
		'failed'        => 'failed',
		'no_data'       => 'not_yet',
		'not_yet'       => 'not_yet',
		'ok'            => 'ok',
	);
	$read = static function ( $v ) use ( $map ): string {
		$s = is_array( $v ) ? (string) ( $v['state'] ?? '' ) : (string) $v;
		return $map[ $s ] ?? 'not_yet';
	};
	$out  = array();
	$keys = array(
		'gsc'      => 'search_console',
		'inspect'  => 'url_inspection',
		'bing_crawl' => 'bing_crawl',
		'bing_kw'  => 'volume',
		'clarity'  => 'clarity',
		'psi'      => 'pagespeed',
		'rising'   => 'rising',
		'redirects' => 'redirects',
	);
	foreach ( $keys as $from => $to ) {
		if ( array_key_exists( $from, $raw ) ) {
			$out[ $to ] = $read( $raw[ $from ] );
		}
	}
	$crawl = insightweb_rec_crawler_access( $raw );
	if ( null !== $crawl ) {
		$out['crawler_access'] = $read( $crawl['state'] );
	}
	foreach ( array( 'search_console', 'url_inspection', 'crawler_access', 'volume', 'clarity', 'pagespeed', 'rising', 'bing_crawl', 'redirects' ) as $k ) {
		if ( array_key_exists( $k, $raw ) && ! isset( $out[ $k ] ) ) {
			$out[ $k ] = $read( $raw[ $k ] );
		}
	}
	return $out;
}

/**
 * The usual click rate a page at this position gets, from the fixed table. Used only where the site's own curve has no
 * value (the fallback). Affects only the fallback and the worked example.
 *
 * @param float $pos Average position.
 * @return float 0 to 1.
 */
function insightweb_rec_expected_ctr( float $pos ): float {
	if ( $pos <= 1.5 ) {
		return 0.28;
	}
	if ( $pos <= 2.5 ) {
		return 0.15;
	}
	if ( $pos <= 3.5 ) {
		return 0.10;
	}
	if ( $pos <= 5.5 ) {
		return 0.06;
	}
	return 0.03;
}

/**
 * The usual click rate at a position. The site's curve at the rounded position when it has a positive value. Where the
 * curve has no value, the fixed table (fallback). Where the curve's value is exactly 0, the rate is Missing: null, no
 * fallback, and the caller sends the item to Investigate with no impact (Keyword Rank F11, owner, 18 Dec 2026).
 *
 * @param array<int,float> $curve Rounded position => click rate (the term or page curve).
 * @param float            $pos   Position.
 * @return array{rate: float|null, baseline: string} baseline is site_curve, fallback or missing (rate null).
 */
function insightweb_rec_usual( array $curve, float $pos ): array {
	$b = (int) round( $pos );
	if ( isset( $curve[ $b ] ) ) {
		$value = (float) $curve[ $b ];
		if ( $value > 0 ) {
			return array(
				'rate'     => $value,
				'baseline' => 'site_curve',
			);
		}
		if ( 0.0 === $value ) {
			return array(
				'rate'     => null,
				'baseline' => 'missing',
			);
		}
	}
	return array(
		'rate'     => insightweb_rec_expected_ctr( $pos ),
		'baseline' => 'fallback',
	);
}

/**
 * Whether a search term is question-shaped: it starts with a question word (whole word, any case) or ends with a question
 * mark. AI answers often take clicks on such searches, so their click estimate may be high (B10).
 *
 * @param string $term The search term.
 */
function insightweb_rec_question_shaped( string $term ): bool {
	$t = trim( $term );
	if ( '' === $t ) {
		return false;
	}
	if ( '?' === mb_substr( $t, -1 ) ) {
		return true;
	}
	return (bool) preg_match( '/^(who|what|when|where|why|how|can|does|is|are|should|which)\b/iu', $t );
}

/** The one line a question-shaped term's facts carry (B10). Text only: never part of impact, place, tier or the comparison. */
const INSIGHTWEB_REC_QUESTION_LINE = 'Click estimate may be high: AI answers often take clicks on question searches.';

/**
 * The spelling-independent form of a page path: lower case, no index file, no trailing slash, and the query only where it
 * is a plain-permalink key (?p=, ?page_id=).
 *
 * @param string $path A site path.
 */
function insightweb_rec_path_key( string $path ): string {
	$path  = explode( '#', $path, 2 )[0];
	$parts = explode( '?', $path, 2 );
	$p     = strtolower( $parts[0] );
	$p     = (string) preg_replace( '#/index\.(html?|php)$#', '/', $p );
	$p     = rtrim( $p, '/' );
	$p     = '' === $p ? '/' : $p;
	$keep  = insightweb_rec_keep_query( strtolower( $parts[1] ?? '' ) ); // a plain-permalink page keeps its ?p= or ?page_id=.
	return '' === $keep ? $p : $p . '?' . $keep;
}

/**
 * The id of an item: 12 hex characters of md5 of the type prefix and the target. Striking, low-ctr and duplicate keep the
 * prefixes they had before (striking, ctr, dup), so stored ids still match. A duplicate group's target is its shared key.
 * Crawler and Bing items add the crawler or the kind as a third part, because one page can have one item per crawler.
 */
function insightweb_rec_id( string $type, string $target, string $part = '' ): string {
	$prefix = array(
		'striking'  => 'striking',
		'low-ctr'   => 'ctr',
		'duplicate' => 'dup',
	)[ $type ] ?? $type;
	return substr( md5( $prefix . '|' . $target . ( '' === $part ? '' : '|' . $part ) ), 0, 12 );
}

/** Click rate from clicks and impressions; 0 when there are no impressions. */
function insightweb_rec_ctr( int $clicks, int $impr ): float {
	return $impr > 0 ? $clicks / $impr : 0.0;
}

/**
 * Confidence: 0.4 when a supporting input is missing; 0.7 when the baseline is the fallback table; otherwise 1.0. Items
 * with no click baseline (fix-first items) have a null baseline and so get 1.0 unless a supporting input is missing.
 */
function insightweb_rec_confidence( bool $support_na, ?string $baseline ): float {
	if ( $support_na ) {
		return 0.4;
	}
	return 'fallback' === $baseline ? 0.7 : 1.0;
}

/** Whether a rule runs, given the source states: not when one of its sources is not installed or switched off. */
function insightweb_rec_rule_runs( string $rule, array $states ): bool {
	$reg = insightweb_rec_registry();
	if ( ! isset( $reg[ $rule ] ) ) {
		return false;
	}
	foreach ( $reg[ $rule ]['sources'] as $src ) {
		if ( in_array( (string) ( $states[ $src ] ?? 'ok' ), INSIGHTWEB_REC_OFF_STATES, true ) ) {
			return false;
		}
	}
	return true;
}

/** Whether a source is NA for the run (not connected, failed, or not there yet). */
function insightweb_rec_na( string $source, array $states ): bool {
	return in_array( (string) ( $states[ $source ] ?? 'ok' ), INSIGHTWEB_REC_NA_STATES, true );
}

/** One item with every field of the contract filled in. Priority is set here, only for ranked items with an impact. */
function insightweb_rec_item( array $f ): array {
	$it = array_merge(
		array(
			'id'           => '',
			'type'         => '',
			'cohort'       => '',
			'target'       => '',
			'title'        => '',
			'detail'       => '',
			'facts'        => '',
			'score'        => 0,
			'rule_id'      => '',
			'rule_version' => 1,
			'rule_set'     => INSIGHTWEB_REC_RULE_SET_VERSION,
			'place'        => 'ranked',
			'impact'       => null,
			'impact_kind'  => 'clicks',
			'confidence'   => 1.0,
			'ease'         => 1,
			'm_c'          => 1,
			'priority'     => null,
			'baseline'     => null,
			'na'           => array(),
			'sources'      => array(),
			'fix_tier'     => null,
			'severity'     => null,
			'impr'         => null,
			'scope'        => null,
			'confirmed'    => null,
			'group_size'   => null,
			'freshness'    => array(),
		),
		$f
	);
	$reg = insightweb_rec_registry();
	if ( isset( $reg[ $it['rule_id'] ] ) ) {
		$it['rule_version'] = $reg[ $it['rule_id'] ]['version'];
	}
	$it['impact']   = null === $it['impact'] ? null : round( (float) $it['impact'], 2 );
	$it['priority'] = ( 'ranked' === $it['place'] && null !== $it['impact'] )
		? round( $it['impact'] * (float) $it['confidence'] * (float) $it['ease'] * (float) $it['m_c'], 2 )
		: null;
	return $it;
}

/** A value as text, or '' when it is not a scalar. */
function insightweb_rec_text( $v ): string {
	return is_scalar( $v ) ? trim( (string) $v ) : '';
}

/** An integer, or null when the value is missing or not numeric. */
function insightweb_rec_int_or_null( $v ): ?int {
	return isset( $v ) && is_numeric( $v ) ? (int) $v : null;
}

/** A decimal, or null when the value is missing or not numeric. */
function insightweb_rec_float_or_null( $v ): ?float {
	return isset( $v ) && is_numeric( $v ) ? (float) $v : null;
}

/** The display score of a fix-first item: a base and up to 40 for impressions. */
function insightweb_rec_fix_score( ?int $impr, int $base ): int {
	return (int) min( 100, $base + min( 40, (int) ( $impr ?? 0 ) / 50 ) );
}

/**
 * Whether a duplicate group is confirmed: one address redirects to another in the group, or every address declares the
 * same canonical and that canonical is in the group. 'differ' when the addresses declare different canonicals (or one
 * outside the group), and 'unknown' when canonical or redirect data is not there (NA).
 *
 * @param array<string, array<string, mixed>> $variants Path => figures of the group.
 * @return string confirmed | differ | unknown
 */
function insightweb_rec_dup_check( array $variants ): string {
	$members = array();
	foreach ( array_keys( $variants ) as $p ) {
		$members[] = insightweb_rec_path_key( (string) $p );
	}
	foreach ( $variants as $f ) {
		$r = insightweb_rec_text( $f['redirect_to'] ?? '' );
		if ( '' !== $r && in_array( insightweb_rec_path_key( $r ), $members, true ) ) {
			return 'confirmed';
		}
	}
	$canon = array();
	foreach ( $variants as $f ) {
		$c = insightweb_rec_text( $f['canonical'] ?? '' );
		if ( '' === $c ) {
			return 'unknown';
		}
		$canon[] = insightweb_rec_path_key( $c );
	}
	$same = array_values( array_unique( $canon ) );
	if ( 1 === count( $same ) && in_array( $same[0], $members, true ) ) {
		return 'confirmed';
	}
	return 'differ';
}

/** A keyword item that has no page in the top 20: the gap record, with its impact from volume x the usual rate at position 5. */
function insightweb_rec_gap( string $target, ?int $impr, ?float $volume, ?float $pos, array $usual, bool $volume_na, array $sources, string $volume_source = 'bing' ): array {
	$na = array();
	// Bing's state says nothing about a Glimpse or Keyword Planner figure already stored (bug 24).
	if ( $volume_na && 'bing' !== $volume_source && null !== $volume ) {
		$volume_na = false;
	}
	if ( $volume_na ) {
		$na[]   = 'volume';
		$volume = null;
	} elseif ( null === $volume ) {
		$na[] = 'volume28';
	}
	// F11: a Missing usual rate (the curve's 0 at position 5) gives no impact, as no volume does: Investigate, never 0.
	$missing_rate = null === $usual['rate'];
	$impact       = null === $volume || $missing_rate ? null : (float) $volume * $usual['rate'];
	$source_names = array(
		'glimpse' => 'Glimpse',
		'kp'      => 'Keyword Planner',
	);
	return insightweb_rec_item(
		array(
			'id'          => insightweb_rec_id( 'gap', $target ),
			'type'        => 'gap',
			'cohort'      => 'REC-C3',
			'target'      => $target,
			/* translators: %s: a search term. */
			'title'       => sprintf( __( 'No page ranks for "%s" yet', 'insightweb' ), $target ),
			'detail'      => null === $volume
				/* translators: no arguments. */
				? __( 'No search volume is known for it yet, so its size cannot be counted. Check the volume source, then decide whether to write about it.', 'insightweb' )
				/* translators: %s: monthly-style search volume over 28 days. */
				: sprintf( __( 'It is searched about %s times in 28 days, and no page of this site ranks in the top 20. A new page, or a section on a close page, is the usual next step.', 'insightweb' ), number_format_i18n( $volume ) ),
			'facts'       => sprintf(
				'Search term: "%s". Search volume over 28 days: %s. Impressions: %s. Average position: %s. No page of this site in the top 20.%s%s',
				$target,
				null === $volume ? __( 'Not recorded', 'insightweb' ) : (string) $volume,
				null === $impr ? __( 'Not yet', 'insightweb' ) : (string) $impr,
				null === $pos ? __( 'Not yet', 'insightweb' ) : number_format( $pos, 1, '.', '' ),
				null !== $volume && isset( $source_names[ $volume_source ] ) ? ' Volume source: ' . $source_names[ $volume_source ] . ' (a monthly figure, scaled to 28 days).' : '',
				$missing_rate ? ' Usual click rate at position 5: Not yet (the site curve has no data there), so no impact is counted.' : '',
				insightweb_rec_question_shaped( $target ) ? ' ' . INSIGHTWEB_REC_QUESTION_LINE : ''
			),
			'score'       => insightweb_si_score(
				array(
					'impr'   => (int) $impr,
					'volume' => (int) $volume,
					'pos'    => $pos,
				)
			)['score'],
			'rule_id'     => 'gap',
			'place'       => null === $impact ? 'investigate' : 'ranked',
			'impact'      => $impact,
			'impact_kind' => 'clicks',
			'confidence'  => insightweb_rec_confidence( false, $usual['baseline'] ),
			'baseline'    => $usual['baseline'],
			'na'          => $na,
			'sources'     => $sources,
			'impr'        => $impr,
		)
	);
}

/** Sort: more impressions first, unknown impressions last, then the id, so the order is the same for the same data. */
function insightweb_rec_cmp_impr( array $a, array $b ): int {
	if ( $a['impr'] !== $b['impr'] ) {
		if ( null === $a['impr'] ) {
			return 1;
		}
		if ( null === $b['impr'] ) {
			return -1;
		}
		return $b['impr'] <=> $a['impr'];
	}
	return strcmp( (string) $a['id'], (string) $b['id'] );
}

/** The severity order of page-quality items: high, then medium, then low. */
function insightweb_rec_sev_rank( ?string $s ): int {
	return array(
		'high'   => 0,
		'medium' => 1,
		'low'    => 2,
	)[ (string) $s ] ?? 3;
}

/**
 * Freshness of each source as the sources feed reports it: true when fresh. A source with no fresh flag is not in the map,
 * and an item treats it as fresh. Late with rows stays ok but is not fresh (Site Health's test).
 *
 * @param array<string,mixed> $raw Source key => state (sources feed names or engine names).
 * @return array<string,bool> Engine source => fresh.
 */
function insightweb_rec_fresh_map( array $raw ): array {
	$keys = array(
		'gsc'       => 'search_console',
		'inspect'   => 'url_inspection',
		'bing_crawl' => 'bing_crawl',
		'bing_kw'   => 'volume',
		'clarity'   => 'clarity',
		'psi'       => 'pagespeed',
		'rising'    => 'rising',
		'redirects' => 'redirects',
	);
	$out  = array();
	foreach ( $keys as $from => $to ) {
		if ( is_array( $raw[ $from ] ?? null ) && array_key_exists( 'fresh', $raw[ $from ] ) ) {
			$out[ $to ] = (bool) $raw[ $from ]['fresh'];
		}
	}
	$crawl = insightweb_rec_crawler_access( $raw );
	if ( null !== $crawl && ( is_array( $raw['crawl_inside'] ?? null ) || is_array( $raw['crawl_outside'] ?? null ) ) ) {
		$out['crawler_access'] = $crawl['fresh'];
	}
	return $out;
}

/**
 * Puts the feed inputs on one item before any sort: its freshness map (source => bool, a source with no flag counts as
 * fresh) and its ease for the rule (the ease filter, per rule id; a value that is not a positive number is ignored and the
 * ease stays 1). Priority is recalculated for ranked items with an impact. Lateness never adds a source to na: only the
 * missing-data states do that, set by the rules. Pure.
 *
 * @param array<string,mixed> $it       Item.
 * @param array<string,bool>  $fresh    Engine source => fresh (see insightweb_rec_fresh_map()).
 * @param array<string,mixed> $ease_map Rule id => ease.
 * @return array<string,mixed> The item.
 */
function insightweb_rec_apply_feed_inputs( array $it, array $fresh, array $ease_map ): array {
	$freshness = array();
	foreach ( (array) $it['sources'] as $src ) {
		$freshness[ $src ] = $fresh[ $src ] ?? true;
	}
	$it['freshness'] = $freshness;
	$ease            = $ease_map[ $it['rule_id'] ] ?? null;
	if ( is_numeric( $ease ) && (float) $ease > 0 ) {
		$it['ease'] = (float) $ease;
	}
	if ( 'ranked' === $it['place'] && null !== $it['impact'] ) {
		$it['priority'] = round( (float) $it['impact'] * (float) $it['confidence'] * (float) $it['ease'] * (float) $it['m_c'], 2 );
	}
	return $it;
}

/**
 * Adds the Opportunity Intelligence keys to each item of a built list, in the same order. The context is read once per
 * scope (type and target), and reused by every item in that scope. Attaching only adds keys that the item does not have, so
 * the order and the existing keys are the same with or without it. With no context provider, the list is returned as it is.
 *
 * @param array<int,array<string,mixed>> $items       A list from insightweb_rec_build().
 * @param callable|null                  $context_for Gives the context for one item (insightweb_rec_oi_context() in the live list).
 * @return array<int,array<string,mixed>>
 */
function insightweb_rec_attach_oi( array $items, ?callable $context_for = null ): array {
	if ( null === $context_for || ! function_exists( 'insightweb_rec_oi_attach' ) ) {
		return $items;
	}
	$memo = array();
	foreach ( $items as $i => $it ) {
		$scope = (string) ( $it['type'] ?? '' ) . '|' . (string) ( $it['target'] ?? '' );
		if ( ! array_key_exists( $scope, $memo ) ) {
			$memo[ $scope ] = $context_for( $it );
		}
		$items[ $i ] = insightweb_rec_oi_attach( $it, $memo[ $scope ] );
	}
	return insightweb_rec_place_by_decision( $items );
}

/**
 * An item whose rules' decision is investigate (a counter-signal, or an input missing) is placed under Investigate, whatever
 * rule it came from: its place becomes investigate and it has no priority. The list then reads fix first, ranked, investigate
 * (the investigate items by impressions). A list with no such item to move is returned as it is. Pure.
 *
 * @param array<int,array<string,mixed>> $items A list after insightweb_rec_oi_attach().
 * @return array<int,array<string,mixed>>
 */
function insightweb_rec_place_by_decision( array $items ): array {
	$moved = false;
	foreach ( $items as $i => $it ) {
		if ( 'investigate' === ( $it['decision'] ?? '' ) && 'investigate' !== ( $it['place'] ?? '' ) ) {
			$items[ $i ]['place']    = 'investigate';
			$items[ $i ]['priority'] = null;
			$moved                   = true;
		}
	}
	if ( ! $moved ) {
		return $items;
	}
	$fix = array();
	$ran = array();
	$inv = array();
	foreach ( $items as $it ) {
		if ( 'investigate' === $it['place'] ) {
			$inv[] = $it;
		} elseif ( 'fix_first' === $it['place'] ) {
			$fix[] = $it;
		} else {
			$ran[] = $it;
		}
	}
	usort( $inv, 'insightweb_rec_cmp_impr' );
	return array_merge( $fix, $ran, $inv );
}

/**
 * Build the list from facts. Pure: no WordPress data, options, database or network (see the top of this file for the feeds).
 *
 * The result is one flat list in this order: the fix-first group (unreachable or not indexed by 28-day impressions; then
 * page-quality items by severity, then impressions; then duplicates, confirmed first, then group size, then impressions),
 * then the ranked items by Priority, then the investigate items. The limit cuts from the end.
 *
 * @param array<int,array<string,mixed>>                                                                                             $keywords Search terms, 28 days.
 * @param array<string,array{clicks?:int,impr?:int,pos?:float|null,canonical?:string,redirect_to?:string}>                           $pages    path => figures, 28 days.
 * @param array{min_impr?:int,min_page_impr?:int,limit?:int,from?:int,to?:int,term_curve?:array,page_curve?:array,sources?:array,rule_set_version?:int,psi_flag?:float,clarity_days?:int} $opt Thresholds, curves, source states and feeds.
 * @return array<int,array<string,mixed>>
 */
function insightweb_rec_build( array $keywords, array $pages, array $opt = array() ): array {
	$min_impr      = (int) ( $opt['min_impr'] ?? 50 );
	$from          = (float) ( $opt['from'] ?? 8 ); // striking distance; the Overview passes the Settings range
	$to            = (float) ( $opt['to'] ?? 20 );
	$min_page_impr = (int) ( $opt['min_page_impr'] ?? 100 );
	$limit         = (int) ( $opt['limit'] ?? 10 );
	$psi_flag      = (float) ( $opt['psi_flag'] ?? 50 );
	$clarity_days  = (int) ( $opt['clarity_days'] ?? 3 );
	$term_curve    = (array) ( $opt['term_curve'] ?? array() );
	$page_curve    = (array) ( $opt['page_curve'] ?? array() );
	$states        = insightweb_rec_norm_states( (array) ( $opt['source_states'] ?? $opt['sources'] ?? array() ) );
	$rule_set      = (int) ( $opt['rule_set_version'] ?? INSIGHTWEB_REC_RULE_SET_VERSION );
	$exclude       = defined( 'INSIGHTWEB_KW_ROLE_EXCLUDE' ) ? (int) INSIGHTWEB_KW_ROLE_EXCLUDE : 128;
	$brand         = defined( 'INSIGHTWEB_SI_ROLE_BRAND' ) ? (int) INSIGHTWEB_SI_ROLE_BRAND : 8; // F8: branded terms are left out of REC-C1 to REC-C3.

	$feed = array();
	foreach ( insightweb_rec_feed_keys() as $key ) {
		$feed[ $key ] = array_values( array_filter( (array) ( $opt[ $key ] ?? array() ), 'is_array' ) );
	}

	// Duplicate evidence (sources feed): redirect targets and, when stored, canonicals, merged onto the page figures.
	$dup_ev = is_array( $opt['duplicate_evidence'] ?? null ) ? $opt['duplicate_evidence'] : array();
	$dup_canon = ! empty( $dup_ev['canonical_available'] );
	foreach ( (array) ( $dup_ev['rows'] ?? array() ) as $row ) {
		$p = is_array( $row ) ? insightweb_rec_text( $row['target'] ?? '' ) : '';
		if ( '' === $p ) {
			continue;
		}
		$pages[ $p ]                = ( $pages[ $p ] ?? array() ) + array( 'clicks' => 0, 'impr' => insightweb_rec_int_or_null( $row['impr'] ?? null ), 'pos' => null );
		$pages[ $p ]['redirect_to'] = insightweb_rec_text( $row['redirects_to'] ?? '' );
		if ( $dup_canon ) {
			$pages[ $p ]['canonical'] = insightweb_rec_text( $row['canonical'] ?? '' );
		}
	}

	$runs = static function ( string $rule ) use ( $states ): bool {
		return insightweb_rec_rule_runs( $rule, $states );
	};

	$usual5 = insightweb_rec_usual( $term_curve, 5.0 );

	// Rising terms with a matching page are evidence on the striking item of the same term. Dismissed terms are left out.
	$rising_page = array();
	if ( $runs( 'rising' ) && ! insightweb_rec_na( 'rising', $states ) ) {
		foreach ( $feed['rising'] as $row ) {
			$t = insightweb_rec_text( $row['target'] ?? '' );
			if ( '' !== $t && 'dismissed' !== insightweb_rec_text( $row['state'] ?? '' ) && '' !== insightweb_rec_text( $row['matching_page'] ?? $row['page'] ?? '' ) ) {
				$rising_page[ $t ] = true;
			}
		}
	}

	// 1. Striking distance (REC-C1).
	$striking = array();
	if ( $runs( 'striking' ) ) {
		$impact_na = insightweb_rec_na( 'search_console', $states );
		foreach ( $keywords as $k ) {
			$pos  = isset( $k['pos'] ) && null !== $k['pos'] ? (float) $k['pos'] : null;
			$impr = (int) ( $k['impr'] ?? 0 );
			if ( null === $pos || $pos < $from || $pos > $to || $impr < $min_impr || ! empty( $k['dismissed'] ) || ( (int) ( $k['roles'] ?? 0 ) & ( $exclude | $brand ) ) ) {
				continue;
			}
			$clicks = (int) ( $k['clicks'] ?? 0 );
			$label  = (string) $k['label'];
			$ctr    = insightweb_rec_ctr( $clicks, $impr );
			$missing_rate = null === $usual5['rate']; // F11: a curve value of 0 at position 5 (Investigate, no impact).
			$score  = insightweb_si_score(
				array(
					'impr'   => $impr,
					'clicks' => $clicks,
					'pos'    => $pos,
					'growth' => $k['growth'] ?? null,
					'trends' => $k['trends'] ?? null,
				)
			)['score'];
			// Keyword Rank (G6, F3): a row that carries the model's stored result is decided by the one eligibility rule. Below the
			// floor it is left out; with no valid score, or coverage under 50%, it is listed under Investigate with no impact; an
			// eligible term keeps its place and shows the model score. A keyword with no stored model result has no valid score, so it is listed under
			// Investigate (the spec); only a row built without a 'kr' key at all (a caller that does not go through keyword_rows) is left as it was.
			$kr_investigate = false;
			if ( isset( $k['kr'] ) && is_array( $k['kr'] ) && function_exists( 'insightweb_si_kr_decision' ) ) {
				$decision = insightweb_si_kr_decision( $k['kr'] );
				if ( 'below_floor' === $decision ) {
					continue;
				}
				$kr_investigate = 'no_score' === $decision;
				$score          = $kr_investigate ? 0 : (int) $k['kr']['score']; // no valid score: nothing is shown, never an invented 0
			}
			$facts  = sprintf( 'Search term: "%s". Average position over 28 days: %.1f. Impressions: %d. Clicks: %d.', $label, $pos, $impr, $clicks );
			$src    = array( 'search_console' );
			if ( isset( $rising_page[ $label ] ) ) {
				$src[]  = 'rising';
				$facts .= ' The trending feed also lists this term with a matching page.';
			}
			if ( insightweb_rec_question_shaped( $label ) ) {
				$facts .= ' ' . INSIGHTWEB_REC_QUESTION_LINE;
			}
			$striking[] = insightweb_rec_item(
				array(
					'id'          => insightweb_rec_id( 'striking', $label ),
					'type'        => 'striking',
					'cohort'      => 'REC-C1',
					'target'      => $label,
					/* translators: %s: a search term. */
					'title'       => sprintf( __( 'Push "%s" onto page one', 'insightweb' ), $label ),
					/* translators: 1: average position, 2: impressions, 3: clicks. */
					'detail'      => sprintf( __( 'Average position %1$s, %2$d impressions and %3$d clicks in 28 days. A better title, a closer match in the opening text and a link or two from related pages is the usual next step.', 'insightweb' ), number_format_i18n( $pos, 1 ), $impr, $clicks ),
					'facts'       => $facts,
					'score'       => $score,
					'rule_id'     => 'striking',
					'place'       => $impact_na || $missing_rate ? 'investigate' : 'ranked',
					'impact'      => $impact_na || $missing_rate ? null : max( 0.0, $impr * ( $usual5['rate'] - $ctr ) ),
					'impact_kind' => 'clicks',
					'confidence'  => insightweb_rec_confidence( false, $usual5['baseline'] ),
					'baseline'    => $usual5['baseline'],
					'na'          => $impact_na ? array( 'search_console' ) : array(),
					'sources'     => $src,
					'impr'        => $impr,
				)
			);
			if ( $kr_investigate ) { // the impact is not ranked on a keyword with no valid score
				$last                        = array_key_last( $striking );
				$striking[ $last ]['place']    = 'investigate';
				$striking[ $last ]['impact']   = null;
				$striking[ $last ]['priority'] = null;
				$striking[ $last ]['facts']   .= ' Keyword score: not enough data yet, so this is not ranked.';
			}
		}
	}

	// 2. Low click rate (REC-C2), and the groups for duplicates.
	$low    = array();
	$groups = array();
	$lowrun = $runs( 'low-ctr' );
	$low_na = insightweb_rec_na( 'search_console', $states );
	foreach ( $pages as $path => $f ) {
		$path = (string) $path;
		$impr = (int) ( $f['impr'] ?? 0 );
		$pos  = isset( $f['pos'] ) && null !== $f['pos'] ? (float) $f['pos'] : null;
		$groups[ insightweb_rec_path_key( $path ) ][ $path ] = $f;
		if ( ! $lowrun || null === $pos || $pos > 10 || $impr < $min_page_impr ) {
			continue;
		}
		$ctr     = insightweb_rec_ctr( (int) ( $f['clicks'] ?? 0 ), $impr );
		$usual   = insightweb_rec_usual( $page_curve, $pos );
		$missing = null === $usual['rate']; // F11: Missing, so the rule cannot judge the click rate: Investigate, no impact.
		$exp     = (float) ( $usual['rate'] ?? 0.0 );
		if ( ! $missing && $ctr >= $exp / 2 ) {
			continue;
		}
		$unknown = $low_na || $missing;
		$low[]   = insightweb_rec_item(
			array(
				'id'          => insightweb_rec_id( 'low-ctr', $path ),
				'type'        => 'low-ctr',
				'cohort'      => 'REC-C2',
				'target'      => $path,
				/* translators: %s: a page address. */
				'title'       => $missing ? sprintf( __( 'Check the click rate on %s', 'insightweb' ), $path ) : sprintf( __( 'Few people click %s', 'insightweb' ), $path ),
				/* translators: 1: average position, 2: impressions, 3: click rate in percent. */
				'detail'      => $missing ? sprintf( __( 'It averages position %1$s with %2$d impressions, and %3$s%% click through. No usual click rate is known at that position yet (this site\'s own curve shows zero there), so it cannot be said whether that is low. Look at its title and description as they appear in search.', 'insightweb' ), number_format_i18n( $pos, 1 ), $impr, number_format_i18n( $ctr * 100, 1 ) )
					/* translators: 1: average position, 2: impressions, 3: click rate in percent, 4: usual click rate in percent. */
					: sprintf( __( 'It averages position %1$s with %2$d impressions, but only %3$s%% click through (about %4$s%% is usual there). Look at its title and description as they appear in search.', 'insightweb' ), number_format_i18n( $pos, 1 ), $impr, number_format_i18n( $ctr * 100, 1 ), number_format_i18n( $exp * 100, 0 ) ),
				'facts'       => $missing
					/* translators: 1: page path, 2: average position, 3: impressions, 4: click rate in percent. */
					? sprintf( __( 'Page path: %1$s. Average position over 28 days: %2$.1f. Impressions: %3$d. Click rate: %4$.1f%%. Usual click rate at that position: Not yet (the site curve has no data there), so no impact is counted.', 'insightweb' ), $path, $pos, $impr, $ctr * 100 )
					/* translators: 1: page path, 2: average position, 3: impressions, 4: click rate in percent, 5: usual click rate in percent. */
					: sprintf( __( 'Page path: %1$s. Average position over 28 days: %2$.1f. Impressions: %3$d. Click rate: %4$.1f%% (usual at that position: about %5$.0f%%).', 'insightweb' ), $path, $pos, $impr, $ctr * 100, $exp * 100 ),
				'score'       => $missing ? (int) min( 40, round( $impr / 50 ) ) : (int) min( 100, round( ( $exp - $ctr ) / $exp * 60 + min( 40, $impr / 50 ) ) ),
				'rule_id'     => 'low-ctr',
				'place'       => $unknown ? 'investigate' : 'ranked',
				'impact'      => $unknown ? null : max( 0.0, $impr * ( $exp - $ctr ) ),
				'impact_kind' => 'clicks',
				'confidence'  => insightweb_rec_confidence( false, $usual['baseline'] ),
				'baseline'    => $usual['baseline'],
				'na'          => $low_na ? array( 'search_console' ) : array(),
				'sources'     => array( 'search_console' ),
				'impr'        => $impr,
			)
		);
	}

	// 3. Duplicate addresses (REC-C3): fix first, no click figure. A group that declares different canonicals is investigate.
	$dups = array();
	if ( $runs( 'duplicate' ) ) {
		foreach ( $groups as $key => $variants ) {
			if ( count( $variants ) < 2 ) {
				continue;
			}
			$paths = array_map( 'strval', array_keys( $variants ) );
			sort( $paths );
			$impr = (int) array_sum( array_map( fn( $f ) => (int) ( $f['impr'] ?? 0 ), $variants ) );
			if ( $impr < $min_page_impr ) {
				continue;
			}
			$check = insightweb_rec_na( 'redirects', $states ) ? 'unknown' : insightweb_rec_dup_check( $variants );
			$dups[] = insightweb_rec_item(
				array(
					'id'          => insightweb_rec_id( 'duplicate', (string) $key ),
					'type'        => 'duplicate',
					'cohort'      => 'REC-C3',
					'target'      => (string) $key,
					/* translators: %s: a page address. */
					'title'       => sprintf( __( 'One page is counted under more than one address: %s', 'insightweb' ), $key ),
					/* translators: 1: the addresses, 2: impressions. */
					'detail'      => sprintf( __( 'Search Console reports %1$s separately (%2$d impressions together), so its figures are split. Check that one address is the canonical one and the others redirect to it.', 'insightweb' ), implode( ', ', $paths ), $impr ),
					'facts'       => sprintf( 'One page appears in Search Console under these addresses: %s. Together they have %d impressions in 28 days.', implode( ', ', $paths ), $impr ),
					'score'       => (int) min( 100, 40 + $impr / 50 ),
					'rule_id'     => 'duplicate',
					'place'       => 'confirmed' === $check ? 'fix_first' : 'investigate', // only a confirmed duplicate is fix first; unknown and differ are investigate (rule set 2).
					'impact_kind' => 'coverage',
					'confidence'  => insightweb_rec_confidence( 'unknown' === $check, null ),
					'na'          => 'unknown' === $check ? array( 'canonical_redirect' ) : array(),
					'sources'     => array( 'search_console' ),
					'fix_tier'    => 'confirmed' === $check ? 3 : null,
					'severity'    => 'medium',
					'impr'        => $impr,
					'confirmed'   => 'confirmed' === $check,
					'group_size'  => count( $variants ),
				)
			);
		}
	}

	// 4. Gaps (REC-C3): a gap record, or a rising term with no matching page. No volume means investigate, never 0.
	$gaps = array();
	if ( $runs( 'gap' ) ) {
		$vol_na = insightweb_rec_na( 'volume', $states );
		foreach ( $feed['gaps'] as $row ) {
			if ( ! empty( $row['has_page'] ) || ( (int) ( $row['roles'] ?? 0 ) & $brand ) ) { // F8: a branded gap term is left out.
				continue;
			}
			$target = insightweb_rec_text( $row['target'] ?? '' );
			if ( '' === $target ) {
				continue;
			}
			$gaps[] = insightweb_rec_gap(
				$target,
				insightweb_rec_int_or_null( $row['impr'] ?? null ),
				insightweb_rec_float_or_null( $row['volume_28d'] ?? $row['volume28'] ?? null ),
				insightweb_rec_float_or_null( $row['position'] ?? $row['pos'] ?? null ),
				$usual5,
				$vol_na,
				array( 'volume', 'search_console' ),
				(string) ( $row['volume_source'] ?? 'bing' )
			);
		}
		if ( $runs( 'rising' ) ) {
			foreach ( $feed['rising'] as $row ) {
				$target = insightweb_rec_text( $row['target'] ?? '' );
				if ( '' === $target || 'dismissed' === insightweb_rec_text( $row['state'] ?? '' ) || '' !== insightweb_rec_text( $row['matching_page'] ?? $row['page'] ?? '' ) ) {
					continue;
				}
				$gaps[] = insightweb_rec_gap(
					$target,
					insightweb_rec_int_or_null( $row['impr'] ?? null ),
					insightweb_rec_float_or_null( $row['volume_28d'] ?? $row['volume28'] ?? null ),
					null,
					$usual5,
					$vol_na,
					array( 'rising', 'volume' )
				);
			}
		}
		// Keyword Rank (G6): a gap term the model has a stored result for shows that score (none when it has no valid score),
		// so this list and the Keywords table agree. Display only: it sorts and ranks nothing.
		$kr_gap = array();
		foreach ( $feed['gaps'] as $row ) {
			if ( isset( $row['kr'] ) && is_array( $row['kr'] ) ) {
				$kr_gap[ insightweb_rec_id( 'gap', insightweb_rec_text( $row['target'] ?? '' ) ) ] = $row['kr'];
			}
		}
		foreach ( $gaps as $gi => $g ) {
			if ( isset( $kr_gap[ $g['id'] ] ) ) {
				$gaps[ $gi ]['score'] = null === ( $kr_gap[ $g['id'] ]['score'] ?? null ) ? 0 : (int) $kr_gap[ $g['id'] ]['score'];
			}
		}
		// One record per term: a gap and a rising row for the same term are one issue; the sources are joined.
		$by_id = array();
		foreach ( $gaps as $g ) {
			if ( isset( $by_id[ $g['id'] ] ) ) {
				$by_id[ $g['id'] ]['sources'] = array_values( array_unique( array_merge( $by_id[ $g['id'] ]['sources'], $g['sources'] ) ) );
				continue;
			}
			$by_id[ $g['id'] ] = $g;
		}
		$gaps = array_values( $by_id );
	}

	// 5. Pages that cannot be reached or indexed (REC-C4). Each page is classed by Google's reason
	// (insightweb_rec_index_class()): an error is one tier-1 item per page; the rest are one group per class and site
	// section, so a section of noindex pages is one item, not hundreds. A group's id comes from class and section only,
	// so it stays when pages join or leave. A page left out on purpose that still had impressions also gets its own
	// tier-2 item.
	$tier1     = array();
	$ni_tier2  = array();
	$ni_invest = array();
	if ( $runs( 'not-indexed' ) ) {
		$ni_groups = array();
		foreach ( $feed['not_indexed'] as $row ) {
			$target = insightweb_rec_text( $row['target'] ?? '' );
			if ( '' === $target ) {
				continue;
			}
			$impr   = insightweb_rec_int_or_null( $row['impr'] ?? null );
			$reason = insightweb_rec_text( $row['reason'] ?? '' );
			$class  = insightweb_rec_not_indexed_class( $reason, $target );
			if ( 'error' === $class ) {
				$tier1[] = insightweb_rec_item(
					array(
						'id'          => insightweb_rec_id( 'not-indexed', $target ),
						'type'        => 'not-indexed',
						'cohort'      => 'REC-C4',
						'target'      => $target,
						/* translators: %s: a page address. */
						'title'       => sprintf( __( 'Google has not indexed %s', 'insightweb' ), $target ),
						/* translators: %s: the reason Search Console gives. */
						'detail'      => sprintf( __( 'Search Console reports this page as not indexed: %s. A page that is not indexed gets no search visits, so this comes before the other fixes.', 'insightweb' ), $reason ),
						/* translators: 1: page path, 2: URL Inspection reason, 3: 28-day impressions or "Not yet". */
						'facts'       => sprintf( __( 'Page path: %1$s. Reason given by URL Inspection: %2$s. Impressions in 28 days: %3$s.', 'insightweb' ), $target, $reason, null === $impr ? __( 'Not yet', 'insightweb' ) : (string) $impr ),
						'score'       => insightweb_rec_fix_score( $impr, 60 ),
						'rule_id'     => 'not-indexed',
						'place'       => 'fix_first',
						'impact_kind' => 'indexing',
						'confidence'  => 1.0,
						'sources'     => array( 'url_inspection' ),
						'fix_tier'    => 1,
						'severity'    => 'high',
						'impr'        => $impr,
						'index_class' => $class,
					)
				);
				continue;
			}
			if ( 'intended' === $class && null !== $impr && $impr > 0 ) {
				$ni_tier2[] = insightweb_rec_item(
					array(
						'id'          => insightweb_rec_id( 'not-indexed', $target ),
						'type'        => 'not-indexed',
						'cohort'      => 'REC-C4',
						'target'      => $target,
						/* translators: %s: a page address. */
						'title'       => sprintf( __( 'A page left out of the index still shows in search: %s', 'insightweb' ), $target ),
						/* translators: 1: the reason Search Console gives, 2: impressions. */
						'detail'      => sprintf( __( 'Search Console reports this page as not indexed (%1$s), yet it had %2$d impressions in 28 days. Check whether it should be indexed after all, or whether another address shows in its place.', 'insightweb' ), $reason, $impr ),
						'facts'       => sprintf( 'Page path: %s. Reason given by URL Inspection: %s. Impressions in 28 days: %d.', $target, $reason, $impr ),
						'score'       => insightweb_rec_fix_score( $impr, 40 ),
						'rule_id'     => 'not-indexed',
						'place'       => 'fix_first',
						'impact_kind' => 'indexing',
						'confidence'  => 1.0,
						'sources'     => array( 'url_inspection' ),
						'fix_tier'    => 2,
						'severity'    => 'medium',
						'impr'        => $impr,
						'index_class' => $class,
					)
				);
			}
			$key = $class . ':' . insightweb_rec_section( $target );
			if ( ! isset( $ni_groups[ $key ] ) ) {
				$ni_groups[ $key ] = array(
					'class'      => $class,
					'section'    => insightweb_rec_section( $target ),
					'members'    => array(),
					'reasons'    => array(),
					'impr'       => null,
					'impr_known' => 0,
				);
			}
			$ni_groups[ $key ]['members'][]          = $target;
			$ni_groups[ $key ]['reasons'][ $reason ] = true;
			if ( null !== $impr ) {
				$ni_groups[ $key ]['impr'] = (int) $ni_groups[ $key ]['impr'] + $impr;
				++$ni_groups[ $key ]['impr_known'];
			}
		}
		foreach ( $ni_groups as $key => $g ) {
			$item = insightweb_rec_not_indexed_group( (string) $key, $g );
			if ( 'investigate' === $item['place'] ) {
				$ni_invest[] = $item;
			} else {
				$ni_tier2[] = $item;
			}
		}
		// Tier 2 of not indexed: Google's choice first (found but not indexed, by impressions), then the pages left out with
		// impressions, then the addresses Google does not know, ordered by page count (the larger section first). Agreed
		// with the orchestrator on 11 Dec 2026: unknown groups stay in fix first, tier 2, and out of the click-ranked list,
		// since an address Google does not know has no clicks to rank by.
		$rank = array(
			'google_choice' => 0,
			'intended'      => 1,
			'unknown'       => 2,
		);
		usort(
			$ni_tier2,
			fn( $a, $b ) => ( $rank[ $a['index_class'] ] ?? 3 ) <=> ( $rank[ $b['index_class'] ] ?? 3 )
				?: ( 'unknown' === $a['index_class'] ? (int) $b['group_size'] <=> (int) $a['group_size'] : 0 )
				?: insightweb_rec_cmp_impr( $a, $b )
		);
	}

	// 6. Crawler access (REC-C4, fix first, tier 1): one item per crawler and page; site-wide when the home page fails.
	if ( $runs( 'crawler-access' ) ) {
		foreach ( $feed['crawler_access'] as $row ) {
			$target  = insightweb_rec_text( $row['target'] ?? '' );
			$crawler = insightweb_rec_text( $row['crawler'] ?? '' );
			$status  = insightweb_rec_int_or_null( $row['code'] ?? $row['status'] ?? null );
			$problem = insightweb_rec_text( $row['problem'] ?? '' );
			$chall   = 'challenge' === $problem || ! empty( $row['challenge'] );
			$flag    = '' !== $problem || $chall || ( null !== $status && 200 !== $status );
			if ( '' === $target || '' === $crawler || ! $flag ) {
				continue;
			}
			$impr = insightweb_rec_int_or_null( $row['impr'] ?? null );
			$home = '/' === $target;
			$site = $home || ! empty( $row['site_wide'] );
			if ( $chall ) {
				$answer = __( 'a challenge page', 'insightweb' );
			} elseif ( null !== $status ) {
				/* translators: %d: an HTTP status code. */
				$answer = sprintf( __( 'HTTP status %d', 'insightweb' ), $status );
			} else {
				$answer = __( 'no answer', 'insightweb' );
			}
			$detail = sprintf( /* translators: 1: crawler name, 2: the answer the page gave. */ __( 'Requested the way %1$s requests it, the page answered with %2$s. A crawler that gets this answer cannot read the page. Check bot protection, firewall rules and robots.txt.', 'insightweb' ), $crawler, $answer );
			if ( $home ) {
				$detail .= ' ' . __( 'Because it is the home page, the problem is site-wide.', 'insightweb' );
			}
			$tier1[] = insightweb_rec_item(
				array(
					'id'          => insightweb_rec_id( 'crawler-access', $target, $crawler ),
					'type'        => 'crawler-access',
					'cohort'      => 'REC-C4',
					'target'      => $target,
					/* translators: %s: a crawler name. */
					'title'       => $home
						/* translators: %s: name of the crawler. */
						? sprintf( __( '%s cannot reach the home page', 'insightweb' ), $crawler )
						/* translators: 1: a crawler name, 2: a page address. */
						: sprintf( __( '%1$s cannot reach %2$s', 'insightweb' ), $crawler, $target ),
					'detail'      => $detail,
					'facts'       => sprintf( 'Page path: %s. Crawler: %s. Answer: %s.', $target, $crawler, $answer ),
					'score'       => insightweb_rec_fix_score( $impr, 70 ),
					'rule_id'     => 'crawler-access',
					'place'       => 'fix_first',
					'impact_kind' => 'technical',
					'confidence'  => 1.0,
					'sources'     => array( 'crawler_access' ),
					'fix_tier'    => 1,
					'severity'    => 'high',
					'impr'        => $impr,
					'scope'       => $home ? 'site' : 'page',
				)
			);
		}
	}

	// 7. Bing crawl errors and blocks (REC-C4, fix first, tier 1).
	if ( $runs( 'bing-crawl' ) ) {
		foreach ( $feed['bing_crawl'] as $row ) {
			// Bing crawl stats are per site: a null target is the site, a site-wide fix-first item.
			$finding = insightweb_rec_text( $row['finding'] ?? '' );
			$kind    = array(
				'code-4xx'      => '4xx',
				'code-5xx'      => '5xx',
				'robots-blocked' => 'blocked',
				'4xx'           => '4xx',
				'5xx'           => '5xx',
				'blocked'       => 'blocked',
			)[ '' !== $finding ? $finding : insightweb_rec_text( $row['kind'] ?? '' ) ] ?? '';
			if ( '' === $kind ) {
				continue;
			}
			$site   = ! isset( $row['target'] ) || '' === insightweb_rec_text( $row['target'] ?? '' );
			$target = $site ? 'site' : insightweb_rec_text( $row['target'] );
			$where  = $site ? __( 'the site', 'insightweb' ) : $target;
			$count  = (int) ( $row['days_with'] ?? $row['count'] ?? 0 );
			$impr   = insightweb_rec_int_or_null( $row['impr'] ?? null );
			$title  = array(
				/* translators: %s: a page address or the site. */
				'4xx'     => sprintf( __( 'Bing finds broken addresses on %s', 'insightweb' ), $where ),
				/* translators: %s: a page address or the site. */
				'5xx'     => sprintf( __( 'Bing gets server errors on %s', 'insightweb' ), $where ),
				/* translators: %s: a page address or the site. */
				'blocked' => sprintf( __( 'robots.txt blocks Bing on %s', 'insightweb' ), $where ),
			)[ $kind ];
			$tier1[] = insightweb_rec_item(
				array(
					'id'          => insightweb_rec_id( 'bing-crawl', $target, $kind ),
					'type'        => 'bing-crawl',
					'cohort'      => 'REC-C4',
					'target'      => $target,
					'title'       => $title,
					/* translators: %d: how many days in 28 Bing reported it. */
					'detail'      => sprintf( __( 'Bing Webmaster Tools reports this on %d days in 28. Fix the cause so the page can be crawled and indexed.', 'insightweb' ), $count ),
					/* translators: 1: page path, 2: Bing crawl issue kind, 3: report count, 4: 28-day impressions or "Not yet". */
					'facts'       => sprintf( __( 'Page path: %1$s. Bing crawl result: %2$s, reported %3$d times. Impressions in 28 days: %4$s.', 'insightweb' ), $target, $kind, $count, null === $impr ? __( 'Not yet', 'insightweb' ) : (string) $impr ),
					'score'       => insightweb_rec_fix_score( $impr, 60 ),
					'rule_id'     => 'bing-crawl',
					'place'       => 'fix_first',
					'impact_kind' => 'technical',
					'confidence'  => 1.0,
					'sources'     => array( 'bing_crawl' ),
					'fix_tier'    => 1,
					'severity'    => 'high',
					'impr'        => $impr,
					'scope'       => 'site' === $target ? 'site' : 'page',
				)
			);
		}
	}

	// 8. Page quality (REC-C4, fix first, tier 2): Clarity flags and PageSpeed flags.
	$tier2 = array();
	if ( $runs( 'clarity-flag' ) ) {
		foreach ( $feed['clarity_flags'] as $row ) {
			$target = insightweb_rec_text( $row['target'] ?? '' );
			$days   = (int) ( $row['flagged_days'] ?? $row['days_flagged'] ?? 0 );
			if ( '' === $target || $days < $clarity_days ) {
				continue;
			}
			$impr    = insightweb_rec_int_or_null( $row['impr'] ?? null );
			$tier2[] = insightweb_rec_item(
				array(
					'id'          => insightweb_rec_id( 'clarity-flag', $target ),
					'type'        => 'clarity-flag',
					'cohort'      => 'REC-C4',
					'target'      => $target,
					/* translators: %s: a page address. */
					'title'       => sprintf( __( 'Visitors struggle on %s', 'insightweb' ), $target ),
					/* translators: %d: days in 28 on which Clarity flagged the page. */
					'detail'      => sprintf( __( 'Clarity flags this page on %d of the last 28 days (rage clicks, dead clicks, quick returns or similar). Look at the recordings and fix what stops people.', 'insightweb' ), $days ),
					/* translators: 1: page path, 2: flagged day count, 3: impressions or "Not yet". */
					'facts'       => sprintf( __( 'Page path: %1$s. Clarity flag on %2$d of 28 days. Impressions: %3$s.', 'insightweb' ), $target, $days, null === $impr ? __( 'Not yet', 'insightweb' ) : (string) $impr ),
					'score'       => insightweb_rec_fix_score( $impr, 40 ),
					'rule_id'     => 'clarity-flag',
					'place'       => 'fix_first',
					'impact_kind' => 'engagement',
					'confidence'  => 1.0,
					'sources'     => array( 'clarity' ),
					'fix_tier'    => 2,
					'severity'    => 'medium',
					'impr'        => $impr,
				)
			);
		}
	}
	if ( $runs( 'pagespeed-flag' ) ) {
		foreach ( $feed['pagespeed_flags'] as $row ) {
			$target = insightweb_rec_text( $row['target'] ?? '' );
			$score  = insightweb_rec_int_or_null( $row['mobile_score'] ?? null );
			if ( '' === $target || null === $score || $score >= $psi_flag ) {
				continue;
			}
			$impr    = insightweb_rec_int_or_null( $row['impr'] ?? null );
			$tier2[] = insightweb_rec_item(
				array(
					'id'          => insightweb_rec_id( 'pagespeed-flag', $target ),
					'type'        => 'pagespeed-flag',
					'cohort'      => 'REC-C4',
					'target'      => $target,
					/* translators: 1: a page address, 2: a score out of 100. */
					'title'       => sprintf( __( 'The mobile speed score on %1$s is %2$d', 'insightweb' ), $target, $score ),
					/* translators: %d: the score below which the page is flagged. */
					'detail'      => sprintf( __( 'Google PageSpeed scores this page under %d on mobile. Slow pages lose visitors before they read. Start with the largest image or script the report names.', 'insightweb' ), (int) $psi_flag ),
					/* translators: 1: page path, 2: mobile PageSpeed score, 3: impressions or "Not yet". */
					'facts'       => sprintf( __( 'Page path: %1$s. Mobile PageSpeed score: %2$d. Impressions: %3$s.', 'insightweb' ), $target, $score, null === $impr ? __( 'Not yet', 'insightweb' ) : (string) $impr ),
					'score'       => insightweb_rec_fix_score( $impr, 40 ),
					'rule_id'     => 'pagespeed-flag',
					'place'       => 'fix_first',
					'impact_kind' => 'technical',
					'confidence'  => 1.0,
					'sources'     => array( 'pagespeed' ),
					'fix_tier'    => 2,
					'severity'    => $score < 50 ? 'high' : 'medium',
					'impr'        => $impr,
				)
			);
		}
	}

	// Sorting. Fix first: tier 1 by impressions; tier 2 by severity then impressions; tier 3 (duplicates, below) confirmed
	// first, then group size, then impressions. Ranked: Priority, then impact, then id. Investigate: impressions, then id.
	usort( $tier1, 'insightweb_rec_cmp_impr' );
	usort(
		$tier2,
		fn( $a, $b ) => insightweb_rec_sev_rank( $a['severity'] ) <=> insightweb_rec_sev_rank( $b['severity'] ) ?: insightweb_rec_cmp_impr( $a, $b )
	);
	usort(
		$dups,
		function ( $a, $b ) {
			$c = (int) $b['confirmed'] <=> (int) $a['confirmed'];
			if ( 0 !== $c ) {
				return $c;
			}
			$c = (int) $b['group_size'] <=> (int) $a['group_size'];
			return 0 !== $c ? $c : insightweb_rec_cmp_impr( $a, $b );
		}
	);

	$fix_first = array();
	$ranked    = array();
	$invest    = $ni_invest;
	foreach ( array_merge( $tier1, $ni_tier2, $tier2 ) as $it ) {
		$fix_first[] = $it;
	}
	foreach ( $dups as $it ) {
		if ( 'investigate' === $it['place'] ) {
			$invest[] = $it;
		} else {
			$fix_first[] = $it;
		}
	}
	foreach ( array_merge( $low, $striking ) as $it ) {
		if ( 'investigate' === $it['place'] ) {
			$invest[] = $it;
		} else {
			$ranked[] = $it;
		}
	}
	foreach ( $gaps as $it ) {
		if ( 'investigate' === $it['place'] ) {
			$invest[] = $it;
		} else {
			$ranked[] = $it;
		}
	}
	// 4. Real conflicts (REC-C3, rule set 2): two of this site's addresses share one query's clicks and the lead swaps
	// between them (B8). Ranked by the clicks outside the leading address over 28 days.
	$conflicts = array();
	if ( $runs( 'real-conflict' ) ) {
		$brand_fn = is_callable( $opt['brand_check'] ?? null ) ? $opt['brand_check'] : null; // the live list passes the site's brand check
		foreach ( (array) ( $opt['query_pages'] ?? array() ) as $q ) {
			if ( ! is_array( $q ) ) {
				continue;
			}
			$hit = insightweb_rec_real_conflict( (string) ( $q['query'] ?? '' ), (array) ( $q['pages'] ?? array() ), (array) ( $q['daily'] ?? array() ), (array) ( $q['titles'] ?? array() ), $brand_fn );
			if ( null === $hit ) {
				continue;
			}
			$lead_pct    = (int) round( 100 * ( $hit['total'] - $hit['impact'] ) / $hit['total'] );
			$conflicts[] = insightweb_rec_item(
				array(
					'id'          => insightweb_rec_id( 'real-conflict', $hit['query'] ),
					'type'        => 'real-conflict',
					'cohort'      => 'REC-C3',
					'target'      => $hit['query'],
					/* translators: %s: a search term. */
					'title'       => sprintf( __( 'Two of your pages share the clicks for "%s"', 'insightweb' ), $hit['query'] ),
					/* translators: 1: a search term, 2: clicks in 28 days, 3: number of addresses, 4: changes of the leading address. */
					'detail'      => sprintf( __( 'For "%1$s", Search Console counts %2$s clicks across %3$d addresses of this site in 28 days, and the leading address changed %4$d times. Merge the weaker page into the stronger one with a redirect, or link the weaker page to the stronger one. Do not weaken either page.', 'insightweb' ), $hit['query'], number_format_i18n( $hit['total'] ), count( $hit['pages'] ), $hit['changes'] ),
					/* translators: 1: a search term, 2: clicks in 28 days, 3: the leading address, 4: its share of the clicks, 5: changes of the leading address, 6: the addresses with clicks. */
					'facts'       => sprintf( __( 'Query "%1$s": %2$d clicks in 28 days. The leading address is %3$s with %4$d%% of them, and it changed %5$d times. Addresses with clicks: %6$s.', 'insightweb' ), $hit['query'], $hit['total'], $hit['leader'], $lead_pct, $hit['changes'], implode( ', ', $hit['pages'] ) ),
					'score'       => (int) min( 100, 40 + $hit['total'] / 10 ),
					'rule_id'     => 'real-conflict',
					'place'       => 'ranked',
					'impact_kind' => 'clicks',
					'impact'      => $hit['impact'],
					'confidence'  => insightweb_rec_confidence( false, null ),
					'na'          => array(),
					'sources'     => array( 'search_console' ),
					'severity'    => 'medium',
				)
			);
		}
	}
	// 5. Content decay (REC-C9, rule decay, Plan B9): a page getting fewer search clicks than it did. The feed has already left
	// out pages with an open issue, a redirect, a young page or too little history (rec-sources.php); the gates are in its shaper.
	$decay = array();
	if ( $runs( 'decay' ) ) {
		foreach ( $feed['decay'] as $row ) {
			$t = insightweb_rec_text( $row['target'] ?? '' );
			if ( '' === $t ) {
				continue;
			}
			$yoy     = ! empty( $row['yoy'] );
			$recent  = number_format_i18n( (float) $row['recent_avg'], 0 );
			$earlier = number_format_i18n( (float) $row['earlier_avg'], 0 );
			$span    = sprintf( '%s to %s', (string) $row['baseline_from'], (string) $row['baseline_to'] );
			$now     = sprintf( '%s to %s', (string) $row['recent_from'], (string) $row['recent_to'] );
			if ( $yoy ) {
				$detail = sprintf(
					/* translators: 1: recent clicks a month, 2: recent months, 3: earlier clicks a month, 4: earlier months. */
					__( 'Recent clicks were %1$s a month (%2$s), against %3$s a month in the same three months a year earlier (%4$s). Those are the same months of the year, so the season is ruled out.', 'insightweb' ),
					$recent,
					$now,
					$earlier,
					$span
				);
			} else {
				$detail = sprintf(
					/* translators: 1: recent clicks a month, 2: recent months, 3: earlier clicks a month, 4: earlier months. */
					__( 'Recent clicks were %1$s a month (%2$s), against %3$s a month in the page\'s best earlier three months (%4$s). The site has less than 15 months of history, so there is no year-earlier figure and the season is not ruled out.', 'insightweb' ),
					$recent,
					$now,
					$earlier,
					$span
				);
			}
			$detail .= ' ' . __( 'Do these by hand, in order, and nothing is automated: check the search terms that lost clicks (listed in the facts), update the page\'s facts and intent, add internal links from pages that gained, then request indexing.', 'insightweb' );
			$terms   = array();
			foreach ( (array) ( $row['terms'] ?? array() ) as $x ) {
				$terms[] = sprintf( '%s (%s fewer clicks)', (string) $x['term'], number_format_i18n( (int) $x['lost'], 0 ) );
			}
			$facts = sprintf(
				/* translators: 1: page address, 2: terms that lost clicks. */
				__( 'Page path: %1$s. Search terms that lost the most clicks over the three months: %2$s.', 'insightweb' ),
				$t,
				$terms ? implode( '; ', $terms ) : __( 'none recorded', 'insightweb' )
			);
			$decay[] = insightweb_rec_item(
				array(
					'id'          => insightweb_rec_id( 'decay', $t ),
					'type'        => 'decay',
					'cohort'      => 'REC-C9',
					'target'      => $t,
					/* translators: %s: page path or target label. */
					'title'       => sprintf( __( '%s is getting fewer search clicks than it did', 'insightweb' ), $t ),
					'detail'      => $detail,
					'facts'       => $facts,
					'score'       => (int) min( 100, 40 + (float) $row['impact'] / 10 ),
					'rule_id'     => 'decay',
					'place'       => 'ranked',
					'impact_kind' => 'clicks',
					'impact'      => (float) $row['impact'],
					'confidence'  => (float) $row['confidence'],
					'baseline'    => (string) $row['baseline'],
					'na'          => array(),
					'sources'     => array( 'search_console', 'redirects' ),
					'severity'    => 'medium',
				)
			);
		}
	}
	$ranked = array_merge( $ranked, $conflicts, $decay );
	// Freshness and ease go on before the sorts: the ease changes Priority, and Priority orders the ranked items.
	$fresh_map = insightweb_rec_fresh_map( (array) ( $opt['source_states'] ?? $opt['sources'] ?? array() ) );
	$ease_map  = (array) ( $opt['ease'] ?? array() );
	$feed      = static fn( array $it ): array => insightweb_rec_apply_feed_inputs( $it, $fresh_map, $ease_map );
	$fix_first = array_map( $feed, $fix_first );
	$ranked    = array_map( $feed, $ranked );
	$invest    = array_map( $feed, $invest );

	usort(
		$ranked,
		fn( $a, $b ) => ( (float) ( $b['priority'] ?? -1 ) <=> (float) ( $a['priority'] ?? -1 ) )
			?: ( (float) ( $b['impact'] ?? -1 ) <=> (float) ( $a['impact'] ?? -1 ) )
			?: strcmp( (string) $a['id'], (string) $b['id'] )
	);
	usort( $invest, 'insightweb_rec_cmp_impr' );

	$out = array_merge( $fix_first, $ranked, $invest );
	foreach ( $out as $i => $it ) {
		$out[ $i ]['rule_set'] = $rule_set;
	}
	// The daily run asks for a quota per rule: every rule gets a place in the stored list, and the list is not cut by the
	// limit, so no rule's items are lost to another's. Screens ask for no quota and get the first $limit, as before.
	$per_rule = (int) ( $opt['per_rule'] ?? 0 );
	if ( $per_rule > 0 ) {
		return insightweb_rec_quota( $out, $per_rule )['items'];
	}
	return array_slice( $out, 0, max( 1, $limit ) );
}

/**
 * The list with a quota per rule, and what the quota left out (pure): the kept items, how many each rule lost, and the
 * ids of the issues it lost. The daily run stores the items, shows the counts and keeps the cut issues as they are.
 *
 * @param array $kw    As insightweb_rec_build().
 * @param array $pages As insightweb_rec_build().
 * @param array $opt   As insightweb_rec_build(); per_rule above 0.
 * @return array{items: array[], cut: array<string,int>, cut_ids: array<string,string[]>}
 */
function insightweb_rec_build_quota( array $kw, array $pages, array $opt ): array {
	$per_rule = max( 1, (int) ( $opt['per_rule'] ?? 0 ) );
	$all      = insightweb_rec_build( $kw, $pages, array( 'per_rule' => 0, 'limit' => PHP_INT_MAX ) + $opt );
	return insightweb_rec_quota( $all, $per_rule );
}

/**
 * One grouped not-indexed item: every page of one class in one site section (pure). Google's choice and unknown
 * addresses are fix first, tier 2; pages left out on purpose and reasons not listed are Investigate.
 *
 * @param string $key Group key, class:section.
 * @param array  $g   class, section, members (paths), reasons (reason => true), impr (sum, or null when not known).
 */
function insightweb_rec_not_indexed_group( string $key, array $g ): array {
	$class   = (string) $g['class'];
	$members = array_values( array_unique( array_map( 'strval', (array) $g['members'] ) ) );
	sort( $members );
	$n       = count( $members );
	$where   = 'home' === $g['section'] ? '/' : '/' . $g['section'] . '/';
	$reasons = implode( '; ', array_filter( array_keys( (array) $g['reasons'] ), 'strlen' ) );
	$impr    = null === $g['impr'] ? null : (int) $g['impr'];
	$known   = (int) ( $g['impr_known'] ?? 0 );
	/* translators: 1: total impressions, 2: pages with known impressions, 3: total pages in group. */
	$impr_tx = null === $impr ? __( 'Not yet', 'insightweb' ) : sprintf( __( '%1$d (a figure for %2$d of %3$d pages)', 'insightweb' ), $impr, $known, $n );
	$hash    = md5( implode( "\n", $members ) );
	$texts   = array(
		/* translators: 1: number of pages, 2: a site section such as /news/. */
		'google_choice' => array( _n( '%1$d page in %2$s that Google found but has not indexed', '%1$d pages in %2$s that Google found but has not indexed', $n, 'insightweb' ), __( 'Google found or crawled these pages and chose not to index them yet. Make each one clearly worth indexing: more of its own content, links from indexed pages, no near copies.', 'insightweb' ), 2 ),
		/* translators: 1: number of pages, 2: a site section such as /news/. */
		'unknown'       => array( _n( '%1$d page in %2$s that Google does not know yet', '%1$d pages in %2$s that Google does not know yet', $n, 'insightweb' ), __( 'Google has not seen these addresses. Add them to the sitemap and link to them from a page that is indexed.', 'insightweb' ), 2 ),
		/* translators: 1: number of pages, 2: a site section such as /news/. */
		'intended'      => array( _n( '%1$d page in %2$s is left out on purpose: check this is meant', '%1$d pages in %2$s are left out on purpose: check this is meant', $n, 'insightweb' ), __( 'These pages are left out by the site itself (noindex, a redirect or another canonical address). Nothing to fix if that is meant.', 'insightweb' ), null ),
		/* translators: 1: number of pages, 2: a site section such as /news/. */
		'other'         => array( _n( '%1$d page in %2$s is not indexed for another reason', '%1$d pages in %2$s are not indexed for another reason', $n, 'insightweb' ), __( 'Search Console gives a reason InsightWeb does not class yet. Read it and decide.', 'insightweb' ), null ),
	);
	$t      = $texts[ $class ] ?? $texts['other'];
	$detail = $t[1] . ( '' === $reasons ? '' : ' ' . sprintf( /* translators: %s: the reasons Search Console gives. */ __( 'Reason given: %s.', 'insightweb' ), $reasons ) );
	return insightweb_rec_item(
		array(
			'id'          => insightweb_rec_id( 'not-indexed', $key ),
			'type'        => 'not-indexed',
			'cohort'      => 'REC-C4',
			'target'      => $key,
			'title'       => sprintf( $t[0], $n, $where ),
			'detail'      => $detail,
			'facts'       => sprintf( 'Site section: %s. Pages: %d. Reason given by URL Inspection: %s. Impressions in 28 days, all pages together: %s. Examples: %s.', $where, $n, '' === $reasons ? 'none given' : $reasons, $impr_tx, implode( ', ', array_slice( $members, 0, 5 ) ) ),
			'score'       => insightweb_rec_fix_score( $impr, null === $t[2] ? 20 : 40 ),
			'rule_id'     => 'not-indexed',
			'place'       => null === $t[2] ? 'investigate' : 'fix_first',
			'impact_kind' => 'indexing',
			'confidence'  => 1.0,
			'sources'     => array( 'url_inspection' ),
			'fix_tier'    => $t[2],
			'severity'    => null === $t[2] ? null : 'medium',
			'impr'        => $impr,
			'group_key'   => $key,
			'members'     => array_slice( $members, 0, 50 ), // a sample: the true count and a hash of all of them are below
			'member_count' => $n,
			'members_hash' => $hash,
			'group_size'  => $n,
			'index_class' => $class,
			'section'     => (string) $g['section'],
			'reasons'     => array_values( array_filter( array_keys( (array) $g['reasons'] ), 'strlen' ) ),
		)
	);
}

/**
 * Keep at most $per_rule items of each rule, in the order given (each rule's own best first), and count what each rule
 * lost (pure). The rule is the item's rule_id, else its type. Every kept item carries cut = false.
 *
 * @param array[] $items    Ordered engine items.
 * @param int     $per_rule Items kept per rule.
 * @return array{items: array[], cut: array<string,int>, cut_ids: array<string,string[]>} The kept items and, per rule
 *         that lost any, how many and which issue ids.
 */
function insightweb_rec_quota( array $items, int $per_rule ): array {
	$kept = array();
	$seen = array();
	$cut  = array();
	$ids  = array();
	foreach ( $items as $it ) {
		$rule = (string) ( ( $it['rule_id'] ?? '' ) !== '' ? $it['rule_id'] : ( $it['type'] ?? '' ) );
		$seen[ $rule ] = ( $seen[ $rule ] ?? 0 ) + 1;
		if ( $seen[ $rule ] > $per_rule ) {
			$cut[ $rule ] = ( $cut[ $rule ] ?? 0 ) + 1;
			$id           = function_exists( 'insightweb_rec_item_id' ) ? insightweb_rec_item_id( $it ) : (string) ( $it['id'] ?? '' );
			if ( '' !== $id ) {
				$ids[ $rule ][] = $id;
			}
			continue;
		}
		$it['cut'] = false;
		$kept[]    = $it;
	}
	return array(
		'items'   => $kept,
		'cut'     => $cut,
		'cut_ids' => $ids,
	);
}

/**
 * One page, one place: groups items by the page they are about, without merging the records. Each group has a primary
 * item (a duplicate group's item first, then the largest impact) and its other items as linked. A page appears once,
 * in the place of its primary item, in the order of that primary item in the list.
 *
 * @param array<int,array<string,mixed>> $items A list from insightweb_rec_build().
 * @return array<int,array{page: string, primary: array<string,mixed>, linked: array<int,array<string,mixed>>, place: string}>
 */
function insightweb_rec_one_page( array $items ): array {
	$key_of = static function ( array $it ): string {
		if ( 'site' === ( $it['scope'] ?? null ) || 'site' === ( $it['target'] ?? null ) ) {
			return 'site|';
		}
		if ( in_array( $it['type'], array( 'striking', 'gap' ), true ) ) {
			return 'kw|' . mb_strtolower( (string) $it['target'] );
		}
		return 'page|' . insightweb_rec_path_key( (string) $it['target'] );
	};
	$groups = array();
	foreach ( $items as $i => $it ) {
		$groups[ $key_of( $it ) ][] = $i;
	}
	$out = array();
	foreach ( $groups as $key => $idx ) {
		$best = null;
		foreach ( $idx as $i ) {
			if ( null === $best ) {
				$best = $i;
				continue;
			}
			$a = $items[ $i ];
			$b = $items[ $best ];
			$a_dup = 'duplicate' === $a['type'];
			$b_dup = 'duplicate' === $b['type'];
			if ( $a_dup !== $b_dup ? $a_dup : ( (float) ( $a['impact'] ?? -1 ) > (float) ( $b['impact'] ?? -1 ) ) ) {
				$best = $i;
			}
		}
		$linked = array();
		foreach ( $idx as $i ) {
			if ( $i !== $best ) {
				$linked[] = $items[ $i ];
			}
		}
		$out[] = array(
			'page'    => (string) $key,
			'primary' => $items[ $best ],
			'linked'  => $linked,
			'place'   => (string) $items[ $best ]['place'],
			'_at'     => $best,
		);
	}
	usort( $out, fn( $a, $b ) => $a['_at'] <=> $b['_at'] );
	return array_map(
		fn( $g ) => array(
			'page'    => $g['page'],
			'primary' => $g['primary'],
			'linked'  => $g['linked'],
			'place'   => $g['place'],
		),
		$out
	);
}

/**
 * The list for this site, from the stored rows. Empty until Search Console rows are stored.
 *
 * With $per_rule above 0 (the daily run) each rule keeps at most that many items, the list is not cut by $limit, and
 * every striking-distance term is read (a term the read left out would look gone); insightweb_rec_daily_list() gives
 * the same list with what the quota left out. With $per_rule 0 (the screens) the first $limit items come back, as before.
 *
 * @param int $limit    How many at most, when there is no quota.
 * @param int $per_rule Items kept per rule; 0 for no quota.
 * @return array<int,array<string,mixed>>
 */
function insightweb_recommendations( int $limit = 10, int $per_rule = 0 ): array {
	return $per_rule > 0 ? insightweb_rec_daily_list( $per_rule )['items'] : insightweb_rec_live_list( $limit, 0 )['items'];
}

/**
 * The daily run's list: a quota per rule, with how many items each rule lost and which issue ids, so the run keeps the
 * cut issues as they are and expires only the ones it did not find at all.
 *
 * @param int $per_rule Items kept per rule (at least 1).
 * @return array{items: array[], cut: array<string,int>, cut_ids: array<string,string[]>}
 */
function insightweb_rec_daily_list( int $per_rule ): array {
	return insightweb_rec_live_list( 0, max( 1, $per_rule ) );
}

/**
 * The search terms in striking distance, mapped to the rule's fields. With $min_impr above 0 (the daily run) the read also
 * drops what the striking rule skips anyway: terms under $min_impr impressions, dismissed terms and terms in an excluded
 * role, so a large site holds only the terms the rule can use (audit B1-G4). With 0 (the screens) it reads every term in
 * range, up to the screens' scan limit, as before.
 *
 * @param int $from     Striking distance, from.
 * @param int $to       Striking distance, to.
 * @param int $min_impr Impressions floor for the narrowed read; 0 for the screens' read.
 * @return array<int,array<string,mixed>>
 */
function insightweb_rec_keyword_rows( int $from, int $to, int $min_impr ): array {
	global $wpdb;
	$narrow  = $min_impr > 0;
	$exclude = defined( 'INSIGHTWEB_KW_ROLE_EXCLUDE' ) ? (int) INSIGHTWEB_KW_ROLE_EXCLUDE : 128;
	$brand   = defined( 'INSIGHTWEB_SI_ROLE_BRAND' ) ? (int) INSIGHTWEB_SI_ROLE_BRAND : 8; // F8: the narrowed read leaves brand terms out, as the rule does.
	$mask    = $exclude | $brand;
	$sql     = 'SELECT label, impr28, clicks28, pos28, roles, dismissed FROM %i WHERE impr28 > 0 AND pos28 >= %d AND pos28 <= %d'
		. ( $narrow ? ' AND impr28 >= %d AND COALESCE(dismissed, 0) = 0 AND (COALESCE(roles, 0) & %d) = 0' : '' )
		. ' ORDER BY impr28 DESC' . ( $narrow ? '' : ' LIMIT ' . INSIGHTWEB_REC_SCAN );
	$args    = array( insightweb_si_table( 'keywords' ), $from, $to );
	if ( $narrow ) {
		array_push( $args, $min_impr, $mask );
	}
	$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- $sql is built from fixed strings only.
	$kr   = insightweb_rec_kr_by_labels( array_map( static fn( $r ) => (string) $r->label, $rows ) ); // Keyword Rank: the stored result, for the striking rule.
	$kw   = array();
	foreach ( $rows as $r ) {
		$kw[] = ( function_exists( 'insightweb_si_kr_from_columns' ) ? array( 'kr' => $kr[ (string) $r->label ] ?? insightweb_si_kr_from_columns( array() ) ) : array() ) + array(
			'label'     => (string) $r->label,
			'impr'      => (int) $r->impr28,
			'clicks'    => (int) $r->clicks28,
			'pos'       => null === $r->pos28 ? null : (float) $r->pos28,
			'roles'     => (int) $r->roles,
			'dismissed' => (int) $r->dismissed,
		);
	}
	return $kw;
}

/**
 * The stored Keyword Rank results for keywords by label, each in the model result's shape (insightweb_si_kr_from_columns()).
 * A label with no row is left out of the answer: the caller treats it as having no valid score.
 *
 * @param string[] $labels Keyword labels.
 * @return array<string, array>
 */
function insightweb_rec_kr_by_labels( array $labels ): array {
	global $wpdb;
	$out = array();
	if ( ! function_exists( 'insightweb_si_kr_from_columns' ) ) {
		return $out;
	}
	foreach ( array_chunk( array_values( array_unique( $labels ) ), 400 ) as $chunk ) {
		$in   = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT k.label, s.score, s.kr_status, s.kr_coverage, s.kr_num, s.kr_den FROM %i k LEFT JOIN %i s ON s.kw_id = k.id WHERE k.label IN ({$in})", insightweb_si_table( 'keywords' ), insightweb_si_table( 'scores' ), ...$chunk ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- the placeholders are built from the count.
		foreach ( $rows as $r ) {
			$out[ (string) $r['label'] ] = insightweb_si_kr_from_columns( $r );
		}
	}
	return $out;
}

/**
 * Gap rows with the stored Keyword Rank result of their keyword added, where the row names one (kw_id).
 *
 * @param array<int,array> $gaps Gap feed rows.
 * @return array<int,array>
 */
function insightweb_rec_attach_kr_to_gaps( array $gaps ): array {
	global $wpdb;
	$ids = array_values( array_unique( array_filter( array_map( static fn( $g ) => (int) ( $g['kw_id'] ?? 0 ), $gaps ) ) ) );
	if ( ! $ids || ! function_exists( 'insightweb_si_kr_from_columns' ) ) {
		return $gaps;
	}
	$by = array();
	foreach ( array_chunk( $ids, 400 ) as $chunk ) {
		$in   = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT k.id, s.score, s.kr_status, s.kr_coverage, s.kr_num, s.kr_den FROM %i k LEFT JOIN %i s ON s.kw_id = k.id WHERE k.id IN ({$in})", insightweb_si_table( 'keywords' ), insightweb_si_table( 'scores' ), ...$chunk ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- the placeholders are built from the count.
		foreach ( $rows as $r ) {
			$by[ (int) $r['id'] ] = insightweb_si_kr_from_columns( $r );
		}
	}
	foreach ( $gaps as $i => $g ) {
		$id = (int) ( $g['kw_id'] ?? 0 );
		if ( isset( $by[ $id ] ) ) {
			$gaps[ $i ]['kr'] = $by[ $id ];
		}
	}
	return $gaps;
}

/**
 * The list from the stored rows (shared by the screens and the daily run). Empty until Search Console rows are stored.
 *
 * @param int $limit    How many at most, when there is no quota.
 * @param int $per_rule Items kept per rule; 0 for no quota.
 * @return array{items: array[], cut: array<string,int>, cut_ids: array<string,string[]>}
 */
function insightweb_rec_live_list( int $limit, int $per_rule ): array {
	global $wpdb;
	$none = array(
		'items'   => array(),
		'cut'     => array(),
		'cut_ids' => array(),
	);
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return $none;
	}
	list( $from, $to ) = function_exists( 'insightweb_si_quick_range' ) ? insightweb_si_quick_range() : array( 8, 20 );
	$floor = 50; // The striking rule's impressions floor (REC-C1, the builder's min_impr); the narrowed read uses the same one.
	$kw    = insightweb_rec_keyword_rows( $from, $to, $per_rule > 0 ? $floor : 0 );
	$pages  = function_exists( 'insightweb_si_page_metrics' ) ? insightweb_si_page_metrics( array(), 28 ) : array();
	$curve  = function_exists( 'insightweb_si_ctr_curve' ) ? insightweb_si_ctr_curve() : array();
	$pcurve = function_exists( 'insightweb_si_page_ctr_curve' ) ? insightweb_si_page_ctr_curve() : array();
	// The sources feed (includes/functions/rec-sources.php) gives every feed and the source states in one array.
	$feeds  = (array) apply_filters( 'insightweb_rec_feeds', function_exists( 'insightweb_rec_feeds' ) ? insightweb_rec_feeds() : array() );
	$opt    = array_intersect_key( $feeds, array_flip( insightweb_rec_feed_keys() ) );
	$opt   += array(
		'limit'            => $limit,
		'min_impr'         => $floor,
		'per_rule'         => max( 0, $per_rule ),
		'from'             => $from,
		'to'               => $to,
		'term_curve'       => $curve,
		'page_curve'       => $pcurve,
		'source_states'    => (array) apply_filters( 'insightweb_rec_source_states', (array) ( $feeds['source_states'] ?? array() ) ),
		'rule_set_version' => insightweb_rec_rule_set_version(),
		'ease'             => (array) apply_filters( 'insightweb_rec_ease', array() ),
		'brand_check'      => function_exists( 'insightweb_si_is_brand' ) ? 'insightweb_si_is_brand' : null,
	);
	if ( ! empty( $opt['gaps'] ) ) {
		$opt['gaps'] = insightweb_rec_attach_kr_to_gaps( (array) $opt['gaps'] ); // Keyword Rank (G6): the gap items show the model score.
	}
	// The quota is applied before Opportunity Intelligence, so only the kept items are read for it. It adds keys only, so
	// the order is the one the rules gave.
	$res          = $per_rule > 0 ? insightweb_rec_build_quota( $kw, $pages, $opt ) : array( 'items' => insightweb_rec_build( $kw, $pages, $opt ) ) + $none;
	$res['items'] = insightweb_rec_attach_oi( $res['items'], function_exists( 'insightweb_rec_oi_context' ) ? 'insightweb_rec_oi_context' : null );
	// Section 14.5.2: attach read-only Rank Math SEO Score evidence where available (never alters rank ordering).
	$rm_scores = (array) ( $feeds['rankmath_scores'] ?? array() );
	if ( $rm_scores ) {
		foreach ( $res['items'] as &$it ) {
			$target = (string) ( $it['target'] ?? $it['page'] ?? '' );
			if ( '' !== $target && isset( $rm_scores[ $target ] ) && is_array( $rm_scores[ $target ] ) ) {
				$rm_score = isset( $rm_scores[ $target ]['score'] ) && is_numeric( $rm_scores[ $target ]['score'] ) ? (int) $rm_scores[ $target ]['score'] : null;
				$it['rankmath_score'] = $rm_score;
				$it['rankmath_flag']  = function_exists( 'insightweb_rec_rankmath_score_flag' ) ? insightweb_rec_rankmath_score_flag( $rm_score ) : ( null === $rm_score ? 'missing' : 'unconfigured' );
			}
		}
		unset( $it );
	}
	$res['items'] = (array) apply_filters( 'insightweb_recommendations', $res['items'] );
	return $res;
}

/** The rule set version for the live list: the constant, through the filter insightweb_rec_rule_set_version. */
function insightweb_rec_rule_set_version(): int {
	return (int) apply_filters( 'insightweb_rec_rule_set_version', INSIGHTWEB_REC_RULE_SET_VERSION );
}

/**
 * The prompt for one item: only its own facts, no site name, address or visitor data. The Opportunity Intelligence text
 * (the rules' decision, pattern and sentences, built from the item only) comes after the facts, when the item has it.
 */
function insightweb_rec_prompt( array $rec ): string {
	$text = "You advise on search performance for a website. Below are facts about one finding, taken from Search Console. In under 120 words, plain language, say the most likely reasons and the one or two safest things to try first. Do not invent figures. Do not ask for more information.\n\nFinding: " . (string) $rec['title'] . "\n" . (string) $rec['facts'];
	$oi   = function_exists( 'insightweb_rec_oi_prompt_text' ) ? insightweb_rec_oi_prompt_text( $rec ) : '';
	if ( '' !== $oi ) {
		$text .= "\n" . $oi;
	}
	return $text;
}

/** The transient that holds an explanation for one user and item. */
function insightweb_rec_explain_key( string $id ): string {
	return 'insightweb_explain_' . get_current_user_id() . '_' . preg_replace( '/[^a-f0-9]/', '', $id );
}

// The Explain with AI button: administrators only, nonce checked, one item, the text built here.
add_action(
	'admin_post_insightweb_explain',
	function () {
		check_admin_referer( 'insightweb_explain' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'insightweb' ), '', array( 'response' => 403 ) );
		}
		$id   = isset( $_POST['rec'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_POST['rec'] ) ) ) : '';
		$text = null;
		foreach ( insightweb_recommendations( 10 ) as $r ) {
			if ( $r['id'] === $id ) {
				$text = insightweb_ai_generate_text( insightweb_rec_prompt( $r ) );
				break;
			}
		}
		if ( is_wp_error( $text ) ) {
			set_transient( insightweb_rec_explain_key( $id ), array( 'error' => $text->get_error_message() ), 10 * MINUTE_IN_SECONDS );
		} elseif ( is_string( $text ) && '' !== trim( $text ) ) {
			set_transient( insightweb_rec_explain_key( $id ), array( 'text' => mb_substr( trim( $text ), 0, 2000 ) ), 10 * MINUTE_IN_SECONDS );
		}
		$back = function_exists( 'insightweb_si_url' ) ? insightweb_si_url( 'overview' ) : admin_url( 'admin.php' );
		wp_safe_redirect( $back . '#insightweb-rec-' . $id );
		exit;
	}
);
