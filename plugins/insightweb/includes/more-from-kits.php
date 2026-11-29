<?php
/**
 * More from Kits: the last tab of this plugin's tab bar. It lists the other Kits plugins, one neutral line each, with one
 * link: to the plugin's own screen when it is installed and active here, otherwise to its public product page.
 * It is not a menu item and nothing else promotes the plugins: no banner, no notice, no link on any other screen. It makes
 * no request, installs nothing and tracks nothing. Generated from tools/build/gen-more-page.py; change the template, not this copy.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The other plugins (the six products): folder => name, one line, public address, admin screen (menu slug).
 *
 * @return array<string, array{0:string,1:string,2:string,3:string}>
 */
function insightweb_more_products(): array {
	$all = array(
		'directoryweb' => array( 'DirectoryWeb', __( 'A searchable directory of places and listings, with claims and review.', 'insightweb' ), 'https://wugweb.com/plugins/directoryweb/', 'directoryweb' ),
		'rankweb' => array( 'RankWeb', __( 'SEO on top of Rank Math: sitemaps, redirects, FAQ, internal links and checks.', 'insightweb' ), 'https://wugweb.com/plugins/rankweb/', 'rankweb' ),
		'insightweb' => array( 'InsightWeb', __( 'Search and visitor insights from Google, in one place.', 'insightweb' ), 'https://wugweb.com/plugins/insightweb/', 'insightweb' ),
		'sourceweb' => array( 'SourceWeb', __( 'Finds, checks and queues news and sources for review before anything is published.', 'insightweb' ), 'https://wugweb.com/plugins/sourceweb/', 'sourceweb' ),
		'mailweb' => array( 'MailWeb', __( 'Mailboxes, sending and a team inbox inside WordPress.', 'insightweb' ), 'https://wugweb.com/plugins/mailweb/', 'mailweb' ),
		'planweb' => array( 'PlanWeb', __( 'A content and team calendar with reminders and a weekly digest.', 'insightweb' ), 'https://wugweb.com/plugins/planweb/', 'planweb' ),
	);
	unset( $all['insightweb'] ); // Not this one.
	return $all;
}

/**
 * Installed (with its plugin file), active or none, for one folder.
 *
 * @param string $folder Plugin folder.
 * @return array{0:string,1:string} State (active, installed, none) and the plugin file ('' when none).
 */
function insightweb_more_state( string $folder ): array {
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
function insightweb_more_allowed(): bool {
	return current_user_can( 'install_plugins' );
}

/** The tab's address relative to wp-admin. */
function insightweb_more_rel(): string {
	return 'admin.php?page=insightweb&tab=more';
}

/**
 * Add the tab to a tab list, always last. Any earlier copy is removed first, so calling it twice leaves one tab.
 *
 * @param array $tabs    Tabs: list of { slug, label, url, current }.
 * @param bool  $current Whether this is the open tab (the others are then not).
 * @return array The tabs; unchanged (without the tab) when the user may not open it.
 */
function insightweb_more_tab( array $tabs, bool $current = false ): array {
	$tabs = array_values( array_filter( $tabs, fn( $t ) => ! is_array( $t ) || 'more' !== ( $t['slug'] ?? '' ) ) );
	if ( ! insightweb_more_allowed() ) {
		return $tabs;
	}
	if ( $current ) {
		foreach ( $tabs as $i => $t ) {
			$tabs[ $i ]['current'] = false;
		}
	}
	$tabs[] = array(
		'slug'    => 'more',
		'label'   => __( 'More from Kits', 'insightweb' ),
		'url'     => admin_url( insightweb_more_rel() ),
		'current' => $current,
	);
	return $tabs;
}

/**
 * The list: one row for each of the other plugins, built from the plugin's own shared components (chip, pill, button), so it looks
 * like every other screen. The page header (name, meta line, one row of tabs) is drawn by the caller.
 */
function insightweb_more_body(): void {
	$words = array(
		'active'    => array( 'success', __( 'Active on this site', 'insightweb' ), '' ),
		'installed' => array( 'warning', __( 'Installed, not active', 'insightweb' ), 'pause' ),
		'none'      => array( 'neutral', __( 'Not installed', 'insightweb' ), '' ),
	);
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result word only; nothing is changed by reading it.
	$done = isset( $_GET['insightweb_more'] ) ? sanitize_key( wp_unslash( $_GET['insightweb_more'] ) ) : '';
	if ( 'activated' === $done || 'failed' === $done ) {
		wp_admin_notice(
			esc_html( 'activated' === $done ? __( 'Activated.', 'insightweb' ) : __( 'That did not work. Nothing was changed.', 'insightweb' ) ),
			array( 'type' => 'activated' === $done ? 'success' : 'error' )
		);
	}
	echo insightweb_h( 2, __( 'Other Kits plugins', 'insightweb' ), 'sparkles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="insightweb-help">' . esc_html__( 'Each works on its own, and they work better together.', 'insightweb' ) . '</p>';
	echo '<ul class="insightweb-rows">';
	foreach ( insightweb_more_products() as $folder => $p ) {
		list( $state ) = insightweb_more_state( (string) $folder );
		$w             = $words[ $state ];
		echo '<li class="insightweb-row"><span class="insightweb-row__mark">' . insightweb_brand_chip( (string) $folder, $p[0] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<div class="insightweb-row__main"><h3 class="insightweb-row__name">' . esc_html( $p[0] ) . '</h3><p class="insightweb-row__desc">' . esc_html( $p[1] ) . '</p></div>';
		echo '<div class="insightweb-row__status">' . insightweb_pill( $w[0], $w[1], $w[2] ) . '</div><div class="insightweb-row__actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( 'active' === $state ) {
			/* translators: %s: plugin name. */
			echo insightweb_btn( __( 'Open', 'insightweb' ), 'arrow-right', array( 'href' => admin_url( 'admin.php?page=' . $p[3] ), 'size' => 'sm', 'aria_label' => sprintf( __( 'Open %s', 'insightweb' ), $p[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} elseif ( 'installed' === $state ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_more_activate"><input type="hidden" name="folder" value="' . esc_attr( (string) $folder ) . '">';
				wp_nonce_field( 'insightweb_more_activate_' . $folder );
				/* translators: %s: plugin name. */
				echo insightweb_btn( __( 'Activate', 'insightweb' ), 'power', array( 'type' => 'submit', 'variant' => 'primary', 'size' => 'sm', 'aria_label' => sprintf( __( 'Activate %s', 'insightweb' ), $p[0] ) ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			}
		} else {
			/* translators: %s: plugin name. */
			echo insightweb_btn( __( 'Get it', 'insightweb' ), 'external-link', array( 'href' => $p[2], 'size' => 'sm', 'attrs' => ' target="_blank" rel="noopener noreferrer"', 'aria_label' => sprintf( __( 'Get %s', 'insightweb' ), $p[0] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</div></li>';
	}
	echo '</ul>';
}

/** Activate a plugin that is installed: a form post with a nonce, for an administrator who may activate plugins; back to the tab. No request is made. */
function insightweb_more_activate(): void {
	if ( 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) {
		wp_die( esc_html__( 'This action needs a form post.', 'insightweb' ), 405 );
	}
	if ( ! current_user_can( 'activate_plugins' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'insightweb' ), 403 );
	}
	$folder = isset( $_POST['folder'] ) ? sanitize_key( wp_unslash( $_POST['folder'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked on the next line.
	check_admin_referer( 'insightweb_more_activate_' . $folder );
	$result = 'failed';
	if ( isset( insightweb_more_products()[ $folder ] ) ) {
		list( $state, $file ) = insightweb_more_state( $folder );
		if ( 'installed' === $state && ! is_wp_error( activate_plugin( $file ) ) ) {
			$result = 'activated';
		}
	}
	wp_safe_redirect( add_query_arg( 'insightweb_more', $result, admin_url( insightweb_more_rel() ) ) );
	exit;
}
add_action( 'admin_post_insightweb_more_activate', 'insightweb_more_activate' );


// The tab is part of Search Insights' own tab list, added through its filter after every other tab (a later priority keeps it last
// among the tabs the filter adds); an old link to a page of its own comes here.
add_filter(
	'insightweb_si_tabs',
	function ( $tabs ) {
		$tabs = (array) $tabs;
		unset( $tabs['more'] );
		if ( insightweb_more_allowed() ) {
			$tabs['more'] = __( 'More from Kits', 'insightweb' );
		}
		return $tabs;
	},
	9999
);
/**
 * Move the tab to the end of a tab list, after Settings: a list of { slug, … } (the shell) or a key => label map (the plain screen).
 *
 * @param array $tabs The tabs.
 * @return array The same tabs with More from Kits last.
 */
function insightweb_more_last( array $tabs ): array {
	if ( isset( $tabs['more'] ) ) {
		$one = array( 'more' => $tabs['more'] );
		unset( $tabs['more'] );
		return $tabs + $one;
	}
	foreach ( $tabs as $i => $t ) {
		if ( is_array( $t ) && 'more' === ( $t['slug'] ?? '' ) ) {
			unset( $tabs[ $i ] );
			$tabs   = array_values( $tabs );
			$tabs[] = $t;
			break;
		}
	}
	return $tabs;
}
add_action(
	'insightweb_si_tab_more',
	function () {
		if ( insightweb_more_allowed() ) {
			insightweb_more_body();
		}
	}
);
add_action(
	'admin_menu',
	function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only page name.
		if ( isset( $_GET['page'] ) && 'insightweb-more' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			wp_safe_redirect( admin_url( insightweb_more_rel() ) );
			exit;
		}
	},
	10000
);
