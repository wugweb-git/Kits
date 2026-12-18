<?php
/**
 * Backup retention (includes/core/backup-retention.php): the setting, the daily clean-up of InsightWeb's own uninstall backups,
 * "Delete backups now", and the count and size shown on the settings screen. Only files named exactly as insightweb_backup_name()
 * writes them are touched; the folder is shared with other Wugweb plugins, whose backups must stay.
 *
 * Usage: php plugins/insightweb/tests/backup-retention-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions, WordPress.NamingConventions.PrefixAllGlobals, Universal.Files.SeparateFunctionsFromOO -- a command-line test with WordPress stubs.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root   = dirname( __DIR__ );
$failed = 0;
$check  = function ( bool $ok, string $what ) use ( &$failed ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$failed;
	}
};

define( 'ABSPATH', $root . '/' );
$GLOBALS['iw_opt'] = array();
$GLOBALS['iw_hooks'] = array();
$GLOBALS['iw_up']  = sys_get_temp_dir() . '/iw-retention-' . getmypid();

function get_option( $name, $default = false ) {
	return $GLOBALS['iw_opt'][ $name ] ?? $default;
}
function update_option( $name, $value ) {
	$GLOBALS['iw_opt'][ $name ] = $value;
	return true;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['iw_hooks'][] = array( $hook, $callback, $priority );
	return true;
}
function wp_upload_dir( $time = null, $create = true ) {
	return array( 'basedir' => $GLOBALS['iw_up'], 'error' => false );
}
function wp_delete_file( $file ) {
	return @unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a test stand-in.
}

// Only the retention module is loaded, as on an ordinary request: it must bring in the name the writer uses by itself.
require $root . '/includes/core/backup-retention.php';

$day = 86400;
$now = 1800000000; // 15 Jan 2027, UTC.
$dir = insightweb_backup_dir();

// Fresh folder with the files a real site could have: ours, other plugins', and the folder's own files.
function iw_clean( string $path ): void {
	if ( is_dir( $path ) ) {
		foreach ( array_diff( scandir( $path ), array( '.', '..' ) ) as $entry ) {
			iw_clean( $path . '/' . $entry );
		}
		rmdir( $path );
	} elseif ( is_file( $path ) ) {
		unlink( $path );
	}
}
iw_clean( $GLOBALS['iw_up'] );
mkdir( $GLOBALS['iw_up'] . '/wugweb-backups', 0777, true );
$put = function ( string $name, int $bytes = 10 ) use ( $dir ): string {
	$path = $dir . '/' . $name;
	file_put_contents( $path, str_repeat( 'x', $bytes ) );
	return $path;
};
$stamp = function ( int $ago_days ) use ( $now ): string {
	return insightweb_backup_name( 'insightweb', $now - $ago_days * 86400 );
};

// 1. The setting. Keep until I delete them is the default and is what existing sites get; only the four choices are stored.
$check( 0 === insightweb_backup_keep_days(), 'the default is keep until the owner deletes them (0)' );
$check( false === insightweb_backup_keep_save( 45 ) && 0 === insightweb_backup_keep_days(), 'a period that is not offered is refused and nothing changes' );
$check( true === insightweb_backup_keep_save( 90 ) && 90 === insightweb_backup_keep_days(), 'a period that is offered is stored: 90 days' );
update_option( 'insightweb_backup_keep_days', 7 );
$check( 0 === insightweb_backup_keep_days(), 'a stored value that is not offered reads as keep until I delete them' );
insightweb_backup_keep_save( 0 );

// 2. The folder is the one the writer uses: uploads/wugweb-backups.
$check( $GLOBALS['iw_up'] . '/wugweb-backups' === $dir, 'the folder is uploads/wugweb-backups' );

// 3. The names: exactly the writer's name for this plugin, and nothing else.
$check( 1 === preg_match( insightweb_backup_pattern(), $stamp( 3 ) ), 'the writer\'s own name matches the pattern' );
foreach ( array(
	'directoryweb-uninstall-20270101-120000.jsonl.gz',
	'kits-core-uninstall-20270101-120000.jsonl.gz',
	'mailweb-uninstall-20270101-120000.jsonl.gz',
	'insightweb-uninstall-20270101-120000.jsonl',
	'insightweb-uninstall-20270101-120000.jsonl.gz.part',
	'insightweb-uninstall-2027-01-01.jsonl.gz',
	'my-insightweb-uninstall-20270101-120000.jsonl.gz',
	'index.php',
	'.htaccess',
) as $other ) {
	$check( 0 === preg_match( insightweb_backup_pattern(), $other ), 'the pattern does not match ' . $other );
}

// 4. The daily clean-up with a period of 30 days: an older file goes; a file exactly 30 days old stays (it is not older);
// a newer file stays; other plugins' files, a partial file, the folder's own files and a sub-folder all stay.
$old      = $put( $stamp( 31 ) );
$edge     = $put( $stamp( 30 ) );
$recent   = $put( $stamp( 2 ) );
$others   = array(
	$put( 'directoryweb-uninstall-20260101-120000.jsonl.gz' ),
	$put( 'kits-core-uninstall-20260101-120000.jsonl.gz' ),
	$put( 'mailweb-uninstall-20260101-120000.jsonl.gz' ),
	$put( 'insightweb-uninstall-20260101-120000.jsonl.gz.part' ),
	$put( 'notes.txt' ),
	$put( 'index.php' ),
	$put( '.htaccess' ),
);
mkdir( $dir . '/sub' );
$nested = $dir . '/sub/' . $stamp( 90 );
file_put_contents( $nested, 'x' );
foreach ( array_merge( array( $old, $edge, $recent, $nested ), $others ) as $path ) {
	touch( $path, $now - 400 * $day ); // The file's own time says 400 days: the name decides, so only the name's age counts.
}
$deleted = insightweb_backup_prune( $dir, 30, $now );
$check( 1 === $deleted, 'a period of 30 days deletes one backup (' . $deleted . ')' );
$check( ! file_exists( $old ), 'the backup 31 days old is deleted' );
$check( file_exists( $edge ), 'the backup exactly 30 days old is kept' );
$check( file_exists( $recent ), 'the backup 2 days old is kept' );
$check( array_reduce( $others, fn( $ok, $p ) => $ok && file_exists( $p ), true ), 'other plugins\' backups, the partial file and the folder\'s own files are kept' );
$check( file_exists( $nested ), 'a sub-folder is not searched' );

// 5. The daily job: keep until I delete them does nothing; a period runs.
$old_again = $put( $stamp( 400 ) );
$check( 0 === insightweb_backup_retention_daily( $now ) && file_exists( $old_again ), 'with keep until I delete them the daily job deletes nothing' );
insightweb_backup_keep_save( 365 );
$check( 1 === insightweb_backup_retention_daily( $now ) && ! file_exists( $old_again ), 'with 365 days a backup 400 days old is deleted by the daily job' );
$keep_300 = $put( $stamp( 300 ) );
$check( file_exists( $keep_300 ), 'with 365 days a backup 300 days old is kept' );
$check( (bool) array_filter( $GLOBALS['iw_hooks'], fn( $h ) => 'insightweb_daily' === $h[0] && 'insightweb_backup_retention_daily' === $h[1] ), 'the clean-up is booked on the daily event' );

// 6. Delete backups now: every finished backup of ours goes, nothing else; the count is returned.
insightweb_backup_keep_save( 0 );
$before = insightweb_backup_list( $dir );
$check( 3 === count( $before ), 'the list has our three finished backups (edge, recent, 300 days), and no other plugin\'s' );
$check( 30 === array_sum( array_column( $before, 'bytes' ) ), 'the list reports each size: 3 files of 10 bytes make 30 (' . array_sum( array_column( $before, 'bytes' ) ) . ')' );
$gone = insightweb_backup_delete_all( $dir );
$check( count( $before ) === $gone, 'Delete backups now removes every finished backup of ours (' . $gone . ')' );
$check( array() === insightweb_backup_list( $dir ), 'and none is left' );
$check( file_exists( $others[0] ) && file_exists( $others[3] ) && file_exists( $others[5] ), 'other plugins\' backups, the partial file and index.php are still there' );

iw_clean( $GLOBALS['iw_up'] );
echo $failed ? "$failed failed\n" : "all ok\n";
exit( $failed ? 1 : 0 );
