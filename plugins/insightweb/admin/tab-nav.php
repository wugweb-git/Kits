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
		$tab = 'keywords'; // the Sourcing keywords tab is a sub-tab of Keywords (owner, 18 Dec 2026); its old address lands on it (insightweb_sk_requested())
	}
	return in_array( $tab, array_merge( array( 'overview', 'keywords', 'settings' ), array_keys( insightweb_si_extra_tabs() ) ), true ) ? $tab : 'overview';
}

/** The tabs between Overview and Settings: Keywords, then the ones other files add (key => label). */
function insightweb_si_tab_labels_native(): array {
	return array( 'keywords' => __( 'Keywords', 'insightweb' ) ) + insightweb_si_extra_tabs();
}

/** Every tab the bar can show, key => label (the native tabs and the ones the filter adds). */
function insightweb_si_tab_all(): array {
	return array( 'overview' => __( 'Overview', 'insightweb' ), 'keywords' => __( 'Keywords', 'insightweb' ) ) + insightweb_si_extra_tabs() + array( 'settings' => __( 'Settings', 'insightweb' ) );
}

/**
 * The bar's tree, in bar order: each item is a tab, or a group (a parent with children). A group has a key when the parent is
 * itself a tab (Settings), and children that are tabs (key) or Settings sections (section). A tab the filter adds that the bar
 * does not know comes as its own item after Clarity, in the filter's order. Pure: $all is key => label.
 *
 * @param array $all Tab key => label, from insightweb_si_tab_all().
 * @return array
 */
function insightweb_si_nav_tree( array $all ): array {
	$known = array( 'overview', 'keywords', 'rising', 'pages', 'recommendations', 'links', 'clarity', 'server', 'checklist', 'settings', 'skills', 'more' );
	$leaf  = function ( string $key ) use ( $all ): ?array {
		return isset( $all[ $key ] ) ? array( 'key' => $key, 'label' => (string) $all[ $key ] ) : null;
	};
	$group = function ( string $slug, string $label, array $keys ) use ( $all ): ?array {
		$children = array();
		foreach ( $keys as $k ) {
			if ( isset( $all[ $k ] ) ) {
				$children[] = array( 'key' => $k, 'label' => (string) $all[ $k ] );
			}
		}
		return $children ? array( 'group' => $slug, 'key' => null, 'label' => $label, 'children' => $children ) : null;
	};
	$extra = array();
	foreach ( $all as $k => $label ) {
		if ( ! in_array( (string) $k, $known, true ) ) {
			$extra[] = array( 'key' => (string) $k, 'label' => (string) $label );
		}
	}
	$sections = array();
	if ( function_exists( 'insightweb_settings_groups' ) ) {
		foreach ( insightweb_settings_groups() as $slug => $g ) {
			$sections[] = array( 'section' => (string) $slug, 'label' => (string) $g[0] );
		}
	}
	// Skills is the last entry of Settings (owner, 18 Dec 2026): its own screen, so after the seven sections of the Settings screen
	// and set apart from them in the drop-down. Its address is unchanged (?tab=skills).
	if ( isset( $all['skills'] ) ) {
		$sections[] = array( 'key' => 'skills', 'label' => (string) $all['skills'] );
	}
	$settings = isset( $all['settings'] ) ? array( 'group' => 'settings', 'key' => 'settings', 'label' => (string) $all['settings'], 'children' => $sections ) : null;
	$items    = array_merge(
		array( $leaf( 'overview' ), $leaf( 'keywords' ), $leaf( 'rising' ), $leaf( 'pages' ), $leaf( 'recommendations' ), $leaf( 'links' ), $leaf( 'clarity' ) ),
		$extra,
		array( $group( 'health', __( 'Site Health', 'insightweb' ), array( 'server', 'checklist' ) ), $settings, $leaf( 'more' ) )
	);
	return array_values( array_filter( $items ) );
}

/**
 * The tab labels, key => label, in bar order, every tab once: the screen reads its title from this (insightweb_si_tab_nav_html
 * shows the same tree).
 */
function insightweb_si_tab_labels(): array {
	$out = array();
	foreach ( insightweb_si_nav_tree( insightweb_si_tab_all() ) as $item ) {
		if ( isset( $item['children'] ) ) {
			if ( null !== $item['key'] ) {
				$out[ $item['key'] ] = $item['label'];
			}
			foreach ( $item['children'] as $c ) {
				if ( isset( $c['key'] ) ) {
					$out[ $c['key'] ] = $c['label'];
				}
			}
		} else {
			$out[ $item['key'] ] = $item['label'];
		}
	}
	return $out;
}

/**
 * The navigation bar: the wordmark (to Overview), a Menu button for when the tabs do not fit, and the tree: each tab one link with
 * its icon and label, and each group a parent. A parent is a button that opens its children (aria-expanded, aria-controls), and
 * a link to its first child for a reader without a script; the children are in the markup either way. The open tab is marked
 * aria-current; a group holding it is marked current too.
 *
 * @param array  $tree    The tree from insightweb_si_nav_tree().
 * @param string $tab     The open tab.
 * @param string $section The open Settings section (only when $tab is settings; Connections when empty).
 */
function insightweb_si_tab_nav_html( array $tree, string $tab, string $section = '' ): string {
	if ( '' === $section ) {
		$section = 'connections';
	}
	$html  = '<nav class="insightweb-topnav" aria-label="' . esc_attr__( 'InsightWeb', 'insightweb' ) . '">';
	$html .= '<a class="insightweb-topnav__brand" href="' . esc_url( insightweb_si_url( 'overview' ) ) . '" aria-label="InsightWeb"><span class="insightweb-topnav__insight">insight</span><span class="insightweb-topnav__web">web</span></a>';
	$html .= '<button type="button" class="insightweb-topnav__toggle" aria-expanded="false" aria-controls="insightweb-topnav-menu">' . insightweb_icon( 'list' ) . '<span>' . esc_html__( 'Menu', 'insightweb' ) . '</span></button>';
	$html .= '<ul class="insightweb-topnav__list" id="insightweb-topnav-menu">';
	foreach ( $tree as $item ) {
		if ( isset( $item['children'] ) ) {
			$html .= insightweb_si_nav_group_html( $item, $tab, $section );
			continue;
		}
		$on    = $item['key'] === $tab;
		$cls   = insightweb_si_nav_class( (string) $item['key'] );
		$html .= '<li' . ( '' !== $cls ? ' class="' . $cls . '"' : '' ) . '>' . insightweb_si_nav_link_html( $item['key'], $item['label'], $on ) . '</li>';
	}
	$html .= '</ul></nav>';
	return $html;
}

/** The set-apart class of a top-level tab: More from Kits is the lighter promotional item. */
function insightweb_si_nav_class( string $key ): string {
	return 'more' === $key ? 'insightweb-topnav__promo' : '';
}

/** One tab link: its icon and label, aria-current when it is the open tab. */
function insightweb_si_nav_link_html( string $key, string $label, bool $on ): string {
	return '<a class="insightweb-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( insightweb_si_url( $key ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . insightweb_label( insightweb_tab_icon( $key ), $label ) . '</a>';
}

/** One group: the parent (a button, and a link to its first child for no script) and its children (in the markup). */
function insightweb_si_nav_group_html( array $item, string $tab, string $section ): string {
	$slug  = (string) $item['group'];
	$id    = 'insightweb-topnav-sub-' . $slug;
	$first = $item['children'][0];
	$kids  = '';
	$open  = false; // a child (or the parent tab) is the open one
	$where = ''; // The label of the open child, shown beside the group in the narrow Menu.
	if ( null !== $item['key'] && $item['key'] === $tab ) {
		$open = true;
	}
	foreach ( $item['children'] as $c ) {
		if ( isset( $c['key'] ) ) {
			$on   = $c['key'] === $tab;
			$href = insightweb_si_url( $c['key'] );
			// Skills is a screen of its own among the Settings sections: a rule above it says so.
			// The entries of a group read alike: the Settings drop-down has no icons, so Skills has none there either (it keeps its own on the Skills screen's heading).
			if ( 'skills' === $c['key'] ) {
				$kids .= '<li class="insightweb-topnav__sub-end"><a class="insightweb-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( $href ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $c['label'] ) . '</a></li>';
			} else {
				$kids .= '<li>' . insightweb_si_nav_link_html( $c['key'], $c['label'], $on ) . '</li>';
			}
		} else {
			$on   = 'settings' === $tab && $c['section'] === $section;
			$href = add_query_arg( 'section', $c['section'], insightweb_si_url( 'settings' ) );
			$kids .= '<li><a class="insightweb-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( $href ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $c['label'] ) . '</a></li>';
		}
		$open = $open || $on;
		if ( $on ) {
			$where = (string) $c['label'];
		}
	}
	$parent_href = null !== $item['key'] ? insightweb_si_url( $item['key'] ) : ( isset( $first['key'] ) ? insightweb_si_url( $first['key'] ) : add_query_arg( 'section', $first['section'], insightweb_si_url( 'settings' ) ) );
	$cur         = $open ? ' is-current' : '';
	return '<li class="insightweb-topnav__group' . $cur . '" data-group="' . esc_attr( $slug ) . '">'
		. '<a class="insightweb-topnav__link insightweb-topnav__parent-link' . $cur . '" href="' . esc_url( $parent_href ) . '">' . esc_html( $item['label'] ) . '</a>'
		. '<button type="button" class="insightweb-topnav__link insightweb-topnav__parent' . $cur . '" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '"' . ( $open ? ' aria-current="true"' : '' ) . '>' . esc_html( $item['label'] ) . ( '' !== $where ? '<span class="insightweb-topnav__where" aria-hidden="true">' . esc_html( $where ) . '</span>' : '' ) . insightweb_icon( 'chevron-down' ) . '</button>'
		. '<ul class="insightweb-topnav__sub" id="' . esc_attr( $id ) . '">' . $kids . '</ul>'
		. '</li>';
}
