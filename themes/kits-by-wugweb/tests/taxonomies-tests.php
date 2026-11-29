<?php
/**
 * The theme's shared taxonomies: their names, and the Profile and Page content types created once.
 *
 * Usage: php themes/kits-by-wugweb/tests/taxonomies-tests.php
 *
 * @package kits-by-wugweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
	define( 'ABSPATH', __DIR__ . '/' );
}

// phpcs:disable -- a command-line test runner with stand-ins for WordPress functions.

$hooks    = array();
$filters  = array();
$options  = array();
$terms    = array( 'act' => 'Act' );
$existing = array( 'kits_content_type' => true );
function add_action( $h, $cb, $p = 10, $n = 1 ) { global $hooks; $hooks[ $h ][] = $cb; }
function add_filter( $h, $cb, $p = 10, $n = 1 ) { global $filters; $filters[ $h ][] = $cb; }
function apply_filters( $h, $v, ...$r ) { global $filters; foreach ( $filters[ $h ] ?? array() as $cb ) { $v = $cb( $v, ...$r ); } return $v; }
function taxonomy_exists( $t ) { global $existing; return isset( $existing[ $t ] ); }
function term_exists( $slug, $tax ) { global $terms; return isset( $terms[ $slug ] ); }
function wp_insert_term( $name, $tax, $args ) { global $terms; $terms[ $args['slug'] ] = $name; return array( 'term_id' => count( $terms ) ); }
function get_option( $k, $d = false ) { global $options; return $options[ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { global $options; $options[ $k ] = $v; return true; }
function wp_json_encode( $v ) { return json_encode( $v ); }

$count = 0;
$fails = 0;
function check( $ok, $label ) { global $count, $fails; ++$count; if ( ! $ok ) { ++$fails; echo "FAIL: $label\n"; } }

require dirname( __DIR__ ) . '/inc/core/taxonomies.php';

check( array_keys( kits_theme_taxonomies() ) === array( 'kits_place', 'kits_animal', 'kits_source', 'kits_content_type' ), 'the four theme taxonomies keep their names' );
check( array( 'profile' => 'Profile', 'page' => 'Page' ) === kits_content_type_seed_terms(), 'Profile and Page are the seeded content types' );

// The init callbacks registered at priority 20 seed the terms.
$seed = null;
foreach ( $GLOBALS['hooks']['init'] as $cb ) {
	$r = new ReflectionFunction( $cb );
	if ( false !== strpos( (string) file_get_contents( $r->getFileName() ), 'kits_content_type_seeded' ) && $r->getStartLine() > 60 ) {
		$seed = $cb;
	}
}
check( null !== $seed, 'the seeding callback is hooked on init' );
$seed();
check( 'Profile' === $terms['profile'] && 'Page' === $terms['page'] && 'Act' === $terms['act'], 'Profile and Page are created, an existing term is left alone' );
unset( $terms['page'] );
$seed();
check( ! isset( $terms['page'] ), 'once per list: a removed term is not created again' );
$filters['kits_content_type_seed_terms'][] = fn( $t ) => $t + array( 'guide' => 'Guide' );
$seed();
check( 'Guide' === ( $terms['guide'] ?? '' ) && 'Page' === ( $terms['page'] ?? '' ), 'a site that adds a term through the filter gets the list seeded again' );
$existing = array();
$options  = array();
$terms    = array();
$seed();
check( array() === $terms, 'nothing is created when the taxonomy is not registered' );

echo "$count checks, $fails failed\n";
exit( $fails ? 1 : 0 );
