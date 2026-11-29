<?php
/**
 * DirectoryWeb's screen components: the page header, icon labels, buttons, pills, states, field rows, list toolbar, brand
 * marks and the one toast. One definition each; every screen prints these instead of its own markup. The classes
 * (directoryweb-*) and the tokens live in assets/admin.css (generated from tools/build/vanilla-css/admin.css.tpl).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Icon and text for a button, link or heading. The text is escaped here. */
function directoryweb_icon_text( string $icon, string $text ): string {
	return directoryweb_icon( $icon ) . ' ' . esc_html( $text );
}

/**
 * A real heading with an icon before it. $level 2 to 4.
 *
 * @param int    $level Heading level.
 * @param string $text  Title (plain text).
 * @param string $icon  Icon name ('' for none).
 */
function directoryweb_h( int $level, string $text, string $icon = '' ): string {
	$level = max( 2, min( 4, $level ) );
	return '<h' . $level . '>' . ( '' !== $icon ? directoryweb_icon( $icon ) . ' ' : '' ) . esc_html( $text ) . '</h' . $level . '>';
}

/** The icon each status word carries. */
function directoryweb_state_icon( string $state ): string {
	return array(
		'success' => 'success',
		'error'   => 'error',
		'warning' => 'warning',
		'info'    => 'info',
		'neutral' => 'minus',
		'running' => 'loading',
	)[ $state ] ?? 'minus';
}

/**
 * A status pill: icon, text, colour (never colour alone).
 *
 * @param string $state success, error, warning, info, neutral (running is info with a spinner).
 * @param string $text  The state in words.
 * @param string $icon  Icon name; default by state.
 * @param string $size  '' or sm.
 */
function directoryweb_pill( string $state, string $text, string $icon = '', string $size = '' ): string {
	$tone = 'running' === $state ? 'info' : $state;
	$tone = in_array( $tone, array( 'success', 'error', 'warning', 'info', 'neutral' ), true ) ? $tone : 'neutral';
	return '<span class="directoryweb-status directoryweb-status--' . $tone . ( 'sm' === $size ? ' directoryweb-status--sm' : '' ) . '">' . directoryweb_icon( '' !== $icon ? $icon : directoryweb_state_icon( $state ) ) . ' ' . esc_html( $text ) . '</span>';
}

/** A count pill. */
function directoryweb_count_pill( int $n ): string {
	return '<span class="directoryweb-pill directoryweb-pill--count">' . esc_html( number_format_i18n( $n ) ) . '</span>';
}

/**
 * A button or link as a button, with an icon. Real <button> for actions, <a> only when href is given.
 *
 * @param string $label Visible text.
 * @param string $icon  Icon name.
 * @param array  $a     href, type, name, value, variant (primary|ghost|danger|link), size (sm|lg), class, attrs (escaped string), aria_label.
 */
function directoryweb_btn( string $label, string $icon, array $a = array() ): string {
	$cls  = 'directoryweb-btn' . ( ! empty( $a['variant'] ) ? ' directoryweb-btn--' . $a['variant'] : '' ) . ( ! empty( $a['size'] ) ? ' directoryweb-btn--' . $a['size'] : '' ) . ( ! empty( $a['class'] ) ? ' ' . $a['class'] : '' );
	$attr = ( ! empty( $a['aria_label'] ) ? ' aria-label="' . esc_attr( $a['aria_label'] ) . '"' : '' ) . ( $a['attrs'] ?? '' );
	$in   = ( '' !== $icon ? directoryweb_icon( $icon ) : '' ) . '<span>' . esc_html( $label ) . '</span>';
	if ( ! empty( $a['href'] ) ) {
		return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $a['href'] ) . '"' . $attr . '>' . $in . '</a>';
	}
	return '<button type="' . esc_attr( $a['type'] ?? 'button' ) . '" class="' . esc_attr( $cls ) . '"' . ( ! empty( $a['name'] ) ? ' name="' . esc_attr( $a['name'] ) . '"' : '' ) . ( isset( $a['value'] ) ? ' value="' . esc_attr( (string) $a['value'] ) . '"' : '' ) . $attr . '>' . $in . '</button>';
}

/** A submit button with an icon (replaces submit_button() on DirectoryWeb's screens). */
function directoryweb_submit_btn( string $label, string $icon, string $variant = '', string $name = 'submit', string $attrs = '' ): string {
	return directoryweb_btn(
		$label,
		$icon,
		array(
			'type'    => 'submit',
			'name'    => $name,
			'value'   => '1',
			'variant' => $variant,
			'attrs'   => $attrs,
		)
	);
}

/**
 * An icon-only button: it always carries an aria-label and a tooltip.
 *
 * @param string $icon  Icon name.
 * @param string $label What it does (aria-label and tooltip).
 * @param array  $a     href, type, name, value, variant (outline|danger), size (sm), attrs.
 */
function directoryweb_ibtn( string $icon, string $label, array $a = array() ): string {
	$cls  = 'directoryweb-ibtn' . ( ! empty( $a['variant'] ) ? ' directoryweb-ibtn--' . $a['variant'] : '' ) . ( ! empty( $a['size'] ) ? ' directoryweb-ibtn--' . $a['size'] : '' );
	$attr = ' aria-label="' . esc_attr( $label ) . '" data-tip="' . esc_attr( $label ) . '"' . ( $a['attrs'] ?? '' );
	if ( ! empty( $a['href'] ) ) {
		return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $a['href'] ) . '"' . $attr . '>' . directoryweb_icon( $icon ) . '</a>';
	}
	return '<button type="' . esc_attr( $a['type'] ?? 'button' ) . '" class="' . esc_attr( $cls ) . '"' . ( ! empty( $a['name'] ) ? ' name="' . esc_attr( $a['name'] ) . '"' : '' ) . ( isset( $a['value'] ) ? ' value="' . esc_attr( (string) $a['value'] ) . '"' : '' ) . $attr . '>' . directoryweb_icon( $icon ) . '</button>';
}

/**
 * The one empty / error / offline pattern.
 *
 * @param string $variant empty, loading, error, offline, denied, disconnected, partial.
 * @param string $title   What the state is, one short line.
 * @param string $text    What happened and what to do (plain language, no apology).
 * @param string $actions Escaped button markup ('' for none).
 */
function directoryweb_state( string $variant, string $title, string $text = '', string $actions = '' ): string {
	$icons = array(
		'empty'        => 'inbox',
		'loading'      => 'loading',
		'error'        => 'error',
		'offline'      => 'wifi-off',
		'denied'       => 'lock',
		'disconnected' => 'unplug',
		'partial'      => 'warning',
	);
	$out   = '<div class="directoryweb-state directoryweb-state--' . esc_attr( $variant ) . '"' . ( 'error' === $variant ? ' role="alert"' : '' ) . ( 'loading' === $variant ? ' aria-busy="true"' : '' ) . '>';
	$out  .= '<p class="directoryweb-state__head">' . directoryweb_icon( $icons[ $variant ] ?? 'info' ) . '<span>' . esc_html( $title ) . '</span>' . ( 'offline' === $variant ? ' <span class="directoryweb-stale">' . esc_html__( 'Stale', 'directoryweb' ) . '</span>' : '' ) . '</p>';
	if ( '' !== $text ) {
		$out .= '<p class="directoryweb-state__text">' . esc_html( $text ) . '</p>';
	}
	if ( 'loading' === $variant ) {
		$out .= '<span class="directoryweb-skel directoryweb-skel--w3"></span><span class="directoryweb-skel directoryweb-skel--w2"></span><span class="directoryweb-skel directoryweb-skel--w1"></span>';
	}
	if ( '' !== $actions ) {
		$out .= '<div class="directoryweb-state__actions">' . $actions . '</div>';
	}
	return $out . '</div>';
}

/** A card of one figure: label with icon, value, optional extra markup (a pill or a button). */
function directoryweb_kpi( string $label, string $icon, string $value, string $extra_html = '' ): string {
	return '<div class="directoryweb-kpi"><span class="directoryweb-kpi__label">' . directoryweb_icon( $icon ) . '<span>' . esc_html( $label ) . '</span></span><strong class="directoryweb-kpi__value">' . esc_html( $value ) . '</strong><span class="directoryweb-kpi__delta">' . $extra_html . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the extra markup is built by this file's own helpers.
}

/**
 * One form row in the label/field layout (label left, control and hint right).
 *
 * @param string $id      The control's id ('' for a group: the label is then plain text).
 * @param string $label   Label text.
 * @param string $control Control markup, already escaped.
 * @param string $hint    Hint text (plain, escaped here).
 */
function directoryweb_field( string $id, string $label, string $control, string $hint = '' ): string {
	$l = '' !== $id ? '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' : '<span class="directoryweb-label">' . esc_html( $label ) . '</span>';
	return '<div class="directoryweb-field">' . $l . '<div class="directoryweb-field__body">' . $control . ( '' !== $hint ? '<span class="directoryweb-hint">' . esc_html( $hint ) . '</span>' : '' ) . '</div></div>';
}

/* ---------- Screens, header and tabs ---------- */

/** The icon of each tab. */
function directoryweb_tab_icon( string $key ): string {
	return array(
		'dashboard'    => 'dashboard',
		'listings'     => 'list',
		'setup'        => 'sliders',
		'claims'       => 'shield-check',
		'transfer'     => 'upload',
		'settings'     => 'settings',
		'more'         => 'sparkles',
		'types'        => 'tag',
		'schema'       => 'database',
		'forms'        => 'plug',
		'place-intros' => 'map-pin',
	)[ $key ] ?? 'dot';
}

/** The screens, by name: the label each has in the header meta line and the browser tab. */
function directoryweb_screen_labels(): array {
	return array(
		'dashboard'    => __( 'Dashboard', 'directoryweb' ),
		'listings'     => __( 'Listings', 'directoryweb' ),
		'types'        => __( 'Listing Types', 'directoryweb' ),
		'schema'       => __( 'Schema & Fields', 'directoryweb' ),
		'forms'        => __( 'Form Integrations', 'directoryweb' ),
		'place-intros' => __( 'Place intros', 'directoryweb' ),
		'claims'       => __( 'Claims', 'directoryweb' ),
		'transfer'     => __( 'Import / Export', 'directoryweb' ),
		'settings'     => __( 'Settings', 'directoryweb' ),
		'more'         => __( 'More from Kits', 'directoryweb' ),
	);
}

/** The screens under the Setup tab: the ones the sub-row offers. */
function directoryweb_setup_screens(): array {
	return array( 'types', 'schema', 'forms', 'place-intros' );
}

/**
 * Which DirectoryWeb screen this request is: a key of directoryweb_screen_labels(), or '' when it is none of them.
 */
function directoryweb_current_screen(): string {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is open; nothing is saved here.
	$type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same.
	$map  = array(
		DIRECTORYWEB_PAGE          => 'dashboard',
		DIRECTORYWEB_LISTINGS_PAGE => 'listings',
		'directoryweb-types'       => 'types',
		'directoryweb-schema'      => 'schema',
		'directoryweb-forms'       => 'forms',
		'directoryweb-claims'      => 'claims',
		'directoryweb-transfer'    => 'transfer',
		DIRECTORYWEB_SETTINGS_PAGE => 'settings',
		'directoryweb-more'        => 'more',
	);
	if ( defined( 'DIRECTORYWEB_PLACE_INTROS_PAGE' ) ) {
		$map[ DIRECTORYWEB_PLACE_INTROS_PAGE ] = 'place-intros';
	}
	if ( '' !== $page ) {
		return $map[ $page ] ?? '';
	}
	$pagenow = $GLOBALS['pagenow'] ?? '';
	return 'edit.php' === $pagenow && '' !== $type && directoryweb_post_type() === $type ? 'listings' : '';
}

/**
 * The meta line under the plugin name: the screen, the number of listings and the version, in small muted text.
 *
 * @param string $screen Name of the open screen.
 * @return string HTML.
 */
function directoryweb_head_meta( string $screen ): string {
	$parts = array( '<span>' . esc_html( $screen ) . '</span>' );
	if ( function_exists( 'wp_count_posts' ) ) {
		$n = (int) ( wp_count_posts( directoryweb_post_type() )->publish ?? 0 );
		/* translators: %s: number of published listings. */
		$parts[] = '<span>' . directoryweb_icon( 'list' ) . ' ' . esc_html( sprintf( _n( '%s published listing', '%s published listings', $n, 'directoryweb' ), number_format_i18n( $n ) ) ) . '</span>';
	}
	if ( defined( 'DIRECTORYWEB_VERSION' ) ) {
		$parts[] = '<span>v' . esc_html( DIRECTORYWEB_VERSION ) . '</span>';
	}
	return implode( '', $parts );
}

/**
 * The shared page top: H1 with the plugin name, the meta line, one row of icon tabs and, while a Setup screen is open, its sub-row of buttons.
 *
 * @param string $screen The open screen's name (a key of directoryweb_screen_labels()).
 */
function directoryweb_print_head( string $screen ): void {
	$labels = directoryweb_screen_labels();
	$tabs   = directoryweb_ui_tabs( $screen );
	if ( 'more' === $screen ) {
		foreach ( $tabs as $i => $t ) {
			$tabs[ $i ]['current'] = 'more' === $t['slug'];
		}
	}
	$setup = in_array( $screen, directoryweb_setup_screens(), true );
	$name  = (string) ( $labels[ $screen ] ?? '' );
	if ( $setup ) {
		$name = __( 'Setup', 'directoryweb' ) . ' / ' . $name;
	}
	echo '<div class="wrap directoryweb-shell"><header class="directoryweb-head"><h1 class="directoryweb-head__title">' . esc_html__( 'DirectoryWeb', 'directoryweb' ) . '</h1><p class="directoryweb-head__meta">' . directoryweb_head_meta( $name ) . '</p></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	echo '<nav class="nav-tab-wrapper directoryweb-tabs" aria-label="' . esc_attr__( 'DirectoryWeb tabs', 'directoryweb' ) . '">';
	foreach ( $tabs as $t ) {
		echo '<a href="' . esc_url( (string) $t['url'] ) . '" class="nav-tab' . ( ! empty( $t['current'] ) ? ' nav-tab-active' : '' ) . '"' . ( ! empty( $t['current'] ) ? ' aria-current="page"' : '' ) . '>' . directoryweb_icon_text( directoryweb_tab_icon( (string) $t['slug'] ), (string) $t['label'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon markup and an escaped label.
	}
	echo '</nav>';
	if ( $setup ) {
		echo '<nav class="directoryweb-subnav" aria-label="' . esc_attr__( 'Setup screens', 'directoryweb' ) . '">';
		foreach ( directoryweb_setup_screens() as $key ) {
			$url = 'place-intros' === $key ? ( function_exists( 'directoryweb_place_intros_url' ) ? directoryweb_place_intros_url() : '' ) : directoryweb_ui_url( $key );
			if ( '' === $url ) {
				continue;
			}
			echo directoryweb_btn( (string) $labels[ $key ], directoryweb_tab_icon( $key ), array( 'href' => $url, 'size' => 'sm', 'attrs' => $key === $screen ? ' aria-current="page"' : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</nav>';
	}
	echo '<hr class="wp-header-end"></div>';
}

/** Start a screen's body: the output is collected until directoryweb_screen_close(), so its tables and headings can be completed. */
function directoryweb_screen_open(): void {
	// The inner div keeps a screen's first heading from being the first child of .wrap, which WordPress sizes as a page title.
	echo '<div class="wrap directoryweb-screen"><div class="directoryweb-body">';
	ob_start();
}

/** End a screen's body: every table in a scroll region, every heading with its icon, every notice with its status icon. */
function directoryweb_screen_close(): void {
	echo directoryweb_wrap_tables( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escapes its own output.
	echo '</div></div>';
}

/**
 * Wrap every data table in a scroll region (keyboard reachable, with a scroll hint), so a wide table scrolls inside the page.
 *
 * @param string $html Screen markup.
 */
function directoryweb_wrap_tables( string $html ): string {
	$html = directoryweb_decorate_headings( $html );
	// Hand-written notices get their status icon too.
	$html = (string) preg_replace_callback(
		'#(<div class="notice notice-(success|error|warning|info)[^"]*"[^>]*>\s*<p>)(?!\s*<svg)#',
		function ( $m ) {
			return $m[1] . directoryweb_icon( directoryweb_state_icon( $m[2] ) ) . ' ';
		},
		$html
	);
	return (string) preg_replace_callback(
		'#<table\b[^>]*>.*?</table>#s',
		function ( $m ) {
			if ( false !== strpos( $m[0], 'role="presentation"' ) || false !== strpos( $m[0], 'directoryweb-sr' ) ) {
				return $m[0]; // a layout, not data
			}
			return '<div class="directoryweb-table-wrap" tabindex="0" role="region" aria-label="' . esc_attr__( 'Table (scrolls sideways)', 'directoryweb' ) . '">' . $m[0] . '</div>';
		},
		$html
	);
}

/** The icon for a heading by what its text is about. */
function directoryweb_heading_icon( string $text ): string {
	$t   = strtolower( $text );
	$map = array(
		'type' => 'tag', 'schema' => 'database', 'field' => 'database', 'preset' => 'sparkles', 'mapping' => 'plug', 'provider' => 'plug', 'form' => 'plug',
		'export' => 'download', 'import' => 'upload', 'claim' => 'shield-check', 'intro' => 'map-pin', 'place' => 'map-pin', 'change' => 'edit',
		'action' => 'zap', 'overview' => 'dashboard', 'status' => 'info', 'listing' => 'list', 'setting' => 'settings', 'report' => 'clipboard',
		'plugin' => 'sparkles', 'dashboard' => 'dashboard',
	);
	foreach ( $map as $k => $icon ) {
		if ( false !== strpos( $t, $k ) ) {
			return $icon;
		}
	}
	return 'list';
}

/** Put an icon before every plain h2, h3 and h4 that has none, so each section heading reads the same. */
function directoryweb_decorate_headings( string $html ): string {
	return (string) preg_replace_callback(
		'#<h([234])>(?!<svg)(.*?)</h\1>#s',
		function ( $m ) {
			return '<h' . $m[1] . '>' . directoryweb_icon( directoryweb_heading_icon( html_entity_decode( wp_strip_all_tags( $m[2] ), ENT_QUOTES ) ) ) . ' ' . $m[2] . '</h' . $m[1] . '>';
		},
		$html
	);
}

/* ---------- List toolbar (search, rows per page, active filters, result count) ---------- */

/** Rows per page a list offers. */
function directoryweb_per_page_choices(): array {
	return array( 20, 50, 100 );
}

/**
 * The rows per page the request asks for, only when it is one of the choices; the list's own number otherwise.
 *
 * @param int $default The list's number.
 */
function directoryweb_per_page_arg( int $default = 20 ): int {
	$want = isset( $_REQUEST['per_page'] ) ? absint( wp_unslash( $_REQUEST['per_page'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list's page size; read only.
	return in_array( $want, directoryweb_per_page_choices(), true ) ? $want : $default;
}

/** The search words of the request (field s), trimmed. */
function directoryweb_search_arg(): string {
	return isset( $_REQUEST['s'] ) ? trim( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list's search words; read only.
}

/**
 * Work out which rows of a list show: the ones that match the search words, on the page asked for. Rows that do not show are
 * kept in the page, hidden, so a form that posts the whole list (Schema & Fields, Listing Types) still posts every row.
 *
 * @param string[] $haystacks Text to search for each row, in row order.
 * @param int      $per       Default rows per page.
 * @return array{show:bool[],total:int,per:int,paged:int,pages:int,from:int,to:int,s:string}
 */
function directoryweb_list_window( array $haystacks, int $per = 20 ): array {
	$s     = directoryweb_search_arg();
	$per   = directoryweb_per_page_arg( $per );
	$match = array();
	foreach ( $haystacks as $i => $h ) {
		if ( '' === $s || false !== stripos( (string) $h, $s ) ) {
			$match[] = $i;
		}
	}
	$total = count( $match );
	$pages = max( 1, (int) ceil( $total / $per ) );
	$paged = min( $pages, max( 1, isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the page of a list; read only.
	$show  = array();
	foreach ( array_slice( $match, ( $paged - 1 ) * $per, $per ) as $i ) {
		$show[ $i ] = true;
	}
	return array(
		'show'  => $show,
		'total' => $total,
		'per'   => $per,
		'paged' => $paged,
		'pages' => $pages,
		'from'  => $total ? ( $paged - 1 ) * $per + 1 : 0,
		'to'    => min( $total, $paged * $per ),
		's'     => $s,
	);
}

/**
 * Print a list's toolbar: search, rows per page, the number of active filters with a Clear button, the result count and, when there is more than one page, the page buttons.
 * It is a GET form on its own (never inside a POST form): every choice lands in the address.
 *
 * @param array    $w            directoryweb_list_window() (or the same keys: total, per, paged, pages, from, to).
 * @param string   $search_label Label of the search button.
 * @param string   $search_id    Search input id.
 * @param array    $hidden       Fields to keep in the address (page, post_type, status ...): name => value.
 * @param string[] $filter_keys  Request fields that filter this list besides s.
 */
function directoryweb_list_toolbar( array $w, string $search_label, string $search_id, array $hidden = array(), array $filter_keys = array() ): void {
	$active = 0;
	foreach ( array_merge( $filter_keys, array( 's' ) ) as $k ) {
		if ( isset( $_REQUEST[ $k ] ) && '' !== trim( (string) wp_unslash( $_REQUEST[ $k ] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
			++$active;
		}
	}
	echo '<form method="get" action="' . esc_url( admin_url( (string) ( $GLOBALS['pagenow'] ?? 'admin.php' ) ) ) . '" class="directoryweb-toolbar" role="search">';
	foreach ( $hidden as $k => $v ) {
		echo '<input type="hidden" name="' . esc_attr( (string) $k ) . '" value="' . esc_attr( (string) $v ) . '">';
	}
	echo '<label class="screen-reader-text" for="' . esc_attr( $search_id ) . '">' . esc_html( $search_label ) . '</label>';
	echo '<input type="search" id="' . esc_attr( $search_id ) . '" name="s" value="' . esc_attr( (string) ( $w['s'] ?? '' ) ) . '" placeholder="' . esc_attr( $search_label ) . '"> ';
	echo directoryweb_btn( __( 'Search', 'directoryweb' ), 'search', array( 'type' => 'submit', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<label class="directoryweb-toolbar__per" for="' . esc_attr( $search_id ) . '-per">' . esc_html__( 'Rows', 'directoryweb' ) . ' <select id="' . esc_attr( $search_id ) . '-per" name="per_page">';
	foreach ( directoryweb_per_page_choices() as $n ) {
		echo '<option value="' . (int) $n . '"' . selected( (int) ( $w['per'] ?? 20 ), $n, false ) . '>' . (int) $n . '</option>';
	}
	echo '</select></label>';
	if ( $active > 0 ) {
		$clear = remove_query_arg( array_merge( $filter_keys, array( 's', 'paged', 'per_page' ) ) );
		/* translators: %d: number of filters in use. */
		echo ' ' . directoryweb_pill( 'info', sprintf( _n( '%d filter active', '%d filters active', $active, 'directoryweb' ), $active ), 'filter' ) . ' ' . directoryweb_btn( __( 'Clear filters', 'directoryweb' ), 'x', array( 'href' => $clear, 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	$total = (int) ( $w['total'] ?? 0 );
	if ( $total > 0 ) {
		/* translators: 1: first row, 2: last row, 3: total rows. */
		echo '<span class="directoryweb-toolbar__count" role="status">' . esc_html( sprintf( __( 'Rows %1$s to %2$s of %3$s', 'directoryweb' ), number_format_i18n( (int) $w['from'] ), number_format_i18n( (int) $w['to'] ), number_format_i18n( $total ) ) ) . '</span>';
	} else {
		echo '<span class="directoryweb-toolbar__count" role="status">' . esc_html__( 'No rows match', 'directoryweb' ) . '</span>';
	}
	echo '</form>';
	if ( (int) ( $w['pages'] ?? 1 ) > 1 ) {
		$paged = (int) $w['paged'];
		echo '<nav class="directoryweb-pager" aria-label="' . esc_attr__( 'Pages', 'directoryweb' ) . '">';
		echo directoryweb_btn( __( 'Previous', 'directoryweb' ), 'chevron-left', array( 'href' => $paged > 1 ? add_query_arg( 'paged', $paged - 1 ) : '', 'size' => 'sm', 'attrs' => $paged > 1 ? '' : ' aria-disabled="true"' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		/* translators: 1: current page, 2: number of pages. */
		echo '<span class="directoryweb-hint">' . esc_html( sprintf( __( 'Page %1$s of %2$s', 'directoryweb' ), number_format_i18n( $paged ), number_format_i18n( (int) $w['pages'] ) ) ) . '</span>';
		echo directoryweb_btn( __( 'Next', 'directoryweb' ), 'chevron-right', array( 'href' => $paged < (int) $w['pages'] ? add_query_arg( 'paged', $paged + 1 ) : '', 'size' => 'sm', 'attrs' => $paged < (int) $w['pages'] ? '' : ' aria-disabled="true"' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</nav>';
	}
}

/* ---------- Brand marks ---------- */

/**
 * The chip a provider sits in: its logo (Media Library, else a monogram). Neutral rounded square. The mapping is in
 * directoryweb_brand_icon() (filter directoryweb_brand_icon).
 *
 * @param string $slug Provider id or host.
 * @param string $name Display name.
 * @param string $size '' (32px) or sm (24px).
 * @param string $kind source, news or ai.
 */
function directoryweb_brand_chip( string $slug, string $name = '', string $size = '', string $kind = 'source' ): string {
	return '<span class="directoryweb-brand' . ( 'sm' === $size ? ' directoryweb-brand--sm' : '' ) . '" aria-hidden="true">' . directoryweb_brand_icon( $slug, $kind, '', '' !== $name ? $name : $slug ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cleaned inside directoryweb_brand_icon().
}

// Logo order: (1) one the owner put in the Media Library (option directoryweb_brand_logos: provider id => attachment id),
// (2) the glyph or monogram directoryweb_brand_icon() already draws. Runs before a site's own filter.
add_filter(
	'directoryweb_brand_icon',
	function ( $markup, $slug, $kind ) {
		unset( $kind );
		$logs = (array) get_option( 'directoryweb_brand_logos', array() );
		$id   = (int) ( $logs[ (string) $slug ] ?? 0 );
		$url  = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		return '' !== $url ? '<img src="' . esc_url( $url ) . '" alt="" width="20" height="20" loading="lazy" decoding="async">' : $markup;
	},
	5,
	3
);

/* ---------- Pieces some screens share ---------- */

/** The pill of a claim's state. */
function directoryweb_claim_pill( string $status, string $text ): string {
	$map = array(
		'pending'  => array( 'warning', 'clock' ),
		'approved' => array( 'success', 'success' ),
		'rejected' => array( 'error', 'error' ),
	);
	return isset( $map[ $status ] ) ? directoryweb_pill( $map[ $status ][0], $text, $map[ $status ][1] ) : directoryweb_pill( 'neutral', $text );
}

/** A key and value list (a "Claim status" style table that only reads). */
function directoryweb_pairs_table( array $rows ): string {
	$out = '<table class="directoryweb-table" role="presentation"><tbody>';
	foreach ( $rows as $label => $value ) {
		$out .= '<tr><th scope="row">' . esc_html( (string) $label ) . '</th><td>' . ( $value instanceof \Stringable || is_string( $value ) ? (string) $value : '' ) . '</td></tr>';
	}
	return $out . '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values are escaped by the caller.
}

/** The other Kits plugins as cards (the Screen of More from Kits): name, one line, state, one button. */
function directoryweb_more_cards(): string {
	if ( ! function_exists( 'directoryweb_more_products' ) ) {
		return '';
	}
	$words = array(
		'active'    => array( 'success', __( 'Active on this site', 'directoryweb' ), 'success' ),
		'installed' => array( 'warning', __( 'Installed, not active', 'directoryweb' ), 'warning' ),
		'none'      => array( 'neutral', __( 'Not installed', 'directoryweb' ), 'minus' ),
	);
	$out   = '<ul class="directoryweb-rows">';
	foreach ( directoryweb_more_products() as $folder => $p ) {
		list( $state ) = directoryweb_more_state( $folder );
		$out          .= '<li class="directoryweb-row"><span class="directoryweb-row__mark">' . directoryweb_brand_chip( (string) $folder, $p[0] ) . '</span>';
		$out          .= '<div class="directoryweb-row__main"><h3 class="directoryweb-row__name">' . esc_html( $p[0] ) . '</h3><p class="directoryweb-row__desc">' . esc_html( $p[1] ) . '</p></div>';
		$out          .= '<div class="directoryweb-row__status">' . directoryweb_pill( $words[ $state ][0], $words[ $state ][1], $words[ $state ][2] ) . '</div><div class="directoryweb-row__actions">';
		/* translators: %s: plugin name. */
		$aria = array(
			'active'    => sprintf( __( 'Open %s', 'directoryweb' ), $p[0] ),
			'installed' => sprintf( __( 'Activate %s', 'directoryweb' ), $p[0] ),
			'none'      => sprintf( __( 'Get %s', 'directoryweb' ), $p[0] ),
		);
		if ( 'active' === $state ) {
			$out .= directoryweb_btn( __( 'Open', 'directoryweb' ), 'external-link', array( 'href' => admin_url( 'admin.php?page=' . $p[3] ), 'size' => 'sm', 'aria_label' => $aria['active'] ) );
		} elseif ( 'installed' === $state ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="directoryweb_more_activate"><input type="hidden" name="folder" value="' . esc_attr( (string) $folder ) . '">' . wp_nonce_field( 'directoryweb_more_activate_' . $folder, '_wpnonce', true, false ) . directoryweb_btn( __( 'Activate', 'directoryweb' ), 'power', array( 'type' => 'submit', 'variant' => 'primary', 'size' => 'sm', 'aria_label' => $aria['installed'] ) ) . '</form>';
			}
		} else {
			$out .= directoryweb_btn( __( 'Get it', 'directoryweb' ), 'external-link', array( 'href' => $p[2], 'size' => 'sm', 'aria_label' => $aria['none'], 'attrs' => ' target="_blank" rel="noopener noreferrer"' ) );
		}
		$out .= '</div></li>';
	}
	return $out . '</ul>';
}

/* ---------- Notices, tab title ---------- */

// Notices on DirectoryWeb's own screens: the status icon in front of the text, and a result message ("Saved") becomes a toast.
// Warnings, errors and information stay as inline notices.
add_filter(
	'wp_admin_notice_markup',
	function ( $markup, $message, $args ) {
		unset( $message );
		if ( ! function_exists( 'directoryweb_is_own_screen' ) || ! directoryweb_is_own_screen() ) {
			return $markup;
		}
		$type = (string) ( $args['type'] ?? '' );
		if ( ! in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) || false !== strpos( $markup, 'directoryweb-ico' ) ) {
			return $markup;
		}
		$markup = (string) preg_replace( '#<p>#', '<p>' . directoryweb_icon( directoryweb_state_icon( $type ) ) . ' ', $markup, 1 );
		if ( 'success' === $type ) {
			$markup = (string) preg_replace( '#^<div#', '<div data-directoryweb-toast="success"', $markup, 1 );
		}
		return $markup;
	},
	10,
	3
);

// The browser tab: "DirectoryWeb ‹ Screen ‹ site".
add_filter(
	'admin_title',
	function ( $admin_title ) {
		$screen = function_exists( 'directoryweb_current_screen' ) ? directoryweb_current_screen() : '';
		if ( '' === $screen ) {
			return $admin_title;
		}
		$label = (string) ( directoryweb_screen_labels()[ $screen ] ?? '' );
		return "DirectoryWeb \u{2039} " . ( '' !== $label ? $label . " \u{2039} " : '' ) . get_bloginfo( 'name' );
	},
	20
);
