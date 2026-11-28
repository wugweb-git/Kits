<?php
/**
 * Directory enrichment in WP Admin:
 * - Sourcing → Enrichment review (Directory → Enrichment review until 25 Oct 2026): its menu item and the filter its
 *   lists use (sourceweb_enrich_where()); the screen is sourceweb-screens.php.
 * - The Directory enrichment settings (each source on or off, the live Google block's key and monthly cap): their
 *   options and checks; they are set on SourceWeb → Settings.
 * - On each listing: the source icon and name beside every field the worker set (hover: the page and the date).
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SOURCEWEB_ENRICH_CAP = SOURCEWEB_CAP; // manage_sourceweb (sourceweb-caps.php); was edit_others_posts, which still opens it

/* ---------- Source icons ---------- */

/** Register the sources' hosts once in the publisher registry, so the favicon job fetches each icon once. */
function sourceweb_enrich_register_hosts() {
	if ( ! function_exists( 'sourceweb_publishers' ) || get_option( 'sourceweb_enrich_hosts' ) === '1' ) {
		return;
	}
	$pubs = sourceweb_publishers();
	foreach ( sourceweb_enrich_sources() as $k => $s ) {
		$h = $s[1];
		if ( $h && ! isset( $pubs[ $h ] ) ) {
			$pubs[ $h ] = array( 'status' => 'neutral', 'name' => $s[0], 'count' => 1, 'first' => wp_date( 'Y-m-d' ), 'last' => wp_date( 'Y-m-d' ), 'kind' => 'directory-source' );
		}
	}
	foreach ( array( 'facebook.com' => 'Facebook' ) as $h => $n ) {
		if ( ! isset( $pubs[ $h ] ) ) {
			$pubs[ $h ] = array( 'status' => 'neutral', 'name' => $n, 'count' => 1, 'first' => wp_date( 'Y-m-d' ), 'last' => wp_date( 'Y-m-d' ), 'kind' => 'directory-source' );
		}
	}
	update_option( SOURCEWEB_PUB_OPTION, $pubs, false );
	update_option( 'sourceweb_enrich_hosts', '1', false );
}
add_action( 'admin_init', 'sourceweb_enrich_register_hosts' );

/**
 * A source's icon: its site's favicon from the Media Library (fetched once per host), the organisation's logo for its
 * own site and claim, else its first letter.
 *
 * @param array $src {key, name, url}.
 * @param int   $lid Listing ID.
 * @return string
 */
function sourceweb_enrich_icon( $src, $lid = 0 ) {
	$key  = (string) ( $src['key'] ?? '' );
	$host = sourceweb_enrich_sources()[ $key ][1] ?? '';
	if ( 'social' === $key && false !== strpos( (string) ( $src['url'] ?? '' ), 'facebook.com' ) ) {
		$host = 'facebook.com';
	}
	$url = $host && function_exists( 'sourceweb_favicon_url' ) ? sourceweb_favicon_url( $host ) : '';
	if ( ! $url && in_array( $key, array( 'website', 'claim' ), true ) && $lid && has_post_thumbnail( $lid ) ) {
		$url = (string) get_the_post_thumbnail_url( $lid, 'thumbnail' );
	}
	$name = (string) ( $src['name'] ?? $key );
	return $url
		? '<img class="kit-src-icon sourceweb-src-icon" src="' . esc_url( $url ) . '" alt="" width="16" height="16" loading="lazy" decoding="async">'
		: '<span class="kit-src-icon kit-src-icon--letter sourceweb-src-icon sourceweb-src-icon--letter" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span>';
}

/** Icon + name of each source, linked to the exact page, with the date on hover. */
function sourceweb_enrich_sources_html( $sources, $lid = 0 ) {
	$out = array();
	foreach ( (array) $sources as $s ) {
		$when  = ! empty( $s['fetched_at'] ) ? wp_date( 'j M Y, g:i a', strtotime( $s['fetched_at'] ) ) . ' ' . sourceweb_market()['tz_label'] : '';
		$title = trim( ( $s['url'] ?? '' ) . ( $when ? ' · ' . $when : '' ), ' ·' );
		$inner = sourceweb_enrich_icon( $s, $lid ) . ' <span>' . esc_html( $s['name'] ?? '' ) . '</span>';
		$out[] = ! empty( $s['url'] )
			? '<a class="sourceweb-enrich-src" href="' . esc_url( $s['url'] ) . '" target="_blank" rel="noopener nofollow" title="' . esc_attr( $title ) . '">' . $inner . '</a>'
			: '<span class="sourceweb-enrich-src" title="' . esc_attr( $title ) . '">' . $inner . '</span>';
	}
	return implode( ' ', $out );
}

add_action(
	'admin_enqueue_scripts',
	function () {
		wp_register_style( 'sourceweb-enrich-src', false, array(), SOURCEWEB_VERSION );
		wp_enqueue_style( 'sourceweb-enrich-src' );
		wp_add_inline_style( 'sourceweb-enrich-src', '.sourceweb-enrich-src{display:inline-flex;align-items:center;gap:4px;margin-right:8px;text-decoration:none;white-space:nowrap}.sourceweb-enrich-src img,.sourceweb-enrich-src .sourceweb-src-icon--letter{width:16px;height:16px;border-radius:3px}.sourceweb-src-icon--letter{display:inline-grid;place-items:center;background:#dcdcde;font-size:10px;font-weight:600}.sourceweb-enrich-prov{margin:4px 0 0;font-size:12px;color:#50575e}' );
	}
);

/* ---------- Beside each field on the listing ---------- */

/** Meta key => enrichment field. */
function sourceweb_enrich_meta_fields() {
	$out = array();
	foreach ( sourceweb_enrich_fields_all() as $f => $def ) {
		$key         = array( 'phones' => 'directoryweb_phones', 'hours' => 'directoryweb_opening_hours', 'photos' => 'directoryweb_gallery' )[ $def[1] ] ?? $def[1];
		$out[ $key ] = $out[ $key ] ?? $f;
	}
	return $out;
}

/** "Source: icon name" line for one field of the listing being edited. */
function sourceweb_enrich_prov_line( $lid, $field ) {
	$p = sourceweb_enrich_provenance( $lid, $field );
	if ( ! $p ) {
		return '';
	}
	return '<p class="sourceweb-enrich-prov">Source: ' . sourceweb_enrich_sources_html( $p['sources'], $lid ) . ' <span class="sourceweb-enrich-conf sourceweb-enrich-conf--' . esc_attr( $p['confidence'] ) . '">' . esc_html( $p['confidence'] ) . '</span> · ' . esc_html( 'approved' === $p['status'] ? 'approved' : 'applied automatically' ) . '</p>';
}

// SCF fields (the listing groups): the line under the field.
add_action(
	'acf/render_field',
	function ( $field ) {
		global $post;
		if ( ! $post || ! sourceweb_is_type( $post->post_type, 'listing' ) ) {
			return;
		}
		$map = sourceweb_enrich_meta_fields();
		$f   = $map[ $field['name'] ?? '' ] ?? '';
		if ( $f ) {
			echo sourceweb_enrich_prov_line( $post->ID, $f ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
);

// Every field the worker set, with its source, in one place (also covers the short bio, logo, services): a message
// field at the end of SCF's "Claimed and sources" group.
add_action(
	'acf/render_field/key=field_aw_listing_msg_provenance',
	function () {
		$post = get_post();
		if ( $post && sourceweb_is_type( $post->post_type, 'listing' ) ) {
			sourceweb_enrich_prov_box( $post );
		}
	}
);

function sourceweb_enrich_prov_box( $post ) {
	$rows = '';
	foreach ( sourceweb_enrich_fields_all() as $f => $def ) {
		$p = sourceweb_enrich_provenance( $post->ID, $f );
		if ( $p ) {
			$rows .= '<li><strong>' . esc_html( $def[0] ) . '</strong><br>' . sourceweb_enrich_sources_html( $p['sources'], $post->ID ) . '</li>';
		}
	}
	$flags = sourceweb_enrich_flags( $post->ID );
	$chk   = (string) get_post_meta( $post->ID, 'sourceweb_enrich_checked', true );
	echo $rows ? '<ul>' . $rows . '</ul>' : '<p>Nothing set by the enrichment worker yet.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	if ( $flags ) {
		echo '<p>' . esc_html( implode( ' · ', array_map( fn( $k ) => sourceweb_enrich_flag_label( $k ), array_keys( $flags ) ) ) ) . '</p>';
	}
	echo '<p class="description">' . ( $chk ? 'Last checked ' . esc_html( wp_date( 'j M Y', strtotime( $chk ) ) ) . '. ' : '' ) . '<a href="' . esc_url( admin_url( 'admin.php?page=sourceweb-enrich-review&listing=' . $post->ID . '&status=all' ) ) . '">Changes and proposals</a></p>';
	wp_nonce_field( 'sourceweb_enrich_identity', 'sourceweb_enrich_identity_nonce' );
	echo '<p><label><input type="checkbox" name="sourceweb_enrich_identity" value="1"' . checked( ! empty( $flags['identity'] ), true, false ) . '> Identity unresolved</label></p>';
	echo '<p class="description">Tick when it is not known which organisation this listing is: enrichment then proposes nothing for it.</p>';
}

// Save the Identity unresolved box (the date it was ticked is kept as its detail).
add_action(
	'save_post',
	function ( $id ) {
		if ( ! sourceweb_is_type( get_post_type( $id ), 'listing' ) || ! isset( $_POST['sourceweb_enrich_identity_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['sourceweb_enrich_identity_nonce'] ), 'sourceweb_enrich_identity' ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ) {
			return;
		}
		$on  = ! empty( $_POST['sourceweb_enrich_identity'] );
		$was = sourceweb_enrich_identity_unresolved( $id );
		if ( $on !== $was ) {
			sourceweb_enrich_flag( $id, 'identity', $on ? wp_date( 'Y-m-d' ) : false );
		}
	}
);

function sourceweb_enrich_flag_label( $k ) {
	return array( 'invite_claim' => 'Invite to claim', 'reported_closed' => 'Reported closed', 'duplicate' => 'Possible duplicate', 'identity' => 'Identity unresolved' )[ $k ] ?? $k;
}

/* ---------- Sourcing → Enrichment review ---------- */

add_action(
	'admin_menu',
	function () {
		$n = 0;
		if ( get_option( 'sourceweb_enrich_db' ) ) {
			global $wpdb;
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'pending'", sourceweb_enrich_table() ) ); // phpcs:ignore WordPress.DB
		}
		add_submenu_page( SOURCEWEB_SRC_MENU, 'Enrichment review', 'Enrichment review' . sourceweb_menu_count( (int) $n ), SOURCEWEB_ENRICH_CAP, 'sourceweb-enrich-review', 'sourceweb_enrich_review_page' );
	},
	11 // after To review (review-queue.php, 10)
);

/**
 * SQL filter from the request: status, source, confidence, state, field, flag, listing.
 *
 * @return array{0: string, 1: array}
 */
function sourceweb_enrich_where( $q ) {
	global $wpdb;
	$w    = array( '1=1' );
	$args = array();
	$st   = sanitize_key( $q['status'] ?? 'pending' );
	if ( 'applied' === $st ) {
		$w[] = "e.status IN ('auto-applied','approved')";
	} elseif ( 'all' !== $st ) {
		$w[]    = 'e.status = %s';
		$args[] = $st;
	}
	foreach ( array( 'confidence', 'field' ) as $k ) {
		if ( ! empty( $q[ $k ] ) ) {
			$w[]    = "e.{$k} = %s";
			$args[] = sanitize_key( $q[ $k ] );
		}
	}
	if ( ! empty( $q['source'] ) ) {
		$w[]    = 'e.sources LIKE %s';
		$args[] = '%"key":"' . $wpdb->esc_like( sanitize_key( $q['source'] ) ) . '"%';
	}
	if ( ! empty( $q['listing'] ) ) {
		$w[]    = 'e.listing_id = %d';
		$args[] = absint( $q['listing'] );
	}
	if ( ! empty( $q['state'] ) ) {
		$w[]    = "e.listing_id IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'directoryweb_state_code' AND meta_value = %s)";
		$args[] = sanitize_text_field( $q['state'] );
	}
	if ( ! empty( $q['flag'] ) ) {
		$w[]    = "e.listing_id IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'sourceweb_enrich_flags' AND meta_value LIKE %s)";
		$args[] = '%"' . $wpdb->esc_like( sanitize_key( $q['flag'] ) ) . '"%';
	}
	if ( ! $args ) {
		$w[]    = '%d = %d';
		$args[] = 1;
		$args[] = 1;
	}
	return array( implode( ' AND ', $w ), $args );
}

/** Sourcing → Enrichment review: drawn by sourceweb-ui.php. */
function sourceweb_enrich_review_page() {
	if ( ! current_user_can( SOURCEWEB_ENRICH_CAP ) ) {
		return;
	}
	sourceweb_ui_page( 'enrichment' );
}

/* ---------- Directory enrichment settings: their options and checks (set on SourceWeb → Settings) ---------- */

add_action(
	'admin_init',
	function () {
		register_setting( 'sourceweb_sourcing_enrich', 'sourceweb_enrich_sources', array( 'type' => 'array', 'sanitize_callback' => 'sourceweb_enrich_sources_sanitize', 'show_in_rest' => false ) );
		register_setting( 'sourceweb_sourcing_enrich', 'sourceweb_enrich_google_key', array( 'type' => 'string', 'sanitize_callback' => 'sourceweb_enrich_google_key_sanitize', 'show_in_rest' => false ) );
		register_setting( 'sourceweb_sourcing_enrich', 'sourceweb_enrich_live_cap', array( 'type' => 'string', 'sanitize_callback' => fn( $v ) => (string) max( 0, (int) $v ) === (string) get_option( 'sourceweb_enrich_live_cap', '20' ) ? get_option( 'sourceweb_enrich_live_cap', '20' ) : (string) max( 0, (int) $v ), 'show_in_rest' => false ) );
	}
);

/** The sources' switches (posted with _sourceweb_tab enrich; logged); any other save passes through. */
function sourceweb_enrich_sources_sanitize( $value ) {
	if ( ! sourceweb_sourcing_settings_tab( $value, 'enrich' ) ) {
		return $value;
	}
	$old = sourceweb_enrich_sources_on();
	$new = array();
	foreach ( array_keys( sourceweb_enrich_sources() ) as $k ) {
		$new[ $k ] = ! empty( $value[ $k ] );
	}
	$changed = array();
	foreach ( $new as $k => $v ) {
		if ( $v !== $old[ $k ] ) {
			$changed[] = sourceweb_enrich_sources()[ $k ][0] . ( $v ? ' on' : ' off' );
		}
	}
	$key = trim( sanitize_text_field( wp_unslash( $_POST['sourceweb_enrich_google_key'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- options.php checked the group's nonce
	sourceweb_src_log( 'enrich', $changed ? implode( ', ', $changed ) : 'Directory enrichment saved' . ( '' !== $key ? ' (new Google key)' : '' ) );
	sourceweb_sourcing_settings_saved();
	return $changed ? $new : get_option( 'sourceweb_enrich_sources' ); // no change: stored as it is
}

/** An empty key field keeps the saved key (the field never shows it). */
function sourceweb_enrich_google_key_sanitize( $value ) {
	$value = trim( sanitize_text_field( (string) $value ) );
	return '' === $value ? get_option( 'sourceweb_enrich_google_key' ) : $value; // as stored (false when there is none: nothing is written)
}
