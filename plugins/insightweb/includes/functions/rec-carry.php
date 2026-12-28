<?php
/**
 * The carry-over from an "unknown" not-indexed item to the "intended" one for the same section (bug 12 follow-up).
 * Confirmed by owner (27 Dec 2026): carry rejected/deferred/done/checked and non-none owner decisions. Pure:
 * no WordPress calls, so the plain test runs it on its own (tests/bug-intended-carry-test.php). The store uses it once, when
 * it creates intended:<section> (includes/db/rec-store.php, insightweb_rec_upsert_issue()).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The owner states a carried item keeps. Closed states (no-longer-applies) are not carried; an owner decision is. */
const INSIGHTWEB_REC_CARRY_STATES = array( 'rejected', 'deferred', 'done', 'checked' );

/**
 * What the owner decided on an unknown item, to carry to the intended item of the same section (pure).
 *
 * Only unknown:<section> to intended:<section>, for the same section. An old row with an owner state (rejected, deferred,
 * done, checked) or with an owner decision (anything but none, such as monitor or hold) is carried: its state if it is an
 * owner state, else open; its decision; its reason, hold reason and review date; and its state date. An old row that was
 * open and undecided, or closed without a decision, carries nothing: the new item starts open, as before.
 *
 * @param string     $new_key The new item's group key (intended:<section>).
 * @param string     $old_key The old item's group key (unknown:<section>).
 * @param array|null $old     The old row (state, decision, reason, hold_reason, review_date, state_at), or null.
 * @return array|null The state to start with (state, decision, reason, hold_reason, review_date, state_at; state_at '' when
 *                    the state is open), or null when nothing carries.
 */
function insightweb_rec_carry_from_unknown( string $new_key, string $old_key, ?array $old ): ?array {
	if ( null === $old || 0 !== strpos( $new_key, 'intended:' ) || 0 !== strpos( $old_key, 'unknown:' ) ) {
		return null;
	}
	if ( substr( $new_key, strlen( 'intended:' ) ) !== substr( $old_key, strlen( 'unknown:' ) ) ) {
		return null; // another section
	}
	$state          = (string) ( $old['state'] ?? '' );
	$decision       = (string) ( $old['decision'] ?? 'none' );
	$owner_state    = in_array( $state, INSIGHTWEB_REC_CARRY_STATES, true );
	$owner_decision = '' !== $decision && 'none' !== $decision;
	if ( ! $owner_state && ! $owner_decision ) {
		return null;
	}
	return array(
		'state'       => $owner_state ? $state : 'open',
		'decision'    => $owner_decision ? $decision : 'none',
		'reason'      => (string) ( $old['reason'] ?? '' ),
		'hold_reason' => (string) ( $old['hold_reason'] ?? '' ),
		'review_date' => (string) ( $old['review_date'] ?? '' ),
		'state_at'    => $owner_state ? (string) ( $old['state_at'] ?? '' ) : '',
	);
}
