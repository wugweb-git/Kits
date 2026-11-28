<?php
/**
 * Animal Writes theme layer: the earlier aw_* function names this layer's own files still call, as thin wrappers over
 * the plugins' renamed functions (directoryweb_*, sourceweb_*, rankweb_*, kits_*). Loaded first by site.php. Each one
 * is declared only when the name is free and returns null when the plugin that owns the new name is not active, so a
 * missing plugin never fatals. Generated from a scan of the layer's calls; add a line here when the layer calls a new old name.
 *
 * @package kits-by-wugweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'aw_block_claim_cta' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_claim_cta( ...$args ) {
		return function_exists( 'directoryweb_block_claim_cta' ) ? directoryweb_block_claim_cta( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_about' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_about( ...$args ) {
		return function_exists( 'directoryweb_block_listing_about' ) ? directoryweb_block_listing_about( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_activity' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_activity( ...$args ) {
		return function_exists( 'directoryweb_block_listing_activity' ) ? directoryweb_block_listing_activity( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_campaigns' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_campaigns( ...$args ) {
		return function_exists( 'directoryweb_block_listing_campaigns' ) ? directoryweb_block_listing_campaigns( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_contact' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_contact( ...$args ) {
		return function_exists( 'directoryweb_block_listing_contact' ) ? directoryweb_block_listing_contact( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_help' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_help( ...$args ) {
		return function_exists( 'directoryweb_block_listing_help' ) ? directoryweb_block_listing_help( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_location' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_location( ...$args ) {
		return function_exists( 'directoryweb_block_listing_location' ) ? directoryweb_block_listing_location( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_opportunities' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_opportunities( ...$args ) {
		return function_exists( 'directoryweb_block_listing_opportunities' ) ? directoryweb_block_listing_opportunities( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_organisation' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_organisation( ...$args ) {
		return function_exists( 'directoryweb_block_listing_organisation' ) ? directoryweb_block_listing_organisation( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_photos' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_photos( ...$args ) {
		return function_exists( 'directoryweb_block_listing_photos' ) ? directoryweb_block_listing_photos( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_press' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_press( ...$args ) {
		return function_exists( 'directoryweb_block_listing_press' ) ? directoryweb_block_listing_press( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_profiles' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_profiles( ...$args ) {
		return function_exists( 'directoryweb_block_listing_profiles' ) ? directoryweb_block_listing_profiles( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_registrations' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_registrations( ...$args ) {
		return function_exists( 'directoryweb_block_listing_registrations' ) ? directoryweb_block_listing_registrations( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_services' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_services( ...$args ) {
		return function_exists( 'directoryweb_block_listing_services' ) ? directoryweb_block_listing_services( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_listing_support' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_listing_support( ...$args ) {
		return function_exists( 'directoryweb_block_listing_support' ) ? directoryweb_block_listing_support( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_block_org_details' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_block_org_details( ...$args ) {
		return function_exists( 'directoryweb_block_org_details' ) ? directoryweb_block_org_details( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_browse_states' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_browse_states( ...$args ) {
		return function_exists( 'directoryweb_browse_states' ) ? directoryweb_browse_states( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_claim_head_band' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_claim_head_band( ...$args ) {
		return function_exists( 'directoryweb_claim_head_band' ) ? directoryweb_claim_head_band( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_current_place' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_current_place( ...$args ) {
		return function_exists( 'directoryweb_current_place' ) ? directoryweb_current_place( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_current_type_name' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_current_type_name( ...$args ) {
		return function_exists( 'directoryweb_current_type_name' ) ? directoryweb_current_type_name( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_dir_panels_html' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_dir_panels_html( ...$args ) {
		return function_exists( 'directoryweb_dir_panels_html' ) ? directoryweb_dir_panels_html( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_dir_place' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_dir_place( ...$args ) {
		return function_exists( 'directoryweb_dir_place' ) ? directoryweb_dir_place( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_dir_search_controls' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_dir_search_controls( ...$args ) {
		return function_exists( 'directoryweb_dir_search_controls' ) ? directoryweb_dir_search_controls( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_dir_tools_html' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_dir_tools_html( ...$args ) {
		return function_exists( 'directoryweb_dir_tools_html' ) ? directoryweb_dir_tools_html( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_directory_h1' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_directory_h1( ...$args ) {
		return function_exists( 'directoryweb_directory_h1' ) ? directoryweb_directory_h1( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_directory_intro' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_directory_intro( ...$args ) {
		return function_exists( 'directoryweb_directory_intro' ) ? directoryweb_directory_intro( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_directory_query_vars' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_directory_query_vars( ...$args ) {
		return function_exists( 'directoryweb_directory_query_vars' ) ? directoryweb_directory_query_vars( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_district_helplines_row' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_district_helplines_row( ...$args ) {
		return function_exists( 'directoryweb_district_helplines_row' ) ? directoryweb_district_helplines_row( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_edit_screen_boxes' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_edit_screen_boxes( ...$args ) {
		return function_exists( 'kits_edit_screen_boxes' ) ? kits_edit_screen_boxes( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_edit_screen_map' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_edit_screen_map( ...$args ) {
		return function_exists( 'kits_edit_screen_map' ) ? kits_edit_screen_map( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_enrich_field_rules' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_enrich_field_rules( ...$args ) {
		return function_exists( 'sourceweb_enrich_field_rules' ) ? sourceweb_enrich_field_rules( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_enrich_sources' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_enrich_sources( ...$args ) {
		return function_exists( 'sourceweb_enrich_sources' ) ? sourceweb_enrich_sources( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_error_count_daily' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_error_count_daily( ...$args ) {
		return function_exists( 'kits_error_count_daily' ) ? kits_error_count_daily( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_faq_html' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_faq_html( ...$args ) {
		return function_exists( 'rankweb_faq_html' ) ? rankweb_faq_html( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_favicon_url' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_favicon_url( ...$args ) {
		return function_exists( 'sourceweb_favicon_url' ) ? sourceweb_favicon_url( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_featured_admin_rows' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_featured_admin_rows( ...$args ) {
		return function_exists( 'directoryweb_featured_admin_rows' ) ? directoryweb_featured_admin_rows( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_featured_aliases' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_featured_aliases( ...$args ) {
		return function_exists( 'directoryweb_featured_aliases' ) ? directoryweb_featured_aliases( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_featured_shared' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_featured_shared( ...$args ) {
		return function_exists( 'directoryweb_featured_shared' ) ? directoryweb_featured_shared( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_find_by_source' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_find_by_source( ...$args ) {
		return function_exists( 'sourceweb_find_by_source' ) ? sourceweb_find_by_source( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_find_by_title' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_find_by_title( ...$args ) {
		return function_exists( 'sourceweb_find_by_title' ) ? sourceweb_find_by_title( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_form_page_listing' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_form_page_listing( ...$args ) {
		return function_exists( 'directoryweb_form_page_listing' ) ? directoryweb_form_page_listing( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_gov_verified_count' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_gov_verified_count( ...$args ) {
		return function_exists( 'directoryweb_gov_verified_count' ) ? directoryweb_gov_verified_count( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_gov_verified_line' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_gov_verified_line( ...$args ) {
		return function_exists( 'directoryweb_gov_verified_line' ) ? directoryweb_gov_verified_line( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_host' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_host( ...$args ) {
		return function_exists( 'sourceweb_host' ) ? sourceweb_host( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_issuer_box' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_issuer_box( ...$args ) {
		return function_exists( 'sourceweb_issuer_box' ) ? sourceweb_issuer_box( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_item_place' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_item_place( ...$args ) {
		return function_exists( 'directoryweb_item_place' ) ? directoryweb_item_place( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_item_place_names' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_item_place_names( ...$args ) {
		return function_exists( 'directoryweb_item_place_names' ) ? directoryweb_item_place_names( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_item_places' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_item_places( ...$args ) {
		return function_exists( 'directoryweb_item_places' ) ? directoryweb_item_places( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_link' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_link( ...$args ) {
		return function_exists( 'kits_link' ) ? kits_link( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_listing_here' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_listing_here( ...$args ) {
		return function_exists( 'directoryweb_listing_here' ) ? directoryweb_listing_here( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_listing_last_updated' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_listing_last_updated( ...$args ) {
		return function_exists( 'directoryweb_listing_last_updated' ) ? directoryweb_listing_last_updated( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_listing_public_count' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_listing_public_count( ...$args ) {
		return function_exists( 'directoryweb_listing_public_count' ) ? directoryweb_listing_public_count( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_listing_sources_html' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_listing_sources_html( ...$args ) {
		return function_exists( 'directoryweb_listing_sources_html' ) ? directoryweb_listing_sources_html( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_local_card' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_local_card( ...$args ) {
		return function_exists( 'directoryweb_local_card' ) ? directoryweb_local_card( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_media_reuse_log' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_media_reuse_log( ...$args ) {
		return function_exists( 'kits_media_reuse_log' ) ? kits_media_reuse_log( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_nl_ff_form' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_nl_ff_form( ...$args ) {
		return function_exists( 'mailweb_nl_ff_form' ) ? mailweb_nl_ff_form( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_place_count' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_place_count( ...$args ) {
		return function_exists( 'directoryweb_place_count' ) ? directoryweb_place_count( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_place_counts' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_place_counts( ...$args ) {
		return function_exists( 'directoryweb_place_counts' ) ? directoryweb_place_counts( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_place_meta_clause' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_place_meta_clause( ...$args ) {
		return function_exists( 'directoryweb_place_meta_clause' ) ? directoryweb_place_meta_clause( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_published_ts' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_published_ts( ...$args ) {
		return function_exists( 'sourceweb_published_ts' ) ? sourceweb_published_ts( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_publisher_of' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_publisher_of( ...$args ) {
		return function_exists( 'sourceweb_publisher_of' ) ? sourceweb_publisher_of( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_publishers' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_publishers( ...$args ) {
		return function_exists( 'sourceweb_publishers' ) ? sourceweb_publishers( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_rel_time_html' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_rel_time_html( ...$args ) {
		return function_exists( 'sourceweb_rel_time_html' ) ? sourceweb_rel_time_html( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_relay_log' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_relay_log( ...$args ) {
		return function_exists( 'sourceweb_relay_log' ) ? sourceweb_relay_log( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_relevance_store' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_relevance_store( ...$args ) {
		return function_exists( 'sourceweb_relevance_store' ) ? sourceweb_relevance_store( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_research_authors_text' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_research_authors_text( ...$args ) {
		return function_exists( 'sourceweb_research_authors_text' ) ? sourceweb_research_authors_text( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_research_study_title' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_research_study_title( ...$args ) {
		return function_exists( 'sourceweb_research_study_title' ) ? sourceweb_research_study_title( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_roles' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_roles( ...$args ) {
		return function_exists( 'mailweb_roles' ) ? mailweb_roles( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_scf_groups' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_scf_groups( ...$args ) {
		return function_exists( 'kits_scf_groups' ) ? kits_scf_groups( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_seo_category_counts' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_seo_category_counts( ...$args ) {
		return function_exists( 'rankweb_seo_category_counts' ) ? rankweb_seo_category_counts( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_seo_dir_data' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_seo_dir_data( ...$args ) {
		return function_exists( 'rankweb_seo_dir_data' ) ? rankweb_seo_dir_data( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_seo_term_title' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_seo_term_title( ...$args ) {
		return function_exists( 'rankweb_seo_term_title' ) ? rankweb_seo_term_title( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_services' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_services( ...$args ) {
		return function_exists( 'directoryweb_services' ) ? directoryweb_services( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_source_row' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_source_row( ...$args ) {
		return function_exists( 'sourceweb_source_row' ) ? sourceweb_source_row( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_source_row_html' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_source_row_html( ...$args ) {
		return function_exists( 'sourceweb_source_row_html' ) ? sourceweb_source_row_html( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_sources_config' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_sources_config( ...$args ) {
		return function_exists( 'sourceweb_sources_config' ) ? sourceweb_sources_config( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_sourcing_cli_backup_options' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_sourcing_cli_backup_options( ...$args ) {
		return function_exists( 'sourceweb_sourcing_cli_backup_options' ) ? sourceweb_sourcing_cli_backup_options( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_sourcing_cli_counts' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_sourcing_cli_counts( ...$args ) {
		return function_exists( 'sourceweb_sourcing_cli_counts' ) ? sourceweb_sourcing_cli_counts( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_sourcing_dismissed' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_sourcing_dismissed( ...$args ) {
		return function_exists( 'sourceweb_sourcing_dismissed' ) ? sourceweb_sourcing_dismissed( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_sourcing_phase' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_sourcing_phase( ...$args ) {
		return function_exists( 'sourceweb_sourcing_phase' ) ? sourceweb_sourcing_phase( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_state_count' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_state_count( ...$args ) {
		return function_exists( 'directoryweb_state_count' ) ? directoryweb_state_count( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_summary_rules' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_summary_rules( ...$args ) {
		return function_exists( 'sourceweb_summary_rules' ) ? sourceweb_summary_rules( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_thumb_rebuild' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_thumb_rebuild( ...$args ) {
		return function_exists( 'kits_thumb_rebuild' ) ? kits_thumb_rebuild( ...$args ) : null;
	}
}

if ( ! function_exists( 'aw_type' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- earlier name
	function aw_type( ...$args ) {
		return function_exists( 'rankweb_type' ) ? rankweb_type( ...$args ) : null;
	}
}
