<?php
/**
 * The connected-integration actions (Settings > Connections), with no WordPress:
 *
 * 1. Test is offered only for a connected row (connected or error: the row is saved and connected).
 * 2. Manage holds Edit credentials, Import key file, Disconnect and Remove integration, in that order.
 * 3. Disconnect appears only for a connected row; Remove only for a connected custom row, last, separated and destructive, with a confirmation.
 * 4. A disconnected row offers Edit (custom or key service) and Import, but never Disconnect or Remove.
 * 5. Usage: the bar is a share of the stored total; with nothing stored it is unknown (a dash).
 *
 * Usage: php plugins/insightweb/tests/connection-actions-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with no WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}

$GLOBALS['ca_fail'] = 0;

/** One check: prints ok or FAIL, counts failures. */
function ca_chk( bool $ok, string $what ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		$GLOBALS['ca_fail']++;
	}
}

/** The ids of a menu, in order. */
function ca_ids( array $menu ): array {
	return array_column( $menu, 'id' );
}

require_once __DIR__ . '/../includes/integrations/connection-actions.php';

// 1 and 2: a connected custom row.
$a = insightweb_conn_actions( array( 'state' => 'connected', 'custom' => true, 'key_service' => true, 'can_import' => true ) );
ca_chk( true === $a['test'], 'connected: Test is offered' );
ca_chk( true === $a['manage'], 'connected: Manage is offered' );
ca_chk( array( 'edit', 'import', 'disconnect', 'remove' ) === ca_ids( $a['menu'] ), 'connected custom: Manage holds Edit, Import, Disconnect, Remove in that order' );

// 3: Remove is last, separated, destructive, and asks first.
$last = end( $a['menu'] );
ca_chk( 'remove' === $last['id'] && true === $last['destructive'] && true === $last['separated'] && true === $last['confirm'], 'connected custom: Remove is last, separated, destructive and asks first' );
ca_chk( false === $a['menu'][2]['destructive'] && empty( $a['menu'][2]['separated'] ), 'connected custom: Disconnect is not destructive and not separated' );

// The error state is still a saved, connected row.
$e = insightweb_conn_actions( array( 'state' => 'error', 'custom' => true, 'key_service' => true, 'can_import' => false ) );
ca_chk( true === $e['test'] && in_array( 'remove', ca_ids( $e['menu'] ), true ) && in_array( 'disconnect', ca_ids( $e['menu'] ), true ), 'error state: Test, Disconnect and Remove are offered' );

// A connected built-in service: no Remove (built-in services cannot be removed), still Disconnect.
$b = insightweb_conn_actions( array( 'state' => 'connected', 'custom' => false, 'key_service' => true, 'can_import' => false ) );
ca_chk( array( 'edit', 'disconnect' ) === ca_ids( $b['menu'] ), 'connected built-in: Edit and Disconnect only, no Remove' );

// 4: a disconnected row: no Test, no Disconnect, no Remove; Edit and Import remain.
$d = insightweb_conn_actions( array( 'state' => 'needs_key', 'custom' => true, 'key_service' => true, 'can_import' => true ) );
ca_chk( false === $d['test'], 'disconnected: no Test' );
ca_chk( array( 'edit', 'import' ) === ca_ids( $d['menu'] ), 'disconnected custom: Edit and Import only' );
ca_chk( ! in_array( 'remove', ca_ids( $d['menu'] ), true ) && ! in_array( 'disconnect', ca_ids( $d['menu'] ), true ), 'disconnected: never Remove or Disconnect' );

// A row with nothing to manage: no Manage at all.
$n = insightweb_conn_actions( array( 'state' => 'needs_key', 'custom' => false, 'key_service' => false, 'can_import' => false ) );
ca_chk( false === $n['manage'] && array() === $n['menu'], 'nothing to manage: no Manage' );

// 5: usage.
$u = insightweb_conn_usage( 400.0, 400.0 );
ca_chk( true === $u['known'] && 100 === $u['pct'], 'usage: 400 of 400 is 100 percent' );
$u = insightweb_conn_usage( 44.0, 400.0 );
ca_chk( 11 === $u['pct'], 'usage: 44 of 400 is 11 percent' );
$u = insightweb_conn_usage( 0.0, 400.0 );
ca_chk( true === $u['known'] && 0 === $u['pct'], 'usage: nothing left is 0 percent, known' );
$u = insightweb_conn_usage( 500.0, 400.0 );
ca_chk( 100 === $u['pct'], 'usage: more left than the total is capped at 100' );
$u = insightweb_conn_usage( null, null );
ca_chk( false === $u['known'] && null === $u['pct'], 'usage: nothing stored is unknown (a dash)' );
$u = insightweb_conn_usage( 12.0, null );
ca_chk( true === $u['known'] && null === $u['pct'], 'usage: a count with no total is known, no bar' );

echo $GLOBALS['ca_fail'] ? "\n{$GLOBALS['ca_fail']} FAILED\n" : "\nAll passed\n";
exit( $GLOBALS['ca_fail'] ? 1 : 0 );
