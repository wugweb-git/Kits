<?php
/**
 * B10, click-curve hygiene, on a WordPress install with the keyword table:
 *
 * 1. The term curve, read from the keyword table, leaves out brand terms (the stored brand role): seeded non-brand terms
 *    alone set the median at each position, and a position with only brand terms has no value.
 * 2. A question-shaped term's striking item carries the one facts line; a term that is not question-shaped does not; the
 *    two items have the same impact, place, priority and confidence.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It deletes every keyword row and writes keyword rows labelled "b10-". Do not run it on a
 * site with data you keep, and not on staging or production:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/b10-click-curve-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

global $wpdb;
insightweb_si_install();
insightweb_kw_install();
$k = insightweb_si_table( 'keywords' );
$wpdb->query( "DELETE FROM {$k}" );
delete_transient( 'insightweb_si_ctr_curve' );

// The brand pattern for this run: "acme" is the brand, so a stored brand role is set on its terms.
add_filter( 'insightweb_brand_pattern', fn() => '/acme/iu' );

/** One keyword row: label, impressions, clicks, position, and whether it is a brand term. */
$put = function ( string $label, int $impr, int $clicks, float $pos, bool $brand ) use ( $wpdb, $k ) {
	$roles = INSIGHTWEB_SI_ROLE_SEARCHED | ( $brand ? INSIGHTWEB_SI_ROLE_BRAND : 0 );
	$wpdb->insert(
		$k,
		array(
			'norm'      => $label,
			'label'     => $label,
			'status'    => 'gap',
			'impr28'    => $impr,
			'clicks28'  => $clicks,
			'pos28'     => $pos,
			'roles'     => $roles,
			'dismissed' => 0,
		)
	);
};

// Position 5, non-brand: five terms with rates 0.05, 0.08, 0.10, 0.12, 0.15 (median 0.10).
$put( 'b10-widget a', 100, 5, 5.0, false );
$put( 'b10-widget b', 100, 8, 5.0, false );
$put( 'b10-widget c', 100, 10, 5.0, false );
$put( 'b10-widget d', 100, 12, 5.0, false );
$put( 'b10-widget e', 100, 15, 5.0, false );
// Position 5, brand: one term at 0.90, which would move the median to 0.11 if it counted.
$put( 'acme widget', 100, 90, 5.0, true );
// Position 15, brand only: five brand terms, so this position would have a value if brand terms counted.
for ( $i = 1; $i <= 5; $i++ ) {
	$put( "acme product $i", 100, 50, 15.0, true );
}

$curve = insightweb_si_ctr_curve();
$ok( isset( $curve[5] ) && abs( $curve[5] - 0.10 ) < 1e-9, '1a: the term curve at position 5 is the median of the non-brand terms (0.10); the brand term does not move it' );
$ok( ! isset( $curve[15] ), '1b: a position with only brand terms has no term curve value' );

/* 2. Question shape. Two terms at position 12 with the same figures: one question-shaped, one not. They sit beside five
 * non-brand terms at 12 so the curve has a value there. */
for ( $i = 1; $i <= 5; $i++ ) {
	$put( "b10-filler $i", 100, 2, 12.0, false );
}
$put( 'what is a b10 widget', 2000, 10, 12.0, false );
$put( 'b10 widget price', 2000, 10, 12.0, false );
delete_transient( 'insightweb_si_ctr_curve' );
$curve = insightweb_si_ctr_curve();
$kw    = array(
	array( 'label' => 'what is a b10 widget', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0 ),
	array( 'label' => 'b10 widget price', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0 ),
);
$items = insightweb_rec_build( $kw, array(), array( 'term_curve' => $curve ) );
$find  = function ( array $items, string $target ): ?array {
	foreach ( $items as $it ) {
		if ( 'striking' === $it['type'] && $it['target'] === $target ) {
			return $it;
		}
	}
	return null;
};
$q = $find( $items, 'what is a b10 widget' );
$p = $find( $items, 'b10 widget price' );
$line = 'Click estimate may be high: AI answers often take clicks on question searches.';
$ok( null !== $q && null !== $p, '2a: both striking items are built from the stored curve' );
if ( null !== $q && null !== $p ) {
	$ok( false !== strpos( $q['facts'], $line ), '2b: the question-shaped term\'s facts carry the line' );
	$ok( false === strpos( $p['facts'], 'Click estimate may be high' ), '2c: the other term\'s facts carry no line' );
	$ok( $q['impact'] === $p['impact'] && $q['place'] === $p['place'] && $q['priority'] === $p['priority'] && $q['confidence'] === $p['confidence'], '2d: the line changes neither impact, place, priority nor confidence' );
}

$wpdb->query( "DELETE FROM {$k} WHERE label LIKE 'b10-%' OR label LIKE 'acme %' OR label LIKE 'what is a b10%' OR label = 'b10 widget price'" );
delete_transient( 'insightweb_si_ctr_curve' );

echo $fail ? "\nFAILED: $fail\n" : "\nAll passed.\n";
