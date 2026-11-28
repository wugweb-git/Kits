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
function t_enq_reset() {
	$GLOBALS['t_enq'] = array();
}
function t_front_end() {
	t_enq_reset();
	do_action( 'wp_enqueue_scripts' );
	return array_keys( $GLOBALS['t_enq'] );
}

require dirname( __DIR__ ) . '/includes/frontend-scripts.php';
require dirname( __DIR__ ) . '/includes/analytics.php';
require dirname( __DIR__ ) . '/includes/form-kit.php';

// ---- a page with none of the features enqueues nothing ----
t( array() === t_front_end(), 'a front-end page with no analytics, share or form enqueues nothing' );

// ---- share and forms: enqueued by the markup that needs them ----
t_enq_reset();
kits_disclosure( 'x', 'Open', '<p>body</p>' );
t( array( 'kits-core-forms' ) === array_keys( $GLOBALS['t_enq'] ), 'a disclosure enqueues forms.js only' );
$a = $GLOBALS['t_enq']['kits-core-forms'];
t( true === ( $a['args']['in_footer'] ?? null ) && 'defer' === ( $a['args']['strategy'] ?? '' ), 'forms.js: in the footer, deferred' );
t( false !== strpos( $a['src'], 'assets/js/forms.js' ), 'forms.js: the right file' );
t_enq_reset();
kits_form_steps( array( array( 'One', '' ), array( 'Two', '' ) ), 'Send' );
t( array( 'kits-core-forms' ) === array_keys( $GLOBALS['t_enq'] ), 'a multi-step form enqueues forms.js only' );
t_enq_reset();
kits_disclosure( 'y', 'Open', '' );
kits_disclosure( 'z', 'Open', '' );
t( 1 === count( $GLOBALS['t_enq'] ), 'two forms on a page enqueue the script once' );

$src = file_get_contents( dirname( __DIR__ ) . '/includes/share.php' );
t( 2 === substr_count( $src, "kits_core_use_script( 'kits-core-share' )" ), 'share.php enqueues share.js from kits_share_html and kits_follow_html' );
$src = file_get_contents( dirname( __DIR__ ) . '/includes/forms.php' );
t( false !== strpos( $src, "kits_core_use_script( 'kits-core-forms' )" ), 'forms.php enqueues forms.js from kits_form_open' );
$src = file_get_contents( dirname( __DIR__ ) . '/includes/forms/fluentforms.php' );
t( false !== strpos( $src, "kits_core_use_script( 'kits-core-forms' )" ), 'the Fluent Forms wrapper enqueues forms.js' );

// kits_follow_html / kits_share_html run here too (share.php has no outside dependencies for these two).
require dirname( __DIR__ ) . '/includes/share.php';
t_enq_reset();
kits_follow_html( array() );
t( array() === array_keys( $GLOBALS['t_enq'] ), 'an empty Follow row prints nothing and enqueues nothing' );
kits_follow_html( array( array( 'Instagram', 'https://instagram.com/x', 'instagram' ) ) );
kits_follow_html( array( array( 'Instagram', 'https://instagram.com/x', 'instagram' ) ) );
t( array( 'kits-core-share' ) === array_keys( $GLOBALS['t_enq'] ), 'a Follow row enqueues share.js once' );

t_enq_reset();
kits_share_html( 'https://example.test/p/', 'Title' );
t( array( 'kits-core-share' ) === array_keys( $GLOBALS['t_enq'] ), 'the share bar enqueues share.js' );

// ---- analytics ----
t( array() === t_front_end(), 'no GTM and no Site Kit: no analytics.js' );
$GLOBALS['t_opts']['googlesitekit_analytics-4_settings'] = array( 'useSnippet' => true );
t( array( 'kits-core-analytics' ) === t_front_end(), 'Site Kit places GA4 directly: analytics.js loads' );
$GLOBALS['t_login']              = true;
$GLOBALS['t_caps']['edit_posts'] = true;
t( array() === t_front_end(), 'logged-in staff are not counted: no analytics.js' );
$GLOBALS['t_login'] = false;
$GLOBALS['t_admin'] = true;
t( array() === t_front_end(), 'never in the admin' );
$GLOBALS['t_admin']                    = false;
$GLOBALS['t_opts']['kits_ga4_via_gtm'] = 1;
t( array() === t_front_end(), 'GA4 only inside a container that is not placed: off' );
add_filter( 'kits_gtm_id', fn() => 'GTM-ABC123' );
add_filter( 'kits_analytics_hosts', fn() => 'example.test' );
t( array( 'kits-core-analytics' ) === t_front_end(), 'the site\'s own GTM container: analytics.js loads' );
add_filter( 'kits_core_analytics_script', '__return_false' );
t( array() === t_front_end(), 'the kits_core_analytics_script filter can force it off' );

t_done();
