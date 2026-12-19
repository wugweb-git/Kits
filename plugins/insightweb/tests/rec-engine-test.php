<?php
/**
 * The recommendation engine (includes/functions/recommendations.php) with no WordPress:
 *
 * 1. The worked example: a term at position 12 (110 extra clicks) and a page at position 3 (280), with the site's curves
 *    and with the fallback table; the page first, by about 2.5 times.
 * 2. The page curve: built from by-page rows (10+ impressions, 5+ pages per position); the term curve unchanged.
 * 3. The missing-data rule: an impact input NA sends the item to investigate (never 0); a supporting input NA sets
 *    confidence 0.4; a known zero is 0; the six source states (a rule off, or NA for its impact).
 * 4. The three places and their order: fix first (tiers, severity, confirmed duplicates), ranked by priority,
 *    investigate; stable for the same data; the limit cuts from the end.
 * 5. One page, one place: linked items without merging records.
 * 6. The item shape: every key present, with the values the contract allows.
 * 7. Regression: the three existing rules fire on the same inputs as before, with the same ids and scores.
 * 8. The builder reads no site data, options, database or network.
 *
 * Usage: php plugins/insightweb/tests/rec-engine-test.php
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
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

$GLOBALS['re_fail'] = 0;

// Stubs are declared only when run.php (or another caller) has not declared them.
if ( ! function_exists( '__' ) ) {
	/** Stub: translation passthrough. */
	function __( $s, $d = '' ) {
		unset( $d );
		return $s;
	}
}
if ( ! function_exists( '_n' ) ) {
	/** Stub: plural passthrough. */
	function _n( $one, $many, $n, $d = '' ) {
		unset( $d );
		return 1 === (int) $n ? $one : $many;
	}
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	/** Stub: number formatting. */
	function number_format_i18n( $n, $d = 0 ) {
		return number_format( (float) $n, (int) $d );
	}
}
if ( ! function_exists( 'add_action' ) ) {
	/** Stub: hooks are not run here. */
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	/** Stub. */
	function add_filter() {}
}
if ( ! function_exists( 'apply_filters' ) ) {
	/** Stub: filters pass the value through. */
	function apply_filters( $hook, $value = null ) {
		unset( $hook );
		return $value;
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	/** Stub: no transients. */
	function get_transient( $k ) {
		unset( $k );
		return false;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	/** Stub. */
	function set_transient( $k, $v, $t = 0 ) {
		unset( $k, $v, $t );
		return true;
	}
}

/** One check: prints ok or FAIL, counts failures. */
function re_chk( bool $ok, string $what ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		$GLOBALS['re_fail']++;
	}
}

/** Items of one type, in list order. */
function re_of( array $items, string $type ): array {
	return array_values( array_filter( $items, fn( $it ) => $it['type'] === $type ) );
}

/** Index of the first item with this type and target, or -1. */
function re_at( array $items, string $type, string $target ): int {
	foreach ( $items as $i => $it ) {
		if ( $it['type'] === $type && $it['target'] === $target ) {
			return $i;
		}
	}
	return -1;
}

require_once __DIR__ . '/../includes/functions/score.php';
require_once __DIR__ . '/../includes/functions/compute.php';
require_once __DIR__ . '/../includes/functions/rec-sources.php'; // the not-indexed classes and sections (B3)
require dirname( __DIR__ ) . '/includes/functions/rec-conflicts.php'; // real conflicts (B8), loaded by the bootstrap in the plugin
require_once __DIR__ . '/../includes/functions/recommendations.php';
if ( ! function_exists( 'insightweb_si_clarity_flagged' ) ) {
	/** Test stand-in for clarity.php (not loaded here). */
	function insightweb_si_clarity_flagged( array $m ): bool {
		unset( $m );
		return false;
	}
}
require_once __DIR__ . '/../includes/functions/rec-patterns.php'; // Opportunity Intelligence, attached by the live list.
require_once __DIR__ . '/../includes/functions/recommendation-log.php'; // the store ids the quota names (insightweb_rec_item_id())

$ok_states = array(); // every source ok (the default).

/* ---------- 1. Worked example ---------- */
$kw = array( array( 'label' => 'term twelve', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0 ) );
$pg = array( '/page-three' => array( 'clicks' => 120, 'impr' => 4000, 'pos' => 3.0 ) );

$site = insightweb_rec_build( $kw, $pg, array( 'term_curve' => array( 5 => 0.06 ), 'page_curve' => array( 3 => 0.10 ) ) );
$st   = $site[ re_at( $site, 'striking', 'term twelve' ) ] ?? null;
$lc   = $site[ re_at( $site, 'low-ctr', '/page-three' ) ] ?? null;
re_chk( null !== $st && abs( $st['impact'] - 110.0 ) < 0.01, 'worked example: a term at position 12, 2,000 impressions, 10 clicks gains 110 extra clicks (site curve)' );
re_chk( null !== $lc && abs( $lc['impact'] - 280.0 ) < 0.01, 'worked example: a page at position 3, 4,000 impressions at 3% (usual 10%) gains 280 extra clicks (site curve)' );
re_chk( 'site_curve' === $st['baseline'] && 'site_curve' === $lc['baseline'] && 1.0 === $st['confidence'] && 1.0 === $lc['confidence'], 'site curves: baseline site_curve, confidence 1.0' );
re_chk( abs( $st['priority'] - 110.0 ) < 0.01 && abs( $lc['priority'] - 280.0 ) < 0.01, 'priority = impact x confidence x ease x m_c (ease 1, m_c 1)' );
re_chk( $lc['priority'] > $st['priority'] && $lc['priority'] / $st['priority'] > 2.4 && $lc['priority'] / $st['priority'] < 2.6, 'worked example: the page comes first, by about 2.5 times' );
re_chk( array( 'site_curve' ) === array_values( array_unique( array_column( array( $st, $lc ), 'baseline' ) ) ), 'worked example: both items use the site curves' );

$fb = insightweb_rec_build( $kw, $pg );
$fs = $fb[ re_at( $fb, 'striking', 'term twelve' ) ];
$fl = $fb[ re_at( $fb, 'low-ctr', '/page-three' ) ];
re_chk( 'fallback' === $fs['baseline'] && 0.7 === $fs['confidence'] && abs( $fs['priority'] - 77.0 ) < 0.01, 'no curve: the fixed table is the labelled fallback, confidence 0.7 (priority 77)' );
re_chk( abs( $fs['impact'] - 110.0 ) < 0.01 && abs( $fl['impact'] - 280.0 ) < 0.01 && 'fallback' === $fl['baseline'], 'no curve: the same 110 and 280 from the fallback table' );

/* ---------- 2. Curves ---------- */
$pc = insightweb_si_page_ctr_curve( array(
	array( 3.2, 2, 20 ), array( 3.0, 2, 20 ), array( 2.9, 2, 20 ), array( 3.4, 2, 20 ), array( 3.1, 2, 20 ), // five pages at 0.1
	array( 3.0, 9, 9 ),                                                                                     // under 10 impressions
	array( 7.0, 5, 50 ), array( 7.0, 5, 50 ), array( 7.0, 5, 50 ), array( 7.0, 5, 50 ),                     // only four pages
) );
re_chk( isset( $pc[3] ) && abs( $pc[3] - 0.1 ) < 1e-9, 'page curve: the median of pages with 10+ impressions at the rounded position' );
re_chk( ! isset( $pc[7] ), 'page curve: a position with fewer than 5 pages has no value (fallback applies)' );
$tc = insightweb_si_ctr_curve( array( array( 5.0, 6, 100 ), array( 5.1, 6, 100 ), array( 4.9, 6, 100 ), array( 5.0, 6, 100 ), array( 5.0, 6, 100 ) ) );
re_chk( isset( $tc[5] ) && abs( $tc[5] - 0.06 ) < 1e-9, 'term curve: unchanged behaviour (median, 5 terms per position)' );
re_chk( insightweb_si_page_ctr_curve( array() ) === array(), 'page curve: no rows, no curve' );

/* ---------- 3. Missing data and source states ---------- */
$g_nv = insightweb_rec_build( array(), array(), array( 'gaps' => array( array( 'target' => 'no volume term', 'impr' => 300, 'volume28' => null, 'pos' => null, 'has_page' => false ) ) ) );
$g    = $g_nv[ re_at( $g_nv, 'gap', 'no volume term' ) ] ?? null;
re_chk( null !== $g && 'investigate' === $g['place'] && null === $g['impact'] && null === $g['priority'], 'no volume: a gap is investigate with impact null, never 0' );
re_chk( null !== $g && in_array( 'volume28', $g['na'], true ), 'no volume: the missing input is listed' );

$g_zero = insightweb_rec_build( array(), array(), array( 'gaps' => array( array( 'target' => 'zero volume term', 'impr' => 0, 'volume28' => 0, 'pos' => null, 'has_page' => false ) ) ) );
$gz     = $g_zero[ re_at( $g_zero, 'gap', 'zero volume term' ) ] ?? null;
re_chk( null !== $gz && 'ranked' === $gz['place'] && 0.0 === $gz['impact'] && 0.0 === $gz['priority'], 'a known zero volume is a measured 0: ranked with impact 0' );

$g_na = insightweb_rec_build( array(), array(), array( 'sources' => array( 'volume' => 'not_connected' ), 'gaps' => array( array( 'target' => 'volume is off', 'impr' => 300, 'volume28' => 900, 'pos' => null, 'has_page' => false ) ) ) );
$gn   = $g_na[ re_at( $g_na, 'gap', 'volume is off' ) ] ?? null;
re_chk( null !== $gn && 'investigate' === $gn['place'] && null === $gn['impact'] && in_array( 'volume', $gn['na'], true ), 'volume source not connected: an impact input NA, so investigate, even with a figure present' );

$g_off = insightweb_rec_build( array(), array(), array( 'sources' => array( 'volume' => 'switched_off' ), 'gaps' => array( array( 'target' => 'off term', 'impr' => 300, 'volume28' => 900, 'pos' => null, 'has_page' => false ) ) ) );
re_chk( array() === re_of( $g_off, 'gap' ), 'volume switched off: the gap rule does not run at all' );

// Bug 24: a gap row whose volume came from Glimpse or Keyword Planner says so in its evidence, and Bing's state does not blank it.
$vs = array( 'target' => 'monthly term', 'impr' => 300, 'volume_28d' => 2800.0, 'volume_source' => 'glimpse', 'position' => null, 'has_page' => false );
$g_gl = insightweb_rec_build( array(), array(), array( 'term_curve' => array( 5 => 0.06 ), 'gaps' => array( $vs ) ) );
$gg   = $g_gl[ re_at( $g_gl, 'gap', 'monthly term' ) ] ?? null;
re_chk( null !== $gg && 'ranked' === $gg['place'] && abs( $gg['impact'] - 168.0 ) < 0.01, 'bug 24: a Glimpse volume ranks the gap: 2,800 x 0.06 = 168' );
re_chk( null !== $gg && false !== strpos( $gg['facts'], 'Volume source: Glimpse' ), 'bug 24: the evidence names Glimpse' );
$g_kp = insightweb_rec_build( array(), array(), array( 'gaps' => array( array( 'volume_source' => 'kp', 'target' => 'kp term' ) + $vs ) ) );
$gk   = $g_kp[ re_at( $g_kp, 'gap', 'kp term' ) ] ?? null;
re_chk( null !== $gk && false !== strpos( $gk['facts'], 'Volume source: Keyword Planner' ), 'bug 24: the evidence names Keyword Planner' );
$g_nb = insightweb_rec_build( array(), array(), array( 'sources' => array( 'volume' => 'not_connected' ), 'gaps' => array( $vs ) ) );
$gb   = $g_nb[ re_at( $g_nb, 'gap', 'monthly term' ) ] ?? null;
re_chk( null !== $gb && 'ranked' === $gb['place'] && null !== $gb['impact'] && ! in_array( 'volume', $gb['na'], true ), 'bug 24: Bing not connected does not blank a Glimpse or Keyword Planner volume' );
$g_nb2 = insightweb_rec_build( array(), array(), array( 'sources' => array( 'volume' => 'not_connected' ), 'gaps' => array( array( 'target' => 'bing term', 'impr' => 300, 'volume_28d' => 900, 'position' => null, 'has_page' => false ) ) ) );
$gb2   = $g_nb2[ re_at( $g_nb2, 'gap', 'bing term' ) ] ?? null;
re_chk( null !== $gb2 && 'investigate' === $gb2['place'] && in_array( 'volume', $gb2['na'], true ), 'bug 24: a Bing volume with Bing not connected is still NA, as before' );
// Byte-identical for Bing-only rows: the facts line and the whole item carry no source text.
$plain = insightweb_rec_build( array(), array(), array( 'term_curve' => array( 5 => 0.06 ), 'gaps' => array( array( 'target' => 'bing only', 'impr' => 300, 'volume_28d' => 400.0, 'position' => 12.0, 'has_page' => false ) ) ) );
$pi    = $plain[ re_at( $plain, 'gap', 'bing only' ) ] ?? null;
re_chk( null !== $pi && 'Search term: "bing only". Search volume over 28 days: 400. Impressions: 300. Average position: 12.0. No page of this site in the top 20.' === $pi['facts'], 'bug 24: a Bing-only gap keeps its facts text exactly' );

$kw_s   = array( array( 'label' => 'term twelve', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0 ) );
$a_ok   = insightweb_rec_build( $kw_s, array(), array( 'term_curve' => array( 5 => 0.06 ), 'sources' => array( 'pagespeed' => 'ok' ) ) );
$a_fail = insightweb_rec_build( $kw_s, array(), array( 'term_curve' => array( 5 => 0.06 ), 'sources' => array( 'pagespeed' => 'failed' ) ) );
re_chk( $a_ok[0]['impact'] === $a_fail[0]['impact'] && $a_ok[0]['confidence'] === $a_fail[0]['confidence'], 'a failed source the rule does not use has no effect on it' );

$s_na = insightweb_rec_build( $kw_s, array(), array( 'term_curve' => array( 5 => 0.06 ), 'sources' => array( 'search_console' => 'not_connected' ) ) );
re_chk( 'investigate' === $s_na[0]['place'] && null === $s_na[0]['impact'] && null === $s_na[0]['priority'], 'striking: the Search Console impact source NA sends the item to investigate' );

$off_kw = insightweb_rec_build( $kw_s, array(), array( 'sources' => array( 'search_console' => 'not_installed' ) ) );
re_chk( array() === re_of( $off_kw, 'striking' ), 'striking: a source not installed means the rule does not run' );
$states_ok = true;
foreach ( array( 'not_installed', 'switched_off' ) as $s ) {
	$states_ok = $states_ok && ! insightweb_rec_rule_runs( 'striking', array( 'search_console' => $s ) );
}
foreach ( array( 'ok', 'not_connected', 'failed', 'not_yet' ) as $s ) {
	$states_ok = $states_ok && insightweb_rec_rule_runs( 'striking', array( 'search_console' => $s ) );
}
re_chk( $states_ok, 'six states: not installed and switched off stop the rule; ok, not connected, failed and not yet let it run' );

$pos_null = insightweb_rec_build( array( array( 'label' => 'no position', 'impr' => 900, 'clicks' => 1, 'pos' => null ) ), array() );
re_chk( array() === re_of( $pos_null, 'striking' ), 'striking: a term with no position is not listed' );

$dup_na = insightweb_rec_build( array(), array( '/a' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0 ), '/a/' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0 ) ) );
$dn     = re_of( $dup_na, 'duplicate' )[0] ?? null;
re_chk( null !== $dn && 'investigate' === $dn['place'] && 0.4 === $dn['confidence'] && in_array( 'canonical_redirect', $dn['na'], true ), 'duplicate with no canonical or redirect data: investigate (not confirmed), confidence stays 0.4, the missing input is listed' );
re_chk( null !== $dn && null === $dn['impact'] && null === $dn['fix_tier'] && null === $dn['priority'], 'duplicate not confirmed: no click figure, no fix tier' );

$dup_ok = insightweb_rec_build( array(), array( '/k' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0, 'canonical' => '/k' ), '/k/' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0, 'canonical' => '/k' ) ) );
$dk     = re_of( $dup_ok, 'duplicate' )[0] ?? null;
re_chk( null !== $dk && true === $dk['confirmed'] && 1.0 === $dk['confidence'] && array() === $dk['na'], 'duplicate: the same canonical in the group confirms it' );
re_chk( null !== $dk && 'fix_first' === $dk['place'] && 3 === $dk['fix_tier'], 'duplicate: a confirmed one goes to fix first, tier 3' );

$dup_redir = insightweb_rec_build( array(), array( '/r' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0 ), '/r/' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0, 'redirect_to' => '/r' ) ) );
re_chk( true === ( re_of( $dup_redir, 'duplicate' )[0]['confirmed'] ?? null ), 'duplicate: one address redirecting to another confirms it' );

$dup_diff = insightweb_rec_build( array(), array( '/d' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0, 'canonical' => '/d' ), '/d/' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0, 'canonical' => '/elsewhere' ) ) );
$dd       = re_of( $dup_diff, 'duplicate' )[0] ?? null;
re_chk( null !== $dd && 'investigate' === $dd['place'] && null === $dd['fix_tier'], 'duplicate: addresses that declare different canonicals are investigate (possible duplicates)' );

$cr = insightweb_rec_build( array(), array(), array( 'crawler_access' => array(
	array( 'target' => '/', 'crawler' => 'GPTBot', 'impr' => null, 'status' => 503, 'challenge' => false ),
	array( 'target' => '/x/', 'crawler' => 'GPTBot', 'impr' => 40, 'status' => 403, 'challenge' => false ),
	array( 'target' => '/x/', 'crawler' => 'ClaudeBot', 'impr' => 40, 'status' => null, 'challenge' => true ),
	array( 'target' => '/y/', 'crawler' => 'Googlebot', 'impr' => 40, 'status' => 200, 'challenge' => false ),
	array( 'target' => '/z/', 'crawler' => 'Googlebot', 'impr' => 40, 'status' => null, 'challenge' => false ),
) ) );
$crw = re_of( $cr, 'crawler-access' );
re_chk( 3 === count( $crw ), 'crawler: one item per crawler and page; a 200 answer and a not-answered page are not flagged' );
re_chk( 'site' === ( $crw[ array_search( '/', array_column( $crw, 'target' ), true ) ]['scope'] ?? null ) || 'site' === ( $crw[0]['scope'] ?? null ), 'crawler: the home page failing is site-wide' );
re_chk( count( array_unique( array_column( $crw, 'id' ) ) ) === 3, 'crawler: two crawlers on one page get two ids' );

/* ---------- 4. Places, order and stability ---------- */
$order_in = array(
	'not_indexed'     => array( array( 'target' => '/x', 'impr' => 10, 'reason' => 'Server error (5xx)' ), array( 'target' => '/y', 'impr' => 500, 'reason' => 'Not found (404)' ), array( 'target' => '/z', 'impr' => null, 'reason' => 'Soft 404' ) ), // errors: one tier-1 item each (B3 groups the rest)
	'clarity_flags'   => array( array( 'target' => '/c', 'impr' => 900, 'days_flagged' => 5 ) ),
	'pagespeed_flags' => array( array( 'target' => '/p', 'impr' => 10, 'mobile_score' => 40 ) ),
);
$ord = insightweb_rec_build( array(), array( '/d' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0 ), '/d/' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0 ) ), array_merge( $order_in, array( 'limit' => 99 ) ) );
$types = array_column( $ord, 'type' );
re_chk( array( 'not-indexed', 'not-indexed', 'not-indexed', 'pagespeed-flag', 'clarity-flag', 'duplicate' ) === $types, 'fix first: not indexed first (by impressions, unknown last), then page quality by severity, then duplicates' );
$titles = array_column( re_of( $ord, 'not-indexed' ), 'target' );
re_chk( array( '/y', '/x', '/z' ) === $titles, 'fix first: not-indexed items by 28-day impressions, unknown last' );
re_chk( 'high' === $ord[3]['severity'] && 'medium' === $ord[4]['severity'], 'fix first: PageSpeed under 50 (high) before a Clarity flag, even with fewer impressions' );
re_chk( 'fix_first' === $ord[0]['place'] && null === $ord[0]['impact'] && null === $ord[0]['priority'], 'fix first items have no impact and no priority' );

$dup_mix = insightweb_rec_build( array(), array(
	'/k'      => array( 'clicks' => 1, 'impr' => 150, 'pos' => 20.0, 'canonical' => '/k' ),
	'/k/'     => array( 'clicks' => 1, 'impr' => 150, 'pos' => 20.0, 'canonical' => '/k' ),
	'/m'      => array( 'clicks' => 1, 'impr' => 90, 'pos' => 20.0 ),
	'/m/'     => array( 'clicks' => 1, 'impr' => 90, 'pos' => 20.0 ),
	'/m/index.html' => array( 'clicks' => 1, 'impr' => 90, 'pos' => 20.0 ),
), array( 'limit' => 99 ) );
$dm = re_of( $dup_mix, 'duplicate' );
re_chk( 2 === count( $dm ) && true === $dm[0]['confirmed'] && false === $dm[1]['confirmed'] && 3 === $dm[1]['group_size'], 'duplicates: confirmed groups first, then unconfirmed; group size counted' );

$rank_in = array(
	array( 'label' => 'alpha term', 'impr' => 900, 'clicks' => 9, 'pos' => 11.2 ),
	array( 'label' => 'beta term', 'impr' => 120, 'clicks' => 1, 'pos' => 15.0 ),
	array( 'label' => 'gamma term', 'impr' => 4000, 'clicks' => 40, 'pos' => 18.0 ),
	array( 'label' => 'delta term', 'impr' => 300, 'clicks' => 0, 'pos' => 9.0 ),
);
$rk = insightweb_rec_build( $rank_in, array(), array( 'limit' => 99 ) );
$pr = array_column( $rk, 'priority' );
$sorted = true;
for ( $i = 1; $i < count( $pr ); $i++ ) {
	$sorted = $sorted && $pr[ $i - 1 ] >= $pr[ $i ];
}
re_chk( $sorted && count( $pr ) === 4, 'ranked: sorted by priority, highest first' );

$rev = insightweb_rec_build( array_reverse( $rank_in ), array_reverse( array( '/q' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0 ), '/r' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0 ) ), true ), array( 'limit' => 99 ) );
$fwd = insightweb_rec_build( $rank_in, array( '/q' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0 ), '/r' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0 ) ), array( 'limit' => 99 ) );
re_chk( array_column( $fwd, 'id' ) === array_column( $rev, 'id' ) && array_column( $fwd, 'id' ) === array_column( insightweb_rec_build( $rank_in, array( '/q' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0 ), '/r' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0 ) ), array( 'limit' => 99 ) ), 'id' ), 'stable order: the same data gives the same order, whatever the input order' );

$lim = insightweb_rec_build( $rank_in, array(), array( 'limit' => 2 ) );
re_chk( 2 === count( $lim ) && $lim[0]['id'] === $rk[0]['id'] && $lim[1]['id'] === $rk[1]['id'], 'limit: cuts from the end of the list' );

$tops = insightweb_rec_build( $rank_in, array(), array( 'term_curve' => array( 5 => 0.06 ) ) );
re_chk( ! empty( array_filter( $tops, fn( $it ) => 'ranked' === $it['place'] ) ), 'ranked list: at least one ranked item' );

/* ---------- 5. One page, one place ---------- */
$one = insightweb_rec_build( array(), array( '/guide/' => array( 'clicks' => 3, 'impr' => 1000, 'pos' => 3.0 ) ), array( 'clarity_flags' => array( array( 'target' => '/guide/', 'impr' => 1000, 'days_flagged' => 4 ) ), 'limit' => 99 ) );
$groups = insightweb_rec_one_page( $one );
re_chk( 1 === count( $groups ) && 'low-ctr' === $groups[0]['primary']['type'] && 'clarity-flag' === $groups[0]['linked'][0]['type'], 'one page one place: the page appears once, under its largest-impact item, with the other item linked' );
re_chk( 2 === count( $one ) && 'low-ctr' === $one[0]['type'] || 'clarity-flag' === $one[0]['type'], 'one page one place: records are not merged (both kept)' );

$one_dup = insightweb_rec_build( array(), array(
	'/two'  => array( 'clicks' => 1, 'impr' => 200, 'pos' => 3.0, 'canonical' => '/two' ), // a confirmed duplicate (same canonical): fix first
	'/two/' => array( 'clicks' => 1, 'impr' => 200, 'pos' => 3.0, 'canonical' => '/two' ),
), array( 'limit' => 99 ) );
$gd = insightweb_rec_one_page( $one_dup );
re_chk( 1 === count( $gd ) && 'duplicate' === $gd[0]['primary']['type'] && 'fix_first' === $gd[0]['place'] && 'low-ctr' === $gd[0]['linked'][0]['type'], 'one page one place: a page in a duplicate group stays once in fix first, the duplicate is primary' );
re_chk( array() === insightweb_rec_one_page( array() ), 'one page one place: no items, no groups' );

/* ---------- 6. Gaps from rising, and evidence ---------- */
$ev = insightweb_rec_build( $kw, $pg, array( 'term_curve' => array( 5 => 0.06 ), 'gaps' => array( array( 'target' => 'new idea', 'impr' => 10, 'volume28' => 400, 'pos' => null, 'has_page' => false ) ), 'rising' => array( array( 'target' => 'term twelve', 'impr' => 2000, 'growth' => 1.5, 'page' => '/term-page', 'volume28' => null ), array( 'target' => 'new idea', 'impr' => 10, 'growth' => null, 'page' => null, 'volume28' => 400 ) ) ) );
$st2 = $ev[ re_at( $ev, 'striking', 'term twelve' ) ] ?? null;
re_chk( null !== $st2 && in_array( 'rising', $st2['sources'], true ), 'rising with a matching page is evidence on the striking item' );
$ni = re_of( $ev, 'gap' );
re_chk( 1 === count( $ni ) && abs( $ni[0]['impact'] - 24.0 ) < 0.01 && in_array( 'rising', $ni[0]['sources'], true ), 'rising without a page is a gap item: 400 x 0.06 = 24, and one record per term' );

/* ---------- 7. Shape contract ---------- */
$mixed = insightweb_rec_build( $rank_in, array( '/two' => array( 'clicks' => 1, 'impr' => 200, 'pos' => 3.0 ), '/two/' => array( 'clicks' => 1, 'impr' => 200, 'pos' => 3.0 ) ), array(
	'gaps' => array( array( 'target' => 'g', 'impr' => 5, 'volume28' => null, 'pos' => null, 'has_page' => false ) ),
	'not_indexed' => array( array( 'target' => '/n', 'impr' => 1, 'reason' => 'r' ) ),
	'clarity_flags' => array( array( 'target' => '/two', 'impr' => 400, 'days_flagged' => 3 ) ),
	'limit' => 99,
) );
$keys = array( 'id', 'type', 'cohort', 'target', 'title', 'detail', 'facts', 'score', 'rule_id', 'rule_version', 'place', 'impact', 'impact_kind', 'confidence', 'ease', 'm_c', 'priority', 'baseline', 'na', 'sources', 'fix_tier', 'severity' );
$shape_ok = true;
foreach ( $mixed as $it ) {
	foreach ( $keys as $k ) {
		$shape_ok = $shape_ok && array_key_exists( $k, $it );
	}
	$shape_ok = $shape_ok && in_array( $it['place'], array( 'ranked', 'fix_first', 'investigate' ), true );
	$shape_ok = $shape_ok && ( null === $it['impact'] || is_float( $it['impact'] ) );
	$shape_ok = $shape_ok && in_array( $it['confidence'], array( 1.0, 0.7, 0.4 ), true );
	$shape_ok = $shape_ok && 1 === $it['ease'] && 1 === $it['m_c'];
	$shape_ok = $shape_ok && ( 'ranked' === $it['place'] ? null !== $it['impact'] && null !== $it['priority'] : null === $it['priority'] );
	$shape_ok = $shape_ok && ( 'fix_first' === $it['place'] ? null === $it['impact'] && null !== $it['fix_tier'] : true );
	$shape_ok = $shape_ok && 'investigate' === $it['place'] ? null === $it['impact'] : true;
	$shape_ok = $shape_ok && 1 === preg_match( '/^[a-f0-9]{12}$/', (string) $it['id'] );
}
re_chk( $shape_ok && count( $mixed ) >= 6, 'shape: every item has every contract key, with values the contract allows' );
re_chk( in_array( 'ranked', array_column( $mixed, 'place' ), true ) && in_array( 'fix_first', array_column( $mixed, 'place' ), true ) && in_array( 'investigate', array_column( $mixed, 'place' ), true ), 'shape: all three places appear in one mixed build' );

/* ---------- 8. Regression: the three existing rules fire on the same inputs as before ---------- */
$rkw = array(
	array( 'label' => 'alpha term', 'impr' => 900, 'clicks' => 9, 'pos' => 11.2 ),
	array( 'label' => 'beta term', 'impr' => 120, 'clicks' => 1, 'pos' => 15.0 ),
	array( 'label' => 'top term', 'impr' => 5000, 'clicks' => 900, 'pos' => 2.0 ),
	array( 'label' => 'tiny term', 'impr' => 10, 'clicks' => 0, 'pos' => 12.0 ),
	array( 'label' => 'dismissed term', 'impr' => 800, 'clicks' => 1, 'pos' => 12.0, 'dismissed' => 1 ),
	array( 'label' => 'excluded term', 'impr' => 800, 'clicks' => 1, 'pos' => 12.0, 'roles' => 128 ),
);
$rpg = array(
	'/guide/'      => array( 'clicks' => 3, 'impr' => 1000, 'pos' => 3.0 ),
	'/fine/'       => array( 'clicks' => 120, 'impr' => 1000, 'pos' => 3.0 ),
	'/two'         => array( 'clicks' => 5, 'impr' => 150, 'pos' => 20.0 ),
	'/two/'        => array( 'clicks' => 7, 'impr' => 200, 'pos' => 20.0 ),
	'/Mixed/Case/' => array( 'clicks' => 1, 'impr' => 120, 'pos' => 30.0 ),
	'/mixed/case'  => array( 'clicks' => 1, 'impr' => 90, 'pos' => 30.0 ),
);
$reg = insightweb_rec_build( $rkw, $rpg, array( 'limit' => 99 ) );
$targets = function ( string $t ) use ( $reg ) {
	$o = array();
	foreach ( $reg as $it ) {
		if ( $it['type'] === $t ) {
			$o[] = $it['target'];
		}
	}
	sort( $o );
	return $o;
};
re_chk( array( 'alpha term', 'beta term' ) === $targets( 'striking' ), 'regression: striking fires on the same two terms' );
re_chk( array( '/guide/' ) === $targets( 'low-ctr' ), 'regression: low-ctr fires on the same page only' );
re_chk( array( '/mixed/case', '/two' ) === $targets( 'duplicate' ), 'regression: duplicate fires on the same two groups' );

$alpha = $reg[ re_at( $reg, 'striking', 'alpha term' ) ];
$guide = $reg[ re_at( $reg, 'low-ctr', '/guide/' ) ];
$two   = $reg[ re_at( $reg, 'duplicate', '/two' ) ];
re_chk( substr( md5( 'striking|alpha term' ), 0, 12 ) === $alpha['id'] && substr( md5( 'ctr|/guide/' ), 0, 12 ) === $guide['id'] && substr( md5( 'dup|/two' ), 0, 12 ) === $two['id'], 'regression: the ids are the same as before (striking, ctr and dup prefixes)' );
$legacy_ctr_score = (int) min( 100, round( ( 0.10 - 3 / 1000 ) / 0.10 * 60 + min( 40, 1000 / 50 ) ) );
re_chk( $legacy_ctr_score === $guide['score'], 'regression: the low-ctr display score is the old formula (' . $legacy_ctr_score . ')' );
re_chk( (int) min( 100, 40 + 350 / 50 ) === $two['score'], 'regression: the duplicate display score is the old formula (40 + impressions / 50)' );
re_chk( insightweb_si_score( array( 'impr' => 900, 'clicks' => 9, 'pos' => 11.2, 'growth' => null, 'trends' => null ) )['score'] === $alpha['score'], 'regression: the striking display score is the old keyword score' );

$exp_ok = array(
	array( 1.5, 0.28 ), array( 1.6, 0.15 ), array( 2.5, 0.15 ), array( 2.6, 0.10 ), array( 3.5, 0.10 ), array( 3.6, 0.06 ), array( 5.5, 0.06 ), array( 5.6, 0.03 ),
);
$exp_pass = true;
foreach ( $exp_ok as $pair ) {
	$exp_pass = $exp_pass && abs( insightweb_rec_expected_ctr( $pair[0] ) - $pair[1] ) < 1e-9;
}
re_chk( $exp_pass, 'regression: the fixed click-rate table is unchanged (boundaries)' );
re_chk( insightweb_rec_path_key( '/index.html' ) === '/' && insightweb_rec_path_key( '/A/b/index.php?x=1' ) === '/a/b', 'regression: the path key is unchanged' );

/* ---------- 9. Registry and rule set version ---------- */
$registry = insightweb_rec_registry();
$reg_ok   = 12 === count( $registry ); // twelve rules: real-conflict added in rule set 2 (B8), decay in B9
foreach ( $registry as $id => $r ) {
	foreach ( array( 'cohort', 'purpose', 'inputs', 'thresholds', 'sources', 'status', 'version' ) as $k ) {
		$reg_ok = $reg_ok && array_key_exists( $k, $r );
	}
	$reg_ok = $reg_ok && in_array( $r['status'], array( 'live', 'ready' ), true ) && $r['version'] >= 1;
}
re_chk( $reg_ok, 'registry: eleven rules, each with cohort, purpose, inputs, thresholds, sources, status and version' );
re_chk( is_int( INSIGHTWEB_REC_RULE_SET_VERSION ) && INSIGHTWEB_REC_RULE_SET_VERSION >= 1, 'rule set version: one whole number' );
$v7 = insightweb_rec_build( $kw, array(), array( 'rule_set_version' => 7 ) );
re_chk( 7 === ( $v7[0]['rule_set'] ?? null ), 'rule set version: the version passed in is on every item' );

/* ---------- 10. Builder purity ---------- */
$src = file_get_contents( __DIR__ . '/../includes/functions/recommendations.php' );
$from = strpos( $src, 'function insightweb_rec_build(' );
$to   = strpos( $src, 'function insightweb_recommendations(' );
$body = substr( $src, $from, $to - $from );
re_chk( false !== $from && false !== $to && 0 === preg_match( '/apply_filters\(|get_option\(|wpdb|get_transient\(|set_transient\(|insightweb_si_(ready|page_metrics|ctr_curve|page_ctr_curve)\(|wp_remote|add_action\(/', $body ), 'purity: the builder calls no site data, option, database, transient, network or hook' );

/* ---------- 11. The sources feed as it ships (rec-sources.php shapes) ---------- */
$bing = insightweb_rec_build( array(), array(), array( 'bing_crawl' => array( array( 'target' => null, 'site_wide' => true, 'finding' => 'code-4xx', 'days_with' => 3, 'latest_day' => '2026-12-05', 'latest' => 'x', 'impr' => null ) ) ) );
$bi   = re_of( $bing, 'bing-crawl' )[0] ?? null;
re_chk( null !== $bi && 'site' === $bi['target'] && 'fix_first' === $bi['place'] && 1 === $bi['fix_tier'] && 'site' === $bi['scope'] && $bi['id'] === substr( md5( 'bing-crawl|site|4xx' ), 0, 12 ), 'bing crawl with no target: a site-wide fix-first item, id from the type and the finding' );

$cs = insightweb_rec_build( array(), array(), array( 'crawler_access' => array(
	array( 'target' => '/', 'crawler' => 'GPTBot', 'kind' => 'ai', 'problem' => 'http', 'code' => 503, 'runner' => 'r', 'site_wide' => true, 'impr' => null ),
	array( 'target' => '/x/', 'crawler' => 'GPTBot', 'kind' => 'ai', 'problem' => 'no_answer', 'code' => null, 'runner' => 'r', 'site_wide' => false, 'impr' => 10 ),
) ) );
$csi = re_of( $cs, 'crawler-access' );
re_chk( 2 === count( $csi ) && 'site' === $csi[ array_search( '/', array_column( $csi, 'target' ), true ) ]['scope'] && false !== strpos( $csi[ array_search( '/x/', array_column( $csi, 'target' ), true ) ]['detail'], 'no answer' ), 'crawler feed rows: problem and code decide the flag; no answer is flagged; the home page is site-wide' );

// Bug 26: crawler access takes the inside check and the outside check together; a never-run outside counts as absent.
$ok_f = array( 'state' => 'ok', 'fresh' => true );
$ok_l = array( 'state' => 'ok', 'fresh' => false );
$nd   = array( 'state' => 'no_data', 'fresh' => true );
$cr   = array(
	'A inside fresh, outside never run'      => array( array( 'crawl_inside' => $ok_f, 'crawl_outside' => $nd ), 'ok', true, true ),
	'B inside fresh, outside late'           => array( array( 'crawl_inside' => $ok_f, 'crawl_outside' => $ok_l ), 'ok', false, false ),
	'C inside never run, outside fresh'      => array( array( 'crawl_inside' => $nd, 'crawl_outside' => $ok_f ), 'ok', true, true ),
	'D inside late, outside fresh'           => array( array( 'crawl_inside' => $ok_l, 'crawl_outside' => $ok_f ), 'ok', false, false ),
	'E both fresh'                           => array( array( 'crawl_inside' => $ok_f, 'crawl_outside' => $ok_f ), 'ok', true, true ),
	'F neither ever ran'                     => array( array( 'crawl_inside' => $nd, 'crawl_outside' => $nd ), 'not_yet', true, true ),
	'G inside ok, outside failed'            => array( array( 'crawl_inside' => $ok_f, 'crawl_outside' => array( 'state' => 'failed', 'fresh' => false ) ), 'ok', false, false ),
	'H only inside given'                    => array( array( 'crawl_inside' => $ok_f ), 'ok', true, true ),
	'I only outside given'                   => array( array( 'crawl_outside' => $ok_l ), 'ok', false, false ),
);
foreach ( $cr as $name => $c ) {
	$ns = insightweb_rec_norm_states( $c[0] );
	$fm = insightweb_rec_fresh_map( $c[0] );
	$dm = insightweb_rec_daily_fresh_map( $c[0] );
	re_chk( ( $ns['crawler_access'] ?? '' ) === $c[1], 'crawler access ' . $name . ': engine state ' . $c[1] );
	re_chk( ( $fm['crawler_access'] ?? null ) === $c[2], 'crawler access ' . $name . ': live freshness ' . var_export( $c[2], true ) );
	re_chk( ( $dm['crawler_access'] ?? null ) === $c[3], 'crawler access ' . $name . ': daily freshness ' . var_export( $c[3], true ) );
	re_chk( ( $fm['crawler_access'] ?? null ) === ( $dm['crawler_access'] ?? null ), 'crawler access ' . $name . ': live and daily freshness agree' );
}

$cl = insightweb_rec_build( array(), array(), array( 'clarity_flags' => array( array( 'target' => '/c/', 'flagged_days' => 4, 'impr' => 30 ) ) ) );
re_chk( 1 === count( re_of( $cl, 'clarity-flag' ) ), 'clarity feed rows: flagged_days (3 or more) makes the item' );

$rs = insightweb_rec_build( array(), array(), array( 'gaps' => array( array( 'target' => 'rising gap', 'impr' => null, 'volume_28d' => null, 'position' => null, 'status' => 'gap' ) ), 'rising' => array(
	array( 'target' => 'rising gap', 'impr' => null, 'growth' => 2.0, 'state' => 'new', 'matching_page' => null, 'linked_impr' => 999 ),
	array( 'target' => 'dismissed one', 'impr' => null, 'growth' => 2.0, 'state' => 'dismissed', 'matching_page' => null ),
) ) );
$rg = re_of( $rs, 'gap' );
re_chk( 1 === count( $rg ) && 'investigate' === $rg[0]['place'] && null === $rg[0]['impact'] && in_array( 'rising', $rg[0]['sources'], true ), 'rising feed: no volume means investigate; one record per term; a dismissed term is left out' );
re_chk( null === $rg[0]['impr'], 'rising feed: linked impressions are never read as the term impressions' );

$dv = insightweb_rec_build( array(), array( '/r' => array( 'clicks' => 1, 'impr' => 60, 'pos' => 20.0 ) ), array( 'duplicate_evidence' => array( 'canonical_available' => false, 'redirect_available' => true, 'rows' => array( array( 'target' => '/r/', 'redirects_to' => '/r', 'canonical' => null, 'impr' => 60 ) ) ) ) );
$dvd = re_of( $dv, 'duplicate' )[0] ?? null;
re_chk( null !== $dvd && true === $dvd['confirmed'] && 1.0 === $dvd['confirmed'] + 0.0 * 0 && 'fix_first' === $dvd['place'], 'duplicate evidence: a redirect between the addresses confirms the group' );

$raw_states = insightweb_rec_build( array(), array(), array(
	'source_states' => array( 'bing_kw' => array( 'state' => 'off', 'fresh' => true ), 'gsc' => array( 'state' => 'ok', 'fresh' => false ), 'inspect' => 'no_data' ),
	'gaps' => array( array( 'target' => 'some gap', 'impr' => 5, 'volume_28d' => 50.0, 'position' => null ) ),
) );
re_chk( array() === re_of( $raw_states, 'gap' ), 'source states as the feed gives them: bing_kw off stops the gap rule' );
$norm = insightweb_rec_norm_states( array( 'gsc' => array( 'state' => 'failed', 'fresh' => false ), 'inspect' => 'no_data', 'crawl_inside' => 'ok', 'redirects' => 'not_connected', 'mystery' => 'ok' ) );
re_chk( 'failed' === $norm['search_console'] && 'not_yet' === $norm['url_inspection'] && 'ok' === $norm['crawler_access'] && 'not_connected' === $norm['redirects'], 'state names: no_data is not yet; failed stays failed; unknown source keys are ignored' );

// F10: a source with no rows inside the run's window is no data for that run (state no_data, engine not_yet). Its rules are
// Not available exactly as for a source that never had rows. The window itself is checked in tests/rec-window-wp-test.php.
$f10_kw  = array( array( 'label' => 'f10 term', 'impr' => 900, 'clicks' => 1, 'pos' => 12.0 ) );
$f10_ok  = insightweb_rec_build( $f10_kw, array(), array( 'sources' => insightweb_rec_norm_states( array( 'gsc' => array( 'state' => 'ok', 'fresh' => true ) ) ) ) );
$f10_nd  = insightweb_rec_build( $f10_kw, array(), array( 'sources' => insightweb_rec_norm_states( array( 'gsc' => array( 'state' => 'no_data', 'fresh' => true ) ) ) ) );
$f10_nev = insightweb_rec_build( $f10_kw, array(), array( 'sources' => array( 'search_console' => 'not_yet' ) ) );
$f10_s   = re_of( $f10_ok, 'striking' )[0] ?? null;
$f10_n   = re_of( $f10_nd, 'striking' )[0] ?? null;
re_chk( null !== $f10_s && 'ranked' === $f10_s['place'] && array() === $f10_s['na'], 'F10: rows inside the window: the striking term is ranked, nothing is Not available' );
re_chk( null !== $f10_n && 'investigate' === $f10_n['place'] && in_array( 'search_console', $f10_n['na'], true ), 'F10: rows only before the window: the striking term is Not available for the run (investigate, search_console missing)' );
re_chk( $f10_nd === $f10_nev, 'F10: rows only before the window give the same items as a source that never had rows' );

// F10, second reading: a flag-only source (Clarity flag, PageSpeed flag, Bing crawl) has data for the run when its last good run is on or
// after the window's first day, even with no flag rows: nothing flagged is a measured zero. The run log keeps the last good run's time only.
$f10_win = array( 'from' => '2026-11-22', 'to' => '2026-12-19' );
$f10_st  = strtotime( '2026-11-22 00:00:00 UTC' );
re_chk( insightweb_rec_good_run_in_window( $f10_st + 3600, $f10_win ), 'F10 run: a good run on the first day of the window is inside it' );
re_chk( ! insightweb_rec_good_run_in_window( $f10_st - 1, $f10_win ), 'F10 run: a good run the second before the window is not inside it' );
re_chk( ! insightweb_rec_good_run_in_window( 0, $f10_win ), 'F10 run: a source that never had a good run is not inside any window' );
re_chk( insightweb_rec_good_run_in_window( strtotime( '2026-12-18 09:00:00 UTC' ), $f10_win ), 'F10 run: a good run after the window end (today) still shows the source is working' );

// A run's state: a good run with no flag rows is ok (nothing to report); no good run is no_data; a failed run is failed, as today.
$f10_good = array( 'problem' => '', 'dry_days' => 0, 'late' => false, 'installed' => true, 'connected' => true );
re_chk( 'ok' === insightweb_rec_source_state( $f10_good + array( 'has_rows' => true ) )['state'], 'F10 state: a good run with nothing flagged is ok' );
re_chk( 'no_data' === insightweb_rec_source_state( $f10_good + array( 'has_rows' => false ) )['state'], 'F10 state: no good run and no rows in the window is no_data' );
re_chk( 'failed' === insightweb_rec_source_state( array( 'problem' => 'The run failed.', 'dry_days' => 0, 'late' => false, 'installed' => true, 'connected' => true, 'has_rows' => true ) )['state'], 'F10 state: a failed run is failed even when the window has data' );

// The rule runs with nothing to report: Clarity ok, no flags stored, the Clarity flag rule is available and lists nothing.
re_chk( insightweb_rec_rule_runs( 'clarity-flag', array( 'clarity' => 'ok' ) ), 'F10 rule: clarity-flag runs when Clarity is ok, even with nothing flagged' );

/* ---------- 12. Freshness and ease ---------- */
$fr = insightweb_rec_build( $kw_s, array(), array( 'term_curve' => array( 5 => 0.06 ), 'source_states' => array( 'gsc' => array( 'state' => 'ok', 'fresh' => false ) ) ) );
re_chk( isset( $fr[0]['freshness']['search_console'] ) && false === $fr[0]['freshness']['search_console'], 'freshness: a late Search Console source flags every item that uses it' );
$fr_ok = insightweb_rec_build( $kw_s, array(), array( 'term_curve' => array( 5 => 0.06 ), 'source_states' => array( 'gsc' => array( 'state' => 'ok', 'fresh' => true ) ) ) );
re_chk( true === $fr_ok[0]['freshness']['search_console'], 'freshness: a fresh source is flagged fresh' );
re_chk( ! isset( $fr_ok[0]['fresh'] ), 'freshness: the map is named freshness, with no old fresh key' );
$eo = insightweb_rec_build( $kw_s, array(), array( 'term_curve' => array( 5 => 0.06 ), 'ease' => array( 'striking' => 2.0 ) ) );
re_chk( 2.0 === $eo[0]['ease'] && abs( $eo[0]['priority'] - 220.0 ) < 0.01, 'ease: a per-rule ease from the hook multiplies the priority (default stays 1)' );

/* ---------- 13. Late sources, freshness map, ease before the sort, Opportunity Intelligence attach ---------- */
// Late is not NA: the same data with gsc late gives the same order, the same priorities and the same na.
$late_in  = array( 'term_curve' => array( 5 => 0.06 ), 'gaps' => array( array( 'target' => 'late gap', 'impr' => 5, 'volume28' => 2000, 'pos' => null, 'has_page' => false ) ) );
$on_time  = insightweb_rec_build( $kw_s, array(), $late_in + array( 'source_states' => array( 'gsc' => array( 'state' => 'ok', 'fresh' => true ) ) ) );
$is_late  = insightweb_rec_build( $kw_s, array(), $late_in + array( 'source_states' => array( 'gsc' => array( 'state' => 'ok', 'fresh' => false ) ) ) );
re_chk( array_column( $on_time, 'id' ) === array_column( $is_late, 'id' ) && array_column( $on_time, 'priority' ) === array_column( $is_late, 'priority' ), 'late source: same order and same priorities as on time' );
re_chk( array() === $is_late[0]['na'] && false === $is_late[0]['freshness']['search_console'], 'late source: no na added for lateness; the freshness map says not fresh' );
re_chk( ! in_array( 'search_console', $is_late[0]['na'], true ), 'late source: a late ok source is never in na' );
$no_flag = insightweb_rec_build( $kw_s, array(), $late_in );
re_chk( true === $no_flag[0]['freshness']['search_console'], 'freshness: a source with no flag counts as fresh' );

// Ease applies before the sort: a gap (120) ranks above the striking term (110); with the gap's ease at 0.5 it falls to 60.
$ease_base = insightweb_rec_build( $kw_s, array(), $late_in );
re_chk( 'gap' === $ease_base[0]['type'] && 'striking' === $ease_base[1]['type'], 'ease: without a filter the gap (120) ranks above the striking term (110)' );
$ease_hi = insightweb_rec_build( $kw_s, array(), $late_in + array( 'ease' => array( 'gap' => 0.5 ) ) );
re_chk( 'striking' === $ease_hi[0]['type'] && 'gap' === $ease_hi[1]['type'], 'ease: the filter changes the order, so it is applied before the sort' );
re_chk( abs( $ease_hi[1]['priority'] - 60.0 ) < 0.01 && 0.5 === $ease_hi[1]['ease'], 'ease: priority = impact x confidence x ease x m_c (120 x 1 x 0.5 x 1 = 60)' );
foreach ( array( 0, -2, 'x', null ) as $bad ) {
	$bad_ease = insightweb_rec_build( $kw_s, array(), $late_in + array( 'ease' => array( 'gap' => $bad ) ) );
	re_chk( 1.0 === (float) $bad_ease[0]['ease'] && 'gap' === $bad_ease[0]['type'], 'ease: a value that is not a positive number is ignored (' . var_export( $bad, true ) . ')' );
}

// Attach: keys only. With no provider the list is unchanged; with a provider the order, the existing keys and the count stay.
$oi_ctx = array( 'current' => array(), 'previous' => array(), 'days' => array(), 'status' => array(), 'events' => null, 'seasonal' => null );
$oi_list = insightweb_rec_build( $rank_in, array( '/q' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0 ) ), array( 'limit' => 99 ) );
re_chk( insightweb_rec_attach_oi( $oi_list, null ) === $oi_list, 'attach: no provider, the list is returned unchanged' );
$calls    = 0;
$with_oi  = insightweb_rec_attach_oi( $oi_list, function () use ( &$calls, $oi_ctx ) {
	++$calls;
	return $oi_ctx;
} );
re_chk( array_column( $oi_list, 'id' ) === array_column( $with_oi, 'id' ), 'attach: the list order is identical with and without the attach' );
re_chk( array_column( $oi_list, 'place' ) === array_column( $with_oi, 'place' ) && array_column( $oi_list, 'priority' ) === array_column( $with_oi, 'priority' ), 'attach: places and priorities unchanged' );
$keep_ok = true;
foreach ( $oi_list as $i => $it ) {
	foreach ( $it as $k => $v ) {
		$keep_ok = $keep_ok && array_key_exists( $k, $with_oi[ $i ] ) && $with_oi[ $i ][ $k ] === $v;
	}
}
re_chk( $keep_ok, 'attach: every existing key keeps its value' );
re_chk( isset( $with_oi[0]['decision'] ), 'attach: the Opportunity Intelligence decision is added' );
$scopes = array();
foreach ( $oi_list as $it ) {
	$scopes[ $it['type'] . '|' . $it['target'] ] = true;
}
re_chk( $calls === count( $scopes ), 'attach: the context is read once per scope, not once per item' );
$pre = $oi_list;
$pre[0]['pattern'] = 'kept by the item';
$pre_att = insightweb_rec_attach_oi( $pre, fn() => $oi_ctx );
re_chk( 'kept by the item' === $pre_att[0]['pattern'], 'attach: a key the item already has is not replaced' );

// Bug 22: an item whose rules' decision is investigate is placed under Investigate, not Ranked, whatever rule it came from.
$inv_list = insightweb_rec_build( $rank_in, array( '/q' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0, 'canonical' => '/q' ), '/q/' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0, 'canonical' => '/q' ) ), array( 'limit' => 99 ) );
re_chk( in_array( 'fix_first', array_column( $inv_list, 'place' ), true ), 'bug 22 setup: the list has a fix-first item (a confirmed duplicate)' );
$ranked_ids = array_column( array_filter( $inv_list, fn( $i ) => 'ranked' === $i['place'] ), 'id' );
re_chk( count( $ranked_ids ) >= 2, 'bug 22 setup: the list has at least two ranked items' );
$inv_pre = $inv_list;
foreach ( $inv_pre as $k => $it ) {
	if ( ( $ranked_ids[0] ?? '' ) === $it['id'] ) {
		$inv_pre[ $k ]['decision'] = 'investigate'; // attach keeps a key the item already has
	}
}
$inv_att = insightweb_rec_attach_oi( $inv_pre, fn() => $oi_ctx );
$by_id   = array_column( $inv_att, null, 'id' );
re_chk( 'investigate' === $by_id[ $ranked_ids[0] ]['place'] && null === $by_id[ $ranked_ids[0] ]['priority'], 'bug 22: a ranked item with decision investigate is placed under investigate and has no priority' );
re_chk( 'ranked' === $by_id[ $ranked_ids[1] ]['place'] && null !== $by_id[ $ranked_ids[1] ]['priority'], 'bug 22: a ranked item with another decision stays ranked' );
$places = array_column( $inv_att, 'place' );
$order_ok = true;
$seen_inv = false;
foreach ( $places as $pl ) {
	if ( 'investigate' === $pl ) {
		$seen_inv = true;
	} elseif ( $seen_inv ) {
		$order_ok = false;
	}
}
re_chk( $order_ok, 'bug 22: the list still reads fix first, ranked, then every investigate item' );
re_chk( count( $inv_att ) === count( $inv_list ) && array() === array_diff( array_column( $inv_list, 'id' ), array_column( $inv_att, 'id' ) ), 'bug 22: no item is lost or added' );
$fx_pre = $inv_list;
foreach ( $fx_pre as $k => $it ) {
	if ( 'fix_first' === $it['place'] ) {
		$fx_pre[ $k ]['decision'] = 'investigate';
	}
}
$fx_att = insightweb_rec_attach_oi( $fx_pre, fn() => $oi_ctx );
re_chk( array() === array_filter( $fx_att, fn( $i ) => 'investigate' === ( $i['decision'] ?? '' ) && 'investigate' !== $i['place'] ), 'bug 22: true for every place: no item with decision investigate is left in fix first or ranked' );

// Prompt: the facts first, then the Opportunity Intelligence text; an item without it gets the same prompt as before.
$plain_item = array( 'title' => 'T', 'facts' => 'F' );
$plain_prompt = insightweb_rec_prompt( $plain_item );
re_chk( false === strpos( $plain_prompt, 'Rule decision' ) && substr( $plain_prompt, -strlen( "Finding: T\nF" ) ) === "Finding: T\nF", 'prompt: an item with no Opportunity Intelligence gets the prompt as before' );
$oi_item = insightweb_rec_oi_attach( array( 'title' => 'T', 'facts' => 'F', 'type' => 'low-ctr', 'target' => '/x' ), $oi_ctx );
$oi_prompt = insightweb_rec_prompt( $oi_item );
$after_facts = strpos( $oi_prompt, "Finding: T\nF\nRule decision" );
re_chk( false !== $after_facts && substr( $oi_prompt, -strlen( insightweb_rec_oi_prompt_text( $oi_item ) ) ) === insightweb_rec_oi_prompt_text( $oi_item ), 'prompt: the Opportunity Intelligence text comes after the facts' );

// Regression: the list order is the same with and without the attach, for a mixed list.
$mix_list = insightweb_rec_build( $rank_in, array( '/q' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0, 'canonical' => '/q' ), '/q/' => array( 'clicks' => 1, 'impr' => 150, 'pos' => 3.0 ) ), array( 'limit' => 99, 'gaps' => array( array( 'target' => 'g', 'impr' => 5, 'volume28' => 900, 'pos' => null, 'has_page' => false ) ) ) );
re_chk( array_column( $mix_list, 'id' ) === array_column( insightweb_rec_attach_oi( $mix_list, fn() => $oi_ctx ), 'id' ), 'regression: the mixed list has the same order with and without the attach' );

/* ---------- Empty data ---------- */
re_chk( array() === insightweb_rec_build( array(), array() ), 'empty data: an empty list' );
re_chk( 1 === count( insightweb_rec_build( $rkw, $rpg, array( 'limit' => 1 ) ) ), 'limit: at least one item' );

/* ---------- Per-rule quota (B1) ---------- */
$q_ni = array();
for ( $i = 1; $i <= 300; $i++ ) {
	$q_ni[] = array( 'target' => '/not-indexed-' . $i . '/', 'impr' => 1000 - $i, 'reason' => 'Not found (404)' );
}
$q_kw = array();
for ( $i = 1; $i <= 50; $i++ ) {
	$q_kw[] = array( 'label' => 'striking term ' . $i, 'impr' => 900 - $i, 'clicks' => 2, 'pos' => 12.0 );
}
$q_opt  = array( 'not_indexed' => $q_ni, 'term_curve' => array( 5 => 0.06 ) );
$q_res  = insightweb_rec_build_quota( $q_kw, array(), $q_opt + array( 'per_rule' => 100 ) );
$q_list = $q_res['items'];
$q_cut  = $q_res['cut'];
$q_ids  = $q_res['cut_ids'];
re_chk( array_column( $q_list, 'id' ) === array_column( insightweb_rec_build( $q_kw, array(), $q_opt + array( 'per_rule' => 100 ) ), 'id' ), 'quota: build with a quota gives the same items as build_quota' );
re_chk( array( 'not-indexed' ) === array_keys( $q_ids ) && 200 === count( $q_ids['not-indexed'] ) && in_array( insightweb_rec_issue_id( 'not-indexed', '/not-indexed-101/' ), $q_ids['not-indexed'], true ) && ! in_array( insightweb_rec_issue_id( 'not-indexed', '/not-indexed-100/' ), $q_ids['not-indexed'], true ), 'G1: the quota names the ids it cut, per rule (101st on), not only how many' );
re_chk( 100 === count( re_of( $q_list, 'not-indexed' ) ) && 50 === count( re_of( $q_list, 'striking' ) ), 'quota: 300 not-indexed and 50 striking with 100 per rule give 100 and 50' );
re_chk( 150 === count( $q_list ), 'quota: the merged list is not cut by the limit' );
re_chk( array( 'not-indexed' => 200 ) === $q_cut, 'quota: the cut counts name not-indexed with 200 left out, and no rule that lost nothing' );
re_chk( '/not-indexed-1/' === ( re_of( $q_list, 'not-indexed' )[0]['target'] ?? '' ) && '/not-indexed-100/' === ( array_values( re_of( $q_list, 'not-indexed' ) )[99]['target'] ?? '' ), 'quota: each rule keeps its own best first, in the existing order' );
re_chk( array() === array_filter( $q_list, fn( $it ) => false !== ( $it['cut'] ?? null ) ), 'quota: every returned item carries cut = false' );
$q_plain = insightweb_rec_build( $q_kw, array(), $q_opt + array( 'limit' => 200 ) );
re_chk( 200 === count( $q_plain ) && 100 < count( re_of( $q_plain, 'not-indexed' ) ), 'quota: with no per-rule quota the list is cut by the limit as before' );
re_chk( ! function_exists( 'insightweb_rec_last_cut' ), 'G5: no cut counts kept in a static between calls' );
re_chk( array_column( $q_plain, 'id' ) === array_column( insightweb_rec_build( $q_kw, array(), $q_opt + array( 'limit' => 200, 'per_rule' => 0 ) ), 'id' ), 'quota: per rule 0 is the old behaviour' );

/* ---------- Pages not indexed, grouped by why and by section (B3) ---------- */
$ni = array();
for ( $i = 1; $i <= 40; $i++ ) {
	$ni[] = array( 'target' => '/blog/post-' . $i . '/', 'reason' => "Excluded by \u{2018}noindex\u{2019} tag", 'impr' => 0 );
}
for ( $i = 1; $i <= 21; $i++ ) {
	$ni[] = array( 'target' => '/work/case-' . $i . '/', 'reason' => "Excluded by 'noindex' tag", 'impr' => 0 );
}
for ( $i = 1; $i <= 15; $i++ ) {
	$ni[] = array( 'target' => '/news/item-' . $i . '/', 'reason' => 'URL is unknown to Google', 'impr' => 0 );
}
for ( $i = 1; $i <= 6; $i++ ) {
	$ni[] = array( 'target' => '/blog/new-' . $i . '/', 'reason' => 'URL is unknown to Google', 'impr' => 0 );
}
$ni[] = array( 'target' => '/old/', 'reason' => 'Page with redirect', 'impr' => 0 );
$ni[] = array( 'target' => '/gone/', 'reason' => 'Not found (404)', 'impr' => 12 );
$ni[] = array( 'target' => '/blog/seen/', 'reason' => "Excluded by 'noindex' tag", 'impr' => 30 );
$ni[] = array( 'target' => '/news/a/', 'reason' => "Crawled \u{2013} currently not indexed", 'impr' => 5 );
$ni[] = array( 'target' => '/news/b/', 'reason' => 'Discovered - currently not indexed', 'impr' => 7 );
$ni[] = array( 'target' => '/x/odd/', 'reason' => 'Something new from Google', 'impr' => 0 );
$ni_list = insightweb_rec_build( array(), array(), array( 'not_indexed' => $ni, 'limit' => 500 ) );
$ni_of   = array_values( array_filter( $ni_list, fn( $it ) => 'not-indexed' === $it['type'] ) );
$ni_by   = array();
foreach ( $ni_of as $it ) {
	$ni_by[ $it['target'] ] = $it;
}
$tier1 = array_values( array_filter( $ni_of, fn( $it ) => 1 === $it['fix_tier'] ) );
re_chk( 1 === count( $tier1 ) && '/gone/' === $tier1[0]['target'], 'not indexed: only the 404 page is a tier-1 item' );
re_chk( isset( $ni_by['intended:blog'], $ni_by['intended:work'], $ni_by['intended:old'] ) && 'investigate' === $ni_by['intended:blog']['place'] && 'investigate' === $ni_by['intended:work']['place'], 'not indexed: one "left out on purpose" group per section, in Investigate' );
re_chk( 41 === $ni_by['intended:blog']['group_size'] && 21 === $ni_by['intended:work']['group_size'] && in_array( '/blog/seen/', $ni_by['intended:blog']['members'], true ), 'not indexed: a group counts its pages and lists them as members' );
re_chk( 'intended:blog' === $ni_by['intended:blog']['group_key'] && 'intended' === $ni_by['intended:blog']['index_class'] && insightweb_rec_id( 'not-indexed', 'intended:blog' ) === $ni_by['intended:blog']['id'], 'not indexed: the group id comes from class and section only' );
re_chk( false !== strpos( $ni_by['intended:old']['title'], '1 page ' ) && false === strpos( $ni_by['intended:old']['title'], 'pages' ), 'not indexed: a one-page group is still a group, titled in the singular' );
re_chk( isset( $ni_by['google_choice:news'] ) && 'fix_first' === $ni_by['google_choice:news']['place'] && 2 === $ni_by['google_choice:news']['fix_tier'] && 12 === $ni_by['google_choice:news']['impr'], 'not indexed: pages Google found but left out are one tier-2 group per section, with their impressions' );
$ni_pos = array_flip( array_column( $ni_list, 'target' ) );
re_chk( isset( $ni_by['unknown:news'], $ni_by['unknown:blog'] ) && 'fix_first' === $ni_by['unknown:news']['place'] && $ni_pos['google_choice:news'] < $ni_pos['unknown:news'] && $ni_pos['unknown:news'] < $ni_pos['unknown:blog'], 'not indexed: unknown groups come after Google\'s choice, the larger section first' );
re_chk( false !== strpos( $ni_by['unknown:news']['detail'], 'sitemap' ), 'not indexed: an unknown group says to add the pages to the sitemap and link to them' );
re_chk( isset( $ni_by['/blog/seen/'] ) && 2 === $ni_by['/blog/seen/']['fix_tier'] && 'fix_first' === $ni_by['/blog/seen/']['place'], 'not indexed: a noindex page with impressions gets its own tier-2 item as well' );
re_chk( isset( $ni_by['other:x'] ) && 'investigate' === $ni_by['other:x']['place'] && false !== strpos( $ni_by['other:x']['detail'], 'Something new from Google' ), 'not indexed: a reason not listed is kept, in Investigate, and named' );
$ni_less = insightweb_rec_build( array(), array(), array( 'not_indexed' => array_slice( $ni, 1 ), 'limit' => 500 ) );
$ni_less = array_values( array_filter( $ni_less, fn( $it ) => 'intended:blog' === $it['target'] ) );
re_chk( isset( $ni_less[0] ) && $ni_less[0]['id'] === $ni_by['intended:blog']['id'] && 40 === $ni_less[0]['group_size'], 'not indexed: the group keeps its id when a page leaves' );

// B3 review (iw-research): a group keeps at most 50 sample members, its true count and a hash; change detection uses count and hash.
$big = array();
for ( $i = 1; $i <= 5000; $i++ ) {
	$big[] = array( 'target' => '/unknown/p-' . $i . '/', 'reason' => 'URL is unknown to Google', 'impr' => 0 );
}
$big_list = insightweb_rec_build( array(), array(), array( 'not_indexed' => $big, 'limit' => 20000 ) );
$big_item = null;
foreach ( $big_list as $it ) {
	if ( 'not-indexed' === $it['type'] && 'unknown:unknown' === $it['target'] ) {
		$big_item = $it;
	}
}
re_chk( null !== $big_item && count( (array) ( $big_item['members'] ?? array() ) ) <= 50, 'B3 review: a group of 5,000 pages keeps at most 50 sample members' );
re_chk( null !== $big_item && 5000 === (int) ( $big_item['member_count'] ?? 0 ) && 5000 === (int) $big_item['group_size'], 'B3 review: the group reports the true count of 5,000' );
re_chk( null !== $big_item && 32 === strlen( (string) ( $big_item['members_hash'] ?? '' ) ), 'B3 review: the group carries a hash of its full member list' );
$full = array();
for ( $i = 1; $i <= 5000; $i++ ) {
	$full[] = '/unknown/p-' . $i . '/';
}
$moved           = $full;
$moved[0]        = '/unknown/moved/';
$meta_full       = insightweb_rec_member_meta( array( 'members' => $full ) );
$meta_moved      = insightweb_rec_member_meta( array( 'members' => $moved ) );
re_chk( null === insightweb_rec_membership_change( $meta_full, $meta_full ), 'B3 review: an unchanged group writes no membership line' );
re_chk( array( 'from' => 5000, 'to' => 5000 ) === insightweb_rec_membership_change( $meta_full, $meta_moved ), 'B3 review: one page moved in a group of 5,000 gives one change, not the whole list' );
$sorted_full = $full;
sort( $sorted_full );
re_chk( null !== $big_item && $big_item['members_hash'] === insightweb_rec_member_meta( array( 'members' => $sorted_full ) )['hash'], 'B3 review: a legacy row (full list, no hash) gets the same hash, so no spurious change' );
// Canonicals: only "Alternate page with proper canonical" is intended; Google choosing another canonical is a problem.
re_chk( 'other' === insightweb_rec_index_class( 'Duplicate, Google chose different canonical than user' ), 'B3 review: "Google chose a different canonical" is a problem (other), not intended' );
re_chk( 'intended' === insightweb_rec_index_class( 'Alternate page with proper canonical tag' ), 'B3 review: "Alternate page with proper canonical tag" stays intended' );
// Impressions: a group says how many of its pages have a known figure.
$part = insightweb_rec_build( array(), array(), array( 'not_indexed' => array(
	array( 'target' => '/q/a/', 'reason' => 'Crawled - currently not indexed', 'impr' => 10 ),
	array( 'target' => '/q/b/', 'reason' => 'Crawled - currently not indexed', 'impr' => null ),
), 'limit' => 500 ) );
$part_g = null;
foreach ( $part as $it ) {
	if ( 'not-indexed' === $it['type'] && 'google_choice:q' === $it['target'] ) {
		$part_g = $it;
	}
}
re_chk( null !== $part_g && false !== strpos( (string) $part_g['facts'], 'a figure for 1 of 2 pages' ), 'B3 review: impressions for a group say how many pages they are known for (1 of 2)' );

/* ---------- 10. Real conflicts (B8, rule set 2) through the builder ---------- */
$qp_daily = array(
	'2026-12-01' => array( '/a/' => 10, '/b/' => 5 ),
	'2026-12-02' => array( '/a/' => 3, '/b/' => 12 ),
	'2026-12-03' => array( '/a/' => 8, '/b/' => 7 ),
	'2026-12-04' => array( '/a/' => 2, '/b/' => 9 ),
);
$qp_feed = array(
	array(
		'query'  => 'running shoes',
		'pages'  => array( '/a/' => 40, '/b/' => 30 ),
		'daily'  => $qp_daily,
		'titles' => array( '/a/' => 'Best Running Shoes', '/b/' => 'Running Shoes Guide' ),
	),
);
$gsc_ok   = array( 'gsc' => array( 'state' => 'ok', 'fresh' => false ) );
$with     = insightweb_rec_build( array(), array(), array( 'query_pages' => $qp_feed, 'source_states' => $gsc_ok ) );
$rc       = array_values( array_filter( $with, fn( $it ) => 'real-conflict' === ( $it['type'] ?? '' ) ) );
re_chk( 1 === count( $rc ), 'real conflicts: a split query gives one real-conflict item' );
re_chk( ! empty( $rc ) && 'ranked' === $rc[0]['place'] && 30.0 === (float) $rc[0]['impact'] && 'REC-C3' === $rc[0]['cohort'], 'real conflicts: ranked, impact is the clicks outside the leader (30), cohort REC-C3' );
re_chk( ! empty( $rc ) && 4 === (int) $rc[0]['rule_set'] && 'real-conflict' === $rc[0]['rule_id'], 'real conflicts: the item carries rule set 4 (G7 raised it) and its rule id' );
$without  = insightweb_rec_build( array(), array(), array( 'source_states' => $gsc_ok ) );
re_chk( 0 === count( array_filter( $without, fn( $it ) => 'real-conflict' === ( $it['type'] ?? '' ) ) ), 'real conflicts: no query rows, no item' );
$no_gsc   = insightweb_rec_build( array(), array(), array( 'query_pages' => $qp_feed, 'source_states' => array( 'gsc' => 'switched_off' ) ) );
re_chk( 0 === count( array_filter( $no_gsc, fn( $it ) => 'real-conflict' === ( $it['type'] ?? '' ) ) ), 'real conflicts: Search Console switched off, the rule does not run' );

// Run directly: print the summary and exit. Required from tests/run.php: add the failures to its count.
echo $GLOBALS['re_fail'] ? $GLOBALS['re_fail'] . " failed\n" : "all ok\n";
if ( basename( __FILE__ ) === basename( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) ) {
	exit( $GLOBALS['re_fail'] ? 1 : 0 );
}
$GLOBALS['iw_fail'] = (int) ( $GLOBALS['iw_fail'] ?? 0 ) + (int) $GLOBALS['re_fail'];
