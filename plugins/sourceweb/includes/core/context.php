<?php
/**
 * Who may push items in, and whether anything may go live without a person.
 * Plain helpers; no screen. Loaded right after caps.php.
 *
 * - sourceweb_ingest_can(): the capability the worker routes (ingest, relevance, same story, relay, summaries,
 *   heartbeat, AI usage) need. It is manage_sourceweb (administrators and every role that can edit others' posts, so
 *   an Editor-level worker login keeps working); Authors and Contributors (edit_posts) no longer qualify. A site can
 *   change it with the `sourceweb_ingest_capability` filter. The workers that authenticate with an application
 *   password keep doing so: the routes that already required it still do.
 * - sourceweb_publish_allowed(): items arrive as Pending (or are held) unless this is on. Off by default. Turn it on in
 *   SourceWeb → Settings ("Publishing"), or with the `sourceweb_allow_publish` filter. A person can still approve an
 *   item in To review whatever this says.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The capability the worker routes need (default manage_sourceweb). */
function sourceweb_ingest_cap(): string {
	$cap = apply_filters( 'sourceweb_ingest_capability', defined( 'SOURCEWEB_CAP' ) ? SOURCEWEB_CAP : 'manage_options' );
	return is_string( $cap ) && '' !== $cap ? $cap : 'manage_options';
}

/** The current user may push items to the worker routes. Administrators and the dedicated sourceweb_worker capability always may. */
function sourceweb_ingest_can(): bool {
	return current_user_can( 'manage_options' ) || current_user_can( 'sourceweb_worker' ) || current_user_can( sourceweb_ingest_cap() );
}

/** Items that arrive may be published without a person (off unless the setting or the filter turns it on). */
function sourceweb_publish_allowed(): bool {
	return (bool) apply_filters( 'sourceweb_allow_publish', (bool) get_option( 'sourceweb_allow_publish', false ) );
}

// SourceWeb → Settings → Modes: one switch, off. A Settings API form (see sourceweb_section_settings_publishing()).
add_action(
	'init',
	function () {
		foreach ( array( 'sourceweb_allow_publish' ) as $name ) {
			register_setting(
				'sourceweb_src_modes',
				$name,
				array(
					'type'              => 'boolean',
					'default'           => false,
					'sanitize_callback' => 'rest_sanitize_boolean',
					'show_in_rest'      => false,
				)
			);
		}
	}
);

/** The switch, as a form for the Settings screen (administrators only; the caller checks). The caller prints the section's heading. */
function sourceweb_section_settings_publishing(): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	settings_fields( 'sourceweb_src_modes' );
	echo sourceweb_field( '', __( 'Publishing', 'sourceweb' ), sourceweb_check( 'sourceweb_allow_publish', __( 'Let items that pass the checks go live without a person', 'sourceweb' ), (bool) get_option( 'sourceweb_allow_publish', false ) ), __( 'Off: every item the workers send waits in To review as Pending. A person can still approve it there.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_actions( sourceweb_btn( __( 'Save', 'sourceweb' ), 'save', array( 'type' => 'submit', 'variant' => 'primary' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}
