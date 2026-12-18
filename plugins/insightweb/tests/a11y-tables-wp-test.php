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
// The tables that went standard (insightweb_si_simple_table): judged on the HTML they print, not on the source. Each has an accessible name
// (the heading it is labelled by, else its caption) and each row's first data cell is a row header (WordPress 7.1 prints the primary cell as th scope=row itself; this checks that it still does).
require_once $dir . 'admin/tables/admin-table.php';
$dom_of = function ( string $html ): array {
	$d = new DOMDocument();
	libxml_use_internal_errors( true );
	$d->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
	libxml_clear_errors();
	return array( $d, new DOMXPath( $d ) );
};
$name_of = function ( DOMXPath $x, DOMElement $table ): string {
	$by = $table->getAttribute( 'aria-labelledby' );
	if ( '' !== $by ) {
		foreach ( explode( ' ', $by ) as $id ) {
			$el = $x->query( '//*[@id="' . $id . '"]' )->item( 0 );
			if ( $el && '' !== trim( $el->textContent ) ) {
				return trim( $el->textContent );
			}
		}
	}
	$cap = $x->query( './caption', $table )->item( 0 );
	return $cap ? trim( $cap->textContent ) : '';
};
$row_headers = function ( DOMXPath $x, DOMElement $table ): array {
	$bad = array();
	foreach ( $x->query( './tbody/tr', $table ) as $i => $tr ) {
		$ths = $x->query( './th[@scope="row" and not(contains(@class,"check-column"))]', $tr );
		if ( 1 !== $ths->length || '' === trim( $ths->item( 0 )->textContent ) ) {
			$bad[] = $i;
		}
	}
	return $bad;
};
$cols = array( 'path' => 'Page', 'sessions' => 'Sessions' );
$rows = array( array( 'path' => '/blog/a/', 'sessions' => '5' ), array( 'path' => '/blog/b/', 'sessions' => '7' ) );
// A plain simple table with a caption.
ob_start();
insightweb_si_simple_table( 'a11y-demo', $cols, $rows, array( 'caption' => 'Demo pages' ) );
list( $d, $x ) = $dom_of( (string) ob_get_clean() );
$t = $x->query( '//table[contains(@class,"wp-list-table")]' )->item( 0 );
$ok( $t && 'Demo pages' === $name_of( $x, $t ), 'standard table: named by its caption' );
$ok( $t && array() === $row_headers( $x, $t ) && 2 === $x->query( './tbody/tr', $t )->length, 'standard table: each row\'s first data cell is a row header (th scope=row), besides the checkbox cell' );
// One labelled by a heading on the page.
ob_start();
echo '<h2 id="demo-heading">The demo heading</h2>';
insightweb_si_simple_table( 'a11y-demo-2', $cols, $rows, array( 'labelledby' => 'demo-heading' ) );
list( $d, $x ) = $dom_of( (string) ob_get_clean() );
$t = $x->query( '//table[contains(@class,"wp-list-table")]' )->item( 0 );
$ok( $t && 'demo-heading' === $t->getAttribute( 'aria-labelledby' ) && 'The demo heading' === $name_of( $x, $t ), 'standard table: named by the heading it points at (aria-labelledby)' );
// The AI search table on the Pages tab, as the page prints it.
ob_start();
echo '<h2 id="insightweb-ai-heading">AI search by page (28 days)</h2>';
insightweb_si_ai_table(
	array(
		array( 'path' => '/blog/a/', 'sessions' => '5', 'cites' => '0', 'engines' => 'x', 'training' => '0', 'search' => '0', 'user' => '0', 'last' => 'Not yet', 'flag' => '', '_sort' => array() ),
	),
	'insightweb-ai-heading'
);
list( $d, $x ) = $dom_of( (string) ob_get_clean() );
$t = $x->query( '//table[contains(@class,"wp-list-table")]' )->item( 0 );
$ok( $t && 'insightweb-ai-heading' === $t->getAttribute( 'aria-labelledby' ) && 'AI search by page (28 days)' === $name_of( $x, $t ), 'AI search table: named by its heading' );
$ok( $t && array() === $row_headers( $x, $t ) && 1 === $x->query( './tbody/tr', $t )->length && '/blog/a/' === trim( $x->query( './tbody/tr/th[@scope="row" and not(contains(@class,"check-column"))]', $t )->item( 0 )->textContent ), 'AI search table: the page column is a row header' );
foreach ( array( 'links', 'rising' ) as $f ) {
	$c = (string) file_get_contents( $dir . 'admin/tables/class-insightweb-' . $f . '-table.php' );
	$ok( 1 === preg_match( '/for="cb-select-[a-z]+-\' \. esc_attr\( \(string\) \$item->id \) \. \'"/', $c ) && 1 === preg_match( '/id="cb-select-[a-z]+-\' \. esc_attr\( \(string\) \$item->id \) \. \'"/', $c ), $f . ': label for and checkbox id use the same escaped string' );
}
echo $fail ? "\n{$fail} FAILED\n" : "\nAll passed\n";
