<?php
/**
 * Backup retention on a real WordPress install (the Playground runner): the Keeping data row shows the period, the folder, the
 * number of backup files and their total size; the daily job applies the saved period to this site's real uploads folder; and
 * Delete backups now removes InsightWeb's own backups and nothing else in that folder. Runs under the runner (wp-suites.py).
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, WordPress.PHP.DiscouragedPHPFunctions -- a runner-driven test with WordPress loaded.
if ( ! function_exists( 'insightweb_backup_dir' ) ) {
	echo "FAIL the retention module is not loaded\n";
	return;
}

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

$up = wp_upload_dir( null, true ); // Creates the uploads folder on a fresh install.
$ok( empty( $up['error'] ) && is_dir( $up['basedir'] ), 'this site has an uploads folder' );
$dir = insightweb_backup_dir();
$ok( $up['basedir'] . '/wugweb-backups' === $dir, 'the folder is this site\'s uploads/wugweb-backups' );
wp_mkdir_p( $dir );
$day   = 86400;
$now   = time();
$old   = $dir . '/' . insightweb_backup_name( 'insightweb', $now - 400 * $day );
$fresh = $dir . '/' . insightweb_backup_name( 'insightweb', $now - 2 * $day );
$other = $dir . '/directoryweb-uninstall-' . gmdate( 'Ymd-His', $now - 400 * $day ) . '.jsonl.gz';
foreach ( array( $old, $fresh, $other ) as $f ) {
	file_put_contents( $f, str_repeat( 'x', 100 ) );
}

// 1. What the settings row shows: the period (keep by default), and the count and size of our files (the other plugin's is not counted).
$ok( 0 === insightweb_backup_keep_days(), 'the default period is keep until I delete them' );
$sum = insightweb_backup_summary( $dir );
$ok( 2 === $sum['count'] && 200 === $sum['bytes'], 'the summary counts our two files and their 200 bytes (' . $sum['count'] . ', ' . $sum['bytes'] . ')' );

// 2. Save a period, then the daily job applies it to this site's folder: the 400-day-old backup goes, the 2-day-old one stays.
$ok( true === insightweb_backup_keep_save( 90 ) && 90 === insightweb_backup_keep_days(), 'the period is saved as 90 days' );
$ok( false === insightweb_backup_keep_save( 45 ) && 90 === insightweb_backup_keep_days(), 'a period that is not offered is refused, and the saved one stays' );
$deleted = insightweb_backup_retention_daily( $now );
$ok( 1 === $deleted && ! file_exists( $old ) && file_exists( $fresh ), 'the daily job deletes the backup older than 90 days and keeps the newer one' );
$ok( file_exists( $other ), 'the other Wugweb plugin\'s backup in the same folder is not touched' );

// 3. Delete backups now: ours go, nothing else.
$ok( 1 === insightweb_backup_delete_all( $dir ) && ! file_exists( $fresh ), 'Delete backups now removes our remaining backup' );
$ok( file_exists( $other ), 'and still leaves the other plugin\'s backup' );
$ok( 0 === insightweb_backup_delete_all( '' ), 'with no folder, nothing is deleted and nothing fails' );

// Tidy: back to the default, and the other plugin's stand-in file is removed (it was only for this test).
insightweb_backup_keep_save( 0 );
@unlink( $other );

echo $fail ? "$fail FAILED\n" : "all ok\n";
