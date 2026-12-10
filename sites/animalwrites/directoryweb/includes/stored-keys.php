<?php
/**
 * Animal Writes site layer: the listing fields this site stores under its own `aw_` names are read and written by
 * DirectoryWeb under its neutral `directoryweb_` names. Nothing is renamed in the database: for a listing post, a key
 * `directoryweb_{name}` is answered from, and written to, `aw_{name}` when {name} is one of the names below. The site's
 * other post types share some of these names (aw_source_url, aw_state_code, aw_district_code ...), so the stored keys stay.
 *
 * The other way too: the 44 fields DirectoryWeb defines itself are stored under `directoryweb_` (renamed on staging, 29 Nov 2026),
 * and the site's theme layer still reads them as `aw_{name}` (aw_email, aw_website, aw_verified ...): on a listing post `aw_{name}`
 * is answered from, and written to, `directoryweb_{name}` for those names.
 *
 * Covers get/add/update/delete of post meta, and the meta_key / meta_query keys of a WP_Query for listings. Not covered:
 * SQL written by hand against wp_postmeta (pin-lookup.php reads its own keys).
 *
 * @package animalwrites-directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The names (without a prefix) a listing stores under `aw_`: the ones DirectoryWeb does not define itself.
 *
 * @return array<string, true>
 */
function directoryweb_aw_stored_names(): array {
	static $names = null;
	if ( null === $names ) {
		$list  = array(
			'abc_centres', 'abc_valid', 'address', 'admin_notes', 'adopt_url', 'aka', 'aliases', 'areas_served', 'awbi_address', 'awbi_key', 'city',
			'contact_score', 'data_sources', 'detail_sources', 'district_code', 'district_code_was', 'donate_url', 'email_alt', 'enrich_checked',
			'enrich_flags', 'enrich_google_pending', 'enrich_tried', 'fcra', 'featured', 'featured_until', 'geo_at', 'geo_hash', 'geo_lat', 'geo_lng',
			'geo_precision', 'hours', 'hours_spec', 'ig_followers', 'ig_posts', 'import_address', 'import_batch', 'import_key', 'ingested_at', 'internal',
			'last_post', 'link_checked', 'link_dead', 'linkedin', 'ngobase_merge_log', 'opening_hours', 'pdf_cover_tried', 'phone', 'phones', 'pincode',
			'place_city', 'place_source', 'reg_type', 'registration', 'reported_closed', 'retype_phase1', 'review', 'services_legacy', 'source_date',
			'source_name', 'source_url', 'sponsor_name', 'sponsored', 'state_code', 'unverified', 'upi', 'v1_source', 'volunteer_url', 'website_alt',
			'whatsapp', 'wikidata',
		);
		$names = array_fill_keys( $list, true );
	}
	return $names;
}

/**
 * The names DirectoryWeb defines itself and stores under `directoryweb_`; the site's own code still asks for them as `aw_{name}`.
 *
 * @return array<string, true>
 */
function directoryweb_aw_renamed_names(): array {
	static $names = null;
	if ( null === $names ) {
		$list  = array(
			'verified', 'verified_on', 'awbi_recognised', 'awbi_renewed', 'awbi_valid', 'awbi_code', 'awbi_dropped', 'awbi_list_on', 'needs_reverify',
			'gov_verified_on', 'gov_verified_by', 'email', 'website', 'area', 'services', 'services_source', 'services_on', 'maps_url', 'lat', 'lng',
			'place_id', 'g_rating', 'g_reviews', 'g_category', 'g_profile', 'instagram', 'facebook', 'ngobase_url', 'x', 'youtube', 'gallery', 'founded',
			'head', 'reg_date', 'sectors', 'animals', 'languages', 'reg_12a', 'reg_80g', 'darpan_id', 'darpan_blacklisted_by', 'darpan_blacklisted_on',
			'reg_authority', 'reg_act',
		);
		$names = array_fill_keys( $list, true );
	}
	return $names;
}

/**
 * The key to use instead of this one on a listing, or '' when the key is not bridged: `directoryweb_{name}` -> `aw_{name}` for the
 * names the site stores itself, and `aw_{name}` -> `directoryweb_{name}` for the names DirectoryWeb stores.
 *
 * @param mixed $key Meta key.
 * @return string
 */
function directoryweb_aw_stored_key( $key ): string {
	if ( ! is_string( $key ) ) {
		return '';
	}
	if ( 0 === strpos( $key, 'directoryweb_' ) ) {
		$name = substr( $key, 13 );
		if ( isset( directoryweb_aw_stored_names()[ $name ] ) || preg_match( '/^(?:phones|opening_hours|detail_sources)_\d+_[a-z]+$/', $name ) ) {
			return 'aw_' . $name;
		}
		return '';
	}
	if ( 0 === strpos( $key, 'aw_' ) && isset( directoryweb_aw_renamed_names()[ substr( $key, 3 ) ] ) ) {
		return 'directoryweb_' . substr( $key, 3 );
	}
	return '';
}

/**
 * The stored key to use for this listing post and key, or '' to leave the call alone.
 *
 * @param int    $post_id Post ID.
 * @param string $key     Meta key as asked.
 * @return string
 */
function directoryweb_aw_stored_key_for( $post_id, $key ): string {
	$aw = directoryweb_aw_stored_key( $key );
	return '' !== $aw && 'directoryweb_listing' === get_post_type( (int) $post_id ) ? $aw : '';
}

add_filter(
	'get_post_metadata',
	function ( $value, $post_id, $key, $single ) {
		if ( null !== $value ) {
			return $value;
		}
		$aw = directoryweb_aw_stored_key_for( $post_id, $key );
		if ( '' === $aw ) {
			return $value;
		}
		$all = get_post_meta( (int) $post_id, $aw, false );
		return $single && ! $all ? array( '' ) : $all;
	},
	10,
	4
);

add_filter(
	'add_post_metadata',
	function ( $check, $post_id, $key, $value, $unique ) {
		$aw = null === $check ? directoryweb_aw_stored_key_for( $post_id, $key ) : '';
		return '' === $aw ? $check : add_post_meta( (int) $post_id, $aw, $value, (bool) $unique );
	},
	10,
	5
);

add_filter(
	'update_post_metadata',
	function ( $check, $post_id, $key, $value, $prev ) {
		$aw = null === $check ? directoryweb_aw_stored_key_for( $post_id, $key ) : '';
		return '' === $aw ? $check : update_post_meta( (int) $post_id, $aw, $value, $prev );
	},
	10,
	5
);

add_filter(
	'delete_post_metadata',
	function ( $check, $post_id, $key, $value, $delete_all ) {
		$aw = null === $check ? directoryweb_aw_stored_key_for( $post_id, $key ) : '';
		return '' === $aw ? $check : delete_post_meta( (int) $post_id, $aw, $value );
	},
	10,
	5
);

/**
 * Rewrites the `key` entries of a meta_query (nested clauses too) to the stored keys.
 *
 * @param mixed $clauses A meta_query array.
 * @return mixed
 */
function directoryweb_aw_stored_meta_query( $clauses ) {
	if ( ! is_array( $clauses ) ) {
		return $clauses;
	}
	foreach ( $clauses as $i => $clause ) {
		if ( 'relation' === $i || ! is_array( $clause ) ) {
			continue;
		}
		if ( isset( $clause['key'] ) && '' !== directoryweb_aw_stored_key( $clause['key'] ) ) {
			$clauses[ $i ]['key'] = directoryweb_aw_stored_key( $clause['key'] );
		} else {
			$clauses[ $i ] = directoryweb_aw_stored_meta_query( $clause );
		}
	}
	return $clauses;
}

add_action(
	'pre_get_posts',
	function ( $query ) {
		$types = (array) $query->get( 'post_type' );
		if ( ! in_array( 'directoryweb_listing', $types, true ) || array( 'directoryweb_listing' ) !== array_values( array_unique( $types ) ) ) {
			return; // Only a query for listings alone: a mixed query keeps its keys.
		}
		$mq = $query->get( 'meta_query' );
		if ( is_array( $mq ) && $mq ) {
			$query->set( 'meta_query', directoryweb_aw_stored_meta_query( $mq ) );
		}
		$mk = $query->get( 'meta_key' );
		if ( is_string( $mk ) && '' !== directoryweb_aw_stored_key( $mk ) ) {
			$query->set( 'meta_key', directoryweb_aw_stored_key( $mk ) );
		}
	}
);
