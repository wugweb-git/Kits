<?php
/**
 * Deactivation: clear InsightWeb's scheduled events on this site. Every event whose hook name starts with 'insightweb'
 * is cleared, the single events a run chains as well as the daily and weekly ones. Nothing else is touched: data,
 * options, transients, keys and settings stay as they are. Reactivation books the events again on the next request
 * (the init hook in includes/core/sources.php and the jobs that book their own). On multisite a network-wide deactivation
 * clears every site (each site's cron array is its own); a deactivation of the current site alone clears that site only.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clear InsightWeb's scheduled events. A single-site deactivation, or one without the network flag, clears the current site
 * only. A network-wide deactivation clears every site of the network: each site's cron list is its own, so each is cleared
 * while it is the current site, 100 sites at a time (as the uninstall pass does).
 *
 * @param bool $network_wide Whether WordPress deactivated the plugin for the whole network.
 */
function insightweb_deactivate_cron( $network_wide = false ): void {
	if ( ! $network_wide || ! is_multisite() ) {
		insightweb_deactivate_cron_here();
		return;
	}
	$page = 0;
	do {
		$ids = array_map( 'intval', (array) get_sites( array( 'number' => 100, 'offset' => 100 * $page, 'fields' => 'ids', 'orderby' => 'id', 'order' => 'ASC' ) ) );
		foreach ( $ids as $insightweb_site ) {
			switch_to_blog( $insightweb_site );
			try {
				insightweb_deactivate_cron_here();
			} finally {
				restore_current_blog();
			}
		}
		++$page;
	} while ( 100 === count( $ids ) );
}

/**
 * Clear every InsightWeb scheduled event on the current site, with all its arguments. Other plugins' events are kept.
 */
function insightweb_deactivate_cron_here(): void {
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
