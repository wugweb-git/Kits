<?php
/**
 * The admin styles and scripts, loaded on RankWeb's own screens only, and the body class that scopes them.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** RankWeb's own screens: the shared admin styles load on them alone. */
function rankweb_is_own_screen(): bool {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen
	return '' !== $page && 0 === strpos( $page, 'rankweb' );
}

add_filter(
	'admin_body_class',
	function ( $classes ) {
		return rankweb_is_own_screen() ? $classes . ' pw-ui' : $classes;
	}
);

add_action(
	'admin_enqueue_scripts',
	function () {
		if ( rankweb_is_own_screen() ) {
			wp_enqueue_style( 'rankweb-admin-ui', plugins_url( 'assets/admin.css', RANKWEB_DIR . 'rankweb.php' ), array(), RANKWEB_VERSION . '-ui11' );
			wp_enqueue_script( 'rankweb-ui', plugins_url( 'assets/js/rankweb-ui.js', RANKWEB_DIR . 'rankweb.php' ), array(), RANKWEB_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
			// The navigation bar's drop-downs and Menu (admin/tab-nav.php); without it every tab is still a link.
			wp_enqueue_script( 'rankweb-nav', plugins_url( 'assets/admin/rankweb-nav.js', RANKWEB_DIR . 'rankweb.php' ), array(), RANKWEB_VERSION . '-nav2', array( 'in_footer' => true, 'strategy' => 'defer' ) );
			// The Transport "Copy from" picker: a Radix Select built from src/admin/transport-select.js into build/admin. Transport only; the
			// server's own <select> is the fallback without a script. React comes from WordPress's react and react-dom handles.
			if ( 'rankweb-transport' === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) && file_exists( RANKWEB_DIR . 'build/admin/transport-select.asset.php' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
				$asset = include RANKWEB_DIR . 'build/admin/transport-select.asset.php';
				wp_enqueue_script( 'rankweb-transport-select', plugins_url( 'build/admin/transport-select.js', RANKWEB_DIR . 'rankweb.php' ), $asset['dependencies'], $asset['version'], array( 'in_footer' => true, 'strategy' => 'defer' ) );
			}

			$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen
			$tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which group
			if ( 'rankweb-settings' === $page && 'share' === $tab && current_user_can( 'upload_files' ) ) { // the image settings' Media Library picker
				wp_enqueue_media();
				wp_enqueue_script( 'rankweb-media', plugins_url( 'assets/admin/rankweb-media.js', RANKWEB_DIR . 'rankweb.php' ), array(), RANKWEB_VERSION . '-media1', array( 'in_footer' => true ) );
				wp_localize_script(
					'rankweb-media',
					'rankwebMedia',
					array(
						'title' => __( 'Choose an image', 'rankweb' ),
						'use'   => __( 'Use this image', 'rankweb' ),
					)
				);
			}
		}
	}
);

/**
 * The first-visit tour for a RankWeb admin screen, or null when that screen has none. Admin only: nothing here runs on the front end.
 *
 * @return array|null Scope and steps (element, title, text), or null.
 */
function rankweb_tour_for_screen(): ?array {
	$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen
	$tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab
	$menu = '.rankweb-topnav';
	$tours = array(
		'rankweb'          => array(
			'scope' => 'dashboard',
			'steps' => array(
				array( 'element' => $menu, 'title' => __( 'Your menu', 'rankweb' ), 'text' => __( 'Every RankWeb screen is in this bar. The drop-downs group the tools by what they do.', 'rankweb' ) ),
				array( 'element' => '.rankweb-topnav__score', 'title' => __( 'Your SEO score', 'rankweb' ), 'text' => __( 'The ring shows your site score. Open it to see how the score is worked out.', 'rankweb' ) ),
			),
		),
		'rankweb-score'    => array(
			'scope' => 'score',
			'steps' => array(
				array( 'element' => $menu, 'title' => __( 'Where you are', 'rankweb' ), 'text' => __( 'This screen scores each page of your site and lists the checks behind every score.', 'rankweb' ) ),
				array( 'element' => 'h1', 'title' => __( 'Start with the lowest pages', 'rankweb' ), 'text' => __( 'The list at the bottom starts with the ten pages that most need work.', 'rankweb' ) ),
			),
		),
	);
	if ( 'rankweb-settings' === $page && 'modules' === $tab ) {
		return array(
			'scope' => 'modules',
			'steps' => array(
				array( 'element' => $menu, 'title' => __( 'Modules live here now', 'rankweb' ), 'text' => __( 'Turn RankWeb features on or off in Settings → Modules. The old Modules screen now opens here.', 'rankweb' ) ),
				array( 'element' => 'form', 'title' => __( 'Switch a module on or off', 'rankweb' ), 'text' => __( 'Each module says what it does. Save the page after you change one.', 'rankweb' ) ),
			),
		);
	}
	return $tours[ $page ] ?? null;
}

add_action(
	'admin_enqueue_scripts',
	function () {
		if ( ! rankweb_is_own_screen() ) {
			return;
		}
		$tour = rankweb_tour_for_screen();
		if ( null === $tour ) {
			return;
		}
		$dir = RANKWEB_DIR . 'assets/admin/vendor/driverjs/';
		$url = plugins_url( 'assets/admin/vendor/driverjs/', RANKWEB_DIR . 'rankweb.php' );
		if ( ! file_exists( $dir . 'driver.js.iife.js' ) ) {
			return;
		}
		wp_enqueue_style( 'rankweb-driverjs', $url . 'driver.css', array(), RANKWEB_VERSION );
		wp_enqueue_script( 'rankweb-driverjs', $url . 'driver.js.iife.js', array(), RANKWEB_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( 'rankweb-tour', plugins_url( 'assets/admin/guided-tour.js', RANKWEB_DIR . 'rankweb.php' ), array( 'rankweb-driverjs' ), RANKWEB_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'rankweb-tour',
			'rankwebTour',
			array_merge(
				$tour,
				array(
					'nextText'     => __( 'Next', 'rankweb' ),
					'prevText'     => __( 'Back', 'rankweb' ),
					'doneText'     => __( 'Done', 'rankweb' ),
					'progressText' => __( '{{current}} of {{total}}', 'rankweb' ),
				)
			)
		);
	},
	20
);
