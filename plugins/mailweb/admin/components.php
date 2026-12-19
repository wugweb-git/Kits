<?php
/**
 * MailWeb's screen components: the page header and footer line, icon labels, buttons, pills, states, rows, the table toolbar and brand marks.
 * One definition each; every screen prints these instead of its own markup. The classes (mailweb-*) and tokens live in
 * assets/admin.css (generated from tools/build/vanilla-css/admin.css.tpl).
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Icon and text for a button, link or heading. The text is escaped here. */
function mailweb_label( string $icon, string $text ): string {
	return mailweb_icon( $icon ) . ' ' . esc_html( $text );
}

/**
 * A real heading with an icon before it. $level 2 to 4.
 *
 * @param int    $level Heading level.
 * @param string $text  Title (plain text).
 * @param string $icon  Icon name ('' for none).
 */
function mailweb_h( int $level, string $text, string $icon = '' ): string {
	$level = max( 2, min( 4, $level ) );
	return '<h' . $level . '>' . ( '' !== $icon ? mailweb_icon( $icon ) . ' ' : '' ) . esc_html( $text ) . '</h' . $level . '>';
}

/** The icon each status word carries. */
function mailweb_state_icon( string $state ): string {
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
function mailweb_pill( string $state, string $text, string $icon = '', string $size = '' ): string {
	$tone = 'running' === $state ? 'info' : $state;
	$tone = in_array( $tone, array( 'success', 'error', 'warning', 'info', 'neutral' ), true ) ? $tone : 'neutral';
	return '<span class="mailweb-status mailweb-status--' . $tone . ( 'sm' === $size ? ' mailweb-status--sm' : '' ) . '">' . mailweb_icon( '' !== $icon ? $icon : mailweb_state_icon( $state ) ) . ' ' . esc_html( $text ) . '</span>';
}

/** A count pill. */
function mailweb_count_pill( int $n ): string {
	return '<span class="mailweb-pill mailweb-pill--count">' . esc_html( number_format_i18n( $n ) ) . '</span>';
}

/**
 * A button or link as a button, with an icon. Real <button> for actions, <a> only when href is given.
 *
 * @param string $label Visible text.
 * @param string $icon  Icon name.
 * @param array  $a     href, type, name, value, variant (primary|ghost|danger|link), size (sm|lg), class, attrs (escaped string), aria_label.
 */
function mailweb_btn( string $label, string $icon, array $a = array() ): string {
	$cls  = 'mailweb-btn' . ( ! empty( $a['variant'] ) ? ' mailweb-btn--' . $a['variant'] : '' ) . ( ! empty( $a['size'] ) ? ' mailweb-btn--' . $a['size'] : '' ) . ( ! empty( $a['class'] ) ? ' ' . $a['class'] : '' );
	$attr = ( ! empty( $a['aria_label'] ) ? ' aria-label="' . esc_attr( $a['aria_label'] ) . '"' : '' ) . ( $a['attrs'] ?? '' );
	$in   = ( '' !== $icon ? mailweb_icon( $icon ) : '' ) . '<span>' . esc_html( $label ) . '</span>';
	if ( ! empty( $a['href'] ) ) {
		return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $a['href'] ) . '"' . $attr . '>' . $in . '</a>';
	}
	return '<button type="' . esc_attr( $a['type'] ?? 'button' ) . '" class="' . esc_attr( $cls ) . '"' . ( ! empty( $a['name'] ) ? ' name="' . esc_attr( $a['name'] ) . '"' : '' ) . ( isset( $a['value'] ) ? ' value="' . esc_attr( (string) $a['value'] ) . '"' : '' ) . $attr . '>' . $in . '</button>';
}

/** A submit button with an icon (replaces submit_button() on MailWeb's screens). */
function mailweb_submit( string $label, string $icon, string $variant = '', string $name = 'submit', string $attrs = '' ): string {
	return mailweb_btn(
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
function mailweb_ibtn( string $icon, string $label, array $a = array() ): string {
	$cls  = 'mailweb-ibtn' . ( ! empty( $a['variant'] ) ? ' mailweb-ibtn--' . $a['variant'] : '' ) . ( ! empty( $a['size'] ) ? ' mailweb-ibtn--' . $a['size'] : '' );
	$attr = ' aria-label="' . esc_attr( $label ) . '" data-tip="' . esc_attr( $label ) . '"' . ( $a['attrs'] ?? '' );
	if ( ! empty( $a['href'] ) ) {
		return '<a class="' . $cls . '" href="' . esc_url( $a['href'] ) . '"' . $attr . '>' . mailweb_icon( $icon ) . '</a>';
	}
	return '<button type="' . esc_attr( $a['type'] ?? 'button' ) . '" class="' . $cls . '"' . ( ! empty( $a['name'] ) ? ' name="' . esc_attr( $a['name'] ) . '"' : '' ) . ( isset( $a['value'] ) ? ' value="' . esc_attr( (string) $a['value'] ) . '"' : '' ) . $attr . '>' . mailweb_icon( $icon ) . '</button>';
}

/**
 * The one empty / error / offline pattern.
 *
 * @param string $variant empty, loading, error, offline, denied, disconnected, partial.
 * @param string $title   What the state is, one short line.
 * @param string $text    What happened and what to do (plain language, no apology).
 * @param string $actions Escaped button markup ('' for none).
 */
function mailweb_state( string $variant, string $title, string $text = '', string $actions = '' ): string {
	$icons = array(
		'empty'        => 'inbox',
		'loading'      => 'loading',
		'error'        => 'error',
		'offline'      => 'wifi-off',
		'denied'       => 'lock',
		'disconnected' => 'unplug',
		'partial'      => 'warning',
	);
	$out   = '<div class="mailweb-state mailweb-state--' . esc_attr( $variant ) . '"' . ( 'error' === $variant ? ' role="alert"' : '' ) . ( 'loading' === $variant ? ' aria-busy="true"' : '' ) . '>';
	$out  .= '<p class="mailweb-state__head">' . mailweb_icon( $icons[ $variant ] ?? 'info' ) . '<span>' . esc_html( $title ) . '</span>' . ( 'offline' === $variant ? ' <span class="mailweb-stale">' . esc_html__( 'Stale', 'mailweb' ) . '</span>' : '' ) . '</p>';
	if ( '' !== $text ) {
		$out .= '<p class="mailweb-state__text">' . esc_html( $text ) . '</p>';
	}
	if ( 'loading' === $variant ) {
		$out .= '<span class="mailweb-skel mailweb-skel--w3"></span><span class="mailweb-skel mailweb-skel--w2"></span><span class="mailweb-skel mailweb-skel--w1"></span>';
	}
	if ( '' !== $actions ) {
		$out .= '<div class="mailweb-state__actions">' . $actions . '</div>';
	}
	return $out . '</div>';
}

/** A card of one figure: label with icon, value, optional note (escaped markup). */
function mailweb_kpi( string $label, string $icon, string $value, string $note_html = '' ): string {
	return '<div class="mailweb-kpi"><span class="mailweb-kpi__label">' . mailweb_icon( $icon ) . '<span>' . esc_html( $label ) . '</span></span><strong class="mailweb-kpi__value">' . esc_html( $value ) . '</strong><span class="mailweb-kpi__delta">' . $note_html . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the note is built from escaped parts.
}

/**
 * One compact list row: mark, name with one line of detail, status, actions. Used for mailboxes, providers and logos.
 *
 * @param string $mark    Escaped markup of the mark (a brand chip).
 * @param string $name    Plain text.
 * @param string $desc    Plain text, one line ('' for none).
 * @param string $status  Escaped markup (a pill).
 * @param string $actions Escaped markup (buttons).
 */
function mailweb_row( string $mark, string $name, string $desc, string $status = '', string $actions = '' ): string {
	return '<li class="mailweb-row"><span class="mailweb-row__mark">' . $mark . '</span><div class="mailweb-row__main"><h3 class="mailweb-row__name">' . esc_html( $name ) . '</h3>' . ( '' !== $desc ? '<p class="mailweb-row__desc">' . esc_html( $desc ) . '</p>' : '' ) . '</div><div class="mailweb-row__status">' . $status . '</div><div class="mailweb-row__actions">' . $actions . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part arrives escaped.
}

/** A titled section of a screen: a real h2 with an icon, then the content at full width. */
function mailweb_section( string $title, string $icon, string $body, string $id = '', string $intro = '' ): string {
	return '<section class="mailweb-section"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . mailweb_h( 2, $title, $icon ) . ( '' !== $intro ? '<p class="mailweb-meta">' . esc_html( $intro ) . '</p>' : '' ) . '<div class="mailweb-section__body">' . $body . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the body arrives escaped.
}

/* ---------- Header and tabs ---------- */

/** The icon of each tab. */
function mailweb_tab_icon( string $key ): string {
	return array(
		'inbox'     => 'inbox',
		'dashboard' => 'dashboard',
		'settings'  => 'settings',
		'logs'      => 'history',
		'skills'    => 'file-text',
		'more'      => 'sparkles',
	)[ $key ] ?? 'dot';
}

/**
 * The name of the screen that is open, from the address: used by the header's meta line and the browser tab title.
 *
 * @return string
 */
function mailweb_screen_name(): string {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
	$sub  = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( $_GET['sub'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
	if ( 'mailweb-overview' === $page ) {
		return __( 'Overview', 'mailweb' );
	}
	if ( 'mailweb-settings' === $page ) {
		return 'sending' === $sub ? __( 'Site sending', 'mailweb' ) : ( 'provider' === $sub ? __( 'Mail provider', 'mailweb' ) : __( 'Settings', 'mailweb' ) );
	}
	if ( 'mailweb-logs' === $page ) {
		return __( 'Email Logs', 'mailweb' );
	}
	if ( 'mailweb-skills' === $page ) {
		return __( 'Skills', 'mailweb' );
	}
	if ( 'mailweb-more' === $page ) {
		return __( 'More from Kits', 'mailweb' );
	}
	if ( isset( $_GET['compose'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
		return __( 'New message', 'mailweb' );
	}
	if ( isset( $_GET['uid'] ) || isset( $_GET['item'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
		return __( 'Message', 'mailweb' );
	}
	return __( 'Inbox', 'mailweb' );
}

/**
 * The meta line beside the page title: the open screen when it is not the tab itself (Message, New message, Mail provider,
 * Site sending), the mail provider's state with the mailbox count, and a paused sending, in small muted text. The version is
 * in the footer line (mailweb_foot_html()). Reads saved options only: no mail server is called to draw it.
 *
 * @param string $screen    Name of the open screen.
 * @param string $tab_label The open tab's label (the page title).
 * @return string HTML.
 */
function mailweb_head_meta( string $screen, string $tab_label = '' ): string {
	$parts = array();
	if ( '' !== $screen && $screen !== $tab_label ) {
		$parts[] = '<span>' . esc_html( $screen ) . '</span>';
	}
	if ( function_exists( 'mailweb_provider_state' ) ) {
		$st    = mailweb_provider_state();
		$boxes = count( array_filter( (array) get_option( 'mailweb_box_addresses', array() ), 'is_email' ) );
		if ( $st['configured'] ) {
			/* translators: 1: provider name, 2: number of mailboxes. */
			$parts[] = '<span>' . mailweb_icon( 'plug' ) . ' ' . esc_html( sprintf( _n( '%1$s: %2$d mailbox', '%1$s: %2$d mailboxes', $boxes, 'mailweb' ), $st['label'], $boxes ) ) . '</span>';
		} else {
			$parts[] = '<span>' . mailweb_icon( 'warning' ) . ' ' . esc_html__( 'Not connected', 'mailweb' ) . '</span>';
		}
	}
	if ( function_exists( 'mailweb_paused' ) && mailweb_paused() ) {
		$parts[] = '<span>' . mailweb_icon( 'pause' ) . ' ' . esc_html__( 'Sending paused', 'mailweb' ) . '</span>';
	}
	return implode( '', $parts );
}

/**
 * The header at the top of every MailWeb screen: the open tab's name as the page title, and the meta line beside it.
 *
 * @param string $tab_label The open tab's label, as the page title.
 * @param string $screen    Name of the open screen, for the meta line.
 */
function mailweb_head_html( string $tab_label, string $screen = '' ): string {
	$meta = mailweb_head_meta( $screen, $tab_label );
	return '<header class="mailweb-head"><div class="mailweb-head__row"><h1 class="mailweb-head__title">' . esc_html( $tab_label ) . '</h1>' . ( '' !== $meta ? '<p class="mailweb-head__meta">' . $meta . '</p>' : '' ) . '</div></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the meta line is built from escaped parts.
}

/** The one quiet line at the very bottom of every MailWeb screen: the version (not in the header). */
function mailweb_foot_html(): string {
	if ( ! defined( 'MAILWEB_VERSION' ) ) {
		return '';
	}
	return '<p class="mailweb-foot"><span>' . esc_html( 'v' . MAILWEB_VERSION ) . '</span></p>';
}

/**
 * Start a MailWeb screen: the header (H1 = the open tab's name, the meta line beside it), then the place where WordPress
 * moves its notices. The navigation bar prints in the admin header, above all this (mailweb_ui_bar() in admin/tab-nav.php).
 * Everything printed until mailweb_screen_close() is wrapped by it.
 *
 * @param string $current The open tab: inbox, dashboard, settings, logs, skills or more.
 * @param string $screen  Name of the open screen for the meta line ('' reads it from the address).
 */
function mailweb_screen_open( string $current, string $screen = '' ): void {
	$labels = mailweb_ui_tab_labels( mailweb_ui_nav_tree( mailweb_ui_tabs( $current ) ) ); // the same list the navigation bar holds.
	$screen = '' !== $screen ? $screen : mailweb_screen_name();
	ob_start();
	echo '<div class="wrap" id="mailweb-screen">';
	echo mailweb_head_html( (string) ( $labels[ $current ] ?? $screen ), $screen ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<hr class="wp-header-end">'; // WordPress moves its notices to just after this marker, under the page title.
}

/** End the screen that mailweb_screen_open() started: the footer line, then every table in it gets its scroll region. */
function mailweb_screen_close(): void {
	echo mailweb_foot_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo mailweb_wrap_tables( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escapes its own output.
}

/**
 * Wrap every table in a scroll region (keyboard reachable, with a scroll hint), so a wide table scrolls inside the page.
 * Plain headings and hand-written notices get their icon too.
 *
 * @param string $html Screen markup.
 */
function mailweb_wrap_tables( string $html ): string {
	$html = mailweb_decorate_headings( $html );
	$html = (string) preg_replace_callback(
		'#(<div class="notice notice-(success|error|warning|info)[^"]*"[^>]*>\s*<p>)(?!\s*<svg)#',
		function ( $m ) {
			return $m[1] . mailweb_icon( mailweb_state_icon( $m[2] ) ) . ' ';
		},
		$html
	);
	return (string) preg_replace_callback(
		'#<table\b[^>]*>.*?</table>#s',
		function ( $m ) {
			if ( false !== strpos( $m[0], 'role="presentation"' ) || false !== strpos( $m[0], 'mailweb-sr' ) ) {
				return $m[0]; // a form layout or a text alternative, not data
			}
			return '<div class="mailweb-table-wrap" tabindex="0" role="region" aria-label="' . esc_attr__( 'Table (scrolls sideways)', 'mailweb' ) . '">' . $m[0] . '</div>';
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
function mailweb_field( string $id, string $label, string $control, string $hint = '' ): string {
	$l   = '' !== $id ? '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' : '<span class="mailweb-label">' . esc_html( $label ) . '</span>';
	$tip = '';
	if ( '' !== $hint ) {
		$tip_id  = ( '' !== $id ? $id : 'mailweb-field-' . substr( md5( $label ), 0, 8 ) ) . '-hint'; // the id the controls already name in aria-describedby.
		$tip     = mailweb_help_tip( $tip_id, $hint, $label );
		$control = mailweb_describe_control( $control, $tip_id );
	}
	return '<div class="mailweb-field"><span class="mailweb-field__label">' . $l . $tip . '</span><div class="mailweb-field__body">' . $control . '</div></div>';
}

/**
 * A "?" beside a label: one sentence of help, shown on hover, keyboard focus and tap (assets/js/mailweb-nav.js), and tied to the
 * control through aria-describedby. Help goes here, never as a paragraph under the field (owner, 19 Dec 2026). Same markup and
 * behaviour as RankWeb's rankweb_help_tip().
 *
 * @param string $id    The tooltip's id (the control's aria-describedby).
 * @param string $text  The help, one short sentence.
 * @param string $about The label it explains, for the button's name.
 */
function mailweb_help_tip( string $id, string $text, string $about = '' ): string {
	/* translators: %s: a field's label. */
	$name = '' !== $about ? sprintf( __( 'About %s', 'mailweb' ), $about ) : __( 'Help', 'mailweb' );
	return '<span class="mailweb-help"><button type="button" class="mailweb-help__btn" aria-label="' . esc_attr( $name ) . '" aria-describedby="' . esc_attr( $id ) . '" aria-expanded="false">?</button><span class="mailweb-help__text" role="tooltip" id="' . esc_attr( $id ) . '">' . esc_html( $text ) . '</span></span>';
}

/** The control's first input, select or textarea (not a hidden input) gets aria-describedby, so the help is read with it. */
function mailweb_describe_control( string $control, string $tip_id ): string {
	return (string) preg_replace_callback(
		'#<(input|select|textarea)\b(?![^>]*type="hidden")([^>]*)>#i',
		static function ( $m ) use ( $tip_id ) {
			if ( false !== stripos( $m[2], 'aria-describedby=' ) ) {
				return $m[0];
			}
			return '<' . $m[1] . ' aria-describedby="' . esc_attr( $tip_id ) . '"' . $m[2] . '>';
		},
		$control,
		1
	);
}

/** A checkbox with its label as one control (the label is the click target). */
function mailweb_check( string $id, string $name, string $label, bool $checked, string $value = '1' ): string {
	return '<label class="mailweb-check" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . '> ' . esc_html( $label ) . '</label>';
}

/* ---------- Table toolbar ---------- */

/** Rows per page a list offers. */
function mailweb_per_page_choices(): array {
	return array( 25, 50, 100 );
}

/**
 * The rows per page the request asks for, only when it is one of the choices; the list's own number otherwise.
 *
 * @param mixed $default The list's number.
 */
function mailweb_per_page_arg( $default ): int {
	$want = isset( $_REQUEST['per_page'] ) ? absint( wp_unslash( $_REQUEST['per_page'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list's page size; read only.
	return in_array( $want, mailweb_per_page_choices(), true ) ? $want : (int) $default;
}

/**
 * Print a list table with its toolbar: search, rows per page, the number of active filters with a Clear button, and the
 * result count. It goes inside the screen's GET form, so every choice lands in the address.
 *
 * @param WP_List_Table $table        Prepared table.
 * @param string        $search_label Label of the search button.
 * @param string        $search_id    Search input id.
 * @param string[]      $filter_keys  Request fields that filter this list (a value of '' or 'all' is no filter).
 * @param string        $extra        Escaped markup of more controls (a mailbox choice), printed after the search box.
 */
function mailweb_table_toolbar( $table, string $search_label, string $search_id, array $filter_keys = array(), string $extra = '', string $table_root = '' ): void {
	$active = 0;
	foreach ( array_merge( $filter_keys, array( 's' ) ) as $k ) {
		$v = isset( $_REQUEST[ $k ] ) ? trim( sanitize_text_field( wp_unslash( (string) $_REQUEST[ $k ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
		if ( '' !== $v && 'all' !== $v ) {
			++$active;
		}
	}
	$total = (int) $table->get_pagination_arg( 'total_items' );
	$per   = (int) $table->get_pagination_arg( 'per_page' );
	$paged = max( 1, (int) $table->get_pagenum() );
	echo '<div class="mailweb-toolbar">';
	$table->search_box( $search_label, $search_id );
	echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<label class="mailweb-toolbar__per" for="' . esc_attr( $search_id ) . '-per">' . esc_html__( 'Rows', 'mailweb' ) . ' <select id="' . esc_attr( $search_id ) . '-per" name="per_page">';
	foreach ( mailweb_per_page_choices() as $n ) {
		echo '<option value="' . (int) $n . '"' . selected( $per, $n, false ) . '>' . (int) $n . '</option>';
	}
	echo '</select></label> ' . mailweb_btn( __( 'Apply', 'mailweb' ), 'check', array( 'type' => 'submit', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $active > 0 ) {
		$clear = remove_query_arg( array_merge( $filter_keys, array( 's', 'paged', 'per_page', 'filter_action', 'orderby', 'order' ) ) );
		/* translators: %d: number of filters in use. */
		echo ' ' . mailweb_pill( 'info', sprintf( _n( '%d filter active', '%d filters active', $active, 'mailweb' ), $active ), 'filter' ) . ' ' . mailweb_btn( __( 'Clear filters', 'mailweb' ), 'x', array( 'href' => $clear, 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( $total > 0 && $per > 0 ) {
		$from = ( $paged - 1 ) * $per + 1;
		/* translators: 1: first row, 2: last row, 3: total rows. */
		echo '<span class="mailweb-toolbar__count" role="status">' . esc_html( sprintf( __( 'Rows %1$s to %2$s of %3$s', 'mailweb' ), number_format_i18n( $from ), number_format_i18n( min( $total, $from + $per - 1 ) ), number_format_i18n( $total ) ) ) . '</span>';
	}
	echo '</div>';
	if ( '' !== $table_root ) {
		echo '<div id="' . esc_attr( $table_root ) . '">'; // a script may replace the table inside this (the PHP table stays as the fallback)
	}
	$table->display();
	if ( '' !== $table_root ) {
		echo '</div>';
	}
}

/* ---------- Brand marks ---------- */

/**
 * The chip a service sits in: its logo (Media Library), else a monogram. Neutral rounded square. The mapping is in
 * mailweb_brand_icon() (filter mailweb_brand_icon).
 *
 * @param string $slug Service id (a provider such as hostinger or gmail) or a mailbox address.
 * @param string $name Display name.
 * @param string $size '' (32px) or sm (24px).
 * @param string $kind source, news or ai.
 */
function mailweb_brand_chip( string $slug, string $name = '', string $size = '', string $kind = 'source' ): string {
	return '<span class="mailweb-brand' . ( 'sm' === $size ? ' mailweb-brand--sm' : '' ) . '" aria-hidden="true">' . mailweb_brand_icon( $slug, $kind, '', '' !== $name ? $name : $slug ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cleaned inside mailweb_brand_icon().
}

// Logo order: (1) one the owner put in the Media Library (option mailweb_brand_logos: service id => attachment id),
// (2) the monogram the caller passes. Runs before a site's own filter. No third-party logo is bundled.
add_filter(
	'mailweb_brand_icon',
	function ( $markup, $slug, $kind ) {
		unset( $kind );
		$logs = (array) get_option( 'mailweb_brand_logos', array() );
		$id   = (int) ( $logs[ (string) $slug ] ?? 0 );
		$url  = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		return '' !== $url ? '<img src="' . esc_url( $url ) . '" alt="" width="20" height="20" loading="lazy" decoding="async">' : $markup;
	},
	5,
	3
);

/** The pill of a state by the tone word of a row ('ok', 'warn', 'error' or ''). */
function mailweb_tone_pill( string $tone, string $text, string $neutral_icon = 'minus' ): string {
	$map = array( 'ok' => array( 'success', 'success' ), 'warn' => array( 'warning', 'warning' ), 'error' => array( 'error', 'error' ) );
	return isset( $map[ $tone ] ) ? mailweb_pill( $map[ $tone ][0], $text, $map[ $tone ][1] ) : mailweb_pill( 'neutral', $text, $neutral_icon );
}

/** The icon for a heading by what its text is about. */
function mailweb_heading_icon( string $text ): string {
	$t   = strtolower( $text );
	$map = array(
		'attachment' => 'file', 'reply' => 'pen-line', 'send' => 'mail', 'message' => 'mail', 'mailbox' => 'inbox', 'queue' => 'list', 'limit' => 'gauge',
		'dns' => 'globe', 'server' => 'server', 'protocol' => 'server', 'log' => 'history', 'alert' => 'bell', 'fallback' => 'refresh', 'provider' => 'plug',
		'logo' => 'image', 'token' => 'key', 'alias' => 'link', 'crm' => 'users', 'webhook' => 'link', 'sending' => 'mail', 'paused' => 'pause',
	);
	foreach ( $map as $k => $icon ) {
		if ( false !== strpos( $t, $k ) ) {
			return $icon;
		}
	}
	return 'list';
}

/** Put an icon before every plain h2, h3 and h4 that has none, so each section heading reads the same. */
function mailweb_decorate_headings( string $html ): string {
	return (string) preg_replace_callback(
		'#<h([234])>(?!<svg)(.*?)</h\1>#s',
		function ( $m ) {
			return '<h' . $m[1] . '>' . mailweb_icon( mailweb_heading_icon( html_entity_decode( wp_strip_all_tags( $m[2] ), ENT_QUOTES ) ) ) . ' ' . $m[2] . '</h' . $m[1] . '>';
		},
		$html
	);
}

/** Whether the open admin page is one of MailWeb's. */
function mailweb_on_own_screen(): bool {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
	return '' !== $page && 0 === strpos( $page, 'mailweb' );
}

// Notices on MailWeb's own screens: the status icon in front of the text, and a result message ("Saved") becomes a toast.
// Warnings, errors that stay true and information remain inline notices.
add_filter(
	'wp_admin_notice_markup',
	function ( $markup, $message, $args ) {
		if ( ! mailweb_on_own_screen() ) {
			return $markup;
		}
		$type = (string) ( $args['type'] ?? '' );
		if ( ! in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) || false !== strpos( $markup, 'mailweb-ico' ) ) {
			return $markup;
		}
		$markup = (string) preg_replace( '#<p>#', '<p>' . mailweb_icon( mailweb_state_icon( $type ) ) . ' ', $markup, 1 );
		if ( 'success' === $type && false === strpos( $markup, 'data-mailweb-toast' ) ) {
			$markup = (string) preg_replace( '#^<div#', '<div data-mailweb-toast="success"', $markup, 1 );
		}
		return $markup;
	},
	10,
	3
);

// The browser tab title: "MailWeb ‹ Screen ‹ Site name".
add_filter(
	'admin_title',
	function ( $admin_title ) {
		if ( ! mailweb_on_own_screen() ) {
			return $admin_title;
		}
		return "MailWeb \u{2039} " . mailweb_screen_name() . " \u{2039} " . get_bloginfo( 'name' );
	},
	20
);

/**
 * Load a React screen built into build/<name>.js (npm run build; the dependencies come from the .asset.php next to it, so React and
 * the WordPress packages are WordPress's own). Does nothing when the build is not there, so the PHP screen stays.
 *
 * @param string $name   Entry name (build/<name>.js).
 * @param string $handle Script handle.
 */
function mailweb_enqueue_react( string $name, string $handle ): void {
	$name  = sanitize_file_name( $name );
	$asset = MAILWEB_DIR . 'build/' . $name . '.asset.php';
	if ( ! is_readable( $asset ) ) {
		return;
	}
	$meta = include $asset;
	wp_enqueue_script( $handle, plugins_url( 'build/' . $name . '.js', MAILWEB_DIR . 'mailweb.php' ), (array) ( $meta['dependencies'] ?? array() ), (string) ( $meta['version'] ?? MAILWEB_VERSION ), true );
	wp_set_script_translations( $handle, 'mailweb', MAILWEB_DIR . 'languages' );
}
