<?php
/**
 * The 28 days / 3 months switch: link based, the choice in the address, default 28 days; page columns dashed when Search Console has
 * no fresh data; no column title carries a period. Usage: php plugins/insightweb/tests/sourcing-keywords-period-test.php
 *
 * @package insightweb
 */

require __DIR__ . '/fixtures/sk-harness.php';

sk_ok( '28d' === insightweb_si_sk_period( null ) && '28d' === insightweb_si_sk_period( '' ) && '28d' === insightweb_si_sk_period( 'nonsense' ), 'default 28 days, junk too' );
sk_ok( '3m' === insightweb_si_sk_period( '3m' ), '3m is accepted' );
sk_ok( 28 === insightweb_si_sk_days( '28d' ) && 90 === insightweb_si_sk_days( '3m' ), '28 days and 90 days (the old 3 months)' );
$labels = insightweb_si_sk_periods();
sk_ok( array( '28d' => '28 days', '3m' => '3 months' ) === $labels, 'the two choices and their words' );
$state = array( 'state' => 'ok', 'records' => true, 'rows' => array( sk_report_row( array( 'label' => 'Topic Word', 'pub_ids' => array( 11 ) ) ) ) );
$own   = array( array( 'label' => 'Topic Word', 'roles' => 1, 'impr28' => 3 ) );
$r28   = insightweb_si_sk_rows( $own, $state, array( 11 => array( 'impr' => 10, 'clicks' => 1 ) ) );
$r90   = insightweb_si_sk_rows( $own, $state, array( 11 => array( 'impr' => 90, 'clicks' => 9 ) ) );
sk_ok( 10 === $r28[0]['impr'] && 90 === $r90[0]['impr'] && 9 === $r90[0]['clicks'], 'the page columns follow the figures of the chosen window' );
$none = insightweb_si_sk_rows( $own, $state, null );
sk_ok( null === $none[0]['impr'] && null === $none[0]['clicks'] && '—' === insightweb_si_sk_cell( $none[0], 'impr', false ), 'no fresh Search Console data: dash, not 0' );
sk_ok( 3 === $none[0]['kw_impr'], 'the keyword impressions are InsightWeb\'s 28-day figure whatever the window' );
foreach ( array( '28d', '3m' ) as $p ) {
	$url = insightweb_si_sk_url( 'https://example.test/wp-admin/admin.php?page=insightweb&tab=keywords', $p );
	sk_ok( false !== strpos( $url, 'sub=sourcing' ) && ( '28d' === $p ? false === strpos( $url, 'period=' ) : false !== strpos( $url, 'period=3m' ) ), 'link for ' . $p . ': ' . $url );
}
sk_ok( false === strpos( implode( ' ', insightweb_si_sk_columns( true ) ), 'days' ) && false === strpos( implode( ' ', insightweb_si_sk_columns( true ) ), 'months' ), 'no period in a column title' );
sk_done( 'sourcing-keywords-period' );
