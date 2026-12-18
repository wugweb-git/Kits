<?php
/**
 * The listing data model (includes/models/listing-meta.php) and Core's wrappers (the site layer's content/meta.php),
 * without WordPress: every key registered once, the rules, the phone and hours lists. Run by the Deploy check.
 *
 * Usage: php plugins/directoryweb/tests/listing-meta-tests.php
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
	define( 'ABSPATH', __DIR__ . '/' );
}

// phpcs:disable -- a command-line test runner with stand-ins for WordPress functions.


$meta = array();
$reg  = array();
$wrong   = array();
$takedown = array();
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function get_current_user_id() { return 0; }
function apply_filters( $h, $v ) { global $takedown; return 'directoryweb_never_publish_phones' === $h ? array_merge( (array) $v, $takedown ) : $v; }
function _doing_it_wrong( $f ) { global $wrong; $wrong[] = $f; }
function esc_html( $v ) { return (string) $v; }
function esc_url_raw( $v ) { return 'url:' . $v; }
function sanitize_email( $v ) { return 'email:' . $v; }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_title( $v ) { return strtolower( (string) $v ); }
function absint( $v ) { return abs( (int) $v ); }
function current_user_can() { return true; }
function directoryweb_post_types() { return array_fill_keys( array( 'directoryweb_news', 'directoryweb_legal', 'post', 'directoryweb_listing', 'directoryweb_opportunity', 'directoryweb_campaign' ), 1 ); }
function get_post_meta( $id, $k ) { global $meta; return $meta[ $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { global $meta; $meta[ $id ][ $k ] = $v; }
function delete_post_meta( $id, $k ) { global $meta; unset( $meta[ $id ][ $k ] ); }
function register_post_meta( $t, $k, $a ) { global $reg; $reg[] = $t . '|' . $k . '|' . $a['type']; }

if ( ! function_exists( '__' ) ) {
	function __( $t ) { return $t; }
}
require dirname( __DIR__ ) . '/includes/core/labels.php';
require dirname( __DIR__ ) . '/includes/models/listing-meta.php';
require dirname( __DIR__ ) . '/includes/models/listing-terms.php'; // directoryweb_normalise_phone()
$site_meta_file = dirname( __DIR__, 3 ) . '/themes/kits-by-wugweb/assets/site/content/meta.php';
$has_site_meta  = file_exists( $site_meta_file );
if ( $has_site_meta ) {
	require $site_meta_file;
}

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

// Schema: 31 listing keys, all directoryweb_ on directoryweb_listing; Core's whole schema still lists them; directoryweb_website on both types.
$dw = directoryweb_meta_schema();
check( 31 === count( $dw ), '31 listing keys (no registration number, donate or volunteer link, and no accreditation, registry or tax-number keys: a site adds its own)' );
check( array() === array_filter( array_keys( $dw ), fn( $k ) => 0 !== strpos( $k, 'directoryweb_' ) ), 'every key keeps directoryweb_' );

if ( ! $has_site_meta ) {
	echo "Notice: assets/site/content/meta.php not found; skipped site-layer integration assertions.\n";
	echo $count . ' checks, ' . $fails . " failed\n";
	exit( $fails ? 1 : 0 );
}
check( array() === array_diff_key( $dw, directoryweb_meta_schema() ), 'Core schema lists every listing key' );
$web = directoryweb_meta_schema()['directoryweb_website'][1];
sort( $web );
check( array( 'directoryweb_listing', 'directoryweb_opportunity' ) === $web, 'directoryweb_website on listings and Opportunities' );

// Registration: each (type, key) once, listing keys by DirectoryWeb, Opportunity website by Core.
directoryweb_register_meta();
$core = $reg;
directoryweb_register_meta();
check( count( $reg ) === count( array_unique( $reg ) ), 'no key registered twice' );
check( in_array( 'directoryweb_opportunity|directoryweb_website|string', $core, true ) && ! in_array( 'directoryweb_listing|directoryweb_website|string', $core, true ), 'Core registers the Opportunity website only' );
check( in_array( 'directoryweb_listing|directoryweb_website|string', $reg, true ) && in_array( 'directoryweb_listing|directoryweb_verified|boolean', $reg, true ), 'DirectoryWeb registers the listing keys' );

// Rules: Core's sanitiser hands listing keys to DirectoryWeb.
check( '' === directoryweb_sanitize_meta( '2026-13', 'directoryweb_verified_on' ) && '2026-01-02' === directoryweb_sanitize_meta( '2026-01-02', 'directoryweb_verified_on' ), 'listing date' );
check( '1,2,3,4,5,6' === directoryweb_sanitize_meta( '1,2,0,3,4,5,6,7', 'directoryweb_gallery' ), 'gallery: six IDs' );
check( '' === directoryweb_sanitize_meta( '1799', 'directoryweb_founded' ) && '1999' === directoryweb_sanitize_meta( ' 1999 ', 'directoryweb_founded' ), 'founded year' );
check( 'email:a@b.c' === directoryweb_sanitize_meta( 'a@b.c', 'directoryweb_email' ) && 'url:x' === directoryweb_sanitize_meta( 'x', 'directoryweb_website' ), 'email and url' );
check( '' === directoryweb_sanitize_meta( 'abc', 'directoryweb_lat' ) && '' === directoryweb_sanitize_meta( '4.5', 'directoryweb_g_reviews' ), 'numbers' );
check( '2026-01-02' === directoryweb_sanitize_meta( '2026-01-02', 'directoryweb_deadline' ) && 'FULL_TIME' === directoryweb_sanitize_meta( 'full time', 'directoryweb_employment_type' ), 'Core keys keep Core rules' );

// Lists: storage in SCF's repeater format, read back in order, through Core's old names.
directoryweb_set_listing_list( 7, 'directoryweb_phones', array( array( 'number' => '98765 43210', 'label' => 'Office', 'whatsapp' => true ) ) );
check( 1 === get_post_meta( 7, 'directoryweb_phones' ) && 'field_directoryweb_listing_phones_number' === get_post_meta( 7, '_directoryweb_phones_0_number' ), 'phones stored as SCF stores them' );
directoryweb_listing_put_phone( 7, '011 2222 3333', '' );
check( '011 2222 3333' === directoryweb_listing_first_phone( 7 ) && '011 2222 3333' === directoryweb_listing_first_phone( 7 ), 'put phone replaces the first number' );
directoryweb_set_listing_list( 7, 'directoryweb_opening_hours', array( array( 'day' => 'Sunday', 'closed' => 1 ), array( 'day' => 'Monday', 'open' => '09:00', 'close' => '17:00' ) ) );
$h = directoryweb_listing_hours( 7 );
check( 'Monday' === $h[0]['day'] && '09:00' === $h[0]['open'] && $h[1]['closed'], 'hours in weekday order' );
$spec = directoryweb_hours_rows_spec( $h );
check( 2 === count( $spec ) && '00:00' === $spec[1]['opens'], 'closed day as 00:00' );
directoryweb_set_listing_list( 7, 'directoryweb_phones', array() );
check( 0 === get_post_meta( 7, 'directoryweb_phones' ) && '' === get_post_meta( 7, 'directoryweb_phones_0_number' ), 'rows past the count are removed' );
directoryweb_set_listing_list( 7, 'directoryweb_unknown', array( array( 'x' => 1 ) ) );
check( '' === get_post_meta( 7, 'directoryweb_unknown' ) && in_array( 'directoryweb_set_listing_list', $wrong, true ), 'unknown list is not written, and says so' );

// Never-publish: the takedown hash kept, and a listed number is never stored or shown.
check( 1 === count( DIRECTORYWEB_NEVER_PUBLISH_PHONES ), 'takedown hash kept' );
check( ! directoryweb_phone_never_publish( '98765 43210' ), 'an ordinary number is shown' );
$takedown[] = hash( 'sha256', '919876543210' ); // a number taken down through the filter
check( directoryweb_phone_never_publish( '+91 98765-43210' ), 'a listed number is caught in any format' );
directoryweb_set_listing_list( 8, 'directoryweb_phones', array( array( 'number' => '98765 43210' ), array( 'number' => '011 2222 3333' ) ) );
check( 1 === get_post_meta( 8, 'directoryweb_phones' ) && '011 2222 3333' === get_post_meta( 8, 'directoryweb_phones_0_number' ), 'a listed number is never stored' );
update_post_meta( 8, 'directoryweb_phones', 2 );
update_post_meta( 8, 'directoryweb_phones_1_number', '9876543210' ); // written past the check (an old row)
check( 1 === count( directoryweb_listing_phones( 8 ) ), 'a listed number is never shown' );
check( 7 === count( DIRECTORYWEB_WEEKDAYS ) && 'Monday' === DIRECTORYWEB_WEEKDAYS[0], 'weekdays: seven, Monday first' );

echo $count . ' checks, ' . $fails . " failed\n";
exit( $fails ? 1 : 0 );
