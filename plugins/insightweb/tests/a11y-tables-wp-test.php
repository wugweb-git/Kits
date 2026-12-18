<?php
/**
 * Row checkboxes in the list tables have an accessible name (Keywords, Backlinks, Rising, the checklist): a screen-reader
 * label tied to the box by id, saying which row it selects. Runs on a WordPress install; reads nothing from the database.
 *
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/a11y-tables-wp-test.php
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
$GLOBALS['hook_suffix'] = 'toplevel_page_insightweb';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
foreach ( array( 'keywords', 'links', 'rising', 'checklist' ) as $f ) {
	require_once $dir . 'admin/tables/class-insightweb-' . $f . '-table.php';
}
$cases = array(
	'InsightWeb_SI_Keywords_Table'  => array( (object) array( 'id' => 7, 'label' => 'blue widgets', 'aggregate' => false ), 'blue widgets' ),
	'InsightWeb_SI_Links_Table'     => array( (object) array( 'id' => 8, 'domain' => 'example.test', 'anchor' => 'a link' ), 'example.test' ),
	'InsightWeb_SI_Rising_Table'    => array( (object) array( 'id' => 9, 'term' => 'red widgets' ), 'red widgets' ),
	'InsightWeb_SI_Checklist_Table' => array( (object) array( 'id' => 10, 'label' => 'green widgets' ), 'green widgets' ),
);
foreach ( $cases as $class => $c ) {
	if ( ! class_exists( $class ) ) {
		$ok( false, $class . ' exists' );
		continue;
	}
	$t = new $class();
	$m = new ReflectionMethod( $class, 'column_cb' );
	$m->setAccessible( true );
	$html = $m->invoke( $t, $c[0] );
	preg_match( '/<input[^>]*type="checkbox"[^>]*>/', $html, $in );
	preg_match( '/id="([^"]+)"/', $in[0] ?? '', $id );
	$named = isset( $id[1] ) && 1 === preg_match( '#<label[^>]*for="' . preg_quote( $id[1], '#' ) . '"[^>]*>[^<]*' . preg_quote( $c[1], '#' ) . '[^<]*</label>#', $html );
	$ok( '' !== ( $in[0] ?? '' ) && $named, $class . ': the row checkbox has an id and a label that names the row' );
	$ok( false !== strpos( $html, 'class="screen-reader-text"' ), $class . ': the label is for screen readers only' );
}
$src = (string) file_get_contents( $dir . 'admin/pages/pages.php' );
$ok( false !== strpos( $src, 'id="insightweb-ai-heading"' ) && false !== strpos( $src, 'aria-labelledby="insightweb-ai-heading"' ), 'AI search table: named by its heading' );
$ok( false !== strpos( $src, '<th scope="row" class="insightweb-ai-page">' ), 'AI search table: the page column is a row header' );
foreach ( array( 'links', 'rising' ) as $f ) {
	$c = (string) file_get_contents( $dir . 'admin/tables/class-insightweb-' . $f . '-table.php' );
	$ok( 1 === preg_match( '/for="cb-select-[a-z]+-\' \. esc_attr\( \(string\) \$item->id \) \. \'"/', $c ) && 1 === preg_match( '/id="cb-select-[a-z]+-\' \. esc_attr\( \(string\) \$item->id \) \. \'"/', $c ), $f . ': label for and checkbox id use the same escaped string' );
}
echo $fail ? "\n{$fail} FAILED\n" : "\nAll passed\n";
