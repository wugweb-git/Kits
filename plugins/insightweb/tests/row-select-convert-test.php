<?php
/**
 * A plain data table that a screen prints (a head and rows of escaped cells) is read back as the standard list table at
 * the one place every screen passes through; a form layout, a screen-reader table, a table inside a form, merged cells
 * and rows that do not match the head are left alone; every table gets a name of its own.
 *
 * Usage: php plugins/insightweb/tests/row-select-convert-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_title( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $s ) ), '-' ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
class WP_List_Table {}
require INSIGHTWEB_DIR . 'admin/tables/admin-table.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$calls  = array();
$render = function ( $name, $cols, $rows, $opts ) use ( &$calls ) { $calls[] = compact( 'name', 'cols', 'rows', 'opts' ); echo '[TABLE ' . $name . ']'; };

$plain = '<h2>Top pages</h2><table class="widefat striped"><thead><tr><th scope="col">Page</th><th scope="col">Clicks</th></tr></thead><tbody><tr><td><a href="/a/">/a/</a></td><td>1,200</td></tr><tr><td>/b/</td><td>30</td></tr></tbody></table>';
$out   = insightweb_si_standard_tables( $plain, 'overview', $render );
t( '<h2>Top pages</h2>[TABLE overview-top-pages]' === $out, 'a plain table is drawn as the standard list table, named after its scope and heading' );
t( array( 'c0' => 'Page', 'c1' => 'Clicks' ) === $calls[0]['cols'] && 2 === count( $calls[0]['rows'] ), 'its head and rows are read back' );
t( '<a href="/a/">/a/</a>' === $calls[0]['rows'][0]['c0'] && '1,200' === $calls[0]['rows'][0]['c1'], 'the cells keep their escaped HTML' );
t( 'Top pages' === $calls[0]['opts']['caption'], 'the heading is the table\'s caption' );
t( array( 'c0' => false, 'c1' => true ) === $calls[0]['opts']['sortable'], 'every head sorts; a column of numbers starts with the biggest' );

// A table with no heading above it in its HTML (an Overview box: the page prints the title around the box) is named by that title.
$calls = array();
insightweb_si_standard_tables( '<table><thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table>', 'movers', $render, 'Movers (28 days)' );
t( 'Movers (28 days)' === $calls[0]['opts']['caption'], 'a table with no heading takes the box title as its caption' );
$calls = array();
insightweb_si_standard_tables( '<h2>Own heading</h2><table><thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table>', 'movers', $render, 'Movers (28 days)' );
t( 'Own heading' === $calls[0]['opts']['caption'], 'a heading in the HTML wins over the box title' );

$calls = array();
$two   = '<h2>Same</h2><table><thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table><table><thead><tr><th>A</th></tr></thead><tbody><tr><td>2</td></tr></tbody></table>';
insightweb_si_standard_tables( $two, 'box', $render );
t( 'box-same' === $calls[0]['name'] && 'box-same-2' === $calls[1]['name'], 'two tables under one heading get two names' );

foreach ( array(
	'a form layout'              => '<table class="form-table" role="presentation"><tbody><tr><th>Label</th><td>Control</td></tr></tbody></table>',
	'a screen-reader table'      => '<table class="insightweb-sr"><thead><tr><th>Day</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table>',
	'a list table already'       => '<table class="wp-list-table"><thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table>',
	'merged cells'               => '<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td colspan="2">1</td></tr></tbody></table>',
	'rows that do not fit'       => '<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table>',
	'a table with no head'       => '<table><tbody><tr><td>1</td><td>2</td></tr></tbody></table>',
	'a table inside a form'      => '<form method="post"><table><thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table></form>',
) as $label => $html ) {
	$calls = array();
	$res   = insightweb_si_standard_tables( $html, 'x', $render );
	t( $res === $html && ! $calls, $label . ' is left as it is' );
}
$calls = array();
$res   = insightweb_si_standard_tables( '<form><p>x</p></form><table><thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table>', 'x', $render );
t( 1 === count( $calls ), 'a table after a closed form is converted' );

// Every screen and box passes through it; the Recommendations tab, being rebuilt elsewhere, does not.
$scr = file_get_contents( INSIGHTWEB_DIR . 'admin/screen.php' );
t( 1 === preg_match( "/'recommendations' !== \\\$tab.*?insightweb_si_standard_tables\\( \\\$screen_html, \\\$tab \\)/s", $scr ), 'the screen converts every tab but Recommendations' );
$ajx = file_get_contents( INSIGHTWEB_DIR . 'admin/ajax/overview.php' );
t( false !== strpos( $ajx, 'insightweb_si_standard_tables(' ), 'every Overview box is converted' );
t( false !== strpos( $ajx, "check_ajax_referer( 'insightweb_box'" ) && false !== strpos( $ajx, 'insightweb_si_cap()' ), 'the box request still checks its nonce and the capability' );
$js = file_get_contents( INSIGHTWEB_DIR . 'assets/admin/insightweb-screen.js' );
t( false !== strpos( $js, 'th.sortable a' ) && false !== strpos( $js, "set('args'" ), 'a sort, page or search link in a box asks for that box again' );
exit( $fails ? 1 : 0 );
