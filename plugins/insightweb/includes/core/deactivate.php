<?php
/**
 * Deactivation: clear InsightWeb's scheduled events on this site. Every event whose hook name starts with 'insightweb'
 * is cleared, the single events a run chains as well as the daily and weekly ones. Nothing else is touched: data,
 * options, transients, keys and settings stay as they are. Reactivation books the events again on the next request
 * (the init hook in includes/core/sources.php and the jobs that book their own). On multisite this is the current site
 * only, since the cron array is per site.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clear every InsightWeb scheduled event on this site, with all its arguments. Other plugins' events are kept.
 */
function insightweb_deactivate_cron(): void {
	if ( ! function_exists( '_get_cron_array' ) || ! function_exists( 'wp_unschedule_hook' ) ) {
		return;
	}
	$names = array();
	foreach ( (array) _get_cron_array() as $hooks ) {
		if ( ! is_array( $hooks ) ) {
			continue;
		}
		foreach ( array_keys( $hooks ) as $hook ) {
			if ( 0 === strpos( (string) $hook, 'insightweb' ) ) {
				$names[ (string) $hook ] = true;
			}
		}
	}
	foreach ( array_keys( $names ) as $hook ) {
		wp_unschedule_hook( $hook );
	}
}
