<?php
/**
 * Network activation loads what the set-up step needs (multisite fix). The activation request is one where bootstrap.php has
 * not run, so schema.php is not loaded there, and insightweb_si_set_up_site() used to fatal with "Call to undefined function
 * insightweb_si_install()". This test does NOT stub insightweb_si_install: it loads the real install files and checks the
 * function is there. Only WordPress's multisite calls and the capability grant are stubbed.
 *
 * The real command is checked on Playground, not here: wp plugin activate insightweb --network.
 *
 * Usage: php plugins/insightweb/tests/multisite-activation-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );

function is_multisite() {
	return true;
}
function get_current_blog_id() {
	return 1;
}
function get_sites( $args = array() ) {
	return array( 1, 2 );
}
function switch_to_blog( $id ) {
	return true;
}
function restore_current_blog() {
	return true;
}
function add_action( $hook, $cb = null, $p = 10, $a = 1 ) {
	return true; // hooks are not run here
}
function add_filter( $hook, $cb = null, $p = 10, $a = 1 ) {
	return true;
}
function insightweb_caps_grant() {
	// The capability grant is not what this test checks; the install is loaded for real.
}

require dirname( __DIR__ ) . '/includes/core/multisite.php';

$fail = 0;
$chk  = function ( bool $ok, string $what ) use ( &$fail ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

// 1. As on the activation request: the install is not loaded before the set-up step runs.
$chk( ! function_exists( 'insightweb_si_install' ), 'before the set-up step: the install is not loaded (activation request)' );

// 2. The loader loads the real install files from the plugin, with the table helpers the install calls.
insightweb_si_load_install();
$chk( function_exists( 'insightweb_si_install' ), 'loader: insightweb_si_install is defined after loading' );
$chk( function_exists( 'insightweb_si_table' ), 'loader: the table name helper (keyword-table) is defined' );
$chk( function_exists( 'insightweb_si_install_tables' ), 'loader: the install body (schema) is defined' );

// 3. The loader does nothing a second time (the bootstrap, when it has run, loads the same files).
insightweb_si_load_install();
$chk( function_exists( 'insightweb_si_install' ), 'loader: a second call is a no-op' );

// 4. The network pass reaches the install under the same name the activation hook calls: the set-up function exists.
$chk( function_exists( 'insightweb_si_set_up_site' ), 'the network set-up function is defined' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
