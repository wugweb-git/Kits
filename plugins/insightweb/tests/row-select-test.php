<?php
/**
 * Every InsightWeb list table is one standard WordPress list table: the checkbox column first (cb, select-all in the
 * head and foot, each box named for its row), a bulk actions menu that always carries "Export selected (CSV)", and a
 * bulk post that goes through the shared gate (insightweb_table_export_gate: nonce and capability) before the shared sender
 * writes a file. The CSV holds exactly the visible columns of the selected rows, with formulas made safe by the shared helper.
 *
 * Usage: php plugins/insightweb/tests/row-select-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_title( $s ) { return preg_replace( '/[^a-z0-9\-]+/', '-', strtolower( (string) $s ) ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function add_action() {}
function add_filter() {}
class WP_Error {
	public $code;
	public function __construct( $code = '', $msg = '' ) { $this->code = $code; }
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
$GLOBALS['can']   = true;
$GLOBALS['nonce'] = 'bulk-keywords';
function current_user_can() { return $GLOBALS['can']; }
function insightweb_si_cap() { return 'manage_options'; }
function wp_verify_nonce( $n, $a ) { return $n === 'good' && $a === $GLOBALS['nonce']; }
class WP_List_Table {
	public $_args = array( 'plural' => 'demos' );
	public $items = array();
	public function get_columns() { return array(); }
	public function display() { echo 'DISPLAY'; }
}
require INSIGHTWEB_DIR . 'includes/functions/table-export.php';
require INSIGHTWEB_DIR . 'admin/components.php';
require INSIGHTWEB_DIR . 'admin/tables/bulk-export.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// The shared CSV: a header line then the rows, formulas made safe (includes/functions/table-export.php).
t( "Page,Clicks\n/a/,5\n" === str_replace( "\r\n", "\n", insightweb_table_csv( array( 'p' => 'Page', 'c' => 'Clicks' ), array( array( 'p' => '/a/', 'c' => 5 ) ), fn( $r, $c ) => (string) $r[ $c ] ) ), 'a header line then the rows' );
t( false !== strpos( insightweb_table_csv( array( 'p' => 'P' ), array( array( 'p' => '=SUM(A1)' ) ), fn( $r, $c ) => $r[ $c ] ), "'=SUM(A1)" ), 'a cell that starts with = is made a text' );

// The shared gate: no export, no capability, a wrong nonce, nothing selected, and the selected keys.
$req = array( 'action' => 'export_csv', '_wpnonce' => 'good', 'kw' => array( '1', '2' ) );
$run = function ( array $r ) { $_REQUEST = $r; return insightweb_table_export_gate( 'keywords', 'kw' ); };
t( null === $run( array( 'action' => '-1', 'action2' => '-1' ) + $req ), 'no export asked: the gate answers null' );
t( null === $run( array( 'action' => 'untrack' ) + $req ), 'another bulk action is not an export' );
$GLOBALS['can'] = false;
$g = $run( $req );
t( is_wp_error( $g ) && 'forbidden' === $g->get_error_code(), 'a user without the capability is refused' );
$GLOBALS['can'] = true;
$g = $run( array( '_wpnonce' => 'old' ) + $req );
t( is_wp_error( $g ) && 'bad_nonce' === $g->get_error_code(), 'a wrong nonce is refused' );
$g = $run( array( 'kw' => array() ) + $req );
t( is_wp_error( $g ) && 'none' === $g->get_error_code(), 'no row selected: says so' );
t( array( '1', '2' ) === $run( $req ), 'the selected keys come back' );
t( array( '1', '2' ) === $run( array( 'action' => '-1', 'action2' => 'export_csv' ) + $req ), 'the bottom menu (action2) works too' );
$GLOBALS['nonce'] = 'bulk-links';
$g = $run( $req );
t( is_wp_error( $g ) && 'bad_nonce' === $g->get_error_code(), 'the nonce is the table\'s own bulk nonce (bulk-{plural})' );

// The text of a cell.
t( 'up 1.7 / 4,200 clicks' === insightweb_si_export_text( '<span class="x">up 1.7</span><br>4,200 clicks' ), 'tags are stripped and a line break becomes a slash' );
t( 'Fish & chips' === insightweb_si_export_text( 'Fish &amp; chips' ), 'entities are decoded' );

t( 'Keyword one' === insightweb_si_export_text( '<strong>Keyword</strong> <details class="insightweb-rowmenu"><summary>Actions</summary><ul><li>Set P1</li></ul></details><span>one</span>' ), 'the row actions menu is not part of the text' );
t( 'Noted' === insightweb_si_export_text( 'Noted<div class="row-actions"><span>Dismiss</span></div>' ), 'WordPress row actions are not part of the text' );
t( 'None No keyword linked' === insightweb_si_export_text( 'None<span class="description">No keyword linked</span>' ), 'a cell with a note keeps two words, not one run-on' );

// A table that uses the trait: only visible columns, only selected rows, never the checkbox.
class Demo_Table extends WP_List_Table {
	use InsightWeb_SI_Bulk_Export;
	public function get_columns() { return array( 'cb' => '<input type="checkbox">', 'name' => 'Name', 'clicks' => 'Clicks', 'secret' => 'Secret <b>col</b>' ); }
	protected function export_hidden(): array { return array( 'secret' ); }
	protected function column_cb( $item ) { return '<label for="x">Select</label><input id="x" type="checkbox" name="demo[]" value="' . esc_attr( $item['id'] ) . '" />'; }
	protected function column_name( $item ) { return '<strong>' . esc_html( $item['name'] ) . '</strong><br><span>note</span>'; }
	protected function column_default( $item, $col ) { return esc_html( (string) ( $item[ $col ] ?? '' ) ); }
	public function actions() { return $this->bulk_with_export( array( 'hide' => 'Hide' ) ); }
}
$tbl        = new Demo_Table();
$tbl->items = array(
	array( 'id' => '1', 'name' => 'A', 'clicks' => 5, 'secret' => 's1' ),
	array( 'id' => '2', 'name' => '=cmd', 'clicks' => 7, 'secret' => 's2' ),
	array( 'id' => '3', 'name' => 'C', 'clicks' => 9, 'secret' => 's3' ),
);
t( 'demo' === $tbl->export_field(), 'the checkbox field is read from the row checkbox' );
t( array( 'name' => 'Name', 'clicks' => 'Clicks' ) === $tbl->export_columns(), 'the columns are the visible ones, without the checkbox and without hidden ones' );
$items = $tbl->export_items( array( '1', '3' ) );
$rows  = array_map( fn( $i ) => array_map( fn( $c ) => $tbl->export_cell( $i, $c ), array_keys( $tbl->export_columns() ) ), $items );
t( array( array( 'A / note', '5' ), array( 'C / note', '9' ) ) === $rows, 'only the selected rows, only the visible columns' );
t( array( 'hide' => 'Hide', 'export_csv' => 'Export selected (CSV)' ) === $tbl->actions(), 'the bulk menu keeps the table\'s own actions and adds Export selected (CSV) last' );

// Every list table: the checkbox column first, the export in its bulk menu, the trait, the nonce.
$classes = array( 'keywords', 'links', 'rising', 'checklist', 'pages', 'clarity', 'server', 'simple' );
foreach ( $classes as $c ) {
	$src = file_get_contents( INSIGHTWEB_DIR . 'admin/tables/class-insightweb-' . $c . '-table.php' );
	t( false !== strpos( $src, 'use InsightWeb_SI_Bulk_Export' ), $c . ': uses the shared bulk export' );
	t( false !== strpos( $src, 'bulk_with_export(' ), $c . ': its bulk menu goes through bulk_with_export()' );
	t( 1 === preg_match( '/function get_columns\(\)\s*\{\s*(?:\$\w+\s*=\s*)?(?:return\s+)?array\(\s*\'cb\'\s*=>/', $src ) || 'simple' === $c, $c . ': get_columns() starts with cb' );
	t( false !== strpos( $src, 'function column_cb' ), $c . ': prints a named checkbox per row' );
}
$srcS = file_get_contents( INSIGHTWEB_DIR . 'admin/tables/class-insightweb-simple-table.php' );
t( 1 === preg_match( "/array\(\s*'cb'\s*=>\s*'<input type=\"checkbox\">'\s*\)\s*\+\s*\\\$cols/", $srcS ), 'simple tables always put cb first' );
t( false !== strpos( $srcS, 'export_if_requested()' ), 'simple tables answer the export too' );
$tr = file_get_contents( INSIGHTWEB_DIR . 'admin/tables/bulk-export.php' );
t( false !== strpos( $tr, 'insightweb_table_export_gate(' ) && false !== strpos( $tr, 'insightweb_table_export_csv(' ) && false !== strpos( $tr, 'wp_die' ), 'the table answers through the shared gate and sender, and refuses with 403' );
t( false === strpos( $tr, 'fputcsv' ) && false === strpos( $tr, 'wp_verify_nonce' ), 'no second CSV writer or nonce check of its own' );
exit( $fails ? 1 : 0 );
