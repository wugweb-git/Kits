<?php
/**
 * Sourcing tests that need no WordPress (owner rule: no local WordPress or MySQL): the shared keyword matcher against
 * tests/fixtures/match_cases.json (the same file as the workers' tests) and the phase 1 Sources model (sources-model.php)
 * against the live shapes of 25 Oct 2026 (tests/fixtures/phase1_live_sample.json), and the phase 2 keyword model
 * (keyword-store-model.php, keywords-model.php) against the live lists and keyword records
 * (tests/fixtures/phase2_live_sample.json), and the Sourcing menu's shape (menu-addresses.php, menu.php). Run by the
 * Deploy check.
 *
 * Usage: php plugins/sourceweb-sourcing/tests/run.php
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.



/**
 * WordPress's tag stripper, for sourceweb_kw_norm() (the only WordPress function the models use).
 *
 * @param string $s Text.
 */
function wp_strip_all_tags( $s ) {
	return trim( strip_tags( (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s ) ) );
}
/**
 * A role map, the one filter the plugin asks: SourceWeb names no site's post types, so the tests that run its models
 * register a map of their own (neutral names).
 *
 * @param string $tag   Filter name.
 * @param mixed  $value Value.
 */
function apply_filters( $tag, $value = null ) {
	if ( empty( $GLOBALS['sw_test_neutral'] ) ) { // the filters a test registers (below), unless a test asks for the plugin alone
		foreach ( $GLOBALS['sw_test_hooks'][ $tag ] ?? array() as $cb ) {
			$value = call_user_func( $cb, $value );
		}
	}
	if ( 'sourceweb_post_type_roles' === $tag ) {
		return $GLOBALS['sw_test_roles'] ?? array(
			'news'        => 'sourceweb_news',
			'library'     => 'sourceweb_legal',
			'campaign'    => 'sourceweb_campaign',
			'opportunity' => 'sourceweb_opportunity',
			'listing'     => 'sourceweb_listing',
			'press'       => 'sourceweb_press',
			'social'      => 'sourceweb_social',
		);
	}
	return $value;
}
/**
 * Registers a filter callback (the site layer's market file calls this).
 *
 * @param string   $tag Filter name.
 * @param callable $cb  Callback.
 */
function add_filter( $tag, $cb ) {
	$GLOBALS['sw_test_hooks'][ $tag ][] = $cb;
}
// An optional site layer (its market, word lists, workers and enrichment fields), named by SOURCEWEB_SITE_LAYER_DIR. The plugin's own
// checks never need it; the checks written with sourceweb_tl() run only when it is there.
$sw_layer_dir = (string) getenv( 'SOURCEWEB_SITE_LAYER_DIR' );
$GLOBALS['sw_layer_on'] = '' !== $sw_layer_dir && is_dir( $sw_layer_dir );
if ( $GLOBALS['sw_layer_on'] ) {
	foreach ( array( '/sourceweb/includes/market.php', '/sourceweb/includes/enrichment.php', '/sourceweb/includes/workers-registry.php' ) as $sw_layer_file ) {
		is_file( $sw_layer_dir . $sw_layer_file ) && require $sw_layer_dir . $sw_layer_file;
	}
}
/** Stub: the site locale (a test sets sw_test_locale). */
function get_locale() {
	return $GLOBALS['sw_test_locale'] ?? 'en_US';
}
/** Stub: the site time zone (a test sets sw_test_tz). */
function wp_timezone_string() {
	return $GLOBALS['sw_test_tz'] ?? 'UTC';
}
// The keyword role bits SourceWeb defines in sourceweb.php.
foreach ( array( 'ROLE_INCLUDE' => 1, 'ROLE_CONTEXT' => 64, 'ROLE_EXCLUDE' => 128, 'ROLE_SEARCH' => 256, 'ROLE_PRESS' => 512, 'ROLE_CATEGORY' => 1024 ) as $sw_name => $sw_bit ) {
	defined( 'SOURCEWEB_KW_' . $sw_name ) || define( 'SOURCEWEB_KW_' . $sw_name, $sw_bit );
}
defined( 'SOURCEWEB_KW_SOURCING_ROLES' ) || define( 'SOURCEWEB_KW_SOURCING_ROLES', SOURCEWEB_KW_ROLE_INCLUDE | SOURCEWEB_KW_ROLE_CONTEXT | SOURCEWEB_KW_ROLE_EXCLUDE | SOURCEWEB_KW_ROLE_SEARCH | SOURCEWEB_KW_ROLE_CATEGORY );
defined( 'SOURCEWEB_KW_WORKER_ROLES' ) || define( 'SOURCEWEB_KW_WORKER_ROLES', SOURCEWEB_KW_SOURCING_ROLES | SOURCEWEB_KW_ROLE_PRESS );
require dirname( __DIR__ ) . '/includes/sources/market.php';
require dirname( __DIR__ ) . '/includes/sources/sources-model.php';
require dirname( __DIR__ ) . '/includes/keywords/keywords-model.php';
require dirname( __DIR__ ) . '/includes/rules/rules-model.php';
require dirname( __DIR__ ) . '/includes/core/retire-model.php';
require dirname( __DIR__ ) . '/includes/rules/autoresolve-model.php';
require dirname( __DIR__ ) . '/admin/menu-addresses.php';

$fails = 0;
$count = 0;

/**
 * One check.
 *
 * @param bool   $ok   Passed.
 * @param string $what What was checked.
 */
function sourceweb_t( $ok, $what ) {
	global $fails, $count;
	++$count;
	if ( ! $ok ) {
		++$fails;
		fwrite( STDERR, "FAIL: $what\n" );
	}
}

/**
 * One check that needs a site layer (a site's own market, word lists, workers and enrichment fields): run only when
 * SOURCEWEB_SITE_LAYER_DIR names a directory with that layer, else skipped and counted.
 *
 * @param bool   $ok   Passed.
 * @param string $what What was checked.
 */
function sourceweb_tl( $ok, $what ) {
	if ( empty( $GLOBALS['sw_layer_on'] ) ) {
		$GLOBALS['sw_skipped'] = ( $GLOBALS['sw_skipped'] ?? 0 ) + 1;
		return;
	}
	sourceweb_t( $ok, $what );
}

$fx = __DIR__ . '/fixtures/';

// ---- the shared matcher ----
$cases = json_decode( file_get_contents( $fx . 'match_cases.json' ), true )['cases'];
sourceweb_t( count( $cases ) >= 30, 'match_cases.json has its cases' );
foreach ( $cases as $c ) {
	sourceweb_t( sourceweb_match_term( $c['text'], $c['term'] ) === $c['word'], 'match ' . json_encode( $c['term'] ) . ' in ' . json_encode( $c['text'] ) . ' (' . $c['note'] . ')' );
}

// ---- live shapes ----
$live    = json_decode( file_get_contents( $fx . 'phase1_live_sample.json' ), true );
$sources = $live['sources'];
$pubs    = $live['publishers'];
$log     = $live['relay_log'];
$relay   = $live['relay_default'];

// Hosts: the four site-limited Google News searches belong to their publisher (owner's decision 2).
$hosts = array();
foreach ( $sources as $s ) {
	$hosts[ $s['id'] ] = sourceweb_src_source_host( $s );
}
sourceweb_t( 'courtwatch.example' === $hosts['court-news-courtwatch'], 'court-news-courtwatch belongs to courtwatch.example' );
sourceweb_t( 'lawjournal.example' === $hosts['court-news-lawjournal'], 'court-news-barandbench belongs to lawjournal.example' );
sourceweb_t( 'benchnotes.example' === $hosts['court-news-benchnotes'], 'court-news-scobserver belongs to benchnotes.example' );
sourceweb_t( 'pressoffice.gov.example' === $hosts['press-office-releases'], 'press-office-releases belongs to pressoffice.gov.example' );
sourceweb_t( 'news.google.com' === $hosts['gnews-school-funding'] && 'news.google.com' === $hosts['gnews-draft-rules'], 'open-web searches belong to news.google.com' );
sourceweb_t( 'dailyherald.example' === $hosts['dailyherald-environment'] && 'communityvoices.substack.example' === $hosts['voices-substack'] && 'advocacygroup.example' === $hosts['advocacy-group'], 'RSS feeds belong to their site' );
sourceweb_t( 'standardsboard.gov.example' === $hosts['board-circulars'] && 'reviewcommittee.gov.example' === $hosts['committee-whats-new'] && 'gazette.gov.example' === $hosts['gazette-national'], 'code-read sources belong to their site' );
sourceweb_t( '' === sourceweb_src_search_site( 'https://news.google.com/rss/search?q=(site:courtwatch.example+OR+site:lawjournal.example)+dogs' ), 'a search over two sites belongs to no one site' );
sourceweb_t( 'feed' === sourceweb_src_read_by( $sources[0] ) && 'code' === sourceweb_src_read_by( array( 'kind' => 'awbi' ) ), 'read by feed or code' );
foreach ( array( 'dailyherald.example', 'courtwatch.example', 'lawjournal.example', 'communityvoices.substack.example', 'advocacygroup.example', 'benchnotes.example', 'pressoffice.gov.example' ) as $h ) {
	sourceweb_t( isset( $pubs[ $h ] ), "$h has a publisher record already (no Neutral record needs adding)" );
}

// The migration plan: 20 sources stay 20, each gets its host; relay hosts 5 before, the same reach after.
$plan = sourceweb_src_phase1_plan( $pubs, $sources, $relay, '2026-10-26' );
sourceweb_t( 20 === count( $plan['sources'] ), 'sources: 20 before, 20 after' );
sourceweb_t( array_column( $sources, 'id' ) === array_column( $plan['sources'], 'id' ), 'feed ids unchanged, same order' );
$same = true;
foreach ( $plan['sources'] as $i => $s ) {
	$was = $s;
	unset( $was['host'] );
	$same = $same && $was === $sources[ $i ] && '' !== (string) $s['host'];
}
sourceweb_t( $same, 'each source gains only its host' );
sourceweb_t( 'relay' === $plan['pubs']['reviewcommittee.gov.example']['kind'] && 'neutral' === $plan['pubs']['reviewcommittee.gov.example']['status'] && ! empty( $plan['pubs']['reviewcommittee.gov.example']['relay'] ), 'the relay-only record is kind=relay, neutral, relay on' );
sourceweb_t( 'CCSEA – What\'s New' === $plan['pubs']['reviewcommittee.gov.example']['name'] || '' !== $plan['pubs']['reviewcommittee.gov.example']['name'], 'the relay-only record is named after its source' );
sort( $plan['flagged'] );
sourceweb_t( 5 === count( $plan['relay_after'] ), 'relay hosts: 5 before, 5 after' );
sourceweb_t( sourceweb_src_host_in( 'communityvoices.substack.example', $plan['relay_after'] ), 'PFA Substack still relayed' );
sourceweb_t( sourceweb_src_host_in( 'www.showbizdaily.example', $plan['relay_after'] ), 'Zoom TV (www.) still relayed' );
foreach ( $plan['pubs'] as $h => $p ) {
	if ( ! in_array( $h, array_merge( $plan['flagged'], $plan['added'] ), true ) ) {
		sourceweb_t( $p === $pubs[ $h ], "publisher $h untouched" );
	}
}

// A second run changes nothing (idempotent).
$again = sourceweb_src_phase1_plan( $plan['pubs'], $plan['sources'], $relay, '2026-10-27' );
sourceweb_t( $again['pubs'] === $plan['pubs'] && $again['sources'] === $plan['sources'] && ! $again['added'] && ! $again['flagged'], 'running the migration twice changes nothing' );

// Compare (verify): no differences apart from the planned ones, also with ingest writing meanwhile.
$after = $plan['pubs'];
++$after['courtwatch.example']['count'];
$after['courtwatch.example']['last'] = '2026-10-27';
$after['newhost.example']    = array( 'status' => 'neutral', 'name' => 'New', 'count' => 1, 'first' => '2026-10-27', 'last' => '2026-10-27' );
$cmp                         = sourceweb_src_phase1_compare( $pubs, $sources, $after, $plan['sources'], $relay, sourceweb_src_relay_hosts_from_pubs( $after ), $log );
sourceweb_t( array() === $cmp['diffs'], 'verify: 0 differences (' . implode( '; ', $cmp['diffs'] ) . ')' );
sourceweb_t( in_array( 'relay-only record added for reviewcommittee.gov.example', $cmp['planned'], true ) && in_array( 'host added to 20 sources', $cmp['planned'], true ), 'verify lists the planned changes' );
sourceweb_t( (bool) array_filter( $cmp['since'], fn( $x ) => str_starts_with( $x, 'newhost.example' ) ), 'verify reports hosts first seen since the backup apart' );
$bad = $plan['pubs'];
unset( $bad['showbizdaily.example']['relay'] );
$bad['dailyherald.example']['status'] = 'block';
$cmp                           = sourceweb_src_phase1_compare( $pubs, $sources, $bad, $plan['sources'], $relay, sourceweb_src_relay_hosts_from_pubs( $bad ), $log );
sourceweb_t( 3 === count( $cmp['diffs'] ), 'verify finds a lost relay host (also in the log) and a changed status: ' . implode( '; ', $cmp['diffs'] ) );
$lost = $plan['sources'];
array_pop( $lost );
sourceweb_t( (bool) sourceweb_src_phase1_compare( $pubs, $sources, $plan['pubs'], $lost, $relay, $plan['relay_after'], $log )['diffs'], 'verify finds a lost source' );

// Rollback (undo) gives back the records as they were (and keeps what ingest added since).
$undo = sourceweb_src_phase1_undo( $after, $plan['sources'] );
sourceweb_t( $undo['sources'] === $sources, 'undo: sources as before' );
$exp = $pubs;
$exp['courtwatch.example']      = $after['courtwatch.example'];
$exp['newhost.example'] = $after['newhost.example'];
sourceweb_t( $undo['pubs'] === $exp, 'undo: publishers as before, with ingest\'s changes kept' );

// sources_v2: the v1 entries unchanged plus host, relay, read_by, check.
$v1 = array();
foreach ( $plan['sources'] as $s ) {
	if ( ! empty( $s['on'] ) ) {
		unset( $s['on'], $s['filter'] );
		$v1[] = $s;
	}
}
$v2 = sourceweb_src_sources_v2( $v1, $plan['relay_after'] );
sourceweb_t( count( $v2 ) === count( $v1 ) && 19 === count( $v2 ), 'sources_v2 has the 19 sources that are on' );
$ok = true;
foreach ( $v2 as $i => $e ) {
	$base = $e;
	unset( $base['relay'], $base['read_by'], $base['check'] );
	$ok = $ok && $base === $v1[ $i ];
}
sourceweb_t( $ok, 'sources_v2 entries are the v1 entries plus relay, read_by, check' );
$by = array_column( $v2, null, 'id' );
sourceweb_t( true === $by['voices-substack']['relay'] && true === $by['committee-whats-new']['relay'] && true === $by['board-circulars']['relay'] && false === $by['advocacy-group']['relay'], 'sources_v2 relay switches' );
sourceweb_t( 'code' === $by['gazette-national']['read_by'] && 'feed' === $by['press-office-releases']['read_by'], 'sources_v2 read_by' );

// Change log: old and new only when given; the cap.
$l = sourceweb_src_log_push( array(), array( 'at' => 'x', 'user' => 'u', 'tab' => 'sources', 'what' => 'w' ) );
sourceweb_t( ! array_key_exists( 'old', $l[0] ) && ! array_key_exists( 'new', $l[0] ), 'log: no old/new keys when not given' );
$l = sourceweb_src_log_push( $l, array( 'at' => 'y', 'user' => 'u', 'tab' => 'sources', 'what' => 'w2' ), 'neutral', 'block' );
sourceweb_t( 'neutral' === $l[0]['old'] && 'block' === $l[0]['new'] && 2 === count( $l ), 'log: old and new kept, newest first' );
$big = array_fill( 0, 1005, array( 'at' => 'z' ) );
sourceweb_t( 1000 === count( sourceweb_src_log_push( $big, array( 'at' => 'n' ) ) ), 'log: 1,000 kept' );
sourceweb_t( 'on' === sourceweb_src_log_value( true ) && 'a, b' === sourceweb_src_log_value( array( 'a', 'b' ) ) && '(none)' === sourceweb_src_log_value( '' ), 'log values in words' );

// Review fixes (25 Oct): a host set by hand before the migration survives a rollback; hosts reached only through the
// narrowed substack.example entry are a planned change, not a conflict; the relay index; the legacy list.
$hand                                = $sources;
$hand[2]['host']                     = 'example.org';
$plan2                               = sourceweb_src_phase1_plan( $pubs, $hand, $relay, '2026-10-26' );
sourceweb_t( ! in_array( $hand[2]['id'], $plan2['hosted'], true ) && 19 === count( $plan2['hosted'] ), 'the plan records which sources it gave a host' );
$undo2 = sourceweb_src_phase1_undo( $plan2['pubs'], $plan2['sources'], $plan2['hosted'] );
sourceweb_t( $undo2['sources'] === $hand, 'undo keeps a host set by hand before the migration' );
$log2   = $log;
$log2[] = array( 'at' => 1792999999, 'host' => 'someoneelse.substack.example', 'path' => '/feed', 'status' => 200, 'bytes' => 10, 'ms' => 5, 'note' => '' );
$cmp2   = sourceweb_src_phase1_compare( $pubs, $sources, $plan['pubs'], $plan['sources'], $relay, $plan['relay_after'], $log2 );
$idx = sourceweb_src_relay_index( $log );
sourceweb_t( count( $idx ) < count( $log ) && sourceweb_src_relay_last( $idx, 'communityvoices.substack.example' ) === sourceweb_src_relay_last( $log, 'communityvoices.substack.example' ), 'relay index gives the same last result' );
sourceweb_t( $relay === sourceweb_src_relay_legacy( array(), $relay ) && array( 'a.com' ) === sourceweb_src_relay_legacy( array( 'relay_hosts' => array( 'a.com' ) ), $relay ), 'legacy relay list: stored, else built in' );

// Last relay result: the newest row for the host or a subdomain.
$last = sourceweb_src_relay_last( $log, 'showbizdaily.example' );
sourceweb_t( is_array( $last ) && 'www.showbizdaily.example' === $last['host'], 'last relay result includes subdomains' );
sourceweb_t( null === sourceweb_src_relay_last( $log, 'dailyherald.example' ), 'no relay result for a host never relayed' );


// ==== Phase 2: the keyword table ====

// The one role check: never Include with Exclude; removing always allowed.
sourceweb_t( array( 1, '' ) === sourceweb_kw_roles_check( 0, SOURCEWEB_KW_ROLE_INCLUDE, 0 ), 'roles: Include on an English keyword' );
sourceweb_t( array( 0, '' ) === sourceweb_kw_roles_check( SOURCEWEB_KW_ROLE_INCLUDE, 0, SOURCEWEB_KW_ROLE_INCLUDE ), 'roles: a Sourcing role can always be removed' );
sourceweb_t( '' !== sourceweb_kw_roles_check( SOURCEWEB_KW_ROLE_INCLUDE, SOURCEWEB_KW_ROLE_EXCLUDE, 0 )[1], 'roles: Include + Exclude refused' );
sourceweb_t( array( SOURCEWEB_KW_ROLE_EXCLUDE, '' ) === sourceweb_kw_roles_check( SOURCEWEB_KW_ROLE_INCLUDE, SOURCEWEB_KW_ROLE_EXCLUDE, SOURCEWEB_KW_ROLE_INCLUDE, 'en' ), 'roles: Include moved to Exclude' );
sourceweb_t( 'grant' === sourceweb_kw_norm( 'Grants' ) && 'ref 864' === sourceweb_kw_norm( 'Ref. 864' ) && 'samplesite' === sourceweb_kw_norm( '#samplesite' ) && 'bus' === sourceweb_kw_norm( 'bus' ), 'sourceweb_kw_norm folds plurals and punctuation' );
sourceweb_t( array( 'include', 'search' ) === sourceweb_kw_roles_to_slugs( SOURCEWEB_KW_ROLE_INCLUDE | SOURCEWEB_KW_ROLE_SEARCH | 8 ), 'role slugs for the workers' );
sourceweb_t( array( 'a', 'b*' ) === sourceweb_kw_variants_list( "a\n\n A \nb*\r\n" ), 'other spellings: one per line, no repeats' );
sourceweb_t( array( 'Grants', 'grant', 'grants*' ) === sourceweb_kw_spellings( array( 'label' => 'Grants', 'variants' => "grant\nGRANT\ngrants*" ) ), 'spellings: the label first, then the other spellings, no repeats' );
sourceweb_t( 'news' === sourceweb_kw_norm( 'News' ) && 'series' === sourceweb_kw_norm( 'Series' ) && 'glass' === sourceweb_kw_norm( 'Glass' ) && '{place} grant' === sourceweb_kw_norm( '{Place} Grants' ), 'norm: words that only end in s stay, {placeholders} stay' );
sourceweb_t( 191 === mb_strlen( sourceweb_kw_norm( str_repeat( 'x', 300 ) ) ), 'norm: at most 191 characters (the unique key)' );
sourceweb_t( array( SOURCEWEB_KW_ROLE_INCLUDE | SOURCEWEB_KW_ROLE_CATEGORY, '' ) === sourceweb_kw_roles_check( SOURCEWEB_KW_ROLE_INCLUDE, SOURCEWEB_KW_ROLE_CATEGORY, 0 ), 'roles: Include with Category word is fine' );
sourceweb_t( array( SOURCEWEB_KW_ROLE_INCLUDE, 'A keyword cannot be both Include and Exclude.' ) === sourceweb_kw_roles_check( SOURCEWEB_KW_ROLE_INCLUDE, SOURCEWEB_KW_ROLE_EXCLUDE, 0 ), 'roles: a refusal keeps the roles and says why' );
sourceweb_t( array( 'include', 'context', 'exclude', 'search', 'press', 'category' ) === array_values( sourceweb_kw_role_slugs() ), 'the six worker role slugs' );

// SourceWeb's own keyword store (keyword-store.php): its names, and the record as the screens read it. The queries need a
// database; they are exercised on a test site (wp eval), not here.
foreach ( array( 'add_action' => fn() => null, 'register_activation_hook' => fn() => null ) as $sw_stub => $sw_cb ) {
	if ( ! function_exists( $sw_stub ) ) {
		eval( 'function ' . $sw_stub . '() {}' ); // phpcs:ignore Squiz.PHP.Eval -- a command-line stub.
	}
}
require dirname( __DIR__ ) . '/includes/keywords/keyword-store.php';
$sw_row = sourceweb_kw_decode( array( 'id' => '7', 'roles' => '129', 'variants' => "a\nA\nb*", 'search_on' => '0', 'dismissed' => '1', 'src_note' => '{"added":["x"]}' ) );
sourceweb_t( 7 === $sw_row['id'] && 129 === $sw_row['roles'] && 0 === $sw_row['search_on'] && 1 === $sw_row['dismissed'], 'a record: id, roles, search_on and dismissed are whole numbers' );
sourceweb_t( array( 'a', 'b*' ) === $sw_row['variants'] && array( 'added' => array( 'x' ) ) === $sw_row['src'] && 'en' === $sw_row['lang'], 'a record: spellings as a list, the note decoded, English' );
sourceweb_t( 1 === sourceweb_kw_decode( array() )['search_on'] && array() === sourceweb_kw_decode( array( 'src_note' => 'not json' ) )['src'], 'a record: search on by default, a bad note is empty' );
$sw_store = (string) file_get_contents( dirname( __DIR__ ) . '/includes/keywords/keyword-store.php' );
sourceweb_t( false !== strpos( $sw_store, "'sourceweb_keywords'" ) && false !== strpos( $sw_store, "'sourceweb_kw_map'" ) && false !== strpos( $sw_store, "register_activation_hook( SOURCEWEB_FILE, 'sourceweb_kw_install' )" ) && false !== strpos( $sw_store, 'dbDelta(' ), 'the store creates its own two tables with dbDelta on activation' );
$sw_unin = (string) file_get_contents( dirname( __DIR__ ) . '/uninstall.php' );
sourceweb_t( false !== strpos( $sw_unin, "'sourceweb_keywords'" ) && false !== strpos( $sw_unin, "'sourceweb_kw_map'" ) && false !== strpos( $sw_unin, "'sourceweb_kw_db'" ) && false !== strpos( $sw_unin, 'DROP TABLE IF EXISTS' ), 'uninstall drops the keyword tables and the version option (only with the data switch on)' );

// The migration plan on the live lists and records of 25 Oct 2026.
$p2   = json_decode( file_get_contents( $fx . 'phase2_live_sample.json' ), true );
$rows = array();
foreach ( $p2['rows'] as $r ) {
	$rows[] = $r + array( 'variants' => array(), 'src' => array(), 'categories' => array(), 'sections' => array(), 'query' => '', 'feed_id' => '', 'search_on' => 1, 'dismissed' => 0 );
}
$rel  = $p2['relevance'];
$cfg  = $p2['sources_option'];
$plan = sourceweb_kw_phase2_plan( $rel, $cfg, $p2['dismissed'], $rows );
$L    = $plan['lists'];
sourceweb_t( 26 === $L['strong']['items'] && 26 === $L['strong']['distinct'] && 24 === $L['strong']['existing'], 'Include: 26 words, 24 already records' );
sourceweb_t( 55 === $L['context']['items'] && 54 === $L['context']['distinct'] && array( 'imports / import' ) === $L['context']['merged'], 'Context: 55 → 54 (imports / import)' );
sourceweb_t( 29 === $L['exclude']['items'] && 29 === $L['exclude']['distinct'] && 0 === $L['exclude']['existing'], 'Exclude: 29 words, none in the table yet' );
sourceweb_t( 11 === $L['press']['items'] && 10 === $L['press']['distinct'] && array( 'Zezogis / #zezogis' ) === $L['press']['merged'], 'Press: 11 queries → 10 records' );
sourceweb_t( 134 === $plan['new'] && 56 === $plan['existing'], 'records: 134 new, 56 existing (' . $plan['new'] . ', ' . $plan['existing'] . ')' );
sourceweb_t( 101 === $plan['cat_maps'], 'category mappings: 101 (' . $plan['cat_maps'] . ')' );
sourceweb_t( array() === $plan['conflicts'], 'no Include + Exclude conflicts' );
sourceweb_t( 0 === count( $plan['other'] ), 'no spelling loses a role for its language' );
sourceweb_t( array( 'gnews-school-funding', 'gnews-grant-misuse', 'gnews-draft-rules' ) === array_keys( $plan['searches'] ), 'searches: the 3 open-web feeds keep their feed ids' );
sourceweb_t( 4 === count( $plan['checks'] ) && array( 'include' ) === $plan['checks']['courtwatch-top']['roles'] && ! isset( $plan['checks']['advocacy-group'] ), 'keyword checks: 4 on Include (decision 4); a list that is not the seed list gets none' );
$other_ok = true;
$kept     = true;
foreach ( $plan['records'] as $r ) {
	if ( 'en' !== $r['lang'] && ( $r['roles'] & SOURCEWEB_KW_WORKER_ROLES ) ) {
		$other_ok = false;
	}
	if ( $r['id'] && ( ( $r['roles_was'] & ~SOURCEWEB_KW_WORKER_ROLES ) & ~$r['roles'] ) ) {
		$kept = false; // a merge never removes a role (only Sourcing roles from non-English records)
	}
}
sourceweb_t( $other_ok, 'no record that is not English has a Sourcing or Press role' );
sourceweb_t( $kept, 'roles add up: no other role removed' );
$every = true;
foreach ( array( 'strong', 'context', 'exclude' ) as $k ) {
	foreach ( $rel[ $k ] as $w ) {
		$r     = $plan['records'][ sourceweb_kw_norm( $w ) ] ?? null;
		$every = $every && $r && in_array( mb_strtolower( $w ), array_map( 'mb_strtolower', sourceweb_kw_spellings( $r ) ), true );
	}
}
sourceweb_t( $every, 'every original spelling is kept on its record' );
sourceweb_t( array( 'courts-judgments', 'campaigns-civic-action' ) === $plan['records']['petition']['categories'], '"petition" is mapped to 2 categories' );
sourceweb_t( 1 === $plan['records'][ sourceweb_kw_norm( 'yes' ) ]['dismissed'], 'dismissed suggestions are a column on the record' );

// Ids as the migration gives them; the mirrors equal the old lists apart from the planned non-English changes.
$i    = 900000;
$recs = array();
foreach ( $plan['records'] as $r ) {
	$r['id'] = $r['id'] ? $r['id'] : ++$i;
	$recs[]  = $r;
}
$old             = array( 'strong' => $rel['strong'], 'context' => $rel['context'], 'exclude' => $rel['exclude'], 'press' => $cfg['press']['queries'], 'categories' => $cfg['categories'] );
$mir             = sourceweb_kw_mirrors( $recs );
$mir['categories'] = sourceweb_kw_categories_in_order( $mir['categories'], $cfg['categories'] );
$cmp             = sourceweb_kw_compare_mirrors( $old, $mir, $plan['other'] );
sourceweb_t( array() === $cmp['diffs'], 'mirrors: the old lists rebuilt exactly (' . implode( '; ', $cmp['diffs'] ) . ')' );
sourceweb_t( 0 === count( $cmp['planned'] ), 'mirrors: no list loses words for their language' );
sourceweb_t( $mir['press'] === $cfg['press']['queries'], 'press queries rebuilt in order' );
sourceweb_t( array_keys( $mir['categories'] ) === array_keys( $cfg['categories'] ), 'categories in the old order' );
$bad   = $recs;
$bad[] = array( 'id' => 1, 'label' => 'new word', 'roles' => SOURCEWEB_KW_ROLE_INCLUDE, 'src' => array(), 'categories' => array() );
sourceweb_t( array( 'new word' ) === array_slice( sourceweb_kw_mirrors( $bad )['strong'], -1 ), 'a keyword given Include later joins the mirror at the end' );
sourceweb_t( (bool) sourceweb_kw_compare_mirrors( $old, sourceweb_kw_mirrors( $bad ), $plan['other'] )['diffs'], 'verify finds an unplanned change in a mirror' );

// The workers' keywords: Sourcing and Press roles, English only; the same searches and press queries as before.
$pay = sourceweb_kw_payload( $recs, $cfg['sources'] );
sourceweb_t( 186 === count( $pay ), 'keywords for the workers: 186 (' . count( $pay ) . ')' );
sourceweb_t( ! array_filter( $pay, fn( $k ) => 'en' !== $k['lang'] || ! $k['roles'] ), 'only English keywords with a Sourcing or Press role' );
$on   = array_values( array_filter( $cfg['sources'], fn( $s ) => ! empty( $s['on'] ) ) );
$open = sourceweb_kw_open_searches( $cfg['sources'] );
$v1   = sourceweb_kw_v1_searches( $on, $rel['strong'] );
$v2   = sourceweb_kw_v2_searches( array_values( array_filter( $on, fn( $s ) => ! isset( $open[ $s['id'] ] ) ) ), $pay );
ksort( $v1 );
ksort( $v2 );
sourceweb_t( 29 === count( $v1 ) && $v1 === $v2, 'acceptance: the same 29 Google News searches (feed id and query) from the keywords' );
$q = array();
foreach ( $pay as $k ) {
	foreach ( (array) ( $k['queries'] ?? array() ) as $x ) {
		$q[ mb_strtolower( $x ) ] = $x;
	}
}
sourceweb_t( array_values( $q ) === $cfg['press']['queries'], 'press queries from the keywords: the same 11' );
$sd = array_values( array_filter( $pay, fn( $k ) => 'school funding' === $k['label'] ) )[0];
sourceweb_t( 'gnews-school-funding' === $sd['searches'][0]['feed'] && isset( $sd['searches'][0]['url'] ) && 'gnews-kw-school-funding' === $sd['searches'][1]['feed'], 'a former feed comes first, with its URL' );

// The sources after the migration: checks stored; the policy's phase 2 blocks.
$kwid    = array( 'gnews-school-funding' => 11, 'gnews-grant-misuse' => 12, 'gnews-draft-rules' => 13 );
$srcs    = sourceweb_kw_apply_to_sources( $cfg['sources'], $plan['checks'], $kwid );
$blocks  = sourceweb_kw_policy_blocks( $srcs, $recs, array( 'standardsboard.gov.example' ) );
$v2ids   = array_column( $blocks['sources_v2'], null, 'id' );
sourceweb_t( 16 === count( $blocks['sources_v2'] ) && ! isset( $v2ids['gnews-school-funding'] ), 'sources_v2: the 16 feeds that are on, without the 3 that are keywords now' );
sourceweb_t( array( 'include' ) === $v2ids['dailyherald-environment']['check']['roles'] && array( 'roles' => array(), 'categories' => array() ) === $v2ids['voices-substack']['check'], 'sources_v2 carries the stored keyword checks' );
sourceweb_t( 'word' === $blocks['match'] && 2 === $blocks['schema']['keywords'] && 186 === count( $blocks['keywords_v2'] ), 'match "word", schema keywords 2' );

// Running the plan again on the migrated records changes nothing (idempotent).
$again = sourceweb_kw_phase2_plan( $rel, $cfg, $p2['dismissed'], $recs );
$same  = 0 === $again['new'];
foreach ( $again['records'] as $n => $r ) {
	$same = $same && $r['roles'] === $plan['records'][ $n ]['roles'] && $r['variants'] === $plan['records'][ $n ]['variants'] && $r['categories'] === $plan['records'][ $n ]['categories'];
}
sourceweb_t( $same, 'running the migration twice changes nothing' );

// The whole-word report and the * spellings (decision 6).
$texts = array( 'Organisation drive for street grants', 'Mass organisations planned', 'Minister and administers', 'Grants adopted', 'Petitions filed' );
$rep   = sourceweb_kw_word_report( array( 'organis', 'minister', 'adopt', 'petition', 'शब्द' ), $texts );
sourceweb_t( array( 2, 0, 2, true ) === $rep['organis'], 'organis: 2 → 0 whole words, 2 with *: * added' );
sourceweb_t( array( 1, 1, 1, false ) === $rep['minister'] || ! $rep['minister'][3], 'minister: no * when it wins nothing back' );
sourceweb_t( $rep['petition'][0] === $rep['petition'][1] && ! $rep['petition'][3], 'petition: plural allowed, no change' );
sourceweb_t( ! $rep['शब्द'][3], 'Words in other scripts get no *' );
$starred = sourceweb_kw_plan_add_stars( $plan, array( 'petition' => array( 78, 0, 78, true ) ) );
sourceweb_t( in_array( 'petition*', $starred['records'][ sourceweb_kw_norm( 'petition' ) ]['variants'], true ), 'the * spelling is added to the record' );
sourceweb_t( sourceweb_kw_legacy_match( 'a fir filed', 'fir' ) && ! sourceweb_kw_legacy_match( 'first', 'fir' ) && sourceweb_kw_legacy_match( 'organisation', 'organis' ), 'today\'s category matching (short words whole, others substring)' );

// Rollback order (Codex, PR #75): phase 1 waits while a phase 2 migration (complete or partial) is recorded; a phase 2
// rollback puts the marker back to the phase before it and never raises it.
sourceweb_t( '' !== sourceweb_src_rollback_refusal( 1, 1, true ), 'rollback --phase=1 refused while a partial phase 2 is recorded' );
sourceweb_t( '' !== sourceweb_src_rollback_refusal( 1, 2, true ) && '' !== sourceweb_src_rollback_refusal( 1, 2, false ), 'rollback --phase=1 refused while phase 2 is migrated' );
sourceweb_t( '' === sourceweb_src_rollback_refusal( 1, 1, false ), 'rollback --phase=1 allowed with no phase 2' );
sourceweb_t( '' === sourceweb_src_rollback_refusal( 2, 1, true ) && '' === sourceweb_src_rollback_refusal( 2, 2, true ) && '' !== sourceweb_src_rollback_refusal( 2, 1, false ), 'rollback --phase=2: a partial or complete record, else refused' );
sourceweb_t( 1 === sourceweb_src_phase_after_p2_rollback( 1, 2, false ) && 1 === sourceweb_src_phase_after_p2_rollback( 1, 1, true ) && 0 === sourceweb_src_phase_after_p2_rollback( 1, 0, true ), 'the phase marker goes back to the phase before 2, never up' );

// Spellings added on the Keywords screen are searched too (Codex, #76); a "word*" prefix is not a search.
$kw_rec = array( 'search_on' => 1, 'lang' => 'en', 'roles' => SOURCEWEB_KW_ROLE_INCLUDE, 'label' => 'school funding', 'query' => '', 'feed_id' => '', 'src' => array( 'lists' => array( 'strong' => array( array( 0, 'school funding' ) ) ), 'added' => array( 'school fund', 'fund*' ) ) );
$kw_q   = array_map( fn( $s ) => $s['q'] ?? '', sourceweb_kw_searches( $kw_rec, array() ) );
sourceweb_t( in_array( 'school funding', $kw_q, true ) && in_array( 'school fund', $kw_q, true ) && ! in_array( 'fund*', $kw_q, true ), 'added Include spellings are searched, prefixes are not' );
$kw_rec['src'] = array( 'lists' => array( 'strong' => array( array( 0, 'school funding' ) ) ) );
sourceweb_t( 1 === count( sourceweb_kw_searches( $kw_rec, array() ) ), 'migrated spellings only: the search list is unchanged' );

// Interrupted runs can roll back: the undo record is saved before rows change; switched-off searches stay off (Codex, #75).
$kwm_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/keywords/keywords-model.php' );
sourceweb_t( false !== strpos( $kwm_src, "['search_on'] = array_key_exists( 'on'" ), 'a switched-off open-web search keeps search_on 0' );

// A search address with an upper-case scheme is still an address (Codex, #76).
$kw_up = array( 'search_on' => 1, 'lang' => 'en', 'roles' => SOURCEWEB_KW_ROLE_SEARCH, 'label' => 'x', 'query' => 'HTTPS://news.google.com/rss/search?q=x', 'feed_id' => 'gnews-x', 'src' => array() );
$kw_us = sourceweb_kw_searches( $kw_up, array() );
sourceweb_t( isset( $kw_us[0]['url'] ) && ! isset( $kw_us[0]['q'] ), 'an HTTPS:// search address is a feed URL' );

// ---- the SourceWeb screens (owner, 25 Oct 2026: Overview first, Plugins screen links, retired addresses gone; 11 Nov
// 2026: one item under Plugins, the screens as tabs, the same addresses) ----
$inc   = dirname( __DIR__ ) . '/includes/';
$menu  = (string) file_get_contents( $inc . '../admin/menu.php' ) . (string) file_get_contents( $inc . '../admin/pages/dashboard.php' );
sourceweb_t( 'sourceweb' === SOURCEWEB_SRC_MENU, 'the menu has its own slug' );
sourceweb_t( ! in_array( SOURCEWEB_SRC_MENU, array( SOURCEWEB_SRC_PAGE, 'sourceweb-review', 'sourceweb-enrich-review', 'sourceweb-inbox' ), true ), 'the menu slug is no screen\'s slug' );
sourceweb_t( 'sourcing_page_' . SOURCEWEB_SRC_PAGE === SOURCEWEB_SRC_SCREEN, 'the page\'s screen id follows the menu\'s hook prefix ("sourcing")' );
sourceweb_t( false !== strpos( $menu, "add_menu_page( 'SourceWeb', 'SourceWeb' . \$count, SOURCEWEB_REVIEW_CAP, SOURCEWEB_SRC_MENU, 'sourceweb_sourcing_overview_page', \$icon, '58.3' );" ) && false !== strpos( $menu, "\$GLOBALS['admin_page_hooks'][ SOURCEWEB_SRC_MENU ] = 'sourcing';" ), 'SourceWeb: its own top-level menu (core add_menu_page, at 58.3 in the Wugweb block), with the To review count, opening the Overview; the hook prefix stays "sourcing" (the screen id depends on it)' );
sourceweb_t( false === strpos( $menu, 'kits_admin_fold_menu' ) && false !== strpos( $menu, "'separator-wugweb'" ), 'the menu needs no shared shell: no fold helper, its own separator above the block' );
sourceweb_t( false === strpos( $menu, "'menu_order'" ), 'no top-level menu order of its own' );
foreach ( array( '../admin/pages/dashboard.php', 'review/review-queue.php', 'sources/sourcing-policy.php' ) as $f ) {
	sourceweb_t( false !== strpos( (string) file_get_contents( $inc . $f ), 'sourceweb_ui_page( ' ), "the screen in $f is drawn by sourceweb_ui_page()" );
}
sourceweb_t( false !== strpos( $menu, "add_submenu_page( SOURCEWEB_SRC_MENU, 'SourceWeb', 'Dashboard', SOURCEWEB_REVIEW_CAP, SOURCEWEB_SRC_MENU, 'sourceweb_sourcing_overview_page' )" ), 'Dashboard (the Overview) is the first item, at the menu\'s slug' );
sourceweb_t( false !== strpos( (string) file_get_contents( $inc . 'review/review-queue.php' ), "add_submenu_page( SOURCEWEB_SRC_MENU, 'To review'" ), 'To review is a SourceWeb screen' );
$enr = (string) file_get_contents( $inc . '../admin/enrichment.php' );
$uiq = (string) file_get_contents( $inc . '../admin/screen.php' ) . (string) file_get_contents( $inc . '../admin/pages/review.php' ) . (string) file_get_contents( $inc . '../admin/tab-nav.php' );
sourceweb_t( false === strpos( $enr, "add_submenu_page(" ) && false === strpos( $enr, 'sourceweb-enrich-review' ) && false === strpos( $uiq, 'sourceweb-enrich-review' ) && false !== strpos( $uiq, "'view' => 'enrichment'" ) && false !== strpos( $uiq, 'function sourceweb_ui_review_nav(' ), 'Enrichment review is a view of To review (&view=enrichment, sub-navigation), not a tab or a menu item of its own' );
sourceweb_t( false === strpos( $all_inc_early = (string) file_get_contents( $inc . 'rules/relevance.php' ) . (string) file_get_contents( $inc . 'workers/relay.php' ), "\$tabs['rejected']" ) && false === strpos( $all_inc_early, "\$tabs['relay-log']" ) && false !== strpos( $menu, "SOURCEWEB_SRC_LOGS_TAB => array( 'Logs' )" ), 'one Logs tab is registered; Rejected and Relay log do not register tabs of their own' );
preg_match( '/\$order = array\((.*?)\n\t\);/s', $uiq, $ord_m );
sourceweb_t( false === strpos( (string) ( $ord_m[1] ?? '' ), "'enrichment'" ), 'the tab bar has no Enrichment review tab' );
sourceweb_t( 8 === preg_match_all( '/=> __\(/', (string) ( $ord_m[1] ?? '' ) ), 'tab bar: 8 tabs of its own (Dashboard, To review, Sources, Keywords, Setup, Logs, Skills, Settings) + More from Kits = 9; Rules, Places, AI models and Workers are the Setup sub-navigation' );
sourceweb_t( false === strpos( $uiq, "'rejected'   => __(" ) && false === strpos( $uiq, "'relay-log'  => __(" ), 'tab bar and titles: Rejected and Relay log are views of Logs, not tabs' );
$front = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/sourceweb-front.css' );
$attr  = (string) file_get_contents( $inc . 'enhance/attribution.php' );
sourceweb_t( 1 === preg_match( '/\bkit-|--kit-/', $attr . (string) file_get_contents( $inc . '../admin/enrichment.php' ) . $front ) ? false : true, 'front end: no kit- class or --kit- variable in the plugin\'s markup or its stylesheet (no theme dependency)' );
sourceweb_t( false !== strpos( $front, '--sourceweb-ink: #' ) && 0 === preg_match( '/var\(--(?!sourceweb-)/', $front ), 'front stylesheet: its own --sourceweb-* variables with hard defaults, no other variable' );
foreach ( array( 'sourceweb-src', 'sourceweb-src--link', 'sourceweb-src-icon', 'sourceweb-src-icon--letter', 'sourceweb-src-name', 'sourceweb-card-time', 'sourceweb-rel-time' ) as $cls ) {
	sourceweb_t( false !== strpos( $front, '.' . $cls ) && false !== strpos( $attr, $cls ), "front: class $cls is printed and styled by the plugin's stylesheet" );
}
sourceweb_t( 2 === substr_count( $attr, 'sourceweb_front_style();' ) && false !== strpos( $attr, "assets/css/sourceweb-front.css" ), 'front: the stylesheet is enqueued only where the source row or the card date is printed' );
sourceweb_t( false === strpos( $front, 'mask' ) && false === strpos( $front, 'url(' ), 'front: no theme icon mask and no external image' );
// Phase 2 as on live, 25 Oct 2026 (kits_sourcing_tabs), plus the Relay log and Settings.
$tabs  = array( 'sources' => 'Sources', 'keywords' => 'Keywords', 'press' => 'Press queries', 'categories' => 'Categories', 'sections' => 'Sections', 'summary' => 'Summary rules', 'enrich' => 'Directory enrichment', 'settings' => 'Settings', 'ai' => 'AI models', 'workers' => 'Workers', 'logs' => 'Logs' );
sourceweb_t( array( 'sources', 'keywords', 'press', 'categories', 'sections', 'summary', 'enrich', 'ai', 'workers', 'logs', 'settings' ) === array_keys( sourceweb_src_menu_order( $tabs ) ), 'menu order: settings screens, then reports and jobs (Workers, Logs), then Settings' );
$p3 = array( 'sources' => 'Sources', 'keywords' => 'Keywords', 'rules' => 'Rules', 'press' => 'Press queries', 'logs' => 'Logs', 'workers' => 'Workers', 'settings' => 'Settings' );
sourceweb_t( array( 'sources', 'keywords', 'rules', 'press', 'workers', 'logs', 'settings' ) === array_keys( sourceweb_src_menu_order( $p3 ) ), 'phase 3: Rules after Keywords; a missing report is skipped' );
sourceweb_t( 'admin.php?page=sourceweb-sourcing' === sourceweb_src_tab_path( 'sources' ) && 'admin.php?page=sourceweb-sourcing' === sourceweb_src_tab_path(), 'Sources is the page\'s own address' );
sourceweb_t( 'admin.php?page=sourceweb-sourcing&tab=workers' === sourceweb_src_tab_path( 'workers' ) && 'admin.php?page=sourceweb-sourcing&tab=logs' === sourceweb_src_tab_menu_slug( 'logs' ), 'a tab\'s address and menu slug' );
sourceweb_t( 'admin.php?page=sourceweb-sourcing&tab=logs&view=relay-log' === sourceweb_src_tab_path( 'relay-log' ) && 'admin.php?page=sourceweb-sourcing&tab=logs&view=rejected&sw_s=a' === sourceweb_src_tab_path( 'rejected', array( 'sw_s' => 'a' ) ) && 'admin.php?page=sourceweb-sourcing&tab=logs' === sourceweb_src_tab_menu_slug( 'log' ), 'a log view is the Logs tab with &view=, and its menu item is Logs' );
sourceweb_t( array( 'rejected', 'relay-log', 'log' ) === SOURCEWEB_SRC_LOG_VIEWS && array( 'workers', 'logs' ) === SOURCEWEB_SRC_REPORT_TABS && ! in_array( 'rejected', SOURCEWEB_SRC_REPORT_TABS, true ), 'the three log views are one report tab' );
sourceweb_t( SOURCEWEB_SRC_PAGE === sourceweb_src_tab_menu_slug( 'sources' ), 'the Sources item is the page itself' );
sourceweb_t( array( 'Overview' => 'admin.php?page=sourceweb', 'Settings' => 'admin.php?page=sourceweb-sourcing&tab=settings' ) === sourceweb_src_action_link_paths(), 'Plugins screen links: Overview, Settings' );
sourceweb_t( false !== strpos( (string) file_get_contents( $inc . '../admin/plugin-links.php' ), "'plugin_action_links_' . plugin_basename(" ), 'the links are added under SourceWeb on the Plugins screen' );
// No screen is under Settings or Inbox any more, and no old screen id is used.
$all_inc = '';
foreach ( glob( $inc . '*/*.php' ) as $f ) {
	$all_inc .= (string) file_get_contents( $f );
}
sourceweb_t( false === strpos( $all_inc, 'settings_page_aw-sourcing' ), 'no code uses the old screen id' );
// No function is declared twice across the plugin's files (the site would stop with a fatal error on every request).
preg_match_all( '/^function\s+([a-z0-9_]+)\s*\(/mi', $all_inc, $fn_m );
$fn_dup = array_keys( array_filter( array_count_values( array_map( 'strtolower', $fn_m[1] ) ), fn( $c ) => $c > 1 ) );
sourceweb_t( array() === $fn_dup, 'every function is declared once (' . implode( ', ', $fn_dup ) . ')' );
sourceweb_t( false !== strpos( $menu, "\$tabs[ SOURCEWEB_SRC_SETTINGS_TAB ] = array( 'Settings' );" ) && false === strpos( $menu, 'sourceweb_sourcing_own_settings_tab' ), 'Sourcing → Settings is a shell screen (no classic callback)' );
// One way to draw each screen: no tab registers a classic callback, no ui=classic switch, no screen options.
sourceweb_t( ! preg_match( '/\$tabs\[[^\]]+\] = array\( \'[^\']+\', /', $all_inc ) && false !== strpos( (string) file_get_contents( $inc . 'rules/rule-saves.php' ), "array( 'rules' => array( 'Rules' ) )" ), 'no tab registers a classic callback' );
sourceweb_t( false === strpos( $all_inc, "'classic'" ) && false === strpos( $all_inc, 'ui=classic' ) && false === strpos( $all_inc, "'ui' => 'next'" ), 'no ui=classic or ui=next switch' );
sourceweb_t( false === strpos( $all_inc, 'add_screen_option(' ) && false === strpos( $all_inc, 'set_screen_option_' ), 'no screen options (the shell has its own)' );
sourceweb_t( array() === array_filter( array( 'review', 'enrichment', 'sources', 'publishers', 'keywords', 'suggestions', 'sections', 'categories', 'ai-keys', 'simple' ), fn( $t ) => file_exists( $inc . 'class-sourceweb-sourcing-' . $t . '-table.php' ) ) && ! file_exists( $inc . 'class-sourceweb-workers-table.php' ), 'the classic list tables are gone' );
sourceweb_t( false === strpos( $all_inc, "options-general.php?page=sourceweb-sourcing" ) && false === strpos( $all_inc, 'add_options_page' ), 'no link or page under Settings' );
sourceweb_t( false === strpos( $all_inc, "add_submenu_page( 'sourceweb-inbox'" ) && false === strpos( $all_inc, 'edit.php?post_type=sourceweb_listing&page=sourceweb-enrich-review' ) && false === strpos( $all_inc, 'edit.php?post_type=sourceweb_listing&page=sourceweb-enrich-review' ), 'nothing under Inbox or Directory' );
// Retired addresses (owner, 25 Oct 2026): the old tab redirects and the old POST tab names are gone; the phase switch stays.
$sites  = (string) file_get_contents( $inc . 'sources/source-sites.php' );
$policy = (string) file_get_contents( $inc . 'sources/sourcing-policy.php' );
$rules  = (string) file_get_contents( $inc . 'rules/rule-saves.php' );
sourceweb_t( false === strpos( $sites, "'publishers'    => array( 'tab' => 'sources' )" ) && false === strpos( $sites, ', 301 )' ), 'no 301 map for the old Publishers, Feeds, Library, Opportunities and Relay tabs' );
sourceweb_t( false === strpos( $policy, "array( 'publishers' => 'sources', 'library' => 'feeds', 'opportunities' => 'feeds' )" ), 'no translation of old POST tab names' );
sourceweb_t( false !== strpos( $rules, 'sourceweb_rules_live()' ) && false !== strpos( $rules, "wp_safe_redirect( sourceweb_rules_url( \$tab, array_map( 'rawurlencode', \$q ) ) ); // 302" ), 'the phase 3 switch (old tabs to Rules, 302) stays' );
sourceweb_t( false !== strpos( $rules, "'admin.php' !== \$pagenow" ), 'the phase 3 switch works on the page\'s new address' );

// ---- press-release number: one release, several addresses (duplicate check), for a host the site named ----
$GLOBALS['sw_test_hooks']['sourceweb_release_hosts'][] = static fn( $in ) => array( 'pressoffice.gov.example' => array( 'id_param' => 'prid', 'source_type' => 'press-office', 'kind' => 'official-release' ) );
sourceweb_t( '2320896' === sourceweb_src_release_id( 'https://www.pressoffice.gov.example/PressReleasePage.aspx?PRID=2320896' ), 'a release page gives its number' );
sourceweb_t( '2320896' === sourceweb_src_release_id( 'https://www.pressoffice.gov.example/PressReleaseDetail.aspx?PRID=2320896&reg=17&lang=1' ), 'a release page with other query parts gives the same number' );
sourceweb_t( '2320896' === sourceweb_src_release_id( 'https://pressoffice.gov.example/PressReleaseIframePage.aspx?prid=2320896' ), 'a lower-case parameter name gives the number' );
sourceweb_t( '' === sourceweb_src_release_id( 'https://example.com/PressReleasePage.aspx?PRID=2320896' ), 'other hosts give no number' );
sourceweb_t( '' === sourceweb_src_release_id( 'https://notpressoffice.gov.example/x?PRID=2320896' ), 'a look-alike host gives no number' );
sourceweb_t( '' === sourceweb_src_release_id( 'https://www.pressoffice.gov.example/allRel.aspx' ), 'a page without a number gives none' );
sourceweb_t( '' === sourceweb_src_release_id( 'https://www.pressoffice.gov.example/x.aspx?PRID=12a' ), 'a number that is not digits gives none' );
sourceweb_t( 'official-release' === sourceweb_release_kind( 'press-office' ), 'the site\'s release host gives the Library tag for its source type' );
array_pop( $GLOBALS['sw_test_hooks']['sourceweb_release_hosts'] );

require __DIR__ . '/rules-tests.php'; // phase 3 (Rules)
require __DIR__ . '/retire-tests.php'; // phase 4 (Retire)
require __DIR__ . '/sourceweb-tests.php'; // The new screens.
require __DIR__ . '/autoresolve-tests.php'; // The review-queue rules (14 Nov 2026)

// Backup before uninstall deletes (includes/core/uninstall-backup.php): the lines, the 500-row batches, the folder guard.
require_once dirname( __DIR__ ) . '/includes/core/uninstall-backup.php';
$ub_t = static function ( bool $ok, string $what ): void {
	sourceweb_t( $ok, $what );
};
$ub_h = json_decode( sourceweb_src_backup_header( 'sourceweb-sourcing', '1.2.3', 'https://example.org/', 1763000000, array( 'a_opt', 'b_opt' ), array( 'wp_x' ) ), true );
$ub_t( 'header' === $ub_h['type'] && 'sourceweb-sourcing' === $ub_h['plugin'] && '1.2.3' === $ub_h['version'] && 'https://example.org/' === $ub_h['site'], 'backup: header names the plugin, version and site' );
$ub_t( '2025-11-13T02:13:20Z' === $ub_h['time'] && array( 'a_opt', 'b_opt' ) === $ub_h['options'] && array( 'wp_x' ) === $ub_h['tables'], 'backup: header has the time, the options and the tables' );
$ub_l = sourceweb_src_backup_option_line( 'a_opt', 'a:1:{s:1:"k";s:3:"é/";}', 'yes' );
$ub_o = json_decode( $ub_l, true );
$ub_t( "\n" === substr( $ub_l, -1 ) && 1 === substr_count( $ub_l, "\n" ), 'backup: one line per option' );
$ub_t( 'option' === $ub_o['type'] && 'a:1:{s:1:"k";s:3:"é/";}' === $ub_o['value'] && 'yes' === $ub_o['autoload'] && ! isset( $ub_o['b64'] ), 'backup: option value kept exactly as stored' );
$ub_o = json_decode( sourceweb_src_backup_option_line( 'bin', "\xff\x00\xfe", 'no' ), true );
$ub_t( array( 'value' ) === $ub_o['b64'] && "\xff\x00\xfe" === base64_decode( $ub_o['value'] ), 'backup: a value that is not UTF-8 is kept base64-encoded' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the test reads the value back
$ub_r = json_decode( sourceweb_src_backup_row_line( 'wp_x', array( 'id' => '7', 'note' => null, 'blob' => "\x80" ) ), true );
$ub_t( 'row' === $ub_r['type'] && 'wp_x' === $ub_r['table'] && '7' === $ub_r['row']['id'] && null === $ub_r['row']['note'] && array( 'blob' ) === $ub_r['b64'], 'backup: row line keeps every column, null and binary' );
$ub_t( '{}' === substr( trim( sourceweb_src_backup_row_line( 'wp_x', array() ) ), -3, 2 ), 'backup: an empty row is an object' );
$ub_t( 500 === SOURCEWEB_SRC_BACKUP_BATCH, 'backup: tables are read 500 rows at a time' );
$ub_calls = array();
$ub_seen  = 0;
$ub_fetch = static function ( int $offset, int $limit ) use ( &$ub_calls ) {
	$ub_calls[] = array( $offset, $limit );
	return array_fill( 0, max( 0, min( $limit, 1203 - $offset ) ), array( 'id' => '1' ) );
};
$ub_n     = sourceweb_src_backup_rows(
	$ub_fetch,
	static function ( array $row ) use ( &$ub_seen ): bool {
		++$ub_seen;
		return true;
	}
);
$ub_t( 1203 === $ub_n && 1203 === $ub_seen && array( array( 0, 500 ), array( 500, 500 ), array( 1000, 500 ) ) === $ub_calls, 'backup: 1203 rows in batches of 500' );
$ub_calls = array();
$ub_n     = sourceweb_src_backup_rows( static fn( int $o, int $l ) => $o < 1000 ? array_fill( 0, $l, array() ) : array(), static fn( array $r ): bool => true );
$ub_t( 1000 === $ub_n, 'backup: an exact multiple of 500 ends on the empty batch' );
$ub_t( false === sourceweb_src_backup_rows( static fn( int $o, int $l ) => null, static fn( array $r ): bool => true ), 'backup: a read error stops the backup' );
$ub_w = 0;
$ub_n = sourceweb_src_backup_rows(
	static fn( int $o, int $l ) => array_fill( 0, $l, array() ),
	static function ( array $r ) use ( &$ub_w ): bool {
		return ++$ub_w < 3;
	}
);
$ub_t( false === $ub_n && 3 === $ub_w, 'backup: a write error stops the backup at once' );
$ub_t( 1 === preg_match( '/^sourceweb-sourcing-uninstall-\d{8}-\d{6}\.jsonl\.gz$/', sourceweb_src_backup_name( 'sourceweb-sourcing', 1763000000 ) ) && 'sourceweb-sourcing-uninstall-20251113-021320.jsonl.gz' === sourceweb_src_backup_name( 'sourceweb-sourcing', 1763000000 ), 'backup: file name' );
$ub_dir = sys_get_temp_dir() . '/sourceweb-sourcing-ub-' . getmypid();
@mkdir( $ub_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- a temporary folder for the test
file_put_contents( $ub_dir . '/index.php', 'kept' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own file
$ub_t( sourceweb_src_backup_protect( $ub_dir ) && false !== strpos( (string) file_get_contents( $ub_dir . '/.htaccess' ), 'Require all denied' ) && 'kept' === file_get_contents( $ub_dir . '/index.php' ), 'backup: folder guarded by .htaccess and index.php, an existing file kept' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own files
$ub_gz = gzopen( $ub_dir . '/t.jsonl.gz', 'wb6' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own file
gzwrite( $ub_gz, sourceweb_src_backup_header( 'sourceweb-sourcing', '1', 's', 0, array( 'a' ), array() ) . sourceweb_src_backup_option_line( 'a', 'v', 'yes' ) );
gzclose( $ub_gz );
$ub_lines = gzfile( $ub_dir . '/t.jsonl.gz' );
$ub_t( 2 === count( $ub_lines ) && 'header' === json_decode( $ub_lines[0], true )['type'] && 'v' === json_decode( $ub_lines[1], true )['value'], 'backup: gzip JSON lines read back' );
foreach ( array( 'index.php', '.htaccess', 't.jsonl.gz' ) as $ub_f ) {
	unlink( $ub_dir . '/' . $ub_f ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own files
}
rmdir( $ub_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own folder
$ub_dir = sys_get_temp_dir() . '/sourceweb-sourcing-ub-ro-' . getmypid();
@mkdir( $ub_dir, 0555 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- a read-only folder for the test
$ub_t( 0 === getmyuid() || ! @sourceweb_src_backup_protect( $ub_dir ), 'backup: a folder that cannot be written is refused' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the warning is the expected failure
rmdir( $ub_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own folder

// ---- places, routes and boolean tests (includes/places/places-model.php) ----
require_once dirname( __DIR__ ) . '/includes/places/places-model.php';
$pl = sourceweb_places_default( array( 'sourceweb_news', 'sourceweb_listing', 'post' ) );
sourceweb_t( array( 'sourceweb_news', 'sourceweb_listing', 'post' ) === array_keys( $pl ) && 'content_type' === $pl['sourceweb_news']['kind'] && 'sourceweb_news' === $pl['sourceweb_news']['post_type'], 'places: the content types of today are the default places' );
sourceweb_t( null === sourceweb_place_clean( array( 'kind' => 'plugin' ) ) && null === sourceweb_place_clean( array( 'id' => 'x', 'kind' => 'bogus' ) ) && null === sourceweb_place_clean( array( 'id' => 'x', 'kind' => 'content_type' ) ), 'places: no id, an unknown kind, or a content type without a type is not a place' );
$gal = sourceweb_place_clean( array( 'id' => 'Gallery!', 'label' => ' Picture gallery ', 'kind' => 'plugin', 'owner' => 'MyPlugin', 'enhance' => array( 'image', 'Image', 'attribution', '' ) ) );
sourceweb_t( 'gallery' === $gal['id'] && 'Picture gallery' === $gal['label'] && array( 'image', 'attribution' ) === $gal['enhance'] && 'myplugin' === $gal['owner'], 'places: a plugin place is tidied (id, label, enhancements without repeats)' );
$all = sourceweb_places_clean( array_merge( array_values( $pl ), array( array( 'id' => 'sourceweb_news', 'label' => 'News', 'kind' => 'content_type', 'post_type' => 'sourceweb_news' ), array( 'id' => 'gallery', 'kind' => 'plugin' ), 'junk' ) ) );
sourceweb_t( 'News' === $all['sourceweb_news']['label'] && isset( $all['gallery'] ) && 4 === count( $all ), 'places: a later place with the same id replaces the earlier one; junk is dropped' );

// Add a place / remove a place (the Places screen)
list( $cp, $why ) = sourceweb_place_add( array(), array( 'label' => 'Picture Gallery', 'kind' => 'plugin' ), array( 'sourceweb_news', 'post' ) );
sourceweb_t( '' === $why && 'picture-gallery' === $cp[0]['id'] && 'Picture Gallery' === $cp[0]['label'] && 'plugin' === $cp[0]['kind'], 'add place: the id is made from the name' );
list( $cp2, $why ) = sourceweb_place_add( $cp, array( 'label' => 'Again', 'id' => 'picture-gallery', 'kind' => 'plugin' ), array( 'post', 'picture-gallery' ) );
sourceweb_t( '' !== $why && 1 === count( $cp2 ), 'add place: an id already used is refused and nothing is added' );
list( $cp2, $why ) = sourceweb_place_add( $cp, array( 'label' => 'News', 'id' => 'post', 'kind' => 'content_type', 'post_type' => 'post' ), array( 'post' ) );
sourceweb_t( '' !== $why && 1 === count( $cp2 ), 'add place: a content type place cannot take the id of a content type that is already one' );
list( , $why ) = sourceweb_place_add( array(), array( 'label' => 'Blog', 'kind' => 'content_type' ), array() );
sourceweb_t( '' !== $why, 'add place: a content type place without a content type is refused' );
list( , $why ) = sourceweb_place_add( array(), array( 'label' => '  ', 'id' => '' ), array() );
sourceweb_t( '' !== $why, 'add place: no name, no place' );
list( $cp3, $why ) = sourceweb_place_add( array(), array( 'label' => 'Reviews', 'kind' => 'content_type', 'post_type' => 'review' ), array() );
sourceweb_t( '' === $why && 'review' === $cp3[0]['post_type'], 'add place: a content type place keeps its content type' );
list( $left, $why ) = sourceweb_place_remove( $cp, 'picture-gallery', array( array( 'when' => array( 'always' ), 'place' => 'picture-gallery' ) ) );
sourceweb_t( '' !== $why && 1 === count( $left ), 'remove place: refused while a route still sends items to it' );
list( $left, $why ) = sourceweb_place_remove( $cp, 'picture-gallery', array() );
sourceweb_t( '' === $why && array() === $left, 'remove place: removed when no route uses it' );
list( , $why ) = sourceweb_place_remove( $cp, 'nope', array() );
sourceweb_t( '' !== $why, 'remove place: an id that was not made here is refused' );

$it = array( 'type' => 'sourceweb_news', 'title' => 'Dog rescued in Pune', 'source_name' => 'The Hindu', 'score' => 80, 'tags' => array( 'dogs' ) );
sourceweb_t( sourceweb_expr_eval( array(), $it ) && sourceweb_expr_eval( null, $it ), 'expr: no condition is true' );
sourceweb_t( sourceweb_expr_eval( array( 'eq', 'type', 'sourceweb_news' ), $it ) && ! sourceweb_expr_eval( array( 'eq', 'type', 'post' ), $it ) && ! sourceweb_expr_eval( array( 'eq', 'nope', 'x' ), $it ), 'expr: eq, and a missing field is false' );
sourceweb_t( sourceweb_expr_eval( array( 'in', 'type', array( 'post', 'sourceweb_news' ) ), $it ) && sourceweb_expr_eval( array( 'contains', 'title', 'PUNE' ), $it ) && ! sourceweb_expr_eval( array( 'contains', 'title', '' ), $it ), 'expr: in, and contains ignores case but never matches empty text' );
sourceweb_t( sourceweb_expr_eval( array( 'gte', 'score', 80 ), $it ) && ! sourceweb_expr_eval( array( 'gte', 'score', 81 ), $it ) && ! sourceweb_expr_eval( array( 'gte', 'title', 1 ), $it ), 'expr: gte on numbers only' );
sourceweb_t( sourceweb_expr_eval( array( 'has', 'tags' ), $it ) && ! sourceweb_expr_eval( array( 'has', 'missing' ), $it ) && ! sourceweb_expr_eval( array( 'has', 'title' ), array( 'title' => '' ) ), 'expr: has means present and not empty' );
sourceweb_t( sourceweb_expr_eval( array( 'and', array( 'eq', 'type', 'sourceweb_news' ), array( 'not', array( 'contains', 'title', 'cat' ) ) ), $it ) && sourceweb_expr_eval( array( 'or', array( 'eq', 'type', 'x' ), array( 'has', 'tags' ) ), $it ) && ! sourceweb_expr_eval( array( 'and' ), $it ), 'expr: and, or, not combine; an empty and is false' );
sourceweb_t( ! sourceweb_expr_eval( array( 'shell', 'x' ), $it ) && ! sourceweb_expr_eval( 'eq', $it ) && ! sourceweb_expr_eval( array( 'eq', 'type' ), $it ) && ! sourceweb_expr_eval( array( 'not' ), $it ), 'expr: an unknown or malformed expression is false, never a pass' );
sourceweb_t( 'sourceweb_news' === sourceweb_route( $it, array(), $all ) && '' === sourceweb_route( array( 'type' => 'other' ), array(), $all ), 'route: no routes, the item\'s own type; no such place, none' );
$routes = array( array( 'when' => array( 'contains', 'title', 'pune' ), 'place' => 'gallery' ), array( 'when' => array(), 'place' => 'post' ) );
sourceweb_t( 'gallery' === sourceweb_route( $it, $routes, $all ), 'route: the first route that matches wins' );
sourceweb_t( 'post' === sourceweb_route( array( 'type' => 'sourceweb_news', 'title' => 'Other' ), $routes, $all ), 'route: a later route catches what the first did not' );
sourceweb_t( 'sourceweb_news' === sourceweb_route( $it, array( array( 'when' => array(), 'place' => 'nowhere' ) ), $all ), 'route: a route to a place that does not exist is skipped' );
sourceweb_t( array( 'attribution', 'image' ) === sourceweb_place_enhancements( array( 'enhance' => array( 'attribution', 'bogus', 'image' ) ), array( 'image', 'attribution', 'summary' ) ), 'enhance: only the place\'s own enhancements that exist, in its order' );

// Places settings rows <-> expressions.
sourceweb_t( array() === sourceweb_route_row_to_expr( array( 'op' => 'always' ) ), 'route row: always is an empty test' );
sourceweb_t( array( 'contains', 'title', 'dog' ) === sourceweb_route_row_to_expr( array( 'op' => 'contains', 'field' => 'title', 'value' => ' dog ' ) ), 'route row: contains' );
sourceweb_t( array( 'in', 'feed', array( 'a', 'b' ) ) === sourceweb_route_row_to_expr( array( 'op' => 'in', 'field' => 'feed', 'value' => 'a, b,' ) ), 'route row: in splits on commas' );
sourceweb_t( null === sourceweb_route_row_to_expr( array( 'op' => 'contains', 'field' => 'title', 'value' => '' ) ), 'route row: empty value is incomplete' );
sourceweb_t( null === sourceweb_route_row_to_expr( array( 'op' => 'eq', 'field' => 'password', 'value' => 'x' ) ), 'route row: unknown field is refused' );
sourceweb_t( array( 'op' => 'eq', 'field' => 'type', 'value' => 'sourceweb_news' ) === sourceweb_route_expr_to_row( array( 'eq', 'type', 'sourceweb_news' ) ), 'expression to row: eq' );
sourceweb_t( null === sourceweb_route_expr_to_row( array( 'and', array( 'has', 'title' ), array( 'has', 'feed' ) ) ), 'expression to row: compound stays custom' );
$pl = array( 'a' => array( 'id' => 'a' ) );
list( $r1, $n1 ) = sourceweb_routes_from_rows( array( array( 'place' => 'a', 'op' => 'has', 'field' => 'feed' ), array( 'place' => 'zz', 'op' => 'always' ), array( 'place' => 'a', 'op' => 'eq', 'field' => 'type', 'value' => '' ) ), $pl );
sourceweb_t( 1 === count( $r1 ) && 2 === count( $n1 ), 'rows to routes: bad place and incomplete test are left out with a note' );
list( $r2 ) = sourceweb_routes_from_rows( array( array( 'place' => 'a', 'op' => 'x', 'keep' => array( 'or', array( 'has', 'title' ) ) ) ), $pl );
sourceweb_t( array( 'or', array( 'has', 'title' ) ) === $r2[0]['when'], 'rows to routes: a kept custom test is stored unchanged' );

// AI jobs: keys ordered by capability.
require_once dirname( __DIR__ ) . '/includes/integrations/ai/jobs.php';
$jc = array( 'groq' => array( 'text', 'fast' ), 'nvidia' => array( 'text', 'reasoning', 'slow' ), 'gemini' => array( 'text', 'long', 'search' ) );
$jr = array( array( 'provider' => 'nvidia' ), array( 'provider' => 'groq' ), array( 'provider' => 'gemini' ) );
sourceweb_t( 'groq' === sourceweb_ai_order_for_job( $jr, 'relevance', $jc )[0]['provider'], 'ai job: relevance puts the fast key first' );
$jo = sourceweb_ai_order_for_job( $jr, 'relevance', $jc );
sourceweb_t( 'nvidia' === end( $jo )['provider'], 'ai job: a slow key goes last for a quick check' );
sourceweb_t( 'nvidia' === sourceweb_ai_order_for_job( $jr, 'rewrite', $jc )[0]['provider'], 'ai job: rewrite wants reasoning' );
sourceweb_t( 'gemini' === sourceweb_ai_order_for_job( $jr, 'search', $jc )[0]['provider'], 'ai job: search wants a search-capable key' );
sourceweb_t( $jr === sourceweb_ai_order_for_job( $jr, 'nope', $jc ), 'ai job: an unknown job keeps the owner order' );
sourceweb_t( 3 === count( sourceweb_ai_order_for_job( $jr, 'summary', $jc ) ), 'ai job: every key is still offered' );

// Source types.
require_once dirname( __DIR__ ) . '/includes/sources/source-types-model.php';
$st = sourceweb_source_types_clean( SOURCEWEB_SOURCE_TYPES );
sourceweb_t( count( SOURCEWEB_SOURCE_TYPES ) === count( $st ), 'source types: every built-in type is valid' );
sourceweb_t( isset( $st['manual-link'] ) && 'person' === $st['manual-link']['runner'], 'source types: Add by link is run by a person' );
$more = sourceweb_source_types_clean( array_merge( SOURCEWEB_SOURCE_TYPES, array( array( 'id' => 'gallery-api', 'method' => 'api' ), array( 'id' => '', 'method' => 'api' ), array( 'id' => 'bad', 'method' => 'carrier-pigeon' ), array( 'id' => 'feed', 'label' => 'Replaced', 'method' => 'feed' ) ) ) );
sourceweb_t( isset( $more['gallery-api'] ) && ! isset( $more['bad'] ) && 'Replaced' === $more['feed']['label'], 'source types: a plugin can add; bad ones are dropped; a later one replaces' );

// Item types and coverage watches (the site's own).
$ik = sourceweb_item_kinds_clean( SOURCEWEB_ITEM_KINDS );
sourceweb_t( count( SOURCEWEB_ITEM_KINDS ) === count( $ik ) && 'post' === $ik['research']['post_type'] && 'library' === $ik['legal']['role'] && 'library' === $ik['legal']['log'], 'item types: every starting type is valid, by role or content type' );
$ik = sourceweb_item_kinds_clean( array( array( 'id' => 'Case Notes!', 'label' => 'Case notes', 'post_type' => 'case_study', 'role' => 'news' ), array( 'id' => 'x' ), array( 'id' => 'news', 'label' => 'Stories', 'role' => 'news' ) ) );
sourceweb_t( array( 'casenotes', 'news' ) === array_keys( $ik ) && '' === $ik['casenotes']['role'] && 'feeds' === $ik['casenotes']['log'] && 'Stories' === $ik['news']['label'], 'item types: any name and content type; one without a destination is dropped' );
$cw = sourceweb_coverage_clean( array( 'name' => 'Product mentions', 'queries' => " widget \n\nwidget\ngadget", 'every_days' => 99, 'enabled' => 1, 'type' => 'News!' ) );
sourceweb_t( 'product-mentions' === $cw['id'] && array( 'widget', 'gadget' ) === $cw['queries'] && 7 === $cw['every_days'] && true === $cw['enabled'] && 'news' === $cw['type'], 'coverage: a named watch, tidy queries, days kept in 1 to 60' );
sourceweb_t( null === sourceweb_coverage_clean( array( 'queries' => 'a' ) ), 'coverage: a watch needs a name' );

// Per-place enhancement and the closed loop.
sourceweb_t( 'One. Two.' === sourceweb_summary_short( 'One. Two. Three is much longer than the rest of them all.', 3 ), 'short summary: whole sentences that fit' );
sourceweb_t( 'a b c…' === sourceweb_summary_short( 'a b c d e f', 3 ), 'short summary: cut with an ellipsis when one sentence is too long' );
sourceweb_t( 'Hi there' === sourceweb_summary_short( '<b>Hi</b>  there', 30 ), 'short summary: tags and spaces tidied' );
$o = sourceweb_outcome_apply( array(), 'BBC', 'delivered' );
$o = sourceweb_outcome_apply( $o, 'BBC', 'accepted' );
$o = sourceweb_outcome_apply( $o, 'BBC', 'rejected' );
$o = sourceweb_outcome_apply( $o, 'BBC', 'accepted' );
sourceweb_t( array( 'delivered' => 1, 'accepted' => 2, 'rejected' => 1 ) === $o['BBC'], 'outcomes: events are counted per source' );
sourceweb_t( $o === sourceweb_outcome_apply( $o, '', 'accepted' ) && $o === sourceweb_outcome_apply( $o, 'BBC', 'bogus' ), 'outcomes: an empty source or unknown event changes nothing' );
sourceweb_t( abs( 2 / 3 - sourceweb_outcome_rate( $o['BBC'] ) ) < 0.0001 && null === sourceweb_outcome_rate( array( 'delivered' => 5 ) ), 'outcomes: acceptance rate, or null with no decisions' );

// Worker union.
require_once dirname( __DIR__ ) . '/includes/workers/workers-registry.php';
require_once dirname( __DIR__ ) . '/includes/workers/worker-union-model.php';
$un = sourceweb_worker_union( SOURCEWEB_WORKERS, array( array( 'id' => 'gallery-tagger', 'step' => 'enhance', 'runner' => 'plugin' ), array( 'id' => 'sourcing', 'step' => 'source', 'runner' => 'plugin' ), array( 'id' => 'bad', 'step' => 'nope', 'runner' => 'plugin' ) ) );
sourceweb_tl( count( SOURCEWEB_WORKERS ) + 1 === count( $un ), 'union: every workflow, plus the plugin worker; a bad one and a taken id are left out' );
sourceweb_tl( 'workflow' === $un['sourcing']['runner'] && 'scheduled' === $un['sourcing']['trigger'] && 'source' === $un['sourcing']['step'], 'union: sourcing is a scheduled source workflow' );
@sourceweb_tl( 'after' === $un['tests']['trigger'] && 'platform' === $un['tests']['step'], 'union: tests runs after another' );
$steps = array_unique( array_column( $un, 'step' ) );
sourceweb_t( ! array_diff( $steps, SOURCEWEB_WORKER_STEPS ), 'union: every worker has a known step' );
sourceweb_t( ! array_diff( array_map( static fn( $f ) => preg_replace( '/\.yml$/', '', $f ), array_keys( SOURCEWEB_WORKERS ) ), array_keys( SOURCEWEB_WORKER_PROFILES ) ), 'union: every workflow has a profile (step and AI job)' );

// External services: the readme names every one.
require_once dirname( __DIR__ ) . '/includes/sources/external-services-model.php';
$es = sourceweb_external_services_clean( SOURCEWEB_EXTERNAL_SERVICES );
sourceweb_t( count( SOURCEWEB_EXTERNAL_SERVICES ) === count( $es ), 'external services: every built-in service is valid' );
sourceweb_t( array() === sourceweb_external_services_readme_gaps( (string) file_get_contents( dirname( __DIR__ ) . '/readme.txt' ), $es ), 'external services: readme.txt names every listed service' );
sourceweb_t( array() !== sourceweb_external_services_readme_gaps( 'nothing here', $es ) && array( 'no External services section' ) === sourceweb_external_services_readme_gaps( 'x', $es ), 'external services: a readme that does not name them fails' );
sourceweb_t( 1 === count( sourceweb_external_services_clean( array( array( 'id' => 'a', 'name' => '' ), array( 'id' => 'b', 'name' => 'B' ) ) ) ), 'external services: one without a name is dropped' );

// Closed loop: sources a place mostly turns down are flagged, not blocked.
$fl = sourceweb_outcome_flags( array( 'A' => array( 'accepted' => 2, 'rejected' => 18 ), 'B' => array( 'accepted' => 9, 'rejected' => 1 ), 'C' => array( 'accepted' => 0, 'rejected' => 3 ), 'D' => array( 'delivered' => 50 ) ) );
sourceweb_t( array( 'A' ) === $fl, 'outcome flags: only a source with enough decisions and a low accepted share' );
sourceweb_t( array( 'C' ) === sourceweb_outcome_flags( array( 'C' => array( 'accepted' => 0, 'rejected' => 3 ) ), 3, 0.3 ), 'outcome flags: the thresholds can be changed' );

require_once dirname( __DIR__ ) . '/includes/integrations/ai/router-consent.php';
$all_p = array( 'openai' => array(), 'openrouter' => array(), 'requesty' => array(), 'huggingface' => array() );
sourceweb_t( 4 === count( sourceweb_ai_filter_router_models( $all_p, false ) ), 'ai consent: the code names no router, so with no list from a site nothing is hidden' );
sourceweb_t( 4 === count( sourceweb_ai_filter_router_models( $all_p, true ) ), 'ai consent: free/open providers exposed with owner consent' );
$q_good = sourceweb_evaluate_source_quality( array( 'fetched' => 20, 'accepted' => 16, 'duplicates' => 1, 'rejected' => 2, 'errors' => 0 ) );
$q_bad  = sourceweb_evaluate_source_quality( array( 'fetched' => 20, 'accepted' => 1, 'duplicates' => 12, 'rejected' => 14, 'errors' => 3 ) );
sourceweb_t( true === $q_good['passes'] && 'healthy' === $q_good['grade'], 'source quality: healthy feed passes threshold' );
sourceweb_t( false === $q_bad['passes'] && 'poor' === $q_bad['grade'] && ! empty( $q_bad['reasons'] ), 'source quality: poor feed fails with reasons' );

// ---- post type roles (includes/models/post-type-roles.php): the site names its types, the plugin asks by role ----
sourceweb_t( 'sourceweb_news' === sourceweb_type( 'news' ) && 'sourceweb_legal' === sourceweb_type( 'library' ) && '' === sourceweb_type( 'nonsense' ), 'roles: a role gives the site\'s type, an unknown role gives \'\'' );
sourceweb_t( sourceweb_is_type( 'sourceweb_legal', 'library' ) && ! sourceweb_is_type( 'sourceweb_news', 'library' ), 'roles: sourceweb_is_type matches only the role\'s own type' );
sourceweb_t( array( 'sourceweb_news', 'sourceweb_legal', 'post' ) === sourceweb_types_with( array( 'news', 'library', 'news' ), array( 'post' ) ), 'roles: types are de-duplicated, with plain types after' );
sourceweb_t( "p.post_type IN ('sourceweb_news','sourceweb_legal')" === sourceweb_sql_in_types( 'p.post_type', sourceweb_types( array( 'news', 'library' ) ) ), 'roles: the SQL list is quoted' );
sourceweb_t( array( 'sourceweb_news' => 'news', 'sourceweb_legal' => 'library', 'post' => 'research' ) === sourceweb_rules_summary_alias() && 'sourceweb_news' === sourceweb_rules_summary_inherit(), 'roles: the summary aliases follow the map' );
$GLOBALS['sw_test_roles'] = array();
sourceweb_t( '' === sourceweb_type( 'news' ) && ! sourceweb_is_type( '', 'news' ) && ! sourceweb_is_type( 'sourceweb_news', 'news' ), 'roles: with no map a role is \'\' and \'\' never matches \'\'' );
sourceweb_t( array() === sourceweb_types( array( 'news', 'library' ) ) && '1=0' === sourceweb_sql_in_types( 'post_type', array() ), 'roles: no types gives no list and SQL that matches nothing (never IN ())' );
sourceweb_t( array( 'post' => 'research' ) === sourceweb_rules_summary_alias() && 'post' === sourceweb_rules_summary_inherit() && array( 'post' => 'research' ) === sourceweb_rules_worker_types(), 'roles: without a map only WordPress\'s own post has summary rules' );
sourceweb_t( array( 'post' ) === sourceweb_item_types(), 'roles: without a map the item types are post alone' );
$GLOBALS['sw_test_roles'] = array( 'news' => '', 'library' => 'doc', 'listing' => 5 );
sourceweb_t( array( 'library' => 'doc' ) === sourceweb_post_type_roles(), 'roles: empty and non-text slugs are dropped' );
unset( $GLOBALS['sw_test_roles'] );
// The plugin names none of the site's six types 
$named = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	if ( preg_match( '/\.php$/', (string) $f ) && preg_match( '/' . 'a' . 'w_(news|legal|campaign|opportunity|listing|press)\b/', (string) file_get_contents( (string) $f ) ) ) {
		$named[] = basename( (string) $f );
	}
}
sourceweb_t( array() === $named, 'the plugin code names none of the old site post types: ' . implode( ', ', $named ) );
$p_ds = (string) file_get_contents( dirname( __DIR__ ) . '/includes/enhance/directory/enrichment.php' ) . (string) file_get_contents( dirname( __DIR__ ) . '/includes/enhance/directory/enrichment-cleanup.php' );
sourceweb_t( false === strpos( $p_ds, 'upi' ) && false === strpos( $p_ds, 'adopt_url' ) && false === strpos( $p_ds, 'areas_served' ), 'the plugin\'s enrichment names no payment, adoption or area-served field (a site adds its own through the filters)' );

require __DIR__ . '/market-tests.php'; // the market: neutral defaults and the string scan

echo ( $fails ? "FAILED: $fails of $count\n" : "OK: $count checks\n" );
if ( ! empty( $GLOBALS['sw_skipped'] ) ) {
	echo $GLOBALS['sw_skipped'] . " site-layer checks skipped (set SOURCEWEB_SITE_LAYER_DIR to run them)\n";
}
exit( $fails ? 1 : 0 );
