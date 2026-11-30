<?php
/**
 * The SourceWeb admin menu: Plugins → SourceWeb, its screens and the count bubble.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A menu item's count bubble.
 *
 * @param int $n The count.
 * @return string The markup, or '' for none.
 */
function sourceweb_menu_count( int $n ): string {
	return $n > 0 ? ' <span class="awaiting-mod">' . esc_html( number_format_i18n( $n ) ) . '</span>' : '';
}

add_action(
	'admin_menu',
	function () {
		// Plugins → SourceWeb (owner, 11 Nov 2026: "all plugins" under Plugins), opening the Overview, with the To review
		// count; the other screens are its tabs.
		// WordPress names the screens under a menu after its hook prefix, which stays "sourcing" (SOURCEWEB_SRC_SCREEN,
		// sourcing_page_…): saved screen options and columns stay (the page slug changed from sourceweb-sourcing to sourceweb-sourcing on 28 Nov 2026, so the screen id did too).
		$count = current_user_can( SOURCEWEB_REVIEW_CAP ) && function_exists( 'sourceweb_review_count' ) ? sourceweb_menu_count( sourceweb_review_count() ) : '';
		// The Wugweb block: DirectoryWeb, SourceWeb, RankWeb, InsightWeb, MailWeb, PlanWeb at 58.1-58.7,
		// after one separator (58.05), before WordPress's second separator (59).
		// The icon is the plugin's one-colour SVG as a data URI, which WordPress paints in the admin colour scheme.
		$icon = dirname( __DIR__ ) . '/assets/menu-icon.svg';
		$icon = is_readable( $icon ) ? 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $icon ) ) : 'dashicons-rss'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own small SVG file.
		add_menu_page( 'SourceWeb', 'SourceWeb' . $count, SOURCEWEB_REVIEW_CAP, SOURCEWEB_SRC_MENU, 'sourceweb_sourcing_overview_page', $icon, '58.3' );
		$GLOBALS['admin_page_hooks'][ SOURCEWEB_SRC_MENU ] = 'sourcing'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screens' hook prefix (sourcing_page_…), whatever the title.
		if ( ! isset( $GLOBALS['menu']['58.05'] ) ) {
			$GLOBALS['menu']['58.05'] = array( '', 'read', 'separator-wugweb', '', 'wp-menu-separator', 'separator-wugweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one separator above the block, as core adds its own.
		}
		add_submenu_page( SOURCEWEB_SRC_MENU, 'SourceWeb', 'Dashboard', SOURCEWEB_REVIEW_CAP, SOURCEWEB_SRC_MENU, 'sourceweb_sourcing_overview_page' );
	},
	9 // before To review (10) and Enrichment review (11)
);

// One item per screen of the Sourcing page; the first (Sources) is the page itself, the others open it on their tab.
add_action(
	'admin_menu',
	function () {
		$first = true;
		foreach ( sourceweb_sourcing_tabs() as $tab => $t ) {
			if ( $first ) {
				$hook = add_submenu_page( SOURCEWEB_SRC_MENU, (string) $t[0], (string) $t[0], SOURCEWEB_SRC_CAP, SOURCEWEB_SRC_PAGE, 'sourceweb_sourcing_page' );
				if ( $hook && SOURCEWEB_SRC_SCREEN !== $hook ) { // the menu title changed: the screens' hooks would not fire, so pass them on and say so
					add_action( 'load-' . $hook, fn() => do_action( 'load-' . SOURCEWEB_SRC_SCREEN ) );
					error_log( 'SourceWeb: the Sourcing page is ' . $hook . ', not ' . SOURCEWEB_SRC_SCREEN . ' (menu-model.php); list-table settings and columns will not apply.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
				}
				$first = false;
				continue;
			}
			add_submenu_page( SOURCEWEB_SRC_MENU, (string) $t[0], (string) $t[0], SOURCEWEB_SRC_CAP, sourceweb_src_tab_menu_slug( $tab ) );
		}
	},
	12
);

// The menu item of the tab shown is the current one, and the window title names the tab.
add_filter(
	'submenu_file',
	function ( $file, $parent ) {
		return SOURCEWEB_SRC_MENU === $parent && SOURCEWEB_SRC_PAGE === sanitize_key( $_GET['page'] ?? '' ) ? sourceweb_src_tab_menu_slug( sourceweb_sourcing_current_tab() ) : $file; // phpcs:ignore WordPress.Security.NonceVerification -- which item to mark
	},
	10,
	2
);
add_filter(
	'admin_title',
	function ( $admin_title, $title ) {
		if ( SOURCEWEB_SRC_PAGE !== sanitize_key( $_GET['page'] ?? '' ) || '' === (string) $title || 0 !== strpos( (string) $admin_title, (string) $title ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- a title only
			return $admin_title;
		}
		return sourceweb_sourcing_tabs()[ sourceweb_sourcing_current_tab() ][0] . substr( (string) $admin_title, strlen( (string) $title ) );
	},
	10,
	2
);
