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

require_once dirname( __DIR__ ) . '/includes/core/missing.php'; // the words for a missing value, shared with the REST, email and cron code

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
 * @param string $icon  Icon name; default by state; 'none' prints no icon (a figure's tag, where the words say the band).
 * @param string $size  '' or sm.
 */
function insightweb_pill( string $state, string $text, string $icon = '', string $size = '' ): string {
	$tone = 'running' === $state ? 'info' : $state;
	$tone = in_array( $tone, array( 'success', 'error', 'warning', 'info', 'neutral', 'p1', 'p2', 'p3' ), true ) ? $tone : 'neutral'; // p1 to p3: a priority rank on the sequential scale, not a state
	return '<span class="insightweb-status insightweb-status--' . $tone . ( 'sm' === $size ? ' insightweb-status--sm' : '' ) . '">' . ( 'none' === $icon ? '' : insightweb_icon( '' !== $icon ? $icon : insightweb_state_icon( $state ) ) . ' ' ) . esc_html( $text ) . '</span>';
}

/**
 * A search position as a tag. A position is a figure, not a state, so every band is the one neutral tag with no icon (18 Dec 2026; it was green, blue,
 * amber and grey from 30 Nov 2026). The band is said in words, in the tag's title and in screen-reader text.
 *
 * @param float  $pos    Position (1 is first).
 * @param string $prefix Printed before the number, such as "#".
 * @param int    $digits Decimals.
 */
function insightweb_rank_pill( float $pos, string $prefix = '', int $digits = 1 ): string {
	if ( $pos <= 3 ) {
		$band = __( 'Top 3', 'insightweb' );
	} elseif ( $pos <= 10 ) {
		$band = __( 'Page 1', 'insightweb' );
	} elseif ( $pos <= 20 ) {
		$band = __( 'Page 2', 'insightweb' );
	} else {
		$band = __( 'Beyond page 2', 'insightweb' );
	}
	$pill = insightweb_pill( 'neutral', $prefix . number_format_i18n( $pos, $digits ), 'none', 'sm' );
	return '<span class="insightweb-rank" title="' . esc_attr( $band ) . '">' . $pill . '<span class="screen-reader-text"> ' . esc_html( $band ) . '</span></span>';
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

/**
 * The variant of a row's call-to-action button when a page has many: the first one is primary, the rest are secondary (one primary action per
 * screen; the Connections page repeated a dark Install Site Kit on every row). Call it once per button, in page order, with one flag per page.
 *
 * @param bool $taken Set to true by the first call.
 * @return string 'primary' for the first call, '' after it.
 */
function insightweb_first_primary( bool &$taken ): string {
	if ( $taken ) {
		return '';
	}
	$taken = true;
	return 'primary';
}

/**
 * An on/off setting as a switch: the native checkbox (it submits and toggles with Space as before) with role="switch", drawn as a track and a thumb.
 * One label holds the box, the track (decoration) and the text, so the text is its name and the whole row is the touch target.
 *
 * @param string $name  Field name.
 * @param string $label Visible text, plain (escaped here).
 * @param bool   $on    Whether it is on.
 * @param array  $a     id, disabled (bool), class (extra on the label).
 */
function insightweb_switch( string $name, string $label, bool $on, array $a = array() ): string {
	$id  = isset( $a['id'] ) ? ' id="' . esc_attr( (string) $a['id'] ) . '"' : '';
	$dis = ! empty( $a['disabled'] ) ? ' disabled' : '';
	$cls = 'insightweb-switch' . ( isset( $a['class'] ) ? ' ' . esc_attr( (string) $a['class'] ) : '' );
	return '<label class="' . $cls . '"><input type="checkbox" role="switch"' . $id . ' name="' . esc_attr( $name ) . '" value="1"' . checked( $on, true, false ) . $dis . '>'
		. '<span class="insightweb-switch__track" aria-hidden="true"></span><span class="insightweb-switch__label">' . esc_html( $label ) . '</span></label>';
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
 * A "?" help button beside a label: one short sentence, shown on hover, keyboard focus and tap, linked to the button with
 * aria-describedby. Shown with CSS only (.insightweb-help-tip, admin.css); the sentence is escaped here.
 *
 * @param string $text One short sentence.
 */
function insightweb_help_tip( string $text, string $id = '', string $about = '' ): string {
	if ( '' !== $id ) {
		if ( '' === trim( $text ) ) {
			return '';
		}
		/* translators: %s: the name of the setting the help is about. */
		$name = '' !== $about ? sprintf( __( 'About %s', 'insightweb' ), $about ) : __( 'Help', 'insightweb' );
		return '<span class="insightweb-helptip"><button type="button" class="insightweb-helptip__btn" aria-describedby="' . esc_attr( $id ) . '" aria-label="' . esc_attr( $name ) . '">' . insightweb_icon( 'help' ) . '</button><span role="tooltip" id="' . esc_attr( $id ) . '" class="insightweb-helptip__text">' . esc_html( $text ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here.
	}
	$id = wp_unique_id( 'insightweb-help-' );
	return '<span class="insightweb-help-tip"><button type="button" class="insightweb-help-tip__btn" aria-label="' . esc_attr__( 'Help', 'insightweb' ) . '" aria-describedby="' . esc_attr( $id ) . '">' . insightweb_icon( 'help' ) . '</button><span role="tooltip" id="' . esc_attr( $id ) . '" class="insightweb-help-tip__text">' . esc_html( $text ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the icon is built by insightweb_icon().
}

/**
 * A table row's actions in one menu behind a "more" icon button (in place of WP_List_Table::row_actions(), which shows every
 * action as its own button). No "Show more details" toggle: a table never folds its columns. Each action is escaped markup.
 *
 * @param array<string, string> $actions Action markup by key.
 */
function insightweb_row_menu( array $actions ): string {
	$items = array_filter( array_map( 'strval', $actions ), 'strlen' );
	if ( ! $items ) {
		return '';
	}
	$list = '';
	foreach ( $items as $key => $html ) {
		$list .= '<li class="insightweb-rowmenu__item insightweb-rowmenu__item--' . esc_attr( (string) $key ) . '">' . $html . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped by insightweb_btn().
	}
	return '<details class="insightweb-rowmenu"><summary class="insightweb-ibtn insightweb-ibtn--sm" aria-label="' . esc_attr__( 'Actions', 'insightweb' ) . '" data-tip="' . esc_attr__( 'Actions', 'insightweb' ) . '">' . insightweb_icon( 'more' ) . '</summary><ul class="insightweb-rowmenu__list" role="list">' . $list . '</ul></details>';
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

/**
 * A card of one figure: label with icon, value, optional delta markup, optional state. The state is a tone (error or warning) with the word that
 * says it ("Failed", "Late"): the word is the first words of the line under the value, a small icon sits beside the label (decorative, the word carries
 * the meaning), and the value takes the state's text colour. A tone without a word is not a state, so it is ignored: colour alone says nothing.
 *
 * @param string $label      The card's label.
 * @param string $icon       Icon beside the label.
 * @param string $value      The figure or words.
 * @param string $delta_html The line under the value (built by the caller, escaped).
 * @param string $tone       error or warning, or ''.
 * @param string $state      The state in a word ("Failed", "Late"); needed for a tone to show.
 */
function insightweb_kpi( string $label, string $icon, string $value, string $delta_html = '', string $tone = '', string $state = '' ): string {
	// A value of words ("No source has run yet") wraps in its card; a figure stays on one line.
	$word  = (bool) preg_match( '/\s/', $value );
	$tone  = in_array( $tone, array( 'error', 'warning' ), true ) && '' !== $state ? $tone : '';
	$cls   = '' !== $tone ? ' insightweb-kpi--' . $tone : '';
	$mark  = '' !== $tone ? '<span class="insightweb-kpi__stateico" aria-hidden="true">' . insightweb_icon( 'error' === $tone ? 'error' : 'warning' ) . '</span>' : '';
	$delta = '' !== $tone ? '<strong class="insightweb-kpi__state">' . esc_html( $state ) . '.</strong>' . ( '' !== $delta_html ? ' ' : '' ) . $delta_html : $delta_html;
	return '<div class="insightweb-kpi' . $cls . '"><span class="insightweb-kpi__label">' . insightweb_icon( $icon ) . '<span>' . esc_html( $label ) . '</span>' . $mark . '</span><strong class="insightweb-kpi__value' . ( $word ? ' insightweb-kpi__value--word' : '' ) . '">' . esc_html( $value ) . '</strong><span class="insightweb-kpi__delta">' . $delta . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the delta is built by insightweb_delta().
}

/* ---------- Header and tabs ---------- */

/** The icon of each tab. */
function insightweb_tab_icon( string $key ): string {
	return array(
		'overview'  => 'dashboard',
		'recommendations' => 'zap',
		'keywords'  => 'search',
		'rising'    => 'trending-up',
		'pages'     => 'file-text',
		'links'     => 'link',
		'clarity'   => 'activity',
		'ads'       => 'bar-chart',
		'server'    => 'server',
		'checklist' => 'checklist',
		'settings'  => 'settings',
		'skills'    => 'bot',
		'more'      => 'sparkles',
	)[ $key ] ?? 'dot';
}

/**
 * The connected count for the page header, beside the tab name: "1 of 15 connected", with the plug icon (the warning icon when
 * a connection needs attention). Empty when the connection list is not there.
 */
function insightweb_head_connected(): string {
	if ( ! function_exists( 'insightweb_conn_rows' ) ) {
		return '';
	}
	$rows = insightweb_conn_rows();
	$on   = count( array_filter( $rows, fn( $r ) => 'connected' === $r['state'] ) );
	$bad  = count( array_filter( $rows, fn( $r ) => in_array( $r['state'], array( 'error', 'signin' ), true ) ) );
	/* translators: 1: connected services, 2: all services. */
	return '<span>' . insightweb_icon( $bad ? 'warning' : 'plug' ) . ' ' . esc_html( sprintf( __( '%1$d of %2$d connected', 'insightweb' ), $on, count( $rows ) ) ) . '</span>';
}

/**
 * Wrap every table in a scroll region (keyboard reachable, with a scroll hint), so a wide table scrolls inside the page.
 *
 * @param string $html Screen markup.
 */
function insightweb_wrap_tables( string $html, string $wrap_class = '' ): string {
	$html = insightweb_decorate_headings( $html );
	// Hand-written notices get their status icon too.
	$html = (string) preg_replace_callback(
		'#(<div class="notice notice-(success|error|warning|info)[^"]*"[^>]*>\s*<p>)(?!\s*<svg)#',
		function ( $m ) {
			return $m[1] . insightweb_icon( insightweb_state_icon( $m[2] ) ) . ' ';
		},
		$html
	);
	$seen   = array();
	$headed = array();
	return (string) preg_replace_callback(
		'#<table\b[^>]*>.*?</table>#s',
		function ( $m ) use ( $wrap_class, $html, &$seen, &$headed ) {
			if ( false !== strpos( $m[0][0], 'role="presentation"' ) || false !== strpos( $m[0][0], 'insightweb-sr' ) ) {
				return $m[0][0]; // a form layout, not data
			}
			// The region is named after its table: the heading just above it (only the first table under a heading), else the open tab's label.
			// A name used before gets its number.
			$name = __( 'Table', 'insightweb' );
			if ( function_exists( 'insightweb_si_tab' ) && function_exists( 'insightweb_si_tab_labels_native' ) ) {
				$labels = insightweb_si_tab_labels_native() + array( 'overview' => __( 'Overview', 'insightweb' ), 'settings' => __( 'Settings', 'insightweb' ) );
				$name   = (string) ( $labels[ insightweb_si_tab() ] ?? $name );
			}
			if ( preg_match_all( '#<h[2-4]\b[^>]*>(.*?)</h[2-4]>#s', substr( $html, 0, (int) $m[0][1] ), $hm, PREG_OFFSET_CAPTURE ) ) {
				for ( $i = count( $hm[1] ) - 1; $i >= 0; $i-- ) {
					$text = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $hm[1][ $i ][0] ) ) );
					if ( '' !== $text ) {
						$at = (int) $hm[0][ $i ][1];
						if ( ! isset( $headed[ $at ] ) ) {
							$headed[ $at ] = true;
							$name          = $text;
						}
						break;
					}
				}
			}
			$seen[ $name ] = ( $seen[ $name ] ?? 0 ) + 1;
			if ( $seen[ $name ] > 1 ) {
				/* translators: 1: the table's name (a heading or a tab), 2: its number under that name. */
				$name = sprintf( __( '%1$s, table %2$d', 'insightweb' ), $name, $seen[ $name ] );
			}
			// The table has a name too: a caption it brings, or else the region's own (it was announced as an unnamed table).
			$table = $m[0][0];
			if ( false === strpos( $table, '<caption' ) && 0 === preg_match( '#^<table\b[^>]*\saria-label(?:ledby)?=#', $table ) ) {
				$table = (string) preg_replace_callback(
					'#^(<table\b[^>]*)>#',
					function ( $t ) use ( $name ) {
						return $t[1] . ' aria-label="' . esc_attr( $name ) . '">';
					},
					$table,
					1
				);
			}
			return '<div class="insightweb-table-wrap' . ( '' !== $wrap_class ? ' ' . esc_attr( $wrap_class ) : '' ) . '" tabindex="0" role="region" aria-label="' . esc_attr( $name ) . '">' . $table . '</div>';
		},
		$html,
		-1,
		$count,
		PREG_OFFSET_CAPTURE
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
function insightweb_field( string $id, string $label, string $control, string $hint = '', string $label_id = '' ): string {
	// With no control id the label is a caption for a group; $label_id lets the group name itself from it (aria-labelledby).
	$l = '' !== $id ? '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' : '<span class="insightweb-label"' . ( '' !== $label_id ? ' id="' . esc_attr( $label_id ) . '"' : '' ) . '>' . esc_html( $label ) . '</span>';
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
 * Screen Options → Columns: the choices are saved per screen by WordPress, and every tab of InsightWeb is one screen, so
 * a column name used on two tabs would be hidden on both. The checkboxes therefore carry the tab in their name
 * (tab__column), and a table reads only its own.
 *
 * @param string $tab    Tab slug.
 * @param string $column Column key.
 */
function insightweb_column_option( string $tab, string $column ): string {
	return $tab . '__' . $column;
}

/**
 * The request's _wpnonce is the bulk nonce of the table named by $plural ("bulk-<plural>"): the one nonce check of every export.
 *
 * @param string $plural The table's plural.
 */
function insightweb_table_export_nonce_ok( string $plural ): bool {
	if ( '' === $plural || empty( $_REQUEST['_wpnonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- this is the check.
		return false;
	}
	return (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'bulk-' . $plural ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
}

/**
 * Export selected (CSV), step 1 of 2 for a list table's bulk action: who may ask, and for what. Call it before any output.
 *
 * Contract. The table's bulk form must use WordPress's own bulk nonce (WP_List_Table prints it: action "bulk-<plural>", field
 * _wpnonce) and name its row checkboxes <field>[]. The bulk action's value is "export_csv". Returns:
 * - null when this request is not an export (no export_csv in action or action2);
 * - WP_Error "forbidden" when the user lacks the capability the screen requires (insightweb_si_cap()), checked first;
 * - WP_Error "bad_nonce" when the nonce is missing or wrong;
 * - WP_Error "none" when no row is selected (the caller says so and exports nothing);
 * - otherwise the selected row keys, as strings.
 * It only reads; the caller builds the rows for those keys and passes them to insightweb_table_export_csv().
 *
 * @param string $plural The table's plural (WP_List_Table _args['plural']), for the nonce action "bulk-<plural>".
 * @param string $field  The request field the row checkboxes use.
 * @return string[]|WP_Error|null
 */
function insightweb_table_export_gate( string $plural, string $field ) {
	// phpcs:disable WordPress.Security.NonceVerification -- the nonce is checked below, before any row is read.
	$act = false;
	foreach ( array( 'action', 'action2' ) as $f ) {
		if ( isset( $_REQUEST[ $f ] ) && 'export_csv' === sanitize_key( wp_unslash( $_REQUEST[ $f ] ) ) ) {
			$act = true;
		}
	}
	if ( ! $act ) {
		return null;
	}
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		return new WP_Error( 'forbidden', __( 'Not allowed.', 'insightweb' ) );
	}
	if ( ! insightweb_table_export_nonce_ok( $plural ) ) {
		return new WP_Error( 'bad_nonce', __( 'The link has expired. Reload the page and try again.', 'insightweb' ) );
	}
	$picked = isset( $_REQUEST[ $field ] ) ? array_map( 'sanitize_text_field', array_map( 'strval', (array) wp_unslash( $_REQUEST[ $field ] ) ) ) : array();
	// phpcs:enable
	return $picked ? array_values( $picked ) : new WP_Error( 'none', __( 'Select at least one keyword to export.', 'insightweb' ) );
}

/**
 * Export selected (CSV), step 2 of 2: send the file and stop. Call it after insightweb_table_export_gate() passed, before any
 * output. UTF-8 with a byte-order mark (spreadsheets read accents), text a spreadsheet would run as a formula prefixed with a single quote
 * (insightweb_si_csv_cell(), numbers stay numbers; insightweb_table_csv()), file name insightweb-<table>-<date>.csv.
 *
 * @param string               $table   Table slug, such as sourcing-keywords.
 * @param array<string,string> $columns Visible column key => header label, in order. Leave hidden columns (Screen Options) out.
 * @param array[]|object[]     $rows    The selected rows.
 * @param callable             $cell    ( row, column key ) => the cell's plain text, as the table shows it.
 */
function insightweb_table_export_csv( string $table, array $columns, array $rows, callable $cell ): void {
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . insightweb_table_csv_name( $table, wp_date( 'Y-m-d' ) ) . '"' );
	echo "\xEF\xBB\xBF" . insightweb_table_csv( $columns, $rows, $cell ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV file, not HTML.
	exit;
}

/**
 * The key a screen's column choices are kept under: the tab, except for the Sourcing keywords sub-tab of Keywords, which has
 * its own table and so its own choices.
 *
 * @param string $tab The tab in the address.
 */
function insightweb_column_tab( string $tab ): string {
	return ( 'keywords' === $tab || 'sourcing' === $tab ) && function_exists( 'insightweb_sk_requested' ) && insightweb_sk_requested() ? 'sourcing' : $tab;
}

/**
 * The columns the user hid in Screen Options → Columns, for a list table's column headers. The first column (after the
 * checkbox) always shows.
 *
 * @param array $columns The table's columns (key => label).
 * @return string[]
 */
function insightweb_hidden_columns( array $columns ): array {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$tab    = insightweb_column_tab( isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
	if ( ! $screen || '' === $tab ) {
		return array();
	}
	$keys   = array_keys( $columns );
	$first  = (string) ( array_values( array_diff( $keys, array( 'cb' ) ) )[0] ?? '' );
	$prefix = insightweb_column_option( $tab, '' );
	$out    = array();
	foreach ( get_hidden_columns( $screen ) as $h ) {
		if ( 0 === strpos( (string) $h, $prefix ) ) {
			$col = substr( (string) $h, strlen( $prefix ) );
			if ( $col !== $first && 'cb' !== $col && in_array( $col, $keys, true ) ) {
				$out[] = $col;
			}
		}
	}
	return $out;
}

/**
 * Screen Options → Columns for list tabs: each tab's table columns are offered as WordPress's own checkboxes (saved per
 * user), and optional ones can start hidden. The first column and the checkbox column are not offered.
 *
 * @param array<string,array{class:string,args?:array,hidden?:string[]}> $tabs tab slug => table class (and its constructor arguments), columns hidden until ticked.
 */
function insightweb_table_screen_columns( array $tabs ): void {
	add_action(
		'current_screen',
		function ( $screen ) use ( $tabs ) {
			$tab = insightweb_column_tab( isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
			if ( ! isset( $tabs[ $tab ] ) || false === strpos( (string) $screen->id, INSIGHTWEB_SI_SLUG ) ) {
				return;
			}
			$conf = $tabs[ $tab ];
			add_filter(
				'manage_' . $screen->id . '_columns',
				function () use ( $conf, $tab ) {
					if ( ! class_exists( $conf['class'] ) ) {
						return array();
					}
					$obj  = new $conf['class']( ...( $conf['args'] ?? array() ) );
					$cols = method_exists( $obj, 'option_columns' ) ? $obj->option_columns() : $obj->get_columns();
					unset( $cols['cb'] );
					array_shift( $cols ); // the first column always shows.
					$out = array();
					foreach ( $cols as $k => $label ) {
						$out[ insightweb_column_option( $tab, (string) $k ) ] = $label;
					}
					return $out;
				}
			);
			if ( ! empty( $conf['hidden'] ) ) {
				add_filter(
					'default_hidden_columns',
					function ( $hidden, $s ) use ( $screen, $conf, $tab ) {
						return $s->id === $screen->id ? array_values( array_unique( array_merge( (array) $hidden, array_map( fn( $c ) => insightweb_column_option( $tab, $c ), $conf['hidden'] ) ) ) ) : $hidden;
					},
					10,
					2
				);
			}
		}
	);
}
insightweb_table_screen_columns(
	array(
		'keywords'  => array(
			'class'  => 'InsightWeb_SI_Keywords_Table',
			// Coverage starts hidden so the default columns fit at 1280 px (Keyword Rank G9); Screen Options shows it, and a user's saved choice wins.
			'hidden' => array( 'live', 'trends', 'volume', 'ubersuggest', 'vidiq', 'openseo', 'openseo_pos', 'coverage' ),
		),
		'sourcing'  => array( 'class' => 'InsightWeb_SI_Sourcing_Table' ),
		'pages'     => array( 'class' => 'InsightWeb_SI_Pages_Table' ),
		'links'     => array( 'class' => 'InsightWeb_SI_Links_Table' ),
		'clarity'   => array( 'class' => 'InsightWeb_SI_Clarity_Table' ),
		'rising'    => array( 'class' => 'InsightWeb_SI_Rising_Table' ),
		'checklist' => array( 'class' => 'InsightWeb_SI_Checklist_Table' ),
		'server'    => array(
			'class' => 'InsightWeb_SI_Server_Table',
			'args'  => array( array() ),
		),
	)
);

/**
 * Open the filters group of a list table: one "Filters" button (with the number in use) that opens a panel holding every
 * filter and its Filter button. Plain HTML (details), no script. Close it with insightweb_filters_close().
 *
 * @param string[] $keys Request fields that filter the table.
 */
function insightweb_filters_open( array $keys ): void {
	$active = 0;
	foreach ( $keys as $k ) {
		if ( isset( $_REQUEST[ $k ] ) && '' !== trim( sanitize_text_field( wp_unslash( (string) $_REQUEST[ $k ] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
			++$active;
		}
	}
	echo '<div class="alignleft actions insightweb-filters"><details class="insightweb-filters__box"' . '' . '><summary class="button">' . insightweb_icon( 'filter' ) . ' ' . esc_html__( 'Filters', 'insightweb' ) . ( $active ? ' <span class="insightweb-filters__n">' . (int) $active . '</span>' : '' ) . '</summary><div class="insightweb-filters__panel">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/** Close the filters group opened by insightweb_filters_open(). */
function insightweb_filters_close(): void {
	echo '</div></details>' . insightweb_submit( __( 'Apply filters', 'insightweb' ), 'check', '', 'filter_action' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/**
 * Shared segmented time-range filter component used across Overview, Ads, Pages, and Clarity.
 * Renders a crisp segmented control (no pill styling) with no-JS link fallback and optional AJAX data attribute.
 *
 * @param int                 $active   Currently selected day count.
 * @param string              $base_url Base tab URL.
 * @param int[]               $ranges   Day options (e.g. [7, 28, 90] or [7, 28, 90, 180, 365]).
 * @param array<string,mixed> $opts     Optional: live (bool, default true), data_attr (string, e.g. 'data-iw-range').
 */
function insightweb_time_filter( int $active, string $base_url, array $ranges = array( 7, 28, 90 ), array $opts = array() ): string {
	$live      = ! array_key_exists( 'live', $opts ) || (bool) $opts['live'];
	$data_attr = isset( $opts['data_attr'] ) ? preg_replace( '/[^a-z0-9-]/i', '', (string) $opts['data_attr'] ) : '';
	$out       = '<div class="insightweb-pills" role="group" aria-label="' . esc_attr__( 'Time range', 'insightweb' ) . '">';
	foreach ( $ranges as $d ) {
		$d = (int) $d;
		if ( $d <= 0 ) {
			continue;
		}
		/* translators: %d: number of days. */
		$text = sprintf( _n( '%d day', '%d days', $d, 'insightweb' ), $d );
		$on   = $d === $active;
		$attr = '' !== $data_attr ? ' ' . $data_attr . '="' . esc_attr( (string) $d ) . '"' : '';
		$out .= $live
			? '<a class="insightweb-pill insightweb-pill--choice' . ( $on ? ' is-on' : '' ) . '"' . $attr . ' href="' . esc_url( add_query_arg( 'range', $d, $base_url ) ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '>' . esc_html( $text ) . '</a>'
			: '<span class="insightweb-pill insightweb-pill--choice' . ( $on ? ' is-on' : '' ) . '" aria-disabled="true">' . esc_html( $text ) . '</span>';
	}
	return $out . '</div>';
}

/**
 * Print a list table with its toolbar: search, rows per page and the number of active filters with a Clear button (the "N items" count is the table's own).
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
	ob_start();
	echo '<div class="insightweb-toolbar">';
	$table->search_box( $search_label, $search_id );
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! $screen->get_option( 'per_page', 'option' ) ) { // A screen with WordPress's own "per page" in Screen Options does not repeat it here.
		echo '<label class="insightweb-toolbar__per" for="' . esc_attr( $search_id ) . '-per">' . esc_html__( 'Rows', 'insightweb' ) . ' <select id="' . esc_attr( $search_id ) . '-per" name="per_page" onchange="if(this.form&&this.form.requestSubmit){this.form.requestSubmit();}">';
		foreach ( insightweb_per_page_choices() as $n ) {
			echo '<option value="' . (int) $n . '"' . selected( $per, $n, false ) . '>' . (int) $n . '</option>';
		}
		echo '</select><noscript> ' . insightweb_btn( __( 'Apply', 'insightweb' ), 'check', array( 'type' => 'submit', 'size' => 'sm' ) ) . '</noscript></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. Rows applies as soon as it is changed; without scripting the button is there.
	}
	if ( $active > 0 ) {
		$clear = remove_query_arg( array_merge( $filter_keys, array( 's', 'paged', 'per_page', 'filter_action', 'orderby', 'order' ) ) );
		/* translators: %d: number of filters in use. */
		echo ' ' . insightweb_pill( 'info', sprintf( _n( '%d filter active', '%d filters active', $active, 'insightweb' ), $active ), 'filter' ) . ' ' . insightweb_btn( __( 'Clear filters', 'insightweb' ), 'x', array( 'href' => $clear, 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div>';
	$bar = (string) ob_get_clean();
	// One line: the search, bulk actions, filters and pagination sit in the table's own top bar. The search starts as an icon and opens when tapped.
	$bar = (string) preg_replace( '#(<input\b[^>]*type="search")#', '$1 placeholder=" " aria-label="' . esc_attr( $search_label ) . '"', $bar, 1 );
	ob_start();
	$table->display();
	$html = (string) ob_get_clean();
	$done = 0;
	$html = (string) preg_replace_callback(
		'#<div class="tablenav top">#',
		function ( $m ) use ( $bar ) {
			return $m[0] . $bar;
		},
		$html,
		1,
		$done
	);
	echo $done ? '' : $bar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the list table's own markup.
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
 * @param array  $notes  Y-m-d => note: a dashed line on the day of a point whose d matches (site notes, 1.6.0).
 */
function insightweb_chart( array $points, string $title, string $type = 'bar', int $series = 1, array $notes = array() ): string {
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
		$out .= '<line class="insightweb-grid-line" x1="' . $l . '" x2="' . $w . '" y1="' . $y . '" y2="' . $y . '"/><text class="insightweb-axis-label" x="' . ( $l - 6 ) . '" y="' . ( $y + 4 ) . '" text-anchor="end">' . esc_html( number_format_i18n( $max * $g, abs( $max * $g - round( $max * $g ) ) < 0.05 ? 0 : 1 ) ) . '</text>'; // a half of 1 is 0.5, not 1 again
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
	foreach ( $points as $i => $p ) {
		$d = (string) ( $p['d'] ?? '' );
		if ( '' === $d || ! isset( $notes[ $d ] ) ) {
			continue;
		}
		$x    = 'bar' === $type ? round( $l + $i * $step + $step / 2, 1 ) : round( $l + $i * ( $pw / ( $n - 1 ) ), 1 );
		$out .= '<line class="insightweb-axis-line" stroke-dasharray="3 3" x1="' . $x . '" x2="' . $x . '" y1="4" y2="' . ( 4 + $ph ) . '"><title>' . esc_html( $p['label'] . ': ' . $notes[ $d ] ) . '</title></line>';
	}
	$out .= '</svg><ul class="insightweb-legend"><li>' . esc_html( $title ) . '</li>' . ( $notes ? '<li>' . esc_html__( 'Dashed line: a site note', 'insightweb' ) . '</li>' : '' ) . '</ul>';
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

/**
 * A small ring for a share of 100: the number a table shows beside it is the figure, the ring is its picture. One shared SVG, no script.
 * The arc runs clockwise from 12 o'clock; its colour is --s (a series class, or a band class). The name is the accessible name, so it
 * carries the value.
 *
 * @param float  $pct   Share of 100 (clamped to 0–100).
 * @param string $name  Accessible name, with the value in it.
 * @param string $class A series class (insightweb-s1 …) or a band class (insightweb-ring--hi …).
 * @param string $centre Escaped text for the middle of the ring (the keyword score). Empty: the plain ring, with the figure beside it.
 */
function insightweb_ring( float $pct, string $name, string $class = 'insightweb-s1', string $centre = '' ): string {
	$pct  = max( 0, min( 100, $pct ) );
	$draw = '<circle class="insightweb-ring__track" cx="18" cy="18" r="15.9155"/><circle class="insightweb-ring__arc" cx="18" cy="18" r="15.9155" pathLength="100" stroke-dasharray="' . round( $pct, 1 ) . ' 100" transform="rotate(-90 18 18)"/>';
	if ( '' === $centre ) {
		return '<svg class="insightweb-ring ' . esc_attr( $class ) . '" viewBox="0 0 36 36" role="img" aria-label="' . esc_attr( $name ) . '" focusable="false"><title>' . esc_html( $name ) . '</title>' . $draw . '</svg>';
	}
	// With a centre (the keyword score): one image with one name; the number is real text in the middle of it and is not read a second time.
	return '<span class="insightweb-ringnum ' . esc_attr( $class ) . '" role="img" aria-label="' . esc_attr( $name ) . '"><svg class="insightweb-ring" viewBox="0 0 36 36" aria-hidden="true" focusable="false">' . $draw . '</svg><span class="insightweb-ringnum__text">' . $centre . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the caller escapes the centre text.
}

/** A share of 100 with a name, drawn as a ring (it used to be a bar). Kept under its old name: the crawler table calls it. */
function insightweb_progress( float $pct, string $label, int $series = 1 ): string {
	return insightweb_ring( $pct, $label, 'insightweb-s' . (int) $series );
}

/* ---------- Brand marks ---------- */

/**
 * The chip a service sits in: its icon (a file shipped in assets/admin/icons, else a logo fetched when it was saved), else a monogram. Neutral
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

/**
 * A key field that can show what is typed: a password field, and an eye button after it. The button is hidden until the script
 * can work it, so without script nothing is offered that does nothing. The field never holds a saved key.
 *
 * @param string $name        The field name.
 * @param string $id          The field id.
 * @param string $label       The field's accessible name ('' when a label element names it).
 * @param string $placeholder The placeholder.
 * @param string $extra       Extra attributes for the field, already escaped (for example ' autofocus').
 */
function insightweb_secret_input( string $name, string $id, string $label, string $placeholder = '', string $extra = '' ): string {
	$show = __( 'Show key', 'insightweb' );
	$hide = __( 'Hide key', 'insightweb' );
	return '<span class="insightweb-secret"><input type="password" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" class="insightweb-key-input"'
		. ( '' !== $label ? ' aria-label="' . esc_attr( $label ) . '"' : '' )
		. ( '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' )
		. ' autocomplete="new-password"' . $extra . '>'
		. '<button type="button" class="insightweb-secret__toggle" hidden aria-controls="' . esc_attr( $id ) . '" aria-pressed="false" aria-label="' . esc_attr( $show ) . '" data-show-label="' . esc_attr( $show ) . '" data-hide-label="' . esc_attr( $hide ) . '">'
		. insightweb_icon( 'view' ) . insightweb_icon( 'eye-off' ) . '</button></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here.
}

/**
 * The one id of a service. The connections use gsc, ga4, psi and rankmath; the long names (search-console, analytics,
 * pagespeed, rank-math and a few more) are the same services, so every lookup (bundled icon, cached logo, domain, import
 * link) goes through this first and one id works everywhere.
 *
 * @param string $id Any id of a service.
 */
function insightweb_service_canon( string $id ): string {
	$id    = strtolower( trim( $id ) );
	$alias = array(
		'search-console' => 'gsc', 'google-search-console' => 'gsc', 'sitekit-gsc' => 'gsc',
		'analytics' => 'ga4', 'google-analytics' => 'ga4', 'analytics-4' => 'ga4',
		'pagespeed' => 'psi', 'pagespeed-insights' => 'psi',
		'rank-math' => 'rankmath',
		'bing-webmaster' => 'bing', 'microsoft-clarity' => 'clarity',
		'site-kit' => 'sitekit', 'google-alerts' => 'alerts',
	);
	return $alias[ $id ] ?? $id;
}

/** Canonical service id => file of assets/admin/icons already shipped. */
function insightweb_brand_files(): array {
	return array(
		'gsc' => 'search-console', 'ga4' => 'analytics', 'psi' => 'pagespeed', 'rankmath' => 'rank-math', 'rankweb' => 'rankweb', 'sitekit' => 'site-kit',
		'bing' => 'bing', 'clarity' => 'clarity', 'adsense' => 'adsense', 'ahrefs' => 'ahrefs', 'semrush' => 'semrush', 'seranking' => 'seranking', 'supermetrics' => 'supermetrics', 'alerts' => 'alerts', 'ai' => 'ai',
		'trends_rss' => 'trends-rss', 'trends-rss' => 'trends-rss', 'serpapi' => 'serpapi', 'brightdata' => 'brightdata', 'glimpse' => 'glimpse',
		'google-ads' => 'google-ads', 'microsoft-ads' => 'microsoft-ads', 'contextdev' => 'contextdev', 'amplitude' => 'amplitude', 'hotjar' => 'hotjar',
		'meta' => 'meta', 'custom-meta' => 'meta', 'pinterest' => 'pinterest', 'custom-pinterest' => 'pinterest',
		'openai' => 'openai', 'openai-ads' => 'openai', 'custom-openai' => 'openai', 'custom-openai-conversion' => 'openai',
		'openseo' => 'openseo', 'custom-openseo' => 'openseo',
		'treg' => 'treg', 'custom-treg' => 'treg',
		'cloro' => 'cloro', 'cloro-dev' => 'cloro', 'custom-cloro-dev' => 'cloro',
		'openserp' => 'open-serp', 'open-serp' => 'open-serp', 'custom-open-serp' => 'open-serp',
		'scrapingdog' => 'scrap', 'scrap' => 'scrap', 'custom-scrap' => 'scrap',
		'openrush' => 'open-rush', 'open-rush' => 'open-rush', 'custom-open-rush' => 'open-rush',
	);
}

// Icon order: (1) a file already shipped in assets/admin/icons, (2) a logo fetched when the integration was saved (option
// insightweb_brand_logos: service id => attachment id), (3) the Default icon (key.svg, the one the custom-integration form calls "Default icon"):
// never a letter tile (owner rule, 19 Dec 2026). Runs before a site's own filter, which can still replace any of them.
add_filter(
	'insightweb_brand_icon',
	function ( $markup, $slug, $kind ) {
		$slug = insightweb_service_canon( (string) $slug );
		$file = insightweb_brand_files()[ $slug ] ?? '';
		$url  = '' !== $file && file_exists( INSIGHTWEB_DIR . 'assets/admin/icons/' . $file . '.svg' ) ? plugins_url( 'assets/admin/icons/' . $file . '.svg', INSIGHTWEB_DIR . 'insightweb.php' ) : '';
		if ( '' === $url ) {
			$logs = (array) get_option( 'insightweb_brand_logos', array() );
			$id   = (int) ( $logs[ $slug ] ?? 0 );
			$url  = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		}
		if ( '' === $url ) {
			if ( '' === $slug || false !== strpos( (string) $markup, '<img' ) ) {
				return $markup; // no brand named, or the caller passed its own image: leave it
			}
			$url = plugins_url( 'assets/admin/icons/key.svg', INSIGHTWEB_DIR . 'insightweb.php' );
		}
		return '<img src="' . esc_url( $url ) . '" alt="" width="20" height="20" loading="lazy" decoding="async">';
	},
	5,
	3
);

/* ---------- Settings sections ---------- */

/** The icon of a Settings section by its title. */
function insightweb_section_icon( string $title ): string {
	$map = array(
		'Schedule' => 'calendar', 'Schedule and run now' => 'calendar', 'Keyword map seed' => 'database', 'Action list' => 'play', 'Imports' => 'upload',
		'Connections' => 'plug', 'Service Credentials' => 'key', 'Visitor counting' => 'users', '404 and search log' => 'clipboard', 'Record site changes' => 'calendar',
		'Delete Search Insights data' => 'delete', 'Monthly snapshot' => 'download', 'Search report by email' => 'mail',
		'Seeds for keyword tools' => 'tag', 'Bing searches' => 'search', 'News (GDELT)' => 'newspaper',
		'Search Console Page indexing' => 'checklist',
	);
	return $map[ $title ] ?? 'settings';
}

/** The Settings groups, shown as tabs: slug => [ label, section titles ]. A section appears in exactly one group. Pure. */
function insightweb_settings_groups(): array {
	// Row titles as the rows print them (translated), so a translated admin puts each row in its own group.
	return array(
		'connections' => array( __( 'Connections', 'insightweb' ), array( __( 'Connections', 'insightweb' ), __( 'Other keys', 'insightweb' ) ) ),
		'schedule'    => array( __( 'Schedule', 'insightweb' ), array( __( 'Schedule and run now', 'insightweb' ), __( 'Keyword map seed', 'insightweb' ) ) ),
		'numbers'     => array( __( 'Numbers', 'insightweb' ), array( __( 'Numbers', 'insightweb' ), __( 'News (GDELT)', 'insightweb' ), __( 'Bing searches', 'insightweb' ), __( 'Search Console Page indexing', 'insightweb' ) ) ),
		'import'      => array( __( 'Import', 'insightweb' ), array( __( 'Import', 'insightweb' ), __( 'Seeds for keyword tools', 'insightweb' ) ) ),
		'reports'     => array( __( 'Reports and counting', 'insightweb' ), array( __( 'Monthly snapshot', 'insightweb' ), __( 'Search report by email', 'insightweb' ), __( 'Visitor counting', 'insightweb' ), __( '404 and search log', 'insightweb' ), __( 'Record site changes', 'insightweb' ) ) ),
		'types'       => array( __( 'Content types', 'insightweb' ), array( __( 'Content types', 'insightweb' ) ) ),
		'data'        => array( __( 'Data', 'insightweb' ), array( __( 'Keeping data', 'insightweb' ), __( 'Uninstall backups', 'insightweb' ), __( 'Delete Search Insights data', 'insightweb' ) ) ),
	);
}

/** The group a section title belongs to (Connections when it is in none). Pure. */
function insightweb_settings_group_of( string $title ): string {
	foreach ( insightweb_settings_groups() as $slug => $g ) {
		if ( in_array( $title, $g[1], true ) ) {
			return (string) $slug;
		}
	}
	return 'connections';
}

/** The group on show: ?section=, else the one the redirect that brought you here implies, else Connections. */
function insightweb_settings_section(): string {
	$groups = insightweb_settings_groups();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which group to show only.
	$want = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
	if ( isset( $groups[ $want ] ) ) {
		return $want;
	}
	$saved = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : '';
	if ( in_array( $saved, array( 'keys', 'conn' ), true ) ) {
		return 'connections';
	}
	$by_saved = array(
		'keep'    => 'data',
		'backups' => 'data',
		'worker'  => 'numbers',
		'roles'   => 'types',
	);
	if ( isset( $by_saved[ $saved ] ) ) {
		return $by_saved[ $saved ];
	}
	foreach ( array( 'kind' => 'import', 'seeds' => 'import', 'ran' => 'schedule', 'saved' => 'numbers', 'bingkw' => 'numbers', 'report' => 'reports', 'vis' => 'reports', 'keep' => 'data' ) as $arg => $group ) {
		if ( isset( $_GET[ $arg ] ) ) {
			return $group;
		}
	}
	// phpcs:enable
	return 'connections';
}

/**
 * The sub-tabs of a screen: the views of one tab (Settings groups, Pages and AI search). One component, one look, so a view switch is never a plain
 * link with a bar beside it. Each item is a real link (it changes the address, so it works without script and can be bookmarked); the open one carries
 * aria-current. The row sits a level above the filter pills (which rows) that may follow it: a rule under it and room before the next level.
 * The script scrolls the open one into view at phone width (insightweb-screen.js).
 *
 * @param string $label Names the group for assistive technology, such as "Settings groups".
 * @param array  $items Each: array( text, address, open ). Text is escaped here; the address is escaped here.
 */
function insightweb_subtabs_html( string $label, array $items ): string {
	$out = '<div class="insightweb-pills insightweb-subtabs" role="group" aria-label="' . esc_attr( $label ) . '">';
	foreach ( $items as $it ) {
		$out .= '<a class="insightweb-pill insightweb-pill--choice' . ( $it[2] ? ' is-on' : '' ) . '" href="' . esc_url( $it[1] ) . '"' . ( $it[2] ? ' aria-current="true"' : '' ) . '>' . esc_html( $it[0] ) . '</a>';
	}
	return $out . '</div>';
}

/** The Settings group tabs as sub-tabs (links). */
function insightweb_settings_tabs_html( string $current ): string {
	$items = array();
	foreach ( insightweb_settings_groups() as $slug => $g ) {
		$items[] = array( $g[0], add_query_arg( 'section', $slug, insightweb_si_url( 'settings' ) ), (string) $slug === $current );
	}
	return insightweb_subtabs_html( __( 'Settings groups', 'insightweb' ), $items );
}

/**
 * Turn the rows of the Settings table ("label | content") into stacked sections: a real h2, then the content at full
 * width. Depth-aware, so a table inside a row stays where it is.
 *
 * @param string $html The table, from <table class="form-table"> to </table>.
 * @return string
 */
function insightweb_settings_sections( string $html, string $only = '' ): string {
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
			if ( '' === $only || insightweb_settings_group_of( $title ) === $only ) {
				$out .= '<section class="insightweb-section"' . ( '' !== $c[1] ? ' id="' . esc_attr( $c[1] ) . '"' : '' ) . '>' . insightweb_h( 2, $title, insightweb_section_icon( $title ) ) . '<div class="insightweb-section__body">' . $c[3] . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the section body is already escaped HTML.
			}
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

/** The brand chip for a service whose own icon file is known (a URL of this plugin or this site): a fetched logo shows when there is no shipped file. */
function insightweb_brand_chip_img( string $slug, string $name, string $icon_url ): string {
	$img = '' !== $icon_url ? '<img src="' . esc_url( $icon_url ) . '" alt="" width="20" height="20" loading="lazy" decoding="async">' : '';
	return '<span class="insightweb-brand" aria-hidden="true">' . insightweb_brand_icon( $slug, 'source', $img, $name ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cleaned inside insightweb_brand_icon().
}

/**
 * A source named in a table: its logo chip when the plugin ships one (the full name is the tooltip and the screen-reader text),
 * else a short text chip (the full name is the tooltip). No remote request. $key is a source key or a service id.
 *
 * @param string $key  Source key.
 * @param string $full Full display name.
 */
function insightweb_source_mark( string $key, string $full ): string {
	$short = array( 'trends_rss' => 'Trends', 'trends_related' => 'Trends', 'trends_interest' => 'Trends', 'wikipedia' => 'Wikipedia', 'gdelt' => 'GDELT', 'autocomplete' => 'Autocomplete', 'ubersuggest' => 'Ubersuggest', 'vidiq' => 'vidIQ', 'openseo' => 'OpenSEO', 'paste_x' => 'X', 'paste_gnews' => 'Google News', 'paste_instagram' => 'Instagram', 'paste_facebook' => 'Facebook', 'paste_other' => 'Other', 'serpapi' => 'SerpApi', 'semrush' => 'Semrush' );
	$brand = insightweb_source_brands()[ $key ] ?? null;
	if ( null !== $brand && 'monogram' !== insightweb_logo_source( $brand[0] ) ) {
		// A logo is stored (or shipped): the logo alone, 20 px, with the full name as tooltip and accessible text.
		return '<span class="insightweb-source" title="' . esc_attr( $full ) . '">' . insightweb_brand_icon( $brand[0], 'source', '', $full ) . '<span class="screen-reader-text">' . esc_html( $full ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the icon is escaped where built.
	}
	// No logo yet, or none is known: the short name as text.
	return '<span class="insightweb-pill insightweb-pill--tag" title="' . esc_attr( $full ) . '">' . esc_html( $short[ $key ] ?? $full ) . '</span>';
}

/**
 * The brand behind each Rising source: [ service id the logo is kept under, the site the favicon is asked from ]. Sources of one
 * brand share a logo; the tooltip says which source it was. Pure. The logo is fetched by the icon job, server side, from that site only.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function insightweb_source_brands(): array {
	return array(
		'trends_rss'      => array( 'google', 'google.com' ), // Trends' own icon is on another domain (gstatic), so it shares Google's.
		'trends_related'  => array( 'google', 'google.com' ),
		'trends_interest' => array( 'google', 'google.com' ),
		'autocomplete'    => array( 'google', 'google.com' ),
		'wikipedia'       => array( 'wikipedia', 'wikipedia.org' ),
		'gdelt'           => array( 'gdelt', 'gdeltproject.org' ),
		'vidiq'           => array( 'vidiq', 'vidiq.com' ),
		'ubersuggest'     => array( 'ubersuggest', 'ubersuggest.com' ),
		'openseo'         => array( 'openseo', 'openseo.so' ),
		'paste_x'         => array( 'x', 'x.com' ),
		'paste_instagram' => array( 'instagram', 'instagram.com' ),
		'paste_facebook'  => array( 'facebook', 'facebook.com' ),
		'paste_gnews'     => array( 'google-news', 'news.google.com' ),
		'serpapi'         => array( 'serpapi', 'serpapi.com' ),
		'semrush'         => array( 'semrush', 'semrush.com' ), // Bundled icon: no fetch needed.
	);
}

/**
 * A cell value that is "None" or "–" with its sentence as a tooltip, and the sentence shown in muted text only on hover or focus
 * (it stays in the accessible name). The sentence is the same on every such row, so it is not printed on each one.
 *
 * @param string $value    Escaped value (a link, or "None" / "–").
 * @param string $sentence The sentence, plain text.
 */
function insightweb_why( string $value, string $sentence ): string {
	if ( '' === $sentence ) {
		return $value;
	}
	return '<span class="insightweb-why" tabindex="0" title="' . esc_attr( $sentence ) . '">' . $value . '<span class="insightweb-why__text">' . esc_html( $sentence ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $value is escaped by the caller.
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
		} elseif ( false === strpos( $markup, 'update-nag' ) ) {
			// A warning, an error or information stays until the reader closes it: the close button removes the notice (insightweb-ui.js). WordPress's own update notice is not ours to change.
			$close = '<button type="button" class="insightweb-notice__x" data-insightweb-dismiss aria-label="' . esc_attr__( 'Dismiss this message', 'insightweb' ) . '"><span aria-hidden="true">&times;</span></button>';
			$pos   = strpos( $markup, '>' );
			if ( false !== $pos ) {
				$markup = substr( $markup, 0, $pos + 1 ) . $close . substr( $markup, $pos + 1 );
			}
		}
		return $markup;
	},
	10,
	3
);
