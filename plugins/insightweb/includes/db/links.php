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
		// SQLite: the driver rejects ON CONFLICT, so there is no upsert clause. A row is inserted only when its key is not there
		// (as the keyword and recommendation writers do). A row that is there is merged by an UPDATE whose SET takes the earlier
		// first date, the later last date and the higher count inside the statement, so a stale writer cannot roll them back
		// (A28, B2). The code says added (1), updated (2) or unchanged (0).
		$cur = insightweb_si_link_stored_sqlite( $t, $key );
		if ( null === $cur ) {
			$n = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					'INSERT INTO %i (link_key, domain, from_url, linked_url, anchor, links, first_seen, last_seen, source, type, hidden, note) SELECT %s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %d, %s FROM (SELECT 1 AS one) d WHERE NOT EXISTS (SELECT 1 FROM %i k WHERE k.link_key = %s)',
					...array_merge( array( $t ), $values, array( $t, $key ) )
				)
			);
			if ( false === $n ) {
				return -1;
			}
			if ( (int) $n > 0 ) {
				return 1;
			}
			$cur = insightweb_si_link_stored_sqlite( $t, $key ); // another writer added the row first: merge into it
			if ( null === $cur ) {
				return -1;
			}
		}
		$n = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE %i SET first_seen = LEAST(COALESCE(first_seen, %s), %s), last_seen = GREATEST(COALESCE(last_seen, %s), %s), links = GREATEST(links, %d) WHERE link_key = %s',
				$t, $values[6], $values[6], $values[7], $values[7], $values[5], $key
			)
		);
		if ( false === $n ) {
			return -1;
		}
		return insightweb_si_link_changed( $cur, $values ) ? 2 : 0;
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
 * The stored row after $v is written over it, by the merge both upserts do: the earlier first_seen, the later last_seen and
 * the higher links (the same rule as the single writer's statement).
 *
 * @param array|null $cur The stored row's first_seen, last_seen and links, or null when there is no row.
 * @param array      $v   The new row's values, as insightweb_si_link_row() gives them.
 * @return array{first_seen: string, last_seen: string, links: int}
 */
function insightweb_si_link_merge( ?array $cur, array $v ): array {
	$new_first = (string) $v[6];
	$new_last  = (string) $v[7];
	$new_links = (int) $v[5];
	if ( null === $cur ) {
		return array( 'first_seen' => $new_first, 'last_seen' => $new_last, 'links' => $new_links );
	}
	return array(
		'first_seen' => null === $cur['first_seen'] ? $new_first : min( (string) $cur['first_seen'], $new_first ),
		'last_seen'  => null === $cur['last_seen'] ? $new_last : max( (string) $cur['last_seen'], $new_last ),
		'links'      => max( (int) $cur['links'], $new_links ),
	);
}

/**
 * Whether writing $v over the stored row changes it. MySQL reports the same: 2 for a changed row, 0 for an unchanged one (A20).
 *
 * @param array|null $cur The stored row's first_seen, last_seen and links, or null when there is no row.
 * @param array      $v   The new row's values.
 */
function insightweb_si_link_changed( ?array $cur, array $v ): bool {
	if ( null === $cur ) {
		return true;
	}
	$m = insightweb_si_link_merge( $cur, $v );
	return null === $cur['first_seen'] || (string) $cur['first_seen'] !== $m['first_seen']
		|| null === $cur['last_seen'] || (string) $cur['last_seen'] !== $m['last_seen']
		|| (int) $cur['links'] !== $m['links'];
}

/**
 * The batched upsert for $n link rows on MySQL: the single-row statement with one VALUES group per row, its ON DUPLICATE KEY
 * UPDATE clause verbatim (A20). SQLite does not use it: see insightweb_si_link_sqlite_chunk().
 *
 * @param int $n Rows in the statement.
 */
function insightweb_si_link_batch_sql( int $n ): string {
	$cols   = '(link_key, domain, from_url, linked_url, anchor, links, first_seen, last_seen, source, type, hidden, note)';
	$values = implode( ', ', array_fill( 0, $n, '(%s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %d, %s)' ) );
	return 'INSERT INTO %i ' . $cols . ' VALUES ' . $values . ' ON DUPLICATE KEY UPDATE first_seen = LEAST(COALESCE(first_seen, VALUES(first_seen)), VALUES(first_seen)), last_seen = GREATEST(COALESCE(last_seen, VALUES(last_seen)), VALUES(last_seen)), links = GREATEST(links, VALUES(links))';
}

/**
 * The stored first_seen, last_seen and links of one link on SQLite, or null when there is no row.
 *
 * @param string $t   The links table.
 * @param string $key The link key.
 * @return array|null
 */
function insightweb_si_link_stored_sqlite( string $t, string $key ): ?array {
	global $wpdb;
	$stored = $wpdb->get_results( $wpdb->prepare( 'SELECT first_seen, last_seen, links FROM %i WHERE link_key = %s', $t, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $stored ? (array) $stored[0] : null;
}

/**
 * Write one SQLite chunk without an upsert clause (the driver rejects ON CONFLICT). The rows that add a link go in one
 * INSERT ... SELECT whose WHERE NOT EXISTS checks each key inside the statement; the rows that merge into a stored link are
 * UPDATEd one by one with the same merge as the single writer. Every UPDATE takes the earlier first date, the later last
 * date and the higher count, so the order of the rows does not change the result.
 *
 * @param string $t   The links table.
 * @param array  $new Rows (their values) that add a link; each key once.
 * @param array  $upd Rows (their values) that merge into a link.
 * @return bool False when a statement failed.
 */
function insightweb_si_link_sqlite_chunk( string $t, array $new, array $upd ): bool {
	global $wpdb;
	if ( $new ) {
		$selects = implode( ' UNION ALL ', array_fill( 0, count( $new ), 'SELECT %s AS link_key, %s AS domain, %s AS from_url, %s AS linked_url, %s AS anchor, %d AS links, %s AS first_seen, %s AS last_seen, %s AS source, %s AS type, %d AS hidden, %s AS note' ) );
		$args    = array( $t );
		foreach ( $new as $v ) {
			$args = array_merge( $args, $v );
		}
		$args[] = $t;
		$n      = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $selects is only repeated SELECT groups of %s and %d placeholders; every value is bound by prepare().
			$wpdb->prepare(
				'INSERT INTO %i (link_key, domain, from_url, linked_url, anchor, links, first_seen, last_seen, source, type, hidden, note) SELECT link_key, domain, from_url, linked_url, anchor, links, first_seen, last_seen, source, type, hidden, note FROM (' . $selects . ') n WHERE NOT EXISTS (SELECT 1 FROM %i k WHERE k.link_key = n.link_key)',
				...$args
			)
		);
		if ( false === $n ) {
			return false;
		}
	}
	foreach ( $upd as $v ) {
		$n = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE %i SET first_seen = LEAST(COALESCE(first_seen, %s), %s), last_seen = GREATEST(COALESCE(last_seen, %s), %s), links = GREATEST(links, %d) WHERE link_key = %s',
				$t, $v[6], $v[6], $v[7], $v[7], $v[5], $v[0]
			)
		);
		if ( false === $n ) {
			return false;
		}
	}
	return true;
}

/**
 * Add or move many links, in statements of up to 200 rows. One code per input row, in order, as insightweb_si_link_put()
 * gives for it: 1 added, 2 updated, 0 unchanged, -1 failed or not valid. The rows of a chunk are compared in order, so a
 * repeat in the chunk sees the row before it. When a chunk's statement fails, none of its rows was written: they are
 * written one by one with insightweb_si_link_put(), so only the rows that still fail count as failed (A20).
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
		$keys  = array_values( array_unique( array_map( fn( $r ) => $r['key'], $chunk ) ) );
		$state = array(); // link_key => stored first_seen, last_seen and links, as the chunk's rows change them
		$in    = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT link_key, first_seen, last_seen, links FROM %i WHERE link_key IN (' . $in . ')', ...array_merge( array( $t ), $keys ) ) ) as $have ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- $in is only %s placeholders, one per key; the keys are bound by prepare().
			$state[ $have->link_key ?? '' ] = array(
				'first_seen' => $have->first_seen ?? null,
				'last_seen'  => $have->last_seen ?? null,
				'links'      => $have->links ?? 0,
			);
		}
		$args = array( $t );
		$part = array();
		$new  = array(); // SQLite: the rows that add a link (the first row of each key that is not stored)
		$upd  = array(); // SQLite: the rows that merge into a stored link
		foreach ( $chunk as $i => $row ) {
			$cur                  = $state[ $row['key'] ] ?? null;
			$part[ $i ]           = null === $cur ? 1 : ( insightweb_si_link_changed( $cur, $row['values'] ) ? 2 : 0 );
			$state[ $row['key'] ] = insightweb_si_link_merge( $cur, $row['values'] );
			$args                 = array_merge( $args, $row['values'] );
			if ( null === $cur ) {
				$new[] = $row['values'];
			} else {
				$upd[] = $row['values'];
			}
		}
		if ( $sqlite ) {
			$written = insightweb_si_link_sqlite_chunk( $t, $new, $upd );
		} else {
			$written = false !== $wpdb->query( $wpdb->prepare( insightweb_si_link_batch_sql( count( $chunk ) ), ...$args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		}
		if ( ! $written ) {
			foreach ( array_keys( $part ) as $i ) {
				$codes[ $i ] = insightweb_si_link_put( (array) $rows[ $i ] );
			}
			continue;
		}
		foreach ( $part as $i => $code ) {
			$codes[ $i ] = $code;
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

