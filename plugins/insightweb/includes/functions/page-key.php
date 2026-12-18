<?php
/**
 * The page key's query rule, shared by the stored page key (keyword-sync.php), the join key (observations.php) and the
 * recommendation keys (rec-sources.php), so every side keeps the same query. A file of its own so that a test of one of
 * those readers can load it without the rest.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The query a page keeps, in every key: ?p= and ?page_id= with a numeric value, nothing else (pure). The stored page key
 * (insightweb_si_page_key), the join key and the recommendation keys all use this one rule, so the sides agree.
 *
 * @param string $query A query string, without the question mark.
 */
function insightweb_si_query_keep( string $query ): string {
	parse_str( $query, $args );
	$keep = array();
	foreach ( array( 'p', 'page_id' ) as $key ) {
		if ( isset( $args[ $key ] ) && is_string( $args[ $key ] ) && 1 === preg_match( '/^\d+$/', $args[ $key ] ) ) {
			$keep[] = $key . '=' . $args[ $key ];
		}
	}
	return implode( '&', $keep );
}
