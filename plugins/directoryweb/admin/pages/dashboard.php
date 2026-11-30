<?php
/**
 * DirectoryWeb → Dashboard (page=directoryweb): the listing and claim counts, and the quick actions
 * (docs/plugins/directoryweb-plan.md §2).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** DirectoryWeb → Dashboard: the Overview counts and the Quick actions. */
function directoryweb_page_dashboard(): void {
	if ( directoryweb_ui_page( 'dashboard' ) ) {
		return;
	}
	$type          = directoryweb_post_type();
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
