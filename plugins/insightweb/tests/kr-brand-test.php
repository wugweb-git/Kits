<?php
/**
 * Keyword Rank G7 (owner F8), with no WordPress: ONE eligibility rule for every "worth doing" decision. A keyword is eligible
 * when it has a valid score, coverage of 50% or more, and the unrounded score at or above the floor. Recommended use
 * (write-page, focus-page, exclude), the focus candidate and the REC-C1 striking rule all read it, so they cannot disagree.
 *
 * Usage: php plugins/insightweb/tests/kr-eligible-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
foreach ( array( 'add_action' => null, '__' => null, 'apply_filters' => null, 'esc_html' => null ) as $fn => $_ ) {
	if ( ! function_exists( $fn ) ) {
		eval( 'function ' . $fn . '( $a = null, $b = null ) { return $b ?? $a; }' );
	}
}
function insightweb_si_now() {
	return '2026-12-18 10:00:00';
}
foreach ( array( 'DAY_IN_SECONDS' => 86400, 'MINUTE_IN_SECONDS' => 60 ) as $c => $v ) {
	if ( ! defined( $c ) ) {
		define( $c, $v );
	}
}
foreach ( array( 'add_filter' => null, 'get_transient' => false, 'set_transient' => true ) as $fn => $ret ) {
	if ( ! function_exists( $fn ) ) {
		eval( 'function ' . $fn . '() { return ' . var_export( $ret, true ) . '; }' );
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $one, $many, $n ) {
		return 1 === (int) $n ? $one : $many;
	}
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $n, $d = 0 ) {
		return number_format( (float) $n, (int) $d );
	}
}
if ( ! defined( 'INSIGHTWEB_SI_ROLE_BRAND' ) ) {
	define( 'INSIGHTWEB_SI_ROLE_BRAND', 8 ); // Matches keyword-rules.php.
}
if ( ! defined( 'INSIGHTWEB_KW_ROLE_EXCLUDE' ) ) {
	define( 'INSIGHTWEB_KW_ROLE_EXCLUDE', 128 );
}
foreach ( array( 'score', 'score-model', 'score-inputs', 'score-store', 'compute', 'rec-sources', 'recommendations', 'recommendation-log' ) as $f ) {
	require_once dirname( __DIR__ ) . '/includes/functions/' . $f . '.php';
}
if ( ! function_exists( 'insightweb_si_clarity_flagged' ) ) {
	function insightweb_si_clarity_flagged( array $m ): bool {
		return false;
	}
}

$ok  = 0;
$bad = 0;
function el( bool $c, string $w ): void {
	global $ok, $bad;
	if ( $c ) {
		++$ok;
		return;
	}
	++$bad;
	echo "FAIL: {$w}\n";
}

// The rule set is raised for G7: brand terms leave the striking list and the gap list (what is recommended changes).
el( 4 === INSIGHTWEB_REC_RULE_SET_VERSION, 'rule set is 4 (G7 changes what is recommended)' );

// 1. REC-C1 striking: a brand term with a striking position is not listed; the same term without the brand role still is.
$curve = array( 5 => 0.06, 10 => 0.02 );
$opt   = array( 'term_curve' => $curve, 'from' => 8, 'to' => 20, 'min_impr' => 50 );
$kw    = function ( string $label, int $roles, float $pos = 12.0, int $impr = 400 ) {
	return array( 'label' => $label, 'pos' => $pos, 'impr' => $impr, 'clicks' => 8, 'roles' => $roles, 'dismissed' => 0, 'growth' => null, 'trends' => null );
};
$striking = function ( array $kws, array $feed = array() ) use ( $opt ) {
	$out = array();
	foreach ( insightweb_rec_build( $kws, array(), $opt + $feed ) as $i ) {
		if ( 'striking' === $i['type'] ) {
			$out[ $i['target'] ] = $i;
		}
	}
	return $out;
};
$s = $striking( array( $kw( 'acme widgets', INSIGHTWEB_SI_ROLE_BRAND ), $kw( 'widgets', 0 ) ) );
el( ! isset( $s['acme widgets'] ), 'striking: a brand term with a striking position is not listed' );
el( isset( $s['widgets'] ), 'striking: the same term without the brand role is still listed' );

// 2. Counts for non-brand terms do not change when brand terms are present.
$plain  = array( $kw( 'alpha guide', 0 ), $kw( 'beta guide', 0 ), $kw( 'gamma guide', 0 ) );
$mixed  = array_merge( $plain, array( $kw( 'acme widgets', INSIGHTWEB_SI_ROLE_BRAND ), $kw( 'acme tools', INSIGHTWEB_SI_ROLE_BRAND ) ) );
el( count( $striking( $plain ) ) === count( $striking( $mixed ) ) && 3 === count( $striking( $mixed ) ), 'striking: non-brand count is unchanged by brand terms' );

// 3. Gap list: a brand gap is not listed; the same gap without the brand role is.
$gap = function ( string $target, int $roles ) {
	return array( 'target' => $target, 'impr' => 120, 'volume_28d' => 900.0, 'position' => null, 'has_page' => false, 'roles' => $roles, 'volume_source' => 'kp' );
};
$gaps = function ( array $rows ) use ( $opt ) {
	$out = array();
	foreach ( insightweb_rec_build( array(), array(), $opt + array( 'gaps' => $rows ) ) as $i ) {
		if ( 'gap' === $i['type'] ) {
			$out[ $i['target'] ] = $i;
		}
	}
	return $out;
};
$g = $gaps( array( $gap( 'acme widgets', INSIGHTWEB_SI_ROLE_BRAND ), $gap( 'widget repair', 0 ) ) );
el( ! isset( $g['acme widgets'] ), 'gaps: a brand gap is not listed' );
el( isset( $g['widget repair'] ), 'gaps: the same gap without the brand role is still listed' );
el( 1 === count( $gaps( array( $gap( 'acme widgets', INSIGHTWEB_SI_ROLE_BRAND ), $gap( 'widget repair', 0 ) ) ) ), 'gaps: count of non-brand gaps is unchanged' );

// 4. Recommended use (Keywords table): a brand term gets the neutral value (nothing to recommend), never a generic opportunity.
$brand = INSIGHTWEB_SI_ROLE_BRAND;
el( array() === insightweb_si_recommended_use( array( 'score' => 80, 'eligible' => true, 'pos' => 25.0, 'has_page' => false, 'impr' => 50, 'roles' => $brand ) ), 'recommended: a brand term that could take a new page gets no recommended use (not write-page)' );
el( array() === insightweb_si_recommended_use( array( 'score' => 80, 'eligible' => true, 'pos' => 8.0, 'has_page' => true, 'impr' => 50, 'roles' => $brand ) ), 'recommended: a brand term with a page in the winnable band gets no focus-page' );
el( array() === insightweb_si_recommended_use( array( 'score' => 80, 'eligible' => true, 'pos' => 2.0, 'has_page' => true, 'impr' => 50, 'roles' => $brand ) ), 'recommended: a brand term already top 3 gets no secondary' );
el( array() === insightweb_si_recommended_use( array( 'score' => 80, 'eligible' => true, 'pos' => 12.0, 'has_page' => false, 'impr' => 50, 'roles' => $brand, 'topic' => 'Library' ), array( 'library' => 'library' ) ), 'recommended: a brand term on a sourcing topic gets no sourcing:library' );
el( array() === insightweb_si_recommended_use( array( 'score' => 0, 'eligible' => false, 'pos' => null, 'has_page' => false, 'impr' => 0, 'roles' => $brand ) ), 'recommended: a brand term with no demand gets no exclude (exclude is for the owner Exclude role only)' );
el( array( 'exclude' ) === insightweb_si_recommended_use( array( 'score' => 80, 'eligible' => true, 'roles' => $brand | INSIGHTWEB_KW_ROLE_EXCLUDE ) ), 'recommended: brand + the owner Exclude role still gives exclude' );
el( array( 'write-page' ) === insightweb_si_recommended_use( array( 'score' => 80, 'eligible' => true, 'pos' => 25.0, 'has_page' => false, 'impr' => 50, 'roles' => 0 ) ), 'recommended: a non-brand term keeps write-page' );

echo $bad ? "kr-brand: {$bad} FAIL, {$ok} ok\n" : "kr-brand: ok={$ok} FAIL=0\n";
exit( $bad ? 1 : 0 );
