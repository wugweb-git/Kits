<?php
/**
 * The change log through the real WordPress hooks (review of B4, 11 Dec 2026). Run with wp eval-file on a throwaway
 * install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/change-log-wp-test.php
 *
 * 1. One page edited 500 times in one request is one note row, with one label.
 * 2. A post dated 10 days back, published now, is not noted; a post published now is (the positive control).
 * 3. A plugin update (upgrader_process_complete with a real payload) adds to the site's count for the day.
 * 4. A theme switch is noted (switch_theme).
 * 5. A Rank Math title set by its meta key is noted as an SEO title change.
 * 6. A recommendation marked done reads its human label with the admin screens not loaded.
 * 7. Retention: insightweb_change_prune() removes an automatic note 91 days old, keeps one 89 days old, and keeps an
 *    owner note of the same age as the old one.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_action' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install with InsightWeb active.\n" );
	exit( 1 );
}

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

global $wpdb, $wp_rewrite;
// Pretty permalinks, so each post has its own path (on plain permalinks every post is '/', and their notes would share a key).
if ( '/%postname%/' !== get_option( 'permalink_structure' ) ) {
	$wp_rewrite->set_permalink_structure( '/%postname%/' );
	$wp_rewrite->flush_rules( false );
}
// WordPress's own upgrade callbacks (Language_Pack_Upgrader) run on upgrader_process_complete; they need the class loaded.
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
$ok( has_action( 'post_updated' ) && has_action( 'upgrader_process_complete' ) && has_action( 'switch_theme' ), 'the hooks are registered (InsightWeb is active)' );
if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
	$ok( false, 'the InsightWeb tables are ready (install the plugin first)' );
	echo "$fail failed\n";
	exit( 1 );
}

$o     = insightweb_si_table( 'obs' );
$today = insightweb_change_day( time() );
$tag   = 'cl-' . substr( md5( (string) microtime( true ) ), 0, 8 ); // unique slugs per run, so reruns do not collide

// Rows of one kind for one page (or the site, '') on one day; the note text is the first row's.
$notes = function ( string $kind, string $path, string $day ) use ( $wpdb, $o ) {
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT txt, value FROM %i WHERE src = 'note' AND metric = 'auto' AND period = 'note' AND d = %s AND kw_id = 0 AND page_key = %s", $o, $day, md5( $kind . '|' . $path ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $rows;
};

// 1. Five hundred edits of one page's title in one request: one row, one label.
insightweb_change_new_posts( true );
insightweb_change_seen( true );
$pid  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Title 0', 'post_name' => $tag . '-busy' ) );
$post = get_post( $pid );
$path = insightweb_change_post_path( $post );
insightweb_change_new_posts( true );
insightweb_change_seen( true );
for ( $i = 1; $i <= 500; $i++ ) {
	wp_update_post( array( 'ID' => $pid, 'post_title' => 'Title ' . $i ) );
}
$r = $notes( 'post-updated', $path, $today );
$ok( 1 === count( $r ) && 'post-updated: Title changed' === ( $r[0]['txt'] ?? '' ), '500 edits in one request: one note row for the page, reading "Title changed" (rows: ' . count( $r ) . ')' );

// 2. A post dated 10 days back, published now, is an import: no note. A post published now is noted.
insightweb_change_new_posts( true );
insightweb_change_seen( true );
$old_when = gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS );
$old_pid  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Old import', 'post_name' => $tag . '-old', 'post_date' => $old_when, 'post_date_gmt' => $old_when ) );
$old_path = insightweb_change_post_path( get_post( $old_pid ) );
$ok( array() === $notes( 'post-published', $old_path, $today ), 'a post dated 10 days back, published now: no "Page published" note' );
insightweb_change_new_posts( true );
insightweb_change_seen( true );
$new_pid  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Fresh post', 'post_name' => $tag . '-fresh' ) );
$new_path = insightweb_change_post_path( get_post( $new_pid ) );
$r        = $notes( 'post-published', $new_path, $today );
$ok( 1 === count( $r ) && 'post-published: Page published' === ( $r[0]['txt'] ?? '' ), 'positive control: a post published now is noted "Page published"' );

// 3. A plugin update through the upgrader hook, with its real payload: the site's count for the day goes up by two.
insightweb_change_new_posts( true );
insightweb_change_seen( true );
$before = (array) ( $notes( 'plugin-updated', '', $today )[0] ?? array() );
$v0     = (int) ( $before['value'] ?? 0 );
do_action( 'upgrader_process_complete', new stdClass(), array( 'action' => 'update', 'type' => 'plugin', 'plugins' => array( 'a/a.php', 'b/b.php' ) ) );
$after = (array) ( $notes( 'plugin-updated', '', $today )[0] ?? array() );
$ok( 2 === (int) ( $after['value'] ?? 0 ) - $v0 && ( $v0 + 2 ) . ' plugins updated' === substr( (string) ( $after['txt'] ?? '' ), strlen( 'plugin-updated: ' ) ), 'a plugin update of two adds two to the day\'s count, with the plural label' );

// 4. A theme switch.
insightweb_change_seen( true );
do_action( 'switch_theme', 'Twenty Twenty-Five', new stdClass() );
$r = $notes( 'theme-switched', '', $today );
$ok( 1 === count( $r ) && 'theme-switched: Theme switched' === ( $r[0]['txt'] ?? '' ), 'a theme switch is noted' );

// 5. A Rank Math title, set by its meta key on a post that was not created in this request.
insightweb_change_new_posts( true );
insightweb_change_seen( true );
$seo_pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'SEO page', 'post_name' => $tag . '-seo' ) );
$seo_path = insightweb_change_post_path( get_post( $seo_pid ) );
insightweb_change_new_posts( true );
insightweb_change_seen( true );
update_post_meta( $seo_pid, 'rank_math_title', 'A better title' );
$r = $notes( 'post-updated', $seo_path, $today );
$ok( 1 === count( $r ) && 'post-updated: SEO title changed' === ( $r[0]['txt'] ?? '' ), 'a Rank Math title set by its meta key is noted as "SEO title changed"' );

// 6. A recommendation marked done reads its label with the admin screens not loaded (cron, WP-CLI).
insightweb_change_seen( true );
$rec_path = '/' . $tag . '-rec/';
insightweb_change_rec_done( array( 'type' => 'low-ctr', 'target' => $rec_path ), time() );
$r = $notes( 'rec-done', $rec_path, $today );
$ok( 1 === count( $r ) && 'rec-done: Recommendation done: Pages few people click' === ( $r[0]['txt'] ?? '' ), 'recommendation done reads "Pages few people click", not the slug' );

// 7. Retention: an automatic note 91 days old goes; one 89 days old stays; an owner note of 91 days stays.
$d91 = wp_date( 'Y-m-d', time() - 91 * DAY_IN_SECONDS );
$d89 = wp_date( 'Y-m-d', time() - 89 * DAY_IN_SECONDS );
$p91 = '/' . $tag . '-91/';
$p89 = '/' . $tag . '-89/';
insightweb_si_obs_put( 0, $p91, 'note', 'auto', 'note', $d91, array( 'txt' => 'post-updated: Title changed', 'page_key' => md5( 'post-updated|' . $p91 ) ) );
insightweb_si_obs_put( 0, $p89, 'note', 'auto', 'note', $d89, array( 'txt' => 'post-updated: Title changed', 'page_key' => md5( 'post-updated|' . $p89 ) ) );
insightweb_si_obs_put( 0, '', 'note', 'site', 'note', $d91, array( 'txt' => 'Owner note ' . $tag, 'page_key' => md5( 'owner|' . $tag ) ) );
insightweb_change_prune();
$count = function ( string $sql, array $args ) use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};
$gone91 = $count( "SELECT COUNT(*) FROM %i WHERE src = 'note' AND metric = 'auto' AND period = 'note' AND d = %s AND page_key = %s", array( $o, $d91, md5( 'post-updated|' . $p91 ) ) );
$kept89 = $count( "SELECT COUNT(*) FROM %i WHERE src = 'note' AND metric = 'auto' AND period = 'note' AND d = %s AND page_key = %s", array( $o, $d89, md5( 'post-updated|' . $p89 ) ) );
$owner  = $count( "SELECT COUNT(*) FROM %i WHERE src = 'note' AND metric = 'site' AND period = 'note' AND d = %s AND page_key = %s", array( $o, $d91, md5( 'owner|' . $tag ) ) );
$ok( 0 === $gone91, 'retention: an automatic note 91 days old is removed' );
$ok( 1 === $kept89, 'retention: an automatic note 89 days old is kept' );
$ok( 1 === $owner, 'retention: an owner note 91 days old is never removed' );

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
