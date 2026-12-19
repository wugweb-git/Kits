<?php
/**
 * A missing keyword score is not 0 (owner question, 19 Dec 2026). A keyword with no score stored prints the plugin's "Not yet" word with no ring;
 * a real score of 0 prints 0 in the centre of an empty grey ring. Runs the real score cell, with the values as the database gives them.
 *
 * Run with wp eval-file, on a throwaway install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/score-missing-vs-zero-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.Security.EscapeOutput -- a command-line test.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$fail = 0;
$ok   = function ( bool $cond, string $what ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
if ( ! class_exists( 'InsightWeb_SI_Keywords_Table' ) ) {
	require_once WP_PLUGIN_DIR . '/insightweb/admin/tables/class-insightweb-keywords-table.php';
}
$rc    = new ReflectionClass( 'InsightWeb_SI_Keywords_Table' );
$table = $rc->newInstanceWithoutConstructor();
$cell  = $rc->getMethod( 'column_score' );
$cell->setAccessible( true );
$render = function ( array $props ) use ( $table, $cell ): string {
	return (string) $cell->invoke( $table, (object) $props );
};
$not_yet = insightweb_missing( 'not_yet' );

// A missing score: the word, no ring, no number.
foreach ( array( 'null' => array( 'iw_score' => null ), 'unset' => array(), 'an aggregate row' => array( 'iw_score' => 55, 'aggregate' => 1 ) ) as $label => $props ) {
	$html = $render( $props );
	$ok( $html === $not_yet && false !== stripos( $html, 'Not yet' ), 'no score (' . $label . '): the "Not yet" word' );
	$ok( false === strpos( $html, 'insightweb-ringnum' ) && false === strpos( $html, '<svg' ), 'no score (' . $label . '): no ring is drawn' );
	$ok( 1 !== preg_match( '#>\s*0\s*<#', $html ), 'no score (' . $label . '): it is not printed as 0' );
}

// A real score of 0, as an integer, as the string the database returns, and as a float: 0 in an empty grey ring, never "Not yet".
foreach ( array( 'int 0' => 0, 'string "0"' => '0', 'float 0.0' => 0.0 ) as $label => $v ) {
	$html = $render( array( 'iw_score' => $v, 'iw_kr_status' => '' ) );
	$ok( false === stripos( $html, 'Not yet' ), 'score ' . $label . ': it is not the "Not yet" word' );
	$ok( 1 === preg_match( '#<span class="insightweb-ringnum__text">0</span>#', $html ), 'score ' . $label . ': 0 is in the centre of the ring' );
	$ok( 1 === preg_match( '#class="insightweb-ringnum insightweb-ring--lo" role="img" aria-label="Score 0 of 100#', $html ), 'score ' . $label . ': the ring is the grey (low) one, named "Score 0 of 100"' );
	$ok( 1 === preg_match( '#class="insightweb-ring__track"#', $html ) && 1 === preg_match( '#class="insightweb-ring__arc"[^>]*stroke-dasharray="0 100"#', $html ), 'score ' . $label . ': the track is drawn and the arc is empty' );
}

// A score of 1 is not 0: the arc has a length.
$html = $render( array( 'iw_score' => 1, 'iw_kr_status' => '' ) );
$ok( 1 === preg_match( '#stroke-dasharray="1 100"#', $html ) && 1 === preg_match( '#<span class="insightweb-ringnum__text">1</span>#', $html ), 'score 1: the arc has a length and the centre says 1' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
