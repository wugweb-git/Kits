<?php
/**
 * The run log is written under a lock (audit A24, fixes after iw-research review):
 *
 * 1. A takeover of a stale lock is exclusive: it changes the stored lock only when the stored value is still the stale one
 *    this writer read, so two writers cannot both hold it.
 * 2. Each holder has its own token and releases only its own lock.
 * 3. A web request never sleeps on the lock: it tries once and writes either way. Cron and WP-CLI wait at most 1 second in total.
 * 4. A lock older than 15 seconds is stale.
 * 5. A daily run with a failed step logs as failed, naming the step.
 *
 * Plain PHP with stand-ins for WordPress; SQLite through PDO stands in for wp_options and the database.
 * Usage: php plugins/insightweb/tests/daily-run-lock-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
/** A stand-in object cache: get_option() returns what it holds, and it is only refreshed by this process's writes (A24). */
$GLOBALS['objcache'] = array();
function wp_cache_delete( $k, $g = '' ) { unset( $GLOBALS['objcache'][ $k ] ); return true; }
function wp_cache_set( $k, $v, $g = '', $t = 0 ) { $GLOBALS['objcache'][ $k ] = $v; return true; }
$GLOBALS['pdo'] = new PDO( 'sqlite::memory:' );
$GLOBALS['pdo']->exec( 'CREATE TABLE wp_options (option_id INTEGER PRIMARY KEY AUTOINCREMENT, option_name TEXT UNIQUE, option_value TEXT, autoload TEXT)' );
function get_option( $k, $d = false ) {
	if ( array_key_exists( $k, $GLOBALS['objcache'] ) ) {
		return $GLOBALS['objcache'][ $k ];
	}
	$s = $GLOBALS['pdo']->prepare( 'SELECT option_value FROM wp_options WHERE option_name = ?' );
	$s->execute( array( $k ) );
	$v = $s->fetchColumn();
	if ( false === $v ) {
		return $d;
	}
	return 0 === strpos( $v, 'a:' ) ? unserialize( $v ) : $v;
}
function add_option( $k, $v, $d = '', $a = 'yes' ) { $s = $GLOBALS['pdo']->prepare( 'INSERT OR IGNORE INTO wp_options (option_name, option_value, autoload) VALUES (?, ?, ?)' ); $s->execute( array( $k, (string) $v, $a ) ); return 1 === $s->rowCount(); }
function update_option( $k, $v, $a = null ) { $s = $GLOBALS['pdo']->prepare( 'INSERT OR REPLACE INTO wp_options (option_name, option_value, autoload) VALUES (?, ?, ?)' ); $s->execute( array( $k, is_array( $v ) ? serialize( $v ) : (string) $v, 'no' ) ); $GLOBALS['objcache'][ $k ] = $v; return true; }
function delete_option( $k ) { $s = $GLOBALS['pdo']->prepare( 'DELETE FROM wp_options WHERE option_name = ?' ); $s->execute( array( $k ) ); unset( $GLOBALS['objcache'][ $k ] ); return true; }
function stored( $k ) { return get_option( $k, null ); }

/** A stand-in for $wpdb with the three calls the lock and the run log make. $hook runs after a read: another writer. */
class TestDb {
	public $options = 'wp_options';
	public $hook    = null;
	public function prepare( $q, ...$a ) {
		if ( 1 === count( $a ) && is_array( $a[0] ) ) {
			$a = $a[0];
		}
		$i = 0;
		return preg_replace_callback(
			'/%[sdi]/',
			function ( $m ) use ( &$i, $a ) {
				$v = $a[ $i++ ];
				if ( '%i' === $m[0] ) {
					return $v;
				}
				if ( '%d' === $m[0] ) {
					return (string) (int) $v;
				}
				return $GLOBALS['pdo']->quote( (string) $v );
			},
			$q
		);
	}
	public function query( $sql ) {
		$s = $GLOBALS['pdo']->prepare( $sql );
		$s->execute();
		return $s->rowCount();
	}
	public function get_var( $sql ) {
		$v = $GLOBALS['pdo']->query( $sql )->fetchColumn();
		if ( $this->hook ) {
			$h          = $this->hook;
			$this->hook = null;
			$h();
		}
		return $v;
	}
}
global $wpdb;
$wpdb = new TestDb();

require_once dirname( __DIR__ ) . '/includes/db/run-log.php';

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};
$K   = INSIGHTWEB_SI_RUNS_LOCK;
$now = 1800000000;

// 4. Stale age is 15 seconds.
$t( 15 === INSIGHTWEB_SI_LOCK_STALE, 'stale: a lock is stale after 15 seconds' );

// 1-2. Take, hold, release; a stale lock is taken over and the old holder cannot release the new one.
$a = insightweb_si_lock_take( $K, $now );
$t( '' !== $a, 'take: a free lock is taken and returns the holder token' );
$t( '' === insightweb_si_lock_take( $K, $now + 5 ), 'take: a fresh lock is not taken' );
$t( '' === insightweb_si_lock_take( $K, $now + 14 ), 'take: a lock 14 seconds old is still held' );
$b = insightweb_si_lock_take( $K, $now + 20 );
$t( '' !== $b && $b !== $a, 'take: a lock 20 seconds old is taken over with a new token' );
insightweb_si_lock_release( $K, $a );
$t( null !== stored( $K ) && false !== strpos( (string) stored( $K ), $b ), 'release: the old holder cannot release the lock taken over from it' );
insightweb_si_lock_release( $K, $b );
$t( null === stored( $K ), 'release: the holder releases its own lock' );

// 1. A takeover is exclusive: another writer replaces the stale lock after this one has read it.
add_option( $K, ( $now - 30 ) . ':old', '', 'no' );
$wpdb->hook = function () use ( $K, $now ) {
	update_option( $K, $now . ':other', '', 'no' );
};
$lost = insightweb_si_lock_take( $K, $now );
$t( '' === $lost, 'takeover: a writer that read a stale lock loses when another writer took it first' );
$t( $now . ':other' === stored( $K ), 'takeover: the other writer keeps its lock' );
delete_option( $K );

// 3. A web request never sleeps; cron and WP-CLI wait at most 1 second in total.
$t( 0.0 === insightweb_si_lock_wait_budget(), 'budget: a web request waits 0 seconds' );
update_option( $K, $now . ':held', '', 'no' );
$start = microtime( true );
$got   = insightweb_si_with_lock( $K, fn() => 'wrote' );
$took  = microtime( true ) - $start;
$t( 'wrote' === $got && $took < 0.05, 'web: a held lock does not sleep; the write goes through at once' );
$t( $now . ':held' === stored( $K ), 'web: a write without the lock leaves the holder\'s lock as it was' );
delete_option( $K );

$php = escapeshellarg( PHP_BINARY );
$dir = escapeshellarg( dirname( __DIR__ ) . '/includes/db/run-log.php' );
foreach ( array( 'DOING_CRON', 'WP_CLI' ) as $ctx ) {
	$out = (string) shell_exec( $php . ' -r ' . escapeshellarg( "define('ABSPATH','/'); define('$ctx', true); require $dir; echo insightweb_si_lock_wait_budget();" ) );
	$t( '1' === trim( $out ) || '1.0' === trim( $out ), "budget: $ctx allows at most 1 second in total (got '" . trim( $out ) . "')" );
}

// 6. A run-log write merges into the log as the database holds it, not as a stale object cache holds it (A24, follow-up).
update_option( INSIGHTWEB_SI_RUNS, array( 'a' => 'entry a' ), false );
// Another writer stores its entry straight in the database; this process's object cache is not told.
$GLOBALS['pdo']->prepare( 'UPDATE wp_options SET option_value = ? WHERE option_name = ?' )->execute( array( serialize( array( 'a' => 'entry a', 'b' => 'entry b' ) ), INSIGHTWEB_SI_RUNS ) );
insightweb_si_runs_update( function ( $runs ) { $runs['c'] = 'entry c'; return $runs; } );
$final = unserialize( (string) $GLOBALS['pdo']->query( 'SELECT option_value FROM wp_options WHERE option_name = \'' . INSIGHTWEB_SI_RUNS . '\'' )->fetchColumn() );
$t( is_array( $final ) && 'entry b' === ( $final['b'] ?? null ) && 'entry c' === ( $final['c'] ?? null ), 'stale cache: a locked write keeps another writer\'s entry (b) and adds its own (c)' );
$t( is_array( $GLOBALS['objcache'][ INSIGHTWEB_SI_RUNS ] ?? null ) && 'entry c' === ( $GLOBALS['objcache'][ INSIGHTWEB_SI_RUNS ]['c'] ?? null ), 'stale cache: the object cache then holds the new log' );

// 5. Daily failures name the step.
$t( '' === insightweb_si_daily_failure_text( array() ), 'daily: no failed step, nothing to log as failed' );
$one = insightweb_si_daily_failure_text( array( 'topics' => 'table locked' ) );
$t( false !== strpos( $one, 'Topics' ) && false !== strpos( $one, 'table locked' ), 'daily: a failed topics step is named with its message' );
$two = insightweb_si_daily_failure_text( array( 'roles' => 'no seed', 'priorities' => 'division by zero' ) );
$t( false !== strpos( $two, 'Keyword roles: no seed' ) && false !== strpos( $two, 'Priorities: division by zero' ), 'daily: two failed steps are both named' );

$root = dirname( __DIR__ ) . '/includes/';
$log  = (string) file_get_contents( $root . 'db/run-log.php' );
$imp  = (string) file_get_contents( $root . 'imports/imports.php' );
$cron = (string) file_get_contents( $root . 'cron/cron.php' );
$t( 1 === substr_count( $log, 'update_option( INSIGHTWEB_SI_RUNS,' ), 'run log: the only direct write is the locked one' );
$t( false === strpos( $imp, 'update_option( INSIGHTWEB_SI_RUNS' ), 'run log: the imports seed writes through the lock' );
$t( false !== strpos( $cron, "insightweb_si_run_fail( 'roles', \$failed_text )" ), 'daily: a failed step logs the run as failed' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
