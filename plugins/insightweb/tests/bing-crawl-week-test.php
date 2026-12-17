<?php
/**
 * Server tab, Bing crawl by week, on the newer SQLite driver (WP_MySQL_On_SQLite, WordPress Playground 7.x).
 *
 * That driver has no YEARWEEK, so the weekly query failed there ("no such function: YEARWEEK"). For that driver the week is
 * its Monday, DATE_SUB(d, INTERVAL WEEKDAY(d) DAY), which the driver runs and which groups and orders by week the same way.
 * MySQL and the older SQLite driver keep the statement exactly as it was.
 *
 * Usage: php plugins/insightweb/tests/bing-crawl-week-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function add_action() {}
function __( $s, $d = '' ) { return $s; }
function esc_html__( $s, $d = '' ) { return $s; }
function insightweb_si_ready() { return true; }
function insightweb_si_table( $n ) { return 'wp_insightweb_' . $n; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
class WP_MySQL_On_SQLite {}
class Rec_wpdb {
	public $dbh;
	public $sql = '';
	public function __construct( $dbh ) { $this->dbh = $dbh; }
	public function db_server_info() { return $this->dbh instanceof WP_MySQL_On_SQLite ? '8.0.38-mysql-on-sqlite-3.2.1' : '8.0.36'; }
	public function prepare( $q, ...$a ) { $this->sql = vsprintf( str_replace( '%i', '`%s`', $q ), $a ); return $this->sql; }
	public function get_results( $q ) { return array(); }
}

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$root = dirname( __DIR__ );
require_once $root . '/includes/db/dialect.php';
require_once $root . '/admin/sections/server/bing-crawl.php';

function weekly_sql( $dbh ) {
	$GLOBALS['wpdb'] = new Rec_wpdb( $dbh );
	ob_start();
	insightweb_section_server_bing_crawl();
	ob_end_clean();
	return $GLOBALS['wpdb']->sql;
}

$from  = ( new DateTimeImmutable( 'today', new DateTimeZone( 'UTC' ) ) )->modify( '-84 days' )->format( 'Y-m-d' );
$mysql = "SELECT YEARWEEK(d, 3) wk, MIN(d) since, MAX(d) last, SUM(IF(metric = 'crawl-pages', value, 0)) pages, SUM(IF(metric = 'crawl-errors', value, 0)) errors, SUM(IF(metric = 'code-4xx', value, 0)) c4, SUM(IF(metric = 'code-5xx', value, 0)) c5, SUM(IF(metric = 'robots-blocked', value, 0)) robots, MAX(IF(metric = 'in-index', value, 0)) idx FROM `wp_insightweb_obs` WHERE src = 'bing' AND period = 'day' AND metric IN ('crawl-pages', 'crawl-errors', 'code-4xx', 'code-5xx', 'robots-blocked', 'in-index') AND d >= {$from} GROUP BY wk ORDER BY wk DESC LIMIT 12";

chk( $mysql === weekly_sql( new stdClass() ), 'mysql: the statement is exactly the one it was' );

$driver = weekly_sql( new WP_MySQL_On_SQLite() );
chk( '' !== $driver, 'the new driver gets a statement' );
chk( false === stripos( $driver, 'YEARWEEK' ), 'the new driver: no YEARWEEK' );
chk( false !== strpos( $driver, 'DATE_SUB(d, INTERVAL WEEKDAY(d) DAY) wk' ), 'the new driver: the week is its Monday' );
chk( str_replace( 'DATE_SUB(d, INTERVAL WEEKDAY(d) DAY) wk', 'YEARWEEK(d, 3) wk', $driver ) === $mysql, 'the new driver: nothing else in the statement changes' );

class WP_SQLite_Driver {}
chk( $mysql === weekly_sql( new WP_SQLite_Driver() ), 'the older SQLite driver keeps the original statement (it was not reported to fail)' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
