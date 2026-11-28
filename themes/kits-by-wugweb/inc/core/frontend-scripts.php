<?php
/**
 * Front-end scripts for the features Kits Core prints: share and copy link (share.php), forms with the ALTCHA spam
 * guard (forms.php, form-kit.php) and analytics events (analytics.php). They were part of the Kits theme's kit.js until
 * 18 Nov 2026; the theme keeps its own interactions (header, menu, motion, filters) there.
 *
 * Each loads only where it is used, deferred in the footer. share.js and forms.js are enqueued by the code that prints
 * their markup (kits_share_html, kits_follow_html, kits_form_open, kits_disclosure, kits_form_steps, the Fluent Forms
 * wrapper): a page without a share bar or a form loads neither. analytics.js loads on the front end only while
 * analytics is on for the request (a GTM container is placed, or Site Kit's GA4 tag is). window.kitShareCopy (share.js)
 * and window.kitsTrack (analytics.js) stay the names other scripts call; callers check for them first.
 *
 * @package kits-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kits Core's front-end scripts: handle => file in assets/js/.
 *
 * @return array<string,string>
 */
function kits_core_frontend_scripts(): array {
	return array(
		'kits-core-share'     => 'share.js',
		'kits-core-forms'     => 'forms.js',
		'kits-core-analytics' => 'analytics.js',
	);
}

/**
 * Enqueues one of Kits Core's front-end scripts (deferred, in the footer). Safe to call from a render path as often as
 * the markup is printed: WordPress prints a handle once.
 *
 * @param string $handle One of kits_core_frontend_scripts().
 */
function kits_core_use_script( string $handle ): void {
	$files = kits_core_frontend_scripts();
	if ( ! isset( $files[ $handle ] ) ) {
		return;
	}
	$path = KITS_CORE_DIR . 'assets/js/' . $files[ $handle ];
	if ( ! is_readable( $path ) ) {
		return;
	}
	wp_enqueue_script(
		$handle,
		plugins_url( 'assets/js/' . $files[ $handle ], KITS_CORE_DIR . 'kits-core.php' ),
		array(),
		(string) filemtime( $path ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}

/**
 * Whether analytics is on for this request: a GTM container is placed (the site's own or Site Kit's, analytics.php) or
 * Site Kit places GA4 directly (window.kitsPage.gtag). Off in the admin and for logged-in staff, who are never counted.
 * The kits_core_analytics_script filter lets a site force it on or off.
 *
 * @return bool
 */
function kits_core_analytics_on(): bool {
	$on = false;
	if ( ! is_admin() && function_exists( 'kits_gtm_container' ) ) {
		$ga = (array) get_option( 'googlesitekit_analytics-4_settings', array() );
		$on = '' !== kits_gtm_container() || ( ! empty( $ga['useSnippet'] ) && ! get_option( 'kits_ga4_via_gtm' ) && ! kits_analytics_skip_user() );
	}
	return (bool) apply_filters( 'kits_core_analytics_script', $on );
}

/** Enqueues analytics.js when analytics is on. */
function kits_core_enqueue_analytics_script() {
	if ( kits_core_analytics_on() ) {
		kits_core_use_script( 'kits-core-analytics' );
	}
}
add_action( 'wp_enqueue_scripts', 'kits_core_enqueue_analytics_script', 14 );
