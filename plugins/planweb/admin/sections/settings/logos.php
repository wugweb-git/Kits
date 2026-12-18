<?php
/**
 * Logos for the channels (Site, X, LinkedIn ...), chosen from the Media Library.
 *
 * Order of resolution (the planweb_brand_icon filter in admin/components.php): (1) a logo the owner chose here (option
 * planweb_brand_logos: channel slug => attachment id), (2) the monogram. Nothing is fetched from any service.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PLANWEB_LOGOS_OPTION = 'planweb_brand_logos';

/** Channel slug => attachment id. */
function planweb_logo_ids(): array {
	$ids = array();
	foreach ( (array) get_option( PLANWEB_LOGOS_OPTION, array() ) as $k => $v ) {
		$k = sanitize_key( (string) $k );
		if ( '' !== $k && (int) $v > 0 ) {
			$ids[ $k ] = (int) $v;
		}
	}
	return $ids;
}

/** Where a channel's logo comes from now: 'library' or 'monogram'. */
function planweb_logo_source( string $slug ): string {
	$ids = planweb_logo_ids();
	return isset( $ids[ $slug ] ) && '' !== (string) wp_get_attachment_image_url( $ids[ $slug ], 'thumbnail' ) ? 'library' : 'monogram';
}

/** Is this attachment an image the owner may use as a logo? */
function planweb_logo_attachment_ok( int $id ): bool {
	return $id > 0 && 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id )
		&& in_array( (string) get_post_mime_type( $id ), array( 'image/png', 'image/svg+xml', 'image/jpeg', 'image/webp', 'image/gif' ), true );
}

/** Save (attachment > 0) or remove (0) one logo. */
function planweb_logo_set( string $slug, int $attachment ): bool {
	$ids = planweb_logo_ids();
	if ( 0 === $attachment ) {
		unset( $ids[ $slug ] );
	} elseif ( isset( PLANWEB_CHANNELS[ $slug ] ) && planweb_logo_attachment_ok( $attachment ) ) {
		$ids[ $slug ] = $attachment;
	} else {
		return false;
	}
	update_option( PLANWEB_LOGOS_OPTION, $ids, false );
	return true;
}

/**
 * Choose, Replace, Remove for one channel. Plain buttons: assets/js/planweb-logos.js opens the Media Library and posts the
 * choice, so they sit inside other forms without nesting one.
 *
 * @param string $slug Channel slug.
 * @param string $name Display name.
 */
function planweb_logo_controls( string $slug, string $name ): string {
	if ( ! current_user_can( 'manage_options' ) || '' === $slug ) {
		return '';
	}
	$has  = 'library' === planweb_logo_source( $slug );
	$data = ' data-planweb-logo="' . esc_attr( $slug ) . '"';
	/* translators: %s: channel name. */
	$choose = sprintf( $has ? __( 'Replace logo of %s', 'planweb' ) : __( 'Choose logo for %s', 'planweb' ), $name );
	$out    = '<span class="planweb-actions">' . planweb_btn( $has ? __( 'Replace logo', 'planweb' ) : __( 'Choose logo', 'planweb' ), 'image', array( 'size' => 'sm', 'aria_label' => $choose, 'attrs' => $data . ' data-act="choose"' ) );
	if ( $has ) {
		/* translators: %s: channel name. */
		$out .= planweb_btn( __( 'Remove logo', 'planweb' ), 'trash', array( 'size' => 'sm', 'aria_label' => sprintf( __( 'Remove logo of %s', 'planweb' ), $name ), 'attrs' => $data . ' data-act="remove"' ) );
	}
	return $out . '</span>';
}

add_action(
	'admin_enqueue_scripts',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! planweb_is_own_screen() ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'planweb-logos', plugins_url( 'assets/js/planweb-logos.js', PLANWEB_FILE ), array( 'media-editor' ), PLANWEB_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'planweb-logos',
			'planwebLogos',
			array(
				'post'  => admin_url( 'admin-post.php' ),
				'nonce' => wp_create_nonce( 'planweb_logo' ),
				'title' => __( 'Choose a logo', 'planweb' ),
				'use'   => __( 'Use this logo', 'planweb' ),
			)
		);
	}
);

/** The notice after a change. */
function planweb_logo_notice( string $code ): array {
	$m = array(
		'saved'   => array( 'success', __( 'Logo saved.', 'planweb' ) ),
		'removed' => array( 'success', __( 'Logo removed. The letter shows instead.', 'planweb' ) ),
		'bad'     => array( 'error', __( 'That file is not a PNG, SVG, JPEG, WebP or GIF image of yours.', 'planweb' ) ),
	);
	return $m[ $code ] ?? array( '', '' );
}

add_action(
	'admin_notices',
	function () {
		if ( ! isset( $_GET['planweb_logo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message only.
			return;
		}
		$n = planweb_logo_notice( sanitize_key( wp_unslash( $_GET['planweb_logo'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $n[0] ) {
			wp_admin_notice( esc_html( $n[1] ), array( 'type' => $n[0] ) );
		}
	}
);

add_action(
	'admin_post_planweb_logo',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'planweb_logo' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'planweb' ), 403 );
		}
		$slug = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';
		$act  = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$code = 'bad';
		if ( isset( PLANWEB_CHANNELS[ $slug ] ) ) {
			if ( 'choose' === $act ) {
				$code = planweb_logo_set( $slug, isset( $_POST['attachment'] ) ? absint( wp_unslash( $_POST['attachment'] ) ) : 0 ) ? 'saved' : 'bad';
			} elseif ( 'remove' === $act ) {
				$code = planweb_logo_set( $slug, 0 ) ? 'removed' : 'bad';
			}
		}
		$back = remove_query_arg( 'planweb_logo', (string) wp_get_referer() );
		wp_safe_redirect( add_query_arg( 'planweb_logo', $code, '' !== $back ? $back : admin_url( 'admin.php?page=planweb&tab=settings' ) ) );
		exit;
	}
);

/** Settings: the Channel logos section. */
function planweb_section_settings_logos(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo planweb_h( 2, __( 'Channel logos', 'planweb' ), 'image', 'planweb-logos' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="planweb-help">' . esc_html__( 'Each channel shows the logo you choose from the Media Library. Without one it shows a letter in a circle. Nothing is fetched from any service.', 'planweb' ) . '</p>';
	echo '<table class="widefat striped planweb-logo-table"><thead><tr><th scope="col">' . esc_html__( 'Channel', 'planweb' ) . '</th><th scope="col">' . esc_html__( 'Logo', 'planweb' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'planweb' ) . '</th></tr></thead><tbody>';
	foreach ( PLANWEB_CHANNELS as $slug => $label ) {
		$has = 'library' === planweb_logo_source( $slug );
		echo '<tr><td>' . planweb_brand_chip( $slug, $label ) . ' ' . esc_html( $label ) . '</td><td>' . ( $has ? planweb_pill( 'success', __( 'Your logo', 'planweb' ), 'image', 'sm' ) : planweb_pill( 'neutral', __( 'Letter', 'planweb' ), 'minus', 'sm' ) ) . '</td><td>' . planweb_logo_controls( $slug, $label ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</tbody></table>';
}
