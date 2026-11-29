<?php
/**
 * SourceWeb's screen addresses, tab bar and page frame. The screens are plain WordPress admin pages drawn on the server
 * (sourceweb-screens-basic.php, sourceweb-screens.php, sourceweb-screens-config.php, and the settings forms below).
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
 * The sourceweb/v1 routes (sourceweb-rest.php) stay for the workers and for API clients; the screens call the same
 * functions in-process.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The Sourcing page's tabs. */
const SOURCEWEB_UI_TABS = array( 'sources', 'keywords', 'rules', 'places', 'ai', 'workers', 'logs', 'settings' );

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

/**
 * The plugin's tab bar, in menu order, with More from Kits last (more-from-kits.php). Enrichment review is not a tab: it is
 * a view of To review (sourceweb_ui_review_nav()), so the bar stays on one row.
 *
 * @param string $screen The open screen's slug ('' when none of them is open).
 * @return array [ { slug, label, url, current } ].
 */
function sourceweb_ui_tabs( string $screen ): array {
	// The tabs in menu order, with the menu's names (admin-menu.php, menu-model.php).
	$order = array(
		'dashboard'  => __( 'Dashboard', 'sourceweb' ),
		'review'     => __( 'To review', 'sourceweb' ), // also the tab of its Enrichment review view
		'sources'    => __( 'Sources', 'sourceweb' ),
		'keywords'   => __( 'Keywords', 'sourceweb' ),
		'rules'      => __( 'Rules', 'sourceweb' ),
		'ai'         => __( 'AI models', 'sourceweb' ),
		'places'     => __( 'Places', 'sourceweb' ),
		'workers'    => __( 'Workers', 'sourceweb' ),
		'logs'       => __( 'Logs', 'sourceweb' ),
		'settings'   => __( 'Settings', 'sourceweb' ),
	);
	$caps  = sourceweb_ui_caps();
	$tabs  = array();
	foreach ( $order as $slug => $label ) {
		if ( ! current_user_can( $caps[ $slug ] ) ) {
			continue;
		}
		$tabs[] = array(
			'slug'    => $slug,
			'label'   => $label,
			'url'     => sourceweb_ui_url( $slug ),
			'current' => $slug === $screen || ( 'review' === $slug && 'enrichment' === $screen ),
		);
	}
	return function_exists( 'sourceweb_more_tab' ) ? sourceweb_more_tab( $tabs, 'more' === $screen ) : $tabs;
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
	echo '<header class="sourceweb-head"><h1 class="sourceweb-head__title">' . esc_html__( 'SourceWeb', 'sourceweb' ) . '</h1><p class="sourceweb-head__meta">' . sourceweb_head_meta( $label ) . '</p></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	$tabs = sourceweb_ui_tabs( $screen );
	if ( count( $tabs ) > 1 ) {
		echo '<nav class="nav-tab-wrapper sourceweb-tabs" aria-label="' . esc_attr__( 'SourceWeb screens', 'sourceweb' ) . '">';
		foreach ( $tabs as $t ) {
			echo '<a class="nav-tab' . ( ! empty( $t['current'] ) ? ' nav-tab-active' : '' ) . '" href="' . esc_url( (string) $t['url'] ) . '"' . ( ! empty( $t['current'] ) ? ' aria-current="page"' : '' ) . '>' . sourceweb_label( sourceweb_tab_icon( (string) $t['slug'] ), (string) $t['label'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an icon and an escaped label.
		}
		echo '</nav>';
	}
	echo '<hr class="wp-header-end">';
	if ( function_exists( 'sourceweb_scr_notice' ) ) {
		sourceweb_scr_notice(); // the line a form left (flash or code in the address), once, under the header
	}

	if ( in_array( $screen, array( 'review', 'enrichment' ), true ) ) {
		sourceweb_ui_review_nav( $screen );
	}

	if ( 'more' === $screen ) {
		sourceweb_ui_more_screen();
	} elseif ( 'sources' === $screen && current_user_can( SOURCEWEB_SRC_CAP ) && '' !== sourceweb_ui_feed_arg() && function_exists( 'sourceweb_sources_edit_form' ) ) {
		sourceweb_ui_feed_form();
	} elseif ( in_array( $screen, array( 'sources', 'ai' ), true ) && current_user_can( 'manage_options' ) && function_exists( 'sourceweb_scr_basic_sources_screen' ) ) {
		'sources' === $screen ? sourceweb_scr_basic_sources_screen() : sourceweb_scr_basic_ai_screen();
	} elseif ( 'settings' === $screen && current_user_can( 'manage_options' ) ) {
		sourceweb_ui_settings_screen();
	} elseif ( function_exists( 'sourceweb_scr_render' ) && sourceweb_scr_render( $screen ) ) {
		// Drawn: To review, Enrichment review, Keywords, Rules, Places, Workers and Logs (Rejected, Relay log, Change log) (sourceweb-screens.php, sourceweb-screens-config.php).
	} else {
		sourceweb_ui_dashboard();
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

/**
 * To review's sub-navigation: the queue, and Enrichment review with its count, for someone who may open it.
 *
 * @param string $screen 'review' or 'enrichment'.
 */
function sourceweb_ui_review_nav( string $screen ): void {
	if ( ! current_user_can( SOURCEWEB_ENRICH_CAP ) || ! current_user_can( SOURCEWEB_REVIEW_CAP ) ) {
		return;
	}
	$n = function_exists( 'sourceweb_enrich_pending_count' ) ? sourceweb_enrich_pending_count() : 0;
	sourceweb_ui_pills(
		array(
			array(
				'url'     => sourceweb_ui_url( 'review' ),
				'label'   => __( 'To review', 'sourceweb' ),
				'current' => 'review' === $screen,
				'count'   => null,
			),
			array(
				'url'     => sourceweb_ui_url( 'enrichment' ),
				'label'   => __( 'Enrichment review', 'sourceweb' ),
				'current' => 'enrichment' === $screen,
				'count'   => $n > 0 ? $n : null,
			),
		),
		__( 'To review views', 'sourceweb' )
	);
}

/** The feed in the address (Sources &feed=<id|new>), or ''. */
function sourceweb_ui_feed_arg(): string {
	return sanitize_key( wp_unslash( $_GET['feed'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which feed to show; nothing is saved here
}

/**
 * The feed form (Sources &feed=<id|new>, with &type= and &host=): sourceweb_sources_edit_form()'s output, so Add Feed and
 * Update post to the same admin-post handler (sourceweb_sourcing_save_feeds), with its nonce.
 */
function sourceweb_ui_feed_form(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which feed to show; nothing is saved here
	sourceweb_sources_edit_form( sourceweb_ui_feed_arg(), sanitize_key( wp_unslash( $_GET['type'] ?? '' ) ), sourceweb_sourcing_norm_host( sanitize_text_field( wp_unslash( $_GET['host'] ?? '' ) ) ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}

/**
 * Settings: the publishing switch, the backfill date, the search data and the uninstall box, each a section with its own h2 and
 * its own form (Settings API forms, administrators only).
 */
function sourceweb_ui_settings_screen(): void {
	settings_errors(); // "Settings saved." and the messages of the forms below, as notices (the first becomes a toast)
	echo '<div class="sourceweb-sections">';

	echo '<section class="sourceweb-section" id="publishing">' . sourceweb_h( 2, __( 'Publishing', 'sourceweb' ), 'shield-check' ) . '<div class="sourceweb-section__body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	sourceweb_modes_form();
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
	sourceweb_search_settings_section(); // who provides it, and the manual CSV import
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

/** The Dashboard: the counts, the last seven days, the workers and the pictures. */
function sourceweb_ui_dashboard(): void {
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

	if ( function_exists( 'sourceweb_cc0_site_check' ) && current_user_can( 'manage_options' ) ) {
		echo sourceweb_h( 2, __( 'Pictures', 'sourceweb' ), 'image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		sourceweb_cc0_site_check();
	}
}

// SourceWeb → Settings → Uninstall: whether deleting SourceWeb also deletes its own data (uninstall.php). Off by
// default. Registered on init, so the REST API has it too; the box is a Settings API form (sourceweb_ui_settings_screen()).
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

/** SourceWeb's own screens: the shared admin layout loads on them alone. */
function sourceweb_is_own_screen(): bool {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen
	return '' !== $page && 0 === strpos( $page, 'sourceweb' );
}
add_filter(
	'admin_body_class',
	function ( $classes ) {
		return sourceweb_is_own_screen() ? $classes . ' pw-ui' : $classes;
	}
);
add_action(
	'admin_enqueue_scripts',
	function () {
		if ( sourceweb_is_own_screen() ) {
			wp_enqueue_style( 'sourceweb-admin-ui', plugins_url( 'assets/admin.css', SOURCEWEB_FILE ), array(), SOURCEWEB_VERSION . '-ui3' );
			wp_enqueue_script( 'sourceweb-ui', plugins_url( 'assets/js/sourceweb-ui.js', SOURCEWEB_FILE ), array(), SOURCEWEB_VERSION . '-ui3', array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
);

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

/* ---------- More from Kits, in the same page frame ---------- */

/** The cards of More from Kits: one for each of the other plugins, with one button. */
function sourceweb_ui_more_screen(): void {
	$words = array(
		'active'    => array( 'success', __( 'Active on this site', 'sourceweb' ) ),
		'installed' => array( 'warning', __( 'Installed, not active', 'sourceweb' ) ),
		'none'      => array( 'neutral', __( 'Not installed', 'sourceweb' ) ),
	);
	echo '<p class="sourceweb-meta">' . esc_html__( 'The other Kits plugins. Each works on its own, and they work better together.', 'sourceweb' ) . '</p>';
	echo '<ul class="sourceweb-rows">';
	foreach ( sourceweb_more_products() as $folder => $p ) {
		list( $state ) = sourceweb_more_state( $folder );
		echo '<li class="sourceweb-row"><span class="sourceweb-row__mark">' . sourceweb_brand_chip( 'kits-' . $folder, $p[0] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<div class="sourceweb-row__main"><h3 class="sourceweb-row__name">' . esc_html( $p[0] ) . '</h3><p class="sourceweb-row__desc">' . esc_html( $p[1] ) . '</p></div>';
		echo '<div class="sourceweb-row__status">' . sourceweb_pill( $words[ $state ][0], $words[ $state ][1] ) . '</div><div class="sourceweb-row__actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( 'active' === $state ) {
			/* translators: %s: plugin name. */
			echo sourceweb_btn( __( 'Open', 'sourceweb' ), 'arrow-right', array( 'href' => admin_url( 'admin.php?page=' . $p[3] ), 'size' => 'sm', 'aria_label' => sprintf( __( 'Open %s', 'sourceweb' ), $p[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} elseif ( 'installed' === $state ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sourceweb_more_activate"><input type="hidden" name="folder" value="' . esc_attr( $folder ) . '">';
				wp_nonce_field( 'sourceweb_more_activate_' . $folder );
				/* translators: %s: plugin name. */
				echo sourceweb_btn( __( 'Activate', 'sourceweb' ), 'power', array( 'type' => 'submit', 'variant' => 'primary', 'size' => 'sm', 'aria_label' => sprintf( __( 'Activate %s', 'sourceweb' ), $p[0] ) ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			}
		} else {
			/* translators: %s: plugin name. */
			echo sourceweb_btn( __( 'Get it', 'sourceweb' ), 'external-link', array( 'href' => $p[2], 'target' => '_blank', 'size' => 'sm', 'aria_label' => sprintf( __( 'Get %s', 'sourceweb' ), $p[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</div></li>';
	}
	echo '</ul>';
}

/** The screen at admin.php?page=sourceweb-more, drawn in the plugin's own page frame (the header and tabs of every screen). */
function sourceweb_ui_more_page(): void {
	if ( ! function_exists( 'sourceweb_more_allowed' ) || ! sourceweb_more_allowed() ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', 'sourceweb' ), 403 );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result word only; nothing is changed by reading it.
	$done = isset( $_GET['sourceweb_more'] ) ? sanitize_key( wp_unslash( $_GET['sourceweb_more'] ) ) : '';
	if ( 'activated' === $done || 'failed' === $done ) {
		sourceweb_scr_flash( 'activated' === $done ? 'success' : 'error', 'activated' === $done ? __( 'Activated.', 'sourceweb' ) : __( 'That did not work. Nothing was changed.', 'sourceweb' ) );
	}
	sourceweb_ui_page( 'more' );
}

// The page is registered with no parent by more-from-kits.php (a generated file); its page callback is swapped for the frame above.
add_action(
	'admin_menu',
	function () {
		if ( function_exists( 'sourceweb_more_allowed' ) && sourceweb_more_allowed() ) {
			remove_submenu_page( '', 'sourceweb-more' );
			remove_action( get_plugin_page_hookname( 'sourceweb-more', '' ), 'sourceweb_more_page' ); // The generated page callback stays on its hook until it is removed here.
			add_submenu_page( '', __( 'More from Kits', 'sourceweb' ), '', 'install_plugins', 'sourceweb-more', 'sourceweb_ui_more_page' );
		}
	},
	102
);
