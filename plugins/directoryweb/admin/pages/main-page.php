<?php
/**
 * DirectoryWeb's Dashboard and Settings pages (docs/plugins/directoryweb-plan.md §2).
 *
 * One claim (&entry=) and the notice after a review (&done=) are server-rendered on the Claims address
 * (admin/pages/claims.php). Every screen is a plain server-rendered WordPress screen (admin/pages/setup.php), fed by the
 * same data as the directoryweb/v1 routes (includes/rest/routes.php).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draw the new screen in place of the current one, when it is ready. The page callbacks call this first.
 *
 * @param string $screen 'dashboard', 'claims', 'listings' or 'settings'.
 * @return bool True when the new screen was drawn.
 */
function directoryweb_ui_page( string $screen ): bool {
	return false; // every screen is a native WordPress screen (standalone-screens.php).
}

/**
 * The page: the plain screen for the five that have one, else a notice.
 *
 * @param string $title  Heading.
 * @param string $screen types, schema, forms, transfer or claims; empty for none.
 */
function directoryweb_missing_page( string $title, string $screen = '' ): void {
	if ( '' !== $screen && function_exists( 'directoryweb_native_screens' ) && isset( directoryweb_native_screens()[ $screen ] ) ) {
		directoryweb_native_screen( $screen ); // plain WordPress screen
		return;
	}
	if ( 'claims' === $screen && function_exists( 'directoryweb_native_claims_list' ) ) {
		directoryweb_native_claims_list();
		return;
	}
	directoryweb_screen_open();
	echo directoryweb_h( 2, $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo directoryweb_state( 'error', __( 'This screen is not available right now.', 'directoryweb' ), __( 'Reload the page. If it stays, deactivate and activate DirectoryWeb again.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	directoryweb_screen_close();
}


/** The option that maps form keys to Fluent Forms IDs. */
function directoryweb_forms_option(): string {
	return 'directoryweb_ff_forms';
}

/** Dashboard page callback. */
function directoryweb_dashboard_page(): void {
	if ( directoryweb_ui_page( 'dashboard' ) ) {
		return;
	}
	directoryweb_dashboard_native_page();
}

/** Standalone native Dashboard page. */
function directoryweb_dashboard_native_page(): void {
	$type           = directoryweb_post_type();
	$listing_counts = function_exists( 'wp_count_posts' ) ? wp_count_posts( $type ) : (object) array( 'publish' => 0 );
	$published      = (int) ( $listing_counts->publish ?? 0 );
	$drafts         = (int) ( $listing_counts->draft ?? 0 );
	$pending        = (int) ( $listing_counts->pending ?? 0 );
	$has_places     = post_type_exists( 'directoryweb_place' );
	$places         = $has_places ? (int) ( wp_count_posts( 'directoryweb_place' )->publish ?? 0 ) : 0;
	$stats          = get_transient( DIRECTORYWEB_STATS );
	$claims_wait    = is_array( $stats ) && is_array( $stats['claims'] ?? null ) ? (int) ( $stats['claims']['pending'] ?? 0 ) : null;
	$listings_url   = admin_url( 'edit.php?post_type=' . $type );

	directoryweb_screen_open();
	echo directoryweb_h( 2, __( 'Overview', 'directoryweb' ), 'dashboard' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $published + $drafts + $pending < 1 ) {
		echo directoryweb_state( 'empty', __( 'No listings yet', 'directoryweb' ), __( 'Add the first listing, or import a CSV file of them.', 'directoryweb' ), directoryweb_btn( __( 'Add a listing', 'directoryweb' ), 'add', array( 'href' => admin_url( 'post-new.php?post_type=' . $type ), 'variant' => 'primary' ) ) . directoryweb_btn( __( 'Import listings', 'directoryweb' ), 'upload', array( 'href' => directoryweb_ui_url( 'transfer' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		echo '<div class="directoryweb-cards">';
		echo directoryweb_kpi( __( 'Published listings', 'directoryweb' ), 'success', number_format_i18n( $published ), directoryweb_btn( __( 'View listings', 'directoryweb' ), 'list', array( 'href' => $listings_url, 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo directoryweb_kpi( __( 'Draft listings', 'directoryweb' ), 'pen-line', number_format_i18n( $drafts ), directoryweb_btn( __( 'View drafts', 'directoryweb' ), 'list', array( 'href' => admin_url( 'edit.php?post_status=draft&post_type=' . $type ), 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo directoryweb_kpi( __( 'Waiting for review', 'directoryweb' ), 'clock', number_format_i18n( $pending ), $pending > 0 ? directoryweb_btn( __( 'Review', 'directoryweb' ), 'view', array( 'href' => admin_url( 'edit.php?post_status=pending&post_type=' . $type ), 'size' => 'sm' ) ) : directoryweb_pill( 'success', __( 'Nothing waiting', 'directoryweb' ), 'success', 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( $has_places ) {
			echo directoryweb_kpi( __( 'Places', 'directoryweb' ), 'map-pin', number_format_i18n( $places ), directoryweb_btn( __( 'Manage places', 'directoryweb' ), 'map-pin', array( 'href' => admin_url( 'edit.php?post_type=directoryweb_place' ), 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		if ( current_user_can( DIRECTORYWEB_CAP ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability
			if ( null === $claims_wait ) {
				directoryweb_stats_request(); // one background count; this view writes nothing else
				echo directoryweb_kpi( __( 'Claims waiting', 'directoryweb' ), 'shield-check', '–', directoryweb_pill( 'info', __( 'Counting', 'directoryweb' ), 'loading', 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			} else {
				echo directoryweb_kpi( __( 'Claims waiting', 'directoryweb' ), 'shield-check', number_format_i18n( $claims_wait ), $claims_wait > 0 ? directoryweb_btn( __( 'Review claims', 'directoryweb' ), 'shield-check', array( 'href' => directoryweb_ui_url( 'claims' ), 'size' => 'sm' ) ) : directoryweb_pill( 'success', __( 'Nothing waiting', 'directoryweb' ), 'success', 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			}
		}
		echo '</div>';
	}

	echo directoryweb_h( 2, __( 'Quick actions', 'directoryweb' ), 'zap' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<div class="directoryweb-actions">';
	echo directoryweb_btn( __( 'Add a listing', 'directoryweb' ), 'add', array( 'href' => admin_url( 'post-new.php?post_type=' . $type ), 'variant' => 'primary' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $has_places ) {
		echo directoryweb_btn( __( 'Add a place', 'directoryweb' ), 'map-pin', array( 'href' => admin_url( 'post-new.php?post_type=directoryweb_place' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( current_user_can( DIRECTORYWEB_CAP ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability
		echo directoryweb_btn( __( 'Review claims', 'directoryweb' ), 'shield-check', array( 'href' => directoryweb_ui_url( 'claims' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( current_user_can( 'manage_options' ) ) {
		echo directoryweb_btn( __( 'Import listings', 'directoryweb' ), 'upload', array( 'href' => directoryweb_ui_url( 'transfer' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo directoryweb_btn( __( 'Settings', 'directoryweb' ), 'settings', array( 'href' => directoryweb_ui_url( 'settings' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div>';
	directoryweb_screen_close();
}

/** DirectoryWeb → Skills: what DirectoryWeb does, and the same list as a SKILL.md file (skills-page.php). */
function directoryweb_skills_page(): void {
	if ( ! current_user_can( DIRECTORYWEB_CAP ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability
		wp_die( esc_html__( 'You are not allowed to do this.', 'directoryweb' ), 403 );
	}
	directoryweb_screen_open();
	echo directoryweb_h( 2, __( 'Skills', 'directoryweb' ), directoryweb_tab_icon( 'skills' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	directoryweb_skills_render();
	directoryweb_screen_close();
}

/** Settings page callback. */
function directoryweb_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'directoryweb' ), 403 );
	}
	if ( directoryweb_ui_page( 'settings' ) ) {
		return;
	}
	directoryweb_settings_native_page();
}

/** Standalone native Settings page. */
function directoryweb_settings_native_page(): void {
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
	directoryweb_claim_status_card();
	directoryweb_screen_close();
}

/** Standalone Settings: a read-only section with the live state of the claim path. */
function directoryweb_claim_status_card(): void {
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
