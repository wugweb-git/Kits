<?php
/**
 * Animal Writes site layer for DirectoryWeb 1.4.0 and later (1.3.0 for the first part). DirectoryWeb is a generic directory; everything that is only
 * for the Animal Writes site lives here, unchanged: the wording, the India PIN lookup and bounds, the Find help block and
 * its links, the district helpline cards, the small-district local card, the veterinary type filter and the services list,
 * government-list Verified, the Featured in lists, the data sources, the Directory titles and intros, the claim page
 * copy, the India geocoding, and (1.4.0) the registration fields (AWBI, 12A, 80G, FCRA, NGO Darpan) and the India places data. Not part of the plugin zip: it must be deployed alongside DirectoryWeb 1.4.0 (see ../README.md).
 *
 * @package animalwrites-directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/config-names.php'; // earlier wp-config.php names -> DirectoryWeb's own constants (before the plugin loads).

add_filter(
	'directoryweb_labels',
	function ( $labels ) {
		return array_merge(
			(array) $labels,
			array(
				'animals'          => 'Animals helped',
				'animals_help'     => 'Comma separated, e.g. dogs, cats, cattle, birds',
				'external_profile' => 'ngobase.org profile',
				'payment_id'       => 'UPI ID',
			)
		);
	}
);

// What the plugin no longer carries, kept here in its old place and wording: the registration number, the Donate and Volunteer
// links, and the Google category example. Runs before registrations.php, which adds its fields after the registration number.
add_filter(
	'directoryweb_meta_fields',
	function ( $fields ) {
		$out = array();
		foreach ( (array) $fields as $k => $def ) {
			$out[ $k ] = $def;
			if ( 'g_category' === $k ) {
				$out[ $k ][1] = 'Google category (e.g. Animal shelter)';
			}
			if ( 'head' === $k ) {
				$out['registration'] = array( 'string', 'Registration (Trust/Society number)', 'organisation', array( 'type' => 'text' ) );
			}
			if ( 'languages' === $k ) {
				$out['donate_url']    = array( 'string', 'Donate link', 'links', array( 'type' => 'url' ) );
				$out['volunteer_url'] = array( 'string', 'Volunteer link', 'links', array( 'type' => 'url' ) );
			}
		}
		return $out;
	},
	5
);
add_filter(
	'directoryweb_listing_fields',
	function ( $groups ) {
		$out = array();
		foreach ( (array) $groups as $g => $list ) {
			$out[ $g ] = array();
			foreach ( (array) $list as $k => $f ) {
				if ( 'aw_g_category' === $k ) {
					$f[2] = 'As on the Google profile, e.g. Animal shelter';
				}
				$out[ $g ][ $k ] = $f;
				if ( 'About' === $g && 'aw_head' === $k ) {
					$out[ $g ]['aw_registration'] = array( 'Registration', 'text', 'Trust/Society registration number' );
				}
			}
		}
		$out['Support'] = array(
			'aw_donate_url'    => array( 'Donate link', 'url', '' ),
			'aw_volunteer_url' => array( 'Volunteer link', 'url', '' ),
		);
		return $out;
	},
	5
);

// The wording these two verification fields had before the plugin's labels were made neutral (Animal Writes sets them by code
// from the government registers).
add_filter(
	'directoryweb_meta_fields',
	function ( $fields ) {
		$fields = (array) $fields;
		if ( isset( $fields['gov_verified_on'] ) ) {
			$fields['gov_verified_on'][1] = 'Verified: date of the government document (Y-m-d; set by code, gov-verified.php)';
		}
		if ( isset( $fields['gov_verified_by'] ) ) {
			$fields['gov_verified_by'][1] = 'Verified: the government sources (set by code)';
		}
		return $fields;
	}
);

// The India and animal welfare registration fields (AWBI, 12A, 80G, FCRA, NGO Darpan), their wording and the places data are in
// includes/registrations.php; the plugin (1.4.0) carries none of them.
add_filter( 'directoryweb_pin_lookup_enabled', '__return_true' );

// "Near me" stays inside India (min latitude, max latitude, min longitude, max longitude).
add_filter(
	'directoryweb_near_bounds',
	function () {
		return array( 6.0, 37.5, 68.0, 98.0 );
	}
);

// The Animal Writes features and data, loaded once every plugin is (they use DirectoryWeb's functions when they run).
add_action(
	'plugins_loaded',
	function () {
		if ( ! defined( 'DIRECTORYWEB_LOADED' ) ) {
			return; // DirectoryWeb is not active: nothing to extend.
		}
		foreach ( array( 'registrations', 'types', 'copy', 'sources', 'pin-lookup', 'local-cards', 'district-helplines', 'find-help', 'directoryweb-local-card', 'directoryweb-helplines', 'directoryweb-find-help', 'gov-verified', 'featured', 'stored-keys' ) as $directoryweb_aw_file ) {
			require_once __DIR__ . '/includes/' . $directoryweb_aw_file . '.php';
		}
	},
	5
);

/** Animal Writes' claim form also holds the AWBI dates (moved from Kits Core's KITS_FF_DATES in Kits Core 1.4.1). */
add_filter( 'directoryweb_ff_dates', static fn( $d ) => array_values( array_unique( array_merge( (array) $d, array( 'l_awbi_rec', 'l_awbi_ren', 'l_awbi_valid' ) ) ) ) );

// Phone numbers on this site are Indian: +91, ten digits not starting with 0, saved as "+91 98765 43210" (the plugin's own
// fallback; with Kits Core active its rule is used).
add_filter(
	'directoryweb_phone_settings',
	fn( $s ) => array_merge(
		(array) $s,
		array(
			'code'    => '+91',
			'pattern' => '/^[1-9]\d{9}$/',
			'group'   => 5,
		)
	)
);

// The "Is this your organisation?" card of the listing templates is hidden once the listing is verified (it was a hook inside
// DirectoryWeb's listing-template.php, on the block's saved name animal-writes/listing-help, which stays in existing content).
add_filter(
	'render_block_animal-writes/listing-help',
	fn( $html, $block = array(), $instance = null ) => function_exists( 'directoryweb_claim_card_render' ) ? directoryweb_claim_card_render( $html, $block, $instance ) : $html,
	10,
	3
);

// The claim page's head band is the theme's own band (aw_head_band in the one-theme sections), as it was before DirectoryWeb
// took the plugin's own prefix; without the theme, DirectoryWeb's generic band stays.
add_filter(
	'directoryweb_head_band_html',
	fn( $html, $a = array() ) => function_exists( 'aw_head_band' ) ? (string) aw_head_band( (array) $a ) : $html,
	10,
	2
);
