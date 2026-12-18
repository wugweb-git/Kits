<?php
/**
 * The listing's "Organisation profile" box in wp-admin, and its save (moved from listing-profile.php, 30 Nov 2026):
 * a one-pager grouped as Contact, Online, About, Support, Links and Photos. The fallback when SCF is off.
 * The fields it edits are in public/listing-profile.php (directoryweb_listing_fields()).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// With SCF active the listing field groups (acf-json/group_directoryweb_listing*.json: Contact and seven more) edit these same keys; this box
// is the fallback when SCF is off.
add_action(
	'add_meta_boxes_directoryweb_listing',
	function () {
		if ( directoryweb_scf_active() ) {
			return;
		}
		add_meta_box( 'directoryweb-listing-details', __( 'Organisation profile', 'directoryweb' ), 'directoryweb_listing_details_box', 'directoryweb_listing', 'normal', 'high' );
	}
);

/** The card the one-pager lays each field group into: group key => [ title, hint ]. Order sets the layout. */
function directoryweb_listing_cards() {
	return array(
		'Contact' => array( __( 'Contact', 'directoryweb' ), __( 'How people reach the organisation.', 'directoryweb' ) ),
		'Online'  => array( __( 'Online & social', 'directoryweb' ), __( 'Website, map and social profiles.', 'directoryweb' ) ),
		'About'   => array( __( 'About & registration', 'directoryweb' ), __( 'Who they are and how they are registered.', 'directoryweb' ) ),
		'Support' => array( __( 'Support', 'directoryweb' ), __( 'Ways people can help.', 'directoryweb' ) ),
		'Links'   => array( __( 'Link visibility', 'directoryweb' ), '' ),
	);
}

/**
 * One field's control (label, input, hint) for the one-pager.
 *
 * @param string $key Meta key.
 * @param array  $f   [ label, input type, hint ] from directoryweb_listing_fields().
 * @param string $val Current value.
 * @return string
 */
function directoryweb_listing_control( $key, $f, $val ) {
	if ( 'checkbox' === $f[1] ) {
		return '<label class="directoryweb-profile__check" for="' . esc_attr( $key ) . '"><input type="checkbox" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="1"' . checked( $val, '1', false ) . '> ' . esc_html( $f[0] ) . '</label>'
			. ( $f[2] ? '<p class="description">' . esc_html( $f[2] ) . '</p>' : '' );
	}
	$input = 'textarea' === $f[1]
		? '<textarea class="widefat" rows="3" autocomplete="off" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">' . esc_textarea( $val ) . '</textarea>'
		: '<input class="widefat" type="' . esc_attr( $f[1] ) . '" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $val ) . '">';
	return '<label class="directoryweb-profile__label" for="' . esc_attr( $key ) . '">' . esc_html( $f[0] ) . '</label>' . $input
		. ( $f[2] ? '<p class="description">' . esc_html( $f[2] ) . '</p>' : '' );
}

/** The one-pager's CSS (added once as an inline style on its own handle): identity header, card grid and field spacing. Greyscale, WP admin palette. */
function directoryweb_listing_profile_css() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	// Named tokens on the box (WordPress admin palette); the box is on the listing editor, outside DirectoryWeb's own screens.
	$css = <<<'CSS'
#directoryweb-listing-details{--directoryweb-profile-line:#dcdcde;--directoryweb-profile-raised:#fff;--directoryweb-profile-soft:#f0f0f1;--directoryweb-profile-faint:#787c82;--directoryweb-profile-muted:#50575e;--directoryweb-profile-hint:#646970;--directoryweb-profile-info-bg:#f0f6fc;--directoryweb-profile-info-text:#0a4b78;--directoryweb-profile-info-line:#c5d9ed;--directoryweb-profile-ok-bg:#edfaef;--directoryweb-profile-ok-text:#135e2b;--directoryweb-profile-ok-line:#b8e0c2}
.directoryweb-profile__head{display:flex;align-items:center;gap:14px;padding:4px 0 14px;border-bottom:1px solid var(--directoryweb-profile-line);margin-bottom:14px}
.directoryweb-profile__logo-img{border-radius:8px;object-fit:cover;display:block}
.directoryweb-profile__logo-ph{width:72px;height:72px;display:flex;align-items:center;justify-content:center;border-radius:8px;background:var(--directoryweb-profile-soft);color:var(--directoryweb-profile-faint);font-size:34px}
.directoryweb-profile__logo-ph:before{line-height:72px}
.directoryweb-profile__name{font-size:18px;line-height:1.3}
.directoryweb-profile__meta{display:flex;align-items:center;gap:8px;margin-top:5px;flex-wrap:wrap}
.directoryweb-profile__status{color:var(--directoryweb-profile-muted);font-size:12px;text-transform:uppercase;letter-spacing:.03em}
.directoryweb-profile__badge{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600;background:var(--directoryweb-profile-info-bg);color:var(--directoryweb-profile-info-text);border:1px solid var(--directoryweb-profile-info-line)}
.directoryweb-profile__badge--gov{background:var(--directoryweb-profile-ok-bg);color:var(--directoryweb-profile-ok-text);border-color:var(--directoryweb-profile-ok-line)}
.directoryweb-profile__note{margin:0 0 14px}
.directoryweb-profile__grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:16px;align-items:start}
#directoryweb-listing-details .directoryweb-card{border:1px solid var(--directoryweb-profile-line);border-radius:8px;background:var(--directoryweb-profile-raised);padding:16px}
#directoryweb-listing-details .directoryweb-card__h{margin:0;font-size:14px}
#directoryweb-listing-details .directoryweb-card__sub{margin:3px 0 12px;color:var(--directoryweb-profile-hint);font-size:12px}
#directoryweb-listing-details .directoryweb-card__body{display:flex;flex-direction:column;gap:12px}
.directoryweb-profile__label{display:block;font-weight:600;margin-bottom:4px;font-size:13px}
#directoryweb-listing-details .directoryweb-field .description{margin-top:3px}
.directoryweb-profile__check{display:inline-flex;align-items:center;gap:6px;font-weight:600;font-size:13px}
.directoryweb-profile__gallery{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px}
.directoryweb-profile__gallery img{border-radius:6px;object-fit:cover}
CSS;
	wp_register_style( 'directoryweb-profile', false, array(), DIRECTORYWEB_VERSION );
	wp_enqueue_style( 'directoryweb-profile' );
	wp_add_inline_style( 'directoryweb-profile', $css );
}

function directoryweb_listing_details_box( $post ) {
	wp_nonce_field( 'directoryweb_listing_details', 'directoryweb_listing_details_nonce' );
	wp_enqueue_media();
	$fields   = directoryweb_listing_fields();
	$cards    = directoryweb_listing_cards();
	$logo     = get_the_post_thumbnail( $post, array( 72, 72 ), array( 'class' => 'directoryweb-profile__logo-img' ) );
	$title    = get_the_title( $post );
	$statuses = get_post_statuses();
	$status   = $statuses[ get_post_status( $post ) ] ?? ucfirst( (string) get_post_status( $post ) );
	$badges   = '';
	if ( get_post_meta( $post->ID, 'directoryweb_verified', true ) ) {
		$badges .= '<span class="directoryweb-profile__badge">' . esc_html__( 'Claimed', 'directoryweb' ) . '</span>';
	}
	if ( get_post_meta( $post->ID, 'directoryweb_gov_verified_on', true ) ) {
		$badges .= '<span class="directoryweb-profile__badge directoryweb-profile__badge--gov">' . esc_html__( 'Verified', 'directoryweb' ) . '</span>';
	}

	directoryweb_listing_profile_css();
	echo '<div class="directoryweb-profile">';

	// Identity header.
	echo '<div class="directoryweb-profile__head">'
		. '<div class="directoryweb-profile__logo">' . ( $logo ? $logo : '<span class="directoryweb-profile__logo-ph dashicons dashicons-location"></span>' ) // phpcs:ignore WordPress.Security.EscapeOutput -- get_the_post_thumbnail is safe; dashicon markup is static.
		. '</div><div class="directoryweb-profile__id">'
		. '<strong class="directoryweb-profile__name">' . ( '' !== $title ? esc_html( $title ) : esc_html__( '(no name yet)', 'directoryweb' ) ) . '</strong>'
		. '<div class="directoryweb-profile__meta"><span class="directoryweb-profile__status">' . esc_html( $status ) . '</span>' . $badges // phpcs:ignore WordPress.Security.EscapeOutput -- badge markup escaped above.
		. '</div></div></div>';
	echo '<p class="description directoryweb-profile__note">' . esc_html__( 'Every field is optional; empty fields are not shown on the listing. The short bio is the Excerpt.', 'directoryweb' ) . '</p>';

	echo '<div class="directoryweb-profile__grid">';
	foreach ( $cards as $group => $card ) {
		if ( empty( $fields[ $group ] ) ) {
			continue;
		}
		echo '<section class="directoryweb-card"><h3 class="directoryweb-card__h">' . esc_html( $card[0] ) . '</h3>'
			. ( $card[1] ? '<p class="directoryweb-card__sub">' . esc_html( $card[1] ) . '</p>' : '' )
			. '<div class="directoryweb-card__body">';
		foreach ( $fields[ $group ] as $key => $f ) {
			echo '<div class="directoryweb-field directoryweb-field--' . esc_attr( $f[1] ) . '">' . directoryweb_listing_control( $key, $f, (string) get_post_meta( $post->ID, $key, true ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- control built with escaping above.
		}
		if ( 'Contact' === $group ) {
			$ph = implode( "\n", array_map( fn( $r ) => $r['number'] . ' | ' . $r['label'] . ' | ' . ( $r['whatsapp'] ? 'whatsapp' : '' ), directoryweb_listing_phones( $post->ID ) ) );
			$hr = implode( "\n", array_map( fn( $r ) => $r['day'] . ' ' . ( $r['closed'] ? 'closed' : $r['open'] . '-' . $r['close'] ), directoryweb_listing_hours( $post->ID ) ) );
			echo '<div class="directoryweb-field"><label class="directoryweb-profile__label" for="directoryweb_phones_lines">' . esc_html__( 'Phone numbers', 'directoryweb' ) . '</label>'
				. '<textarea class="widefat" rows="3" autocomplete="off" id="directoryweb_phones_lines" name="directoryweb_phones_lines">' . esc_textarea( $ph ) . '</textarea>'
				. '<p class="description">' . esc_html__( 'One per line: number | label | whatsapp (the last two optional), e.g. 98765 43210 | Helpline | whatsapp', 'directoryweb' ) . '</p></div>';
			echo '<div class="directoryweb-field"><label class="directoryweb-profile__label" for="directoryweb_hours_lines">' . esc_html__( 'Opening hours by day', 'directoryweb' ) . '</label>'
				. '<textarea class="widefat" rows="4" autocomplete="off" id="directoryweb_hours_lines" name="directoryweb_hours_lines">' . esc_textarea( $hr ) . '</textarea>'
				. '<p class="description">' . esc_html__( 'One day per line: Monday 09:00-18:00, or Sunday closed. Open all day: 00:00-23:59.', 'directoryweb' ) . '</p></div>';
		}
		echo '</div></section>';
	}

	// Photos card.
	$ids = (string) get_post_meta( $post->ID, 'directoryweb_gallery', true );
	echo '<section class="directoryweb-card"><h3 class="directoryweb-card__h">' . esc_html__( 'Photos', 'directoryweb' ) . '</h3>'
		. '<p class="directoryweb-card__sub">' . esc_html__( 'Up to six photos of the organisation.', 'directoryweb' ) . '</p>'
		. '<div class="directoryweb-card__body"><input type="hidden" id="directoryweb_gallery" name="directoryweb_gallery" value="' . esc_attr( $ids ) . '">'
		. '<div id="directoryweb-gallery-prev" class="directoryweb-profile__gallery">';
	foreach ( array_filter( array_map( 'absint', explode( ',', $ids ) ) ) as $id ) {
		echo wp_get_attachment_image( $id, array( 80, 80 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</div><p><button type="button" class="button" id="directoryweb-gallery-pick">' . esc_html__( 'Choose photos', 'directoryweb' ) . '</button> <button type="button" class="button-link" id="directoryweb-gallery-clear">' . esc_html__( 'Remove all', 'directoryweb' ) . '</button></p></div></section>';

	echo '</div></div>'; // .directoryweb-profile__grid, .directoryweb-profile
	$directoryweb_gallery_js = "(function(){var f,inp=document.getElementById('directoryweb_gallery'),prev=document.getElementById('directoryweb-gallery-prev');"
		. "document.getElementById('directoryweb-gallery-pick').addEventListener('click',function(){f=f||wp.media({title:'Photos (up to 6)',multiple:true,library:{type:'image'}});"
		. "f.off('select').on('select',function(){var s=f.state().get('selection').toArray().slice(0,6);inp.value=s.map(function(a){return a.id}).join(',');prev.innerHTML='';s.forEach(function(a){var i=document.createElement('img');i.src=(a.attributes.sizes&&a.attributes.sizes.thumbnail?a.attributes.sizes.thumbnail.url:a.attributes.url);i.width=80;i.height=80;i.style.objectFit='cover';prev.appendChild(i);});});f.open();});"
		. "document.getElementById('directoryweb-gallery-clear').addEventListener('click',function(){inp.value='';prev.innerHTML='';});})();";
	wp_register_script( 'directoryweb-gallery', false, array( 'jquery' ), DIRECTORYWEB_VERSION, true );
	wp_enqueue_script( 'directoryweb-gallery' );
	wp_add_inline_script( 'directoryweb-gallery', $directoryweb_gallery_js );
}

add_action(
	'save_post_directoryweb_listing',
	function ( $id ) {
		if ( ! isset( $_POST['directoryweb_listing_details_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['directoryweb_listing_details_nonce'] ) ), 'directoryweb_listing_details' ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ) {
			return;
		}
		$keys = array( 'directoryweb_gallery' );
		foreach ( directoryweb_listing_fields() as $fields ) {
			$keys = array_merge( $keys, array_keys( $fields ) );
		}
		foreach ( $keys as $key ) {
			$v = function_exists( 'directoryweb_sanitize_meta' ) ? directoryweb_sanitize_meta( wp_unslash( $_POST[ $key ] ?? '' ), $key ) : directoryweb_sanitize_meta( wp_unslash( $_POST[ $key ] ?? '' ), $key ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			'' === $v ? delete_post_meta( $id, $key ) : update_post_meta( $id, $key, $v );
		}
		$rows = array();
		foreach ( preg_split( '/\R/', (string) wp_unslash( $_POST['directoryweb_phones_lines'] ?? '' ) ) as $line ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$p = array_map( 'trim', explode( '|', sanitize_text_field( $line ) ) );
			if ( '' !== $p[0] ) {
				$rows[] = array( 'number' => $p[0], 'label' => $p[1] ?? '', 'whatsapp' => 'whatsapp' === strtolower( $p[2] ?? '' ) );
			}
		}
		directoryweb_set_listing_list( $id, 'directoryweb_phones', $rows );
		$rows = array();
		foreach ( preg_split( '/\R/', (string) wp_unslash( $_POST['directoryweb_hours_lines'] ?? '' ) ) as $line ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( preg_match( '/^\s*(' . implode( '|', DIRECTORYWEB_WEEKDAYS ) . ')\s+(?:(closed)|(\d{2}:\d{2})\s*-\s*(\d{2}:\d{2}))\s*$/i', sanitize_text_field( $line ), $x ) ) {
				$rows[] = array( 'day' => ucfirst( strtolower( $x[1] ) ), 'open' => $x[3] ?? '', 'close' => $x[4] ?? '', 'closed' => ! empty( $x[2] ) );
			}
		}
		directoryweb_set_listing_list( $id, 'directoryweb_opening_hours', $rows );
	}
);
