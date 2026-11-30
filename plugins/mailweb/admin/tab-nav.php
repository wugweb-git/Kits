<?php
/**
 * MailWeb's screen addresses and tab bar. Each tab is drawn by WordPress in admin/pages/{tab}.php (inbox.php,
 * dashboard.php, settings.php, logs.php, skills.php):
 *
 * - admin.php?page=mailweb-overview   Dashboard (MAILWEB_CAP)
 * - admin.php?page=mailweb            Inbox, the working list (MAILWEB_CAP)
 * - admin.php?page=mailweb-settings   Settings (manage_options)
 * - admin.php?page=mailweb-logs       Email Logs (MAILWEB_CAP)
 * - admin.php?page=mailweb-skills     Skills (MAILWEB_CAP)
 *
 * The mailweb/v1 routes (includes/rest/rest.php) stay for the mail webhook and for API clients.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MAILWEB_REST = 'mailweb/v1';

/**
 * The address of one of the screens.
 *
 * @param string $screen 'dashboard', 'inbox', 'settings', 'logs' or 'skills'.
 * @param array  $args   More query arguments.
 */
function mailweb_ui_url( string $screen, array $args = array() ): string {
	$page = array(
		'dashboard' => 'mailweb-overview',
		'inbox'     => 'mailweb',
		'settings'  => 'mailweb-settings',
		'logs'      => 'mailweb-logs',
		'skills'    => 'mailweb-skills',
	)[ $screen ] ?? 'mailweb-overview';
	return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
}

/**
 * The plugin's tab bar, with More from Kits last (more-from-kits.php).
 *
 * @param string $screen The open screen's slug ('' when none of them is open).
 * @return array [ { slug, label, url, current } ].
 */
function mailweb_ui_tabs( string $screen ): array {
	// Same names and order as the WordPress menu (admin/widgets/mail.php: Inbox, Dashboard, Settings; includes/integrations/fluentsmtp.php: Email Logs; admin/widgets/mail.php: Skills).
	$tabs = array(
		array(
			'slug'    => 'inbox',
			'label'   => __( 'Inbox', 'mailweb' ),
			'url'     => mailweb_ui_url( 'inbox' ),
			'current' => 'inbox' === $screen,
		),
		array(
			'slug'    => 'dashboard',
			'label'   => __( 'Dashboard', 'mailweb' ),
			'url'     => mailweb_ui_url( 'dashboard' ),
			'current' => 'dashboard' === $screen,
		),
	);
	if ( current_user_can( 'manage_options' ) ) {
		$tabs[] = array(
			'slug'    => 'settings',
			'label'   => __( 'Settings', 'mailweb' ),
			'url'     => mailweb_ui_url( 'settings' ),
			'current' => 'settings' === $screen,
		);
	}
	$tabs[] = array(
		'slug'    => 'logs',
		'label'   => __( 'Email Logs', 'mailweb' ),
		'url'     => mailweb_ui_url( 'logs' ),
		'current' => 'logs' === $screen,
	);
	$tabs[] = array(
		'slug'    => 'skills',
		'label'   => __( 'Skills', 'mailweb' ),
		'url'     => mailweb_ui_url( 'skills' ),
		'current' => 'skills' === $screen,
	);
	return function_exists( 'mailweb_more_tab' ) ? mailweb_more_tab( $tabs ) : $tabs;
}

/** MailWeb's own screens: the shared admin layout loads on them alone. */
function mailweb_is_own_screen(): bool {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen
	return '' !== $page && 0 === strpos( $page, 'mailweb' );
}
add_filter(
	'admin_body_class',
	function ( $classes ) {
		return mailweb_is_own_screen() ? $classes . ' pw-ui' : $classes;
	}
);
add_action(
	'admin_enqueue_scripts',
	function () {
		if ( mailweb_is_own_screen() ) {
			wp_enqueue_style( 'mailweb-admin-ui', plugins_url( 'assets/admin.css', MAILWEB_FILE ), array(), MAILWEB_VERSION . '-ui3' );
			wp_enqueue_script( 'mailweb-ui', plugins_url( 'assets/js/mailweb-ui.js', MAILWEB_FILE ), array(), MAILWEB_VERSION . '-ui3', array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
);
