<?php
/**
 * B10, click-curve hygiene, with no WordPress:
 *
 * 1. Brand terms are left out of the term curve (the stored brand role, INSIGHTWEB_SI_ROLE_BRAND, read from the row's
 *    fourth value in the test seam): a brand row does not move a position's median, and a position with only brand rows
 *    has no curve value.
 * 2. With no brand row, the term curve is byte-identical to the one recorded before B10 (the no-brand fixture).
 * 3. A question-shaped term gets one facts line: "Click estimate may be high: AI answers often take clicks on question
 *    searches." Its impact, place, priority and confidence are the same as for a term that is not question-shaped.
 * 4. The question test: starts with a question word (whole word, any case) or ends with a question mark.
 * 5. The line is facts only: the material-change comparison reads the same snapshot with or without it.
 *
 * Usage: php plugins/insightweb/tests/b10-click-curve-test.php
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

$GLOBALS['b10_fail'] = 0;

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
function b10_chk( bool $ok, string $what ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		$GLOBALS['b10_fail']++;
	}
}

require_once __DIR__ . '/../includes/functions/score.php';
require_once __DIR__ . '/../includes/functions/compute.php';
require_once __DIR__ . '/../includes/functions/rec-sources.php';
require_once __DIR__ . '/../includes/functions/recommendations.php';
require_once __DIR__ . '/../includes/functions/recommendation-log.php';
if ( ! function_exists( 'insightweb_si_clarity_flagged' ) ) {
	/** Test stand-in for clarity.php (not loaded here). */
	function insightweb_si_clarity_flagged( array $m ): bool {
		unset( $m );
		return false;
	}
}

/* The no-brand fixture: rows of [pos, clicks, impr]. Position 5: five rows (median 0.10); position 10: six rows; position 12:
 * four rows (under the minimum of five); position 20: five rows (20.6 rounds to 21, out of range); one row with no impressions. */
$no_brand = array(
	array( 4.9, 1, 10 ), array( 5.1, 2, 20 ), array( 5.0, 1, 12 ), array( 4.6, 2, 15 ), array( 5.2, 1, 8 ),
	array( 9.6, 3, 30 ), array( 10.2, 1, 11 ), array( 10.0, 2, 25 ), array( 9.9, 0, 40 ), array( 10.4, 4, 50 ), array( 9.5, 2, 18 ),
	array( 12.0, 1, 10 ), array( 12.2, 1, 10 ), array( 11.8, 0, 10 ), array( 12.4, 2, 10 ),
	array( 20.6, 1, 10 ), array( 19.8, 1, 10 ), array( 20.1, 1, 10 ), array( 19.9, 1, 10 ), array( 20.4, 1, 10 ),
	array( 7.0, 0, 0 ),
);
// Recorded from the code before B10 (origin/main 9105de4f, compute.php): serialize( insightweb_si_ctr_curve( $no_brand ) ).
$recorded = 'a:2:{i:5;d:0.1;i:10;d:0.08545454545454545;}';

/* 1. Brand rows are left out. The same fixture plus one brand row at position 5 (a 0.90 rate, which would move the median)
 * and five brand rows at position 15 (which would give a value there). */
$with_brand = $no_brand;
$with_brand[] = array( 5.0, 9, 10, 1 );
for ( $i = 0; $i < 5; $i++ ) {
	$with_brand[] = array( 15.0, 5, 10, 1 );
}
$c = insightweb_si_ctr_curve( $with_brand );
b10_chk( serialize( $c ) === $recorded, '1a: a brand row does not move a position\'s median: the curve with brand rows equals the no-brand curve' );
b10_chk( ! isset( $c[15] ), '1b: a position with only brand rows has no curve value' );

/* 2. No brand row: byte-identical to the recorded curve, with an explicit non-brand flag as well. */
$flag0 = array_map( fn( $r ) => array_merge( $r, array( 0 ) ), $no_brand );
b10_chk( serialize( insightweb_si_ctr_curve( $no_brand ) ) === $recorded, '2a: no brand row: the term curve is byte-identical to the one recorded before B10' );
b10_chk( serialize( insightweb_si_ctr_curve( $flag0 ) ) === $recorded, '2b: rows flagged non-brand (0) give the same byte-identical curve' );

/* 4. Question shape. */
$qcases = array(
	'what is a widget'      => true,
	'How do widgets work'   => true,
	'widget price?'         => true,
	'best widget brands'    => false,
	'whatever widget'       => false,
	'whole widget'          => false,
	'can i buy widgets'     => true,
	'Does a widget help'    => true,
	'where to buy widgets'  => true,
	'widget vs gadget'      => false,
);
if ( ! function_exists( 'insightweb_rec_question_shaped' ) ) {
	b10_chk( false, '4: insightweb_rec_question_shaped() exists' );
} else {
	foreach ( $qcases as $term => $want ) {
		b10_chk( insightweb_rec_question_shaped( $term ) === $want, '4: question shape of "' . $term . '" is ' . ( $want ? 'yes' : 'no' ) );
	}
}

/* 3. Facts line: two striking items with the same figures, one term question-shaped. */
$line = 'Click estimate may be high: AI answers often take clicks on question searches.';
$kw   = array(
	array( 'label' => 'what is a widget', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0 ),
	array( 'label' => 'widget price', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0 ),
);
$items = insightweb_rec_build( $kw, array(), array( 'term_curve' => array( 5 => 0.06 ) ) );
$find  = function ( array $items, string $target ): ?array {
	foreach ( $items as $it ) {
		if ( 'striking' === $it['type'] && $it['target'] === $target ) {
			return $it;
		}
	}
	return null;
};
$q = $find( $items, 'what is a widget' );
$p = $find( $items, 'widget price' );
b10_chk( null !== $q && null !== $p, '3: both striking items are built' );
if ( null !== $q && null !== $p ) {
	b10_chk( false !== strpos( $q['facts'], $line ), '3a: a question-shaped term\'s facts carry the line' );
	b10_chk( false === strpos( $p['facts'], 'Click estimate may be high' ), '3b: a term that is not question-shaped has no line' );
	b10_chk( $q['impact'] === $p['impact'] && $q['place'] === $p['place'] && $q['priority'] === $p['priority'] && $q['confidence'] === $p['confidence'], '3c: the line changes neither impact, place, priority nor confidence' );
	// 5. The material-change comparison reads impact, trigger and evidence only: the same snapshot with or without the line.
	$snap = function ( array $it ): array {
		return insightweb_rec_snapshot( array( 'impact' => $it['impact'], 'payload' => array( 'trigger' => 12.0, 'sources' => array( 'search_console' ) ) ) );
	};
	b10_chk( insightweb_rec_material_change( $snap( $q ), $snap( $p ), array( 3.5, 20.5 ) ) === array(), '5: a decided item does not reopen because of the line' );
}

echo $GLOBALS['b10_fail'] ? "\nFAILED: " . $GLOBALS['b10_fail'] . "\n" : "\nAll passed.\n";
exit( $GLOBALS['b10_fail'] ? 1 : 0 );
