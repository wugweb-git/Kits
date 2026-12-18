<?php
/**
 * Every InsightWeb list table is one standard WordPress list table: the checkbox column first (cb, select-all in the
 * head and foot, each box named for its row), a bulk actions menu that always carries "Export selected (CSV)", and a
 * bulk post that checks the nonce and the capability before it writes a file. The CSV holds exactly the visible
 * columns of the selected rows, with formulas made safe.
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
class WP_List_Table {
	public $_args = array( 'plural' => 'demos' );
	public $items = array();
	public function get_columns() { return array(); }
	public function display() { echo 'DISPLAY'; }
}
require INSIGHTWEB_DIR . 'includes/cron/snapshot.php';
require INSIGHTWEB_DIR . 'admin/tables/bulk-export.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// Formula-safe cells.
t( "'=SUM(A1)" === insightweb_si_csv_cell( '=SUM(A1)' ), 'a cell that starts with = is made a text' );
t( "'@cmd" === insightweb_si_csv_cell( '@cmd' ) && "'+44 20 7946" === insightweb_si_csv_cell( '+44 20 7946' ), 'a cell that starts with @ or + is made a text' );
t( '-3.5' === insightweb_si_csv_cell( '-3.5' ), 'a plain negative number stays a number' );
t( "Page,Clicks\r\n/a/,5\r\n" === insightweb_si_csv( array( 'Page', 'Clicks' ), array( array( '/a/', '5' ) ) ), 'a header line then the rows' );
t( "Q\r\n\"a,b\"\r\n\"say \"\"hi\"\"\"\r\n'=1+1\r\n" === insightweb_si_csv( array( 'Q' ), array( array( 'a,b' ), array( 'say "hi"' ), array( '=1+1' ) ) ), 'commas and quotes are quoted, a formula is a text' );

// The request: nonce, capability, selection.
$yes = fn() => true;
$no  = fn() => false;
$req = array( 'action' => 'export_csv', '_wpnonce' => 'n', 'kw' => array( '3', '5' ) );
t( 'skip' === insightweb_si_export_decide( array( 'action' => '-1', 'action2' => '-1' ) + $req, 'keywords', 'kw', $yes, $yes )['state'], 'no export action: not ours' );
t( 'skip' === insightweb_si_export_decide( array( 'action' => 'untrack' ) + $req, 'keywords', 'kw', $yes, $yes )['state'], 'another bulk action: not ours' );
t( 'skip' === insightweb_si_export_decide( $req, 'keywords', 'kw', $no, $yes )['state'], 'a nonce that does not match this table: nothing is exported' );
t( 'skip' === insightweb_si_export_decide( array( 'action' => 'export_csv', 'kw' => array( '1' ) ), 'keywords', 'kw', $yes, $yes )['state'], 'no nonce at all: nothing is exported' );
t( 'denied' === insightweb_si_export_decide( $req, 'keywords', 'kw', $yes, $no )['state'], 'a good nonce without the capability is refused' );
t( 'empty' === insightweb_si_export_decide( array( 'kw' => array() ) + $req, 'keywords', 'kw', $yes, $yes )['state'], 'no row selected: says so, writes nothing' );
$d = insightweb_si_export_decide( $req, 'keywords', 'kw', $yes, $yes );
t( 'export' === $d['state'] && array( '3', '5' ) === $d['ids'], 'a good nonce, the capability and a selection: export those rows' );
$d = insightweb_si_export_decide( array( 'action' => '-1', 'action2' => 'export_csv' ) + $req, 'keywords', 'kw', $yes, $yes );
t( 'export' === $d['state'], 'the bottom bulk menu (action2) exports too' );
$seen = null;
insightweb_si_export_decide( $req, 'keywords', 'kw', function ( $nonce, $action ) use ( &$seen ) { $seen = $action; return true; }, $yes );
t( 'bulk-keywords' === $seen, 'the nonce is the table\'s own bulk nonce, the same one the row bulk actions use' );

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
t( array( 'Name', 'Clicks' ) === $tbl->export_heads(), 'the heads are the visible columns, without the checkbox and without hidden ones' );
$rows = $tbl->export_rows( array( '1', '3' ) );
t( array( array( 'A / note', '5' ), array( 'C / note', '9' ) ) === $rows, 'only the selected rows, only the visible columns' );
t( array( 'hide' => 'Hide', 'export_csv' => 'Export selected (CSV)' ) === $tbl->actions(), 'the bulk menu keeps the table\'s own actions and adds Export selected (CSV) last' );

// Every list table: the checkbox column first, the export in its bulk menu, the trait, the nonce.
$classes = array( 'keywords', 'links', 'rising', 'checklist', 'pages', 'clarity', 'server', 'simple' );
foreach ( $classes as $c ) {
	$src = file_get_contents( INSIGHTWEB_DIR . 'admin/tables/class-insightweb-' . $c . '-table.php' );
	t( false !== strpos( $src, 'use InsightWeb_SI_Bulk_Export' ), $c . ': uses the shared bulk export' );
	t( false !== strpos( $src, 'bulk_with_export(' ), $c . ': its bulk menu goes through bulk_with_export()' );
	t( 1 === preg_match( '/function get_columns\(\)\s*\{\s*return array\(\s*\'cb\'\s*=>/', $src ) || 'simple' === $c, $c . ': get_columns() starts with cb' );
	t( false !== strpos( $src, 'function column_cb' ), $c . ': prints a named checkbox per row' );
}
$srcS = file_get_contents( INSIGHTWEB_DIR . 'admin/tables/class-insightweb-simple-table.php' );
t( 1 === preg_match( "/array\(\s*'cb'\s*=>\s*'<input type=\"checkbox\">'\s*\)\s*\+\s*\\\$cols/", $srcS ), 'simple tables always put cb first' );
t( false !== strpos( $srcS, 'export_if_requested()' ), 'simple tables answer the export too' );
$tr = file_get_contents( INSIGHTWEB_DIR . 'admin/tables/bulk-export.php' );
t( false !== strpos( $tr, "'bulk-' . \$plural" ) && false !== strpos( $tr, 'wp_die' ) && false !== strpos( $tr, 'insightweb_si_cap()' ), 'the bulk post checks the nonce and the capability the single-row actions use' );
exit( $fails ? 1 : 0 );
