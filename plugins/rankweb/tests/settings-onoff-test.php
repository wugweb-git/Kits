<?php
/**
 * On/off settings on the Settings screen: every setting marked 'onoff' (the former "(1 on, 0 off)" number fields) renders as a
 * checkbox with a hidden 0 before it, no label says "(1 on, 0 off)", other whole-number fields keep a number input (min 0, step 1),
 * and a submit of the real form saves 1 for a checked box and 0 for an unchecked one, under the same constant names.
 *
 * Usage: php plugins/rankweb/tests/settings-onoff-test.php
 *
 * @package rankweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/' );
$root               = dirname( __DIR__ );
$GLOBALS['OPTIONS'] = array();
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s ) { return esc_html( $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $s ) { return esc_attr( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( $s ) { return esc_html( $s ); }
function wp_unslash( $s ) { return $s; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function apply_filters( $hook, $v ) { return $v; }
function checked( $a, $b, $echo = true ) { return $a === $b ? " checked='checked'" : ''; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['OPTIONS'] ) ? $GLOBALS['OPTIONS'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['OPTIONS'][ $k ] = $v; return true; }
$GLOBALS['CAN'] = true;
function current_user_can( $c ) { return $GLOBALS['CAN']; }
function sanitize_textarea_field( $s ) { return (string) $s; }
function absint( $v ) { return abs( (int) $v ); }
function add_action( $h, $f ) {}
class OnoffRedirect extends Exception {}
function wp_safe_redirect( $to ) { $GLOBALS['REDIRECT'] = $to; throw new OnoffRedirect( $to ); }
function wp_die( $m ) { throw new RuntimeException( (string) $m ); }
function check_admin_referer( $a ) { return true; }
function wp_nonce_field( $a ) { echo '<input type="hidden" name="_wpnonce" value="x">'; }
function wp_admin_notice( $m, $a = array() ) {}
function rankweb_site_name() { return 'Site'; }
function rankweb_admin_page_url( $page, $args = array() ) { return 'admin.php?page=' . $page; }
function rankweb_submit() { return ''; }
function rankweb_btn() { return ''; }
function get_option_stub() {}
function rankweb_state() { return ''; }
function rankweb_icon() { return ''; }
function rankweb_pill() { return ''; }
function rankweb_row( $icon, $title, $desc, $status, $control ) { return '<div class="row">' . $control . '</div>'; }
function rankweb_rows( $rows ) { return implode( '', $rows ); }
const RANKWEB_SEO_SETTINGS    = 'rankweb_seo_settings';
const RANKWEB_SEO_DELETE_DATA = 'rankweb_seo_delete_data';

/** Copy functions' source out of a file, so the test runs the code that ships. */
function onoff_load( string $file, array $names ): void {
	$src = file_get_contents( $file );
	foreach ( $names as $fn ) {
		if ( ! preg_match( '/\nfunction ' . $fn . '\(.*?\n}\n/s', $src, $m ) ) {
			throw new RuntimeException( "missing $fn in $file" );
		}
		eval( $m[0] );
	}
}
require_once $root . '/includes/modules/titles-meta/class-rankweb-text-files.php';
onoff_load( $root . '/includes/settings/settings.php', array( 'rankweb_seo_modules', 'rankweb_seo_saved', 'rankweb_seo_module_on', 'rankweb_seo_field_text', 'rankweb_seo_field_value', 'rankweb_seo_setting_tabs', 'rankweb_seo_module_tab', 'rankweb_seo_tab_fields', 'rankweb_seo_settings_save', 'rankweb_seo_settings_sorted', 'rankweb_seo_delete_data_on', 'rankweb_seo_delete_data_save' ) );
onoff_load( $root . '/admin/components.php', array( 'rankweb_field', 'rankweb_help_tip', 'rankweb_describe_control' ) );
require $root . '/admin/sections/settings/form.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

/** One Settings group as the screen prints it (GET). */
function onoff_render( string $tab ): string {
	$_GET    = array( 'tab' => $tab );
	$_POST   = array();
	$_SERVER = array( 'REQUEST_METHOD' => 'GET' );
	ob_start();
	rankweb_section_settings_form( false );
	return (string) ob_get_clean();
}

/**
 * Submit a group the way a browser does: every input named f[...] in the printed form, in order, except the checkboxes not in
 * $tick (unchecked boxes are not sent); later values of the same name win, as PHP parses a form.
 *
 * @param string   $tab  Group.
 * @param string[] $tick Constants whose box is checked.
 */
function onoff_submit( string $tab, array $tick ): void {
	$html = onoff_render( $tab );
	preg_match_all( '#<input([^>]*)>#', $html, $m );
	$pairs = array();
	foreach ( $m[1] as $attrs ) {
		if ( ! preg_match( '#name="f\[([A-Z0-9_]+)\]"#', $attrs, $n ) || ! preg_match( '#value="([^"]*)"#', $attrs, $v ) ) {
			continue;
		}
		if ( false !== strpos( $attrs, 'type="checkbox"' ) && ! in_array( $n[1], $tick, true ) ) {
			continue;
		}
		$pairs[] = 'f%5B' . $n[1] . '%5D=' . rawurlencode( html_entity_decode( $v[1], ENT_QUOTES ) );
	}
	parse_str( implode( '&', $pairs ), $post );
	$_GET    = array( 'page' => 'rankweb-settings', 'tab' => $tab );
	$_POST   = $post;
	$_SERVER = array( 'REQUEST_METHOD' => 'POST' );
	try {
		rankweb_settings_form_save();
	} catch ( OnoffRedirect $e ) {
		return; // saved, then back to the screen
	}
	throw new RuntimeException( 'the save did not return to the screen' );
}

/** A setting's value as the plugin reads it: stored, else its default. */
function onoff_value( string $const ) {
	foreach ( rankweb_seo_modules() as $key => $mod ) {
		if ( isset( $mod['fields'][ $const ] ) ) {
			$saved = rankweb_seo_saved()[ $key ] ?? array();
			return array_key_exists( $const, $saved ) ? $saved[ $const ] : $mod['fields'][ $const ]['default'];
		}
	}
	return null;
}

// The fields, as the module list declares them.
$onoff = array();
$ints  = array();
foreach ( rankweb_seo_modules() as $key => $mod ) {
	foreach ( $mod['fields'] as $const => $f ) {
		t( false === strpos( (string) $f['label'], '1 on' ) && false === strpos( (string) $f['label'], '0 off' ), "$const: the label does not say \"(1 on, 0 off)\"" );
		if ( ! empty( $f['onoff'] ) ) {
			t( 'int' === $f['type'] && in_array( $f['default'], array( 0, 1 ), true ), "$const: an on/off setting is still a whole number, 1 or 0 by default" );
			$onoff[ $const ] = $f['tab'] ?? rankweb_seo_module_tab( $key );
		} elseif ( 'int' === $f['type'] ) {
			$ints[ $const ] = $f['tab'] ?? rankweb_seo_module_tab( $key );
		}
	}
}
t( 26 === count( $onoff ), '26 on/off settings (the former "(1 on, 0 off)" fields), found ' . count( $onoff ) );
foreach ( array( 'RANKWEB_NOINDEX_AUTHOR', 'RANKWEB_NOINDEX_WOO', 'RANKWEB_SEO_NOINDEX_PROTECTED', 'RANKWEB_PAGE_CACHE', 'RANKWEB_LINK_SKIP_LINKED', 'RANKWEB_MD_VARY_HTML', 'RANKWEB_AGENT_WRITES' ) as $c ) {
	t( isset( $onoff[ $c ] ), "$c is an on/off setting" );
}

// Rendering: every on/off field is a checkbox with a hidden 0 first; no number input for it.
$pages = array();
foreach ( array_unique( array_merge( array_values( $onoff ), array_values( $ints ) ) ) as $tab ) {
	$pages[ $tab ] = onoff_render( $tab );
}
foreach ( $onoff as $const => $tab ) {
	$h = $pages[ $tab ];
	$q = preg_quote( $const, '#' );
	t( 1 === preg_match( '#<input type="hidden" name="f\[' . $q . '\]" value="0"><label class="rankweb-check"><input(?: aria-describedby="' . $q . '-help")? type="checkbox" id="' . $q . '" name="f\[' . $q . '\]" value="1"[^>]*> On</label>#', $h ), "$const: renders a checkbox labelled On, after a hidden 0" );
	t( 0 === preg_match( '#type="number"[^>]*name="f\[' . $q . '\]"#', $h ), "$const: no number input" );
	t( 1 === preg_match( '#<label for="' . $q . '">#', $h ), "$const: the row label names the checkbox" );
	t( ( 0 !== (int) onoff_value( $const ) ) === ( 1 === preg_match( '#id="' . $q . '"[^>]*checked#', $h ) ), "$const: checked exactly when the setting is on" );
}
foreach ( $ints as $const => $tab ) {
	t( 1 === preg_match( '#<input(?: aria-describedby="[^"]*")? id="' . preg_quote( $const, '#' ) . '" type="number" min="0" step="1" name="f\[#', $pages[ $tab ] ), "$const: a whole-number field keeps its number input, min 0, step 1" );
}
foreach ( $pages as $tab => $h ) {
	t( false === strpos( $h, '1 on, 0 off' ), "$tab: the printed group does not say \"1 on, 0 off\"" );
}

// Saving the real form: unchecked saves 0, checked saves 1, under the same option and constant names.
$by_tab = array();
foreach ( $onoff as $const => $tab ) {
	$by_tab[ $tab ][] = $const;
}
foreach ( $by_tab as $tab => $consts ) {
	onoff_submit( $tab, array() );
	foreach ( $consts as $c ) {
		t( 0 === onoff_value( $c ), "$tab: $c unchecked saves 0" );
	}
	onoff_submit( $tab, $consts );
	foreach ( $consts as $c ) {
		t( 1 === onoff_value( $c ), "$tab: $c checked saves 1" );
	}
}
// An unchecked box whose default is 1 is stored as 0, not dropped back to the default.
onoff_submit( 'indexing', array() );
$saved = get_option( RANKWEB_SEO_SETTINGS, array() );
t( isset( $saved['robots']['RANKWEB_NOINDEX_WOO'] ) && 0 === $saved['robots']['RANKWEB_NOINDEX_WOO'], 'RANKWEB_NOINDEX_WOO (default 1) unchecked is stored as 0 in rankweb_seo_settings' );
// Checked again, a default-1 box stores nothing (only what differs from the default is stored) and reads 1.
onoff_submit( 'indexing', array_keys( array_filter( $onoff, fn( $t ) => 'indexing' === $t ) ) );
$saved = get_option( RANKWEB_SEO_SETTINGS, array() );
t( ! isset( $saved['robots']['RANKWEB_NOINDEX_WOO'] ) && 1 === onoff_value( 'RANKWEB_NOINDEX_WOO' ), 'RANKWEB_NOINDEX_WOO checked again: back to its default 1, nothing stored for it' );
// A whole-number field is untouched by the change: its posted number is saved as before.
onoff_submit( 'indexing', array() );
t( 1 === onoff_value( 'RANKWEB_THIN_DISTRICT_TYPE' ), 'RANKWEB_THIN_DISTRICT_TYPE keeps its number (1) through a submit' );

// Every module with settings of its own is on a Settings group, so each setting has a screen (17 Dec 2026: Search engines and
// crawlers was on none).
foreach ( rankweb_seo_modules() as $key => $mod ) {
	if ( ! empty( $mod['fields'] ) ) {
		$tab = rankweb_seo_module_tab( $key );
		t( 'modules' !== $tab, "$key: its settings are on a Settings group (found: $tab)" );
	}
}
$indexing = onoff_render( 'indexing' );
foreach ( array( 'RANKWEB_VERIFY_GOOGLE', 'RANKWEB_BLOCK_CRAWLERS', 'RANKWEB_TEXT_FILES' ) as $c ) {
	t( false !== strpos( $indexing, 'id="' . $c . '"' ), "$c: shown on the Indexing group" );
}

// Modules: "Delete this plugin's data when it is deleted" is a checkbox, saved on and off; Restore defaults turns it off.
$mods = function ( array $post ): string {
	if ( $post ) {
		$_GET    = array( 'page' => 'rankweb-modules' );
		$_POST   = $post;
		$_SERVER = array( 'REQUEST_METHOD' => 'POST' );
		try {
			rankweb_settings_form_save();
		} catch ( OnoffRedirect $e ) {
			return '';
		}
		return '';
	}
	$_GET    = array();
	$_POST   = array();
	$_SERVER = array( 'REQUEST_METHOD' => 'GET' );
	ob_start();
	rankweb_section_settings_form( true );
	return (string) ob_get_clean();
};
t( 1 === preg_match( '#<input type="checkbox" name="delete_data" value="1">#', $mods( array() ) ), 'Modules: the delete-data checkbox is shown, off by default' );
$mods( array( 'delete_data' => '1', 'on' => array() ) );
t( 1 === get_option( RANKWEB_SEO_DELETE_DATA ) && 1 === preg_match( '#name="delete_data" value="1" checked#', $mods( array() ) ), 'Modules: ticked saves 1 and shows checked' );
$mods( array( 'on' => array() ) );
t( 0 === get_option( RANKWEB_SEO_DELETE_DATA ), 'Modules: unticked saves 0' );
$mods( array( 'delete_data' => '1', 'on' => array() ) );
$mods( array( 'delete_data' => '1', 'reset' => '1', 'on' => array() ) );
t( 0 === get_option( RANKWEB_SEO_DELETE_DATA ), 'Modules: Restore defaults turns it off' );

// Help sits in a "?" beside the label, tied to the control; never a line under the field.
$share = onoff_render( 'share' );
t( false === strpos( $share, 'rankweb-hint' ) && false !== strpos( $share, 'role="tooltip"' ), 'Settings: help is a "?" tip, not text under the field' );
t( 1 === preg_match( '#aria-describedby="RANKWEB_SEO_LISTING_SHARE_IMAGE-help"#', $share ), 'Settings: the control is tied to its help' );
t( false !== strpos( $share, 'id="rankweb_default_share_image"' ), 'Settings: the default share image can be set on the Share group' );

// A site with listings sets the listings kept indexed on the Indexing group; the list is saved as whole numbers.
function rankweb_types_with( $roles, $plain ) { return in_array( 'listing', $roles, true ) ? array( 'listing' ) : $plain; }
t( false !== strpos( onoff_render( 'indexing' ), 'id="rankweb_seo_keep_listings"' ), 'Settings: listings kept indexed can be set on the Indexing group' );
$_GET    = array( 'page' => 'rankweb-settings', 'tab' => 'indexing' );
$_POST   = array( 'keep_listings' => "12\n 7, 12\nabc" );
$_SERVER = array( 'REQUEST_METHOD' => 'POST' );
try { rankweb_settings_form_save(); } catch ( OnoffRedirect $e ) {} // phpcs:ignore
t( array( 12, 7 ) === get_option( 'rankweb_seo_keep_listings' ), 'Settings: the kept listings are saved as a clean list of IDs' );

// The save runs before the screen is drawn and returns to it; only administrators can save, others see the form read-only.
$mods( array( 'on' => array() ) );
t( false !== strpos( (string) ( $GLOBALS['REDIRECT'] ?? '' ), 'page=rankweb-modules' ), 'Modules: a save returns to the Modules screen' );
$GLOBALS['CAN'] = false;
$refused = false;
try {
	$mods( array( 'delete_data' => '1', 'on' => array() ) );
} catch ( RuntimeException $e ) {
	$refused = true;
}
t( $refused && 0 === get_option( RANKWEB_SEO_DELETE_DATA ), 'Modules: someone who is not an administrator cannot save, and is told so' );
$view = $mods( array() );
t( false !== strpos( $view, '<fieldset disabled>' ) && false === strpos( $view, 'class="submit"' ), 'Modules: they see the form read-only, with no Save button' );
$GLOBALS['CAN'] = true;

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
