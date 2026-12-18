<?php
/**
 * The actions of a connected integration on Settings > Connections (pure: no WordPress, no reads).
 *
 * A saved, connected row (state connected or error) offers Test and Manage. Manage holds Edit credentials, Import key
 * file, Disconnect and, for an added (custom) integration only, Remove integration: last, separated, destructive and
 * asked for first. A row that is not connected offers only what it needs to be connected again. Built-in services are
 * never removed. The usage bar is a share of the stored total.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The actions for one row.
 *
 * @param array $f Keys: state (connected|error|other), custom (bool), key_service (bool: has key settings), can_import (bool).
 * @return array{test: bool, manage: bool, menu: array<int,array<string,mixed>>}
 */
function insightweb_conn_actions( array $f ): array {
	$connected = in_array( (string) ( $f['state'] ?? '' ), array( 'connected', 'error' ), true );
	$custom    = ! empty( $f['custom'] );
	$menu      = array();
	if ( $custom || ! empty( $f['key_service'] ) ) {
		$menu[] = array( 'id' => 'edit', 'destructive' => false );
	}
	if ( ! empty( $f['can_import'] ) ) {
		$menu[] = array( 'id' => 'import', 'destructive' => false );
	}
	if ( $connected ) {
		$menu[] = array( 'id' => 'disconnect', 'destructive' => false );
	}
	if ( $connected && $custom ) {
		$menu[] = array( 'id' => 'remove', 'destructive' => true, 'separated' => true, 'confirm' => true );
	}
	return array(
		'test'   => $connected,
		'manage' => (bool) $menu,
		'menu'   => $menu,
	);
}

/**
 * The usage bar: the share of the stored total still left. Unknown when nothing is stored.
 *
 * @param float|null $left  Credits left, or null.
 * @param float|null $total The stored total, or null.
 * @return array{known: bool, pct: int|null}
 */
function insightweb_conn_usage( ?float $left, ?float $total ): array {
	if ( null === $left ) {
		return array( 'known' => false, 'pct' => null );
	}
	if ( null === $total || $total <= 0 ) {
		return array( 'known' => true, 'pct' => null );
	}
	return array( 'known' => true, 'pct' => (int) min( 100, max( 0, round( $left / $total * 100 ) ) ) );
}
