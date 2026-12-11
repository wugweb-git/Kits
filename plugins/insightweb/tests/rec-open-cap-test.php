<?php
/**
 * The open recommendations (includes/functions/recommendation-log.php): the list is read in full before the done ones
 * are removed, so a site with 200 or more done items still shows the open ones (audit: the open count stopped at 200).
 *
 * Plain PHP with stand-ins for WordPress and for the database-backed reader; the real open-list function is loaded.
 *
 * Usage: php plugins/insightweb/tests/rec-open-cap-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const DAY_IN_SECONDS = 86400;
function add_action() {}
function add_filter() {}
function apply_filters( $h, $v ) { return $v; }
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return 'insightweb_rec_log' === $k ? $GLOBALS['LOG'] : $d; }
function insightweb_si_ready() { return true; } // The records option is unset, so the earlier log (the option above) is read.
// The recommendation list: the first $limit of 300 open items, as the real reader returns them.
function insightweb_recommendations( int $limit = 10, int $per_rule = 0 ): array {
	$all = array();
	for ( $i = 1; $i <= 300; $i++ ) {
		$all[] = array( 'id' => 'r' . $i );
	}
	return array_slice( $all, 0, $limit );
}
$GLOBALS['LOG'] = array();
for ( $i = 1; $i <= 250; $i++ ) {
	$GLOBALS['LOG'][ 'r' . $i ] = array( 'status' => 'done' );
}

require_once dirname( __DIR__ ) . '/includes/functions/recommendation-log.php';

$fail = 0;
$chk  = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$open = insightweb_rec_open( 50 );
$chk( 50 === count( $open ) && 'r251' === $open[0]['id'] && 'r300' === end( $open )['id'], 'open list: the 50 open items are shown after 250 done ones' );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/functions/recommendation-log.php' );
$chk( 0 === preg_match( '/insightweb_recommendations\(\s*200\s*\)/', $src ), 'open list: no fixed 200 cap on the list it reads' );

$live = (string) file_get_contents( dirname( __DIR__ ) . '/includes/functions/recommendations.php' );
$chk( 0 === preg_match( "/' LIMIT 200'/", $live ) && 1 === preg_match( '/INSIGHTWEB_REC_SCAN/', $live ), 'stored list: the keyword query behind the list reads the same scan, not 200 keywords' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
