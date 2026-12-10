<?php
/**
 * The Animal Writes site layer gives back, unchanged, what DirectoryWeb no longer hardcodes: the +91 phone rule, the PIN code
 * wording and rule of Near me, the district display names, the ngobase and UPI labels, the place file's source name and the
 * claim card hook on the saved block name animal-writes/listing-help. Each is compared with the code it replaced (copied
 * here as the reference).
 *
 * Run: php sites/animalwrites/directoryweb/tests/neutral-sweep-aw-tests.php
 *
 * @package animalwrites-directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
// phpcs:disable -- a command-line test runner with stand-ins for WordPress functions.
$filters = array();
function add_filter( $h, $cb, ...$r ) { global $filters; $filters[ $h ][] = $cb; }
function add_action( ...$a ) {}
function apply_filters( $h, $v, ...$rest ) { global $filters; foreach ( $filters[ $h ] ?? array() as $cb ) { $v = $cb( $v, ...$rest ); } return $v; }
function __( $t ) { return $t; }
function get_the_ID() { return 5; }
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['meta'][ $id ][ $k ] ?? ''; }
$count = 0;
$fails = 0;
function check( $ok, $label ) { global $count, $fails; ++$count; if ( ! $ok ) { ++$fails; echo "FAIL: $label\n"; } }

$root = dirname( __DIR__, 4 ) . '/plugins/directoryweb';
/** One function's source out of a plugin file, defined here (the files need WordPress to load whole). */
function take( $file, $fn ) {
	$src = (string) file_get_contents( $file );
	preg_match( '/^function ' . preg_quote( $fn, '/' ) . '\(.*?^\}\n/ms', $src, $m );
	if ( ! $m ) {
		echo "FAIL: $fn not found in $file\n";
		exit( 1 );
	}
	eval( $m[0] );
}
require $root . '/includes/core/labels.php';
require $root . '/includes/models/listing-meta.php';
require $root . '/includes/core/helpers.php';
take( $root . '/includes/directory/map.php', 'directoryweb_map_text' );
take( $root . '/includes/directory/map.php', 'directoryweb_map_postal' );
take( $root . '/includes/directory/places.php', 'directoryweb_district_common_names' );
take( $root . '/public/listing-template.php', 'directoryweb_claim_card_render' );

// A fresh install first: nothing of India or animal welfare, and nothing the site layer adds.
check( '' === directoryweb_phone_settings()['code'] && '9876543210' === directoryweb_ff_phone_store( '9876543210' ) && '+91 98765 43210' === directoryweb_ff_phone_store( '+91 98765 43210' ), 'fresh: no calling code, a number is saved as typed' );
check( ! preg_match( '/PIN|district/i', implode( ' ', directoryweb_map_text() ) ) && false === directoryweb_map_postal()['digits'] && '' === directoryweb_map_postal()['pattern'], 'fresh: Near me words and postal rule are neutral' );
check( array() === directoryweb_district_common_names(), 'fresh: no district display names' );
check( 'Profile on another directory' === directoryweb_label( 'external_profile' ) && 'Payment ID' === directoryweb_label( 'payment_id' ), 'fresh: neutral ngobase and UPI labels' );
$fresh = array(
	'phone'  => array_map( fn( $v ) => directoryweb_ff_phone10( $v ), array( '+91 98765 43210' ) ),
	'filter' => isset( $filters['render_block_animal-writes/listing-help'] ),
);
check( ! $fresh['filter'], 'fresh: no hook on the block animal-writes/listing-help' );

// Now the Animal Writes layer.
require dirname( __DIR__ ) . '/site.php';
require dirname( __DIR__ ) . '/includes/pin-lookup.php';
require dirname( __DIR__ ) . '/includes/registrations.php';

// The phone rule: the code that was in standalone-fallback.php, verbatim, as the reference.
function old_phone10( $v ) {
	$d = preg_replace( '/\D+/', '', (string) $v );
	if ( 12 === strlen( $d ) && 0 === strpos( $d, '91' ) ) {
		$d = substr( $d, 2 );
	} elseif ( 11 === strlen( $d ) && '0' === $d[0] ) {
		$d = substr( $d, 1 );
	}
	return preg_match( '/^[1-9]\d{9}$/', $d ) ? $d : '';
}
function old_phone_store( $v ) {
	$d = old_phone10( $v );
	return '' !== $d ? '+91 ' . substr( $d, 0, 5 ) . ' ' . substr( $d, 5 ) : trim( (string) $v );
}
$samples = array( '+91 98765 43210', '9876543210', '098765 43210', '91 98765-43210', '919876543210', '9198765432', '0987654321', '12345', '', '   ', '+44 20 7946 0958', '98765 4321', '+91 (987) 654-3210', '8765432109', '0091 9876543210', '91987654321', 'call 98765 43210', '1234567890' );
$same = true;
foreach ( $samples as $v ) {
	if ( old_phone10( $v ) !== directoryweb_ff_phone10( $v ) || old_phone_store( $v ) !== directoryweb_ff_phone_store( $v ) ) {
		$same = false;
		echo "  differs for '$v': old '" . old_phone_store( $v ) . "' new '" . directoryweb_ff_phone_store( $v ) . "'\n";
	}
}
check( $same, 'phone: ' . count( $samples ) . ' samples read and saved exactly as before (+91, 10 digits, 5 5)' );

// Near me: the old strings of assets/js/dir-map.js.
$want = array(
	'approx'      => 'Approximate location (area, PIN or district centre)',
	'in_area'     => 'In your district (location approximate)',
	'all_in'      => 'All organisations in {name} district',
	'failed'      => 'That did not work. Try a PIN code.',
	'code_hint'   => ' Enter a PIN code instead.',
	'code_needed' => 'Enter a 6-digit PIN code, or use your location.',
);
check( $want === directoryweb_map_text(), 'Near me: the old PIN and district words' );
check( array( 'digits' => true, 'pattern' => '^[1-9]\d{5}$' ) === directoryweb_map_postal(), 'Near me: the old six-digit PIN rule' );

// The 11 district display names that were the constant in places.php.
$old = array( 344 => 'Angul', 347 => 'Bargarh', 350 => 'Cuttack', 351 => 'Deogarh', 359 => 'Kandhamal', 360 => 'Kendrapara', 367 => 'Nayagarh', 373 => 'Sundargarh', 327 => 'East Singhbhum', 749 => 'NTR', 766 => 'Mauganj' );
check( $old === directoryweb_district_common_names(), 'district display names: the same 11' );

// Labels.
check( 'ngobase.org profile' === directoryweb_label( 'external_profile' ) && 'UPI ID' === directoryweb_label( 'payment_id' ), 'labels: ngobase.org profile and UPI ID' );
$schema = directoryweb_meta_schema();
$ngo    = $schema['directoryweb_ngobase_url'] ?? $schema['ngobase_url'] ?? array();
check( in_array( 'ngobase.org profile', $ngo, true ) || 'ngobase.org profile' === ( $ngo['description'] ?? '' ), 'listing meta: the ngobase field is described as before' );
check( 'Local Government Directory' === apply_filters( 'directoryweb_places_source_label', 'Local Government Directory (lgdirectory.gov.in)' ), 'place box: names the Local Government Directory as before' );
$f = $filters;
check( 'Animals helped' === directoryweb_label( 'animals' ), 'labels: Animals helped' );

// The claim card hook on the saved block name.
check( ! empty( $filters['render_block_animal-writes/listing-help'] ), 'claim card: the site layer registers the hook on animal-writes/listing-help' );
$GLOBALS['meta'] = array( 5 => array( 'directoryweb_verified' => '1' ), 6 => array() );
$cb = $filters['render_block_animal-writes/listing-help'][0];
check( '' === $cb( '<p>claim</p>', array(), null ), 'claim card: hidden on a verified listing' );
$GLOBALS['meta'] = array( 5 => array() );
check( '<p>claim</p>' === $cb( '<p>claim</p>', array(), null ), 'claim card: shown on an unverified one' );

echo "$count checks, $fails failed (Animal Writes layer, neutral sweep)\n";
exit( $fails ? 1 : 0 );
