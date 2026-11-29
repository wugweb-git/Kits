<?php
/**
 * The listing fields stored under aw_ names are read and written by DirectoryWeb under directoryweb_ names, for listings only.
 *
 * Usage: php sites/animalwrites/directoryweb/tests/stored-keys-tests.php
 *
 * @package animalwrites-directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
	define( 'ABSPATH', __DIR__ . '/' );
}

// phpcs:disable -- a command-line test runner with stand-ins for WordPress functions.

$filters = array();
$meta    = array();
$types   = array( 1 => 'directoryweb_listing', 2 => 'aw_news' );
function add_filter( $h, $cb, $p = 10, $n = 1 ) { global $filters; $filters[ $h ] = $cb; }
function add_action( $h, $cb, $p = 10, $n = 1 ) { global $filters; $filters[ $h ] = $cb; }
function get_post_type( $id ) { global $types; return $types[ $id ] ?? false; }
// A tiny post-meta store that runs the same filters WordPress runs first.
function get_post_meta( $id, $key, $single = false ) {
	global $filters, $meta;
	$c = $filters['get_post_metadata']( null, $id, $key, $single );
	if ( null !== $c ) { return $single && is_array( $c ) ? $c[0] : $c; }
	$v = $meta[ $id ][ $key ] ?? array();
	return $single ? ( $v[0] ?? '' ) : $v;
}
function add_post_meta( $id, $key, $value, $unique = false ) {
	global $filters, $meta;
	$c = $filters['add_post_metadata']( null, $id, $key, $value, $unique );
	if ( null !== $c ) { return $c; }
	$meta[ $id ][ $key ][] = $value; return 1;
}
function update_post_meta( $id, $key, $value, $prev = '' ) {
	global $filters, $meta;
	$c = $filters['update_post_metadata']( null, $id, $key, $value, $prev );
	if ( null !== $c ) { return $c; }
	$meta[ $id ][ $key ] = array( $value ); return true;
}
function delete_post_meta( $id, $key, $value = '' ) {
	global $filters, $meta;
	$c = $filters['delete_post_metadata']( null, $id, $key, $value, false );
	if ( null !== $c ) { return $c; }
	unset( $meta[ $id ][ $key ] ); return true;
}

$count = 0; $fails = 0;
function check( $ok, $label ) { global $count, $fails; ++$count; if ( ! $ok ) { ++$fails; echo "FAIL: $label\n"; } }

require dirname( __DIR__ ) . '/includes/stored-keys.php';

// Stored under the site's names.
$meta[1]['aw_phones']       = array( 2 );
$meta[1]['aw_phones_0_number'] = array( '0123' );
$meta[1]['aw_state_code']   = array( '33' );
$meta[1]['directoryweb_email'] = array( 'a@b.c' ); // a field DirectoryWeb defines itself: not bridged
$meta[2]['aw_state_code']   = array( '29' );

check( '2' === (string) get_post_meta( 1, 'directoryweb_phones', true ), 'phones read from aw_phones on a listing' );
check( '0123' === get_post_meta( 1, 'directoryweb_phones_0_number', true ), 'repeater sub-key read' );
check( '33' === get_post_meta( 1, 'directoryweb_state_code', true ), 'state_code read' );
check( '' === get_post_meta( 1, 'directoryweb_pincode', true ), 'missing stored key reads as an empty string' );
check( array() === get_post_meta( 1, 'directoryweb_pincode', false ), 'missing stored key reads as an empty list' );
check( 'a@b.c' === get_post_meta( 1, 'directoryweb_email', true ), 'a DirectoryWeb-defined field is left alone' );
check( '' === get_post_meta( 2, 'directoryweb_state_code', true ), 'another post type is not bridged' );
check( '29' === get_post_meta( 2, 'aw_state_code', true ), 'the other type keeps its own aw_ key' );

update_post_meta( 1, 'directoryweb_pincode', '600001' );
check( '600001' === $meta[1]['aw_pincode'][0] && ! isset( $meta[1]['directoryweb_pincode'] ), 'update writes the aw_ key, not a second copy' );
add_post_meta( 1, 'directoryweb_source_url', 'https://x.test' );
check( 'https://x.test' === $meta[1]['aw_source_url'][0], 'add writes the aw_ key' );
delete_post_meta( 1, 'directoryweb_pincode' );
check( ! isset( $meta[1]['aw_pincode'] ), 'delete removes the aw_ key' );
update_post_meta( 2, 'directoryweb_pincode', '1' );
check( isset( $meta[2]['directoryweb_pincode'] ) && ! isset( $meta[2]['aw_pincode'] ), 'a write on another type is untouched' );

check( 'aw_opening_hours_13_day' === directoryweb_aw_stored_key( 'directoryweb_opening_hours_13_day' ), 'opening-hours repeater key maps' );
check( '' === directoryweb_aw_stored_key( 'directoryweb_verified' ), 'a renamed field is not mapped' );
check( '' === directoryweb_aw_stored_key( 'aw_phones' ), 'an aw_ key is not mapped' );
check( '' === directoryweb_aw_stored_key( 'directoryweb_phones_x_y' ), 'a malformed repeater key is not mapped' );

// WP_Query keys.
$q = new class() {
	public $v = array( 'post_type' => 'directoryweb_listing', 'meta_key' => 'directoryweb_district_code', 'meta_query' => array( 'relation' => 'AND', array( 'key' => 'directoryweb_phones', 'value' => 0 ), array( array( 'key' => 'directoryweb_state_code', 'value' => '' ), array( 'key' => 'directoryweb_verified', 'value' => 1 ) ) ) );
	public function get( $k ) { return $this->v[ $k ] ?? ''; }
	public function set( $k, $x ) { $this->v[ $k ] = $x; }
};
$filters['pre_get_posts']( $q );
check( 'aw_district_code' === $q->v['meta_key'], 'meta_key rewritten' );
check( 'aw_phones' === $q->v['meta_query'][0]['key'] && 'aw_state_code' === $q->v['meta_query'][1][0]['key'] && 'directoryweb_verified' === $q->v['meta_query'][1][1]['key'], 'meta_query keys rewritten, nested too, others kept' );
$q2 = clone $q; $q2->v = array( 'post_type' => array( 'directoryweb_listing', 'aw_news' ), 'meta_query' => array( array( 'key' => 'directoryweb_phones' ) ) );
$filters['pre_get_posts']( $q2 );
check( 'directoryweb_phones' === $q2->v['meta_query'][0]['key'], 'a mixed-type query is left alone' );

// The other way: the site's code asks for aw_{name} where DirectoryWeb stores directoryweb_{name} (listings only).
$meta[1]['directoryweb_email']   = array( 'a@b.c' );
$meta[1]['directoryweb_website'] = array( 'https://w.test' );
$meta[2]['aw_email']             = array( 'news@b.c' );
check( 'a@b.c' === get_post_meta( 1, 'aw_email', true ), 'aw_email on a listing is answered from directoryweb_email' );
check( 'https://w.test' === get_post_meta( 1, 'aw_website', true ), 'aw_website on a listing is answered from directoryweb_website' );
check( 'news@b.c' === get_post_meta( 2, 'aw_email', true ), 'aw_email on another type keeps its own value' );
check( '' === get_post_meta( 1, 'aw_phones_nope', true ), 'an unbridged aw_ key is left alone' );
update_post_meta( 1, 'aw_email', 'new@b.c' );
check( 'new@b.c' === $meta[1]['directoryweb_email'][0] && ! isset( $meta[1]['aw_email'] ), 'a write to aw_email on a listing lands on directoryweb_email' );
update_post_meta( 2, 'aw_email', 'x@b.c' );
check( 'x@b.c' === $meta[2]['aw_email'][0] && ! isset( $meta[2]['directoryweb_email'] ), 'a write to aw_email on another type is untouched' );
check( 'directoryweb_reg_12a' === directoryweb_aw_stored_key( 'aw_reg_12a' ), 'aw_reg_12a maps to directoryweb_reg_12a' );
check( '' === directoryweb_aw_stored_key( 'aw_phones' ), 'aw_phones (stored under aw_) is not mapped back' );
check( 'aw_phones' === directoryweb_aw_stored_key( 'directoryweb_phones' ), 'directoryweb_phones still maps to aw_phones' );
$q3 = clone $q; $q3->v = array( 'post_type' => 'directoryweb_listing', 'meta_query' => array( array( 'key' => 'aw_website', 'compare' => 'EXISTS' ), array( 'key' => 'aw_state_code', 'value' => '33' ) ) );
$filters['pre_get_posts']( $q3 );
check( 'directoryweb_website' === $q3->v['meta_query'][0]['key'] && 'aw_state_code' === $q3->v['meta_query'][1]['key'], 'a listings query on aw_website is rewritten, aw_state_code is kept' );

echo "$count checks, $fails failed\n";
exit( $fails ? 1 : 0 );
