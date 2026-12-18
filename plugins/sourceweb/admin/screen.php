<?php
/**
 * SourceWeb's screen addresses, the Setup sub-navigation and the frame every page is drawn in: the header, the tab
 * bar, the notices, then the page (admin/pages/{tab}.php).
 *
 * Addresses:
 *   admin.php?page=sourceweb                            Dashboard          (manage_sourceweb)
 *   admin.php?page=sourceweb-review                     To review          (manage_sourceweb)
 *   admin.php?page=sourceweb-review&view=enrichment     Enrichment review  (manage_sourceweb; a view of To review)
 *   admin.php?page=sourceweb-sourcing                   Sources            (manage_options; &feed=<id|new>: the feed form)
 *   admin.php?page=sourceweb-sourcing&tab=keywords      Keywords           (manage_options)
 *   admin.php?page=sourceweb-sourcing&tab=rules         Rules              (manage_options)
 *   admin.php?page=sourceweb-sourcing&tab=ai            AI models          (manage_options)
 *   admin.php?page=sourceweb-sourcing&tab=workers       Workers            (manage_options)
 *   admin.php?page=sourceweb-sourcing&tab=logs          Logs               (manage_options; read-only), three views:
 *   admin.php?page=sourceweb-sourcing&tab=logs&view=rejected   Rejected (the default view)
 *   admin.php?page=sourceweb-sourcing&tab=logs&view=relay-log  Relay log
 *   admin.php?page=sourceweb-sourcing&tab=logs&view=log        Change log
 *   admin.php?page=sourceweb-sourcing&tab=settings      Settings           (manage_options)
 *
 * The sourceweb/v1 routes (routes.php) stay for the workers and for API clients; the screens call the same
 * functions in-process.
 *
 * @package sourceweb
 */


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The Sourcing page's tabs. */
const SOURCEWEB_UI_TABS = array( 'sources', 'keywords', 'rules', 'places', 'ai', 'workers', 'logs', 'skills', 'settings' );

/**
 * Which screen this request asks for: 'dashboard', 'review', 'enrichment', a tab of SOURCEWEB_UI_TABS or ''. An
 * unknown tab of the Sourcing page is Sources, its first screen. Enrichment review is To review's &view=enrichment (To
 * review itself for someone who may not open it).
 */
function sourceweb_ui_wanted(): string {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which screen to show; nothing is saved here
	$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) );
	$tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( SOURCEWEB_SRC_PAGE === $page ) {
		return in_array( $tab, SOURCEWEB_UI_TABS, true ) ? $tab : 'sources';
	}
	if ( 'sourceweb-review' === $page ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which view to show; nothing is saved here
		return 'enrichment' === sanitize_key( wp_unslash( $_GET['view'] ?? '' ) ) && current_user_can( SOURCEWEB_ENRICH_CAP ) ? 'enrichment' : 'review';
	}
	return array( SOURCEWEB_SRC_MENU => 'dashboard' )[ $page ] ?? '';
}

/** The capability each screen needs. */
function sourceweb_ui_caps(): array {
	return array(
		'dashboard'  => SOURCEWEB_REVIEW_CAP,
		'review'     => SOURCEWEB_REVIEW_CAP,
		'enrichment' => SOURCEWEB_ENRICH_CAP,
		'sources'    => SOURCEWEB_SRC_CAP,
		'keywords'   => SOURCEWEB_SRC_CAP,
		'rules'      => SOURCEWEB_SRC_CAP,
		'places'     => SOURCEWEB_SRC_CAP,
		'ai'         => SOURCEWEB_SRC_CAP,
		'workers'    => SOURCEWEB_SRC_CAP,
		'logs'       => SOURCEWEB_SRC_CAP,
		'skills'     => SOURCEWEB_SRC_CAP,
		'settings'   => SOURCEWEB_SRC_CAP,
	);
}

/**
 * The address of a screen.
 *
 * @param string $screen 'dashboard', 'review', 'enrichment', a tab of SOURCEWEB_UI_TABS or a log view (SOURCEWEB_SRC_LOG_VIEWS:
 *                       the Logs tab on that view).
 */
function sourceweb_ui_url( string $screen ): string {
	$q = array(
		'dashboard'  => array( 'page' => SOURCEWEB_SRC_MENU ),
		'review'     => array( 'page' => 'sourceweb-review' ),
		'enrichment' => array(
			'page' => 'sourceweb-review',
			'view' => 'enrichment',
		),
		'sources'    => array( 'page' => SOURCEWEB_SRC_PAGE ),
	)[ $screen ] ?? ( in_array( $screen, SOURCEWEB_UI_TABS, true ) ? array(
		'page' => SOURCEWEB_SRC_PAGE,
		'tab'  => $screen,
	) : ( in_array( $screen, SOURCEWEB_SRC_LOG_VIEWS, true ) ? array(
		'page' => SOURCEWEB_SRC_PAGE,
		'tab'  => SOURCEWEB_SRC_LOGS_TAB,
		'view' => $screen,
	) : array( 'page' => SOURCEWEB_SRC_MENU ) ) );
	return add_query_arg( $q, admin_url( 'admin.php' ) );
}

/** The screens folded under the Setup tab, in order: slug => label. Their addresses (admin.php?page=sourceweb-sourcing&tab=<slug>) are unchanged. */
function sourceweb_ui_setup_screens(): array {
	return array(
		'rules'   => __( 'Rules', 'sourceweb' ),
		'places'  => __( 'Places', 'sourceweb' ),
		'ai'      => __( 'AI models', 'sourceweb' ),
		'workers' => __( 'Workers', 'sourceweb' ),
	);
}

/**
 * The Setup sub-navigation: one button for each folded screen, the open one filled.
 *
 * @param string $screen The open screen's slug.
 */
function sourceweb_ui_setup_nav( string $screen ): void {
	if ( ! current_user_can( SOURCEWEB_SRC_CAP ) ) {
		return;
	}
	echo '<nav class="sourceweb-subnav" aria-label="' . esc_attr__( 'Setup screens', 'sourceweb' ) . '">';
	foreach ( sourceweb_ui_setup_screens() as $slug => $label ) {
		echo sourceweb_btn( $label, sourceweb_tab_icon( $slug ), array( 'href' => sourceweb_ui_url( $slug ), 'size' => 'sm', 'attrs' => $slug === $screen ? ' aria-current="page"' : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</nav>';
}

/** The name of each screen, as the meta line, the Help tab and the browser tab say it. */
function sourceweb_ui_screen_labels(): array {
	return array(
		'dashboard'  => __( 'Dashboard', 'sourceweb' ),
		'review'     => __( 'To review', 'sourceweb' ),
		'enrichment' => __( 'Enrichment review', 'sourceweb' ),
		'sources'    => __( 'Sources', 'sourceweb' ),
		'keywords'   => __( 'Keywords', 'sourceweb' ),
		'rules'      => __( 'Rules', 'sourceweb' ),
		'places'     => __( 'Places', 'sourceweb' ),
		'ai'         => __( 'AI models', 'sourceweb' ),
		'workers'    => __( 'Workers', 'sourceweb' ),
		'logs'       => __( 'Logs', 'sourceweb' ),
		'skills'     => __( 'Skills', 'sourceweb' ),
		'settings'   => __( 'Settings', 'sourceweb' ),
		'more'       => __( 'More from Kits', 'sourceweb' ),
	);
}

/**
 * Draw a screen: the shared header (plugin name, meta line, one row of icon tabs), the notices, then the screen itself.
 * The page callbacks call this after their capability check.
 *
 * @param string $screen 'dashboard', 'review', 'enrichment', 'more' or a tab of SOURCEWEB_UI_TABS.
 */
function sourceweb_ui_page( string $screen ): void {
	$labels = sourceweb_ui_screen_labels();
	$label  = $labels[ $screen ] ?? $labels['dashboard'];
	ob_start();
	echo '<div class="wrap">';
	sourceweb_ui_header( $label, $screen ); // admin/header.php
	echo '<hr class="wp-header-end">';
	if ( function_exists( 'sourceweb_scr_notice' ) ) {
		sourceweb_scr_notice(); // the line a form left (flash or code in the address), once, under the header
	}

	if ( in_array( $screen, array( 'review', 'enrichment' ), true ) ) {
		sourceweb_ui_review_nav( $screen );
	}
	if ( isset( sourceweb_ui_setup_screens()[ $screen ] ) ) {
		sourceweb_ui_setup_nav( $screen );
	}

	if ( 'more' === $screen ) {
		sourceweb_more_body();
	} elseif ( 'sources' === $screen && current_user_can( SOURCEWEB_SRC_CAP ) && '' !== sourceweb_ui_feed_arg() && function_exists( 'sourceweb_sources_edit_form' ) ) {
		sourceweb_section_sources_feed();
	} elseif ( in_array( $screen, array( 'sources', 'ai' ), true ) && current_user_can( 'manage_options' ) && function_exists( 'sourceweb_page_sources' ) ) {
		'sources' === $screen ? sourceweb_page_sources() : sourceweb_page_ai();
	} elseif ( 'settings' === $screen && current_user_can( 'manage_options' ) ) {
		sourceweb_page_settings();
	} elseif ( function_exists( 'sourceweb_scr_render' ) && sourceweb_scr_render( $screen ) ) {
		// Drawn: To review, Enrichment review, Keywords, Rules, Places, Workers and Logs (Rejected, Relay log, Change log) (one file per tab in admin/pages/).
	} else {
		sourceweb_page_dashboard();
	}
	echo '</div>';
	echo sourceweb_wrap_tables( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escapes its own output.
}

/**
 * A row of choice pills (links), one of them current: the views of a screen.
 *
 * @param array  $items Each: url, label, current (bool), count (int|null).
 * @param string $label Accessible name of the group.
 */
function sourceweb_ui_pills( array $items, string $label ): void {
	echo '<nav class="sourceweb-pills" aria-label="' . esc_attr( $label ) . '">';
	foreach ( $items as $i ) {
		echo '<a class="sourceweb-pill sourceweb-pill--choice" href="' . esc_url( (string) $i['url'] ) . '"' . ( ! empty( $i['current'] ) ? ' aria-current="true"' : '' ) . '>' . esc_html( (string) $i['label'] ) . ( isset( $i['count'] ) && null !== $i['count'] ? ' ' . sourceweb_count_pill( (int) $i['count'] ) : '' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the count pill is escaped where built.
	}
	echo '</nav>';
}

// The browser tab: "SourceWeb ‹ Screen ‹ site name".
add_filter(
	'admin_title',
	function ( $admin_title ) {
		if ( ! sourceweb_is_own_screen() ) {
			return $admin_title;
		}
		$screen = isset( $_GET['page'] ) && 'sourceweb-more' === sanitize_key( wp_unslash( $_GET['page'] ) ) ? 'more' : sourceweb_ui_wanted(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
		$label  = (string) ( sourceweb_ui_screen_labels()[ $screen ] ?? '' );
		return "SourceWeb \u{2039} " . ( '' !== $label ? $label . " \u{2039} " : '' ) . get_bloginfo( 'name' );
	},
	20
);
