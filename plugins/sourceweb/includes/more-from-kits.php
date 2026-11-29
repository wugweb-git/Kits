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
 * The other plugins (the six products): folder => name, one line, public address, admin screen (menu slug).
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

/**
 * The list: one row for each of the other plugins, built from the plugin's own shared components (chip, pill, button), so it looks
 * like every other screen. The page header (name, meta line, one row of tabs) is drawn by the caller.
 */
function sourceweb_more_body(): void {
	$words = array(
		'active'    => array( 'success', __( 'Active on this site', 'sourceweb' ), '' ),
		'installed' => array( 'warning', __( 'Installed, not active', 'sourceweb' ), 'pause' ),
		'none'      => array( 'neutral', __( 'Not installed', 'sourceweb' ), '' ),
	);
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result word only; nothing is changed by reading it.
	$done = isset( $_GET['sourceweb_more'] ) ? sanitize_key( wp_unslash( $_GET['sourceweb_more'] ) ) : '';
	if ( 'activated' === $done || 'failed' === $done ) {
		wp_admin_notice(
			esc_html( 'activated' === $done ? __( 'Activated.', 'sourceweb' ) : __( 'That did not work. Nothing was changed.', 'sourceweb' ) ),
			array( 'type' => 'activated' === $done ? 'success' : 'error' )
		);
	}
	echo sourceweb_h( 2, __( 'Other Kits plugins', 'sourceweb' ), 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="sourceweb-help">' . esc_html__( 'Each works on its own, and they work better together.', 'sourceweb' ) . '</p>';
	echo '<ul class="sourceweb-rows">';
	foreach ( sourceweb_more_products() as $folder => $p ) {
		list( $state ) = sourceweb_more_state( (string) $folder );
		$w             = $words[ $state ];
		echo '<li class="sourceweb-row"><span class="sourceweb-row__mark">' . sourceweb_brand_chip( (string) $folder, $p[0] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<div class="sourceweb-row__main"><h3 class="sourceweb-row__name">' . esc_html( $p[0] ) . '</h3><p class="sourceweb-row__desc">' . esc_html( $p[1] ) . '</p></div>';
		echo '<div class="sourceweb-row__status">' . sourceweb_pill( $w[0], $w[1], $w[2] ) . '</div><div class="sourceweb-row__actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( 'active' === $state ) {
			/* translators: %s: plugin name. */
			echo sourceweb_btn( __( 'Open', 'sourceweb' ), 'arrow-right', array( 'href' => admin_url( 'admin.php?page=' . $p[3] ), 'size' => 'sm', 'aria_label' => sprintf( __( 'Open %s', 'sourceweb' ), $p[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} elseif ( 'installed' === $state ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sourceweb_more_activate"><input type="hidden" name="folder" value="' . esc_attr( (string) $folder ) . '">';
				wp_nonce_field( 'sourceweb_more_activate_' . $folder );
				/* translators: %s: plugin name. */
				echo sourceweb_btn( __( 'Activate', 'sourceweb' ), 'power', array( 'type' => 'submit', 'variant' => 'primary', 'size' => 'sm', 'aria_label' => sprintf( __( 'Activate %s', 'sourceweb' ), $p[0] ) ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			}
		} else {
			/* translators: %s: plugin name. */
			echo sourceweb_btn( __( 'Get it', 'sourceweb' ), 'external-link', array( 'href' => $p[2], 'size' => 'sm', 'attrs' => ' target="_blank" rel="noopener noreferrer"', 'aria_label' => sprintf( __( 'Get %s', 'sourceweb' ), $p[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</div></li>';
	}
	echo '</ul>';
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

/** The screen at admin.php?page=sourceweb-more: the plugin's own page frame (shared header, tabs), then the list. */
function sourceweb_more_page(): void {
	if ( ! sourceweb_more_allowed() ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', 'sourceweb' ), 403 );
	}
	sourceweb_ui_page( 'more' ); // draws the header and tabs, then sourceweb_more_body()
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

// The sidebar keeps this plugin's item lit on the More from Kits screen.
add_filter(
	'parent_file',
	function ( $file ) {
		global $plugin_page;
		if ( 'sourceweb-more' !== $plugin_page ) {
			return $file;
		}
		return SOURCEWEB_SRC_MENU;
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
		return SOURCEWEB_SRC_MENU;
	},
	100
);
