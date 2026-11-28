<?php
/**
 * The listing's data model: its meta keys and their rules, the phone and opening-hours lists, and the never-publish
 * list. Moved from the legacy Core plugin (meta.php) on 18 Nov 2026 with the keys, types and rules unchanged; Core keeps
 * its old function names as wrappers that call these.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The listing post type. Fixed on this site; a filter comes once every DirectoryWeb file reads this (scope §8.5).
 *
 * @return string
 */
function directoryweb_post_type(): string {
	$type = function_exists( 'apply_filters' ) ? apply_filters( 'directoryweb_post_type', 'directoryweb_listing' ) : 'directoryweb_listing'; // the stored type's name; new code asks here and never names it
	return is_string( $type ) && '' !== $type ? $type : 'directoryweb_listing';
}

/**
 * The prefix of the listing meta keys. Fixed on this site (the stored keys never change); a filter comes once every
 * DirectoryWeb file reads this (scope §8.5).
 *
 * @return string
 */
function directoryweb_meta_prefix(): string {
	return 'directoryweb_';
}

/**
 * The listing meta: key => [ type, post types, description ], as Core's directoryweb_meta_schema() gives it.
 *
 * @return array
 */
function directoryweb_meta_schema(): array {
	static $schema = null;
	if ( null !== $schema ) {
		return $schema;
	}
	$fields = array(
		'verified'              => array( 'boolean', 'Verified', 'verification', array( 'type' => 'boolean' ) ),
		'verified_on'           => array( 'string', 'Last verified date (Y-m-d)', 'verification', array( 'type' => 'date' ) ),
		'needs_reverify'        => array( 'boolean', 'Flagged for re-verification', 'verification', array( 'type' => 'boolean' ) ),
		'gov_verified_on'       => array( 'string', 'Verified: date of the source document', 'verification', array( 'type' => 'date' ) ),
		'gov_verified_by'       => array( 'string', 'Verified: the sources', 'verification', array( 'type' => 'text' ) ),
		'email'                 => array( 'string', 'Email', 'contact', array( 'type' => 'email' ) ),
		'website'               => array( 'string', 'Website', 'contact', array( 'type' => 'url' ) ),
		'area'                  => array( 'string', 'Area / locality (no full address)', 'contact', array( 'type' => 'text' ) ),
		'services'              => array( 'string', 'Services offered, as stated by the organisation or a named list (comma separated)', 'services', array( 'type' => 'list' ) ),
		'services_source'       => array( 'string', 'Who stated the services (e.g. "the organisation", or the list name)', 'services', array( 'type' => 'text' ) ),
		'services_on'           => array( 'string', 'Date the services were stated (YYYY-MM-DD)', 'services', array( 'type' => 'date' ) ),
		'maps_url'              => array( 'string', 'Google Maps link', 'location', array( 'type' => 'url' ) ),
		'lat'                   => array( 'string', 'Latitude (from Google Maps)', 'location', array( 'type' => 'number', 'min' => -90, 'max' => 90 ) ),
		'lng'                   => array( 'string', 'Longitude (from Google Maps)', 'location', array( 'type' => 'number', 'min' => -180, 'max' => 180 ) ),
		'place_id'              => array( 'string', 'Google place ID', 'location', array( 'type' => 'text' ) ),
		'g_rating'              => array( 'string', 'Google rating (out of 5)', 'location', array( 'type' => 'number', 'min' => 0, 'max' => 5 ) ),
		'g_reviews'             => array( 'string', 'Number of Google reviews', 'location', array( 'type' => 'number', 'min' => 0, 'integer' => true ) ),
		'g_category'            => array( 'string', 'Google category', 'location', array( 'type' => 'text' ) ),
		'g_profile'             => array( 'string', 'Google Business Profile link', 'location', array( 'type' => 'url' ) ),
		'instagram'             => array( 'string', 'Instagram', 'social', array( 'type' => 'url' ) ),
		'facebook'              => array( 'string', 'Facebook', 'social', array( 'type' => 'url' ) ),
		'ngobase_url'           => array( 'string', directoryweb_label( 'external_profile' ), 'social', array( 'type' => 'url' ) ),
		'x'                     => array( 'string', 'X (Twitter)', 'social', array( 'type' => 'url' ) ),
		'youtube'               => array( 'string', 'YouTube', 'social', array( 'type' => 'url' ) ),
		'gallery'               => array( 'string', 'Photos: up to 6 media IDs, comma separated', 'media', array( 'type' => 'media', 'max' => 6 ) ),
		'founded'               => array( 'string', 'Year established', 'organisation', array( 'type' => 'number', 'min' => 1000, 'max' => 9999, 'integer' => true ) ),
		'head'                  => array( 'string', 'Head of the organisation (name and role, as the organisation publishes it)', 'organisation', array( 'type' => 'text' ) ),
		'reg_date'              => array( 'string', 'Registration date (Y-m-d)', 'organisation', array( 'type' => 'date' ) ),
		'animals'               => array( 'string', directoryweb_label( 'animals' ) . ' (comma separated)', 'organisation', array( 'type' => 'list' ) ),
		'languages'             => array( 'string', 'Languages spoken (comma separated)', 'organisation', array( 'type' => 'list' ) ),
		'rel_nofollow'          => array( 'string', 'Links marked nofollow (1)', 'links', array( 'type' => 'boolean' ) ),
	);
	/**
	 * Filters the listing meta fields before they are keyed: name (without the prefix) => [ type, description, group, attributes ] (the group is one of directoryweb_field_groups(), left out for Other; the attributes are the preset's field type and its limits: type, min, max, integer). A site adds
	 * its own (registration or accreditation numbers, dates, registry IDs) here; the stored keys are the prefix plus the name.
	 * Nothing is added by default.
	 *
	 * @param array $fields Name => [ type, description ].
	 */
	$fields = (array) apply_filters( 'directoryweb_meta_fields', $fields );
	$schema = array();
	foreach ( $fields as $name => $def ) {
		$schema[ directoryweb_meta_prefix() . $name ] = array( $def[0], array( directoryweb_post_type() ), $def[1], (string) ( $def[2] ?? '' ), (array) ( $def[3] ?? array() ) );
	}
	return $schema;
}

/**
 * Sanitize a listing meta value by key (the rules Core's directoryweb_sanitize_meta() had for these keys).
 *
 * @param mixed  $value Raw value.
 * @param string $key   Meta key.
 * @return mixed
 */
function directoryweb_sanitize_meta( $value, $key ) {
	$p    = directoryweb_meta_prefix();
	$name = 0 === strpos( (string) $key, $p ) ? substr( (string) $key, strlen( $p ) ) : '';

	if ( in_array( $name, array( 'website', 'maps_url', 'g_profile', 'instagram', 'facebook', 'x', 'youtube', 'donate_url', 'volunteer_url', 'ngobase_url' ), true ) ) {
		return esc_url_raw( (string) $value );
	}
	/**
	 * Filters the meta names (without the prefix) that hold a date, kept only as Y-m-d.
	 *
	 * @param string[] $names Names.
	 */
	if ( in_array( $name, (array) apply_filters( 'directoryweb_date_meta_names', array( 'verified_on', 'services_on' ) ), true ) ) {
		$value = (string) $value;
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
	}
	if ( 'gallery' === $name ) { // up to six media IDs
		return implode( ',', array_slice( array_filter( array_map( 'absint', explode( ',', (string) $value ) ) ), 0, 6 ) );
	}
	if ( in_array( $name, array( 'lat', 'lng', 'g_rating' ), true ) ) {
		return is_numeric( trim( (string) $value ) ) ? trim( (string) $value ) : '';
	}
	if ( 'g_reviews' === $name ) {
		return ctype_digit( trim( (string) $value ) ) ? trim( (string) $value ) : '';
	}
	if ( 'founded' === $name ) {
		return preg_match( '/^(18|19|20)\d{2}$/', trim( (string) $value ) ) ? trim( (string) $value ) : '';
	}
	if ( 'rel_nofollow' === $name ) {
		return $value ? '1' : '';
	}
	if ( 'email' === $name ) {
		return sanitize_email( (string) $value );
	}
	return sanitize_text_field( (string) $value );
}

/**
 * Listing meta that records a decision, not a description: the Verified mark and its dates, the re-verify flag, the
 * government-source field and the registration date. A site adds its own (accreditation or registry values) with the
 * `directoryweb_protected_meta_names` filter. Code sets these (claim approval, imports, the registry
 * commands) with update_post_meta(), which does not pass through auth_callback; over REST or the editor only a
 * DirectoryWeb manager may change them. Everyone who can edit the listing keeps the descriptive fields.
 *
 * @return string[] Meta names without the prefix.
 */
function directoryweb_protected_meta_names(): array {
	return (array) apply_filters(
		'directoryweb_protected_meta_names',
		array(
			'verified', 'verified_on', 'needs_reverify', 'gov_verified_on', 'gov_verified_by', 'reg_date',
		)
	);
}

/**
 * Whether the signed-in user may change a decision field on a listing. Code with no signed-in user (WP-CLI, cron,
 * imports) and DirectoryWeb managers may; a signed-in user without the DirectoryWeb capability may not.
 *
 * @return bool
 */
function directoryweb_can_write_protected_meta(): bool {
	$uid = (int) get_current_user_id();
	return 0 === $uid || current_user_can( defined( 'DIRECTORYWEB_CAP' ) ? DIRECTORYWEB_CAP : 'manage_options' );
}

/**
 * The one guard every route passes through: the REST API, the block editor, Secure Custom Fields / ACF forms, quick and
 * bulk edit, the Custom Fields box, XML-RPC and plain update_post_meta() all end in the metadata filters, so a decision
 * field is refused here whatever way a signed-in contributor reaches it. (auth_callback below covers the REST and
 * capability checks; this covers the paths that never ask it.)
 *
 * @param mixed  $check     Short-circuit value (null to continue).
 * @param int    $object_id Post ID.
 * @param string $meta_key  Meta key.
 * @return mixed false to refuse, else $check.
 */
function directoryweb_guard_protected_meta( $check, $object_id, $meta_key ) {
	if ( null !== $check || ! is_string( $meta_key ) || 0 !== strpos( $meta_key, directoryweb_meta_prefix() ) ) {
		return $check;
	}
	if ( ! in_array( substr( $meta_key, strlen( directoryweb_meta_prefix() ) ), directoryweb_protected_meta_names(), true ) ) {
		return $check;
	}
	if ( directoryweb_post_type() !== get_post_type( (int) $object_id ) || directoryweb_can_write_protected_meta() ) {
		return $check;
	}
	return false;
}
add_filter( 'add_post_metadata', 'directoryweb_guard_protected_meta', 1, 3 );
add_filter( 'update_post_metadata', 'directoryweb_guard_protected_meta', 1, 3 );
add_filter( 'delete_post_metadata', 'directoryweb_guard_protected_meta', 1, 3 );

/** In Secure Custom Fields / ACF forms: a team-only field is not drawn for a non-manager; a decision field is shown read only to a user who cannot change it. */
add_filter(
	'acf/prepare_field',
	function ( $field ) {
		$name = is_array( $field ) ? (string) ( $field['name'] ?? '' ) : '';
		if ( '' !== $name && 0 === strpos( $name, directoryweb_meta_prefix() ) && in_array( substr( $name, strlen( directoryweb_meta_prefix() ) ), directoryweb_private_meta_names(), true ) && ! current_user_can( defined( 'DIRECTORYWEB_CAP' ) ? DIRECTORYWEB_CAP : 'manage_options' ) ) {
			return false; // team-only data: the field is not drawn at all, so its stored value is never sent to the editor
		}
		if ( '' !== $name && 0 === strpos( $name, directoryweb_meta_prefix() ) && in_array( substr( $name, strlen( directoryweb_meta_prefix() ) ), directoryweb_protected_meta_names(), true ) && ! directoryweb_can_write_protected_meta() ) {
			$field['readonly'] = 1;
			$field['disabled'] = 1;
		}
		return $field;
	}
);

/**
 * Listing meta that is for the team only: it is never in a REST response to anyone without the DirectoryWeb capability.
 * The government-source working field and the re-verify flag; a site adds its own registry fields with the
 * `directoryweb_private_meta_names` filter. (Values the listing page itself prints, such as the Verified date and the
 * registration date, are public content and stay readable.)
 *
 * @return string[] Meta names without the prefix.
 */
function directoryweb_private_meta_names(): array {
	return (array) apply_filters(
		'directoryweb_private_meta_names',
		array( 'needs_reverify', 'gov_verified_by' )
	);
}

/**
 * Remove the team-only keys from a meta array.
 *
 * @param mixed $meta A response's meta.
 * @return mixed
 */
function directoryweb_strip_private_meta( $meta ) {
	if ( ! is_array( $meta ) ) {
		return $meta;
	}
	foreach ( directoryweb_private_meta_names() as $n ) {
		unset( $meta[ directoryweb_meta_prefix() . $n ] );
	}
	return $meta;
}

/**
 * A listing in a REST response (single, collection, embedded, or the item inside a batch request): drop the team-only
 * meta unless the reader has the DirectoryWeb capability.
 *
 * @param WP_REST_Response $response Response.
 * @return WP_REST_Response
 */
function directoryweb_rest_hide_private_meta( $response ) {
	if ( ! $response instanceof WP_REST_Response || current_user_can( defined( 'DIRECTORYWEB_CAP' ) ? DIRECTORYWEB_CAP : 'manage_options' ) ) {
		return $response;
	}
	$data = $response->get_data();
	if ( is_array( $data ) && isset( $data['meta'] ) ) {
		$data['meta'] = directoryweb_strip_private_meta( $data['meta'] );
		$response->set_data( $data );
	}
	return $response;
}
add_filter( 'rest_prepare_directoryweb_listing', 'directoryweb_rest_hide_private_meta', 99 );
add_filter( 'rest_prepare_revision', 'directoryweb_rest_hide_private_meta', 99 );
add_filter( 'rest_prepare_autosave', 'directoryweb_rest_hide_private_meta', 99 );

/**
 * Second layer, over the finished response (a served request, including a batch and embedded items): any "meta" object
 * that still carries a team-only key loses it. Covers responses built by other code.
 *
 * @param WP_REST_Response $result Result.
 * @return WP_REST_Response
 */
function directoryweb_rest_scrub_response( $result ) {
	if ( ! $result instanceof WP_REST_Response || current_user_can( defined( 'DIRECTORYWEB_CAP' ) ? DIRECTORYWEB_CAP : 'manage_options' ) ) {
		return $result;
	}
	$scrub = function ( $v, $depth = 0 ) use ( &$scrub ) {
		if ( ! is_array( $v ) || $depth > 8 ) {
			return $v;
		}
		foreach ( $v as $k => $x ) {
			$v[ $k ] = 'meta' === $k ? directoryweb_strip_private_meta( $x ) : $scrub( $x, $depth + 1 );
		}
		return $v;
	};
	$result->set_data( $scrub( $result->get_data() ) );
	return $result;
}
add_filter( 'rest_post_dispatch', 'directoryweb_rest_scrub_response', 99 );

/** Register the listing meta (REST and the block editor), with the same arguments Core registered them with. */
function directoryweb_register_meta(): void {
	$protected = array_map( fn( $n ) => directoryweb_meta_prefix() . $n, directoryweb_protected_meta_names() );
	foreach ( directoryweb_meta_schema() as $key => $def ) {
		list( $type, $post_types, $description ) = $def;
		$is_protected                            = in_array( $key, $protected, true );
		$args                                    = array(
			'type'          => $type,
			'description'   => $description,
			'single'        => true,
			'show_in_rest'  => true,
			'auth_callback' => function ( $allowed, $meta_key, $post_id ) use ( $is_protected ) {
				if ( $is_protected ) {
					return current_user_can( defined( 'DIRECTORYWEB_CAP' ) ? DIRECTORYWEB_CAP : 'manage_options' );
				}
				return $post_id ? current_user_can( 'edit_post', (int) $post_id ) : current_user_can( 'edit_posts' );
			},
		);
		if ( 'string' === $type ) {
			$args['sanitize_callback'] = function ( $value ) use ( $key ) {
				return directoryweb_sanitize_meta( $value, $key );
			};
		}
		foreach ( $post_types as $post_type ) {
			register_post_meta( $post_type, $key, $args );
		}
	}
}
add_action( 'init', 'directoryweb_register_meta' );

/*
 * Phone numbers and opening hours: the only source is the two lists (SCF repeaters directoryweb_phones and directoryweb_opening_hours),
 * stored the way SCF stores a repeater: the row count under the key, each sub-field under "{key}_{row}_{name}", and the
 * field-key reference rows SCF writes. Read and written here straight from the meta, so the page, the schema, imports
 * and claims work with or without SCF. (The former single fields directoryweb_phone, directoryweb_whatsapp, directoryweb_hours and directoryweb_hours_spec were
 * copied into these lists on 16 Oct 2026; their stored values are left in the database and nothing reads them.)
 */

/** The days in order, Monday first. */
const DIRECTORYWEB_WEEKDAYS = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );

/** Sub-fields of the two lists: name => SCF field key (the keys of the SCF groups, unchanged). */
const DIRECTORYWEB_LIST_FIELDS = array(
	'directoryweb_phones'        => array(
		'number'   => 'field_directoryweb_listing_phones_number',
		'label'    => 'field_directoryweb_listing_phones_label',
		'whatsapp' => 'field_directoryweb_listing_phones_whatsapp',
	),
	'directoryweb_opening_hours' => array(
		'day'    => 'field_directoryweb_listing_opening_hours_day',
		'open'   => 'field_directoryweb_listing_opening_hours_open',
		'close'  => 'field_directoryweb_listing_opening_hours_close',
		'closed' => 'field_directoryweb_listing_opening_hours_closed',
	),
);

/**
 * Never-publish list: numbers taken down on privacy grounds, as SHA-256 of the normalised digits (directoryweb_normalise_phone,
 * e.g. 91XXXXXXXXXX) so the code holds no copy of the number. Checked on every phone write (imports, ingest, claims,
 * the listing profile, enrichment) and on display. Add a hash with: php -r 'echo hash("sha256","91XXXXXXXXXX");'
 */
const DIRECTORYWEB_NEVER_PUBLISH_PHONES = array(
	'6eafd3202ed0fb7bd82d280061d154ede4b1c5a97a7b2b76fbf1a46646631289', // Privacy takedown, owner 25 Oct 2026 (contact form entry #4).
);

/**
 * Whether a phone number is on the never-publish list, in any format (+91, spaces, dashes, leading 0).
 *
 * @param string $raw Phone number as typed.
 * @return bool
 */
function directoryweb_phone_never_publish( $raw ) {
	$n = directoryweb_normalise_phone( $raw );
	if ( 10 === strlen( $n ) ) {
		$n = '91' . $n;
	}
	// The older filter name keeps working inside the new one.
	$hashes = (array) apply_filters( 'directoryweb_never_publish_phones', (array) apply_filters( 'directoryweb_never_publish_phones', DIRECTORYWEB_NEVER_PUBLISH_PHONES ) );
	return '' !== $n && in_array( hash( 'sha256', $n ), $hashes, true );
}

/**
 * A listing's phone numbers: [ [ number, label, whatsapp (bool) ], … ] from directoryweb_phones.
 *
 * @param int $id Listing ID.
 * @return array
 */
function directoryweb_listing_phones( $id ) {
	$key  = directoryweb_meta_prefix() . 'phones';
	$rows = array();
	$n    = (int) get_post_meta( $id, $key, true );
	for ( $i = 0; $i < $n; $i++ ) {
		$num = trim( (string) get_post_meta( $id, "{$key}_{$i}_number", true ) );
		if ( '' !== $num && ! directoryweb_phone_never_publish( $num ) ) {
			$rows[] = array(
				'number'   => $num,
				'label'    => trim( (string) get_post_meta( $id, "{$key}_{$i}_label", true ) ),
				'whatsapp' => (bool) get_post_meta( $id, "{$key}_{$i}_whatsapp", true ),
			);
		}
	}
	return $rows;
}

/**
 * A listing's opening hours by day: [ [ day, open (H:i), close (H:i), closed (bool) ], … ] from directoryweb_opening_hours, in
 * weekday order.
 *
 * @param int $id Listing ID.
 * @return array
 */
function directoryweb_listing_hours( $id ) {
	$key  = directoryweb_meta_prefix() . 'opening_hours';
	$rows = array();
	$n    = (int) get_post_meta( $id, $key, true );
	$hm   = fn( $t ) => preg_match( '/^(\d{1,2}):(\d{2})/', trim( (string) $t ), $x ) ? sprintf( '%02d:%s', $x[1], $x[2] ) : '';
	for ( $i = 0; $i < $n; $i++ ) {
		$day = (string) get_post_meta( $id, "{$key}_{$i}_day", true );
		if ( ! in_array( $day, DIRECTORYWEB_WEEKDAYS, true ) ) {
			continue;
		}
		$closed = (bool) get_post_meta( $id, "{$key}_{$i}_closed", true );
		$open   = $hm( get_post_meta( $id, "{$key}_{$i}_open", true ) );
		$close  = $hm( get_post_meta( $id, "{$key}_{$i}_close", true ) );
		if ( $closed || ( $open && $close ) ) {
			$rows[] = array(
				'day'    => $day,
				'open'   => $closed ? '' : $open,
				'close'  => $closed ? '' : $close,
				'closed' => $closed,
			);
		}
	}
	usort( $rows, fn( $a, $b ) => array( array_search( $a['day'], DIRECTORYWEB_WEEKDAYS, true ), $a['open'] ) <=> array( array_search( $b['day'], DIRECTORYWEB_WEEKDAYS, true ), $b['open'] ) );
	return $rows;
}

/**
 * Write a whole list in SCF's repeater format (count, rows, reference rows); rows past the new count are removed, as SCF
 * does when rows are taken out.
 *
 * @param int    $id   Listing ID.
 * @param string $key  directoryweb_phones or directoryweb_opening_hours.
 * @param array  $rows Rows keyed by sub-field name (number/label/whatsapp, or day/open/close/closed).
 */
function directoryweb_set_listing_list( $id, $key, array $rows ) {
	if ( ! isset( DIRECTORYWEB_LIST_FIELDS[ $key ] ) ) {
		_doing_it_wrong( __FUNCTION__, esc_html( 'Not a listing list: ' . $key . '. Nothing was written.' ), '1.0.0' );
		return;
	}
	$subs   = DIRECTORYWEB_LIST_FIELDS[ $key ];
	$phones = directoryweb_meta_prefix() . 'phones' === $key;
	$old    = (int) get_post_meta( $id, $key, true );
	if ( $phones ) {
		$rows = array_filter( $rows, fn( $r ) => ! directoryweb_phone_never_publish( $r['number'] ?? '' ) );
	}
	$rows = array_values( $rows );
	foreach ( $rows as $i => $r ) {
		foreach ( $subs as $name => $fkey ) {
			$v = $r[ $name ] ?? '';
			if ( in_array( $name, array( 'whatsapp', 'closed' ), true ) ) {
				$v = $v ? 1 : 0;
			} elseif ( in_array( $name, array( 'open', 'close' ), true ) ) {
				$v = preg_match( '/^\d{2}:\d{2}$/', (string) $v ) ? $v . ':00' : (string) $v;
			}
			update_post_meta( $id, "{$key}_{$i}_{$name}", is_int( $v ) ? $v : sanitize_text_field( (string) $v ) );
			update_post_meta( $id, "_{$key}_{$i}_{$name}", $fkey );
		}
	}
	for ( $i = count( $rows ); $i < $old; $i++ ) {
		foreach ( array_keys( $subs ) as $name ) {
			delete_post_meta( $id, "{$key}_{$i}_{$name}" );
			delete_post_meta( $id, "_{$key}_{$i}_{$name}" );
		}
	}
	update_post_meta( $id, $key, count( $rows ) );
	update_post_meta( $id, '_' . $key, $phones ? 'field_directoryweb_listing_phones' : 'field_directoryweb_listing_opening_hours' );
}

/**
 * Put a phone and/or WhatsApp number into a listing's phone list (imports, the ingest endpoint, approved claims): the
 * phone replaces the first number (keeping its label and WhatsApp mark) or is added; the WhatsApp number marks the row
 * with the same number, else replaces the first number marked WhatsApp, else is added as a WhatsApp row. Other rows stay.
 *
 * @param int    $id       Listing ID.
 * @param string $phone    Phone ('' to leave as is).
 * @param string $whatsapp WhatsApp number ('' to leave as is).
 */
function directoryweb_listing_put_phone( $id, $phone = '', $whatsapp = '' ) {
	$phone    = trim( sanitize_text_field( (string) $phone ) );
	$whatsapp = trim( sanitize_text_field( (string) $whatsapp ) );
	if ( '' === $phone && '' === $whatsapp ) {
		return;
	}
	$rows = directoryweb_listing_phones( $id );
	$norm = fn( $n ) => directoryweb_normalise_phone( $n );
	if ( '' !== $phone ) {
		if ( $rows ) {
			$rows[0]['number'] = $phone;
		} else {
			$rows[] = array(
				'number'   => $phone,
				'label'    => '',
				'whatsapp' => false,
			);
		}
	}
	if ( '' !== $whatsapp ) {
		$done = false;
		foreach ( $rows as $i => $r ) {
			if ( $norm( $r['number'] ) === $norm( $whatsapp ) ) {
				$rows[ $i ]['whatsapp'] = true;
				$done                   = true;
				break;
			}
		}
		if ( ! $done ) {
			foreach ( $rows as $i => $r ) {
				if ( $r['whatsapp'] && ( 0 !== $i || '' === $phone ) ) {
					$rows[ $i ]['number'] = $whatsapp;
					$done                 = true;
					break;
				}
			}
		}
		if ( ! $done ) {
			$rows[] = array(
				'number'   => $whatsapp,
				'label'    => '',
				'whatsapp' => true,
			);
		}
	}
	directoryweb_set_listing_list( $id, directoryweb_meta_prefix() . 'phones', $rows );
}

/**
 * The first number of a listing (Call), or the first marked WhatsApp.
 *
 * @param int  $id       Listing ID.
 * @param bool $whatsapp Only a number marked WhatsApp.
 * @return string
 */
function directoryweb_listing_first_phone( $id, $whatsapp = false ) {
	foreach ( directoryweb_listing_phones( $id ) as $p ) {
		if ( ! $whatsapp || $p['whatsapp'] ) {
			return $p['number'];
		}
	}
	return '';
}

/**
 * Opening hours by day as schema.org OpeningHoursSpecification: days with the same hours in one node; a closed day as
 * opens and closes 00:00 (Google's form for "closed all day").
 *
 * @param array $rows directoryweb_listing_hours().
 * @return array
 */
function directoryweb_hours_rows_spec( $rows ) {
	$groups = array();
	foreach ( $rows as $r ) {
		$k              = $r['closed'] ? '00:00-00:00' : $r['open'] . '-' . $r['close'];
		$groups[ $k ][] = $r['day'];
	}
	$out = array();
	foreach ( $groups as $k => $days ) {
		list( $open, $close ) = explode( '-', $k );
		$out[]                = array(
			'@type'     => 'OpeningHoursSpecification',
			'dayOfWeek' => array_values( array_unique( $days ) ),
			'opens'     => $open,
			'closes'    => $close,
		);
	}
	return $out;
}

/**
 * Daily: Claimed listings last checked more than DIRECTORYWEB_REVERIFY_DAYS ago, and listings whose accreditation date has passed
 * (the meta names a site gives in `directoryweb_expiry_meta_names`; none by default), are flagged for re-checking (the badge and trust line say so). Runs on Core's daily event (directoryweb_daily), as before.
 */
function directoryweb_flag_reverify() {
	$p      = directoryweb_meta_prefix();
	$today  = current_time( 'Y-m-d' );
	$days   = defined( 'DIRECTORYWEB_REVERIFY_DAYS' ) ? (int) DIRECTORYWEB_REVERIFY_DAYS : 180;
	$cutoff = gmdate( 'Y-m-d', strtotime( $today . ' -' . $days . ' days' ) );
	$stale  = get_posts(
		array(
			'post_type'      => directoryweb_post_type(),
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a day, on cron
				'relation' => 'AND',
				array(
		'key'   => $p . 'verified',
		'value' => '1',
			),
				array(
			'key'     => $p . 'verified_on',
			'value'   => $cutoff,
			'compare' => '<',
			'type'    => 'DATE',
			),
			),
		)
	);
	foreach ( $stale as $id ) {
		update_post_meta( $id, $p . 'needs_reverify', true );
	}

	/**
	 * Filters the date meta names (without the prefix) that flag a listing for re-checking once the date has passed,
	 * for example an accreditation's "valid until". None by default.
	 *
	 * @param string[] $names Names.
	 */
	foreach ( (array) apply_filters( 'directoryweb_expiry_meta_names', array() ) as $name ) {
		$lapsed = get_posts(
			array(
				'post_type'      => directoryweb_post_type(),
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a day, on cron
					array(
						'key'     => $p . sanitize_key( (string) $name ),
						'value'   => $today,
						'compare' => '<',
						'type'    => 'DATE',
					),
				),
			)
		);
		foreach ( $lapsed as $id ) {
			update_post_meta( $id, $p . 'needs_reverify', true );
		}
	}
}
add_action( 'directoryweb_daily', 'directoryweb_flag_reverify' );
