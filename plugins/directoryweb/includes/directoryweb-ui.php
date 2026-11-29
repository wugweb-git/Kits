<?php
/**
 * DirectoryWeb's screens on the Kits admin shell (docs/plugins/directoryweb-plan.md §2), the default since 12 Nov 2026.
 *
 * Addresses:
 *   admin.php?page=directoryweb                              Dashboard   manage_directoryweb (directoryweb-caps.php)
 *   edit.php?post_type=<listing type>&page=directoryweb-claims              Claims      manage_directoryweb (menu: Fluent Forms → Claims)
 *   admin.php?page=directoryweb-settings                      Settings    manage_options
 *
 * One claim (&entry=) and the notice after a review (&done=) are server-rendered on the Claims address
 * (claims-review.php). Every screen is a plain server-rendered WordPress screen (standalone-screens.php), fed by the same data as the directoryweb/v1 routes (directoryweb-rest.php).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DIRECTORYWEB_PAGE          = 'directoryweb';
const DIRECTORYWEB_SETTINGS_PAGE = 'directoryweb-settings';

/** Which screen each page is, with its capability. */
function directoryweb_ui_screens(): array {
	return array(
		DIRECTORYWEB_PAGE          => array( 'dashboard', DIRECTORYWEB_CAP ),
		'directoryweb-claims'       => array( 'claims', DIRECTORYWEB_CAP ),
		DIRECTORYWEB_SETTINGS_PAGE => array( 'settings', 'manage_options' ),
		DIRECTORYWEB_LISTINGS_PAGE => array( 'listings', DIRECTORYWEB_LISTINGS_CAP ),
		'directoryweb-types'       => array( 'types', 'manage_options' ),
		'directoryweb-schema'      => array( 'schema', 'manage_options' ),
		'directoryweb-forms'       => array( 'forms', 'manage_options' ),
		'directoryweb-transfer'    => array( 'transfer', 'manage_options' ),
	);
}

/**
 * Which new screen this request asks for: 'dashboard', 'claims', 'listings', 'settings' or ''.
 */
function directoryweb_ui_wanted(): string {
	$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show; nothing is saved here
	// One claim to review, and the notice after a review, are server-rendered (claims-review.php).
	if ( 'directoryweb-claims' === $page && ( isset( $_GET['entry'] ) || isset( $_GET['done'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same
		return '';
	}
	return directoryweb_ui_screens()[ $page ][0] ?? '';
}

/**
 * The new screen is on this request (its script enqueued). Set on admin_enqueue_scripts.
 *
 * @param bool|null $set Set the flag.
 */
function directoryweb_ui_ready( ?bool $set = null ): bool {
	static $ready = false;
	if ( null !== $set ) {
		$ready = $set;
	}
	return $ready;
}

/**
 * The address of a screen.
 *
 * @param string $screen 'dashboard', 'claims', 'listings' or 'settings'.
 */
function directoryweb_ui_url( string $screen ): string {
	$pages = array(
		'settings' => DIRECTORYWEB_SETTINGS_PAGE,
		'listings' => DIRECTORYWEB_LISTINGS_PAGE,
		'types'    => 'directoryweb-types',
		'schema'   => 'directoryweb-schema',
		'forms'    => 'directoryweb-forms',
		'transfer' => 'directoryweb-transfer',
	);
	if ( 'claims' === $screen ) {
		return add_query_arg(
			array(
				'post_type' => directoryweb_post_type(),
				'page'      => 'directoryweb-claims',
			),
			admin_url( 'edit.php' )
		);
	}
	return add_query_arg( 'page', $pages[ $screen ] ?? DIRECTORYWEB_PAGE, admin_url( 'admin.php' ) );
}

// Plugins → DirectoryWeb opens the Dashboard (owner, 12 Nov 2026: "Yes, add it", as the other Kits plugins); Settings
// opens from the Dashboard and lights the same item. Claims: Fluent Forms → Claims (claims-review.php).
add_action(
	'admin_menu',
	function () {
		// The Wugweb block (owner, 12 Nov 2026): Kits, DirectoryWeb, SourceWeb, RankWeb, InsightWeb, MailWeb, PlanWeb at 58.1-58.7,
		// after one separator (58.05), before WordPress's second separator (59).
		// The icon is the plugin's one-colour SVG as a data URI, which WordPress paints in the admin colour scheme.
		$icon = DIRECTORYWEB_DIR . 'assets/menu-icon.svg';
		$icon = is_readable( $icon ) ? 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $icon ) ) : 'dashicons-location-alt'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own small SVG file.
		add_menu_page( __( 'DirectoryWeb', 'directoryweb' ), __( 'DirectoryWeb', 'directoryweb' ), DIRECTORYWEB_CAP, DIRECTORYWEB_PAGE, 'directoryweb_dashboard_page', $icon, '58.2' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability (directoryweb-caps.php)
		$GLOBALS['admin_page_hooks'][ DIRECTORYWEB_PAGE ] = 'directoryweb'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screens' hook prefix (directoryweb_page_…), whatever the title.
		if ( ! isset( $GLOBALS['menu']['58.05'] ) ) {
			$GLOBALS['menu']['58.05'] = array( '', 'read', 'separator-wugweb', '', 'wp-menu-separator', 'separator-wugweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one separator above the block, as core adds its own.
		}
		add_submenu_page( DIRECTORYWEB_PAGE, __( 'DirectoryWeb', 'directoryweb' ), __( 'Dashboard', 'directoryweb' ), DIRECTORYWEB_CAP, DIRECTORYWEB_PAGE, 'directoryweb_dashboard_page' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- as above
		add_submenu_page( DIRECTORYWEB_PAGE, __( 'Directory listings', 'directoryweb' ), __( 'Listings', 'directoryweb' ), DIRECTORYWEB_LISTINGS_CAP, DIRECTORYWEB_LISTINGS_PAGE, 'directoryweb_listings_page' );
		add_submenu_page( DIRECTORYWEB_PAGE, __( 'DirectoryWeb settings', 'directoryweb' ), __( 'Settings', 'directoryweb' ), 'manage_options', DIRECTORYWEB_SETTINGS_PAGE, 'directoryweb_settings_page' );
		foreach ( array(
			'types'    => array( 'directoryweb-types', __( 'Listing Types', 'directoryweb' ) ),
			'schema'   => array( 'directoryweb-schema', __( 'Schema & Fields', 'directoryweb' ) ),
			'forms'    => array( 'directoryweb-forms', __( 'Form Integrations', 'directoryweb' ) ),
			'transfer' => array( 'directoryweb-transfer', __( 'Import / Export', 'directoryweb' ) ),
		) as $directoryweb_screen => $directoryweb_item ) {
			add_submenu_page(
				DIRECTORYWEB_PAGE,
				$directoryweb_item[1],
				$directoryweb_item[1],
				'manage_options',
				$directoryweb_item[0],
				static function () use ( $directoryweb_screen, $directoryweb_item ) {
					if ( directoryweb_ui_page( $directoryweb_screen ) ) {
						return;
					}
					directoryweb_missing_page( $directoryweb_item[1], $directoryweb_screen );
				}
			);
		}
	}
);

// The menu's order: Dashboard, Listings, Listing Types, Schema & Fields, Form Integrations, Claims, Import / Export,
// Settings; any other item (Place intros) after them. Claims is added elsewhere (claims-review.php), so this runs last.
add_action(
	'admin_menu',
	function () {
		global $submenu;
		if ( empty( $submenu[ DIRECTORYWEB_PAGE ] ) ) {
			return;
		}
		$order = array( DIRECTORYWEB_PAGE, DIRECTORYWEB_LISTINGS_PAGE, 'directoryweb-types', 'directoryweb-schema', 'directoryweb-forms', 'directoryweb-claims', DIRECTORYWEB_CLAIMS_LINK, 'directoryweb-transfer', DIRECTORYWEB_SETTINGS_PAGE );
		$rank  = static function ( $item ) use ( $order ) {
			$i = array_search( $item[2], $order, true );
			return false === $i ? count( $order ) : $i;
		};
		$items = array_values( $submenu[ DIRECTORYWEB_PAGE ] );
		usort( $items, static fn( $a, $b ) => $rank( $a ) <=> $rank( $b ) );
		$submenu[ DIRECTORYWEB_PAGE ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering this plugin's own submenu
	},
	999
);

// One top-level menu for the plugin (WordPress Plugin Handbook): the listing type sits under DirectoryWeb instead of a
// second top-level "Directory" item beside it. Only the menu placement changes — the listings, their data, the Fluent
// Forms claims and the theme are untouched; the native All listings / Add listing screens still open at their URLs
// (DirectoryWeb → Listings, and the editor), and Claims stays where it is (Fluent Forms → Claims when active).
// NOTE: the site's admin IA groups content types at the top (animal-writes-core/includes/admin-ia.php, owner 12 Nov
// 2026), so this moves "Directory" out of that top group into the DirectoryWeb product menu. Owner to review and
// verify on staging before shipping. Prepared on a branch; nothing deploys from here.
add_filter(
	'register_post_type_args',
	function ( $args, $type ) {
		if ( directoryweb_post_type() === $type ) {
			$args['show_in_menu'] = false;
		}
		return $args;
	},
	20, // After the legacy Core plugin's own register_post_type_args filter (priority 10).
	2
);
add_filter(
	'parent_file',
	function ( $parent_file ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && directoryweb_post_type() === $screen->post_type ? DIRECTORYWEB_PAGE : $parent_file;
	}
);
add_filter(
	'submenu_file',
	function ( $submenu ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && directoryweb_post_type() === $screen->post_type ? DIRECTORYWEB_LISTINGS_PAGE : $submenu;
	}
);

/**
 * The plugin's tab bar, one row: Dashboard, Listings, Setup, Claims, Import / Export and Settings, then More from Kits, always
 * last (more-from-kits.php). Setup holds Listing Types, Schema & Fields, Form Integrations and Place intros: they show as a
 * row of buttons under the tab bar while one of them is open (directoryweb-components.php).
 *
 * @param string $screen The open screen's slug ('' when none of them is open; a Setup screen opens the Setup tab).
 * @return array [ { slug, label, url, current } ].
 */
function directoryweb_ui_tabs( string $screen ): array {
	$in_setup = in_array( $screen, array( 'types', 'schema', 'forms', 'place-intros' ), true );
	$tab      = static fn( $slug, $label, $url ) => array(
		'slug'    => $slug,
		'label'   => $label,
		'url'     => $url,
		'current' => $slug === $screen || ( 'setup' === $slug && $in_setup ),
	);
	$tabs     = array(
		$tab( 'dashboard', __( 'Dashboard', 'directoryweb' ), directoryweb_ui_url( 'dashboard' ) ),
		$tab( 'listings', __( 'Listings', 'directoryweb' ), current_user_can( DIRECTORYWEB_LISTINGS_CAP ) ? directoryweb_ui_url( 'listings' ) : add_query_arg( 'post_type', directoryweb_post_type(), admin_url( 'edit.php' ) ) ),
	);
	if ( current_user_can( 'manage_options' ) ) {
		$tabs[] = $tab( 'setup', __( 'Setup', 'directoryweb' ), directoryweb_ui_url( 'types' ) );
	}
	$tabs[] = $tab( 'claims', __( 'Claims', 'directoryweb' ), directoryweb_ui_url( 'claims' ) );
	if ( current_user_can( 'manage_options' ) ) {
		$tabs[] = $tab( 'transfer', __( 'Import / Export', 'directoryweb' ), directoryweb_ui_url( 'transfer' ) );
		$tabs[] = $tab( 'settings', __( 'Settings', 'directoryweb' ), directoryweb_ui_url( 'settings' ) );
	}
	return function_exists( 'directoryweb_more_tab' ) ? directoryweb_more_tab( $tabs ) : $tabs;
}

// The shared page top on every DirectoryWeb screen (H1 = plugin name, meta line, one row of icon tabs, the Setup sub-row).
// more-from-kits.php (generated, shared by the Kits plugins) prints a flat strip of one tab for each menu item: it is taken off
// here, so a screen has one top and the ten menu items fold into the seven tabs.
add_action(
	'in_admin_header',
	function () {
		global $wp_filter;
		if ( isset( $wp_filter['in_admin_header'] ) ) {
			foreach ( $wp_filter['in_admin_header']->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $cb ) {
					if ( $cb['function'] instanceof Closure && 'more-from-kits.php' === basename( (string) ( new ReflectionFunction( $cb['function'] ) )->getFileName() ) ) {
						remove_action( 'in_admin_header', $cb['function'], $priority );
					}
				}
			}
		}
	},
	0
);
add_action(
	'in_admin_header',
	function () {
		$screen = directoryweb_current_screen();
		if ( '' === $screen ) {
			return;
		}
		if ( 'more' === $screen && function_exists( 'directoryweb_more_allowed' ) && ! directoryweb_more_allowed() ) {
			return;
		}
		directoryweb_print_head( $screen );
	},
	5
);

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

/** DirectoryWeb's own screens: the shared admin layout loads on them alone. */
function directoryweb_is_own_screen(): bool {
	return '' !== directoryweb_current_screen();
}
add_filter(
	'admin_body_class',
	function ( $classes ) {
		return directoryweb_is_own_screen() ? $classes . ' pw-ui' : $classes;
	}
);
add_action(
	'admin_enqueue_scripts',
	function () {
		if ( directoryweb_is_own_screen() ) {
			wp_enqueue_style( 'directoryweb-admin-ui', plugins_url( 'assets/admin.css', DIRECTORYWEB_FILE ), array(), DIRECTORYWEB_VERSION . '-ui3' );
			wp_enqueue_script( 'directoryweb-ui', plugins_url( 'assets/js/directoryweb-ui.js', DIRECTORYWEB_FILE ), array(), DIRECTORYWEB_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
);

// The list of listings is WordPress's own screen: under the shared page top its title is a second-level heading, so the page has one H1.
add_action(
	'load-edit.php',
	function () {
		if ( 'listings' !== directoryweb_current_screen() ) {
			return;
		}
		ob_start(
			static function ( $html ) {
				return (string) preg_replace( '#<h1 class="wp-heading-inline">(.*?)</h1>#s', '<h2 class="wp-heading-inline">$1</h2>', (string) $html, 1 );
			}
		);
	}
);

/** The screen at admin.php?page=directoryweb-more: the other Kits plugins as rows, under the shared page top. */
function directoryweb_more_screen(): void {
	if ( ! function_exists( 'directoryweb_more_allowed' ) || ! directoryweb_more_allowed() ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', 'directoryweb' ), 403 );
	}
	directoryweb_screen_open();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result word only; nothing is changed by reading it.
	$done = isset( $_GET['directoryweb_more'] ) ? sanitize_key( wp_unslash( $_GET['directoryweb_more'] ) ) : '';
	if ( 'activated' === $done || 'failed' === $done ) {
		wp_admin_notice( esc_html( 'activated' === $done ? __( 'Activated.', 'directoryweb' ) : __( 'That did not work. Nothing was changed.', 'directoryweb' ) ), array( 'type' => 'activated' === $done ? 'success' : 'error', 'dismissible' => true ) );
	}
	echo directoryweb_h( 2, __( 'More from Kits', 'directoryweb' ), 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p>' . esc_html__( 'The other Kits plugins. Each works on its own, and they work better together.', 'directoryweb' ) . '</p>';
	echo directoryweb_more_cards(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	directoryweb_screen_close();
}
// The generated More from Kits screen prints its own heading and cards; this one prints the shared components instead.
add_action(
	'admin_menu',
	function () {
		if ( function_exists( 'directoryweb_more_page' ) ) {
			$hook = get_plugin_page_hookname( 'directoryweb-more', '' );
			remove_all_actions( $hook );
			add_action( $hook, 'directoryweb_more_screen' );
		}
	},
	102
);
