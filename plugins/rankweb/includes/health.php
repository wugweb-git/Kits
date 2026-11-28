<?php
/**
 * Sitemap and llms.txt watchdog (14 Oct 2026: both answered 404 until rewrite rules were flushed).
 *
 * Hourly (event rankweb_seo_endpoints_watchdog): Rank Math's rewrite rules for /sitemap_index.xml, /llms.txt and, while the
 * Directory sitemap module is on, /directory-sitemap.xml must be in the stored rules, and a request from the site to
 * each must answer 200. If either fails, rewrite rules are flushed once
 * and both are checked again. If they still fail, the admin email gets a message and the dashboard shows a notice.
 * One email per 12 hours for the same failing addresses; a newly failing address is emailed at once.
 * The event is scheduled from admin; while this module is switched off it is unscheduled (rankweb.php).
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Address => rewrite-rule key Rank Math adds for it. */
function rankweb_seo_watched_endpoints() {
	$out = array();
	if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) { // /sitemap_index.xml and its rule are Rank Math's: nothing to watch without it
		$out['/sitemap_index.xml'] = 'sitemap_index\.xml$';
	}
	// llms.txt is Rank Math's module: watch it only when that module is switched on (a site that never used it has no such file).
	$rm_modules = (array) get_option( 'rank_math_modules', array() );
	if ( array_intersect( array( 'llms', 'llms-txt', 'llms_txt' ), $rm_modules ) ) {
		$out['/llms.txt'] = '^llms\.txt$';
	}
	if ( rankweb_seo_module_on( 'sitemap' ) && '' !== rankweb_type( 'listing' ) && post_type_exists( rankweb_type( 'listing' ) ) && function_exists( 'rankweb_sitemap_directory_urls' ) && rankweb_sitemap_directory_urls() ) { // no directory, or no place with a listing yet: nothing to list, so Rank Math rightly answers 404
		$out['/directory-sitemap.xml'] = '([^/]+?)-sitemap([0-9]+)?\.xml$'; // Rank Math's rule for every {type}-sitemap.xml
	}
	return $out;
}

/**
 * What is wrong right now, as address => sentence (empty when all is well).
 *
 * @return array<string,string>
 */
function rankweb_seo_endpoint_problems() {
	$rules = (array) get_option( 'rewrite_rules', array() );
	$out   = array();
	foreach ( rankweb_seo_watched_endpoints() as $path => $rule ) {
		if ( ! isset( $rules[ $rule ] ) ) {
			$out[ $path ] = sprintf( '%s: its rewrite rule is missing.', $path );
			continue;
		}
		$res = wp_remote_get(
			add_query_arg( 'rankweb_check', time(), home_url( $path ) ), // past page caches
			array( 'timeout' => 20, 'redirection' => 0, 'sslverify' => false, 'headers' => array( 'Cache-Control' => 'no-cache' ) )
		);
		if ( is_wp_error( $res ) ) {
			continue; // the site cannot reach itself; the rule check above stands
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			$out[ $path ] = sprintf( '%s answers %d.', $path, $code );
		}
	}
	return $out;
}

/** Hourly check: flush rewrite rules once on a failure, then email and keep a notice if it still fails. */
function rankweb_seo_endpoints_watchdog() {
	$problems = rankweb_seo_endpoint_problems();
	$flushed  = false;
	if ( $problems ) {
		flush_rewrite_rules( false );
		$flushed  = true;
		$problems = rankweb_seo_endpoint_problems();
	}
	update_option( 'rankweb_seo_endpoints_last', array( 'at' => time(), 'flushed' => $flushed, 'problems' => $problems ), false );
	if ( ! $problems ) {
		delete_transient( 'rankweb_seo_endpoints_mailed' );
		return;
	}
	$sent = (string) get_transient( 'rankweb_seo_endpoints_mailed' );
	if ( $sent && ! array_diff( array_keys( $problems ), explode( ',', $sent ) ) ) {
		return; // the same addresses were emailed in the last 12 hours
	}
	$body = get_bloginfo( 'name' ) . ": search engine files are not answering, even after rewrite rules were flushed:\n\n- " . implode( "\n- ", $problems ) . "\n\nCheck: " . home_url( '/sitemap_index.xml' ) . "\n       " . home_url( '/llms.txt' ) . "\nSettings → Permalinks → Save also flushes the rules.\n";
	if ( wp_mail( get_option( 'admin_email' ), get_bloginfo( 'name' ) . ': ' . reset( $problems ), $body ) ) {
		set_transient( 'rankweb_seo_endpoints_mailed', implode( ',', array_keys( $problems ) ), 12 * HOUR_IN_SECONDS );
	}
}
add_action( 'rankweb_seo_endpoints_watchdog', 'rankweb_seo_endpoints_watchdog' );
add_action(
	'admin_init',
	function () {
		if ( ! wp_next_scheduled( 'rankweb_seo_endpoints_watchdog' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'rankweb_seo_endpoints_watchdog' );
		}
	}
);

add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Only where it belongs: RankWeb's own screens, the Dashboard and the Plugins list. Not above every other plugin's screen.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$sid    = $screen ? (string) $screen->id : '';
		if ( ! in_array( $sid, array( 'dashboard', 'plugins' ), true ) && false === strpos( $sid, 'rankweb' ) ) {
			return;
		}
		$last = (array) get_option( 'rankweb_seo_endpoints_last', array() );
		$problems = array_intersect_key( (array) ( $last['problems'] ?? array() ), rankweb_seo_watched_endpoints() ); // a saved result for an address no longer watched is dropped
		if ( ! $problems ) {
			return;
		}
		wp_admin_notice( '<strong>' . esc_html__( 'Sitemap or llms.txt is not answering.', 'rankweb' ) . '</strong> ' . esc_html( implode( ' ', $problems ) ) . ' ' . esc_html( sprintf( 'Checked %s.', wp_date( 'j M Y, g:i a', (int) $last['at'] ) ) ) . ' <a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Check Settings → Permalinks', 'rankweb' ) . '</a>', array( 'type' => 'error', 'dismissible' => true ) );
	}
);
