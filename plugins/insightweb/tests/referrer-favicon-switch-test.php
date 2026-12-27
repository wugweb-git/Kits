<?php
/**
 * Unit tests for referrer favicon/logo switch (insightweb_ref_icons_on, default on).
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter() {}
}
$GLOBALS['rf_opts'] = array();
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $k, $default = false ) {
		return array_key_exists( $k, $GLOBALS['rf_opts'] ) ? $GLOBALS['rf_opts'][ $k ] : $default;
	}
}
if ( ! function_exists( 'wp_get_attachment_image_url' ) ) {
	function wp_get_attachment_image_url( $id, $size = 'thumbnail' ) {
		return $id ? "https://example.com/icon-$id.png" : '';
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $u ) { return (string) $u; }
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $s ) { return (string) $s; }
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $s ) { return (string) $s; }
}
if ( ! function_exists( 'insightweb_brand_icon' ) ) {
	function insightweb_brand_icon( $id, $label = '', $html = '', $host = '' ) {
		return '' !== (string) $html ? (string) $html : '<span class="monogram">' . $id . '</span>';
	}
}

require_once dirname( __DIR__ ) . '/includes/integrations/referrer-icons.php';

$pass = 0;
$fail = 0;
function rf_ok( bool $cond, string $name ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "ok   $name\n";
	} else {
		++$fail;
		echo "FAIL $name\n";
	}
}

rf_ok( true === insightweb_si_ref_icons_enabled(), 'favicon/logo switch defaults to enabled (true)' );

$GLOBALS['rf_opts'][ INSIGHTWEB_SI_REF_ICONS ] = array( 'reddit.com' => 42 );
$on_html = insightweb_si_ref_icon( 'reddit.com' );
rf_ok( false !== strpos( $on_html, 'icon-42.png' ), 'shows stored favicon/logo when switch is enabled' );

$GLOBALS['rf_opts'][ INSIGHTWEB_SI_REF_ICONS_ON ] = 0;
rf_ok( false === insightweb_si_ref_icons_enabled(), 'switch turns off cleanly when set to 0' );
$off_html = insightweb_si_ref_icon( 'reddit.com' );
rf_ok( false === strpos( $off_html, 'icon-42.png' ), 'hides stored favicon/logo and uses fallback when switch is off' );

$schema_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/db/schema.php' );
rf_ok( false !== strpos( $schema_src, 'insightweb_ref_icons_on' ), 'schema.php cleans up insightweb_ref_icons_on on reset/uninstall' );

echo "\nTotal: $pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
