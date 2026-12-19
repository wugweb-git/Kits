<?php
/**
 * MailWeb's menu: MailWeb under Plugins with the unread badge, opening the Inbox; Delivery (Overview and Email Logs) and Settings are its tabs; Skills is off (admin/tab-nav.php). Each tab is drawn by admin/pages/{tab}.php.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugins → MailWeb with the unread badge (hidden at 0), opening the inbox (owner, 11 Nov 2026: "all plugins" under
// Plugins); Dashboard, Settings and Email Logs are its tabs (mailweb_ui_tabs()).
add_action(
	'admin_menu',
	function () {
		if ( ! current_user_can( MAILWEB_CAP ) ) {
			return;
		}
		$n     = mailweb_overview_unread() + ( function_exists( 'mailweb_forms_unread' ) ? mailweb_forms_unread() : 0 );
		$badge = $n ? ' <span class="awaiting-mod count-' . (int) $n . '"><span class="pending-count">' . (int) $n . '</span></span>' : '';
		// The Wugweb block (owner, 12 Nov 2026): Kits, DirectoryWeb, SourceWeb, RankWeb, InsightWeb, MailWeb, PlanWeb at 58.1-58.7,
		// after one separator (58.05), before WordPress's second separator (59).
		// The icon is the plugin's one-colour SVG as a data URI, which WordPress paints in the admin colour scheme.
		$icon = dirname( __DIR__ ) . '/assets/menu-icon.svg';
		$icon = is_readable( $icon ) ? 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $icon ) ) : 'dashicons-email'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own small SVG file.
		add_menu_page( __( 'MailWeb', 'mailweb' ), __( 'MailWeb', 'mailweb' ) . $badge, MAILWEB_CAP, 'mailweb', 'mailweb_page_inbox', $icon, '58.6' ); // the inbox (admin/pages/inbox.php); screens toplevel_page_mailweb, mailweb_page_…
		$GLOBALS['admin_page_hooks'][ 'mailweb' ] = 'mailweb'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screens' hook prefix (mailweb_page_…), whatever the title.
		if ( ! isset( $GLOBALS['menu']['58.05'] ) ) {
			$GLOBALS['menu']['58.05'] = array( '', 'read', 'separator-wugweb', '', 'wp-menu-separator', 'separator-wugweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one separator above the block, as core adds its own.
		}
		add_submenu_page( 'mailweb', __( 'MailWeb', 'mailweb' ), __( 'Inbox', 'mailweb' ), MAILWEB_CAP, 'mailweb', 'mailweb_page_inbox' );
		add_submenu_page( 'mailweb', __( 'MailWeb delivery', 'mailweb' ), __( 'Delivery', 'mailweb' ), MAILWEB_CAP, 'mailweb-overview', 'mailweb_page_dashboard' ); // admin/pages/dashboard.php
		add_submenu_page( 'mailweb', __( 'MailWeb settings', 'mailweb' ), __( 'Settings', 'mailweb' ), 'manage_options', 'mailweb-settings', 'mailweb_page_settings' ); // admin/pages/settings.php
	}
);

// MailWeb → Email Logs (admin/pages/logs.php), after Settings.
add_action(
	'admin_menu',
	function () {
		add_submenu_page(
			'mailweb',
			__( 'Email Logs & Test', 'mailweb' ),
			__( 'Email Logs', 'mailweb' ),
			MAILWEB_CAP,
			'mailweb-logs',
			'mailweb_page_logs'
		);
	},
	30
);

// MailWeb → Skills (admin/pages/skills.php), after Email Logs (priority 30, above).
add_action(
	'admin_menu',
	function () {
		if ( ! mailweb_skills_enabled() ) {
			return; // off for now; the filter mailweb_skills_enabled turns it on
		}
		add_submenu_page( 'mailweb', __( 'MailWeb skills', 'mailweb' ), __( 'Skills', 'mailweb' ), MAILWEB_CAP, 'mailweb-skills', 'mailweb_page_skills' );
	},
	31
);

// Dashboard first (owner, 19 Dec 2026): WordPress sends a click on the MailWeb menu to the first sub-menu item, so Delivery (the
// Overview) goes first and the Inbox second. Slugs and addresses do not change.
add_action(
	'admin_menu',
	function () {
		global $submenu;
		if ( empty( $submenu['mailweb'] ) || ! is_array( $submenu['mailweb'] ) ) {
			return;
		}
		$first = array();
		$rest  = array();
		foreach ( $submenu['mailweb'] as $item ) {
			if ( 'mailweb-overview' === ( $item[2] ?? '' ) ) {
				$first[] = $item;
			} else {
				$rest[] = $item;
			}
		}
		$submenu['mailweb'] = array_merge( $first, $rest ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering this plugin's own sub-menu.
	},
	999
);
