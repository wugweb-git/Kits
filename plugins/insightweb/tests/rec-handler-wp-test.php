<?php
/**
 * The Recommendations decision, state and link controls, posted through the real admin-post handler.
 *
 * Each case posts exactly the fields the footer and the row forms send (action, nonce, rec, do and view, and decision,
 * review, hold_reason, reason, what, kind and other), runs the handler registered on admin_post_insightweb_rec_act, and
 * reads the stored issue back. The handler ends with wp_safe_redirect() and exit(), so the test stops the redirect inside
 * the wp_redirect filter (an exception it catches) and reads rec_msg from the redirect. Nothing else is changed.
 *
 * The decision control used to be a select named decision, posting the same field with the same values through the same
 * handler, so the stored rows checked here are the rows that form stored.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It changes recommendation rows and links, so do not run it on a site with data you keep:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/rec-handler-wp-test.php
 * It needs the recommendation tables and a seeded store (a daily run) with at least twelve open items. It is not in
 * ci-suite.yml: the CI suite runs plain PHP only, and this file needs WordPress.
 *
 * @package insightweb
 */

if ( ! class_exists( 'RH_Redirect' ) ) {
	class RH_Redirect extends RuntimeException {}
}

$GLOBALS['rh_n']    = 0;
$GLOBALS['rh_fail'] = 0;

/**
 * Print one check.
 *
 * @param bool   $ok   Whether it passed.
 * @param string $what What it proves.
 */
function rh_chk( bool $ok, string $what ): void {
	++$GLOBALS['rh_n'];
	if ( ! $ok ) {
		++$GLOBALS['rh_fail'];
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
}

/**
 * Post fields to the real handler and return the query arguments of the redirect it sends.
 *
 * @param array $fields The form's fields, without the nonce (added here, as the form does).
 * @return array The redirect's query arguments (rec_msg, rec, view), or an empty array when it did not redirect.
 */
function rh_post( array $fields ): array {
	$fields['_wpnonce']        = wp_create_nonce( 'insightweb_rec_act' );
	$_POST                     = $fields;
	$_REQUEST                  = $fields;
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$location                  = '';
	$catch                     = static function ( $to ) use ( &$location ) {
		$location = (string) $to;
		throw new RH_Redirect( 'redirect' );
	};
	add_filter( 'wp_redirect', $catch, 1, 1 );
	try {
		do_action( 'admin_post_insightweb_rec_act' );
	} catch ( RH_Redirect $e ) {
		unset( $e );
	} finally {
		remove_filter( 'wp_redirect', $catch, 1 );
		$_POST    = array();
		$_REQUEST = array();
	}
	$args = array();
	parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $args );
	return $args;
}

/**
 * The stored issue row, or an empty array.
 *
 * @param string $id Issue id.
 * @return array
 */
function rh_row( string $id ): array {
	$row = insightweb_rec_issue( $id );
	return is_array( $row ) ? $row : array();
}

/**
 * Count the depends links from one issue to another.
 *
 * @param string $issue Dependant issue id.
 * @param string $other Prerequisite issue id.
 * @return int
 */
function rh_links( string $issue, string $other ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE kind = 'depends' AND issue_id = %s AND other_id = %s", insightweb_rec_table( 'links' ), $issue, $other ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

wp_set_current_user( 1 );
rh_chk( current_user_can( function_exists( 'insightweb_si_cap' ) ? insightweb_si_cap() : 'manage_options' ), 'the test user can use the recommendations controls' );
rh_chk( function_exists( 'insightweb_rec_ready' ) && insightweb_rec_ready(), 'the recommendation tables are ready' );

global $wpdb;
$open = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE state = %s ORDER BY id LIMIT 12', insightweb_rec_table( 'issues' ), 'open' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
rh_chk( count( $open ) >= 12, 'at least twelve open items to test on (found ' . count( $open ) . ')' );
if ( count( $open ) < 12 ) {
	echo "Stopped: seed the store first.\n";
	return;
}
list( $iAct, $iInv, $iMon, $iMonDef, $iHold, $iHoldBlank, $iNone, $iDone, $iRej, $iLinkA, $iLinkB ) = $open;
$today28 = gmdate( 'Y-m-d', time() + 28 * DAY_IN_SECONDS );

// Act and investigate: the decision is stored, the state stays open, no review date.
$r   = rh_post( array( 'do' => 'decide', 'rec' => $iAct, 'view' => 'open', 'decision' => 'act', 'review' => '', 'hold_reason' => '' ) );
$row = rh_row( $iAct );
rh_chk( 'decided' === ( $r['rec_msg'] ?? '' ) && 'act' === $row['decision'] && 'open' === $row['state'] && '' === (string) $row['review_date'], 'act: saved as decided, state open, no review date' );

$r   = rh_post( array( 'do' => 'decide', 'rec' => $iInv, 'view' => 'open', 'decision' => 'investigate', 'review' => '', 'hold_reason' => '' ) );
$row = rh_row( $iInv );
rh_chk( 'decided' === ( $r['rec_msg'] ?? '' ) && 'investigate' === $row['decision'] && 'open' === $row['state'], 'investigate: saved as decided, state open' );

// Monitor with a date, and monitor with no date: the date defaults to one window (28 days) from the decision.
$r   = rh_post( array( 'do' => 'decide', 'rec' => $iMon, 'view' => 'open', 'decision' => 'monitor', 'review' => '2030-06-01', 'hold_reason' => '' ) );
$row = rh_row( $iMon );
rh_chk( 'decided' === ( $r['rec_msg'] ?? '' ) && 'monitor' === $row['decision'] && '2030-06-01' === (string) $row['review_date'] && 'open' === $row['state'], 'monitor with a date: saved with that review date' );

$r   = rh_post( array( 'do' => 'decide', 'rec' => $iMonDef, 'view' => 'open', 'decision' => 'monitor', 'review' => '', 'hold_reason' => '' ) );
$row = rh_row( $iMonDef );
rh_chk( 'decided' === ( $r['rec_msg'] ?? '' ) && 'monitor' === $row['decision'] && $today28 === (string) $row['review_date'], 'monitor with no date: review date is 28 days from the decision' );

// Hold: refused without a reason (same message, nothing stored); saved with a reason, state deferred.
$before = rh_row( $iHoldBlank );
$r      = rh_post( array( 'do' => 'decide', 'rec' => $iHoldBlank, 'view' => 'open', 'decision' => 'hold', 'review' => '2030-07-01', 'hold_reason' => '   ' ) );
$after  = rh_row( $iHoldBlank );
$msg    = insightweb_rec_view_message( 'nohold' );
rh_chk( 'nohold' === ( $r['rec_msg'] ?? '' ), 'hold with no reason: the handler answers nohold' );
rh_chk( false !== strpos( (string) wp_json_encode( $msg ), 'Not saved: a hold needs a reason.' ), 'hold with no reason: the same message as before' );
rh_chk( $before['decision'] === $after['decision'] && $before['state'] === $after['state'] && $before['review_date'] === $after['review_date'], 'hold with no reason: nothing stored' );

$r   = rh_post( array( 'do' => 'decide', 'rec' => $iHold, 'view' => 'open', 'decision' => 'hold', 'review' => '2030-07-01', 'hold_reason' => 'Waiting on the vendor' ) );
$row = rh_row( $iHold );
rh_chk( 'held' === ( $r['rec_msg'] ?? '' ) && 'hold' === $row['decision'] && 'deferred' === $row['state'] && 'Waiting on the vendor' === $row['hold_reason'] && '2030-07-01' === (string) $row['review_date'], 'hold with a reason and date: held, state deferred, reason and date stored' );

// Clear decision: the decision goes back to none.
rh_post( array( 'do' => 'decide', 'rec' => $iNone, 'view' => 'open', 'decision' => 'act', 'review' => '', 'hold_reason' => '' ) );
$r   = rh_post( array( 'do' => 'decide', 'rec' => $iNone, 'view' => 'open', 'decision' => 'none', 'review' => '', 'hold_reason' => '' ) );
$row = rh_row( $iNone );
rh_chk( 'decided' === ( $r['rec_msg'] ?? '' ) && 'none' === $row['decision'] && 'open' === $row['state'], 'clear decision: stored as none, state open' );

// Done, reject, put back.
$r   = rh_post( array( 'do' => 'done', 'rec' => $iDone, 'view' => 'open', 'what' => 'Changed the title' ) );
$row = rh_row( $iDone );
rh_chk( 'done' === ( $r['rec_msg'] ?? '' ) && 'done' === $row['state'], 'done: the item is done' );

$reasons = array_keys( insightweb_rec_reasons() );
$r       = rh_post( array( 'do' => 'reject', 'rec' => $iRej, 'view' => 'open', 'reason' => $reasons[0] ) );
$row     = rh_row( $iRej );
rh_chk( 'rejected' === ( $r['rec_msg'] ?? '' ) && 'rejected' === $row['state'] && $reasons[0] === (string) $row['reason'], 'reject: rejected with the chosen reason stored' );

$r   = rh_post( array( 'do' => 'putback', 'rec' => $iRej, 'view' => 'rejected' ) );
$row = rh_row( $iRej );
rh_chk( 'open' === ( $r['rec_msg'] ?? '' ) && 'open' === $row['state'], 'put back: the rejected item is open again' );

// Link and unlink: the dependency row is written and removed.
$r = rh_post( array( 'do' => 'link', 'rec' => $iLinkA, 'view' => 'open', 'kind' => 'depends', 'other' => $iLinkB ) );
rh_chk( 'linked' === ( $r['rec_msg'] ?? '' ) && 1 === rh_links( $iLinkA, $iLinkB ), 'link: the item waits on the other item (one depends row)' );

$r = rh_post( array( 'do' => 'unlink', 'rec' => $iLinkA, 'view' => 'open', 'other' => $iLinkB ) );
rh_chk( 'unlinked' === ( $r['rec_msg'] ?? '' ) && 0 === rh_links( $iLinkA, $iLinkB ), 'unlink: the wait is removed' );

// The list the decision was made on (its kind and page) comes back in the redirect, so the swap draws the same list.
$r = rh_post( array( 'do' => 'decide', 'rec' => $iAct, 'view' => 'open', 'rec_group' => 'pages', 'rec_page' => '2', 'decision' => 'act', 'review' => '', 'hold_reason' => '' ) );
rh_chk( 'pages' === ( $r['rec_group'] ?? '' ) && '2' === ( $r['rec_page'] ?? '' ), 'a decision made on a kind and page returns to that kind and page (rec_group and rec_page in the redirect)' );

$r = rh_post( array( 'do' => 'decide', 'rec' => $iAct, 'view' => 'open', 'decision' => 'act', 'review' => '', 'hold_reason' => '' ) );
rh_chk( ! isset( $r['rec_group'] ) && ! isset( $r['rec_page'] ), 'a decision with no kind or page adds neither to the redirect' );

echo "\n" . ( $GLOBALS['rh_fail'] ? $GLOBALS['rh_fail'] . ' FAILED' : 'all ok' ) . ' (' . $GLOBALS['rh_n'] . " checks)\n";
