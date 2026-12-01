<?php
/**
 * Claim pages (owner, 10 Oct 2026; moved here from the legacy Core plugin `includes/form-blocks.php`, 18 Nov 2026):
 *
 * - Listing card (block animal-writes/listing-help): "Is this your organisation?" with "Claim this listing", linking to
 *   /claim/?listing=<ID> (two steps, logo upload). It names the listing and links back to it.
 * - /claim/ opened on its own: find your organisation by name, then claim it ([directoryweb_claim_page]).
 * - /claim/?listing=<ID>: the listing's own head band.
 *
 * Options, meta keys, slugs and shortcodes are unchanged, and the old function names still work (back-compat wrappers
 * at the end of this file).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Directory profile card (S7) ---------- */

/** "Is this your organisation?" with Claim (two steps); shown only while the listing is not claimed (listing-template.php). */
function directoryweb_block_listing_help( $a, $id ) {
	$listing = get_post( $id );
	if ( ! $listing || 'directoryweb_listing' !== $listing->post_type ) {
		return '';
	}
	directoryweb_use_style( 'dw-listing' ); // directoryweb-listing-help, directoryweb-claim-link (also on the Kits states sheet)
	$verified = (bool) get_post_meta( $id, 'directoryweb_verified', true );
	return '<section class="directoryweb-listing-help" aria-labelledby="directoryweb-listing-help-h"><h2 id="directoryweb-listing-help-h" class="has-x-large-font-size">Is this your organisation?</h2>'
		. ( $verified ? '' : '<p>This listing comes from public records and hasn\'t been confirmed.</p>' )
		. '<div class="directoryweb-listing-help-actions">'
		. '<a class="directoryweb-btn directoryweb-claim-link" href="' . esc_url( directoryweb_claim_url( $id ) ) . '" rel="nofollow">Claim this listing</a>' // Report a mistake is in the Sources block
		. '</div></section>';
}

/* ---------- Claim and Report pages (owner, 10 Oct 2026) ---------- */

/** /claim/?listing=<ID>. */
function directoryweb_claim_url( $id ) {
	return add_query_arg( 'listing', (int) $id, home_url( '/claim/' ) );
}

/** The published listing a form page is about (?listing=), or null. */
function directoryweb_form_page_listing() {
	$listing = get_post( absint( wp_unslash( $_GET['listing'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	return $listing && 'directoryweb_listing' === $listing->post_type && 'publish' === $listing->post_status ? $listing : null;
}

/**
 * Structured listing summary card rendered on /claim/?listing=<ID> above the claim form.
 * Gives the claimant clear visual verification of the organisation they are claiming.
 *
 * @param WP_Post $listing The listing post.
 * @return string HTML.
 */
function directoryweb_claim_listing_summary( $listing ) {
	if ( ! $listing || 'directoryweb_listing' !== $listing->post_type ) {
		return '';
	}
	$id    = $listing->ID;
	$title = wp_strip_all_tags( get_the_title( $listing ) );
	$logo  = has_post_thumbnail( $id )
		? get_the_post_thumbnail( $id, 'thumbnail', array( 'class' => 'directoryweb-claim-summary-logo', 'alt' => '' ) )
		: '';
	if ( ! $logo ) {
		$words    = array_values( array_filter( preg_split( '/\s+/', preg_replace( '/[^\p{L}\s]/u', '', $title ) ) ) );
		$initials = mb_strtoupper( mb_substr( $words[0] ?? '', 0, 1 ) . mb_substr( $words[1] ?? '', 0, 1 ) );
		$logo     = '<span class="directoryweb-org-mark-initials" aria-hidden="true">' . esc_html( $initials ? $initials : 'AW' ) . '</span>';
	}
	$is_verified = (bool) get_post_meta( $id, 'directoryweb_verified', true );
	$status_chip = $is_verified
		? '<span class="directoryweb-badge directoryweb-badge--success">' . directoryweb_icon( 'check' ) . ' Verified Organisation</span>'
		: '<span class="directoryweb-badge directoryweb-badge--neutral">' . directoryweb_icon( 'clock' ) . ' Unclaimed Listing</span>';

	$place_parts = function_exists( 'directoryweb_listing_place' ) ? array_filter( array_reverse( (array) directoryweb_listing_place( $id ) ) ) : array();
	$place_text  = implode( ', ', $place_parts );

	$tags_html = '';
	if ( function_exists( 'directoryweb_item_type_terms' ) ) {
		foreach ( array_slice( directoryweb_item_type_terms( $id ), 0, 3 ) as $t ) {
			$tags_html .= '<span class="directoryweb-tag">' . esc_html( $t->name ) . '</span>';
		}
	}

	$public_url = get_permalink( $id );

	return '<div class="directoryweb-claim-preview directoryweb-card">'
		. '<div class="directoryweb-claim-preview-head">'
		. '<div class="directoryweb-org-mark directoryweb-claim-preview-mark">' . $logo . '</div>'
		. '<div class="directoryweb-claim-preview-info">'
		. '<div class="directoryweb-claim-preview-top">'
		. '<h2 class="directoryweb-claim-preview-title">' . esc_html( $title ) . '</h2>'
		. $status_chip
		. '</div>'
		. '<div class="directoryweb-claim-preview-meta">'
		. ( $place_text ? '<span class="directoryweb-place">' . directoryweb_icon( 'map-pin' ) . '' . esc_html( $place_text ) . '</span>' : '' )
		. ( $tags_html ? '<div class="directoryweb-claim-preview-tags directoryweb-tags">' . $tags_html . '</div>' : '' )
		. '</div>'
		. '</div>'
		. '</div>'
		. '<div class="directoryweb-claim-preview-actions">'
		. '<a href="' . esc_url( $public_url ) . '" class="directoryweb-btn directoryweb-btn--ghost directoryweb-btn--sm directoryweb-claim-preview-link" target="_blank" rel="noopener">'
		. '<span>View live listing</span> ' . directoryweb_icon( 'arrow-right' ) . ''
		. '</a>'
		. '</div>'
		. '<div class="directoryweb-claim-preview-note">'
		. '<p><strong>Claiming your organisation:</strong> Submit your proof and official contacts below. Submissions are reviewed by hand (usually within 4–5 business days) to protect organisation records.</p>'
		. '</div>'
		. '</div>';
}

/**
 * 3-step accessible progress stepper for the claim form.
 *
 * @param int $current_step 1, 2, or 3.
 * @return string HTML.
 */
function directoryweb_claim_stepper( $current_step = 1 ) {
	$steps = array(
		1 => array( 'label' => 'Who you are', 'desc' => 'Contact details' ),
		2 => array( 'label' => 'Proof & verification', 'desc' => 'Documents or ID' ),
		3 => array( 'label' => 'Review & submit', 'desc' => 'Confirmation' ),
	);
	$items = '';
	foreach ( $steps as $num => $info ) {
		$is_cur    = ( $num === $current_step );
		$is_done   = ( $num < $current_step );
		$state_cls = $is_cur ? 'is-current' : ( $is_done ? 'is-complete' : 'is-upcoming' );
		$items .= '<li class="directoryweb-claim-step ' . $state_cls . '"' . ( $is_cur ? ' aria-current="step"' : '' ) . '>'
			. '<span class="directoryweb-claim-step-num">' . ( $is_done ? '' . directoryweb_icon( 'check' ) . '' : $num ) . '</span>'
			. '<span class="directoryweb-claim-step-text">'
			. '<strong class="directoryweb-claim-step-title">' . esc_html( $info['label'] ) . '</strong>'
			. '<span class="directoryweb-claim-step-desc">' . esc_html( $info['desc'] ) . '</span>'
			. '</span>'
			. '</li>';
	}
	return '<nav class="directoryweb-claim-stepper" aria-label="Claim verification steps">'
		. '<ol class="directoryweb-claim-stepper-list">' . $items . '</ol>'
		. '</nav>';
}

/**
 * The wording of /claim/ that depends on the kind of organisation: neutral by default. A site rewrites any key with the
 * `directoryweb_claim_copy` filter (keys: hero_desc, placeholder, benefits (list of title, text and icon), manage_text,
 * missing_text). The benefits are the cards under "Why claim your organisation listing?".
 *
 * @return array
 */
function directoryweb_claim_copy(): array {
	$copy = array(
		'hero_desc'    => 'Search by organisation name to take ownership of your listing.',
		'placeholder'  => 'Organisation name',
		'benefits'     => array(
			array( 'icon' => 'check', 'title' => 'Verified Organisation Mark', 'text' => 'Establish trust with supporters and local authorities through a verified organisation badge.' ),
			array( 'icon' => 'sliders', 'title' => 'Complete Profile Control', 'text' => 'Manage your services, operating hours, official logo, and website links.' ),
		),
		'missing_text' => 'If your organisation does not appear in search results, submit a request to create a new directory listing.',
	);
	$out = apply_filters( 'directoryweb_claim_copy', $copy );
	return is_array( $out ) ? array_merge( $copy, $out ) : $copy;
}

/**
 * /claim/ opened on its own (owner, 12 Oct 2026: a page to register a claim): find your organisation by name, then claim it.
 * Results link to /claim/?listing=ID, which shows the claim form. Not listed yet → add it through the Contact form.
 */
function directoryweb_claim_finder() {
	$q    = sanitize_text_field( wp_unslash( $_GET['org'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$copy = directoryweb_claim_copy();
	$html = '<div class="directoryweb-claim-find-box">'
		. '<div class="directoryweb-claim-hero">'
		. '<h2 class="directoryweb-claim-hero-title">Find your organisation to claim</h2>'
		. '<p class="directoryweb-claim-hero-desc">' . esc_html( $copy['hero_desc'] ) . '</p>'
		. '</div>'
		. '<form class="directoryweb-form directoryweb-claim-find" method="get" action="' . esc_url( home_url( '/claim/' ) ) . '" role="search">'
		. '<div class="directoryweb-field directoryweb-claim-search-field">'
		. '<label for="directoryweb-claim-org" class="screen-reader-text">Organisation name</label>'
		. '<div class="directoryweb-field-control directoryweb-claim-input-wrap">'
		. '' . directoryweb_icon( 'search', 'directoryweb-claim-search-ico' ) . ''
		. '<input id="directoryweb-claim-org" type="search" name="org" value="' . esc_attr( $q ) . '" required minlength="3" placeholder="' . esc_attr( $copy['placeholder'] ) . '" autocomplete="organization">'
		. '<button class="directoryweb-btn directoryweb-btn--primary directoryweb-claim-search-submit" type="submit">Search organisation</button>'
		. '</div>'
		. '</div>'
		. '</form>'
		. '</div>';

	if ( mb_strlen( $q ) >= 3 ) {
		$ids = get_posts( array( 'post_type' => 'directoryweb_listing', 'post_status' => 'publish', 's' => $q, 'numberposts' => 20, 'fields' => 'ids', 'orderby' => 'relevance' ) );
		if ( $ids ) {
			$html .= '<div class="directoryweb-claim-results-wrap">'
				. '<div class="directoryweb-claim-results-head">'
				. '<p class="directoryweb-claim-results-count" role="status">Found ' . number_format_i18n( count( $ids ) ) . ' matching organisations for “' . esc_html( $q ) . '”</p>'
				. '</div>'
				. '<div class="directoryweb-claim-results-grid">';
			foreach ( $ids as $id ) {
				$title = get_the_title( $id );
				$logo  = has_post_thumbnail( $id )
					? get_the_post_thumbnail( $id, 'thumbnail', array( 'class' => 'directoryweb-claim-card-thumb', 'alt' => '' ) )
					: '';
				if ( ! $logo ) {
					$words    = array_values( array_filter( preg_split( '/\s+/', preg_replace( '/[^\p{L}\s]/u', '', $title ) ) ) );
					$initials = mb_strtoupper( mb_substr( $words[0] ?? '', 0, 1 ) . mb_substr( $words[1] ?? '', 0, 1 ) );
					$logo     = '<span class="directoryweb-org-mark-initials" aria-hidden="true">' . esc_html( $initials ? $initials : 'AW' ) . '</span>';
				}
				$place = function_exists( 'directoryweb_listing_place' ) ? implode( ', ', array_filter( array_reverse( (array) directoryweb_listing_place( $id ) ) ) ) : '';
				$tags  = '';
				if ( function_exists( 'directoryweb_item_type_terms' ) ) {
					foreach ( array_slice( directoryweb_item_type_terms( $id ), 0, 2 ) as $t ) {
						$tags .= '<span class="directoryweb-tag">' . esc_html( $t->name ) . '</span>';
					}
				}
				$claim_url = esc_url( add_query_arg( 'listing', $id, home_url( '/claim/' ) ) );

				$html .= '<article class="directoryweb-card directoryweb-claim-card">'
					. '<div class="directoryweb-claim-card-main">'
					. '<div class="directoryweb-org-mark directoryweb-claim-card-mark">' . $logo . '</div>'
					. '<div class="directoryweb-claim-card-content">'
					. '<h3 class="directoryweb-claim-card-title"><a href="' . $claim_url . '">' . esc_html( $title ) . '</a></h3>'
					. ( $place ? '<p class="directoryweb-place">' . directoryweb_icon( 'map-pin' ) . '' . esc_html( $place ) . '</p>' : '' )
					. ( $tags ? '<div class="directoryweb-claim-card-tags directoryweb-tags">' . $tags . '</div>' : '' )
					. '</div>'
					. '</div>'
					. '<div class="directoryweb-claim-card-action">'
					. '<a href="' . $claim_url . '" class="directoryweb-btn directoryweb-btn--sm directoryweb-btn--primary directoryweb-claim-btn">Claim this listing</a>'
					. '</div>'
					. '</article>';
			}
			$html .= '</div></div>';
		} else {
			$html .= '<div class="directoryweb-claim-empty directoryweb-card" role="status">'
				. '<div class="directoryweb-claim-empty-icon">' . directoryweb_icon( 'search' ) . '</div>'
				. '<h3 class="directoryweb-claim-empty-title">No listings match “' . esc_html( $q ) . '”</h3>'
				. '<p class="directoryweb-claim-empty-desc">If your organisation is newly founded or not yet present in our national directory, you can submit your details to be added.</p>'
				. '<a class="directoryweb-btn directoryweb-btn--secondary" href="' . esc_url( home_url( '/contact/?about=listing' ) ) . '">Add your organisation</a>'
				. '</div>';
		}
	} else {
		$html .= '<div class="directoryweb-claim-onboarding">'
			. '<h3 class="directoryweb-claim-onboarding-title">Why claim your organisation listing?</h3>'
			. '<div class="directoryweb-claim-benefits-grid">'
			. implode(
				'',
				array_map(
					fn( $b ) => '<div class="directoryweb-claim-benefit-card directoryweb-card"><div class="directoryweb-benefit-icon">' . directoryweb_icon( (string) ( $b['icon'] ?? 'check' ) ) . '</div><h4>' . esc_html( (string) ( $b['title'] ?? '' ) ) . '</h4><p>' . esc_html( (string) ( $b['text'] ?? '' ) ) . '</p></div>',
					(array) $copy['benefits']
				)
			)
			. '</div>'
			. '</div>';
	}

	return $html . '<div class="directoryweb-claim-footer-cta directoryweb-card">'
		. '<div class="directoryweb-claim-footer-cta-text">'
		. '<h3>Not listed in our directory yet?</h3>'
		. '<p>' . esc_html( $copy['missing_text'] ) . '</p>'
		. '</div>'
		. '<a class="directoryweb-btn directoryweb-btn--secondary" href="' . esc_url( home_url( '/contact/?about=listing' ) ) . '">Add your organisation</a>'
		. '</div>';
}

/**
 * The band at the top of a form page: breadcrumbs, an optional picture, the title and a note. A site can draw its own
 * band through the filter directoryweb_head_band_html (return the HTML; '' keeps this one). Without it, plain markup
 * of the same parts. (Before 1 Dec 2026 this function checked function_exists() on its own name and called itself
 * without end, so every claim page for a listing ran out of memory.)
 *
 * @param array $a crumbs, title, title_class, icon, note (HTML already escaped by the caller).
 * @return string
 */
function directoryweb_head_band( array $a ): string {
	$site = (string) apply_filters( 'directoryweb_head_band_html', '', $a );
	if ( '' !== $site ) {
		return $site;
	}
	return '<div class="directoryweb-head-band">' . ( $a['crumbs'] ?? '' ) . '<div class="directoryweb-head-band-main">' . ( $a['icon'] ?? '' )
		. '<h1 class="' . esc_attr( $a['title_class'] ?? '' ) . '">' . esc_html( $a['title'] ?? '' ) . '</h1>' . ( $a['note'] ?? '' ) . '</div></div>';
}

/**
 * /claim/?listing=<ID>: the listing's own head band (owner, 31 Oct 2026): breadcrumbs … › {Listing} › Claim (the trail
 * is directoryweb-seo-extras' breadcrumbs.php), its name, logo, types and place, then the intro. Without a listing: "Claim a listing".
 */
function directoryweb_claim_head_band() {
	$listing = directoryweb_form_page_listing();
	$crumbs  = function_exists( 'rankweb_breadcrumbs_claim' ) ? rankweb_breadcrumbs_claim() : '';
	if ( ! $listing ) {
		return directoryweb_head_band( array( 'crumbs' => $crumbs, 'title' => 'Claim a listing', 'title_class' => 'wp-block-post-title' ) );
	}
	$id   = $listing->ID;
	$meta = '';
	foreach ( array_slice( function_exists( 'directoryweb_item_type_terms' ) ? directoryweb_item_type_terms( $id ) : array(), 0, 3 ) as $t ) { // as on the listing page: at most 3 types
		$meta .= function_exists( 'directoryweb_item_chip' ) ? directoryweb_item_chip( $t ) : '<span class="directoryweb-tag">' . esc_html( $t->name ) . '</span>';
	}
	foreach ( function_exists( 'directoryweb_item_places' ) ? directoryweb_item_places( $id ) : array() as $p ) {
		$st    = 'district' === $p->kind && function_exists( 'directoryweb_place_state' ) ? directoryweb_place_state( $p->state ) : null;
		$meta .= '<a class="directoryweb-item-place" href="' . esc_url( directoryweb_directory_url( $p->slug ) ) . '">' . directoryweb_icon( 'map-pin' ) . '' . esc_html( $st ? $p->name . ', ' . $st->name : $p->name ) . '</a>';
	}
	$logo = has_post_thumbnail( $id ) ? get_the_post_thumbnail( $id, 'thumbnail', array( 'class' => 'directoryweb-claim-logo', 'alt' => '', 'loading' => 'eager' ) ) : '';
	return directoryweb_head_band(
		array(
			'crumbs'      => $crumbs,
			'title'       => wp_strip_all_tags( get_the_title( $listing ) ),
			'title_class' => 'wp-block-post-title',
			'icon'        => $logo,
			'note'        => ( '' !== $meta ? '<div class="directoryweb-item-meta directoryweb-claim-meta">' . $meta . '</div>' : '' )
				. '<p class="directoryweb-section-desc">People looking for help find you here. Claim your listing to correct your phone, email, services and logo, so they reach the right place. Free, checked by hand, usually within 4 to 5 days.</p>',
		)
	);
}

add_shortcode(
	'directoryweb_claim_page',
	function () {
		$listing = directoryweb_form_page_listing();
		directoryweb_use_style( 'dw-listing' ); // directoryweb-claim-find, directoryweb-claim-results, directoryweb-claim-form, directoryweb-claim-preview, directoryweb-claim-stepper
		directoryweb_use_style( 'directoryweb-directory' );

		if ( $listing ) {
			return '<div class="directoryweb-form-page directoryweb-claim-page" id="claim">'
				. directoryweb_claim_listing_summary( $listing )
				. ( function_exists( 'directoryweb_claim_native_active' ) && directoryweb_claim_native_active() ? '' : directoryweb_claim_stepper( 1 ) )
				. directoryweb_claim_form( $listing )
				. '</div>';
		}

		return '<div class="directoryweb-form-page directoryweb-claim-finder-page" id="claim">'
			. directoryweb_claim_finder()
			. '</div>';
	}
);

/* ---------- Back-compat: the old names (the legacy Core plugin, before 18 Nov 2026) ---------- */

