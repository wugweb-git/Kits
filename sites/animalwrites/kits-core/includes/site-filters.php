<?php
/**
 * Animal Writes site layer: the values Kits Core 1.4.0's generic features read through filters, so the live Animal Writes
 * site behaves as before. Each block names the Kits Core file that reads it.
 *
 * @package animalwrites-kits-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Forms (Kits Core includes/forms/fluentforms.php) ---------- */

// References read AW-12, AW-V-3, AW-C-4, AW-R-5 on this site.
add_filter( 'kits_ff_ref_prefixes', fn() => array( 'contact' => 'AW-', 'volunteer' => 'AW-V-', 'claim' => 'AW-C-', 'report' => 'AW-R-' ) );
// The private claim files are opened by whoever may edit volunteers.
add_filter( 'kits_ff_file_capability', fn() => 'edit_aw_volunteers' );
// A page with the volunteer block shows a form: Fluent Forms' stylesheets keep blocking there.
add_filter(
	'kits_page_has_form',
	fn( $has ) => $has || ( is_singular() && (bool) preg_match( '/wp:animal-writes\/volunteer/', (string) get_post_field( 'post_content', get_queried_object_id() ) ) )
);

/* ---------- Media groups (Kits Core includes/media-groups.php) ---------- */

add_filter(
	'kits_media_group_for',
	function ( $name, $title, $base, $mime, $parent_type ) {
		unset( $mime );
		if ( 'directoryweb_listing' === $parent_type ) {
			return 'Listing photo';
		}
		if ( 'aw_legal' === $parent_type ) {
			return 'Library document';
		}
		if ( 'aw_press' === $parent_type ) {
			return 'Press image';
		}
		if ( preg_match( '/^Animal Writes campaign photo/i', (string) $title ) || 0 === strpos( (string) $base, 'aw1-im' ) ) {
			return 'Campaign photo';
		}
		return $name;
	},
	10,
	5
);

/* ---------- Admin (Kits Core includes/admin-layer/, includes/admin-home.php) ---------- */

// The Overview's old address (admin.php?page=animal-writes) goes to Kits → Home.
add_filter( 'kits_admin_redirects', fn( $map ) => array_merge( (array) $map, array( 'animal-writes' => KITS_MENU ) ) );
// The map's source name for this site's own code, and the folders of its own plugins, on Help → Developer → Edit screens.
add_filter( 'kits_edit_screen_own_plugins', fn( $own ) => array_merge( array( 'Animal Writes core' ), (array) $own ) );
add_filter( 'kits_edit_screen_own_folders', fn( $own ) => array_merge( array( 'rankweb', 'aw-seo-extras', 'aw-sourcing' ), (array) $own ) ); // 'aw-seo-extras': RankWeb's old folder, still the one on production.
// The campaign letters Dashboard box keeps its card look.
add_action(
	'admin_head-index.php',
	function () {
		$css = (string) file_get_contents( ANIMALWRITES_KITS_CORE_SITE_DIR . 'assets/css/dashboard-letters.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		echo '<style id="aw-dashboard-letters">' . wp_strip_all_tags( $css ) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- our own file, tags stripped.
	}
);

/* ---------- Region and wording (Kits Core: nothing is set for a region unless the site's layer says so) ---------- */

// Time zone: dates, "today" on the timeline and are read in India time (Kits Core includes/primitives.php).
add_filter( 'kits_timezone', fn() => 'Asia/Kolkata' );

// Phones: +91, ten digits, saved as "+91 98765 43210" (Kits Core includes/form-kit.php, forms/fluentforms.php).
add_filter( 'kits_phone_country_code', fn() => '+91' );
add_filter(
	'kits_phone_settings',
	function ( $s, $context = 'form' ) {
		return array_merge(
			(array) $s,
			array(
				'pattern'        => 'fluentforms' === $context ? '/^[1-9]\d{9}$/' : '/^\d{10}$/', // the site's forms count any ten digits; Fluent Forms wants a first digit of 1 to 9.
				'group'          => 5,
				'example'        => '98765 43210',
				'message'        => 'Enter a 10-digit phone number, like 98765 43210',
				'message_mobile' => 'Enter 10 digits.',
				'message_number' => 'Enter a 10-digit number, like 9876543210.',
			)
		);
	},
	10,
	2
);

// PIN code (Kits Core includes/form-kit.php, forms.php, forms/fluentforms.php).
add_filter(
	'kits_postal_code_settings',
	fn( $s ) => array_merge(
		(array) $s,
		array(
			'label'       => 'PIN code',
			'placeholder' => '682011',
			'inputmode'   => 'numeric',
			'maxlength'   => 6,
			'pattern'     => '[1-9][0-9]{5}',
			'regex'       => '/^[1-9][0-9]{5}$/',
			'message'     => 'Enter a 6-digit PIN code, like 682011',
			'lookup'      => true, // aw.js fills State and District from the PIN.
		)
	)
);
// The Area field's example.
add_filter(
	'kits_field_dict',
	function ( $d ) {
		if ( isset( $d['area'] ) ) {
			$d['area']['placeholder'] = 'Edappally';
		}
		return $d;
	}
);

// Fluent Forms: the theme's icon for a social host in front of a box (aw_social_icon, theme site/content/pages.php) and the numbers a listing already has.
add_filter( 'kits_social_icon', fn( $icon, $prefix = '' ) => function_exists( 'aw_social_icon' ) ? (string) aw_social_icon( $prefix ) : $icon, 10, 2 );
add_filter(
	'kits_ff_known_phones',
	function ( $numbers, $listing_id = 0 ) {
		return function_exists( 'aw_listing_phones' ) ? array_column( (array) aw_listing_phones( (int) $listing_id ), 'number' ) : $numbers;
	},
	10,
	2
);
