<?php
/**
 * The attachments InsightWeb makes itself: the logos fetched for Connections, Other keys and Rising sources
 * (admin/sections/settings/icons.php, insightweb_logo_sideload()), and the icons of the referring sites
 * (includes/integrations/referrer-icons.php, insightweb_favicon_fetch()). Each is marked when it is made with the meta key
 * INSIGHTWEB_ATTACHMENT_MARK, so an uninstall can tell it from an image an admin added to the Media Library. Attachments made
 * before the mark are found through the options that list their ids (insightweb_brand_logos, insightweb_ref_icons), and only
 * the ones carrying the title InsightWeb gives them count. An image an admin picked is never removed.
 *
 * The site's own "delete data" switch decides (the same rule as the tables), and the delete runs per site, after the backup
 * is written. The backup records each id and file name, not the files.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Meta key set on every attachment InsightWeb makes: 'logo' or 'favicon'. */
const INSIGHTWEB_ATTACHMENT_MARK = '_insightweb_created';

/** Meta key the favicon module already set on its attachments (before the mark); it counts as a mark too. */
const INSIGHTWEB_ATTACHMENT_FAVICON_HOST = '_insightweb_favicon_host';

/** The options that hold attachment ids: service id => id (brand logos), and host => id (referring sites' icons). */
const INSIGHTWEB_ATTACHMENT_OPTIONS = array( 'insightweb_brand_logos', 'insightweb_ref_icons' );

/**
 * Marks an attachment as made by InsightWeb.
 *
 * @param int    $id   Attachment id.
 * @param string $kind 'logo' or 'favicon'.
 */
function insightweb_attachment_mark( int $id, string $kind ): void {
	if ( $id > 0 ) {
		update_post_meta( $id, INSIGHTWEB_ATTACHMENT_MARK, $kind );
	}
}

/**
 * The attachment ids the options list (positive ids only).
 *
 * @return int[]
 */
function insightweb_attachment_option_ids(): array {
	$ids = array();
	foreach ( INSIGHTWEB_ATTACHMENT_OPTIONS as $name ) {
		foreach ( (array) get_option( $name, array() ) as $id ) {
			if ( (int) $id > 0 ) {
				$ids[ (int) $id ] = true;
			}
		}
	}
	return array_map( 'intval', array_keys( $ids ) );
}

/**
 * The attachments of this site that an uninstall removes: each as array( 'id' => int, 'file' => the file's name ).
 * Marked ones first; then the ones the options list whose title InsightWeb gives them (made before the mark).
 *
 * @return array<int, array{id: int, file: string}>
 */
function insightweb_attachment_list(): array {
	$found = array();
	foreach ( array( INSIGHTWEB_ATTACHMENT_MARK, INSIGHTWEB_ATTACHMENT_FAVICON_HOST ) as $key ) {
		foreach ( (array) get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'any',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'meta_key'         => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one uninstall, once per site.
				'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- uninstall must see every attachment regardless of active filters.
			)
		) as $id ) {
			$found[ (int) $id ] = true;
		}
	}
	foreach ( insightweb_attachment_option_ids() as $id ) {
		if ( isset( $found[ $id ] ) ) {
			continue;
		}
		$post = get_post( $id );
		if ( $post && 'attachment' === $post->post_type && ( 0 === strpos( (string) $post->post_title, 'Logo ' ) || 0 === strpos( (string) $post->post_title, 'Favicon: ' ) ) ) {
			$found[ $id ] = true;
		}
	}
	$list = array();
	ksort( $found );
	foreach ( array_keys( $found ) as $id ) {
		$list[] = array(
			'id'   => (int) $id,
			'file' => basename( (string) get_attached_file( $id ) ),
		);
	}
	return $list;
}

/**
 * Deletes the attachments of a list from insightweb_attachment_list(), files included.
 *
 * @param array $list The list.
 * @return int How many were deleted.
 */
function insightweb_attachments_delete( array $list ): int {
	$n = 0;
	foreach ( $list as $item ) {
		$id = (int) ( $item['id'] ?? 0 );
		if ( $id > 0 && 'attachment' === get_post_type( $id ) && wp_delete_attachment( $id, true ) ) {
			++$n;
		}
	}
	return $n;
}
