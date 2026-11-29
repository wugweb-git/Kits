<?php
/**
 * The LiteSpeed crawler window. Kits Core's site operations (Check site, the CDN lifetimes, the 404 page, the workers
 * repository) were removed on 29 Nov 2026, and the filters this file added for them with them. Site configuration, not
 * code: this folder is the site's and never ships in a distributed theme. Loaded by site.php.
 *
 * @package kits-by-wugweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LiteSpeed cache warmer: only between 02:00 and 05:00 India time (owner, 17 Oct 2026). Outside that window its
 * scheduled run does nothing; the full sitemap is still warmed each week.
 */
function kits_site_litespeed_crawler_night_only() {
	if ( ! wp_doing_cron() ) {
		return;
	}
	$hour = (int) ( new DateTime( 'now', new DateTimeZone( 'Asia/Kolkata' ) ) )->format( 'G' );
	if ( $hour < 2 || $hour >= 5 ) {
		remove_all_actions( 'litespeed_task_crawler' );
	}
}
add_action( 'init', 'kits_site_litespeed_crawler_night_only', PHP_INT_MAX );
