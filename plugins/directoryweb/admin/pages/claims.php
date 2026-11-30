<?php
/**
 * The Claims screen: its menu item (under Fluent Forms when active, else under DirectoryWeb), the list, one claim's
 * review field by field, and the Approve / Reject handler (moved from claims-review.php, 30 Nov 2026).
 * The claim data it reads is in includes/claims/review.php.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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
		return; // The Claims list (admin/pages/setup.php).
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
