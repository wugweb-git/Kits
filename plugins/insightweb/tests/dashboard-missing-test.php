<?php
/**
 * Dashboard widget cards (Batch B2e): the filter that leaves out a card with nothing to show no longer reads the dash glyph; it compares with what
 * insightweb_missing( 'not_yet' ) prints, so the words and the filter cannot drift apart. What is left out does not change (owner, 28 Nov 2026: only what has
 * a value): a card with no figure and a card at 0 stay out of the list once there is data; a real count above 0 stays in.
 *
 * Usage: php plugins/insightweb/tests/dashboard-missing-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$src = (string) file_get_contents( dirname( __DIR__ ) . '/admin/widgets/dashboard.php' );
t( 1 !== preg_match( "/'–' !== \\\$c\['value'\\]/u", $src ), 'the filter does not compare with the dash glyph' );
t( 1 === preg_match( '/array_filter\( \$cards, fn\( \$c \) => \$missing !== \$c\[\'value\'\] && \'0\' !== \$c\[\'value\'\] \)/', $src ), 'it compares with the missing-value words, and a 0 card still goes' );
t( 1 === preg_match( '/\$missing\s*=\s*insightweb_missing\( \'not_yet\' \);/', $src ), 'the words come from insightweb_missing()' );
// The filter as it runs.
if ( ! function_exists( '__' ) ) { function __( $s, $d = '' ) { return $s; } }
$comp = (string) file_get_contents( dirname( __DIR__ ) . '/includes/core/missing.php' );
preg_match( '/^function insightweb_missing\(.*?^}/ms', $comp, $mm ); eval( $mm[0] );
$missing = insightweb_missing( 'not_yet' );
$cards   = array( array( 'value' => $missing ), array( 'value' => '0' ), array( 'value' => '12' ), array( 'value' => '1,204' ) );
$kept    = array_values( array_filter( $cards, fn( $c ) => $missing !== $c['value'] && '0' !== $c['value'] ) );
t( 2 === count( $kept ) && '12' === $kept[0]['value'], 'a missing card and a 0 card go; real counts stay' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
