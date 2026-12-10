<?php
/**
 * The Pages screen's GSC↔GA4 join (owner observation 14, 11 Dec 2026): Analytics rows whose addresses join to the same
 * page add up under that page's join key. Plain PHP, no WordPress needed.
 *
 * Usage: php plugins/insightweb/tests/pages-join-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! function_exists( '__' ) ) {
	function __( $s ) {
		return $s;
	}
}
require_once __DIR__ . '/../includes/functions/observations.php';

$pj_fail = 0;
$pj_chk  = function ( bool $ok, string $what ) use ( &$pj_fail ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$pj_fail;
	}
};

// 1. The join key folds case and the trailing slash, so one page has one key.
$pj_k = insightweb_si_page_join_key( '/Directory/Agra', 'add' );
$pj_chk( '/directory/agra/' === $pj_k && $pj_k === insightweb_si_page_join_key( '/directory/agra/', 'add' ), 'join key: /Directory/Agra and /directory/agra/ are one page' );

// 2. Two Analytics rows that join to one page add up, under that page's key (the second no longer overwrites the first).
$pj_out = array();
insightweb_si_page_sum( $pj_out, $pj_k, 'organic', 3 );
insightweb_si_page_sum( $pj_out, insightweb_si_page_join_key( '/directory/agra/', 'add' ), 'organic', 4 );
$pj_chk( 7 === ( $pj_out[ $pj_k ]['organic'] ?? null ) && 1 === count( $pj_out ), 'two rows for one page: their sessions add up under the join key (7, one row)' );

// 3. A value for a page with no earlier row starts from zero; an empty key adds nothing.
insightweb_si_page_sum( $pj_out, '', 'organic', 9 );
insightweb_si_page_sum( $pj_out, '/guide/x/', 'ref', 2 );
$pj_chk( 2 === count( $pj_out ) && ! isset( $pj_out[''] ) && 2 === ( $pj_out['/guide/x/']['ref'] ?? null ), 'a new page starts from zero; an empty key adds nothing' );

// Run directly: print the summary and exit. Required from tests/run.php: add the failures to its count.
echo $pj_fail ? $pj_fail . " failed\n" : "all ok\n";
if ( basename( __FILE__ ) === basename( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) ) {
	exit( $pj_fail ? 1 : 0 );
}
$GLOBALS['iw_fail'] = (int) ( $GLOBALS['iw_fail'] ?? 0 ) + (int) $pj_fail;
