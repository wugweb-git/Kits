<?php
/**
 * InsightWeb list tables never fold: every column stays at every width and a narrow screen scrolls the table sideways inside
 * its own wrapper. WordPress prints a "Show more details" toggle in each row's primary cell so its stylesheet can hide the other
 * cells below 783 px; this trait prints none, so nothing is left for that fold to act on.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Used by every InsightWeb list table class. */
trait InsightWeb_SI_No_Fold {

	/**
	 * No row toggle and no extra row actions here (the row's own menu is printed by the column).
	 *
	 * @param object|array $item        The row.
	 * @param string       $column_name The column.
	 * @param string       $primary     The primary column.
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		return '';
	}
}
