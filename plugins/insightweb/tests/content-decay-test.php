<?php
/**
 * Content decay (B9; Plan B9 on the InsightWeb page, section 16), no WordPress needed:
 *
 * 1. The months: a 'Y-m' string and its index, both ways; a bad string is -1.
 * 2. The gates, each on both sides of its edge: recent at most 0.8 of earlier; earlier at least 30 a month (90 in
 *    three months); the page fell more than the site by 0.10 (at the edge it fires); at least six stored months; a
 *    page at least six months old (a post date overrides the first stored month).
 * 3. Exclusions: a blocked address (not-indexed, crawler-access, duplicate or redirect) does not fire.
 * 4. Baselines: a year earlier when the site has 15 months (confidence 0.7, the season ruled out); else the best
 *    earlier three-month run (confidence 0.4, the season not ruled out, and the detail says so). Three months of
 *    history never fire. A tie for the best run takes the later one.
 * 5. The whole site fell: a page that fell with it does not fire; a page that fell 10 points more does.
 * 6. Impact: (earlier minus recent) a month times 28/30, never above the earlier level; the losing terms, top five.
 * 7. The check after "done": helped when the page's clicks, scaled by the site, rise by 10% or more; the edge at 10%.
 * 8. The item: rule decay, cohort REC-C9, title in the plan's wording, the action list in order, redirects and Search
 *    Console switched off stop the rule, and the label and the screen are wired.
 *
 * Usage: php plugins/insightweb/tests/content-decay-test.php (also run by the plain CI suite).
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! function_exists( '__' ) ) {
	function __( $s, $d = '' ) {
		unset( $d );
		return $s;
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $one, $many, $n, $d = '' ) {
		unset( $d );
		return 1 === (int) $n ? $one : $many;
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
		unset( $hook );
		return $value;
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $k ) {
		unset( $k );
		return false;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $k, $v, $t = 0 ) {
		unset( $k, $v, $t );
		return true;
	}
}
if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() {
		return new DateTimeZone( 'UTC' );
	}
}

require_once __DIR__ . '/../includes/functions/score.php';
require_once __DIR__ . '/../includes/functions/compute.php';
require_once __DIR__ . '/../includes/functions/rec-sources.php';
require_once __DIR__ . '/../includes/functions/rec-conflicts.php';
require_once __DIR__ . '/../includes/functions/recommendations.php';
require_once __DIR__ . '/../includes/functions/rec-labels.php';
require_once __DIR__ . '/../includes/functions/rec-check.php';
require_once __DIR__ . '/../includes/functions/recommendation-log.php';

$GLOBALS['iw_fail'] = $GLOBALS['iw_fail'] ?? 0;
$cd_n               = 0;

/** One check: prints ok or FAIL, counts failures. */
function cd_check( bool $ok, string $what ): void {
	global $cd_n;
	++$cd_n;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$GLOBALS['iw_fail'];
	}
}

/** Monthly series of $n months from $start ('Y-m'), each at $v. */
function cd_series( string $start, int $n, int $v ): array {
	$out = array();
	$i   = insightweb_rec_month_index( $start );
	for ( $k = 0; $k < $n; $k++ ) {
		$out[ insightweb_rec_month_of( $i + $k ) ] = $v;
	}
	return $out;
}

/** Monthly series from a list of values, starting at $start. */
function cd_values( string $start, array $vals ): array {
	$out = array();
	$i   = insightweb_rec_month_index( $start );
	foreach ( $vals as $k => $v ) {
		$out[ insightweb_rec_month_of( $i + $k ) ] = (int) $v;
	}
	return $out;
}

/** Last full month for every test: the month before December 2026. */
const CD_LAST = '2026-11';

/** A site of 15 months (so a year-earlier baseline exists), 1000 clicks a month, from 2025-09. */
function cd_site15(): array {
	return cd_series( '2025-09', 15, 1000 );
}

/** The shaper with the test's last month. */
function cd_shape( array $months, array $site, array $blocked = array(), array $extra = array() ): array {
	return insightweb_rec_shape_decay( $months, $site, $blocked, array_merge( array( 'last' => CD_LAST ), $extra ) );
}

/** One row for a path, or null. */
function cd_row( array $rows, string $path ): ?array {
	foreach ( $rows as $r ) {
		if ( $r['target'] === $path ) {
			return $r;
		}
	}
	return null;
}

/* ---------- 1. Months ---------- */
cd_check( 2026 * 12 + 10 === insightweb_rec_month_index( '2026-11' ), 'months: 2026-11 has the index year x 12 + month - 1' );
cd_check( '2026-11' === insightweb_rec_month_of( insightweb_rec_month_index( '2026-11' ) ), 'months: the index turns back into the same month' );
cd_check( '2026-01' === insightweb_rec_month_of( insightweb_rec_month_index( '2025-12' ) + 1 ), 'months: December rolls into January' );
cd_check( -1 === insightweb_rec_month_index( '2026-13' ) && -1 === insightweb_rec_month_index( 'Nov 2026' ), 'months: a month out of range or not Y-m is -1' );

/* ---------- 2. Gates, each on both sides of its edge (year-earlier baseline) ---------- */
// Earlier year: 2025-09..11 (the baseline). Recent: 2026-09..11. Site flat at 1000 a month, so the site ratio is 1.0.
$flat = cd_site15();
$base = array( '2025-09' => 100, '2025-10' => 100, '2025-11' => 100 ); // 300 earlier, 100 a month
$rec  = function ( array $v ): array {
	return cd_values( '2026-09', $v );
};

$r = cd_row( cd_shape( array( '/a/' => $base + $rec( array( 60, 60, 60 ) ) ), $flat ), '/a/' );
cd_check( null !== $r, 'gate: a page at 60 a month against 100 fires (the plain case)' );
cd_check( null !== $r && 180 === $r['recent'] && 300 === $r['earlier'], 'gate: recent and earlier are the three-month totals (180, 300)' );

// Recent at most 0.8 x earlier: 240 is the edge (fires), 241 is over it (does not).
$r = cd_row( cd_shape( array( '/edge-in/' => $base + $rec( array( 80, 80, 80 ) ) ), $flat ), '/edge-in/' );
cd_check( null !== $r, 'gate: recent exactly 0.8 x earlier (240 of 300) fires' );
$r = cd_row( cd_shape( array( '/edge-out/' => $base + $rec( array( 80, 80, 81 ) ) ), $flat ), '/edge-out/' );
cd_check( null === $r, 'gate: recent one click over 0.8 x earlier (241 of 300) does not fire' );

// Earlier at least 30 a month: 90 in three months fires, 89 does not.
$r = cd_row( cd_shape( array( '/e90/' => cd_values( '2025-09', array( 30, 30, 30 ) ) + $rec( array( 0, 0, 0 ) ) ), $flat ), '/e90/' );
cd_check( null !== $r, 'gate: earlier of exactly 30 a month (90) fires' );
$r = cd_row( cd_shape( array( '/e89/' => cd_values( '2025-09', array( 30, 30, 29 ) ) + $rec( array( 0, 0, 0 ) ) ), $flat ), '/e89/' );
cd_check( null === $r, 'gate: earlier of 29.7 a month (89) does not fire' );

// The page falls at least 0.10 more than the site: site ratio 0.9 with the page at 0.8 fires (the edge);
// site 0.89 with the page at 0.8 does not.
$site09 = cd_site15();
foreach ( array( '2026-09', '2026-10', '2026-11' ) as $ym ) {
	$site09[ $ym ] = 900;
}
$r = cd_row( cd_shape( array( '/s90/' => $base + $rec( array( 80, 80, 80 ) ) ), $site09 ), '/s90/' );
cd_check( null !== $r, 'site: page 0.8 against site 0.9 fires (exactly 0.10 more of a fall)' );
$site089 = cd_site15();
foreach ( array( '2026-09', '2026-10' ) as $ym ) {
	$site089[ $ym ] = 890;
}
$site089['2026-11'] = 890;
$r = cd_row( cd_shape( array( '/s89/' => $base + $rec( array( 80, 80, 80 ) ) ), $site089 ), '/s89/' );
cd_check( null === $r, 'site: page 0.8 against site 0.89 does not fire (less than 0.10 more)' );

// The whole site fell: the site down 40% and the page down 45% does not fire (a 5-point gap).
$site60 = cd_site15();
foreach ( array( '2026-09', '2026-10', '2026-11' ) as $ym ) {
	$site60[ $ym ] = 600;
}
$r = cd_row( cd_shape( array( '/whole/' => $base + $rec( array( 55, 55, 55 ) ) ), $site60 ), '/whole/' );
cd_check( null === $r, 'whole site: the site down 40% and the page down 45% does not fire' );
// The page down 50% with the site down 40% fires: a gap of exactly 0.10.
$r = cd_row( cd_shape( array( '/whole50/' => $base + $rec( array( 50, 50, 50 ) ) ), $site60 ), '/whole50/' );
cd_check( null !== $r, 'whole site: the page down 50% with the site down 40% fires (the 0.10 edge)' );

/* ---------- 3. Exclusions ---------- */
$r = cd_row( cd_shape( array( '/blocked/' => $base + $rec( array( 60, 60, 60 ) ) ), $flat, array( '/blocked/' ) ), '/blocked/' );
cd_check( null === $r, 'exclusion: a page with an open not-indexed, crawler-access, duplicate or redirect issue does not fire' );
$r = cd_row( cd_shape( array( '/open/' => $base + $rec( array( 60, 60, 60 ) ) ), $flat, array( '/other/' ) ), '/open/' );
cd_check( null !== $r, 'exclusion: a page not on the blocked list still fires' );

// The block list: not-indexed, crawler-access and duplicate rows, and every redirect from an address, are all blocked.
$blk = insightweb_rec_decay_blocked(
	array( array( 'target' => '/ni/' ) ),
	array( array( 'target' => '/cr/' ) ),
	array( 'rows' => array( array( 'target' => '/dup/' ) ) ),
	array( '/from/' => '/to/' )
);
cd_check( array( '/ni/', '/cr/', '/dup/', '/from/' ) === $blk, 'exclusion: the block list holds the not-indexed, crawler, duplicate and redirect-from addresses, and not the redirect target' );

/* ---------- 3b. Age and stored months ---------- */
// Six months old: first stored 2026-06 (L-5), so six months 06..11 fires; first 2026-07 with a post date of 2026-07 does not.
$site_short = cd_series( '2026-03', 9, 1000 ); // under 15 months: the peak baseline is used
$peak_ok    = cd_values( '2026-06', array( 100, 100, 100, 60, 60, 60 ) );
$r = cd_row( cd_shape( array( '/age6/' => $peak_ok ), $site_short ), '/age6/' );
cd_check( null !== $r, 'age: a page first stored six months ago (2026-06) fires' );
$r = cd_row( cd_shape( array( '/age5/' => $peak_ok ), $site_short, array(), array( 'age' => array( '/age5/' => '2026-07' ) ) ), '/age5/' );
cd_check( null === $r, 'age: a post dated 2026-07 makes the page five months old, so it does not fire' );
$r = cd_row( cd_shape( array( '/age6p/' => $peak_ok ), $site_short, array(), array( 'age' => array( '/age6p/' => '2026-06' ) ) ), '/age6p/' );
cd_check( null !== $r, 'age: a post dated 2026-06 makes the page six months old, so it fires' );

// Stored months: five months with gaps do not fire; the same page with six stored months does.
// Peak run 2026-06..08 at 200; recent 09..11 at 120 (the 0.8 edge is 160).
$five = array( '2026-04' => 100, '2026-06' => 100, '2026-08' => 100, '2026-10' => 60, '2026-11' => 60 );
$r = cd_row( cd_shape( array( '/five/' => $five ), $site_short ), '/five/' );
cd_check( null === $r, 'stored months: five months stored (with gaps) does not fire' );
$six = $five + array( '2026-09' => 40 ); // recent 160, exactly 0.8 of the 200 run
$r = cd_row( cd_shape( array( '/six/' => $six ), $site_short ), '/six/' );
cd_check( null !== $r, 'stored months: six months stored fires (recent exactly 0.8 of the run)' );

/* ---------- 4. Baselines ---------- */
// Year earlier: the site has 15 months, so 2025-09..11 is the baseline and the season is ruled out.
$r = cd_row( cd_shape( array( '/yoy/' => $base + $rec( array( 60, 60, 60 ) ) ), $flat ), '/yoy/' );
cd_check( null !== $r && true === $r['yoy'] && 'yoy' === $r['baseline'], 'baseline: 15 months of site history gives the year-earlier baseline' );
cd_check( null !== $r && abs( $r['confidence'] - 0.7 ) < 1e-9, 'baseline: the year-earlier baseline has confidence 0.7' );
cd_check( null !== $r && '2025-09' === $r['baseline_from'] && '2025-11' === $r['baseline_to'], 'baseline: the year-earlier months are named (2025-09 to 2025-11)' );

// Fourteen months of site history is not enough: the peak baseline (confidence 0.4).
$site14 = cd_series( '2025-10', 14, 1000 );
$pk     = cd_values( '2025-10', array( 100, 100, 100 ) ) + cd_values( '2026-09', array( 60, 60, 60 ) );
$r      = cd_row( cd_shape( array( '/pk/' => $pk ), $site14 ), '/pk/' );
cd_check( null !== $r && false === $r['yoy'] && 'peak' === $r['baseline'], 'baseline: 14 months of site history gives the peak baseline, not the year-earlier one' );
cd_check( null !== $r && abs( $r['confidence'] - 0.4 ) < 1e-9, 'baseline: the peak baseline has confidence 0.4' );

// A site with three months of history never fires: no earlier month exists in the site, so no baseline.
$r = cd_row( cd_shape( array( '/three/' => cd_values( '2026-06', array( 100, 100, 100, 60, 60, 60 ) ) ), cd_series( '2026-09', 3, 1000 ) ), '/three/' );
cd_check( null === $r, 'history: a site with three months of history does not fire, even when the page has six' );

// Best earlier run: 2026-01..03 at 150 is the best run before the recent window (2026-09..11).
$peakrun = cd_values( '2026-01', array( 50, 50, 50, 10, 10, 10, 10, 10, 40, 40, 40 ) ); // 01..03 150; 09..11 recent 120
$r       = cd_row( cd_shape( array( '/best/' => $peakrun ), cd_series( '2025-12', 12, 1000 ) ), '/best/' );
cd_check( null !== $r && 'peak' === $r['baseline'] && '2026-01' === $r['baseline_from'] && '2026-03' === $r['baseline_to'] && 150 === $r['earlier'], 'baseline: the peak is the best earlier three-month run (2026-01 to 2026-03, 150)' );

// A tie for the best run takes the later one: 01..03, 02..04, 03..05 and 04..06 all total 150.
$tie = cd_values( '2026-01', array( 50, 50, 50, 50, 50, 50, 0, 0, 0, 60, 60, 60 ) ); // recent 09..11 = 120
$r   = cd_row( cd_shape( array( '/tie/' => $tie ), cd_series( '2025-12', 12, 1000 ) ), '/tie/' );
cd_check( null !== $r && '2026-04' === $r['baseline_from'], 'baseline: a tie for the best run takes the later run (2026-04)' );

/* ---------- 5. Impact and cap ---------- */
$r = cd_row( cd_shape( array( '/imp/' => $base + $rec( array( 60, 60, 60 ) ) ), $flat ), '/imp/' );
cd_check( null !== $r && abs( $r['impact'] - 120 * 28 / 90 ) < 1e-9, 'impact: (300 - 180) x 28/90 = 37.33 clicks in 28 days' );
cd_check( null !== $r && $r['impact'] <= $r['earlier_avg'] + 1e-9, 'impact: never above the earlier level a month' );
$r = cd_row( cd_shape( array( '/zero/' => $base + $rec( array( 0, 0, 0 ) ) ), $flat ), '/zero/' );
cd_check( null !== $r && abs( $r['impact'] - 300 * 28 / 90 ) < 1e-9, 'impact: a page that lost everything counts its full earlier level scaled' );

/* ---------- 5b. Losing terms ---------- */
$terms = array(
	'cheap x' => array_merge( cd_values( '2025-09', array( 50, 50, 50 ) ), cd_values( '2026-09', array( 10, 10, 10 ) ) ), // lost 120
	'w'       => array_merge( cd_values( '2025-09', array( 30, 30, 30 ) ), cd_values( '2026-09', array( 0, 0, 0 ) ) ),   // lost 90
	'u'       => array_merge( cd_values( '2025-09', array( 15, 15, 10 ) ), cd_values( '2026-09', array( 0, 0, 0 ) ) ),   // lost 40
	'y'       => array_merge( cd_values( '2025-09', array( 10, 10, 0 ) ), cd_values( '2026-09', array( 0, 0, 0 ) ) ),    // lost 20
	'v'       => array_merge( cd_values( '2025-09', array( 5, 0, 0 ) ), cd_values( '2026-09', array( 0, 0, 0 ) ) ),      // lost 5
	't'       => array_merge( cd_values( '2025-09', array( 1, 0, 0 ) ), cd_values( '2026-09', array( 0, 0, 0 ) ) ),      // lost 1
	'g'       => array_merge( cd_values( '2025-09', array( 0, 0, 0 ) ), cd_values( '2026-09', array( 9, 9, 9 ) ) ),      // gained: left out
);
$r     = cd_row( cd_shape( array( '/terms/' => $base + $rec( array( 60, 60, 60 ) ) ), $flat, array(), array( 'terms' => array( '/terms/' => $terms ) ) ), '/terms/' );
$names = null === $r ? array() : array_column( $r['terms'], 'term' );
cd_check( array( 'cheap x', 'w', 'u', 'y', 'v' ) === $names, 'terms: the five terms that lost most clicks, most first (gains and the sixth left out)' );
cd_check( null !== $r && 120 === $r['terms'][0]['lost'], 'terms: each term carries how many clicks it lost' );

/* ---------- 5c. Order of rows ---------- */
$two = cd_shape(
	array(
		'/small/' => $base + $rec( array( 60, 60, 60 ) ),
		'/big/'   => array_map( fn( $v ) => $v * 3, $base ) + $rec( array( 180, 180, 180 ) ),
	),
	$flat
);
cd_check( count( $two ) === 2 && '/big/' === $two[0]['target'], 'order: the largest impact first' );

/* ---------- 6. The check after done ---------- */
$j = insightweb_rec_decay_judge( 100, 110, 1000, 1000 );
cd_check( 'helped' === $j['result'], 'check: 100 to 110 with the site flat is helped (the 10% edge)' );
$j = insightweb_rec_decay_judge( 100, 109, 1000, 1000 );
cd_check( 'same' === $j['result'], 'check: 100 to 109 with the site flat is no change' );
// The whole site fell 20%: the page after scaled to the site must reach 110 of 100; 88 reaches it, 87 does not.
$j = insightweb_rec_decay_judge( 100, 88, 1000, 800 );
cd_check( 'helped' === $j['result'], 'check: the site down 20%, the page at 88 scales to 110 and is helped (edge)' );
$j = insightweb_rec_decay_judge( 100, 87, 1000, 800 );
cd_check( 'same' === $j['result'], 'check: the site down 20%, the page at 87 scales to 108.75 and is no change (the site-scaled check, not the raw one)' );
$j = insightweb_rec_decay_judge( 0, 50, 1000, 1000 );
cd_check( 'unclear' === $j['result'], 'check: no clicks before is too little data to say' );
$j = insightweb_rec_decay_judge( 100, 120, 0, 1000 );
cd_check( 'unclear' === $j['result'], 'check: no site clicks in a window is too little data to scale by' );
cd_check( 'helped' === insightweb_rec_verdict( 'decay', array( 'clicks' => 100, 'site' => 1000 ), array( 'clicks' => 110, 'site' => 1000 ) ), 'check: the generic verdict never applies the CTR test to a decay item (it uses the site-scaled check)' );

// The eval: days first (ten days in both windows), then the judge with the whole site as control.
$wins = array(
	'target'  => array( 'before' => array( 'days' => 10, 'clicks' => 100, 'impr' => 900, 'pos_x_impr' => 0.0 ), 'after' => array( 'days' => 10, 'clicks' => 110, 'impr' => 900, 'pos_x_impr' => 0.0 ) ),
	'control' => array( 'before' => array( 'days' => 10, 'clicks' => 1000, 'impr' => 9000, 'pos_x_impr' => 0.0 ), 'after' => array( 'days' => 10, 'clicks' => 1000, 'impr' => 9000, 'pos_x_impr' => 0.0 ) ),
);
$e = insightweb_rec_check_eval( 'decay', $wins['target'], $wins['control'] );
cd_check( 'helped' === $e['result'], 'check eval: decay with ten days in each window and a 10% rise is helped' );
$short = $wins['target'];
$short['after']['days'] = 9;
$e = insightweb_rec_check_eval( 'decay', $short, $wins['control'] );
cd_check( 'unclear' === $e['result'], 'check eval: nine days in the after-window is too little data' );

/* ---------- 7. The item ---------- */
$row_yoy = cd_row( cd_shape( array( '/x/' => $base + $rec( array( 60, 60, 60 ) ) ), $flat ), '/x/' );
$row_pk  = cd_row( cd_shape( array( '/pk/' => $pk ), $site14 ), '/pk/' );
$ok_st   = array( 'gsc' => 'ok', 'redirects' => 'ok' ); // the feed's own state names (norm_states maps them)
$built   = insightweb_rec_build( array(), array(), array( 'source_states' => $ok_st, 'decay' => array( $row_yoy ) ) );
$it      = array_values( array_filter( $built, fn( $i ) => 'decay' === ( $i['type'] ?? '' ) ) );
cd_check( 1 === count( $it ), 'item: one decay item from one shaped row' );
$it = $it[0] ?? array();
cd_check( 'decay' === ( $it['rule_id'] ?? '' ) && 'REC-C9' === ( $it['cohort'] ?? '' ) && 'ranked' === ( $it['place'] ?? '' ), 'item: rule decay, cohort REC-C9, ranked' );
cd_check( ( $it['title'] ?? '' ) === '/x/ is getting fewer search clicks than it did', 'item: the title uses the plan\'s wording' );
cd_check( false === stripos( (string) ( $it['title'] ?? '' ), 'decay' ) && false === stripos( (string) ( $it['detail'] ?? '' ), 'because' ), 'item: no "decaying" and no "because" in the title or the detail' );
cd_check( false !== strpos( (string) ( $it['detail'] ?? '' ), 'a year earlier' ) && false !== strpos( (string) ( $it['detail'] ?? '' ), 'season is ruled out' ), 'item: the year-earlier detail is true for that baseline (the season is ruled out)' );
cd_check( (float) ( $it['confidence'] ?? 0 ) === 0.7 && 'yoy' === ( $it['baseline'] ?? '' ), 'item: confidence 0.7 and baseline yoy' );
cd_check( abs( (float) ( $it['priority'] ?? 0 ) - round( ( 120 * 28 / 90 ) * 0.7, 2 ) ) < 0.01, 'item: priority is impact x confidence (x ease 1 x m_c 1)' );
cd_check( false !== strpos( (string) ( $it['detail'] ?? '' ), 'the search terms that lost clicks' ) && strpos( (string) ( $it['detail'] ?? '' ), 'search terms' ) < strpos( (string) ( $it['detail'] ?? '' ), 'internal links' ) && strpos( (string) ( $it['detail'] ?? '' ), 'internal links' ) < strpos( (string) ( $it['detail'] ?? '' ), 'request indexing' ), 'item: the action list runs in order: terms, facts and intent, internal links, then indexing' );
cd_check( 4 === (int) ( $it['rule_set'] ?? 0 ), 'item: the rule set on the item is 4' );

$built_pk = insightweb_rec_build( array(), array(), array( 'source_states' => $ok_st, 'decay' => array( $row_pk ) ) );
$itp      = array_values( array_filter( $built_pk, fn( $i ) => 'decay' === ( $i['type'] ?? '' ) ) )[0] ?? array();
cd_check( false !== strpos( (string) ( $itp['detail'] ?? '' ), 'not ruled out' ) && false === strpos( (string) ( $itp['detail'] ?? '' ), 'a year earlier' ), 'item: the peak detail says the season is not ruled out and does not mention a year earlier' );
cd_check( abs( (float) ( $itp['confidence'] ?? 0 ) - 0.4 ) < 1e-9 && 'peak' === ( $itp['baseline'] ?? '' ), 'item: the peak baseline has confidence 0.4' );

// Rule switched off: redirects or Search Console not installed means no item.
$off_r = insightweb_rec_build( array(), array(), array( 'source_states' => array( 'gsc' => 'ok', 'redirects' => 'not_installed' ), 'decay' => array( $row_yoy ) ) );
cd_check( 0 === count( array_filter( $off_r, fn( $i ) => 'decay' === ( $i['type'] ?? '' ) ) ), 'item: redirects not installed stops the rule' );
$off_s = insightweb_rec_build( array(), array(), array( 'source_states' => array( 'gsc' => 'off', 'redirects' => 'ok' ), 'decay' => array( $row_yoy ) ) );
cd_check( 0 === count( array_filter( $off_s, fn( $i ) => 'decay' === ( $i['type'] ?? '' ) ) ), 'item: Search Console switched off stops the rule' );

/* ---------- 8. Registry, label and screen ---------- */
$reg = insightweb_rec_registry();
cd_check( isset( $reg['decay'] ) && 'REC-C9' === $reg['decay']['cohort'] && 'live' === $reg['decay']['status'], 'registry: rule decay, cohort REC-C9, live' );
cd_check( isset( $reg['decay'] ) && in_array( 'search_console', $reg['decay']['sources'], true ) && in_array( 'redirects', $reg['decay']['sources'], true ), 'registry: decay depends on Search Console and redirects' );
cd_check( 12 === count( $reg ), 'registry: twelve rules' );
cd_check( 'Fewer clicks' === ( insightweb_rec_type_labels()['decay'] ?? '' ), 'label: the type reads "Fewer clicks"' );
cd_check( in_array( 'decay', insightweb_rec_feed_keys(), true ), 'feeds: decay is a feed key the builder reads' );

echo "content-decay: $cd_n checks\n";
if ( PHP_SAPI === 'cli' && realpath( $_SERVER['SCRIPT_FILENAME'] ?? '' ) === realpath( __FILE__ ) ) {
	exit( $GLOBALS['iw_fail'] ? 1 : 0 );
}
