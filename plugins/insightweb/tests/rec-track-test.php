<?php
/**
 * B12, confidence from the track record (plain: no WordPress, no database). A rule (issue type) with at least 30 finished
 * after-done checks gets a factor from its own helped rate: 0.8 + 0.4 x helped / finished, bounded to [0.8, 1.2]. Below
 * 30 the factor is 1.0 and nothing changes. The factor reorders the ranked list at read time only; stored priorities are
 * never rewritten. Unclear verdicts are not finished checks. The database count is in tests/rec-track-wp-test.php.
 *
 * Usage: php plugins/insightweb/tests/rec-track-test.php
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
foreach ( array( '__', 'esc_html__', 'esc_attr__', 'esc_html', 'esc_attr' ) as $f ) {
	if ( ! function_exists( $f ) ) {
		eval( 'function ' . $f . '( $s, $d = "" ) { return $s; }' );
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $one, $many, $n, $d = '' ) {
		return 1 === (int) $n ? $one : $many;
	}
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $n, $d = 0 ) {
		return number_format( (float) $n, (int) $d );
	}
}
if ( ! function_exists( 'insightweb_icon' ) ) {
	function insightweb_icon( $n, $a = array() ) {
		return '';
	}
}
require_once __DIR__ . '/../includes/functions/rec-track.php';
require_once __DIR__ . '/../includes/functions/rec-view.php';

$fails = 0;
function t( $ok, $name ) {
	global $fails;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $ok ) {
		++$fails;
	}
}
$eq = static fn( $a, $b ) => abs( (float) $a - (float) $b ) < 1e-9;

// The three numbers, named, in one place.
t( 30 === INSIGHTWEB_REC_TRACK_MIN_CHECKS, 'constants: the threshold is 30 finished checks' );
t( $eq( 0.8, INSIGHTWEB_REC_TRACK_FLOOR ) && $eq( 1.2, INSIGHTWEB_REC_TRACK_CEILING ), 'constants: the bounds are 0.8 and 1.2' );

// 29 checks changes nothing, whatever their result.
t( $eq( 1.0, insightweb_rec_track_factor( 29, 29 ) ) && $eq( 1.0, insightweb_rec_track_factor( 29, 0 ) ), '29 checks: factor 1.0 whether all helped or none' );
t( $eq( 1.0, insightweb_rec_track_factor( 0, 0 ) ), 'no checks: factor 1.0' );

// Exactly 30: the formula, and its ends.
t( $eq( 0.88, insightweb_rec_track_factor( 30, 6 ) ), '30 checks, 6 helped (20%): factor 0.88' );
t( $eq( 1.00, insightweb_rec_track_factor( 30, 15 ) ), '30 checks, 15 helped (50%): factor 1.00' );
t( $eq( 1.12, insightweb_rec_track_factor( 30, 24 ) ), '30 checks, 24 helped (80%): factor 1.12' );
t( $eq( 1.2, insightweb_rec_track_factor( 30, 30 ) ), '30 of 30 helped: factor 1.2 (the ceiling)' );
t( $eq( 0.8, insightweb_rec_track_factor( 30, 0 ) ), '30 of 30 not helped: factor 0.8 (the floor)' );
t( $eq( 1.2, insightweb_rec_track_factor( 300, 300 ) ), 'bounds hold for large counts too' );

// Unclear verdicts are not finished checks: 30 finished plus 10 unclear is the same as 30 finished.
$rec = insightweb_rec_track_for( array( 'helped' => 24, 'same' => 6, 'worse' => 0, 'unclear' => 10 ) );
t( 30 === $rec['finished'] && 24 === $rec['helped'] && $eq( 1.12, $rec['factor'] ), 'unclear: excluded from finished and helped' );
t( 0 === insightweb_rec_track_for( array( 'helped' => 0, 'same' => 0, 'worse' => 0, 'unclear' => 50 ) )['finished'], 'unclear only: nothing finished' );
t( $eq( 1.0, insightweb_rec_track_for( array( 'helped' => 20, 'same' => 9, 'worse' => 0, 'unclear' => 5 ) )['factor'] ), '29 finished with unclear: factor 1.0' );

// The owner line: only when the factor is not 1; higher and lower; numbers through number_format_i18n.
t( 'Track record: 24 of 30 checks for this rule helped, so it ranks 12% higher.' === insightweb_rec_track_text( 1.12, 24, 30 ), 'line: the higher twin, as written' );
t( 'Track record: 6 of 30 checks for this rule helped, so it ranks 12% lower.' === insightweb_rec_track_text( 0.88, 6, 30 ), 'line: the lower twin, as written' );
t( '' === insightweb_rec_track_text( 1.0, 15, 30 ), 'line: none when the factor is 1' );

// Ordering at read time. Rows: type, state, place, priority.
$row = static fn( string $id, string $type, $priority, string $place = 'ranked' ) => array( 'id' => $id, 'type' => $type, 'state' => 'open', 'place' => $place, 'priority' => $priority );
$ids = static fn( array $rows ) => array_map( static fn( $r ) => $r['id'], $rows );

// No factors: the order given is the order returned, exactly (today's order).
$base = array( $row( 'b', 'low-ctr', 110 ), $row( 'a', 'striking', 100 ), $row( 'n', 'gap', null ) );
t( array( 'b', 'a', 'n' ) === $ids( insightweb_rec_view_open_rows( $base ) ), 'order: no track record, the stored order is kept exactly' );
t( array( 'b', 'a', 'n' ) === $ids( insightweb_rec_view_open_rows( $base, array() ) ), 'order: an empty factor map changes nothing' );

// A factor of 1.2 on striking lifts it above low-ctr: 100 x 1.2 = 120 > 110.
t( array( 'a', 'b', 'n' ) === $ids( insightweb_rec_view_open_rows( $base, array( 'striking' => array( 'factor' => 1.2, 'helped' => 30, 'finished' => 30 ) ) ) ), 'order: a 1.2 factor moves the rule up' );

// Ties keep their existing order: equal effective priority keeps the stored sequence.
$tie = array( $row( 'y', 'striking', 100 ), $row( 'x', 'low-ctr', 100 ) );
t( array( 'y', 'x' ) === $ids( insightweb_rec_view_open_rows( $tie ) ), 'ties: equal priority keeps the stored order (no factor)' );
t( array( 'y', 'x' ) === $ids( insightweb_rec_view_open_rows( $tie, array( 'striking' => array( 'factor' => 1.2, 'helped' => 30, 'finished' => 30 ), 'low-ctr' => array( 'factor' => 1.2, 'helped' => 30, 'finished' => 30 ) ) ) ), 'ties: same factor for both keeps the stored order' );

// Fix first and investigate are never reordered by the factor; ranked with no priority stays last.
$mixed = array( $row( 'f', 'duplicate', null, 'fix_first' ), $row( 'r', 'striking', 100 ), $row( 'v', 'low-ctr', 90 ), $row( 'i', 'striking', null, 'investigate' ) );
t( array( 'f', 'v', 'r', 'i' ) === $ids( insightweb_rec_view_open_rows( $mixed, array( 'low-ctr' => array( 'factor' => 1.2, 'helped' => 30, 'finished' => 30 ) ) ) ), 'places: fix first and investigate keep their place; the factor reorders only ranked' );
$nullp = array( $row( 'z', 'low-ctr', null ), $row( 'k', 'striking', 100 ) );
t( array( 'k', 'z' ) === $ids( insightweb_rec_view_open_rows( $nullp, array( 'low-ctr' => array( 'factor' => 1.2, 'helped' => 30, 'finished' => 30 ) ) ) ), 'ranked with no priority stays after the ranked items' );

// The row carries its track record for the owner line, only for rules with a factor.
$out = insightweb_rec_view_open_rows( $base, array( 'striking' => array( 'factor' => 1.12, 'helped' => 24, 'finished' => 30 ) ) );
$st  = array_values( array_filter( $out, static fn( $r ) => 'a' === $r['id'] ) )[0];
t( isset( $st['_track'] ) && 24 === $st['_track']['helped'], 'line data: the ranked row of a rule with a factor carries its counts' );
t( ! isset( array_values( array_filter( $out, static fn( $r ) => 'b' === $r['id'] ) )[0]['_track'] ), 'line data: a rule without a factor carries none' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
