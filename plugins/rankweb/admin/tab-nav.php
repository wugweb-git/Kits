<?php
/**
 * The navigation bar under the WordPress admin bar: its tabs (Dashboard, Insights, SEO Score, Modules, FAQ, Tools, Settings, Skills, More from
 * Kits), each tab's icon, the tree the bar draws (Tools and Settings as drop-downs) and the bar's markup.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The icon of each tab. */
function rankweb_tab_icon( string $key ): string {
	return array(
		'dashboard' => 'dashboard',
		'insights'  => 'line-chart',
		'score'     => 'gauge',
		'modules'   => 'plug',
		'faq'       => 'help',
		'tools'     => 'zap',
		'settings'  => 'settings',
		'skills'    => 'file-text',
		'more'      => 'sparkles',
		'links'     => 'link',
		'images'    => 'image',
		'csv'       => 'file-text',
		'redirects' => 'arrow-right',
		'transport' => 'import',
		'webp'      => 'image',
	)[ $key ] ?? 'dot';
}

/**
 * Whether the Skills screen is shown. Off since 19 Dec 2026 (owner: "disable skills"); a site turns it back on with
 * add_filter( 'rankweb_skills_enabled', '__return_true' ).
 */
function rankweb_skills_enabled(): bool {
	return (bool) apply_filters( 'rankweb_skills_enabled', false );
}

/**
 * The plugin's tabs, in bar order: Dashboard, Insights, SEO Score, Modules, FAQ, Tools (a drop-down of the tool screens), Settings, Skills, then
 * More from Kits last (more-from-kits.php). The bar (rankweb_topnav_html()) draws these.
 *
 * @param string $screen The open screen's slug ('' when none of them is open).
 * @return array [ { slug, label, url, current } ].
 */
function rankweb_ui_tabs( string $screen ): array {
	$tabs  = array(
		array(
			'slug'    => 'dashboard',
			'label'   => __( 'Dashboard', 'rankweb' ),
			'url'     => rankweb_ui_url( 'dashboard' ),
			'current' => 'dashboard' === $screen,
		),
		array(
			'slug'    => 'insights',
			'label'   => __( 'Insights', 'rankweb' ),
			'url'     => rankweb_ui_url( 'insights' ),
			'current' => 'insights' === $screen,
		),
		array(
			'slug'    => 'score',
			'label'   => __( 'SEO Score', 'rankweb' ),
			'url'     => rankweb_ui_url( 'score' ),
			'current' => 'score' === $screen,
		),
		array(
			'slug'    => 'faq',
			'label'   => __( 'FAQ', 'rankweb' ),
			'url'     => add_query_arg( 'page', 'rankweb-faq', admin_url( 'admin.php' ) ),
			'current' => 'faq' === $screen,
		),
	);
	$tools = function_exists( 'rankweb_ui_tool_screens' ) ? rankweb_ui_tool_screens() : array();
	if ( $tools ) {
		$first  = reset( $tools );
		$tabs[] = array(
			'slug'    => 'tools',
			'label'   => __( 'Tools', 'rankweb' ),
			'url'     => $first['url'],
			'current' => isset( $tools[ $screen ] ),
		);
	}
	// No Search Insights tab: it is InsightWeb's, with its own menu (owner, 11 Nov 2026).
	if ( current_user_can( 'manage_options' ) ) {
		$tabs[] = array(
			'slug'    => 'settings',
			'label'   => __( 'Settings', 'rankweb' ),
			'url'     => rankweb_ui_url( 'settings' ),
			'current' => 'settings' === $screen,
		);
	}
	if ( function_exists( 'rankweb_skills_enabled' ) && rankweb_skills_enabled() ) { // the shared More-page test loads this function alone
		$tabs[] = array(
			'slug'    => 'skills',
			'label'   => __( 'Skills', 'rankweb' ),
			'url'     => rankweb_ui_url( 'skills' ),
			'current' => 'skills' === $screen,
		);
	}
	return function_exists( 'rankweb_more_tab' ) ? rankweb_more_tab( $tabs, 'more' === $screen ) : $tabs;
}

/**
 * The bar's tree, in bar order: each item is a tab, or a group (a parent with children). Tools is a group of the tool screens;
 * Settings is a group of its sections when there are any, else a plain tab. Every other tab is itself. Pure.
 *
 * @param array[] $tabs     From rankweb_ui_tabs(): [ { slug, label, url, current } ].
 * @param array   $tools    From rankweb_ui_tool_screens(): screen => { label, url }.
 * @param array[] $sections From rankweb_settings_nav(): [ { url, label, current } ] (empty: Settings is a plain tab).
 * @param string  $screen   The open screen.
 * @return array[] Each { slug, label, url, current }, and for a group also { group, children: [ { slug, label, url, current, icon } ] }.
 */
function rankweb_nav_tree( array $tabs, array $tools, array $sections, string $screen ): array {
	$out = array();
	foreach ( $tabs as $t ) {
		$slug = (string) ( $t['slug'] ?? '' );
		$item = array(
			'slug'    => $slug,
			'label'   => (string) ( $t['label'] ?? '' ),
			'url'     => (string) ( $t['url'] ?? '' ),
			'current' => ! empty( $t['current'] ),
		);
		$kids = array();
		if ( 'tools' === $slug ) {
			foreach ( $tools as $key => $tool ) {
				$kids[] = array(
					'slug'    => (string) $key,
					'label'   => (string) $tool['label'],
					'url'     => (string) $tool['url'],
					'current' => (string) $key === $screen,
					'icon'    => true,
					'head'    => 'content' === ( $tool['group'] ?? '' ) ? __( 'Content', 'rankweb' ) : __( 'Site', 'rankweb' ),
				);
			}
		} elseif ( 'settings' === $slug ) {
			foreach ( $sections as $sec ) {
				$kids[] = array(
					'slug'    => 'settings',
					'label'   => (string) $sec['label'],
					'url'     => (string) $sec['url'],
					'current' => 'settings' === $screen && ! empty( $sec['current'] ),
					'icon'    => false,
				);
			}
		}
		if ( $kids ) {
			$item['group']    = $slug;
			$item['children'] = $kids;
		}
		$out[] = $item;
	}
	return $out;
}

/** The set-apart class of a top-level tab: Skills starts the group on the right, More from Kits is the lighter promotional item. */
function rankweb_nav_class( string $slug ): string {
	return 'skills' === $slug ? 'rankweb-topnav__end' : ( 'more' === $slug ? 'rankweb-topnav__promo' : '' );
}

/** One tab link: its icon (unless $icon is false) and label, aria-current when it is the open tab. */
function rankweb_nav_link_html( string $slug, string $label, string $url, bool $on, bool $icon = true ): string {
	return '<a class="rankweb-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . ( $icon ? rankweb_label( rankweb_tab_icon( $slug ), $label ) : esc_html( $label ) ) . '</a>';
}

/**
 * One group: the parent (a button that opens the children, and a link for a reader without a script: Tools to its first tool,
 * Settings to Settings) and its children (in the markup either way). The group is current when one of its children is open.
 *
 * @param array $item A group from rankweb_nav_tree().
 */
function rankweb_nav_group_html( array $item ): string {
	$slug = (string) $item['group'];
	$id   = 'rankweb-topnav-sub-' . $slug;
	$kids = '';
	$head = null;
	foreach ( $item['children'] as $c ) {
		if ( isset( $c['head'] ) && $c['head'] !== $head ) {
			$head  = $c['head'];
			$kids .= '<li class="rankweb-topnav__sub-head" role="presentation">' . esc_html( (string) $head ) . '</li>';
		}
		$kids .= '<li>' . rankweb_nav_link_html( (string) $c['slug'], (string) $c['label'], (string) $c['url'], ! empty( $c['current'] ), ! empty( $c['icon'] ) ) . '</li>';
	}
	$parent_href = 'tools' === $slug ? (string) $item['children'][0]['url'] : (string) $item['url'];
	$cur         = ! empty( $item['current'] ) ? ' is-current' : '';
	return '<li class="rankweb-topnav__group' . $cur . '" data-group="' . esc_attr( $slug ) . '">'
		. '<a class="rankweb-topnav__link rankweb-topnav__parent-link' . $cur . '" href="' . esc_url( $parent_href ) . '">' . esc_html( (string) $item['label'] ) . '</a>'
		. '<button type="button" class="rankweb-topnav__link rankweb-topnav__parent' . $cur . '" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '">' . esc_html( (string) $item['label'] ) . rankweb_icon( 'chevron-down' ) . '</button>'
		. '<ul class="rankweb-topnav__sub" id="' . esc_attr( $id ) . '">' . $kids . '</ul>'
		. '</li>';
}

/**
 * The navigation bar: the wordmark (to the Dashboard), a Menu button for when the tabs do not fit, and the tree: each tab one link
 * with its icon and label, and each group a parent (rankweb_nav_group_html()). The open tab is marked aria-current; a group holding
 * it is marked current too.
 *
 * @param array[] $tree From rankweb_nav_tree().
 */
function rankweb_topnav_html( array $tree ): string {
	$html  = '<nav class="rankweb-topnav" aria-label="' . esc_attr__( 'RankWeb', 'rankweb' ) . '">';
	$html .= '<a class="rankweb-topnav__brand" href="' . esc_url( rankweb_ui_url( 'dashboard' ) ) . '"><span class="rankweb-topnav__rank">rank</span><span class="rankweb-topnav__web">web</span></a>';
	$html .= '<button type="button" class="rankweb-topnav__toggle" aria-expanded="false" aria-controls="rankweb-topnav-menu">' . rankweb_icon( 'list' ) . '<span>' . esc_html__( 'Menu', 'rankweb' ) . '</span></button>';
	$html .= '<ul class="rankweb-topnav__list" id="rankweb-topnav-menu">';
	foreach ( $tree as $item ) {
		if ( isset( $item['children'] ) ) {
			$html .= rankweb_nav_group_html( $item );
			continue;
		}
		$cls   = rankweb_nav_class( (string) $item['slug'] );
		$html .= '<li' . ( '' !== $cls ? ' class="' . $cls . '"' : '' ) . '>' . rankweb_nav_link_html( (string) $item['slug'], (string) $item['label'], (string) $item['url'], ! empty( $item['current'] ) ) . '</li>';
	}
	return $html . '</ul>' . rankweb_topnav_score_html() . '</nav>';
}

/**
 * The site's SEO Score as a ring with the number in the middle, at the right end of the navigation bar. The ring fills to the
 * score; with no scored item yet it is empty with a dash. Nothing prints when the SEO Score is not loaded.
 *
 * @param array|null $site array( 'score' => ?int, 'count' => int ), or null to read it (rankweb_seo_score_site()).
 */
function rankweb_topnav_score_html( ?array $site = null ): string {
	if ( null === $site ) {
		if ( ! function_exists( 'rankweb_seo_score_site' ) ) {
			return '';
		}
		$site = rankweb_seo_score_site();
	}
	$score = isset( $site['score'] ) && null !== $site['score'] ? max( 0, min( 100, (int) $site['score'] ) ) : null;
	$count = (int) ( $site['count'] ?? 0 );
	$band  = array( 'hi' => 'good', 'mid' => 'ok', 'lo' => 'bad', 'none' => 'none' )[ rankweb_score_level( $score ) ]; // the bands: rankweb_score_level().
	$label = null === $score
		? __( 'SEO Score: no item scored yet. Scores appear as items are saved.', 'rankweb' )
		/* translators: 1: the SEO Score (0 to 100), 2: number of items scored. */
		: sprintf( _n( 'SEO Score %1$d out of 100, the average of %2$d scored item', 'SEO Score %1$d out of 100, the average of %2$d scored items', $count, 'rankweb' ), $score, $count );
	$html  = '<a class="rankweb-topnav__score rankweb-topnav__score--' . $band . '" href="' . esc_url( rankweb_ui_url( 'score' ) ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">'; // opens the SEO Score screen (19 Dec 2026).
	$html .= '<svg viewBox="0 0 36 36" width="40" height="40" aria-hidden="true" focusable="false">';
	$html .= '<circle class="rankweb-topnav__score-track" cx="18" cy="18" r="15.9155" fill="none" stroke-width="3"/>';
	if ( null !== $score && $score > 0 ) {
		$html .= '<circle class="rankweb-topnav__score-arc" cx="18" cy="18" r="15.9155" fill="none" stroke-width="3" stroke-linecap="round" stroke-dasharray="' . $score . ' 100" transform="rotate(-90 18 18)"/>';
	}
	$html .= '<text class="rankweb-topnav__score-num" x="18" y="18" text-anchor="middle" dominant-baseline="central">' . ( null === $score ? '–' : $score ) . '</text>';
	return $html . '</svg></a>';
}

/** The open screen, for the bar: a screen from rankweb_ui_wanted(), 'more' on More from Kits, '' elsewhere. */
function rankweb_nav_screen(): string {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
	if ( 'rankweb-more' === $page ) {
		return 'more';
	}
	return function_exists( 'rankweb_ui_wanted' ) ? rankweb_ui_wanted() : '';
}

/**
 * The navigation bar, printed in the admin header (not inside the content), so it is the first thing under the WordPress admin bar
 * and WordPress's notices print below it. Priority 10000: after components.php drops the legacy strip (priorities 0 to 9999).
 */
function rankweb_screen_bar(): void {
	$screen = rankweb_nav_screen();
	if ( '' === $screen || ! function_exists( 'rankweb_is_own_screen' ) || ! rankweb_is_own_screen() ) {
		return;
	}
	$allowed = 'more' === $screen ? ( function_exists( 'rankweb_more_allowed' ) && rankweb_more_allowed() ) : current_user_can( rankweb_ui_cap( $screen ) );
	if ( ! $allowed ) {
		return;
	}
	$tools    = function_exists( 'rankweb_ui_tool_screens' ) ? rankweb_ui_tool_screens() : array();
	$sections = function_exists( 'rankweb_settings_nav' ) && function_exists( 'rankweb_seo_setting_tabs' ) && current_user_can( 'manage_options' ) ? rankweb_settings_nav() : array();
	echo rankweb_topnav_html( rankweb_nav_tree( rankweb_ui_tabs( $screen ), $tools, $sections, $screen ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
add_action( 'in_admin_header', 'rankweb_screen_bar', 10000 );
