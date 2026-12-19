<?php
/**
 * The Recommendations list fits a 375 px screen (19 Dec 2026, cross-browser check): the list is a grid item whose minimum width
 * was its content (a 369 px status chip that did not wrap), so Firefox and WebKit scrolled the whole page sideways. The list
 * may shrink (min-width 0) and the chip and the sentence in it wrap, whole, instead of being cut off.
 *
 * Usage: php plugins/insightweb/tests/recs-narrow-css-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$dir  = dirname( __DIR__ ) . '/';
$css  = (string) file_get_contents( $dir . 'assets/admin.css' );
$ext  = (string) file_get_contents( dirname( $dir, 2 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );
$fail = 0;
$t    = function ( $ok, $n ) use ( &$fail ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $n . "\n";
	$ok || ++$fail;
};
foreach ( array( 'the extras file' => $ext, 'the generated admin.css' => $css ) as $where => $src ) {
	$t( 1 === preg_match( '/\.insightweb-recs\s*\{[^}]*min-width:\s*0/', $src ), "{$where}: the list may shrink below its content (min-width: 0)" );
	$t( 1 === preg_match( '/\.insightweb-rec-row__chip[^{]*\{[^}]*white-space:\s*normal/', $src ), "{$where}: the chip text wraps, so the whole sentence stays readable" );
	$t( 1 === preg_match( '/\.insightweb-rec-row__chip[^{]*\{[^}]*max-width:\s*100%/', $src ), "{$where}: the chip is never wider than its row" );
	$t( false === preg_match( '/\.insightweb-rec-row__chip[^{]*\{[^}]*(overflow:\s*hidden|text-overflow)/', $src ) || 0 === preg_match( '/\.insightweb-rec-row__chip[^{]*\{[^}]*(overflow:\s*hidden|text-overflow)/', $src ), "{$where}: the chip is wrapped, not cut off (no overflow hidden, no ellipsis)" );
}
echo $fail ? "recs-narrow-css: FAIL={$fail}\n" : "recs-narrow-css: all ok\n";
exit( $fail ? 1 : 0 );
