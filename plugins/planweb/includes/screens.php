<?php
/**
 * PlanWeb's Dashboard, Entries and Settings screens, drawn with WordPress's own admin markup (the Calendar is in
 * admin.php, the tab bar and the addresses in planweb-ui.php).
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard and Entries show what is coming up and the add form; Settings holds the calendar feed key and the scheduled
 * jobs. Core markup only.
 *
 * @param string $screen 'dashboard', 'entries' or 'settings'.
 */
function planweb_page_screen( string $screen ) {
	echo '<div class="wrap planweb"><h1 class="wp-heading-inline">' . esc_html__( 'PlanWeb', 'planweb' ) . '</h1><hr class="wp-header-end">';
	planweb_ui_tab_bar( $screen );

	if ( 'settings' === $screen ) {
		planweb_page_settings();
		echo '</div>';
		return;
	}

	echo '<p class="description">' . esc_html__( 'Nothing on this calendar is posted to any social network: it is the team\'s plan.', 'planweb' ) . '</p>';
	$today = wp_date( 'Y-m-d' );
	if ( 'entries' === $screen ) {
		$from  = wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		$to    = wp_date( 'Y-m-d', time() + 365 * DAY_IN_SECONDS );
		$title = __( 'Entries (the last 30 days and the next year)', 'planweb' );
	} else {
		$from  = $today;
		$to    = wp_date( 'Y-m-d', time() + 60 * DAY_IN_SECONDS );
		$title = __( 'Coming up (next 60 days)', 'planweb' );
	}
	$entries = planweb_entries( $from, $to );
	echo '<h2>' . esc_html( $title ) . '</h2>';
	if ( ! $entries ) {
		echo '<p>' . esc_html__( 'Nothing here yet. Add an entry below.', 'planweb' ) . '</p>';
	} else {
		$rows = array();
		foreach ( $entries as $e ) {
			$href   = planweb_url(
				array(
					'm'    => substr( $e['date'], 0, 7 ),
					'edit' => $e['id'],
				)
			) . '#planweb-form';
			$rows[] = array(
				'date'   => esc_html( planweb_date_label( $e['date'] ) . ( '' !== $e['time'] ? ' ' . $e['time'] : '' ) ) . '<br><span class="description">' . esc_html( planweb_when( $e['date'] ) ) . '</span>',
				'entry'  => '<a href="' . esc_url( $href ) . '">' . esc_html( $e['title'] ) . '</a>',
				'type'   => planweb_type_badge( $e['type'] ),
				'status' => planweb_status_badge( $e['status'] ),
			);
		}
		planweb_simple_table(
			'planweb-entries',
			array(
				'date'   => __( 'Date', 'planweb' ),
				'entry'  => __( 'Entry', 'planweb' ),
				'type'   => __( 'Type', 'planweb' ),
				'status' => __( 'Status', 'planweb' ),
			),
			$rows,
			array(
				'primary' => 'entry',
				'foot'    => false,
				'caption' => $title,
			)
		);
	}
	echo '<p><a class="button" href="' . esc_url( planweb_url( array( 'm' => wp_date( 'Y-m' ) ) ) ) . '">' . esc_html__( 'Open the month calendar', 'planweb' ) . '</a></p>';
	planweb_form( null, wp_date( 'Y-m' ) ); // Nonce, capability check and escaping are in the form and its admin-post handler.
	echo '</div>';
}

/** Settings: the calendar feed key (administrators) and the scheduled jobs. */
function planweb_page_settings() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- messages only; the changes are nonce-checked admin-post.
	$done  = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
	$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
	// phpcs:enable
	$messages = array(
		'jobs'     => __( 'Scheduled jobs saved.', 'planweb' ),
		'feed-new' => __( 'New key made. The old feed address no longer works: subscribe again with the new one.', 'planweb' ),
		'feed-off' => __( 'The calendar feed is off. Calendars subscribed to it stop updating.', 'planweb' ),
	);
	if ( isset( $messages[ $done ] ) ) {
		wp_admin_notice( esc_html( $messages[ $done ] ), array( 'type' => 'success' ) );
	}
	if ( '' !== $error ) {
		wp_admin_notice( esc_html( $error ), array( 'type' => 'error' ) );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<h2 id="planweb-feed">' . esc_html__( 'Calendar feed', 'planweb' ) . '</h2>';
	echo '<p>' . esc_html__( 'A read-only feed for Google Calendar, Apple Calendar or Outlook, with date, time, title, type, channels, status and link, never the note. Anyone with the address can read it, so keep it private. Nothing comes back from the calendar app and nothing is posted.', 'planweb' ) . '</p>';
	$payload = planweb_feed_payload();
	if ( $payload['on'] ) {
		echo '<div class="planweb-scroll"><table class="widefat striped" role="presentation"><tbody>';
		foreach ( $payload['urls'] as $u ) {
			$id = 'planweb-feed-' . sanitize_key( substr( md5( $u['url'] ), 0, 8 ) );
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $u['label'] ) . '</label></th><td><input type="text" readonly class="large-text code" id="' . esc_attr( $id ) . '" value="' . esc_attr( $u['url'] ) . '"></td></tr>';
		}
		echo '</tbody></table></div>';
	} else {
		echo '<p>' . esc_html__( 'The feed is off: there is no key.', 'planweb' ) . '</p>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="planweb_feed_key">';
	wp_nonce_field( 'planweb_feed_key' );
	echo '<p><button class="button" name="feed" value="new">' . esc_html( $payload['on'] ? __( 'Make a new key', 'planweb' ) : __( 'Turn the feed on', 'planweb' ) ) . '</button>';
	if ( $payload['on'] ) {
		echo ' <button class="button" name="feed" value="off">' . esc_html__( 'Turn the feed off', 'planweb' ) . '</button>';
	}
	echo '</p></form>';
	planweb_jobs_panel( false, 'settings' );
	planweb_page_options();
}

/** The two switches: the site schedule and "Delete this plugin's data" (core's options screen saves them). */
function planweb_page_options() {
	echo '<h2 id="planweb-options">' . esc_html__( 'Site schedule and data', 'planweb' ) . '</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	settings_fields( 'planweb' );
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row">' . esc_html__( 'Site schedule', 'planweb' ) . '</th><td><input type="hidden" name="planweb_site_on" value=""><label><input type="checkbox" name="planweb_site_on" value="1"' . checked( planweb_site_on(), true, false ) . '> ' . esc_html__( 'Show published, scheduled and missed posts and FluentCRM newsletters beside the entries (read only; nothing is copied).', 'planweb' ) . '</label></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Delete this plugin\'s data', 'planweb' ) . '</th><td><input type="hidden" name="planweb_delete_data_on_uninstall" value="0"><label><input type="checkbox" name="planweb_delete_data_on_uninstall" value="1"' . checked( planweb_delete_data_on(), true, false ) . '> ' . esc_html__( 'Delete PlanWeb\'s own settings when the plugin is deleted. Off: everything stays in the database.', 'planweb' ) . '</label></td></tr>';
	echo '</tbody></table>';
	submit_button();
	echo '</form>';
}

add_action(
	'admin_post_planweb_feed_key',
	function () {
		if ( ! check_admin_referer( 'planweb_feed_key' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'planweb' ), 403 );
		}
		if ( isset( $_POST['feed'] ) && 'off' === sanitize_key( wp_unslash( $_POST['feed'] ) ) ) {
			delete_option( PLANWEB_FEED_KEY );
			$done = 'feed-off';
		} else {
			planweb_feed_new_key();
			$done = 'feed-new';
		}
		wp_safe_redirect( add_query_arg( 'done', $done, planweb_ui_url( 'settings' ) ) . '#planweb-feed' );
		exit;
	}
);
