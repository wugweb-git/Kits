<?php
/**
 * DirectoryWeb's own functions: the listing type, the field group lists, activation and deactivation.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The listing post type: a public type whose identifier stays `directoryweb_listing`, with the Directory's own address (/directory/),
 * and the core category on it.
 */
function directoryweb_register_listing_type(): void {
	$args = array(
		'labels'       => array(
			'name'               => __( 'Listings', 'directoryweb' ),
			'singular_name'      => __( 'Listing', 'directoryweb' ),
			'add_new'            => __( 'Add listing', 'directoryweb' ),
			'add_new_item'       => __( 'Add listing', 'directoryweb' ),
			'edit_item'          => __( 'Edit listing', 'directoryweb' ),
			'new_item'           => __( 'New listing', 'directoryweb' ),
			'view_item'          => __( 'View listing', 'directoryweb' ),
			'search_items'       => __( 'Search listings', 'directoryweb' ),
			'not_found'          => __( 'No listings found.', 'directoryweb' ),
			'not_found_in_trash' => __( 'No listings in the trash.', 'directoryweb' ),
			'all_items'          => __( 'All listings', 'directoryweb' ),
			'items_list'         => __( 'Listings list', 'directoryweb' ),
			'filter_items_list'  => __( 'Filter listings list', 'directoryweb' ),
			'items_list_navigation' => __( 'Listings list navigation', 'directoryweb' ),
		),
		'public'       => true,
		'show_in_rest' => true,
		'has_archive'  => 'directory',
		'rewrite'      => array( 'slug' => 'directory/org', 'with_front' => false ), // singles at /directory/org/{slug}/ so the place pages /directory/{state}/ stay free (directory.php)
		'menu_icon'    => 'dashicons-location',
		'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'revisions' ),
		'taxonomies'   => array( 'category' ),
	);
	register_post_type( 'directoryweb_listing', $args );
	register_taxonomy_for_object_type( 'category', 'directoryweb_listing' );
}
/** One flush of the rewrite rules after the first deploy of a version (the Directory addresses come from this plugin now). */
add_action(
	'init',
	function () {
		if ( DIRECTORYWEB_VERSION !== get_option( 'directoryweb_rewrite_ver' ) ) {
			flush_rewrite_rules();
			update_option( 'directoryweb_rewrite_ver', DIRECTORYWEB_VERSION, false );
		}
	},
	99
);

/** Activation: rewrite rules for the Directory addresses, the capability, one flush. */
function directoryweb_activate(): void {
	if ( ! defined( 'DIRECTORYWEB_LOADED' ) ) {
		return;
	}
	directoryweb_register_listing_type();
	directoryweb_directory_rewrites();
	directoryweb_register_meta();
	if ( function_exists( 'directoryweb_register_meta' ) ) {
		directoryweb_register_meta();
	}
	directoryweb_caps_grant();
	if ( function_exists( 'directoryweb_ensure_claim_page' ) ) {
		directoryweb_ensure_claim_page(); // the /claim/ page the claim links point to
	}
	flush_rewrite_rules();
	update_option( 'directoryweb_rewrite_ver', DIRECTORYWEB_VERSION, false );
}

/** Deactivation: the hourly count job is unscheduled and the rewrite rules are flushed; nothing is deleted. */
function directoryweb_deactivate(): void {
	wp_unschedule_hook( 'directoryweb_stats_build' ); // the hourly count and any waiting "count now"; the next admin visit after reactivation schedules it again
	flush_rewrite_rules();
}
