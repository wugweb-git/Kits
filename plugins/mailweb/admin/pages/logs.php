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
	echo '<p class="mailweb-meta">' . esc_html__( 'Accepted means the mail server took the message; it does not say it reached the inbox. Fallback means the backup SMTP took it after the main one failed. Queued means MailWeb is holding it for the daily limit or a pause. The text of an email is never logged here.', 'mailweb' ) . '</p>';

	$want = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only filter.
	$want = in_array( $want, array( 'sent', 'failed', 'fallback', 'queued' ), true ) ? $want : '';
	$q    = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only search.
	$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only filter.
	$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only filter.
	$tone = array( 'sent' => array( 'success', 'success' ), 'failed' => array( 'error', 'error' ), 'fallback' => array( 'warning', 'refresh' ), 'queued' => array( 'info', 'clock' ) );
	$cells = array();
	foreach ( mailweb_logs_filter( mailweb_logs_list( 200 ), $want, $q, $from, $to ) as $row ) {
		$st = (string) ( $row['status'] ?? '' );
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
	$empty = '' !== $q || '' !== $want || '' !== $from || '' !== $to
		? mailweb_state( 'empty', __( 'No log entries match', 'mailweb' ), __( 'Try another word, status or dates.', 'mailweb' ), mailweb_btn( __( 'Clear filters', 'mailweb' ), 'x', array( 'href' => mailweb_ui_url( 'logs' ), 'size' => 'sm' ) ) )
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
	$pick .= '<label class="mailweb-toolbar__per" for="mailweb-log-from">' . esc_html__( 'From', 'mailweb' ) . ' <input type="date" id="mailweb-log-from" name="from" value="' . esc_attr( $from ) . '"></label>';
	$pick .= '<label class="mailweb-toolbar__per" for="mailweb-log-to">' . esc_html__( 'To', 'mailweb' ) . ' <input type="date" id="mailweb-log-to" name="to" value="' . esc_attr( $to ) . '"></label>';
	mailweb_enqueue_react( 'email-logs', 'mailweb-logs-ui' );
	wp_add_inline_script(
		'mailweb-logs-ui',
		'window.mailwebLogs = ' . wp_json_encode(
			array(
				'query'   => array( 'status' => $want, 's' => $q, 'from' => $from, 'to' => $to ),
				'perPage' => (int) $table->get_pagination_arg( 'per_page' ),
				'admin'   => current_user_can( 'manage_options' ),
				'status'  => array_map(
					fn( $k ) => array( 'label' => mailweb_log_status_label( $k ), 'tone' => $tone[ $k ][0], 'icon' => mailweb_icon( $tone[ $k ][1] ) ),
					array_combine( array_keys( $tone ), array_keys( $tone ) )
				),
			)
		) . ';',
		'before'
	);
	echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="mailweb-logs">';
	mailweb_table_toolbar( $table, __( 'Search the log', 'mailweb' ), 'mailweb-log-q', array( 'status', 'from', 'to' ), $pick, 'mailweb-logs-root' );
	echo '</form>';
	if ( $cells ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mailweb-inline-form"><input type="hidden" name="action" value="mailweb_logs_export"><input type="hidden" name="status" value="' . esc_attr( $want ) . '"><input type="hidden" name="s" value="' . esc_attr( $q ) . '"><input type="hidden" name="from" value="' . esc_attr( $from ) . '"><input type="hidden" name="to" value="' . esc_attr( $to ) . '">' . wp_nonce_field( 'mailweb_logs_export', '_wpnonce', true, false ) . mailweb_btn( __( 'Download as CSV', 'mailweb' ), 'download', array( 'type' => 'submit', 'size' => 'sm' ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	mailweb_screen_close();
}

/** Download the log, with the filters on screen, as a CSV file. Same capability as the screen; the file holds what the screen shows. */
add_action(
	'admin_post_mailweb_logs_export',
	function () {
		if ( ! current_user_can( MAILWEB_CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'mailweb' ), 403 );
		}
		check_admin_referer( 'mailweb_logs_export' );
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$status = in_array( $status, array( 'sent', 'failed', 'fallback', 'queued' ), true ) ? $status : '';
		$word   = isset( $_POST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['s'] ) ) ) : '';
		$from   = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to     = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		$csv    = mailweb_logs_csv(
			mailweb_logs_filter( mailweb_logs_list( 200 ), $status, $word, $from, $to ),
			array( __( 'Time (UTC)', 'mailweb' ), __( 'To', 'mailweb' ), __( 'Subject', 'mailweb' ), __( 'Status', 'mailweb' ), __( 'Sent through', 'mailweb' ), __( 'Error', 'mailweb' ) )
		);
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="mailweb-email-log-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF" . $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV download; every cell is quoted and formula-guarded in mailweb_csv_cell().
		exit;
	}
);
