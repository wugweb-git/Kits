<?php
/**
 * Which database the connection is. MySQL is the default and keeps its statements as they are. An SQLite connection (the
 * Playground's test database) gets the SQLite form of the few statements that differ (audit A28). It is read from the
 * connection, so a site cannot change it with a setting.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** True when the database connection is SQLite: its driver class or its server says so. */
function insightweb_si_db_is_sqlite(): bool {
	global $wpdb;
	if ( ! is_object( $wpdb ) ) {
		return false;
	}
	if ( is_object( $wpdb->dbh ?? null ) && false !== stripos( get_class( $wpdb->dbh ), 'sqlite' ) ) {
		return true;
	}
	return method_exists( $wpdb, 'db_server_info' ) && false !== stripos( (string) $wpdb->db_server_info(), 'sqlite' );
}
