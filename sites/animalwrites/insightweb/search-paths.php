<?php
/**
 * Animal Writes addresses and market for InsightWeb. InsightWeb names no path, place or country: it asks these filters,
 * and a new site gets neutral defaults (the home page, the blog page, the public archives; the site language). The values
 * below are exactly what InsightWeb 1.4.x carried in its code for this one site.
 *
 * @package animalwrites-site
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The pages of the PageSpeed sample before the newest items (was psi.php's fixed list). */
function aw_insightweb_psi_fixed_paths(): array {
	return array( '/', '/news/', '/directory/', '/library/', '/resources/', '/opportunities/', '/campaigns/', '/about/' );
}

/** The addresses the crawl check also asks (was crawlcheck.php's list). */
function aw_insightweb_crawl_paths(): array {
	return array( '/about/', '/contact/', '/directory/', '/library/', '/news/', '/campaigns/' );
}

/** Path classes of the canonical-owner ladder (was score.php insightweb_si_page_class()). */
function aw_insightweb_page_class_paths(): array {
	return array(
		'resource'  => array( '*/resources/', '*/resource/' ),
		'news'      => array( '/news/' ),
		'directory' => array( '/directory/' ),
		'library'   => array( '/library/' ),
		'campaign'  => array( '/campaign' ),
	);
}

add_filter( 'insightweb_si_psi_fixed_paths', 'aw_insightweb_psi_fixed_paths' );
add_filter( 'insightweb_si_psi_place_slugs', fn() => array( 'kerala', 'pune' ) );
add_filter( 'insightweb_si_crawl_paths', 'aw_insightweb_crawl_paths' );
add_filter( 'insightweb_si_crawl_resource_path', fn() => '/resources/' ); // Resources guides are posts under /resources/.
add_filter( 'insightweb_si_page_class_paths', 'aw_insightweb_page_class_paths' );
add_filter( 'insightweb_si_news_paths', fn() => array( '/news/' ) );
add_filter(
	'insightweb_si_subject_paths',
	fn() => array(
		'library'     => array( '/library/' ),
		'library_old' => array( '/legal-watch/' => '/library/' ), // the old address redirects to /library/
		'listing'     => array( '/directory/' ),
	)
);
// A Library item an owning guide lists by hand (the AWBI circular for the World Animal Day guide).
add_filter(
	'insightweb_si_library_link',
	fn() => array(
		'owner_prefix' => '/resources/',
		'meta_key'     => 'aw_rel_resource',
	)
);

// The market of the Rising worker (Trends, GDELT, Google News) and the live position check.
add_filter(
	'insightweb_si_rising_market',
	fn() => array(
		'country'  => 'IN',
		'language' => 'en',
		'hl'       => 'en-IN',
		'ceid'     => 'IN:en',
		'timezone' => 'Asia/Kolkata',
	)
);

// Wording and lists the plugin keeps generic: restored here exactly as InsightWeb 1.2.0 carried them.
add_filter( 'insightweb_si_not_plural_words', fn( $w ) => array_merge( (array) $w, array( 'rabies', 'scabies' ) ) ); // 'rabies' sat in the plugin's list; 'scabies' was already there
add_filter( 'insightweb_si_who_words', fn( $w ) => array_merge( (array) $w, array( 'rabies' ) ) ); // "who rabies guidelines" is the WHO, not a question
add_filter( 'insightweb_si_paste_placeholder', fn() => "stray dog bite, +140%\nstray dog bite, https://x.com/…" );
add_filter( 'insightweb_si_live_origins', fn( $o ) => array_merge( (array) $o, array( 'https://www.google.co.in' ) ) );
add_filter( 'insightweb_si_search_places', fn( $w ) => array_merge( (array) $w, array( 'dir-pin' => 'Directory PIN code' ) ) );
add_filter(
	'insightweb_si_import_kinds',
	function ( $k ) {
		$k = (array) $k;
		if ( isset( $k['gov'] ) ) {
			$k['gov'] = 'data.gov.in / IDSP figures (paste: state, measure, value, as of, source URL)';
		}
		return $k;
	}
);
