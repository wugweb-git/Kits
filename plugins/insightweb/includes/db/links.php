<?php
/**
 * Links tab (owner, 31 Oct 2026): who links to us. One row per linking page (or domain), linked page, anchor and
 * source, in wp_insightweb_links: first seen, last seen, how many links, and a type the owner sets (press, organisation,
 * social, directory, copy, spam). Spam is hidden, never deleted; it shows only in the Spam view.
 *
 * Rows come from a site's own seed (action insightweb_si_links_seed), the monthly Bing Webmaster run (bing.php) and
 * `wp insightweb links add`, and the Search Console Links exports imported on the tab (links-import.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../imports/links-import.php'; // the Search Console Links import, DR and the last read per source (12 Nov 2026)

/** Link types and their labels; '' is unsorted. Filter insightweb_si_link_types adds more. */
function insightweb_si_link_types(): array {
	$types = array(
		'press'        => __( 'Press', 'insightweb' ),
		'organisation' => __( 'Organisation', 'insightweb' ),
		'social'       => __( 'Social', 'insightweb' ),
		'directory'    => __( 'Directory', 'insightweb' ),
		'copy'         => __( 'Copy', 'insightweb' ),
		'spam'         => __( 'Spam', 'insightweb' ),
	);
	return (array) apply_filters( 'insightweb_si_link_types', $types ); // alerts.php adds Mention.
}

/**
 * Type for a new row from an automatic source: spam when the anchor sells links or gambling, else unsorted.
 *
 * @param string $anchor Anchor text.
 */
function insightweb_si_link_auto_type( string $anchor ): string {
	return preg_match( '/buy backlinks|seo services|casino|poker|betting/i', $anchor ) ? 'spam' : '';
}

/**
 * One link row as the table stores it: its key and its values in column order, or null when it is not valid (no
 * domain or no target). Shared by the single-row and the batched writer.
 *
 * @param array $l As insightweb_si_link_put() takes it.
 * @return array{key: string, values: array}|null
 */
function insightweb_si_link_row( array $l ): ?array {
	$from   = esc_url_raw( trim( (string) ( $l['from_url'] ?? '' ) ) );
	$domain = insightweb_si_link_domain( '' !== trim( (string) ( $l['domain'] ?? '' ) ) ? (string) $l['domain'] : $from );
	$to     = esc_url_raw( trim( (string) ( $l['linked_url'] ?? '' ) ) );
	if ( '' === $domain || '' === $to ) {
		return null;
	}
	$today  = wp_date( 'Y-m-d' );
	$first  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $l['first_seen'] ?? '' ) ) ? $l['first_seen'] : $today;
	$last   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $l['last_seen'] ?? '' ) ) ? $l['last_seen'] : $today;
	$anchor = mb_substr( trim( wp_strip_all_tags( (string) ( $l['anchor'] ?? '' ) ) ), 0, 255 );
	$source = mb_substr( trim( (string) ( $l['source'] ?? '' ) ), 0, 100 );
	$type   = (string) ( $l['type'] ?? '' );
	$type   = isset( insightweb_si_link_types()[ $type ] ) ? $type : '';
	// The key ignores a read date in the source ("…, read 26 Oct 2026", "… (read 1 Dec 2026)"): the same link from the
	// next monthly read updates its dates instead of adding a row (Codex, PR #91). The date is last_seen.
	$src_key = insightweb_si_link_source_key( $source );
	$key     = md5( strtolower( '' !== $from ? $from : $domain ) . '|' . $to . '|' . $anchor . '|' . strtolower( $src_key ) );
	$values = array(
		$key,
		mb_substr( $domain, 0, 191 ),
		mb_substr( $from, 0, 500 ),
		mb_substr( $to, 0, 255 ),
		$anchor,
		max( 1, (int) ( $l['links'] ?? 1 ) ),
		$first,
		$last,
		$source,
		$type,
		'spam' === $type ? 1 : 0,
		mb_substr( (string) ( $l['note'] ?? '' ), 0, 255 ),
	);
	return array( 'key' => $key, 'values' => $values );
}

/**
 * Add a link, or move its dates when it is there already (first_seen only earlier, last_seen only later). The type and
 * hidden flag of a row already there are the owner's and never change here.
 *
 * @param array $l domain or from_url (one is needed), linked_url, anchor, links, first_seen, last_seen (Y-m-d; default
 *                 today), source, type, note.
 * @return int 1 added, 2 updated, 0 unchanged, -1 failed or not valid.
 */
function insightweb_si_link_put( array $l ): int {
	global $wpdb;
	$row = insightweb_si_link_row( $l );
	if ( null === $row ) {
		return -1;
	}
	$key    = $row['key'];
	$values = $row['values'];
	$t      = insightweb_si_table( 'links' );
	if ( insightweb_si_db_is_sqlite() ) {
		// SQLite: one statement whose SET merges inside the database (MIN and MAX for the MySQL LEAST and GREATEST), so a
		// stale writer cannot roll a date or the count back (A28, B2). The count says added (1) or updated (2).
		$existed = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE link_key = %s', $t, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$n       = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT INTO %i (link_key, domain, from_url, linked_url, anchor, links, first_seen, last_seen, source, type, hidden, note) VALUES (%s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %d, %s) ON CONFLICT (link_key) DO UPDATE SET first_seen = MIN(COALESCE(first_seen, excluded.first_seen), excluded.first_seen), last_seen = MAX(COALESCE(last_seen, excluded.last_seen), excluded.last_seen), links = MAX(links, excluded.links)',
				...array_merge( array( $t ), $values )
			)
		);
		return false === $n ? -1 : ( $existed ? 2 : 1 );
	}
	$n = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"INSERT INTO %i (link_key, domain, from_url, linked_url, anchor, links, first_seen, last_seen, source, type, hidden, note) VALUES (%s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %d, %s) ON DUPLICATE KEY UPDATE first_seen = LEAST(COALESCE(first_seen, VALUES(first_seen)), VALUES(first_seen)), last_seen = GREATEST(COALESCE(last_seen, VALUES(last_seen)), VALUES(last_seen)), links = GREATEST(links, VALUES(links))",
			...array_merge( array( $t ), $values )
		)
	);
	return false === $n ? -1 : (int) $n;
}

/**
 * The batched upsert for $n link rows: the single-row statement with one VALUES group per row. MySQL keeps the single-row
 * ON DUPLICATE KEY UPDATE clause verbatim; SQLite uses ON CONFLICT with the same merge (A20).
 *
 * @param int  $n      Rows in the statement.
 * @param bool $sqlite Whether the database is SQLite.
 */
function insightweb_si_link_batch_sql( int $n, bool $sqlite ): string {
	$cols   = '(link_key, domain, from_url, linked_url, anchor, links, first_seen, last_seen, source, type, hidden, note)';
	$values = implode( ', ', array_fill( 0, $n, '(%s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %d, %s)' ) );
	if ( $sqlite ) {
		return 'INSERT INTO %i ' . $cols . ' VALUES ' . $values . ' ON CONFLICT (link_key) DO UPDATE SET first_seen = MIN(COALESCE(first_seen, excluded.first_seen), excluded.first_seen), last_seen = MAX(COALESCE(last_seen, excluded.last_seen), excluded.last_seen), links = MAX(links, excluded.links)';
	}
	return 'INSERT INTO %i ' . $cols . ' VALUES ' . $values . ' ON DUPLICATE KEY UPDATE first_seen = LEAST(COALESCE(first_seen, VALUES(first_seen)), VALUES(first_seen)), last_seen = GREATEST(COALESCE(last_seen, VALUES(last_seen)), VALUES(last_seen)), links = GREATEST(links, VALUES(links))';
}

/**
 * Add or move many links, in statements of up to 200 rows. One code per input row, in order, as insightweb_si_link_put()
 * gives for it: 1 added, 2 updated (already there, or repeated earlier in this call), -1 failed or not valid. A chunk whose
 * statement fails marks all its rows -1 (A20).
 *
 * @param array[] $rows Rows as insightweb_si_link_put() takes them.
 * @return int[]
 */
function insightweb_si_link_put_many( array $rows ): array {
	global $wpdb;
	$codes = array_fill( 0, count( $rows ), -1 );
	$ok    = array();
	foreach ( $rows as $i => $l ) {
		$row = insightweb_si_link_row( (array) $l );
		if ( null !== $row ) {
			$ok[ $i ] = $row;
		}
	}
	$t      = insightweb_si_table( 'links' );
	$sqlite = insightweb_si_db_is_sqlite();
	foreach ( array_chunk( $ok, 200, true ) as $chunk ) {
		$keys = array_values( array_unique( array_map( fn( $r ) => $r['key'], $chunk ) ) );
		$have = array();
		$in   = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT link_key FROM %i WHERE link_key IN (' . $in . ')', ...array_merge( array( $t ), $keys ) ) ) as $k ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$have[ $k ] = true;
		}
		$args = array( $t );
		$part = array();
		foreach ( $chunk as $i => $row ) {
			$part[ $i ]          = isset( $have[ $row['key'] ] ) ? 2 : 1;
			$have[ $row['key'] ] = true;
			$args                = array_merge( $args, $row['values'] );
		}
		$n = $wpdb->query( $wpdb->prepare( insightweb_si_link_batch_sql( count( $chunk ), $sqlite ), ...$args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		foreach ( $part as $i => $code ) {
			$codes[ $i ] = false === $n ? -1 : $code;
		}
	}
	return $codes;
}

add_filter( 'removable_query_args', fn( $args ) => array_merge( (array) $args, array( 'linked', 'links_imported' ) ) );

/** The bulk and row actions: hide, unhide, and set a type. */
function insightweb_si_link_actions(): array {
	$out = array(
		'link_hide'   => __( 'Hide', 'insightweb' ),
		'link_unhide' => __( 'Unhide', 'insightweb' ),
	);
	foreach ( insightweb_si_link_types() as $key => $label ) {
		/* translators: %s: link type. */
		$out[ 'link_type_' . $key ] = sprintf( __( 'Set type: %s', 'insightweb' ), $label );
	}
	$out['link_type_unsorted'] = __( 'Set type: Unsorted', 'insightweb' );
	return $out;
}

