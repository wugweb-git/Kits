<?php
/** Bulk log removal: the row key and the pure removal. Run: php plugins/mailweb/tests/logs-bulk-test.php */
$src = file_get_contents( dirname( __DIR__ ) . '/includes/integrations/fluentsmtp.php' );
foreach ( array( 'mailweb_log_key', 'mailweb_logs_without' ) as $fn ) {
	preg_match( '/function ' . $fn . '\(.*?\n}\n/s', $src, $m );
	eval( $m[0] ); // phpcs:ignore Squiz.PHP.Eval -- test only.
}
$f = 0;
function t( $ok, $label ) { global $f; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n"; if ( ! $ok ) { ++$f; } }
$a = array( 'at' => '2026-12-19 10:00:00', 'to' => 'a@example.org', 'subject' => 'One', 'provider' => 'smtp', 'queue_id' => 0 );
$b = array( 'at' => '2026-12-19 10:05:00', 'to' => 'b@example.org', 'subject' => 'Two', 'provider' => 'smtp', 'queue_id' => 7 );
t( mailweb_log_key( $a ) === mailweb_log_key( $a ) && mailweb_log_key( $a ) !== mailweb_log_key( $b ), 'a key is stable and differs between rows' );
t( 16 === strlen( mailweb_log_key( $a ) ), 'a key is 16 characters' );
list( $kept, $n ) = mailweb_logs_without( array( $a, $b ), array( mailweb_log_key( $a ) ) );
t( 1 === $n && array( $b ) === $kept, 'the named row goes, the other stays' );
list( $kept, $n ) = mailweb_logs_without( array( $a, $b ), array( 'nope', '' ) );
t( 0 === $n && 2 === count( $kept ), 'an unknown or empty key removes nothing' );
list( $kept, $n ) = mailweb_logs_without( array(), array( mailweb_log_key( $a ) ) );
t( 0 === $n && array() === $kept, 'an empty log stays empty' );
exit( $f ? 1 : 0 );
