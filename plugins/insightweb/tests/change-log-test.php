<?php
/**
 * The change log (includes/functions/change-log.php), no WordPress needed: the pure parts are fed plain arrays, and the
 * note writer is checked against a stand-in for the obs writer.
 *
 * 1. What a post change is: title, address, SEO title or description, or content length by 10% or more; publish and unpublish.
 * 2. One note per page, kind and day; a later change that day updates it; 500 edits of one page write one row.
 * 3. Imports: a post dated more than 2 days ago gets no "published" note.
 * 4. Plugin, theme and core updates: the label from an upgrader payload; a theme switch.
 * 5. Recommendation done: one note for its target.
 * 6. The switch: off writes nothing; the kinds filter.
 * 7. Display: an automatic note reads as its label and page; a busy day is shortened on the chart.
 * 8. The rules around the file: loaded by the bootstrap, no dash or tenant name, no user or content stored.
 *
 * Usage: php plugins/insightweb/tests/change-log-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

$GLOBALS['cl_opts']    = array();
$GLOBALS['cl_rows']    = array();
$GLOBALS['cl_writes']  = 0;
$GLOBALS['cl_filters'] = array();

if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter() {}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value = null ) {
		return isset( $GLOBALS['cl_filters'][ $hook ] ) ? ( $GLOBALS['cl_filters'][ $hook ] )( $value ) : $value;
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $fallback = false ) {
		return array_key_exists( $name, $GLOBALS['cl_opts'] ) ? $GLOBALS['cl_opts'][ $name ] : $fallback;
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $s ) {
		return $s;
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $one, $many, $n ) {
		return 1 === (int) $n ? $one : $many;
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $f, $t = null ) {
		return gmdate( $f, null === $t ? time() : $t );
	}
}
/** Stand-in for the obs writer: keeps rows by the table's unique key. */
function insightweb_si_obs_put( int $kw_id, string $page, string $src, string $metric, string $period, string $d, array $m ): bool {
	++$GLOBALS['cl_writes'];
	$key                          = implode( '|', array( $src, $metric, $period, $d, $kw_id, (string) $m['page_key'] ) );
	$GLOBALS['cl_rows'][ $key ] = array(
		'page'  => $page,
		'd'     => $d,
		'txt'   => (string) ( $m['txt'] ?? '' ),
		'value' => $m['value'] ?? null,
	);
	return true;
}
/** Stand-in for reading today's note back (the code reads it to merge). */
function insightweb_change_note_stored( string $day, string $page_key ): ?array {
	$key = implode( '|', array( 'note', 'auto', 'note', $day, 0, $page_key ) );
	return $GLOBALS['cl_rows'][ $key ] ?? null;
}

require_once __DIR__ . '/../includes/functions/rec-labels.php'; // the bootstrap loads it in every request
require_once __DIR__ . '/../includes/functions/change-log.php';

$GLOBALS['iw_fail'] = $GLOBALS['iw_fail'] ?? 0;
$cl_n               = 0;

/** One check: prints ok or FAIL, counts failures in $GLOBALS['iw_fail']. */
function cl_check( bool $ok, string $what ): void {
	global $cl_n;
	++$cl_n;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$GLOBALS['iw_fail'];
	}
}

function cl_post( array $over = array() ): array {
	return array_merge(
		array(
			'title'     => 'A page',
			'slug'      => 'a-page',
			'status'    => 'publish',
			'seo_title' => '',
			'seo_desc'  => '',
			'len'       => 1000,
		),
		$over
	);
}

function cl_reset(): void {
	$GLOBALS['cl_rows']   = array();
	$GLOBALS['cl_writes'] = 0;
	$GLOBALS['cl_opts']   = array();
	insightweb_change_seen( true );
}

/* 1. What a post change is. */
cl_check( 'post-updated' === insightweb_change_kind( cl_post(), cl_post( array( 'title' => 'A new title' ) ) ), 'a title change is post-updated' );
cl_check( '' === insightweb_change_kind( cl_post(), cl_post( array( 'len' => 1050 ) ) ), 'content 1,000 to 1,050 characters is nothing' );
cl_check( 'post-updated' === insightweb_change_kind( cl_post(), cl_post( array( 'len' => 1200 ) ) ), 'content 1,000 to 1,200 characters is post-updated' );
cl_check( 'post-updated' === insightweb_change_kind( cl_post(), cl_post( array( 'len' => 900 ) ) ), 'content 1,000 to 900 characters (10%) is post-updated' );
cl_check( 'post-published' === insightweb_change_kind( cl_post( array( 'status' => 'draft' ) ), cl_post() ), 'draft to publish is post-published' );
cl_check( 'post-unpublished' === insightweb_change_kind( cl_post(), cl_post( array( 'status' => 'draft' ) ) ), 'publish to draft is post-unpublished' );
cl_check( '' === insightweb_change_kind( cl_post( array( 'status' => 'draft' ) ), cl_post( array( 'status' => 'draft', 'title' => 'Other' ) ) ), 'a draft edited is nothing' );
cl_check( 'post-updated' === insightweb_change_kind( cl_post(), cl_post( array( 'slug' => 'new-address' ) ) ), 'an address change is post-updated' );
cl_check( 'post-updated' === insightweb_change_kind( cl_post(), cl_post( array( 'seo_desc' => 'New description' ) ) ), 'an SEO description change is post-updated' );
cl_check( '' === insightweb_change_kind( cl_post(), cl_post() ), 'no change is nothing' );
cl_check( 'Title changed' === insightweb_change_label( 'post-updated', cl_post(), cl_post( array( 'title' => 'X' ) ) ), 'label: Title changed' );
cl_check( 'Title changed, Content changed' === insightweb_change_label( 'post-updated', cl_post(), cl_post( array( 'title' => 'X', 'len' => 2000 ) ) ), 'label: two changes joined' );
cl_check( 'Page published' === insightweb_change_label( 'post-published', cl_post( array( 'status' => 'draft' ) ), cl_post() ), 'label: Page published' );

/* 2. One note per page, kind and day. */
cl_reset();
$t = gmmktime( 10, 0, 0, 12, 11, 2026 );
insightweb_change_note( 'post-updated', '/a-page/', 'Title changed', $t );
insightweb_change_note( 'post-updated', '/a-page/', 'Content changed', $t + 3600 );
cl_check( 1 === count( $GLOBALS['cl_rows'] ), 'two changes to one page in a day: one note' );
$row = array_values( $GLOBALS['cl_rows'] )[0];
cl_check( 'post-updated: Title changed, Content changed' === $row['txt'] && '/a-page/' === $row['page'] && '2026-12-11' === $row['d'], 'the note keeps the kind, both labels, the page and the day' );
insightweb_change_note( 'post-updated', '/a-page/', 'Title changed', $t + 7200 );
cl_check( 'post-updated: Title changed, Content changed' === array_values( $GLOBALS['cl_rows'] )[0]['txt'], 'a label already in the note is not repeated' );
insightweb_change_note( 'post-updated', '/a-page/', 'Title changed', $t + DAY_IN_SECONDS );
cl_check( 2 === count( $GLOBALS['cl_rows'] ), 'the next day is a new note' );
insightweb_change_note( 'post-published', '/a-page/', 'Page published', $t );
cl_check( 3 === count( $GLOBALS['cl_rows'] ), 'another kind on the same page and day is its own note' );
cl_reset();
for ( $i = 0; $i < 500; $i++ ) {
	insightweb_change_note( 'post-updated', '/a-page/', 'Title changed', $t );
}
cl_check( 1 === count( $GLOBALS['cl_rows'] ) && 1 === $GLOBALS['cl_writes'], '500 edits of one page in one request: one row, one write' );
cl_reset();
for ( $i = 0; $i < 500; $i++ ) {
	insightweb_change_note( 'post-updated', '/p-' . $i . '/', 'Title changed', $t );
}
cl_check( 500 === count( $GLOBALS['cl_rows'] ), 'a bulk edit of 500 pages: one note per page' );

/* 3. Imports. */
$now = $t;
cl_check( insightweb_change_recent( $now - DAY_IN_SECONDS, $now ), 'a post dated yesterday is recent' );
cl_check( ! insightweb_change_recent( $now - 3 * DAY_IN_SECONDS, $now ), 'a post dated 3 days ago is not (an import)' );
cl_check( insightweb_change_recent( $now + 600, $now ), 'a post dated in the next minutes is recent' );

/* 4. Plugin, theme and core. */
cl_check( array( 'plugin-updated', '3 plugins updated', 3 ) === insightweb_change_upgrade( array( 'type' => 'plugin', 'action' => 'update', 'plugins' => array( 'a/a.php', 'b/b.php', 'c/c.php' ) ) ), 'upgrader: 3 plugins updated' );
cl_check( array( 'plugin-updated', '1 plugin updated', 1 ) === insightweb_change_upgrade( array( 'type' => 'plugin', 'action' => 'update', 'plugin' => 'a/a.php' ) ), 'upgrader: one plugin updated' );
cl_check( array( 'theme-updated', '1 theme updated', 1 ) === insightweb_change_upgrade( array( 'type' => 'theme', 'action' => 'update', 'themes' => array( 'one' ) ) ), 'upgrader: one theme updated' );
cl_check( array( 'core-updated', 'WordPress updated', 1 ) === insightweb_change_upgrade( array( 'type' => 'core', 'action' => 'update' ) ), 'upgrader: WordPress updated' );
cl_check( array() === insightweb_change_upgrade( array( 'type' => 'plugin', 'action' => 'install' ) ), 'upgrader: an install is not noted (switching it on is)' );
cl_check( array() === insightweb_change_upgrade( array( 'type' => 'translation', 'action' => 'update' ) ), 'upgrader: a translation update is not noted' );
cl_reset();
insightweb_change_count( 'plugin-updated', 3, $t );
insightweb_change_seen( true );
insightweb_change_count( 'plugin-updated', 2, $t + 3600 );
$row = array_values( $GLOBALS['cl_rows'] )[0];
cl_check( 1 === count( $GLOBALS['cl_rows'] ) && 5 === (int) $row['value'] && 'plugin-updated: 5 plugins updated' === $row['txt'] && '' === $row['page'], 'two plugin updates in a day add up in one site-wide note' );
cl_reset();
insightweb_change_note( 'theme-switched', '', 'Theme switched', $t );
cl_check( 'theme-switched: Theme switched' === array_values( $GLOBALS['cl_rows'] )[0]['txt'], 'a theme switch is noted' );
cl_check( '2026-12-11' === insightweb_change_day( gmmktime( 23, 30, 0, 12, 11, 2026 ) ), 'the day is the site day (wp_date)' );

/* 5. Recommendation done. */
cl_reset();
insightweb_change_rec_done( array( 'type' => 'low-ctr', 'target' => '/a-page/' ), $t );
$row = array_values( $GLOBALS['cl_rows'] )[0] ?? array();
cl_check( 1 === count( $GLOBALS['cl_rows'] ) && '/a-page/' === $row['page'] && 0 === strpos( $row['txt'], 'rec-done: Recommendation done: ' ), 'marking done writes one rec-done note for its page' );
cl_reset();
insightweb_change_rec_done( array( 'type' => 'striking', 'target' => 'blue widgets' ), $t );
$row = array_values( $GLOBALS['cl_rows'] )[0] ?? array();
cl_check( '' === $row['page'] && false === strpos( $row['txt'], 'blue widgets' ), 'a search term target is not stored as a page or in the text' );
// The label is the human one even when the admin screens are not loaded (cron, WP-CLI, a request that sets a state).
cl_reset();
insightweb_change_rec_done( array( 'type' => 'low-ctr', 'target' => '/a-page/' ), $t );
$row = array_values( $GLOBALS['cl_rows'] )[0] ?? array();
cl_check( 'rec-done: Recommendation done: Pages few people click' === ( $row['txt'] ?? '' ), 'label: with the admin file not loaded, the note reads the human label, not the slug' );

/* 6. The switch. */
cl_reset();
$GLOBALS['cl_opts'][ INSIGHTWEB_CHANGE_LOG_OPTION ] = 0;
insightweb_change_note( 'post-updated', '/a-page/', 'Title changed', $t );
insightweb_change_count( 'plugin-updated', 1, $t );
cl_check( array() === $GLOBALS['cl_rows'], 'switch off: nothing is written' );
cl_reset();
cl_check( insightweb_change_log_on(), 'absent option: on by default' );
$GLOBALS['cl_filters']['insightweb_change_log_kinds'] = fn( $k ) => array_values( array_diff( $k, array( 'rec-done' ) ) );
insightweb_change_rec_done( array( 'type' => 'low-ctr', 'target' => '/a-page/' ), $t );
cl_check( array() === $GLOBALS['cl_rows'], 'a kind taken out by insightweb_change_log_kinds is not written' );
unset( $GLOBALS['cl_filters']['insightweb_change_log_kinds'] );

/* 7. Display. */
cl_check( 'Title changed (/a-page/)' === insightweb_change_note_text( 'post-updated: Title changed', '/a-page/' ), 'display: label and page' );
cl_check( '3 plugins updated' === insightweb_change_note_text( 'plugin-updated: 3 plugins updated', '' ), 'display: site-wide label alone' );
cl_check( 'typed by hand: a colon' === insightweb_change_note_text( 'typed by hand: a colon', '' ), 'display: text with no known kind is left as it is' );
$by = insightweb_change_by_day_short( array( 'A', 'B', 'C', 'D', 'E' ), 3 );
cl_check( 'A · B · C · and 2 more changes' === $by, 'chart: a busy day shows three and a count' );

/* 9. Retention: automatic notes are kept 90 days (filter insightweb_change_keep_days); owner notes are never deleted here. */
cl_check( function_exists( 'insightweb_change_keep_days' ) && 90 === insightweb_change_keep_days(), 'retention: automatic notes are kept 90 days by default' );
$GLOBALS['cl_filters']['insightweb_change_keep_days'] = fn( $v ) => 30;
cl_check( function_exists( 'insightweb_change_keep_days' ) && 30 === insightweb_change_keep_days(), 'retention: the filter sets the number of days' );
unset( $GLOBALS['cl_filters']['insightweb_change_keep_days'] );
cl_check( function_exists( 'insightweb_change_prune_before' ) && '2026-09-12' === insightweb_change_prune_before( '2026-12-11' ), 'retention: 90 days before 11 Dec 2026 is 12 Sep 2026' );
cl_check( function_exists( 'insightweb_change_prune_before' ) && '2026-09-11' < insightweb_change_prune_before( '2026-12-11' ) && '2026-09-13' > insightweb_change_prune_before( '2026-12-11' ), 'retention: a note 91 days old is before the cutoff, one 89 days old is not' );

/* 8. The rules around the file. */
$src = (string) file_get_contents( __DIR__ . '/../includes/functions/change-log.php' );
cl_check( false !== strpos( (string) file_get_contents( __DIR__ . '/../includes/core/bootstrap.php' ), "'includes/functions/change-log.php'" ), 'the bootstrap loads change-log.php' );
cl_check( 0 === preg_match( '/\x{2013}|\x{2014}/u', $src ), 'no en or em dash in the file' );
cl_check( 0 === preg_match( '/animal ?writes|wugweb/i', $src ), 'no tenant name in the file' );
cl_check( 0 === preg_match( '/post_author|display_name|user_login|post_content\s*\)\s*,\s*0\s*,\s*255|get_current_user/', $src ), 'no user and no content text is stored' );
cl_check( 0 === preg_match( '/rank_math_\w+\s*\(|yoast_\w+\s*\(|WPSEO_\w+::/', $src ), 'SEO plugins are read by meta key only, never called' );
cl_check( false !== strpos( (string) file_get_contents( __DIR__ . '/../includes/core/bootstrap.php' ), "'includes/functions/rec-labels.php'" ), 'the bootstrap loads the recommendation labels in every request' );
cl_check( false !== strpos( (string) file_get_contents( __DIR__ . '/../includes/db/retention.php' ), 'insightweb_change_prune()' ), 'the retention step removes automatic notes past their keep days' );

echo "\n" . $cl_n . ' checks, ' . $GLOBALS['iw_fail'] . " failed\n";
if ( basename( __FILE__ ) === basename( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) ) {
	exit( $GLOBALS['iw_fail'] ? 1 : 0 ); // run directly; required from tests/run.php, the count is left to it
}
