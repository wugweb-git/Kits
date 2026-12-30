<?php
/**
 * insightweb_si_simple_table(): the plugin's plain admin tables as a core list table (admin UI is
 * core WordPress only). The class loads only when a screen draws one.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print a read-only core list table.
 *
 * @param string $plural Table name (CSS class; prefix of its sort and header ids).
 * @param array  $cols   Column => label ('cb' => '<input type="checkbox">' for a checkbox column).
 * @param array  $rows   Rows of escaped HTML cells, column => HTML (_sort: column => raw value; _after: a row printed under it).
 * @param array  $opts   per_page, total (rows are already that page), primary, fixed, empty, foot, sortable, caption.
 */
function insightweb_si_simple_table( $plural, array $cols, array $rows, array $opts = array() ) {
	if ( ! class_exists( 'WP_List_Table' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
	}
	require_once __DIR__ . '/class-insightweb-simple-table.php';
	$t = new InsightWeb_SI_Simple_Table( $plural, $cols, $rows, $opts );
	$t->prepare_items();
	$t->display();
}

/**
 * Every plain data table a screen prints becomes the standard list table: the checkbox column first, the bulk menu with
 * "Export selected (CSV)", sortable heads, a search box and pages (InsightWeb_SI_Simple_Table). The screens still print
 * their tables as a head and rows of escaped cells; this reads them back at the one place every screen passes through,
 * so no screen carries its own table markup.
 *
 * A table is left as it is when it is a form layout (role="presentation", no head), a screen-reader table, already a
 * list table, inside a form (a form cannot hold another), has merged cells, or has rows that do not match its head.
 *
 * @param string $html  The screen's, or one box's, HTML.
 * @param string $scope A name for this HTML (the tab, or the box): it starts every table's name.
 * @param ?callable $render Prints one table (name, cols, rows, opts); insightweb_si_simple_table() unless a test passes its own.
 * @param string    $title  The name for a table with no heading above it in this HTML (an Overview box's title, which the page prints around the box).
 */
function insightweb_si_standard_tables( string $html, string $scope = '', ?callable $render = null, string $title = '' ): string {
	$render = $render ?? 'insightweb_si_simple_table';
	if ( false === strpos( $html, '<table' ) ) {
		return $html;
	}
	$seen = array();
	return (string) preg_replace_callback(
		'#<table\b[^>]*>.*?</table>#s',
		function ( $m ) use ( $html, $scope, $render, $title, &$seen ) {
			$table = $m[0][0];
			$at    = (int) $m[0][1];
			$open  = substr( $html, 0, $at );
			if ( preg_match( '#role="presentation"|insightweb-sr|wp-list-table#', substr( $table, 0, 300 ) ) || preg_match( '#colspan|rowspan#', $table ) || substr_count( $table, '<table' ) > 1 ) {
				return $table;
			}
			if ( substr_count( $open, '<form' ) > substr_count( $open, '</form>' ) ) {
				return $table; // inside a form.
			}
			if ( ! preg_match( '#<thead[^>]*>\s*<tr[^>]*>(.*?)</tr>\s*</thead>#s', $table, $h ) || ! preg_match_all( '#<th\b[^ scope="col">]*>(.*?)</th>#s', $h[1], $ths ) ) {
				return $table;
			}
			if ( ! preg_match( '#<tbody[^>]*>(.*)</tbody>#s', $table, $b ) ) {
				return $table;
			}
			$cols = array();
			foreach ( $ths[1] as $i => $label ) {
				$cols[ 'c' . $i ] = $label;
			}
			$rows = array();
			preg_match_all( '#<tr\b[^>]*>(.*?)</tr>#s', $b[1], $trs );
			foreach ( $trs[1] as $tr ) {
				if ( ! preg_match_all( '#<(td|th)\b[^>]*>(.*?)</\1>#s', $tr, $cells ) || count( $cells[2] ) !== count( $cols ) ) {
					return $table; // does not match its head: leave it.
				}
				$row = array();
				foreach ( $cells[2] as $i => $cell ) {
					$row[ 'c' . $i ] = $cell;
				}
				$rows[] = $row;
			}
			// The table's name: the heading just above it, else the screen's or box's.
			$heading = '';
			if ( preg_match_all( '#<h[2-4]\b[^>]*>(.*?)</h[2-4]>#s', $open, $hm ) ) {
				$heading = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) end( $hm[1] ) ) ) );
			}
			$name          = sanitize_key( ( '' !== $scope ? $scope . '-' : '' ) . ( '' !== $heading ? sanitize_title( $heading ) : 'table' ) );
			$seen[ $name ] = ( $seen[ $name ] ?? 0 ) + 1;
			if ( $seen[ $name ] > 1 ) {
				$name .= '-' . $seen[ $name ];
			}
			ob_start();
			$sortable = array(); // Every head sorts; a column of numbers starts with the biggest.
			foreach ( array_keys( $cols ) as $key ) {
				$first            = isset( $rows[0][ $key ] ) ? trim( wp_strip_all_tags( (string) $rows[0][ $key ] ) ) : '';
				$sortable[ $key ] = 1 === preg_match( '/^-?[\d,]*\.?\d+\s*%?$/', $first );
			}
			$render( $name, $cols, $rows, array( 'caption' => '' !== $heading ? $heading : $title, 'sortable' => $sortable ) );
			return (string) ob_get_clean();
		},
		$html,
		-1,
		$count,
		PREG_OFFSET_CAPTURE
	);
}
