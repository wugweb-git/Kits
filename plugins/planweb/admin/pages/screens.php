<?php
/**
 * PlanWeb's Dashboard, Entries, Skills and Settings screens, drawn with WordPress's own admin markup (the Calendar is in
 * admin/menu.php, the tab bar and the addresses in admin/tab-nav.php).
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/skills-page.php'; // the Skills tab

/**
 * Dashboard and Entries show what is coming up and the add form; Settings holds the calendar feed key and the scheduled
 * jobs; Skills describes what PlanWeb does (skills-page.php). Core markup only.
 *
 * @param string $screen 'dashboard', 'entries', 'skills' or 'settings'.
 */
function planweb_page_screen( string $screen ) {
	$labels = array(
		'dashboard' => __( 'Dashboard', 'planweb' ),
		'entries'   => __( 'Entries', 'planweb' ),
		'skills'    => __( 'Skills', 'planweb' ),
		'settings'  => __( 'Settings', 'planweb' ),
	);
	planweb_page_open( $screen, $labels[ $screen ] ?? '' );

	if ( 'skills' === $screen ) {
		planweb_skills_render();
		planweb_page_close();
		return;
	}

	if ( 'settings' === $screen ) {
		planweb_page_settings();
		planweb_page_close();
		return;
	}

	echo '<p class="planweb-help">' . esc_html__( 'Nothing on this calendar is posted to any social network: it is the team\'s plan.', 'planweb' ) . '</p>';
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
	echo planweb_h( 2, $title, 'entries' === $screen ? 'list' : 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( ! $entries ) {
		echo planweb_state( 'empty', __( 'Nothing here yet', 'planweb' ), __( 'Add an entry below.', 'planweb' ), planweb_btn( __( 'Add an entry', 'planweb' ), 'add', array( 'href' => '#planweb-form', 'variant' => 'primary' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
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
				'date'   => esc_html( planweb_date_label( $e['date'] ) . ( '' !== $e['time'] ? ' ' . $e['time'] : '' ) ) . '<span class="planweb-when">' . esc_html( planweb_when( $e['date'] ) ) . '</span>',
				'entry'  => '<a href="' . esc_url( $href ) . '">' . esc_html( $e['title'] ) . '</a>',
				'type'   => planweb_type_badge( $e['type'] ),
				'status' => planweb_status_badge( $e['status'] ),
				'edit'   => planweb_ibtn( 'pen-line', sprintf( /* translators: %s: entry title. */ __( 'Edit %s', 'planweb' ), $e['title'] ), array( 'href' => $href, 'variant' => 'outline', 'size' => 'sm' ) ),
			);
		}
		planweb_simple_table(
			'planweb-entries',
			array(
				'date'   => __( 'Date', 'planweb' ),
				'entry'  => __( 'Entry', 'planweb' ),
				'type'   => __( 'Type', 'planweb' ),
				'status' => __( 'Status', 'planweb' ),
				'edit'   => __( 'Edit', 'planweb' ),
			),
			$rows,
			array(
				'primary' => 'entry',
				'foot'    => false,
				'caption' => $title,
			)
		);
	}
	echo '<p class="planweb-actions">' . planweb_btn( __( 'Open the month calendar', 'planweb' ), 'calendar', array( 'href' => planweb_url( array( 'm' => wp_date( 'Y-m' ) ) ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	planweb_form( null, wp_date( 'Y-m' ) ); // Nonce, capability check and escaping are in the form and its admin-post handler.
	planweb_page_close();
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
	echo planweb_h( 2, __( 'Calendar feed', 'planweb' ), 'rss', 'planweb-feed' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="planweb-help">' . esc_html__( 'A read-only feed for Google Calendar, Apple Calendar or Outlook, with date, time, title, type, channels, status and link, never the note. Anyone with the address can read it, so keep it private. Nothing comes back from the calendar app and nothing is posted.', 'planweb' ) . '</p>';
	$payload = planweb_feed_payload();
	$form    = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="planweb_feed_key">' . wp_nonce_field( 'planweb_feed_key', '_wpnonce', true, false );
	$form   .= '<p class="planweb-actions">' . planweb_btn( $payload['on'] ? __( 'Make a new key', 'planweb' ) : __( 'Turn the feed on', 'planweb' ), $payload['on'] ? 'key' : 'power', array( 'type' => 'submit', 'name' => 'feed', 'value' => 'new', 'variant' => $payload['on'] ? '' : 'primary', 'attrs' => $payload['on'] ? ' data-planweb-confirm="' . esc_attr__( 'Make a new key? The old feed address stops working.', 'planweb' ) . '"' : '' ) );
	if ( $payload['on'] ) {
		$form .= planweb_btn( __( 'Turn the feed off', 'planweb' ), 'power', array( 'type' => 'submit', 'name' => 'feed', 'value' => 'off', 'variant' => 'danger', 'attrs' => ' data-planweb-confirm="' . esc_attr__( 'Turn the feed off? Calendars subscribed to it stop updating.', 'planweb' ) . '"' ) );
	}
	$form .= '</p></form>';
	if ( $payload['on'] ) {
		echo '<div class="planweb-card"><p>' . planweb_pill( 'success', __( 'Feed on', 'planweb' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		foreach ( $payload['urls'] as $u ) {
			$id = 'planweb-feed-' . sanitize_key( substr( md5( $u['url'] ), 0, 8 ) );
			$in = '<input type="text" readonly class="planweb-feed-url" id="' . esc_attr( $id ) . '" value="' . esc_attr( $u['url'] ) . '"> ' . planweb_ibtn( 'duplicate', sprintf( /* translators: %s: the feed's name. */ __( 'Copy the address of %s', 'planweb' ), $u['label'] ), array( 'attrs' => ' data-planweb-copy="' . esc_attr( $u['url'] ) . '"', 'variant' => 'outline' ) );
			echo planweb_field( $id, (string) $u['label'], $in ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo $form . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		echo planweb_state( 'disconnected', __( 'The feed is off', 'planweb' ), __( 'There is no key, so no calendar can subscribe.', 'planweb' ), $form ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	planweb_jobs_panel( false, 'settings' );
	planweb_page_options();
	planweb_logos_section();
}

/** The two switches: the site schedule and "Delete this plugin's data" (core's options screen saves them). */
function planweb_page_options() {
	echo planweb_h( 2, __( 'Site schedule and data', 'planweb' ), 'database', 'planweb-options' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '"><div class="planweb-card">';
	settings_fields( 'planweb' );
	$site = '<input type="hidden" name="planweb_site_on" value=""><label class="planweb-check"><input type="checkbox" name="planweb_site_on" value="1"' . checked( planweb_site_on(), true, false ) . '> ' . esc_html__( 'Show published, scheduled and missed posts and FluentCRM newsletters beside the entries (read only; nothing is copied).', 'planweb' ) . '</label>';
	$del  = '<input type="hidden" name="planweb_delete_data_on_uninstall" value="0"><label class="planweb-check"><input type="checkbox" name="planweb_delete_data_on_uninstall" value="1"' . checked( planweb_delete_data_on(), true, false ) . '> ' . esc_html__( 'Delete PlanWeb\'s own settings when the plugin is deleted. Off: everything stays in the database.', 'planweb' ) . '</label>';
	echo planweb_field( '', __( 'Site schedule', 'planweb' ), $site ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo planweb_field( '', __( 'Delete this plugin\'s data', 'planweb' ), $del ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="planweb-actions">' . planweb_submit( __( 'Save changes', 'planweb' ), 'save', 'primary' ) . '</p></div></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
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
