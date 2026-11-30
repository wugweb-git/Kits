<?php
/**
 * MailWeb's screens, drawn by WordPress itself with MailWeb's shared components (admin/views/components.php): the
 * Dashboard (the status table), the Inbox list (folders, search, paging, open a message) and Settings (Mail API token,
 * mailboxes, default From, aliases, and the way to Site sending and the mail provider). Core markup, nonces,
 * capability checks and escaping only.
 *
 * What these screens do not have: bulk actions in the list (open a message to archive, move or delete it),
 * the Profiles editor (names, signatures, pictures) and the FluentCRM feed switches.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/skills-page.php'; // the Skills tab

/** The Dashboard: the figures kept by the hourly job, the mailboxes and the status table (no mailbox call is made). */
function mailweb_native_dashboard(): void {
	mailweb_screen_open( 'dashboard' );
	if ( function_exists( 'mailweb_defer_to_external_smtp' ) && mailweb_defer_to_external_smtp() ) {
		$other = function_exists( 'mailweb_external_smtp_plugin' ) ? mailweb_external_smtp_plugin() : '';
		wp_admin_notice(
			esc_html(
				'' !== $other
					/* translators: %s: name of the other SMTP plugin. */
					? sprintf( __( '%s sends this site\'s email, so MailWeb is not changing the From address, limiting or queuing it.', 'mailweb' ), $other )
					: __( 'Another plugin sends this site\'s email, so MailWeb is not changing the From address, limiting or queuing it.', 'mailweb' )
			),
			array( 'type' => 'info', 'additional_classes' => array( 'inline' ) )
		);
	}
	if ( function_exists( 'mailweb_home_body' ) ) {
		mailweb_home_body();
	}
	mailweb_screen_close();
}

/** The URL of one list view. */
function mailweb_native_list_url( array $args = array() ): string {
	return add_query_arg( array_merge( array( 'page' => 'mailweb' ), $args ), admin_url( 'admin.php' ) );
}

/**
 * The Inbox list: folder choice, mailbox choice, search, the page of messages and paging, in the shared table toolbar.
 *
 * @param array $s The state (mailweb_view_state()).
 */
function mailweb_native_inbox( array $s ): void {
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

	echo '<div class="mailweb-actions">' . mailweb_btn( __( 'New message', 'mailweb' ), 'mail', array( 'href' => mailweb_native_list_url( array( 'compose' => 'new' ) ), 'variant' => 'primary' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	$links = array();
	foreach ( mailweb_roles() as $role => $r ) {
		$links[] = array( mailweb_native_list_url( array( 'box' => $s['box'], 'folder' => $role ) ), $r[0], $role === $s['folder'], mailweb_role_unread( $role, $s['box'] ) );
	}
	if ( mailweb_forms() ) {
		$links[] = array( mailweb_native_list_url( array( 'folder' => MAILWEB_FORMS ) ), (string) mailweb_forms()['label'], MAILWEB_FORMS === $s['folder'], (int) mailweb_forms_unread() );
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
			'subject' => '<a href="' . esc_url( mailweb_native_list_url( $args ) ) . '">' . esc_html( $subj ) . '</a>' . ( ! empty( $m['files'] ) ? ' <span class="mailweb-meta">' . mailweb_icon( 'file' ) . '<span class="screen-reader-text">' . esc_html__( 'Has attachments', 'mailweb' ) . '</span></span>' : '' ) . ( ! empty( $m['unseen'] ) ? ' <span class="screen-reader-text">' . esc_html__( '(unread)', 'mailweb' ) . '</span>' : '' ),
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
		? mailweb_state( 'empty', __( 'No messages match your search', 'mailweb' ), __( 'Try another word, or search all mailboxes.', 'mailweb' ), mailweb_btn( __( 'Clear filters', 'mailweb' ), 'x', array( 'href' => mailweb_native_list_url( array( 'folder' => $s['folder'] ) ), 'size' => 'sm' ) ) )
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

/** The Settings screen: where mail is read, the Mail API token, the mailboxes, the default From, the aliases and the logos. */
function mailweb_native_settings(): void {
	mailweb_screen_open( 'settings', __( 'Settings', 'mailweb' ) );
	$note = sanitize_key( wp_unslash( $_GET['mailweb_saved'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice after the nonced save
	if ( '1' === $note ) {
		wp_admin_notice( esc_html__( 'Saved.', 'mailweb' ), array( 'type' => 'success' ) );
	}
	$boxes   = mailweb_all_boxes();
	$set     = mailweb_box_settings();
	$fixed   = mailweb_setting_fixed( 'api_token' );
	$has     = '' !== mailweb_setting( 'api_token' );
	$default = (string) get_option( 'mailweb_default_from', '' );
	$st      = mailweb_provider_state();
	$smtp    = function_exists( 'mailweb_smtp_settings' ) ? mailweb_smtp_settings() : array( 'pass' => '', 'host' => '', 'user' => '' );
	$sending = '' !== (string) ( $smtp['pass'] ?? '' );

	// Connections: where mail is read and where the site's email leaves from, one row each.
	$rows  = mailweb_row(
		mailweb_brand_chip( 'hostinger' === $st['kind'] ? 'hostinger' : ( 'imap' === $st['kind'] ? 'imap' : 'provider' ), (string) $st['label'] ),
		__( 'Mail provider', 'mailweb' ),
		/* translators: %s: provider name. */
		sprintf( __( 'Where MailWeb reads and files your mail: %s.', 'mailweb' ), (string) $st['label'] ),
		$st['configured'] ? mailweb_pill( 'success', __( 'Connected', 'mailweb' ), 'plug' ) : mailweb_pill( 'warning', __( 'Not connected', 'mailweb' ), 'unplug' ),
		mailweb_btn( __( 'Change provider', 'mailweb' ), 'settings', array( 'href' => mailweb_provider_url(), 'size' => 'sm' ) )
	);
	$rows .= mailweb_row(
		mailweb_brand_chip( function_exists( 'mailweb_smtp_preset_for' ) ? ( mailweb_smtp_preset_for( (string) ( $smtp['host'] ?? '' ), (int) ( $smtp['port'] ?? 0 ) ) ?: 'smtp' ) : 'smtp', __( 'Site sending', 'mailweb' ) ),
		__( 'Site sending', 'mailweb' ),
		__( 'The SMTP mailbox, the daily limit, the queue, the delivery log and alerts.', 'mailweb' ),
		$sending ? mailweb_pill( 'success', __( 'Sending through a mailbox', 'mailweb' ), 'mail' ) : mailweb_pill( 'neutral', __( 'Using the server default', 'mailweb' ), 'minus' ),
		mailweb_btn( __( 'Open Site sending', 'mailweb' ), 'arrow-right', array( 'href' => mailweb_settings_url( 'sending' ), 'size' => 'sm' ) )
	);
	echo mailweb_section( __( 'Connections', 'mailweb' ), 'plug', '<ul class="mailweb-rows">' . $rows . '</ul>', 'mailweb-connections' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	echo '<form method="post" class="mailweb-native-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mailweb_native_settings' );
	echo '<input type="hidden" name="action" value="mailweb_native_settings">';

	// Mail API token.
	if ( $fixed ) {
		$token_html = '<span class="mailweb-hint">' . mailweb_icon( 'lock' ) . ' ' . esc_html__( 'Set in wp-config.php or the server environment (MAILWEB_API_TOKEN).', 'mailweb' ) . '</span>';
		$token      = mailweb_field( '', __( 'Mail API token', 'mailweb' ), $token_html );
	} else {
		$token = mailweb_field(
			'mailweb-token',
			__( 'Mail API token', 'mailweb' ),
			'<input type="password" id="mailweb-token" name="api_token" value="" autocomplete="new-password" aria-describedby="mailweb-token-hint" placeholder="' . esc_attr( $has ? __( 'Saved (leave empty to keep it)', 'mailweb' ) : '' ) . '">',
			__( 'Create it in hPanel for the domain\'s mailboxes. It is stored encrypted and never shown again.', 'mailweb' )
		);
	}
	echo mailweb_section( __( 'Mail API token', 'mailweb' ), 'key', '<div class="mailweb-card">' . $token . '</div>', 'mailweb-token-section' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	// Mailboxes: one compact row each, with the "send from it" choice.
	if ( $boxes ) {
		$list = '<ul class="mailweb-rows">';
		foreach ( $boxes as $k => $addr ) {
			$on    = ! isset( $set[ $k ]['send'] ) || $set[ $k ]['send'];
			$alias = function_exists( 'mailweb_aliases_of' ) ? mailweb_aliases_of( $addr ) : array();
			/* translators: %s: comma-separated list of the mailbox's alias addresses. */
			$desc  = $alias ? sprintf( __( 'Also receives mail for %s', 'mailweb' ), implode( ', ', $alias ) ) : __( 'Mailbox', 'mailweb' );
			$list .= mailweb_row(
				mailweb_brand_chip( $addr, $addr ),
				$addr,
				$desc,
				$on ? mailweb_pill( 'success', __( 'Can send', 'mailweb' ), 'mail', 'sm' ) : mailweb_pill( 'neutral', __( 'Read only', 'mailweb' ), 'eye', 'sm' ),
				mailweb_check( 'mailweb-send-' . $k, 'send[' . $k . ']', __( 'Send from it', 'mailweb' ), $on )
			);
		}
		$list .= '</ul>';
		$pick  = '<select id="mailweb-default-from" name="default_from"><option value="">' . esc_html__( 'First mailbox that may send', 'mailweb' ) . '</option>';
		foreach ( $boxes as $k => $addr ) {
			$pick .= '<option value="' . esc_attr( $k ) . '"' . selected( $k, $default, false ) . '>' . esc_html( $addr ) . '</option>';
		}
		$pick .= '</select>';
		echo mailweb_section( __( 'Mailboxes', 'mailweb' ), 'inbox', $list . '<div class="mailweb-card">' . mailweb_field( 'mailweb-default-from', __( 'Default From', 'mailweb' ), $pick, __( 'The mailbox a new message is sent from, until another is chosen.', 'mailweb' ) ) . '</div>', 'mailweb-mailboxes' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		echo mailweb_section( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			__( 'Mailboxes', 'mailweb' ),
			'inbox',
			mailweb_state( 'empty', __( 'No mailboxes yet', 'mailweb' ), $st['configured'] ? __( 'The provider reported no mailbox.', 'mailweb' ) : __( 'Mailboxes appear here once the provider is connected.', 'mailweb' ) ),
			'mailweb-mailboxes'
		);
	}

	// Aliases.
	$aliases = mailweb_field(
		'mailweb-aliases',
		__( 'Aliases', 'mailweb' ),
		'<textarea id="mailweb-aliases" name="aliases" rows="4" class="code" aria-describedby="mailweb-aliases-hint">' . esc_textarea( mailweb_aliases_text( mailweb_aliases() ) ) . '</textarea>',
		__( 'One per line: alias@example.com = mailbox@example.com. A copy of hPanel; aliases cannot be sent from.', 'mailweb' )
	);
	echo mailweb_section( __( 'Aliases', 'mailweb' ), 'link', '<div class="mailweb-card">' . $aliases . '</div>', 'addresses' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="mailweb-actions">' . mailweb_submit( __( 'Save settings', 'mailweb' ), 'save', 'primary' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	do_action( 'mailweb_settings_sections' ); // the logos (admin/settings-ui/logos.php)
	mailweb_screen_close();
}

/** Save the plain Settings form. Only what the form shows: the token (when typed), the mailboxes, default From, aliases. */
add_action(
	'admin_post_mailweb_native_settings',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mailweb_native_settings' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
		}
		$token = isset( $_POST['api_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_token'] ) ) ) : '';
		if ( '' !== $token && ! mailweb_setting_fixed( 'api_token' ) ) {
			mailweb_save_setting( 'api_token', $token );
			delete_transient( 'mailweb_box_ids_wait' );
			if ( function_exists( 'mailweb_box_ids' ) ) {
				mailweb_box_ids( true );
			}
		}
		$keys = array_keys( mailweb_all_boxes() );
		if ( $keys ) {
			$send = array();
			foreach ( (array) ( $_POST['send'] ?? array() ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- keys are matched against the known mailboxes below
				$send[ sanitize_key( (string) $k ) ] = 1;
			}
			update_option( 'mailweb_mailboxes', mailweb_mailboxes_clean( $send, $keys ), false );
			$from = sanitize_key( wp_unslash( $_POST['default_from'] ?? '' ) );
			update_option( 'mailweb_default_from', in_array( $from, $keys, true ) ? $from : '', false );
		}
		update_option( 'mailweb_aliases', mailweb_aliases_clean( sanitize_textarea_field( wp_unslash( $_POST['aliases'] ?? '' ) ) ), false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'mailweb-settings', 'mailweb_saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}
);
