<?php
/**
 * The earlier verdict rules (insightweb_rec_verdict in includes/functions/recommendation-log.php), kept for the duplicate group: helped, same or worse from the
 * figures when it was marked and the figures now.
 *
 * Usage: php plugins/insightweb/tests/rec-verdict-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const DAY_IN_SECONDS = 86400;
function __( $s ) { return $s; }
function add_action() {}
require __DIR__ . '/../includes/functions/recommendation-log.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; $fail += $ok ? 0 : 1; }

chk( 'helped' === insightweb_rec_verdict( 'striking', array( 'pos' => 12.0 ), array( 'pos' => 9.5 ) ), 'a term that reached page one helped' );
chk( 'helped' === insightweb_rec_verdict( 'striking', array( 'pos' => 15.0 ), array( 'pos' => 13.8 ) ), 'a term up more than a place helped' );
chk( 'same' === insightweb_rec_verdict( 'striking', array( 'pos' => 15.0 ), array( 'pos' => 14.6 ) ), 'a term up less than a place is no change' );
chk( 'worse' === insightweb_rec_verdict( 'striking', array( 'pos' => 9.0 ), array( 'pos' => 11.0 ) ), 'a term down two places is worse' );
chk( 'same' === insightweb_rec_verdict( 'striking', array(), array( 'pos' => 5.0 ) ), 'no figures when marked is no change' );
chk( 'helped' === insightweb_rec_verdict( 'low-ctr', array( 'impr' => 1000, 'clicks' => 6 ), array( 'impr' => 1000, 'clicks' => 24 ) ), 'click rate 0.6% to 2.4% helped' );
chk( 'same' === insightweb_rec_verdict( 'low-ctr', array( 'impr' => 1000, 'clicks' => 6 ), array( 'impr' => 1000, 'clicks' => 7 ) ), 'click rate 0.6% to 0.7% is no change' );
chk( 'worse' === insightweb_rec_verdict( 'low-ctr', array( 'impr' => 1000, 'clicks' => 20 ), array( 'impr' => 1000, 'clicks' => 10 ) ), 'click rate 2% to 1% is worse' );
chk( 'helped' === insightweb_rec_verdict( 'duplicate', array( 'addresses' => 3 ), array( 'addresses' => 1 ) ), 'one address left helped' );
chk( 'same' === insightweb_rec_verdict( 'duplicate', array( 'addresses' => 3 ), array( 'addresses' => 2 ) ), 'still two addresses is no change' );

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
