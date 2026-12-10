<?php
/**
 * Rising figures (owner observations 1 and 2, 11 Dec 2026): a Rising row never shows impressions or position, and a term
 * with no linked keyword shows no keyword figures and says so. Plain PHP, no WordPress needed.
 *
 * Usage: php plugins/insightweb/tests/rising-borrowed-test.php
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

$rb_fail = 0;
$rb_chk  = function ( bool $ok, string $what ) use ( &$rb_fail ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$rb_fail;
	}
};

// 1. A linked term names its keyword and says the page and action are the keyword's; it carries no figures of its own.
$linked = insightweb_si_rising_keyword_view( array( 'kw_id' => 7, 'page' => '/directory/agra/', 'action' => 'x' ), 'agra' );
$rb_chk( true === $linked['linked'] && 'agra' === $linked['keyword'] && false !== strpos( $linked['page_note'], 'keyword "agra"' ), 'linked term: page and action are named after the keyword' );

// 2. An unlinked term has no keyword and no keyword figures, and the note says none is linked.
$free = insightweb_si_rising_keyword_view( array( 'kw_id' => 0, 'page' => '', 'action' => '' ), '' );
$rb_chk( false === $free['linked'] && '' === $free['keyword'] && false !== strpos( $free['action_note'], 'No keyword linked' ), 'unlinked term: no keyword, and the note says so' );
$free2 = insightweb_si_rising_keyword_view( array( 'kw_id' => 9, 'page' => '', 'action' => '' ), '' );
$rb_chk( false === $free2['linked'], 'a keyword id whose label is gone is treated as unlinked (no inherited figures)' );

// 3. The Rising table shows no impressions or position columns.
$src   = (string) file_get_contents( __DIR__ . '/../admin/tables/class-insightweb-rising-table.php' );
$rb_chk( 0 === preg_match( "/'(impr|pos|impressions|position)'\s*=>/", $src ), 'Rising table columns carry no impressions or position' );

// 4. The Overview box takes its page and action from the same helper (no separate borrowing).
$ov = (string) file_get_contents( __DIR__ . '/../admin/sections/overview/rising-week.php' );
$rb_chk( false !== strpos( $ov, 'insightweb_si_rising_keyword_view(' ) && 0 === preg_match( '/\bimpr28?\b|\bpos28?\b/', $ov ), 'Overview Rising box: page and action via the keyword view; no impressions or position' );

echo $rb_fail ? "$rb_fail failed\n" : "all ok\n";
exit( $rb_fail ? 1 : 0 );
