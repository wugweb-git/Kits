<?php
/**
 * The Overview's setup checklist and 7-day trend: pure parts only (no WordPress needed).
 */
$root = dirname( __DIR__ );
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === $n ? $a : $b; }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? time() ); }
$src = file_get_contents( $root . '/admin/pages/dashboard.php' );
foreach ( array( 'mailweb_dashboard_setup', 'mailweb_dashboard_trend' ) as $fn ) {
	preg_match( '/^function ' . $fn . '\(.*?^}/ms', $src, $m );
	if ( empty( $m[0] ) ) { echo "FAIL could not read $fn\n"; exit( 1 ); }
	eval( $m[0] );
}
$fails = 0;
function t( $ok, $n ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $n . "\n"; if ( ! $ok ) { ++$fails; } }

// A fresh site: nothing known is done.
$s = mailweb_dashboard_setup( array() );
t( array( 'provider', 'mailbox', 'test', 'dns' ) === array_column( $s, 'key' ), 'four steps, in order: provider, mailbox, test email, DNS' );
t( array( false, false, false, null ) === array_column( $s, 'done' ), 'a fresh site has three steps to do, and DNS is not checked' );
// A set-up site.
$s = mailweb_dashboard_setup( array( 'connected' => true, 'has_pass' => true, 'tested' => true ) );
t( array( true, true, true, null ) === array_column( $s, 'done' ), 'every known step is done; DNS stays unchecked (the plugin keeps no record of it)' );
// Another SMTP plugin sends: the mailbox step needs nothing from MailWeb.
$s = mailweb_dashboard_setup( array( 'external' => true ) );
t( true === $s[1]['done'], 'with another SMTP plugin active the mailbox step is done' );
t( 4 === count( array_filter( array_column( mailweb_dashboard_setup( array() ), 'title' ), fn( $x ) => '' !== $x && strlen( $x ) < 50 ) ), 'each title is short (under 50 characters)' );

// The trend: seven days, oldest first, zero-filled, today last.
$now = strtotime( '2026-12-19 12:00:00 UTC' );
$tr  = mailweb_dashboard_trend( array( '2026-12-19' => 4, '2026-12-17' => 2, '2026-11-01' => 9 ), array( '2026-12-18' => 1 ), $now );
t( 7 === count( $tr ) && '2026-12-13' === $tr[0]['day'] && '2026-12-19' === $tr[6]['day'], 'seven days, the 13th to the 19th, today last' );
t( 4 === $tr[6]['sent'] && 2 === $tr[4]['sent'] && 0 === $tr[5]['sent'] && 1 === $tr[5]['lost'], 'counts land on their day; a quiet day is 0, not missing' );
t( 6 === array_sum( array_column( $tr, 'sent' ) ), 'a day outside the 7 is left out' );
t( 3 === count( mailweb_dashboard_trend( array(), array(), $now, 3 ) ), 'the span can change' );

echo $fails ? "$fails failed\n" : "all passed\n";
exit( $fails ? 1 : 0 );
