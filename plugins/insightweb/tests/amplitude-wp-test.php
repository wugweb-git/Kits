<?php
/**
 * The Amplitude tag on a WordPress install: the head output, the Connections row, and the save (nonce and capability).
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It saves a test key and settings and creates one test user. Run with wp eval-file, on an
 * install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/amplitude-wp-test.php
 *
 * It proves: nothing is printed without a key; a saved key prints the two inert tags on wp_head at priority 3; the region
 * and the two switches reach the page; the Connections row shows the key, the region and the switches, and says the tag
 * runs only after a consent tool allows analytics; the save needs the nonce and manage_options and stores the key and the
 * settings; and once the theme's constant WUGWEB_AMPLITUDE_API_KEY is defined, InsightWeb prints nothing and the row says
 * the theme is loading Amplitude.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
if ( ! function_exists( 'insightweb_amplitude_tag' ) ) {
	echo "FAIL InsightWeb is not active\n";
	exit( 1 );
}

$fail = 0;
$ok   = function ( bool $cond, string $what ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
$head = function (): string {
	ob_start();
	insightweb_amplitude_print();
	return (string) ob_get_clean();
};
$row = function (): string {
	ob_start();
	do_action( 'insightweb_si_settings_rows' );
	return (string) ob_get_clean();
};

$key   = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID;
wp_set_current_user( $admin );
delete_option( INSIGHTWEB_AMPLITUDE_OPTION );
$keys = get_option( INSIGHTWEB_KEYS_OPTION, array() );
unset( $keys[ INSIGHTWEB_AMPLITUDE_KEY ] );
update_option( INSIGHTWEB_KEYS_OPTION, $keys, false );

$ok( 3 === has_action( 'wp_head', 'insightweb_amplitude_print' ), 'the tag is printed on wp_head at priority 3' );

// No key: nothing, and the row is there to add one.
$ok( '' === $head(), 'no key: nothing printed' );
$html = $row();
$ok( false !== strpos( $html, 'name="keys[' . INSIGHTWEB_AMPLITUDE_KEY . ']"' ), 'Connections: the key field is on the row' );
$ok( false !== strpos( $html, 'name="iw_extra[amplitude][region]"' ) && false !== strpos( $html, '<option value="eu"' ), 'Connections: the region choice is on the row' );
$ok( 1 === preg_match( '/name="iw_extra\[amplitude\]\[replay\]"[^>]*checked/', $html ) && 1 === preg_match( '/name="iw_extra\[amplitude\]\[autocapture\]"[^>]*checked/', $html ), 'Connections: both switches are on by default' );
$ok( false !== stripos( $html, 'runs only after a consent tool allows analytics' ), 'Connections: the row says the tag runs only after a consent tool allows analytics' );
$ok( false !== strpos( $html, 'name="iw_extra[amplitude][present]"' ), 'Connections: the form marker is sent, so unticked switches can be told from no form' );

// Save: the nonce and the capability. A redirect and a refusal are turned into exceptions.
add_filter( 'wp_redirect', function ( $l ) { throw new RuntimeException( 'redirect' ); } );
add_filter( 'wp_die_handler', function () { return function () { throw new RuntimeException( 'die' ); }; } );
$post = function ( string $nonce ) use ( $key ) {
	$_POST    = array(
		'action'   => 'insightweb_save_keys',
		'_wpnonce' => $nonce,
		'keys'     => array( INSIGHTWEB_AMPLITUDE_KEY => $key ),
		'iw_extra' => array( 'amplitude' => array( 'present' => '1', 'region' => 'eu', 'replay' => '1' ) ),
	);
	$_REQUEST = $_POST;
	try {
		do_action( 'admin_post_insightweb_save_keys' );
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	}
	return 'none';
};
$ok( 'die' === $post( 'badnonce' ), 'save: a wrong nonce is refused' );
$ok( '' === insightweb_key( INSIGHTWEB_AMPLITUDE_KEY ), 'save: nothing was stored for the wrong nonce' );
$sub = wp_insert_user( array( 'user_login' => 'iw_amp_sub_' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
wp_set_current_user( $sub );
$ok( 'die' === $post( wp_create_nonce( 'insightweb_keys_save' ) ), 'save: a user without manage_options is refused, even with a valid nonce' );
$ok( '' === insightweb_key( INSIGHTWEB_AMPLITUDE_KEY ) && false === get_option( INSIGHTWEB_AMPLITUDE_OPTION ), 'save: nothing was stored for the subscriber' );
wp_set_current_user( $admin );
$ok( 'redirect' === $post( wp_create_nonce( 'insightweb_keys_save' ) ), 'save: an administrator with the nonce is saved and redirected' );
$ok( $key === insightweb_key( INSIGHTWEB_AMPLITUDE_KEY ), 'save: the key is stored with the other keys' );
$set = get_option( INSIGHTWEB_AMPLITUDE_OPTION );
$ok( is_array( $set ) && 'eu' === $set['region'] && true === $set['replay'] && false === $set['autocapture'], 'save: region EU, replay on, autocapture off (unticked)' );

// Head output with the saved key and settings.
$out = $head();
$ok( 2 === preg_match_all( '#<script type="text/plain" data-wugweb-consent="analytics"#', $out ), 'head: two inert tags' );
$ok( false !== strpos( $out, 'data-src="https://cdn.amplitude.com/script/' . $key . '.js"' ), 'head: the loader address carries the key' );
$ok( false !== strpos( $out, 'serverZone:"EU"' ) && false !== strpos( $out, 'autocapture:false' ), 'head: the saved region and switches reach the page' );
$ok( false === strpos( $out, '<script src=' ) && false === strpos( $out, ' src="' ), 'head: nothing is fetched before consent' );

// The saved key shows as saved on the row, never its value.
$html = $row();
$ok( false === strpos( $html, $key ), 'Connections: the saved key is never printed' );
$ok( false !== strpos( $html, 'iw_extra[amplitude][region]' ) && 1 === preg_match( '/<option value="eu"[^>]*selected/', $html ), 'Connections: the saved region is selected' );


// The theme still loads Amplitude: InsightWeb prints nothing and the row says so.
define( 'WUGWEB_AMPLITUDE_API_KEY', 'theme-key-value' );
$ok( '' === $head(), 'theme constant defined: nothing printed, whatever is saved' );
$html = $row();
$ok( false !== stripos( $html, 'theme is loading Amplitude' ) && false !== stripos( $html, 'remove' ), 'theme constant defined: the row says the theme is loading Amplitude and to remove it there' );
$ok( false === strpos( $html, 'theme-key-value' ), 'theme constant defined: its value is never printed' );

// Put the install back.
delete_option( INSIGHTWEB_AMPLITUDE_OPTION );
$keys = get_option( INSIGHTWEB_KEYS_OPTION, array() );
unset( $keys[ INSIGHTWEB_AMPLITUDE_KEY ] );
update_option( INSIGHTWEB_KEYS_OPTION, $keys, false );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $sub );

// Uninstall (the clean-up moved to includes/core/site-cleanup.php in PR 92): with "Delete this plugin's data" on, the Amplitude
// settings and the saved key go with the other InsightWeb options. A stand-in writes the backup, so no file is made.
require_once WP_PLUGIN_DIR . '/insightweb/includes/core/site-cleanup.php';
update_option( INSIGHTWEB_AMPLITUDE_OPTION, array( 'region' => 'eu', 'replay' => 0, 'autocapture' => 0 ), false );
update_option( INSIGHTWEB_KEYS_OPTION, array( INSIGHTWEB_AMPLITUDE_KEY => $key ), false );
update_option( 'insightweb_delete_data', 1 );
global $wpdb;
$has_row = function ( string $name ) use ( $wpdb ) {
	return null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};
$ok( $has_row( INSIGHTWEB_AMPLITUDE_OPTION ) && $has_row( INSIGHTWEB_KEYS_OPTION ), 'uninstall: both rows exist before the clean-up' );
$backed_up = array();
insightweb_uninstall_site(
	function ( $slug, $file, $keep, $prefixes, $tables ) use ( &$backed_up ) {
		$backed_up = $prefixes;
		return true;
	}
);
// The keys setting has a registered default, so get_option() returns an empty list for it even when the row is gone: ask the table.
$ok( ! $has_row( INSIGHTWEB_KEYS_OPTION ), 'uninstall: the saved keys option (with the Amplitude key) has no row left' );
$ok( ! $has_row( INSIGHTWEB_AMPLITUDE_OPTION ), 'uninstall: the Amplitude settings have no row left' );
$ok( in_array( 'insightweb_', $backed_up, true ) && 0 === strpos( INSIGHTWEB_AMPLITUDE_OPTION, 'insightweb_' ), 'uninstall: the option is under the prefix the clean-up and the backup both use' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
