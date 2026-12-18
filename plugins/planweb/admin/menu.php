<?php
/**
 * PlanWeb's menu: one page, admin.php?page=planweb, drawn by planweb_screen() (admin/screen.php); its address, the
 * date words and the Type and Status pills every tab uses. The tabs are admin/pages/{tab}.php: the plain page is the
 * Dashboard; Entries, Skills and Settings are tabs of it; m, edit, done or error show the Calendar.
 * The old address admin.php?page=planweb-dates opens the Calendar on its month.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PLANWEB_MENU = 'planweb';

add_action(
	'admin_menu',
	function () {
		if ( ! planweb_on() ) {
			return;
		}
		// Plugins → PlanWeb, opening the Calendar (owner, 11 Nov 2026: "all plugins" under Plugins). Its one screen keeps
		// its address and screen id (toplevel_page_planweb).
		// The Wugweb block (owner, 12 Nov 2026): DirectoryWeb, SourceWeb, RankWeb, InsightWeb, MailWeb, PlanWeb at 58.1-58.7,
		// after one separator (58.05), before WordPress's second separator (59).
		// The icon is the plugin's one-colour SVG as a data URI, which WordPress paints in the admin colour scheme.
		$icon = dirname( __DIR__ ) . '/assets/menu-icon.svg';
		$icon = is_readable( $icon ) ? 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $icon ) ) : 'dashicons-calendar-alt'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own small SVG file.
		add_menu_page( __( 'Calendar', 'planweb' ), __( 'PlanWeb', 'planweb' ), 'edit_planweb_entries', PLANWEB_MENU, 'planweb_screen', $icon, '58.7' );
		$GLOBALS['admin_page_hooks'][ PLANWEB_MENU ] = 'planweb'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screens' hook prefix (planweb_page_…), whatever the title.
		if ( ! isset( $GLOBALS['menu']['58.05'] ) ) {
			$GLOBALS['menu']['58.05'] = array( '', 'read', 'separator-wugweb', '', 'wp-menu-separator', 'separator-wugweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one separator above the block, as core adds its own.
		}
		add_submenu_page( PLANWEB_MENU, __( 'Calendar', 'planweb' ), __( 'Calendar', 'planweb' ), 'edit_planweb_entries', PLANWEB_MENU, 'planweb_screen' );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( planweb_on() && 'index.php' === $hook ) {
			planweb_dashboard_style(); // the Dashboard box's styles (admin/widgets/next.php); PlanWeb's own screens load assets/admin.css (admin/tab-nav.php)
		}
	}
);

/**
 * A month (Y-m) from the request, or ''.
 *
 * @param mixed $raw Raw request value.
 */
function planweb_month_arg( $raw ): string {
	$m = is_string( $raw ) ? sanitize_text_field( wp_unslash( $raw ) ) : '';
	return preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $m ) ? $m : '';
}

/**
 * The Calendar's address.
 *
 * @param array $args Query arguments (m, edit, type, status, done).
 */
function planweb_url( array $args = array() ): string {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . PLANWEB_MENU ) );
}

/**
 * A date in the site's one format, j M Y.
 *
 * @param string $ymd Y-m-d.
 */
function planweb_date_label( string $ymd ): string {
	return wp_date( 'j M Y', strtotime( $ymd . ' 12:00:00' ) );
}

/**
 * "today", "tomorrow", "in 12 days" or "3 days ago".
 *
 * @param string $ymd Y-m-d.
 */
function planweb_when( string $ymd ): string {
	$days = (int) round( ( strtotime( $ymd . ' 12:00:00' ) - strtotime( wp_date( 'Y-m-d' ) . ' 12:00:00' ) ) / DAY_IN_SECONDS );
	if ( 0 === $days ) {
		return __( 'today', 'planweb' );
	}
	if ( 1 === $days ) {
		return __( 'tomorrow', 'planweb' );
	}
	/* translators: %d: number of days. */
	return $days > 0 ? sprintf( _n( 'in %d day', 'in %d days', $days, 'planweb' ), $days ) : sprintf( _n( '%d day ago', '%d days ago', abs( $days ), 'planweb' ), abs( $days ) );
}

/**
 * The Type as a pill: an icon and the word, so colour is never the only signal.
 *
 * @param string $type Type slug.
 */
function planweb_type_badge( string $type ): string {
	$type = isset( PLANWEB_TYPES[ $type ] ) ? $type : 'reminder';
	return planweb_type_pill( $type, PLANWEB_TYPES[ $type ] );
}

/**
 * The Status as a status pill (icon, word and tone).
 *
 * @param string $status Status slug.
 */
function planweb_status_badge( string $status ): string {
	return planweb_status_pill( $status, PLANWEB_STATUSES[ $status ] ?? $status );
}
