<?php
/**
 * The Settings tab (admin.php?page=sourceweb-sourcing&tab=settings): the publishing switch, the backfill date, the search
 * data and the uninstall box, each a section with its own heading and its own form (Settings API forms, administrators
 * only), and "Reset this section". The sources' and AI models' logos are in admin/sections/settings/logos.php.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings: the publishing switch, the backfill date, the search data and the uninstall box, each a section with its own h2 and
 * its own form (Settings API forms, administrators only).
 */
function sourceweb_page_settings(): void {
	settings_errors(); // "Settings saved." and the messages of the forms below, as notices (the first becomes a toast)
	echo '<div class="sourceweb-sections">';

	echo '<section class="sourceweb-section" id="publishing">' . sourceweb_h( 2, __( 'Publishing', 'sourceweb' ), 'shield-check' ) . '<div class="sourceweb-section__body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	sourceweb_section_settings_publishing();
	echo '</div></section>';

	echo '<section class="sourceweb-section" id="backfill">' . sourceweb_h( 2, __( 'Backfill', 'sourceweb' ), 'calendar' ) . '<div class="sourceweb-section__body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	settings_fields( 'sourceweb_src_backfill' );
	echo sourceweb_field( 'sourceweb_backfill_floor', __( 'Oldest date', 'sourceweb' ), '<input type="date" id="sourceweb_backfill_floor" name="sourceweb_backfill_floor" value="' . esc_attr( (string) get_option( 'sourceweb_backfill_floor', '2025-11-01' ) ) . '">', __( 'Backfill items dated before this day are dropped. Backfill items are for review only: never published or merged on arrival.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_actions( sourceweb_btn( __( 'Save backfill date', 'sourceweb' ), 'save', array( 'type' => 'submit', 'variant' => 'primary' ) ) . sourceweb_reset_btn( 'backfill' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	sourceweb_reset_form( 'backfill' );
	echo '</div></section>';

	echo '<section class="sourceweb-section" id="search-data">' . sourceweb_h( 2, __( 'Search data (optional)', 'sourceweb' ), 'search' ) . '<div class="sourceweb-section__body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	sourceweb_section_settings_search_data(); // who provides it, and the manual CSV import
	echo '</div></section>';

	echo '<section class="sourceweb-section" id="uninstall">' . sourceweb_h( 2, __( 'Uninstall', 'sourceweb' ), 'delete' ) . '<div class="sourceweb-section__body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	settings_fields( 'sourceweb_src_uninstall' );
	echo sourceweb_field( 'sourceweb_src_delete_data_on_uninstall', __( 'Delete this plugin\'s data when it is deleted', 'sourceweb' ), '<label class="sourceweb-check"><input type="checkbox" id="sourceweb_src_delete_data_on_uninstall" name="sourceweb_src_delete_data_on_uninstall" value="1"' . checked( (bool) get_option( 'sourceweb_src_delete_data_on_uninstall', false ), true, false ) . '> <span>' . esc_html__( 'Delete it', 'sourceweb' ) . '</span></label>', __( 'Off: everything stays in the database if the plugin is deleted.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_actions( sourceweb_btn( __( 'Save uninstall setting', 'sourceweb' ), 'save', array( 'type' => 'submit', 'variant' => 'primary' ) ) . sourceweb_reset_btn( 'uninstall' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	sourceweb_reset_form( 'uninstall' );
	echo '</div></section>';

	echo '</div>';
}

// Backfill floor (owner, 9 Oct 2026): the oldest source date a backfill item may have (ingest.php); its field is on
// SourceWeb → Settings (sourceweb_page_settings()), every save of it is checked.
add_action(
	'admin_init',
	function () {
		register_setting(
			'sourceweb_src_backfill',
			'sourceweb_backfill_floor',
			array(
				'type'              => 'string',
				'default'           => '2025-11-01',
				'sanitize_callback' => 'sourceweb_src_backfill_floor_clean',
				'show_in_rest'      => false,
			)
		);
		add_settings_section( 'sourceweb_src_backfill', 'Backfill', '__return_null', 'sourceweb-src-backfill' );
		add_settings_field( 'sourceweb_backfill_floor', 'Oldest date', 'sourceweb_src_backfill_floor_field', 'sourceweb-src-backfill', 'sourceweb_src_backfill', array( 'label_for' => 'sourceweb_backfill_floor' ) );
	}
);

/** The backfill date field. */
function sourceweb_src_backfill_floor_field(): void {
	printf(
		'<input type="date" id="sourceweb_backfill_floor" name="sourceweb_backfill_floor" value="%1$s"> <p class="description">%2$s</p>',
		esc_attr( (string) get_option( 'sourceweb_backfill_floor', '2025-11-01' ) ),
		esc_html( 'Backfill items dated before this day are dropped. Backfill items are for review only: never published or merged on arrival.' )
	);
}

/**
 * A date as Y-m-d, or the saved one (with a message) when the posted value is not a date.
 *
 * @param mixed $value Posted value.
 */
function sourceweb_src_backfill_floor_clean( $value ): string {
	$value = trim( (string) $value );
	$d     = DateTime::createFromFormat( '!Y-m-d', $value );
	if ( $d && $d->format( 'Y-m-d' ) === $value ) {
		return $value;
	}
	add_settings_error( 'sourceweb_backfill_floor', 'sourceweb_backfill_floor', 'Oldest date: not a date (YYYY-MM-DD); the saved date is kept.' );
	return (string) get_option( 'sourceweb_backfill_floor', '2025-11-01' );
}

// SourceWeb → Settings → Uninstall: whether deleting SourceWeb also deletes its own data (uninstall.php). Off by
// default. Registered on init, so the REST API has it too; the box is a Settings API form (sourceweb_page_settings()).
add_action(
	'init',
	function () {
		register_setting(
			'sourceweb_src_uninstall',
			'sourceweb_src_delete_data_on_uninstall',
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
			)
		);
	}
);
add_action(
	'admin_init',
	function () {
		add_settings_section( 'sourceweb_src_uninstall', 'Uninstall', '__return_null', 'sourceweb-src-uninstall' );
		add_settings_field( 'sourceweb_src_delete_data_on_uninstall', 'Delete this plugin\'s data when it is deleted', 'sourceweb_uninstall_field', 'sourceweb-src-uninstall', 'sourceweb_src_uninstall', array( 'label_for' => 'sourceweb_src_delete_data_on_uninstall' ) );
	}
);

/** The uninstall box. */
function sourceweb_uninstall_field(): void {
	printf(
		'<input type="checkbox" id="sourceweb_src_delete_data_on_uninstall" name="sourceweb_src_delete_data_on_uninstall" value="1"%1$s> <p class="description">%2$s</p>',
		checked( (bool) get_option( 'sourceweb_src_delete_data_on_uninstall', false ), true, false ),
		esc_html( 'Off: everything stays in the database if the plugin is deleted.' )
	);
}

/* ---------- Reset this section (Backfill, Uninstall) ---------- */

/**
 * "Reset this section" for SourceWeb → Settings' server-drawn sections: section => option names, put back to their
 * registered defaults. Backfill: the oldest date, 2025-11-01. Uninstall: "Delete this plugin's data" off. The groups
 * drawn by the screen itself reset through POST settings/<group> (sourceweb_settings_defaults()).
 */
function sourceweb_reset_sections(): array {
	return array(
		'backfill'  => array( 'sourceweb_backfill_floor' ),
		'uninstall' => array( 'sourceweb_src_delete_data_on_uninstall' ),
	);
}

/**
 * The form behind a "Reset this section" button: only its hidden fields, so the button can sit in the section's own row of buttons
 * (it points here with the form attribute). The browser asks before it is sent.
 *
 * @param string $section A key of sourceweb_reset_sections().
 */
function sourceweb_reset_form( string $section ): void {
	echo '<form method="post" id="sourceweb-reset-' . esc_attr( $section ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="sourceweb_reset_section"><input type="hidden" name="section" value="' . esc_attr( $section ) . '">';
	wp_nonce_field( 'sourceweb_reset_section_' . $section, '_wpnonce', false );
	echo '</form>';
}

/**
 * The "Reset this section" button (it submits the form printed by sourceweb_reset_form()).
 *
 * @param string $section A key of sourceweb_reset_sections().
 */
function sourceweb_reset_btn( string $section ): string {
	return sourceweb_btn( __( 'Reset this section', 'sourceweb' ), 'restore', array( 'type' => 'submit', 'attrs' => ' form="sourceweb-reset-' . esc_attr( $section ) . '" data-sourceweb-confirm="' . esc_attr__( 'Reset this section to its defaults?', 'sourceweb' ) . '"' ) );
}

// "Reset this section": nonce and capability checked, the registered defaults written, back to Settings.
add_action(
	'admin_post_sourceweb_reset_section',
	function () {
		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce's action names the section; checked on the next line.
		check_admin_referer( 'sourceweb_reset_section_' . $section );
		$sections = sourceweb_reset_sections();
		if ( ! current_user_can( 'manage_options' ) || ! isset( $sections[ $section ] ) ) {
			wp_die( esc_html( 'Sorry, you are not allowed to do that.' ), 403 );
		}
		$registered = get_registered_settings();
		foreach ( $sections[ $section ] as $name ) {
			if ( ! isset( $registered[ $name ] ) || ! array_key_exists( 'default', $registered[ $name ] ) ) {
				continue;
			}
			$default = $registered[ $name ]['default'];
			$now     = get_option( $name, $default );
			if ( is_bool( $default ) ? (bool) $now !== $default : (string) $now !== (string) $default ) {
				update_option( $name, $default );
				sourceweb_src_log( 'settings', $name . ': default restored' );
			}
		}
		add_settings_error( 'sourceweb_src_reset', 'sourceweb_src_reset', 'Defaults restored.', 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 ); // as options.php does, for settings_errors() on the screen
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', admin_url( sourceweb_src_tab_path( SOURCEWEB_SRC_SETTINGS_TAB ) ) ) . '#backfill' );
		exit;
	}
);
