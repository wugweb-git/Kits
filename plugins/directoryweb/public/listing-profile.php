<?php
/**
 * Organisation profile (directory listings): the fields, and the block that shows them on the front end.
 *
 * Front end: block animal-writes/org-details — links (map, social), up to four photos, and the facts. Every field is
 * optional; empty fields print nothing, except phone, email, website, address, opening hours and services, which say
 * they are not available yet (with a link to suggest an update), and Directions, which shows greyed out.
 * The wp-admin box that edits these fields is admin/listing-edit/profile.php.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The fields in the box: group => [ key => [label, input type, hint] ]. */
function directoryweb_listing_fields() {
	/**
	 * Filters the fields in the box: group => [ key => [ label, input type, hint ] ]. A site adds its own (registration or
	 * accreditation numbers) here, in the group it belongs to.
	 *
	 * @param array $fields Fields.
	 */
	return apply_filters( 'directoryweb_listing_fields', directoryweb_listing_fields_base() );
}

/** The plugin's own fields in the box (directoryweb_listing_fields() before the filter). */
function directoryweb_listing_fields_base() {
	return array(
		'Contact' => array(
			'directoryweb_email'    => array( 'Email', 'email', '' ),
			'directoryweb_area'     => array( 'Area or landmark', 'text', 'No full street address' ),
		),
		'Online'  => array(
			'directoryweb_website'   => array( 'Website', 'url', '' ),
			'directoryweb_maps_url'  => array( 'Google Maps link', 'url', 'Share → Copy link in Google Maps' ),
			'directoryweb_lat'       => array( 'Latitude', 'text', 'From Google Maps, e.g. 51.5007' ),
			'directoryweb_lng'       => array( 'Longitude', 'text', 'e.g. -0.1246' ),
			'directoryweb_place_id'  => array( 'Google place ID', 'text', '' ),
			'directoryweb_g_rating'  => array( 'Google rating', 'text', 'Out of 5, e.g. 4.6' ),
			'directoryweb_g_reviews' => array( 'Google reviews', 'text', 'How many reviews' ),
			'directoryweb_g_category' => array( 'Google category', 'text', 'As on the Google profile' ),
			'directoryweb_g_profile'  => array( 'Google Business Profile link', 'url', 'The share.google link' ),
			'directoryweb_instagram' => array( 'Instagram', 'url', '' ),
			'directoryweb_facebook'  => array( 'Facebook', 'url', '' ),
			'directoryweb_x'         => array( 'X (Twitter)', 'url', '' ),
			'directoryweb_youtube'   => array( 'YouTube', 'url', '' ),
		),
		'About'   => array(
			'directoryweb_founded'      => array( 'Year established', 'text', 'e.g. 2014' ),
			'directoryweb_head'         => array( 'Head of the organisation', 'text', 'Name and role, as the organisation publishes it' ),
			'directoryweb_animals'      => array( directoryweb_label( 'animals' ), 'text', directoryweb_label( 'animals_help' ) ),
			'directoryweb_services'     => array( 'Services', 'text', 'Comma separated, as the organisation states them' ),
			'directoryweb_languages'    => array( 'Languages', 'text', 'Comma separated' ),
		),
		'Links'   => array(
			'directoryweb_rel_nofollow' => array( 'Mark this organisation\'s links nofollow', 'checkbox', 'For sponsored or paid listings' ),
		),
	);
}

if ( ! function_exists( 'directoryweb_scf_active' ) ) {
	/**
	 * Whether SCF (or ACF) is active
	 * function. All three give the same answer on this site, whichever plugin update lands first.
	 *
	 * @return bool
	 */
	function directoryweb_scf_active(): bool {
		return function_exists( 'acf_add_local_field_group' );
	}
}

/* ---------- Front end: animal-writes/org-details ---------- */

/** Links (map, social), photos and facts of an organisation. */
function directoryweb_block_org_details( $a, $id ) {
	$m     = fn( $k ) => trim( (string) get_post_meta( $id, $k, true ) );
	$links = '';
	foreach ( array( 'directoryweb_maps_url' => array( 'map-pin', 'Directions' ), 'directoryweb_instagram' => array( 'instagram', 'Instagram' ), 'directoryweb_facebook' => array( 'facebook', 'Facebook' ), 'directoryweb_x' => array( 'x-brand', 'X' ), 'directoryweb_youtube' => array( 'youtube', 'YouTube' ), 'directoryweb_linkedin' => array( 'link', 'LinkedIn' ), 'directoryweb_volunteer_url' => array( 'name', 'Volunteer' ), 'directoryweb_adopt_url' => array( 'home', 'Adopt' ) ) as $k => $l ) {
		if ( $m( $k ) ) {
			$rel    = 'noopener' . ( $m( 'directoryweb_rel_nofollow' ) || get_post_meta( $id, 'directoryweb_sponsored', true ) ? ' nofollow sponsored' : '' );
			$links .= '<a class="directoryweb-btn directoryweb-btn--secondary directoryweb-btn--sm" href="' . esc_url( $m( $k ) ) . '" rel="' . esc_attr( $rel ) . '" data-act="' . esc_attr( substr( $k, 3 ) ) . '">' . directoryweb_icon( $l[0] ) . esc_html( $l[1] ) . '</a>'; // data-act: analytics (directoryweb-analytics.js)
		} elseif ( 'directoryweb_maps_url' === $k ) { // no map link yet: Directions stays, greyed out and not a link (owner, 15 Oct 2026)
			$links .= '<span class="directoryweb-btn directoryweb-btn--secondary directoryweb-btn--sm" aria-disabled="true" data-act="maps_url">' . directoryweb_icon( $l[0] ) . esc_html( $l[1] ) . '</span>';
		}
	}
	$photos = '';
	foreach ( array_slice( array_filter( array_map( 'absint', explode( ',', $m( 'directoryweb_gallery' ) ) ) ), 0, 6 ) as $pid ) {
		$cap     = trim( (string) wp_get_attachment_caption( $pid ) );
		$cap     = $cap ? $cap : trim( (string) get_post_meta( $pid, '_wp_attachment_image_alt', true ) ); // the caption, else the description of the photo
		$photos .= '<figure><div class="directoryweb-org-photo">' . wp_get_attachment_image( $pid, 'medium_large', false, array( 'loading' => 'lazy' ) ) . '</div>' . ( $cap ? '<figcaption>' . esc_html( $cap ) . '</figcaption>' : '' ) . '</figure>';
	}
	$facts = '';
	$svc   = directoryweb_listing_service_names( $id ); // the fixed services list, as tags
	// Contact details as rows (the number, address or link), and the details most people look for say when they are missing
	// (owner, 15 Oct 2026): "… not available yet", with a link to suggest an update (the Report form).
	$rel     = 'noopener' . ( $m( 'directoryweb_rel_nofollow' ) || get_post_meta( $id, 'directoryweb_sponsored', true ) ? ' nofollow sponsored' : '' );
	$phones  = directoryweb_listing_phones( $id ); // the Phone numbers list
	$hours   = directoryweb_org_hours_html( directoryweb_listing_hours( $id ) ); // the Opening hours by day list
	$contact = array(
		'directoryweb_phone'   => array( 'phone', 1 < count( $phones ) ? 'Phone numbers' : 'Phone', directoryweb_org_phones_html( $phones, $id ) ),
		'directoryweb_email'   => array( 'mail', 'Email', directoryweb_org_two_values( $id, 'directoryweb_email', 'email', $rel ) ),
		'directoryweb_website' => array( 'link', 'Website', directoryweb_org_two_values( $id, 'directoryweb_website', 'website', $rel ) ),
	);
	$na      = array( 'directoryweb_phone' => 'Phone number not available yet', 'directoryweb_email' => 'Email address not available yet', 'directoryweb_website' => 'Website not available yet', 'directoryweb_area' => 'Address not available yet', 'directoryweb_hours' => 'Opening hours not available yet', 'directoryweb_services' => 'Services not available yet' );
	$field   = array( 'directoryweb_phone' => 'phone', 'directoryweb_email' => 'email', 'directoryweb_area' => 'address', 'directoryweb_hours' => 'hours' ); // the Contact form's Field
	$suggest = fn( $k ) => '';
	$missing = fn( $k ) => '<span class="directoryweb-org-fact-na">' . esc_html( $na[ $k ] ) . '</span>' . $suggest( $k );
	$facts   = '';
	foreach ( $contact as $k => $c ) {
		$facts .= '<div class="directoryweb-org-fact"><dt><span class="directoryweb-org-fact-ico">' . directoryweb_icon( $c[0] ) . '</span>' . esc_html( $c[1] ) . '</dt><dd>' . ( '' !== $c[2] ? $c[2] : $missing( $k ) ) . '</dd></div>';
	}
	$icons = array( 'directoryweb_g_rating' => 'star', 'directoryweb_services' => 'check', 'directoryweb_animals' => 'heart', 'directoryweb_area' => 'map-pin', 'directoryweb_founded' => 'calendar', 'directoryweb_head' => 'name', 'directoryweb_registration' => 'research', 'directoryweb_reg_type' => 'research', 'directoryweb_areas_served' => 'map-pin', 'directoryweb_hours' => 'clock', 'directoryweb_languages' => 'world' );
	$rows  = array( 'directoryweb_g_rating' => 'On Google', 'directoryweb_services' => 'Services', 'directoryweb_animals' => directoryweb_label( 'animals' ), 'directoryweb_area' => 'Location', 'directoryweb_areas_served' => 'Areas served', 'directoryweb_founded' => 'Established', 'directoryweb_head' => 'Head of the organisation', 'directoryweb_reg_type' => 'Registered as', 'directoryweb_registration' => 'Registration', 'directoryweb_hours' => 'Opening hours', 'directoryweb_languages' => 'Languages' );
	/**
	 * Filters the organisation facts printed on the listing: meta key => label, in order (a key with no icon below uses
	 * the research icon). A site adds its own registration or accreditation rows here; the value is the meta's.
	 *
	 * @param array $rows Meta key => label.
	 * @param int   $id   Listing ID.
	 */
	$rows = (array) apply_filters( 'directoryweb_org_facts', $rows, $id );
	foreach ( $rows as $k => $label ) {
		$icons[ $k ] = $icons[ $k ] ?? 'research';
		if ( 'directoryweb_hours' === $k ) { // the hours table, from the list only
			$facts .= '<div class="directoryweb-org-fact' . ( $hours ? ' directoryweb-org-fact--wide' : '' ) . '"><dt><span class="directoryweb-org-fact-ico">' . directoryweb_icon( $icons[ $k ] ) . '</span>' . esc_html( $label ) . '</dt><dd>' . ( $hours ? $hours : $missing( $k ) ) . '</dd></div>';
		} elseif ( $m( $k ) || ( 'directoryweb_services' === $k && $svc ) ) {
			$note = '';
			if ( 'directoryweb_services' === $k && $m( 'directoryweb_services_source' ) ) { // who said so, and when
				$note = '<span class="directoryweb-org-fact-note">As stated by ' . esc_html( 'organisation' === $m( 'directoryweb_services_source' ) ? 'the organisation' : $m( 'directoryweb_services_source' ) ) . ( $m( 'directoryweb_services_on' ) ? ', ' . directoryweb_date( $m( 'directoryweb_services_on' ), null, 'directoryweb-date' ) : '' ) . '</span>';
			}
			$val = 'directoryweb_g_rating' === $k ? $m( 'directoryweb_g_rating' ) . ' out of 5' . ( $m( 'directoryweb_g_reviews' ) ? ' (' . number_format_i18n( (int) $m( 'directoryweb_g_reviews' ) ) . ' reviews)' : '' ) : ( 'directoryweb_area' === $k && $m( 'directoryweb_address' ) ? $m( 'directoryweb_address' ) : ( 'directoryweb_area' === $k && function_exists( 'directoryweb_listing_place' ) ? directoryweb_listing_location_text( $m( 'directoryweb_area' ), directoryweb_listing_place( $id ), $m( 'directoryweb_pincode' ) ) : $m( $k ) ) );
			$shown  = 'directoryweb_services' === $k && $svc ? '<span class="directoryweb-tags directoryweb-org-services">' . implode( '', array_map( fn( $n ) => '<span class="directoryweb-tag directoryweb-tag--type">' . esc_html( $n ) . '</span>', $svc ) ) . '</span>' : esc_html( $val );
			$facts .= '<div class="directoryweb-org-fact"><dt><span class="directoryweb-org-fact-ico">' . directoryweb_icon( $icons[ $k ] ) . '</span>' . esc_html( $label ) . '</dt><dd>' . $shown . $note . '</dd></div>';
		} elseif ( isset( $na[ $k ] ) ) {
			$facts .= '<div class="directoryweb-org-fact"><dt><span class="directoryweb-org-fact-ico">' . directoryweb_icon( $icons[ $k ] ) . '</span>' . esc_html( $label ) . '</dt><dd>' . $missing( $k ) . '</dd></div>';
		}
	}
	$extra = function_exists( 'sourceweb_enrich_profile_extras' ) ? sourceweb_enrich_profile_extras( $id ) : ''; // live Google block, signals, news mentions
	if ( '' === $links . $photos . $facts . $extra ) {
		return '';
	}
	if ( $photos ) {
		directoryweb_use_style( 'directoryweb-directory' ); // directoryweb-org-gallery, directoryweb-org-photo
	}
	directoryweb_use_style( 'dw-listing' ); // directoryweb-org-details, directoryweb-org-facts, directoryweb-org-phones
	return '<section class="directoryweb-org-details" aria-label="About the organisation">'
		. ( $links ? '<div class="directoryweb-org-details-links">' . $links . '</div>' : '' )
		. ( $photos ? '<div class="directoryweb-org-gallery">' . $photos . '</div>' : '' )
		. ( $facts ? '<h2 class="directoryweb-profile-h">Details</h2><dl class="directoryweb-org-facts">' . $facts . '</dl>' : '' )
		. $extra
		. '</section>';
}

/**
 * An email or website: the value on the listing and, when the enrichment worker found a different one, that one beside
 * it. Each carries the small "unverified" mark while the listing holds two (directoryweb_unverified).
 *
 * @param int    $id   Listing ID.
 * @param string $key  directoryweb_email or directoryweb_website.
 * @param string $kind email or website.
 * @param string $rel  Link rel.
 * @return string
 */
function directoryweb_org_two_values( $id, $key, $kind, $rel ) {
	$out = array();
	foreach ( array( $key, $key . '_alt' ) as $k ) {
		$v = trim( (string) get_post_meta( $id, $k, true ) );
		if ( '' === $v ) {
			continue;
		}
		$mark  = function_exists( 'directoryweb_unverified_mark' ) ? directoryweb_unverified_mark( $id, $v ) : '';
		$out[] = 'email' === $kind
			? '<a href="' . esc_url( 'mailto:' . $v ) . '" data-act="email">' . esc_html( $v ) . '</a>' . $mark
			: '<a href="' . esc_url( $v ) . '" rel="' . esc_attr( $rel ) . '" data-act="website">' . esc_html( preg_replace( '#^https?://(www\\.)?|/$#', '', $v ) ) . '</a>' . $mark;
	}
	return 1 < count( $out ) ? '<ul class="directoryweb-org-phones"><li>' . implode( '</li><li>', $out ) . '</li></ul>' : ( $out ? $out[0] : '' );
}

/**
 * The phone numbers: each a Call link (tel:), with its label, and a WhatsApp link when the row is flagged. The links are
 * what the site's analytics count (call_click on tel:, whatsapp_click on wa.me; kit.js).
 *
 * @param array $phones directoryweb_listing_phones().
 * @return string HTML, or '' when there is no number that can be dialled.
 */
function directoryweb_org_phones_html( $phones, $lid = 0 ) {
	$items = '';
	foreach ( $phones as $p ) {
		$tel = directoryweb_tel_url( $p['number'] );
		if ( '' === $tel ) {
			continue;
		}
		$wa     = $p['whatsapp'] ? directoryweb_normalise_phone( $p['number'] ) : '';
		$items .= '<li><a href="' . esc_url( $tel ) . '" data-act="phone">' . esc_html( $p['number'] ) . '</a>' . ( $lid && function_exists( 'directoryweb_unverified_mark' ) ? directoryweb_unverified_mark( $lid, $p['number'] ) : '' )
			. ( '' !== $p['label'] ? ' <span class="directoryweb-org-phones-label">' . esc_html( $p['label'] ) . '</span>' : '' )
			. ( $wa && strlen( $wa ) > 5 ? ' <a class="directoryweb-org-phones-wa" href="' . esc_url( 'https://wa.me/' . $wa ) . '" rel="noopener" data-act="whatsapp" aria-label="' . esc_attr( 'WhatsApp ' . $p['number'] ) . '">' . directoryweb_icon( 'brand-whatsapp' ) . 'WhatsApp</a>' : '' )
			. '</li>';
	}
	return $items ? '<ul class="directoryweb-org-phones">' . $items . '</ul>' : '';
}

/**
 * Opening hours by day as a small table: one row per day (Monday first), split days as two times, "Closed", or "Open 24
 * hours" for 00:00 to 23:59. Days with no row are not stated, so they are not listed.
 *
 * @param array $rows directoryweb_listing_hours().
 * @return string
 */
function directoryweb_org_hours_html( $rows ) {
	if ( ! $rows ) {
		return '';
	}
	$fmt  = fn( $t ) => wp_date( 'g:i a', strtotime( '2000-01-01 ' . $t . ':00 UTC' ), new DateTimeZone( 'UTC' ) );
	$days = array();
	foreach ( $rows as $r ) {
		$days[ $r['day'] ][] = $r['closed'] ? 'Closed' : ( '00:00' === $r['open'] && '23:59' === $r['close'] ? 'Open 24 hours' : $fmt( $r['open'] ) . ' – ' . $fmt( $r['close'] ) );
	}
	$trs = '';
	foreach ( DIRECTORYWEB_WEEKDAYS as $d ) {
		if ( isset( $days[ $d ] ) ) {
			$closed = array( 'Closed' ) === array_unique( $days[ $d ] );
			$trs   .= '<tr' . ( $closed ? ' class="directoryweb-org-hours-closed"' : '' ) . '><th scope="row">' . esc_html( $d ) . '</th><td>' . esc_html( implode( ', ', array_unique( $days[ $d ] ) ) ) . '</td></tr>';
		}
	}
	return '<table class="directoryweb-org-hours"><caption class="screen-reader-text">Opening hours by day</caption><tbody>' . $trs . '</tbody></table>';
}

// The description sits beside the logo with no heading of its own (owner, 20 Oct 2026; listing-template.php).

/**
 * "Area, District, State, PIN" with each place named once (an import's area often already names the district and state).
 *
 * @param string $area    Area or landmark.
 * @param array  $place   [state, district] names.
 * @param string $pincode PIN code.
 * @return string
 */
function directoryweb_listing_location_text( $area, $place, $pincode ) {
	$out = array();
	foreach ( array_merge( array_map( 'trim', explode( ',', (string) $area ) ), array_reverse( array_filter( (array) $place ) ), array( $pincode ) ) as $part ) {
		if ( '' !== $part && ! in_array( strtolower( $part ), array_map( 'strtolower', $out ), true ) ) {
			$out[] = $part;
		}
	}
	return implode( ', ', $out );
}
