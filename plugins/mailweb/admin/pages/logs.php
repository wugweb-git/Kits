<?php
/**
 * MailWeb → Email Logs (admin.php?page=mailweb-logs): one line per email the site sent. What is logged and when is in
 * includes/modules/sending/mail-delivery.php; the log storage is in includes/integrations/fluentsmtp.php.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the Email Logs screen: one line per email, newest first, with the status WordPress reported, in the shared table
 * toolbar (search, status, rows per page, active filters, result count).
 */
function mailweb_page_logs(): void {
	if ( ! current_user_can( MAILWEB_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', 'mailweb' ), 403 );
	}
	$fb = mailweb_smtp_fallback_settings();
	mailweb_screen_open( 'logs' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result flag only, nothing is changed.
	if ( isset( $_GET['mailweb_resent'] ) ) {
		$ok = '1' === sanitize_text_field( wp_unslash( $_GET['mailweb_resent'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- needed here and bounded; see the surrounding code.
		wp_admin_notice(
			$ok ? esc_html__( 'Put back in the queue. It will be sent on the next queue run.', 'mailweb' ) : esc_html__( 'Not resent: that message is no longer waiting to be retried.', 'mailweb' ),
			array( 'type' => $ok ? 'success' : 'warning', 'additional_classes' => $ok ? array() : array( 'inline' ) )
		);
	}
	if ( ! mailweb_delivery_on( 'log_mail' ) ) {
		wp_admin_notice(
			esc_html__( 'The delivery log is off, so nothing new is recorded here.', 'mailweb' ) . ' <a href="' . esc_url( mailweb_settings_url( 'sending', array(), 'delivery' ) ) . '">' . esc_html__( 'Turn it on under Site sending → Delivery log, fallback and alerts', 'mailweb' ) . '</a>.',
			array( 'type' => 'info', 'additional_classes' => array( 'inline' ) )
		);
	}
	echo '<p class="mailweb-meta">' . mailweb_icon( 'refresh' ) . ' ' . esc_html( sprintf( /* translators: %s: fallback status */ __( 'Fallback SMTP: %s', 'mailweb' ), mailweb_fallback_active() ? $fb['host'] . ':' . $fb['port'] : __( 'not in use', 'mailweb' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="mailweb-meta">' . esc_html__( 'Accepted means the mail server took the message; it does not say the message reached the inbox. The text of an email is never logged here.', 'mailweb' ) . '</p>';

	$want = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only filter.
	$want = in_array( $want, array( 'sent', 'failed', 'fallback', 'queued' ), true ) ? $want : '';
	$q    = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only search.
	$tone = array( 'sent' => array( 'success', 'success' ), 'failed' => array( 'error', 'error' ), 'fallback' => array( 'warning', 'refresh' ), 'queued' => array( 'info', 'clock' ) );
	$cells = array();
	foreach ( mailweb_logs_list( 200 ) as $row ) {
		$st = (string) ( $row['status'] ?? '' );
		if ( '' !== $want && $want !== $st ) {
			continue;
		}
		if ( '' !== $q && false === stripos( implode( ' ', array( (string) ( $row['to'] ?? '' ), (string) ( $row['subject'] ?? '' ), (string) ( $row['error'] ?? '' ), (string) ( $row['provider'] ?? '' ) ) ), $q ) ) {
			continue;
		}
		$qid    = (int) ( $row['queue_id'] ?? 0 );
		$action = '';
		if ( $qid > 0 && current_user_can( 'manage_options' ) && mailweb_resend_allowed( mailweb_queue_row_status( $qid ) ) ) {
			$action = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mailweb-inline-form"><input type="hidden" name="action" value="mailweb_resend"><input type="hidden" name="queue_id" value="' . esc_attr( (string) $qid ) . '">' . wp_nonce_field( 'mailweb_resend_' . $qid, '_wpnonce', true, false ) . mailweb_btn( __( 'Resend', 'mailweb' ), 'refresh', array( 'type' => 'submit', 'size' => 'sm', 'aria_label' => sprintf( /* translators: %s: the email's subject. */ __( 'Resend: %s', 'mailweb' ), (string) ( $row['subject'] ?? '' ) ) ) ) . '</form>';
		}
		$t       = $tone[ $st ] ?? array( 'neutral', 'minus' );
		$cells[] = array(
			'at'       => esc_html( (string) ( $row['at'] ?? '' ) ),
			'to'       => esc_html( (string) ( $row['to'] ?? '' ) ),
			'subject'  => esc_html( (string) ( $row['subject'] ?? '' ) ),
			'status'   => mailweb_pill( $t[0], mailweb_log_status_label( $st ), $t[1], 'sm' ),
			'provider' => esc_html( (string) ( $row['provider'] ?? '' ) ),
			'error'    => esc_html( (string) ( $row['error'] ?? '' ) ),
			'action'   => $action,
		);
	}
	if ( ! class_exists( 'WP_List_Table' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
	}
	require_once dirname( __DIR__ ) . '/tables/class-mailweb-simple-table.php';
	$empty = '' !== $q || '' !== $want
		? mailweb_state( 'empty', __( 'No log entries match', 'mailweb' ), __( 'Try another word or another status.', 'mailweb' ), mailweb_btn( __( 'Clear filters', 'mailweb' ), 'x', array( 'href' => mailweb_ui_url( 'logs' ), 'size' => 'sm' ) ) )
		: mailweb_state( 'empty', __( 'No email log entries recorded yet', 'mailweb' ), mailweb_delivery_on( 'log_mail' ) ? __( 'Each email the site sends will appear here.', 'mailweb' ) : __( 'The delivery log is off. Turn it on to record each email.', 'mailweb' ), mailweb_delivery_on( 'log_mail' ) || ! current_user_can( 'manage_options' ) ? '' : mailweb_btn( __( 'Turn on the delivery log', 'mailweb' ), 'settings', array( 'href' => mailweb_settings_url( 'sending', array(), 'delivery' ), 'size' => 'sm' ) ) );
	$table = new Mailweb_Simple_Table(
		'mailweb-logs',
		array(
			'at'       => __( 'Time (UTC)', 'mailweb' ),
			'to'       => __( 'To', 'mailweb' ),
			'subject'  => __( 'Subject', 'mailweb' ),
			'status'   => __( 'Status', 'mailweb' ),
			'provider' => __( 'Sent through', 'mailweb' ),
			'error'    => __( 'Error', 'mailweb' ),
			'action'   => __( 'Action', 'mailweb' ),
		),
		$cells,
		array( 'primary' => 'subject', 'foot' => false, 'per_page' => mailweb_per_page_arg( 25 ), 'empty_state' => $empty, 'caption' => __( 'Emails the site sent', 'mailweb' ) )
	);
	$table->prepare_items();
	$pick = '<label class="mailweb-toolbar__per" for="mailweb-log-status">' . esc_html__( 'Status', 'mailweb' ) . ' <select id="mailweb-log-status" name="status"><option value="">' . esc_html__( 'All', 'mailweb' ) . '</option>';
	foreach ( array_keys( $tone ) as $k ) {
		$pick .= '<option value="' . esc_attr( $k ) . '"' . selected( $want, $k, false ) . '>' . esc_html( mailweb_log_status_label( $k ) ) . '</option>';
	}
	$pick .= '</select></label>';
	echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="mailweb-logs">';
	mailweb_table_toolbar( $table, __( 'Search the log', 'mailweb' ), 'mailweb-log-q', array( 'status' ), $pick );
	echo '</form>';
	mailweb_screen_close();
}
