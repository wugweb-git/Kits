<?php
/**
 * Tests (no WordPress) for the per-page count of AI crawler visits (B5, task 1): the kind of a crawler, the tally
 * into one day, and the rows read back over the days. Usage: php plugins/insightweb/tests/ai-crawl-test.php
 *
 * 1. Each AI crawler has its kind: training, search or user fetch; a non-AI crawler and Google-Extended have none.
 * 2. An AI hit adds one count under its kind and path, and nothing else in the day changes byte for byte.
 * 3. A normal visitor and a non-AI bot write nothing new: the day is identical.
 * 4. The 101st path of one kind on one day is counted as "(other)".
 * 5. Rows sum per path across days and keep the last day seen; other kinds of key in a day are ignored.
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_SI_CRON_DAILY', 'insightweb_si_daily' );
function apply_filters( $hook, $value ) { return $value; }
function add_action() {}
function add_filter() {}
require dirname( __DIR__ ) . '/admin/pages/server.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// 1. Kinds.
chk( 'training' === insightweb_ai_bot_kind( 'GPTBot' ), 'GPTBot is training' );
chk( 'search' === insightweb_ai_bot_kind( 'OAI-SearchBot' ), 'OAI-SearchBot is search' );
chk( 'user' === insightweb_ai_bot_kind( 'ChatGPT-User' ), 'ChatGPT-User is a user fetch' );
chk( '' === insightweb_ai_bot_kind( 'Googlebot' ), 'Googlebot is not an AI crawler' );
chk( '' === insightweb_ai_bot_kind( 'Google-Extended' ), 'Google-Extended never visits, so it has no kind' );
chk( '' === insightweb_ai_bot_kind( '' ), 'an empty name has no kind' );

// 2. An AI hit adds one count, and the existing keys stay byte-identical.
$day = array(
	'bots'  => array( 'GPTBot' => 4, 'Googlebot' => 9 ),
	'codes' => array( '4xx' => 2 ),
	'urls'  => array( '4xx' => array( '/gone' => 2 ) ),
	'php'   => array( 'status' => 'not_found', 'kinds' => array(), 'top' => array(), 'callers' => array() ),
);
$before = $day;
$after  = insightweb_si_srv_ai_tally( $day, 'GPTBot', '/guide/' );
chk( 1 === ( $after['ai_urls']['training']['/guide/'] ?? 0 ), 'an AI hit is counted under its kind and path' );
chk( serialize( $before['bots'] ) === serialize( $after['bots'] ) && serialize( $before['codes'] ) === serialize( $after['codes'] ) && serialize( $before['urls'] ) === serialize( $after['urls'] ) && serialize( $before['php'] ) === serialize( $after['php'] ), 'the existing keys of the day are byte-identical' );

// 3. A normal visitor and a non-AI bot write nothing new.
chk( $day === insightweb_si_srv_ai_tally( $day, '', '/guide/' ), 'a normal visitor (no bot) adds nothing' );
chk( $day === insightweb_si_srv_ai_tally( $day, 'Googlebot', '/guide/' ), 'a non-AI bot adds no ai_urls key' );
chk( ! array_key_exists( 'ai_urls', insightweb_si_srv_ai_tally( $day, 'Googlebot', '/guide/' ) ), 'and no ai_urls key appears for it' );

// 4. The cap: 100 paths per kind per day, the rest as "(other)".
$day = array();
for ( $i = 1; $i <= INSIGHTWEB_SI_SRV_URLS; $i++ ) {
	$day = insightweb_si_srv_ai_tally( $day, 'ClaudeBot', '/p' . $i . '/' );
}
$day = insightweb_si_srv_ai_tally( $day, 'ClaudeBot', '/p101/' );
$day = insightweb_si_srv_ai_tally( $day, 'ClaudeBot', '/p102/' );
chk( 100 === count( $day['ai_urls']['training'] ) - 1 && 2 === ( $day['ai_urls']['training']['(other)'] ?? 0 ), 'the 101st and later paths of a kind go to "(other)"' );

// 5. Rows over days.
$days = array(
	'20261201' => array( 'ai_urls' => array( 'training' => array( '/a/' => 2 ), 'search' => array( '/a/' => 1 ) ), 'bots' => array( 'GPTBot' => 2 ) ),
	'20261203' => array( 'ai_urls' => array( 'training' => array( '/a/' => 3, '/b/' => 1 ), 'user' => array( '/a/' => 5 ) ) ),
	'20261202' => array( 'ai_urls' => array( 'search' => array( '/b/' => 4 ) ) ),
);
$rows = insightweb_ai_crawl_rows( $days );
chk( 5 === $rows['/a/']['training'], 'training counts add across days (2 + 3)' );
chk( 1 === $rows['/a/']['search'] && 5 === $rows['/a/']['user'], 'search and user counts stay with their path' );
chk( 4 === $rows['/b/']['search'] && 1 === $rows['/b/']['training'], 'a path seen on one day only keeps its count' );
chk( '20261203' === $rows['/a/']['last'] && '20261203' === $rows['/b/']['last'], 'the last day is the newest day the path was seen' );
chk( 0 === $rows['/b/']['user'], 'a kind a path never had reads as 0' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
