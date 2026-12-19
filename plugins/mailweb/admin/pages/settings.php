<?php
/**
 * MailWeb → Settings. The main view (the mailboxes, mailweb_section_settings_mailboxes()) is below; &sub=sending (Site sending, with the SMTP test email and
 * "Send queued emails now") and &sub=provider are drawn here (smtp.php, mail-cap.php, imap-settings.php), under the same page
 * header as every other screen.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The way back from a Settings sub-screen. */
function mailweb_settings_back(): string {
	return '<div class="mailweb-actions">' . mailweb_btn( __( 'All settings', 'mailweb' ), 'arrow-left', array( 'href' => mailweb_ui_url( 'settings' ), 'size' => 'sm' ) ) . '</div>';
}

/** MailWeb → Settings. */
function mailweb_page_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
	}
	$sub = sanitize_key( $_GET['sub'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'provider' === $sub ) {
		mailweb_screen_open( 'settings', __( 'Mail provider', 'mailweb' ) );
		echo mailweb_settings_back(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		mailweb_section_settings_provider();
		mailweb_screen_close();
		return;
	}
	if ( 'logos' === $sub ) {
		mailweb_screen_open( 'settings', __( 'Logos', 'mailweb' ) );
		echo mailweb_settings_back(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		do_action( 'mailweb_settings_sections' ); // the logos (admin/sections/settings/logos.php)
		mailweb_screen_close();
		return;
	}
	if ( 'sending' !== $sub || ! function_exists( 'mailweb_section_settings_sending' ) ) {
		mailweb_section_settings_mailboxes(); // the main Settings view, below
		return;
	}
	mailweb_screen_open( 'settings', __( 'Site sending', 'mailweb' ) );
	echo mailweb_settings_back(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	mailweb_section_settings_sending();
	mailweb_screen_close();
}

/** The Settings screen: where mail is read, the Mail API token, the mailboxes, the default From and the aliases, with a link to the Logos screen. */
function mailweb_section_settings_mailboxes(): void {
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

	echo mailweb_section( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		__( 'Logos', 'mailweb' ),
		'image',
		'<ul class="mailweb-rows">' . mailweb_row( mailweb_icon( 'image' ), __( 'Provider and tool logos', 'mailweb' ), __( 'Choose the logo shown beside each provider or tool name.', 'mailweb' ), '', mailweb_btn( __( 'Open Logos', 'mailweb' ), 'arrow-right', array( 'href' => add_query_arg( array( 'page' => 'mailweb-settings', 'sub' => 'logos' ), admin_url( 'admin.php' ) ), 'size' => 'sm' ) ) ) . '</ul>',
		'mailweb-logos-link'
	);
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
