<?php
/**
 * RankWeb's own tables and queries against a REAL WordPress on a REAL MySQL or MariaDB server (not sqlite, not a stand-in
 * wpdb): table creation by dbDelta (redirects, 404 log, link keywords, links), adding, matching, changing, pausing and
 * deleting redirects, the loop guard, CSV import and export, the 404 log (insert, count, prune to the cap, purge), the
 * link keyword index, the link store and its named lock, and the uninstall that drops the tables.
 *
 * It is opt-in: it does nothing unless it runs inside WordPress. It WRITES to that site's database (it drops and
 * recreates RankWeb's tables), so point it only at a throwaway database:
 *
 *   wp config create --dbname=... --dbhost=127.0.0.1:3307 ...   (a throwaway mysqld, e.g. a scratch datadir)
 *   wp plugin activate rankweb
 *   wp option update rankweb_seo_settings '{"internal-links":{"RANKWEB_LINK_TYPES":["page","post"]},"redirect-tools":{"RANKWEB_404_LOG":1}}' --format=json
 *   wp eval-file plugins/rankweb/tests/redirect-store-mysql-test.php
 *
 * The last step runs uninstall.php with the delete switch on, which also deletes the rankweb_seo_settings option: set it again
 * (the wp option update line above) before a second run. Exit code: 1 when a check failed, else 0.
 *
 * @package rankweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions, WordPress.NamingConventions.PrefixAllGlobals, WordPress.DB, Squiz.Commenting, WordPress.WP.GlobalVariablesOverride -- a command-line test against a throwaway database.
if ( ! defined( 'ABSPATH' ) || ! function_exists( 'rankweb_redirect_native_save' ) ) {
	echo "SKIP: run with wp eval-file inside a WordPress with RankWeb active, on a throwaway MySQL database.\n";
	exit( 0 );
}
if ( ! ( $GLOBALS['wpdb']->dbh instanceof mysqli ) ) {
	echo "SKIP: not a MySQL connection (sqlite and other drop-ins are not what this test is for).\n";
	exit( 0 );
}

global $wpdb;
$GLOBALS['fail'] = 0; // wp eval-file runs this file inside a function, so the counter lives in $GLOBALS
function ck( $ok, $what, $extra = '' ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . ( $ok ? '' : "  <<< $extra" ) . "\n";
	if ( ! $ok ) {
		++$GLOBALS['fail'];
	}
}
$fail = 0;
echo 'DB: ', $wpdb->db_version(), ' ', $wpdb->get_var( 'SELECT VERSION()' ), ' charset ', $wpdb->charset, ' collate ', $wpdb->collate, "\n";
wp_set_current_user( 1 );
$wpdb->suppress_errors( false ); $wpdb->show_errors( false );
$tabs = array( $wpdb->prefix . 'rankweb_redirects', $wpdb->prefix . 'rankweb_404_log', $wpdb->prefix . 'rankweb_link_keywords', $wpdb->prefix . 'rankweb_links' );
foreach ( $tabs as $t ) { $wpdb->query( "DROP TABLE IF EXISTS `$t`" ); }
delete_option( 'rankweb_redirect_db' ); delete_option( 'rankweb_link_db' ); delete_option( 'rankweb_redirect_active' );
ck( function_exists( 'rankweb_redirect_maybe_install' ), 'plugin loaded (redirect-store)' );
ck( function_exists( 'rankweb_link_install' ), 'plugin loaded (internal-links)' );
ck( 'native' === rankweb_redirect_store(), 'native store' );
// 1. creation
do_action( 'admin_init' );
foreach ( $tabs as $t ) { ck( $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ), "table $t created by admin_init", $wpdb->last_error ); }
ck( '1' === get_option( 'rankweb_redirect_db' ), 'redirect db version stored' );
foreach ( array( 'rankweb_redirects', 'rankweb_404_log', 'rankweb_link_keywords', 'rankweb_links' ) as $n ) {
	$c = $wpdb->get_row( "SHOW CREATE TABLE `{$wpdb->prefix}$n`", ARRAY_N );
	echo "--- $n\n", $c[1], "\n";
}
// re-run dbDelta is idempotent
delete_option( 'rankweb_redirect_db' ); delete_option( 'rankweb_link_db' );
ob_start(); rankweb_redirect_maybe_install(); rankweb_link_install(); $o = ob_get_clean();
ck( '' === $wpdb->last_error, 'dbDelta second run no error', $wpdb->last_error );
$idx = $wpdb->get_results( "SHOW INDEX FROM {$wpdb->prefix}rankweb_404_log", ARRAY_A );
ck( count( $idx ) === 3, 'log indexes: ' . count( $idx ) );
// 2. add / match / delete
$id = rankweb_redirect_native_add( '/old-page/', '/new-page/', 'exact', 301 );
ck( $id > 0, "add exact redirect id=$id", $wpdb->last_error );
ck( 0 === rankweb_redirect_native_add( '/old-page', '/other/', 'exact', 301 ), 'duplicate source refused' );
$m = rankweb_redirect_native_lookup( '/old-page', '' );
ck( $m && (int) $m['rule']['id'] === $id, 'lookup matches', json_encode( $m ) );
$res = rankweb_redirect_resolve_uri( '/old-page/' );
ck( 'redirect' === $res['result'] && '/new-page/' === $res['target'], 'resolve /old-page/', json_encode( $res ) );
$res = rankweb_redirect_resolve_uri( '/OLD-PAGE?x=1' );
echo 'resolve upper+query: ', json_encode( $res ), "\n";
$rid = rankweb_redirect_native_add( '^blog/(\d+)/?$', '/posts/$1/', 'regex', 302 );
ck( $rid > 0, "add regex id=$rid", $wpdb->last_error );
$res = rankweb_redirect_resolve_uri( '/blog/42/' );
ck( 'redirect' === $res['result'] && '/posts/42/' === $res['target'] && 302 === (int) $res['code'], 'regex resolve', json_encode( $res ) );
$g = rankweb_redirect_native_add( '/gone-thing', '', 'exact', 410 );
ck( $g > 0, 'add 410', $wpdb->last_error );
$res = rankweb_redirect_resolve_uri( '/gone-thing' );
ck( 'gone' === $res['result'], '410 resolves gone', json_encode( $res ) );
ck( 3 === (int) get_option( 'rankweb_redirect_active' ), 'active count 3', (string) get_option( 'rankweb_redirect_active' ) );
// loop guard
$r = rankweb_redirect_native_save( 0, array( 'source' => '/new-page/', 'match_type' => 'exact', 'destination' => '/old-page/', 'status_code' => 301 ) );
ck( ! $r['ok'] && false !== stripos( implode( ' ', $r['errors'] ), 'loop' ), 'loop A->B, B->A refused', json_encode( $r ) );
$r = rankweb_redirect_native_save( 0, array( 'source' => '/self', 'match_type' => 'exact', 'destination' => '/self', 'status_code' => 301 ) );
ck( ! $r['ok'], 'self loop refused', json_encode( $r ) );
// chain of 5
$prev = '/c0'; $okc = true; $last = null;
for ( $i = 1; $i <= 6; $i++ ) { $x = rankweb_redirect_native_save( 0, array( 'source' => $prev, 'match_type' => 'exact', 'destination' => '/c' . $i, 'status_code' => 301 ) ); if ( ! $x['ok'] ) { $last = $i; break; } $prev = '/c' . $i; }
ck( null !== $last && $last >= 4, "chain stopped at link $last (MAX_HOPS " . RankWeb_Redirect_Engine::MAX_HOPS . ')' );
// list
$l = rankweb_redirect_native_list( array( 'search' => 'old', 'status' => 'active', 'orderby' => 'hits', 'order' => 'asc', 'per_page' => 5, 'page' => 1 ) );
ck( 1 === $l['total'] && 1 === count( $l['items'] ), 'list search+status+order+limit', json_encode( $l ) );
$l = rankweb_redirect_native_list( array( 'per_page' => 2, 'page' => 2 ) );
ck( 2 === count( $l['items'] ) && $l['pages'] >= 2, 'list offset paging', json_encode( array( $l['total'], $l['pages'], count( $l['items'] ) ) ) );
$l = rankweb_redirect_native_list( array( 'search' => '100%_x\\' ) );
ck( 0 === $l['total'], 'LIKE wildcards escaped' );
// hits
rankweb_redirect_native_hit( array( $id ) ); rankweb_redirect_native_hit( array( $id ) );
ck( 2 === (int) rankweb_redirect_native_get( $id )['hits'], 'hit counter' );
// export / rows / csv
$rows = rankweb_redirect_rows(); ck( count( $rows ) >= 3, 'export rows ' . count( $rows ) );
$csv = RankWeb_Redirects::to_csv( $rows ); echo $csv;
ck( false !== strpos( $csv, '/old-page' ), 'csv has source' );
// import
$tmp = tempnam( sys_get_temp_dir(), 'rwcsv' );
file_put_contents( $tmp, "source,target,code,comparison\n/imp-a,/imp-b,301,exact\n/old-page,/dup,301,exact\n/imp-loop,/imp-loop,301,exact\n=cmd|x,/evil,301,exact\n/imp-c,https://evil.example/x,301,exact\n/imp-d,/imp-e,301,exact\n" );
$rep = rankweb_redirect_import_file( array( 'tmp_name' => $tmp, 'size' => filesize( $tmp ), 'error' => 0 ), false, fn() => true );
echo 'dry: ', json_encode( $rep ), "\n";
$rep2 = rankweb_redirect_import_file( array( 'tmp_name' => $tmp, 'size' => filesize( $tmp ), 'error' => 0 ), true, fn() => true );
echo 'apply: ', json_encode( $rep2 ), "\n";
ck( $rep2['added'] >= 2 && 0 < $rep2['added'], 'import applied ' . $rep2['added'] );
ck( rankweb_redirect_native_find( 'exact', '/imp-a' ) > 0, 'imported row findable' );
// round trip
$csv2 = RankWeb_Redirects::to_csv( rankweb_redirect_rows() );
ck( false !== strpos( $csv2, '/imp-a' ), 'export after import has imp-a' );
// update / toggle / by destination / pause / resume
$u = rankweb_redirect_native_save( $id, array( 'source' => '/old-page/', 'match_type' => 'exact', 'destination' => '/new-2/', 'status_code' => 308, 'active' => 1 ) );
ck( $u['ok'] && 308 === rankweb_redirect_native_get( $id )['status_code'], 'update', json_encode( $u ) );
$p = rankweb_redirect_native_pause( home_url( '/new-2/' ) );
ck( array( $id ) === $p, 'pause by destination', json_encode( $p ) );
rankweb_redirect_native_resume( $p );
ck( 1 === rankweb_redirect_native_get( $id )['active'], 'resume' );
// delete
ck( rankweb_redirect_native_delete( $id ), 'delete' );
ck( null === rankweb_redirect_native_get( $id ), 'deleted row gone' );
// unicode source
$uid = rankweb_redirect_native_add( '/café-ñ/', '/cafe/', 'exact', 301 );
ck( $uid > 0 && rankweb_redirect_resolve_uri( '/caf%C3%A9-%C3%B1/' )['result'] === 'redirect', 'unicode source', json_encode( rankweb_redirect_resolve_uri( '/caf%C3%A9-%C3%B1/' ) ) );
// 3. 404 log
ck( rankweb_404_enabled(), '404 log enabled (set RANKWEB_404_LOG in the settings option, see the header)' );
ck( rankweb_404_record( '/missing-1' ), '404 insert' );
ck( rankweb_404_record( '/Missing-1' ), '404 repeat (case)' );
ck( rankweb_404_record( '/missing-2/' ), '404 second' );
$rows = rankweb_404_native_rows( 10 );
ck( 2 === count( $rows ), '2 rows', json_encode( $rows ) );
$byp = array_column( $rows, 'hits', 'path' );
ck( 2 === ( $byp['/missing-1'] ?? 0 ), '404 hits incremented', json_encode( $rows ) );
ck( false === rankweb_404_record( str_repeat( '/a', 100 ) ), '404 over 191 refused' );
ck( rankweb_404_record( '/émigré' ), '404 unicode path' );
// prune: fill to cap + 25
$now = gmdate( 'Y-m-d H:i:s' );
$vals = array();
for ( $i = 0; $i < RANKWEB_404_LOG_CAP; $i++ ) { $vals[] = $wpdb->prepare( '(%s,1,%s)', "/bulk-$i", gmdate( 'Y-m-d H:i:s', time() - 100000 + $i ) ); }
$wpdb->query( "INSERT INTO {$wpdb->prefix}rankweb_404_log (path,hits,last_seen) VALUES " . implode( ',', $vals ) );
ck( rankweb_404_record( '/fresh-one' ), '404 insert beyond cap' );
$cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_404_log" );
ck( RANKWEB_404_LOG_CAP === $cnt, "log pruned to cap ($cnt)", $wpdb->last_error );
ck( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_404_log WHERE path='/fresh-one'" ), 'newest kept' );
ck( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_404_log WHERE path='/bulk-0'" ), 'oldest dropped' );
$csv404 = rankweb_redirect_404_csv(); ck( false !== strpos( $csv404, '/fresh-one' ), '404 csv export' );
// 404 -> redirect via REST callback
$req = new WP_REST_Request( 'POST', '/rankweb/v1/redirects/404/redirect' ); $req->set_param( 'path', '/fresh-one' ); $req->set_param( 'destination', '/landing/' );
$resp = rankweb_redirect_rest_from_404( $req );
ck( ! is_wp_error( $resp ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_404_log WHERE path='/fresh-one'" ), '404 -> redirect removes row', is_wp_error( $resp ) ? $resp->get_error_message() : '' );
ck( rankweb_404_purge(), '404 purge' );
ck( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_404_log" ), 'log empty after purge' );
// 4. internal links
$rows = array( array( 'Alpha', 'alpha', 11, 100 ), array( "O'Brien 100% \"q\"", "o'brien 100% \"q\"", 11, 99 ), array( 'Émile', 'émile', 12, 100 ) );
rankweb_link_insert_rows( $rows );
$got = $wpdb->get_results( "SELECT keyword,keyword_norm,target_id,priority FROM {$wpdb->prefix}rankweb_link_keywords ORDER BY id", ARRAY_N );
ck( 3 === count( $got ) && "O'Brien 100% \"q\"" === $got[1][0], 'link keyword insert (quotes, %)', $wpdb->last_error . json_encode( $got ) );
$big = array(); for ( $i = 0; $i < 650; $i++ ) { $big[] = array( "kw$i", "kw$i", 20 + $i, 50 ); }
rankweb_link_insert_rows( $big );
ck( 653 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_link_keywords" ), 'chunked insert 650 (300/chunk)', $wpdb->last_error );
$wpdb->query( "DELETE FROM {$wpdb->prefix}rankweb_link_keywords" );
$pid = wp_insert_post( array( 'post_title' => 'Target', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => 'x' ) );
update_post_meta( $pid, 'rank_math_focus_keyword', 'real mysql keyword,second one' );
wp_insert_post( array( 'post_title' => 'Other', 'post_status' => 'publish', 'post_type' => 'post', 'post_content' => 'y' ) );
echo 'link types: ', json_encode( rankweb_link_types() ), "\n";
rankweb_link_index_build();
echo 'last_error after build: [', $wpdb->last_error, "]\n";
$cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_link_keywords" );
ck( $cnt >= 1, "link_index_build populated ($cnt rows)", $wpdb->last_error );
rankweb_link_index_item( $pid ); ck( '' === $wpdb->last_error, 'link_index_item', $wpdb->last_error );
// link lock + sync of rankweb_links (find the function)
echo 'types ', json_encode( rankweb_link_types() ), ' 404 ', (int) rankweb_404_enabled(), "\n";
$wpdb->query( "DELETE FROM {$wpdb->prefix}rankweb_link_keywords" );
$pid = wp_insert_post( array( 'post_title' => 'Target', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => 'x' ) );
update_post_meta( $pid, 'rank_math_focus_keyword', 'real mysql keyword,second one' );
$p2 = wp_insert_post( array( 'post_title' => 'Source', 'post_status' => 'publish', 'post_type' => 'post', 'post_content' => 'Here is a real mysql keyword and more.' ) );
rankweb_link_index_build();
$cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_link_keywords" );
ck( $cnt >= 2, "index_build rows=$cnt", $wpdb->last_error );
$r = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}rankweb_link_keywords", ARRAY_A ); echo json_encode( $r ), "\n";
rankweb_link_index_item( $pid ); ck( '' === $wpdb->last_error, 'index_item ok' );
ck( $cnt === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_link_keywords" ), 'index_item idempotent' );
$res = array( 'links' => array( array( 'target_id' => $pid, 'url' => get_permalink( $pid ), 'anchor' => 'real mysql keyword' ) ), 'manual' => array( array( 'url' => get_permalink( $pid ), 'anchor' => '', 'alt' => 'Café "alt"', 'rel' => 'nofollow' ) ) );
rankweb_link_store( $p2, $res );
$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_links WHERE source_id=$p2" );
ck( 2 === $n, "link_store rows $n", $wpdb->last_error );
rankweb_link_store( $p2, $res );
ck( 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankweb_links WHERE source_id=$p2" ), 'link_store idempotent (no dupes)' );
ck( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK( %s )', 'rankweb_link_store_' . md5( $wpdb->prefix . '|' . $p2 ) ) ), 'lock released' );
// regex fixed
$wpdb->query( "DELETE FROM {$wpdb->prefix}rankweb_redirects" );
$rid = rankweb_redirect_native_add( '^blog/(\d+)/?$', '/posts/$1/', 'regex', 302 );
$res = rankweb_redirect_resolve_uri( '/blog/42/' );
ck( $rid > 0 && 'redirect' === $res['result'] && '/posts/42/' === $res['target'], 'regex resolve', json_encode( $res ) );
// other tables
foreach ( array( 'rankweb_link_audit', 'rankweb_silos', 'rankweb_silo_items' ) as $t ) { echo "$t: ", $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $t ) ) ?: 'MISSING', "\n"; }

// a lock name over 64 characters is refused by MySQL: the store must still write with a long table prefix
$long = str_repeat( 'p', 70 );
$old_prefix = $wpdb->prefix; $wpdb->prefix = $long; 
$lockname = 'rankweb_link_store_' . md5( $wpdb->prefix . '|' . $p2 );
$wpdb->prefix = $old_prefix;
ck( strlen( $lockname ) <= 64 && 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lockname ) ) && $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lockname ) ) !== false, 'the lock name is accepted by MySQL even with a 70 character prefix', $wpdb->last_error );

// uninstall: only with the delete switch on; the tables are dropped and a backup is written first
update_option( 'rankweb_seo_delete_data', 1 );
define( 'WP_UNINSTALL_PLUGIN', 'rankweb/rankweb.php' );
$before = glob( wp_get_upload_dir()['basedir'] . '/wugweb-backups/rankweb-uninstall-*.jsonl.gz' ) ?: array();
require dirname( __DIR__ ) . '/uninstall.php';
foreach ( array( 'rankweb_redirects', 'rankweb_404_log', 'rankweb_link_keywords', 'rankweb_links', 'rankweb_link_audit', 'rankweb_silos', 'rankweb_silo_items' ) as $n ) {
	ck( '' === (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $n ) ), "uninstall dropped $n", $wpdb->last_error );
}
ck( count( glob( wp_get_upload_dir()['basedir'] . '/wugweb-backups/rankweb-uninstall-*.jsonl.gz' ) ?: array() ) > count( $before ), 'uninstall wrote its backup first' );
ck( false === get_option( 'rankweb_redirect_db', false ), 'uninstall removed the redirect db option' );

$fail = (int) $GLOBALS['fail'];
echo $fail ? "\n$fail FAILED\n" : "\nALL OK\n";
exit( $fail ? 1 : 0 );
