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
 * The tab bar under the header: one link per tab, the open one marked.
 *
 * @param array  $labels Tab key => label, in order.
 * @param string $tab    The open tab.
 */
function insightweb_si_tab_nav_html( array $labels, string $tab ): string {
	$html = '';
	$html .= '<nav class="nav-tab-wrapper insightweb-tabs" aria-label="' . esc_attr__( 'InsightWeb tabs', 'insightweb' ) . '">';
	foreach ( $labels as $key => $label ) {
		$html .= '<a href="' . esc_url( insightweb_si_url( $key ) ) . '" class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '"' . ( $key === $tab ? ' aria-current="page"' : '' ) . '>' . insightweb_label( insightweb_tab_icon( (string) $key ), (string) $label ) . '</a>';
	}
	$html .= '</nav><hr class="wp-header-end">';
	return $html;
}
