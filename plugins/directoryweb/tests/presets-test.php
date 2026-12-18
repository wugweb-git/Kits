<?php
/**
 * Schema presets: the library is built from the field definitions, grouped, typed and validated; adding a preset makes a real
 * field once; an unknown type becomes text; a field with no or an unknown group lands in Other. The plugin ships no
 * registration number, donate or volunteer field, and none of the removed wording in its strings.
 *
 * Usage: php plugins/directoryweb/tests/presets-test.php
 */
// phpcs:disable -- a command-line test runner with WordPress stand-ins.
define( 'ABSPATH', __DIR__ . '/' );
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function apply_filters( $h, $v ) { return $v; }
function __( $t ) { return $t; }
function _doing_it_wrong() {}
function get_current_user_id() { return 0; }
function esc_html( $v ) { return (string) $v; }
$root = dirname( __DIR__ );
require $root . '/includes/core/labels.php';
require $root . '/includes/schema/schema-model.php';
require $root . '/includes/models/listing-meta.php';

$fails = 0; $count = 0;
function check( $ok, $label ) { global $fails, $count; ++$count; if ( ! $ok ) { ++$fails; echo "FAIL: $label\n"; } }

// The library, from the plugin's own field definitions.
$lib = directoryweb_presets_clean( array_values( directoryweb_fields_from_meta_schema( directoryweb_meta_schema(), 'directoryweb_' ) ) );
check( count( $lib ) === count( directoryweb_meta_schema() ), 'every field definition is a preset' );
foreach ( $lib as $k => $f ) {
	check( in_array( $f['type'], DIRECTORYWEB_FIELD_TYPES, true ), "preset $k has a valid type" );
}
$want = array(
	'instagram' => 'url', 'facebook' => 'url', 'x' => 'url', 'youtube' => 'url', 'ngobase_url' => 'url', 'website' => 'url', 'maps_url' => 'url', 'g_profile' => 'url',
	'gallery' => 'media', 'lat' => 'number', 'lng' => 'number', 'g_rating' => 'number', 'g_reviews' => 'number', 'founded' => 'number',
	'verified_on' => 'date', 'reg_date' => 'date', 'services_on' => 'date', 'gov_verified_on' => 'date', 'email' => 'email',
	'verified' => 'boolean', 'needs_reverify' => 'boolean', 'rel_nofollow' => 'boolean',
	'head' => 'text', 'area' => 'text', 'place_id' => 'text', 'g_category' => 'text', 'services' => 'list', 'animals' => 'list', 'languages' => 'list', 'services_source' => 'text',
);
foreach ( $want as $k => $t ) {
	check( isset( $lib[ $k ] ) && $t === $lib[ $k ]['type'], "preset $k is $t" );
}
// Validation per type, through the schema's own validator.
$v = static function ( string $key, $value ) use ( $lib ) {
	return directoryweb_schema_validate( array( $key => $value ), array( $key => $lib[ $key ] ) );
};
check( array() === $v( 'website', 'https://example.org/x' )[1] && array() !== $v( 'website', 'example.org' )[1], 'url: needs http(s)' );
check( array() !== $v( 'lat', '91' )[1] && array() === $v( 'lat', '-33.9' )[1] && array() !== $v( 'lng', '181' )[1] && array() === $v( 'lng', '151.2' )[1], 'latitude and longitude ranges' );
check( array() === $v( 'g_rating', '4.6' )[1] && array() !== $v( 'g_rating', '5.1' )[1] && array() !== $v( 'g_rating', '-1' )[1], 'rating 0 to 5' );
check( array() === $v( 'g_reviews', '120' )[1] && array() !== $v( 'g_reviews', '12.5' )[1] && array() !== $v( 'g_reviews', '-3' )[1], 'reviews: a whole number, not negative' );
check( array() === $v( 'founded', '2014' )[1] && array() !== $v( 'founded', '14' )[1] && array() !== $v( 'founded', '20145' )[1], 'year: four digits' );
check( array() === $v( 'verified_on', '2026-11-29' )[1] && array() !== $v( 'verified_on', '29/11/2026' )[1] && array() !== $v( 'verified_on', '2026-02-30' )[1], 'date: Y-m-d' );
check( array() === $v( 'email', 'a@b.org' )[1] && array() !== $v( 'email', 'nope' )[1], 'email' );
check( 1 === $v( 'verified', 'on' )[0]['verified'] && 0 === $v( 'verified', '' )[0]['verified'], 'true/false' );
check( '3,7' === $v( 'gallery', '3, 7' )[0]['gallery'] && array() !== $v( 'gallery', '1,2,3,4,5,6,7' )[1] && array() !== $v( 'gallery', 'a,b' )[1] && array() === $v( 'gallery', '1,2,3,4,5,6' )[1], 'media: IDs, at most 6' );
check( 'dogs, cats' === $v( 'animals', 'dogs,  cats, dogs' )[0]['animals'], 'list: trimmed, no repeats' );

// Adding is idempotent and keeps an edited field.
$schema = array( 'email' => array_merge( $lib['email'], array( 'label' => 'Contact email' ) ) );
$one    = directoryweb_presets_add( $schema, $lib, array( 'website', 'website', 'nope' ) );
$two    = directoryweb_presets_add( $one, $lib, array( 'website', 'email' ) );
check( 2 === count( $one ) && $one === $two, 'adding a preset twice adds it once' );
check( 'Contact email' === $two['email']['label'], 'adding over an edited field changes nothing' );
check( 'url' === $two['website']['type'] && '' === $two['website']['pattern'] && 'contact' === $two['website']['group'], 'an added preset is a real typed field in its group' );

// An unknown type becomes text.
$p = directoryweb_presets_clean( array( array( 'key' => 'odd', 'label' => 'Odd', 'type' => 'hologram' ), array( 'key' => 'pick', 'type' => 'select' ), array( 'label' => 'No key' ) ) );
check( 'text' === $p['odd']['type'] && 'text' === $p['pick']['type'] && 2 === count( $p ), 'unknown type (or a choice type with no choices) is text; no key is dropped' );

// Grouping: from the definitions, a new field appears, an unknown group is Other.
$groups = array( 'contact' => 'Contact', 'media' => 'Media', 'other' => 'Other' );
$g      = directoryweb_fields_grouped( $lib, array( 'contact' => 'Contact', 'media' => 'Media', 'other' => 'Other' ) );
$ids    = array_column( $g, 'id' );
check( 'contact' === $ids[0] && 'other' === end( $ids ), 'groups follow the list, Other last' );
$sample = array(
	'a' => array( 'label' => 'A', 'group' => 'contact', 'type' => 'email' ),
	'b' => array( 'label' => 'B', 'group' => 'no-such-group', 'type' => 'hologram' ),
	'c' => array( 'label' => 'C', 'group' => '', 'type' => 'text' ),
);
$g = directoryweb_fields_grouped( $sample, $groups );
check( array( 'contact', 'other' ) === array_column( $g, 'id' ), 'an empty group is left out' );
check( array( 'b', 'c' ) === array_column( $g[1]['fields'], 'key' ) && 'text' === $g[1]['fields'][0]['type'], 'unknown or no group falls back to Other; unknown type shows as text' );
$sample['d'] = array( 'label' => 'D', 'group' => 'media', 'type' => 'media' );
$g = directoryweb_fields_grouped( $sample, $groups );
check( array( 'contact', 'media', 'other' ) === array_column( $g, 'id' ) && 'd' === $g[1]['fields'][0]['key'], 'a new field shows up in its group' );
check( 'Misc' === directoryweb_fields_grouped( array( 'x' => array( 'label' => 'X' ) ), array( 'other' => 'Misc' ) )[0]['label'], 'the Other group takes its name from the list' );

// What the plugin no longer ships.
foreach ( array( 'registration', 'donate_url', 'volunteer_url' ) as $k ) {
	check( ! isset( $lib[ $k ] ), "no $k preset" );
}
$bad = array( 'Trust/Society', 'Community centre', 'overnment', 'gov-verified', 'Donate link', 'Volunteer link', 'set by code' );
foreach ( array( 'public/listing-profile.php', 'admin/listing-edit/profile.php', 'includes/core/labels.php', 'includes/models/listing-meta.php', 'includes/schema/schema.php', 'admin/setup-forms.php', 'admin/pages/types.php', 'admin/pages/schema.php', 'admin/pages/forms.php', 'admin/pages/transfer.php', 'admin/pages/claims.php' ) as $f ) {
	foreach ( token_get_all( (string) file_get_contents( $root . '/' . $f ) ) as $t ) {
		if ( is_array( $t ) && in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE ), true ) ) {
			foreach ( $bad as $b ) {
				check( false === strpos( $t[1], $b ), "$f: no \"$b\" in a string (line {$t[2]})" );
			}
		}
	}
}
foreach ( glob( $root . '/acf-json/*.json' ) as $f ) {
	$j = (string) file_get_contents( $f );
	foreach ( array( 'Trust/Society', 'Community centre', 'directoryweb_donate_url', 'directoryweb_volunteer_url', 'directoryweb_registration"' ) as $b ) {
		check( false === strpos( $j, $b ), basename( $f ) . ": no $b" );
	}
}

echo $fails ? "FAILED: $fails of $count\n" : "OK: $count checks\n";
exit( $fails ? 1 : 0 );
