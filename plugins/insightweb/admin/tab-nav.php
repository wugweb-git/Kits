<?php
/**
 * The in-page tab bar: which tab is open, each tab's address and label, and the bar's markup.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Address of a Search Insights tab.
 *
 * @param string $tab overview, keywords or settings.
 */
function insightweb_si_url( string $tab = 'overview' ): string {
	return add_query_arg(
		array(
			'page' => INSIGHTWEB_SI_SLUG,
			'tab'  => $tab,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Where a form action (admin-post.php) goes back to: the tab's screen.
 *
 * @param string $tab The tab.
 */
function insightweb_si_return_url( string $tab = 'overview' ): string {
	return insightweb_si_url( $tab );
}

/**
 * Nonce'd link for a priority row action.
 *
 * @param string $action override_p1 … override_clear.
 * @param int    $id     Keyword record.
 */
function insightweb_si_kw_action_url( string $action, int $id ): string {
	return wp_nonce_url(
		add_query_arg(
			array(
				'insightweb_kw' => $action,
				'kw[]'     => $id,
			),
			insightweb_si_url( 'keywords' )
		),
		'bulk-keywords'
	);
}

/**
 * Tabs other plugins add with the insightweb_si_tabs filter (key => label), e.g. SourceWeb's per-keyword view. Each renders
 * on the action insightweb_si_tab_{key}; the action insightweb_si_load_tab_{key} runs before output (screen options, redirects).
 */
function insightweb_si_extra_tabs(): array {
	$out = array();
	foreach ( (array) apply_filters( 'insightweb_si_tabs', array() ) as $key => $label ) {
		$key = sanitize_key( (string) $key );
		if ( '' !== $key && ! in_array( $key, array( 'overview', 'keywords', 'settings' ), true ) ) {
			$out[ $key ] = (string) $label;
		}
	}
	return function_exists( 'insightweb_tab_order' ) ? insightweb_tab_order( $out ) : $out;
}

/** The current tab. */
function insightweb_si_tab(): string {
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
	if ( 'sourcing' === $tab ) {
		$tab = 'keywords'; // the old Sourcing keywords tab moved to SourceWeb's own Keywords screen; its old address lands on Keywords
	}
	return in_array( $tab, array_merge( array( 'overview', 'keywords', 'settings' ), array_keys( insightweb_si_extra_tabs() ) ), true ) ? $tab : 'overview';
}

/** The tabs between Overview and Settings: Keywords, then the ones other files add (key => label). */
function insightweb_si_tab_labels_native(): array {
	return array( 'keywords' => __( 'Keywords', 'insightweb' ) ) + insightweb_si_extra_tabs();
}

/**
 * The tab list the screen shows and the bar holds: Overview first, then Keywords and the other tabs, Settings, and More from
 * Kits last. The one list both read, so they cannot drift apart.
 */
function insightweb_si_tab_labels(): array {
	$labels = array( 'overview' => __( 'Overview', 'insightweb' ) ) + insightweb_si_tab_labels_native() + array( 'settings' => __( 'Settings', 'insightweb' ) );
	return function_exists( 'insightweb_more_last' ) ? insightweb_more_last( $labels ) : $labels; // More from Kits is the last tab, after Settings.
}

/**
 * The navigation bar: the wordmark (to Overview), a Menu button for when the tabs do not fit, and the tabs, one link each with
 * its icon and label, the open one marked with aria-current.
 *
 * @param array  $labels Tab key => label, in order (insightweb_si_tab_labels()).
 * @param string $tab    The open tab.
 */
function insightweb_si_tab_nav_html( array $labels, string $tab ): string {
	$html  = '<nav class="insightweb-topnav" aria-label="' . esc_attr__( 'InsightWeb', 'insightweb' ) . '">';
	$html .= '<a class="insightweb-topnav__brand" href="' . esc_url( insightweb_si_url( 'overview' ) ) . '"><span class="insightweb-topnav__insight">insight</span><span class="insightweb-topnav__web">web</span></a>';
	$html .= '<button type="button" class="insightweb-topnav__toggle" aria-expanded="false" aria-controls="insightweb-topnav-menu">' . insightweb_icon( 'list' ) . '<span>' . esc_html__( 'Menu', 'insightweb' ) . '</span></button>';
	$html .= '<ul class="insightweb-topnav__list" id="insightweb-topnav-menu">';
	foreach ( $labels as $key => $label ) {
		$on    = (string) $key === $tab;
		$html .= '<li><a class="insightweb-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( insightweb_si_url( (string) $key ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . insightweb_label( insightweb_tab_icon( (string) $key ), (string) $label ) . '</a></li>';
	}
	$html .= '</ul></nav><hr class="wp-header-end">';
	return $html;
}
