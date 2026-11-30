<?php
/**
 * Logos for the services RankWeb names: Rank Math (the connection card) and the SEO plugins Transport copies from.
 *
 * Order of resolution (the rankweb_brand_icon filter in components.php):
 *   1. a logo the owner chose in the Media Library (option rankweb_brand_logos: service id => attachment id),
 *   2. the Rank Math icon file shipped in assets/admin/icons,
 *   3. a monogram chip.
 *
 * The picker only exists where RankWeb names a service. It makes no outside request: the owner chooses an image of their own in the
 * Media Library, and a click posts the choice to this site.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const RANKWEB_LOGOS_OPTION = 'rankweb_brand_logos';

/** Service id => attachment id. */
function rankweb_logo_ids(): array {
	$ids = array();
	foreach ( (array) get_option( RANKWEB_LOGOS_OPTION, array() ) as $k => $v ) {
		$k = sanitize_key( (string) $k );
		if ( '' !== $k && (int) $v > 0 ) {
			$ids[ $k ] = (int) $v;
		}
	}
	return $ids;
}

/**
 * The services RankWeb names: id => name. A site adds or changes entries with the filter rankweb_logo_services.
 */
function rankweb_logo_services(): array {
	$list = array(
		'rank-math' => 'Rank Math',
		'yoast'     => 'Yoast SEO',
		'aioseo'    => 'All in One SEO',
		'seopress'  => 'SEOPress',
		'tsf'       => 'The SEO Framework',
	);
	$out  = array();
	foreach ( (array) apply_filters( 'rankweb_logo_services', $list ) as $id => $name ) {
		$id = sanitize_key( (string) $id );
		if ( '' !== $id && is_string( $name ) && '' !== $name ) {
			$out[ $id ] = $name;
		}
	}
	return $out;
}

/** Where a service's logo comes from now: 'library', 'tile' or 'monogram'. */
function rankweb_logo_source( string $slug ): string {
	if ( isset( rankweb_logo_ids()[ $slug ] ) && '' !== (string) wp_get_attachment_image_url( rankweb_logo_ids()[ $slug ], 'thumbnail' ) ) {
		return 'library';
	}
	$file = rankweb_brand_files()[ $slug ] ?? '';
	return '' !== $file && file_exists( RANKWEB_DIR . 'assets/admin/icons/' . $file . '.svg' ) ? 'tile' : 'monogram';
}

/**
 * Choose, Replace and Remove for one service. Plain buttons: assets/admin/rankweb-logos.js opens the Media Library and posts the choice,
 * so they sit inside other forms without nesting one.
 *
 * @param string $slug Service id.
 * @param string $name Display name.
 * @return string HTML ('' for a user who may not manage options).
 */
function rankweb_logo_controls( string $slug, string $name ): string {
	if ( ! current_user_can( 'manage_options' ) || '' === $slug ) {
		return '';
	}
	$has  = 'library' === rankweb_logo_source( $slug );
	$data = ' data-rankweb-logo="' . esc_attr( $slug ) . '" data-name="' . esc_attr( $name ) . '"';
	/* translators: %s: service name. */
	$choose = sprintf( $has ? __( 'Replace logo of %s', 'rankweb' ) : __( 'Choose logo for %s', 'rankweb' ), $name );
	$out    = '<span class="rankweb-logo-controls">' . rankweb_btn( $has ? __( 'Replace logo', 'rankweb' ) : __( 'Choose logo', 'rankweb' ), 'image', array( 'size' => 'sm', 'attrs' => $data . ' data-act="choose" aria-label="' . esc_attr( $choose ) . '"' ) );
	if ( $has ) {
		/* translators: %s: service name. */
		$out .= rankweb_btn( __( 'Remove logo', 'rankweb' ), 'delete', array( 'size' => 'sm', 'attrs' => $data . ' data-act="remove" aria-label="' . esc_attr( sprintf( __( 'Remove logo of %s', 'rankweb' ), $name ) ) . '"' ) );
	}
	return $out . '</span>';
}

/**
 * A row of the Logos list: the service's chip, its name, where the logo comes from and the buttons.
 *
 * @param string $slug Service id.
 * @param string $name Display name.
 * @return string HTML of one li.
 */
function rankweb_logo_row( string $slug, string $name ): string {
	$state = rankweb_logo_source( $slug );
	$pill  = array(
		'library'  => rankweb_pill( 'success', __( 'Your logo', 'rankweb' ), 'image' ),
		'tile'     => rankweb_pill( 'neutral', __( 'Shipped icon', 'rankweb' ), 'image' ),
		'monogram' => rankweb_pill( 'neutral', __( 'Letter', 'rankweb' ), 'minus' ),
	)[ $state ];
	return rankweb_row( rankweb_brand_chip( $slug, $name ), $name, '', $pill, rankweb_logo_controls( $slug, $name ) );
}

add_action(
	'admin_enqueue_scripts',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'rankweb_is_own_screen' ) || ! rankweb_is_own_screen() ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'rankweb-logos', plugins_url( 'assets/admin/rankweb-logos.js', RANKWEB_DIR . 'rankweb.php' ), array( 'media-editor' ), RANKWEB_VERSION . '-logos1', array( 'in_footer' => true ) );
		wp_localize_script(
			'rankweb-logos',
			'rankwebLogos',
			array(
				'post'  => admin_url( 'admin-post.php' ),
				'nonce' => wp_create_nonce( 'rankweb_logo' ),
				'title' => __( 'Choose a logo', 'rankweb' ),
				'use'   => __( 'Use this logo', 'rankweb' ),
			)
		);
	}
);

/** The notice after a change. */
function rankweb_logo_notice( string $code ): array {
	$m = array(
		'saved'   => array( 'success', __( 'Logo saved.', 'rankweb' ) ),
		'removed' => array( 'success', __( 'Logo removed. The shipped icon or the letter shows instead.', 'rankweb' ) ),
		'bad'     => array( 'error', __( 'That file is not a PNG, SVG, JPEG, WebP or GIF image of yours.', 'rankweb' ) ),
	);
	return $m[ $code ] ?? array( '', '' );
}

add_action(
	'admin_notices',
	function () {
		if ( ! isset( $_GET['rankweb_logo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message only.
			return;
		}
		$n = rankweb_logo_notice( sanitize_key( wp_unslash( $_GET['rankweb_logo'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $n[0] ) {
			wp_admin_notice( esc_html( $n[1] ), array( 'type' => $n[0] ) );
		}
	}
);

/** Is this attachment an image the owner may use as a logo? */
function rankweb_logo_attachment_ok( int $id ): bool {
	return $id > 0 && 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id )
		&& in_array( (string) get_post_mime_type( $id ), array( 'image/png', 'image/svg+xml', 'image/jpeg', 'image/webp', 'image/gif' ), true );
}

/** Save or remove one logo. */
function rankweb_logo_set( string $slug, int $attachment ): bool {
	$ids = rankweb_logo_ids();
	if ( 0 === $attachment ) {
		unset( $ids[ $slug ] );
	} elseif ( rankweb_logo_attachment_ok( $attachment ) && count( $ids ) < 50 ) {
		$ids[ $slug ] = $attachment;
	} else {
		return false;
	}
	update_option( RANKWEB_LOGOS_OPTION, $ids, false );
	return true;
}

add_action(
	'admin_post_rankweb_logo',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'rankweb_logo' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'rankweb' ), 403 );
		}
		$slug = isset( $_POST['service'] ) ? sanitize_key( wp_unslash( $_POST['service'] ) ) : '';
		$act  = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$code = 'bad';
		if ( '' !== $slug && strlen( $slug ) <= 40 && isset( rankweb_logo_services()[ $slug ] ) ) {
			if ( 'choose' === $act ) {
				$code = rankweb_logo_set( $slug, isset( $_POST['attachment'] ) ? absint( wp_unslash( $_POST['attachment'] ) ) : 0 ) ? 'saved' : 'bad';
			} elseif ( 'remove' === $act ) {
				$code = rankweb_logo_set( $slug, 0 ) ? 'removed' : 'bad';
			}
		}
		wp_safe_redirect( add_query_arg( 'rankweb_logo', $code, remove_query_arg( 'rankweb_logo', (string) wp_get_referer() ) ?: admin_url( 'admin.php?page=rankweb-settings' ) ) );
		exit;
	}
);
