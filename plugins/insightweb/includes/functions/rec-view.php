<?php
/**
 * Recommendations: what the screens show, worked out from the stored issues. Every function here is pure: it takes the
 * rows the store returns (insightweb_rec_list()) or engine items, and gives back text and lists for the Recommendations
 * tab (admin/pages/recommendations.php) and the Overview box (admin/sections/overview/recommendations.php). Nothing
 * here reads or writes the database, so the tests need no WordPress (tests/rec-view-test.php).
 *
 * The three places: fix first (tier one as one list, then page quality and duplicates side by side), ranked by priority,
 * and investigate (not ranked: an input is missing). One page appears in one place (insightweb_rec_one_page()).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How many rows one list on the screen shows at most. */
const INSIGHTWEB_REC_VIEW_MAX = 50;

/** The state views of the tab, in order: key => lifecycle state. */
function insightweb_rec_view_states(): array {
	return array(
		'open'     => 'open',
		'deferred' => 'deferred',
		'rejected' => 'rejected',
		'done'     => 'done',
		'checked'  => 'checked',
		'gone'     => 'no-longer-applies',
	);
}

/** The label of a state view. */
function insightweb_rec_view_state_label( string $view ): string {
	$state = insightweb_rec_view_states()[ $view ] ?? 'open';
	return function_exists( 'insightweb_rec_state_label' ) ? insightweb_rec_state_label( $state ) : $state;
}

/**
 * How many issues each state view holds.
 *
 * @param array[] $rows Rows from insightweb_rec_list().
 * @return array<string,int> View key => count.
 */
function insightweb_rec_view_counts( array $rows ): array {
	$out = array_fill_keys( array_keys( insightweb_rec_view_states() ), 0 );
	$by  = array_flip( insightweb_rec_view_states() );
	foreach ( $rows as $r ) {
		$s = (string) ( $r['state'] ?? '' );
		if ( isset( $by[ $s ] ) ) {
			++$out[ $by[ $s ] ];
		}
	}
	return $out;
}

/** The impact in words: "About 12 extra clicks in 28 days". Empty when the impact is not known. */
function insightweb_rec_view_impact( $impact, string $kind = 'clicks' ): string {
	if ( null === $impact || ! is_numeric( $impact ) ) {
		return '';
	}
	$n = (float) $impact;
	$t = number_format_i18n( $n >= 10 ? round( $n ) : round( $n, 1 ), $n >= 10 || floor( $n ) === $n ? 0 : 1 );
	if ( '' === $kind || 'clicks' === $kind ) {
		/* translators: %s: a number of clicks. */
		return sprintf( __( 'About %s extra clicks in 28 days', 'insightweb' ), $t );
	}
	/* translators: 1: a number, 2: what is counted (the impact kind). */
	return sprintf( __( 'About %1$s extra %2$s in 28 days', 'insightweb' ), $t, $kind );
}

/** Confidence in words. The engine gives 1.0, 0.7 or 0.4 (insightweb_rec_confidence()). */
function insightweb_rec_view_confidence( $confidence ): string {
	if ( null === $confidence || ! is_numeric( $confidence ) ) {
		return '';
	}
	$c = (float) $confidence;
	if ( $c >= 0.95 ) {
		return __( 'All inputs known', 'insightweb' );
	}
	if ( $c >= 0.55 ) {
		return __( 'One input from a fallback', 'insightweb' );
	}
	return __( 'One input missing', 'insightweb' );
}

/**
 * The label for a content-gap figure that comes from the fallback table (F33). The spec labels the table "Fallback"
 * (Keyword Rank F11): it is a benchmark, not this site's data.
 */
function insightweb_rec_view_gap_estimate(): string {
	return __( 'Fallback estimate (benchmark, not this site\'s data)', 'insightweb' );
}

/**
 * Which click curve the impact was measured against, in words. Empty when the item has no click baseline. A content
 * gap measured against the fallback table is labelled as an estimate from a benchmark (F33).
 */
function insightweb_rec_view_baseline( $baseline, string $type = '' ): string {
	if ( 'site_curve' === $baseline ) {
		return __( 'Measured against this site\'s own click curve', 'insightweb' );
	}
	if ( 'fallback' === $baseline ) {
		if ( 'gap' === $type ) {
			return insightweb_rec_view_gap_estimate() . ': this site\'s own curve has no value at this position';
		}
		return __( 'Measured against the fallback table, because this site has too few rows for its own curve', 'insightweb' );
	}
	return '';
}

/** The evidence state in words. */
function insightweb_rec_view_evidence( string $state ): string {
	switch ( $state ) {
		case 'supported':
			return __( 'Supported: nothing challenges the basis', 'insightweb' );
		case 'mixed':
			return __( 'Mixed: one signal challenges the basis', 'insightweb' );
		case 'contradicted':
			return __( 'Contradicted: several signals challenge the basis', 'insightweb' );
		case 'inconclusive':
			return __( 'Inconclusive: some inputs are missing', 'insightweb' );
	}
	return '';
}

/** The name of a source, as the screens print it. */
function insightweb_rec_view_source_label( string $src ): string {
	$labels = array(
		'search_console' => __( 'Search Console', 'insightweb' ),
		'gsc'            => __( 'Search Console', 'insightweb' ),
		'redirects'      => __( 'Redirects', 'insightweb' ),
		'volume'         => __( 'Search volume', 'insightweb' ),
		'rising'         => __( 'Trending terms', 'insightweb' ),
		'url_inspection' => __( 'URL Inspection', 'insightweb' ),
		'crawler_access' => __( 'Crawler access check', 'insightweb' ),
		'bing_crawl'     => __( 'Bing crawl report', 'insightweb' ),
		'clarity'        => __( 'Clarity', 'insightweb' ),
		'pagespeed'      => __( 'PageSpeed', 'insightweb' ),
		'ga4'            => __( 'GA4', 'insightweb' ),
	);
	return $labels[ $src ] ?? ucfirst( str_replace( '_', ' ', $src ) );
}

/** Why a source stopped a rule today, in words (failed, late, not connected, no data yet). */
function insightweb_rec_view_source_why( string $state ): string {
	$words = array(
		'failed'        => __( 'last run failed', 'insightweb' ),
		'late'          => __( 'data is late', 'insightweb' ),
		'not_connected' => __( 'not connected', 'insightweb' ),
		'not_yet'       => __( 'no data yet', 'insightweb' ),
	);
	return $words[ $state ] ?? $words['not_yet'];
}

/**
 * The line for a latest run that failed and judged nothing (pure): when, why (each source that stopped it, with its
 * state), and the date of the list still shown. $why is the stored source => state map of that attempt.
 *
 * @param array  $why          Source => state (search_console => late, ...).
 * @param string $run_date     Date the failed run ran.
 * @param string $accepted_date Date of the last accepted run.
 */
function insightweb_rec_view_failed_line( array $why, string $run_date, string $accepted_date ): string {
	$parts = array();
	foreach ( $why as $src => $state ) {
		$parts[] = insightweb_rec_view_source_label( (string) $src ) . ', ' . insightweb_rec_view_source_why( (string) $state );
	}
	return $parts
		/* translators: 1: date of the failed run, 2: why each source stopped it, 3: date of the list still shown. */
		? sprintf( __( 'Nothing was judged in the run on %1$s: %2$s. The list is from the last accepted run on %3$s.', 'insightweb' ), $run_date, implode( '; ', $parts ), $accepted_date )
		/* translators: 1: date of the failed run, 2: date of the list still shown. */
		: sprintf( __( 'Nothing was judged in the run on %1$s. The list is from the last accepted run on %2$s.', 'insightweb' ), $run_date, $accepted_date );
}

/**
 * What the last accepted run could not judge, and what the per-rule quota left out (pure).
 *
 * @param array $entry    The attempt's kept entry (insightweb_rec_attempt_rules()): rules, cut, why, per_rule.
 * @param array $registry The rule registry.
 * @param array $labels   Rule id => name, as the tab prints it.
 * @return array{not_judged: string[], cut: string[]} One line per rule.
 */
function insightweb_rec_view_run_rules( array $entry, array $registry, array $labels ): array {
	$out = array(
		'not_judged' => array(),
		'cut'        => array(),
		'sources'    => array(), // plain names of the sources that stopped a rule, once each
	);
	$why = (array) ( $entry['why'] ?? array() );
	foreach ( (array) ( $entry['rules'] ?? array() ) as $rule => $judged ) {
		if ( $judged ) {
			continue;
		}
		$parts = array();
		foreach ( (array) ( $registry[ $rule ]['sources'] ?? array() ) as $src ) {
			if ( isset( $why[ $src ] ) ) {
				$parts[]           = insightweb_rec_view_source_label( (string) $src ) . ', ' . insightweb_rec_view_source_why( (string) $why[ $src ] );
				$out['sources'][] = insightweb_rec_view_source_label( (string) $src );
			}
		}
		$name = (string) ( $labels[ $rule ] ?? $rule );
		$out['not_judged'][] = $parts
			/* translators: 1: a kind of recommendation, 2: its sources and why each stopped it. */
			? sprintf( __( '%1$s: not judged today (%2$s). Its open items stay as they were.', 'insightweb' ), $name, implode( '; ', $parts ) )
			/* translators: %s: a kind of recommendation. */
			: sprintf( __( '%s: not judged today. Its open items stay as they were.', 'insightweb' ), $name );
	}
	$out['sources'] = array_values( array_unique( $out['sources'] ) );
	$per = (int) ( $entry['per_rule'] ?? 0 );
	foreach ( (array) ( $entry['cut'] ?? array() ) as $rule => $n ) {
		if ( (int) $n <= 0 || $per <= 0 ) {
			continue;
		}
		/* translators: 1: a kind of recommendation, 2: items kept, 3: items found. */
		$out['cut'][] = sprintf( __( '%1$s: %2$s shown of %3$s.', 'insightweb' ), (string) ( $labels[ $rule ] ?? $rule ), number_format_i18n( $per ), number_format_i18n( $per + (int) $n ) );
	}
	return $out;
}

/**
 * The sources of an item, each with its freshness flag. A source with no flag counts as fresh (the engine's rule).
 *
 * @param array $item Engine item or stored payload.
 * @return array<int,array{key:string,label:string,fresh:bool}>
 */
function insightweb_rec_view_sources( array $item ): array {
	$fresh = is_array( $item['freshness'] ?? null ) ? $item['freshness'] : array();
	$out   = array();
	foreach ( (array) ( $item['sources'] ?? array() ) as $src ) {
		if ( ! is_scalar( $src ) || '' === (string) $src ) {
			continue;
		}
		$src   = (string) $src;
		$out[] = array(
			'key'   => $src,
			'label' => insightweb_rec_view_source_label( $src ),
			'fresh' => ! array_key_exists( $src, $fresh ) || (bool) $fresh[ $src ],
		);
	}
	return $out;
}

/** A figure of a context entry as text: whole numbers plain, small fractions as a percentage. */
function insightweb_rec_view_num( $v ): string {
	if ( ! is_numeric( $v ) ) {
		return is_scalar( $v ) ? (string) $v : '';
	}
	$f = (float) $v;
	if ( $f > 0 && $f < 1 ) {
		return number_format_i18n( $f * 100, 1 ) . '%';
	}
	return number_format_i18n( $f, floor( $f ) === $f ? 0 : 1 );
}

/**
 * The evidence of an item, sorted into what supports it, what is context, and what is missing. Context entries come from
 * Opportunity Intelligence (label, state, role, current, previous, text); the item's own "na" notes are missing inputs.
 * The pattern entries and source status lines are left out of "context": the first are the rules' own working, the
 * second are printed with the sources.
 *
 * @param array $item Engine item or stored payload.
 * @return array{for:string[],context:string[],missing:string[],against:string[]}
 */
function insightweb_rec_view_evidence_lists( array $item ): array {
	$out = array(
		'for'     => array(),
		'context' => array(),
		'missing' => array(),
		'against' => array(),
	);
	$facts = $item['facts'] ?? '';
	if ( is_array( $facts ) ) {
		$facts = implode( ' ', array_filter( array_map( static fn( $f ) => is_scalar( $f ) ? (string) $f : '', $facts ), 'strlen' ) );
	}
	if ( is_scalar( $facts ) && '' !== trim( (string) $facts ) ) {
		$out['for'][] = trim( (string) $facts );
	}
	foreach ( (array) ( $item['context'] ?? array() ) as $key => $e ) {
		if ( ! is_array( $e ) ) {
			continue;
		}
		$key   = (string) $key;
		$role  = (string) ( $e['role'] ?? 'context' );
		$label = (string) ( $e['label'] ?? '' );
		$text  = trim( (string) ( $e['text'] ?? '' ) );
		if ( 0 === strpos( $key, 'item_na_' ) ) {
			continue; // printed once, from the item's own "na" list below
		}
		if ( 'missing' === $role ) {
			if ( 0 !== strpos( $key, 'pattern_' ) && '' !== $text ) {
				$out['missing'][] = $text;
			}
			continue;
		}
		if ( 0 === strpos( $key, 'pattern_' ) || 0 === strpos( $key, 'status_' ) ) {
			continue;
		}
		$line = $label;
		if ( null !== ( $e['current'] ?? null ) && null !== ( $e['previous'] ?? null ) ) {
			/* translators: 1: what is measured, 2: the figure now, 3: the figure before. */
			$line = sprintf( __( '%1$s: %2$s now, %3$s before.', 'insightweb' ), $label, insightweb_rec_view_num( $e['current'] ), insightweb_rec_view_num( $e['previous'] ) );
			$line = '' !== $text ? $line . ' ' . $text : $line;
		} elseif ( '' !== $text ) {
			$line = '' !== $label ? $label . ': ' . $text : $text;
		}
		if ( '' === $line ) {
			continue;
		}
		$out[ 'supporting' === $role ? 'for' : 'context' ][] = $line;
	}
	foreach ( (array) ( $item['na'] ?? array() ) as $note ) {
		if ( is_string( $note ) && '' !== trim( $note ) && ! in_array( trim( $note ), $out['missing'], true ) ) {
			$out['missing'][] = trim( $note );
		}
	}
	foreach ( (array) ( $item['counter_signals'] ?? array() ) as $c ) {
		if ( is_scalar( $c ) && '' !== trim( (string) $c ) ) {
			$out['against'][] = trim( (string) $c );
		}
	}
	return $out;
}

/**
 * The screen an item's fix starts on: [tab, query args, label]. REC-C1 goes to Keywords quick wins, REC-C2 and duplicates
 * to Pages, content gaps to Keywords gaps, Clarity flags to Clarity, pages not indexed to the Pages list of pages that
 * are not indexed (index status).
 *
 * @param array $item Needs type; cohort is used when the type is not known.
 * @return array{tab:string,args:array<string,string>,label:string}
 */
function insightweb_rec_view_link( array $item ): array {
	$type   = (string) ( $item['type'] ?? '' );
	$cohort = (string) ( $item['cohort'] ?? '' );
	$to     = static function ( string $tab, array $args, string $label ): array {
		return array(
			'tab'   => $tab,
			'args'  => $args,
			'label' => $label,
		);
	};
	switch ( $type ) {
		case 'striking':
			return $to( 'keywords', array( 'view' => 'quick' ), __( 'Open Keywords, quick wins', 'insightweb' ) );
		case 'gap':
			return $to( 'keywords', array( 'view' => 'gap' ), __( 'Open Keywords, gaps', 'insightweb' ) );
		case 'rising':
			return $to( 'rising', array(), __( 'Open Trending', 'insightweb' ) );
		case 'low-ctr':
		case 'duplicate':
			return $to( 'pages', array(), __( 'Open Pages', 'insightweb' ) );
		case 'not-indexed':
			// A group of one site section opens the not-indexed pages of that section (the Pages search matches paths).
			$section = (string) ( $item['section'] ?? '' );
			return '' === $section || 'home' === $section
				? $to( 'pages', array( 'view' => 'unindexed' ), __( 'Open index status', 'insightweb' ) )
				/* translators: %s: a site section such as /news/. */
				: $to( 'pages', array( 'view' => 'unindexed', 's' => '/' . $section . '/' ), sprintf( __( 'Open index status for %s', 'insightweb' ), '/' . $section . '/' ) );
		case 'clarity-flag':
			return $to( 'clarity', array( 'view' => 'flagged' ), __( 'Open Clarity', 'insightweb' ) );
		case 'pagespeed-flag':
			return $to( 'pages', array( 'view' => 'flagged' ), __( 'Open Pages, page quality', 'insightweb' ) );
		case 'crawler-access':
		case 'bing-crawl':
			return $to( 'server', array(), __( 'Open Server checks', 'insightweb' ) );
	}
	if ( 'REC-C1' === $cohort ) {
		return $to( 'keywords', array( 'view' => 'quick' ), __( 'Open Keywords, quick wins', 'insightweb' ) );
	}
	return $to( 'pages', array(), __( 'Open Pages', 'insightweb' ) );
}

/**
 * One stored row (or one engine item, for the preview) as the screen needs it. The stored payload is the latest accepted
 * engine item; the row's own columns win where both have a value, because they are the current state.
 *
 * @param array $row Row from insightweb_rec_list(), or an engine item.
 * @return array<string,mixed>
 */
function insightweb_rec_view_item( array $row ): array {
	$p    = is_array( $row['payload'] ?? null ) ? $row['payload'] : array();
	$item = $p + $row; // an engine item has no payload: its own keys are used
	$type = (string) ( $row['type'] ?? $item['type'] ?? '' );
	$ev   = insightweb_rec_view_evidence_lists( $item );
	$kind = (string) ( $row['impact_kind'] ?? $item['impact_kind'] ?? 'clicks' );
	$imp  = array_key_exists( 'impact', $row ) ? $row['impact'] : ( $item['impact'] ?? null );
	$conf = array_key_exists( 'confidence', $row ) ? $row['confidence'] : ( $item['confidence'] ?? null );
	// The rules' decision: the stored column; an engine item carries it as "decision" (it has no owner's decision).
	$stored = array_key_exists( 'rule_decision', $row ) || array_key_exists( 'state', $row );
	$rule   = $stored ? (string) ( $row['rule_decision'] ?? '' ) : (string) ( $item['decision'] ?? '' );
	if ( $stored && '' === $rule && isset( $p['decision'] ) ) {
		$rule = (string) $p['decision'];
	}
	$impact_words = insightweb_rec_view_impact( $imp, $kind );
	return array(
		'id'              => (string) ( $row['id'] ?? $item['id'] ?? '' ),
		'type'            => $type,
		'cohort'          => (string) ( $row['cohort'] ?? $item['cohort'] ?? '' ),
		'target'          => (string) ( $row['target'] ?? $item['target'] ?? '' ),
		'title'           => (string) ( $row['title'] ?? $item['title'] ?? '' ),
		'detail'          => (string) ( $row['detail'] ?? $item['detail'] ?? '' ),
		'place'           => (string) ( $row['place'] ?? $item['place'] ?? 'ranked' ),
		'state'           => (string) ( $row['state'] ?? 'open' ),
		'impact'          => null === $imp || ! is_numeric( $imp ) ? null : (float) $imp,
		'impact_text'     => $impact_words . ( 'gap' === $type && 'fallback' === ( $item['baseline'] ?? null ) && '' !== $impact_words ? '. ' . insightweb_rec_view_gap_estimate() : '' ),
		'confidence_text' => insightweb_rec_view_confidence( $conf ),
		'track_text'      => isset( $row['_track'] ) ? insightweb_rec_track_text( (float) $row['_track']['factor'], (int) $row['_track']['helped'], (int) $row['_track']['finished'] ) : '',
		'baseline_text'   => insightweb_rec_view_baseline( $item['baseline'] ?? null, $type ),
		'score'           => isset( $item['score'] ) && is_numeric( $item['score'] ) ? (int) $item['score'] : 0,
		'fix_tier'        => isset( $item['fix_tier'] ) && is_numeric( $item['fix_tier'] ) ? (int) $item['fix_tier'] : null,
		'severity'        => (string) ( $item['severity'] ?? '' ),
		'scope'           => $item['scope'] ?? null,
		'decision'        => $stored ? (string) ( $row['decision'] ?? 'none' ) : 'none',
		'rule_decision'   => $rule,
		'rule_hold'       => is_scalar( $p['hold_reason'] ?? null ) ? (string) $p['hold_reason'] : ( ! $stored && is_scalar( $item['hold_reason'] ?? null ) ? (string) $item['hold_reason'] : '' ),
		'hold_reason'     => $stored ? (string) ( $row['hold_reason'] ?? '' ) : '',
		'review_date'     => $stored ? (string) ( $row['review_date'] ?? '' ) : '',
		'reason'          => (string) ( $row['reason'] ?? '' ),
		'action'          => is_scalar( $item['recommended_action'] ?? null ) ? (string) $item['recommended_action'] : '',
		'interpretation'  => is_scalar( $item['interpretation'] ?? null ) ? (string) $item['interpretation'] : '',
		'verification'    => is_scalar( $item['verification_plan'] ?? null ) ? (string) $item['verification_plan'] : '',
		'evidence_state'  => is_scalar( $item['evidence_state'] ?? null ) ? (string) $item['evidence_state'] : '',
		'for'             => $ev['for'],
		'context'         => $ev['context'],
		'missing'         => $ev['missing'],
		'against'         => $ev['against'],
		'sources'         => insightweb_rec_view_sources( $item ),
		'stale'           => ! empty( $row['stale'] ),
		'not_evaluated'   => ! empty( $row['not_evaluated'] ),
		'state_at'        => (int) ( $row['state_at'] ?? 0 ),
		'last_ran'        => (int) ( $row['last_ran'] ?? 0 ),
		'link'            => insightweb_rec_view_link(
			array(
				'type'    => $type,
				'cohort'  => (string) ( $row['cohort'] ?? $item['cohort'] ?? '' ),
				'section' => is_scalar( $item['section'] ?? null ) ? (string) $item['section'] : '',
			)
		),
		'group'           => insightweb_rec_view_index_group( $type, $item, $row ),
		'linked'          => array(),
	);
}

/**
 * A not-indexed group as the screen shows it (pure): how many pages, the reasons Google gives and the first five
 * addresses. Null for anything that is not a not-indexed group.
 *
 * @param string $type Item type.
 * @param array  $item Stored payload merged with the row.
 * @param array  $row  Stored row (its members are the current ones).
 * @return array{count:int,reasons:string[],examples:string[],class:string}|null
 */
function insightweb_rec_view_index_group( string $type, array $item, array $row ): ?array {
	if ( 'not-indexed' !== $type || ! is_scalar( $item['index_class'] ?? null ) || ! isset( $item['section'] ) ) {
		return null;
	}
	$members = array_values( array_filter( (array) ( ! empty( $row['members'] ) ? $row['members'] : ( $item['members'] ?? array() ) ), 'is_scalar' ) );
	return array(
		'count'    => count( $members ),
		'reasons'  => array_values( array_map( 'strval', array_filter( (array) ( $item['reasons'] ?? array() ), 'is_scalar' ) ) ),
		'examples' => array_map( 'strval', array_slice( $members, 0, 5 ) ),
		'class'    => (string) $item['index_class'],
		'section'  => is_scalar( $item['section'] ?? null ) ? (string) $item['section'] : '',
	);
}

/**
 * The open rows in the order the places are drawn: fix first, ranked, investigate. The ranked list keeps the stored order
 * (priority, then impact). Fix first and investigate have no priority, so they take the engine's order from the stored
 * item: tier one by impressions; page quality by severity, then impressions; duplicates confirmed first, then the size
 * of the group, then impressions; investigate by impressions. Unknown impressions come last; the id settles a tie.
 *
 * With $track (insightweb_rec_track_map()), the ranked list is re-ordered by Priority x the rule's factor (B12). Equal
 * effective priorities keep the stored order, and a ranked row with no priority stays last. Without it the order is unchanged.
 *
 * @param array[] $rows  Rows from insightweb_rec_list().
 * @param array   $track Rule => insightweb_rec_track_map() entry. Empty: no change.
 * @return array[]
 */
function insightweb_rec_view_open_rows( array $rows, array $track = array() ): array {
	$by = array(
		'fix_first'   => array(),
		'ranked'      => array(),
		'investigate' => array(),
	);
	foreach ( $rows as $r ) {
		if ( 'open' === ( $r['state'] ?? 'open' ) ) {
			$place          = (string) ( $r['place'] ?? 'ranked' );
			$by[ isset( $by[ $place ] ) ? $place : 'ranked' ][] = $r;
		}
	}
	$p    = static fn( array $r, string $k ) => ( is_array( $r['payload'] ?? null ) ? $r['payload'] : $r )[ $k ] ?? null;
	$impr = static function ( array $a, array $b ) use ( $p ): int {
		$ia = $p( $a, 'impr' );
		$ib = $p( $b, 'impr' );
		if ( $ia !== $ib ) {
			if ( null === $ia ) {
				return 1;
			}
			if ( null === $ib ) {
				return -1;
			}
			return $ib <=> $ia;
		}
		return strcmp( (string) ( $a['id'] ?? '' ), (string) ( $b['id'] ?? '' ) );
	};
	$tier = static function ( array $r ) use ( $p ): int {
		if ( 'duplicate' === ( $r['type'] ?? '' ) ) {
			return 3;
		}
		$t = $p( $r, 'fix_tier' );
		return is_numeric( $t ) ? (int) $t : 2;
	};
	$sev  = array(
		'high'   => 0,
		'medium' => 1,
		'low'    => 2,
	);
	usort(
		$by['fix_first'],
		static function ( array $a, array $b ) use ( $p, $impr, $tier, $sev ): int {
			$t = $tier( $a );
			if ( $t !== $tier( $b ) ) {
				return $t <=> $tier( $b );
			}
			if ( 2 === $t ) {
				$c = ( $sev[ (string) $p( $a, 'severity' ) ] ?? 3 ) <=> ( $sev[ (string) $p( $b, 'severity' ) ] ?? 3 );
				return 0 !== $c ? $c : $impr( $a, $b );
			}
			if ( 3 === $t ) {
				$c = (int) $p( $b, 'confirmed' ) <=> (int) $p( $a, 'confirmed' );
				$c = 0 !== $c ? $c : ( (int) $p( $b, 'group_size' ) <=> (int) $p( $a, 'group_size' ) );
				return 0 !== $c ? $c : $impr( $a, $b );
			}
			return $impr( $a, $b );
		}
	);
	usort( $by['investigate'], $impr );
	if ( array() !== $track ) {
		$eff = array();
		foreach ( $by['ranked'] as $i => $r ) {
			$t = (string) ( $r['type'] ?? '' );
			$f = 1.0;
			if ( isset( $track[ $t ] ) ) {
				$f                          = (float) $track[ $t ]['factor'];
				$by['ranked'][ $i ]['_track'] = $track[ $t ];
			}
			$pr        = $r['priority'] ?? null;
			$eff[ $i ] = null === $pr || ! is_numeric( $pr ) ? null : (float) $pr * $f;
		}
		$order = array_keys( $by['ranked'] );
		usort(
			$order,
			static function ( int $a, int $b ) use ( $eff ): int {
				$ea = $eff[ $a ];
				$eb = $eff[ $b ];
				if ( null === $ea || null === $eb ) {
					return null === $ea && null === $eb ? $a <=> $b : ( null === $ea ? 1 : -1 );
				}
				return abs( $ea - $eb ) < 1e-9 ? $a <=> $b : $eb <=> $ea;
			}
		);
		$by['ranked'] = array_map( static fn( int $i ) => $by['ranked'][ $i ], $order );
	}
	return array_merge( $by['fix_first'], $by['ranked'], $by['investigate'] );
}

/**
 * One page, one place, over stored rows: the rows are grouped with insightweb_rec_one_page() (the engine's rule), and
 * each group comes back as its primary row's view with the other rows as "linked". Order is the order given.
 *
 * @param array[] $rows Rows from insightweb_rec_list() (or engine items), in the order to show.
 * @return array[] Views (insightweb_rec_view_item()), each with linked views.
 */
function insightweb_rec_view_groups( array $rows ): array {
	$rows = array_values( $rows );
	if ( ! function_exists( 'insightweb_rec_one_page' ) ) {
		return array_map( 'insightweb_rec_view_item', $rows );
	}
	$items = array();
	foreach ( $rows as $i => $r ) {
		$p       = is_array( $r['payload'] ?? null ) ? $r['payload'] : array();
		$items[] = array(
			'type'   => (string) ( $r['type'] ?? $p['type'] ?? '' ),
			'target' => (string) ( $r['target'] ?? $p['target'] ?? '' ),
			'place'  => (string) ( $r['place'] ?? $p['place'] ?? 'ranked' ),
			'impact' => $r['impact'] ?? null,
			'scope'  => $p['scope'] ?? ( $r['scope'] ?? null ),
			'_row'   => $i,
		);
	}
	$out = array();
	foreach ( insightweb_rec_one_page( $items ) as $g ) {
		$v = insightweb_rec_view_item( $rows[ $g['primary']['_row'] ] );
		foreach ( $g['linked'] as $l ) {
			$v['linked'][] = insightweb_rec_view_item( $rows[ $l['_row'] ] );
		}
		$out[] = $v;
	}
	return $out;
}

/**
 * The three places of the open view, from views already grouped: fix first (tier one, then page quality and duplicates),
 * ranked, investigate. Stored order is kept inside each list.
 *
 * @param array[] $views Views from insightweb_rec_view_groups().
 * @return array{tier1:array[],quality:array[],duplicates:array[],ranked:array[],investigate:array[]}
 */
function insightweb_rec_view_places( array $views ): array {
	$out = array(
		'tier1'       => array(),
		'quality'     => array(),
		'duplicates'  => array(),
		'ranked'      => array(),
		'investigate' => array(),
	);
	foreach ( $views as $v ) {
		$place = (string) ( $v['place'] ?? 'ranked' );
		if ( 'investigate' === $place ) {
			$out['investigate'][] = $v;
		} elseif ( 'fix_first' !== $place ) {
			$out['ranked'][] = $v;
		} elseif ( 'duplicate' === ( $v['type'] ?? '' ) || 3 === ( $v['fix_tier'] ?? null ) ) {
			$out['duplicates'][] = $v;
		} elseif ( 1 === ( $v['fix_tier'] ?? null ) ) {
			$out['tier1'][] = $v;
		} else {
			$out['quality'][] = $v;
		}
	}
	return $out;
}

/**
 * The top few for the Overview box: fix first before the ranked list, in stored order. Investigate items are not shown
 * there.
 *
 * @param array[] $views Views from insightweb_rec_view_groups().
 * @return array[]
 */
function insightweb_rec_view_top( array $views, int $n = 5 ): array {
	$pl = insightweb_rec_view_places( $views );
	return array_slice( array_merge( $pl['tier1'], $pl['quality'], $pl['duplicates'], $pl['ranked'] ), 0, max( 1, $n ) );
}


/**
 * The kind a view is grouped under inside its place (pure). Fix first has three kinds: crawler access by its own type,
 * page quality (the clarity and speed flags, together) and duplicates. The other places group by type.
 *
 * @param array  $v      View from insightweb_rec_view_item().
 * @param string $place  fix_first, ranked or investigate.
 * @param array  $labels Type labels (insightweb_rec_type_labels()).
 * @return array{key:string,label:string}
 */
function insightweb_rec_view_group_of( array $v, string $place, array $labels ): array {
	$type = (string) ( $v['type'] ?? '' );
	if ( 'fix_first' === $place ) {
		if ( 'duplicate' === $type || 3 === ( $v['fix_tier'] ?? null ) ) {
			return array(
				'key'   => 'duplicate',
				'label' => __( 'Duplicates', 'insightweb' ),
			);
		}
		if ( 1 !== ( $v['fix_tier'] ?? null ) ) {
			return array(
				'key'   => 'page-quality',
				'label' => __( 'Page quality', 'insightweb' ),
			);
		}
	}
	return array(
		'key'   => $type,
		'label' => (string) ( $labels[ $type ] ?? $type ),
	);
}

/**
 * The groups of each place, in the order they are drawn (pure). Each group keeps the order its views came in.
 *
 * @param array[] $views Views from insightweb_rec_view_groups(), open items only.
 * @return array{fix_first:array[],ranked:array[],investigate:array[]} Each group: key, label, views.
 */
function insightweb_rec_view_place_groups( array $views ): array {
	$pl     = insightweb_rec_view_places( $views );
	$labels = function_exists( 'insightweb_rec_type_labels' ) ? insightweb_rec_type_labels() : array();
	$by     = static function ( array $list, string $place ) use ( $labels ): array {
		$out = array();
		foreach ( $list as $v ) {
			$g = insightweb_rec_view_group_of( $v, $place, $labels );
			if ( ! isset( $out[ $g['key'] ] ) ) {
				$out[ $g['key'] ] = array(
					'key'   => $g['key'],
					'label' => $g['label'],
					'views' => array(),
				);
			}
			$out[ $g['key'] ]['views'][] = $v;
		}
		return array_values( $out );
	};
	return array(
		'fix_first'   => $by( array_merge( $pl['tier1'], $pl['quality'], $pl['duplicates'] ), 'fix_first' ),
		'ranked'      => $by( $pl['ranked'], 'ranked' ),
		'investigate' => $by( $pl['investigate'], 'investigate' ),
	);
}

/**
 * The group a place shows: the one asked for when the place has it, else its first group. '' when the place is empty.
 *
 * @param array[] $groups Groups from insightweb_rec_view_place_groups() for one place.
 * @param string  $key    The group asked for (from the address).
 */
function insightweb_rec_view_select_group( array $groups, string $key ): string {
	foreach ( $groups as $g ) {
		if ( (string) $g['key'] === $key ) {
			return $key;
		}
	}
	return $groups ? (string) $groups[0]['key'] : '';
}

/**
 * One page of a group (pure). A page past the end is the last page; a page below one is the first. Items are numbered
 * from 1 in the group's own order.
 *
 * @param array[] $views Views of one group.
 * @param int     $page  The page asked for, from 1.
 * @param int     $size  Items a page (INSIGHTWEB_REC_VIEW_MAX).
 * @return array{rows:array[],page:int,pages:int,from:int,to:int,total:int}
 */
function insightweb_rec_view_page( array $views, int $page, int $size = INSIGHTWEB_REC_VIEW_MAX ): array {
	$size  = max( 1, $size );
	$views = array_values( $views );
	$total = count( $views );
	$pages = (int) ceil( $total / $size );
	$page  = max( 1, min( max( 1, $pages ), $page ) );
	$start = ( $page - 1 ) * $size;
	$rows  = array_slice( $views, $start, $size );
	return array(
		'rows'  => $rows,
		'page'  => $page,
		'pages' => $pages,
		'from'  => $total ? $start + 1 : 0,
		'to'    => $total ? $start + count( $rows ) : 0,
		'total' => $total,
	);
}

/**
 * The status line that says when the last run happened and how many items it stored (pure: the caller formats the date).
 * It does not name the rule set: that is for support, under Run details.
 */
function insightweb_rec_view_last_run_line( string $when, int $items ): string {
	/* translators: 1: date and time of the run, 2: number of items stored. */
	return sprintf( _n( 'Last run: %1$s. %2$s item.', 'Last run: %1$s. %2$s items.', $items, 'insightweb' ), $when, number_format_i18n( $items ) );
}

/**
 * The icon that names a kind of recommendation, from the plugin's own set (pure). An unknown kind gets help.
 */
function insightweb_rec_kind_icon( string $type ): string {
	$map = array(
		'crawler-access' => 'bot',
		'bing-crawl'     => 'bot',
		'clarity-flag'   => 'view',
		'pagespeed-flag' => 'gauge',
		'duplicate'      => 'duplicate',
		'low-ctr'        => 'trending-down',
		'striking'       => 'bar-chart',
		'gap'            => 'plus',
		'not-indexed'    => 'eye-off',
		'real-conflict'  => 'warning',
		'rising'         => 'bar-chart',
	);
	return $map[ $type ] ?? 'help';
}

/**
 * The icon for a state, drawn only where the state varies (pure): open carries none, so an open list is not decorated.
 */
function insightweb_rec_state_icon( string $state ): string {
	$map = array(
		'deferred'          => 'clock',
		'rejected'          => 'ban',
		'done'              => 'check',
		'checked'           => 'check',
		'no-longer-applies' => 'stale',
	);
	return $map[ $state ] ?? '';
}

/**
 * The views whose title contains the query, in their order (pure). Case-insensitive; an empty query keeps every view.
 *
 * @param array[] $views Views (insightweb_rec_view_item()).
 */
function insightweb_rec_view_title_match( array $views, string $q ): array {
	$q = trim( $q );
	if ( '' === $q ) {
		return array_values( $views );
	}
	$find = function_exists( 'mb_stripos' ) ? 'mb_stripos' : 'stripos';
	return array_values(
		array_filter(
			$views,
			static fn( array $v ): bool => false !== $find( (string) ( $v['title'] ?? '' ), $q )
		)
	);
}

/**
 * Where an item sits in the kind it is in (pure): its place counted from 1, the kind's size and its key. Empty when the
 * item is in none of the kinds given.
 *
 * @param array[] $groups Kinds (key, views), in the order they are drawn.
 */
function insightweb_rec_view_position( array $groups, string $id ): array {
	foreach ( $groups as $g ) {
		foreach ( array_values( (array) $g['views'] ) as $i => $v ) {
			if ( (string) $v['id'] === $id ) {
				return array(
					'n'   => $i + 1,
					'of'  => count( (array) $g['views'] ),
					'key' => (string) $g['key'],
				);
			}
		}
	}
	return array();
}

/**
 * The period the windowed figures cover, in words (pure): the caller formats the end day.
 *
 * @param int    $days   Days in the window.
 * @param string $to_day The last day, formatted for the owner.
 */
function insightweb_rec_view_period_line( int $days, string $to_day ): string {
	/* translators: 1: days in the window, 2: the last day of the window. */
	return sprintf( __( '%1$d days to %2$s, compared with the %1$d days before.', 'insightweb' ), $days, $to_day );
}

/**
 * The context lines the inspector shows (pure): the first three, or all of them when asked. The total and whether there
 * is more to see are returned, so the count and the link can be drawn without folding anything.
 *
 * @param string[] $lines All context lines.
 * @param bool     $all   Show every line.
 * @param int      $n     Lines shown by default.
 * @return array{shown:string[],total:int,more:bool}
 */
function insightweb_rec_view_context_split( array $lines, bool $all, int $n = 3 ): array {
	$lines = array_values( $lines );
	$total = count( $lines );
	return array(
		'shown' => $all || $total <= $n ? $lines : array_slice( $lines, 0, $n ),
		'total' => $total,
		'more'  => $total > $n,
	);
}

/**
 * The view of one item among views and their other items (pure). Null when it is not there.
 *
 * @param array[] $views Views (insightweb_rec_view_item() or insightweb_rec_view_groups()).
 */
function insightweb_rec_find_view( array $views, string $id ): ?array {
	foreach ( $views as $v ) {
		if ( (string) $v['id'] === $id ) {
			return $v;
		}
		foreach ( (array) ( $v['linked'] ?? array() ) as $l ) {
			if ( (string) $l['id'] === $id ) {
				return $l;
			}
		}
	}
	return null;
}

/**
 * The status line for sources the last run could not judge (pure). Their open items stay as they were.
 *
 * @param string[] $sources Plain names of the sources, one each.
 */
function insightweb_rec_view_unjudged_line( array $sources ): string {
	$sources = array_values( array_unique( array_filter( array_map( 'strval', $sources ) ) ) );
	if ( ! $sources ) {
		return '';
	}
	/* translators: 1: number of sources, 2: their names. */
	return sprintf( _n( '%1$s source not judged today: %2$s. Its items stay as they were.', '%1$s sources not judged today: %2$s. Their items stay as they were.', count( $sources ), 'insightweb' ), number_format_i18n( count( $sources ) ), implode( ', ', $sources ) );
}

/**
 * The line under an item that names what it waits on.
 *
 * @param string               $id     Issue id.
 * @param array[]              $edges  Pairs of [dependant, prerequisite].
 * @param array<string,string> $states Issue id => lifecycle state.
 * @param array<string,string> $titles Issue id => title.
 * @return array<string,string> Prerequisite id => title, only those still open or deferred.
 */
function insightweb_rec_view_waiting( string $id, array $edges, array $states, array $titles ): array {
	$out = array();
	foreach ( insightweb_rec_waiting_on( $id, $edges, $states ) as $p ) {
		$out[ $p ] = '' !== ( $titles[ $p ] ?? '' ) ? $titles[ $p ] : $p;
	}
	return $out;
}

/**
 * The bundles an issue is in, each with its other members and whether the bundle is done.
 *
 * @param string               $id     Issue id.
 * @param array[]              $edges  Pairs of [member, bundle id].
 * @param array<string,string> $states Issue id => lifecycle state.
 * @param array<string,string> $titles Issue id => title.
 * @return array<string,array{others:array<string,string>,done:bool}> Bundle id => its other members and state.
 */
function insightweb_rec_view_bundles( string $id, array $edges, array $states, array $titles ): array {
	$members = array();
	foreach ( $edges as $e ) {
		$members[ (string) $e[1] ][] = (string) $e[0];
	}
	$out = array();
	foreach ( $members as $bundle => $ids ) {
		if ( ! in_array( $id, $ids, true ) ) {
			continue;
		}
		$others = array();
		$st     = array();
		foreach ( $ids as $m ) {
			$st[ $m ] = $states[ $m ] ?? 'open';
			if ( $m !== $id ) {
				$others[ $m ] = '' !== ( $titles[ $m ] ?? '' ) ? $titles[ $m ] : $m;
			}
		}
		$out[ $bundle ] = array(
			'others' => $others,
			'done'   => insightweb_rec_bundle_done( $st ),
		);
	}
	return $out;
}

/** The figures of a round or a check as one line. */
function insightweb_rec_view_figures( array $f ): string {
	if ( isset( $f['addresses'] ) ) {
		/* translators: %d: number of addresses. */
		return sprintf( _n( '%s address', '%s addresses', (int) $f['addresses'], 'insightweb' ), number_format_i18n( (int) $f['addresses'] ) );
	}
	if ( ! $f ) {
		return __( 'no figures', 'insightweb' );
	}
	/* translators: 1: search position, 2: impressions, 3: clicks. */
	return sprintf( __( 'position %1$s, %2$s impressions, %3$s clicks', 'insightweb' ), null === ( $f['pos'] ?? null ) ? __( 'Not recorded', 'insightweb' ) : number_format_i18n( (float) $f['pos'], 1 ), number_format_i18n( (int) ( $f['impr'] ?? 0 ) ), number_format_i18n( (int) ( $f['clicks'] ?? 0 ) ) );
}

/**
 * The result of a check in words. It says what was compared, never that the change was the cause.
 *
 * @param string $result helped, same or worse.
 * @param array  $before Figures when it was marked done.
 * @param array  $after  Figures at the check.
 * @param int    $days   Days between the two.
 */
function insightweb_rec_view_check( string $result, array $before, array $after, int $days, string $note = '' ): string {
	$words = array(
		'helped'  => __( 'Helped', 'insightweb' ),
		'same'    => __( 'No change', 'insightweb' ),
		'worse'   => __( 'Worse', 'insightweb' ),
		'unclear' => __( 'Too little data', 'insightweb' ),
	);
	if ( ! isset( $words[ $result ] ) ) {
		return '';
	}
	if ( '' !== $note ) {
		// The note is the check's own sentence: the figures, both windows and the rest of the site, or why it is too little data.
		if ( 'unclear' === $result ) {
			return $note;
		}
		/* translators: 1: Helped, No change or Worse, 2: the check's note: the click rate or position in both windows, and the rest of the site. */
		return sprintf( __( '%1$s: %2$s', 'insightweb' ), $words[ $result ], $note );
	}
	/* translators: 1: Helped, No change, Worse or Too little data, 2: days waited, 3: figures when marked done, 4: figures at the check. */
	return sprintf( __( '%1$s, compared with the figures when it was marked done. Then: %3$s. After %2$d days: %4$s.', 'insightweb' ), $words[ $result ], $days, insightweb_rec_view_figures( $before ), insightweb_rec_view_figures( $after ) );
}

/** The pill tone of a check result. */
function insightweb_rec_view_check_tone( string $result ): string {
	return 'helped' === $result ? 'success' : ( 'worse' === $result ? 'error' : 'neutral' );
}

/**
 * The track record from the earlier log shape (insightweb_rec_log()): counts per result.
 *
 * @param array[] $log id => entry with result.
 * @return array{helped:int,same:int,worse:int}
 */
function insightweb_rec_view_record( array $log ): array {
	$out = array(
		'helped'  => 0,
		'same'    => 0,
		'worse'   => 0,
		'unclear' => 0,
	);
	foreach ( $log as $e ) {
		$r = (string) ( $e['result'] ?? '' );
		if ( isset( $out[ $r ] ) ) {
			++$out[ $r ];
		}
	}
	return $out;
}

/**
 * One history row as a sentence (the history is append only; the screen shows it newest first, on demand).
 *
 * @param array                $h      Row of the history table.
 * @param array<string,string> $titles Issue id => title, for links.
 */
function insightweb_rec_view_history_line( array $h, array $titles = array() ): string {
	$kind = (string) ( $h['kind'] ?? '' );
	$from = (string) ( $h['from_value'] ?? '' );
	$to   = (string) ( $h['to_value'] ?? '' );
	$note = trim( (string) ( $h['note'] ?? '' ) );
	$why  = (string) ( $h['reason'] ?? '' );
	$name = static fn( string $id ): string => '' !== ( $titles[ $id ] ?? '' ) ? $titles[ $id ] : $id;
	switch ( $kind ) {
		case 'state':
			/* translators: 1: earlier state, 2: new state. */
			$line    = sprintf( __( 'State: %1$s to %2$s.', 'insightweb' ), insightweb_rec_state_label( $from ), insightweb_rec_state_label( $to ) );
			$reasons = array(
				'put-back'    => __( 'Put back by hand.', 'insightweb' ),
				'review-date' => __( 'Its review date came.', 'insightweb' ),
				'hold'        => __( 'Held by decision.', 'insightweb' ),
				'decision'    => __( 'A decision was set.', 'insightweb' ),
			) + ( function_exists( 'insightweb_rec_reasons' ) ? insightweb_rec_reasons() : array() );
			if ( '' !== $why ) {
				$line .= ' ' . ( $reasons[ $why ] ?? $why );
			}
			return '' !== $note ? $line . ' ' . $note : $line;
		case 'decision':
			/* translators: 1: earlier decision, 2: new decision. */
			$line = sprintf( __( 'Your decision: %1$s to %2$s.', 'insightweb' ), insightweb_rec_decision_label( $from ), insightweb_rec_decision_label( $to ) );
			return '' !== $note ? $line . ' ' . $note : $line;
		case 'round':
			/* translators: %d: round number. */
			$line = sprintf( __( 'Marked done (round %d).', 'insightweb' ), max( 1, (int) ( $h['round_no'] ?? 1 ) ) );
			$what = trim( (string) ( $h['what_changed'] ?? '' ) );
			/* translators: %s: the owner's line about what was changed. */
			return '' !== $what ? $line . ' ' . sprintf( __( 'What was changed: %s', 'insightweb' ), $what ) : $line;
		case 'check':
			$words = array(
				'helped' => __( 'helped', 'insightweb' ),
				'same'   => __( 'no change', 'insightweb' ),
				'worse'  => __( 'worse', 'insightweb' ),
			);
			/* translators: %s: helped, no change or worse. */
			return sprintf( __( 'Checked: %s, compared with the figures when it was marked done.', 'insightweb' ), $words[ (string) ( $h['result'] ?? '' ) ] ?? (string) ( $h['result'] ?? '' ) );
		case 'membership':
			return __( 'The addresses in this group changed.', 'insightweb' ) . ( '' !== $note ? ' ' . $note : '' );
		case 'link':
			if ( '' !== $to ) {
				/* translators: %s: title of another recommendation, or a bundle id. */
				return sprintf( 0 === strpos( $note, 'added bundle' ) ? __( 'Added to bundle %s.', 'insightweb' ) : __( 'Now waits on: %s.', 'insightweb' ), $name( $to ) );
			}
			if ( 0 === strpos( $note, 'removed bundle' ) ) {
				/* translators: %s: a bundle id. */
				return sprintf( __( 'Removed from bundle %s.', 'insightweb' ), $name( $from ) );
			}
			if ( 0 === strpos( $note, 'dropped' ) ) {
				/* translators: %s: title of another recommendation. */
				return sprintf( __( 'No longer waits on %s: it was rejected.', 'insightweb' ), $name( $from ) );
			}
			/* translators: %s: title of another recommendation. */
			return sprintf( __( 'No longer waits on: %s.', 'insightweb' ), $name( $from ) );
		case 'flag':
			return 'loop' === $why ? __( 'A dependency was refused because it would make a loop.', 'insightweb' ) : ( '' !== $note ? $note : __( 'Flagged.', 'insightweb' ) );
	}
	return '' !== $note ? $note : $kind;
}

/**
 * The notice after an action: [tone, text]. Empty text for an unknown code.
 *
 * @param string $code What the handler put in the address (rec_msg).
 * @return array{0:string,1:string}
 */
function insightweb_rec_view_message( string $code ): array {
	$ok  = array(
		'decided'  => __( 'Decision saved.', 'insightweb' ),
		'held'     => __( 'Held. It comes back on its review date, or sooner if its figures change materially.', 'insightweb' ),
		'done'     => __( 'Marked done. It is checked after the waiting time.', 'insightweb' ),
		'rejected' => __( 'Rejected. It comes back only if its figures change materially, or when you put it back.', 'insightweb' ),
		'open'     => __( 'Put back. Its history is kept.', 'insightweb' ),
		'linked'   => __( 'Dependency added.', 'insightweb' ),
		'unlinked' => __( 'Dependency removed.', 'insightweb' ),
		'bundled'  => __( 'Bundled. Each recommendation keeps its own decision and check.', 'insightweb' ),
		'unbundle' => __( 'Removed from the bundle.', 'insightweb' ),
	);
	$bad = array(
		'none'    => __( 'Nothing changed. The recommendation may have moved on since this page was loaded.', 'insightweb' ),
		'nohold'  => __( 'Not saved: a hold needs a reason.', 'insightweb' ),
		'loop'    => __( 'Not added: it would make a loop, because that recommendation already waits on this one. The pair is noted in the history.', 'insightweb' ),
		'exists'  => __( 'Nothing changed: that link is already there.', 'insightweb' ),
		'missing' => __( 'Not added: choose another recommendation from the list.', 'insightweb' ),
		'self'    => __( 'Not added: a recommendation cannot wait on itself or be bundled with itself.', 'insightweb' ),
		// A database error while saving the link (nothing was saved). Shown so a failed save is not mistaken for success.
		'failed'  => __( 'Not saved: the database could not record the link. Nothing changed; try again.', 'insightweb' ),
	);
	if ( isset( $ok[ $code ] ) ) {
		return array( 'success', $ok[ $code ] );
	}
	if ( isset( $bad[ $code ] ) ) {
		return array( 'warning', $bad[ $code ] );
	}
	return array( '', '' );
}

/**
 * The first 12 hex characters of what was typed or picked in the "other recommendation" field: the field offers ids
 * with their titles, and a pasted id may carry spaces.
 */
function insightweb_rec_view_pick_id( string $raw ): string {
	return 1 === preg_match( '/\b([a-f0-9]{12})\b/', strtolower( $raw ), $m ) ? $m[1] : '';
}
