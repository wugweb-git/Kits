<?php
/**
 * Backup retention: how long InsightWeb's own uninstall backups are kept in uploads/wugweb-backups. The default is keep until
 * the owner deletes them, which is what every site has today. A period (30, 90 or 365 days) makes the daily job delete the
 * backups older than that, while the plugin is installed. Only files named as insightweb_backup_name() writes them are touched:
 * the folder is shared with other Wugweb plugins, which write their own backups there with their own names.
 *
 * Limit: once the plugin is deleted nothing runs any more, so the last backup it wrote stays in that folder until the site
 * owner removes it. The settings screen says where it is.
 *
 * Multisite: the option and the folder are per site, as the switch that writes the backup is. The daily job runs in each site.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The name the writer uses (insightweb_backup_name()). The writer is loaded only by the uninstall, so an ordinary request
// (the daily job, the settings screen) brings it in here, so both sides use one name.
require_once __DIR__ . '/uninstall-backup.php';

const INSIGHTWEB_BACKUP_KEEP_OPTION = 'insightweb_backup_keep_days';

/** The periods the setting offers, in days. 0 is keep until the owner deletes the backups (the default). */
function insightweb_backup_keep_choices(): array {
	return array( 0, 30, 90, 365 );
}

/** The stored period for this site. Anything not offered reads as keep. */
function insightweb_backup_keep_days(): int {
	$days = (int) get_option( INSIGHTWEB_BACKUP_KEEP_OPTION, 0 );
	return in_array( $days, insightweb_backup_keep_choices(), true ) ? $days : 0;
}

/** Stores a period. Returns false, and stores nothing, when the period is not one the setting offers. */
function insightweb_backup_keep_save( int $days ): bool {
	if ( ! in_array( $days, insightweb_backup_keep_choices(), true ) ) {
		return false;
	}
	update_option( INSIGHTWEB_BACKUP_KEEP_OPTION, $days );
	return true;
}

/** The folder the uninstall backup is written to on this site: uploads/wugweb-backups, or '' when there is no uploads folder. */
function insightweb_backup_dir(): string {
	$up = wp_upload_dir( null, false );
	if ( ! empty( $up['error'] ) || empty( $up['basedir'] ) ) {
		return '';
	}
	return rtrim( (string) $up['basedir'], '/\\' ) . '/wugweb-backups';
}

/**
 * The name of a finished backup of this plugin, as insightweb_backup_name() writes it (the capture is the time stamp).
 * A partial file (.part) is not a finished backup and is not matched.
 */
function insightweb_backup_pattern(): string {
	return '/^insightweb-uninstall-(\d{8}-\d{6})\.jsonl\.gz$/';
}

/**
 * This plugin's finished backups in a folder, oldest first: each with its name, path, size in bytes and the Unix time its
 * name records. Only the folder itself is read, never a sub-folder.
 *
 * @param string $dir The folder ('' gives none).
 * @return array<int, array{name: string, path: string, bytes: int, time: int}>
 */
function insightweb_backup_list( string $dir ): array {
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return array();
	}
	$out = array();
	foreach ( (array) scandir( $dir ) as $name ) {
		if ( ! preg_match( insightweb_backup_pattern(), $name, $m ) ) {
			continue;
		}
		$path = $dir . '/' . $name;
		$when = DateTimeImmutable::createFromFormat( '!Ymd-His', $m[1], new DateTimeZone( 'UTC' ) );
		if ( ! is_file( $path ) || false === $when ) {
			continue;
		}
		$out[] = array(
			'name'  => $name,
			'path'  => $path,
			'bytes' => (int) filesize( $path ),
			'time'  => $when->getTimestamp(),
		);
	}
	usort( $out, static fn( $a, $b ) => $a['time'] <=> $b['time'] );
	return $out;
}

/** Deletes one file and says whether it is gone. */
function insightweb_backup_remove( string $path ): bool {
	wp_delete_file( $path );
	return ! file_exists( $path );
}

/**
 * Deletes this plugin's backups older than the period: a backup exactly that old stays. Returns how many were deleted; a
 * period of 0 deletes nothing.
 *
 * @param string $dir  The folder.
 * @param int    $days The period in days.
 * @param int    $now  The Unix time to measure from.
 */
function insightweb_backup_prune( string $dir, int $days, int $now ): int {
	if ( $days <= 0 ) {
		return 0;
	}
	$limit   = $now - $days * 86400;
	$deleted = 0;
	foreach ( insightweb_backup_list( $dir ) as $backup ) {
		if ( $backup['time'] < $limit && insightweb_backup_remove( $backup['path'] ) ) {
			++$deleted;
		}
	}
	return $deleted;
}

/** The daily job: applies this site's period to its own folder. Returns how many backups it deleted. */
function insightweb_backup_retention_daily( int $now = 0 ): int {
	$days = insightweb_backup_keep_days();
	if ( 0 === $days ) {
		return 0;
	}
	return insightweb_backup_prune( insightweb_backup_dir(), $days, $now > 0 ? $now : time() );
}

/** "Delete backups now": every finished backup of this plugin in the folder. Returns how many were deleted. */
function insightweb_backup_delete_all( string $dir ): int {
	$deleted = 0;
	foreach ( insightweb_backup_list( $dir ) as $backup ) {
		if ( insightweb_backup_remove( $backup['path'] ) ) {
			++$deleted;
		}
	}
	return $deleted;
}

/** The count and total size of this plugin's backups in the folder, for the settings screen. */
function insightweb_backup_summary( string $dir ): array {
	$list = insightweb_backup_list( $dir );
	return array(
		'count' => count( $list ),
		'bytes' => (int) array_sum( array_column( $list, 'bytes' ) ),
	);
}

add_action( 'insightweb_daily', 'insightweb_backup_retention_daily', 30 );
