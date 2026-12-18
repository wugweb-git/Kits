<?php
/**
 * The carry-over from an "unknown" not-indexed item to the "intended" one for the same section (bug 12 follow-up). When the
 * store creates intended:<section>, the owner's state on unknown:<section> (rejected, deferred or held, done, checked, or any
 * owner decision) is carried to it. Only unknown to intended, for the same section; anything else is refused (null).
 * The pure decision: includes/functions/rec-carry.php. The store part is tests/bug-intended-carry-wp-test.php.
 *
 * Usage: php plugins/insightweb/tests/bug-intended-carry-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
require dirname( __DIR__ ) . '/includes/functions/rec-carry.php';

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$base = array(
	'state'       => 'open',
	'decision'    => 'none',
	'reason'      => '',
	'hold_reason' => '',
	'review_date' => '',
	'state_at'    => '2026-12-10 09:00:00',
);
$old  = function ( array $over ) use ( $base ) {
	return array_merge( $base, $over );
};

// 1. Rejected as already-done: the state and its reason are carried.
$r = insightweb_rec_carry_from_unknown( 'intended:thank-you', 'unknown:thank-you', $old( array( 'state' => 'rejected', 'reason' => 'already-done' ) ) );
$t( is_array( $r ) && 'rejected' === $r['state'] && 'already-done' === $r['reason'] && 'none' === $r['decision'], 'rejected as already-done is carried with its reason' );

// 2. Deferred and held: the decision, the hold reason and the review date are carried.
$r = insightweb_rec_carry_from_unknown( 'intended:nx-held', 'unknown:nx-held', $old( array( 'state' => 'deferred', 'decision' => 'hold', 'hold_reason' => 'Noindex on purpose', 'review_date' => '2027-02-01' ) ) );
$t( is_array( $r ) && 'deferred' === $r['state'] && 'hold' === $r['decision'] && 'Noindex on purpose' === $r['hold_reason'] && '2027-02-01' === $r['review_date'], 'held with a reason and a review date is carried' );

// 3. Done: the state is carried and the state date is the old one.
$r = insightweb_rec_carry_from_unknown( 'intended:nx-done', 'unknown:nx-done', $old( array( 'state' => 'done' ) ) );
$t( is_array( $r ) && 'done' === $r['state'] && '2026-12-10 09:00:00' === $r['state_at'], 'done is carried, with the date of the old state' );

// 4. Checked is a done state too.
$r = insightweb_rec_carry_from_unknown( 'intended:nx-checked', 'unknown:nx-checked', $old( array( 'state' => 'checked' ) ) );
$t( is_array( $r ) && 'checked' === $r['state'], 'checked is carried as checked' );

// 5. Open with an owner decision (monitor): the decision and its review date are carried, the state stays open.
$r = insightweb_rec_carry_from_unknown( 'intended:nx-mon', 'unknown:nx-mon', $old( array( 'state' => 'open', 'decision' => 'monitor', 'review_date' => '2027-01-15' ) ) );
$t( is_array( $r ) && 'open' === $r['state'] && 'monitor' === $r['decision'] && '2027-01-15' === $r['review_date'], 'an open item with a monitor decision carries the decision, state stays open' );

// 6. No longer applies with an owner decision: the decision carries, the closed state does not.
$r = insightweb_rec_carry_from_unknown( 'intended:nx-old', 'unknown:nx-old', $old( array( 'state' => 'no-longer-applies', 'decision' => 'monitor' ) ) );
$t( is_array( $r ) && 'open' === $r['state'] && 'monitor' === $r['decision'], 'no-longer-applies is not carried as a state; an owner decision still is' );

// 7. Open and undecided: nothing carried (today's behaviour: the old row closes, the new item is open).
$t( null === insightweb_rec_carry_from_unknown( 'intended:nx-open', 'unknown:nx-open', $old( array() ) ), 'open and undecided: nothing is carried' );

// 8. No longer applies and undecided: nothing carried.
$t( null === insightweb_rec_carry_from_unknown( 'intended:nx-gone', 'unknown:nx-gone', $old( array( 'state' => 'no-longer-applies' ) ) ), 'no-longer-applies and undecided: nothing is carried' );

// 9. Rejected with decision none: carried (the owner state is enough).
$r = insightweb_rec_carry_from_unknown( 'intended:nx-rej', 'unknown:nx-rej', $old( array( 'state' => 'rejected', 'decision' => 'none', 'reason' => 'not-relevant' ) ) );
$t( is_array( $r ) && 'rejected' === $r['state'] && 'not-relevant' === $r['reason'], 'rejected with no decision is carried' );

// 10. No old row: nothing carried.
$t( null === insightweb_rec_carry_from_unknown( 'intended:x', 'unknown:x', null ), 'no old row: nothing is carried' );

// 11. Only unknown to intended: the other class pairs and the other directions are refused.
$owned = $old( array( 'state' => 'rejected', 'reason' => 'already-done' ) );
$t( null === insightweb_rec_carry_from_unknown( 'unknown:x', 'intended:x', $owned ), 'intended to unknown is refused' );
$t( null === insightweb_rec_carry_from_unknown( 'intended:x', 'google_choice:x', $owned ), 'google_choice to intended is refused' );
$t( null === insightweb_rec_carry_from_unknown( 'intended:x', 'other:x', $owned ), 'other to intended is refused' );
$t( null === insightweb_rec_carry_from_unknown( 'google_choice:x', 'unknown:x', $owned ), 'unknown to google_choice is refused' );

// 12. The same section only: a different section is refused.
$t( null === insightweb_rec_carry_from_unknown( 'intended:news', 'unknown:blog', $owned ), 'a different section is refused' );

// 13. A section name that contains the other class name is still matched on the whole section.
$r = insightweb_rec_carry_from_unknown( 'intended:unknown', 'unknown:unknown', $owned );
$t( is_array( $r ) && 'rejected' === $r['state'], 'a section called "unknown" is matched on its name only' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
