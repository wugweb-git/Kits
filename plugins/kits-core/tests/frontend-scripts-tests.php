<?php
/**
 * Front-end scripts (includes/frontend-scripts.php): share.js and forms.js load only where their markup is printed
 * (the share bar, the Follow row, a form, a disclosure, a multi-step form), once however often it prints; analytics.js
 * loads only while analytics is on (a GTM container, or Site Kit's direct GA4 tag), never in the admin. A page with none
 * of these enqueues nothing.
 *
 * Usage: php plugins/kits-core/tests/frontend-scripts-tests.php
 *
 * @package kits-core
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.NamingConventions.PrefixAllGlobals, Universal.Files.SeparateFunctionsFromOO -- a command-line test runner with stand-ins.

require __DIR__ . '/wp-stubs.php';

$GLOBALS['t_enq']   = array();
$GLOBALS['t_admin'] = false;
$GLOBALS['t_login'] = false;
$GLOBALS['t_edit']  = false;
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $args = array() ) {
	$GLOBALS['t_enq'][ $handle ] = array( 'src' => $src, 'args' => $args );
}
function plugins_url( $p = '', $f = '' ) {
	return 'https://example.test/wp-content/plugins/kits-core/' . $p;
}
function is_admin() {
	return $GLOBALS['t_admin'];
}
function is_user_logged_in() {
	return $GLOBALS['t_login'];
}
function wp_doing_ajax() {
	return false;
}
function wp_get_environment_type() {
	return 'production';
}
function esc_attr__( $v, $d = '' ) {
	return $v;
}
function get_the_title( $id = 0 ) {
	return 'Title';
}
function sanitize_html_class( $c ) {
	return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c );
}
function __return_false() {
	return false;
}
function get_theme_file_path( $f = '' ) {
	return dirname( __DIR__, 3 ) . '/themes/kits-by-wugweb/' . $f;
}
function get_theme_file_uri( $f = '' ) {
	return 'https://example.test/wp-content/themes/kits-by-wugweb/' . $f;
}
function t_enq_reset() {
	$GLOBALS['t_enq'] = array();
}
function t_front_end() {
	t_enq_reset();
	do_action( 'wp_enqueue_scripts' );
	return array_keys( $GLOBALS['t_enq'] );
}

require dirname( __DIR__, 3 ) . '/themes/kits-by-wugweb/inc/core/frontend-scripts.php';

// ---- a page with none of the features enqueues nothing ----
t( array() === t_front_end(), 'a front-end page with no share bar enqueues nothing' );

// ---- share: enqueued by the markup that needs it ----
$src = file_get_contents( dirname( __DIR__, 3 ) . '/themes/kits-by-wugweb/inc/core/share.php' );
t( 2 === substr_count( $src, "kits_core_use_script( 'kits-core-share' )" ), 'share.php enqueues share.js from kits_share_html and kits_follow_html' );
// kits_follow_html / kits_share_html run here too (share.php has no outside dependencies for these two).
require dirname( __DIR__, 3 ) . '/themes/kits-by-wugweb/inc/core/share.php';
t_enq_reset();
kits_follow_html( array() );
t( array() === array_keys( $GLOBALS['t_enq'] ), 'an empty Follow row prints nothing and enqueues nothing' );
kits_follow_html( array( array( 'Instagram', 'https://instagram.com/x', 'instagram' ) ) );
kits_follow_html( array( array( 'Instagram', 'https://instagram.com/x', 'instagram' ) ) );
t( array( 'kits-core-share' ) === array_keys( $GLOBALS['t_enq'] ), 'a Follow row enqueues share.js once' );

t_enq_reset();
kits_share_html( 'https://example.test/p/', 'Title' );
t( array( 'kits-core-share' ) === array_keys( $GLOBALS['t_enq'] ), 'the share bar enqueues share.js' );

t_done();
