<?php
/**
 * A fetched SVG logo on a WordPress site (A32), with the HTTP layer mocked (filter pre_http_request): no key of the owner's
 * and no network are used, and every file is made up here. A hostile file must store nothing (no attachment, no file in the
 * uploads folder); a hostile file that still draws is stored only in its cleaned form; a clean file is stored, kept as the
 * logo of a service and shown through insightweb_brand_icon() as an img tag.
 *
 * RUN ON A THROWAWAY INSTALL ONLY (it writes to the uploads folder and saves a made-up test key in an option, restored at the end):
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/svg-logo-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_contextdev_get' ) ) {
	fwrite( STDERR, "Run with wp eval-file on a throwaway site where InsightWeb is active.\n" );
	exit( 1 );
}
$fail = 0;
$ok   = function ( $name, $cond ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
$keep = array();
foreach ( array( INSIGHTWEB_LOGOS_OPTION, INSIGHTWEB_KEYS_OPTION ) as $o ) {
	$keep[ $o ] = get_option( $o, null );
}
update_option( INSIGHTWEB_KEYS_OPTION, array( 'INSIGHTWEB_CONTEXT_DEV_KEY' => 'testkey' ) );
delete_option( INSIGHTWEB_LOGOS_OPTION );

$ns    = 'xmlns="http://www.w3.org/2000/svg"';
$shape = '<path d="M2 2h20v20H2z" fill="#336699"/>';
$files = array(
	'script-only'  => '<svg ' . $ns . '><script>alert(1)</script></svg>',
	'malformed'    => '<svg/onload=alert(1)>' . $shape . '</svg>',
	'doctype'      => '<!DOCTYPE svg [<!ENTITY a "x">]><svg ' . $ns . '>' . $shape . '</svg>',
	'drawing-bad'  => '<svg ' . $ns . ' onload="alert(1)" viewBox="0 0 24 24"><script>alert(1)</script><a href="https://evil.example/x">' . $shape . '</a></svg>',
	'clean'        => '<svg ' . $ns . ' viewBox="0 0 24 24" width="24" height="24"><title>Made-up mark</title>' . $shape . '<circle cx="12" cy="12" r="4" fill="#ffffff"/></svg>',
);
$serve = 'script-only';
$calls = array();
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$calls, &$serve, $files ) {
		$calls[] = $url;
		$res     = array( 'headers' => array(), 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => 200, 'message' => 'OK' ) );
		if ( 'https://api.context.dev/v1/brand/retrieve' === $url ) {
			$res['body'] = wp_json_encode( array( 'brand' => array( 'logos' => array( array( 'url' => 'https://media.context.dev/made-up/mark.svg', 'type' => 'icon', 'mode' => 'light' ) ) ) ) );
			return $res;
		}
		if ( 'https://media.context.dev/made-up/mark.svg' === $url ) {
			$res['body'] = $files[ $serve ];
			return $res;
		}
		$res['response']['code'] = 404;
		$res['body']             = '';
		return $res;
	},
	10,
	3
);

$count = function () {
	global $wpdb;
	$up = wp_upload_dir();
	return array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_title = 'Logo svgdemo'" ), count( (array) glob( $up['path'] . '/logo-svgdemo*' ) ) );
};
$made = array();

// Nothing is stored for a file the cleaner refuses.
foreach ( array( 'script-only', 'malformed', 'doctype' ) as $name ) {
	$serve  = $name;
	$before = $count();
	$r      = insightweb_contextdev_get( 'svgdemo', 'brand.example' );
	$ok( "hostile $name: no logo is made", is_wp_error( $r ) );
	$ok( "hostile $name: no attachment and no file in uploads", $before === $count() && array( 0, 0 ) === $count() );
}

// A hostile file that still draws is stored only in its cleaned form.
$serve = 'drawing-bad';
$r     = insightweb_contextdev_get( 'svgdemo', 'brand.example' );
$ok( 'hostile but drawing: stored', ! is_wp_error( $r ) && (int) $r > 0 );
if ( ! is_wp_error( $r ) ) {
	$made[] = (int) $r;
	$bytes  = (string) file_get_contents( (string) get_attached_file( (int) $r ) );
	$ok( 'hostile but drawing: the stored bytes are the cleaned file', $bytes === insightweb_svg_clean( $files['drawing-bad'] ) );
	$ok( 'hostile but drawing: no script, no event attribute, no outside address in the file', 1 !== preg_match( '/script|onload|evil\.example|<a\b/i', $bytes ) && false !== strpos( $bytes, '<path' ) );
	wp_delete_attachment( (int) $r, true );
}

// A clean made-up file is stored, kept as the logo, and shown.
$serve = 'clean';
$r     = insightweb_contextdev_get( 'svgdemo', 'brand.example' );
$ok( 'clean: stored as an attachment of type image/svg+xml', ! is_wp_error( $r ) && 'image/svg+xml' === get_post_mime_type( (int) $r ) );
if ( ! is_wp_error( $r ) ) {
	$made[] = (int) $r;
	$bytes  = (string) file_get_contents( (string) get_attached_file( (int) $r ) );
	$ok( 'clean: the stored bytes are the rebuilt file', $bytes === insightweb_svg_clean( $files['clean'] ) && false !== strpos( $bytes, 'Made-up mark' ) );
	$ok( 'clean: kept as the logo of the service', insightweb_logo_set( 'svgdemo', (int) $r ) && (int) ( insightweb_logo_ids()['svgdemo'] ?? 0 ) === (int) $r );
	$url  = (string) wp_get_attachment_image_url( (int) $r, 'thumbnail' );
	$html = (string) insightweb_brand_icon( 'svgdemo', 'source', '', 'Svg Demo' );
	$ok( 'clean: shown as an img tag with the file address, never inline', '' !== $url && '.svg' === substr( strtok( $url, '?' ), -4 ) && 0 === strpos( $html, '<img ' ) && false !== strpos( $html, 'src="' . esc_url( $url ) . '"' ) && false === strpos( $html, '<svg' ) );
}

$mine = array_filter( $calls, fn( $u ) => false === strpos( (string) $u, '/wp-content/uploads/' ) );
$ok( 'only the Context.dev hosts were called', array() === array_filter( $mine, fn( $u ) => 0 !== strpos( (string) $u, 'https://api.context.dev/' ) && 0 !== strpos( (string) $u, 'https://media.context.dev/' ) ) );

foreach ( $made as $id ) {
	wp_delete_attachment( $id, true );
}
foreach ( $keep as $o => $v ) {
	null === $v ? delete_option( $o ) : update_option( $o, $v );
}
$ok( 'cleaned up: no attachment and no file left', array( 0, 0 ) === $count() );
echo $fail ? "$fail failed\n" : "svg logos (WordPress, mocked HTTP): all passed\n";
exit( $fail ? 1 : 0 );
