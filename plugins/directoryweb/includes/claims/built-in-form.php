<?php
/**
 * Native listing claims: the standalone claim path, with no Fluent Forms.
 *
 * A claim is a private `directoryweb_claim` post (the type claims.php registers). Its state moves along a fixed table:
 *
 *   pending  -> approved | rejected | withdrawn
 *   approved -> revoked
 *   rejected -> pending   (re-opened for a second look)
 *   revoked  -> pending
 *   withdrawn: final
 *
 * Approving applies the ticked fields to the listing through directoryweb_claim_apply_field() (the same writer the Fluent Forms
 * review uses, so Undo and the enrichment log behave the same) and marks the listing verified. Revoking takes the
 * verified mark back. The Fluent Forms path in claims-review.php is untouched; this one is used when there is no claim
 * form configured, or by REST.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DIRECTORYWEB_CLAIM_TRANSITIONS = array(
	'pending'   => array( 'approved', 'rejected', 'withdrawn' ),
	'approved'  => array( 'revoked' ),
	'rejected'  => array( 'pending' ),
	'revoked'   => array( 'pending' ),
	'withdrawn' => array(),
);

/** Claim field => the directoryweb_claim_fields() key it maps to (what directoryweb_claim_apply_field() understands). */
const DIRECTORYWEB_CLAIM_NATIVE_MAP = array(
	'phone'    => 'phones',
	'email'    => 'l_email',
	'website'  => 'l_website',
	'area'     => 'l_area',
	'about'    => 'l_about',
	'services' => 'l_services',
);

/** Pending claims one email may have open at a time, and sends per IP per hour. */
const DIRECTORYWEB_CLAIM_MAX_OPEN_PER_EMAIL = 3;
const DIRECTORYWEB_CLAIM_MAX_SENDS_PER_HOUR = 5;

/**
 * Whether a claim may move from one state to another.
 *
 * @param string $from Current state.
 * @param string $to   Wanted state.
 * @return bool
 */
function directoryweb_claim_can_transition( string $from, string $to ): bool {
	return in_array( $to, DIRECTORYWEB_CLAIM_TRANSITIONS[ $from ] ?? array(), true );
}

/**
 * Clean and validate what a claimant sent. Pure: no WordPress state is read except the sanitising helpers.
 *
 * @param array $in Raw input: name, email, phone, role, show, notes, and the proposed phone, email, website, area, about, services.
 * @return array{ok:bool, errors:array<string,string>, person:array, propose:array}
 */
function directoryweb_claim_validate( array $in ): array {
	$errors = array();
	$name   = trim( sanitize_text_field( (string) ( $in['name'] ?? '' ) ) );
	$email  = (string) sanitize_email( (string) ( $in['email'] ?? '' ) );
	$phone  = trim( sanitize_text_field( (string) ( $in['phone'] ?? '' ) ) );
	$role   = (string) ( $in['role'] ?? '' );
	if ( '' === $name || strlen( $name ) > 120 ) {
		$errors['name'] = 'Enter your name.';
	}
	if ( '' === $email || ! is_email( $email ) ) {
		$errors['email'] = 'Enter an email address we can reach you on.';
	}
	if ( '' !== $phone && ! directoryweb_claim_phone_ok( $phone ) ) {
		$errors['phone'] = 'That does not look like a phone number.';
	}
	if ( ! array_key_exists( $role, DIRECTORYWEB_CLAIM_ROLES ) || '' === $role ) {
		$errors['role'] = 'Choose how you are connected to this listing.';
	}
	$propose = array();
	foreach ( array( 'phone', 'email', 'website', 'area', 'about' ) as $f ) {
		$raw = trim( (string) ( $in[ 'l_' . $f ] ?? '' ) );
		if ( '' === $raw ) {
			continue;
		}
		if ( 'phone' === $f ) {
			if ( ! directoryweb_claim_phone_ok( $raw ) ) {
				$errors['l_phone'] = 'That does not look like a phone number.';
				continue;
			}
			$propose[ $f ] = sanitize_text_field( $raw );
			continue;
		}
		$meta = array(
			'email'   => 'directoryweb_email',
			'website' => 'directoryweb_website',
		)[ $f ] ?? '';
		$val  = '' !== $meta ? directoryweb_claim_clean( $meta, $raw ) : sanitize_textarea_field( $raw );
		if ( '' === $val ) {
			$errors[ 'l_' . $f ] = 'We could not use that value.';
			continue;
		}
		$max = 'about' === $f ? 2000 : 300;
		if ( strlen( $val ) > $max ) {
			$errors[ 'l_' . $f ] = 'That is too long.';
			continue;
		}
		$propose[ $f ] = $val;
	}
	$services = array_intersect( array_map( 'sanitize_key', (array) ( $in['l_services'] ?? array() ) ), array_keys( directoryweb_services() ) );
	if ( $services ) {
		sort( $services );
		$propose['services'] = implode( ',', $services );
	}
	if ( ! $propose ) {
		$errors['propose'] = 'Say what should change on the listing.';
	}
	return array(
		'ok'      => ! $errors,
		'errors'  => $errors,
		'person'  => array(
			'name'  => $name,
			'email' => $email,
			'phone' => $phone,
			'role'  => $role,
			'show'  => ! empty( $in['show'] ),
			'notes' => mb_substr( trim( sanitize_textarea_field( (string) ( $in['notes'] ?? '' ) ) ), 0, 1000 ),
		),
		'propose' => $propose,
	);
}

/**
 * Create a pending claim.
 *
 * @param int   $listing directoryweb_listing post ID (must be published).
 * @param array $input   See directoryweb_claim_validate().
 * @return int|WP_Error New directoryweb_claim ID.
 */
function directoryweb_claim_create( int $listing, array $input ) {
	if ( 'directoryweb_listing' !== get_post_type( $listing ) || 'publish' !== get_post_status( $listing ) ) {
		return new WP_Error( 'directoryweb_claim_listing', 'That listing cannot be claimed.', array( 'status' => 404 ) );
	}
	$v = directoryweb_claim_validate( $input );
	if ( ! $v['ok'] ) {
		return new WP_Error( 'directoryweb_claim_invalid', 'Some details need another look.', array( 'status' => 422, 'errors' => $v['errors'] ) );
	}
	$open = get_posts(
		array(
			'post_type'      => 'directoryweb_claim',
			'post_status'    => 'private',
			'posts_per_page' => DIRECTORYWEB_CLAIM_MAX_OPEN_PER_EMAIL,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_dw_claim_status', 'value' => 'pending' ),
				array( 'key' => '_dw_claim_email', 'value' => strtolower( $v['person']['email'] ) ),
			),
		)
	);
	if ( count( $open ) >= DIRECTORYWEB_CLAIM_MAX_OPEN_PER_EMAIL ) {
		return new WP_Error( 'directoryweb_claim_limit', 'You already have claims waiting for review. We will be in touch.', array( 'status' => 429 ) );
	}
	foreach ( $open as $oid ) {
		if ( (int) get_post_meta( $oid, '_dw_claim_listing', true ) === $listing ) {
			return new WP_Error( 'directoryweb_claim_duplicate', 'You already have a claim waiting for this listing.', array( 'status' => 409 ) );
		}
	}
	$id = wp_insert_post(
		array(
			'post_type'   => 'directoryweb_claim',
			'post_status' => 'private',
			'post_title'  => sprintf( 'Claim: %s by %s', get_the_title( $listing ), $v['person']['name'] ),
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	update_post_meta( $id, '_dw_claim_listing', $listing );
	update_post_meta( $id, '_dw_claim_status', 'pending' );
	update_post_meta( $id, '_dw_claim_email', strtolower( $v['person']['email'] ) );
	update_post_meta( $id, '_dw_claim_person', wp_json_encode( $v['person'] ) );
	update_post_meta( $id, '_dw_claim_propose', wp_json_encode( $v['propose'] ) );
	directoryweb_claim_log( $id, 'created', 'pending', 0, '' );
	do_action( 'directoryweb_claim_created', $id, $listing );
	return (int) $id;
}

/**
 * Append to a claim's history.
 *
 * @param int    $id    directoryweb_claim ID.
 * @param string $event What happened.
 * @param string $state State after.
 * @param int    $by    User ID (0 = the claimant).
 * @param string $note  Reviewer note.
 */
function directoryweb_claim_log( int $id, string $event, string $state, int $by, string $note ): void {
	$h   = (array) json_decode( (string) get_post_meta( $id, '_dw_claim_history', true ), true );
	$h[] = array( 'at' => current_time( 'mysql' ), 'event' => $event, 'state' => $state, 'by' => $by, 'note' => mb_substr( $note, 0, 500 ) );
	update_post_meta( $id, '_dw_claim_history', wp_json_encode( array_slice( $h, -50 ) ) );
}

/**
 * One native claim as an array, or null.
 *
 * @param int $id directoryweb_claim ID.
 * @return array|null
 */
function directoryweb_claim_get( int $id ): ?array {
	if ( 'directoryweb_claim' !== get_post_type( $id ) || '' === (string) get_post_meta( $id, '_dw_claim_status', true ) ) {
		return null; // not a native claim (Fluent Forms-era claims have no _dw_claim_status)
	}
	return array(
		'id'      => $id,
		'listing' => (int) get_post_meta( $id, '_dw_claim_listing', true ),
		'status'  => directoryweb_claim_native_state( get_post_meta( $id, '_dw_claim_status', true ) ), // older stored keys read as current states
		'person'  => (array) json_decode( (string) get_post_meta( $id, '_dw_claim_person', true ), true ),
		'propose' => (array) json_decode( (string) get_post_meta( $id, '_dw_claim_propose', true ), true ),
		'history' => (array) json_decode( (string) get_post_meta( $id, '_dw_claim_history', true ), true ),
		'evidence' => function_exists( 'directoryweb_evidence_get' ) ? directoryweb_evidence_get( $id ) : array(),
	);
}

/**
 * Move a claim to a new state, applying the listing changes the move implies.
 *
 * @param int      $id     directoryweb_claim ID.
 * @param string   $to     New state.
 * @param int      $by     Reviewer user ID.
 * @param string   $note   Reviewer note.
 * @param string[] $fields Claim fields to apply on approval (default: all proposed).
 * @return true|WP_Error
 */
function directoryweb_claim_transition( int $id, string $to, int $by, string $note = '', ?array $fields = null ) {
	$c = directoryweb_claim_get( $id );
	if ( ! $c ) {
		return new WP_Error( 'directoryweb_claim_missing', 'No such claim.', array( 'status' => 404 ) );
	}
	if ( ! directoryweb_claim_can_transition( $c['status'], $to ) ) {
		return new WP_Error( 'directoryweb_claim_state', sprintf( 'A %s claim cannot become %s.', $c['status'], $to ), array( 'status' => 409 ) );
	}
	$lid = $c['listing'];
	if ( 'directoryweb_listing' !== get_post_type( $lid ) ) {
		return new WP_Error( 'directoryweb_claim_listing', 'The listing no longer exists.', array( 'status' => 409 ) );
	}
	$applied = array();
	if ( 'approved' === $to ) {
		$ev    = (array) ( $c['evidence'] ?? array() );
		$entry = array( 'id' => $id, 'listing' => $lid, 'propose' => array(), 'logo' => (string) ( $ev['logo'][0] ?? '' ), 'photos' => array_values( (array) ( $ev['photos'] ?? array() ) ) );
		foreach ( $c['propose'] as $field => $value ) {
			if ( isset( DIRECTORYWEB_CLAIM_NATIVE_MAP[ $field ] ) ) {
				$entry['propose'][ DIRECTORYWEB_CLAIM_NATIVE_MAP[ $field ] ] = (string) $value;
			}
		}
		$want = null === $fields ? array_keys( $c['propose'] ) : array_values( array_intersect( array_map( 'sanitize_key', $fields ), array_keys( $c['propose'] ) ) );
		foreach ( $want as $field ) {
			if ( isset( DIRECTORYWEB_CLAIM_NATIVE_MAP[ $field ] ) && directoryweb_claim_apply_field( $entry, DIRECTORYWEB_CLAIM_NATIVE_MAP[ $field ] ) ) {
				$applied[] = $field;
			}
		}
		foreach ( array( 'logo' => '' !== $entry['logo'], 'photos' => (bool) $entry['photos'] ) as $media => $has ) { // approved files reach the media library; the proof never does
			if ( $has && ( null === $fields || in_array( $media, array_map( 'sanitize_key', $fields ), true ) ) ) {
				if ( directoryweb_claim_apply_field( $entry, $media ) ) {
					$applied[] = $media;
				} else { // say so, rather than approving without the file and showing nothing
					directoryweb_claim_log( $id, 'file not applied', 'approved', $by, sprintf( 'The %s could not be added to the media library (the file cannot be opened: check that the site security keys have not changed, or that it is a valid image).', $media ) );
				}
			}
		}
		delete_post_meta( $lid, 'directoryweb_unverified' );
		update_post_meta( $lid, 'directoryweb_verified', true );
		update_post_meta( $lid, 'directoryweb_verified_on', wp_date( 'Y-m-d' ) );
		update_post_meta( $lid, 'directoryweb_needs_reverify', false );
		update_post_meta( $id, '_dw_claim_applied', wp_json_encode( $applied ) );
		delete_transient( 'directoryweb_verified_count' );
		if ( ! empty( $c['person']['email'] ) && function_exists( 'directoryweb_org_people_link' ) ) {
			directoryweb_org_people_link( $lid, $c['person']['email'], DIRECTORYWEB_CLAIM_ROLES[ $c['person']['role'] ?? '' ] ?? '', ! empty( $c['person']['show'] ) );
		}
		if ( function_exists( 'sourceweb_enrich_after_change' ) ) {
			sourceweb_enrich_after_change( $lid );
		}
	}
	if ( 'revoked' === $to ) {
		update_post_meta( $lid, 'directoryweb_verified', false );
		update_post_meta( $lid, 'directoryweb_needs_reverify', true );
		delete_transient( 'directoryweb_verified_count' );
	}
	update_post_meta( $id, '_dw_claim_status', $to );
	directoryweb_claim_log( $id, 'moved', $to, $by, $note );
	delete_transient( 'directoryweb_claim_rows' );
	do_action( 'directoryweb_claim_transitioned', $id, $c['status'], $to, $applied );
	return true;
}

/* ---------- Front-end form ---------- */

/**
 * The Fluent Forms form that takes claims, or 0 when there is none to use: Fluent Forms is off, no form is chosen for
 * "claim", or the chosen form no longer exists.
 *
 * @return int
 */
function directoryweb_claim_ff_form_id(): int {
	if ( ! defined( 'FLUENTFORM' ) ) {
		return 0;
	}
	$id = 0;
	if ( ! $id ) {
		$forms = get_option( 'directoryweb_ff_forms', array() );
		$id    = absint( is_array( $forms ) ? ( $forms['claim'] ?? 0 ) : 0 );
	}
	if ( ! $id || ! function_exists( 'directoryweb_ff_forms' ) ) {
		return $id ? $id : 0;
	}
	return isset( directoryweb_ff_forms()[ $id ] ) ? $id : 0;
}

/**
 * Whether the claim form on the site is the built-in one: true unless a working Fluent Forms claim form is set up.
 * Fluent Forms does not have to be present. The three-step stepper belongs to the Fluent Forms form; the
 * built-in form is one step and has no stepper.
 *
 * @return bool
 */
function directoryweb_claim_native_active(): bool {
	return 0 === directoryweb_claim_ff_form_id();
}

/**
 * The native claim form for a listing (shown by directoryweb_ff_form() when no Fluent Forms form is set up).
 *
 * @param int $listing Listing ID.
 * @return string
 */
function directoryweb_claim_native_form( int $listing ): string {
	if ( 'directoryweb_listing' !== get_post_type( $listing ) ) {
		return '';
	}
	$sent = isset( $_GET['directoryweb_claim'] ) ? sanitize_key( wp_unslash( $_GET['directoryweb_claim'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'sent' === $sent ) {
		return '<div class="directoryweb-claim-done" role="status"><p>' . esc_html__( 'Thank you. Your claim was received and will be reviewed by our team.', 'directoryweb' ) . '</p></div>';
	}
	$err = '';
	if ( 'error' === $sent && isset( $_GET['msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$err = '<p class="directoryweb-claim-error" role="alert">' . esc_html( sanitize_text_field( rawurldecode( wp_unslash( $_GET['msg'] ) ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized right after decoding (sanitize_text_field() first would strip the %xx the redirect adds), then escaped
	}
	$css = '.directoryweb-claim-form label{display:block;margin:.6em 0}.directoryweb-claim-form input[type=text],.directoryweb-claim-form input[type=email],.directoryweb-claim-form input[type=tel],.directoryweb-claim-form input[type=url],.directoryweb-claim-form select,.directoryweb-claim-form textarea{display:block;width:100%;max-width:34em;box-sizing:border-box}.directoryweb-claim-form fieldset{margin:1em 0;padding:.6em 1em}.directoryweb-claim-svc{display:inline-block;margin-right:1em}.directoryweb-claim-error{color:var(--directoryweb-error-text,#b32d2e)}';
	wp_register_style( 'directoryweb-claim-form', false, array(), DIRECTORYWEB_VERSION );
	wp_enqueue_style( 'directoryweb-claim-form' );
	wp_add_inline_style( 'directoryweb-claim-form', $css );
	$out = '';
	$out .= '<form class="directoryweb-claim-form" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . $err;
	$out .= '<input type="hidden" name="action" value="directoryweb_claim_submit"><input type="hidden" name="listing" value="' . (int) $listing . '">';
	$out .= wp_nonce_field( 'directoryweb_claim_submit_' . $listing, '_dw_nonce', true, false );
	$out .= '<p class="directoryweb-hp" style="position:absolute;left:-9999px" aria-hidden="true"><label>Leave empty <input type="text" name="directoryweb_website_hp" tabindex="-1" autocomplete="off"></label></p>';
	$old   = array();
	if ( 'error' === $sent && isset( $_GET['dwt'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$old = (array) get_transient( 'directoryweb_claim_old_' . sanitize_key( wp_unslash( $_GET['dwt'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}
	$val   = static fn( $k ) => (string) ( is_array( $old[ $k ] ?? '' ) ? '' : ( $old[ $k ] ?? '' ) );
	$field = static function ( $name, $label, $type = 'text', $req = false ) use ( $val ) {
		return '<p><label>' . esc_html( $label ) . '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val( $name ) ) . '"' . ( $req ? ' required' : '' ) . '></label></p>';
	};
	$out .= $field( 'name', __( 'Your name', 'directoryweb' ), 'text', true ) . $field( 'email', __( 'Your email', 'directoryweb' ), 'email', true ) . $field( 'phone', __( 'Your phone (optional)', 'directoryweb' ), 'tel' );
	$out .= '<p><label>' . esc_html__( 'Your connection to this organisation', 'directoryweb' ) . '<select name="role" required>';
	foreach ( DIRECTORYWEB_CLAIM_ROLES as $k => $label ) {
		$out .= '<option value="' . esc_attr( $k ) . '"' . selected( $val( 'role' ), $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	$out .= '</select></label></p>';
	$out .= '<fieldset><legend>' . esc_html__( 'What should the listing say?', 'directoryweb' ) . '</legend>';
	$out .= $field( 'l_phone', __( 'Phone', 'directoryweb' ), 'tel' ) . $field( 'l_email', __( 'Public email', 'directoryweb' ), 'email' ) . $field( 'l_website', __( 'Website', 'directoryweb' ), 'url' ) . $field( 'l_area', __( 'Area or locality', 'directoryweb' ) );
	$out .= '<p><label>' . esc_html__( 'About', 'directoryweb' ) . '<textarea name="l_about" rows="4" maxlength="2000">' . esc_textarea( $val( 'l_about' ) ) . '</textarea></label></p>';
	foreach ( directoryweb_services() as $slug => $label ) {
		$out .= '<label class="directoryweb-claim-svc"><input type="checkbox" name="l_services[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, (array) ( $old['l_services'] ?? array() ), true ), true, false ) . '> ' . esc_html( is_array( $label ) ? ( $label[0] ?? $slug ) : $label ) . '</label> ';
	}
	$out .= '</fieldset>';
	$out .= '<p><label><input type="checkbox" name="show" value="1"' . checked( '1', $val( 'show' ), false ) . '> ' . esc_html__( 'Show my name on the listing', 'directoryweb' ) . '</label></p>';
	$out .= '<p><label>' . esc_html__( 'Anything else we should know', 'directoryweb' ) . '<textarea name="notes" rows="3" maxlength="1000">' . esc_textarea( $val( 'notes' ) ) . '</textarea></label></p>';
	$out .= '<fieldset><legend>' . esc_html__( 'Files (optional)', 'directoryweb' ) . '</legend>'
		. '<p><label>' . esc_html__( 'Proof that you speak for this organisation (PDF, PNG, JPG or WebP, up to 8 MB; kept private, never published)', 'directoryweb' ) . '<input type="file" name="evidence_proof" accept="application/pdf,image/png,image/jpeg,image/webp"></label></p>'
		. '<p><label>' . esc_html__( 'Logo (PNG, JPG or WebP, up to 5 MB; used only if approved)', 'directoryweb' ) . '<input type="file" name="evidence_logo" accept="image/png,image/jpeg,image/webp"></label></p>'
		. '<p><label>' . esc_html__( 'Photos (up to 5; used only if approved)', 'directoryweb' ) . '<input type="file" name="evidence_photos[]" multiple accept="image/png,image/jpeg,image/webp"></label></p></fieldset>';
	$out .= '<p><button type="submit">' . esc_html__( 'Send claim', 'directoryweb' ) . '</button></p></form>';
	return $out;
}

/** Where to send the claimant back to, with a result flag. */
function directoryweb_claim_back( int $listing, string $flag, string $msg = '', string $token = '' ): void {
	$ref = wp_get_referer();
	$url = $ref ? $ref : ( $listing ? get_permalink( $listing ) : home_url( '/' ) );
	$url = add_query_arg( array_filter( array( 'directoryweb_claim' => $flag, 'msg' => '' !== $msg ? rawurlencode( $msg ) : '', 'dwt' => $token ) ), remove_query_arg( array( 'directoryweb_claim', 'msg', 'dwt' ), $url ) );
	wp_safe_redirect( $url . '#claim' );
	exit;
}

/** Handle the native claim form post (logged in or not). */
function directoryweb_claim_handle_submit(): void {
	$listing = absint( wp_unslash( $_POST['listing'] ?? 0 ) );
	if ( ! isset( $_POST['_dw_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_dw_nonce'] ) ), 'directoryweb_claim_submit_' . $listing ) ) {
		directoryweb_claim_back( $listing, 'error', 'The form expired. Reload the page and try again.' );
	}
	if ( '' !== trim( (string) wp_unslash( $_POST['directoryweb_website_hp'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the honeypot is only tested for being empty, never stored or printed
		directoryweb_claim_back( $listing, 'sent' ); // a bot filled the hidden field: look successful, store nothing
	}
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'directoryweb_claim_rl_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= DIRECTORYWEB_CLAIM_MAX_SENDS_PER_HOUR ) {
		directoryweb_claim_back( $listing, 'error', 'Too many claims from this connection. Try again later.' );
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	$file_errors = function_exists( 'directoryweb_evidence_validate_post' ) ? directoryweb_evidence_validate_post( $_FILES ) : array(); // every file is checked before the claim is stored: a refused file is reported, never dropped
	if ( $file_errors ) {
		$keep = array();
		foreach ( array( 'name', 'email', 'phone', 'role', 'l_phone', 'l_email', 'l_website', 'l_area' ) as $k ) {
			$keep[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
		}
		foreach ( array( 'l_about', 'notes' ) as $k ) {
			$keep[ $k ] = sanitize_textarea_field( wp_unslash( $_POST[ $k ] ?? '' ) );
		}
		$keep['show']       = ! empty( $_POST['show'] ) ? '1' : '';
		$keep['l_services'] = array_map( 'sanitize_key', (array) wp_unslash( $_POST['l_services'] ?? array() ) );
		$token = strtolower( wp_generate_password( 12, false ) );
		set_transient( 'directoryweb_claim_old_' . $token, $keep, 10 * MINUTE_IN_SECONDS );
		directoryweb_claim_back( $listing, 'error', implode( ' ', $file_errors ) . ' ' . __( 'Choose the files again.', 'directoryweb' ), $token );
	}
	$res = directoryweb_claim_create( $listing, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- directoryweb_claim_validate() sanitises every field
	if ( is_wp_error( $res ) ) {
		$errs  = (array) ( $res->get_error_data()['errors'] ?? array() );
		$keep  = array();
		foreach ( array( 'name', 'email', 'phone', 'role', 'l_phone', 'l_email', 'l_website', 'l_area' ) as $k ) {
			$keep[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
		}
		foreach ( array( 'l_about', 'notes' ) as $k ) {
			$keep[ $k ] = sanitize_textarea_field( wp_unslash( $_POST[ $k ] ?? '' ) );
		}
		$keep['show']       = ! empty( $_POST['show'] ) ? '1' : '';
		$keep['l_services'] = array_map( 'sanitize_key', (array) wp_unslash( $_POST['l_services'] ?? array() ) );
		$token = strtolower( wp_generate_password( 12, false ) );
		set_transient( 'directoryweb_claim_old_' . $token, $keep, 10 * MINUTE_IN_SECONDS ); // so the form comes back filled in
		directoryweb_claim_back( $listing, 'error', $errs ? implode( ' ', $errs ) : $res->get_error_message(), $token );
	}
	if ( function_exists( 'directoryweb_evidence_store_post' ) && $_FILES ) {
		$stored = directoryweb_evidence_store_post( (int) $res, $_FILES );
		if ( $stored ) { // the claim itself is kept; the reviewer is told which file did not arrive
			directoryweb_claim_log( (int) $res, 'file problem', 'pending', 0, implode( ' ', $stored ) );
		}
	}
	directoryweb_claim_back( $listing, 'sent' );
}
add_action( 'admin_post_nopriv_directoryweb_claim_submit', 'directoryweb_claim_handle_submit' );
add_action( 'admin_post_directoryweb_claim_submit', 'directoryweb_claim_handle_submit' );

/* ---------- Admin: decide on the claim's edit screen ---------- */

add_action(
	'add_meta_boxes_directoryweb_claim',
	function ( $post ) {
		if ( '' !== (string) get_post_meta( $post->ID, '_dw_claim_status', true ) ) {
			remove_meta_box( 'directoryweb_claim_review', 'directoryweb_claim', 'normal' ); // the old-form box reads directoryweb_c_* meta a native claim does not have
			add_meta_box( 'directoryweb_claim_native', __( 'Claim review', 'directoryweb' ), 'directoryweb_claim_metabox', 'directoryweb_claim', 'normal', 'high' );
		}
	},
	20
);

add_action(
	'manage_directoryweb_claim_posts_custom_column',
	function ( $col, $id ) {
		$c = directoryweb_claim_get( (int) $id );
		if ( ! $c ) {
			return;
		}
		if ( 'directoryweb_status' === $col ) {
			echo esc_html( ucfirst( $c['status'] ) );
		} elseif ( 'directoryweb_changes' === $col ) {
			echo esc_html( $c['propose'] ? implode( ', ', array_keys( $c['propose'] ) ) : __( 'Notes only', 'directoryweb' ) );
		}
	},
	11,
	2
);

/** Button words for each move. */
const DIRECTORYWEB_CLAIM_MOVE_LABELS = array(
	'approved' => 'Approve',
	'rejected' => 'Reject',
	'revoked'  => 'Revoke approval',
	'pending'  => 'Re-open',
);

/** The claim review box: who, what they propose against what the listing says now, state, history, and the moves allowed. */
function directoryweb_claim_metabox( $post ): void {
	$c = directoryweb_claim_get( (int) $post->ID );
	if ( ! $c ) {
		echo '<p>' . esc_html__( 'This claim came from a form entry. Review it under Directory → Claims.', 'directoryweb' ) . '</p>';
		return;
	}
	echo '<p><strong>' . esc_html( $c['person']['name'] ?? '' ) . '</strong> (' . esc_html( DIRECTORYWEB_CLAIM_ROLES[ $c['person']['role'] ?? '' ] ?? '' ) . ') &middot; ' . esc_html( $c['person']['email'] ?? '' ) . '</p>';
	echo '<p>' . esc_html__( 'Listing:', 'directoryweb' ) . ' <a href="' . esc_url( get_edit_post_link( $c['listing'] ) ) . '">' . esc_html( get_the_title( $c['listing'] ) ) . '</a> &middot; ' . esc_html__( 'State:', 'directoryweb' ) . ' <strong>' . esc_html( $c['status'] ) . '</strong></p>';
	echo '<table class="widefat"><thead><tr><th>' . esc_html__( 'Field', 'directoryweb' ) . '</th><th>' . esc_html__( 'Now', 'directoryweb' ) . '</th><th>' . esc_html__( 'Proposed', 'directoryweb' ) . '</th></tr></thead><tbody>';
	foreach ( $c['propose'] as $f => $v ) {
		$now = isset( DIRECTORYWEB_CLAIM_NATIVE_MAP[ $f ] ) ? directoryweb_claim_now( $c['listing'], DIRECTORYWEB_CLAIM_NATIVE_MAP[ $f ], false ) : '';
		echo '<tr><td>' . esc_html( isset( DIRECTORYWEB_CLAIM_NATIVE_MAP[ $f ] ) && isset( directoryweb_claim_fields()[ DIRECTORYWEB_CLAIM_NATIVE_MAP[ $f ] ] ) ? directoryweb_claim_label( DIRECTORYWEB_CLAIM_NATIVE_MAP[ $f ], DIRECTORYWEB_CLAIM_L[ DIRECTORYWEB_CLAIM_NATIVE_MAP[ $f ] ][0] ) : $f ) . '</td><td>' . esc_html( (string) $now ) . '</td><td>' . esc_html( (string) $v ) . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( function_exists( 'directoryweb_evidence_review_html' ) ) {
		echo '<h4>' . esc_html__( 'Files sent with the claim', 'directoryweb' ) . '</h4>' . directoryweb_evidence_review_html( (array) ( $c['evidence'] ?? array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
	}
	$moves = DIRECTORYWEB_CLAIM_TRANSITIONS[ $c['status'] ] ?? array();
	foreach ( $moves as $m ) {
		if ( 'withdrawn' === $m ) {
			continue; // the claimant withdraws; a reviewer approves or rejects
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=directoryweb_claim_decide&claim=' . (int) $c['id'] . '&to=' . $m ), 'directoryweb_claim_decide_' . $c['id'] . '_' . $m );
		echo '<a class="button' . ( 'approved' === $m ? ' button-primary' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( DIRECTORYWEB_CLAIM_MOVE_LABELS[ $m ] ?? ucfirst( $m ) ) . '</a> ';
	}
	if ( $c['history'] ) {
		echo '<h4>' . esc_html__( 'History', 'directoryweb' ) . '</h4><ul>';
		foreach ( $c['history'] as $h ) {
			echo '<li>' . esc_html( ( $h['at'] ?? '' ) . ' - ' . ( $h['event'] ?? '' ) . ' -> ' . ( $h['state'] ?? '' ) ) . '</li>';
		}
		echo '</ul>';
	}
}

add_action(
	'admin_post_directoryweb_claim_decide',
	function () {
		$id = absint( $_GET['claim'] ?? 0 );
		$to = sanitize_key( $_GET['to'] ?? '' );
		if ( ! current_user_can( DIRECTORYWEB_CAP ) || ! check_admin_referer( 'directoryweb_claim_decide_' . $id . '_' . $to ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			wp_die( 'Not allowed.', 403 );
		}
		if ( 'withdrawn' === $to ) {
			wp_die( 'Only the claimant can withdraw.', 400 );
		}
		$res = directoryweb_claim_transition( $id, $to, get_current_user_id() );
		if ( is_wp_error( $res ) ) {
			wp_die( esc_html( $res->get_error_message() ), (int) ( $res->get_error_data()['status'] ?? 400 ) );
		}
		wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
		exit;
	}
);

/* ---------- REST: POST directoryweb/v1/claims/<id>/transition ---------- */

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'directoryweb/v1',
			'/claims/(?P<id>\d+)/transition',
			array(
				'methods'             => 'POST',
				'permission_callback' => directoryweb_rest_can( DIRECTORYWEB_CAP ),
				'args'                => array(
					'to'     => array( 'required' => true, 'type' => 'string', 'enum' => array( 'approved', 'rejected', 'revoked', 'pending' ) ),
					'note'   => array( 'type' => 'string', 'default' => '' ),
					'fields' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				),
				'callback'            => function ( WP_REST_Request $r ) {
					$fields = $r->get_param( 'fields' );
					$res    = directoryweb_claim_transition( (int) $r['id'], (string) $r['to'], get_current_user_id(), sanitize_text_field( (string) $r['note'] ), is_array( $fields ) ? $fields : null );
					if ( is_wp_error( $res ) ) {
						return $res;
					}
					return rest_ensure_response( directoryweb_claim_get( (int) $r['id'] ) );
				},
			)
		);
	}
);

/* ---------- Emails (plain text, through wp_mail) ---------- */

/**
 * Whether claim emails go out: the site's "Emails from forms and claims" switch (option directoryweb_ff_send_email, off by
 * default), so a native claim obeys the same setting as the Fluent Forms claims. wp_mail() is used, so MailWeb (or
 * any SMTP plugin) carries the message when it is active; nothing here depends on MailWeb.
 *
 * @return bool
 */
function directoryweb_claim_mail_on(): bool {
	return (bool) apply_filters( 'directoryweb_claim_mail_enabled', '1' === (string) get_option( 'directoryweb_ff_send_email', '0' ) );
}

/**
 * Send one claim email. A header-safe subject, plain-text body, no tracking.
 *
 * @param string $to      Recipient.
 * @param string $subject Subject.
 * @param string $body    Body.
 * @return bool
 */
function directoryweb_claim_mail( string $to, string $subject, string $body, string $event = '', array $claim = array() ): bool {
	if ( ! directoryweb_claim_mail_on() || ! is_email( $to ) ) {
		return false;
	}
	$subject = trim( preg_replace( '/[\r\n]+/', ' ', wp_strip_all_tags( $subject ) ) );
	$msg     = array(
		'to'      => $to,
		'subject' => $subject,
		'body'    => $body,
	);
	// MailWeb (or any mailer) can take a message over: return false and nothing is sent here.
	if ( false === apply_filters( 'directoryweb_claim_mail', true, $event, $msg, $claim ) ) {
		return false;
	}
	return (bool) wp_mail( $to, $subject, $body );
}

/**
 * Where new-claim emails go: the Settings address (directoryweb_claim_notify_to), else the older
 * directoryweb_claim_notify option, else the site admin email. Filterable with directoryweb_claim_notify_to.
 *
 * @return string
 */
function directoryweb_claim_notify_address(): string {
	$to = (string) get_option( 'directoryweb_claim_notify_to', '' );
	if ( '' === $to || ! is_email( $to ) ) {
		$to = (string) get_option( 'directoryweb_claim_notify', '' );
	}
	if ( '' === $to || ! is_email( $to ) ) {
		$to = (string) get_option( 'admin_email' );
	}
	return (string) apply_filters( 'directoryweb_claim_notify_to', $to );
}

add_action(
	'directoryweb_claim_created',
	function ( $id, $listing ) {
		$c = directoryweb_claim_get( (int) $id );
		if ( ! $c ) {
			return;
		}
		$name  = (string) ( $c['person']['name'] ?? '' );
		$title = html_entity_decode( get_the_title( (int) $listing ), ENT_QUOTES, 'UTF-8' );
		directoryweb_claim_mail(
			(string) ( $c['person']['email'] ?? '' ),
			sprintf( 'We received your claim for %s', $title ),
			sprintf( "Hello %s,\n\nWe received your claim for \"%s\". Our team will review it and write to you with the result. Nothing on the listing changes until then.\n", $name, $title ),
			'received',
			$c
		);
		directoryweb_claim_mail(
			directoryweb_claim_notify_address(),
			sprintf( 'New listing claim: %s', $title ),
			sprintf( "%s (%s) claimed \"%s\".\n\nReview it: %s\n", $name, (string) ( $c['person']['email'] ?? '' ), $title, admin_url( 'post.php?post=' . (int) $id . '&action=edit' ) ),
			'created',
			$c
		);
	},
	10,
	2
);

add_action(
	'directoryweb_claim_transitioned',
	function ( $id, $from, $to ) {
		$words = array(
			'approved' => 'was approved. The changes you asked for are now on the listing and it is marked verified.',
			'rejected' => 'was not approved. Reply to this email if you think this is a mistake.',
			'revoked'  => 'is no longer approved. The listing is marked for re-verification.',
		);
		if ( ! isset( $words[ $to ] ) ) {
			return; // re-opening a claim is internal: the claimant is not told
		}
		$c = directoryweb_claim_get( (int) $id );
		if ( ! $c ) {
			return;
		}
		$title = html_entity_decode( get_the_title( (int) $c['listing'] ), ENT_QUOTES, 'UTF-8' );
		directoryweb_claim_mail(
			(string) ( $c['person']['email'] ?? '' ),
			sprintf( 'Your claim for %s', $title ),
			sprintf( "Hello %s,\n\nYour claim for \"%s\" %s\n", (string) ( $c['person']['name'] ?? '' ), $title, $words[ $to ] ),
			(string) $to,
			$c
		);
	},
	10,
	3
);

/* ---------- The /claim/ page (so "Claim this listing" links work on a standalone site) ---------- */

/**
 * The page the "Claim this listing" links point to (/claim/). Created once on activation, with the [directoryweb_claim_page]
 * shortcode, unless a page with the slug "claim" already exists (an existing page is never touched). Idempotent.
 *
 * @return int Page ID, 0 when it could not be made.
 */
function directoryweb_ensure_claim_page(): int {
	$saved = (int) get_option( 'directoryweb_claim_page', 0 );
	if ( $saved && 'page' === get_post_type( $saved ) && 'trash' !== get_post_status( $saved ) ) {
		return $saved;
	}
	$have = get_page_by_path( 'claim' );
	if ( $have ) {
		update_option( 'directoryweb_claim_page', (int) $have->ID, false );
		return (int) $have->ID;
	}
	$id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_name'    => 'claim',
			'post_title'   => __( 'Claim a listing', 'directoryweb' ),
			'post_content' => "<!-- wp:shortcode -->\n[directoryweb_claim_page]\n<!-- /wp:shortcode -->",
		),
		true
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	update_option( 'directoryweb_claim_page', (int) $id, false );
	return (int) $id;
}

/* ---------- Diagnostics: live claim state, for the standalone Settings page and the Kits shell ---------- */

/**
 * What the claim path is doing right now, read from the live settings and data (nothing cached, nothing assumed).
 * No claimant details: counts and configuration only.
 *
 * @return array{scope:string, sources:array<string,string>, mode:string, fluent_forms:bool, page_id:int, page_live:bool, page_url:string, mail_on:bool, notify_stored:string, notify_to:string, counts:array<string,int>, total:int, max_open_per_email:int, max_sends_per_hour:int}
 */
function directoryweb_claim_diagnostics(): array {
	global $wpdb;
	$counts = array_fill_keys( array_keys( DIRECTORYWEB_CLAIM_TRANSITIONS ), 0 );
	$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT m.meta_value AS status, COUNT(*) AS n FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status <> %s GROUP BY m.meta_value",
			'_dw_claim_status',
			'directoryweb_claim',
			'trash'
		)
	);
	foreach ( (array) $rows as $r ) {
		if ( isset( $counts[ $r->status ] ) ) {
			$counts[ $r->status ] = (int) $r->n;
		}
	}
	$page_id  = (int) get_option( 'directoryweb_claim_page', 0 );
	$page_live = $page_id && 'page' === get_post_type( $page_id ) && 'publish' === get_post_status( $page_id );
	$stored   = (string) get_option( 'directoryweb_claim_notify_to', '' );
	return array(
		'mode'               => directoryweb_claim_native_active() ? 'built-in' : 'fluent_forms',
		'fluent_forms'       => defined( 'FLUENTFORM' ),
		'page_id'            => $page_id,
		'page_live'          => (bool) $page_live,
		'page_url'           => $page_live ? (string) get_permalink( $page_id ) : '',
		'mail_on'            => '1' === (string) get_option( 'directoryweb_ff_send_email', '0' ),
		'notify_stored'      => $stored,
		'notify_to'          => '' !== $stored && is_email( $stored ) ? $stored : (string) get_option( 'admin_email' ),
		'counts'             => $counts,
		'total'              => array_sum( $counts ),
		'max_open_per_email' => DIRECTORYWEB_CLAIM_MAX_OPEN_PER_EMAIL,
		'max_sends_per_hour' => DIRECTORYWEB_CLAIM_MAX_SENDS_PER_HOUR,
		// Where each value comes from: 'option' (stored in WordPress options), 'default' (nothing stored, so the built-in default applies), 'code' (a constant).
		'sources'            => array(
			'page'   => 'option',
			'mail'   => false === get_option( 'directoryweb_ff_send_email', false ) ? 'default' : 'option',
			'notify' => '' !== $stored && is_email( $stored ) ? 'option' : 'default',
			'limits' => 'code',
		),
		'scope'              => 'built-in', // the counts are DirectoryWeb's own claims; form-provider submissions are not read
	);
}

/** The words for a value's source, for the diagnostics screens. */
function directoryweb_claim_source_label( string $source ): string {
	$labels = array(
		'option'  => __( 'Stored setting', 'directoryweb' ),
		'default' => __( 'Default (nothing stored)', 'directoryweb' ),
		'code'    => __( 'Fixed in code', 'directoryweb' ),
	);
	return $labels[ $source ] ?? $source;
}
