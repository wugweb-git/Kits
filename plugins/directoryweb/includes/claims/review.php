<?php
/**
 * Claim form #6 (owner, 31 Oct 2026): the listing's details pre-filled in the form, and the review of a claim field by
 * field. Nothing a claimant sends is published until it is approved here.
 *
 * - Pre-fill: one fluentform/rendering_field_data_* filter fills every l_* field from the listing (public data only)
 *   and names the listing in "{Listing}" labels.
 * - Directory → Claims: the claim entries (Fluent Forms), listed on DirectoryWeb's Claims screen; one claim's screen
 *   (&entry=) shows now → proposed for the fields that differ, each with its own tick. Approve writes the ticked values
 *   to the listing, each logged in the enrichment change log (source "Claimed by organisation", today) with Undo there,
 *   and marks the listing claimed (directoryweb_verified, directoryweb_verified_on). Opening hours are shown, not written: they are entered in the listing's Opening hours list.
 * - "Show my name on this listing" = Yes and approved: the claimant's FluentCRM contact gets org-approved and the
 *   listing (vol_org_listing, vol_org_show, vol_org_role), so [directoryweb_org_people] shows their name and role.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The claim form's listing fields: form key => label, where it lives (meta key, or phones | hours | services | about),
 * the enrichment field it is logged as, and whether it is public (pre-filled) or kept for the team only.
 */
const DIRECTORYWEB_CLAIM_L = array(
	'l_email'      => array( 'Listing email', 'directoryweb_email', 'email', true ),
	'phones'       => array( 'Phone numbers', 'phones', 'phone', true ),
	'l_area'       => array( 'Area or landmark', 'directoryweb_area', 'area', true ),
	'l_address'    => array( 'Full address', 'directoryweb_address', 'address', true ),
	'l_maps'       => array( 'Google Maps link', 'directoryweb_maps_url', 'maps_url', true ),
	'l_hours'      => array( 'Opening hours', 'hours', '', true ),
	'l_about'      => array( 'About', 'about', 'about', true ),
	'l_aliases'    => array( 'Also known as', 'directoryweb_aliases', 'aliases', true ),
	'l_founded'    => array( 'Year established', 'directoryweb_founded', 'founded', true ),
	'l_head'       => array( 'Head of the organisation', 'directoryweb_head', 'head', true ),
	'l_animals'    => array( 'Who is helped', 'directoryweb_animals', 'animals', true ),
	'l_areas'      => array( 'Areas served', 'directoryweb_areas_served', 'areas_served', true ),
	'l_services'   => array( 'Services', 'services', 'services', true ),
	'l_languages'  => array( 'Languages', 'directoryweb_languages', 'languages', true ),
	'l_website'    => array( 'Website', 'directoryweb_website', 'website', true ),
	'l_instagram'  => array( 'Instagram', 'directoryweb_instagram', 'instagram', true ),
	'l_facebook'   => array( 'Facebook', 'directoryweb_facebook', 'facebook', true ),
	'l_x'          => array( 'X', 'directoryweb_x', 'x', true ),
	'l_youtube'    => array( 'YouTube', 'directoryweb_youtube', 'youtube', true ),
	'l_linkedin'   => array( 'LinkedIn', 'directoryweb_linkedin', 'linkedin', true ),
	'l_reg'        => array( 'Registration no.', 'directoryweb_registration', 'registration', true ),
	'l_reg_type'   => array( 'Registered as', 'directoryweb_reg_type', 'reg_type', true ),
	'l_reg_date'   => array( 'Date of registration', 'directoryweb_reg_date', 'reg_date', true ),
	'l_volunteer'  => array( 'Volunteer link', 'directoryweb_volunteer_url', 'volunteer_url', true ),
	'l_adopt'      => array( 'Adopt link', 'directoryweb_adopt_url', 'adopt_url', true ),
);

/**
 * The claim form's listing fields: DIRECTORYWEB_CLAIM_L, and whatever a site adds with the `directoryweb_claim_fields`
 * filter (its own registration, accreditation or registry rows, each: label, meta key, change-log field, public).
 * Every place that reads the table reads it here.
 *
 * @return array<string,array>
 */
function directoryweb_claim_fields(): array {
	static $fields = null;
	if ( null === $fields ) {
		$more   = apply_filters( 'directoryweb_claim_fields', DIRECTORYWEB_CLAIM_L );
		$fields = is_array( $more ) ? $more : DIRECTORYWEB_CLAIM_L;
	}
	return $fields;
}

/** The claim form's Fluent Forms ID (0 when it is not set up). */
function directoryweb_claim_ff_id() {
	$id = function_exists( 'directoryweb_claim_ff_form_id' ) ? (int) directoryweb_claim_ff_form_id() : 0; // the form saved in the option, if Fluent Forms is active and has it
	return $id;
}

/** A listing's opening hours as one line, as the form shows them ("Mon 09:00–18:00, Sun closed"). */
function directoryweb_claim_hours_text( $lid ) {
	$out = array();
	foreach ( directoryweb_listing_hours( $lid ) as $r ) {
		$out[] = substr( $r['day'], 0, 3 ) . ' ' . ( $r['closed'] ? 'closed' : $r['open'] . '–' . $r['close'] );
	}
	return implode( ', ', $out );
}

/** The listing's service tags (slugs) from the claim form's list, sorted. */
function directoryweb_claim_service_slugs( $lid ) {
	$slugs = array_values( array_intersect( (array) wp_get_object_terms( $lid, 'post_tag', array( 'fields' => 'slugs' ) ), array_keys( directoryweb_services() ) ) );
	sort( $slugs );
	return $slugs;
}

/**
 * Stored or rendered text as plain text for a form box: tags gone (a date chip keeps its words, "Dec 2023"), entities decoded.
 *
 * @param string $text Text that may hold markup (an excerpt can hold the rendered date chips).
 * @return string
 */
function directoryweb_claim_plain( $text ) {
	$text = wp_strip_all_tags( (string) $text );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( wp_strip_all_tags( $text ) ); // again: markup that was stored entity-encoded is tags only after the decode
}

/** The listing's About text as the form shows it: its body, or its short bio when the body is empty. */
function directoryweb_claim_about( $lid ) {
	$raw  = (string) get_post_field( 'post_content', $lid );
	$body = directoryweb_claim_plain( $raw );
	// As the listing page shows it (directoryweb_block_listing_about): the short bio when the body is empty or an import's template intro.
	$bio = has_excerpt( $lid ) && ( '' === $body || ( function_exists( 'directoryweb_listing_is_template_intro' ) && directoryweb_listing_is_template_intro( trim( $raw ) ) ) );
	return $bio ? directoryweb_claim_plain( (string) get_post_field( 'post_excerpt', $lid ) ) : $body;
}

/**
 * What the listing has now for one claim field, as text (phones: one "number | label | WhatsApp" line each; services:
 * slugs joined with a comma).
 *
 * @param int    $lid    Listing ID.
 * @param string $key    directoryweb_claim_fields() key.
 * @param bool   $public True: '' for fields kept for the team only (the form is a public page).
 * @return string
 */
function directoryweb_claim_now( $lid, $key, $public = true ) {
	$def = directoryweb_claim_fields()[ $key ] ?? null;
	if ( ! $def || ( $public && ! $def[3] ) ) {
		return '';
	}
	switch ( $def[1] ) {
		case 'phones':
			return implode( "\n", array_map( fn( $r ) => directoryweb_ff_phone_store( $r['number'] ) . ( '' !== $r['label'] ? ' | ' . $r['label'] : '' ) . ( $r['whatsapp'] ? ' | WhatsApp' : '' ), directoryweb_listing_phones( $lid ) ) );
		case 'hours':
			return directoryweb_claim_hours_text( $lid );
		case 'services':
			return implode( ',', directoryweb_claim_service_slugs( $lid ) );
		case 'about':
			return directoryweb_claim_about( $lid );
		default:
			return directoryweb_claim_plain( get_post_meta( $lid, $def[1], true ) ); // text, never markup, in every pre-filled box
	}
}

/* ---------- Pre-fill (b) ---------- */

foreach ( array( 'input_text', 'input_email', 'input_url', 'textarea', 'input_checkbox', 'input_radio', 'select' ) as $directoryweb_claim_el ) {
	add_filter(
		'fluentform/rendering_field_data_' . $directoryweb_claim_el,
		function ( $data, $form ) {
			if ( ! directoryweb_claim_ff_id() || (int) $form->id !== directoryweb_claim_ff_id() || ! function_exists( 'directoryweb_ff_phone10' ) ) { // DirectoryWeb's own phone helper (standalone-fallback.php)
				return $data;
			}
			$listing = function_exists( 'directoryweb_form_page_listing' ) ? directoryweb_form_page_listing() : null;
			$name    = $listing ? wp_strip_all_tags( get_the_title( $listing ) ) : 'this organisation';
			// "{Listing}" in a label or an option (role, consent) names the listing.
			if ( isset( $data['settings']['label'] ) ) {
				$data['settings']['label'] = str_replace( '{Listing}', esc_html( $name ), (string) $data['settings']['label'] );
			}
			foreach ( (array) ( $data['settings']['advanced_options'] ?? array() ) as $i => $o ) {
				$data['settings']['advanced_options'][ $i ]['label'] = str_replace( '{Listing}', esc_html( $name ), (string) ( $o['label'] ?? '' ) );
			}
			$field = (string) ( $data['attributes']['name'] ?? '' );
			if ( ! $listing || 0 !== strpos( $field, 'l_' ) ) {
				return $data;
			}
			$lid = $listing->ID;
			if ( preg_match( '/^l_phone([1-3])(_label|_wa)?$/', $field, $m ) ) {
				$row = directoryweb_listing_phones( $lid )[ (int) $m[1] - 1 ] ?? null;
				if ( $row ) {
					$part                        = $m[2] ?? '';
					$ten                         = '' !== directoryweb_phone_settings()['code'] ? directoryweb_ff_phone10( $row['number'] ) : ''; // the national digits after the calling code in front of the box (the number as saved when the site has no calling code)
					$data['attributes']['value'] = '_wa' === $part ? ( $row['whatsapp'] ? array( '1' ) : array() ) : ( '_label' === $part ? $row['label'] : ( '' !== $ten ? $ten : $row['number'] ) );
				}
				return $data;
			}
			if ( 'l_services' === $field ) {
				$data['attributes']['value'] = directoryweb_claim_service_slugs( $lid );
				return $data;
			}
			if ( isset( directoryweb_claim_fields()[ $field ] ) ) {
				$now = directoryweb_claim_now( $lid, $field, true );
				if ( isset( directoryweb_ff_social_map()[ $field ] ) && '' !== directoryweb_ff_social_user( $field, $now ) ) {
					$now = directoryweb_ff_social_user( $field, $now ); // the username after the link shown in front of the box
				} elseif ( in_array( $field, directoryweb_ff_dates(), true ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $now ) ) {
					$now = wp_date( 'j M Y', strtotime( $now . ' 12:00:00' ) ); // the site's date format
				}
				$data['attributes']['value'] = $now;
			}
			return $data;
		},
		20,
		2
	);
}

/* ---------- A claim entry, read ---------- */

/**
 * The fields of a Fluent Forms claim form that carry files: kind => form field name. A form built for DirectoryWeb names
 * its upload fields logo, photos and proof; a different form can say otherwise through the filter.
 *
 * @return array
 */
function directoryweb_claim_ff_file_fields(): array {
	return (array) apply_filters( 'directoryweb_claim_ff_file_fields', array( 'logo' => 'logo', 'photos' => 'photos', 'proof' => 'proof' ) );
}

/**
 * A Fluent Forms claim's evidence, in DirectoryWeb's own store. The first call copies each uploaded file in (after the
 * same checks as the built-in form) and remembers the result on the entry, so a file is imported once. A file that is
 * refused is listed under "problems", for the reviewer; nothing is dropped without a trace.
 *
 * @param int   $entry_id Fluent Forms submission ID.
 * @param array $data     The submission's response data.
 * @return array { logo: string[], photos: string[], proof: string[], problems: string[] }
 */
function directoryweb_claim_ff_evidence( int $entry_id, array $data ): array {
	$have = array( 'logo' => array(), 'photos' => array(), 'proof' => array(), 'problems' => array() );
	if ( ! class_exists( '\FluentForm\App\Helpers\Helper' ) ) {
		return $have;
	}
	$saved = \FluentForm\App\Helpers\Helper::getSubmissionMeta( $entry_id, 'dw_evidence', '' );
	$saved = is_array( $saved ) ? $saved : (array) json_decode( (string) $saved, true );
	if ( isset( $saved['done'] ) ) {
		return array_merge( $have, array_intersect_key( $saved, $have ) );
	}
	$kinds = directoryweb_evidence_kinds();
	foreach ( directoryweb_claim_ff_file_fields() as $kind => $field ) {
		$urls = $data[ $field ] ?? array();
		$urls = is_array( $urls ) ? $urls : ( '' !== (string) $urls ? array( (string) $urls ) : array() );
		foreach ( array_slice( array_filter( array_map( 'strval', $urls ) ), 0, (int) ( $kinds[ $kind ]['files'] ?? 1 ) ) as $url ) {
			$name = directoryweb_evidence_import_path( $url, $kind );
			if ( is_wp_error( $name ) ) {
				$have['problems'][] = $name->get_error_message();
				continue;
			}
			$have[ $kind ][] = $name;
		}
	}
	\FluentForm\App\Helpers\Helper::setSubmissionMeta( $entry_id, 'dw_evidence', wp_json_encode( $have + array( 'done' => 1 ) ), directoryweb_claim_ff_id() );
	return $have;
}

// A claim sent through Fluent Forms has its files copied into DirectoryWeb's private store when it arrives.
add_action(
	'fluentform/submission_inserted',
	function ( $entry_id, $data, $form ) {
		if ( directoryweb_claim_ff_id() && (int) ( $form->id ?? 0 ) === directoryweb_claim_ff_id() ) {
			directoryweb_claim_ff_evidence( (int) $entry_id, (array) $data );
		}
	},
	30,
	3
);

/**
 * One claim entry: its data, what it proposes for the listing (directoryweb_claim_fields() keys => text), the person, uploads, status.
 * Entries from the earlier form (directoryweb_phone, directoryweb_whatsapp, directoryweb_email, directoryweb_website, directoryweb_area, directoryweb_services) are read too.
 *
 * @param int $entry_id Fluent Forms entry ID.
 * @return array|null
 */
function directoryweb_claim_entry( $entry_id ) {
	global $wpdb;
	if ( ! directoryweb_claim_ff_id() || ! function_exists( 'directoryweb_ff_phone_store' ) ) {
		return null; // no Fluent Forms claim form, or DirectoryWeb's phone helper is not loaded
	}
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, form_id, serial_number, response, created_at FROM {$wpdb->prefix}fluentform_submissions WHERE id = %d AND form_id = %d", $entry_id, directoryweb_claim_ff_id() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $row ) {
		return null;
	}
	$d       = (array) json_decode( (string) $row['response'], true );
	$s       = fn( $k ) => is_array( $d[ $k ] ?? '' ) ? implode( ',', array_map( 'strval', $d[ $k ] ) ) : trim( (string) ( $d[ $k ] ?? '' ) );
	$lid     = absint( $d['listing'] ?? 0 );
	$lid     = $lid && 'directoryweb_listing' === get_post_type( $lid ) ? $lid : 0; // the hidden listing field comes from the page: only a real listing
	$propose = array();
	$legacy  = isset( $d['directoryweb_email'] ) || isset( $d['directoryweb_phone'] ) || isset( $d['directoryweb_services'] );
	if ( $legacy ) { // the form before 31 Oct 2026: only what was typed; an empty box meant "keep"
		foreach ( array( 'directoryweb_email' => 'l_email', 'directoryweb_website' => 'l_website', 'directoryweb_area' => 'l_area' ) as $old => $new ) {
			if ( '' !== $s( $old ) ) {
				$propose[ $new ] = $s( $old );
			}
		}
		if ( '' !== $s( 'directoryweb_services' ) ) {
			$sv = array_intersect( explode( ',', $s( 'directoryweb_services' ) ), array_keys( directoryweb_services() ) );
			sort( $sv );
			$propose['l_services'] = implode( ',', $sv );
		}
		$add = array_filter( array( $s( 'directoryweb_phone' ) => false, $s( 'directoryweb_whatsapp' ) => true ), fn( $k ) => '' !== (string) $k, ARRAY_FILTER_USE_KEY );
		if ( $add && $lid ) {
			$rows = directoryweb_listing_phones( $lid );
			foreach ( $add as $num => $wa ) {
				$rows[] = array( 'number' => (string) $num, 'label' => '', 'whatsapp' => $wa );
			}
			$propose['phones'] = implode( "\n", array_map( fn( $r ) => $r['number'] . ( '' !== $r['label'] ? ' | ' . $r['label'] : '' ) . ( $r['whatsapp'] ? ' | WhatsApp' : '' ), $rows ) );
		}
	} else {
		foreach ( directoryweb_claim_fields() as $key => $def ) {
			if ( 'phones' === $key ) {
				$lines = array();
				for ( $i = 1; $i <= 3; $i++ ) {
					$num = directoryweb_ff_phone_store( $s( "l_phone{$i}" ) );
					if ( '' !== $num ) {
						$lab     = $s( "l_phone{$i}_label" );
						$lines[] = $num . ( '' !== $lab ? ' | ' . $lab : '' ) . ( directoryweb_ff_ticked( $d, "l_phone{$i}_wa" ) ? ' | WhatsApp' : '' );
					}
				}
				foreach ( array_slice( $lid ? directoryweb_listing_phones( $lid ) : array(), 3 ) as $r ) { // numbers past the form's three stay as they are
					$lines[] = directoryweb_ff_phone_store( $r['number'] ) . ( '' !== $r['label'] ? ' | ' . $r['label'] : '' ) . ( $r['whatsapp'] ? ' | WhatsApp' : '' );
				}
				$propose['phones'] = implode( "\n", $lines );
				continue;
			}
			if ( 'l_services' === $key ) {
				$sv = array_intersect( (array) ( $d['l_services'] ?? array() ), array_keys( directoryweb_services() ) );
				sort( $sv );
				$propose[ $key ] = implode( ',', $sv );
				continue;
			}
			if ( ! $def[3] && '' === $s( $key ) ) {
				continue; // a team-only field the form never showed filled: empty is "nothing said"
			}
			$propose[ $key ] = $s( $key );
		}
	}
	$ev   = directoryweb_claim_ff_evidence( (int) $row['id'], $d );
	$file = fn( $url ) => preg_match( '/[?&]f=([A-Za-z0-9]{20}\.png)/', (string) $url, $m ) ? $m[1] : '';
	$meta = class_exists( '\FluentForm\App\Helpers\Helper' ) ? \FluentForm\App\Helpers\Helper::getSubmissionMeta( (int) $row['id'], 'directoryweb_claim_review', '' ) : '';
	return array(
		'id'      => (int) $row['id'],
		'ref'     => (int) $row['serial_number'] ? 'DW-C-' . (int) $row['serial_number'] : '',
		'sent'    => (string) $row['created_at'],
		'listing' => $lid,
		'name'    => $s( 'name' ),
		'role'    => DIRECTORYWEB_CLAIM_ROLES[ $s( 'role' ) ] ?? $s( 'role' ),
		'email'   => $s( 'email' ),
		'phone'   => $s( 'phone' ),
		'show'    => 'yes' === $s( 'show_on_listing' ),
		'notes'   => $s( 'notes' ),
		'logo'    => $ev['logo'][0] ?? $file( $d['logo_token'] ?? '' ),
		'photos'  => $ev['photos'] ? $ev['photos'] : array_values( array_filter( array_map( $file, explode( ',', (string) ( $d['photo_tokens'] ?? '' ) ) ) ) ),
		'proof'   => isset( $ev['proof'][0] ) ? directoryweb_evidence_link( $ev['proof'][0] ) : (string) ( $d['proof_token'] ?? '' ),
		'proofs'  => array_map( 'directoryweb_evidence_link', $ev['proof'] ),
		'problems' => $ev['problems'],
		'propose' => $propose,
		'review'  => is_array( $meta ) ? $meta : (array) json_decode( (string) $meta, true ), // stored as JSON (directoryweb_claim_ff_decide)
	);
}

/**
 * The fields where the claim differs from the listing now: key => [label, now, proposed]. Compared without regard to
 * spacing; email and links also without regard to case, and links without scheme, www and a closing slash.
 *
 * @param array $c directoryweb_claim_entry().
 * @return array
 */
function directoryweb_claim_changes( $c ) {
	$norm = function ( $v, $loose ) {
		$v = trim( preg_replace( '/\s+/', ' ', (string) $v ) );
		return $loose ? rtrim( preg_replace( '#^https?://(www\.)?#', '', strtolower( $v ) ), '/' ) : $v; // links and email without regard to case
	};
	$out = array();
	foreach ( $c['propose'] as $key => $new ) {
		$now   = directoryweb_claim_now( $c['listing'], $key, false );
		if ( isset( directoryweb_ff_social_map()[ $key ] ) && '' !== directoryweb_ff_social_user( $key, $now ) && '' !== directoryweb_ff_social_user( $key, $new ) ) {
			$now = directoryweb_ff_social_user( $key, $now ); // the link and its username are the same thing
			$new = directoryweb_ff_social_user( $key, $new );
		}
		$loose = 'l_email' === $key || ( 0 === strpos( directoryweb_claim_fields()[ $key ][1], 'directoryweb_' ) && preg_match( '/url|website|instagram|facebook|_x$|youtube|linkedin/', directoryweb_claim_fields()[ $key ][1] ) );
		if ( $norm( $now, $loose ) !== $norm( $new, $loose ) ) {
			$out[ $key ] = array( directoryweb_claim_label( $key, directoryweb_claim_fields()[ $key ][0] ), $now, $new );
		}
	}
	return $out;
}
