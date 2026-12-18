<?php
/**
 * Settings → Schedule: a job whose connection has no key says "Needs a key", the same words Connections uses for that source,
 * even when the connection is also not enabled (a fresh install). "Switched off" stays for a connection that has a key and is
 * disabled. Runs insightweb_jobs_live_facts() with stand-ins for the connection functions.
 *
 * Usage: php plugins/insightweb/tests/schedule-key-first-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function apply_filters( $t, $v ) { return $v; }
function add_action() {}
function add_filter() {}
$GLOBALS['conn'] = array();
function insightweb_connections() { return array( 'clarity' => array( 'provider' => 'key', 'keys' => array( 'K' ) ), 'oauth' => array( 'provider' => 'google', 'keys' => array() ) ); }
function insightweb_conn_enabled( $id ) { return ! empty( $GLOBALS['conn'][ $id ]['on'] ); }
function insightweb_conn_key_set( $entry ) { return ! empty( $GLOBALS['conn']['clarity']['key'] ); }
require_once dirname( __DIR__ ) . '/admin/sections/settings/schedule.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$job = array( 'id' => 'clarity', 'source' => '', 'needs' => 'clarity', 'label' => 'Clarity', 'hook' => 'h', 'group' => 'daily' );

$GLOBALS['conn'] = array( 'clarity' => array( 'on' => false, 'key' => false ) );
$f = insightweb_jobs_live_facts( $job );
t( 'key' === $f['off'], 'no key and not enabled (fresh install): the missing key comes first' );
t( 'Needs a key' === insightweb_job_status( $f )[0], 'its status reads Needs a key' );

$GLOBALS['conn'] = array( 'clarity' => array( 'on' => true, 'key' => false ) );
t( 'key' === insightweb_jobs_live_facts( $job )['off'], 'no key, enabled: Needs a key' );

$GLOBALS['conn'] = array( 'clarity' => array( 'on' => false, 'key' => true ) );
$f = insightweb_jobs_live_facts( $job );
t( 'off' === $f['off'] && 'Switched off' === insightweb_job_when_reason( $f ), 'key saved, disabled: still Switched off' );

$GLOBALS['conn'] = array( 'clarity' => array( 'on' => true, 'key' => true ) );
t( '' === insightweb_jobs_live_facts( $job )['off'], 'key saved, enabled: no reason' );

$GLOBALS['conn'] = array();
$o = array( 'needs' => 'oauth' ) + $job;
$f = insightweb_jobs_live_facts( $o );
t( 'off' === $f['off'] && 'Not connected' === insightweb_job_when_reason( $f ), 'a source with no key to set (Site Kit or OAuth) that is not connected: Not connected' );
t( empty( $f['keyed'] ) && ! empty( insightweb_jobs_live_facts( $job )['keyed'] ), 'the facts tell a key source from one with no key' );

echo $fails ? "$fails failed\n" : "All passed\n";
exit( $fails ? 1 : 0 );
