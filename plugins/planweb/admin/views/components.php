<?php
/**
 * PlanWeb's screen components: the page header and tabs, icon labels, buttons, pills, states, form fields, entry marks and
 * brand chips. One definition each; every PlanWeb screen prints these instead of its own markup. The classes (planweb-*)
 * and the tokens live in assets/admin.css (generated from tools/build/vanilla-css/admin.css.tpl). The same set as
 * InsightWeb's insightweb-ui.php, under PlanWeb's prefix. PlanWeb stands alone: nothing here reads another plugin.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Icon and text for a button, link or heading. The text is escaped here. */
function planweb_label( string $icon, string $text ): string {
	return planweb_icon( $icon ) . ' ' . esc_html( $text );
}

/**
 * A real heading with an icon before it. $level 2 to 4.
 *
 * @param int    $level Heading level.
 * @param string $text  Title (plain text).
 * @param string $icon  Icon name ('' for none).
 * @param string $id    Optional id (an anchor).
 */
function planweb_h( int $level, string $text, string $icon = '', string $id = '' ): string {
	$level = max( 2, min( 4, $level ) );
	return '<h' . $level . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . ( '' !== $icon ? planweb_icon( $icon ) . ' ' : '' ) . esc_html( $text ) . '</h' . $level . '>';
}

/** The icon each status word carries. */
function planweb_state_icon( string $state ): string {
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
 * @param string $state success, error, warning, info, neutral.
 * @param string $text  The state in words.
 * @param string $icon  Icon name; default by state.
 * @param string $size  '' or sm.
 */
function planweb_pill( string $state, string $text, string $icon = '', string $size = '' ): string {
	$tone = in_array( $state, array( 'success', 'error', 'warning', 'info', 'neutral' ), true ) ? $state : 'neutral';
	return '<span class="planweb-status planweb-status--' . $tone . ( 'sm' === $size ? ' planweb-status--sm' : '' ) . '">' . planweb_icon( '' !== $icon ? $icon : planweb_state_icon( $tone ) ) . ' ' . esc_html( $text ) . '</span>';
}

/** A count pill. */
function planweb_count_pill( int $n ): string {
	return '<span class="planweb-pill planweb-pill--count">' . esc_html( number_format_i18n( $n ) ) . '</span>';
}

/**
 * A button, or a link drawn as one, with an icon. A real <button> for actions, an <a> only when href is given.
 *
 * @param string $label Visible text.
 * @param string $icon  Icon name.
 * @param array  $a     href, type, name, value, variant (primary|ghost|danger|link), size (sm|lg), class, attrs (escaped string), aria_label.
 */
function planweb_btn( string $label, string $icon, array $a = array() ): string {
	$cls  = 'planweb-btn' . ( ! empty( $a['variant'] ) ? ' planweb-btn--' . $a['variant'] : '' ) . ( ! empty( $a['size'] ) ? ' planweb-btn--' . $a['size'] : '' ) . ( ! empty( $a['class'] ) ? ' ' . $a['class'] : '' );
	$attr = ( ! empty( $a['aria_label'] ) ? ' aria-label="' . esc_attr( $a['aria_label'] ) . '"' : '' ) . ( $a['attrs'] ?? '' );
	$in   = ( '' !== $icon ? planweb_icon( $icon ) : '' ) . '<span>' . esc_html( $label ) . '</span>';
	if ( ! empty( $a['href'] ) ) {
		return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $a['href'] ) . '"' . $attr . '>' . $in . '</a>';
	}
	return '<button type="' . esc_attr( $a['type'] ?? 'button' ) . '" class="' . esc_attr( $cls ) . '"' . ( ! empty( $a['name'] ) ? ' name="' . esc_attr( $a['name'] ) . '"' : '' ) . ( isset( $a['value'] ) ? ' value="' . esc_attr( (string) $a['value'] ) . '"' : '' ) . $attr . '>' . $in . '</button>';
}

/** A submit button with an icon (replaces submit_button() and ad-hoc buttons on PlanWeb's screens). */
function planweb_submit( string $label, string $icon, string $variant = '', string $name = 'submit', string $attrs = '' ): string {
	return planweb_btn(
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
function planweb_ibtn( string $icon, string $label, array $a = array() ): string {
	$cls  = 'planweb-ibtn' . ( ! empty( $a['variant'] ) ? ' planweb-ibtn--' . $a['variant'] : '' ) . ( ! empty( $a['size'] ) ? ' planweb-ibtn--' . $a['size'] : '' );
	$attr = ' aria-label="' . esc_attr( $label ) . '" data-tip="' . esc_attr( $label ) . '"' . ( $a['attrs'] ?? '' );
	if ( ! empty( $a['href'] ) ) {
		return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $a['href'] ) . '"' . $attr . '>' . planweb_icon( $icon ) . '</a>';
	}
	return '<button type="' . esc_attr( $a['type'] ?? 'button' ) . '" class="' . esc_attr( $cls ) . '"' . ( ! empty( $a['name'] ) ? ' name="' . esc_attr( $a['name'] ) . '"' : '' ) . ( isset( $a['value'] ) ? ' value="' . esc_attr( (string) $a['value'] ) . '"' : '' ) . $attr . '>' . planweb_icon( $icon ) . '</button>';
}

/**
 * The one empty / error / offline pattern.
 *
 * @param string $variant empty, loading, error, offline, denied, disconnected, partial.
 * @param string $title   What the state is, one short line.
 * @param string $text    What happened and what to do (plain language, no apology).
 * @param string $actions Escaped button markup ('' for none).
 */
function planweb_state( string $variant, string $title, string $text = '', string $actions = '' ): string {
	$icons = array(
		'empty'        => 'inbox',
		'loading'      => 'loading',
		'error'        => 'error',
		'offline'      => 'wifi-off',
		'denied'       => 'lock',
		'disconnected' => 'unplug',
		'partial'      => 'warning',
	);
	$out   = '<div class="planweb-state planweb-state--' . esc_attr( $variant ) . '"' . ( 'error' === $variant ? ' role="alert"' : '' ) . ( 'loading' === $variant ? ' aria-busy="true"' : '' ) . '>';
	$out  .= '<p class="planweb-state__head">' . planweb_icon( $icons[ $variant ] ?? 'info' ) . '<span>' . esc_html( $title ) . '</span></p>';
	if ( '' !== $text ) {
		$out .= '<p class="planweb-state__text">' . esc_html( $text ) . '</p>';
	}
	if ( 'loading' === $variant ) {
		$out .= '<span class="planweb-skel planweb-skel--w3"></span><span class="planweb-skel planweb-skel--w2"></span><span class="planweb-skel planweb-skel--w1"></span>';
	}
	if ( '' !== $actions ) {
		$out .= '<div class="planweb-state__actions">' . $actions . '</div>';
	}
	return $out . '</div>';
}

/** A card of one figure: label with icon, value, optional extra markup. */
function planweb_kpi( string $label, string $icon, string $value, string $extra = '' ): string {
	return '<div class="planweb-kpi"><span class="planweb-kpi__label">' . planweb_icon( $icon ) . '<span>' . esc_html( $label ) . '</span></span><strong class="planweb-kpi__value">' . esc_html( $value ) . '</strong>' . $extra . '</div>';
}

/**
 * One form row in the label/field layout (label left, control and hint right).
 *
 * @param string $id      The control's id ('' for a group: the label is then plain text).
 * @param string $label   Label text.
 * @param string $control Control markup, already escaped.
 * @param string $hint    Hint text (plain, escaped here).
 */
function planweb_field( string $id, string $label, string $control, string $hint = '' ): string {
	$l = '' !== $id ? '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' : '<span class="planweb-label">' . esc_html( $label ) . '</span>';
	return '<div class="planweb-field">' . $l . '<div class="planweb-field__body">' . $control . ( '' !== $hint ? '<span class="planweb-hint">' . esc_html( $hint ) . '</span>' : '' ) . '</div></div>';
}

/* ---------- Entry marks ---------- */

/** Icon for each entry Type (a shape in the pill, so a type is never told by colour). */
function planweb_type_icon( string $type ): string {
	return array(
		'content'  => 'file-text',
		'social'   => 'users',
		'email'    => 'mail',
		'campaign' => 'zap',
		'reminder' => 'bell',
		'site'     => 'globe',
	)[ $type ] ?? 'tag';
}

/**
 * The Type as a pill: icon and word.
 *
 * @param string $type Type slug.
 * @param string $text Label.
 */
function planweb_type_pill( string $type, string $text ): string {
	return '<span class="planweb-pill planweb-pill--tag planweb-type planweb-type--' . esc_attr( $type ) . '">' . planweb_icon( planweb_type_icon( $type ) ) . ' ' . esc_html( $text ) . '</span>';
}

/**
 * Tone and icon of each Status, as a status pill: idea and draft neutral, approved information, due a warning, sent and done success,
 * missed (a site item that did not go out) an error.
 *
 * @param string $status Status slug.
 * @param string $text   Label.
 */
function planweb_status_pill( string $status, string $text ): string {
	$map = array(
		'idea'      => array( 'neutral', 'sparkles' ),
		'draft'     => array( 'neutral', 'pen-line' ),
		'approved'  => array( 'info', 'check' ),
		'due'       => array( 'warning', 'clock' ),
		'overdue'   => array( 'error', 'alert-circle' ),
		'sent'      => array( 'success', 'success' ),
		'done'      => array( 'success', 'check' ),
		'published' => array( 'success', 'success' ),
		'scheduled' => array( 'info', 'calendar' ),
		'sending'   => array( 'info', 'loading' ),
		'paused'    => array( 'neutral', 'pause' ),
		'missed'    => array( 'error', 'error' ),
	);
	$m   = $map[ $status ] ?? array( 'neutral', 'minus' );
	return planweb_pill( $m[0], $text, $m[1], 'sm' );
}

/* ---------- Header and tabs ---------- */

/** The icon of each tab. */
function planweb_tab_icon( string $key ): string {
	return array(
		'dashboard' => 'dashboard',
		'entries'   => 'list',
		'skills'    => 'file-text',
		'settings'  => 'settings',
		'calendar'  => 'calendar',
		'more'      => 'sparkles',
	)[ $key ] ?? 'dot';
}

/**
 * The meta line under the plugin name: the screen, what is coming up, the calendar feed and the version, in small muted text.
 *
 * @param string $screen Name of the open screen.
 * @return string HTML.
 */
function planweb_head_meta( string $screen ): string {
	$parts  = array( '<span>' . esc_html( $screen ) . '</span>' );
	$counts = defined( 'PLANWEB_COUNTS' ) ? get_transient( PLANWEB_COUNTS ) : false; // the stored counts: nothing is counted while a screen loads
	if ( is_array( $counts ) && ( $counts['day'] ?? '' ) === wp_date( 'Y-m-d' ) ) {
		$week = (int) ( $counts['ahead'][7]['total'] ?? 0 );
		/* translators: %s: number of entries in the next 7 days. */
		$parts[] = '<span>' . planweb_icon( 'calendar' ) . ' ' . esc_html( sprintf( _n( '%s entry in the next 7 days', '%s entries in the next 7 days', $week, 'planweb' ), number_format_i18n( $week ) ) ) . '</span>';
	}
	if ( function_exists( 'planweb_feed_key' ) ) {
		$parts[] = '<span>' . planweb_icon( 'rss' ) . ' ' . esc_html( '' !== planweb_feed_key() ? __( 'Calendar feed on', 'planweb' ) : __( 'Calendar feed off', 'planweb' ) ) . '</span>';
	}
	if ( defined( 'PLANWEB_VERSION' ) ) {
		$parts[] = '<span>v' . esc_html( PLANWEB_VERSION ) . '</span>';
	}
	return implode( '', $parts );
}

/**
 * Open a PlanWeb screen: the wrapper, the header (H1 = plugin name, meta line), the one-row tab bar with icons and the end-of-header marker
 * after which WordPress puts its notices. The caller closes the wrapper with planweb_page_close().
 *
 * @param string $screen Slug of the open screen ('dashboard', 'entries', 'settings', 'calendar').
 * @param string $label  Name of the open screen.
 */
function planweb_page_open( string $screen, string $label ): void {
	ob_start();
	echo '<div class="wrap planweb">';
	echo '<header class="planweb-head"><h1 class="planweb-head__title">' . esc_html__( 'PlanWeb', 'planweb' ) . '</h1><p class="planweb-head__meta">' . planweb_head_meta( $label ) . '</p></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	echo '<nav class="nav-tab-wrapper planweb-tabs" aria-label="' . esc_attr__( 'PlanWeb tabs', 'planweb' ) . '">';
	foreach ( planweb_ui_tabs( $screen ) as $t ) {
		$cur = ! empty( $t['current'] );
		echo '<a class="nav-tab' . ( $cur ? ' nav-tab-active' : '' ) . '"' . ( $cur ? ' aria-current="page"' : '' ) . ' href="' . esc_url( (string) $t['url'] ) . '">' . planweb_label( planweb_tab_icon( (string) $t['slug'] ), (string) $t['label'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</nav><hr class="wp-header-end">';
}

/** Close the screen: the wrapper, with every table in a scroll region and every heading and notice with its icon. */
function planweb_page_close(): void {
	echo '</div>';
	echo planweb_wrap_tables( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escapes its own output.
}

/** The icon for a heading by what its text is about. */
function planweb_heading_icon( string $text ): string {
	$t   = strtolower( $text );
	$map = array(
		'coming up' => 'calendar', 'entries' => 'list', 'entry' => 'pen-line', 'add' => 'add', 'edit' => 'pen-line', 'feed' => 'rss', 'import' => 'import',
		'job' => 'clock', 'schedule' => 'clock', 'delete' => 'trash', 'data' => 'database', 'logo' => 'image', 'month' => 'calendar', 'week' => 'calendar',
		'timeline' => 'history', 'filter' => 'filter',
	);
	foreach ( $map as $k => $icon ) {
		if ( false !== strpos( $t, $k ) ) {
			return $icon;
		}
	}
	return 'list';
}

/**
 * Wrap every data table in a scroll region (keyboard reachable), so a wide table scrolls inside the page; put an icon before each plain
 * h2 to h4 that has none; and put the status icon in front of a hand-written notice.
 *
 * @param string $html Screen markup.
 */
function planweb_wrap_tables( string $html ): string {
	$html = (string) preg_replace_callback(
		'#<h([234])( id="[^"]*")?>(?!<svg)(.*?)</h\1>#s',
		function ( $m ) {
			return '<h' . $m[1] . $m[2] . '>' . planweb_icon( planweb_heading_icon( html_entity_decode( wp_strip_all_tags( $m[3] ), ENT_QUOTES ) ) ) . ' ' . $m[3] . '</h' . $m[1] . '>';
		},
		$html
	);
	$html = (string) preg_replace_callback(
		'#(<div class="notice notice-(success|error|warning|info)[^"]*"[^>]*>\s*<p>)(?!\s*<svg)#',
		function ( $m ) {
			return $m[1] . planweb_icon( planweb_state_icon( $m[2] ) ) . ' ';
		},
		$html
	);
	return (string) preg_replace_callback(
		'#<table\b[^>]*>.*?</table>#s',
		function ( $m ) {
			if ( false !== strpos( $m[0], 'role="presentation"' ) || false !== strpos( $m[0], 'planweb-sr' ) ) {
				return $m[0]; // a form layout or a screen-reader table, not data
			}
			return '<div class="planweb-table-wrap" tabindex="0" role="region" aria-label="' . esc_attr__( 'Table (scrolls sideways)', 'planweb' ) . '">' . $m[0] . '</div>';
		},
		$html
	);
}

// Notices on PlanWeb's own screens: the status icon in front of the text, and a result message ("Saved") becomes a toast.
// Warnings, errors and information stay as inline notices.
add_filter(
	'wp_admin_notice_markup',
	function ( $markup, $message, $args ) {
		if ( ! function_exists( 'planweb_is_own_screen' ) || ! planweb_is_own_screen() ) {
			return $markup;
		}
		$type = (string) ( $args['type'] ?? '' );
		if ( ! in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) || false !== strpos( $markup, 'planweb-ico' ) ) {
			return $markup;
		}
		$markup = (string) preg_replace( '#<p>#', '<p>' . planweb_icon( planweb_state_icon( $type ) ) . ' ', $markup, 1 );
		if ( 'success' === $type ) {
			$markup = (string) preg_replace( '#^<div#', '<div data-planweb-toast="success"', $markup, 1 );
		}
		return $markup;
	},
	10,
	3
);

/* ---------- Brand chips for channels ---------- */

/**
 * The chip for a channel: the owner's logo from the Media Library when there is one, else a monogram. PlanWeb bundles no third-party logos.
 *
 * @param string $slug Channel slug.
 * @param string $name Display name.
 */
function planweb_brand_chip( string $slug, string $name = '' ): string {
	return '<span class="planweb-brand planweb-brand--sm" aria-hidden="true">' . planweb_brand_icon( $slug, 'source', '', '' !== $name ? $name : $slug ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cleaned inside planweb_brand_icon().
}

// Logo order: (1) one the owner chose in the Media Library (option planweb_brand_logos: channel slug => attachment id), (2) the monogram the
// caller passes. A site's own filter runs after this one. Nothing is fetched from any service.
add_filter(
	'planweb_brand_icon',
	function ( $markup, $slug ) {
		$logos = (array) get_option( 'planweb_brand_logos', array() );
		$id    = (int) ( $logos[ (string) $slug ] ?? 0 );
		$url   = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		return '' !== $url ? '<img src="' . esc_url( $url ) . '" alt="" width="20" height="20" loading="lazy" decoding="async">' : $markup;
	},
	5,
	2
);
