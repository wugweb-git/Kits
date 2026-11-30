<?php
/**
 * Tests DirectoryWeb in standalone mode (without Kits Core).
 * Verifies standalone fallbacks, UI helper functions, and REST callbacks.
 *
 * Usage: php plugins/directoryweb/tests/directoryweb-standalone-test.php
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Minimal WordPress function stubs for standalone CLI execution.
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $n ) {
		return number_format( (float) $n );
	}
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $t ) {
		return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $t ) {
		return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $u ) {
		return filter_var( $u, FILTER_SANITIZE_URL ) ?: '';
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $fmt, $ts = null ) {
		return date( $fmt, $ts ?: time() );
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $opt, $default = false ) {
		static $opts = array();
		return $opts[ $opt ] ?? $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $opt, $val ) {
		return true;
	}
}
if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in() {
		return true;
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		return 'manage_directoryweb' === $cap || 'manage_options' === $cap;
	}
}
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;
		public function __construct( $c = '', $m = '', $d = array() ) {
			$this->code = $c;
			$this->message = $m;
			$this->data = $d;
		}
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action = -1 ) {
		return 'valid_nonce' === $nonce && 'wp_rest' === $action;
	}
}
if ( ! function_exists( 'rest_get_authenticated_app_password' ) ) {
	function rest_get_authenticated_app_password() {
		return $GLOBALS['mock_app_password'] ?? null;
	}
}

// Load the standalone compatibility layer.
$GLOBALS['dw_test_filters'] = array();
function add_filter( $h, $cb ) { $GLOBALS['dw_test_filters'][ $h ][] = $cb; }
function apply_filters( $h, $v ) { foreach ( $GLOBALS['dw_test_filters'][ $h ] ?? array() as $cb ) { $v = $cb( $v ); } return $v; }
require dirname( __DIR__ ) . '/includes/core/helpers.php';

$fails = 0;
$count = 0;

function check( $ok, $name ) {
	global $fails, $count;
	++$count;
	if ( ! $ok ) {
		++$fails;
		echo 'FAIL: ' . $name . "\n";
	}
}

// 1. Check primitives.
check( strpos( directoryweb_count( 42 ), '42' ) !== false, 'directoryweb_count returns formatted count' );
check( strpos( directoryweb_icon( 'map-pin' ), '<svg class="directoryweb-ico directoryweb-ico--map-pin"' ) !== false && strpos( directoryweb_icon( 'map-pin' ), 'aria-hidden="true"' ) !== false, 'directoryweb_icon renders inline svg' );
check( false !== strpos( directoryweb_icon( 'no-such-icon' ), '<circle' ) && false === strpos( directoryweb_icon( 'x' ), 'kit-' ), 'directoryweb_icon: unknown names fall back to a generic dot, no theme classes' );
$front_css = file_get_contents( dirname( __DIR__ ) . '/assets/public/front.css' );
check( false !== strpos( $front_css, '.directoryweb-btn' ) && false !== strpos( $front_css, '--directoryweb-ink:' ) && ! preg_match( '/(?<![\w-])kit-|--kit-/', $front_css . file_get_contents( dirname( __DIR__ ) . '/assets/public/directory-map.css' ) ), 'front stylesheet ships its own classes and variables, no theme ones' );
check( strpos( directoryweb_date( '2026-11-23', 'Y-m-d' ), '2026-11-23' ) !== false, 'directoryweb_date formats date time tag' );

// 2. Check table renderer fallback.
ob_start();
directoryweb_simple_table( 'test-table', array( 'name' => 'Name', 'val' => 'Value' ), array( array( 'name' => 'Item 1', 'val' => '100' ) ) );
$table_html = ob_get_clean();
check( strpos( $table_html, 'test-table' ) !== false, 'directoryweb_simple_table renders table' );
check( strpos( $table_html, 'Item 1' ) !== false, 'directoryweb_simple_table renders row data' );

// 3. Check phone normalisation.
// Neutral default: no calling code, 6 to 15 digits, saved as typed.
check( '' === directoryweb_phone_settings()['code'] && 0 === directoryweb_phone_settings()['group'], 'phone: no calling code and no grouping by default' );
check( '442079460958' === directoryweb_ff_phone10( '+44 20 7946 0958' ) && '' === directoryweb_ff_phone10( '12345' ), 'phone: digits kept, a short number refused' );
check( '+44 20 7946 0958' === directoryweb_ff_phone_store( '+44 20 7946 0958' ) && '9876543210' === directoryweb_ff_phone_store( '9876543210' ), 'phone: saved as typed with no calling code' );
// A site that has a calling code gives it, the number pattern and the grouping with the filter.
add_filter( 'directoryweb_phone_settings', fn( $s ) => array_merge( $s, array( 'code' => '+44', 'pattern' => '/^[1-9]\d{9}$/', 'group' => 5 ) ) );
check( '2079460958' === directoryweb_ff_phone10( '+44 20 7946 0958' ) && '2079460958' === directoryweb_ff_phone10( '020 7946 0958' ), 'phone: the calling code and a leading 0 are dropped when the site has a code' );
check( '+44 20794 60958' === directoryweb_ff_phone_store( '2079460958' ), 'phone: saved as +code, a group and the rest' );
$GLOBALS['dw_test_filters'] = array();

// 4. Check social username parsing.
check( 'myorg' === directoryweb_ff_social_user( 'l_instagram', 'https://instagram.com/myorg' ), 'directoryweb_ff_social_user parses Instagram URL' );
check( 'myorg' === directoryweb_ff_social_user( 'l_x', '@myorg' ), 'directoryweb_ff_social_user parses handle' );

// 5. Check REST permission callback.
check( function_exists( 'directoryweb_rest_can' ), 'directoryweb_rest_can is defined' );
$can_func = directoryweb_rest_can( 'manage_directoryweb' );
check( is_callable( $can_func ), 'directoryweb_rest_can returns callable' );

// Missing nonce returns 403 rest_cookie_invalid_nonce for cookie auth.
$missing_nonce_res = $can_func( new stdClass() );
check( $missing_nonce_res instanceof WP_Error && 'rest_cookie_invalid_nonce' === $missing_nonce_res->code, 'missing nonce returns rest_cookie_invalid_nonce' );

// Invalid nonce returns 403 rest_cookie_invalid_nonce.
$bad_req = (object) array( 'headers' => array( 'X-WP-Nonce' => 'bad_token' ) );
$bad_nonce_res = $can_func( $bad_req );
check( $bad_nonce_res instanceof WP_Error && 'rest_cookie_invalid_nonce' === $bad_nonce_res->code, 'invalid nonce returns rest_cookie_invalid_nonce' );

// Valid nonce succeeds.
$valid_req = (object) array( 'headers' => array( 'X-WP-Nonce' => 'valid_nonce' ) );
check( true === $can_func( $valid_req ), 'valid nonce passes directoryweb_rest_can' );

// Application password succeeds without cookie nonce.
$GLOBALS['mock_app_password'] = (object) array( 'uuid' => 'test-app' );
check( true === $can_func( new stdClass() ), 'application password passes without nonce' );
$GLOBALS['mock_app_password'] = null;

// Missing capability returns rest_forbidden.
$unauth_func = directoryweb_rest_can( 'super_admin_only' );
$valid_req_unauth = (object) array( 'headers' => array( 'X-WP-Nonce' => 'valid_nonce' ) );
$result = $unauth_func( $valid_req_unauth );
check( $result instanceof WP_Error && 'rest_forbidden' === $result->code, 'directoryweb_rest_can returns WP_Error for missing capability' );

// No unguarded call to a Kits Core function anywhere in the plugin: each `kits_*()` call has a function_exists() for the same name in the 60 lines above it (or is the readiness check for the shell).
$bad = array();
foreach ( array_merge( glob( dirname( __DIR__ ) . '/{includes,admin,public}/*.php', GLOB_BRACE ), glob( dirname( __DIR__ ) . '/{includes,admin,public}/*/*.php', GLOB_BRACE ), glob( dirname( __DIR__ ) . '/{includes,admin,public}/*/*/*.php', GLOB_BRACE ) ) as $file ) {
	if ( 'includes/core/helpers.php' === substr( $file, strlen( dirname( __DIR__ ) ) + 1 ) ) {
		continue;
	}
	$lines = file( $file );
	foreach ( $lines as $n => $line ) {
		$code = preg_replace( '#\s//.*$#', '', preg_replace( '#^\s*(//|\*|/\*).*$#', '', $line ) );
		if ( ! preg_match_all( '/(?<![\w>:\'"])(kits_[a-z_0-9]+)\s*\(/', $code, $m ) ) {
			continue;
		}
		$above = implode( '', array_slice( $lines, max( 0, $n - 60 ), 61 ) );
		foreach ( $m[1] as $fn ) {
			if ( false === strpos( $above, "function_exists( '{$fn}' )" ) && false === strpos( $above, 'directoryweb_ui_ready' ) ) {
				$bad[] = basename( $file ) . ':' . ( $n + 1 ) . " {$fn}";
			}
		}
	}
}
check( empty( $bad ), 'no raw Kits Core call outside the fallback file' . ( empty( $bad ) ? '' : ': ' . implode( ', ', array_slice( $bad, 0, 8 ) ) ) );
check( defined( 'DIRECTORYWEB_FF_DATES' ) && in_array( 'l_reg_date', DIRECTORYWEB_FF_DATES, true ), 'date-field list exists without Core' );

echo sprintf( "%d checks, %d failed\n", $count, $fails );
exit( $fails > 0 ? 1 : 0 );
