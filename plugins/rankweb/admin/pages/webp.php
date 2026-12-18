<?php
/**
 * The Convert to WebP tab (admin.php?page=rankweb-webp): make WebP copies of the media library images, dry run by
 * default. Loaded by includes/modules/webp/webp-convert.php.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The tab's page: one form, dry run by default. */
function rankweb_page_webp(): void {
	echo '<p>' . esc_html__( 'Makes a .webp copy next to each JPEG and PNG in the media library. Originals are never changed. Turn on "Serve WebP copies of images" in Settings → Page speed to use them.', 'rankweb' ) . '</p>';
	if ( ! rankweb_webp_ready() ) {
		wp_admin_notice( esc_html__( 'This server cannot write WebP files.', 'rankweb' ), array( 'type' => 'warning' ) );
		return;
	}
	$sum = null;
	if ( 'POST' === ( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) && current_user_can( 'manage_options' ) && check_admin_referer( 'rankweb_webp' ) ) {
		$apply = ! empty( $_POST['apply'] );
		$sum   = array( 'dry' => ! $apply, 'updated' => 0, 'made' => 0, 'scanned' => 0 );
		$after = 0;
		$loops = 0;
		do {
			$r = rankweb_webp_run( $apply, $after );
			if ( ! empty( $r['error'] ) ) {
				$sum = $r;
				break;
			}
			foreach ( array( 'updated', 'made', 'scanned' ) as $k ) {
				$sum[ $k ] += (int) $r[ $k ];
			}
			$after = (int) $r['next'];
		} while ( $after > 0 && ++$loops < 40 ); // a long library is finished by running it again
	}
	if ( $sum ) {
		/* translators: 1: images that need copies, 2: files made, 3: images looked at. */
		$line = ! empty( $sum['error'] ) ? $sum['error'] : sprintf( __( '%1$d images need copies; %2$d files made; %3$d images looked at.', 'rankweb' ), $sum['updated'], $sum['made'], $sum['scanned'] );
		wp_admin_notice( esc_html( ( ! empty( $sum['dry'] ) ? __( 'Dry run, nothing was written. ', 'rankweb' ) : '' ) . $line ), array( 'type' => 'success' ) );
	}
	echo '<form method="post">';
	wp_nonce_field( 'rankweb_webp' );
	echo '<div class="rankweb-card">' . rankweb_field( '', __( 'Mode', 'rankweb' ), '<label class="rankweb-check"><input type="checkbox" name="apply" value="1"> ' . esc_html__( 'Write the copies (leave empty for a dry run)', 'rankweb' ) . '</label>' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="submit">' . rankweb_submit( __( 'Run', 'rankweb' ), 'play', 'primary' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
