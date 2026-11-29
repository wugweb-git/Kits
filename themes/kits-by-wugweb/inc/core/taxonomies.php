<?php
/**
 * The theme's shared taxonomies, under the names the data already uses (owner, 29 Nov 2026: all four belong to the theme,
 * not to a plugin): kits_place (a state, then its districts), kits_animal, kits_source (where an item came from) and
 * kits_content_type (what kind of item it is: Act, Advisory, Circular, Profile, Page and so on; a content-type preset
 * can add to it). None has public addresses of its own. The same names are used on every site, so nothing moves when a
 * site's data is copied from another.
 *
 * Which post types each one is on: post and page, and what a site adds with the filter kits_taxonomy_object_types
 * ( array $types, string $taxonomy ).
 *
 * @package kits-by-wugweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The taxonomies: name => array( label (plural), singular label, hierarchical, default post types ).
 *
 * @return array<string, array>
 */
function kits_theme_taxonomies(): array {
	return array(
		'kits_place'        => array( 'Places', 'Place', true, array( 'post', 'page' ) ),
		'kits_animal'       => array( 'Animals', 'Animal', false, array( 'post', 'page' ) ),
		'kits_source'       => array( 'Sources', 'Source', false, array( 'post', 'page' ) ),
		'kits_content_type' => array( 'Content types', 'Content type', true, array( 'post', 'page' ) ),
	);
}

add_action(
	'init',
	function () {
		foreach ( kits_theme_taxonomies() as $name => $def ) {
			if ( taxonomy_exists( $name ) ) {
				continue; // A plugin or a site already registered it: it keeps it.
			}
			/**
			 * Filters the post types a theme taxonomy is on.
			 *
			 * @param string[] $types    Post type names.
			 * @param string   $taxonomy The taxonomy name.
			 */
			$types = array_values( array_filter( (array) apply_filters( 'kits_taxonomy_object_types', $def[3], $name ), 'is_string' ) );
			register_taxonomy(
				$name,
				$types,
				array(
					'labels'            => array(
						'name'          => $def[0],
						'singular_name' => $def[1],
						'search_items'  => 'Search ' . strtolower( $def[0] ),
						'all_items'     => 'All ' . strtolower( $def[0] ),
						'edit_item'     => 'Edit ' . strtolower( $def[1] ),
						'add_new_item'  => 'Add ' . strtolower( $def[1] ),
						'not_found'     => 'None found.',
					),
					'hierarchical'      => (bool) $def[2],
					'public'            => false,
					'show_ui'           => true,
					'show_in_menu'      => false, // They sit together under Classifications (below).
					'show_in_rest'      => true,
					'show_admin_column' => true,
					'rewrite'           => false,
					'query_var'         => false,
				)
			);
		}
	},
	5
);

/* ---------- Classifications: one item in the admin menu, one screen per taxonomy (core's own term screens) ---------- */

add_action(
	'admin_menu',
	function () {
		$taxes = array_keys( kits_theme_taxonomies() );
		$first = '';
		foreach ( $taxes as $name ) {
			$tax = get_taxonomy( $name );
			if ( ! $tax ) {
				continue;
			}
			$slug = 'edit-tags.php?taxonomy=' . $name;
			if ( '' === $first ) {
				$first = $slug;
				add_menu_page( 'Classifications', 'Classifications', $tax->cap->manage_terms, $slug, '', 'dashicons-tag', 58 );
			}
			add_submenu_page( $first, $tax->labels->name, $tax->labels->name, $tax->cap->manage_terms, $slug );
		}
	},
	20
);

// Keep Classifications open and the right item highlighted on a term screen.
add_filter(
	'parent_file',
	function ( $parent_file ) {
		global $current_screen;
		$taxes = array_keys( kits_theme_taxonomies() );
		return ( $current_screen && in_array( (string) $current_screen->taxonomy, $taxes, true ) ) ? 'edit-tags.php?taxonomy=' . $taxes[0] : $parent_file;
	}
);

add_filter(
	'submenu_file',
	function ( $submenu_file ) {
		global $current_screen;
		return ( $current_screen && array_key_exists( (string) $current_screen->taxonomy, kits_theme_taxonomies() ) ) ? 'edit-tags.php?taxonomy=' . $current_screen->taxonomy : $submenu_file;
	}
);
