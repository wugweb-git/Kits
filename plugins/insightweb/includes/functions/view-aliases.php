<?php
/**
 * Accepted spellings of the view in a link (owner observation 6, 11 Dec 2026). The chips and the keyword views use
 * "conflict" and "notranked"; links written from the Pages tab or by hand use "conflicts" and "tracked_not_ranking", and
 * those did not filter. Each screen maps its own spellings to the value its chips use, so a link works whichever is
 * written. The canonical values are the chip keys: keywords conflict, notranked, and the pages view conflicts.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The keyword view a link asks for, in the spelling the chips use. Other values pass through unchanged.
 *
 * @param string $view The view from the request, already sanitised.
 * @return string
 */
function insightweb_si_view_alias( string $view ): string {
	$alias = array(
		'conflicts'           => 'conflict',
		'tracked_not_ranking' => 'notranked',
	);
	return $alias[ $view ] ?? $view;
}

/**
 * The pages view a link asks for: the Pages tab's own key is "conflicts"; "conflict" is accepted too.
 *
 * @param string $view The view from the request, already sanitised.
 * @return string
 */
function insightweb_si_pages_view_alias( string $view ): string {
	return 'conflict' === $view ? 'conflicts' : $view;
}
