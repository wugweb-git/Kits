<?php
/**
 * The notes beside a keyword: Estimated (rows from before 24 Oct 2026) and Suggestion dismissed; plain words, no invented text.
 * Usage: php plugins/insightweb/tests/sourcing-keywords-notes-test.php
 *
 * @package insightweb
 */

require __DIR__ . '/fixtures/sk-harness.php';

sk_ok( array( 'Estimated' ) === insightweb_si_sk_notes( array( 'estimated' => true, 'dismissed' => false ) ), 'estimated' );
sk_ok( array( 'Suggestion dismissed', 'Estimated' ) === insightweb_si_sk_notes( array( 'estimated' => true, 'dismissed' => true ) ), 'both' );
sk_ok( array() === insightweb_si_sk_notes( array( 'estimated' => false, 'dismissed' => false ) ), 'none' );
sk_ok( array() === insightweb_si_sk_notes( array() ), 'a row without the flags has no note' );
$state = array( 'state' => 'ok', 'records' => true, 'rows' => array( sk_report_row( array( 'label' => 'Topic Word', 'estimated' => true ) ) ) );
$rows  = insightweb_si_sk_rows( array( array( 'label' => 'Topic Word', 'roles' => 1, 'impr28' => 1 ) ), $state, null );
sk_ok( true === $rows[0]['estimated'], 'the report\'s estimated flag reaches the row' );
sk_done( 'sourcing-keywords-notes' );
