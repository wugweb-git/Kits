<?php
/**
 * DirectoryWeb's menu: the screens and their addresses, the menu items and their order, and the listing type under
 * the DirectoryWeb menu (moved from directoryweb-ui.php, 30 Nov 2026).
 *
 * Addresses:
 *   admin.php?page=directoryweb                              Dashboard   manage_directoryweb (includes/core/caps.php)
 *   edit.php?post_type=<listing type>&page=directoryweb-claims              Claims      manage_directoryweb (menu: Fluent Forms → Claims)
 *   admin.php?page=directoryweb-settings                      Settings    manage_options
 *   admin.php?page=directoryweb-skills                        Skills      manage_directoryweb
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
		'directoryweb-skills'      => array( 'skills', DIRECTORYWEB_CAP ),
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
		'skills'   => 'directoryweb-skills',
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
		add_submenu_page( DIRECTORYWEB_PAGE, __( 'DirectoryWeb skills', 'directoryweb' ), __( 'Skills', 'directoryweb' ), DIRECTORYWEB_CAP, 'directoryweb-skills', 'directoryweb_skills_page' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability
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
