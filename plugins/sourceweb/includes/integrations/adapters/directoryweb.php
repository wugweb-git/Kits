<?php
/**
 * Adapter: DirectoryWeb. SourceWeb fills in any content type (Setup → Places, "Fill in details"); this adapter adds
 * what DirectoryWeb's listings need on top: the listing type as a filled-in type, its listing field groups when ACF
 * does not load them (local JSON), its fields as DirectoryWeb's own schema declares them (directoryweb_meta_schema()), its
 * gallery key, its "unverified" values, and the area and listing types the workers get. Nothing here runs unless
 * DirectoryWeb is active. Another plugin's content types get an adapter of their own in this folder.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The key prefix of DirectoryWeb's listing field groups. */
const SOURCEWEB_ENRICH_LISTING_GROUP = 'group_directoryweb_listing';

/** DirectoryWeb's listing type, or '' when DirectoryWeb is not active. */
function sourceweb_dw_type(): string {
	$t = function_exists( 'directoryweb_post_type' ) ? directoryweb_post_type() : '';
	return is_string( $t ) ? $t : '';
}

/** Whether an entry is a DirectoryWeb listing. */
function sourceweb_dw_is_listing( $lid ): bool {
	$t = sourceweb_dw_type();
	return '' !== $t && get_post_type( (int) $lid ) === $t;
}

/**
 * DirectoryWeb's fields, read from DirectoryWeb's own schema (directoryweb_meta_schema(), which a site extends with
 * the directoryweb_meta_fields filter): key => [label, store, group]. Left out: DirectoryWeb's own state (verification,
 * link settings), the gallery (SourceWeb's Photos field) and who stated the services and when. Phones and opening
 * hours are DirectoryWeb lists, written through its functions.
 */
function sourceweb_dw_fields(): array {
	$out = array(
		'phone'    => array( 'Phone', 'phones', 'Contact' ),
		'whatsapp' => array( 'WhatsApp', 'phones', 'Contact' ),
		'hours'    => array( 'Opening hours', 'hours', 'Hours' ),
	);
	if ( ! function_exists( 'directoryweb_meta_schema' ) ) {
		return $out;
	}
	$prefix = function_exists( 'directoryweb_meta_prefix' ) ? directoryweb_meta_prefix() : 'directoryweb_';
	foreach ( (array) directoryweb_meta_schema() as $key => $def ) {
		$key   = (string) $key;
		$name  = 0 === strpos( $key, $prefix ) ? substr( $key, strlen( $prefix ) ) : $key;
		$group = (string) ( $def[3] ?? '' );
		if ( '' === $name || in_array( $group, array( 'verification', 'links' ), true ) || in_array( $name, array( 'gallery', 'services_source', 'services_on' ), true ) ) {
			continue;
		}
		$out[ $name ] = array( (string) ( $def[2] ?? $name ), 'services' === $name ? 'services' : $key, '' !== $group ? ucfirst( $group ) : 'Other' );
	}
	return $out;
}

add_filter(
	'sourceweb_enrich_types',
	function ( $types ) {
		$t = sourceweb_dw_type();
		if ( '' !== $t ) {
			$types[] = $t;
		}
		return $types;
	}
);

add_filter(
	'sourceweb_enrich_fields',
	function ( $fields ) {
		return '' !== sourceweb_dw_type() ? sourceweb_dw_fields() + (array) $fields : $fields;
	},
	5 // before a site's own additions
);

// DirectoryWeb's fields only on DirectoryWeb's listings.
add_filter(
	'sourceweb_enrich_field_fits',
	function ( $fits, $lid, $field ) {
		return $fits && ( ! isset( sourceweb_dw_fields()[ $field ] ) || sourceweb_dw_is_listing( $lid ) );
	},
	10,
	3
);

// The listing field groups: from ACF by key, else DirectoryWeb's local JSON.
add_filter(
	'sourceweb_enrich_field_groups',
	function ( $groups ) {
		if ( '' === sourceweb_dw_type() ) {
			return $groups;
		}
		$have = array_column( (array) $groups, 'key' );
		$add  = array();
		if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
			foreach ( (array) acf_get_field_groups() as $g ) {
				if ( is_array( $g ) && 0 === strpos( (string) ( $g['key'] ?? '' ), SOURCEWEB_ENRICH_LISTING_GROUP ) && ! in_array( $g['key'], $have, true ) ) {
					$g['fields'] = (array) acf_get_fields( $g['key'] );
					$add[]       = $g;
					$have[]      = $g['key'];
				}
			}
		}
		$dir = ( defined( 'DIRECTORYWEB_DIR' ) ? DIRECTORYWEB_DIR : dirname( __DIR__, 4 ) . '/directoryweb/' ) . 'acf-json/';
		foreach ( (array) glob( $dir . SOURCEWEB_ENRICH_LISTING_GROUP . '*.json' ) as $file ) {
			$json = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions -- a local file
			if ( is_array( $json ) && ! in_array( $json['key'] ?? '', $have, true ) ) {
				$add[]  = $json;
				$have[] = (string) ( $json['key'] ?? '' );
			}
		}
		return array_merge( (array) $groups, $add );
	}
);

add_filter(
	'sourceweb_enrich_gallery_key',
	fn( $key, $lid ) => sourceweb_dw_is_listing( $lid ) ? 'directoryweb_gallery' : $key,
	10,
	2
);

add_filter(
	'sourceweb_enrich_store_meta_keys',
	function ( $keys ) {
		return '' !== sourceweb_dw_type() ? array( 'phones' => 'directoryweb_phones', 'hours' => 'directoryweb_opening_hours', 'photos' => 'directoryweb_gallery' ) + (array) $keys : $keys;
	}
);

// "Unverified" values are DirectoryWeb's.
add_filter(
	'sourceweb_enrich_unverified_list',
	fn( $list, $lid ) => sourceweb_dw_is_listing( $lid ) && function_exists( 'directoryweb_unverified_list' ) ? (array) directoryweb_unverified_list( $lid ) : $list,
	10,
	2
);
add_action(
	'sourceweb_enrich_unverified_add',
	function ( $lid, $values ) {
		if ( sourceweb_dw_is_listing( $lid ) && function_exists( 'directoryweb_unverified_add' ) ) {
			directoryweb_unverified_add( $lid, $values );
		}
	},
	10,
	2
);
add_action(
	'sourceweb_enrich_unverified_remove',
	function ( $lid, $value ) {
		if ( sourceweb_dw_is_listing( $lid ) && function_exists( 'directoryweb_unverified_remove' ) ) {
			directoryweb_unverified_remove( $lid, $value );
		}
	},
	10,
	2
);
add_action(
	'sourceweb_enrich_unverified_set',
	function ( $lid, $values ) {
		if ( sourceweb_dw_is_listing( $lid ) ) {
			$values ? update_post_meta( $lid, 'directoryweb_unverified', $values ) : delete_post_meta( $lid, 'directoryweb_unverified' );
		}
	},
	10,
	2
);

// The workers also get the listing's area and listing types.
add_filter(
	'sourceweb_enrich_listing_payload',
	function ( $payload, $id ) {
		if ( sourceweb_dw_is_listing( $id ) ) {
			$payload['area']  = (string) get_post_meta( $id, 'directoryweb_area', true );
			$payload['types'] = function_exists( 'directoryweb_listing_types' ) ? wp_list_pluck( directoryweb_listing_types( $id ), 'slug' ) : array();
		}
		return $payload;
	},
	5,
	2
);
