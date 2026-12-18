<?php
/**
 * MailWeb → Inbox (admin.php?page=mailweb): the page, and the list drawn by WordPress with MailWeb's shared components
 * (admin/components.php): folders, search, paging, open a message. One message, a new message and a website form
 * message are drawn by includes/modules/inbox/inbox.php. Core markup, nonces, capability checks and escaping only.
 *
 * What the list does not have: bulk actions (open a message to archive, move or delete it).
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** MailWeb → Inbox: the list, or one message, a new message or a website form message. */
function mailweb_page_inbox() {
	if ( ! current_user_can( MAILWEB_CAP ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
	}
	$s    = mailweb_view_state();
	$view = mailweb_inbox_view( $s );
	if ( '' === $view ) {
		mailweb_section_inbox_list( $s ); // the list, below
		return;
	}
	mailweb_screen_open( 'inbox', 'compose' === $view ? __( 'New message', 'mailweb' ) : __( 'Message', 'mailweb' ) );
	if ( 'compose' === $view ) {
		mailweb_section_inbox_compose( $s, sanitize_key( wp_unslash( $_GET['compose'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which view to show; mailweb_inbox_view() set compose
	} elseif ( 'item' === $view ) {
		mailweb_section_inbox_form_message( $s );
	} else {
		mailweb_section_inbox_message( $s );
	}
	mailweb_screen_close();
}

/** The URL of one list view. */
function mailweb_inbox_url( array $args = array() ): string {
	return add_query_arg( array_merge( array( 'page' => 'mailweb' ), $args ), admin_url( 'admin.php' ) );
}

/**
 * The Inbox list: folder choice, mailbox choice, search, the page of messages and paging, in the shared table toolbar.
 *
 * @param array $s The state (mailweb_view_state()).
 */
function mailweb_section_inbox_list( array $s ): void {
	mailweb_screen_open( 'inbox' );
	$boxes = mailweb_all_boxes();
	if ( ! $boxes ) {
		$st = function_exists( 'mailweb_provider_state' ) ? mailweb_provider_state() : array( 'configured' => false, 'message' => '' );
		if ( ! $st['configured'] ) {
			echo mailweb_state( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
				'disconnected',
				__( 'Not connected', 'mailweb' ),
				(string) $st['message'],
				current_user_can( 'manage_options' ) ? mailweb_btn( __( 'Mail provider settings', 'mailweb' ), 'plug', array( 'href' => mailweb_provider_url(), 'variant' => 'primary', 'size' => 'sm' ) ) : ''
			);
		} else {
			echo mailweb_state( 'empty', __( 'No mailbox found yet', 'mailweb' ), __( 'The provider is set up but reported no mailbox.', 'mailweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		mailweb_screen_close();
		return;
	}
	if ( function_exists( 'mailweb_notice' ) ) {
		mailweb_notice();
	}
	$s['per'] = mailweb_per_page_arg( MAILWEB_PER_PAGE );

	echo '<div class="mailweb-actions">' . mailweb_btn( __( 'New message', 'mailweb' ), 'mail', array( 'href' => mailweb_inbox_url( array( 'compose' => 'new' ) ), 'variant' => 'primary' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	$links = array();
	foreach ( mailweb_roles() as $role => $r ) {
		$links[] = array( mailweb_inbox_url( array( 'box' => $s['box'], 'folder' => $role ) ), $r[0], $role === $s['folder'], mailweb_role_unread( $role, $s['box'] ) );
	}
	if ( mailweb_forms() ) {
		$links[] = array( mailweb_inbox_url( array( 'folder' => MAILWEB_FORMS ) ), (string) mailweb_forms()['label'], MAILWEB_FORMS === $s['folder'], (int) mailweb_forms_unread() );
	}
	echo '<h2 class="screen-reader-text">' . esc_html__( 'Folders', 'mailweb' ) . '</h2><nav class="mailweb-pills mailweb-folders" aria-label="' . esc_attr__( 'Folders', 'mailweb' ) . '">';
	foreach ( $links as $l ) {
		echo '<a class="mailweb-pill mailweb-pill--choice' . ( $l[2] ? ' is-on' : '' ) . '" href="' . esc_url( $l[0] ) . '"' . ( $l[2] ? ' aria-current="page"' : '' ) . '>' . esc_html( $l[1] ) . ( $l[3] > 0 ? ' <span class="mailweb-pill mailweb-pill--count">' . esc_html( number_format_i18n( $l[3] ) ) . '<span class="screen-reader-text"> ' . esc_html__( 'unread', 'mailweb' ) . '</span></span>' : '' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</nav>';

	$res = mailweb_list_rows( $s );
	if ( ! empty( $res['failed'] ) ) {
		echo mailweb_state( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			'error',
			__( 'The mail server could not be reached', 'mailweb' ),
			__( 'Check the provider settings and the credentials, or the service may be down. Nothing was changed.', 'mailweb' ),
			mailweb_btn( __( 'Try again', 'mailweb' ), 'refresh', array( 'href' => add_query_arg( array() ), 'size' => 'sm' ) ) . ( current_user_can( 'manage_options' ) ? ' ' . mailweb_btn( __( 'Mail provider settings', 'mailweb' ), 'plug', array( 'href' => mailweb_provider_url(), 'size' => 'sm' ) ) : '' )
		);
	}
	$cells = array();
	foreach ( (array) $res['items'] as $m ) {
		$args = isset( $m['uid'] )
			? array( 'box' => $m['box'], 'folder' => $s['folder'], 'uid' => (int) $m['uid'], 'view' => $s['box'] )
			: array( 'folder' => MAILWEB_FORMS, 'item' => (int) $m['item'] );
		$subj   = '' !== $m['subject'] ? $m['subject'] : __( '(no subject)', 'mailweb' );
		$t      = (int) ( $m['ts'] ?? 0 );
		$status = mailweb_row_status( $m );
		$tone   = array( 'new' => array( 'info', 'mail' ), 'replied' => array( 'success', 'pen-line' ), 'forwarded' => array( 'neutral', 'arrow-right' ) )[ $status ] ?? array( 'neutral', 'view' );
		$cells[] = array(
			'from'    => ! empty( $m['unseen'] ) ? '<strong>' . esc_html( $m['from'] ) . '</strong>' : esc_html( $m['from'] ),
			'subject' => '<a href="' . esc_url( mailweb_inbox_url( $args ) ) . '">' . esc_html( $subj ) . '</a>' . ( ! empty( $m['files'] ) ? ' <span class="mailweb-meta">' . mailweb_icon( 'file' ) . '<span class="screen-reader-text">' . esc_html__( 'Has attachments', 'mailweb' ) . '</span></span>' : '' ) . ( ! empty( $m['unseen'] ) ? ' <span class="screen-reader-text">' . esc_html__( '(unread)', 'mailweb' ) . '</span>' : '' ),
			'status'  => mailweb_pill( $tone[0], mailweb_row_status_label( $status ), $tone[1], 'sm' ),
			'date'    => $t ? esc_html( wp_date( 'j M Y H:i', $t ) ) : '–',
		);
	}
	$total = (int) $res['total'];
	$mine  = array( 'box' => $s['box'] );
	$pick  = '<label class="mailweb-toolbar__per" for="mailweb-box">' . esc_html__( 'Mailbox', 'mailweb' ) . ' <select id="mailweb-box" name="box"><option value="all"' . selected( 'all', $s['box'], false ) . '>' . esc_html__( 'All mailboxes', 'mailweb' ) . '</option>';
	foreach ( $boxes as $k => $addr ) {
		$pick .= '<option value="' . esc_attr( $k ) . '"' . selected( $k, $s['box'], false ) . '>' . esc_html( $addr ) . '</option>';
	}
	$pick .= '</select></label>';

	if ( ! class_exists( 'WP_List_Table' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
	}
	require_once dirname( __DIR__ ) . '/tables/class-mailweb-simple-table.php';
	$empty = '' !== $s['q']
		? mailweb_state( 'empty', __( 'No messages match your search', 'mailweb' ), __( 'Try another word, or search all mailboxes.', 'mailweb' ), mailweb_btn( __( 'Clear filters', 'mailweb' ), 'x', array( 'href' => mailweb_inbox_url( array( 'folder' => $s['folder'] ) ), 'size' => 'sm' ) ) )
		: mailweb_state( 'empty', __( 'No messages here', 'mailweb' ), __( 'This folder is empty.', 'mailweb' ) );
	$table = new Mailweb_Simple_Table(
		'mailweb-native-list',
		array( 'from' => 'sent' === $s['folder'] ? __( 'To', 'mailweb' ) : __( 'From', 'mailweb' ), 'subject' => __( 'Subject', 'mailweb' ), 'status' => __( 'Status', 'mailweb' ), 'date' => __( 'Date', 'mailweb' ) ),
		$cells,
		array( 'primary' => 'subject', 'foot' => false, 'per_page' => (int) $s['per'], 'total' => min( $total, 100000 ), 'empty_state' => $empty, 'caption' => __( 'Messages', 'mailweb' ) )
	);
	$table->prepare_items();
	echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="mailweb"><input type="hidden" name="folder" value="' . esc_attr( $s['folder'] ) . '">';
	mailweb_table_toolbar( $table, __( 'Search messages', 'mailweb' ), 'mailweb-q', MAILWEB_FORMS === $s['folder'] ? array() : array_keys( $mine ), MAILWEB_FORMS === $s['folder'] ? '' : $pick );
	echo '</form>';
	mailweb_screen_close();
}
