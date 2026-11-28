<?php
/**
 * More from Kits: the last tab of this plugin's tab bar. It lists the other Kits plugins, one neutral line each, with one
 * link: to the plugin's own screen when it is installed and active here, otherwise to its public product page.
 * It is not a menu item and nothing else promotes the plugins: no banner, no notice, no link on any other screen. It makes
 * no request, installs nothing and tracks nothing. Generated from tools/build/gen-more-page.py; change the template, not this copy.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The other plugins (the six products, never Kits Core): folder => name, one line, public address, admin screen (menu slug).
 *
 * @return array<string, array{0:string,1:string,2:string,3:string}>
 */
function sourceweb_more_products(): array {
	$all = array(
		'directoryweb' => array( 'DirectoryWeb', __( 'A searchable directory of places and listings, with claims and review.', 'sourceweb' ), 'https://wugweb.com/plugins/directoryweb/', 'directoryweb' ),
		'rankweb' => array( 'RankWeb', __( 'SEO on top of Rank Math: sitemaps, redirects, FAQ, internal links and checks.', 'sourceweb' ), 'https://wugweb.com/plugins/rankweb/', 'rankweb' ),
		'insightweb' => array( 'InsightWeb', __( 'Search and visitor insights from Google, in one place.', 'sourceweb' ), 'https://wugweb.com/plugins/insightweb/', 'insightweb' ),
		'sourceweb' => array( 'SourceWeb', __( 'Finds, checks and queues news and sources for review before anything is published.', 'sourceweb' ), 'https://wugweb.com/plugins/sourceweb/', 'sourceweb' ),
		'mailweb' => array( 'MailWeb', __( 'Mailboxes, sending and a team inbox inside WordPress.', 'sourceweb' ), 'https://wugweb.com/plugins/mailweb/', 'mailweb' ),
		'planweb' => array( 'PlanWeb', __( 'A content and team calendar with reminders and a weekly digest.', 'sourceweb' ), 'https://wugweb.com/plugins/planweb/', 'planweb' ),
	);
	unset( $all['sourceweb'] ); // Not this one.
	return $all;
}

/**
 * Installed (with its plugin file), active or none, for one folder.
 *
 * @param string $folder Plugin folder.
 * @return array{0:string,1:string} State (active, installed, none) and the plugin file ('' when none).
 */
function sourceweb_more_state( string $folder ): array {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	foreach ( array_keys( get_plugins() ) as $file ) {
		if ( dirname( (string) $file ) === $folder ) {
			return array( is_plugin_active( $file ) ? 'active' : 'installed', (string) $file );
		}
	}
	return array( 'none', '' );
}

/** Who sees the tab and the screen: the same capability the page has always had. */
function sourceweb_more_allowed(): bool {
	return current_user_can( 'install_plugins' );
}

/** The tab's address relative to wp-admin. */
function sourceweb_more_rel(): string {
	return 'admin.php?page=sourceweb-more';
}

/**
 * Add the tab to a tab list, always last. Any earlier copy is removed first, so calling it twice leaves one tab.
 *
 * @param array $tabs    Tabs: list of { slug, label, url, current }.
 * @param bool  $current Whether this is the open tab (the others are then not).
 * @return array The tabs; unchanged (without the tab) when the user may not open it.
 */
function sourceweb_more_tab( array $tabs, bool $current = false ): array {
	$tabs = array_values( array_filter( $tabs, fn( $t ) => ! is_array( $t ) || 'more' !== ( $t['slug'] ?? '' ) ) );
	if ( ! sourceweb_more_allowed() ) {
		return $tabs;
	}
	if ( $current ) {
		foreach ( $tabs as $i => $t ) {
			$tabs[ $i ]['current'] = false;
		}
	}
	$tabs[] = array(
		'slug'    => 'more',
		'label'   => __( 'More from Kits', 'sourceweb' ),
		'url'     => admin_url( sourceweb_more_rel() ),
		'current' => $current,
	);
	return $tabs;
}

// The rows of tabs Kits Core prints above this plugin's plain screens: the tab goes last in those too.
add_filter(
	'kits_fold_row_tabs',
	function ( $tabs, $menu ) {
		if ( 'sourceweb' !== $menu || ! sourceweb_more_allowed() ) {
			return $tabs;
		}
		$tabs   = array_values( array_filter( (array) $tabs, fn( $t ) => ! is_array( $t ) || sourceweb_more_rel() !== ( $t[1] ?? '' ) ) );
		$tabs[] = array( __( 'More from Kits', 'sourceweb' ), sourceweb_more_rel(), false );
		return $tabs;
	},
	10,
	2
);

/** The cards: one for each of the other plugins. */
function sourceweb_more_body(): void {
	$words = array(
		'active'    => __( 'Active on this site', 'sourceweb' ),
		'installed' => __( 'Installed, not active', 'sourceweb' ),
		'none'      => __( 'Not installed', 'sourceweb' ),
	);
	wp_register_style( 'sourceweb-more', false, array(), '1' );
	wp_enqueue_style( 'sourceweb-more' );
	wp_add_inline_style( 'sourceweb-more', '.sourceweb-more__grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px;margin-top:16px;max-width:1000px}.sourceweb-more__card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px}.sourceweb-more__card h2{margin:0 0 8px;font-size:18px}.sourceweb-more__state{font-weight:600}' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result word only; nothing is changed by reading it.
	$done = isset( $_GET['sourceweb_more'] ) ? sanitize_key( wp_unslash( $_GET['sourceweb_more'] ) ) : '';
	if ( 'activated' === $done || 'failed' === $done ) {
		wp_admin_notice(
			esc_html( 'activated' === $done ? __( 'Activated.', 'sourceweb' ) : __( 'That did not work. Nothing was changed.', 'sourceweb' ) ),
			array(
				'type'        => 'activated' === $done ? 'success' : 'error',
				'dismissible' => true,
			)
		);
	}
	echo '<div class="sourceweb-more"><p class="description">' . esc_html__( 'The other Kits plugins. Each works on its own, and they work better together.', 'sourceweb' ) . '</p>';
	echo '<div class="sourceweb-more__grid">';
	foreach ( sourceweb_more_products() as $folder => $p ) {
		list( $state ) = sourceweb_more_state( $folder );
		echo '<div class="sourceweb-more__card"><h2>' . esc_html( $p[0] ) . '</h2><p>' . esc_html( $p[1] ) . '</p>';
		echo '<p class="sourceweb-more__state">' . esc_html( $words[ $state ] ) . '</p>';
		if ( 'active' === $state ) {
			/* translators: %s: plugin name. */
			echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . $p[3] ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Open %s', 'sourceweb' ), $p[0] ) ) . '">' . esc_html__( 'Open', 'sourceweb' ) . '</a>';
		} elseif ( 'installed' === $state ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sourceweb_more_activate"><input type="hidden" name="folder" value="' . esc_attr( $folder ) . '">';
				wp_nonce_field( 'sourceweb_more_activate_' . $folder );
				/* translators: %s: plugin name. */
				echo '<button type="submit" class="button button-primary" aria-label="' . esc_attr( sprintf( __( 'Activate %s', 'sourceweb' ), $p[0] ) ) . '">' . esc_html__( 'Activate', 'sourceweb' ) . '</button></form>';
			}
		} else {
			/* translators: %s: plugin name. */
			echo '<a class="button" href="' . esc_url( $p[2] ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( sprintf( __( 'Get %s', 'sourceweb' ), $p[0] ) ) . '">' . esc_html__( 'Get it', 'sourceweb' ) . '</a>';
		}
		echo '</div>';
	}
	echo '</div></div>';
}

/** Activate a plugin that is installed: a form post with a nonce, for an administrator who may activate plugins; back to the tab. No request is made. */
function sourceweb_more_activate(): void {
	if ( 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) {
		wp_die( esc_html__( 'This action needs a form post.', 'sourceweb' ), 405 );
	}
	if ( ! current_user_can( 'activate_plugins' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'sourceweb' ), 403 );
	}
	$folder = isset( $_POST['folder'] ) ? sanitize_key( wp_unslash( $_POST['folder'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked on the next line.
	check_admin_referer( 'sourceweb_more_activate_' . $folder );
	$result = 'failed';
	if ( isset( sourceweb_more_products()[ $folder ] ) ) {
		list( $state, $file ) = sourceweb_more_state( $folder );
		if ( 'installed' === $state && ! is_wp_error( activate_plugin( $file ) ) ) {
			$result = 'activated';
		}
	}
	wp_safe_redirect( add_query_arg( 'sourceweb_more', $result, admin_url( sourceweb_more_rel() ) ) );
	exit;
}
add_action( 'admin_post_sourceweb_more_activate', 'sourceweb_more_activate' );

/**
 * This plugin's own tab strip for a site without the Kits shell (no Kits Core): one tab for each screen in the plugin's
 * menu, in menu order and with the menu's capabilities, then More from Kits last. Printed above the screen; not printed when
 * the shell or Kits Core's own row of tabs already provides them.
 */
add_action(
	'in_admin_header',
	function () {
		global $submenu, $parent_file, $submenu_file, $plugin_page;
		if ( function_exists( 'kits_shell_app' ) || function_exists( 'kits_admin_fold_tabs' ) ) {
			return;
		}
		$is_more = 'sourceweb-more' === $plugin_page;
		if ( ! $is_more && SOURCEWEB_SRC_MENU !== $parent_file ) {
			return; // Not one of this plugin's screens.
		}
		$cur  = (string) ( $submenu_file ? $submenu_file : $plugin_page );
		$tabs = array();
		foreach ( (array) ( $submenu[ SOURCEWEB_SRC_MENU ] ?? array() ) as $item ) {
			if ( ! is_array( $item ) || ! isset( $item[0], $item[1], $item[2] ) || ! current_user_can( (string) $item[1] ) ) {
				continue;
			}
			$slug     = (string) $item[2];
			$label    = trim( html_entity_decode( explode( '<', (string) $item[0], 2 )[0], ENT_QUOTES, 'UTF-8' ) );
			$tabs[] = array(
				'slug'    => $slug,
				'label'   => '' !== $label ? $label : $slug,
				'url'     => admin_url( false !== strpos( $slug, '.php' ) ? $slug : 'admin.php?page=' . $slug ),
				'current' => ! $is_more && $cur === $slug,
			);
		}
		if ( ! $tabs ) {
			return;
		}
		$tabs = sourceweb_more_tab( $tabs, $is_more );
		echo '<style>.sourceweb-tabs .nav-tab-wrapper{display:flex;flex-wrap:nowrap;gap:24px;max-width:100%;overflow-x:auto;padding:12px 0 0;border-bottom:1px solid #dfdfdf}.sourceweb-tabs .nav-tab{flex:none;float:none;margin:0;padding:8px 0 12px;border:0;border-bottom:3px solid transparent;background:none;color:#4a4a4a;font-size:14px;font-weight:500;line-height:1.5;white-space:nowrap}.sourceweb-tabs .nav-tab:hover,.sourceweb-tabs .nav-tab:focus{background:none;color:#141414}.sourceweb-tabs .nav-tab-active,.sourceweb-tabs .nav-tab-active:hover,.sourceweb-tabs .nav-tab-active:focus{border-bottom-color:#ffc300;background:none;color:#141414;font-weight:600}</style>';
		echo '<div class="wrap sourceweb-tabs"><nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Screens', 'sourceweb' ) . '">';
		foreach ( $tabs as $t ) {
			echo '<a class="nav-tab' . ( ! empty( $t['current'] ) ? ' nav-tab-active' : '' ) . '" href="' . esc_url( (string) $t['url'] ) . '"' . ( ! empty( $t['current'] ) ? ' aria-current="page"' : '' ) . '>' . esc_html( (string) $t['label'] ) . '</a>';
		}
		echo '</nav></div>';
	}
);

/** The plugin's tab bar on this screen, with More from Kits open. Only where the plugin has a tab bar. */
function sourceweb_more_bar(): void {
	if ( ! ( function_exists( 'kits_shell_app' ) ) || ! function_exists( 'sourceweb_ui_tabs' ) ) {
		return;
	}
	$tabs = sourceweb_more_tab( (array) sourceweb_ui_tabs( 'more' ), true );
	if ( count( $tabs ) < 2 ) {
		return;
	}
	wp_add_inline_style( 'sourceweb-more', '.sourceweb-more .nav-tab-wrapper{display:flex;flex-wrap:nowrap;gap:24px;max-width:100%;overflow-x:auto;padding:12px 0 0;border-bottom:1px solid #dfdfdf;margin-bottom:16px}.sourceweb-more .nav-tab{flex:none;float:none;margin:0;padding:8px 0 12px;border:0;border-bottom:3px solid transparent;background:none;color:#4a4a4a;font-size:14px;font-weight:500;line-height:1.5;white-space:nowrap}.sourceweb-more .nav-tab:hover,.sourceweb-more .nav-tab:focus{background:none;color:#141414}.sourceweb-more .nav-tab-active,.sourceweb-more .nav-tab-active:hover,.sourceweb-more .nav-tab-active:focus{border-bottom-color:#ffc300;background:none;color:#141414;font-weight:600}' );
	echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Screens', 'sourceweb' ) . '">';
	foreach ( $tabs as $t ) {
		echo '<a class="nav-tab' . ( ! empty( $t['current'] ) ? ' nav-tab-active' : '' ) . '" href="' . esc_url( (string) $t['url'] ) . '"' . ( ! empty( $t['current'] ) ? ' aria-current="page"' : '' ) . '>' . esc_html( (string) $t['label'] ) . '</a>';
	}
	echo '</nav>';
}

/** The screen at admin.php?page=sourceweb-more. */
function sourceweb_more_page(): void {
	if ( ! sourceweb_more_allowed() ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', 'sourceweb' ), 403 );
	}
	wp_register_style( 'sourceweb-more', false, array(), '1' );
	wp_enqueue_style( 'sourceweb-more' );
	echo '<div class="wrap sourceweb-more"><h1>' . esc_html__( 'More from Kits', 'sourceweb' ) . '</h1>';
	sourceweb_more_bar();
	sourceweb_more_body();
	echo '</div>';
}

// Registered with no parent: the screen opens at its address and has no entry in the sidebar or in any submenu.
add_action(
	'admin_menu',
	function () {
		if ( sourceweb_more_allowed() ) {
			add_submenu_page( '', __( 'More from Kits', 'sourceweb' ), '', 'install_plugins', 'sourceweb-more', 'sourceweb_more_page' );
		}
	},
	101
);

// The screen has no menu entry, so WordPress has no title for it (it would pass null to strip_tags()): give it one.
add_action(
	'admin_init',
	function () {
		global $title;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is open; nothing is saved here.
		if ( isset( $_GET['page'] ) && 'sourceweb-more' === sanitize_key( wp_unslash( $_GET['page'] ) ) && '' === trim( (string) $title ) ) {
			$title = __( 'More from Kits', 'sourceweb' );
		}
	}
);

// The sidebar keeps this plugin's item lit on the screen: Kits Core's one item under Plugins or Appearance when it folds the menu, otherwise the plugin's own menu.
add_filter(
	'parent_file',
	function ( $file ) {
		global $plugin_page;
		if ( 'sourceweb-more' !== $plugin_page ) {
			return $file;
		}
		$folds = function_exists( 'kits_folded_menus' ) ? kits_folded_menus() : array();
		return $folds['sourceweb'] ?? SOURCEWEB_SRC_MENU;
	},
	100
);
add_filter(
	'submenu_file',
	function ( $file ) {
		global $plugin_page;
		if ( 'sourceweb-more' !== $plugin_page ) {
			return $file;
		}
		return function_exists( 'kits_folded_menus' ) && isset( kits_folded_menus()['sourceweb'] ) ? 'admin.php?page=sourceweb' : SOURCEWEB_SRC_MENU;
	},
	100
);
