<?php
/**
 * Animal Writes' market and site-specific lists for SourceWeb: everything the plugin used to spell for India and for this
 * site's publishers, now supplied through SourceWeb's neutral filters. Filters only, so it is safe to load before SourceWeb.
 * The values are exactly the ones the plugin had built in, so this site behaves as before (tests/market-test.php compares
 * the old and the new output).
 *
 * @package animalwrites-sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The values, in one place (the filters below and the test read them).
 *
 * @return array<string, mixed>
 */
function animalwrites_sourceweb_market_values(): array {
	return array(
		'market'         => array(
			'country'    => 'IN',
			'language'   => 'en',
			'hl'         => 'en-IN',
			'ceid'       => 'IN:en',
			'timezone'   => 'Asia/Kolkata', // UTC+5:30, no daylight saving: the schedule offset is 330 minutes
			'tz_label'   => 'IST',
			'query_term' => 'India', // added to each Google News keyword search and stripped from its label
			'places'     => array( 'India', 'Mumbai', 'Delhi', 'Bengaluru', 'Kolkata', 'Chennai', 'Hyderabad', 'Pune', 'Lucknow', 'Akashvani' ),
		),
		'title_stop'     => array( 'india', 'indian' ),
		'address_stop'   => array( 'india', 'tal', 'taluka', 'taluk', 'pin', 'pincode' ),
		'mail_domains'   => array( 'yahoo.co.in', 'yahoo.in', 'rediffmail.com' ),
		'title_tail'     => array( 'scc times' ),
		'photo_places'   => array( 'india', 'indian', 'kerala', 'delhi', 'mumbai', 'bengal', 'karnataka', 'rajasthan', 'assam', 'goa', 'tamil', 'nepal' ),
		'release_hosts'  => array(
			'pib.gov.in' => array(
				'id_param'    => 'prid',
				'source_type' => 'pib',
				'kind'        => 'official-release',
				'image'       => '#<img[^>]+src=["\'](https://static\.pib\.gov\.in/WriteReadData/userfiles/image/[^"\']+)#i',
			),
		),
		'document_hosts' => array(
			'hostable' => '/(^|\.)(sci\.gov\.in|egazette\.gov\.in|egazette\.nic\.in|indiacode\.nic\.in|indiacode\.gov\.in|ecourts\.gov\.in)$|^indian-(supreme|high)-court-judgments\.s3\.ap-south-1\.amazonaws\.com$/i',
			'mirror'   => '/(^|\.)(gov\.in|nic\.in)$|^indian-(supreme|high)-court-judgments\.s3\.ap-south-1\.amazonaws\.com$/i',
			'refetch'  => '/(^|\.)(gov\.in|nic\.in)$/i',
		),
		'ca_hosts'       => array( 'egazette.gov.in' ),
		'relay_map'      => array( 'substack.com' => 'peopleforanimals.substack.com' ),
		'run_note'       => '07:10 IST',
	);
}

$animalwrites_sourceweb_values = animalwrites_sourceweb_market_values();

add_filter(
	'sourceweb_market',
	function ( $set ) {
		return array_merge( (array) $set, animalwrites_sourceweb_market_values()['market'] );
	}
);
foreach (
	array(
		'sourceweb_title_stop_words'    => 'title_stop',
		'sourceweb_address_stop_words'  => 'address_stop',
		'sourceweb_mail_domains'        => 'mail_domains',
		'sourceweb_title_tail_words'    => 'title_tail',
		'sourceweb_photo_place_words'   => 'photo_places',
		'sourceweb_ca_bundle_hosts'     => 'ca_hosts',
	) as $animalwrites_sourceweb_tag => $animalwrites_sourceweb_key
) {
	add_filter(
		$animalwrites_sourceweb_tag,
		function ( $words ) use ( $animalwrites_sourceweb_key ) {
			return array_merge( (array) $words, animalwrites_sourceweb_market_values()[ $animalwrites_sourceweb_key ] );
		}
	);
}
add_filter(
	'sourceweb_release_hosts',
	function ( $hosts ) {
		return (array) $hosts + animalwrites_sourceweb_market_values()['release_hosts'];
	}
);
add_filter(
	'sourceweb_document_host_patterns',
	function ( $patterns ) {
		return array_merge( (array) $patterns, animalwrites_sourceweb_market_values()['document_hosts'] );
	}
);
// The migration narrows the built-in substack.com relay to People for Animals' Substack only (owner's decision 8, 25 Oct 2026).
add_filter(
	'sourceweb_relay_host_map',
	function ( $map ) {
		return (array) $map + animalwrites_sourceweb_market_values()['relay_map'];
	}
);
// The workers write the "about India" verdict under the key `india` (stored on every item already).
add_filter(
	'sourceweb_relevance_market_key',
	function () {
		return 'india';
	}
);
// Search Insights' daily Search Console run is at 07:10 IST (its worker's schedule).
add_filter(
	'sourceweb_search_insights_run_note',
	function () {
		return animalwrites_sourceweb_market_values()['run_note'];
	}
);

// The issuers the plugin carried for India: the Gazette of India and the Press Information Bureau, in their old places.
add_filter(
	'sourceweb_issuers_base',
	function ( $base ) {
		$out = array();
		foreach ( (array) $base as $slug => $name ) {
			$out[ $slug ] = $name;
			if ( 'high-court' === $slug ) { // the National Green Tribunal sat after the High Court (moved out of SourceWeb, 28 Nov 2026)
				$out['national-green-tribunal'] = 'National Green Tribunal';
			}
			if ( 'parliament' === $slug ) {
				$out['gazette'] = 'Gazette of India';
				$out['pib']     = 'Press Information Bureau';
			}
		}
		return isset( $out['gazette'] ) ? $out + array_diff_key( array( 'national-green-tribunal' => 'National Green Tribunal' ), $out ) : $out + array( 'national-green-tribunal' => 'National Green Tribunal', 'gazette' => 'Gazette of India', 'pib' => 'Press Information Bureau' );
	}
);
add_filter(
	'sourceweb_issuer_short_defaults',
	function ( $short ) {
		return array_merge( (array) $short, array( 'national-green-tribunal' => 'NGT', 'pib' => 'PIB', 'gazette' => 'Gazette' ) );
	}
);

// The one Google News search the workers always make besides the Include words (their EXTRA_SEARCHES).
add_filter(
	'sourceweb_extra_searches',
	function ( $searches ) {
		return array_merge( (array) $searches, array( 'stray dogs' ) );
	}
);

// The Directory's kinds of organisation the relevance check reads names of: animal welfare organisations, ABC centres, wildlife rescue.
add_filter(
	'sourceweb_relevance_directory_tags',
	function ( $tags ) {
		return array_merge( (array) $tags, array( 'animal-welfare-organisation', 'abc-centre', 'wildlife-rescue' ) );
	}
);
