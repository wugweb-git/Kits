<?php
/**
 * The sidebar menu: InsightWeb's own item in the Wugweb block, its one submenu entry and the capability that opens it.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_SLUG = 'insightweb';

/** InsightWeb's own capability, manage_insightweb (caps.php); whoever had manage_options (or SOURCEWEB_SRC_CAP) still has it. */
function insightweb_si_cap(): string {
	return INSIGHTWEB_CAP;
}

/**
 * The submenu entries, key => label, in the order of the tab bar: Overview, Keywords, the other tabs, Settings. "More from
 * Kits" stays the last tab only (no entry here). Pure apart from the tab filter.
 *
 * @return array<string, string>
 */
function insightweb_si_submenu_items(): array {
	$items = array(
		'overview' => __( 'Overview', 'insightweb' ),
		'keywords' => __( 'Keywords', 'insightweb' ),
	);
	foreach ( insightweb_si_extra_tabs() as $key => $label ) {
		if ( ! in_array( $key, array( 'more', 'sourcing' ), true ) ) {
			$items[ $key ] = $label;
		}
	}
	$items['settings'] = __( 'Settings', 'insightweb' );
	return $items;
}

/** The submenu slug of a tab: the tab's own address, so WordPress links straight to it. */
function insightweb_si_submenu_slug( string $key ): string {
	return 'overview' === $key ? INSIGHTWEB_SI_SLUG : 'admin.php?page=' . INSIGHTWEB_SI_SLUG . '&tab=' . $key;
}

// The entry of the tab being shown is the highlighted one.
add_filter(
	'submenu_file',
	function ( $file ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- highlighting only.
		if ( INSIGHTWEB_SI_SLUG !== $page ) {
			return $file;
		}
		return INSIGHTWEB_SI_SLUG; // the only submenu entry, whichever tab is open
	}
);

add_action(
	'admin_menu',
	function () {
		// InsightWeb's own item, opening Search Insights (owner, 11 Nov 2026: Search Insights is InsightWeb's, not RankWeb's;
		// our plugins sit under Plugins). Same address as before (admin.php?page=insightweb) and the same hook name.
		// It is a menu of its own.
		// The Wugweb block (owner, 12 Nov 2026): Kits, DirectoryWeb, SourceWeb, RankWeb, InsightWeb, MailWeb, PlanWeb at 58.1-58.7,
		// after one separator (58.05), before WordPress's second separator (59).
		// The icon is the plugin's one-colour SVG as a data URI, which WordPress paints in the admin colour scheme.
		$icon = dirname( __DIR__ ) . '/assets/menu-icon.svg';
		$icon = is_readable( $icon ) ? 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $icon ) ) : 'dashicons-chart-area'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own small SVG file.
		add_menu_page( __( 'Search Insights', 'insightweb' ), 'InsightWeb', insightweb_si_cap(), INSIGHTWEB_SI_SLUG, 'insightweb_si_screen', $icon, '58.5' );
		$GLOBALS['admin_page_hooks'][ INSIGHTWEB_SI_SLUG ] = 'insightweb'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screens' hook prefix (insightweb_page_…), whatever the title.
		if ( ! isset( $GLOBALS['menu']['58.05'] ) ) {
			$GLOBALS['menu']['58.05'] = array( '', 'read', 'separator-wugweb', '', 'wp-menu-separator', 'separator-wugweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one separator above the block, as core adds its own.
		}
		// One submenu entry only (owner, 29 Nov 2026: the tabs were listed twice, in the sidebar and on the page, and the sidebar
		// copy broke on phones). The page's own tab bar is the one menu; this entry is the screen itself and carries the load hook.
		$items = insightweb_si_submenu_items();
		$hook  = add_submenu_page( INSIGHTWEB_SI_SLUG, __( 'Search Insights', 'insightweb' ), $items['overview'] ?? __( 'Overview', 'insightweb' ), insightweb_si_cap(), INSIGHTWEB_SI_SLUG, 'insightweb_si_screen' );
		if ( $hook ) {
			add_action( 'load-' . $hook, 'insightweb_si_load' );
		}
	},
	100
);
