<?php
/**
 * Uninstall RankWeb. By default it deletes nothing: settings, FAQ records, focus keywords and the scores it has stored
 * stay, so reinstalling finds everything as it was.
 *
 * Only when "Delete this plugin's data when it is deleted" is ticked (RankWeb → Settings → Modules, option
 * rankweb_seo_delete_data = 1) it deletes RankWeb's own data, and exactly this:
 *
 * Options:
 *   rankweb_seo_settings          (but when it holds InsightWeb's numbers, key 'search-insights', that key stays)
 *   rankweb_faq_off_types, rankweb_seo_keep_listings, rankweb_default_share_image, rankweb_seo_delete_data,
 *   rankweb_seo_endpoints_last, rankweb_seo_cache_gen, rankweb_seo_press_kw_1103, rankweb_seed_redirects_version, rankweb_sitemap_filtered,
 *   rankweb_html_sitemap_page, rankweb_faq_experiment, rankweb_brand_logos (the logos chosen in Settings; the media files stay),
 *   rankweb_conn_rankmath (the Rank Math connection switch),
 *   rankweb_health_log, rankweb_health_schema, rankweb_link_db, rankweb_link_index_version, rankweb_link_page_version, rankweb_link_index_built, rankweb_link_audit_state, rankweb_link_audit_summary, rankweb_link_audit_checks,
 *   rankweb_redirect_db, rankweb_redirect_active (RankWeb's own redirect list, see the tables below)
 * Transients (and their timeouts):
 *   rankweb_health, rankweb_faq_counts, rankweb_faq_index, rankweb_html_sitemap, rankweb_seed_redirects_wait, rankweb_sitemap_dir_pairs,
 *   and every transient named rankweb_seo_… (rankweb_seo_dir_data, rankweb_seo_category_counts, rankweb_seo_endpoints_mailed,
 *   rankweb_seo_advice_focus_index_v2, rankweb_seo_advice_median2_<type>, rankweb_seo_rendered_<id>, rankweb_seo_c_<hash>,
 *   rankweb_seo_categories_<type>, rankweb_seo_link_index, rankweb_seo_link_<id>)
 * Scheduled events (taken off on every uninstall, with the data kept or not):
 *   rankweb_seo_fill_daily, rankweb_seo_endpoints_watchdog, rankweb_seo_sitemap_daily, rankweb_faq_index_build, rankweb_health_build and
 *   rankweb_link_index_build (both with and without their 'now' argument)
 * Also removed: option rankweb_caps and rankweb_redirect_categories (the redirect labels; in the backup), the transients
 *   rankweb_image_sitemap, rankweb_font_fail_*, rankweb_schema_note_*, rankweb_faq_* , rankweb_silo_error_* and rankweb_link_audit_lock, the capability
 *   manage_rankweb on every role, the page cache folder wp-content/cache/rankweb/ and the local font folder
 *   wp-content/uploads/rankweb-fonts/ (both rebuilt from the site when a speed option is on; not in the backup).
 *   Kept: the .webp copies the WebP conversion made next to the media files (they are ordinary files in the media library).
 * Custom tables: {prefix}rankweb_link_keywords, {prefix}rankweb_links, {prefix}rankweb_link_audit, {prefix}rankweb_silos and {prefix}rankweb_silo_items (Internal links), {prefix}rankweb_redirects (RankWeb's own redirect list) and {prefix}rankweb_404_log (its 404 log), dropped; all are in the backup. Rank Math's tables are Rank Math's.
 *
 * Before deleting, writes a backup to wp-content/uploads/wugweb-backups/rankweb-uninstall-<YYYYmmdd-His>.jsonl.gz
 * (includes/core/uninstall-backup.php): a header line, then every option below with its value as stored, then every row of
 * every table below (transients are caches and are not kept).
 * rankweb_seo_settings is kept whole in the backup. If the backup cannot be written, nothing is deleted.
 *
 * The /sitemap/ page RankWeb made goes to the Trash (not deleted, so it can be restored) when it still holds only RankWeb's
 * sitemap shortcode, which shows as plain text once RankWeb is gone; a page the owner has changed stays.
 *
 * Never deleted: posts, pages (apart from the sitemap page above, which is trashed), terms, users, post or term meta (FAQ records, focus keywords, scores), Rank Math's data,
 * and any other plugin's options. The link keywords (post meta _rankweb_link_keywords) stay with the other post meta.
 *
 * @package rankweb
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Scheduled events go on every uninstall, with the data kept or not: a deleted plugin must leave no event that fires into nothing.
foreach ( array( 'rankweb_seo_fill_daily', 'rankweb_seo_endpoints_watchdog', 'rankweb_seo_sitemap_daily', 'rankweb_faq_index_build', 'rankweb_health_build', 'rankweb_link_index_build', 'rankweb_link_audit', 'rankweb_video_sync', 'rankweb_host_check', 'rankweb_indexnow_send', 'rankweb_seo_score_viewport_fetch' ) as $rankweb_seo_hook ) {
	wp_clear_scheduled_hook( $rankweb_seo_hook );
}
wp_clear_scheduled_hook( 'rankweb_health_build', array( 'now' ) );
wp_clear_scheduled_hook( 'rankweb_link_index_build', array( 'now' ) );
wp_clear_scheduled_hook( 'rankweb_link_audit', array( 'now' ) );
wp_clear_scheduled_hook( 'rankweb_link_audit', array( 'more' ) );

if ( ! get_option( 'rankweb_seo_delete_data', 0 ) ) {
	return; // The default: keep all data (the events above are already off).
}

$rankweb_seo_options = array( 'rankweb_faq_off_types', 'rankweb_seo_keep_listings', 'rankweb_default_share_image', 'rankweb_seo_endpoints_last', 'rankweb_seo_cache_gen', 'rankweb_seo_press_kw_1103', 'rankweb_seed_redirects_version', 'rankweb_sitemap_filtered', 'rankweb_html_sitemap_page', 'rankweb_faq_experiment', 'rankweb_health_log', 'rankweb_health_schema', 'rankweb_link_db', 'rankweb_link_index_version', 'rankweb_link_page_version', 'rankweb_link_index_built', 'rankweb_link_audit_db', 'rankweb_silo_db', 'rankweb_link_audit_state', 'rankweb_link_audit_summary', 'rankweb_link_audit_checks', 'rankweb_caps', 'rankweb_redirect_categories', 'rankweb_redirect_db', 'rankweb_redirect_active', 'rankweb_host_check', 'rankweb_indexnow_key', 'rankweb_indexnow_queue', 'rankweb_indexnow_last', 'rankweb_skills_own', 'rankweb_brand_logos', 'rankweb_conn_rankmath', 'rankweb_seo_delete_data' );

require_once __DIR__ . '/includes/core/uninstall-backup.php';
$rankweb_uninst_slug = file_exists( __DIR__ . '/rankweb.php' ) ? 'rankweb' : 'rankweb-seo-extras';
$rankweb_uninst_file = file_exists( __DIR__ . '/rankweb.php' ) ? __DIR__ . '/rankweb.php' : __DIR__ . '/rankweb-seo-extras.php';
if ( ! rankweb_seo_uninstall_backup( $rankweb_uninst_slug, $rankweb_uninst_file, array_merge( array( 'rankweb_seo_settings' ), $rankweb_seo_options ), array(), array( $GLOBALS['wpdb']->prefix . 'rankweb_link_keywords', $GLOBALS['wpdb']->prefix . 'rankweb_links', $GLOBALS['wpdb']->prefix . 'rankweb_link_audit', $GLOBALS['wpdb']->prefix . 'rankweb_silos', $GLOBALS['wpdb']->prefix . 'rankweb_silo_items', $GLOBALS['wpdb']->prefix . 'rankweb_redirects', $GLOBALS['wpdb']->prefix . 'rankweb_404_log' ) ) ) {
	return; // No backup, no delete (the reason is in the error log).
}

// The /sitemap/ page RankWeb made (includes/modules/sitemap/sitemap.php): trashed while it holds only RankWeb's shortcode.
$rankweb_sitemap_page = (int) get_option( 'rankweb_html_sitemap_page', 0 );
if ( $rankweb_sitemap_page > 0 && function_exists( 'get_post' ) ) {
	$rankweb_sitemap_post = get_post( $rankweb_sitemap_page );
	$rankweb_sitemap_body = $rankweb_sitemap_post ? trim( (string) preg_replace( '/<!--\s*\/?wp:shortcode\s*-->/', '', (string) $rankweb_sitemap_post->post_content ) ) : '';
	if ( $rankweb_sitemap_post && 'page' === $rankweb_sitemap_post->post_type && 'trash' !== $rankweb_sitemap_post->post_status && '[rankweb_html_sitemap]' === $rankweb_sitemap_body ) {
		wp_trash_post( $rankweb_sitemap_page );
	}
	unset( $rankweb_sitemap_post, $rankweb_sitemap_body );
}
unset( $rankweb_sitemap_page );

$rankweb_seo_settings = get_option( 'rankweb_seo_settings', array() );
if ( is_array( $rankweb_seo_settings ) && ! empty( $rankweb_seo_settings['search-insights'] ) ) {
	update_option( 'rankweb_seo_settings', array( 'search-insights' => $rankweb_seo_settings['search-insights'] ), true ); // InsightWeb's numbers stay
} else {
	delete_option( 'rankweb_seo_settings' );
}
unset( $rankweb_seo_settings );

foreach ( $rankweb_seo_options as $rankweb_seo_option ) {
	delete_option( $rankweb_seo_option );
}

foreach ( array( 'rankweb_health', 'rankweb_faq_counts', 'rankweb_faq_index', 'rankweb_html_sitemap', 'rankweb_html_sitemap_v2', 'rankweb_seed_redirects_wait', 'rankweb_sitemap_dir_pairs' ) as $rankweb_seo_transient ) {
	delete_transient( $rankweb_seo_transient );
}
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no API deletes transients by prefix.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_rankweb_seo_' ) . '%', $wpdb->esc_like( '_transient_timeout_rankweb_seo_' ) . '%' ) );
foreach ( array( 'rankweb_', 'rankweb_faq_', 'rankweb_silo_error_', 'rankweb_link_audit_lock' ) as $rankweb_seo_prefix ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no API deletes transients by prefix.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_' . $rankweb_seo_prefix ) . '%', $wpdb->esc_like( '_transient_timeout_' . $rankweb_seo_prefix ) . '%' ) );
}
unset( $rankweb_seo_prefix );

// The capability RankWeb added (includes/core/caps.php): taken off every role.
if ( function_exists( 'wp_roles' ) ) {
	foreach ( wp_roles()->role_objects as $rankweb_seo_role ) {
		if ( $rankweb_seo_role->has_cap( 'manage_rankweb' ) ) {
			$rankweb_seo_role->remove_cap( 'manage_rankweb' );
		}
	}
	unset( $rankweb_seo_role );
}

// Cache and font files (speed-pipeline.php): only RankWeb's own two folders, and only when they are where RankWeb puts them.
require_once ABSPATH . 'wp-admin/includes/file.php';
$rankweb_seo_upload  = wp_get_upload_dir();
$rankweb_seo_folders = array( trailingslashit( WP_CONTENT_DIR ) . 'cache/rankweb', trailingslashit( (string) $rankweb_seo_upload['basedir'] ) . 'rankweb-fonts' );
if ( WP_Filesystem() ) {
	global $wp_filesystem;
	foreach ( $rankweb_seo_folders as $rankweb_seo_folder ) {
		if ( 'rankweb' === basename( $rankweb_seo_folder ) || 'rankweb-fonts' === basename( $rankweb_seo_folder ) ) {
			if ( $wp_filesystem->is_dir( $rankweb_seo_folder ) ) {
				$wp_filesystem->delete( $rankweb_seo_folder, true );
			}
		}
	}
}
unset( $rankweb_seo_upload, $rankweb_seo_folders, $rankweb_seo_folder );

// Internal links' tables and RankWeb's own redirect list and 404 log (written to the backup above).
foreach ( array( 'rankweb_link_keywords', 'rankweb_links', 'rankweb_link_audit', 'rankweb_silos', 'rankweb_silo_items', 'rankweb_redirects', 'rankweb_404_log' ) as $rankweb_seo_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $rankweb_seo_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- RankWeb's own tables, on uninstall.
}
