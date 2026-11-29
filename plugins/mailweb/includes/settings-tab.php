<?php
/**
 * MailWeb → Settings. The main screen is native-screens.php; &sub=sending (Site sending, with the SMTP test email and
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
	return '<div class="mailweb-actions">' . mailweb_btn( __( 'All settings', 'mailweb' ), 'chevron-left', array( 'href' => mailweb_ui_url( 'settings' ), 'size' => 'sm' ) ) . '</div>';
}

/** MailWeb → Settings. */
function mailweb_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
	}
	$sub = sanitize_key( $_GET['sub'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'provider' === $sub ) {
		mailweb_screen_open( 'settings', __( 'Mail provider', 'mailweb' ) );
		echo mailweb_settings_back(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		mailweb_provider_screen();
		mailweb_screen_close();
		return;
	}
	if ( 'sending' !== $sub || ! function_exists( 'mailweb_smtp_screen' ) ) {
		mailweb_native_settings(); // the Settings screen (native-screens.php)
		return;
	}
	mailweb_screen_open( 'settings', __( 'Site sending', 'mailweb' ) );
	echo mailweb_settings_back(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	mailweb_smtp_screen();
	mailweb_screen_close();
}
