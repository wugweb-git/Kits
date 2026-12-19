<?php
/**
 * The network pass of the uninstall: one delete cleans as many sites of a network as its time budget allows, then stops between two
 * sites with the progress saved, and the next delete carries on (uninstall.php explains the rules). Loaded only by uninstall.php and
 * by the tests (tests/uninstall-resume-test.php, tests/uninstall-resume-wp-test.php), which call its functions themselves.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_UNINSTALL_PROGRESS = 'insightweb_uninstall_progress'; // Site option: {user_wide, done}. Removed with the last site.
const INSIGHTWEB_UNINSTALL_BUDGET   = 20.0; // Seconds (wall clock) one delete may spend on sites before it stops between two of them.

/**
 * The ids of every site of the network, 100 to a page.
 *
 * @return int[]
 */
function insightweb_uninstall_site_ids(): array {
	$all  = array();
	$page = 0;
	do {
		$ids = array_map( 'intval', (array) get_sites( array( 'number' => 100, 'offset' => 100 * $page, 'fields' => 'ids', 'orderby' => 'id', 'order' => 'ASC' ) ) );
		$all = array_merge( $all, $ids );
		++$page;
	} while ( count( $ids ) === 100 );
	return $all;
}

/**
 * Cleans one site of the network, in its own context. A site that throws is logged and reported as not cleaned.
 *
 * @param bool      $user_wide Whether this delete also removes the user-wide settings (never on a network pass: see insightweb_uninstall_network()).
 * @param bool|null $switch    The site's "delete data" switch as it was decided for this site; null reads it now.
 * @return array{ok: bool, on: bool} ok: the site is clean; on: its switch was on.
 */
function insightweb_uninstall_one_site( int $site_id, bool $user_wide, ?callable $backup, ?bool $switch = null ): array {
	try {
		switch_to_blog( $site_id );
		try {
			$on = $switch ?? (bool) get_option( 'insightweb_delete_data', 0 );
			return array( 'ok' => insightweb_uninstall_site( $backup, $user_wide, $on ), 'on' => $on );
		} finally {
			restore_current_blog();
		}
	} catch ( Throwable $insightweb_error ) {
		error_log( 'InsightWeb uninstall: site ' . $site_id . ' was not cleaned: ' . $insightweb_error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		return array( 'ok' => false, 'on' => false );
	}
}

/**
 * Stops the delete with a message. WordPress does not delete the plugin's files while this file has not returned (core's
 * delete_plugins() removes a plugin only after uninstall.php has run), so the files and the progress option stay, the
 * plugin stays inactive and listed, and the next Delete carries on.
 *
 * On the Plugins screen the delete is an AJAX request, and its script reads the answer as JSON: plain text from wp_die() is
 * shown as "Deletion failed:" with that text, and the row stays on "Deleting...". So during AJAX the stop answers as core
 * does when a delete fails (slug, plugin, errorCode, errorMessage), and the row shows the sentence. Otherwise (the Delete
 * page, WP-CLI) it is a wp_die() with a back link.
 */
function insightweb_uninstall_stop( string $message ): void {
	if ( wp_doing_ajax() ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- core checked the delete nonce before it called delete_plugins().
		$plugin = isset( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : 'insightweb/insightweb.php';
		$slug   = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : 'insightweb';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		wp_send_json_error(
			array(
				'slug'         => $slug,
				'plugin'       => $plugin,
				'errorCode'    => 'insightweb_uninstall_stopped',
				'errorMessage' => $message,
			)
		);
		return;
	}
	wp_die( esc_html( $message ), esc_html__( 'InsightWeb', 'insightweb' ), array( 'back_link' => true ) );
}

/**
 * Cleans every site of the network. One delete does as many sites as fit in its time budget, then stops between two sites
 * (insightweb_uninstall_stop()) with the progress saved: which sites are done, and which of them had their "delete data"
 * switch on. The next delete carries on from there. A site cleaned by an earlier delete is cleaned again only if it has
 * InsightWeb data back (for example after a reactivation), and then with the switch it had. A site that could not be
 * cleaned keeps the plugin: the delete stops, and the next one tries it again. At least one site runs in every delete.
 *
 * The user-wide settings (the dashboard range, the hidden columns) go only when every site of the network was cleaned with
 * its switch on, as before. That is decided at the end, from the sites' switches as they were when each was cleaned, so a
 * site switched off between two deletes keeps its data and the user-wide settings stay with it.
 *
 * When every site is clean, the progress option is removed and the function returns; WordPress then deletes the plugin's files.
 *
 * @param array $opts Test seams: 'budget' (seconds), 'clock' (a callable returning seconds), 'backup' (see uninstall-backup.php).
 */
function insightweb_uninstall_network( array $opts = array() ): void {
	$clock = $opts['clock'] ?? static function (): float {
		return microtime( true );
	};
	$budget = isset( $opts['budget'] ) ? (float) $opts['budget'] : (float) apply_filters( 'insightweb_uninstall_budget', INSIGHTWEB_UNINSTALL_BUDGET );
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		$budget = INF; // A command-line run has no host time limit to stay under.
	}
	$backup = $opts['backup'] ?? null;
	$start  = (float) $clock();
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- where the host allows it.
	}

	$all   = insightweb_uninstall_site_ids();
	$state = get_site_option( INSIGHTWEB_UNINSTALL_PROGRESS, null );
	if ( ! is_array( $state ) ) {
		$state = array( 'done' => array(), 'on' => array() );
		update_site_option( INSIGHTWEB_UNINSTALL_PROGRESS, $state );
	}
	$done = array_values( array_map( 'intval', (array) ( $state['done'] ?? array() ) ) );
	$on   = array_values( array_map( 'intval', (array) ( $state['on'] ?? array() ) ) );

	$fails = array(); // Site id => deletes in a row that failed to clean it (cleared when it is cleaned).
	foreach ( (array) ( $state['fails'] ?? array() ) as $fail_id => $fail_n ) {
		$fails[ (int) $fail_id ] = (int) $fail_n;
	}
	$failed  = array();
	$ran     = 0;   // Sites run in this delete.
	$spent   = 0.0; // Seconds those sites took.
	$stopped = false;
	foreach ( $all as $site_id ) {
		$was_done = in_array( $site_id, $done, true );
		if ( $was_done ) {
			if ( ! insightweb_uninstall_site_has_leftovers( $site_id, in_array( $site_id, $on, true ) ) ) {
				continue; // Cleaned by an earlier delete, and nothing of ours has come back.
			}
		}
		if ( ( $fails[ $site_id ] ?? 0 ) >= 2 ) {
			// Failed on two deletes in a row. Skipped, so that a site which can never be cleaned does not keep the plugin for good:
			// its InsightWeb data stays where it is, and the error log names it.
			error_log( sprintf( 'InsightWeb uninstall: site %d was skipped after two failed deletes; its InsightWeb data is kept. Remove it by hand if needed.', $site_id ) );
			continue;
		}
		if ( $ran > 0 && ( (float) $clock() - $start ) + ( $spent / $ran ) >= $budget ) {
			$stopped = true; // The next site would take this delete past its budget.
			break;
		}
		$t0     = (float) $clock();
		// A site cleaned before keeps the switch it had then; a site not yet cleaned reads its switch now.
		$result = insightweb_uninstall_one_site( $site_id, false, $backup, $was_done ? in_array( $site_id, $on, true ) : null );
		$spent += (float) $clock() - $t0;
		++$ran;
		if ( $result['ok'] ) {
			if ( ! $was_done ) {
				$done[] = $site_id;
			}
			$on = array_values( array_diff( $on, array( $site_id ) ) );
			if ( $result['on'] ) {
				$on[] = $site_id;
			}
			unset( $fails[ $site_id ] );
		} else {
			$failed[]          = $site_id;
			$fails[ $site_id ] = ( $fails[ $site_id ] ?? 0 ) + 1;
		}
		// Saved after every site: a stop at any point loses at most the site in progress, and that one is run again.
		update_site_option( INSIGHTWEB_UNINSTALL_PROGRESS, array( 'done' => $done, 'on' => $on, 'fails' => $fails ) );
	}

	$total   = count( $all );
	$cleaned = count( array_intersect( $all, $done ) );
	if ( $stopped ) {
		insightweb_uninstall_stop(
			sprintf(
				/* translators: 1: sites cleaned so far, 2: sites in the network. */
				__( 'InsightWeb: data removed from %1$d of %2$d sites. The plugin files are kept until every site is cleaned. Delete InsightWeb again to continue.', 'insightweb' ),
				$cleaned,
				$total
			)
		);
		return;
	}
	if ( $failed ) {
		$message = sprintf(
			/* translators: 1: number of sites not cleaned, 2: their ids. */
			__( 'InsightWeb: %1$d site(s) could not be cleaned (ids %2$s). The plugin files are kept. Check the error log, then delete InsightWeb again to retry.', 'insightweb' ),
			count( $failed ),
			implode( ', ', $failed )
		);
		$twice = array_values( array_filter( $failed, fn( $id ) => ( $fails[ $id ] ?? 0 ) >= 2 ) );
		if ( $twice ) {
			$message .= ' ' . sprintf(
				/* translators: %s: the ids of the sites that failed on two deletes in a row. */
				__( 'Site(s) %s have now failed twice: deleting InsightWeb again removes the plugin and leaves their InsightWeb data in place, to be removed by hand.', 'insightweb' ),
				implode( ', ', $twice )
			);
		}
		insightweb_uninstall_stop( $message );
		return;
	}
	if ( $all && array() === array_diff( $all, $on ) ) {
		insightweb_uninstall_user_wide_settings(); // Every site was cleaned with its switch on.
	}
	delete_site_option( INSIGHTWEB_UNINSTALL_PROGRESS ); // Every site is clean: the progress goes with the last one.
	wp_cache_flush(); // Once, after the last site: the object cache is shared by the network, and the deleted options may be in it.
}

/**
 * What WordPress runs for this file: the network pass, or the single site's clean-up.
 */
function insightweb_uninstall_main(): void {
	if ( function_exists( 'is_multisite' ) && is_multisite() ) {
		insightweb_uninstall_network();
		// The registry's cache is a network-wide transient (includes/registry-updates.php), so the per-site delete above does not reach it.
		delete_site_transient( 'insightweb_reg_registry' );
	} else {
		insightweb_uninstall_site( null, true ); // One site: its switch decides, and the function does nothing when the switch is off.
		wp_cache_flush(); // The deleted options may still be in the object cache.
	}
}

