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
	insightweb_si_install();
	$tab = insightweb_si_tab();
	if ( isset( insightweb_si_extra_tabs()[ $tab ] ) ) {
		do_action( 'insightweb_si_load_tab_' . $tab );
	}
	if ( 'keywords' === $tab ) {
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
	$labels = array( 'overview' => __( 'Overview', 'insightweb' ) ) + insightweb_si_tab_labels_native() + array( 'settings' => __( 'Settings', 'insightweb' ) );
	$labels = function_exists( 'insightweb_more_last' ) ? insightweb_more_last( $labels ) : $labels; // More from Kits is the last tab, after Settings.
	ob_start();
	echo '<div class="wrap">';
	echo insightweb_si_header_html( (string) ( $labels[ $tab ] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo insightweb_si_tab_nav_html( $labels, $tab ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	if ( 'overview' === $tab ) {
		insightweb_screen_action_notices(); // the per-source "last updated" notices are the Schedule on Settings now; the Overview shows only what needs a decision
		insightweb_page_overview();
	} elseif ( 'keywords' === $tab ) {
		insightweb_screen_action_notices();
		insightweb_page_keywords();
	} elseif ( 'settings' === $tab ) {
		insightweb_screen_action_notices();
		do_action( 'insightweb_si_settings_notices' );
		$insightweb_group = insightweb_settings_section();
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

	echo '</div>';
	echo insightweb_wrap_tables( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escapes its own output.
}

/** The result of the last action (a priority saved, a run finished). */
function insightweb_screen_action_notices(): void {
	if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'Priority saved.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['none'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'No keyword was selected, so nothing changed.', 'insightweb' ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['saved'] ) && 'keep' === $_GET['saved'] ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'Keeping data saved.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['ran'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- message only.
		wp_admin_notice( esc_html__( 'Run finished. See Settings → Schedule for each source.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
}

