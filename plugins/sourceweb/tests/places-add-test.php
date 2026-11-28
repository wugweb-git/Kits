<?php
/**
 * Add place, end to end without WordPress: the REST route (permission callback and handler, as registered on
 * rest_api_init), the shared saver both the route and the standalone form call, and the model. WordPress is stubbed, so
 * this proves the plugin's own code path; it does not prove WordPress itself (the nonce check is a stub that compares
 * the header to a known value, the capability check reads a flag).
 *
 * Usage: php plugins/sourceweb/tests/places-add-test.php
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security, Squiz.Commenting, Generic.Files.OneObjectStructurePerFile -- a command-line test with stubs.

$GLOBALS['t_options'] = array();
$GLOBALS['t_hooks']   = array();
$GLOBALS['t_routes']  = array();
$GLOBALS['t_user']    = array(
	'in'  => true,
	'can' => true,
);
$GLOBALS['t_log']     = array();

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
}
class WP_REST_Response {
	public $data;
	public function __construct( $d = null ) {
		$this->data = $d;
	}
}
class WP_REST_Request {
	private $params;
	private $headers;
	public function __construct( array $params = array(), array $headers = array() ) {
		$this->params  = $params;
		$this->headers = $headers;
	}
	public function get_param( $k ) {
		return $this->params[ $k ] ?? null;
	}
	public function get_header( $k ) {
		return $this->headers[ $k ] ?? null;
	}
}
function is_wp_error( $x ) {
	return $x instanceof WP_Error;
}
function add_action( $hook, $cb, $p = 10, $n = 1 ) {
	$GLOBALS['t_hooks'][ $hook ][] = $cb;
}
function add_filter( $hook, $cb, $p = 10, $n = 1 ) {}
function apply_filters( $h, $v ) {
	return $v;
}
function __( $s ) {
	return $s;
}
function get_option( $k, $d = false ) {
	return $GLOBALS['t_options'][ $k ] ?? $d;
}
function update_option( $k, $v, $a = null ) {
	$GLOBALS['t_options'][ $k ] = $v;
	return true;
}
function register_rest_route( $ns, $route, $args ) {
	$GLOBALS['t_routes'][ $ns . $route ] = $args;
}
function is_user_logged_in() {
	return $GLOBALS['t_user']['in'];
}
function current_user_can( $cap ) {
	return $GLOBALS['t_user']['can'];
}
function wp_verify_nonce( $n, $a ) {
	return 'good-nonce' === $n && 'wp_rest' === $a ? 1 : false;
}
function rest_ensure_response( $d ) {
	return new WP_REST_Response( $d );
}
function sanitize_text_field( $s ) {
	return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) );
}
function sanitize_key( $s ) {
	return strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $s ) );
}
function get_post_types( $args = array(), $out = 'names' ) {
	$names = array( 'post', 'page', 'news' );
	if ( 'objects' === $out ) {
		return array_combine( $names, array_map( fn( $n ) => (object) array( 'name' => $n, 'label' => ucfirst( $n ) ), $names ) );
	}
	return array_combine( $names, $names );
}
function sourceweb_post_types() {
	return array( 'post', 'news' );
}
function sourceweb_src_log( $screen, $what, $from, $to ) {
	$GLOBALS['t_log'][] = array( $screen, $what, $to );
}
function wp_json_encode( $v ) {
	return json_encode( $v );
}

const SOURCEWEB_SRC_CAP = 'manage_options';
const SOURCEWEB_REST    = 'sourceweb/v1';

require dirname( __DIR__ ) . '/includes/places/places-model.php';
require dirname( __DIR__ ) . '/includes/sources/source-types-model.php';
require dirname( __DIR__ ) . '/includes/sources/external-services-model.php';
require dirname( __DIR__ ) . '/includes/places/places.php';
// The real sourceweb_rest_can() (the no-Kits-Core branch), cut out of sourceweb-rest.php: loading that whole file registers
// every route and needs the rest of the plugin.
$rest_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/rest/sourceweb-rest.php' );
preg_match( '/^function sourceweb_rest_can\(.*?^}\n/ms', $rest_src, $m );
t_eval( $m[0] ?? '' );

$fails = 0;
$count = 0;
function t_eval( $code ) {
	eval( $code ); // phpcs:ignore Squiz.PHP.Eval
}
function t( $ok, $what ) {
	global $fails, $count;
	++$count;
	if ( ! $ok ) {
		++$fails;
		fwrite( STDERR, "FAIL: $what\n" );
	}
}

foreach ( $GLOBALS['t_hooks']['rest_api_init'] ?? array() as $cb ) {
	$cb();
}
$route = $GLOBALS['t_routes']['sourceweb/v1/places/add'] ?? null;
t( is_array( $route ) && 'POST' === $route['methods'], 'the route places/add is registered, POST only' );
$perm   = $route['permission_callback'];
$handle = $route['callback'];
$good   = array( 'X-WP-Nonce' => 'good-nonce' );

// Permission: nonce and capability.
$GLOBALS['t_user'] = array( 'in' => false, 'can' => false );
t( is_wp_error( $perm( new WP_REST_Request( array(), $good ) ) ) && 401 === $perm( new WP_REST_Request( array(), $good ) )->data['status'], 'permission: signed out is refused (401)' );
$GLOBALS['t_user'] = array( 'in' => true, 'can' => true );
t( 403 === $perm( new WP_REST_Request( array() ) )->data['status'], 'permission: no nonce is refused (403)' );
t( 403 === $perm( new WP_REST_Request( array(), array( 'X-WP-Nonce' => 'stale' ) ) )->data['status'], 'permission: a wrong nonce is refused (403)' );
$GLOBALS['t_user'] = array( 'in' => true, 'can' => false );
t( 403 === $perm( new WP_REST_Request( array(), $good ) )->data['status'], 'permission: a user without the capability is refused (403)' );
$GLOBALS['t_user'] = array( 'in' => true, 'can' => true );
t( true === $perm( new WP_REST_Request( array(), $good ) ), 'permission: signed in, capability, good nonce is allowed' );

// Valid input.
$res = $handle( new WP_REST_Request( array( 'label' => 'Photo <b>gallery</b>', 'id' => '', 'kind' => 'plugin', 'post_type' => 'news' ) ) );
t( $res instanceof WP_REST_Response, 'valid: a plugin place is added' );
$saved = $GLOBALS['t_options'][ SOURCEWEB_CUSTOM_PLACES_OPTION ] ?? array();
t( 1 === count( $saved ) && 'photo-gallery' === $saved[0]['id'] && 'Photo gallery' === $saved[0]['label'], 'valid: tags stripped from the label, id made from the name' );
t( '' === $saved[0]['post_type'], 'valid: a plugin place keeps no content type' );
t( array( array( 'places', 'place added', 'photo-gallery' ) ) === $GLOBALS['t_log'], 'valid: the change is logged' );
$res = $handle( new WP_REST_Request( array( 'label' => 'Stories', 'kind' => 'content_type', 'post_type' => 'news' ) ) );
t( $res instanceof WP_REST_Response && 2 === count( $GLOBALS['t_options'][ SOURCEWEB_CUSTOM_PLACES_OPTION ] ), 'valid: a content type place naming an existing type is added' );
$res = $handle( new WP_REST_Request( array( 'label' => 'Anything', 'kind' => '', 'post_type' => 'news' ) ) );
t( $res instanceof WP_REST_Response && 'content_type' === end( $GLOBALS['t_options'][ SOURCEWEB_CUSTOM_PLACES_OPTION ] )['kind'], 'an empty kind is the default kind (content type), not an unknown kind' );
$res = $handle( new WP_REST_Request( array( 'label' => 'Nothing else' ) ) );
t( is_wp_error( $res ) && false !== strpos( $res->message, 'content type' ), 'no kind and no content type: refused, saying it needs a content type' );

// Invalid input.
$before = $GLOBALS['t_options'][ SOURCEWEB_CUSTOM_PLACES_OPTION ];
foreach (
	array(
		'empty name'               => array( array( 'label' => '   ', 'kind' => 'plugin' ), 'needs a name' ),
		'symbols only'             => array( array( 'label' => '!!!', 'kind' => 'plugin' ), 'needs a name' ),
		'unknown kind'             => array( array( 'label' => 'Odd', 'kind' => 'wizard' ), 'no kind of place' ),
		'content type missing'     => array( array( 'label' => 'Odd', 'kind' => 'content_type', 'post_type' => '' ), 'content type' ),
		'content type not a type'  => array( array( 'label' => 'Odd', 'kind' => 'content_type', 'post_type' => 'ghost' ), 'no content type "ghost"' ),
		'duplicate of mine'        => array( array( 'label' => 'Photo gallery', 'kind' => 'plugin' ), 'already a place' ),
		'duplicate of a type'      => array( array( 'label' => 'x', 'id' => 'NEWS', 'kind' => 'plugin' ), 'already a place' ),
		'duplicate by explicit id' => array( array( 'label' => 'Other', 'id' => 'photo-gallery', 'kind' => 'plugin' ), 'already a place' ),
	) as $name => $case
) {
	$r = $handle( new WP_REST_Request( $case[0] ) );
	t( is_wp_error( $r ) && 400 === $r->data['status'] && false !== strpos( $r->message, $case[1] ), "invalid ($name): refused with 400 and a reason" );
}
t( $before === $GLOBALS['t_options'][ SOURCEWEB_CUSTOM_PLACES_OPTION ], 'invalid: nothing was saved by any refused call' );
$r = $handle( new WP_REST_Request( array( 'label' => str_repeat( 'Long ', 40 ), 'kind' => 'plugin' ) ) );
$last = end( $GLOBALS['t_options'][ SOURCEWEB_CUSTOM_PLACES_OPTION ] );
t( $r instanceof WP_REST_Response && strlen( $last['id'] ) <= 40 && strlen( $last['label'] ) <= 80, 'a very long name is cut to a 40 character id and an 80 character label' );

echo ( $fails ? "FAILED: $fails of $count\n" : "OK: $count checks\n" );
exit( $fails ? 1 : 0 );
