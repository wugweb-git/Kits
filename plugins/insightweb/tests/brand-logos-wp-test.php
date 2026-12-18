<?php
/**
 * Automatic icons (Context.dev, favicon) on a WordPress site, with the HTTP layer mocked (filter pre_http_request): no key and no network are used.
 * Run it on a local site only:  wp eval-file wp-content/plugins/insightweb/tests/brand-logos-wp-test.php
 * It saves and restores the options it touches and removes the attachments it makes.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_icon_fetch' ) ) {
	fwrite( STDERR, "Run with wp eval-file on a site where InsightWeb is active.\n" );
	exit( 1 );
}
$fail = 0;
$ok   = function ( $name, $cond ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		$fail++;
	}
};
$keep = array();
foreach ( array( INSIGHTWEB_LOGOS_OPTION, INSIGHTWEB_ICON_STATUS, INSIGHTWEB_CUSTOM_OPTION, INSIGHTWEB_KEYS_OPTION ) as $o ) {
	$keep[ $o ] = get_option( $o, null );
}
$png   = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
$calls = array();
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$calls, $png ) {
		$calls[] = $url;
		$res     = array( 'headers' => array(), 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => 200, 'message' => 'OK' ) );
		$authed  = 'Bearer ' . 'testkey' === ( $args['headers']['Authorization'] ?? '' );
		if ( 'https://api.context.dev/v1/org/usage' === $url ) { // the key check: the usage call, which spends no credit
			if ( ! $authed ) {
				$res['response']['code'] = 401;
				$res['body']             = '{}';
				return $res;
			}
			$res['body'] = '{}';
			return $res;
		}
		if ( 'https://api.context.dev/v1/brand/retrieve' === $url ) {
			if ( false !== strpos( (string) ( $args['body'] ?? '' ), 'nope.example' ) || ! $authed ) {
				$res['response']['code'] = 401;
				$res['body']             = '{}';
				return $res;
			}
			$res['body'] = wp_json_encode( array( 'brand' => array( 'logos' => array( array( 'url' => 'https://media.context.dev/id/icon.png', 'type' => 'icon', 'mode' => 'light' ) ) ) ) );
			return $res;
		}
		if ( 'https://media.context.dev/id/icon.png' === $url ) {
			$res['body'] = $png;
			return $res;
		}
		$res['response']['code'] = 404;
		$res['body']             = '';
		return $res;
	},
	10,
	3
);
wp_set_current_user( 1 );
delete_option( INSIGHTWEB_LOGOS_OPTION );
delete_option( INSIGHTWEB_ICON_STATUS );
delete_option( INSIGHTWEB_CUSTOM_OPTION );
update_option( INSIGHTWEB_KEYS_OPTION, array( 'INSIGHTWEB_CONTEXT_DEV_KEY' => 'testkey' ) );
$def = array( 'label' => 'Icon Demo', 'type' => 'key', 'value' => 'abc', 'site' => 'brand.example', 'icon' => 'key' );

$ok( 'key test: mocked 200', true === insightweb_key_test_contextdev( 'testkey' ) );
$ok( 'key test: refused key says 401', is_wp_error( $e = insightweb_key_test_contextdev( 'wrong' ) ) && false !== strpos( $e->get_error_message(), '401' ) );
$calls = array();
$r     = insightweb_custom_save( $def );
$ok( 'saving never fails because of the icon', ! is_wp_error( $r ) && 'custom-icon-demo' === $r['id'] );
$ids = insightweb_logo_ids();
$ok( 'saved with a website: the logo was fetched by itself', ! empty( $ids['custom-icon-demo'] ) && 'image/png' === get_post_mime_type( $ids['custom-icon-demo'] ) && 'fetched' === insightweb_logo_source( 'custom-icon-demo' ) );
$mine = array_values( array_filter( $calls, fn( $u ) => false === strpos( (string) $u, '/wp-content/uploads/' ) ) ); // a media offload plugin (R2, S3) may copy the saved logo: not ours
$ok( 'only the Context.dev hosts were called', 2 === count( $mine ) && 0 === count( array_filter( $mine, fn( $u ) => 0 !== strpos( (string) $u, 'https://api.context.dev/' ) && 0 !== strpos( (string) $u, 'https://media.context.dev/' ) ) ) );
$ok( 'resolver: the fetched logo shows for it', false !== strpos( (string) insightweb_brand_icon( 'custom-icon-demo', 'source', '', 'Icon Demo' ), (string) wp_get_attachment_image_url( $ids['custom-icon-demo'], 'thumbnail' ) ) );
$ok( 'resolver: a shipped icon comes first, under any of its ids', 'tile' === insightweb_logo_source( 'gsc' ) && 'tile' === insightweb_logo_source( 'search-console' ) && 'tile' === insightweb_logo_source( 'ga4' ) && 'tile' === insightweb_logo_source( 'analytics' ) && 'tile' === insightweb_logo_source( 'psi' ) && 'tile' === insightweb_logo_source( 'bing' ) );
$ok( 'a service with no file and no fetch shows the monogram', 'monogram' === insightweb_logo_source( 'mistral' ) );
$ok( 'a post that is not an attachment is refused', ! insightweb_logo_set( 'mistral', 1 ) );
insightweb_custom_remove( 'icon-demo' );
$ok( 'removing the integration removes its logo entry', empty( insightweb_logo_ids()['custom-icon-demo'] ) );

/* A refused key is reported with its real reason and the favicon is tried next; the next save retries (no lockout). */
$calls       = array();
$def['site'] = 'nope.example';
$r           = insightweb_custom_save( $def );
$ok( 'a failed fetch does not fail the save', ! is_wp_error( $r ) );
$s = insightweb_icon_status()['custom-icon-demo'] ?? array();
$ok( 'the real reason is kept (Context.dev refused the key)', empty( $s['ok'] ) && false !== strpos( (string) ( $s['message'] ?? '' ), 'Context.dev refused the key' ) );
$ok( 'the row shows the reason', false !== strpos( insightweb_icon_problem( 'custom-icon-demo' ), 'Context.dev refused the key' ) && false !== strpos( insightweb_icon_retry_button( 'custom-icon-demo' ), 'Retry icon' ) );
$ok( 'no Brandfetch text is shown in the reason', false === stripos( (string) ( $s['message'] ?? '' ), 'brandfetch' ) );
$calls = array();
$again = insightweb_icon_fetch( 'custom-icon-demo' );
$ok( 'retry asks again straight away (no 30-day lockout)', array() !== $calls && empty( $again['ok'] ) );
insightweb_custom_remove( 'icon-demo' );
$ok( 'unknown domain: says there is no website', false !== strpos( insightweb_icon_fetch( 'custom-nothing' )['message'], 'No website' ) );
foreach ( $ids as $id ) {
	wp_delete_attachment( $id, true );
}
foreach ( $keep as $o => $v ) {
	null === $v ? delete_option( $o ) : update_option( $o, $v );
}
echo $fail ? "$fail failed\n" : "logos (WordPress, mocked HTTP): all passed\n";
exit( $fail ? 1 : 0 );
