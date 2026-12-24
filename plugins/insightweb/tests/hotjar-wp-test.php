<?php
/**
 * The Hotjar tag on a WordPress install: the head output (front end only), the Connections row, and the save (nonce and capability).
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It saves a test Site ID and creates one test user. Run with wp eval-file, on an install with
 * InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/hotjar-wp-test.php
 *
 * It proves: nothing is printed without a Site ID, or with one that is not digits only; a saved Site ID prints one inert tag on
 * wp_head at priority 3 (type text/plain, data-wugweb-consent="analytics"), and never in the admin; the Connections row shows
 * the field, says it is not set up yet while empty, and says the tag runs only after a consent tool allows analytics; the save
 * needs the nonce and manage_options and stores the ID with the other keys; the wp-config.php constant wins over the saved ID;
 * and with "Delete this plugin's data" on, the saved ID goes with the other InsightWeb options.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
if ( ! function_exists( 'insightweb_hotjar_tag' ) ) {
	echo "FAIL InsightWeb is not active, or the Hotjar tag is not loaded\n";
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
	insightweb_hotjar_print();
	return (string) ob_get_clean();
};
$row = function (): string {
	ob_start();
	do_action( 'insightweb_si_settings_rows' );
	return (string) ob_get_clean();
};
$put = function ( string $value ) {
	$keys                          = get_option( INSIGHTWEB_KEYS_OPTION, array() );
	$keys[ INSIGHTWEB_HOTJAR_KEY ] = $value;
	update_option( INSIGHTWEB_KEYS_OPTION, $keys, false );
};
$drop = function () {
	$keys = get_option( INSIGHTWEB_KEYS_OPTION, array() );
	unset( $keys[ INSIGHTWEB_HOTJAR_KEY ] );
	update_option( INSIGHTWEB_KEYS_OPTION, $keys, false );
};

$id    = '7654321';
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID;
wp_set_current_user( $admin );
$drop();

$ok( 3 === has_action( 'wp_head', 'insightweb_hotjar_print' ), 'the tag is printed on wp_head at priority 3' );
$ok( 'INSIGHTWEB_HOTJAR_SITE_ID' === INSIGHTWEB_HOTJAR_KEY, 'the wp-config.php constant is INSIGHTWEB_HOTJAR_SITE_ID' );

// No ID: nothing, and the row is there to add one, and says it is not set up yet.
$ok( '' === $head(), 'no Site ID: nothing printed' );
$html = $row();
$ok( false !== strpos( $html, 'name="keys[' . INSIGHTWEB_HOTJAR_KEY . ']"' ), 'Connections: the Site ID field is on the row' );
$ok( false !== stripos( $html, 'Hotjar Site ID' ), 'Connections: the row is named Hotjar Site ID' );
$ok( 1 === preg_match( '#aria-label="[^"]*Hotjar Site ID[^"]*"#', $html ), 'Connections: the field has a name for assistive technology' );
$ok( false !== stripos( $html, 'runs only after a consent tool allows analytics' ), 'Connections: the row says the tag runs only after a consent tool allows analytics' );
$ok( false !== strpos( $html, 'Not set' ) || false !== strpos( $html, 'Not connected' ), 'Connections: an empty row says Not set or Not connected' );
$ok( false === stripos( $html, 'name="iw_extra[hotjar]' ), 'Connections: no extra options, the tag only' );

// Save: the nonce and the capability. A redirect and a refusal are turned into exceptions.
add_filter( 'wp_redirect', function ( $l ) { throw new RuntimeException( 'redirect' ); } );
add_filter( 'wp_die_handler', function () { return function () { throw new RuntimeException( 'die' ); }; } );
$post = function ( string $nonce, string $value ) {
	$_POST    = array(
		'action'   => 'insightweb_save_keys',
		'_wpnonce' => $nonce,
		'keys'     => array( INSIGHTWEB_HOTJAR_KEY => $value ),
	);
	$_REQUEST = $_POST;
	try {
		do_action( 'admin_post_insightweb_save_keys' );
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	}
	return 'none';
};
$ok( 'die' === $post( 'badnonce', $id ), 'save: a wrong nonce is refused' );
$ok( '' === insightweb_key( INSIGHTWEB_HOTJAR_KEY ), 'save: nothing was stored for the wrong nonce' );
$sub = wp_insert_user( array( 'user_login' => 'iw_hj_sub_' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
wp_set_current_user( $sub );
$ok( 'die' === $post( wp_create_nonce( 'insightweb_keys_save' ), $id ), 'save: a user without manage_options is refused, even with a valid nonce' );
$ok( '' === insightweb_key( INSIGHTWEB_HOTJAR_KEY ), 'save: nothing was stored for the subscriber' );
wp_set_current_user( $admin );
$ok( 'redirect' === $post( wp_create_nonce( 'insightweb_keys_save' ), $id ), 'save: an administrator with the nonce is saved and redirected' );
$ok( $id === insightweb_key( INSIGHTWEB_HOTJAR_KEY ), 'save: the Site ID is stored with the other keys' );

// Head output with the saved ID: one inert tag, front end only.
$out = $head();
$ok( 1 === preg_match_all( '#<script type="text/plain" data-wugweb-consent="analytics" data-insightweb-hotjar="tag">#', $out ), 'head: one inert tag, held for analytics consent' );
$ok( false !== strpos( $out, 'hjid:' . $id . ',hjsv:6' ), 'head: the saved Site ID and the version reach the page' );
$ok( false !== strpos( $out, "'https://static.hotjar.com/c/hotjar-','.js?sv='" ), 'head: the loader address is Hotjar\'s' );
$ok( false === strpos( $out, '<script src=' ) && false === strpos( $out, ' src="' ), 'head: nothing is fetched before consent' );
ob_start();
do_action( 'wp_head' );
$all = (string) ob_get_clean();
$ok( 1 === substr_count( $all, 'data-insightweb-hotjar="tag"' ), 'wp_head: the tag is printed once by the hook' );

// Never in the admin.
set_current_screen( 'dashboard' );
$ok( is_admin() && '' === $head(), 'admin: nothing is printed in the admin, whatever is saved' );
set_current_screen( 'front' );

// The saved ID shows as saved on the row; its value is not printed in the field.
$html = $row();
$ok( false === strpos( $html, 'value="' . $id . '"' ), 'Connections: the saved ID is never printed in a field' );
$ok( false !== strpos( $html, 'Saved' ), 'Connections: a saved row says Saved' );

// An ID that is not digits only prints nothing, even when it is saved.
// (the keys setting strips white space on save, so a space is not tried here: "12 34" is stored as 1234, which is a valid ID.)
foreach ( array( 'abc1234', '12-34', '1234567"};alert(1)//', '0' ) as $bad ) {
	$put( $bad );
	$ok( '' === $head(), 'saved but invalid (' . $bad . '): nothing printed' );
}
$put( $id );
$ok( '' !== $head(), 'valid again: printed' );

// The Check button: the shape of the ID, and nothing sent to Hotjar.
$ok( is_array( insightweb_hotjar_key_test( $id ) ) && false !== stripos( insightweb_hotjar_key_test( $id )['message'], 'Nothing was sent to Hotjar' ), 'check: a valid ID passes, and the message says nothing was sent' );
$ok( is_wp_error( insightweb_hotjar_key_test( 'abc' ) ), 'check: a value that is not digits only is refused with a message' );

// Put the install back.
$drop();
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $sub );

// Uninstall: with "Delete this plugin's data" on, the saved ID goes with the other InsightWeb options (the clean-up is in includes/core/site-cleanup.php).
require_once WP_PLUGIN_DIR . '/insightweb/includes/core/site-cleanup.php';
update_option( INSIGHTWEB_KEYS_OPTION, array( INSIGHTWEB_HOTJAR_KEY => $id ), false );
update_option( 'insightweb_delete_data', 1 );
global $wpdb;
$has_row = function ( string $name ) use ( $wpdb ) {
	return null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};
$ok( $has_row( INSIGHTWEB_KEYS_OPTION ), 'uninstall: the keys row (with the Site ID) exists before the clean-up' );
insightweb_uninstall_site(
	function ( $slug, $file, $keep, $prefixes, $tables ) {
		return true;
	}
);
$ok( ! $has_row( INSIGHTWEB_KEYS_OPTION ), 'uninstall: the saved keys option (with the Hotjar Site ID) has no row left' );

// The wp-config.php constant wins over a saved ID (a constant cannot be undefined, so this is last).
$put( '1111111' );
define( 'INSIGHTWEB_HOTJAR_SITE_ID', '2222222' );
$out = $head();
$ok( false !== strpos( $out, 'hjid:2222222,' ) && false === strpos( $out, '1111111' ), 'constant: the wp-config.php Site ID is the one printed, not the saved one' );
$html = $row();
$ok( false !== stripos( $html, 'wp-config.php' ), 'constant: the row says it is set in wp-config.php' );
$drop();

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
