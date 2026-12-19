<?php
/**
 * Resumable uninstall on a network (includes/core/uninstall-network.php, insightweb_uninstall_network()). A pass that runs out of budget stops
 * between sites, with the progress option saved; the next delete carries on from it; no site is skipped or cleaned twice
 * in a row; a site that fails keeps the plugin; the user-wide decision made at the start holds, and a site that got its
 * data back is cleaned again.
 *
 * Usage: php plugins/insightweb/tests/uninstall-resume-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions, WordPress.NamingConventions.PrefixAllGlobals, Universal.Files.SeparateFunctionsFromOO -- a command-line test with WordPress stubs.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root   = dirname( __DIR__ );
$failed = 0;
$check  = function ( bool $ok, string $what ) use ( &$failed ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$failed;
	}
};

define( 'ABSPATH', $root . '/' );
define( 'WP_UNINSTALL_PLUGIN', 'insightweb/insightweb.php' );

require __DIR__ . '/uninstall-standins.php';
require $root . '/includes/core/site-cleanup.php';
require $root . '/includes/core/uninstall-network.php'; // the network pass and its functions; uninstall.php itself runs them when WordPress deletes the plugin.

// Stand-ins for the WordPress calls the network pass makes (the file's own stand-ins cover the per-site ones).
class IW_Stop extends RuntimeException {}
function wp_die( $message = '', $title = '', $args = array() ) {
	$GLOBALS['iw_die_args'] = $args;
	throw new IW_Stop( (string) $message );
}
function get_sites( $args = array() ) {
	$slice = array_slice( (array) ( $GLOBALS['iw_sites'] ?? array() ),(int) ( $args['offset'] ?? 0 ), (int) ( $args['number'] ?? 0 ) ?: null );
	return 'ids' === ( $args['fields'] ?? '' ) ? $slice : array_map( fn( $i ) => (object) array( 'blog_id' => $i ), $slice );
}
function get_site_option( $name, $default = false ) {
	return $GLOBALS['iw_site_opts'][ $name ] ?? $default;
}
function update_site_option( $name, $value ) {
	$GLOBALS['iw_site_opts'][ $name ] = $value;
	return true;
}
function delete_site_option( $name ) {
	unset( $GLOBALS['iw_site_opts'][ $name ] );
	return true;
}
function delete_site_transient( $name ) {
	return true;
}
function wp_cache_flush() {
	return true;
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
function esc_html( $s ) {
	return $s;
}
function esc_html__( $s, $domain = '' ) {
	return $s;
}
function __( $s, $domain = '' ) {
	return $s;
}

/** Sites 1 and 3 and so on: each with the switch (on or off), a plugin option, a service key and the kept keyword option. */
function iw_seed( array $ids, array $switch ) {
	$GLOBALS['iw_sites']     = $ids;
	$GLOBALS['iw_site_opts'] = array();
	$GLOBALS['iw_opts']      = array();
	$GLOBALS['iw_usermeta']  = array( 'managetoplevel_page_insightwebcolumnshidden' => 1, 'wp_insightweb_keywords_per_page' => 10 );
	$GLOBALS['iw_backed']    = array();
	$GLOBALS['iw_fail']      = array();
	$GLOBALS['iw_t']         = 0;
	foreach ( $ids as $id ) {
		$GLOBALS['iw_opts'][ $id ] = array(
			'insightweb_delete_data' => $switch[ $id ] ? 1 : 0,
			'insightweb_db'          => 'data-' . $id,
			'insightweb_keys'        => 'SECRET-' . $id,
			'insightweb_kw_db'       => 'kept',
			'other_plugin_option'    => 'theirs',
		);
	}
}

/** A backup seam: records the site it is written for. It advances the fake clock by $cost seconds. */
function iw_backup( $cost = 0 ) {
	return function () use ( $cost ) {
		$GLOBALS['iw_backed'][] = $GLOBALS['iw_blog'];
		$GLOBALS['iw_t']       += $cost;
		return ! in_array( $GLOBALS['iw_blog'], $GLOBALS['iw_fail'], true );
	};
}

/** One delete of the plugin: the network pass, returning the message of a stop or 'done'. */
function iw_pass( array $opts ) {
	try {
		insightweb_uninstall_network( $opts );
		return 'done';
	} catch ( IW_Stop $stop ) {
		return $stop->getMessage();
	}
}

function iw_clock() {
	return $GLOBALS['iw_t'];
}

// 1. A budget of 0: one site per pass (the first site of a pass always goes), five passes, each site once, in order.
iw_seed( array( 1, 3, 5, 7, 9 ), array( 1 => true, 3 => true, 5 => true, 7 => true, 9 => true ) );
$passes = 0;
$msg    = '';
do {
	++$passes;
	$msg = iw_pass( array( 'budget' => 0, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
} while ( 'done' !== $msg && $passes < 10 );
$check( 5 === $passes, "budget 0 takes five passes, one site each ({$passes})" );
$check( array( 1, 3, 5, 7, 9 ) === $GLOBALS['iw_backed'], 'every site is backed up once, in order: none skipped, none repeated' );
$check( ! isset( $GLOBALS['iw_site_opts']['insightweb_uninstall_progress'] ), 'the progress option is gone after the last site' );
$gone = true;
foreach ( array( 1, 3, 5, 7, 9 ) as $id ) {
	$gone = $gone && ! isset( $GLOBALS['iw_opts'][ $id ]['insightweb_db'] ) && ! isset( $GLOBALS['iw_opts'][ $id ]['insightweb_keys'] )
		&& isset( $GLOBALS['iw_opts'][ $id ]['insightweb_kw_db'] ) && isset( $GLOBALS['iw_opts'][ $id ]['other_plugin_option'] );
}
$check( $gone, 'on every site InsightWeb options and the service key are gone; the kept keyword option and other plugins\' options stay' );
$check( ! array_key_exists( 'managetoplevel_page_insightwebcolumnshidden', $GLOBALS['iw_usermeta'] ), 'user-wide screen settings go when every site was on' );

// 2. The stop message names the progress: after the first pass, one site of five.
iw_seed( array( 1, 3, 5 ), array( 1 => true, 3 => true, 5 => true ) );
$first = iw_pass( array( 'budget' => 0, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$check( false !== strpos( $first, 'data removed from 1 of 3 sites' ), 'the stop says how far it got: "' . $first . '"' );
$check( false !== strpos( $first, 'Delete InsightWeb again to continue' ), 'the stop tells the owner to delete again' );
$check( isset( $GLOBALS['iw_site_opts']['insightweb_uninstall_progress']['done'] ) && array( 1 ) === $GLOBALS['iw_site_opts']['insightweb_uninstall_progress']['done'], 'the progress option records the finished site' );
$check( array( 1 ) === $GLOBALS['iw_site_opts']['insightweb_uninstall_progress']['on'], 'the progress option records which finished sites had their switch on' );

// 3. The budget is the wall clock: each site takes 10 s, the budget is 25 s, so a pass does two sites (10 + 10, then the
// third would end at 30 s on the average), and the next pass starts from the third.
iw_seed( array( 1, 3, 5, 7, 9, 11 ), array( 1 => true, 3 => true, 5 => true, 7 => true, 9 => true, 11 => true ) );
$first = iw_pass( array( 'budget' => 25, 'backup' => iw_backup( 10 ), 'clock' => 'iw_clock' ) );
$check( array( 1, 3 ) === $GLOBALS['iw_backed'], 'a 25 s budget with 10 s a site does two sites in the first pass' );
$check( false !== strpos( $first, 'data removed from 2 of 6 sites' ), 'and says so: "' . $first . '"' );
$second = iw_pass( array( 'budget' => 25, 'backup' => iw_backup( 10 ), 'clock' => 'iw_clock' ) );
$check( array( 1, 3, 5, 7 ) === $GLOBALS['iw_backed'], 'the next delete carries on from the third site' );
iw_pass( array( 'budget' => 25, 'backup' => iw_backup( 10 ), 'clock' => 'iw_clock' ) );
$check( array( 1, 3, 5, 7, 9, 11 ) === $GLOBALS['iw_backed'], 'and the last delete finishes the network, nothing repeated' );

// 4. A site whose backup fails keeps the plugin: the pass goes on, then stops, and the next delete retries that site.
iw_seed( array( 1, 3 ), array( 1 => true, 3 => true ) );
$GLOBALS['iw_fail'] = array( 3 );
$msg = iw_pass( array( 'budget' => 1e9, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$check( false !== strpos( $msg, 'could not be cleaned' ) && false !== strpos( $msg, '3' ), 'a failed site stops the delete with its id: "' . $msg . '"' );
$check( 'done' !== $msg, 'the plugin is not deleted while a site is not cleaned' );
$check( array( 1 ) === $GLOBALS['iw_site_opts']['insightweb_uninstall_progress']['done'], 'the failed site is not recorded as done' );
$GLOBALS['iw_fail'] = array();
$msg = iw_pass( array( 'budget' => 1e9, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$check( 'done' === $msg, 'the next delete cleans the failed site and finishes' );
$check( ! isset( $GLOBALS['iw_opts'][3]['insightweb_db'] ), 'site 3 is clean after the retry' );

// 5. The user-wide decision is made at the start. A site switched off between passes keeps its data, so the user-wide
// screen settings stay (the decision is recalculated for the sites still to do).
iw_seed( array( 1, 3 ), array( 1 => true, 3 => true ) );
iw_pass( array( 'budget' => 0, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$GLOBALS['iw_opts'][3]['insightweb_delete_data'] = 0; // the owner switches site 3 off before the next delete
$msg = iw_pass( array( 'budget' => 1e9, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$check( 'done' === $msg, 'the second delete finishes' );
$check( array_key_exists( 'managetoplevel_page_insightwebcolumnshidden', $GLOBALS['iw_usermeta'] ), 'user-wide screen settings stay when a site was switched off before it was cleaned' );
$check( isset( $GLOBALS['iw_opts'][3]['insightweb_db'] ), 'the switched-off site keeps its data' );

// 6. A site that was cleaned gets its data back (plugin reactivated between passes): the next delete cleans it again.
iw_seed( array( 1, 3 ), array( 1 => true, 3 => true ) );
iw_pass( array( 'budget' => 0, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$GLOBALS['iw_opts'][1]['insightweb_db'] = 'back-again';
iw_pass( array( 'budget' => 1e9, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$check( array( 1, 1, 3 ) === $GLOBALS['iw_backed'], 'site 1 is cleaned again, as its data came back, before site 3 (backups: ' . implode( ',', $GLOBALS['iw_backed'] ) . ')' );
$check( ! isset( $GLOBALS['iw_opts'][1]['insightweb_db'] ), 'and its data is gone again' );

// 7. A site whose switch was off keeps its options by design. A later delete does not run it again (only the visitor
// table would count), so the second delete finishes the network with its one site.
iw_seed( array( 1, 3 ), array( 1 => false, 3 => true ) );
iw_pass( array( 'budget' => 0, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
iw_pass( array( 'budget' => 0, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$check( false === get_site_option( 'insightweb_uninstall_progress', false ), 'a switched-off site is not run again: the second delete finishes' );
$check( array( 3 ) === $GLOBALS['iw_backed'], 'and only the switched-on site was backed up' );

// 8. A site that can never be cleaned must not keep the plugin for good. It fails on two deletes in a row: the second names
// it and says what the next delete does. The third skips it, so the plugin is removed; the site's data stays where it is.
iw_seed( array( 1, 3 ), array( 1 => true, 3 => true ) );
$GLOBALS['iw_fail'] = array( 3 );
$first = iw_pass( array( 'budget' => 1e9, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$check( false !== strpos( $first, 'could not be cleaned (ids 3)' ) && false === strpos( $first, 'failed twice' ), 'a first failure names the site and does not yet say it will be skipped: "' . $first . '"' );
$second = iw_pass( array( 'budget' => 1e9, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$check( false !== strpos( $second, 'Site(s) 3 have now failed twice' ) && false !== strpos( $second, 'removes the plugin' ), 'the second failure says the next delete removes the plugin and leaves the data: "' . $second . '"' );
$third = iw_pass( array( 'budget' => 1e9, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$check( 'done' === $third, 'the third delete finishes, so the plugin can be removed' );
$check( array( 1, 3, 3 ) === $GLOBALS['iw_backed'], 'site 3 is tried twice and then skipped (backups: ' . implode( ',', $GLOBALS['iw_backed'] ) . ')' );
$check( isset( $GLOBALS['iw_opts'][3]['insightweb_db'] ) && 'data-3' === $GLOBALS['iw_opts'][3]['insightweb_db'], 'the skipped site keeps its InsightWeb data' );
$check( ! isset( $GLOBALS['iw_opts'][1]['insightweb_db'] ), 'the other site is cleaned' );
$check( ! isset( $GLOBALS['iw_site_opts']['insightweb_uninstall_progress'] ), 'the progress option goes with that delete' );
$check( array_key_exists( 'managetoplevel_page_insightwebcolumnshidden', $GLOBALS['iw_usermeta'] ), 'user-wide settings stay, because a site with data was left' );

// 9. One site (not a network): the dispatch is as before. Its clean-up runs with its own switch, and no network pass or
// progress option is involved. The switch is off here, so nothing is backed up and the data stays.
$GLOBALS['iw_multi'] = false;
$GLOBALS['iw_blog']  = 1;
iw_seed( array( 1 ), array( 1 => false ) );
insightweb_uninstall_main();
$check( ! isset( $GLOBALS['iw_site_opts']['insightweb_uninstall_progress'] ), 'single site: no progress option is written' );
$check( array() === $GLOBALS['iw_backed'], 'single site: with the switch off nothing is backed up' );
$check( isset( $GLOBALS['iw_opts'][1]['insightweb_db'] ), 'single site: the switched-off site keeps its data, as before' );
$GLOBALS['iw_multi'] = true;

// 10. WP-CLI has no host time limit: its delete runs every site in one pass, whatever the budget says.
define( 'WP_CLI', true );
iw_seed( array( 1, 3, 5 ), array( 1 => true, 3 => true, 5 => true ) );
$msg = iw_pass( array( 'budget' => 0, 'backup' => iw_backup(), 'clock' => 'iw_clock' ) );
$check( 'done' === $msg && array( 1, 3, 5 ) === $GLOBALS['iw_backed'], 'WP-CLI: a budget of 0 still cleans every site in one delete (' . $msg . ')' );

// 11. On the Plugins screen the delete is AJAX, and its script reads the answer as JSON: a stop must answer that request the
// way core does, with the sentence as errorMessage. Outside AJAX (the Delete page, WP-CLI) it stays a wp_die with a back link.
class IW_Ajax_Reply extends RuntimeException {
	public $data;
	public function __construct( $data ) {
		parent::__construct( 'ajax reply' );
		$this->data = $data;
	}
}
function wp_doing_ajax() {
	return ! empty( $GLOBALS['iw_ajax'] );
}
function wp_send_json_error( $data = null ) {
	throw new IW_Ajax_Reply( $data );
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return $value;
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $key ) );
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ) {
		return trim( strip_tags( (string) $value ) );
	}
}
$sentence = 'InsightWeb: 1 site(s) could not be cleaned (ids 3). The plugin files are kept. Check the error log, then delete InsightWeb again to retry.';
$_POST    = array( 'action' => 'delete-plugin', 'plugin' => 'insightweb/insightweb.php', 'slug' => 'insightweb' );

$GLOBALS['iw_ajax'] = true;
$reply              = null;
try {
	insightweb_uninstall_stop( $sentence );
} catch ( IW_Ajax_Reply $r ) {
	$reply = $r->data;
} catch ( IW_Stop $stop ) {
	$reply = null;
}
$check( is_array( $reply ) && 'insightweb' === ( $reply['slug'] ?? '' ) && 'insightweb/insightweb.php' === ( $reply['plugin'] ?? '' ) && ! empty( $reply['errorCode'] ) && $sentence === ( $reply['errorMessage'] ?? '' ), 'AJAX: the stop answers the delete with JSON: slug, plugin, errorCode and the sentence as errorMessage' );

$GLOBALS['iw_ajax'] = false;
$GLOBALS['iw_die_args'] = null;
$stopped = null;
try {
	insightweb_uninstall_stop( $sentence );
} catch ( IW_Stop $stop ) {
	$stopped = $stop->getMessage();
}
$check( $sentence === $stopped && true === ( $GLOBALS['iw_die_args']['back_link'] ?? false ), 'not AJAX (the Delete page, WP-CLI): the stop is a wp_die with the sentence and a back link' );

// The product file has no test-only hook: uninstall.php calls the entry point unconditionally, and holds no no-run constant.
$uninstall_src = (string) file_get_contents( $root . '/uninstall.php' );
$check( false === strpos( $uninstall_src, 'NO_RUN' ) && 1 === preg_match( '/^insightweb_uninstall_main\(\);$/m', $uninstall_src ), 'uninstall.php has no test-only hook and calls insightweb_uninstall_main() unconditionally' );

echo $failed ? "$failed failed\n" : "all ok\n";
exit( $failed ? 1 : 0 );
