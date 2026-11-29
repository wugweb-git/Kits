<?php
/**
 * InsightWeb's screen components: the page header, icon labels, buttons, pills, deltas, states, charts and brand marks.
 * One definition each; every screen prints these instead of its own markup. The classes (insightweb-*) and tokens live in
 * assets/admin.css (generated from tools/build/vanilla-css/admin.css.tpl).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Icon and text for a button, link or heading. The text is escaped here. */
function insightweb_label( string $icon, string $text ): string {
	return insightweb_icon( $icon ) . ' ' . esc_html( $text );
}

/**
 * A real heading with an icon before it. $level 2 to 4.
 *
 * @param int    $level Heading level.
 * @param string $text  Title (plain text).
 * @param string $icon  Icon name ('' for none).
 */
function insightweb_h( int $level, string $text, string $icon = '' ): string {
	$level = max( 2, min( 4, $level ) );
	return '<h' . $level . '>' . ( '' !== $icon ? insightweb_icon( $icon ) . ' ' : '' ) . esc_html( $text ) . '</h' . $level . '>';
}

/** The icon each status word carries. */
function insightweb_state_icon( string $state ): string {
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
function insightweb_pill( string $state, string $text, string $icon = '', string $size = '' ): string {
	$tone = 'running' === $state ? 'info' : $state;
	$tone = in_array( $tone, array( 'success', 'error', 'warning', 'info', 'neutral' ), true ) ? $tone : 'neutral';
	return '<span class="insightweb-status insightweb-status--' . $tone . ( 'sm' === $size ? ' insightweb-status--sm' : '' ) . '">' . insightweb_icon( '' !== $icon ? $icon : insightweb_state_icon( $state ) ) . ' ' . esc_html( $text ) . '</span>';
}

/** A count pill. */
function insightweb_count_pill( int $n ): string {
	return '<span class="insightweb-pill insightweb-pill--count">' . esc_html( number_format_i18n( $n ) ) . '</span>';
}

/**
 * A change with an arrow and a sign: +94% up, -0.8 down, anything else neutral. Green is a change for the better, red for the worse (for a search position a lower number is better, so pass $up_is_good = false). Reads the sign of the text.
 *
 * @param string $text As printed, e.g. "+94%" or "-0.8".
 */
function insightweb_delta_html( string $text, ?string $dir = null, bool $up_is_good = true ): string {
	$t = trim( $text );
	if ( null === $dir ) {
		$dir = preg_match( '/^(\+|▲|up)/iu', $t ) ? 'up' : ( preg_match( '/^(-|−|▼|down)/iu', $t ) ? 'down' : 'flat' );
	}
	$icon = 'up' === $dir ? 'trending-up' : ( 'down' === $dir ? 'trending-down' : 'minus' );
	$tone = 'flat' === $dir ? 'flat' : ( ( 'up' === $dir ) === $up_is_good ? 'up' : 'down' ); // colour: good or bad; the arrow shows the direction
	return '<span class="insightweb-delta insightweb-delta--' . esc_attr( $tone ) . '">' . insightweb_icon( $icon ) . '<span>' . esc_html( $t ) . '</span></span>';
}

/**
 * A button or link as a button, with an icon. Real <button> for actions, <a> only when href is given.
 *
 * @param string $label Visible text.
 * @param string $icon  Icon name.
 * @param array  $a     href, type, name, value, variant (primary|ghost|danger|link), size (sm|lg), class, attrs (escaped string), aria_label.
 */
function insightweb_btn( string $label, string $icon, array $a = array() ): string {
	$cls  = 'insightweb-btn' . ( ! empty( $a['variant'] ) ? ' insightweb-btn--' . $a['variant'] : '' ) . ( ! empty( $a['size'] ) ? ' insightweb-btn--' . $a['size'] : '' ) . ( ! empty( $a['class'] ) ? ' ' . $a['class'] : '' );
	$attr = ( ! empty( $a['aria_label'] ) ? ' aria-label="' . esc_attr( $a['aria_label'] ) . '"' : '' ) . ( $a['attrs'] ?? '' );
	$in   = ( '' !== $icon ? insightweb_icon( $icon ) : '' ) . '<span>' . esc_html( $label ) . '</span>';
	if ( ! empty( $a['href'] ) ) {
		return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $a['href'] ) . '"' . $attr . '>' . $in . '</a>';
	}
	return '<button type="' . esc_attr( $a['type'] ?? 'button' ) . '" class="' . esc_attr( $cls ) . '"' . ( ! empty( $a['name'] ) ? ' name="' . esc_attr( $a['name'] ) . '"' : '' ) . ( isset( $a['value'] ) ? ' value="' . esc_attr( (string) $a['value'] ) . '"' : '' ) . $attr . '>' . $in . '</button>';
}

/** A submit button with an icon (replaces submit_button() on InsightWeb's screens). */
function insightweb_submit( string $label, string $icon, string $variant = '', string $name = 'submit', string $attrs = '' ): string {
	return insightweb_btn(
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
function insightweb_ibtn( string $icon, string $label, array $a = array() ): string {
	$cls  = 'insightweb-ibtn' . ( ! empty( $a['variant'] ) ? ' insightweb-ibtn--' . $a['variant'] : '' ) . ( ! empty( $a['size'] ) ? ' insightweb-ibtn--' . $a['size'] : '' );
	$attr = ' aria-label="' . esc_attr( $label ) . '" data-tip="' . esc_attr( $label ) . '"' . ( $a['attrs'] ?? '' );
	if ( ! empty( $a['href'] ) ) {
		return '<a class="' . $cls . '" href="' . esc_url( $a['href'] ) . '"' . $attr . '>' . insightweb_icon( $icon ) . '</a>';
	}
	return '<button type="' . esc_attr( $a['type'] ?? 'button' ) . '" class="' . $cls . '"' . ( ! empty( $a['name'] ) ? ' name="' . esc_attr( $a['name'] ) . '"' : '' ) . ( isset( $a['value'] ) ? ' value="' . esc_attr( (string) $a['value'] ) . '"' : '' ) . $attr . '>' . insightweb_icon( $icon ) . '</button>';
}

/**
 * The one empty / error / offline pattern.
 *
 * @param string $variant empty, loading, error, offline, denied, disconnected, partial.
 * @param string $title   What the state is, one short line.
 * @param string $text    What happened and what to do (plain language, no apology).
 * @param string $actions Escaped button markup ('' for none).
 */
function insightweb_state( string $variant, string $title, string $text = '', string $actions = '' ): string {
	$icons = array(
		'empty'        => 'inbox',
		'loading'      => 'loading',
		'error'        => 'error',
		'offline'      => 'wifi-off',
		'denied'       => 'lock',
		'disconnected' => 'unplug',
		'partial'      => 'warning',
	);
	$out   = '<div class="insightweb-state insightweb-state--' . esc_attr( $variant ) . '"' . ( 'error' === $variant ? ' role="alert"' : '' ) . ( 'loading' === $variant ? ' aria-busy="true"' : '' ) . '>';
	$out  .= '<p class="insightweb-state__head">' . insightweb_icon( $icons[ $variant ] ?? 'info' ) . '<span>' . esc_html( $title ) . '</span>' . ( 'offline' === $variant ? ' <span class="insightweb-stale">' . esc_html__( 'Stale', 'insightweb' ) . '</span>' : '' ) . '</p>';
	if ( '' !== $text ) {
		$out .= '<p class="insightweb-state__text">' . esc_html( $text ) . '</p>';
	}
	if ( 'loading' === $variant ) {
		$out .= '<span class="insightweb-skel insightweb-skel--w3"></span><span class="insightweb-skel insightweb-skel--w2"></span><span class="insightweb-skel insightweb-skel--w1"></span>';
	}
	if ( '' !== $actions ) {
		$out .= '<div class="insightweb-state__actions">' . $actions . '</div>';
	}
	return $out . '</div>';
}

/** A card of one figure: label with icon, value, optional delta markup. */
function insightweb_kpi( string $label, string $icon, string $value, string $delta_html = '' ): string {
	return '<div class="insightweb-kpi"><span class="insightweb-kpi__label">' . insightweb_icon( $icon ) . '<span>' . esc_html( $label ) . '</span></span><strong class="insightweb-kpi__value">' . esc_html( $value ) . '</strong><span class="insightweb-kpi__delta">' . $delta_html . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the delta is built by insightweb_delta().
}

/* ---------- Header and tabs ---------- */

/** The icon of each tab. */
function insightweb_tab_icon( string $key ): string {
	return array(
		'overview'  => 'dashboard',
		'keywords'  => 'search',
		'rising'    => 'trending-up',
		'pages'     => 'file-text',
		'links'     => 'link',
		'clarity'   => 'activity',
		'server'    => 'server',
		'checklist' => 'checklist',
		'settings'  => 'settings',
		'more'      => 'sparkles',
	)[ $key ] ?? 'dot';
}

/**
 * The meta line under the plugin name: the screen, the state of the connections and the last update, in small muted text.
 *
 * @param string $screen Name of the open screen.
 * @return string HTML.
 */
function insightweb_head_meta( string $screen ): string {
	$parts = array( '<span>' . esc_html( $screen ) . '</span>' );
	if ( function_exists( 'insightweb_conn_rows' ) ) {
		$rows = insightweb_conn_rows();
		$on   = count( array_filter( $rows, fn( $r ) => 'connected' === $r['state'] ) );
		$bad  = count( array_filter( $rows, fn( $r ) => in_array( $r['state'], array( 'error', 'signin' ), true ) ) );
		/* translators: 1: connected services, 2: all services. */
		$parts[] = '<span>' . insightweb_icon( $bad ? 'warning' : 'plug' ) . ' ' . esc_html( sprintf( __( '%1$d of %2$d connected', 'insightweb' ), $on, count( $rows ) ) ) . '</span>';
	}
	if ( function_exists( 'insightweb_si_runs' ) ) {
		$last = 0;
		foreach ( insightweb_si_runs() as $r ) {
			$last = max( $last, (int) ( $r['ok'] ?? 0 ) );
		}
		if ( $last ) {
			/* translators: %s: date and time. */
			$parts[] = '<span>' . insightweb_icon( 'clock' ) . ' ' . esc_html( sprintf( __( 'Updated %s', 'insightweb' ), wp_date( 'j M, H:i', $last ) ) ) . '</span>';
		}
	}
	if ( defined( 'INSIGHTWEB_VERSION' ) ) {
		$parts[] = '<span>v' . esc_html( INSIGHTWEB_VERSION ) . '</span>';
	}
	return implode( '', $parts );
}

/**
 * Wrap every table in a scroll region (keyboard reachable, with a scroll hint), so a wide table scrolls inside the page.
 *
 * @param string $html Screen markup.
 */
function insightweb_wrap_tables( string $html ): string {
	$html = insightweb_decorate_headings( $html );
	// Hand-written notices get their status icon too.
	$html = (string) preg_replace_callback(
		'#(<div class="notice notice-(success|error|warning|info)[^"]*"[^>]*>\s*<p>)(?!\s*<svg)#',
		function ( $m ) {
			return $m[1] . insightweb_icon( insightweb_state_icon( $m[2] ) ) . ' ';
		},
		$html
	);
	return (string) preg_replace_callback(
		'#<table\b[^>]*>.*?</table>#s',
		function ( $m ) {
			if ( false !== strpos( $m[0], 'role="presentation"' ) || false !== strpos( $m[0], 'insightweb-sr' ) ) {
				return $m[0]; // a form layout, not data
			}
			return '<div class="insightweb-table-wrap" tabindex="0" role="region" aria-label="' . esc_attr__( 'Table (scrolls sideways)', 'insightweb' ) . '">' . $m[0] . '</div>';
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
function insightweb_field( string $id, string $label, string $control, string $hint = '' ): string {
	$l = '' !== $id ? '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' : '<span class="insightweb-label">' . esc_html( $label ) . '</span>';
	return '<div class="insightweb-field">' . $l . '<div class="insightweb-field__body">' . $control . ( '' !== $hint ? '<span class="insightweb-hint">' . esc_html( $hint ) . '</span>' : '' ) . '</div></div>';
}

/* ---------- Table toolbar ---------- */

/** Rows per page a table offers. */
function insightweb_per_page_choices(): array {
	return array( 20, 50, 100 );
}

/**
 * The rows per page the request asks for, only when it is one of the choices; the table's own number otherwise.
 *
 * @param mixed $default The table's number.
 */
function insightweb_per_page_arg( $default ): int {
	$want = isset( $_REQUEST['per_page'] ) ? absint( wp_unslash( $_REQUEST['per_page'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list's page size; read only.
	return in_array( $want, insightweb_per_page_choices(), true ) ? $want : (int) $default;
}
foreach ( array( 'keywords', 'pages', 'rising', 'links', 'clarity', 'checklist' ) as $insightweb_pp_table ) {
	add_filter( 'insightweb_' . $insightweb_pp_table . '_per_page', 'insightweb_per_page_arg' );
}
unset( $insightweb_pp_table );

/**
 * Print a list table with its toolbar: search, rows per page, the number of active filters with a Clear button, and the result count.
 * It goes inside the screen's GET form, so every choice lands in the address (page, tab, s, filters, per_page, orderby, order, paged).
 * The table class sanitises and whitelists what it reads; sorting, bulk actions and pagination are the table's own.
 *
 * @param WP_List_Table $table        Prepared table.
 * @param string        $search_label Label of the search button.
 * @param string        $search_id    Search input id.
 * @param string[]      $filter_keys  Request fields that filter this table.
 */
function insightweb_table_toolbar( $table, string $search_label, string $search_id, array $filter_keys = array() ): void {
	$active = 0;
	foreach ( array_merge( $filter_keys, array( 's' ) ) as $k ) {
		if ( isset( $_REQUEST[ $k ] ) && '' !== trim( sanitize_text_field( wp_unslash( (string) $_REQUEST[ $k ] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
			++$active;
		}
	}
	$total = (int) $table->get_pagination_arg( 'total_items' );
	$per   = (int) $table->get_pagination_arg( 'per_page' );
	$paged = max( 1, (int) $table->get_pagination_arg( 'paged' ) ?: (int) ( isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
	echo '<div class="insightweb-toolbar">';
	$table->search_box( $search_label, $search_id );
	echo '<label class="insightweb-toolbar__per" for="' . esc_attr( $search_id ) . '-per">' . esc_html__( 'Rows', 'insightweb' ) . ' <select id="' . esc_attr( $search_id ) . '-per" name="per_page">';
	foreach ( insightweb_per_page_choices() as $n ) {
		echo '<option value="' . (int) $n . '"' . selected( $per, $n, false ) . '>' . (int) $n . '</option>';
	}
	echo '</select></label> ' . insightweb_btn( __( 'Apply', 'insightweb' ), 'check', array( 'type' => 'submit', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $active > 0 ) {
		$clear = remove_query_arg( array_merge( $filter_keys, array( 's', 'paged', 'per_page', 'filter_action', 'orderby', 'order' ) ) );
		/* translators: %d: number of filters in use. */
		echo ' ' . insightweb_pill( 'info', sprintf( _n( '%d filter active', '%d filters active', $active, 'insightweb' ), $active ), 'filter' ) . ' ' . insightweb_btn( __( 'Clear filters', 'insightweb' ), 'x', array( 'href' => $clear, 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( $total > 0 && $per > 0 ) {
		$from = ( $paged - 1 ) * $per + 1;
		/* translators: 1: first row, 2: last row, 3: total rows. */
		echo '<span class="insightweb-toolbar__count" role="status">' . esc_html( sprintf( __( 'Rows %1$s to %2$s of %3$s', 'insightweb' ), number_format_i18n( $from ), number_format_i18n( min( $total, $from + $per - 1 ) ), number_format_i18n( $total ) ) ) . '</span>';
	}
	echo '</div>';
	$table->display();
}

/* ---------- Charts ---------- */

/** A text alternative: a table that only screen readers see. */
function insightweb_chart_table( array $points, string $caption, string $col ): string {
	$rows = '';
	foreach ( $points as $p ) {
		$rows .= '<tr><th scope="row">' . esc_html( (string) $p['label'] ) . '</th><td>' . esc_html( number_format_i18n( (float) $p['value'] ) ) . '</td></tr>';
	}
	return '<table class="insightweb-sr"><caption>' . esc_html( $caption ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Day', 'insightweb' ) . '</th><th scope="col">' . esc_html( $col ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>';
}

/**
 * Bar or line/area chart with gridlines, axis labels and an accessible name plus a hidden table.
 *
 * @param array  $points Each {label, value}.
 * @param string $title  Name of the chart (aria-label caption).
 * @param string $type   bar, line or area.
 * @param string $series Series class 1-6.
 */
function insightweb_chart( array $points, string $title, string $type = 'bar', int $series = 1 ): string {
	$points = array_values( $points );
	$n      = count( $points );
	if ( $n < 2 ) {
		return '<div class="insightweb-chart-empty">' . esc_html__( 'Not enough days yet to draw a chart.', 'insightweb' ) . '</div>';
	}
	$max = max( 1, (float) max( array_column( $points, 'value' ) ) );
	$w   = 640;
	$h   = 180;
	$l   = 40; // room for y labels
	$b   = 22; // room for x labels
	$pw  = $w - $l;
	$ph  = $h - $b - 8;
	$first = $points[0]['label'];
	$last  = $points[ $n - 1 ]['label'];
	$sum   = sprintf( /* translators: 1: chart name, 2: first day, 3: last day, 4: highest value. */ __( '%1$s, %2$s to %3$s, highest %4$s.', 'insightweb' ), $title, $first, $last, number_format_i18n( $max ) );
	$out   = '<figure class="insightweb-chart insightweb-s' . (int) $series . '"><svg class="insightweb-chart__svg" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . esc_attr( $sum ) . '">';
	foreach ( array( 0, 0.5, 1 ) as $g ) {
		$y    = round( 4 + $ph * ( 1 - $g ), 1 );
		$out .= '<line class="insightweb-grid-line" x1="' . $l . '" x2="' . $w . '" y1="' . $y . '" y2="' . $y . '"/><text class="insightweb-axis-label" x="' . ( $l - 6 ) . '" y="' . ( $y + 4 ) . '" text-anchor="end">' . esc_html( number_format_i18n( round( $max * $g ) ) ) . '</text>';
	}
	$out .= '<text class="insightweb-axis-label" x="' . $l . '" y="' . ( $h - 4 ) . '">' . esc_html( $first ) . '</text><text class="insightweb-axis-label" x="' . $w . '" y="' . ( $h - 4 ) . '" text-anchor="end">' . esc_html( $last ) . '</text>';
	$step = $pw / $n;
	if ( 'bar' === $type ) {
		foreach ( $points as $i => $p ) {
			$bh   = $p['value'] > 0 ? max( 1, round( ( (float) $p['value'] / $max ) * $ph, 1 ) ) : 0;
			$out .= '<rect class="insightweb-mark-bar" x="' . round( $l + $i * $step + $step * 0.12, 2 ) . '" y="' . round( 4 + $ph - $bh, 1 ) . '" width="' . round( $step * 0.76, 2 ) . '" height="' . $bh . '" rx="2"><title>' . esc_html( $p['label'] . ': ' . number_format_i18n( (float) $p['value'] ) ) . '</title></rect>';
		}
	} else {
		$pts = array();
		foreach ( $points as $i => $p ) {
			$pts[] = round( $l + $i * ( $pw / ( $n - 1 ) ), 1 ) . ',' . round( 4 + $ph * ( 1 - (float) $p['value'] / $max ), 1 );
		}
		if ( 'area' === $type ) {
			$out .= '<polygon class="insightweb-mark-area" points="' . esc_attr( $l . ',' . ( 4 + $ph ) . ' ' . implode( ' ', $pts ) . ' ' . $w . ',' . ( 4 + $ph ) ) . '"/>';
		}
		$out .= '<polyline class="insightweb-mark-line" points="' . esc_attr( implode( ' ', $pts ) ) . '"/>';
	}
	$out .= '<line class="insightweb-axis-line" x1="' . $l . '" x2="' . $w . '" y1="' . ( 4 + $ph ) . '" y2="' . ( 4 + $ph ) . '"/>';
	$out .= '</svg><ul class="insightweb-legend"><li>' . esc_html( $title ) . '</li></ul>';
	return $out . insightweb_chart_table( $points, $title, $title ) . '</figure>';
}

/** A sparkline (inline SVG, 96 x 24) with a name. */
function insightweb_spark( array $values, string $label ): string {
	$values = array_values( array_map( 'floatval', $values ) );
	$n      = count( $values );
	if ( $n < 2 ) {
		return '';
	}
	$max = max( 1, max( $values ) );
	$pts = array();
	foreach ( $values as $i => $v ) {
		$pts[] = round( $i * 96 / ( $n - 1 ), 1 ) . ',' . round( 22 - 20 * $v / $max, 1 );
	}
	return '<svg class="insightweb-spark insightweb-s1" viewBox="0 0 96 24" role="img" aria-label="' . esc_attr( $label ) . '"><polyline class="insightweb-mark-line" points="' . esc_attr( implode( ' ', $pts ) ) . '"/></svg>';
}

/** A progress bar (a share of 100) with a name. */
function insightweb_progress( float $pct, string $label, int $series = 1 ): string {
	$pct = max( 0, min( 100, $pct ) );
	return '<svg class="insightweb-progress insightweb-s' . (int) $series . '" viewBox="0 0 100 8" preserveAspectRatio="none" role="progressbar" aria-valuenow="' . round( $pct ) . '" aria-valuemin="0" aria-valuemax="100" aria-label="' . esc_attr( $label ) . '"><rect class="insightweb-mark-bar" width="' . round( $pct ) . '" height="8" rx="4"/></svg>';
}

/* ---------- Brand marks ---------- */

/**
 * The chip a service sits in: its logo (Media Library, else a file shipped in assets/icons), else a monogram. Neutral
 * rounded square. The mapping is in insightweb_brand_icon() (filter insightweb_brand_icon).
 *
 * @param string $slug Service id or source host.
 * @param string $name Display name.
 * @param string $size '' (32px) or sm (24px).
 * @param string $kind source, news or ai.
 */
function insightweb_brand_chip( string $slug, string $name = '', string $size = '', string $kind = 'source' ): string {
	return '<span class="insightweb-brand' . ( 'sm' === $size ? ' insightweb-brand--sm' : '' ) . '" aria-hidden="true">' . insightweb_brand_icon( $slug, $kind, '', '' !== $name ? $name : $slug ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cleaned inside insightweb_brand_icon().
}

/** Service id => file of assets/icons already shipped. */
function insightweb_brand_files(): array {
	return array(
		'gsc' => 'search-console', 'search-console' => 'search-console', 'google-search-console' => 'search-console', 'sitekit-gsc' => 'search-console',
		'ga4' => 'analytics', 'analytics' => 'analytics', 'google-analytics' => 'analytics',
		'bing' => 'bing', 'bing-webmaster' => 'bing', 'clarity' => 'clarity', 'rankmath' => 'rank-math', 'rank-math' => 'rank-math',
		'sitekit' => 'site-kit', 'site-kit' => 'site-kit', 'psi' => 'pagespeed', 'pagespeed' => 'pagespeed',
		'adsense' => 'adsense', 'ahrefs' => 'ahrefs', 'semrush' => 'semrush', 'alerts' => 'alerts', 'google-alerts' => 'alerts',
	);
}

// Logo order: (1) one the owner put in the Media Library (option insightweb_brand_logos: service id => attachment id),
// (2) a service icon file already shipped in assets/icons, (3) the monogram the caller passes. Runs before a site's own filter.
add_filter(
	'insightweb_brand_icon',
	function ( $markup, $slug, $kind ) {
		$slug = (string) $slug;
		$logs = (array) get_option( 'insightweb_brand_logos', array() );
		$id   = (int) ( $logs[ $slug ] ?? 0 );
		$url  = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		if ( '' === $url ) {
			$file = insightweb_brand_files()[ $slug ] ?? '';
			if ( '' !== $file && file_exists( INSIGHTWEB_DIR . 'assets/icons/' . $file . '.svg' ) ) {
				$url = plugins_url( 'assets/icons/' . $file . '.svg', INSIGHTWEB_DIR . 'insightweb.php' );
			}
		}
		return '' !== $url ? '<img src="' . esc_url( $url ) . '" alt="" width="20" height="20" loading="lazy" decoding="async">' : $markup;
	},
	5,
	3
);

/* ---------- Settings sections ---------- */

/** The icon of a Settings section by its title. */
function insightweb_section_icon( string $title ): string {
	$map = array(
		'Schedule' => 'calendar', 'Keyword map seed' => 'database', 'Action list' => 'play', 'Imports' => 'upload',
		'Connections' => 'plug', 'Service Credentials' => 'key', 'Visitor counting' => 'users', '404 and search log' => 'clipboard',
		'Delete Search Insights data' => 'delete', 'Monthly snapshot' => 'download', 'Search report by email' => 'mail',
		'Seeds for keyword tools' => 'tag', 'Bing searches' => 'search', 'News (GDELT)' => 'newspaper',
		'Search Console Page indexing' => 'checklist',
	);
	return $map[ $title ] ?? 'settings';
}

/**
 * Turn the rows of the Settings table ("label | content") into stacked sections: a real h2, then the content at full
 * width. Depth-aware, so a table inside a row stays where it is.
 *
 * @param string $html The table, from <table class="form-table"> to </table>.
 * @return string
 */
function insightweb_settings_sections( string $html ): string {
	if ( ! preg_match_all( '#</?(?:table|tr)\b[^>]*>#i', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}
	$depth = 0;
	$rows  = array();
	$start = null;
	foreach ( $m[0] as $tag ) {
		$t = strtolower( $tag[0] );
		if ( 0 === strpos( $t, '<table' ) ) {
			++$depth;
		} elseif ( 0 === strpos( $t, '</table' ) ) {
			--$depth;
		} elseif ( 0 === strpos( $t, '<tr' ) && 1 === $depth ) {
			$start = $tag[1];
		} elseif ( 0 === strpos( $t, '</tr' ) && 1 === $depth && null !== $start ) {
			$rows[] = array( $start, $tag[1] + strlen( $tag[0] ) );
			$start  = null;
		}
	}
	$out = '';
	$pos = 0;
	foreach ( $rows as $r ) {
		$row = substr( $html, $r[0], $r[1] - $r[0] );
		if ( preg_match( '#^<tr(?: id="([^"]*)")?><th scope="row">(.*?)</th><td>(.*)</td></tr>$#s', $row, $c ) ) {
			$title = trim( html_entity_decode( wp_strip_all_tags( $c[2] ), ENT_QUOTES ) );
			$out  .= substr( $html, $pos, $r[0] - $pos );
			$out  .= '<section class="insightweb-section"' . ( '' !== $c[1] ? ' id="' . esc_attr( $c[1] ) . '"' : '' ) . '>' . insightweb_h( 2, $title, insightweb_section_icon( $title ) ) . '<div class="insightweb-section__body">' . $c[3] . '</div></section>';
			$pos   = $r[1];
		}
	}
	$out .= substr( $html, $pos );
	$out  = preg_replace( '#^<table class="form-table"[^>]*><tbody>#', '<div class="insightweb-sections">', $out );
	return (string) preg_replace( '#</tbody></table>$#', '</div>', $out );
}

/** The pill of a connection or job state: [state class, icon] from the tone word of the registry ('ok', 'warn', 'error' or ''). */
function insightweb_tone_pill( string $tone, string $text, string $neutral_icon = 'minus' ): string {
	$map = array( 'ok' => array( 'success', 'success' ), 'warn' => array( 'warning', 'warning' ), 'error' => array( 'error', 'error' ) );
	return isset( $map[ $tone ] ) ? insightweb_pill( $map[ $tone ][0], $text, $map[ $tone ][1] ) : insightweb_pill( 'neutral', $text, $neutral_icon );
}

/** The brand chip for a service whose own icon file is known (a URL of this plugin or this site): the owner's logo from the Media Library still wins. */
function insightweb_brand_chip_img( string $slug, string $name, string $icon_url ): string {
	$img = '' !== $icon_url ? '<img src="' . esc_url( $icon_url ) . '" alt="" width="20" height="20" loading="lazy" decoding="async">' : '';
	return '<span class="insightweb-brand" aria-hidden="true">' . insightweb_brand_icon( $slug, 'source', $img, $name ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cleaned inside insightweb_brand_icon().
}

/** The icon for a heading by what its text is about. */
function insightweb_heading_icon( string $text ): string {
	$t   = strtolower( $text );
	$map = array(
		'crawl' => 'bot', 'bot' => 'bot', 'visit' => 'users', 'speed' => 'gauge', 'import' => 'upload', 'link' => 'link', 'day' => 'calendar', 'week' => 'calendar',
		'month' => 'calendar', 'check' => 'checklist', 'term' => 'trending-up', 'trend' => 'trending-up', 'rising' => 'trending-up', 'source' => 'refresh', 'last read' => 'clock',
		'latest run' => 'clock', 'server' => 'server', 'request' => 'server', 'page' => 'file-text', 'search' => 'search', 'clarity' => 'activity', 'bing' => 'search',
	);
	foreach ( $map as $k => $icon ) {
		if ( false !== strpos( $t, $k ) ) {
			return $icon;
		}
	}
	return 'list';
}

/** Put an icon before every plain h2, h3 and h4 that has none, so each section heading reads the same. */
function insightweb_decorate_headings( string $html ): string {
	return (string) preg_replace_callback(
		'#<h([234])>(?!<svg)(.*?)</h\1>#s',
		function ( $m ) {
			return '<h' . $m[1] . '>' . insightweb_icon( insightweb_heading_icon( html_entity_decode( wp_strip_all_tags( $m[2] ), ENT_QUOTES ) ) ) . ' ' . $m[2] . '</h' . $m[1] . '>';
		},
		$html
	);
}

// Notices on InsightWeb's own screen: the status icon in front of the text, and a result message ("Saved") becomes a toast.
// Warnings, errors and information stay as inline notices.
add_filter(
	'wp_admin_notice_markup',
	function ( $markup, $message, $args ) {
		if ( ! isset( $_GET['page'] ) || ! defined( 'INSIGHTWEB_SI_SLUG' ) || INSIGHTWEB_SI_SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
			return $markup;
		}
		$type = (string) ( $args['type'] ?? '' );
		if ( ! in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) || false !== strpos( $markup, 'insightweb-ico' ) ) {
			return $markup;
		}
		$markup = (string) preg_replace( '#<p>#', '<p>' . insightweb_icon( insightweb_state_icon( $type ) ) . ' ', $markup, 1 );
		if ( 'success' === $type ) {
			$markup = (string) preg_replace( '#^<div#', '<div data-insightweb-toast="success"', $markup, 1 );
		}
		return $markup;
	},
	10,
	3
);
