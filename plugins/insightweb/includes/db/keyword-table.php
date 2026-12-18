<?php
/**
 * The keyword table: wp_insightweb_keywords. One record per normalised keyword with its roles
 * (keyword-rules.php); Search Insights adds its own columns' figures, SourceWeb its roles, other spellings, search and
 * category mapping. Loaded once by keywords.php.
 *
 * Version 2 (sourcing restructure phase 2) adds to each record:
 * - variants: other spellings, one per line (a trailing * matches the start of a word);
 * - query, feed_id, search_on: its Google News search (an override of the query, the workers' feed id, on or off);
 * - dismissed: a Search Insights suggestion the owner dismissed;
 * - src_note: where the migration found it (JSON: list => [[position, spelling], ...]), so the old lists can be
 *   rebuilt exactly as they were (read-only mirrors until phase 4).
 * and a map table, wp_insightweb_kw_map: (kw_id, kind, value), kind "category" (a category slug) or "section" (a post type).
 * Version 4 (11 Dec 2026) adds the decision's reason, note, date and snapshot, and the reopen notice (keyword-disposition.php).
 * Version 3 (1 Nov 2026) adds quick_win: 1 when Search Insights' daily calculation finds the keyword at position 8–20
 * with enough impressions (insightweb_si_quick_win), so the Quick wins view, the weekly read and exports count the same rows.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_KW_DB_VERSION = '4';
const INSIGHTWEB_KW_DB_OPTION  = 'insightweb_kw_db';

/**
 * Full name of a Search Insights / keyword table.
 *
 * @param string $name keywords, kw_map, kw_pages, obs or rising.
 */
function insightweb_si_table( string $name ): string {
	global $wpdb;
	return $wpdb->prefix . 'insightweb_' . $name;
}

/** Current time in MySQL format, site time zone. */
function insightweb_si_now(): string {
	return current_time( 'mysql' );
}

/** Role bits with their labels (Search Insights' filters and SourceWeb's Keywords screen). */
function insightweb_si_roles(): array {
	return array(
		INSIGHTWEB_SI_ROLE_TRACKED  => __( 'Tracked', 'insightweb' ),
		INSIGHTWEB_SI_ROLE_FOCUS    => __( 'Focus keyphrase', 'insightweb' ),
		INSIGHTWEB_SI_ROLE_SOURCING => __( 'Include', 'insightweb' ),
		INSIGHTWEB_KW_ROLE_CONTEXT  => __( 'Context', 'insightweb' ),
		INSIGHTWEB_KW_ROLE_EXCLUDE  => __( 'Exclude', 'insightweb' ),
		INSIGHTWEB_KW_ROLE_SEARCH   => __( 'Search', 'insightweb' ),
		INSIGHTWEB_KW_ROLE_PRESS    => __( 'Press', 'insightweb' ),
		INSIGHTWEB_KW_ROLE_CATEGORY => __( 'Category word', 'insightweb' ),
		INSIGHTWEB_SI_ROLE_BRAND    => __( 'Brand', 'insightweb' ),
		INSIGHTWEB_SI_ROLE_SEARCHED => __( 'Searched', 'insightweb' ),
	);
}

/**
 * Create or update the keyword table and its map table when the version changes. Cheap when nothing changed (one
 * autoloaded option read). dbDelta adds the version 2 columns to the table Search Insights created; nothing is dropped.
 */
function insightweb_kw_install(): void {
	if ( get_option( INSIGHTWEB_KW_DB_OPTION ) === INSIGHTWEB_KW_DB_VERSION ) {
		return;
	}
	// A failed attempt waits before the next one (owner, 11 Dec 2026), as the Search Insights tables do.
	if ( get_transient( 'insightweb_kw_install_throttle' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$shown_errors = $wpdb->show_errors( false ); // dbDelta's own errors are not printed to the page; the failure is logged below
	$c = $wpdb->get_charset_collate();
	$k = insightweb_si_table( 'keywords' );
	$m = insightweb_si_table( 'kw_map' );
	// One record per normalised keyword. The 28-day figures and the latest live check are copied here by Search
	// Insights' daily calculation so its Keywords list sorts and filters without aggregating on every view.
	dbDelta(
		"CREATE TABLE {$k} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		norm varchar(191) NOT NULL,
		label varchar(255) NOT NULL DEFAULT '',
		group_id bigint(20) unsigned NOT NULL DEFAULT 0,
		roles int(10) unsigned NOT NULL DEFAULT 0,
		topic varchar(100) NOT NULL DEFAULT '',
		page_type varchar(32) NOT NULL DEFAULT '',
		intent varchar(16) NOT NULL DEFAULT '',
		priority char(2) NOT NULL DEFAULT '',
		priority_override char(2) NOT NULL DEFAULT '',
		status varchar(16) NOT NULL DEFAULT '',
		action varchar(32) NOT NULL DEFAULT '',
		entity tinyint(1) NOT NULL DEFAULT 0,
		note varchar(255) NOT NULL DEFAULT '',
		page varchar(255) NOT NULL DEFAULT '',
		trends int(11) DEFAULT NULL,
		impr28 int(11) NOT NULL DEFAULT 0,
		clicks28 int(11) NOT NULL DEFAULT 0,
		pos28 float DEFAULT NULL,
		pos_prev float DEFAULT NULL,
		live_pos float DEFAULT NULL,
		live_txt varchar(16) NOT NULL DEFAULT '',
		live_date date DEFAULT NULL,
		variants text NULL,
		query varchar(500) NOT NULL DEFAULT '',
		feed_id varchar(100) NOT NULL DEFAULT '',
		search_on tinyint(1) NOT NULL DEFAULT 1,
		dismissed tinyint(1) NOT NULL DEFAULT 0,
		quick_win tinyint(1) NOT NULL DEFAULT 0,
		disposition_reason varchar(16) NOT NULL DEFAULT '',
		disposition_note varchar(200) NOT NULL DEFAULT '',
		disposition_at datetime NULL,
		disposition_fig varchar(255) NOT NULL DEFAULT '',
		reopen_notice tinyint(1) NOT NULL DEFAULT 0,
		src_note text NULL,
		created datetime NOT NULL,
		updated datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY norm (norm),
		KEY priority (priority),
		KEY group_id (group_id),
		KEY impr28 (impr28),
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
	// Version 4: a dismissed suggestion becomes a decision with the reason "other" (the flag stays the one decided flag).
	$wpdb->query( $wpdb->prepare( "UPDATE %i SET disposition_reason = 'other', disposition_note = 'dismissed suggestion', disposition_at = updated WHERE dismissed = 1 AND disposition_reason = ''", $k ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->show_errors( $shown_errors );
	// dbDelta does not report a refused statement: the version is recorded only when both tables are there.
	$missing = insightweb_si_missing_tables( array( 'keywords', 'kw_map' ), true );
	if ( $missing ) {
		set_transient( 'insightweb_kw_install_throttle', 1, is_admin() ? 5 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS );
		error_log( 'InsightWeb: keyword tables not created: ' . implode( ', ', $missing ) . '. Tried again when the throttle expires. MySQL said: ' . (string) $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		return;
	}
	delete_transient( 'insightweb_kw_install_throttle' );
	update_option( INSIGHTWEB_KW_DB_OPTION, INSIGHTWEB_KW_DB_VERSION, true ); // Autoloaded: checked on every admin request.
}
add_action( 'admin_init', 'insightweb_kw_install', 1 ); // Also called by Search Insights.

/** Whether the table is at the current version (the install may not have run yet). */
function insightweb_kw_ready(): bool {
	return get_option( INSIGHTWEB_KW_DB_OPTION ) === INSIGHTWEB_KW_DB_VERSION;
}

/**
 * A record as an array, with its other spellings as a list, its migration note decoded and (when asked) its maps.
 *
 * @param object|array $r Row.
 * @return array
 */
function insightweb_kw_decode( $r ) {
	$r              = (array) $r;
	$r['id']        = (int) ( $r['id'] ?? 0 );
	$r['roles']     = (int) ( $r['roles'] ?? 0 );
	$r['search_on'] = (int) ( $r['search_on'] ?? 1 );
	$r['dismissed'] = (int) ( $r['dismissed'] ?? 0 );
	$r['variants']  = insightweb_kw_variants_list( (string) ( $r['variants'] ?? '' ) );
	$src            = json_decode( (string) ( $r['src_note'] ?? '' ), true );
	$r['src']       = is_array( $src ) ? $src : array();
	return $r;
}

/**
 * Records with any of these roles (all records for 0), each with its category and section maps.
 *
 * @param int  $mask    Role bits (0: every record; careful, about 4,700).
 * @return array[] id => record.
 */
function insightweb_kw_rows( $mask = INSIGHTWEB_KW_OWNER_ROLES ) {
	global $wpdb;
	$k    = insightweb_si_table( 'keywords' );
	$args = $mask ? array( $k, (int) $mask ) : array( $k );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fixed SQL; placeholders match $args.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, norm, label, roles, variants, query, feed_id, search_on, dismissed, src_note, impr28 FROM %i WHERE 1=1' . ( $mask ? ' AND roles & %d' : '' ) . ' ORDER BY id', $args ), ARRAY_A );
	return insightweb_kw_attach_maps( $rows );
}

/**
 * Rows decoded (insightweb_kw_decode) and given their category and section maps, by id.
 *
 * @param array $rows Rows as read.
 * @return array[] id => record.
 */
function insightweb_kw_attach_maps( array $rows ) {
	$out = array();
	foreach ( $rows as $r ) {
		$r               = insightweb_kw_decode( $r );
		$r['categories'] = array();
		$r['sections']   = array();
		$out[ $r['id'] ] = $r;
	}
	foreach ( insightweb_kw_maps( array_keys( $out ) ) as $m ) {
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
function insightweb_kw_get( $id ) {
	global $wpdb;
	$k = insightweb_si_table( 'keywords' );
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT id, norm, label, roles, variants, query, feed_id, search_on, dismissed, src_note, impr28 FROM %i WHERE id = %d', $k, (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $r ) {
		return null;
	}
	$out = insightweb_kw_attach_maps( array( $r ) );
	return reset( $out );
}

/**
 * The id of the record with this normal form, or 0.
 *
 * @param string $norm insightweb_si_norm() form.
 * @return int
 */
function insightweb_kw_id_by_norm( $norm ) {
	global $wpdb;
	$k = insightweb_si_table( 'keywords' );
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE norm = %s', $k, (string) $norm ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Map rows of these records.
 *
 * @param int[] $ids Record ids.
 * @return array[] kw_id, kind, value.
 */
function insightweb_kw_maps( array $ids ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
	if ( ! $ids || ! insightweb_kw_ready() ) {
		return array();
	}
	$m   = insightweb_si_table( 'kw_map' );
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
 * Create a record (or return the one with the same normal form). Roles go through insightweb_kw_set_roles() afterwards.
 *
 * @param string $label  Phrase as written.
 * @param array  $fields Other columns to set on a new record (variants as a list, query, feed_id, search_on, src_note).
 * @return int Record id (0 when the phrase is empty or the insert failed).
 */
function insightweb_kw_create( $label, array $fields = array() ) {
	global $wpdb;
	$label = trim( (string) $label );
	$norm  = insightweb_si_norm( $label );
	if ( '' === $norm ) {
		return 0;
	}
	$id = insightweb_kw_id_by_norm( $norm );
	if ( $id ) {
		return $id;
	}
	$now = insightweb_si_now();
	$row = array(
		'norm'    => $norm,
		'label'   => mb_substr( $label, 0, 255 ),
		'roles'   => insightweb_si_is_brand( $label ) ? INSIGHTWEB_SI_ROLE_BRAND : 0,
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
		$row['variants'] = implode( "\n", insightweb_kw_variants_list( $fields['variants'] ) );
	}
	if ( false === $wpdb->insert( insightweb_si_table( 'keywords' ), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 0;
	}
	$id = (int) $wpdb->insert_id;
	$wpdb->update( insightweb_si_table( 'keywords' ), array( 'group_id' => $id ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a new record is its own group, as Search Insights does.
	return $id;
}

/**
 * Set roles on a record: the one role setter (owner, 25 Oct 2026). Refuses Include with Exclude (insightweb_kw_roles_check()).
 *
 * @param int $id     Record id.
 * @param int $add    Bits to add.
 * @param int $remove Bits to remove.
 * @return int|WP_Error The new roles, or why nothing changed.
 */
function insightweb_kw_set_roles( $id, $add, $remove = 0 ) {
	global $wpdb;
	$k   = insightweb_si_table( 'keywords' );
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT roles FROM %i WHERE id = %d', $k, (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $row ) {
		return new WP_Error( 'insightweb_kw_missing', 'No such keyword.' );
	}
	list( $new, $why ) = insightweb_kw_roles_check( (int) $row->roles, (int) $add, (int) $remove );
	if ( '' !== $why ) {
		return new WP_Error( 'insightweb_kw_refused', $why );
	}
	if ( $new !== (int) $row->roles ) {
		$wpdb->update( $k, array( 'roles' => $new, 'updated' => insightweb_si_now() ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		do_action( 'insightweb_kw_saved', (int) $id );
	}
	return $new;
}

/**
 * Update a record's own columns (not roles: insightweb_kw_set_roles()).
 *
 * @param int   $id     Record id.
 * @param array $fields Any of label, variants (list or lines), query, feed_id, search_on, dismissed, src_note.
 * @return bool|WP_Error Whether anything was written.
 */
function insightweb_kw_update( $id, array $fields ) {
	global $wpdb;
	$cur = insightweb_kw_get( $id );
	if ( ! $cur ) {
		return new WP_Error( 'insightweb_kw_missing', 'No such keyword.' );
	}
	$set = array();
	if ( isset( $fields['variants'] ) ) {
		$v = implode( "\n", insightweb_kw_variants_list( $fields['variants'] ) );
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
	$set['updated'] = insightweb_si_now();
	$wpdb->update( insightweb_si_table( 'keywords' ), $set, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	do_action( 'insightweb_kw_saved', (int) $id, $changed );
	return true;
}

/**
 * Decide a keyword: "decided, no action" for a reason from insightweb_kw_disposition_clean(). It stays tracked and leaves
 * the open list. The figures it was decided on are kept, so a material change reopens it. One history line.
 *
 * @param int   $id    Record id.
 * @param array $clean Reason and note.
 */
function insightweb_kw_decide( int $id, array $clean ): bool {
	global $wpdb;
	$t   = insightweb_si_table( 'keywords' );
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT impr28, pos28, status FROM %i WHERE id = %d', $t, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $row ) {
		return false;
	}
	$now = insightweb_si_now();
	$ok  = false !== $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$t,
		array(
			'dismissed'         => 1,
			'disposition_reason' => $clean['reason'],
			'disposition_note'  => $clean['note'],
			'disposition_at'    => $now,
			'disposition_fig'   => insightweb_kw_disposition_fig( (int) $row['impr28'], null === $row['pos28'] ? null : (float) $row['pos28'], (string) $row['status'] ),
			'reopen_notice'     => 0,
			'updated'           => $now,
		),
		array( 'id' => $id )
	);
	$label = insightweb_kw_disposition_reasons()[ $clean['reason'] ] ?? '';
	$txt   = '' === $clean['note'] ? $label : $label . ': ' . $clean['note'];
	insightweb_si_obs_put( $id, '', 'owner', 'decision', 'month', wp_date( 'Y-m-d' ), array( 'value' => 1, 'txt' => mb_substr( $txt, 0, 240 ) ) );
	return $ok;
}

/**
 * The daily check of a decided keyword (owner item 5). Its figures are compared with the snapshot the decision kept
 * (insightweb_kw_disposition_next(): the recommendations' material-change test). A material change reopens it once, with
 * the notice and a history line; otherwise the snapshot moves when the figures do. insightweb_si_compute() calls it for
 * each decided keyword, so this is the daily reopen path.
 *
 * @param int    $id     The keyword.
 * @param object $row    The keyword's row (dismissed, disposition_fig).
 * @param int    $impr   This day's 28-day impressions.
 * @param ?float $pos28  This day's 28-day position.
 * @param string $status The keyword's status.
 * @param array  $set   The day's column values for the keyword; changed when the snapshot moves.
 */
function insightweb_kw_daily_decision( int $id, object $row, int $impr, ?float $pos28, string $status, array &$set ): void {
	$fig = (string) ( $row->disposition_fig ?? '' );
	$nx  = insightweb_kw_disposition_next( $fig, $impr, $pos28, $status );
	if ( $nx['reopen'] ) {
		insightweb_kw_reopen( $id, 'figures changed' );
		return;
	}
	if ( $nx['fig'] !== $fig ) {
		$set['disposition_fig'] = $nx['fig'];
	}
}

/**
 * Reopen a decided keyword. $why is 'figures changed' (a material change, with a one-time notice on the Keywords screen)
 * or 'owner'. The decision's reason, note and snapshot are cleared; the history keeps the decision and this line.
 *
 * @param int    $id  Record id.
 * @param string $why figures changed, or owner.
 */
function insightweb_kw_reopen( int $id, string $why ): bool {
	global $wpdb;
	$changed = 'figures changed' === $why;
	$ok      = false !== $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		insightweb_si_table( 'keywords' ),
		array(
			'dismissed'          => 0,
			'disposition_reason' => '',
			'disposition_note'   => '',
			'disposition_fig'    => '',
			'disposition_at'     => null,
			'reopen_notice'      => $changed ? 1 : 0,
			'updated'            => insightweb_si_now(),
		),
		array( 'id' => $id )
	);
	insightweb_si_obs_put( $id, '', 'owner', 'decision', 'month', wp_date( 'Y-m-d' ), array( 'value' => 0, 'txt' => $changed ? 'reopened: figures changed' : 'reopened by owner' ) );
	return $ok;
}

/**
 * Replace a record's maps of one kind (categories or sections).
 *
 * @param int      $id     Record id.
 * @param string   $kind   category or section.
 * @param string[] $values Category slugs or post types.
 * @return bool Whether anything changed.
 */
function insightweb_kw_map_set( $id, $kind, array $values ) {
	global $wpdb;
	$m      = insightweb_si_table( 'kw_map' );
	$values = array_values( array_unique( array_filter( array_map( 'strval', $values ), 'strlen' ) ) );
	$now    = array();
	foreach ( insightweb_kw_maps( array( $id ) ) as $r ) {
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
		if ( insightweb_si_db_is_sqlite() ) {
			// SQLite: only when the membership is not there (A28).
			$n = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (kw_id, kind, value) SELECT %d, %s, %s FROM (SELECT 1 AS one) d WHERE NOT EXISTS (SELECT 1 FROM %i k WHERE k.kw_id = %d AND k.kind = %s AND k.value = %s)', $m, (int) $id, $kind, $v, $m, (int) $id, $kind, $v ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$n = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (kw_id, kind, value) VALUES (%d, %s, %s)', $m, (int) $id, $kind, $v ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		if ( false === $n ) {
			error_log( insightweb_si_log_scrubbed( 'InsightWeb keyword membership was not stored: ' . $wpdb->last_error ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
	if ( $add || $del ) {
		do_action( 'insightweb_kw_saved', (int) $id );
		return true;
	}
	return false;
}
