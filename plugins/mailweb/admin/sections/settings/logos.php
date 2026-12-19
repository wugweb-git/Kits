<?php
/**
 * Logos for the mail providers MailWeb names (the SMTP presets: Hostinger Mail, Google / Gmail, Microsoft 365 / Outlook,
 * SendGrid, Mailgun, Postmark, Amazon SES).
 *
 * Order of resolution (the mailweb_brand_icon filter in admin/components.php):
 *   1. a logo the owner chose in the Media Library (option mailweb_brand_logos: provider id => attachment id),
 *   2. the monogram chip.
 * No third-party logo is bundled. Nothing is fetched from anywhere: the owner picks a file from their own Media Library.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MAILWEB_LOGOS_OPTION = 'mailweb_brand_logos';

/** Provider id => attachment id. */
function mailweb_logo_ids(): array {
	$ids = array();
	foreach ( (array) get_option( MAILWEB_LOGOS_OPTION, array() ) as $k => $v ) {
		$k = sanitize_key( (string) $k );
		if ( '' !== $k && (int) $v > 0 ) {
			$ids[ $k ] = (int) $v;
		}
	}
	return $ids;
}

/**
 * The providers the Logos section lists: id => [ name, detail ]. A site adds or changes entries with the filter mailweb_logo_services.
 */
function mailweb_logo_services(): array {
	$list = array();
	foreach ( function_exists( 'mailweb_smtp_presets' ) ? mailweb_smtp_presets() : array() as $id => $p ) {
		if ( 'custom' !== $id && '' !== (string) ( $p['host'] ?? '' ) ) {
			/* translators: %s: SMTP server name. */
			$list[ $id ] = array( (string) $p['label'], sprintf( __( 'SMTP server %s', 'mailweb' ), (string) $p['host'] ) );
		}
	}
	$list['fluentcrm'] = array( 'FluentCRM', __( 'Contacts and newsletter lists', 'mailweb' ) );
	$out = array();
	foreach ( (array) apply_filters( 'mailweb_logo_services', $list ) as $id => $v ) {
		$id = sanitize_key( (string) $id );
		if ( '' !== $id && is_array( $v ) && isset( $v[0] ) ) {
			$out[ $id ] = array( (string) $v[0], (string) ( $v[1] ?? '' ) );
		}
	}
	return $out;
}

/** Where a provider's logo comes from now: 'library' or 'monogram'. */
function mailweb_logo_source( string $slug ): string {
	$ids = mailweb_logo_ids();
	return isset( $ids[ $slug ] ) && '' !== (string) wp_get_attachment_image_url( $ids[ $slug ], 'thumbnail' ) ? 'library' : 'monogram';
}

/**
 * Choose, Replace and Remove for one provider. They are plain buttons: assets/js/mailweb-logos.js opens the Media Library and posts the
 * choice, so they sit inside other forms without nesting one.
 *
 * @param string $slug Provider id.
 * @param string $name Display name.
 */
function mailweb_logo_controls( string $slug, string $name ): string {
	if ( ! current_user_can( 'manage_options' ) || '' === $slug ) {
		return '';
	}
	$has  = 'library' === mailweb_logo_source( $slug );
	$data = ' data-mailweb-logo="' . esc_attr( $slug ) . '" data-name="' . esc_attr( $name ) . '"';
	/* translators: %s: provider name. */
	$choose = sprintf( $has ? __( 'Replace logo of %s', 'mailweb' ) : __( 'Choose logo for %s', 'mailweb' ), $name );
	$out    = '<span class="mailweb-logo-controls">' . mailweb_btn( $has ? __( 'Replace logo', 'mailweb' ) : __( 'Choose logo', 'mailweb' ), 'image', array( 'size' => 'sm', 'attrs' => $data . ' data-act="choose" aria-label="' . esc_attr( $choose ) . '"' ) );
	if ( $has ) {
		/* translators: %s: provider name. */
		$out .= mailweb_btn( __( 'Remove logo', 'mailweb' ), 'trash', array( 'size' => 'sm', 'attrs' => $data . ' data-act="remove" aria-label="' . esc_attr( sprintf( __( 'Remove logo of %s', 'mailweb' ), $name ) ) . '"' ) );
	}
	return $out . '</span>';
}

add_action(
	'admin_enqueue_scripts',
	function () {
		$sub = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( $_GET['sub'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['page'] ) || 'mailweb-settings' !== sanitize_key( wp_unslash( $_GET['page'] ) ) || 'logos' !== $sub ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'mailweb-logos', plugins_url( 'assets/js/mailweb-logos.js', MAILWEB_FILE ), array( 'media-editor' ), MAILWEB_VERSION . '-ui3', array( 'in_footer' => true ) );
		wp_localize_script(
			'mailweb-logos',
			'mailwebLogos',
			array(
				'post'  => admin_url( 'admin-post.php' ),
				'nonce' => wp_create_nonce( 'mailweb_logo' ),
				'title' => __( 'Choose a logo', 'mailweb' ),
				'use'   => __( 'Use this logo', 'mailweb' ),
			)
		);
	}
);

/** The notice after a change (a result: it shows as a toast). */
function mailweb_logo_notice( string $code ): array {
	$m = array(
		'saved'   => array( 'success', __( 'Logo saved.', 'mailweb' ) ),
		'removed' => array( 'success', __( 'Logo removed. The letter shows instead.', 'mailweb' ) ),
		'bad'     => array( 'error', __( 'That file is not a PNG, SVG, JPEG, WebP or GIF image of yours.', 'mailweb' ) ),
	);
	return $m[ $code ] ?? array( '', '' );
}

add_action(
	'admin_notices',
	function () {
		if ( ! isset( $_GET['mailweb_logo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message only.
			return;
		}
		$n = mailweb_logo_notice( sanitize_key( wp_unslash( $_GET['mailweb_logo'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $n[0] ) {
			wp_admin_notice( esc_html( $n[1] ), array( 'type' => $n[0], 'attributes' => array( 'data-mailweb-toast' => $n[0] ) ) );
		}
	}
);

/** Is this attachment an image the owner may use as a logo? */
function mailweb_logo_attachment_ok( int $id ): bool {
	return $id > 0 && 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id )
		&& in_array( (string) get_post_mime_type( $id ), array( 'image/png', 'image/svg+xml', 'image/jpeg', 'image/webp', 'image/gif' ), true );
}

/** Save or remove one logo. */
function mailweb_logo_set( string $slug, int $attachment ): bool {
	$ids = mailweb_logo_ids();
	if ( 0 === $attachment ) {
		unset( $ids[ $slug ] );
	} elseif ( mailweb_logo_attachment_ok( $attachment ) && count( $ids ) < 200 ) {
		$ids[ $slug ] = $attachment;
	} else {
		return false;
	}
	update_option( MAILWEB_LOGOS_OPTION, $ids, false );
	return true;
}

add_action(
	'admin_post_mailweb_logo',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mailweb_logo' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
		}
		$slug = isset( $_POST['service'] ) ? sanitize_key( wp_unslash( $_POST['service'] ) ) : '';
		$act  = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$code = 'bad';
		if ( '' !== $slug && strlen( $slug ) <= 40 ) {
			if ( 'choose' === $act ) {
				$code = mailweb_logo_set( $slug, isset( $_POST['attachment'] ) ? absint( wp_unslash( $_POST['attachment'] ) ) : 0 ) ? 'saved' : 'bad';
			} elseif ( 'remove' === $act ) {
				$code = mailweb_logo_set( $slug, 0 ) ? 'removed' : 'bad';
			}
		}
		wp_safe_redirect( add_query_arg( 'mailweb_logo', $code, remove_query_arg( 'mailweb_logo', (string) wp_get_referer() ) ?: admin_url( 'admin.php?page=mailweb-settings' ) ) );
		exit;
	}
);

/* ---------- Settings → Logos ---------- */

add_action(
	'mailweb_settings_sections',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$rows  = '';
		$label = array(
			'library'  => array( 'success', __( 'Your logo', 'mailweb' ), 'image' ),
			'monogram' => array( 'neutral', __( 'Letter', 'mailweb' ), 'minus' ),
		);
		foreach ( mailweb_logo_services() as $slug => $s ) {
			$state = mailweb_logo_source( $slug );
			$rows .= mailweb_row( mailweb_brand_chip( $slug, $s[0] ), $s[0], $s[1], mailweb_pill( $label[ $state ][0], $label[ $state ][1], $label[ $state ][2], 'sm' ), mailweb_logo_controls( $slug, $s[0] ) );
		}
		echo mailweb_section( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			__( 'Logos', 'mailweb' ),
			'image',
			'<ul class="mailweb-rows">' . $rows . '</ul>',
			'mailweb-logos',
			__( 'Each provider shows the logo you choose from the Media Library. Without one it shows a letter in a square. Nothing is fetched from the internet.', 'mailweb' )
		);
	}
);
