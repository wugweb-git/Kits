<?php
/**
 * Email Logs: the date, status and word filter, and the CSV export (every cell quoted, formulas made text).
 *
 * @package mailweb
 */
// phpcs:disable -- a command-line test with WordPress stand-ins.
define( 'ABSPATH', __DIR__ . '/' );
$src = file_get_contents( dirname( __DIR__ ) . '/includes/integrations/fluentsmtp.php' );
foreach ( array( 'mailweb_logs_filter', 'mailweb_csv_cell', 'mailweb_logs_csv' ) as $fn ) {
	preg_match( '/function ' . $fn . '\(.*?\n\}\n/s', $src, $m );
	eval( $m[0] );
}
$fails = 0;
function t( $ok, $label ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n"; $fails += $ok ? 0 : 1; }
$rows = array(
	array( 'at' => '2026-12-01 09:00:00', 'to' => 'ann@example.org', 'subject' => 'Invoice', 'status' => 'sent', 'provider' => 'smtp', 'error' => '' ),
	array( 'at' => '2026-12-05 23:59:59', 'to' => 'bob@example.org', 'subject' => '=HYPERLINK("http://x")', 'status' => 'failed', 'provider' => 'smtp', 'error' => 'Connection timed out' ),
	array( 'at' => '2026-12-10 00:00:00', 'to' => 'cy@example.org', 'subject' => 'Hello', 'status' => 'sent', 'provider' => 'wordpress', 'error' => '' ),
);
t( 3 === count( mailweb_logs_filter( $rows ) ), 'no filter keeps every row' );
t( 2 === count( mailweb_logs_filter( $rows, 'sent' ) ), 'status' );
t( 1 === count( mailweb_logs_filter( $rows, '', 'TIMED OUT' ) ), 'word, case ignored, found in the error' );
t( 2 === count( mailweb_logs_filter( $rows, '', '', '2026-12-05', '2026-12-10' ) ), 'dates are inclusive: the last second of a day and the first second of the next' );
t( 1 === count( mailweb_logs_filter( $rows, '', '', '', '2026-12-04' ) ) && 'Invoice' === mailweb_logs_filter( $rows, '', '', '', '2026-12-04' )[0]['subject'], 'only an end date' );
t( 3 === count( mailweb_logs_filter( $rows, '', '', 'not a date', '2026-13-99x' ) ), 'a value that is not a date is ignored, never an error' );
t( 0 === count( mailweb_logs_filter( $rows, 'sent', 'bob' ) ), 'filters combine' );
t( '"=x"' !== mailweb_csv_cell( '=x' ) && "\"'=x\"" === mailweb_csv_cell( '=x' ), 'a formula is made text' );
t( "\"'+1\"" === mailweb_csv_cell( '+1' ) && "\"'-1\"" === mailweb_csv_cell( '-1' ) && "\"'@a\"" === mailweb_csv_cell( '@a' ) && "\"'\tx\"" === mailweb_csv_cell( "\tx" ), '+ - @ and a tab are made text too' );
t( '"say ""hi"""' === mailweb_csv_cell( 'say "hi"' ), 'quotes are doubled' );
t( '"a b"' === mailweb_csv_cell( "a\r\nb" ), 'a line break inside a cell becomes a space' );
t( '""' === mailweb_csv_cell( '' ), 'an empty cell is empty quotes' );
$csv = mailweb_logs_csv( $rows, array( 'Time', 'To', 'Subject', 'Status', 'Through', 'Error' ) );
$l   = explode( "\r\n", trim( $csv ) );
t( 4 === count( $l ) && '"Time","To","Subject","Status","Through","Error"' === $l[0], 'a header line and one line per row' );
t( false !== strpos( $l[2], "\"'=HYPERLINK(" ), 'the formula in a subject is neutralised in the file' );
echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
