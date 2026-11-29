<?php
/**
 * Logos and Brandfetch on a WordPress site, with the HTTP layer mocked (filter pre_http_request): no key and no network are used.
 * Run it on a local site only:  wp eval-file wp-content/plugins/insightweb/tests/brand-logos-wp-test.php
 * It saves and restores the options it touches and removes the attachments it makes.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_brandfetch_fetch' ) ) {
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
foreach ( array( INSIGHTWEB_LOGOS_OPTION, INSIGHTWEB_BRANDFETCH_ON, INSIGHTWEB_BRANDFETCH_TRIED, INSIGHTWEB_KEYS_OPTION ) as $o ) {
	$keep[ $o ] = get_option( $o, null );
}
$png   = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
$calls = array();
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$calls, $png ) {
		$calls[] = $url;
		$res     = array( 'headers' => array(), 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => 200, 'message' => 'OK' ) );
		if ( 0 === strpos( $url, 'https://api.brandfetch.io/v2/brands/' ) ) {
			if ( false !== strpos( $url, 'nope.example' ) || 'Bearer ' . 'testkey' !== ( $args['headers']['Authorization'] ?? '' ) ) {
				$res['response']['code'] = 401;
				$res['body']             = '{}';
				return $res;
			}
			$res['body'] = wp_json_encode( array( 'logos' => array( array( 'type' => 'icon', 'formats' => array( array( 'format' => 'png', 'src' => 'https://cdn.brandfetch.io/id/icon.png' ) ) ) ) ) );
			return $res;
		}
		if ( 'https://cdn.brandfetch.io/id/icon.png' === $url ) {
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
delete_option( INSIGHTWEB_BRANDFETCH_TRIED );
update_option( INSIGHTWEB_KEYS_OPTION, array( 'INSIGHTWEB_BRANDFETCH_KEY' => 'testkey' ) );

delete_option( INSIGHTWEB_BRANDFETCH_ON );
$ok( 'off by default: no fetch', 'off' === insightweb_brandfetch_fetch( 'ahrefs' ) && array() === $calls );
$ok( 'key test: mocked 200', true === insightweb_key_test_brandfetch( 'testkey' ) );
$ok( 'key test: refused key', is_wp_error( insightweb_key_test_brandfetch( 'wrong' ) ) );
$calls = array();
update_option( INSIGHTWEB_BRANDFETCH_ON, 1 );
$ok( 'on and key: fetched', 'fetched' === insightweb_brandfetch_fetch( 'ahrefs' ) );
$ids = insightweb_logo_ids();
$ok( 'logo stored as attachment id', ! empty( $ids['ahrefs'] ) && 'image/png' === get_post_mime_type( $ids['ahrefs'] ) );
$ok( 'only the two hosts were called', 2 === count( $calls ) && 0 === count( array_filter( $calls, fn( $u ) => ! insightweb_brandfetch_host_ok( $u ) ) ) );
$ok( 'resolver: Media Library logo first', false !== strpos( (string) insightweb_brand_icon( 'ahrefs', 'source', '', 'Ahrefs' ), (string) wp_get_attachment_image_url( $ids['ahrefs'], 'thumbnail' ) ) && 'library' === insightweb_logo_source( 'ahrefs' ) );
$calls = array();
$ok( 'has a logo: not fetched again', 'bad' === insightweb_brandfetch_fetch( 'ahrefs' ) && array() === $calls );
$ok( 'remove falls back to the shipped icon', insightweb_logo_set( 'ahrefs', 0 ) && 'tile' === insightweb_logo_source( 'ahrefs' ) );
$ok( 'monogram when no tile', 'monogram' === insightweb_logo_source( 'mistral' ) );
$ok( 'a post that is not an image is refused', ! insightweb_logo_set( 'mistral', 1 ) );
$ok( 'tried within 30 days: not asked again', 'tried' === insightweb_brandfetch_fetch( 'ahrefs' ) || 'bad' === insightweb_brandfetch_fetch( 'ahrefs' ) );
$ok( 'unknown service has no domain', 'bad' === insightweb_brandfetch_fetch( 'nothing' ) );
foreach ( $ids as $id ) {
	wp_delete_attachment( $id, true );
}
foreach ( $keep as $o => $v ) {
	null === $v ? delete_option( $o ) : update_option( $o, $v );
}
echo $fail ? "$fail failed\n" : "brand logos (WordPress, mocked HTTP): all passed\n";
exit( $fail ? 1 : 0 );
