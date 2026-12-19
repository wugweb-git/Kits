<?php
/**
 * The recommendation screens, with no WordPress and no database: the pure view-shaping functions
 * (includes/functions/rec-view.php), then the tab's markup for one item drawn with stand-ins, and source checks on the
 * two screen files (reads only, nonce and capability on every write, wording).
 *
 * Usage: php plugins/insightweb/tests/rec-view-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
foreach ( array( '__', 'esc_html__', 'esc_attr__' ) as $rv_f ) {
	if ( ! function_exists( $rv_f ) ) {
		eval( 'function ' . $rv_f . '( $s, $d = "" ) { return $s; }' );
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $one, $many, $n, $d = '' ) {
		return 1 === (int) $n ? $one : $many;
	}
}
foreach ( array( 'esc_html', 'esc_attr', 'esc_url' ) as $rv_f ) {
	if ( ! function_exists( $rv_f ) ) {
		eval( 'function ' . $rv_f . '( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }' );
	}
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $n, $d = 0 ) {
		return number_format( (float) $n, (int) $d );
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter() {}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value = null ) {
		return $value;
	}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $p = '' ) {
		return 'https://site.example/wp-admin/' . $p;
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $echo = true ) {
		$h = '<input type="hidden" name="' . $n . '" value="nonce-' . $a . '">';
		if ( $echo ) {
			echo $h;
		}
		return $h;
	}
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $a, $b = true, $echo = true ) {
		return (string) $a === (string) $b ? ' selected="selected"' : '';
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $f, $t = null ) {
		return gmdate( 'j M Y', (int) $t );
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $k, $d = false ) {
		return $d;
	}
}
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $a, $b = '', $c = '' ) {
		$args = is_array( $a ) ? $a : array( $a => $b );
		$url  = is_array( $a ) ? (string) $b : (string) $c;
		return $url . ( $args ? ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ) : '' );
	}
}
if ( ! function_exists( 'insightweb_si_url' ) ) {
	function insightweb_si_url( $t = '' ) {
		return 'https://site.example/wp-admin/admin.php?page=insightweb&tab=' . $t;
	}
}
if ( ! function_exists( 'insightweb_icon' ) ) {
	function insightweb_icon( $n, $a = array() ) {
		return '<i data-icon="' . $n . '"></i>';
	}
}
require_once __DIR__ . '/../includes/functions/rec-sources.php';
require_once __DIR__ . '/../includes/functions/recommendation-log.php';
require_once __DIR__ . '/../includes/functions/recommendations.php';
require_once __DIR__ . '/../includes/functions/rec-view.php';
require_once __DIR__ . '/../includes/functions/rec-labels.php'; // the labels, always loaded by the bootstrap (moved out of the admin page)
require_once __DIR__ . '/../admin/components.php';
require_once __DIR__ . '/../admin/pages/recommendations.php';

$rv_fail = 0;
function rv_chk( $ok, $what ) {
	global $rv_fail;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	$rv_fail += $ok ? 0 : 1;
}

/** A stored row as insightweb_rec_list() returns it. */
function rv_row( string $id, string $type, string $target, string $place, array $more = array(), array $payload = array() ): array {
	return array_merge(
		array(
			'id'            => $id,
			'type'          => $type,
			'cohort'        => '',
			'target'        => $target,
			'title'         => 'Title of ' . $id,
			'detail'        => 'Detail of ' . $id,
			'place'         => $place,
			'state'         => 'open',
			'decision'      => 'none',
			'rule_decision' => '',
			'hold_reason'   => '',
			'review_date'   => '',
			'reason'        => '',
			'impact'        => null,
			'impact_kind'   => 'clicks',
			'confidence'    => null,
			'priority'      => null,
			'payload'       => $payload + array( 'type' => $type, 'target' => $target, 'place' => $place ),
			'state_at'      => 1765000000,
			'last_ran'      => 1765000000,
			'stale'         => false,
			'not_evaluated' => false,
		),
		$more
	);
}

/* ---------- Words ---------- */
rv_chk( 'About 12 extra clicks in 28 days' === insightweb_rec_view_impact( 12.4 ) && 'About 3.5 extra clicks in 28 days' === insightweb_rec_view_impact( 3.46 ) && 'About 4 extra clicks in 28 days' === insightweb_rec_view_impact( 4.0 ), 'impact: extra clicks in 28 days, whole above ten, one decimal below' );
rv_chk( '' === insightweb_rec_view_impact( null ) && '' === insightweb_rec_view_impact( 'x' ), 'impact: nothing is printed when it is not known' );
rv_chk( false !== strpos( insightweb_rec_view_impact( 20, 'sessions' ), 'extra sessions in 28 days' ), 'impact: another impact kind is named' );
rv_chk( 'All inputs known' === insightweb_rec_view_confidence( 1.0 ) && 'One input from a fallback' === insightweb_rec_view_confidence( 0.7 ) && 'One input missing' === insightweb_rec_view_confidence( 0.4 ) && '' === insightweb_rec_view_confidence( null ), 'confidence: 1.0, 0.7 and 0.4 in words' );
rv_chk( 'All inputs known' === insightweb_rec_view_confidence( insightweb_rec_confidence( false, 'site_curve' ) ) && 'One input from a fallback' === insightweb_rec_view_confidence( insightweb_rec_confidence( false, 'fallback' ) ) && 'One input missing' === insightweb_rec_view_confidence( insightweb_rec_confidence( true, 'fallback' ) ), 'confidence: the words match the engine\'s own three values' );
rv_chk( false !== strpos( insightweb_rec_view_baseline( 'site_curve' ), 'own click curve' ) && false !== strpos( insightweb_rec_view_baseline( 'fallback' ), 'fallback table' ) && '' === insightweb_rec_view_baseline( null ), 'baseline: the site\'s own curve or the fallback table; nothing for an item with no click baseline' );
rv_chk( '' !== insightweb_rec_view_evidence( 'supported' ) && '' !== insightweb_rec_view_evidence( 'mixed' ) && '' !== insightweb_rec_view_evidence( 'contradicted' ) && '' !== insightweb_rec_view_evidence( 'inconclusive' ) && '' === insightweb_rec_view_evidence( '' ), 'evidence state: the four states have words' );

/* ---------- Sources and freshness ---------- */
$src = insightweb_rec_view_sources( array( 'sources' => array( 'search_console', 'clarity', 'volume' ), 'freshness' => array( 'search_console' => true, 'clarity' => false ) ) );
rv_chk( 3 === count( $src ) && true === $src[0]['fresh'] && false === $src[1]['fresh'] && true === $src[2]['fresh'] && 'Search Console' === $src[0]['label'], 'sources: each has its freshness flag; a source with no flag counts as fresh' );
rv_chk( array() === insightweb_rec_view_sources( array() ), 'sources: none gives an empty list' );

/* ---------- Evidence lists ---------- */
$item = array(
	'facts'           => 'Term: alpha. Position 11.2.',
	'na'              => array( 'Search volume is not available.' ),
	'counter_signals' => array( 'A site note names this page.' ),
	'context'         => array(
		'impr'            => array( 'label' => 'Impressions', 'role' => 'supporting', 'current' => 900, 'previous' => 600, 'text' => 'Last 28 days against the 28 before.' ),
		'ctr'             => array( 'label' => 'Click rate', 'role' => 'context', 'current' => 0.021, 'previous' => 0.02, 'text' => '' ),
		'sessions'        => array( 'label' => 'Organic sessions', 'role' => 'missing', 'current' => null, 'previous' => null, 'text' => 'Organic sessions are not available in both windows.' ),
		'pattern_x'       => array( 'label' => 'x', 'role' => 'missing', 'text' => 'pattern working' ),
		'pattern_y'       => array( 'label' => 'y', 'role' => 'context', 'text' => 'The pattern did not match.' ),
		'status_gsc'      => array( 'label' => 'Search Console', 'role' => 'context', 'current' => 'fresh', 'text' => 'Search Console: fresh' ),
		'item_na_0'       => array( 'label' => 'Item input not available', 'role' => 'missing', 'text' => 'Search volume is not available.' ),
		'seasonal'        => array( 'label' => 'Seasonality', 'role' => 'context', 'current' => null, 'previous' => null, 'text' => 'No seasonal pattern.' ),
	),
);
$ev = insightweb_rec_view_evidence_lists( $item );
rv_chk( 2 === count( $ev['for'] ) && 'Term: alpha. Position 11.2.' === $ev['for'][0] && false !== strpos( $ev['for'][1], 'Impressions: 900 now, 600 before.' ), 'evidence for: the facts, then the signals that support the pattern, with both windows' );
rv_chk( array( 'A site note names this page.' ) === $ev['against'], 'evidence against: the counter signals' );
rv_chk( array( 'Organic sessions are not available in both windows.', 'Search volume is not available.' ) === $ev['missing'], 'missing inputs: named once each; the rules\' own pattern working is left out' );
rv_chk( 2 === count( $ev['context'] ) && false !== strpos( $ev['context'][0], '2.1% now, 2.0% before' ) && 'Seasonality: No seasonal pattern.' === $ev['context'][1], 'context: the other signals; a rate is printed as a percentage; pattern and status lines are left out' );
rv_chk( array( 'for' => array(), 'context' => array(), 'missing' => array(), 'against' => array() ) === insightweb_rec_view_evidence_lists( array() ), 'evidence: an item with none gives four empty lists' );

/* ---------- Where the fix starts ---------- */
$to = static fn( string $type, string $cohort = '' ) => insightweb_rec_view_link( array( 'type' => $type, 'cohort' => $cohort ) );
rv_chk( 'keywords' === $to( 'striking' )['tab'] && array( 'view' => 'quick' ) === $to( 'striking' )['args'], 'link: REC-C1 (striking) goes to Keywords, quick wins' );
rv_chk( 'pages' === $to( 'low-ctr' )['tab'] && array() === $to( 'low-ctr' )['args'] && 'pages' === $to( 'duplicate' )['tab'], 'link: REC-C2 and duplicates go to Pages' );
rv_chk( 'keywords' === $to( 'gap' )['tab'] && array( 'view' => 'gap' ) === $to( 'gap' )['args'], 'link: content gaps go to Keywords, gaps' );
rv_chk( 'clarity' === $to( 'clarity-flag' )['tab'], 'link: Clarity flags go to Clarity' );
rv_chk( 'pages' === $to( 'not-indexed' )['tab'] && array( 'view' => 'unindexed' ) === $to( 'not-indexed' )['args'], 'link: pages not indexed go to the index status list' );
rv_chk( 'keywords' === $to( 'unknown', 'REC-C1' )['tab'] && 'pages' === $to( 'unknown' )['tab'], 'link: an unknown type falls back by cohort, then to Pages' );
foreach ( array_keys( insightweb_rec_registry() ) as $rule ) {
	$l = $to( $rule );
	if ( '' === $l['tab'] || '' === $l['label'] ) {
		rv_chk( false, 'link: every rule in the registry has a screen (' . $rule . ')' );
	}
}
rv_chk( count( insightweb_rec_type_labels() ) === count( array_intersect_key( insightweb_rec_type_labels(), insightweb_rec_registry() ) ) && count( insightweb_rec_registry() ) === count( insightweb_rec_type_labels() ), 'types: every rule in the registry has a label' );

/* ---------- One row as the screen needs it ---------- */
$row = rv_row(
	'aaaaaaaaaaaa',
	'striking',
	'alpha term',
	'ranked',
	array( 'impact' => 12.4, 'confidence' => 0.7, 'decision' => 'monitor', 'rule_decision' => 'act', 'hold_reason' => 'Owner waits for the redesign', 'review_date' => '2027-01-04', 'stale' => true, 'not_evaluated' => true ),
	array( 'baseline' => 'fallback', 'score' => 72, 'decision' => 'act', 'hold_reason' => 'Rules: a source is late', 'recommended_action' => 'Improve the page for this term.', 'verification_plan' => 'Read the position again.', 'evidence_state' => 'supported', 'sources' => array( 'search_console' ), 'freshness' => array( 'search_console' => false ) ) + $item
);
$v   = insightweb_rec_view_item( $row );
rv_chk( 'About 12 extra clicks in 28 days' === $v['impact_text'] && 'One input from a fallback' === $v['confidence_text'] && '' !== $v['baseline_text'] && 72 === $v['score'], 'view: impact, confidence and baseline in words; the earlier score is kept as a secondary figure' );
rv_chk( 'monitor' === $v['decision'] && 'act' === $v['rule_decision'], 'view: the owner\'s decision and the rules\' decision are separate' );
rv_chk( 'Owner waits for the redesign' === $v['hold_reason'] && 'Rules: a source is late' === $v['rule_hold'] && '2027-01-04' === $v['review_date'], 'view: the owner\'s hold reason and the rules\' hold reason are separate' );
rv_chk( true === $v['stale'] && true === $v['not_evaluated'] && false === $v['sources'][0]['fresh'], 'view: stale, not evaluated and a late source are flagged' );
rv_chk( 'Improve the page for this term.' === $v['action'] && 'Read the position again.' === $v['verification'] && 'supported' === $v['evidence_state'] && 'keywords' === $v['link']['tab'], 'view: recommended action, verification, evidence state and the link' );
$eng = insightweb_rec_view_item( array( 'id' => 'bbbbbbbbbbbb', 'type' => 'low-ctr', 'target' => '/guide/', 'title' => 'T', 'detail' => 'D', 'place' => 'ranked', 'impact' => 5, 'confidence' => 1.0, 'decision' => 'investigate', 'hold_reason' => 'why' ) );
rv_chk( 'none' === $eng['decision'] && 'investigate' === $eng['rule_decision'] && 'why' === $eng['rule_hold'] && '' === $eng['hold_reason'] && 'open' === $eng['state'], 'view: an engine item (the preview) has the rules\' decision only, never an owner\'s' );
$leg = insightweb_rec_view_item( rv_row( 'cccccccccccc', 'striking', 'old term', 'ranked', array( 'state' => 'rejected', 'reason' => 'later' ), array( 'legacy' => array( 'x' => 1 ) ) ) );
rv_chk( 'rejected' === $leg['state'] && 'later' === $leg['reason'] && '' === $leg['impact_text'] && array() === $leg['sources'], 'view: an issue copied from the earlier log (no engine item) still draws' );

/* ---------- State views ---------- */
$rows = array(
	rv_row( '000000000001', 'striking', 'a', 'ranked' ),
	rv_row( '000000000002', 'striking', 'b', 'ranked', array( 'state' => 'deferred' ) ),
	rv_row( '000000000003', 'striking', 'c', 'ranked', array( 'state' => 'rejected' ) ),
	rv_row( '000000000004', 'striking', 'd', 'ranked', array( 'state' => 'done' ) ),
	rv_row( '000000000005', 'striking', 'e', 'ranked', array( 'state' => 'checked' ) ),
	rv_row( '000000000006', 'striking', 'f', 'ranked', array( 'state' => 'no-longer-applies' ) ),
	rv_row( '000000000007', 'striking', 'g', 'ranked', array( 'state' => 'checked' ) ),
);
rv_chk( array( 'open' => 1, 'deferred' => 1, 'rejected' => 1, 'done' => 1, 'checked' => 2, 'gone' => 1 ) === insightweb_rec_view_counts( $rows ), 'views: one per lifecycle state, with its count' );
rv_chk( array_values( insightweb_rec_view_states() ) === insightweb_rec_states(), 'views: they are exactly the store\'s lifecycle states' );
rv_chk( 'No longer applies' === insightweb_rec_view_state_label( 'gone' ) && 'Open' === insightweb_rec_view_state_label( 'nonsense' ), 'views: labels come from the store' );

/* ---------- The three places, in order ---------- */
$open = array(
	rv_row( 'd00000000001', 'duplicate', '/two', 'fix_first', array(), array( 'fix_tier' => 3, 'confirmed' => false, 'group_size' => 2, 'impr' => 900 ) ),
	rv_row( 'a00000000001', 'pagespeed-flag', '/slow', 'fix_first', array(), array( 'fix_tier' => 2, 'severity' => 'medium', 'impr' => 5000 ) ),
	rv_row( 'a00000000002', 'clarity-flag', '/hard', 'fix_first', array(), array( 'fix_tier' => 2, 'severity' => 'high', 'impr' => 10 ) ),
	rv_row( 'b00000000001', 'not-indexed', '/gone', 'fix_first', array(), array( 'fix_tier' => 1, 'severity' => 'high', 'impr' => null ) ),
	rv_row( 'b00000000002', 'not-indexed', '/lost', 'fix_first', array(), array( 'fix_tier' => 1, 'severity' => 'high', 'impr' => 40 ) ),
	rv_row( 'd00000000002', 'duplicate', '/three', 'fix_first', array(), array( 'fix_tier' => 3, 'confirmed' => true, 'group_size' => 2, 'impr' => 100 ) ),
	rv_row( 'c00000000001', 'striking', 'big term', 'ranked', array( 'impact' => 30.0, 'priority' => 30.0, 'confidence' => 1.0 ) ),
	rv_row( 'c00000000002', 'low-ctr', '/guide/', 'ranked', array( 'impact' => 9.0, 'priority' => 6.3, 'confidence' => 0.7 ) ),
	rv_row( 'e00000000001', 'gap', 'no volume term', 'investigate', array(), array( 'impr' => 20, 'na' => array( 'Search volume is not available.' ) ) ),
	rv_row( 'e00000000002', 'gap', 'other term', 'investigate', array(), array( 'impr' => 300 ) ),
	rv_row( 'f00000000001', 'striking', 'held term', 'ranked', array( 'state' => 'deferred', 'impact' => 99.0 ) ),
);
$ord  = array_column( insightweb_rec_view_open_rows( $open ), 'id' );
rv_chk( array( 'b00000000002', 'b00000000001', 'a00000000002', 'a00000000001', 'd00000000002', 'd00000000001', 'c00000000001', 'c00000000002', 'e00000000002', 'e00000000001' ) === $ord, 'open rows: tier one by impressions (unknown last), page quality by severity, duplicates confirmed first, then the ranked list as stored, then investigate by impressions; a deferred row is not open' );
$pl = insightweb_rec_view_places( insightweb_rec_view_groups( insightweb_rec_view_open_rows( $open ) ) );
rv_chk( array( 'b00000000002', 'b00000000001' ) === array_column( $pl['tier1'], 'id' ) && array( 'a00000000002', 'a00000000001' ) === array_column( $pl['quality'], 'id' ) && array( 'd00000000002', 'd00000000001' ) === array_column( $pl['duplicates'], 'id' ), 'places: fix first is tier one as one list, then page quality and duplicates' );
rv_chk( array( 'c00000000001', 'c00000000002' ) === array_column( $pl['ranked'], 'id' ) && array( 'e00000000002', 'e00000000001' ) === array_column( $pl['investigate'], 'id' ), 'places: the ranked list by priority, then investigate' );
rv_chk( array( 'Search volume is not available.' ) === $pl['investigate'][1]['missing'], 'places: an investigate item names its missing input' );
rv_chk( array( 'b00000000002', 'b00000000001', 'a00000000002' ) === array_column( insightweb_rec_view_top( insightweb_rec_view_groups( insightweb_rec_view_open_rows( $open ) ), 3 ), 'id' ), 'overview: the top few are fix first, in order' );
$top = array_column( insightweb_rec_view_top( insightweb_rec_view_groups( insightweb_rec_view_open_rows( $open ) ), 50 ), 'id' );
rv_chk( 8 === count( $top ) && ! in_array( 'e00000000001', $top, true ) && 'c00000000002' === end( $top ), 'overview: after fix first comes the ranked list; investigate items are not shown there' );

/* ---------- One page, one place ---------- */
$same = array(
	rv_row( 'b10000000001', 'not-indexed', '/guide/', 'fix_first', array(), array( 'fix_tier' => 1, 'impr' => 10 ) ),
	rv_row( 'c10000000001', 'low-ctr', '/Guide', 'ranked', array( 'impact' => 9.0, 'priority' => 9.0 ) ),
	rv_row( 'c10000000002', 'striking', 'alpha term', 'ranked', array( 'impact' => 4.0, 'priority' => 4.0 ) ),
	rv_row( 'd10000000001', 'duplicate', '/guide', 'fix_first', array(), array( 'fix_tier' => 3, 'impr' => 5 ) ),
);
$g    = insightweb_rec_view_groups( insightweb_rec_view_open_rows( $same ) );
rv_chk( 2 === count( $g ), 'one page: four records about one page and one term draw as two entries' );
$page = array_values( array_filter( $g, static fn( $x ) => 'duplicate' === $x['type'] ) );
rv_chk( 1 === count( $page ) && array( 'b10000000001', 'c10000000001' ) === array_column( $page[0]['linked'], 'id' ) && 'fix_first' === $page[0]['place'], 'one page: the duplicate group is the primary item; the page\'s other records are linked under it, each still its own record' );
rv_chk( 1 === count( insightweb_rec_view_places( $g )['duplicates'] ) && 1 === count( insightweb_rec_view_places( $g )['ranked'] ) && array() === insightweb_rec_view_places( $g )['tier1'], 'one page: the page appears in one place only' );
rv_chk( array() === insightweb_rec_view_groups( array() ), 'one page: no rows, no groups' );

/* ---------- Waiting on, bundles ---------- */
$states = array( 'a' => 'open', 'b' => 'open', 'c' => 'done', 'd' => 'rejected', 'e' => 'deferred' );
$titles = array( 'b' => 'Fix B', 'e' => 'Fix E' );
$edges  = array( array( 'a', 'b' ), array( 'a', 'c' ), array( 'a', 'd' ), array( 'a', 'e' ), array( 'b', 'e' ) );
rv_chk( array( 'b' => 'Fix B', 'e' => 'Fix E' ) === insightweb_rec_view_waiting( 'a', $edges, $states, $titles ), 'waiting on: only prerequisites still open or deferred, by title' );
rv_chk( array() === insightweb_rec_view_waiting( 'c', $edges, $states, $titles ), 'waiting on: nothing when it depends on nothing' );
$bun = insightweb_rec_view_bundles( 'a', array( array( 'a', 'bn1' ), array( 'b', 'bn1' ), array( 'c', 'bn2' ), array( 'a', 'bn3' ), array( 'c', 'bn3' ) ), array( 'a' => 'done', 'b' => 'open', 'c' => 'checked' ), $titles );
rv_chk( array( 'bn1', 'bn3' ) === array_keys( $bun ) && array( 'b' => 'Fix B' ) === $bun['bn1']['others'] && false === $bun['bn1']['done'] && true === $bun['bn3']['done'], 'bundles: the other members are named, and a bundle is done only when every member is' );

/* ---------- The check, in words ---------- */
$chk = insightweb_rec_view_check( 'helped', array( 'pos' => 11.2, 'impr' => 900, 'clicks' => 9 ), array( 'pos' => 8.0, 'impr' => 1100, 'clicks' => 30 ), 14 );
rv_chk( 0 === strpos( $chk, 'Helped, compared with' ) && false !== strpos( $chk, 'After 14 days' ) && false !== strpos( $chk, 'position 8.0' ), 'check: "helped, compared with ...", with both sets of figures and the days waited' );
rv_chk( 0 === strpos( insightweb_rec_view_check( 'same', array(), array(), 14 ), 'No change, compared with' ) && 0 === strpos( insightweb_rec_view_check( 'worse', array(), array(), 14 ), 'Worse, compared with' ) && '' === insightweb_rec_view_check( '', array(), array(), 14 ), 'check: no change and worse are worded the same way; no result gives nothing' );
rv_chk( '2 addresses' === insightweb_rec_view_figures( array( 'addresses' => 2 ) ) && '1 address' === insightweb_rec_view_figures( array( 'addresses' => 1 ) ) && 'no figures' === insightweb_rec_view_figures( array() ), 'figures: a duplicate group counts addresses; none says so' );
rv_chk( 'success' === insightweb_rec_view_check_tone( 'helped' ) && 'error' === insightweb_rec_view_check_tone( 'worse' ) && 'neutral' === insightweb_rec_view_check_tone( 'same' ), 'check: each result has its tone' );
rv_chk( array( 'helped' => 2, 'same' => 1, 'worse' => 0, 'unclear' => 0 ) === insightweb_rec_view_record( array( array( 'result' => 'helped' ), array( 'result' => 'helped' ), array( 'result' => 'same' ), array( 'state' => 'rejected' ) ) ), 'track record: counts per result' );
rv_chk( 20 === insightweb_rec_check_wait_days() && 14 === insightweb_rec_check_days() && 28 === INSIGHTWEB_REC_WINDOW_DAYS, 'the check waits 20 days (14-day windows); impact is per 28 days' );

/* ---------- History lines ---------- */
$hl = static fn( array $h ) => insightweb_rec_view_history_line( $h, array( 'bbbbbbbbbbbb' => 'Fix B' ) );
rv_chk( 'State: Open to Rejected. Not relevant' === $hl( array( 'kind' => 'state', 'from_value' => 'open', 'to_value' => 'rejected', 'reason' => 'not-relevant' ) ), 'history: a state change with its reason' );
rv_chk( 'State: Rejected to Open. Put back by hand.' === $hl( array( 'kind' => 'state', 'from_value' => 'rejected', 'to_value' => 'open', 'reason' => 'put-back' ) ), 'history: put back is named' );
rv_chk( 'Your decision: No decision yet to Hold. Waiting for the redesign' === $hl( array( 'kind' => 'decision', 'from_value' => 'none', 'to_value' => 'hold', 'note' => 'Waiting for the redesign' ) ), 'history: a decision with the hold reason' );
rv_chk( 'Marked done (round 2). What was changed: New title' === $hl( array( 'kind' => 'round', 'round_no' => 2, 'what_changed' => 'New title' ) ), 'history: a round carries what was changed' );
rv_chk( 'Checked: helped, compared with the figures when it was marked done.' === $hl( array( 'kind' => 'check', 'result' => 'helped' ) ), 'history: a check says what it was compared with' );
rv_chk( 'Now waits on: Fix B.' === $hl( array( 'kind' => 'link', 'to_value' => 'bbbbbbbbbbbb', 'note' => 'added depends' ) ) && 'No longer waits on: Fix B.' === $hl( array( 'kind' => 'link', 'from_value' => 'bbbbbbbbbbbb', 'note' => 'removed depends' ) ), 'history: a dependency added and removed, by title' );
rv_chk( 'No longer waits on Fix B: it was rejected.' === $hl( array( 'kind' => 'link', 'from_value' => 'bbbbbbbbbbbb', 'note' => 'dropped: prerequisite rejected' ) ), 'history: a dependency dropped because the prerequisite was rejected' );
rv_chk( 'Added to bundle bn0123456789.' === $hl( array( 'kind' => 'link', 'to_value' => 'bn0123456789', 'note' => 'added bundle' ) ) && 'Removed from bundle bn0123456789.' === $hl( array( 'kind' => 'link', 'from_value' => 'bn0123456789', 'note' => 'removed bundle' ) ), 'history: bundle joined and left' );
rv_chk( false !== strpos( $hl( array( 'kind' => 'flag', 'reason' => 'loop', 'note' => 'refused: would close a loop with x' ) ), 'loop' ), 'history: a refused loop is named' );

/* ---------- Messages ---------- */
rv_chk( 'warning' === insightweb_rec_view_message( 'loop' )[0] && false !== strpos( insightweb_rec_view_message( 'loop' )[1], 'loop' ), 'message: a refused loop is said plainly' );
rv_chk( 'warning' === insightweb_rec_view_message( 'nohold' )[0] && 'success' === insightweb_rec_view_message( 'held' )[0] && array( '', '' ) === insightweb_rec_view_message( 'whatever' ), 'message: a hold with no reason is refused in words; an unknown code prints nothing' );
foreach ( array( 'decided', 'held', 'done', 'rejected', 'open', 'linked', 'unlinked', 'bundled', 'unbundle', 'none', 'nohold', 'loop', 'exists', 'missing', 'self', 'failed' ) as $code ) {
	if ( '' === insightweb_rec_view_message( $code )[1] ) {
		rv_chk( false, 'message: every code the handler returns has words (' . $code . ')' );
	}
}
rv_chk( 'warning' === insightweb_rec_view_message( 'failed' )[0] && false !== strpos( insightweb_rec_view_message( 'failed' )[1], 'Not saved' ), 'message: a database error on a link is shown as a warning, not as nothing' );
rv_chk( 'abcdef012345' === insightweb_rec_view_pick_id( ' ABCDEF012345 ' ) && '' === insightweb_rec_view_pick_id( 'Fix the title' ) && '' === insightweb_rec_view_pick_id( 'abcdef0123456789' ), 'pick: twelve hex characters are an id; a title or a longer string is not' );

/* ---------- The item as drawn (stand-ins for WordPress) ---------- */
$ctx  = array(
	'view' => 'open',
	'can'  => true,
	'log'  => array(),
	'data' => array(
		'depends' => array( array( 'aaaaaaaaaaaa', 'bbbbbbbbbbbb' ) ),
		'bundles' => array(),
		'states'  => array( 'aaaaaaaaaaaa' => 'open', 'bbbbbbbbbbbb' => 'open' ),
		'titles'  => array( 'bbbbbbbbbbbb' => 'Fix <B>' ),
	),
);
$html = insightweb_rec_inspector( $v, $ctx );
rv_chk( false === strpos( $html, '<details' ) && false === strpos( $html, '<summary' ) && false !== strpos( $html, '<h3 id="insightweb-insp-h" tabindex="-1">' ), 'drawn: the item is an inspector with a heading and no fold' );
rv_chk( false !== strpos( $html, 'About 12 extra clicks in 28 days' ) && false !== strpos( $html, 'One input from a fallback' ) && false === strpos( $html, 'Earlier score' ), 'drawn: the summary has the impact and confidence in words; the earlier score is drawn nowhere' );
rv_chk( false !== strpos( $html, 'The rules&#039; decision' ) && false !== strpos( $html, 'The rules say: Act.' ) && false !== strpos( $html, 'Your decision: Monitor' ) && strpos( $html, 'The rules say' ) < strpos( $html, '<h4>Your decision</h4>' ), 'drawn: the rules\' decision and the owner\'s decision are separate blocks' );
rv_chk( false !== strpos( $html, 'Evidence for' ) && false !== strpos( $html, 'Evidence against' ) && false !== strpos( $html, 'Missing inputs' ) && false !== strpos( $html, 'Search Console: late' ) && false !== strpos( $html, 'Not checked in the latest run' ) && false !== strpos( $html, 'Out of date: the last check is more than four weeks old' ), 'drawn: evidence for and against, missing inputs, a late source, not evaluated and stale' );
rv_chk( false !== strpos( $html, 'Waiting on: Fix &lt;B&gt;' ) && false === strpos( $html, '<B>' ), 'drawn: what it waits on is named, and text is escaped' );
rv_chk( 5 === substr_count( $html, 'name="action" value="insightweb_rec_act"' ) && substr_count( $html, 'nonce-insightweb_rec_act' ) === substr_count( $html, '<form ' ), 'drawn: decide, mark done, reject, link and remove-dependency forms, every one with the nonce' );
rv_chk( false !== strpos( $html, 'name="what"' ) && false !== strpos( $html, 'name="hold_reason"' ) && false !== strpos( $html, 'type="date" name="review"' ) && false !== strpos( $html, 'list="insightweb-rec-ids"' ), 'drawn: what was changed, hold reason, review date and the other-recommendation field' );
rv_chk( false !== strpos( $html, 'view=quick' ) && false !== strpos( $html, 'Open Keywords, quick wins' ) && false !== strpos( $html, 'history=aaaaaaaaaaaa' ), 'drawn: the link to the screen where the fix starts, and history on demand' );
$ro = insightweb_rec_inspector( $v, array( 'can' => false ) + $ctx );
rv_chk( false === strpos( $ro, '<form' ), 'drawn: a user who may not act gets no form' );
$pv = insightweb_rec_inspector( $eng, array( 'preview' => true, 'can' => true ) );
rv_chk( false === strpos( $pv, '<form' ) && false === strpos( $pv, 'Your decision' ) && false === strpos( $pv, 'history=' ) && false !== strpos( $pv, 'The rules say: Investigate.' ), 'drawn: a preview item has no action, no owner decision and no history, only the rules\' reading' );
$rj = insightweb_rec_inspector( $leg, array( 'view' => 'rejected' ) + $ctx );
rv_chk( 1 === substr_count( $rj, '<form ' ) && false !== strpos( $rj, 'value="putback"' ) && false !== strpos( $rj, 'Rejected ' ) && false !== strpos( $rj, 'Not now' ), 'drawn: a rejected item shows its reason and one action, put back' );
$dn = insightweb_rec_inspector( insightweb_rec_view_item( rv_row( 'dddddddddddd', 'striking', 't', 'ranked', array( 'state' => 'checked' ) ) ), array( 'view' => 'checked', 'log' => array( 'dddddddddddd' => array( 'result' => 'helped', 'before' => array( 'pos' => 11.0, 'impr' => 10, 'clicks' => 1 ), 'after' => array( 'pos' => 9.0, 'impr' => 20, 'clicks' => 3 ), 'at' => 1765000000 ) ) ) + $ctx );
rv_chk( false !== strpos( $dn, 'Helped, compared with the figures when it was marked done' ) && false === stripos( $dn, 'caused' ), 'drawn: a checked item says "helped, compared with", never "caused"' );
$gr = insightweb_rec_render_list( $g, $ctx );
rv_chk( 1 === substr_count( $gr, 'id="insightweb-rec-d10000000001"' ) && 0 === substr_count( $gr, 'id="insightweb-rec-b10000000001"' ), 'drawn: a page\'s other records are not rows of their own' );

/* ---------- The screen files: reads only, guarded writes, wording ---------- */
$tab = file_get_contents( __DIR__ . '/../admin/pages/recommendations.php' );
$box = file_get_contents( __DIR__ . '/../admin/sections/overview/recommendations.php' );
$vw  = file_get_contents( __DIR__ . '/../includes/functions/rec-view.php' );
rv_chk( false === strpos( $tab, 'insightweb_si_load_tab_recommendations' ) && false === strpos( $tab . $box, 'insightweb_rec_check_due' ) && false === strpos( $tab . $box, 'insightweb_rec_run_checks' ), 'reads only: opening the tab or the Overview no longer runs the check' );
$render = substr( $tab, 0, strpos( $tab, 'function insightweb_rec_act(' ) );
$writes = '/insightweb_rec_(set_state|set_decision|put_back|link_add|link_remove|bundle_add|ensure|store_attempt|upsert_issue|set|daily|run_reviews|history_add)\s*\(/';
rv_chk( 0 === preg_match( $writes, $render ) && 0 === preg_match( $writes, $box ) && 0 === preg_match( '/\$wpdb->(insert|update|delete|replace|query)\b/', $tab . $box . $vw ) && 0 === preg_match( '/\b(update_option|add_option|delete_option|set_transient)\s*\(/', $tab . $box . $vw ), 'reads only: no write function is called while a screen is drawn, and the screen files write no row or option' );
rv_chk( 0 === preg_match( '/\$wpdb|get_option|\$_(GET|POST|REQUEST)/', $vw ), 'the view helpers are pure: no database, option or request' );
$handler = substr( $tab, strpos( $tab, "'admin_post_insightweb_rec_act'" ) );
rv_chk( false !== strpos( $handler, "check_admin_referer( 'insightweb_rec_act' )" ) && false !== strpos( $handler, 'current_user_can(' ) && strpos( $handler, 'check_admin_referer' ) < strpos( $handler, 'insightweb_rec_act( $do' ) && strpos( $handler, 'current_user_can(' ) < strpos( $handler, 'insightweb_rec_act( $do' ), 'writes: the handler checks the nonce and the capability before anything is changed' );
rv_chk( false !== strpos( $box, "value=\"insightweb_explain\"" ) && false !== strpos( $box, "wp_nonce_field( 'insightweb_explain' )" ), 'Explain with AI: the Overview form is as it was' );
rv_chk( 0 === preg_match( '/[\x{2013}\x{2014}]/u', $tab . $box . $vw ) && 0 === preg_match( '/\b(optimiz|analyz|color\b|behavior)/i', $tab . $box . $vw ) && false === stripos( $tab . $box . $vw, 'caused' ), 'wording: no em or en dash, British spelling, and nothing says a change "caused" a result' );
rv_chk( false !== strpos( $tab, 'wp insightweb rec-run' ) && false !== strpos( $tab, "__( 'Preview', 'insightweb' )" ) && false !== strpos( $box, 'This is a preview' ), 'no run stored: both screens say so, name the command, and label the on-the-fly list as a preview' );

// B1: what a partial or cut run says on the tab. Rules not judged today name the source that stopped them and why; each
// rule the quota cut says how many are shown of how many found.
$rr_entry = array(
	'rules'    => array( 'striking' => true, 'bing-crawl' => false, 'not-indexed' => true, 'duplicate' => false ),
	'cut'      => array( 'not-indexed' => 200 ),
	'why'      => array( 'bing_crawl' => 'failed', 'redirects' => 'late' ),
	'per_rule' => 100,
);
$rr = insightweb_rec_view_run_rules( $rr_entry, insightweb_rec_registry(), insightweb_rec_type_labels() );
rv_chk( 2 === count( $rr['not_judged'] ), 'run rules: two rules not judged today' );
rv_chk( false !== strpos( $rr['not_judged'][0], 'Bing crawl problems' ) && false !== strpos( $rr['not_judged'][0], 'not judged today' ) && false !== strpos( $rr['not_judged'][0], 'Bing crawl report' ) && false !== strpos( $rr['not_judged'][0], 'last run failed' ), 'run rules: a rule not judged names itself, its source and the state' );
rv_chk( false !== strpos( $rr['not_judged'][1], 'Redirects' ) && false !== strpos( $rr['not_judged'][1], 'late' ) && false === strpos( $rr['not_judged'][1], 'Search Console' ), 'run rules: only the sources that stopped the rule are named' );
rv_chk( array( 'Pages not indexed: 100 shown of 300.' ) === $rr['cut'], 'run rules: a cut rule says 100 shown of 300' );
$rr_none = insightweb_rec_view_run_rules( array(), insightweb_rec_registry(), insightweb_rec_type_labels() );
rv_chk( array() === $rr_none['not_judged'] && array() === $rr_none['cut'], 'run rules: an attempt with nothing kept says nothing' );

// B3: a not-indexed group shows its count, reason, five example addresses and a link to Pages by section and status.
$gv_members = array();
for ( $i = 1; $i <= 8; $i++ ) {
	$gv_members[] = '/news/item-' . $i . '/';
}
$gv = insightweb_rec_view_item(
	rv_row(
		'aaaaaaaaaa01',
		'not-indexed',
		'unknown:news',
		'fix_first',
		array( 'group_key' => 'unknown:news', 'members' => $gv_members ),
		array( 'index_class' => 'unknown', 'section' => 'news', 'group_size' => 8, 'members' => $gv_members, 'reasons' => array( 'URL is unknown to Google' ), 'fix_tier' => 2 )
	)
);
rv_chk( 8 === ( $gv['group']['count'] ?? null ) && array( 'URL is unknown to Google' ) === ( $gv['group']['reasons'] ?? null ), 'not-indexed group: count and reason' );
rv_chk( array_slice( $gv_members, 0, 5 ) === ( $gv['group']['examples'] ?? null ), 'not-indexed group: five example addresses' );
rv_chk( 'pages' === $gv['link']['tab'] && array( 'view' => 'unindexed', 's' => '/news/' ) === $gv['link']['args'], 'not-indexed group: the link opens Pages, not indexed, filtered by the section' );
$gv_home = insightweb_rec_view_item( rv_row( 'aaaaaaaaaa02', 'not-indexed', 'intended:home', 'investigate', array(), array( 'index_class' => 'intended', 'section' => 'home', 'members' => array( '/' ), 'reasons' => array( 'Page with redirect' ) ) ) );
rv_chk( array( 'view' => 'unindexed' ) === $gv_home['link']['args'] && 1 === $gv_home['group']['count'], 'not-indexed group of the home page: no section filter' );
$gv_page = insightweb_rec_view_item( rv_row( 'aaaaaaaaaa03', 'not-indexed', '/gone/', 'fix_first', array(), array( 'fix_tier' => 1 ) ) );
rv_chk( null === $gv_page['group'] && array( 'view' => 'unindexed' ) === $gv_page['link']['args'], 'a single not-indexed page has no group block' );

echo $rv_fail ? "$rv_fail failed\n" : "all ok\n";
// G3: a failed latest run says why on the screen, with the date of the list it still shows.
$rv_g3 = array(
	array( 'line' => insightweb_rec_view_failed_line( array( 'search_console' => 'late' ), '12 Dec 2026', '30 Nov 2026' ), 'want' => 'Nothing was judged in the run on 12 Dec 2026: Search Console, data is late. The list is from the last accepted run on 30 Nov 2026.' ),
	array( 'line' => insightweb_rec_view_failed_line( array( 'search_console' => 'failed', 'clarity' => 'failed' ), '12 Dec 2026', '30 Nov 2026' ), 'want' => 'Nothing was judged in the run on 12 Dec 2026: Search Console, last run failed; Clarity, last run failed. The list is from the last accepted run on 30 Nov 2026.' ),
	array( 'line' => insightweb_rec_view_failed_line( array(), '12 Dec 2026', '30 Nov 2026' ), 'want' => 'Nothing was judged in the run on 12 Dec 2026. The list is from the last accepted run on 30 Nov 2026.' ),
);
$rv_g3_fail = 0;
foreach ( $rv_g3 as $c ) {
	if ( $c['line'] !== $c['want'] ) {
		++$rv_g3_fail;
		echo 'FAIL G3 line: ' . $c['line'] . "\n";
	}
}
echo ( $rv_g3_fail ? 'FAIL ' : 'ok   ' ) . "G3: a failed latest run names its stored reasons and the date of the list it still shows\n";
$rv_fail = ( $rv_fail ?? 0 ) + $rv_g3_fail;

/* ---------- F33: a content-gap figure from the fallback table is labelled as an estimate ---------- */
$gfb = insightweb_rec_view_item( rv_row( 'c30000000001', 'gap', 'seed topic', 'ranked', array( 'impact' => 1200.0, 'impact_kind' => 'clicks', 'confidence' => 0.7, 'baseline' => 'fallback', 'state' => 'open' ) ) );
$gsc = insightweb_rec_view_item( rv_row( 'c30000000002', 'gap', 'seed topic', 'ranked', array( 'impact' => 1200.0, 'impact_kind' => 'clicks', 'confidence' => 1.0, 'baseline' => 'site_curve', 'state' => 'open' ) ) );
$gst = insightweb_rec_view_item( rv_row( 'c30000000003', 'striking', 'seed term', 'ranked', array( 'impact' => 1200.0, 'impact_kind' => 'clicks', 'confidence' => 0.7, 'baseline' => 'fallback', 'state' => 'open' ) ) );
$num = insightweb_rec_view_impact( 1200.0 );
rv_chk( 0 === strpos( $gfb['impact_text'], $num ) && false !== strpos( $gfb['impact_text'], 'Fallback estimate (benchmark, not this site\'s data)' ), 'F33: a gap figure from the fallback table carries the estimate label after the same figure' );
rv_chk( $num === $gsc['impact_text'] && false === strpos( $gsc['impact_text'], 'benchmark' ), 'F33: a gap figure from this site\'s own curve carries no estimate label' );
rv_chk( $num === $gst['impact_text'], 'F33: a striking figure from the fallback table is not changed (only content gaps are labelled)' );
rv_chk( false !== strpos( $gfb['baseline_text'], 'Fallback estimate (benchmark' ) && false === strpos( $gsc['baseline_text'], 'benchmark' ), 'F33: the evidence line for a gap says it is a benchmark estimate; a site-curve gap does not' );
rv_chk( 1200.0 === $gfb['impact'] && 1200.0 === $gsc['impact'] && 1200.0 === $gst['impact'], 'F33: the stored impact number is unchanged' );
/* ---------- Phase 2, commit 1: the three places, one group at a time, 50 a page ---------- */
$pg_rows = array();
for ( $i = 1; $i <= 2; $i++ ) {
	$pg_rows[] = rv_row( 'c' . str_pad( dechex( $i ), 11, '0', STR_PAD_LEFT ), 'crawler-access', '/crawl' . $i . '/', 'fix_first', array(), array( 'fix_tier' => 1 ) );
}
for ( $i = 1; $i <= 3; $i++ ) {
	$pg_rows[] = rv_row( 'd' . str_pad( dechex( $i ), 11, '0', STR_PAD_LEFT ), 'clarity-flag', '/clar' . $i . '/', 'fix_first', array(), array( 'fix_tier' => 2, 'severity' => 'medium' ) );
}
$pg_rows[] = rv_row( 'e00000000001', 'duplicate', '/dup/', 'fix_first', array(), array( 'fix_tier' => 3, 'confirmed' => true, 'group_size' => 3 ) );
for ( $i = 1; $i <= 120; $i++ ) {
	$pg_rows[] = rv_row( 'f' . str_pad( dechex( $i ), 11, '0', STR_PAD_LEFT ), 'low-ctr', '/low' . $i . '/', 'ranked', array(), array( 'impr' => 1000 - $i ) );
}
for ( $i = 1; $i <= 4; $i++ ) {
	$pg_rows[] = rv_row( '1' . str_pad( dechex( $i ), 11, '0', STR_PAD_LEFT ), 'gap', 'gap ' . $i, 'ranked', array(), array( 'impr' => 10 ) );
}
for ( $i = 1; $i <= 3; $i++ ) {
	$pg_rows[] = rv_row( '2' . str_pad( dechex( $i ), 11, '0', STR_PAD_LEFT ), 'not-indexed', '/ni' . $i . '/', 'investigate', array(), array( 'impr' => 5 ) );
}
$pg_views = insightweb_rec_view_groups( insightweb_rec_view_open_rows( $pg_rows ) );
$pg       = insightweb_rec_view_place_groups( $pg_views );
rv_chk( array( 'crawler-access', 'page-quality', 'duplicate' ) === array_column( $pg['fix_first'], 'key' ), 'places: fix first has three groups, crawler access, page quality, duplicates, in that order' );
rv_chk( array( 2, 3, 1 ) === array_map( fn( $g ) => count( $g['views'] ), $pg['fix_first'] ), 'places: fix first groups count 2, 3 and 1 items' );
rv_chk( array( 'low-ctr', 'gap' ) === array_column( $pg['ranked'], 'key' ) && array( 'not-indexed' ) === array_column( $pg['investigate'], 'key' ), 'places: ranked groups by kind, investigate groups by kind' );
rv_chk( 'Page quality' === $pg['fix_first'][1]['label'] && 'Pages few people click' === $pg['ranked'][0]['label'], 'places: each group has its plain name' );
rv_chk( 'gap' === insightweb_rec_view_select_group( $pg['ranked'], 'gap' ) && 'low-ctr' === insightweb_rec_view_select_group( $pg['ranked'], 'nope' ) && '' === insightweb_rec_view_select_group( array(), 'x' ), 'selection: the asked group, else the first group of the place, else nothing' );
$pp = insightweb_rec_view_page( $pg['ranked'][0]['views'], 2 );
rv_chk( 50 === count( $pp['rows'] ) && 3 === $pp['pages'] && 51 === $pp['from'] && 100 === $pp['to'] && 120 === $pp['total'], 'paging: page 2 of 120 shows items 51 to 100, 50 a page' );
$pp9 = insightweb_rec_view_page( $pg['ranked'][0]['views'], 9 );
$pp0 = insightweb_rec_view_page( $pg['ranked'][0]['views'], 0 );
rv_chk( 3 === $pp9['page'] && 101 === $pp9['from'] && 120 === $pp9['to'] && 20 === count( $pp9['rows'] ) && 1 === $pp0['page'], 'paging: a page past the end is the last page; zero is page one' );
rv_chk( 0 === insightweb_rec_view_page( array(), 1 )['total'] && 0 === insightweb_rec_view_page( array(), 1 )['from'], 'paging: an empty group has no items and no range' );
rv_chk( 'Last run: 18 Dec 2026, 06:55. 129 items.' === insightweb_rec_view_last_run_line( '18 Dec 2026, 06:55', 129 ) && false === strpos( insightweb_rec_view_last_run_line( '18 Dec 2026, 06:55', 129 ), 'rule set' ), 'status: the last run line has the date and the items, and no rule set' );
rv_chk( 'Last run: 18 Dec 2026, 06:55. 1 item.' === insightweb_rec_view_last_run_line( '18 Dec 2026, 06:55', 1 ), 'status: one item is singular' );
rv_chk( '2 sources not judged today: Search volume, Bing crawl report. Their items stay as they were.' === insightweb_rec_view_unjudged_line( array( 'Search volume', 'Bing crawl report' ) ), 'status: two unjudged sources are named, and their items are said to stay' );
rv_chk( '1 source not judged today: Search volume. Its items stay as they were.' === insightweb_rec_view_unjudged_line( array( 'Search volume' ) ), 'status: one unjudged source is singular' );
rv_chk( '' === insightweb_rec_view_unjudged_line( array() ), 'status: nothing unjudged, nothing said' );
$pl_html = insightweb_rec_render_place( 'insightweb-rec-place-ranked', 'Ranked by priority', 'Best first.', $pg['ranked'], 'gap', 1, 'Nothing ranked.', array( 'view' => 'open', 'can' => true, 'log' => array(), 'data' => array() ) );
rv_chk( false !== strpos( $pl_html, '<h2 id="insightweb-rec-place-ranked-h">Ranked by priority</h2>' ), 'place: heading is an h2 that names the place' );
rv_chk( 1 === substr_count( $pl_html, 'aria-current="true"' ) && false !== strpos( $pl_html, 'rec_group=gap' ) && false !== strpos( $pl_html, 'Content gaps' ), 'place: the group selector is links, one of them current' );
rv_chk( false !== strpos( $pl_html, 'Showing 1 to 4 of 4 in Content gaps.' ) && 0 === substr_count( $pl_html, 'rec_page=' ) , 'place: the selected group states its range; one page needs no Next or Previous' );
$pl_html2 = insightweb_rec_render_place( 'insightweb-rec-place-ranked', 'Ranked by priority', 'Best first.', $pg['ranked'], 'low-ctr', 2, 'Nothing ranked.', array( 'view' => 'open', 'can' => true, 'log' => array(), 'data' => array() ) );
rv_chk( false !== strpos( $pl_html2, 'Showing 51 to 100 of 120 in Pages few people click.' ) && false !== strpos( $pl_html2, 'rec_page=1' ) && false !== strpos( $pl_html2, 'rec_page=3' ), 'place: page 2 shows 51 to 100 of 120, with Previous and Next in the address' );
rv_chk( false !== strpos( insightweb_rec_render_place( 'x', 'Investigate', 'i', array(), '', 1, 'Nothing to investigate.', array() ), 'Nothing to investigate.' ), 'place: an empty place says so in words' );

/* ---------- Phase 2, commit 2: the row ---------- */
rv_chk( 'bot' === insightweb_rec_kind_icon( 'crawler-access' ) && 'plus' === insightweb_rec_kind_icon( 'gap' ) && 'duplicate' === insightweb_rec_kind_icon( 'duplicate' ) && 'help' === insightweb_rec_kind_icon( 'nothing-here' ), 'kind icon: each kind has its icon from the plugin set; an unknown kind gets help' );
rv_chk( 'clock' === insightweb_rec_state_icon( 'deferred' ) && 'ban' === insightweb_rec_state_icon( 'rejected' ) && 'check' === insightweb_rec_state_icon( 'done' ) && '' === insightweb_rec_state_icon( 'open' ), 'state icon: only the states that vary carry one; open carries none' );
$rw_v  = insightweb_rec_view_item( rv_row( 'a10000000001', 'crawler-access', '/seed-page-115/', 'fix_first', array( 'title' => 'GPTBot cannot reach /seed-page-115/' ), array( 'fix_tier' => 1 ) ) );
$rw    = insightweb_rec_row( $rw_v, array( 'view' => 'open', 'group' => 'crawler-access', 'page' => 1, 'can' => true, 'log' => array(), 'data' => array() ) );
rv_chk( false !== strpos( $rw, '<li class="insightweb-rec-row" id="insightweb-rec-a10000000001">' ) && false !== strpos( $rw, 'rec=a10000000001' ) && false !== strpos( $rw, 'rec_group=crawler-access' ) && false !== strpos( $rw, '#insightweb-insp' ), 'row: one list item with its anchor, linking to the inspector and keeping the kind' );
rv_chk( false !== strpos( $rw, '<span class="insightweb-rec-row__t">/seed-page-115/</span>' ) && false !== strpos( $rw, 'GPTBot cannot reach' ), 'row: the page leads, and the rule\'s sentence says why' );
rv_chk( false !== strpos( $rw, 'insightweb-rec-row__ic' ) && false === strpos( $rw, 'Earlier score' ) && false === strpos( $rw, '<details' ) && false === strpos( $rw, 'insightweb-status' ), 'row: a kind icon, no earlier score, no disclosure, and no chip when nothing is an exception' );
$rw_x  = insightweb_rec_view_item( rv_row( 'a10000000002', 'clarity-flag', '/clar/', 'fix_first', array( 'title' => 'Visitors struggle on /clar/', 'not_evaluated' => true ), array( 'fix_tier' => 2 ) ) );
$rw_xh = insightweb_rec_row( $rw_x, array( 'view' => 'open', 'group' => 'page-quality', 'page' => 2 ) );
rv_chk( false !== strpos( $rw_xh, 'Not checked in the latest run' ) && 1 === substr_count( $rw_xh, 'insightweb-status insightweb-status--warning' ) && false !== strpos( $rw_xh, 'rec_page=2' ), 'row: an exception shows one chip, in words, and keeps the page' );
$rw_d  = insightweb_rec_view_item( rv_row( 'a10000000003', 'low-ctr', '/low/', 'ranked', array( 'title' => 'Few people click /low/', 'state' => 'done', 'state_at' => 1765000000 ), array() ) );
$rw_dh = insightweb_rec_row( $rw_d, array( 'view' => 'done', 'log' => array( 'a10000000003' => array( 'at' => 1765000000 ) ) ) );
rv_chk( false !== strpos( $rw_dh, 'insightweb-rec-row__fig' ) && false !== strpos( $rw_dh, 'Done ' ) && false !== strpos( $rw_dh, 'insightweb-rec-row__state' ), 'row: a done row names the date it was done, and carries its state icon' );
rv_chk( false !== strpos( $rw_dh, 'view=done' ) && false !== strpos( $rw_dh, 'rec=a10000000003' ), 'row: in another view the link keeps that view' );

/* ---------- Phase 2, commit 3: the inspector at its own address ---------- */
$pos_groups = array(
	array( 'key' => 'gap', 'label' => 'Content gaps', 'views' => array( array( 'id' => 'x1' ), array( 'id' => 'x2' ), array( 'id' => 'x3' ) ) ),
	array( 'key' => 'low', 'label' => 'Pages few people click', 'views' => array( array( 'id' => 'y1' ) ) ),
);
rv_chk( array( 'n' => 2, 'of' => 3, 'key' => 'gap' ) === insightweb_rec_view_position( $pos_groups, 'x2' ), 'position: an item is second of three in its kind' );
rv_chk( array() === insightweb_rec_view_position( $pos_groups, 'zz' ), 'position: an item in none of these kinds has no position' );
rv_chk( '28 days to 15 Dec 2026, compared with the 28 days before.' === insightweb_rec_view_period_line( 28, '15 Dec 2026' ), 'period: the window is written once, in words' );
$cs3 = insightweb_rec_view_context_split( array( 'a', 'b', 'c', 'd', 'e' ), false );
rv_chk( 3 === count( $cs3['shown'] ) && 5 === $cs3['total'] && true === $cs3['more'], 'context: five lines show three, and say there are more' );
$cs4 = insightweb_rec_view_context_split( array( 'a', 'b', 'c', 'd', 'e' ), true );
rv_chk( 5 === count( $cs4['shown'] ) && true === $cs4['more'], 'context: asked for all, all five show, and the link back to three stays' );
$cs1 = insightweb_rec_view_context_split( array( 'a' ), false );
rv_chk( array( 'a' ) === $cs1['shown'] && false === $cs1['more'], 'context: one line shows and needs no link' );
$fv = insightweb_rec_view_item( rv_row( 'a20000000001', 'low-ctr', '/f/', 'ranked', array( 'title' => 'F' ), array() ) );
$fv['linked'] = array( insightweb_rec_view_item( rv_row( 'a20000000002', 'low-ctr', '/g/', 'ranked', array( 'title' => 'G' ), array() ) ) );
rv_chk( 'a20000000002' === insightweb_rec_find_view( array( $fv ), 'a20000000002' )['id'] && 'a20000000001' === insightweb_rec_find_view( array( $fv ), 'a20000000001' )['id'] && null === insightweb_rec_find_view( array( $fv ), 'a2000000000f' ), 'find: an item is found as a row, or as one of a page\'s other items; a missing one is null' );
$iv = insightweb_rec_view_item( rv_row( 'a30000000001', 'low-ctr', '/ins/', 'ranked', array( 'title' => 'Few people click /ins/' ), array( 'impr' => 100 ) ) );
$iv['context'] = array( 'one', 'two', 'three', 'four' );
$iv['linked']  = array( insightweb_rec_view_item( rv_row( 'a30000000002', 'low-ctr', '/ins2/', 'ranked', array( 'title' => 'Also' ), array() ) ) );
$ins = insightweb_rec_inspector( $iv, array( 'view' => 'open', 'can' => true, 'log' => array(), 'data' => array() ) );
rv_chk( false === strpos( $ins, '<details' ) && false === strpos( $ins, '<summary' ), 'inspector: no fold anywhere' );
rv_chk( false !== strpos( $ins, 'Context (4)' ) && false !== strpos( $ins, 'See all 4 context items' ) && false === strpos( $ins, '<li>four</li>' ) && false !== strpos( $ins, '<li>three</li>' ), 'inspector: context shows three, with its count and a link to all of it' );
rv_chk( false !== strpos( $ins, 'Also about this page' ) && false !== strpos( $ins, 'insightweb-rec-row' ) && false !== strpos( $ins, 'rec=a30000000002' ), 'inspector: the other items about the page are rows, each with its own address' );
$scr = insightweb_rec_screen( '<ul></ul>', array( 'view' => 'open', 'focus' => 'a30000000001', 'group' => 'low-ctr', 'page' => 1, 'can' => true, 'log' => array(), 'data' => array() ), array( $iv ), array( array( 'key' => 'low-ctr', 'views' => array( $iv ) ) ) );
rv_chk( false !== strpos( $scr, 'has-insp' ) && false !== strpos( $scr, 'Back to the list' ) && false !== strpos( $scr, '1 of 1' ) && false !== strpos( $scr, 'id="insightweb-insp"' ) && false !== strpos( $scr, 'rec_group=low-ctr' ), 'screen: with an item asked for, the inspector sits beside the list, with a way back and its place' );
$scr0 = insightweb_rec_screen( '<ul></ul>', array( 'view' => 'open', 'focus' => '', 'group' => '', 'page' => 1 ), array( $iv ), array() );
rv_chk( false === strpos( $scr0, 'has-insp' ) && false === strpos( $scr0, '<aside' ), 'screen: with no item asked for, the list stands alone' );

/* ---------- Phase 2, commit 4: the footer decisions post the same fields as before ---------- */
$ft = insightweb_rec_inspector( $iv, array( 'view' => 'open', 'can' => true, 'log' => array(), 'data' => array() ) );
rv_chk( false === strpos( $ft, '<select name="decision"' ), 'footer: the decision is a segmented control, not a select' );
foreach ( array( 'act', 'investigate', 'monitor', 'hold' ) as $dv ) {
	rv_chk( false !== strpos( $ft, 'name="decision" value="' . $dv . '"' ), 'footer: decision button posts decision=' . $dv );
}
rv_chk( false !== strpos( $ft, 'name="do" value="decide"' ) && false !== strpos( $ft, 'name="hold_reason"' ) && false !== strpos( $ft, 'name="review"' ), 'footer: decide form still carries do=decide, hold_reason and review' );
rv_chk( false !== strpos( $ft, 'name="do" value="done"' ) && false !== strpos( $ft, 'name="what"' ), 'footer: done form still carries do=done and what' );
rv_chk( false !== strpos( $ft, 'name="do" value="reject"' ) && false !== strpos( $ft, '<select name="reason">' ), 'footer: reject form still carries do=reject and reason' );
rv_chk( false !== strpos( $ft, 'name="do" value="link"' ) && false !== strpos( $ft, 'name="other"' ) && false !== strpos( $ft, 'name="kind" value="depends"' ) && false !== strpos( $ft, 'name="kind" value="bundle"' ), 'footer: link form still carries do=link, other and kind' );
rv_chk( 1 === substr_count( $ft, 'name="_wpnonce"' ) || substr_count( $ft, 'name="_wpnonce"' ) > 1, 'footer: every form carries the nonce' );
rv_chk( false !== strpos( $ft, 'aria-pressed="false"' ), 'footer: the segments say which decision is set' );

/* ---------- Review fixes: the default button and the pressed state ---------- */
foreach ( array( 'none', 'act', 'investigate', 'monitor', 'hold' ) as $dv ) {
	$item = $iv;
	$item['decision'] = $dv;
	$html = insightweb_rec_inspector( $item, array( 'view' => 'open', 'can' => true, 'log' => array(), 'data' => array() ) );
	$at   = strpos( $html, 'name="do" value="decide"' );
	$end  = false === $at ? false : strpos( $html, '</form>', $at );
	$slice = ( false === $at || false === $end ) ? '' : substr( $html, $at, $end - $at );
	$first = preg_match( '/<button[^>]*name="decision"[^>]*>/', $slice, $m ) ? $m[0] : '';
	rv_chk( false !== strpos( $first, 'value="' . $dv . '"' ), 'enter: the first submit control in the decide form carries the current decision (' . $dv . ')' );
}
$pinned = $iv;
$pinned['decision'] = 'hold';
$hold_html = insightweb_rec_inspector( $pinned, array( 'view' => 'open', 'can' => true, 'log' => array(), 'data' => array() ) );
rv_chk( false !== strpos( $hold_html, 'aria-pressed="true"' ) && false !== strpos( $hold_html, 'data-icon="check"' ), 'pressed: the set decision carries a check icon, not colour alone' );

/* ---------- Search branch: title search, shown once a kind passes 50 rows ---------- */
$srch = array( array( 'id' => 's1', 'title' => 'Blue widgets' ), array( 'id' => 's2', 'title' => 'Red gadgets' ), array( 'id' => 's3', 'title' => 'BLUE sofas' ) );
rv_chk( array( 's1', 's3' ) === array_column( insightweb_rec_view_title_match( $srch, 'blue' ), 'id' ), 'search: title match is case-insensitive and keeps the order' );
rv_chk( 3 === count( insightweb_rec_view_title_match( $srch, '' ) ), 'search: an empty query keeps every row' );
rv_chk( array() === insightweb_rec_view_title_match( $srch, 'zebra' ), 'search: no match gives an empty list' );
$many = array();
for ( $i = 1; $i <= 51; $i++ ) {
	$many[] = insightweb_rec_view_item( rv_row( sprintf( 'b5%010x', $i ), 'low-ctr', '/m' . $i . '/', 'ranked', array( 'title' => 'Page ' . $i ), array( 'impr' => 100 ) ) );
}
$few = array_slice( $many, 0, 3 );
$grp = static fn( array $vs ): array => array( array( 'key' => 'low-ctr', 'label' => 'Pages few people click', 'views' => $vs ) );
$shown_many = insightweb_rec_render_place( 'insightweb-rec-place-ranked', 'Ranked', 'intro', $grp( $many ), 'low-ctr', 1, 'Empty', array( 'view' => 'open' ) );
rv_chk( false !== strpos( $shown_many, 'name="rec_q"' ), 'search: a kind with 51 rows shows the title search' );
$shown_few = insightweb_rec_render_place( 'insightweb-rec-place-ranked', 'Ranked', 'intro', $grp( $few ), 'low-ctr', 1, 'Empty', array( 'view' => 'open' ) );
rv_chk( false === strpos( $shown_few, 'name="rec_q"' ), 'search: a kind with 3 rows shows no search' );
$hit = insightweb_rec_render_place( 'insightweb-rec-place-ranked', 'Ranked', 'intro', $grp( $many ), 'low-ctr', 1, 'Empty', array( 'view' => 'open', 'q' => 'Page 5' ) );
rv_chk( false !== strpos( $hit, 'of 3 in' ) && false !== strpos( $hit, 'value="Page 5"' ), 'search: a query narrows the kind and keeps the query in the field' );
$pg2 = insightweb_rec_render_place( 'insightweb-rec-place-ranked', 'Ranked', 'intro', $grp( $many ), 'low-ctr', 1, 'Empty', array( 'view' => 'open', 'q' => 'Page' ) );
rv_chk( false !== strpos( $pg2, 'rec_page=2' ) && false !== strpos( $pg2, 'rec_q=Page' ), 'search: the pager keeps the query when the matches run to a second page' );

if ( isset( $GLOBALS['iw_fail'] ) ) {
	$GLOBALS['iw_fail'] += $rv_fail;
} else {
	exit( $rv_fail ? 1 : 0 );
}
