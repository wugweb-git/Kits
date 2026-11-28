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
	return function_exists( 'sourceweb_more_tab' ) ? sourceweb_more_tab( $tabs ) : $tabs;
}

/**
 * Draw a screen: the title, the tab bar and the screen itself. The page callbacks call this after their capability check.
 *
 * @param string $screen 'dashboard', 'review', 'enrichment' or a tab of SOURCEWEB_UI_TABS.
 */
function sourceweb_ui_page( string $screen ): void {
	$titles = array(
		'dashboard'  => __( 'SourceWeb', 'sourceweb' ),
		'review'     => __( 'To review', 'sourceweb' ),
		'enrichment' => __( 'Enrichment review', 'sourceweb' ),
		'sources'    => __( 'Sources', 'sourceweb' ),
		'keywords'   => __( 'Keywords', 'sourceweb' ),
		'rules'      => __( 'Rules', 'sourceweb' ),
		'places'     => __( 'Places', 'sourceweb' ),
		'ai'         => __( 'AI models', 'sourceweb' ),
		'workers'    => __( 'Workers', 'sourceweb' ),
		'logs'       => __( 'Logs', 'sourceweb' ),
		'settings'   => __( 'SourceWeb settings', 'sourceweb' ),
	);
	$title = $titles[ $screen ] ?? $titles['dashboard'];
	echo '<div class="wrap">';
	echo '<h1>' . esc_html( $title ) . '</h1>';
	$tabs = sourceweb_ui_tabs( $screen );
	if ( count( $tabs ) > 1 ) {
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'SourceWeb screens', 'sourceweb' ) . '">';
		foreach ( $tabs as $t ) {
			echo '<a class="nav-tab' . ( ! empty( $t['current'] ) ? ' nav-tab-active' : '' ) . '" href="' . esc_url( (string) $t['url'] ) . '"' . ( ! empty( $t['current'] ) ? ' aria-current="page"' : '' ) . '>' . esc_html( (string) $t['label'] ) . '</a>';
		}
		echo '</nav>';
	}

	if ( in_array( $screen, array( 'review', 'enrichment' ), true ) ) {
		sourceweb_ui_review_nav( $screen );
	}

	if ( 'sources' === $screen && current_user_can( SOURCEWEB_SRC_CAP ) && '' !== sourceweb_ui_feed_arg() && function_exists( 'sourceweb_sources_edit_form' ) ) {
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
}

/**
 * To review's sub-navigation (links): the queue, and Enrichment review with its count, for someone who may open it.
 *
 * @param string $screen 'review' or 'enrichment'.
 */
function sourceweb_ui_review_nav( string $screen ): void {
	if ( ! current_user_can( SOURCEWEB_ENRICH_CAP ) || ! current_user_can( SOURCEWEB_REVIEW_CAP ) ) {
		return;
	}
	$n     = function_exists( 'sourceweb_enrich_pending_count' ) ? sourceweb_enrich_pending_count() : 0;
	$views = array(
		'review'     => __( 'To review', 'sourceweb' ),
		'enrichment' => __( 'Enrichment review', 'sourceweb' ) . ( $n > 0 ? ' (' . number_format_i18n( $n ) . ')' : '' ),
	);
	$links = array();
	foreach ( $views as $k => $label ) {
		$links[] = $k === $screen
			? '<strong aria-current="page">' . esc_html( $label ) . '</strong>'
			: '<a href="' . esc_url( sourceweb_ui_url( $k ) ) . '">' . esc_html( $label ) . '</a>';
	}
	echo '<nav class="sourceweb-review-nav" aria-label="' . esc_attr__( 'To review views', 'sourceweb' ) . '"><p>' . implode( ' | ', $links ) . '</p></nav>'; // phpcs:ignore WordPress.Security.EscapeOutput -- each link is escaped above.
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

/** Settings: the modes, the backfill date and the uninstall box (Settings API forms, administrators only). */
function sourceweb_ui_settings_screen(): void {
	if ( function_exists( 'sourceweb_scr_notice' ) ) {
		sourceweb_scr_notice(); // the line a Search data form left
	}
	echo '<div class="card" style="max-width:800px; padding:20px; margin-top:20px;">';
	sourceweb_modes_form();
	echo '<hr style="margin:24px 0;">';
	settings_errors( 'sourceweb_backfill_floor' );
	settings_errors( 'sourceweb_src_reset' ); // "Defaults restored." after a reset below
	echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	settings_fields( 'sourceweb_src_backfill' );
	do_settings_sections( 'sourceweb-src-backfill' );
	submit_button( __( 'Save backfill date', 'sourceweb' ) );
	echo '</form>';
	sourceweb_reset_form( 'backfill' );
	echo '<hr style="margin:24px 0;">';
	sourceweb_search_settings_section(); // Search data (optional): who provides it, and the manual CSV import
	echo '<hr style="margin:24px 0;">';
	echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	settings_fields( 'sourceweb_src_uninstall' );
	do_settings_sections( 'sourceweb-src-uninstall' );
	submit_button( __( 'Save uninstall setting', 'sourceweb' ) );
	echo '</form>';
	sourceweb_reset_form( 'uninstall' );
	echo '</div>';
}

/** The Dashboard: the counts, and the workers' last runs. */
function sourceweb_ui_dashboard(): void {
	$cfg          = function_exists( 'sourceweb_sources_config' ) ? sourceweb_sources_config() : array();
	$num_sources  = count( (array) ( $cfg['sources'] ?? array() ) );
	$num_feeds    = count( (array) ( $cfg['feeds'] ?? array() ) );
	$review_count = function_exists( 'sourceweb_review_count' ) ? sourceweb_review_count() : 0;

	echo '<div class="notice notice-info inline"><p>' . esc_html__( 'SourceWeb does not fetch feeds inside WordPress: external workers read your sources and push the items to this site.', 'sourceweb' ) . '</p></div>';
	echo '<div style="display:flex; gap:16px; margin-top:20px; flex-wrap:wrap;">';
	echo '<div class="card" style="flex:1; min-width:200px; padding:16px;">';
	echo '<h2 style="margin-top:0;">' . esc_html__( 'Configured Sources', 'sourceweb' ) . '</h2>';
	echo '<p style="font-size:32px; font-weight:600; margin:10px 0;">' . esc_html( number_format_i18n( $num_sources ) ) . '</p>';
	echo '<p><a href="' . esc_url( sourceweb_ui_url( 'sources' ) ) . '" class="button button-secondary">' . esc_html__( 'Manage Sources', 'sourceweb' ) . '</a></p>';
	echo '</div>';

	echo '<div class="card" style="flex:1; min-width:200px; padding:16px;">';
	echo '<h2 style="margin-top:0;">' . esc_html__( 'Active Feeds', 'sourceweb' ) . '</h2>';
	echo '<p style="font-size:32px; font-weight:600; margin:10px 0;">' . esc_html( number_format_i18n( $num_feeds ) ) . '</p>';
	echo '<p><a href="' . esc_url( sourceweb_ui_url( 'rules' ) ) . '" class="button button-secondary">' . esc_html__( 'View Rules', 'sourceweb' ) . '</a></p>';
	echo '</div>';

	echo '<div class="card" style="flex:1; min-width:200px; padding:16px;">';
	echo '<h2 style="margin-top:0;">' . esc_html__( 'To Review', 'sourceweb' ) . '</h2>';
	echo '<p style="font-size:32px; font-weight:600; margin:10px 0;">' . esc_html( number_format_i18n( $review_count ) ) . '</p>';
	echo '<p><a href="' . esc_url( sourceweb_ui_url( 'review' ) ) . '" class="button button-secondary">' . esc_html__( 'Review Queue', 'sourceweb' ) . '</a></p>';
	echo '</div>';
	echo '</div>';

	if ( function_exists( 'sourceweb_cc0_site_check' ) && current_user_can( 'manage_options' ) ) {
		echo '<div class="card" style="margin-top:20px; padding:16px;"><h2 style="margin-top:0;">' . esc_html__( 'Pictures', 'sourceweb' ) . '</h2>';
		sourceweb_cc0_site_check();
		echo '</div>';
	}

	if ( function_exists( 'sourceweb_sourcing_dash_workers' ) ) {
		$workers = sourceweb_sourcing_dash_workers();
		if ( ! empty( $workers ) ) {
			echo '<div class="card" style="margin-top:20px; padding:16px;">';
			echo '<h2 style="margin-top:0;">' . esc_html__( 'Worker Status', 'sourceweb' ) . '</h2>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Worker', 'sourceweb' ) . '</th><th>' . esc_html__( 'Last Run', 'sourceweb' ) . '</th><th>' . esc_html__( 'Status', 'sourceweb' ) . '</th></tr></thead><tbody>';
			foreach ( $workers as $w ) {
				echo '<tr>';
				echo '<td>' . esc_html( $w['name'] ) . '</td>';
				echo '<td>' . esc_html( $w['last'] ? wp_date( 'j M, g:i a', $w['last'] ) : __( 'never', 'sourceweb' ) ) . '</td>';
				echo '<td>' . esc_html( ucfirst( $w['status'] ) ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}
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
 * The "Reset this section" button, in a form of its own under the section's form. The browser asks before it is sent.
 *
 * @param string $section A key of sourceweb_reset_sections().
 */
function sourceweb_reset_form( string $section ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="sourceweb_reset_section"><input type="hidden" name="section" value="' . esc_attr( $section ) . '">';
	wp_nonce_field( 'sourceweb_reset_section_' . $section, '_wpnonce', false );
	printf(
		'<p><button type="submit" class="button" data-sourceweb-confirm="%1$s">%2$s</button></p>',
		esc_attr( 'Reset this section to its defaults?' ),
		esc_html( 'Reset this section' )
	);
	echo '</form>';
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

// Checkboxes and radios on this plugin's classic admin screens: a label that wraps one is at least 24 x 24 px to hit
// (WCAG 2.5.8). The input keeps WordPress's look, and a core list table's own check column is left as it is.
add_action(
	'admin_enqueue_scripts',
	function () {
		if ( ! sourceweb_is_own_screen() ) {
			return;
		}
		wp_register_style( 'sourceweb-hit-area', false, array(), '1' );
		wp_enqueue_style( 'sourceweb-hit-area' );
		wp_add_inline_style( 'sourceweb-hit-area', '.wrap label:has(> input[type=checkbox]):not(.screen-reader-text),.wrap label:has(> input[type=radio]):not(.screen-reader-text){display:inline-flex;align-items:center;gap:6px;min-height:24px;min-width:24px;padding-block:4px;box-sizing:border-box}.wrap .wp-list-table label:has(> input[type=checkbox]),.wrap .wp-list-table label:has(> input[type=radio]){display:revert;min-height:0;min-width:0;padding-block:0;gap:0}' );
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
			wp_enqueue_style( 'sourceweb-admin-ui', plugins_url( 'assets/admin.css', SOURCEWEB_FILE ), array(), SOURCEWEB_VERSION . '-ui2' );
			wp_enqueue_script( 'sourceweb-ui', plugins_url( 'assets/js/sourceweb-ui.js', SOURCEWEB_FILE ), array(), SOURCEWEB_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
);
