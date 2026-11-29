<?php
/**
 * Animal Writes' values for the Kits Core admin layer (plugins/kits-core/includes/admin-layer/, moved there from this
 * plugin on 18 Nov 2026). Like kits-config.php, this is site configuration, not code: it names the site's content
 * menus, labels, retired types and shortcodes, the edit-screen map and the Overview. Its final home is the site's
 * settings (docs/content-blocks-feasibility.md §22), together with kits-config.php.
 *
 * Moved from Animal Writes Core's admin-config.php (19 Nov 2026) into the theme's site layer; loaded by site.php.
 *
 * @package kits-by-wugweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Menus and labels (was admin-ia.php) ---------- */

add_filter( 'kits_comments_off', '__return_true' ); // Comments hidden and off sitewide.
// Testimonials were a 1.0 leftover (0 items, exported to aw-private on 8 Oct 2026); [aw_banner] was replaced by the
// Banner pattern. Both still sit in old content (Home) and print nothing.
add_filter( 'kits_retired_shortcodes', fn( $tags ) => array_merge( (array) $tags, array( 'aw_testimonials', 'aw_banner' ) ) );
add_filter(
	'kits_admin_post_type_labels',
	fn( $labels ) => array_merge(
		(array) $labels,
		array(
			'aw_campaign' => array(
				'name'      => 'Campaigns',
				'menu_name' => 'Campaigns',
			),
			'aw_message'  => array( // the contact form's messages
				'name'      => 'Contact messages',
				'menu_name' => 'Contact messages',
				'all_items' => 'Contact messages',
			),
		)
	)
);
// Retired from the menu: website forms are in Mail, claims in Fluent Forms; items keep their data.
add_filter( 'kits_admin_hidden_post_types', fn( $types ) => array_merge( (array) $types, array( 'aw_message', 'aw_claim' ) ) );
// Opening a contact message marks it read.
add_filter( 'kits_admin_read_marks', fn( $marks ) => array_merge( (array) $marks, array( 'aw_message' => 'aw_read' ) ) );
// Menu order follows the site: Directory · News · Resources · Library · Opportunities · Campaigns · Press coverage.
add_filter(
	'kits_admin_content_menus',
	fn() => array(
		'edit.php?post_type=directoryweb_listing',
		'edit.php?post_type=aw_news',
		'edit.php',
		'edit.php?post_type=aw_legal',
		'edit.php?post_type=aw_opportunity',
		'edit.php?post_type=aw_campaign',
		'edit.php?post_type=aw_press',
	)
);

/* ---------- Edit fields ---------- */

add_filter( 'kits_library_post_type', fn() => 'aw_legal' );

