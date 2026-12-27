<?php
/**
 * The InsightWeb screen (Search Insights): the frame around every page. It loads the current tab, prints the header,
 * the tab strip and the notices, then the page: Overview (admin/pages/overview.php), Keywords (admin/pages/keywords.php),
 * Settings (admin/sections/settings/*), and the other tabs through the insightweb_si_tab_{tab} action (admin/pages/*.php).
 * The menu is in admin/menu.php, the header in admin/header.php, the tab strip in admin/tab-nav.php and the Overview
 * section loader in admin/ajax/overview.php.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Before output: screen options, the tab's load hook and priority overrides (then redirect). */
function insightweb_screen_load(): void {
	require_once __DIR__ . '/tables/bulk-export.php';
	insightweb_si_export_boot(); // An "Export selected (CSV)" request: hold the page back until the table that owns it answers.
	insightweb_si_install();
	$tab = insightweb_si_tab();
	if ( isset( insightweb_si_extra_tabs()[ $tab ] ) ) {
		do_action( 'insightweb_si_load_tab_' . $tab );
	}
	if ( 'keywords' === $tab && function_exists( 'insightweb_sk_requested' ) && insightweb_sk_requested() ) {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Sourcing keywords per page', 'insightweb' ),
				'default' => 50,
				'option'  => 'insightweb_sourcing_keywords_per_page',
			)
		);
		insightweb_sk_export_maybe();
	} elseif ( 'keywords' === $tab ) {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Keywords per page', 'insightweb' ),
				'default' => 50,
				'option'  => 'insightweb_keywords_per_page',
			)
		);
		insightweb_keywords_save_overrides();
		insightweb_keywords_save_tracking();
	}
	// The bar prints in the admin header, under the WordPress admin bar and above the notices, so WordPress's notices land below it.
	add_action( 'in_admin_header', 'insightweb_screen_bar' );
}

/** The navigation bar, printed in the admin header (not inside the content, so it is the first thing under the admin bar). */
function insightweb_screen_bar(): void {
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		return;
	}
	$tab = insightweb_si_tab();
	echo insightweb_si_tab_nav_html( insightweb_si_nav_tree( insightweb_si_tab_all() ), $tab, 'settings' === $tab && function_exists( 'insightweb_settings_section' ) ? insightweb_settings_section() : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/** The Search Insights screen. */
function insightweb_screen(): void {
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		return;
	}
	insightweb_screen_frame();
}

/**
 * The screen. Core WordPress markup only: the tab bar, each tab's own output, the Overview
 * boxes and the Settings forms, each with its nonce and capability check. Nothing here asks the site to install another plugin.
 */
function insightweb_screen_frame(): void {
	$tab    = insightweb_si_tab();
	$labels = insightweb_si_tab_labels(); // the same list the navigation bar holds.
	ob_start();
	echo '<div class="wrap">';
	echo insightweb_si_header_html( (string) ( $labels[ $tab ] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<hr class="wp-header-end">'; // WordPress moves its notices to just after this marker, under the page title.

	if ( 'overview' === $tab ) {
		$requested_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
		if ( '' !== $requested_tab && 'sourcing' !== $requested_tab && $requested_tab !== $tab ) {
			wp_admin_notice(
				sprintf(
					/* translators: %s: requested tab slug. */
					esc_html__( 'The "%s" tab is not available right now. Showing Overview instead.', 'insightweb' ),
					esc_html( $requested_tab )
				),
				array(
					'type'               => 'info',
					'additional_classes' => array( 'inline' ),
				)
			);
		}
		insightweb_screen_action_notices(); // the per-source "last updated" notices are the Schedule on Settings now; the Overview shows only what needs a decision
		insightweb_page_overview();
	} elseif ( 'keywords' === $tab ) {
		insightweb_screen_action_notices();
		insightweb_page_keywords();
	} elseif ( 'settings' === $tab ) {
		insightweb_screen_action_notices();
		do_action( 'insightweb_si_settings_notices' );
		$insightweb_group = insightweb_settings_section();
		if ( insightweb_screen_source_attention_shows( 'settings', $insightweb_group ) ) {
			insightweb_screen_source_attention();
		}
		echo insightweb_settings_tabs_html( $insightweb_group ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( 'numbers' === $insightweb_group ) {
			insightweb_section_settings_numbers();
		}
		if ( function_exists( 'insightweb_section_settings_schedule_and_data' ) ) {
			insightweb_section_settings_schedule_and_data();
		}
	} else {
		insightweb_screen_action_notices();
		ob_start();
		do_action( 'insightweb_si_tab_' . $tab );
		$html = (string) ob_get_clean();
		if ( '' === trim( $html ) ) {
			wp_admin_notice( esc_html__( 'This tab has nothing to show yet.', 'insightweb' ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
		} else {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each tab escapes its own output
		}
	}

	echo insightweb_si_footer_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	$screen_html = (string) ob_get_clean();
	if ( 'recommendations' !== $tab ) { // The Recommendations list is being rebuilt on its own branch; its table is left as it is.
		$screen_html = insightweb_si_standard_tables( $screen_html, $tab ); // Every plain data table becomes the standard list table.
	}
	echo insightweb_wrap_tables( $screen_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escapes its own output.
}

/**
 * The lines of the attention notice, from the Overview's source rows (insightweb_seo_dash_sources()): a source that failed, or
 * ran before and is late. A refused, not-run or OK source is not listed, and neither is a source in $skip. Pure.
 *
 * @param array[]  $rows Rows with source, name, status, why.
 * @param string[] $skip Source keys to leave out.
 * @return string[] Plain text lines (escape on output).
 */
function insightweb_screen_source_attention_items( array $rows, array $skip = array() ): array {
	$out = array();
	foreach ( $rows as $r ) {
		if ( in_array( (string) ( $r['source'] ?? '' ), $skip, true ) ) {
			continue;
		}
		if ( 'failed' === ( $r['status'] ?? '' ) ) {
			/* translators: 1: a source name, 2: what went wrong. */
			$out[] = sprintf( __( '%1$s: %2$s', 'insightweb' ), (string) $r['name'], (string) ( $r['why'] ?? '' ) );
		} elseif ( 'late' === ( $r['status'] ?? '' ) ) {
			/* translators: %s: a source name. */
			$out[] = sprintf( __( '%s has not updated on schedule.', 'insightweb' ), (string) $r['name'] );
		}
	}
	return $out;
}

/**
 * Where the attention notice shows: the Settings sections except Schedule. Not the Overview (its Needs attention box and Daily jobs
 * tile already name the failing sources) and not the Schedule (it shows each source). Pure.
 */
function insightweb_screen_source_attention_shows( string $tab, string $section ): bool {
	return 'settings' === $tab && 'schedule' !== $section;
}

/** Sources whose Schedule job says the connection is off or has no key: the Schedule explains those, so the notice skips them. */
function insightweb_screen_source_attention_skip(): array {
	$skip = array();
	foreach ( function_exists( 'insightweb_jobs' ) ? insightweb_jobs() : array() as $job ) {
		if ( '' !== (string) ( $job['source'] ?? '' ) && '' !== (string) ( insightweb_jobs_live_facts( $job )['off'] ?? '' ) ) {
			$skip[] = (string) $job['source'];
		}
	}
	return $skip;
}

/** The notice on Overview and Settings: sources that failed or are late, with a link to Settings → Schedule (Settings only; see _shows()). Prints nothing when all is well or the plugin is off. */
function insightweb_screen_source_attention(): void {
	if ( get_option( 'insightweb_off' ) || ! function_exists( 'insightweb_seo_dash_sources' ) ) {
		return;
	}
	$items = insightweb_screen_source_attention_items( insightweb_seo_dash_sources(), insightweb_screen_source_attention_skip() );
	if ( ! $items ) {
		return;
	}
	$html = '<p><strong>' . esc_html__( 'Some sources have not updated as expected.', 'insightweb' ) . '</strong></p><ul>';
	foreach ( $items as $line ) {
		$html .= '<li>' . esc_html( $line ) . '</li>';
	}
	$html .= '</ul><p><a href="' . esc_url( add_query_arg( array( 'section' => 'schedule' ), insightweb_si_return_url( 'settings' ) ) ) . '">' . esc_html__( 'Open Settings → Schedule', 'insightweb' ) . '</a></p>';
	wp_admin_notice( $html, array( 'type' => 'warning', 'additional_classes' => array( 'inline' ), 'paragraph_wrap' => false ) );
}

/** The result of the last action (a priority saved, a run finished). */
function insightweb_screen_action_notices(): void {
	if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'Priority saved.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['none'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'No keyword was selected, so nothing changed.', 'insightweb' ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['insightweb_export'] ) && 'none' === $_GET['insightweb_export'] ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'No row was selected, so nothing was exported.', 'insightweb' ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['saved'] ) && 'keep' === $_GET['saved'] ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'Keeping data saved.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['saved'] ) && 'backups' === $_GET['saved'] ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		$insightweb_deleted = (int) ( $_GET['deleted'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		/* translators: %d: number of backup files deleted. */
		wp_admin_notice( sprintf( esc_html( _n( 'Deleted %d backup file.', 'Deleted %d backup files.', $insightweb_deleted, 'insightweb' ) ), $insightweb_deleted ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- message only.
	}
	if ( isset( $_GET['ran'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'Run finished. See Settings → Schedule for each source.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
}

