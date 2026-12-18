<?php
/**
 * The rule registry's status flag. A rule is "ready" when its source feed is not wired yet, and "live" when the daily
 * run judges it. The daily run judges a rule from the engine sources it names (insightweb_rec_daily_fresh_map() in
 * includes/functions/recommendation-log.php maps every raw source state to one). So a rule whose every source is in that
 * map is wired and must read "live". Seven rules read "ready" on main although the daily run feeds all ten (eleven with the real-conflict rule, B8; twelve with the decay rule, B9).
 *
 * The flag is text only: nothing in the plugin reads a rule's status to decide what the rule does.
 *
 * Usage: php plugins/insightweb/tests/rec-rule-ready-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line text check.
$fail = 0;
$chk  = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$dir = dirname( __DIR__ ) . '/includes/functions/';
$rec = (string) file_get_contents( $dir . 'recommendations.php' );
$log = (string) file_get_contents( $dir . 'recommendation-log.php' );

// The registry body: from its function to the next one.
$from = strpos( $rec, 'function insightweb_rec_registry()' );
$to   = strpos( $rec, 'function insightweb_rec_feed_keys()' );
$reg  = false === $from || false === $to ? '' : substr( $rec, $from, $to - $from );
$chk( '' !== $reg, 'registry: the registry function is found' );

// Each rule: its id, its sources and its status.
preg_match_all( "/'([a-z-]+)'\s*=>\s*array\(\s*\n(.*?)\n\t\t\),/s", $reg, $blocks, PREG_SET_ORDER );
$rules = array();
foreach ( $blocks as $b ) {
	$src    = preg_match( "/'sources'\s*=>\s*array\(([^)]*)\)/", $b[2], $m ) ? $m[1] : '';
	$status = preg_match( "/'status'\s*=>\s*'(\w+)'/", $b[2], $s ) ? $s[1] : '';
	preg_match_all( "/'([a-z_]+)'/", $src, $names );
	$rules[ $b[1] ] = array( 'sources' => $names[1], 'status' => $status );
}
$chk( 12 === count( $rules ), 'registry: twelve rules are read (' . count( $rules ) . ')' );

// The engine sources the daily run feeds: the values of the map in insightweb_rec_daily_fresh_map().
$mf   = strpos( $log, 'function insightweb_rec_daily_fresh_map(' );
$mend = false === $mf ? false : strpos( $log, '$out = array();', $mf );
$map  = false === $mend ? '' : substr( $log, $mf, $mend - $mf );
preg_match_all( "/=>\s*'([a-z_]+)',/", $map, $fed_m );
$fed = array_unique( $fed_m[1] );
$chk( count( $fed ) >= 9, 'daily run: the source map feeds ' . count( $fed ) . ' engine sources' );

$fed_all = 0;
foreach ( $rules as $id => $r ) {
	$wired = array() !== $r['sources'] && array() === array_diff( $r['sources'], $fed );
	if ( $wired ) {
		++$fed_all;
	}
	$chk( ! $wired || 'live' === $r['status'], "status: '$id' is live when the daily run feeds every source it names (is " . $r['status'] . ')' );
}
$chk( 12 === $fed_all, 'daily run: all twelve rules have every source fed (' . $fed_all . ' of 12)' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
