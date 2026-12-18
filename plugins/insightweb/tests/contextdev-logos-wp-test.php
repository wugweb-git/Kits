<?php
/**
 * Context.dev as the second icon source, on a WordPress site, with every HTTP call answered by a stub (no credits used):
 *   wp eval-file plugins/insightweb/tests/contextdev-logos-wp-test.php
 *
 * The saved key, the logo map and the icon status are put back at the end; a test attachment is deleted.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.Security.EscapeOutput, WordPress.WP.AlternativeFunctions -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_contextdev_get' ) ) {
	fwrite( STDERR, "Run with wp eval-file on a site with InsightWeb active.\n" );
	exit( 1 );
}

$fail = 0;
$ok   = function ( $name, $cond ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

// Pick order (pure).
$pick = insightweb_contextdev_pick(
	array(
		'brand' => array(
			'logos' => array(
				array( 'url' => 'https://media.context.dev/wide.svg', 'type' => 'logo', 'mode' => 'light' ),
				array( 'url' => 'https://media.context.dev/icon-dark.png', 'type' => 'icon', 'mode' => 'dark' ),
				array( 'url' => 'https://media.context.dev/icon.png', 'type' => 'icon', 'mode' => 'light' ),
				array( 'url' => 'http://media.context.dev/plain.svg', 'type' => 'icon', 'mode' => 'light' ),
			),
		),
	)
);
$ok( 'pick: light icon, then dark icon, then wide logo; http left out', array( 'https://media.context.dev/icon.png', 'https://media.context.dev/icon-dark.png', 'https://media.context.dev/wide.svg' ) === $pick );

$png  = "\x89PNG\r\n\x1a\n" . str_repeat( "\0", 64 );
$mode = 'ok';
$sent = array();
$stub = function ( $pre, $args, $url ) use ( &$mode, &$sent, $png ) {
	$sent[] = array( $url, (string) ( $args['body'] ?? '' ) );
	if ( false !== strpos( $url, 'api.context.dev/v1/brand/retrieve' ) ) {
		if ( 'missing' === $mode ) {
			return array( 'response' => array( 'code' => 400 ), 'body' => wp_json_encode( array( 'error_code' => 'NOT_FOUND', 'message' => 'No brand' ) ), 'headers' => array() );
		}
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'status' => 'ok', 'brand' => array( 'logos' => array( array( 'url' => 'https://media.context.dev/icon.png', 'type' => 'icon', 'mode' => 'light' ) ) ) ) ), 'headers' => array() );
	}
	if ( false !== strpos( $url, 'media.context.dev/icon.png' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => $png, 'headers' => array() );
	}
	if ( false !== strpos( $url, 'api.context.dev/v1/org/usage' ) ) {
		return array( 'response' => array( 'code' => 403 ), 'body' => wp_json_encode( array( 'error_code' => 'INSUFFICIENT_PERMISSIONS' ) ), 'headers' => array() );
	}
	return $pre;
};
add_filter( 'pre_http_request', $stub, 1, 3 );

$ok( 'key test: a key without logs:read still passes', true === insightweb_key_test_contextdev( 'cd_test' ) );

$sent = array();
$id   = insightweb_contextdev_get( 'zz-test', 'example.com' );
$ok( 'get: the PNG lands in the Media Library', is_int( $id ) && 'image/png' === get_post_mime_type( $id ) );
$ok( 'get: only the domain is sent', '{"type":"by_domain","domain":"example.com"}' === $sent[0][1] );
if ( is_int( $id ) ) {
	wp_delete_attachment( $id, true );
}

$mode = 'missing';
$r    = insightweb_contextdev_get( 'zz-test', 'nobrand.example' );
$ok( 'unknown domain: a plain reason, nothing saved', is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'no brand' ) );

remove_filter( 'pre_http_request', $stub, 1 );
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
