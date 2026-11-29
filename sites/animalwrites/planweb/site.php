<?php
/**
 * Animal Writes site layer for PlanWeb. Load as a must-use plugin (wp-content/mu-plugins/). It is not part of any
 * distributed package: it holds what belongs to this one site, which PlanWeb used to carry. Needs PlanWeb 0.5.0.
 *
 * @package animalwrites-site
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Inert without PlanWeb: nothing below loads, hooks or registers until PlanWeb is on (it defines PLANWEB_VERSION on load).
if ( ! function_exists( 'planweb_next' ) && ! defined( 'PLANWEB_VERSION' ) ) {
	add_action(
		'plugins_loaded',
		function () {
			if ( defined( 'PLANWEB_VERSION' ) ) {
				require_once __FILE__;
			}
		},
		20
	);
	return;
}

// The team's Dates calendar (Kits → Dates), aw_team_dates() and the seeded and campaign dates, moved here unchanged.
require_once __DIR__ . '/team-dates.php';

// The one-time 14 Nov 2026 move of Animal Writes entries (channels in titles, seven reminders to Done), moved here unchanged.
require_once __DIR__ . '/migrate.php';

// The earlier Dates list PlanWeb imports from once it is on (option aw_team_dates). The source value is the one stored on
// entries already imported, so the one-for-one check keeps matching them. The import waits for the 11 Nov note rename.
add_filter(
	'planweb_import_source',
	function () {
		return array(
			'option' => 'aw_team_dates',
			'source' => 'aw_team_dates',
			'wait'   => 'aw_team_dates_links_note_1111',
		);
	}
);

// Entry times on this site are Indian Standard Time, whatever zone Settings, General holds: the calendar feed (calendar.ics)
// keeps writing them in Asia/Kolkata, as it did when PlanWeb fixed that zone itself.
add_filter(
	'planweb_feed_timezone',
	function () {
		return 'Asia/Kolkata';
	}
);

// News and Directory are imported in bulk (hundreds a month): off in the site schedule until ticked.
add_filter(
	'planweb_site_skip_types',
	function () {
		return array( 'aw_news', 'directoryweb_listing' );
	}
);

// The posting tools this site uses (or turned down) outside PlanWeb; PlanWeb names none of them.
add_filter(
	'planweb_services',
	function ( $services ) {
		$out = (array) $services;
		foreach ( array(
			array( 'meta-business-suite', 'Meta Business Suite', __( 'Used outside PlanWeb', 'animalwrites-site' ), '', __( 'Facebook, Instagram and Threads posts are scheduled there by hand. Nothing is posted from here.', 'animalwrites-site' ) ),
			array( 'buffer', __( 'Buffer (free plan)', 'animalwrites-site' ), __( 'Used outside PlanWeb', 'animalwrites-site' ), '', __( 'LinkedIn and X posts are scheduled there by hand. Nothing is posted from here.', 'animalwrites-site' ) ),
			array( 'metricool', 'Metricool', __( 'Rejected', 'animalwrites-site' ), 'warn', __( 'Rejected on 13 Nov 2026. Not used.', 'animalwrites-site' ) ),
			array( 'postiz', 'Postiz', __( 'Rejected', 'animalwrites-site' ), 'warn', __( 'Rejected on 13 Nov 2026. Not used.', 'animalwrites-site' ) ),
		) as $r ) {
			$out[] = array(
				'slug'    => $r[0],
				'name'    => $r[1],
				'status'  => $r[2],
				'tone'    => $r[3],
				'summary' => $r[4],
			);
		}
		return $out;
	}
);
