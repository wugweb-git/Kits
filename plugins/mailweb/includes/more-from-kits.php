<?php
/**
 * More from Kits: the last tab of this plugin's tab bar. It lists the other Kits plugins, one neutral line each, with one
 * link: to the plugin's own screen when it is installed and active here, otherwise to its public product page.
 * It is not a menu item and nothing else promotes the plugins: no banner, no notice, no link on any other screen. It makes
 * no request, installs nothing and tracks nothing. Generated from tools/build/gen-more-page.py; change the template, not this copy.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The other plugins (the six products): folder => name, one line, public address, admin screen (menu slug).
 *
 * @return array<string, array{0:string,1:string,2:string,3:string}>
 */
function mailweb_more_products(): array {
	$all = array(
		'directoryweb' => array( 'DirectoryWeb', __( 'A searchable directory of places and listings, with claims and review.', 'mailweb' ), 'https://wugweb.com/plugins/directoryweb/', 'directoryweb' ),
		'rankweb' => array( 'RankWeb', __( 'SEO on top of Rank Math: sitemaps, redirects, FAQ, internal links and checks.', 'mailweb' ), 'https://wugweb.com/plugins/rankweb/', 'rankweb' ),
		'insightweb' => array( 'InsightWeb', __( 'Search and visitor insights from Google, in one place.', 'mailweb' ), 'https://wugweb.com/plugins/insightweb/', 'insightweb' ),
		'sourceweb' => array( 'SourceWeb', __( 'Finds, checks and queues news and sources for review before anything is published.', 'mailweb' ), 'https://wugweb.com/plugins/sourceweb/', 'sourceweb' ),
		'mailweb' => array( 'MailWeb', __( 'Mailboxes, sending and a team inbox inside WordPress.', 'mailweb' ), 'https://wugweb.com/plugins/mailweb/', 'mailweb' ),
		'planweb' => array( 'PlanWeb', __( 'A content and team calendar with reminders and a weekly digest.', 'mailweb' ), 'https://wugweb.com/plugins/planweb/', 'planweb' ),
	);
	unset( $all['mailweb'] ); // Not this one.
	return $all;
}

/**
 * Installed (with its plugin file), active or none, for one folder.
 *
 * @param string $folder Plugin folder.
 * @return array{0:string,1:string} State (active, installed, none) and the plugin file ('' when none).
 */
function mailweb_more_state( string $folder ): array {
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
function mailweb_more_allowed(): bool {
	return current_user_can( 'install_plugins' );
}

/** The tab's address relative to wp-admin. */
function mailweb_more_rel(): string {
	return 'admin.php?page=mailweb-more';
}

/**
 * Add the tab to a tab list, always last. Any earlier copy is removed first, so calling it twice leaves one tab.
 *
 * @param array $tabs    Tabs: list of { slug, label, url, current }.
 * @param bool  $current Whether this is the open tab (the others are then not).
 * @return array The tabs; unchanged (without the tab) when the user may not open it.
 */
function mailweb_more_tab( array $tabs, bool $current = false ): array {
	$tabs = array_values( array_filter( $tabs, fn( $t ) => ! is_array( $t ) || 'more' !== ( $t['slug'] ?? '' ) ) );
	if ( ! mailweb_more_allowed() ) {
		return $tabs;
	}
	if ( $current ) {
		foreach ( $tabs as $i => $t ) {
			$tabs[ $i ]['current'] = false;
		}
	}
	$tabs[] = array(
		'slug'    => 'more',
		'label'   => __( 'More from Kits', 'mailweb' ),
		'url'     => admin_url( mailweb_more_rel() ),
		'current' => $current,
	);
	return $tabs;
}

/**
 * The list: one row for each of the other plugins, built from the plugin's own shared components (chip, pill, button), so it looks
 * like every other screen. The page header (name, meta line, one row of tabs) is drawn by the caller.
 */
function mailweb_more_body(): void {
	$words = array(
		'active'    => array( 'success', __( 'Active on this site', 'mailweb' ), '' ),
		'installed' => array( 'warning', __( 'Installed, not active', 'mailweb' ), 'pause' ),
		'none'      => array( 'neutral', __( 'Not installed', 'mailweb' ), '' ),
	);
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result word only; nothing is changed by reading it.
	$done = isset( $_GET['mailweb_more'] ) ? sanitize_key( wp_unslash( $_GET['mailweb_more'] ) ) : '';
	if ( 'activated' === $done || 'failed' === $done ) {
		wp_admin_notice(
			esc_html( 'activated' === $done ? __( 'Activated.', 'mailweb' ) : __( 'That did not work. Nothing was changed.', 'mailweb' ) ),
			array( 'type' => 'activated' === $done ? 'success' : 'error' )
		);
	}
	echo mailweb_h( 2, __( 'Other Kits plugins', 'mailweb' ), 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="mailweb-help">' . esc_html__( 'Each works on its own, and they work better together.', 'mailweb' ) . '</p>';
	echo '<ul class="mailweb-rows">';
	foreach ( mailweb_more_products() as $folder => $p ) {
		list( $state ) = mailweb_more_state( (string) $folder );
		$w             = $words[ $state ];
		echo '<li class="mailweb-row"><span class="mailweb-row__mark">' . mailweb_brand_chip( (string) $folder, $p[0] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<div class="mailweb-row__main"><h3 class="mailweb-row__name">' . esc_html( $p[0] ) . '</h3><p class="mailweb-row__desc">' . esc_html( $p[1] ) . '</p></div>';
		echo '<div class="mailweb-row__status">' . mailweb_pill( $w[0], $w[1], $w[2] ) . '</div><div class="mailweb-row__actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( 'active' === $state ) {
			/* translators: %s: plugin name. */
			echo mailweb_btn( __( 'Open', 'mailweb' ), 'arrow-right', array( 'href' => admin_url( 'admin.php?page=' . $p[3] ), 'size' => 'sm', 'aria_label' => sprintf( __( 'Open %s', 'mailweb' ), $p[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} elseif ( 'installed' === $state ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mailweb_more_activate"><input type="hidden" name="folder" value="' . esc_attr( (string) $folder ) . '">';
				wp_nonce_field( 'mailweb_more_activate_' . $folder );
				/* translators: %s: plugin name. */
				echo mailweb_btn( __( 'Activate', 'mailweb' ), 'power', array( 'type' => 'submit', 'variant' => 'primary', 'size' => 'sm', 'aria_label' => sprintf( __( 'Activate %s', 'mailweb' ), $p[0] ) ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			}
		} else {
			/* translators: %s: plugin name. */
			echo mailweb_btn( __( 'Get it', 'mailweb' ), 'external-link', array( 'href' => $p[2], 'size' => 'sm', 'attrs' => ' target="_blank" rel="noopener noreferrer"', 'aria_label' => sprintf( __( 'Get %s', 'mailweb' ), $p[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</div></li>';
	}
	echo '</ul>';
}

/** Activate a plugin that is installed: a form post with a nonce, for an administrator who may activate plugins; back to the tab. No request is made. */
function mailweb_more_activate(): void {
	if ( 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) {
		wp_die( esc_html__( 'This action needs a form post.', 'mailweb' ), 405 );
	}
	if ( ! current_user_can( 'activate_plugins' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'mailweb' ), 403 );
	}
	$folder = isset( $_POST['folder'] ) ? sanitize_key( wp_unslash( $_POST['folder'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked on the next line.
	check_admin_referer( 'mailweb_more_activate_' . $folder );
	$result = 'failed';
	if ( isset( mailweb_more_products()[ $folder ] ) ) {
		list( $state, $file ) = mailweb_more_state( $folder );
		if ( 'installed' === $state && ! is_wp_error( activate_plugin( $file ) ) ) {
			$result = 'activated';
		}
	}
	wp_safe_redirect( add_query_arg( 'mailweb_more', $result, admin_url( mailweb_more_rel() ) ) );
	exit;
}
add_action( 'admin_post_mailweb_more_activate', 'mailweb_more_activate' );

/** The screen at admin.php?page=mailweb-more: the plugin's own page frame (shared header, tabs), then the list. */
function mailweb_more_page(): void {
	if ( ! mailweb_more_allowed() ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', 'mailweb' ), 403 );
	}
	mailweb_screen_open( 'more' );
	mailweb_more_body();
	mailweb_screen_close();
}

// Registered with no parent: the screen opens at its address and has no entry in the sidebar or in any submenu.
add_action(
	'admin_menu',
	function () {
		if ( mailweb_more_allowed() ) {
			add_submenu_page( '', __( 'More from Kits', 'mailweb' ), '', 'install_plugins', 'mailweb-more', 'mailweb_more_page' );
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
		if ( isset( $_GET['page'] ) && 'mailweb-more' === sanitize_key( wp_unslash( $_GET['page'] ) ) && '' === trim( (string) $title ) ) {
			$title = __( 'More from Kits', 'mailweb' );
		}
	}
);

// The sidebar keeps this plugin's item lit on the More from Kits screen.
add_filter(
	'parent_file',
	function ( $file ) {
		global $plugin_page;
		if ( 'mailweb-more' !== $plugin_page ) {
			return $file;
		}
		return 'mailweb';
	},
	100
);
add_filter(
	'submenu_file',
	function ( $file ) {
		global $plugin_page;
		if ( 'mailweb-more' !== $plugin_page ) {
			return $file;
		}
		return 'mailweb';
	},
	100
);
