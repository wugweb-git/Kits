<?php
/**
 * B12 on the store (WordPress): the track record is read from the store, orders the open list at read time, and writes
 * nothing. A fixed seed inside this file: decided items in each state and their check rows.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It creates and writes the insightweb_rec_* tables and deletes its own seeded rows:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/rec-track-wp-test.php
 *
 * It proves: 30 finished checks of a rule move its open items by the factor; 29 change nothing; decided items keep their
 * state, decision and review date, and the counts of each are the same before and after; no row is added or changed.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
require_once $dir . 'includes/functions/rec-track.php';
require_once $dir . 'includes/functions/recommendation-log.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

insightweb_si_install();
insightweb_rec_ensure();
global $wpdb;
$ri = insightweb_rec_table( 'issues' );
$rh = insightweb_rec_table( 'history' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $rh ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $ri ) );

// The seed. Ranked, open: 30 striking items (24 helped, 6 worse once checked) at priority 100; 29 low-ctr items, all
// helped, at priority 110 (29 finished: no factor). Decided items, one per state, with their decisions.
$now = gmdate( 'Y-m-d H:i:s' );
$add = function ( string $id, string $type, string $state, string $place, $priority, string $decision = 'none', string $review = '', string $reason = '' ) use ( $wpdb, $ri, $now ) {
	$wpdb->insert(
		$ri,
		array(
			'id'            => $id,
			'type'          => $type,
			'target'        => 'seed/' . $id,
			'title'         => 'Seed ' . $id,
			'place'         => $place,
			'state'         => $state,
			'decision'      => $decision,
			'review_date'   => $review,
			'reason'        => $reason,
			'rule_id'       => $type,
			'priority'      => $priority,
			'impact'        => null === $priority ? null : 10.0,
			'confidence'    => 1.0,
			'state_at'      => $now,
			'created'       => $now,
		)
	);
};
$check = function ( string $id, string $result ) use ( $wpdb, $rh, $now ) {
	$wpdb->insert( $rh, array( 'issue_id' => $id, 'kind' => 'check', 'at' => $now, 'round_ref' => 0, 'result' => $result, 'note' => 'seed' ) );
};
for ( $i = 1; $i <= 30; $i++ ) {
	$id = sprintf( 's%011d', $i );
	$add( $id, 'striking', 'open', 'ranked', 100.0 );
	$check( $id, $i <= 24 ? 'helped' : 'worse' );
}
for ( $i = 1; $i <= 29; $i++ ) {
	$id = sprintf( 'l%011d', $i );
	$add( $id, 'low-ctr', 'open', 'ranked', 110.0 );
	$check( $id, 'helped' );
}
$add( 'dopen0000001', 'striking', 'open', 'ranked', 105.0 );
$add( 'ddone0000001', 'low-ctr', 'done', 'ranked', 90.0 );
$add( 'dheld0000001', 'low-ctr', 'deferred', 'ranked', 95.0, 'hold', '2027-02-01' );
$add( 'drej00000001', 'striking', 'rejected', 'ranked', 80.0, 'none', '', 'already-done' );
$add( 'dinv00000001', 'duplicate', 'open', 'investigate', null, 'investigate' );
$check( 'dheld0000001', 'unclear' );
$check( 'ddone0000001', 'unclear' ); // unclear: not a finished check, so low-ctr stays at 29

// Snapshot of everything the test must not change: every issue's state, decision, review date, reason and place, the
// history row count, and each state's count.
$snap = function () use ( $wpdb, $ri, $rh ) {
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, state, decision, review_date, reason, hold_reason, place, priority FROM %i ORDER BY id', $ri ), ARRAY_A );
	$by   = array();
	foreach ( $rows as $r ) {
		$by[ $r['state'] ] = ( $by[ $r['state'] ] ?? 0 ) + 1;
	}
	return array(
		'rows'    => md5( wp_json_encode( $rows ) ),
		'history' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $rh ) ),
		'states'  => $by,
	);
};
$ids = function ( array $views ) {
	return array_values( array_map( static fn( $v ) => $v['id'], $views ) );
};

$before = $snap();
$rows   = insightweb_rec_list( '', 'open' );
$stored = $ids( insightweb_rec_view_open_rows( $rows ) );

$counts = insightweb_rec_track_counts();
$map    = insightweb_rec_track_map( $counts );
$ok( 24 === (int) $counts['striking']['helped'] && 6 === (int) $counts['striking']['worse'], 'counts: striking has 24 helped and 6 worse' );
$ok( ! isset( $map['low-ctr'] ) && isset( $map['striking'] ), 'map: 29 finished low-ctr checks give no factor; striking has one' );
$ok( abs( $map['striking']['factor'] - 1.12 ) < 1e-9, 'map: striking at 24 of 30 helped has factor 1.12' );

$tracked = $ids( insightweb_rec_view_open_rows( $rows, $map ) );
// Expected: the open striking item at 105 (117.6), then the 30 striking items at 100 (112), then the 29 low-ctr at 110 (110).
$expect = array_merge( array( 'dopen0000001' ), array_map( fn( $i ) => sprintf( 's%011d', $i ), range( 1, 30 ) ), array_map( fn( $i ) => sprintf( 'l%011d', $i ), range( 1, 29 ) ), array( 'dinv00000001' ) ); // the investigate item comes last
$ok( $expect === $tracked, 'order: the track record moves the open list by Priority x factor, exactly' );
$ok( 'l00000000001' === $stored[0], 'order: without the map the low-ctr items come first, as stored' );
$ok( $stored === $ids( insightweb_rec_view_open_rows( $rows, array() ) ), 'order: no map gives today\'s order exactly' );

$after = $snap();
$ok( $before === $after, 'store: no row added or changed; decisions, review dates and states are the same before and after' );

// The decided items, one each: state and decision kept.
$one = function ( string $id ) use ( $wpdb, $ri ) {
	return $wpdb->get_row( $wpdb->prepare( 'SELECT state, decision, review_date, reason FROM %i WHERE id = %s', $ri, $id ), ARRAY_A );
};
$ok( 'done' === $one( 'ddone0000001' )['state'] && 'none' === $one( 'ddone0000001' )['decision'], 'decided: done stays done' );
$ok( 'deferred' === $one( 'dheld0000001' )['state'] && 'hold' === $one( 'dheld0000001' )['decision'] && '2027-02-01' === $one( 'dheld0000001' )['review_date'], 'decided: held keeps its decision and review date' );
$ok( 'rejected' === $one( 'drej00000001' )['state'] && 'already-done' === $one( 'drej00000001' )['reason'], 'decided: rejected keeps its reason' );
$ok( 'investigate' === $one( 'dinv00000001' )['decision'], 'decided: investigate keeps its decision' );

// Clean up the seed.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $rh ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $ri ) );

echo $fail ? "\n$fail failed\n" : "\nall ok\n";
