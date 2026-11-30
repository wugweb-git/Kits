<?php
/**
 * The Dashboard tab (admin.php?page=sourceweb, the menu's own page): the counts, the last seven days, the workers and the
 * pictures. The figures it shows are read by admin/pages/dashboard-model.php; the WordPress Dashboard widget is
 * admin/widgets/dashboard.php.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Sourcing → Overview ---------- */

/** A link to a Sourcing screen, or the screen's name alone for someone who cannot open it. */
function sourceweb_sourcing_overview_link( $label, $url, $cap = SOURCEWEB_SRC_CAP ) {
	return current_user_can( $cap ) ? '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label . ' (administrators)' );
}

/** The menu's own page: the Dashboard tab (sourceweb_page_dashboard()) in the frame of admin/screen.php. */
function sourceweb_sourcing_overview_page() {
	if ( ! current_user_can( SOURCEWEB_REVIEW_CAP ) ) {
		return;
	}
	sourceweb_ui_page( 'dashboard' );
}

/** The Dashboard: the counts, the last seven days, the workers and the pictures. */
function sourceweb_page_dashboard(): void {
	$cfg          = function_exists( 'sourceweb_sources_config' ) ? sourceweb_sources_config() : array();
	$sources      = array_filter( (array) ( $cfg['sources'] ?? array() ), 'is_array' );
	$num_on       = count( array_filter( $sources, static fn( $s ) => ! empty( $s['on'] ) ) );
	$num_feeds    = count( (array) ( $cfg['feeds'] ?? array() ) );
	$review_count = function_exists( 'sourceweb_review_count' ) ? sourceweb_review_count() : 0;
	$workers      = function_exists( 'sourceweb_sourcing_dash_workers' ) ? sourceweb_sourcing_dash_workers() : array();
	$problems     = count( array_filter( $workers, static fn( $w ) => ! empty( $w['problem'] ) ) );

	wp_admin_notice( esc_html__( 'SourceWeb does not fetch feeds inside WordPress: external workers read your sources and push the items to this site.', 'sourceweb' ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );

	echo '<div class="sourceweb-cards">';
	/* translators: %d: sources in all. */
	echo sourceweb_kpi( __( 'Sources on', 'sourceweb' ), 'rss', number_format_i18n( $num_on ), '<span class="sourceweb-meta">' . esc_html( sprintf( __( 'of %d', 'sourceweb' ), count( $sources ) ) ) . '</span> ' . sourceweb_btn( __( 'Manage sources', 'sourceweb' ), 'arrow-right', array( 'href' => sourceweb_ui_url( 'sources' ), 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_kpi( __( 'Feeds', 'sourceweb' ), 'activity', number_format_i18n( $num_feeds ), sourceweb_btn( __( 'View rules', 'sourceweb' ), 'arrow-right', array( 'href' => sourceweb_ui_url( 'rules' ), 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_kpi( __( 'To review', 'sourceweb' ), 'clipboard', number_format_i18n( $review_count ), sourceweb_btn( __( 'Review queue', 'sourceweb' ), 'arrow-right', array( 'href' => sourceweb_ui_url( 'review' ), 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo sourceweb_kpi( __( 'Workers with a problem', 'sourceweb' ), 'bot', number_format_i18n( $problems ), sourceweb_btn( __( 'Open workers', 'sourceweb' ), 'arrow-right', array( 'href' => sourceweb_ui_url( 'workers' ), 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';

	// The last seven days of fetched items (the figures the WordPress Dashboard box keeps).
	if ( function_exists( 'sourceweb_dash_widget_data' ) ) {
		$week   = (array) ( sourceweb_dash_widget_data()['week'] ?? array() );
		$points = array();
		foreach ( $week as $day => $n ) {
			$points[] = array( 'label' => (string) $day, 'value' => (float) ( $n ?? 0 ) );
		}
		echo sourceweb_h( 2, __( 'Items fetched, last 7 days', 'sourceweb' ), 'bar-chart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo array_filter( array_column( $points, 'value' ) ) ? sourceweb_chart( $points, __( 'Items fetched per day', 'sourceweb' ), 'bar' ) : sourceweb_state( 'empty', __( 'Nothing fetched yet', 'sourceweb' ), __( 'The chart appears after the workers have pushed their first items.', 'sourceweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	echo sourceweb_h( 2, __( 'Workers', 'sourceweb' ), 'bot' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( ! $workers ) {
		echo sourceweb_state( 'empty', __( 'No workers yet', 'sourceweb' ), __( 'Workers run outside WordPress and report here when they start and end.', 'sourceweb' ), sourceweb_btn( __( 'Open workers', 'sourceweb' ), 'bot', array( 'href' => sourceweb_ui_url( 'workers' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		$tone = array(
			'failed'  => array( 'error', __( 'Failed', 'sourceweb' ) ),
			'late'    => array( 'warning', __( 'Late', 'sourceweb' ) ),
			'running' => array( 'running', __( 'Running', 'sourceweb' ) ),
			'ok'      => array( 'success', __( 'Working', 'sourceweb' ) ),
			'off'     => array( 'neutral', __( 'Not running', 'sourceweb' ) ),
		);
		echo '<ul class="sourceweb-rows">';
		foreach ( $workers as $w ) {
			$t = $tone[ $w['status'] ] ?? $tone['off'];
			echo '<li class="sourceweb-row"><span class="sourceweb-row__mark"><span class="sourceweb-brand" aria-hidden="true">' . sourceweb_icon( 'bot' ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an icon.
			/* translators: %s: date and time of the last run, or "never". */
			echo '<div class="sourceweb-row__main"><h3 class="sourceweb-row__name">' . esc_html( (string) $w['name'] ) . '</h3><p class="sourceweb-row__desc">' . esc_html( sprintf( __( 'Last run: %s', 'sourceweb' ), $w['last'] ? wp_date( 'j M, g:i a', (int) $w['last'] ) : __( 'never', 'sourceweb' ) ) ) . '</p></div>';
			echo '<div class="sourceweb-row__status">' . sourceweb_pill( $t[0], $t[1] ) . '</div><div class="sourceweb-row__actions"></div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</ul>';
	}

	if ( function_exists( 'sourceweb_section_dashboard_pictures' ) && current_user_can( 'manage_options' ) ) {
		echo sourceweb_h( 2, __( 'Pictures', 'sourceweb' ), 'image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		sourceweb_section_dashboard_pictures();
	}
}
