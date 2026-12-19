<?php
/**
 * Kits Core's admin screens, on WordPress's own markup: the Kits menu, Design system and Theme Options. Kits Core now has the
 * suite's navigation bar, with its own stylesheet and nav script (includes/tab-nav.php, assets/admin.css, assets/js/kits-nav.js),
 * per the owner's 19 Dec 2026 decision. The rest of the screens stay on WordPress's own markup: a .wrap, core form tables and
 * the Settings API.
 *
 * Kits → Design system  the registry, tokens, theme.json and brand maps (system-screen.php), then the site's Developer
 *                       sections (kits_system_sections filter).
 * Kits → Theme Options  every field of kits_theme_options (theme-options.php) and the site-wide Page Options defaults,
 *                       saved through options.php.
 * Kits → Preview access, Brand Customizer, Setup Wizard, Scripts & Pixels: registered by their own files under 'kits'.
 *
 * @package kits-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KITS_MENU = 'kits';

add_action(
	'admin_menu',
	function () {
		$icon = plugins_url( 'assets/menu-icon.svg', KITS_CORE_DIR . 'kits-core.php' );
		add_menu_page( __( 'Design system', 'kits-core' ), __( 'Kits', 'kits-core' ), 'manage_options', KITS_MENU, 'kits_design_system_page', $icon, 58 );
		add_submenu_page( KITS_MENU, __( 'Design system', 'kits-core' ), __( 'Design system', 'kits-core' ), 'manage_options', KITS_MENU, 'kits_design_system_page' );
		add_submenu_page( KITS_MENU, __( 'Theme Options', 'kits-core' ), __( 'Theme Options', 'kits-core' ), 'manage_options', 'kits-options', 'kits_options_page' );
		add_submenu_page( KITS_MENU, __( 'Preview access', 'kits-core' ), __( 'Preview access', 'kits-core' ), 'manage_options', 'kits-preview', 'kits_preview_page' );
	},
	8 // before the screens in their own files (Brand Customizer, Setup Wizard, Scripts & Pixels).
);

/** A submit button with an accessible name and its own id. */
function kits_submit_button( string $text, string $id, string $type = 'primary', bool $wrap = true ): void {
	submit_button( $text, $type, sanitize_key( $id ), $wrap, array( 'aria-label' => $text ) );
}

/** Kits → Design system. */
function kits_design_system_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'kits-core' ), 403 );
	}
	kits_system_page();
	/**
	 * Developer sections under the Design system (id => [ 'title' => string, 'render' => callable, 'cap' => string ]).
	 *
	 * @param array $sections Empty by default; a site adds its own.
	 */
	$sections = (array) apply_filters( 'kits_system_sections', array() );
	foreach ( $sections as $id => $s ) {
		if ( ! is_array( $s ) || empty( $s['title'] ) || empty( $s['render'] ) || ! is_callable( $s['render'] ) || ! current_user_can( (string) ( $s['cap'] ?? 'manage_options' ) ) ) {
			continue;
		}
		echo '<div class="wrap" id="' . esc_attr( (string) $id ) . '"><h2>' . esc_html( (string) $s['title'] ) . '</h2>';
		call_user_func( $s['render'] );
		echo '</div>';
	}
}

/** Kits → Theme Options: the fields grouped, one form. */
function kits_options_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'kits-core' ), 403 );
	}
	$groups = array();
	foreach ( kits_theme_option_fields() as $key => $f ) {
		$groups[ (string) $f['group'] ][ $key ] = $f;
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'Theme Options', 'kits-core' ) . '</h1>';
	settings_errors();
	echo '<form method="post" action="options.php">';
	settings_fields( 'kits_options' );
	foreach ( $groups as $group => $fields ) {
		echo '<h2 class="title">' . esc_html( $group ) . '</h2><table class="form-table" role="presentation"><tbody>';
		foreach ( $fields as $key => $f ) {
			kits_theme_option_row( (string) $key, $f );
		}
		echo '</tbody></table>';
	}
	echo '<h2 class="title">' . esc_html__( 'Page defaults for the whole site', 'kits-core' ) . '</h2><table class="form-table" role="presentation"><tbody>';
	kits_page_default_rows( '_site', array( 'sidebar', 'title', 'crumbs' ) );
	echo '</tbody></table>';
	submit_button();
	echo '</form></div>';
}

/**
 * A Theme Options field as a form-table row.
 *
 * @param string $key Field key.
 * @param array  $f   Field (kits_theme_option_fields()).
 */
function kits_theme_option_row( string $key, array $f ): void {
	$id    = 'kits-to-' . $key;
	$name  = 'kits_theme_options[' . $key . ']';
	$saved = kits_theme_options_saved();
	$val   = $saved[ $key ] ?? kits_theme_option_inherited( $key );
	echo '<tr><th scope="row">' . ( 'share' === $f['kind'] ? esc_html( $f['label'] ) : '<label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . '</label>' ) . '</th><td>';
	if ( 'switch' === $f['kind'] ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="off"><label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="on"' . checked( 'on', (string) $val, false ) . '> ' . esc_html__( 'On', 'kits-core' ) . '</label>';
	} elseif ( 'choice' === $f['kind'] ) {
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $f['choices'] as $c => $label ) {
			echo '<option value="' . esc_attr( (string) $c ) . '"' . selected( (string) $val, (string) $c, false ) . '>' . esc_html( $label . ( (string) $c === (string) $f['default'] ? ' (default)' : '' ) ) . '</option>';
		}
		echo '</select>';
	} elseif ( 'share' === $f['kind'] ) {
		$conf = array_merge( kits_theme_share_default(), is_array( $val ) ? $val : array() );
		echo '<fieldset><legend class="screen-reader-text">' . esc_html( $f['label'] ) . '</legend>';
		foreach ( kits_theme_share_types() as $type => $type_label ) {
			$on = 'none' === ( $conf[ $type ] ?? 'none' ) ? array() : explode( ',', (string) $conf[ $type ] );
			echo '<p><input type="hidden" name="kits_theme_options[share_seen][' . esc_attr( (string) $type ) . ']" value="1"><strong>' . esc_html( $type_label ) . ':</strong> ';
			foreach ( kits_theme_share_networks() as $net => $net_label ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $name . '[' . $type . '][]' ) . '" value="' . esc_attr( (string) $net ) . '"' . checked( in_array( $net, $on, true ), true, false ) . '> ' . esc_html( $net_label ) . '</label> ';
			}
			echo '</p>';
		}
		echo '</fieldset>';
	} else {
		echo '<input type="text"' . ( 'url' === $f['kind'] ? ' inputmode="url"' : '' ) . ' class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $val ) ? (string) $val : '' ) . '">';
	}
	if ( '' !== $f['note'] ) {
		echo '<p class="description">' . esc_html( $f['note'] ) . '</p>';
	}
	echo '</td></tr>';
}

/**
 * Page Options defaults of one context as form-table rows.
 *
 * @param string $ctx  Context key in kits_page_defaults (a post type, archive_<type>, _404, _search, _author, _site).
 * @param array  $keys Which options (all that apply when empty).
 */
function kits_page_default_rows( string $ctx, array $keys = array() ): void {
	$defaults = (array) get_option( 'kits_page_defaults', array() );
	$fields   = kits_page_option_fields();
	$keys     = $keys ? $keys : kits_page_context_keys( $ctx );
	echo '<input type="hidden" name="' . esc_attr( 'kits_page_defaults[' . $ctx . '][_seen]' ) . '" value="1">';
	foreach ( $keys as $key ) {
		$choices = kits_page_option_choices( $key );
		if ( ! isset( $fields[ $key ] ) || ! $choices ) {
			continue;
		}
		$id  = 'kits-pd-' . $ctx . '-' . $key;
		$cur = (string) ( $defaults[ $ctx ][ $key ] ?? '' );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $fields[ $key ][0] ) . '</label></th><td><select id="' . esc_attr( $id ) . '" name="' . esc_attr( 'kits_page_defaults[' . $ctx . '][' . $key . ']' ) . '"><option value="">' . esc_html__( 'Theme', 'kits-core' ) . '</option>';
		foreach ( $choices as $v => $l ) {
			echo '<option value="' . esc_attr( (string) $v ) . '"' . selected( $cur, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select>';
		$note = kits_page_option_note( $key );
		if ( '' !== $note ) {
			echo '<p class="description">' . esc_html( $note ) . '</p>';
		}
		echo '</td></tr>';
	}
}

/* ---------- For screens that sites put under the Kits menu ---------- */

/** The menu a site's own screens go under. */
function kits_site_menu_parent(): string {
	return KITS_MENU;
}

/** The capability a site's own screen needs. */
function kits_site_screen_cap( string $slug = '' ): string {
	return 'manage_options';
}

/** Where a site's screen sits among the Kits submenu items. */
function kits_site_menu_priority( string $slug = '' ): int {
	return 20;
}

/** Kept so older screens that call it still run: WordPress's own menu is the navigation. */
function kits_site_screen_nav( string $current = '' ): void {}

/**
 * A site's screen in a plain wrap: its heading, then its body.
 *
 * @param string   $slug  The screen's page= value (unused).
 * @param string   $title Heading.
 * @param callable $body  Prints the body (no wrap, no h1).
 */
function kits_frame_screen( string $slug, string $title, callable $body ): void {
	echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1>';
	call_user_func( $body );
	echo '</div>';
}
