<?php
/**
 * Tests (no WordPress) for the snapshot CSV export (includes/cron/snapshot.php): a cell a spreadsheet would run as a
 * formula (starting =, +, -, @, tab or carriage return) gets a leading apostrophe; numbers, empty cells and ordinary
 * text are unchanged; every data cell of the export goes through the guard.
 *
 * Usage: php plugins/insightweb/tests/csv-guard-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function add_action() {}
function add_filter() {}
require dirname( __DIR__ ) . '/includes/functions/table-export.php'; // the one guard, shared with the table exports
require dirname( __DIR__ ) . '/includes/cron/snapshot.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

foreach ( array( '=HYPERLINK("https://x.test","y")', '+cmd|x', '-2+3', '@SUM(A1)', "\tx", "\rx" ) as $bad ) {
	chk( "'" . $bad === insightweb_si_csv_cell( $bad ), 'guarded: ' . json_encode( $bad ) );
}
foreach ( array( '', 'stray dogs', '12', '-3', '4.5', '+7', 'P1', 'https://site.test/a/' ) as $fine ) {
	chk( $fine === insightweb_si_csv_cell( $fine ), 'unchanged: ' . json_encode( $fine ) );
}
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/cron/snapshot.php' );
chk( 1 === preg_match( '/fputcsv\( \$fh, array_map\( fn\( \$c \) => insightweb_si_csv_cell\(/', $src ), 'every data cell of the snapshot CSV goes through the guard' );

echo $fail ? "\n{$fail} failed\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
