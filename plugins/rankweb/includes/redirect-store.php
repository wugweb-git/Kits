<?php
/**
 * RankWeb's own redirect list: the table, the matcher that runs on a page view, the 404 log and the functions the
 * Redirect tools screen's routes call. Loaded by redirect-tools.php (the "Redirect tools" module).
 *
 * One list at a time (owner rule of 10 Oct 2026, kept): with Rank Math's Redirections module on, the list is Rank Math's
 * table and this file stays out of the way (no table is read, no redirect is made here). Without Rank Math, the list is
 * {prefix}rankweb_redirects. rankweb_redirect_store() says which; everything that reads or adds redirects asks it.
 *
 * Tables (dbDelta, versioned by the option rankweb_redirect_db, created on the first admin or REST request that needs them):
 *   {prefix}rankweb_redirects  id, source, source_hash, match_type (exact|regex), destination, status_code, hits, last_hit, active, created
 *   {prefix}rankweb_404_log    id, path, hits, last_seen   (no address, no user agent, no referrer, no query string)
 * Option rankweb_redirect_active holds how many rules are active, so a site with none runs no query on a page view.
 *
 * On a page view (template_redirect, priority 1): GET and HEAD only; never the admin, AJAX, cron, REST, a preview, the
 * login or wp-json; one indexed query for exact rules, and the pattern rules (at most 200, cached) only when nothing
 * exact matched. A chain of rules is followed to its end and answered with one redirect; a loop or a chain over four
 * rules gets none. 410 and 451 print their status and do not redirect. A destination on another host needs that host in
 * Settings → Redirect tools (or the rankweb_redirect_allowed_hosts filter). Matching itself is class-rankweb-redirect-engine.php.
 *
 * 404 log: off by default (Settings → Redirect tools). When on, a missing page adds one row (path only) or counts one more
 * hit; 1000 rows at most, the oldest dropped; Purge empties it.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-rankweb-redirect-engine.php';

const RANKWEB_REDIRECT_DB_VERSION = '1';
const RANKWEB_404_LOG_CAP         = 1000;

/** Whether Rank Math's redirections module is on. */
function rankweb_redirect_ready(): bool {
	return class_exists( '\RankMath\Helper' ) && \RankMath\Helper::is_module_active( 'redirections' );
}

/** Which list is in use: 'rankmath' (Rank Math's table) or 'native' (RankWeb's own). */
function rankweb_redirect_store(): string {
	return rankweb_redirect_ready() ? 'rankmath' : 'native';
}

/** The name of RankWeb's redirect table. */
function rankweb_redirect_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'rankweb_redirects';
}

/** The name of RankWeb's 404 log table. */
function rankweb_404_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'rankweb_404_log';
}

/** Creates or updates the two tables when the stored version is not the current one. Cheap when it is. */
function rankweb_redirect_maybe_install(): void {
	if ( RANKWEB_REDIRECT_DB_VERSION === (string) get_option( 'rankweb_redirect_db', '' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$red     = rankweb_redirect_table();
	$log     = rankweb_404_table();
	// dbDelta wants the table names written into its SQL; both come from $wpdb->prefix and this file, never from a request.
	dbDelta( "CREATE TABLE {$red} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		source varchar(500) NOT NULL,
		source_hash char(32) NOT NULL,
		match_type varchar(5) NOT NULL DEFAULT 'exact',
		destination varchar(2000) NOT NULL DEFAULT '',
		status_code smallint(3) unsigned NOT NULL DEFAULT 301,
		hits bigint(20) unsigned NOT NULL DEFAULT 0,
		last_hit datetime DEFAULT NULL,
		active tinyint(1) NOT NULL DEFAULT 1,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY lookup (source_hash,match_type,active),
		KEY kind (match_type,active)
	) {$charset};" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- RankWeb's own table
	dbDelta( "CREATE TABLE {$log} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		path varchar(191) NOT NULL,
		hits bigint(20) unsigned NOT NULL DEFAULT 1,
		last_seen datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY path (path),
		KEY last_seen (last_seen)
	) {$charset};" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- RankWeb's own table
	update_option( 'rankweb_redirect_db', RANKWEB_REDIRECT_DB_VERSION, true );
}

add_action(
	'admin_init',
	function () {
		if ( current_user_can( 'manage_options' ) ) {
			rankweb_redirect_maybe_install();
		}
	}
);

/* ---------- Hosts ---------- */

/** This site's host (with its port, if it has one). */
function rankweb_redirect_home_host(): string {
	$p = wp_parse_url( home_url() );
	return strtolower( (string) ( $p['host'] ?? '' ) . ( isset( $p['port'] ) ? ':' . (int) $p['port'] : '' ) );
}

/** Hosts a redirect may lead to besides this site: Settings → Redirect tools, then the rankweb_redirect_allowed_hosts filter. */
function rankweb_redirect_allowed_hosts(): array {
	$own   = defined( 'RANKWEB_REDIRECT_HOSTS' ) ? (array) RANKWEB_REDIRECT_HOSTS : array();
	$hosts = (array) apply_filters( 'rankweb_redirect_allowed_hosts', $own );
	$out   = array();
	foreach ( $hosts as $h ) {
		$h = strtolower( trim( (string) $h ) );
		$h = (string) preg_replace( '~^https?://~', '', $h );
		$h = rtrim( $h, '/' );
		if ( 1 === preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?$/', $h ) ) {
			$out[] = $h;
		}
	}
	return array_values( array_unique( $out ) );
}

/** The folder the site lives in ('' or '/blog'). */
function rankweb_redirect_base(): string {
	return (string) wp_parse_url( home_url(), PHP_URL_PATH );
}

/**
 * An address on this site made relative to the site's home ("https://example.org/blog/new/" on a site at /blog becomes
 * "/new/"), so a stored destination is moved with the site. Anything else is returned as it was.
 *
 * @param string $url A destination or an exact source.
 */
function rankweb_redirect_relativise( string $url ): string {
	$url = trim( $url );
	$p   = wp_parse_url( home_url() );
	if ( empty( $p['host'] ) ) {
		return $url;
	}
	$re = '~^(?:https?:)?//(?:www\.)?' . preg_quote( (string) preg_replace( '/^www\./i', '', (string) $p['host'] ), '~' ) . ( isset( $p['port'] ) ? ':' . (int) $p['port'] : '' ) . preg_quote( untrailingslashit( (string) ( $p['path'] ?? '' ) ), '~' ) . '(?=/|\?|#|$)(.*)$~i';
	if ( 1 !== preg_match( $re, $url, $m ) ) {
		return $url;
	}
	$rest = (string) $m[1];
	return '' === $rest ? '/' : ( '/' === $rest[0] ? $rest : '/' . $rest );
}

/* ---------- The list (native) ---------- */

/** Which hash a rule is found by: its normalised source for an exact rule, a hash of the pattern for a regex. */
function rankweb_redirect_source_hash( string $type, string $source ): string {
	return md5( 'regex' === $type ? 'r:' . $source : RankWeb_Redirect_Engine::source_key( $source ) );
}

/** A table row as the screen and the matcher read it. */
function rankweb_redirect_native_shape( array $r ): array {
	return array(
		'id'          => (int) ( $r['id'] ?? 0 ),
		'source'      => (string) ( $r['source'] ?? '' ),
		'match_type'  => 'regex' === ( $r['match_type'] ?? '' ) ? 'regex' : 'exact',
		'destination' => (string) ( $r['destination'] ?? '' ),
		'status_code' => (int) ( $r['status_code'] ?? 301 ),
		'hits'        => (int) ( $r['hits'] ?? 0 ),
		'last_hit'    => (string) ( $r['last_hit'] ?? '' ),
		'active'      => ! empty( $r['active'] ) ? 1 : 0,
		'created'     => (string) ( $r['created'] ?? '' ),
	);
}

/** One rule by id, or null. */
function rankweb_redirect_native_get( int $id ): ?array {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', rankweb_redirect_table(), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	return is_array( $row ) ? rankweb_redirect_native_shape( $row ) : null;
}

/** After a write: how many rules are active (the option a page view reads) and the pattern cache is dropped. */
function rankweb_redirect_native_touch(): void {
	global $wpdb;
	$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE active = 1', rankweb_redirect_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	update_option( 'rankweb_redirect_active', $n, true );
	wp_cache_delete( 'regex', 'rankweb_redirects' );
}

/**
 * A page of the list.
 *
 * @param array $q search, status (all|active|inactive), orderby (id|source|hits|last_hit|created), order (asc|desc), page, per_page.
 * @return array{items: array, total: int, page: int, pages: int}
 */
function rankweb_redirect_native_list( array $q ): array {
	global $wpdb;
	$table    = rankweb_redirect_table();
	$per_page = max( 1, min( 100, (int) ( $q['per_page'] ?? 20 ) ) );
	$page     = max( 1, (int) ( $q['page'] ?? 1 ) );
	$where    = array( '1 = 1' );
	$args     = array();
	$search   = trim( (string) ( $q['search'] ?? '' ) );
	if ( '' !== $search ) {
		$like    = '%' . $wpdb->esc_like( substr( $search, 0, 100 ) ) . '%';
		$where[] = '( source LIKE %s OR destination LIKE %s )';
		$args[]  = $like;
		$args[]  = $like;
	}
	$status = (string) ( $q['status'] ?? 'all' );
	if ( 'active' === $status || 'inactive' === $status ) {
		$where[] = 'active = %d';
		$args[]  = 'active' === $status ? 1 : 0;
	}
	$orderby = in_array( (string) ( $q['orderby'] ?? '' ), array( 'id', 'source', 'hits', 'last_hit', 'created' ), true ) ? (string) $q['orderby'] : 'id';
	$dir     = 'asc' === strtolower( (string) ( $q['order'] ?? 'desc' ) ) ? 'ASC' : 'DESC';
	$clause  = implode( ' AND ', $where );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $clause is built from the fixed fragments above (each value is a placeholder), $dir is ASC or DESC, the column is a %i.
	$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$clause}", array_merge( array( $table ), $args ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- RankWeb's own table
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$clause} ORDER BY %i {$dir}, id DESC LIMIT %d OFFSET %d", array_merge( array( $table ), $args, array( $orderby, $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- RankWeb's own table
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
	return array(
		'items' => array_map( 'rankweb_redirect_native_shape', $rows ),
		'total' => $total,
		'page'  => $page,
		'pages' => max( 1, (int) ceil( $total / $per_page ) ),
	);
}

/** The id of a rule with this type and source, or 0. */
function rankweb_redirect_native_find( string $type, string $source ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE source_hash = %s AND match_type = %s LIMIT 1', rankweb_redirect_table(), rankweb_redirect_source_hash( $type, $source ), $type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
}

/**
 * The rule that answers a request, from the table: exact rules by their hash (one indexed query), then the patterns.
 *
 * @param string $path  Cleaned request path.
 * @param string $query Cleaned query.
 * @return array|null As RankWeb_Redirect_Engine::match().
 */
function rankweb_redirect_native_lookup( string $path, string $query ): ?array {
	global $wpdb;
	$hashes = RankWeb_Redirect_Engine::lookup_hashes( $path, $query );
	$holds  = implode( ', ', array_fill( 0, count( $hashes ), '%s' ) );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $holds is only %s placeholders, one per hash.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, source, match_type, destination, status_code, active FROM %i WHERE active = 1 AND match_type = 'exact' AND source_hash IN ( {$holds} ) ORDER BY id", array_merge( array( rankweb_redirect_table() ), $hashes ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
	$home = rankweb_redirect_home_host();
	$hit  = RankWeb_Redirect_Engine::match( array_map( 'rankweb_redirect_native_shape', $rows ), $path, $query, $home );
	return $hit ?? RankWeb_Redirect_Engine::match( rankweb_redirect_regex_rules(), $path, $query, $home );
}

/** The active pattern rules (at most the 200 the matcher tries), cached until a rule changes. */
function rankweb_redirect_regex_rules(): array {
	$cached = wp_cache_get( 'regex', 'rankweb_redirects' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, source, match_type, destination, status_code, active FROM %i WHERE active = 1 AND match_type = 'regex' ORDER BY id LIMIT %d", rankweb_redirect_table(), RankWeb_Redirect_Engine::MAX_REGEX_RULES ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	$rules = array_map( 'rankweb_redirect_native_shape', $rows );
	wp_cache_set( 'regex', $rules, 'rankweb_redirects', HOUR_IN_SECONDS );
	return $rules;
}

/**
 * Checks a rule and stores it (insert when $id is 0, otherwise update).
 *
 * @param int   $id Rule id, or 0 for a new one.
 * @param array $in source, match_type, destination, status_code, active.
 * @return array{ok: bool, id: int, errors: string[], rule: array}
 */
function rankweb_redirect_native_save( int $id, array $in ): array {
	global $wpdb;
	rankweb_redirect_maybe_install();
	$home   = rankweb_redirect_home_host();
	if ( isset( $in['destination'] ) ) {
		$in['destination'] = rankweb_redirect_relativise( (string) $in['destination'] );
	}
	if ( isset( $in['source'] ) && 'regex' !== ( $in['match_type'] ?? 'exact' ) ) {
		$in['source'] = rankweb_redirect_relativise( (string) $in['source'] );
	}
	$v      = RankWeb_Redirect_Engine::validate( $in, $home, rankweb_redirect_allowed_hosts() );
	$rule   = $v['rule'];
	$errors = $v['errors'];
	if ( ! $errors ) {
		$dup = rankweb_redirect_native_find( $rule['match_type'], $rule['source'] );
		if ( $dup && $dup !== $id ) {
			$errors[] = 'This source is already in the list.';
		}
	}
	if ( ! $errors && $rule['active'] && 'exact' === $rule['match_type'] && 'redirect' === RankWeb_Redirect_Engine::code_kind( $rule['status_code'] ) ) {
		$tmp    = $rule + array( 'id' => -1 );
		$lookup = function ( string $path, string $query ) use ( $tmp, $id, $home ): ?array {
			$m = RankWeb_Redirect_Engine::match( array( $tmp ), $path, $query, $home );
			if ( $m ) {
				return $m;
			}
			$m = rankweb_redirect_native_lookup( $path, $query );
			return $m && (int) $m['rule']['id'] === $id ? null : $m;
		};
		// From this rule's own source, and from every rule that leads to it: a long chain can start upstream.
		foreach ( array_merge( array( $rule['source'] ), rankweb_redirect_native_ancestors( $rule['source'] ) ) as $start ) {
			$n = RankWeb_Redirect_Engine::normalise_request( $start );
			$r = RankWeb_Redirect_Engine::resolve( $lookup, $n['path'], $n['query'], $home, rankweb_redirect_allowed_hosts() );
			if ( 'loop' === $r['result'] ) {
				$errors[] = 'This redirect would loop, or chain through more than ' . RankWeb_Redirect_Engine::MAX_HOPS . ' redirects.';
				break;
			}
		}
	}
	if ( $errors ) {
		return array(
			'ok'     => false,
			'id'     => $id,
			'errors' => $errors,
			'rule'   => $rule,
		);
	}
	$data    = array(
		'source'      => $rule['source'],
		'source_hash' => rankweb_redirect_source_hash( $rule['match_type'], $rule['source'] ),
		'match_type'  => $rule['match_type'],
		'destination' => $rule['destination'],
		'status_code' => $rule['status_code'],
		'active'      => $rule['active'],
	);
	$formats = array( '%s', '%s', '%s', '%s', '%d', '%d' );
	if ( $id > 0 ) {
		$wpdb->update( rankweb_redirect_table(), $data, array( 'id' => $id ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	} else {
		$wpdb->insert( rankweb_redirect_table(), $data + array( 'created' => gmdate( 'Y-m-d H:i:s' ) ), array_merge( $formats, array( '%s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
		$id = (int) $wpdb->insert_id;
	}
	rankweb_redirect_native_touch();
	return array(
		'ok'     => $id > 0,
		'id'     => $id,
		'errors' => $id > 0 ? array() : array( 'The redirect could not be saved.' ),
		'rule'   => $rule,
	);
}

/** Deletes a rule. */
function rankweb_redirect_native_delete( int $id ): bool {
	global $wpdb;
	$done = false !== $wpdb->delete( rankweb_redirect_table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	rankweb_redirect_native_touch();
	return $done;
}

/**
 * Adds one rule (import, forms, merges). Returns its id, or 0 when it was refused or the source is already in the list.
 *
 * @param string $source      Path or pattern.
 * @param string $destination Destination.
 * @param string $type        exact | regex.
 * @param int    $code        Status code.
 */
function rankweb_redirect_native_add( string $source, string $destination, string $type = 'exact', int $code = 301 ): int {
	$r = rankweb_redirect_native_save(
		0,
		array(
			'source'      => $source,
			'match_type'  => $type,
			'destination' => $destination,
			'status_code' => $code,
		)
	);
	return $r['ok'] ? $r['id'] : 0;
}

/**
 * Adds a redirect to the list in use: Rank Math's, or RankWeb's own. Returns the id, or 0.
 *
 * @param string $source Path (no slashes at the ends for Rank Math) or pattern.
 * @param string $to     Destination.
 * @param string $type   exact | regex.
 * @param int    $code   Status code.
 */
function rankweb_redirect_store_add( string $source, string $to, string $type = 'exact', int $code = 301 ): int {
	if ( 'rankmath' === rankweb_redirect_store() ) {
		return (int) rankweb_rank_math_redirect( $source, $to, $type, $code );
	}
	return rankweb_redirect_native_add( $source, $to, $type, $code );
}

/** The active rules as export rows (source, target, code, comparison). */
function rankweb_redirect_native_rows(): array {
	global $wpdb;
	rankweb_redirect_maybe_install();
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT source, match_type, destination, status_code FROM %i WHERE active = 1 ORDER BY id', rankweb_redirect_table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table, an export the admin asked for
	$out  = array();
	foreach ( $rows as $r ) {
		$out[] = array(
			'source'     => (string) $r['source'],
			'target'     => (string) $r['destination'],
			'code'       => (string) (int) $r['status_code'],
			'comparison' => 'regex' === $r['match_type'] ? 'regex' : 'exact',
			'category'   => rankweb_redirect_category_of( (string) $r['source'], 'regex' === $r['match_type'] ? 'regex' : 'exact' ),
		);
	}
	return $out;
}

/**
 * The active rules whose destination is one of these addresses.
 *
 * @param string[] $urls Destinations as they may be stored.
 * @return array<int,array{id: int, source: string, match_type: string}>
 */
function rankweb_redirect_native_by_destination( array $urls ): array {
	global $wpdb;
	$urls = array_values( array_filter( array_unique( $urls ), fn( $u ) => '' !== $u && '/' !== $u ) );
	if ( ! $urls ) {
		return array();
	}
	$ph = implode( ', ', array_fill( 0, count( $urls ), '%s' ) );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph is only %s placeholders, one per address.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, source, match_type FROM %i WHERE active = 1 AND destination IN ( {$ph} ) LIMIT 50", array_merge( array( rankweb_redirect_table() ), $urls ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
	return $rows;
}

/**
 * The sources of the exact rules that lead, in up to MAX_HOPS steps, to this source: where a chain through a new rule starts.
 *
 * @param string $source An exact source (path, optional query).
 * @return string[]
 */
function rankweb_redirect_native_ancestors( string $source ): array {
	$out   = array();
	$front = array( RankWeb_Redirect_Engine::normalise_request( $source )['path'] );
	for ( $depth = 0; $depth < RankWeb_Redirect_Engine::MAX_HOPS && $front; $depth++ ) {
		$urls = array();
		foreach ( $front as $path ) {
			$urls[] = $path;
			$urls[] = $path . '/';
		}
		$front = array();
		foreach ( rankweb_redirect_native_by_destination( $urls ) as $r ) {
			if ( 'exact' === $r['match_type'] && ! in_array( $r['source'], $out, true ) ) {
				$out[]   = $r['source'];
				$front[] = RankWeb_Redirect_Engine::normalise_request( $r['source'] )['path'];
			}
		}
	}
	return $out;
}

/**
 * Switches off the active rules that lead to an address (an item went to the trash: a redirect never leads to the trash).
 *
 * @param string $url The item's permalink.
 * @return int[] The ids switched off.
 */
function rankweb_redirect_native_pause( string $url ): array {
	global $wpdb;
	$rel = rankweb_redirect_relativise( $url );
	$ids = array_map( fn( $r ) => (int) $r['id'], rankweb_redirect_native_by_destination( array( $url, untrailingslashit( $url ), $rel, untrailingslashit( $rel ) ) ) );
	foreach ( $ids as $id ) {
		$wpdb->update( rankweb_redirect_table(), array( 'active' => 0 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	}
	if ( $ids ) {
		rankweb_redirect_native_touch();
	}
	return $ids;
}

/**
 * Switches rules back on (the item left the trash).
 *
 * @param int[] $ids Rule ids rankweb_redirect_native_pause() gave.
 */
function rankweb_redirect_native_resume( array $ids ): void {
	global $wpdb;
	foreach ( array_filter( array_map( 'intval', $ids ) ) as $id ) {
		$wpdb->update( rankweb_redirect_table(), array( 'active' => 1 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	}
	rankweb_redirect_native_touch();
}

/* ---------- The page view ---------- */

/**
 * What to do for a request address: RankWeb_Redirect_Engine::resolve() on the table.
 *
 * @param string $uri A REQUEST_URI.
 */
function rankweb_redirect_resolve_uri( string $uri ): array {
	$req  = RankWeb_Redirect_Engine::normalise_request( $uri );
	$path = RankWeb_Redirect_Engine::strip_base( $req['path'], rankweb_redirect_base() );
	return RankWeb_Redirect_Engine::resolve( 'rankweb_redirect_native_lookup', $path, $req['query'], rankweb_redirect_home_host(), rankweb_redirect_allowed_hosts() );
}

/** Whether this request is left alone: admin, AJAX, cron, REST, a preview, or not a GET or HEAD. */
function rankweb_redirect_skip_request(): bool {
	$method  = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
	$preview = is_preview() || is_customize_preview() || ( isset( $_GET['preview'] ) && is_user_logged_in() && current_user_can( 'edit_posts' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a read of the preview flag; nothing is changed
	return RankWeb_Redirect_Engine::skip_request(
		array(
			'admin'   => is_admin(),
			'ajax'    => wp_doing_ajax(),
			'cron'    => wp_doing_cron() || ( defined( 'DOING_CRON' ) && DOING_CRON ),
			'rest'    => defined( 'REST_REQUEST' ) && REST_REQUEST,
			'preview' => $preview,
			'method'  => $method,
		)
	);
}

/**
 * Counts a hit on each rule that answered (one small UPDATE; nothing is written for a request no rule answered).
 *
 * @param int[] $ids Rule ids.
 */
function rankweb_redirect_native_hit( array $ids ): void {
	global $wpdb;
	foreach ( array_filter( array_map( 'intval', $ids ) ) as $id ) {
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', rankweb_redirect_table(), gmdate( 'Y-m-d H:i:s' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table; a simple counter
	}
}

/**
 * Sends the answer resolve() gave: the redirect, or the 410 / 451 status. Ends the request.
 *
 * @param array $res resolve()'s result with result redirect or gone.
 */
function rankweb_redirect_send( array $res ): void {
	rankweb_redirect_native_hit( (array) $res['rule_ids'] );
	if ( 'gone' === $res['result'] ) {
		$code = (int) $res['code'];
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex' );
		}
		wp_die(
			esc_html( 451 === $code ? __( 'This page is not available for legal reasons.', 'rankweb' ) : __( 'This page is gone.', 'rankweb' ) ),
			esc_html( 451 === $code ? __( 'Unavailable for legal reasons', 'rankweb' ) : __( 'Gone', 'rankweb' ) ),
			array( 'response' => (int) $code )
		);
	}
	if ( $res['external'] ) {
		$host = (string) wp_parse_url( (string) $res['target'], PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $host ) {
				return array_merge( (array) $hosts, array( $host ) );
			}
		);
		wp_safe_redirect( (string) $res['target'], (int) $res['code'], 'RankWeb' );
		exit;
	}
	wp_safe_redirect( home_url( (string) $res['target'] ), (int) $res['code'], 'RankWeb' );
	exit;
}

add_action(
	'template_redirect',
	function () {
		if ( 'native' !== rankweb_redirect_store() || (int) get_option( 'rankweb_redirect_active', 0 ) < 1 || rankweb_redirect_skip_request() ) {
			return;
		}
		$res = rankweb_redirect_resolve_uri( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- normalised and matched by RankWeb_Redirect_Engine, never printed
		if ( 'redirect' === $res['result'] || 'gone' === $res['result'] ) {
			rankweb_redirect_send( $res );
		}
	},
	1
);

/* ---------- 404 log ---------- */

/** Whether the native 404 log is on (Settings → Redirect tools; off by default). */
function rankweb_404_enabled(): bool {
	return defined( 'RANKWEB_404_LOG' ) && (int) RANKWEB_404_LOG > 0;
}

/**
 * Counts a missing path: a new row, or one more hit on its row. Keeps at most RANKWEB_404_LOG_CAP rows, dropping the
 * oldest. Stores the path only: no query string, address, user agent or referrer.
 *
 * @param string $path A cleaned request path.
 * @return bool Whether it was counted.
 */
function rankweb_404_record( string $path ): bool {
	global $wpdb;
	$path = RankWeb_Redirect_Engine::clean_path( $path );
	if ( '/' === $path || strlen( $path ) > 191 || RankWeb_Redirect_Engine::is_blocked( $path ) ) {
		return false;
	}
	$path = strtolower( $path );
	$log  = rankweb_404_table();
	$now  = gmdate( 'Y-m-d H:i:s' );
	$n    = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( path, hits, last_seen ) VALUES ( %s, 1, %s ) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES( last_seen )', $log, $path, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	if ( 1 === (int) $n ) { // a new row: keep the log to its cap
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id NOT IN ( SELECT id FROM ( SELECT id FROM %i ORDER BY last_seen DESC, id DESC LIMIT %d ) AS keep )', $log, $log, RANKWEB_404_LOG_CAP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	}
	return false !== $n;
}

add_action(
	'template_redirect',
	function () {
		if ( ! rankweb_404_enabled() || 'native' !== rankweb_redirect_store() || RANKWEB_REDIRECT_DB_VERSION !== (string) get_option( 'rankweb_redirect_db', '' ) || ! is_404() || rankweb_redirect_skip_request() ) {
			return;
		}
		$req = RankWeb_Redirect_Engine::normalise_request( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- reduced to a cleaned path; the query string is dropped
		rankweb_404_record( RankWeb_Redirect_Engine::strip_base( $req['path'], rankweb_redirect_base() ) );
	},
	99
);

/**
 * The native 404 log, most hits last seen first.
 *
 * @param int $limit Rows.
 * @return array<int,array{id: int, path: string, hits: int, last_seen: string}>
 */
function rankweb_404_native_rows( int $limit ): array {
	global $wpdb;
	rankweb_redirect_maybe_install();
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, path, hits, last_seen FROM %i ORDER BY last_seen DESC, id DESC LIMIT %d', rankweb_404_table(), max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	return array_map(
		static fn( array $r ) => array(
			'id'        => (int) $r['id'],
			'path'      => (string) $r['path'],
			'hits'      => (int) $r['hits'],
			'last_seen' => (string) $r['last_seen'],
		),
		$rows
	);
}

/** Empties the 404 log. */
function rankweb_404_purge(): bool {
	global $wpdb;
	return false !== $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', rankweb_404_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table, emptied because the admin asked
}

/* ---------- Route callbacks ---------- */

/**
 * An error for a route.
 *
 * @param string[] $errors What was wrong.
 * @param int      $status HTTP status.
 */
function rankweb_redirect_rest_error( array $errors, int $status = 400 ): WP_Error {
	return new WP_Error(
		'rankweb_redirect_invalid',
		implode( ' ', $errors ),
		array(
			'status' => $status,
			'errors' => $errors,
		)
	);
}

/** The error a native-list route gives while Rank Math's list is the one in use. */
function rankweb_redirect_rest_not_native(): WP_Error {
	return rankweb_redirect_rest_error( array( 'Rank Math\'s list is in use. Add, edit and delete redirects in Rank Math → Redirections.' ), 409 );
}

/** The request's fields a rule is made of (only those sent). */
function rankweb_redirect_rest_fields( WP_REST_Request $req ): array {
	$in = array();
	foreach ( array( 'source', 'match_type', 'destination', 'status_code', 'active' ) as $k ) {
		$v = $req->get_param( $k );
		if ( null !== $v ) {
			$in[ $k ] = $v;
		}
	}
	return $in;
}

/** GET redirects/items. */
function rankweb_redirect_rest_list( WP_REST_Request $req ) {
	if ( 'native' !== rankweb_redirect_store() ) {
		return rankweb_redirect_rest_not_native();
	}
	rankweb_redirect_maybe_install();
	return rest_ensure_response(
		rankweb_redirect_native_list(
			array(
				'search'   => (string) $req->get_param( 'search' ),
				'status'   => (string) $req->get_param( 'status' ),
				'orderby'  => (string) $req->get_param( 'orderby' ),
				'order'    => (string) $req->get_param( 'order' ),
				'page'     => (int) $req->get_param( 'page' ),
				'per_page' => (int) $req->get_param( 'per_page' ),
			)
		)
	);
}

/** POST redirects/items (create) and POST redirects/items/<id> (change). */
function rankweb_redirect_rest_save( WP_REST_Request $req ) {
	if ( 'native' !== rankweb_redirect_store() ) {
		return rankweb_redirect_rest_not_native();
	}
	$id = (int) $req->get_param( 'id' );
	$in = rankweb_redirect_rest_fields( $req );
	if ( $id > 0 ) {
		$old = rankweb_redirect_native_get( $id );
		if ( ! $old ) {
			return rankweb_redirect_rest_error( array( 'That redirect does not exist.' ), 404 );
		}
		$in = array_merge( $old, $in );
	}
	$r = rankweb_redirect_native_save( $id, $in );
	if ( ! $r['ok'] ) {
		return rankweb_redirect_rest_error( $r['errors'] );
	}
	return rest_ensure_response( array( 'item' => rankweb_redirect_native_get( $r['id'] ) ) );
}

/** DELETE redirects/items/<id>. */
function rankweb_redirect_rest_delete( WP_REST_Request $req ) {
	if ( 'native' !== rankweb_redirect_store() ) {
		return rankweb_redirect_rest_not_native();
	}
	$id = (int) $req->get_param( 'id' );
	if ( ! rankweb_redirect_native_get( $id ) ) {
		return rankweb_redirect_rest_error( array( 'That redirect does not exist.' ), 404 );
	}
	return rest_ensure_response( array( 'deleted' => rankweb_redirect_native_delete( $id ) ) );
}

/** POST redirects/items/<id>/active. */
function rankweb_redirect_rest_active( WP_REST_Request $req ) {
	if ( 'native' !== rankweb_redirect_store() ) {
		return rankweb_redirect_rest_not_native();
	}
	$id  = (int) $req->get_param( 'id' );
	$old = rankweb_redirect_native_get( $id );
	if ( ! $old ) {
		return rankweb_redirect_rest_error( array( 'That redirect does not exist.' ), 404 );
	}
	$r = rankweb_redirect_native_save( $id, array_merge( $old, array( 'active' => (bool) $req->get_param( 'active' ) ? 1 : 0 ) ) );
	return $r['ok'] ? rest_ensure_response( array( 'item' => rankweb_redirect_native_get( $id ) ) ) : rankweb_redirect_rest_error( $r['errors'] );
}

/** POST redirects/404/purge. */
function rankweb_redirect_rest_purge() {
	if ( 'native' !== rankweb_redirect_store() ) {
		return rankweb_redirect_rest_error( array( 'Rank Math keeps that log; purge it in Rank Math → 404 Monitor.' ), 409 );
	}
	rankweb_redirect_maybe_install();
	return rest_ensure_response( array( 'purged' => rankweb_404_purge() ) );
}

/** POST redirects/404/redirect: a redirect from a logged missing path; the log row goes once it is saved. */
function rankweb_redirect_rest_from_404( WP_REST_Request $req ) {
	global $wpdb;
	if ( 'native' !== rankweb_redirect_store() ) {
		return rankweb_redirect_rest_not_native();
	}
	$path = strtolower( RankWeb_Redirect_Engine::clean_path( (string) $req->get_param( 'path' ) ) );
	$row  = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE path = %s', rankweb_404_table(), $path ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	if ( ! $row ) {
		return rankweb_redirect_rest_error( array( 'That path is not in the 404 log.' ), 404 );
	}
	$r = rankweb_redirect_native_save(
		0,
		array(
			'source'      => $path,
			'match_type'  => 'exact',
			'destination' => (string) $req->get_param( 'destination' ),
			'status_code' => null === $req->get_param( 'status_code' ) ? 301 : (int) $req->get_param( 'status_code' ),
		)
	);
	if ( ! $r['ok'] ) {
		return rankweb_redirect_rest_error( $r['errors'] );
	}
	$wpdb->delete( rankweb_404_table(), array( 'id' => (int) $row ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- RankWeb's own table
	return rest_ensure_response( array( 'item' => rankweb_redirect_native_get( $r['id'] ) ) );
}
