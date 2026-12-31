<?php
/**
 * The admin styles and scripts, loaded on InsightWeb's own screens only, and the body class that scopes them.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A file's cache-busting version: the plugin version plus the file's change time, so an edited stylesheet or script is never served from an old browser copy. */
function insightweb_asset_ver( string $rel ): string {
	$file = INSIGHTWEB_DIR . $rel;
	return ( defined( 'INSIGHTWEB_VERSION' ) ? INSIGHTWEB_VERSION : '1' ) . '-' . ( is_file( $file ) ? (string) filemtime( $file ) : '0' );
}

add_action(
	'admin_enqueue_scripts',
	function () {
		if ( isset( $_GET['page'] ) && defined( 'INSIGHTWEB_SI_SLUG' ) && INSIGHTWEB_SI_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
			wp_enqueue_style( 'insightweb-admin-native', plugins_url( 'assets/admin.css', INSIGHTWEB_DIR . 'insightweb.php' ), array(), insightweb_asset_ver( 'assets/admin.css' ) );
			wp_enqueue_style( 'insightweb-radix', plugins_url( 'assets/admin/insightweb-radix.css', INSIGHTWEB_DIR . 'insightweb.php' ), array( 'insightweb-admin-native' ), insightweb_asset_ver( 'assets/admin/insightweb-radix.css' ) );
			wp_enqueue_script( 'insightweb-radix', plugins_url( 'assets/admin/insightweb-radix.js', INSIGHTWEB_DIR . 'insightweb.php' ), array( 'react', 'react-dom', 'react-jsx-runtime' ), insightweb_asset_ver( 'assets/admin/insightweb-radix.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
			wp_enqueue_script( 'insightweb-ui', plugins_url( 'assets/js/insightweb-ui.js', INSIGHTWEB_DIR . 'insightweb.php' ), array( 'insightweb-radix' ), insightweb_asset_ver( 'assets/js/insightweb-ui.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
			wp_enqueue_script( 'insightweb-screen', plugins_url( 'assets/admin/insightweb-screen.js', INSIGHTWEB_DIR . 'insightweb.php' ), array( 'insightweb-ui' ), insightweb_asset_ver( 'assets/admin/insightweb-screen.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
			wp_add_inline_script( 'insightweb-screen', 'window.insightwebConfirm = ' . wp_json_encode( array( 'cancel' => __( 'Cancel', 'insightweb' ), 'confirm' => __( 'Confirm', 'insightweb' ) ) ) . ';', 'before' ); // the labels of the confirm dialog (assets/admin/insightweb-screen.js)
			if ( isset( $_GET['tab'] ) && 'recommendations' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a script choice only.
				wp_enqueue_script( 'insightweb-rec', plugins_url( 'assets/admin/insightweb-rec.js', INSIGHTWEB_DIR . 'insightweb.php' ), array(), insightweb_asset_ver( 'assets/admin/insightweb-rec.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
			}
		}
	}
);

/** Marks the plugin's own screens so the shared admin styles apply to them alone. */
add_filter(
	'admin_body_class',
	function ( $classes ) {
		if ( isset( $_GET['page'] ) && defined( 'INSIGHTWEB_SI_SLUG' ) && INSIGHTWEB_SI_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen
			$classes .= ' pw-ui';
		}
		return $classes;
	}
);
