<?php
/**
 * Tests (no WordPress) for the REST reader's pure parts: finding the list in a response, guessing and applying the field
 * mapping, validating the form.
 *
 * Usage: php plugins/insightweb/tests/rest-reader-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function esc_url_raw( $u, $p = null ) { return preg_match( '#^https://[^ ]+$#', $u ) ? $u : ''; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function add_action() {}
require dirname( __DIR__ ) . '/includes/integrations/rest-reader.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$resp = json_decode( '{"status":"ok","data":{"items":[{"keyword":"Red Panda","rank":4,"url":"https://x.test/p","meta":{"checked":"2026-11-01"},"volume":90},{"keyword":"snow leopard","rank":12,"url":"https://x.test/s"},{"rank":3}]}}', true );
chk( insightweb_reader_list( $resp ) === $resp['data']['items'], 'the list is found without a path, two levels down' );
chk( insightweb_reader_list( $resp, 'data.items' ) === $resp['data']['items'], 'the list is found with a path' );
chk( null === insightweb_reader_list( $resp, 'data.nothing' ) && null === insightweb_reader_list( array( 'a' => 1 ) ), 'a missing list is null' );
chk( insightweb_reader_list( $resp['data']['items'] ) === $resp['data']['items'], 'a bare list is the list' );

$guess = insightweb_reader_guess( $resp['data']['items'][0] );
chk( 'keyword' === $guess['keyword'] && 'rank' === $guess['position'] && 'url' === $guess['page'] && 'meta.checked' === $guess['date'], 'the mapping is guessed from field names, nested ones too' );
chk( '' === $guess['clicks'], 'a field that is not there stays empty' );

$rows = insightweb_reader_rows( $resp, array( 'path' => 'data.items', 'map' => $guess ) );
chk( 2 === count( $rows ), 'a record without a keyword is left out' );
chk( 'Red Panda' === $rows[0]['keyword'] && 4 === $rows[0]['position'] && '2026-11-01' === $rows[0]['date'] && ! isset( $rows[1]['date'] ), 'values come through; absent ones are absent' );

list( $ok, $err ) = insightweb_reader_validate( array( 'url' => 'https://api.example.test/v1/x', 'method' => 'post', 'body' => '{"d":"{domain}"}', 'path' => 'data.items', 'map' => array( 'keyword' => 'keyword', 'position' => 'ra<nk' ), 'on' => '1' ) );
chk( ! $err && 'POST' === $ok['method'] && $ok['on'] && 'rank' === $ok['map']['position'], 'a valid setup is cleaned and kept' );
list( , $err ) = insightweb_reader_validate( array( 'url' => 'http://insecure.test/', 'body' => '' ) );
chk( 1 === count( $err ), 'an http address is refused' );
list( , $err ) = insightweb_reader_validate( array( 'url' => 'https://a.test/', 'body' => '{bad' ) );
chk( 1 === count( $err ), 'a body that is not JSON is refused' );

echo $fail ? "FAILED\n" : "All passed\n";
exit( $fail ? 1 : 0 );
