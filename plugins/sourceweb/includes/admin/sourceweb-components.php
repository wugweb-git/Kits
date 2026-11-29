<?php
/**
 * SourceWeb's screen components: the page header, icon labels, buttons, pills, states, charts, brand marks, form rows and the
 * table toolbar. One definition each; every screen prints these instead of its own markup. The classes (sourceweb-*) and the
 * tokens live in assets/admin.css (generated from tools/build/vanilla-css/admin.css.tpl).
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Icon and text for a button, link or heading. The text is escaped here. */
function sourceweb_label( string $icon, string $text ): string {
	return sourceweb_icon( $icon ) . ' ' . esc_html( $text );
}

/**
 * A real heading with an icon before it. $level 2 to 4.
 *
 * @param int    $level Heading level.
 * @param string $text  Title (plain text).
 * @param string $icon  Icon name ('' for none).
 */
function sourceweb_h( int $level, string $text, string $icon = '' ): string {
	$level = max( 2, min( 4, $level ) );
	return '<h' . $level . '>' . ( '' !== $icon ? sourceweb_icon( $icon ) . ' ' : '' ) . esc_html( $text ) . '</h' . $level . '>';
}

/** The icon each status word carries. */
function sourceweb_state_icon( string $state ): string {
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
function sourceweb_pill( string $state, string $text, string $icon = '', string $size = '' ): string {
	$tone = 'running' === $state ? 'info' : $state;
	$tone = in_array( $tone, array( 'success', 'error', 'warning', 'info', 'neutral' ), true ) ? $tone : 'neutral';
	return '<span class="sourceweb-status sourceweb-status--' . $tone . ( 'sm' === $size ? ' sourceweb-status--sm' : '' ) . '">' . sourceweb_icon( '' !== $icon ? $icon : sourceweb_state_icon( $state ) ) . ' ' . esc_html( $text ) . '</span>';
}

/** A count pill. */
function sourceweb_count_pill( int $n ): string {
	return '<span class="sourceweb-pill sourceweb-pill--count">' . esc_html( number_format_i18n( $n ) ) . '</span>';
}

/**
 * A button or link as a button, with an icon. Real <button> for actions, <a> only when href is given.
 *
 * @param string $label Visible text.
 * @param string $icon  Icon name.
 * @param array  $a     href, type, name, value, variant (primary|ghost|danger|link), size (sm|lg), class, attrs (escaped string), aria_label.
 */
function sourceweb_btn( string $label, string $icon, array $a = array() ): string {
	$cls  = 'sourceweb-btn' . ( ! empty( $a['variant'] ) ? ' sourceweb-btn--' . $a['variant'] : '' ) . ( ! empty( $a['size'] ) ? ' sourceweb-btn--' . $a['size'] : '' ) . ( ! empty( $a['class'] ) ? ' ' . $a['class'] : '' );
	$attr = ( ! empty( $a['aria_label'] ) ? ' aria-label="' . esc_attr( $a['aria_label'] ) . '"' : '' ) . ( $a['attrs'] ?? '' );
	$in   = ( '' !== $icon ? sourceweb_icon( $icon ) : '' ) . '<span>' . esc_html( $label ) . '</span>';
	if ( ! empty( $a['href'] ) ) {
		return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $a['href'] ) . '"' . ( ! empty( $a['target'] ) ? ' target="' . esc_attr( $a['target'] ) . '" rel="noopener noreferrer"' : '' ) . $attr . '>' . $in . '</a>';
	}
	return '<button type="' . esc_attr( $a['type'] ?? 'button' ) . '" class="' . esc_attr( $cls ) . '"' . ( ! empty( $a['name'] ) ? ' name="' . esc_attr( $a['name'] ) . '"' : '' ) . ( isset( $a['value'] ) ? ' value="' . esc_attr( (string) $a['value'] ) . '"' : '' ) . $attr . '>' . $in . '</button>';
}

/** A submit button with an icon (replaces submit_button() on SourceWeb's screens). */
function sourceweb_submit( string $label, string $icon, string $variant = '', string $name = '', string $attrs = '' ): string {
	return sourceweb_btn(
		$label,
		$icon,
		array(
			'type'    => 'submit',
			'name'    => $name,
			'value'   => '' !== $name ? '1' : null,
			'variant' => $variant,
			'attrs'   => $attrs,
		)
	);
}

/** The row of buttons under a form (its own flex row, the same gap everywhere). */
function sourceweb_actions( string $buttons ): string {
	return '<p class="submit sourceweb-actions">' . $buttons . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the buttons are built by sourceweb_btn().
}

/**
 * An icon-only button: it always carries an aria-label and a tooltip.
 *
 * @param string $icon  Icon name.
 * @param string $label What it does (aria-label and tooltip).
 * @param array  $a     href, type, name, value, variant (outline|danger), size (sm), attrs.
 */
function sourceweb_ibtn( string $icon, string $label, array $a = array() ): string {
	$cls  = 'sourceweb-ibtn' . ( ! empty( $a['variant'] ) ? ' sourceweb-ibtn--' . $a['variant'] : '' ) . ( ! empty( $a['size'] ) ? ' sourceweb-ibtn--' . $a['size'] : '' );
	$attr = ' aria-label="' . esc_attr( $label ) . '" data-tip="' . esc_attr( $label ) . '"' . ( $a['attrs'] ?? '' );
	if ( ! empty( $a['href'] ) ) {
		return '<a class="' . $cls . '" href="' . esc_url( $a['href'] ) . '"' . $attr . '>' . sourceweb_icon( $icon ) . '</a>';
	}
	return '<button type="' . esc_attr( $a['type'] ?? 'button' ) . '" class="' . $cls . '"' . ( ! empty( $a['name'] ) ? ' name="' . esc_attr( $a['name'] ) . '"' : '' ) . ( isset( $a['value'] ) ? ' value="' . esc_attr( (string) $a['value'] ) . '"' : '' ) . $attr . '>' . sourceweb_icon( $icon ) . '</button>';
}

/**
 * The one empty / error / offline pattern.
 *
 * @param string $variant empty, loading, error, offline, denied, disconnected, partial.
 * @param string $title   What the state is, one short line.
 * @param string $text    What happened and what to do (plain language, no apology).
 * @param string $actions Escaped button markup ('' for none).
 */
function sourceweb_state( string $variant, string $title, string $text = '', string $actions = '' ): string {
	$icons = array(
		'empty'        => 'inbox',
		'loading'      => 'loading',
		'error'        => 'error',
		'offline'      => 'wifi-off',
		'denied'       => 'lock',
		'disconnected' => 'unplug',
		'partial'      => 'warning',
	);
	$out   = '<div class="sourceweb-state sourceweb-state--' . esc_attr( $variant ) . '"' . ( 'error' === $variant ? ' role="alert"' : '' ) . ( 'loading' === $variant ? ' aria-busy="true"' : '' ) . '>';
	$out  .= '<p class="sourceweb-state__head">' . sourceweb_icon( $icons[ $variant ] ?? 'info' ) . '<span>' . esc_html( $title ) . '</span>' . ( 'offline' === $variant ? ' <span class="sourceweb-stale">' . esc_html__( 'Stale', 'sourceweb' ) . '</span>' : '' ) . '</p>';
	if ( '' !== $text ) {
		$out .= '<p class="sourceweb-state__text">' . esc_html( $text ) . '</p>';
	}
	if ( 'loading' === $variant ) {
		$out .= '<span class="sourceweb-skel sourceweb-skel--w3"></span><span class="sourceweb-skel sourceweb-skel--w2"></span><span class="sourceweb-skel sourceweb-skel--w1"></span>';
	}
	if ( '' !== $actions ) {
		$out .= '<div class="sourceweb-state__actions">' . $actions . '</div>';
	}
	return $out . '</div>';
}

/** A card of one figure: label with icon, value, optional line under it (markup). */
function sourceweb_kpi( string $label, string $icon, string $value, string $note_html = '' ): string {
	return '<div class="sourceweb-kpi"><span class="sourceweb-kpi__label">' . sourceweb_icon( $icon ) . '<span>' . esc_html( $label ) . '</span></span><strong class="sourceweb-kpi__value">' . esc_html( $value ) . '</strong><span class="sourceweb-kpi__delta">' . $note_html . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the note is built by the caller's escaped parts.
}

/* ---------- Header and tabs ---------- */

/** The icon of each tab. */
function sourceweb_tab_icon( string $key ): string {
	return array(
		'dashboard'  => 'dashboard',
		'review'     => 'clipboard',
		'enrichment' => 'sparkles',
		'sources'    => 'rss',
		'keywords'   => 'search',
		'setup'      => 'server',
		'rules'      => 'checklist',
		'ai'         => 'cpu',
		'places'     => 'map-pin',
		'workers'    => 'bot',
		'logs'       => 'file-text',
		'settings'   => 'settings',
		'more'       => 'sparkles',
	)[ $key ] ?? 'dot';
}

/**
 * The meta line under the plugin name: the screen, what waits for review, how many sources are on, the version, in small
 * muted text.
 *
 * @param string $screen Name of the open screen.
 * @return string HTML.
 */
function sourceweb_head_meta( string $screen ): string {
	$parts = array( '<span>' . esc_html( $screen ) . '</span>' );
	if ( function_exists( 'sourceweb_review_count' ) && current_user_can( defined( 'SOURCEWEB_REVIEW_CAP' ) ? SOURCEWEB_REVIEW_CAP : 'manage_options' ) ) {
		$n = (int) sourceweb_review_count();
		/* translators: %s: number of items. */
		$parts[] = '<span>' . sourceweb_icon( $n > 0 ? 'warning' : 'success' ) . ' ' . esc_html( sprintf( _n( '%s item to review', '%s items to review', $n, 'sourceweb' ), number_format_i18n( $n ) ) ) . '</span>';
	}
	if ( function_exists( 'sourceweb_sources_config' ) ) {
		$all = array_filter( (array) ( sourceweb_sources_config()['sources'] ?? array() ), 'is_array' );
		$on  = count( array_filter( $all, static fn( $s ) => ! empty( $s['on'] ) ) );
		/* translators: 1: sources switched on, 2: all sources. */
		$parts[] = '<span>' . sourceweb_icon( 'rss' ) . ' ' . esc_html( sprintf( __( '%1$d of %2$d sources on', 'sourceweb' ), $on, count( $all ) ) ) . '</span>';
	}
	if ( defined( 'SOURCEWEB_VERSION' ) ) {
		$parts[] = '<span>v' . esc_html( SOURCEWEB_VERSION ) . '</span>';
	}
	return implode( '', $parts );
}

/**
 * Wrap every table in a scroll region (keyboard reachable, with a scroll hint), so a wide table scrolls inside the page; give
 * headings and hand-written notices their icon.
 *
 * @param string $html Screen markup.
 */
function sourceweb_wrap_tables( string $html ): string {
	$html = sourceweb_form_rows( sourceweb_decorate_headings( $html ) );
	// Hand-written notices get their status icon too.
	$html = (string) preg_replace_callback(
		'#(<div class="notice notice-(success|error|warning|info)[^"]*"[^>]*>\s*<p>)(?!\s*<svg)#',
		function ( $m ) {
			return $m[1] . sourceweb_icon( sourceweb_state_icon( $m[2] ) ) . ' ';
		},
		$html
	);
	return (string) preg_replace_callback(
		'#<table\b[^>]*>.*?</table>#s',
		function ( $m ) {
			if ( false !== strpos( $m[0], 'role="presentation"' ) || false !== strpos( $m[0], 'sourceweb-sr' ) ) {
				return $m[0]; // a form layout, not data
			}
			return '<div class="sourceweb-table-wrap" tabindex="0" role="region" aria-label="' . esc_attr__( 'Table (scrolls sideways)', 'sourceweb' ) . '">' . $m[0] . '</div>';
		},
		$html
	);
}

/**
 * One form row in the label/field layout (label left, control and hint right).
 *
 * @param string $id      The control's id ('' for a group: the label is then plain text).
 * @param string $label   Label text.
 * @param string $control Control markup, already escaped.
 * @param string $hint    Hint text (plain, escaped here).
 */
function sourceweb_field( string $id, string $label, string $control, string $hint = '' ): string {
	$l = '' !== $id ? '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' : '<span class="sourceweb-label">' . esc_html( $label ) . '</span>';
	return '<div class="sourceweb-field">' . $l . '<div class="sourceweb-field__body">' . $control . ( '' !== $hint ? '<span class="sourceweb-hint">' . esc_html( $hint ) . '</span>' : '' ) . '</div></div>';
}

/**
 * A checkbox with its label (a 24 px hit area comes from the shared layer).
 *
 * @param string $name    Field name.
 * @param string $label   Label text.
 * @param bool   $checked Whether it is ticked.
 * @param string $value   Value sent.
 * @param string $hint    Small text after the label.
 * @param string $id      Control id (the name when empty and the name has no brackets).
 */
function sourceweb_check( string $name, string $label, bool $checked, string $value = '1', string $hint = '', string $id = '' ): string {
	$id = '' === $id && false === strpos( $name, '[' ) ? $name : $id;
	return '<label class="sourceweb-check"><input type="checkbox"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . '> <span>' . esc_html( $label ) . ( '' !== $hint ? ' <span class="sourceweb-hint">' . esc_html( $hint ) . '</span>' : '' ) . '</span></label>';
}

/**
 * A section of a screen: a real h2 with its icon, then the content at full width.
 *
 * @param string $title Section title (plain).
 * @param string $icon  Icon name.
 * @param string $body  Section markup (already escaped).
 * @param string $id    Optional anchor.
 */
function sourceweb_section( string $title, string $icon, string $body, string $id = '' ): string {
	return '<section class="sourceweb-section"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . sourceweb_h( 2, $title, $icon ) . '<div class="sourceweb-section__body">' . $body . '</div></section>';
}

/**
 * Turn a settings-style form table (a label cell and a control cell per row) into the label/field layout: one .sourceweb-field per
 * row inside a card. Controls, hints and ids stay as the screen printed them; a "description" paragraph becomes the hint.
 *
 * @param string $html Screen markup.
 */
function sourceweb_form_rows( string $html ): string {
	return (string) preg_replace_callback(
		'#<table class="form-table"[^>]*>\s*<tbody>(.*?)</tbody>\s*</table>#s',
		function ( $t ) {
			$out = '';
			if ( ! preg_match_all( '#<tr[^>]*>\s*<th scope="row">(.*?)</th>\s*<td>(.*?)</td>\s*</tr>#s', $t[1], $rows, PREG_SET_ORDER ) ) {
				return $t[0];
			}
			foreach ( $rows as $r ) {
				$label = trim( $r[1] );
				$label = 0 === strpos( $label, '<label' ) ? $label : '<span class="sourceweb-label">' . $label . '</span>';
				$body  = (string) preg_replace( '#<p class="(?:description|sourceweb-meta)">(.*?)</p>#s', '<span class="sourceweb-hint">$1</span>', $r[2] );
				$out  .= '<div class="sourceweb-field">' . $label . '<div class="sourceweb-field__body">' . $body . '</div></div>';
			}
			return '<div class="sourceweb-card">' . $out . '</div>';
		},
		$html
	);
}

/* ---------- Table toolbar ---------- */

/** Rows per page a table offers. */
function sourceweb_per_page_choices(): array {
	return array( 20, 50, 100 );
}

/**
 * The rows per page the request asks for (sw_per), only when it is one of the choices; the table's own number otherwise.
 *
 * @param mixed $default The table's number.
 */
function sourceweb_per_page_arg( $default = 20 ): int {
	$want = isset( $_GET['sw_per'] ) ? absint( wp_unslash( $_GET['sw_per'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list's page size; read only.
	return in_array( $want, sourceweb_per_page_choices(), true ) ? $want : (int) $default;
}

/**
 * Print the toolbar of a list: search, the list's own filters, rows per page, the number of active filters with a Clear
 * button, and the result count. It is a GET form, so every choice lands in the address (page, tab, sw_s, filters, sw_per).
 *
 * @param array $o {
 *     @type array  $hidden       Name => value kept in the address (page, tab, view, sort).
 *     @type string $search_label Label of the search box.
 *     @type string $search       The search words now.
 *     @type array  $filters      Each: name, label, value, options (value => label).
 *     @type int    $per          Rows per page now.
 *     @type int    $total        Rows in all.
 *     @type int    $page         Page now.
 *     @type string $clear        Address that clears the filters.
 *     @type string $id           Id prefix.
 * }
 */
function sourceweb_toolbar( array $o ): void {
	$id      = (string) ( $o['id'] ?? 'sw' );
	$search  = (string) ( $o['search'] ?? '' );
	$filters = (array) ( $o['filters'] ?? array() );
	$per     = (int) ( $o['per'] ?? 20 );
	$total   = (int) ( $o['total'] ?? 0 );
	$page    = max( 1, (int) ( $o['page'] ?? 1 ) );
	$active  = '' !== trim( $search ) ? 1 : 0;
	foreach ( $filters as $f ) {
		if ( '' !== (string) ( $f['value'] ?? '' ) ) {
			++$active;
		}
	}
	$choices = sourceweb_per_page_choices();
	if ( ! in_array( $per, $choices, true ) && $per > 0 ) {
		$choices[] = $per;
		sort( $choices );
	}
	echo '<form method="get" class="sourceweb-toolbar" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
	foreach ( (array) ( $o['hidden'] ?? array() ) as $k => $v ) {
		if ( '' !== (string) $v ) {
			echo '<input type="hidden" name="' . esc_attr( (string) $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
	}
	echo '<p class="search-box"><label class="screen-reader-text" for="' . esc_attr( $id ) . '-search">' . esc_html( (string) ( $o['search_label'] ?? __( 'Search', 'sourceweb' ) ) ) . '</label><input type="search" id="' . esc_attr( $id ) . '-search" name="sw_s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr( (string) ( $o['search_label'] ?? __( 'Search', 'sourceweb' ) ) ) . '"></p>';
	foreach ( $filters as $f ) {
		echo '<label class="screen-reader-text" for="' . esc_attr( $id ) . '-' . esc_attr( (string) $f['name'] ) . '">' . esc_html( (string) $f['label'] ) . '</label><select id="' . esc_attr( $id ) . '-' . esc_attr( (string) $f['name'] ) . '" name="' . esc_attr( (string) $f['name'] ) . '">';
		foreach ( (array) $f['options'] as $val => $lab ) {
			echo '<option value="' . esc_attr( (string) $val ) . '"' . selected( (string) ( $f['value'] ?? '' ), (string) $val, false ) . '>' . esc_html( (string) $lab ) . '</option>';
		}
		echo '</select>';
	}
	echo '<label class="sourceweb-toolbar__per" for="' . esc_attr( $id ) . '-per">' . esc_html__( 'Rows', 'sourceweb' ) . ' <select id="' . esc_attr( $id ) . '-per" name="sw_per">';
	foreach ( $choices as $n ) {
		echo '<option value="' . (int) $n . '"' . selected( $per, $n, false ) . '>' . (int) $n . '</option>';
	}
	echo '</select></label> ' . sourceweb_btn( __( 'Apply', 'sourceweb' ), 'check', array( 'type' => 'submit', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $active > 0 ) {
		/* translators: %d: number of filters in use. */
		echo ' ' . sourceweb_pill( 'info', sprintf( _n( '%d filter active', '%d filters active', $active, 'sourceweb' ), $active ), 'filter' ) . ' ' . sourceweb_btn( __( 'Clear filters', 'sourceweb' ), 'x', array( 'href' => (string) ( $o['clear'] ?? '' ), 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( $total > 0 && $per > 0 ) {
		$from = ( $page - 1 ) * $per + 1;
		/* translators: 1: first row, 2: last row, 3: total rows. */
		echo '<span class="sourceweb-toolbar__count" role="status">' . esc_html( sprintf( __( 'Rows %1$s to %2$s of %3$s', 'sourceweb' ), number_format_i18n( $from ), number_format_i18n( min( $total, $from + $per - 1 ) ), number_format_i18n( $total ) ) ) . '</span>';
	} else {
		echo '<span class="sourceweb-toolbar__count" role="status">' . esc_html__( 'No rows', 'sourceweb' ) . '</span>';
	}
	echo '</form>';
}

/* ---------- Charts ---------- */

/** A text alternative: a table that only screen readers see. */
function sourceweb_chart_table( array $points, string $caption, string $col ): string {
	$rows = '';
	foreach ( $points as $p ) {
		$rows .= '<tr><th scope="row">' . esc_html( (string) $p['label'] ) . '</th><td>' . esc_html( number_format_i18n( (float) $p['value'] ) ) . '</td></tr>';
	}
	return '<table class="sourceweb-sr"><caption>' . esc_html( $caption ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Day', 'sourceweb' ) . '</th><th scope="col">' . esc_html( $col ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>';
}

/**
 * Bar or line/area chart with gridlines, axis labels and an accessible name plus a hidden table.
 *
 * @param array  $points Each {label, value}.
 * @param string $title  Name of the chart (aria-label caption).
 * @param string $type   bar, line or area.
 * @param int    $series Series class 1-6.
 */
function sourceweb_chart( array $points, string $title, string $type = 'bar', int $series = 1 ): string {
	$points = array_values( $points );
	$n      = count( $points );
	if ( $n < 2 ) {
		return '<div class="sourceweb-chart-empty">' . esc_html__( 'Not enough days yet to draw a chart.', 'sourceweb' ) . '</div>';
	}
	$max   = max( 1, (float) max( array_column( $points, 'value' ) ) );
	$w     = 640;
	$h     = 180;
	$l     = 40; // room for y labels
	$b     = 22; // room for x labels
	$pw    = $w - $l;
	$ph    = $h - $b - 8;
	$first = $points[0]['label'];
	$last  = $points[ $n - 1 ]['label'];
	$sum   = sprintf( /* translators: 1: chart name, 2: first day, 3: last day, 4: highest value. */ __( '%1$s, %2$s to %3$s, highest %4$s.', 'sourceweb' ), $title, $first, $last, number_format_i18n( $max ) );
	$out   = '<figure class="sourceweb-chart sourceweb-s' . (int) $series . '"><svg class="sourceweb-chart__svg" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . esc_attr( $sum ) . '">';
	foreach ( array( 0, 0.5, 1 ) as $g ) {
		$y    = round( 4 + $ph * ( 1 - $g ), 1 );
		$out .= '<line class="sourceweb-grid-line" x1="' . $l . '" x2="' . $w . '" y1="' . $y . '" y2="' . $y . '"/><text class="sourceweb-axis-label" x="' . ( $l - 6 ) . '" y="' . ( $y + 4 ) . '" text-anchor="end">' . esc_html( number_format_i18n( round( $max * $g ) ) ) . '</text>';
	}
	$out .= '<text class="sourceweb-axis-label" x="' . $l . '" y="' . ( $h - 4 ) . '">' . esc_html( $first ) . '</text><text class="sourceweb-axis-label" x="' . $w . '" y="' . ( $h - 4 ) . '" text-anchor="end">' . esc_html( $last ) . '</text>';
	$step = $pw / $n;
	if ( 'bar' === $type ) {
		foreach ( $points as $i => $p ) {
			$bh   = $p['value'] > 0 ? max( 1, round( ( (float) $p['value'] / $max ) * $ph, 1 ) ) : 0;
			$out .= '<rect class="sourceweb-mark-bar" x="' . round( $l + $i * $step + $step * 0.12, 2 ) . '" y="' . round( 4 + $ph - $bh, 1 ) . '" width="' . round( $step * 0.76, 2 ) . '" height="' . $bh . '" rx="2"><title>' . esc_html( $p['label'] . ': ' . number_format_i18n( (float) $p['value'] ) ) . '</title></rect>';
		}
	} else {
		$pts = array();
		foreach ( $points as $i => $p ) {
			$pts[] = round( $l + $i * ( $pw / ( $n - 1 ) ), 1 ) . ',' . round( 4 + $ph * ( 1 - (float) $p['value'] / $max ), 1 );
		}
		if ( 'area' === $type ) {
			$out .= '<polygon class="sourceweb-mark-area" points="' . esc_attr( $l . ',' . ( 4 + $ph ) . ' ' . implode( ' ', $pts ) . ' ' . $w . ',' . ( 4 + $ph ) ) . '"/>';
		}
		$out .= '<polyline class="sourceweb-mark-line" points="' . esc_attr( implode( ' ', $pts ) ) . '"/>';
	}
	$out .= '<line class="sourceweb-axis-line" x1="' . $l . '" x2="' . $w . '" y1="' . ( 4 + $ph ) . '" y2="' . ( 4 + $ph ) . '"/>';
	$out .= '</svg><ul class="sourceweb-legend"><li>' . esc_html( $title ) . '</li></ul>';
	return $out . sourceweb_chart_table( $points, $title, $title ) . '</figure>';
}

/* ---------- Brand marks ---------- */

/**
 * The chip a source or an AI model sits in: the logo the owner chose in the Media Library, else the source's own icon (a
 * favicon the plugin keeps), else a monogram. Neutral rounded square. The mapping is in sourceweb_brand_icon() (filter
 * sourceweb_brand_icon).
 *
 * @param string $slug    Source host or model id.
 * @param string $name    Display name.
 * @param string $size    '' (32px) or sm (24px).
 * @param string $kind    source, news or ai.
 * @param string $default Markup to show when there is no Media Library logo ('' for the monogram), already escaped.
 */
function sourceweb_brand_chip( string $slug, string $name = '', string $size = '', string $kind = 'source', string $default = '' ): string {
	return '<span class="sourceweb-brand' . ( 'sm' === $size ? ' sourceweb-brand--sm' : '' ) . '" aria-hidden="true">' . sourceweb_brand_icon( $slug, $kind, $default, '' !== $name ? $name : $slug ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cleaned inside sourceweb_brand_icon().
}

/** The chip for a source with a favicon the plugin keeps (a URL of this site): the owner's Media Library logo still wins. */
function sourceweb_brand_chip_img( string $slug, string $name, string $icon_url, string $kind = 'source' ): string {
	$img = '' !== $icon_url ? '<img src="' . esc_url( $icon_url ) . '" alt="" width="20" height="20" loading="lazy" decoding="async">' : '';
	return sourceweb_brand_chip( $slug, $name, '', $kind, $img );
}

// Logo order: (1) one the owner put in the Media Library (option sourceweb_brand_logos: source host or model id => attachment id),
// (2) the mark the caller passes (the source's own icon the plugin keeps), (3) the monogram. Runs before a site's own filter.
add_filter(
	'sourceweb_brand_icon',
	function ( $markup, $slug, $kind ) {
		unset( $kind );
		$id  = (int) ( sourceweb_logo_ids()[ sourceweb_logo_slug( (string) $slug ) ] ?? 0 );
		$url = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		return '' !== $url ? '<img src="' . esc_url( $url ) . '" alt="" width="20" height="20" loading="lazy" decoding="async">' : $markup;
	},
	5,
	3
);

/* ---------- Headings ---------- */

/** The icon for a heading by what its text is about. */
function sourceweb_heading_icon( string $text ): string {
	$t   = strtolower( $text );
	$map = array(
		'worker' => 'bot', 'source' => 'rss', 'feed' => 'rss', 'keyword' => 'search', 'rule' => 'checklist', 'route' => 'map-pin', 'place' => 'map-pin',
		'review' => 'clipboard', 'reject' => 'ban', 'relay' => 'refresh', 'log' => 'file-text', 'check' => 'checklist', 'press' => 'newspaper',
		'search' => 'search', 'domain' => 'globe', 'tag' => 'tag', 'section' => 'list', 'picture' => 'image', 'import' => 'upload',
		'uninstall' => 'delete', 'backfill' => 'calendar', 'mode' => 'settings', 'key' => 'key', 'model' => 'cpu', 'run' => 'clock', 'last' => 'clock',
	);
	foreach ( $map as $k => $icon ) {
		if ( false !== strpos( $t, $k ) ) {
			return $icon;
		}
	}
	return 'list';
}

/** Put an icon before every plain h2, h3 and h4 that has none, so each section heading reads the same. */
function sourceweb_decorate_headings( string $html ): string {
	return (string) preg_replace_callback(
		'#<h([234])>(?!<svg)(.*?)</h\1>#s',
		function ( $m ) {
			return '<h' . $m[1] . '>' . sourceweb_icon( sourceweb_heading_icon( html_entity_decode( wp_strip_all_tags( $m[2] ), ENT_QUOTES ) ) ) . ' ' . $m[2] . '</h' . $m[1] . '>';
		},
		$html
	);
}

// Notices on SourceWeb's own screens: the status icon in front of the text, and a result message ("Saved") becomes a toast.
// Warnings, errors and information stay as inline notices.
add_filter(
	'wp_admin_notice_markup',
	function ( $markup, $message, $args ) {
		unset( $message );
		if ( ! function_exists( 'sourceweb_is_own_screen' ) || ! sourceweb_is_own_screen() ) {
			return $markup;
		}
		$type = (string) ( $args['type'] ?? '' );
		if ( ! in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) || false !== strpos( $markup, 'sourceweb-ico' ) ) {
			return $markup;
		}
		$markup = (string) preg_replace( '#<p>#', '<p>' . sourceweb_icon( sourceweb_state_icon( $type ) ) . ' ', $markup, 1 );
		if ( 'success' === $type ) {
			$markup = (string) preg_replace( '#^<div#', '<div data-sourceweb-toast="success"', $markup, 1 );
		}
		return $markup;
	},
	10,
	3
);
