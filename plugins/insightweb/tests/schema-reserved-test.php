<?php
/**
 * The table definitions, without WordPress or a database:
 *
 * 1. No column or index in any CREATE TABLE of the plugin (includes/db/schema.php, includes/db/keyword-table.php,
 *    public/visitors.php) is a MySQL 8 / 9 or MariaDB reserved word. dbDelta does not report a statement MySQL refuses:
 *    schema 6 named a rec_history column explain and the table was never created (test.wugweb.com, 7 Dec 2026).
 * 2. The installer records the version only after checking that every table exists, and the check finds what is missing.
 * 3. The recommendation records need all five tables, and the repair of the history copies only into an issue with none.
 *
 * Usage: php plugins/insightweb/tests/schema-reserved-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( '__' ) ) {
	function __( $s ) {
		return $s;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		return $value;
	}
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
require_once __DIR__ . '/../includes/db/schema.php';
require_once __DIR__ . '/../includes/functions/rec-sources.php';
require_once __DIR__ . '/../includes/functions/recommendation-log.php';

$sr_fail = 0;
const INSIGHTWEB_REC_TABLES_TEST = array( 'rec_issues', 'rec_attempts', 'rec_observations', 'rec_history', 'rec_links' );
function sr_chk( $ok, $what ) {
	global $sr_fail;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	$sr_fail += $ok ? 0 : 1;
}

/**
 * Reserved words of MySQL 8.0, 8.4 and 9.x (the (R) entries of "Keywords and Reserved Words") and of MariaDB 10 and 11.
 * A name on this list must be quoted in SQL; dbDelta never quotes, so none may be used.
 */
function sr_reserved(): array {
	$words = 'accessible add all alter analyze and as asc asensitive before between bigint binary blob both by call cascade case change char character check collate column condition constraint continue convert create cross cube cume_dist current_date current_role current_time current_timestamp current_user cursor database databases day_hour day_microsecond day_minute day_second dec decimal declare default delayed delete delete_domain_id dense_rank desc describe deterministic distinct distinctrow div do_domain_ids double drop dual each else elseif empty enclosed escaped except exists exit explain false fetch first_value float float4 float8 for force foreign from fulltext function general generated get grant group grouping groups having high_priority hour_microsecond hour_minute hour_second if ignore ignore_domain_ids ignore_server_ids in index infile inner inout insensitive insert int int1 int2 int3 int4 int8 integer intersect interval into io_after_gtids io_before_gtids is iterate join json_table key keys kill lag last_value lateral lead leading leave left like limit linear lines load localtime localtimestamp lock long longblob longtext loop low_priority manual master_bind master_heartbeat_period master_ssl_verify_server_cert match maxvalue mediumblob mediumint mediumtext middleint minute_microsecond minute_second mod modifies natural not no_write_to_binlog nth_value ntile null numeric of offset on optimize optimizer_costs option optionally or order out outer outfile over page_checksum parallel parse_vcol_expr partition percent_rank position precision primary procedure purge range rank read reads read_write real recursive ref_system_id references regexp release rename repeat replace require resignal restrict return returning revoke right rlike row row_number rows schema schemas second_microsecond select sensitive separator set show signal slow smallint spatial specific sql sql_big_result sql_calc_found_rows sql_small_result sqlexception sqlstate sqlwarning ssl starting stats_auto_recalc stats_persistent stats_sample_pages stored straight_join system table terminated then tinyblob tinyint tinytext to trailing trigger true undo union unique unlock unsigned update usage use using utc_date utc_time utc_timestamp values varbinary varchar varcharacter varying vector virtual when where while window with write xor year_month zerofill';
	return array_flip( preg_split( '/\s+/', $words ) );
}

/**
 * Every CREATE TABLE body in a PHP file, as [first line, names]: the first word of each column line and each index name.
 *
 * @return array<int,array{0:string,1:string[]}>
 */
function sr_tables_in( string $file ): array {
	$src = (string) file_get_contents( $file );
	$out = array();
	if ( ! preg_match_all( '/CREATE TABLE\s+(.+?)\s*\(\s*\n(.*?)\n\s*\)\s*[\'"{.]/s', $src, $m, PREG_SET_ORDER ) ) {
		return $out;
	}
	foreach ( $m as $t ) {
		$names = array();
		foreach ( preg_split( '/\n/', $t[2] ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(?:PRIMARY\s+KEY|UNIQUE\s+KEY|KEY|INDEX|FULLTEXT\s+KEY)\s*([A-Za-z_][A-Za-z0-9_]*)?\s*\(/i', $line, $k ) ) {
				if ( ! empty( $k[1] ) ) {
					$names[] = $k[1];
				}
				continue;
			}
			if ( preg_match( '/^([A-Za-z_][A-Za-z0-9_]*)\s/', $line, $c ) ) {
				$names[] = $c[1];
			}
		}
		$out[] = array( $t[1], $names );
	}
	return $out;
}

// 1. Reserved words.
$sr_words  = sr_reserved();
$sr_files  = array( 'includes/db/schema.php', 'includes/db/keyword-table.php', 'public/visitors.php' );
$sr_tables = 0;
$sr_names  = 0;
$sr_bad    = array();
foreach ( $sr_files as $f ) {
	foreach ( sr_tables_in( __DIR__ . '/../' . $f ) as $t ) {
		++$sr_tables;
		$sr_names += count( $t[1] );
		foreach ( $t[1] as $n ) {
			if ( isset( $sr_words[ strtolower( $n ) ] ) ) {
				$sr_bad[] = $f . ' ' . $t[0] . '.' . $n;
			}
		}
	}
}
sr_chk( isset( $sr_words['explain'], $sr_words['rank'], $sr_words['groups'], $sr_words['window'], $sr_words['lead'], $sr_words['of'] ), 'the reserved list has the words that bite (explain, rank, groups, window, lead, of)' );
sr_chk( $sr_tables >= 13 && $sr_names > 100, "every CREATE TABLE is read ($sr_tables tables, $sr_names columns and indexes)" );
sr_chk( array() === $sr_bad, 'no column or index is a MySQL or MariaDB reserved word' . ( $sr_bad ? ': ' . implode( ', ', $sr_bad ) : '' ) );
$sr_hist = array();
foreach ( sr_tables_in( __DIR__ . '/../includes/db/schema.php' ) as $t ) {
	if ( '{$rh}' === $t[0] ) {
		$sr_hist = $t[1];
	}
}
sr_chk( in_array( 'explanation', $sr_hist, true ) && ! in_array( 'explain', $sr_hist, true ), 'rec_history keeps the explanation in a column named explanation' );
sr_chk( sr_tables_in( '/dev/null' ) === array() && array( array( 'x', array( 'id', 'rank', 'k' ) ) ) === sr_tables_in_text( "CREATE TABLE x (\n id int,\n rank int,\n PRIMARY KEY  (id),\n KEY k (rank)\n ) {\$c};\"" ), 'the reader finds columns and index names, so a reserved word in either is caught' );

/** The reader on a string (for its own check). */
function sr_tables_in_text( string $sql ): array {
	$f = tempnam( sys_get_temp_dir(), 'iwsr' );
	file_put_contents( $f, $sql );
	$r = sr_tables_in( $f );
	unlink( $f );
	return $r;
}

// 2. The installer.
$sr_schema = (string) file_get_contents( __DIR__ . '/../includes/db/schema.php' );
sr_chk( 1 === preg_match( "/const INSIGHTWEB_SI_DB_VERSION = '(\d+)'/", $sr_schema, $sr_v ) && (int) $sr_v[1] >= 7, 'schema version is at least 7, so a site that recorded 6 without rec_history runs dbDelta again' );
$sr_check  = strpos( $sr_schema, 'insightweb_si_missing_tables( insightweb_si_table_names(), true )' );
$sr_record = strpos( $sr_schema, 'update_option( INSIGHTWEB_SI_DB_OPTION, INSIGHTWEB_SI_DB_VERSION' );
sr_chk( false !== $sr_check && false !== $sr_record && $sr_check < $sr_record && false !== strpos( substr( $sr_schema, $sr_check, $sr_record - $sr_check ), 'return;' ), 'the installer checks every table before it records the version, and returns without recording when one is missing' );
sr_chk( 1 === substr_count( $sr_schema, 'update_option( INSIGHTWEB_SI_DB_OPTION' ), 'the version is recorded in one place only' );
$sr_names_list = insightweb_si_table_names();
$sr_created    = array();
foreach ( sr_tables_in( __DIR__ . '/../includes/db/schema.php' ) as $t ) {
	$sr_created[] = $t[0];
}
sr_chk( 11 === count( $sr_names_list ) && 11 === count( $sr_created ) && in_array( 'psi_backup', $sr_names_list, true ) && array_intersect( INSIGHTWEB_REC_TABLES_TEST, $sr_names_list ) === INSIGHTWEB_REC_TABLES_TEST, 'the installer creates eleven tables and checks all eleven, the five recommendation tables and the PageSpeed backup among them' );
$sr_want = array(
	'rec_issues'  => 'wp_insightweb_rec_issues',
	'rec_history' => 'wp_insightweb_rec_history',
	'obs'         => 'wp_insightweb_obs',
);
sr_chk( array( 'rec_history' ) === insightweb_si_missing_from( $sr_want, array( 'wp_insightweb_rec_issues', 'wp_insightweb_obs', 'wp_insightweb_rec_links' ) ), 'the check names the table that is missing (rec_history on test.wugweb.com)' );
sr_chk( array() === insightweb_si_missing_from( $sr_want, array( 'WP_INSIGHTWEB_REC_ISSUES', 'wp_insightweb_rec_history', 'wp_insightweb_obs' ) ), 'nothing missing when all exist, case ignored' );
sr_chk( array_keys( $sr_want ) === insightweb_si_missing_from( $sr_want, array() ), 'every table missing on an empty database' );

// 3. The records and the repair.
$sr_store = (string) file_get_contents( __DIR__ . '/../includes/db/rec-store.php' );
sr_chk( false !== strpos( $sr_store, "const INSIGHTWEB_REC_TABLES = array( 'rec_issues', 'rec_attempts', 'rec_observations', 'rec_history', 'rec_links' );" ) && 1 === preg_match( '/function insightweb_rec_ready\(\): bool \{\s*return [^;]*insightweb_rec_tables_ready\(\)/', $sr_store ), 'the records are ready only when all five tables exist' );
sr_chk( false !== strpos( $sr_store, "'explain' => 'explanation'" ) && false === strpos( $sr_store, "'explain' => 'explain'" ), 'the history write puts the explanation in the explanation column' );
$sr_mig = (string) file_get_contents( __DIR__ . '/../includes/core/migrate.php' );
sr_chk( false !== strpos( $sr_mig, '! insightweb_rec_tables_ready()' ) && false !== strpos( $sr_mig, 'insightweb_rec_needs_history_fill(' ) && false !== strpos( $sr_mig, 'INSIGHTWEB_REC_FILL_OPTION' ), 'the migration waits for all five tables and fills the history of issues copied without it' );
$sr_m = insightweb_rec_from_legacy(
	'abcdef012345',
	array(
		'state'   => 'done',
		'type'    => 'striking',
		'target'  => 'best term',
		'at'      => 1764000000,
		'before'  => array( 'clicks' => 3 ),
		'after'   => array( 'clicks' => 9 ),
		'result'  => 'better',
		'checked' => 1765000000,
	)
);
sr_chk( insightweb_rec_needs_history_fill( $sr_m['history'], 0 ), 'an issue copied without its history gets it' );
sr_chk( ! insightweb_rec_needs_history_fill( $sr_m['history'], 4 ) && ! insightweb_rec_needs_history_fill( $sr_m['history'], 1 ), 'an issue with any history gets nothing, so a second run adds no row' );
sr_chk( ! insightweb_rec_needs_history_fill( array(), 0 ), 'an entry with no history (an open issue) writes nothing' );

// Run on its own, or from tests/run.php (which keeps the count in $GLOBALS['iw_fail']).
if ( isset( $GLOBALS['iw_fail'] ) ) {
	$GLOBALS['iw_fail'] += $sr_fail;
	echo $sr_fail ? "$sr_fail failed (table definitions)\n" : "table definitions: all ok\n";
} else {
	echo $sr_fail ? "$sr_fail failed\n" : "all ok\n";
	exit( $sr_fail ? 1 : 0 );
}
