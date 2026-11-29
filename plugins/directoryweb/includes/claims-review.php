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

/* ---------- Fluent Forms → Claims (with the other form entries) ---------- */

/** The Claims screen's address (registered under Directory, so every old link keeps working). */
const DIRECTORYWEB_CLAIMS_LINK = 'edit.php?post_type=directoryweb_listing&page=directoryweb-claims';

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'edit.php?post_type=directoryweb_listing', 'Claims', 'Claims', DIRECTORYWEB_CAP, 'directoryweb-claims', 'directoryweb_claims_screen' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability (directoryweb-caps.php)
	}
);

/**
 * The tab strip (more-from-kits.php) prints on this plugin's screens, recognised by their parent menu. Claims is registered under
 * Directory (or moved under Fluent Forms), so it would print none: for the length of the header hook, present the screen as one of
 * this menu's own, then put the menu state back so the highlighted menu is unchanged.
 */
add_action(
	'in_admin_header',
	static function () {
		global $parent_file, $submenu_file, $plugin_page;
		if ( 'directoryweb-claims' !== $plugin_page ) {
			return;
		}
		$GLOBALS['directoryweb_claims_menu_state'] = array( $parent_file, $submenu_file );
		$parent_file                               = DIRECTORYWEB_PAGE; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored right after the tab strip.
		$submenu_file                              = DIRECTORYWEB_CLAIMS_LINK; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	},
	0
);
add_action(
	'in_admin_header',
	static function () {
		global $parent_file, $submenu_file;
		if ( ! empty( $GLOBALS['directoryweb_claims_menu_state'] ) ) {
			list( $parent_file, $submenu_file ) = $GLOBALS['directoryweb_claims_menu_state']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			unset( $GLOBALS['directoryweb_claims_menu_state'] );
		}
	},
	99
);

/**
 * Claims are form entries (owner, 12 Nov 2026: "With form entries"): the menu item sits under Fluent Forms, after
 * Entries, for a user who can open Fluent Forms; anyone else keeps it under Directory. Only the item moves: the screen,
 * its address and its review are as before.
 */
function directoryweb_claims_in_forms(): bool {
	global $menu;
	foreach ( (array) $menu as $item ) {
		if ( is_array( $item ) && 'fluent_forms' === ( $item[2] ?? '' ) ) {
			return current_user_can( (string) $item[1] ) && current_user_can( DIRECTORYWEB_CAP ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability (directoryweb-caps.php)
		}
	}
	return false;
}
add_action(
	'admin_menu',
	function () {
		global $submenu;
		if ( ! directoryweb_claims_in_forms() ) {
			// No Fluent Forms menu (no forms plugin): Claims is an item of the DirectoryWeb menu.
			// Its parent, Directory, is no longer a top-level menu, so the item registered above would be unreachable from the menu.
			if ( current_user_can( DIRECTORYWEB_CAP ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability (directoryweb-caps.php)
				add_submenu_page( DIRECTORYWEB_PAGE, __( 'Claims', 'directoryweb' ), __( 'Claims', 'directoryweb' ), DIRECTORYWEB_CAP, DIRECTORYWEB_CLAIMS_LINK ); // phpcs:ignore WordPress.WP.Capabilities.Unknown
			}
			return;
		}
		remove_submenu_page( 'edit.php?post_type=directoryweb_listing', 'directoryweb-claims' ); // the screen stays registered at its address
		$items = array_values( (array) ( $submenu['fluent_forms'] ?? array() ) );
		$at    = count( $items );
		foreach ( $items as $i => $item ) {
			if ( 'fluent_forms_all_entries' === ( $item[2] ?? '' ) ) {
				$at = $i + 1;
				break;
			}
		}
		array_splice( $items, $at, 0, array( array( 'Claims', DIRECTORYWEB_CAP, DIRECTORYWEB_CLAIMS_LINK, 'Claims' ) ) );
		$submenu['fluent_forms'] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one item added to Fluent Forms' menu.
	},
	999
);
// On the Claims screen, Fluent Forms is the open menu and Claims the lit item.
add_filter(
	'parent_file',
	function ( $parent ) {
		global $plugin_page;
		if ( 'directoryweb-claims' === $plugin_page ) {
			return directoryweb_claims_in_forms() ? 'fluent_forms' : DIRECTORYWEB_PAGE;
		}
		return $parent;
	},
	PHP_INT_MAX - 1
);
add_filter(
	'submenu_file',
	function ( $file ) {
		global $plugin_page;
		return 'directoryweb-claims' === $plugin_page ? DIRECTORYWEB_CLAIMS_LINK : $file;
	},
	PHP_INT_MAX - 1
);

// The item is moved out of its first menu, so WordPress finds no title for the screen: give it one (browser tab and header).
add_filter(
	'admin_title',
	function ( $admin_title, $title ) {
		global $plugin_page;
		if ( 'directoryweb-claims' === $plugin_page && '' === trim( (string) $title ) ) {
			return sprintf( '%1$s ‹ %2$s — WordPress', __( 'Claims', 'directoryweb' ), get_bloginfo( 'name' ) );
		}
		return $admin_title;
	},
	10,
	2
);
add_action(
	'admin_head',
	function () {
		global $plugin_page, $title;
		if ( 'directoryweb-claims' === $plugin_page && empty( $title ) ) {
			$title = __( 'Claims', 'directoryweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screen has no menu title of its own.
		}
	},
	0
);

/** Directory → Claims: the list (DirectoryWeb's shell screen), one claim (&entry=), or the notice after a review (&done=). */
function directoryweb_claims_screen() {
	if ( ! current_user_can( DIRECTORYWEB_CAP ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability (directoryweb-caps.php)
		wp_die( 'Not allowed.', 403 );
	}
	if ( function_exists( 'directoryweb_ui_page' ) && directoryweb_ui_page( 'claims' ) ) {
		return; // The Claims list (directoryweb-ui.php).
	}
	$entry = absint( wp_unslash( $_GET['entry'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification -- read only
	$done  = sanitize_key( wp_unslash( $_GET['done'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $entry && '' === $done ) {
		// The list is only on the shell screen, which could not be drawn.
		if ( function_exists( 'directoryweb_missing_page' ) ) {
			directoryweb_missing_page( __( 'Claims', 'directoryweb' ), 'claims' );
		} else {
			echo '<div class="wrap"><h2>' . esc_html__( 'Claims', 'directoryweb' ) . '</h2>';
			wp_admin_notice( esc_html__( 'This screen is not available right now.', 'directoryweb' ), array( 'type' => 'error' ) );
			echo '</div>';
		}
		return;
	}
	directoryweb_screen_open();
	if ( ! directoryweb_claim_ff_id() ) {
		echo directoryweb_h( 2, __( 'Claims', 'directoryweb' ), 'shield-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo directoryweb_state( 'disconnected', __( 'The Fluent Forms claim form is not set up', 'directoryweb' ), __( 'Choose it under DirectoryWeb → Settings, or use the built-in claim form.', 'directoryweb' ), directoryweb_btn( __( 'Open Settings', 'directoryweb' ), 'settings', array( 'href' => directoryweb_ui_url( 'settings' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		directoryweb_screen_close();
		return;
	}
	if ( $entry ) {
		directoryweb_claim_review_screen( $entry );
		directoryweb_screen_close();
		return;
	}
	echo directoryweb_h( 2, __( 'Claims', 'directoryweb' ), 'shield-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	wp_admin_notice( esc_html( 'approved' === $done ? __( 'Claim approved: the ticked fields are on the listing (Undo in Plugins → SourceWeb → Enrichment review).', 'directoryweb' ) : __( 'Claim rejected.', 'directoryweb' ) ), array( 'type' => 'success', 'dismissible' => true ) );
	echo '<p>' . directoryweb_btn( __( 'All claims', 'directoryweb' ), 'list', array( 'href' => directoryweb_ui_url( 'claims' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	directoryweb_screen_close();
}

/** One claim: who sent it, the changed fields with a tick each, uploads, and Approve / Reject. */
function directoryweb_claim_review_screen( $entry_id ) {
	$c = directoryweb_claim_entry( $entry_id );
	if ( ! $c ) {
		echo directoryweb_state( 'empty', __( 'Claim not found', 'directoryweb' ), __( 'It may have been removed. Go back to the list of claims.', 'directoryweb' ), directoryweb_btn( __( 'All claims', 'directoryweb' ), 'list', array( 'href' => directoryweb_ui_url( 'claims' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	$lid    = $c['listing'];
	$status = directoryweb_claim_status( (array) $c['review'] ); // older stored keys read as the current ones
	echo directoryweb_h( 2, sprintf( /* translators: %s: listing name. */ __( 'Claim: %s', 'directoryweb' ), $lid ? get_the_title( $lid ) : __( '(no listing)', 'directoryweb' ) ), 'shield-check' ) . '<p class="description">' . esc_html( $c['ref'] ) . ' ' . directoryweb_claim_pill( $status, ucfirst( $status ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<div class="directoryweb-actions">' . directoryweb_btn( __( 'All claims', 'directoryweb' ), 'chevron-left', array( 'href' => directoryweb_ui_url( 'claims' ), 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $lid ) {
		echo directoryweb_btn( __( 'Edit listing', 'directoryweb' ), 'edit', array( 'href' => (string) get_edit_post_link( $lid, 'raw' ), 'size' => 'sm' ) ) . directoryweb_btn( __( 'View listing', 'directoryweb' ), 'external-link', array( 'href' => (string) get_permalink( $lid ), 'size' => 'sm', 'attrs' => ' target="_blank" rel="noopener"' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div>';
	$who = array(
		__( 'From', 'directoryweb' )                 => $c['name'] . ( '' !== $c['role'] ? ', ' . $c['role'] : '' ),
		__( 'Email', 'directoryweb' )                => $c['email'],
		__( 'Phone', 'directoryweb' )                => $c['phone'],
		__( 'Show name on listing', 'directoryweb' ) => $c['show'] ? __( 'Yes', 'directoryweb' ) : __( 'No', 'directoryweb' ),
		__( 'Anything else', 'directoryweb' )        => $c['notes'],
		__( 'Sent', 'directoryweb' )                 => mysql2date( 'j M Y, H:i', $c['sent'] ),
	);
	$pairs = array();
	foreach ( $who as $k => $v ) {
		$pairs[ $k ] = nl2br( esc_html( '' !== (string) $v ? (string) $v : '—' ) );
	}
	$proofs                          = $c['proofs'] ? $c['proofs'] : ( '' !== $c['proof'] ? array( $c['proof'] ) : array() );
	$pairs[ __( 'Proof', 'directoryweb' ) ] = $proofs ? implode( '<br>', array_map( fn( $u, $i ) => '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">' . esc_html( sprintf( /* translators: %d: number. */ __( 'Open document %d', 'directoryweb' ), $i + 1 ) ) . '</a>', $proofs, array_keys( $proofs ) ) ) : '—';
	if ( $c['problems'] ) {
		$pairs[ __( 'Files not accepted', 'directoryweb' ) ] = implode( '<br>', array_map( 'esc_html', $c['problems'] ) );
	}
	echo directoryweb_pairs_table( $pairs ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped above.

	$changes = directoryweb_claim_changes( $c );
	$pending = 'pending' === $status && $lid;
	echo directoryweb_h( 3, __( 'Changes', 'directoryweb' ), 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'directoryweb_claim_ff_decide_' . $c['id'] );
	echo '<input type="hidden" name="action" value="directoryweb_claim_ff_decide"><input type="hidden" name="entry" value="' . (int) $c['id'] . '">';
	$rows = array();
	$file = 'directoryweb_claim_file_url';
	foreach ( $changes as $key => $ch ) {
		$hand   = 'l_hours' === $key; // entered by hand in the listing's Opening hours
		$bad    = 'phones' === $key && array_filter( explode( "\n", (string) $ch[2] ), fn( $l ) => '' !== trim( $l ) && ! directoryweb_claim_phone_ok( explode( '|', $l )[0] ) );
		$rows[] = array(
			'cb'    => $pending && ! $hand ? '<input type="checkbox" name="fields[]" value="' . esc_attr( $key ) . '"' . ( $bad ? '' : ' checked' ) . ' aria-label="' . esc_attr( $ch[0] ) . '">' : '',
			'field' => esc_html( $ch[0] ) . ( $hand ? '<br><span class="description">' . esc_html__( 'Enter by hand in the listing\'s Opening hours.', 'directoryweb' ) . '</span>' : '' ) . ( $bad ? '<br><span class="description">' . esc_html__( 'A line is not a phone number: approving keeps the list as it is.', 'directoryweb' ) . '</span>' : '' ),
			'now'   => nl2br( esc_html( '' !== $ch[1] ? $ch[1] : '—' ) ),
			'new'   => nl2br( esc_html( '' !== $ch[2] ? $ch[2] : __( '(remove)', 'directoryweb' ) ) ),
		);
	}
	if ( '' !== $c['logo'] ) {
		$rows[] = array(
			'cb'    => $pending ? '<input type="checkbox" name="fields[]" value="logo" checked aria-label="' . esc_attr__( 'Logo', 'directoryweb' ) . '">' : '',
			'field' => esc_html__( 'Logo', 'directoryweb' ),
			'now'   => $lid && has_post_thumbnail( $lid ) ? get_the_post_thumbnail( $lid, array( 80, 80 ) ) : '—',
			'new'   => '<img src="' . esc_url( $file( $c['logo'] ) ) . '" alt="" width="80" height="80" class="directoryweb-thumb">',
		);
	}
	if ( $c['photos'] ) {
		$rows[] = array(
			'cb'    => $pending ? '<input type="checkbox" name="fields[]" value="photos" checked aria-label="' . esc_attr__( 'Photos', 'directoryweb' ) . '">' : '',
			'field' => esc_html__( 'Photos (added before the current ones, 6 at most)', 'directoryweb' ),
			/* translators: %d: number of photos. */
			'now'   => esc_html( sprintf( __( '%d now', 'directoryweb' ), count( array_filter( explode( ',', (string) get_post_meta( $lid, 'directoryweb_gallery', true ) ) ) ) ) ),
			'new'   => implode( ' ', array_map( fn( $f ) => '<img src="' . esc_url( $file( $f ) ) . '" alt="" width="80" height="80" class="directoryweb-thumb">', $c['photos'] ) ),
		);
	}
	if ( ! $rows ) {
		echo directoryweb_state( 'empty', __( 'Nothing differs from the listing', 'directoryweb' ), __( 'This claim proposes no change to the listing.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		directoryweb_simple_table( 'directoryweb-claim-changes', array( 'cb' => '<span class="screen-reader-text">' . esc_html__( 'Approve', 'directoryweb' ) . '</span>', 'field' => esc_html__( 'Field', 'directoryweb' ), 'now' => esc_html__( 'Now', 'directoryweb' ), 'new' => esc_html__( 'Proposed', 'directoryweb' ) ), $rows, array( 'primary' => 'field', 'empty' => __( 'Nothing differs from the listing.', 'directoryweb' ) ) );
	}
	if ( $pending ) {
		echo '<p class="description">' . esc_html__( 'Approve writes the ticked fields to the listing (source "Claimed by organisation", today) and marks it claimed. Each field can be undone in Plugins → SourceWeb → Enrichment review.', 'directoryweb' ) . '</p>';
		echo '<p class="submit">' . directoryweb_submit_btn( __( 'Approve ticked fields', 'directoryweb' ), 'check', 'primary', 'do_approve' ) . directoryweb_submit_btn( __( 'Reject', 'directoryweb' ), 'x', 'danger', 'do_reject' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} elseif ( ! empty( $c['review']['fields'] ) ) {
		echo '<p>' . esc_html( sprintf( /* translators: %s: field names. */ __( 'Approved fields: %s.', 'directoryweb' ), implode( ', ', (array) $c['review']['fields'] ) ) ) . '</p>';
	}
	echo '</form>';
}

/** A plausible phone number: digits with spaces, +, -, brackets or /, and 6 to 15 digits. */
function directoryweb_claim_phone_ok( $v ) {
	$v = trim( (string) $v );
	$n = strlen( preg_replace( '/\D+/', '', $v ) );
	return (bool) preg_match( '#^[0-9+()\-/ .]+$#', $v ) && $n >= 6 && $n <= 15;
}

/** A claimed value cleaned for its listing field ('' when it cannot be used). */
function directoryweb_claim_clean( $meta_key, $v ) {
	$v = trim( (string) $v );
	switch ( $meta_key ) {
		case 'directoryweb_email':
			return (string) sanitize_email( $v );
		case 'directoryweb_website':
		case 'directoryweb_maps_url':
		case 'directoryweb_donate_url':
		case 'directoryweb_volunteer_url':
		case 'directoryweb_adopt_url':
			return (string) esc_url_raw( $v );
		case 'directoryweb_instagram':
		case 'directoryweb_facebook':
		case 'directoryweb_x':
		case 'directoryweb_youtube':
		case 'directoryweb_linkedin':
			if ( preg_match( '#^(?:https?://)?(?:[a-z]+\.)?[a-z.]+\.[a-z]+/#i', $v ) ) {
				return (string) esc_url_raw( preg_match( '#^https?://#i', $v ) ? $v : 'https://' . $v ); // a link the username box cannot hold (a YouTube channel, a LinkedIn /in/ profile)
			}
			$field = (string) array_search( $meta_key, array_map( fn( $d ) => $d[0], directoryweb_ff_social_map() ), true );
			$user  = '' !== $field ? directoryweb_ff_social_user( $field, $v ) : '';
			return '' !== $user ? sprintf( directoryweb_ff_social_map()[ $field ][1], rawurlencode( $user ) ) : '';
		case 'directoryweb_founded':
			return preg_match( '/^(18|19|20)\d{2}$/', $v ) ? $v : '';
		case 'directoryweb_reg_date':
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
		default:
			if ( in_array( $meta_key, (array) apply_filters( 'directoryweb_claim_date_meta_keys', array() ), true ) ) {
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : ''; // a date a site's own claim field holds
			}
			return sanitize_text_field( $v );
	}
}

/** The link to a stored claim file: DirectoryWeb's own store, (no other plugin's handler). */
function directoryweb_claim_file_url( $name ) {
	if ( function_exists( 'directoryweb_evidence_name_ok' ) && directoryweb_evidence_name_ok( (string) $name ) ) {
		return directoryweb_evidence_link( (string) $name );
	}
	return add_query_arg( array( 'action' => 'directoryweb_ff_file', 'f' => $name ), admin_url( 'admin-post.php' ) );
}

/** A private upload (claim logo or photo) into the media library for the listing; attachment ID or 0. */
function directoryweb_claim_sideload( $file, $lid, $title ) {
	$bytes = function_exists( 'directoryweb_evidence_read' ) ? directoryweb_evidence_read( (string) $file ) : '';
	if ( '' === $bytes || '.pdf' === substr( (string) $file, -4 ) ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( $file );
	if ( ! $tmp || false === file_put_contents( $tmp, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		return 0;
	}
	$att = media_handle_sideload( array( 'name' => sanitize_title( get_the_title( $lid ) ) . '-' . wp_generate_password( 4, false, false ) . '.png', 'tmp_name' => $tmp ), $lid, $title );
	if ( is_wp_error( $att ) ) {
		wp_delete_file( $tmp );
		return 0;
	}
	update_post_meta( $att, '_wp_attachment_image_alt', $title );
	return (int) $att;
}

/**
 * Write one approved field to the listing, logged first in the enrichment change log (with what was there, for Undo).
 *
 * @param array  $c   directoryweb_claim_entry().
 * @param string $key directoryweb_claim_fields() key, logo or photos.
 * @return bool
 */
function directoryweb_claim_apply_field( $c, $key ) {
	$lid = $c['listing'];
	$src = array( array( 'key' => 'claim', 'name' => 'Claimed by organisation', 'url' => '', 'fetched_at' => wp_date( 'c' ) ) );
	$on   = function_exists( 'sourceweb_enrich_add_row' ) && function_exists( 'sourceweb_enrich_snapshot' ) && function_exists( 'sourceweb_enrich_install' );
	$snap = fn( $field ) => $on ? sourceweb_enrich_snapshot( $lid, $field ) : null;
	$log  = function ( $field, $value, $old = null ) use ( $lid, $src, $c, $on ) {
		if ( $on ) {
			sourceweb_enrich_install();
			sourceweb_enrich_add_row( $lid, $field, $value, null !== $old ? $old : sourceweb_enrich_snapshot( $lid, $field ), $src, 'high', 'approved', 'claim-' . $c['id'], 'Claimed by organisation' );
		}
	};
	if ( 'logo' === $key ) {
		$old = $snap( 'logo' );
		$att = directoryweb_claim_sideload( $c['logo'], $lid, get_the_title( $lid ) . ' logo' );
		if ( ! $att || ! set_post_thumbnail( $lid, $att ) ) {
			return false;
		}
		$log( 'logo', 'claim upload', $old ); // logged once it worked, with what was there before
		return true;
	}
	if ( 'photos' === $key ) {
		$old = $snap( 'photos' );
		$ids = array();
		foreach ( array_slice( $c['photos'], 0, 5 ) as $f ) {
			$att = directoryweb_claim_sideload( $f, $lid, get_the_title( $lid ) );
			if ( $att ) {
				$ids[] = $att;
			}
		}
		if ( ! $ids ) {
			return false;
		}
		$have = array_filter( array_map( 'absint', explode( ',', (string) get_post_meta( $lid, 'directoryweb_gallery', true ) ) ) );
		update_post_meta( $lid, 'directoryweb_gallery', implode( ',', array_slice( array_merge( $ids, $have ), 0, 6 ) ) );
		$log( 'photos', 'claim upload', $old );
		return true;
	}
	$def = directoryweb_claim_fields()[ $key ] ?? null;
	if ( ! $def || 'l_hours' === $key || ! array_key_exists( $key, $c['propose'] ) ) {
		return false;
	}
	$new = (string) $c['propose'][ $key ];
	switch ( $def[1] ) {
		case 'phones':
			$rows  = array();
			$lines = array_filter( explode( "\n", $new ) );
			foreach ( $lines as $line ) {
				$p = array_map( 'trim', explode( '|', $line ) );
				if ( ! directoryweb_claim_phone_ok( $p[0] ) ) {
					continue; // not a phone number: never stored
				}
				$rows[] = array( 'number' => sanitize_text_field( $p[0] ), 'label' => sanitize_text_field( 'WhatsApp' !== ( $p[1] ?? '' ) ? ( $p[1] ?? '' ) : '' ), 'whatsapp' => in_array( 'WhatsApp', $p, true ) );
			}
			if ( $lines && count( $rows ) !== count( $lines ) ) {
				return false; // a line is not a phone number: the list stays as it is, the field is reported as not applied
			}
			$log( 'phone', wp_list_pluck( $rows, 'number' ) );
			directoryweb_set_listing_list( $lid, 'directoryweb_phones', $rows );
			return true;
		case 'services':
			$log( 'services', array_filter( explode( ',', $new ) ) );
			directoryweb_set_item_tags( $lid, array_filter( explode( ',', $new ) ), directoryweb_service_slugs() );
			update_post_meta( $lid, 'directoryweb_services_source', 'organisation' );
			update_post_meta( $lid, 'directoryweb_services_on', wp_date( 'Y-m-d' ) );
			return true;
		case 'about':
			$new = directoryweb_claim_plain( $new ); // tags in a proposed About never reach the listing
			$log( 'about', $new );
			wp_update_post( array( 'ID' => $lid, 'post_content' => wpautop( sanitize_textarea_field( $new ) ) ) );
			return true;
		default:
			$val = directoryweb_claim_clean( $def[1], $new );
			if ( '' === $val && '' !== $new ) {
				return false; // not usable for this field (a link, a date or an ID that does not match)
			}
			$log( $def[2], $val ); // the snapshot keeps a second email or website too, for Undo
			'' === $val ? delete_post_meta( $lid, $def[1] ) : update_post_meta( $lid, $def[1], $val );
			$alt = array( 'directoryweb_email' => 'directoryweb_email_alt', 'directoryweb_website' => 'directoryweb_website_alt' )[ $def[1] ] ?? '';
			if ( '' !== $alt ) {
				delete_post_meta( $lid, $alt ); // the organisation has given its own: an unverified second value goes, as for earlier claims
			}
			return true;
	}
}

add_action(
	'admin_post_directoryweb_claim_ff_decide',
	function () {
		$id = absint( wp_unslash( $_POST['entry'] ?? 0 ) );
		if ( ! current_user_can( DIRECTORYWEB_CAP ) || ! check_admin_referer( 'directoryweb_claim_ff_decide_' . $id ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability (directoryweb-caps.php)
			wp_die( 'Not allowed.', 403 );
		}
		$c    = directoryweb_claim_entry( $id );
		$want = isset( $_POST['do_approve'] ) ? 'approved' : 'rejected';
		// The state table (claim-native.php) decides whether this move is allowed; a form claim only moves out of 'pending' here.
		$from = $c ? directoryweb_claim_status( (array) $c['review'] ) : 'pending'; // older stored keys read as the current ones
		$can  = $c && $c['listing'] && ( function_exists( 'directoryweb_claim_can_transition' ) ? directoryweb_claim_can_transition( $from, $want ) : 'pending' === $from );
		if ( ! $can ) {
			wp_die( 'This claim was already decided, or its listing is missing.', 409 );
		}
		$lid    = $c['listing'];
		$review = array( 'by' => get_current_user_id(), 'at' => current_time( 'mysql' ) );
		if ( isset( $_POST['do_approve'] ) ) {
			$want = array_map( 'sanitize_key', (array) wp_unslash( $_POST['fields'] ?? array() ) );
			$ok   = array();
			foreach ( $want as $key ) {
				if ( directoryweb_claim_apply_field( $c, $key ) ) {
					$ok[] = $key;
				}
			}
			delete_post_meta( $lid, 'directoryweb_unverified' ); // the organisation has spoken: nothing on the listing is "unverified" any more
			update_post_meta( $lid, 'directoryweb_verified', true );
			update_post_meta( $lid, 'directoryweb_verified_on', wp_date( 'Y-m-d' ) );
			update_post_meta( $lid, 'directoryweb_needs_reverify', false );
			delete_transient( 'directoryweb_verified_count' );
			if ( function_exists( 'directoryweb_org_people_link' ) ) { // one of the listing's people, privately; name and role shown only if they ticked "Show my name"
				directoryweb_org_people_link( $lid, $c['email'], $c['role'], $c['show'] );
			}
			if ( function_exists( 'sourceweb_enrich_after_change' ) ) {
				sourceweb_enrich_after_change( $lid );
			}
			$review += array( 'status' => 'approved', 'fields' => $ok );
		} else {
			$review += array( 'status' => 'rejected' );
		}
		if ( class_exists( '\FluentForm\App\Helpers\Helper' ) ) { // Fluent Forms is the claim form's store; without it there is nothing to write to
			\FluentForm\App\Helpers\Helper::setSubmissionMeta( $id, 'directoryweb_claim_review', wp_json_encode( $review ), directoryweb_claim_ff_id() );
		}
		delete_transient( 'directoryweb_claim_rows' ); // DirectoryWeb's Claims list reads it again.
		wp_safe_redirect( add_query_arg( array( 'post_type' => 'directoryweb_listing', 'page' => 'directoryweb-claims', 'done' => $review['status'] ), admin_url( 'edit.php' ) ) );
		exit;
	}
);
