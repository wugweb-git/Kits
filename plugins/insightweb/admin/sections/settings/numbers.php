<?php
/**
 * Settings → Numbers: the seven numbers as a plain form (admin-post insightweb_settings, in includes/settings/settings.php, checks the nonce and manage_options).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Settings: the numbers as a plain form (admin-post insightweb_settings, in settings.php, checks the nonce and manage_options). */
function insightweb_section_settings_numbers(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$saved = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- message only.
	if ( 'saved' === $saved || 'reset' === $saved ) {
		wp_admin_notice( esc_html( 'reset' === $saved ? __( 'Numbers set back to their defaults.', 'insightweb' ) : __( 'Numbers saved.', 'insightweb' ) ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	$have = insightweb_si_settings_saved();
	echo insightweb_h( 2, __( 'Numbers', 'insightweb' ), 'settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_settings">';
	wp_nonce_field( 'insightweb_settings' );
	echo '<div class="insightweb-card">';
	foreach ( insightweb_si_setting_fields() as $const => $f ) {
		$id = 'insightweb-' . strtolower( $const );
		echo insightweb_field( $id, (string) $f['label'], '<input type="number" min="0" step="1" id="' . esc_attr( $id ) . '" name="f[' . esc_attr( $const ) . ']" value="' . esc_attr( (string) ( $have[ $const ] ?? $f['default'] ) ) . '">', (string) $f['help'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div>';
	echo '<p class="insightweb-actions">' . insightweb_submit( __( 'Save numbers', 'insightweb' ), 'save', 'primary' ) . insightweb_submit( __( 'Restore defaults', 'insightweb' ), 'restore', '', 'reset' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}
