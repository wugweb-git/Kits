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
 * - admin.php?page=mailweb-more        More from Kits (install_plugins; includes/more-from-kits.php)
 *
 * The navigation bar (mailweb_ui_tab_nav_html()) prints in the admin header, under the WordPress admin bar and above the
 * notices: the wordmark, then these tabs with their icons, Settings as a drop-down of its screens (assets/js/mailweb-nav.js).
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
 * Whether the Skills tab is on. Off for now (owner, 19 Dec 2026): no menu item, no tab, and its address shows nothing. The
 * code stays; the filter turns it back on.
 */
function mailweb_skills_enabled(): bool {
	return (bool) apply_filters( 'mailweb_skills_enabled', false );
}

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
	// The tab list keeps every screen; the bar groups Dashboard and Email Logs as Delivery (mailweb_ui_nav_tree). Same order as the WordPress menu (Delivery, Inbox, Settings, Email Logs: owner, 19 Dec 2026, Dashboard first; admin/widgets/mail.php: includes/integrations/fluentsmtp.php: Email Logs; admin/widgets/mail.php: Skills).
	$tabs = array(
		array(
			'slug'    => 'dashboard',
			'label'   => __( 'Dashboard', 'mailweb' ),
			'url'     => mailweb_ui_url( 'dashboard' ),
			'current' => 'dashboard' === $screen,
		),
		array(
			'slug'    => 'inbox',
			'label'   => __( 'Inbox', 'mailweb' ),
			'url'     => mailweb_ui_url( 'inbox' ),
			'current' => 'inbox' === $screen,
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
	if ( function_exists( 'mailweb_skills_enabled' ) && mailweb_skills_enabled() ) {
		$tabs[] = array(
			'slug'    => 'skills',
			'label'   => __( 'Skills', 'mailweb' ),
			'url'     => mailweb_ui_url( 'skills' ),
			'current' => 'skills' === $screen,
		);
	}
	return function_exists( 'mailweb_more_tab' ) ? mailweb_more_tab( $tabs ) : $tabs;
}

/**
 * The open tab and Settings sub-screen, from the address: the same slugs mailweb_ui_tabs() and the pages use.
 *
 * @return array{0:string,1:string} The tab (inbox, dashboard, settings, logs, skills, more; '' for none) and the sub-screen ('' for the main one).
 */
function mailweb_ui_current(): array {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
	$sub  = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( $_GET['sub'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
	$tab  = array(
		'mailweb'          => 'inbox',
		'mailweb-overview' => 'dashboard',
		'mailweb-settings' => 'settings',
		'mailweb-logs'     => 'logs',
		'mailweb-skills'   => 'skills',
		'mailweb-more'     => 'more',
	)[ $page ] ?? '';
	return array( $tab, 'settings' === $tab && isset( mailweb_ui_settings_subs()[ $sub ] ) ? $sub : '' );
}

/**
 * The Settings screens, sub => label, in the order the main Settings screen lists them: the main screen, then Mail provider
 * Site sending (its Connections rows open those two, admin/pages/settings.php) and Logos (the brand marks, shown beside every provider and tool name). Site sending is left out when its module
 * is not loaded, as the page then shows the main screen.
 */
function mailweb_ui_settings_subs(): array {
	$subs = array(
		''         => __( 'All settings', 'mailweb' ),
		'provider' => __( 'Mail provider', 'mailweb' ),
	);
	if ( function_exists( 'mailweb_section_settings_sending' ) ) {
		$subs['sending'] = __( 'Site sending', 'mailweb' );
	}
	$subs['logos'] = __( 'Logos', 'mailweb' );
	return $subs;
}

/**
 * The bar's tree, in the order of mailweb_ui_tabs(): each item is a tab, or a group (Delivery: Overview and Email Logs; Settings: its screens). Pure: $tabs is the list mailweb_ui_tabs() returns.
 *
 * @param array $tabs [ { slug, label, url, current } ].
 * @return array Items: { key, label, url } or { group, key, label, url, children: [ { sub, label, url } ] }.
 */
function mailweb_ui_nav_tree( array $tabs ): array {
	$out = array();
	foreach ( $tabs as $t ) {
		$key  = (string) ( $t['slug'] ?? '' );
		$item = array(
			'key'   => $key,
			'label' => (string) ( $t['label'] ?? '' ),
			'url'   => (string) ( $t['url'] ?? '' ),
		);
		if ( 'logs' === $key ) {
			continue; // Email Logs sits inside Delivery, with the Overview.
		}
		if ( 'dashboard' === $key ) {
			$item['group']    = 'delivery';
			$item['label']    = __( 'Delivery', 'mailweb' );
			$item['children'] = array(
				array(
					'tab'   => 'dashboard',
					'sub'   => '',
					'label' => __( 'Overview', 'mailweb' ),
					'url'   => mailweb_ui_url( 'dashboard' ),
				),
				array(
					'tab'   => 'logs',
					'sub'   => '',
					'label' => __( 'Email Logs', 'mailweb' ),
					'url'   => mailweb_ui_url( 'logs' ),
				),
			);
		}
		if ( 'settings' === $key ) {
			$item['group']    = 'settings';
			$item['children'] = array();
			foreach ( mailweb_ui_settings_subs() as $sub => $label ) {
				$item['children'][] = array(
					'tab'   => 'settings',
					'sub'   => (string) $sub,
					'label' => (string) $label,
					'url'   => '' === (string) $sub ? $item['url'] : mailweb_ui_url( 'settings', array( 'sub' => (string) $sub ) ),
				);
			}
		}
		if ( '' !== $key ) {
			$out[] = $item;
		}
	}
	return $out;
}

/** The tab labels, key => label, in bar order: the page title reads its name from this (the bar shows the same list). */
function mailweb_ui_tab_labels( array $tree ): array {
	$out = array();
	foreach ( $tree as $item ) {
		$out[ $item['key'] ] = $item['label'];
		foreach ( (array) ( $item['children'] ?? array() ) as $c ) {
			if ( isset( $c['tab'] ) && 'settings' !== $c['tab'] ) {
				$out[ $c['tab'] ] = $c['label']; // a screen inside a group is titled by its own name (Overview, Email Logs).
			}
		}
	}
	return $out;
}

/**
 * The navigation bar: the wordmark (to the Dashboard, MailWeb's first screen), a Menu button for when the tabs do not fit, and the
 * tree: each tab one link with its icon and label, and Settings a parent. A parent is a button that opens its children
 * (aria-expanded, aria-controls), and a link to its first child for a reader without a script; the children are in the markup
 * either way. The open tab is marked aria-current; a group holding it is marked current too.
 *
 * @param array  $tree The tree from mailweb_ui_nav_tree().
 * @param string $tab  The open tab.
 * @param string $sub  The open Settings screen ('' for the main one).
 */
function mailweb_ui_tab_nav_html( array $tree, string $tab, string $sub = '' ): string {
	$html  = '<nav class="mailweb-topnav" aria-label="' . esc_attr__( 'MailWeb', 'mailweb' ) . '">';
	$html .= '<a class="mailweb-topnav__brand" href="' . esc_url( mailweb_ui_url( 'dashboard' ) ) . '"><span class="mailweb-topnav__mail">mail</span><span class="mailweb-topnav__web">web</span></a>';
	$html .= '<button type="button" class="mailweb-topnav__toggle" aria-expanded="false" aria-controls="mailweb-topnav-menu">' . mailweb_icon( 'list' ) . '<span>' . esc_html__( 'Menu', 'mailweb' ) . '</span></button>';
	$html .= '<ul class="mailweb-topnav__list" id="mailweb-topnav-menu">';
	foreach ( $tree as $item ) {
		if ( isset( $item['children'] ) ) {
			$html .= mailweb_ui_nav_group_html( $item, $tab, $sub );
			continue;
		}
		$cls   = mailweb_ui_nav_class( (string) $item['key'] );
		$html .= '<li' . ( '' !== $cls ? ' class="' . esc_attr( $cls ) . '"' : '' ) . '>' . mailweb_ui_nav_link_html( (string) $item['key'], (string) $item['label'], (string) $item['url'], $item['key'] === $tab ) . '</li>';
	}
	$html .= '</ul></nav>';
	return $html;
}

/** The set-apart class of a top-level tab: Skills starts the group on the right, More from Kits is the lighter promotional item. */
function mailweb_ui_nav_class( string $key ): string {
	return 'skills' === $key ? 'mailweb-topnav__end' : ( 'more' === $key ? 'mailweb-topnav__promo' . ( mailweb_skills_enabled() ? '' : ' mailweb-topnav__end' ) : '' );
}

/** One tab link: its icon and label, aria-current when it is the open tab. */
function mailweb_ui_nav_link_html( string $key, string $label, string $url, bool $on ): string {
	return '<a class="mailweb-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . mailweb_label( mailweb_tab_icon( $key ), $label ) . '</a>';
}

/** One group: the parent (a button, and a link to its first child for no script) and its children (in the markup). */
function mailweb_ui_nav_group_html( array $item, string $tab, string $sub ): string {
	$slug = (string) $item['group'];
	$id   = 'mailweb-topnav-sub-' . $slug;
	$kids = '';
	$open = false; // the open tab is this group's
	foreach ( $item['children'] as $c ) {
		$on    = ( $c['tab'] ?? $item['key'] ) === $tab && $c['sub'] === $sub;
		$kids .= '<li><a class="mailweb-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( $c['url'] ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $c['label'] ) . '</a></li>';
		$open  = $open || $on;
	}
	$cur = $open ? ' is-current' : '';
	return '<li class="mailweb-topnav__group' . $cur . '" data-group="' . esc_attr( $slug ) . '">'
		. '<a class="mailweb-topnav__link mailweb-topnav__parent-link' . $cur . '" href="' . esc_url( $item['children'][0]['url'] ?? $item['url'] ) . '">' . mailweb_label( mailweb_tab_icon( (string) $item['key'] ), (string) $item['label'] ) . '</a>'
		. '<button type="button" class="mailweb-topnav__link mailweb-topnav__parent' . $cur . '" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '">' . mailweb_label( mailweb_tab_icon( (string) $item['key'] ), (string) $item['label'] ) . mailweb_icon( 'chevron-down' ) . '</button>'
		. '<ul class="mailweb-topnav__sub" id="' . esc_attr( $id ) . '">' . $kids . '</ul>'
		. '</li>';
}

/** The navigation bar, printed in the admin header (the first thing under the WordPress admin bar, above the notices). */
function mailweb_ui_bar(): void {
	if ( ! mailweb_is_own_screen() ) {
		return;
	}
	list( $tab, $sub ) = mailweb_ui_current();
	if ( '' === $tab || ! ( current_user_can( MAILWEB_CAP ) || ( 'more' === $tab && function_exists( 'mailweb_more_allowed' ) && mailweb_more_allowed() ) ) ) {
		return;
	}
	echo mailweb_ui_tab_nav_html( mailweb_ui_nav_tree( mailweb_ui_tabs( $tab ) ), $tab, $sub ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
add_action( 'in_admin_header', 'mailweb_ui_bar' );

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
			wp_enqueue_style( 'mailweb-admin-ui', plugins_url( 'assets/admin.css', MAILWEB_FILE ), array(), MAILWEB_VERSION . '-ui5' ); // -ui5: the "?" help tip's rules (no version change).
			wp_enqueue_script( 'mailweb-ui', plugins_url( 'assets/js/mailweb-ui.js', MAILWEB_FILE ), array(), MAILWEB_VERSION . '-ui3', array( 'in_footer' => true, 'strategy' => 'defer' ) );
			wp_enqueue_script( 'mailweb-nav', plugins_url( 'assets/js/mailweb-nav.js', MAILWEB_FILE ), array(), MAILWEB_VERSION . '-ui5', array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
);
