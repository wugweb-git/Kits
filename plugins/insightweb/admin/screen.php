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

/** Notices per source: an info line with every source's last update, then a warning or error per problem. */
function insightweb_screen_source_notices(): void {
	$off = (int) get_option( 'insightweb_off' );
	if ( $off ) {
		/* translators: %s: date and time. */
		wp_admin_notice( esc_html( sprintf( __( 'Search Insights is off: its data was deleted on %s and nothing runs on schedule. Settings → Run the daily update starts it again.', 'insightweb' ), wp_date( 'j M Y, H:i', $off ) ) ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
		return;
	}
	$runs  = insightweb_si_runs();
	$parts = array();
	foreach ( insightweb_si_sources() as $src => $s ) {
		$r   = $runs[ $src ] ?? array();
		$ok  = (int) ( $r['ok'] ?? 0 );
		$err = insightweb_si_run_problem( $src );
		/* translators: 1: source, 2: date and time. */
		$parts[] = $ok ? sprintf( __( '%1$s: %2$s', 'insightweb' ), $s['label'], wp_date( 'j M, H:i', $ok ) ) : sprintf( __( '%s: not run yet', 'insightweb' ), $s['label'] );
		if ( $err && insightweb_si_rising_blocked( $src ) ) {
			$paste = in_array( $src, array( 'rising_trends_interest', 'rising_trends_related' ), true ) ? ' ' . __( 'Paste the figures on the Rising tab.', 'insightweb' ) : '';
			$msg   = $ok
				/* translators: 1: source, 2: date and time. */
				? sprintf( __( '%1$s: the service refuses automated requests from our servers (HTTP 429), so it is not fetched; figures from %2$s.', 'insightweb' ), $s['label'], wp_date( 'j M, H:i', $ok ) )
				/* translators: %s: source. */
				: sprintf( __( '%s: the service refuses automated requests from our servers (HTTP 429), so it is not fetched; no figures yet.', 'insightweb' ), $s['label'] );
			wp_admin_notice( esc_html( $msg . $paste ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
		} elseif ( $err ) {
			/* translators: 1: source, 2: the problem, 3: the last failure and the last good data. */
			$msg = sprintf( __( '%1$s: %2$s %3$s', 'insightweb' ), $s['label'], $err, insightweb_si_run_failure_dates( $src ) );
			wp_admin_notice( insightweb_icon( 'warning' ) . ' ' . esc_html( $msg ), array( 'type' => 'error', 'additional_classes' => array( 'inline' ) ) );
		} elseif ( $ok && in_array( $r['info']['status'] ?? '', array( 'baseline', 'no rows' ), true ) ) {
			$msg = 'baseline' === $r['info']['status']
				/* translators: 1: source, 2: date and time. */
				? __( '%1$s ran on %2$s and recorded the usual level of each term (a baseline): rising terms show from its next run.', 'insightweb' )
				/* translators: 1: source, 2: date and time. */
				: __( '%1$s ran on %2$s and kept nothing: the source answered, and no term passed the filters (the Rising tab shows what was dropped and why).', 'insightweb' );
			wp_admin_notice( esc_html( sprintf( $msg, $s['label'], wp_date( 'j M, H:i', $ok ) ) ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
		} elseif ( $ok && insightweb_si_stale( $src ) ) {
			/* translators: %s: source. */
			wp_admin_notice( insightweb_icon( 'clock' ) . ' ' . esc_html( sprintf( __( '%s has not updated on schedule.', 'insightweb' ), $s['label'] ) ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
		}
		if ( ! empty( $r['info']['truncated'] ) ) {
			$days = implode( ', ', array_keys( (array) $r['info']['truncated'] ) );
			$msg  = 'gsc' === $src
				/* translators: %s: dates. */
				? __( 'Search Console hit the 5,000-row maximum on %s even after fetching the busiest pages one by one, so the rarest searches of those days may be missing.', 'insightweb' )
				/* translators: %s: dates. */
				: __( 'GA4 returned its row maximum on %s, so the smallest pages or terms of those days may be missing.', 'insightweb' );
			wp_admin_notice( esc_html( sprintf( $msg, $days ) ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
		}
		// The 28-day 404 and campaign-event reports are one window each, not days: they have their own flag.
		$cut = array_filter(
			array(
				__( '404s', 'insightweb' )            => ! empty( $r['info']['nf']['truncated'] ),
				__( 'campaign events', 'insightweb' ) => ! empty( $r['info']['camp']['truncated'] ), // Only set when events are declared.
			)
		);
		if ( 'ga4' === $src && $cut ) {
			/* translators: %s: 404s and/or campaign events. */
			wp_admin_notice( esc_html( sprintf( __( 'GA4 returned its row maximum for the 28-day %s report, so the rarest rows of that window may be missing.', 'insightweb' ), implode( ', ', array_keys( $cut ) ) ) ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
		}
		$line = $ok && ! $err ? insightweb_si_run_words( (string) $src, (array) ( $r['info'] ?? array() ) ) : '';
		if ( '' !== $line && ! in_array( $r['info']['status'] ?? '', array( 'baseline', 'no rows' ), true ) ) {
			// What the last run asked for and got back, in words (the Connections card says the same): a zero is never bare.
			wp_admin_notice( esc_html( $s['label'] . ': ' . $line ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
		}
	}
	if ( function_exists( 'insightweb_si_gdelt_on' ) && ! insightweb_si_gdelt_on() ) {
		wp_admin_notice( esc_html__( 'News (GDELT) is switched off (Settings): GDELT refuses our requests (HTTP 429), so Rising uses the other sources.', 'insightweb' ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
	}
	wp_admin_notice( esc_html__( 'Last updated', 'insightweb' ) . ' — ' . esc_html( implode( ' · ', $parts ) ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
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

/** The notices above every tab: each source's state, then the result of the last action. */
function insightweb_screen_notices(): void {
	insightweb_screen_source_notices();
	insightweb_screen_action_notices();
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

