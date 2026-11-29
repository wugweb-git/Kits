<?php
/**
 * Logos for sources and AI models.
 *
 * Order of resolution (the sourceweb_brand_icon filter in sourceweb-components.php):
 *   1. a logo the owner chose in the Media Library (option sourceweb_brand_logos: source host or model id => attachment id),
 *   2. the source's own icon the plugin keeps (favicon.php / source-icons.php), passed in by the screen,
 *   3. the monogram chip.
 *
 * Nothing is fetched from outside: a logo comes from the Media Library only, chosen by hand.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SOURCEWEB_LOGOS_OPTION = 'sourceweb_brand_logos';

/**
 * The key a logo is stored under: the host without "www." in lower case, or a model id (letters, digits, dot, dash, underscore).
 *
 * @param string $slug Source host or model id.
 */
function sourceweb_logo_slug( string $slug ): string {
	$slug = strtolower( trim( $slug ) );
	$slug = (string) preg_replace( '/^www\./', '', $slug );
	return substr( (string) preg_replace( '/[^a-z0-9._-]/', '', $slug ), 0, 80 );
}

/** Key => attachment id. */
function sourceweb_logo_ids(): array {
	$ids = array();
	foreach ( (array) get_option( SOURCEWEB_LOGOS_OPTION, array() ) as $k => $v ) {
		$k = sourceweb_logo_slug( (string) $k );
		if ( '' !== $k && (int) $v > 0 ) {
			$ids[ $k ] = (int) $v;
		}
	}
	return $ids;
}

/** Where a logo comes from now: 'library' (the owner's), or 'default' (the source's own icon or the monogram). */
function sourceweb_logo_source( string $slug ): string {
	$id = sourceweb_logo_ids()[ sourceweb_logo_slug( $slug ) ] ?? 0;
	return $id && '' !== (string) wp_get_attachment_image_url( (int) $id, 'thumbnail' ) ? 'library' : 'default';
}

/**
 * Choose, Replace and Remove for one source or model. They are plain buttons: assets/js/sourceweb-logos.js opens the Media
 * Library and posts the choice, so they sit inside other forms without nesting one.
 *
 * @param string $slug Source host or model id.
 * @param string $name Display name.
 */
function sourceweb_logo_controls( string $slug, string $name ): string {
	if ( ! current_user_can( 'manage_options' ) || '' === sourceweb_logo_slug( $slug ) ) {
		return '';
	}
	$has  = 'library' === sourceweb_logo_source( $slug );
	$data = ' data-sourceweb-logo="' . esc_attr( sourceweb_logo_slug( $slug ) ) . '" data-name="' . esc_attr( $name ) . '"';
	/* translators: %s: source or model name. */
	$choose = sprintf( $has ? __( 'Replace logo of %s', 'sourceweb' ) : __( 'Choose logo for %s', 'sourceweb' ), $name );
	$out    = '<span class="sourceweb-logo-controls">' . sourceweb_btn( $has ? __( 'Replace logo', 'sourceweb' ) : __( 'Choose logo', 'sourceweb' ), 'image', array( 'size' => 'sm', 'attrs' => $data . ' data-act="choose" aria-label="' . esc_attr( $choose ) . '"' ) );
	if ( $has ) {
		/* translators: %s: source or model name. */
		$out .= sourceweb_btn( __( 'Remove logo', 'sourceweb' ), 'trash', array( 'size' => 'sm', 'attrs' => $data . ' data-act="remove" aria-label="' . esc_attr( sprintf( __( 'Remove logo of %s', 'sourceweb' ), $name ) ) . '"' ) );
	}
	return $out . '</span>';
}

add_action(
	'admin_enqueue_scripts',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'sourceweb_is_own_screen' ) || ! sourceweb_is_own_screen() ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'sourceweb-logos', plugins_url( 'assets/js/sourceweb-logos.js', SOURCEWEB_FILE ), array( 'media-editor' ), SOURCEWEB_VERSION . '-logos1', array( 'in_footer' => true ) );
		wp_localize_script(
			'sourceweb-logos',
			'sourcewebLogos',
			array(
				'post'  => admin_url( 'admin-post.php' ),
				'nonce' => wp_create_nonce( 'sourceweb_logo' ),
				'title' => __( 'Choose a logo', 'sourceweb' ),
				'use'   => __( 'Use this logo', 'sourceweb' ),
			)
		);
	}
);

/** Is this attachment an image the owner may use as a logo? */
function sourceweb_logo_attachment_ok( int $id ): bool {
	return $id > 0 && 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id )
		&& in_array( (string) get_post_mime_type( $id ), array( 'image/png', 'image/jpeg', 'image/webp', 'image/gif' ), true );
}

/**
 * Save or remove one logo.
 *
 * @param string $slug       Source host or model id.
 * @param int    $attachment Attachment id; 0 removes the logo.
 */
function sourceweb_logo_set( string $slug, int $attachment ): bool {
	$slug = sourceweb_logo_slug( $slug );
	$ids  = sourceweb_logo_ids();
	if ( '' === $slug ) {
		return false;
	}
	if ( 0 === $attachment ) {
		unset( $ids[ $slug ] );
	} elseif ( sourceweb_logo_attachment_ok( $attachment ) && count( $ids ) < 300 ) {
		$ids[ $slug ] = $attachment;
	} else {
		return false;
	}
	update_option( SOURCEWEB_LOGOS_OPTION, $ids, false );
	return true;
}

add_action(
	'admin_post_sourceweb_logo',
	function () {
		if ( 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) {
			wp_die( esc_html__( 'This action needs a form post.', 'sourceweb' ), 405 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sourceweb' ), 403 );
		}
		check_admin_referer( 'sourceweb_logo' );
		$slug = isset( $_POST['service'] ) ? sourceweb_logo_slug( sanitize_text_field( wp_unslash( $_POST['service'] ) ) ) : '';
		$act  = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$ok   = false;
		$text = __( 'That file is not a PNG, JPEG, WebP or GIF image of yours.', 'sourceweb' );
		if ( '' !== $slug && 'choose' === $act ) {
			$ok   = sourceweb_logo_set( $slug, isset( $_POST['attachment'] ) ? absint( wp_unslash( $_POST['attachment'] ) ) : 0 );
			$text = $ok ? __( 'Logo saved.', 'sourceweb' ) : $text;
		} elseif ( '' !== $slug && 'remove' === $act ) {
			$ok   = sourceweb_logo_set( $slug, 0 );
			$text = $ok ? __( 'Logo removed. The source\'s own icon or the monogram shows instead.', 'sourceweb' ) : $text;
		}
		set_transient( 'sourceweb_scr_flash_' . get_current_user_id(), array( $ok ? 'success' : 'error', $text ), 60 );
		wp_safe_redirect( (string) wp_get_referer() ?: admin_url( 'admin.php?page=' . ( defined( 'SOURCEWEB_SRC_PAGE' ) ? SOURCEWEB_SRC_PAGE : 'sourceweb' ) ) );
		exit;
	}
);
