<?php
/**
 * Search Insights' tab order: Keywords, then the tabs other files add through the insightweb_tabs filter.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The order of the tabs after Keywords (Overview comes first and Settings last): reading screens first (Recommendations, Rising, Pages), then the site screens (Links, Clarity, Server, Check list). Tabs other plugins add through the
 * insightweb_si_tabs filter keep their order and come last; a tab that is not there is skipped.
 *
 * @param array $tabs Key => label, in the order the filter returned them.
 * @return array
 */
function insightweb_tab_order( array $tabs ): array {
	$out = array();
	foreach ( array( 'recommendations', 'rising', 'pages', 'links', 'clarity', 'server', 'checklist' ) as $key ) {
		if ( isset( $tabs[ $key ] ) ) {
			$out[ $key ] = $tabs[ $key ];
		}
	}
	return $out + $tabs;
}

