<?php
/**
 * SourceWeb's own keyword store: the table {prefix}sourceweb_keywords (one record per normalised keyword with its roles,
 * other spellings, Google News search settings and the dismissed flag) and its map table {prefix}sourceweb_kw_map
 * (kw_id, kind, value; kind "category" is a category slug, "section" a post type). Nothing else writes to them and no
 * other plugin is needed. The rules (normal form, role check, spellings) are in keyword-store-model.php.
 *
 * - Created by dbDelta on activation, and again when the version below changes (checked on admin and REST requests; one
 *   autoloaded option read when nothing changed). Nothing is dropped or migrated from any other plugin's table.
 * - Every write to a record fires the action sourceweb_kw_saved( $id, $changed ), which clears the caches and rebuilds the
 *   mirrors (keywords-admin.php).
 * - Removed at uninstall when the data-delete switch is on (uninstall.php).
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/keyword-store-model.php';

const SOURCEWEB_KW_DB_VERSION = '1';
const SOURCEWEB_KW_DB_OPTION  = 'sourceweb_kw_db';

/**
 * Full name of a keyword table.
 *
 * @param string $name keywords or kw_map.
 */
function sourceweb_kw_table( string $name = 'keywords' ): string {
	global $wpdb;
	return $wpdb->prefix . ( 'kw_map' === $name ? 'sourceweb_kw_map' : 'sourceweb_keywords' );
}

/** Current time in MySQL format, site time zone. */
function sourceweb_kw_now(): string {
	return current_time( 'mysql' );
}

/** Create or update the keyword table and its map table when the version changes. Cheap when nothing changed. */
function sourceweb_kw_install(): void {
	if ( get_option( SOURCEWEB_KW_DB_OPTION ) === SOURCEWEB_KW_DB_VERSION ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	$k = sourceweb_kw_table( 'keywords' );
	$m = sourceweb_kw_table( 'kw_map' );
	dbDelta(
		"CREATE TABLE {$k} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		norm varchar(191) NOT NULL,
		label varchar(255) NOT NULL DEFAULT '',
		roles int(10) unsigned NOT NULL DEFAULT 0,
		variants text NULL,
		query varchar(500) NOT NULL DEFAULT '',
		feed_id varchar(100) NOT NULL DEFAULT '',
		search_on tinyint(1) NOT NULL DEFAULT 1,
		dismissed tinyint(1) NOT NULL DEFAULT 0,
		src_note text NULL,
		created datetime NOT NULL,
		updated datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY norm (norm),
		KEY roles (roles)
		) {$c};"
	);
	dbDelta(
		"CREATE TABLE {$m} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		kw_id bigint(20) unsigned NOT NULL,
		kind varchar(16) NOT NULL,
		value varchar(191) NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY kw_kind_value (kw_id,kind,value),
		KEY kind_value (kind,value)
		) {$c};"
	);
	update_option( SOURCEWEB_KW_DB_OPTION, SOURCEWEB_KW_DB_VERSION, true ); // Autoloaded: checked on every admin and REST request.
}
add_action( 'admin_init', 'sourceweb_kw_install', 1 );
add_action( 'rest_api_init', 'sourceweb_kw_install', 1 );
if ( defined( 'SOURCEWEB_FILE' ) ) {
	register_activation_hook( SOURCEWEB_FILE, 'sourceweb_kw_install' );
}

/** Whether the table is at the current version (the install may not have run yet). */
function sourceweb_kw_ready(): bool {
	return get_option( SOURCEWEB_KW_DB_OPTION ) === SOURCEWEB_KW_DB_VERSION;
}

/**
 * A record as an array: other spellings as a list, the migration note decoded. SourceWeb's store holds English words
 * only, so every record says lang en (the models that tell languages apart read it).
 *
 * @param object|array $r Row.
 * @return array
 */
function sourceweb_kw_decode( $r ) {
	$r              = (array) $r;
	$r['id']        = (int) ( $r['id'] ?? 0 );
	$r['roles']     = (int) ( $r['roles'] ?? 0 );
	$r['search_on'] = (int) ( $r['search_on'] ?? 1 );
	$r['dismissed'] = (int) ( $r['dismissed'] ?? 0 );
	$r['lang']      = 'en';
	$r['variants']  = sourceweb_kw_variants_list( (string) ( $r['variants'] ?? '' ) );
	$src            = json_decode( (string) ( $r['src_note'] ?? '' ), true );
	$r['src']       = is_array( $src ) ? $src : array();
	return $r;
}

/**
 * Records with any of these roles (all records for 0), each with its category and section maps.
 *
 * @param int $mask Role bits (0: every record).
 * @return array[] id => record.
 */
function sourceweb_kw_rows( $mask = SOURCEWEB_KW_WORKER_ROLES ) {
	global $wpdb;
	$k    = sourceweb_kw_table( 'keywords' );
	$args = $mask ? array( $k, (int) $mask ) : array( $k );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fixed SQL; placeholders match $args.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, norm, label, roles, variants, query, feed_id, search_on, dismissed, src_note FROM %i WHERE 1=1' . ( $mask ? ' AND roles & %d' : '' ) . ' ORDER BY id', $args ), ARRAY_A );
	return sourceweb_kw_attach_maps( $rows );
}

/**
 * Rows decoded (sourceweb_kw_decode) and given their category and section maps, by id.
 *
 * @param array $rows Rows as read.
 * @return array[] id => record.
 */
function sourceweb_kw_attach_maps( array $rows ) {
	$out = array();
	foreach ( $rows as $r ) {
		$r               = sourceweb_kw_decode( $r );
		$r['categories'] = array();
		$r['sections']   = array();
		$out[ $r['id'] ] = $r;
	}
	foreach ( sourceweb_kw_maps( array_keys( $out ) ) as $m ) {
		if ( isset( $out[ $m['kw_id'] ] ) ) {
			$out[ $m['kw_id'] ][ 'category' === $m['kind'] ? 'categories' : 'sections' ][] = $m['value'];
		}
	}
	return $out;
}

/**
 * One record by id (with its maps), or null.
 *
 * @param int $id Record id.
 * @return array|null
 */
function sourceweb_kw_get( $id ) {
	global $wpdb;
	$k = sourceweb_kw_table( 'keywords' );
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT id, norm, label, roles, variants, query, feed_id, search_on, dismissed, src_note FROM %i WHERE id = %d', $k, (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $r ) {
		return null;
	}
	$out = sourceweb_kw_attach_maps( array( $r ) );
	return reset( $out );
}

/**
 * The id of the record with this normal form, or 0.
 *
 * @param string $norm sourceweb_kw_norm() form.
 * @return int
 */
function sourceweb_kw_id_by_norm( $norm ) {
	global $wpdb;
	$k = sourceweb_kw_table( 'keywords' );
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE norm = %s', $k, (string) $norm ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Map rows of these records.
 *
 * @param int[] $ids Record ids.
 * @return array[] kw_id, kind, value.
 */
function sourceweb_kw_maps( array $ids ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
	if ( ! $ids || ! sourceweb_kw_ready() ) {
		return array();
	}
	$m   = sourceweb_kw_table( 'kw_map' );
	$out = array();
	foreach ( array_chunk( $ids, 500 ) as $chunk ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %d per id.
		$out = array_merge( $out, (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kw_id, kind, value FROM %i WHERE kw_id IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ') ORDER BY id', array_merge( array( $m ), $chunk ) ), ARRAY_A ) );
	}
	foreach ( $out as $i => $r ) {
		$out[ $i ]['kw_id'] = (int) $r['kw_id'];
	}
	return $out;
}

/**
 * Create a record (or return the one with the same normal form). Roles go through sourceweb_kw_set_roles() afterwards.
 *
 * @param string $label  Phrase as written.
 * @param array  $fields Other columns to set on a new record (variants as a list, query, feed_id, search_on, dismissed, src_note).
 * @return int Record id (0 when the phrase is empty or the insert failed).
 */
function sourceweb_kw_create( $label, array $fields = array() ) {
	global $wpdb;
	$label = trim( (string) $label );
	$norm  = sourceweb_kw_norm( $label );
	if ( '' === $norm ) {
		return 0;
	}
	$id = sourceweb_kw_id_by_norm( $norm );
	if ( $id ) {
		return $id;
	}
	$now = sourceweb_kw_now();
	$row = array(
		'norm'    => $norm,
		'label'   => mb_substr( $label, 0, 255 ),
		'roles'   => 0,
		'created' => $now,
		'updated' => $now,
	);
	foreach ( array( 'query', 'feed_id', 'src_note' ) as $f ) {
		if ( isset( $fields[ $f ] ) ) {
			$row[ $f ] = (string) $fields[ $f ];
		}
	}
	foreach ( array( 'search_on', 'dismissed' ) as $f ) {
		if ( isset( $fields[ $f ] ) ) {
			$row[ $f ] = (int) $fields[ $f ];
		}
	}
	if ( isset( $fields['variants'] ) ) {
		$row['variants'] = implode( "\n", sourceweb_kw_variants_list( $fields['variants'] ) );
	}
	if ( false === $wpdb->insert( sourceweb_kw_table( 'keywords' ), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 0;
	}
	return (int) $wpdb->insert_id;
}

/**
 * Set roles on a record: the one role setter. Refuses Include with Exclude (sourceweb_kw_roles_check()).
 *
 * @param int $id     Record id.
 * @param int $add    Bits to add.
 * @param int $remove Bits to remove.
 * @return int|WP_Error The new roles, or why nothing changed.
 */
function sourceweb_kw_set_roles( $id, $add, $remove = 0 ) {
	global $wpdb;
	$k   = sourceweb_kw_table( 'keywords' );
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT roles FROM %i WHERE id = %d', $k, (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $row ) {
		return new WP_Error( 'sourceweb_kw_missing', 'No such keyword.' );
	}
	list( $new, $why ) = sourceweb_kw_roles_check( (int) $row->roles, (int) $add, (int) $remove );
	if ( '' !== $why ) {
		return new WP_Error( 'sourceweb_kw_refused', $why );
	}
	if ( $new !== (int) $row->roles ) {
		$wpdb->update( $k, array( 'roles' => $new, 'updated' => sourceweb_kw_now() ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		do_action( 'sourceweb_kw_saved', (int) $id );
	}
	return $new;
}

/**
 * Update a record's own columns (not roles: sourceweb_kw_set_roles()).
 *
 * @param int   $id     Record id.
 * @param array $fields Any of variants (list or lines), query, feed_id, search_on, dismissed, src_note.
 * @return bool|WP_Error Whether anything was written.
 */
function sourceweb_kw_update( $id, array $fields ) {
	global $wpdb;
	$cur = sourceweb_kw_get( $id );
	if ( ! $cur ) {
		return new WP_Error( 'sourceweb_kw_missing', 'No such keyword.' );
	}
	$set = array();
	if ( isset( $fields['variants'] ) ) {
		$v = implode( "\n", sourceweb_kw_variants_list( $fields['variants'] ) );
		if ( $v !== implode( "\n", $cur['variants'] ) ) {
			$set['variants'] = $v;
		}
	}
	foreach ( array( 'query', 'feed_id', 'src_note' ) as $f ) {
		if ( isset( $fields[ $f ] ) && (string) $fields[ $f ] !== (string) ( $cur[ $f ] ?? '' ) ) {
			$set[ $f ] = (string) $fields[ $f ];
		}
	}
	foreach ( array( 'search_on', 'dismissed' ) as $f ) {
		if ( isset( $fields[ $f ] ) && (int) $fields[ $f ] !== (int) $cur[ $f ] ) {
			$set[ $f ] = (int) $fields[ $f ];
		}
	}
	if ( ! $set ) {
		return false;
	}
	$changed        = array_keys( $set );
	$set['updated'] = sourceweb_kw_now();
	$wpdb->update( sourceweb_kw_table( 'keywords' ), $set, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	do_action( 'sourceweb_kw_saved', (int) $id, $changed );
	return true;
}

/**
 * Replace a record's maps of one kind (categories or sections).
 *
 * @param int      $id     Record id.
 * @param string   $kind   category or section.
 * @param string[] $values Category slugs or post types.
 * @return bool Whether anything changed.
 */
function sourceweb_kw_map_set( $id, $kind, array $values ) {
	global $wpdb;
	$m      = sourceweb_kw_table( 'kw_map' );
	$values = array_values( array_unique( array_filter( array_map( 'strval', $values ), 'strlen' ) ) );
	$now    = array();
	foreach ( sourceweb_kw_maps( array( $id ) ) as $r ) {
		if ( $r['kind'] === $kind ) {
			$now[] = $r['value'];
		}
	}
	$add = array_diff( $values, $now );
	$del = array_diff( $now, $values );
	foreach ( $del as $v ) {
		$wpdb->delete( $m, array( 'kw_id' => (int) $id, 'kind' => $kind, 'value' => $v ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	foreach ( $add as $v ) {
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (kw_id, kind, value) VALUES (%d, %s, %s)', $m, (int) $id, $kind, $v ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	if ( $add || $del ) {
		do_action( 'sourceweb_kw_saved', (int) $id );
		return true;
	}
	return false;
}
