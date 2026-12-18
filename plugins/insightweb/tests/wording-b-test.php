<?php
/**
 * Words the audit changed (Batch B, DECISIONS section 4): terms a site owner reads, in the plugin's own sentences.
 * B12: the icon chooser for a custom integration says "Default icon", not "Fallback icon".
 * B13: the check's "too little data" note says "in one of the two periods" (not "windows") and goes through the translation function.
 *
 * Usage: php plugins/insightweb/tests/wording-b-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$root = dirname( __DIR__ );

// B12.
$ci = (string) file_get_contents( $root . '/includes/integrations/custom-integrations.php' );
t( false !== strpos( $ci, "esc_html__( 'Default icon', 'insightweb' )" ), 'B12: the legend reads Default icon' );
t( false === strpos( $ci, 'Fallback icon' ), 'B12: no Fallback icon is left' );

// B13.
$rc = (string) file_get_contents( $root . '/includes/functions/rec-check.php' );
t( 1 === preg_match( "/__\(\s*'Search Console had data on fewer than %d days in one of the two periods',\s*'insightweb'\s*\)/", $rc ), 'B13: the sentence is translatable and says two periods' );
t( false === strpos( $rc, 'in one of the windows' ), 'B13: the word windows is gone from the note' );
// The note as the check returns it (a stub that marks every string it is given).
$GLOBALS['iw_tr'] = array();
if ( ! function_exists( '__' ) ) { function __( $s, $d = '' ) { $GLOBALS['iw_tr'][] = $s; return $s; } }
preg_match( '/^function insightweb_rec_check_eval\(.*?^}/ms', $rc, $fm );
eval( $fm[0] );
$none = array( 'before' => array( 'days' => 3, 'impr' => 500, 'clicks' => 5, 'pos_x_impr' => 0.0 ), 'after' => array( 'days' => 3, 'impr' => 500, 'clicks' => 5, 'pos_x_impr' => 0.0 ) );
$r = insightweb_rec_check_eval( 'low-ctr', $none, $none, array( 'min_days' => 10 ) );
t( 'unclear' === $r['result'] && false !== strpos( $r['reason'], 'fewer than 10 days in one of the two periods' ), 'B13: the note as returned: ' . $r['reason'] );
t( in_array( 'Search Console had data on fewer than %d days in one of the two periods', $GLOBALS['iw_tr'], true ), 'B13: it was passed through __()' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
