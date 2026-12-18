<?php
/**
 * DirectoryWeb → Settings (page=directoryweb-settings): listing claims (the claim emails, where they go, the Fluent
 * Forms claim form) and the live claim status.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The option that maps form keys to Fluent Forms IDs. */
function directoryweb_forms_option(): string {
	return 'directoryweb_ff_forms';
}

/** DirectoryWeb → Settings: Listing claims, then Claim status. */
function directoryweb_page_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'directoryweb' ), 403 );
	}
	if ( directoryweb_ui_page( 'settings' ) ) {
		return;
	}
	$option_name = directoryweb_forms_option();
	$forms_map   = (array) get_option( $option_name, array() );
	$saved       = false;

	if ( 'POST' === ( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) && check_admin_referer( 'directoryweb_standalone_settings' ) ) {
		update_option( 'directoryweb_ff_send_email', ! empty( $_POST['directoryweb_claim_mail'] ) ? '1' : '0' );
		$to = sanitize_email( wp_unslash( $_POST['directoryweb_claim_notify_to'] ?? '' ) );
		update_option( 'directoryweb_claim_notify_to', is_email( $to ) ? $to : '' );
		if ( isset( $_POST['directoryweb_claim_form_id'] ) ) {
			$forms_map['claim'] = absint( $_POST['directoryweb_claim_form_id'] );
			update_option( $option_name, $forms_map );
		}
		$saved = true;
	}

	$current_claim = absint( $forms_map['claim'] ?? 0 );
	$all_forms     = function_exists( 'directoryweb_ff_forms' ) ? directoryweb_ff_forms() : array();
	$native        = function_exists( 'directoryweb_claim_native_active' ) && directoryweb_claim_native_active();
	$mail_on       = '1' === (string) get_option( 'directoryweb_ff_send_email', '0' );
	$notify        = (string) get_option( 'directoryweb_claim_notify_to', '' );
	$page_id       = (int) get_option( 'directoryweb_claim_page', 0 );

	directoryweb_screen_open();
	if ( $saved ) {
		wp_admin_notice( esc_html__( 'Settings saved successfully.', 'directoryweb' ), array( 'type' => 'success', 'dismissible' => true ) );
	}
	echo '<section class="directoryweb-section">';
	echo directoryweb_h( 2, __( 'Listing claims', 'directoryweb' ), 'shield-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $native ) {
		echo '<p>' . directoryweb_pill( 'success', __( 'Built-in claim form', 'directoryweb' ), 'success' ) . ' ' . esc_html__( 'Claims use the built-in claim form. Review them under Claims.', 'directoryweb' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
			echo '<p>' . directoryweb_btn( __( 'View the claim page', 'directoryweb' ), 'external-link', array( 'href' => get_permalink( $page_id ), 'size' => 'sm' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	} else {
		echo '<p>' . directoryweb_pill( 'info', __( 'Fluent Forms', 'directoryweb' ), 'plug' ) . ' ' . esc_html__( 'Claims come from the selected Fluent Forms form.', 'directoryweb' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '<form method="post" action="">';
	wp_nonce_field( 'directoryweb_standalone_settings' );
	echo '<div class="directoryweb-card">';
	echo directoryweb_field( '', __( 'Claim emails', 'directoryweb' ), '<label class="directoryweb-check"><input type="checkbox" name="directoryweb_claim_mail" value="1"' . checked( $mail_on, true, false ) . '> ' . esc_html__( 'Email claimants and the site owner about new claims and decisions', 'directoryweb' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo directoryweb_field( 'directoryweb_claim_notify_to', __( 'Notify', 'directoryweb' ), '<input type="email" name="directoryweb_claim_notify_to" id="directoryweb_claim_notify_to" value="' . esc_attr( $notify ) . '" placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '">', __( 'Where new-claim emails go. Empty uses the site admin email.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( ! empty( $all_forms ) ) {
		$sel = '<select name="directoryweb_claim_form_id" id="directoryweb_claim_form_id"><option value="0">' . esc_html__( 'None (use the built-in form)', 'directoryweb' ) . '</option>';
		foreach ( $all_forms as $id => $title ) {
			$sel .= '<option value="' . esc_attr( (string) $id ) . '" ' . selected( $current_claim, (int) $id, false ) . '>' . esc_html( sprintf( '#%d — %s', $id, $title ) ) . '</option>';
		}
		echo directoryweb_field( 'directoryweb_claim_form_id', __( 'Fluent Forms claim form', 'directoryweb' ), $sel . '</select>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div>';
	echo '<p class="submit">' . directoryweb_submit_btn( __( 'Save changes', 'directoryweb' ), 'save', 'primary' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form></section>';
	directoryweb_section_settings_claim_status();
	directoryweb_screen_close();
}

/** Standalone Settings: a read-only section with the live state of the claim path. */
function directoryweb_section_settings_claim_status(): void {
	if ( ! function_exists( 'directoryweb_claim_diagnostics' ) ) {
		return;
	}
	$d    = directoryweb_claim_diagnostics();
	$yes  = directoryweb_pill( 'success', __( 'Yes', 'directoryweb' ), 'success', 'sm' );
	$no   = directoryweb_pill( 'neutral', __( 'No', 'directoryweb' ), 'minus', 'sm' );
	$src  = fn( string $k ) => ' <span class="directoryweb-hint">(' . esc_html( directoryweb_claim_source_label( (string) $d['sources'][ $k ] ) ) . ')</span>';
	$rows = array(
		__( 'Claim path', 'directoryweb' )              => esc_html( 'built-in' === $d['mode'] ? __( 'Built-in form', 'directoryweb' ) : __( 'Fluent Forms', 'directoryweb' ) ),
		__( 'Fluent Forms active', 'directoryweb' )     => $d['fluent_forms'] ? $yes : $no,
		__( 'Claim page published', 'directoryweb' )    => ( $d['page_live'] ? $yes : $no ) . $src( 'page' ),
		__( 'Claim emails', 'directoryweb' )            => ( $d['mail_on'] ? directoryweb_pill( 'success', __( 'On', 'directoryweb' ), 'success', 'sm' ) : directoryweb_pill( 'neutral', __( 'Off', 'directoryweb' ), 'minus', 'sm' ) ) . $src( 'mail' ),
		__( 'New-claim emails go to', 'directoryweb' )  => esc_html( $d['notify_to'] ) . ' <span class="directoryweb-hint">(' . esc_html( 'option' === $d['sources']['notify'] ? directoryweb_claim_source_label( 'option' ) : __( 'site admin email', 'directoryweb' ) . ', ' . directoryweb_claim_source_label( 'default' ) ) . ')</span>',
		/* translators: 1: open claims per email, 2: submissions per hour. */
		__( 'Limits', 'directoryweb' )                  => esc_html( sprintf( __( '%1$d open claims per email; %2$d submissions per hour per connection', 'directoryweb' ), $d['max_open_per_email'], $d['max_sends_per_hour'] ) ) . $src( 'limits' ),
	);
	foreach ( $d['counts'] as $state => $n ) {
		/* translators: %s: claim state. */
		$rows[ sprintf( __( 'Built-in claims: %s', 'directoryweb' ), $state ) ] = esc_html( number_format_i18n( $n ) );
	}
	$rows[ __( 'Built-in claims: all', 'directoryweb' ) ] = esc_html( number_format_i18n( $d['total'] ) );
	echo '<section class="directoryweb-section" id="directoryweb-claim-status">';
	echo directoryweb_h( 2, __( 'Claim status', 'directoryweb' ), 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo directoryweb_pairs_table( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped above.
	echo '<p class="description">' . esc_html__( 'Read live each time this page opens. Counts are DirectoryWeb’s built-in claims only: claims submitted through Fluent Forms or another form provider are not read and not included.', 'directoryweb' ) . '</p>';
	echo '</section>';
}
