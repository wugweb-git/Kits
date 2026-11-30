<?php
/**
 * The Rank Math connection card's state machine (pure): missing, inactive, disconnected, connected; and that the option
 * stores only '1' or '0'.
 *
 * Usage: php plugins/rankweb/tests/rankmath-card-test.php
 *
 * @package rankweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function add_action() {}
function apply_filters( $t, $v ) { return $v; }
function get_option( $k, $d = false ) { return $GLOBALS['O'][ $k ] ?? $d; }
require dirname( __DIR__ ) . '/admin/sections/settings/rank-math.php';
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$r = rankweb_rm_resolve( 'missing', true );
t( 'Needs Rank Math' === $r['label'], 'missing: Needs Rank Math' );
t( 'install' === $r['button']['kind'], 'missing: Install button' );
t( null === rankweb_rm_resolve( 'missing', true, false )['button'], 'missing, no capability: no button' );
t( 'activate' === rankweb_rm_resolve( 'inactive', true )['button']['kind'], 'inactive: Activate button' );
t( 'connect' === rankweb_rm_resolve( 'active', false )['button']['kind'] && 'Not connected' === rankweb_rm_resolve( 'active', false )['label'], 'active, off: Not connected with Connect' );
t( 'disconnect' === rankweb_rm_resolve( 'active', true )['button']['kind'] && 'Connected' === rankweb_rm_resolve( 'active', true )['label'], 'active, on: Connected with Disconnect' );
$GLOBALS['O'] = array();
t( true === rankweb_rm_enabled(), 'no stored flag: connected (nothing turns off on update)' );
$GLOBALS['O']['rankweb_conn_rankmath'] = '0';
t( false === rankweb_rm_enabled(), 'stored 0: disconnected' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
