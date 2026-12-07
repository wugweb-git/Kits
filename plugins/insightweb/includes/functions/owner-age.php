<?php
/**
 * Age of the pages that own a keyword (observations, item 2): a page published within the grace period has not been
 * re-evaluated by Google yet, so the Conflicts rule does not judge it. The period is a filter; the default is 28 days,
 * the length of the window the daily calculation reads, so a page is judged only once a full window has passed.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Days after publication during which an owning page is not judged for conflicts (filter insightweb_si_owner_grace_days). */
function insightweb_si_owner_grace_days(): int {
	return max( 0, min( 365, (int) apply_filters( 'insightweb_si_owner_grace_days', 28 ) ) );
}

/**
 * Owner paths published within the grace period, per keyword: kw_id => [path => true]. An owner that is not a post, or
 * whose post no longer exists, has no known age and is judged as before.
 *
 * @param array $links Rows of the keyword pages table: kw_id, obj_type, obj_id, path, role.
 * @param int   $days  Grace period in days (0 gives none).
 */
function insightweb_si_young_owners( array $links, int $days ): array {
	global $wpdb;
	$out = array();
	if ( $days <= 0 ) {
		return $out;
	}
	$ids = array();
	foreach ( $links as $l ) {
		if ( 'owner' === $l->role && 'post' === $l->obj_type && (int) $l->obj_id > 0 ) {
			$ids[ (int) $l->obj_id ] = true;
		}
	}
	if ( ! $ids ) {
		return $out;
	}
	$in    = implode( ',', array_map( 'intval', array_keys( $ids ) ) );
	$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers; the date is a placeholder.
	$young = array_flip( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID IN ({$in}) AND post_date_gmt >= %s", $since ) ) ) );
	foreach ( $links as $l ) {
		if ( 'owner' === $l->role && 'post' === $l->obj_type && isset( $young[ (int) $l->obj_id ] ) && 0 === strpos( (string) $l->path, '/' ) ) {
			$out[ (int) $l->kw_id ][ insightweb_si_final_path( (string) $l->path ) ] = true;
		}
	}
	return $out;
}
