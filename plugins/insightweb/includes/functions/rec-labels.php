<?php
/**
 * The human labels of the recommendation types. Always loaded (not admin-only), so a note written by cron, WP-CLI or a
 * request that sets a state reads "Pages few people click", not the slug "low-ctr" (change-log.php, review of B4).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The type names: type => label. */
function insightweb_rec_type_labels(): array {
	return array(
		'striking'       => __( 'Terms to push onto page one', 'insightweb' ),
		'low-ctr'        => __( 'Pages few people click', 'insightweb' ),
		'duplicate'      => __( 'Pages under more than one address', 'insightweb' ),
		'real-conflict'  => __( 'Two pages share the clicks for one term', 'insightweb' ),
		'decay'          => __( 'Fewer clicks', 'insightweb' ),
		'gap'            => __( 'Content gaps', 'insightweb' ),
		'rising'         => __( 'Trending terms', 'insightweb' ),
		'not-indexed'    => __( 'Pages not indexed', 'insightweb' ),
		'crawler-access' => __( 'Pages a crawler cannot read', 'insightweb' ),
		'bing-crawl'     => __( 'Bing crawl problems', 'insightweb' ),
		'clarity-flag'   => __( 'Pages visitors struggle on', 'insightweb' ),
		'pagespeed-flag' => __( 'Slow pages', 'insightweb' ),
	);
}
