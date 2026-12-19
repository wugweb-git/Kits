<?php
/**
 * The Dashboard's "Needs attention" list: what is listed, in what order, and nothing when all is well.
 *
 * Usage: php plugins/mailweb/tests/dashboard-attention-test.php
 *
 * @package mailweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function _n( $one, $many, $n ) { return 1 === $n ? $one : $many; }
$src = file_get_contents( dirname( __DIR__ ) . '/admin/pages/dashboard.php' );
preg_match( '/\nfunction mailweb_dashboard_attention\(.*?\n}\n/s', $src, $m ) or die( "missing function\n" );
eval( $m[0] );
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$well = array( 'connected' => true, 'message' => '', 'paused' => false, 'held' => 0, 'has_pass' => true, 'external' => false );

t( array() === mailweb_dashboard_attention( $well ), 'nothing to say when all is well' );
t( array() === mailweb_dashboard_attention( array_merge( $well, array( 'has_pass' => false, 'external' => true ) ) ), 'no password is fine while another plugin sends the email' );
$all = mailweb_dashboard_attention( array_merge( $well, array( 'connected' => false, 'message' => 'Pick one.', 'paused' => true, 'held' => 3, 'has_pass' => false ) ) );
t( 4 === count( $all ), 'four things listed when four are wrong' );
t( 'warning' === $all[0]['state'] && 'Pick one.' === $all[0]['text'], 'the provider comes first and carries its own message' );
t( 'error' === $all[1]['state'], 'a paused queue is an error' );
t( '3 emails are on hold' === $all[2]['title'], 'held emails are counted, plural' );
t( '1 email is on hold' === mailweb_dashboard_attention( array_merge( $well, array( 'held' => 1 ) ) )[0]['title'], 'held emails, singular' );
foreach ( $all as $it ) { t( '' !== $it['title'] && '' !== $it['label'] && array_key_exists( 'admin', $it ), 'each item has a title, a button label and says whether it is for administrators' ); }
echo "\n" . ( $fails ? "$fails failed\n" : "all ok\n" );
exit( $fails ? 1 : 0 );
