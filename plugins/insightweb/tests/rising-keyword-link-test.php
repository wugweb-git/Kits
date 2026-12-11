<?php
/**
 * A Rising term linked to a keyword is "linked" when the keyword exists, even if its label is empty; it is "no longer
 * exists" only when the keyword is gone (audit nit 7). Plain PHP, source checks for the query and the admin table.
 *
 * Usage: php plugins/insightweb/tests/rising-keyword-link-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
require_once dirname( __DIR__ ) . '/includes/functions/observations.php';

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$live_empty = insightweb_si_rising_keyword_view( array( 'kw_id' => 7, 'kw_found' => 1, 'page' => '/a/', 'action' => 'guide-update' ), '' );
$t( true === $live_empty['linked'] && '/a/' === $live_empty['page'], 'a live keyword with an empty label is linked, and keeps its page' );
$t( false === strpos( $live_empty['page_note'], 'no longer exists' ), 'a live keyword with an empty label is not called deleted' );
$gone = insightweb_si_rising_keyword_view( array( 'kw_id' => 7, 'kw_found' => 0, 'page' => '/a/', 'action' => 'guide-update' ), '' );
$t( false === $gone['linked'] && '' === $gone['page'], 'a deleted keyword (kw_found 0) is not linked and shows no page' );
$t( true === insightweb_si_rising_keyword_view( array( 'kw_id' => 7, 'page' => '/a/', 'action' => 'x' ), 'stray dogs' )['linked'], 'without the flag, a label still means linked (as before)' );

$root = dirname( __DIR__ ) . '/';
$rising = (string) file_get_contents( $root . 'includes/functions/rising.php' );
$table  = (string) file_get_contents( $root . 'admin/tables/class-insightweb-rising-table.php' );
$t( 1 === substr_count( $rising, 'AS kw_found' ), 'the Rising list query returns kw_found (keyword exists)' );
$t( false !== strpos( $table, '$r->kw_found' ), 'the admin Rising table sets kw_found from the keyword labels it read' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
