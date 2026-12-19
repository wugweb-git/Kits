<?php
/**
 * WordPress test for the RankWeb SEO score on the Pages tab. A stub stands in for RankWeb's meta and function, so this runs
 * without RankWeb. The mode comes from the environment:
 *
 *   RANKWEB_STUB=on   RankWeb is active (its constant and function are stubbed; posts carry _rankweb_score). Checks: a
 *                     stored 0 shows 0, a page with a score shows it, a page with no score shows the missing word (never 0),
 *                     the column and its sort are present, and both titles carry their brand icon with the name as text.
 *   RANKWEB_STUB=off  RankWeb is inactive (nothing is defined). Checks: no RankWeb column or sort, no RankWeb score read, and
 *                     the Rank Math column is unchanged.
 *
 *   RANKWEB_STUB=on  wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/rankweb-score-wp-test.php
 *
 * Creates and deletes its own posts on a throwaway install only.
 *
 * The mode can also be set by defining RANKWEB_STUB_MODE ('on' or 'off') before the file runs.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
$mode = defined( 'RANKWEB_STUB_MODE' ) ? RANKWEB_STUB_MODE : ( getenv( 'RANKWEB_STUB' ) === 'off' ? 'off' : 'on' ); // a constant when run in Playground, the environment otherwise

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once dirname( __DIR__ ) . '/includes/integrations/rankweb.php';
require_once dirname( __DIR__ ) . '/admin/tables/bulk-export.php';
require_once dirname( __DIR__ ) . '/admin/tables/class-insightweb-pages-table.php';

if ( 'on' === $mode ) {
	// The stub: RankWeb's version constant and its site-average function, as RankWeb defines them when it is active.
	if ( ! defined( 'RANKWEB_VERSION' ) ) {
		define( 'RANKWEB_VERSION', '2.7.0' );
	}
	if ( ! function_exists( 'rankweb_seo_score_site' ) ) {
		function rankweb_seo_score_site() { return array( 'score' => 36, 'count' => 2 ); }
	}
}

// Three published posts: a real 0, a score, and no score (RankWeb leaves the meta out when there is not enough data).
$ids = array();
foreach ( array( 'zero' => 0, 'seventy-two' => 72, 'none' => null ) as $slug => $score ) {
	$id    = wp_insert_post( array( 'post_title' => 'RankWeb test ' . $slug, 'post_name' => 'rw-test-' . $slug, 'post_status' => 'publish', 'post_type' => 'post' ) );
	$ids[ $slug ] = $id;
	if ( null !== $score ) {
		update_post_meta( $id, '_rankweb_score', $score );
	}
}

// The Rank Math score sits beside it, as before.
update_post_meta( $ids['seventy-two'], 'rank_math_seo_score', 61 );

$table = new InsightWeb_SI_Pages_Table();
$cols  = $table->get_columns();
$sort  = $table->get_sortable_columns();

if ( 'on' === $mode ) {
	$ok( true === insightweb_si_rankweb_active(), 'on: RankWeb is reported active' );
	$ok( array_key_exists( 'rw_score', $cols ), 'on: the SEO Score (RankWeb) column is present' );
	$ok( array_key_exists( 'rw_score', $sort ), 'on: the RankWeb column is sortable, as Rank Math is' );
	$ok( array_key_exists( 'rm_score', $cols ) && array_key_exists( 'rm_score', $sort ), 'on: the Rank Math column and its sort are unchanged' );
	$scores = insightweb_si_rankweb_scores();
	$ok( isset( $scores[ insightweb_si_object_path( 'post', $ids['zero'] ) ] ) && 0 === $scores[ insightweb_si_object_path( 'post', $ids['zero'] ) ], 'on: a stored 0 is read as 0' );
	$ok( 72 === ( $scores[ insightweb_si_object_path( 'post', $ids['seventy-two'] ) ] ?? null ), 'on: a stored score is read by its address' );
	$ok( ! array_key_exists( insightweb_si_object_path( 'post', $ids['none'] ), $scores ), 'on: a page with no score is absent' );
	// Cells: a row with the value, a row with a real 0, and a row without a score (the missing word, never 0).
	$cell = new ReflectionMethod( $table, 'column_default' );
	$cell->setAccessible( true );
	$zero_cell  = (string) $cell->invoke( $table, array( 'rw_score' => 0 ), 'rw_score' );
	$num_cell   = (string) $cell->invoke( $table, array( 'rw_score' => 72 ), 'rw_score' );
	$none_cell  = (string) $cell->invoke( $table, array( 'path' => '/x' ), 'rw_score' );
	$missing    = insightweb_missing( 'not_yet' );
	echo 'debug cells: ' . var_export( array( $zero_cell, $num_cell, $none_cell, $missing ), true ) . "\n";
	$ok( '0' === $zero_cell, 'on: a real 0 prints 0' );
	$ok( '72' === $num_cell, 'on: a score prints its number' );
	$ok( $missing === $none_cell, 'on: no score prints the missing word, not 0' );
	$ok( $missing !== '0', 'on: the missing word is not 0' );
	// Titles: each brand's icon with its name as text; the icon is decorative (aria-hidden).
	$rw = (string) $cols['rw_score'];
	$rm = (string) $cols['rm_score'];
	$ok( false !== strpos( $rw, 'SEO Score (RankWeb)' ) && false !== strpos( $rw, 'insightweb-brand' ) && false !== strpos( $rw, 'aria-hidden="true"' ), 'on: the RankWeb title has its icon and the name' );
	$ok( false !== strpos( $rm, 'SEO score (Rank Math)' ) && false !== strpos( $rm, 'insightweb-brand' ), 'on: the Rank Math title has its icon and the name' );
	// Export: the icon is not part of the column's name.
	$labels = $table->export_columns();
	echo 'debug export: ' . var_export( $labels['rw_score'] ?? null, true ) . "\n";
	$ok( 'SEO Score (RankWeb)' === ( $labels['rw_score'] ?? '' ), 'on: the export names the RankWeb column without icon letters' );
	$ok( 'SEO score (Rank Math)' === ( $labels['rm_score'] ?? '' ), 'on: the export names the Rank Math column without its icon' );
} else {
	$ok( false === insightweb_si_rankweb_active(), 'off: RankWeb is reported inactive' );
	$ok( ! array_key_exists( 'rw_score', $cols ), 'off: no RankWeb column (absent, not empty)' );
	$ok( ! array_key_exists( 'rw_score', $sort ), 'off: no RankWeb sort' );
	$ok( array() === insightweb_si_rankweb_scores(), 'off: no RankWeb score is read' );
	$ok( array_key_exists( 'rm_score', $cols ), 'off: the Rank Math column is unchanged' );
	$ok( ! array_key_exists( 'rw_score', $table->export_columns() ), 'off: the export has no RankWeb column' );
}

foreach ( $ids as $id ) {
	wp_delete_post( $id, true );
}

echo $fail ? "\n$fail FAILED\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
