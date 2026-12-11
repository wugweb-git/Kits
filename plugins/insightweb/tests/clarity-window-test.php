<?php
/**
 * Clarity's daily run (A14): the run is due at 00:10 on the site's clock; its figures are labelled with the day before;
 * a late run says when its window ended; and an on-time day is never replaced. The functions are taken from
 * includes/integrations/clarity.php and run on their own (no WordPress). The clock is passed in, so each case sets its own time.
 *
 * Usage: php plugins/insightweb/tests/clarity-window-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

function __( $s ) {
	return $s;
}

$src = file_get_contents( __DIR__ . '/../includes/integrations/clarity.php' );
foreach ( array( 'insightweb_si_clarity_next_slot', 'insightweb_si_clarity_window' ) as $fn ) {
	if ( ! preg_match( '/^function ' . $fn . '\(.*?^\}/ms', $src, $m ) ) {
		fwrite( STDERR, "FAIL: $fn not found\n" );
		exit( 1 );
	}
	eval( $m[0] ); // phpcs:ignore Squiz.PHP.Eval -- the function under test.
}
$fail = 0;
$ok   = function ( string $name, bool $cond ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
$site = new DateTimeZone( 'Europe/London' );
$at   = fn( string $t ) => new DateTimeImmutable( $t, $site );

// The first run is due at 00:10 on the site's clock.
$ok( 'slot: 08:00 gives 00:10 the next day', insightweb_si_clarity_next_slot( $at( '2026-12-11 08:00' ) ) === $at( '2026-12-12 00:10' )->getTimestamp() );
$ok( 'slot: 00:05 gives 00:10 the same day', insightweb_si_clarity_next_slot( $at( '2026-12-11 00:05' ) ) === $at( '2026-12-11 00:10' )->getTimestamp() );
$ok( 'slot: exactly 00:10 gives the next day', insightweb_si_clarity_next_slot( $at( '2026-12-11 00:10' ) ) === $at( '2026-12-12 00:10' )->getTimestamp() );
$ok( 'slot: 23:59 gives 00:10 the next day', insightweb_si_clarity_next_slot( $at( '2026-12-11 23:59' ) ) === $at( '2026-12-12 00:10' )->getTimestamp() );

// An on-time run (00:10, or up to an hour after it) is labelled with the day before, and stores that day.
$r = insightweb_si_clarity_window( '2026-12-11', $at( '2026-12-12 00:10' ), array() );
$ok( 'on time: stores the day when nothing is stored', true === $r['write'] );
$ok( 'on time: not late', false === $r['late'] );
$ok( 'on time: window ends 00:10', '00:10' === $r['end'] );
$ok( 'on time: 01:10 is still on time', false === insightweb_si_clarity_window( '2026-12-11', $at( '2026-12-12 01:10' ), array() )['late'] );

// A late run (a failed run retried at 03:10, or WP-Cron running late) says when its window ended.
$r = insightweb_si_clarity_window( '2026-12-11', $at( '2026-12-12 03:10' ), array() );
$ok( 'late: flagged late', true === $r['late'] );
$ok( 'late: window ends 03:10', '03:10' === $r['end'] );
$ok( 'late: fills a day with nothing stored', true === $r['write'] );
$ok( 'late: 01:11 is late', true === insightweb_si_clarity_window( '2026-12-11', $at( '2026-12-12 01:11' ), array() )['late'] );

// An on-time day is never replaced by a later run for the same day.
$stored = array(
	'd'    => '2026-12-11',
	'late' => false,
	'end'  => '00:10',
);
$ok( 'kept: a late retry does not overwrite an on-time day', false === insightweb_si_clarity_window( '2026-12-11', $at( '2026-12-12 09:30' ), $stored )['write'] );
$ok( 'kept: a second on-time run does not overwrite either', false === insightweb_si_clarity_window( '2026-12-11', $at( '2026-12-12 00:10' ), $stored )['write'] );

// A day stored by a late run may be filled again by a later late run; another day is always written.
$late_stored = array(
	'd'    => '2026-12-11',
	'late' => true,
	'end'  => '03:10',
);
$ok( 'late day: a later late run may replace it', true === insightweb_si_clarity_window( '2026-12-11', $at( '2026-12-12 09:30' ), $late_stored )['write'] );
$ok( 'other day: written even though an on-time day is stored', true === insightweb_si_clarity_window( '2026-12-12', $at( '2026-12-13 00:10' ), $stored )['write'] );

if ( $fail ) {
	exit( 1 );
}
echo "clarity window: all passed\n";
