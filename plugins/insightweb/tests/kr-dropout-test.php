<?php
/**
 * Keyword Rank G8 (owner F1), with no WordPress: ONE eligibility rule for every "worth doing" decision. A keyword is eligible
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
// The drop-out event (F1): a keyword that moves from KR-C4 to KR-C5 keeps its previous band, position and date.
// The rule set is not raised: nothing recommended changes.
el( 4 === INSIGHTWEB_REC_RULE_SET_VERSION, 'rule set stays 4 (G8 changes no recommendation)' );

$model = function ( string $cohort ) {
	return array( 'cohort' => $cohort, 'status' => 'scored', 'coverage' => 0.8, 'num' => 10, 'den' => 20, 'states' => array() );
};
$sig   = array( 'signals' => array(), 'rejected' => array() );
$cols  = function ( string $cohort, array $ctx ) use ( $model, $sig ) {
	return insightweb_si_kr_store_columns( $model( $cohort ), $sig, $ctx );
};
$now   = '2026-12-18 10:00:00';

// 1. The three facts are stored columns.
$keys = function_exists( 'insightweb_si_kr_store_keys' ) ? insightweb_si_kr_store_keys() : array();
el( in_array( 'kr_prev_cohort', $keys, true ) && in_array( 'kr_prev_pos', $keys, true ) && in_array( 'kr_prev_at', $keys, true ), 'drop-out: the previous band, position and date are stored columns' );

// 2. A keyword with a position records its band, position (one decimal) and date.
$c = $cols( 'KR-C4', array( 'pos' => 14.24, 'at' => $now, 'prev' => null ) );
el( 'KR-C4' === ( $c['kr_prev_cohort'] ?? null ) && 14.2 === ( $c['kr_prev_pos'] ?? null ) && $now === ( $c['kr_prev_at'] ?? null ), 'drop-out: a KR-C4 keyword records its band, position and date' );

// 3. A keyword that moves to KR-C5 (no position) keeps the previous band, position and date.
$prev = array( 'cohort' => 'KR-C4', 'pos' => 14.2, 'at' => '2026-12-10 10:00:00' );
$c    = $cols( 'KR-C5', array( 'pos' => null, 'at' => $now, 'prev' => $prev ) );
el( 'KR-C5' === $c['kr_cohort'] && 'KR-C4' === $c['kr_prev_cohort'] && 14.2 === $c['kr_prev_pos'] && '2026-12-10 10:00:00' === $c['kr_prev_at'], 'drop-out: KR-C5 keeps the KR-C4 band, position and date it left' );

// 4. KR-C5 with nothing before: all three stay empty (not 0, not a made-up band).
$c = $cols( 'KR-C5', array( 'pos' => null, 'at' => $now, 'prev' => null ) );
el( null === $c['kr_prev_cohort'] && null === $c['kr_prev_pos'] && null === $c['kr_prev_at'], 'drop-out: KR-C5 with no previous band keeps nothing' );

// 5. A keyword that stays in a position band records its latest band and position (the band it is in now).
$c = $cols( 'KR-C2', array( 'pos' => 6.0, 'at' => $now, 'prev' => $prev ) );
el( 'KR-C2' === $c['kr_prev_cohort'] && 6.0 === $c['kr_prev_pos'] && $now === $c['kr_prev_at'], 'drop-out: a keyword in a position band replaces the old record' );

// 6. The flag: current KR-C5 and previous KR-C4 is a drop-out; nothing else is.
$dropped = function ( string $now_cohort, ?string $prev_cohort ) {
	return insightweb_si_kr_dropped_out( array( 'kr_cohort' => $now_cohort, 'kr_prev_cohort' => $prev_cohort ) );
};
el( true === $dropped( 'KR-C5', 'KR-C4' ), 'drop-out flag: KR-C4 to KR-C5 is a drop-out' );
el( false === $dropped( 'KR-C5', 'KR-C3' ), 'drop-out flag: KR-C3 to KR-C5 is not a drop-out (only KR-C4 to KR-C5)' );
el( false === $dropped( 'KR-C4', 'KR-C4' ), 'drop-out flag: a keyword still in KR-C4 is not a drop-out' );
el( false === $dropped( 'KR-C5', null ), 'drop-out flag: no previous band, no drop-out' );

// 7. Two runs: the drop-out survives the next KR-C5 run and is flagged on it.
$run1 = $cols( 'KR-C4', array( 'pos' => 14.2, 'at' => '2026-12-17 10:00:00', 'prev' => null ) );
$run2 = $cols( 'KR-C5', array( 'pos' => null, 'at' => $now, 'prev' => array( 'cohort' => $run1['kr_prev_cohort'], 'pos' => $run1['kr_prev_pos'], 'at' => $run1['kr_prev_at'] ) ) );
el( $dropped( 'KR-C5', $run2['kr_prev_cohort'] ), 'drop-out: the flag holds on the next KR-C5 run' );

echo $bad ? "kr-dropout: {$bad} FAIL, {$ok} ok\n" : "kr-dropout: ok={$ok} FAIL=0\n";
exit( $bad ? 1 : 0 );
