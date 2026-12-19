<?php
/**
 * The table shell (UI programme, branch C2, 19 Dec 2026): what every InsightWeb table gets from its wrapper, not from WP_List_Table markup.
 *
 * - the wrapper shows a scroll cue on the side where more columns wait (an edge fade, drawn by the wrapper alone; the screen script sets data-more);
 * - the cue's rule names only `.insightweb-table-wrap`, so a table that React draws later inside the same wrapper gets it too (phase X contract);
 * - a data column keeps a floor width, two floor tokens (w-col-xs for a number or chip, w-col-s for a short text), so no column is squeezed to
 *   one letter per line; the Topic column uses the second;
 * - the checkbox column centres its box on the row, not at the top.
 *
 * Usage: php plugins/insightweb/tests/table-shell-css-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$root = dirname( __DIR__, 3 ) . '/tools/build/vanilla-css/extras/';
$css  = (string) file_get_contents( $root . 'insightweb.admin.css' ) . "\n" . (string) file_get_contents( $root . 'insightweb.admin.layout.css' );

t( 1 === preg_match( '/--insightweb-w-col-xs:\s*5rem;/', $css ) && 1 === preg_match( '/--insightweb-w-col-s:\s*10rem;/', $css ), 'the two column floor tokens are defined' );
// The scroll cue: a rule whose selector is the wrapper alone (and its data-more state) and whose declarations fade the edge.
$cue = preg_match( '/(^|\n)([^{}\n]*insightweb-table-wrap\[data-more~="right"\][^{}\n]*)\{[^}]*mask-image[^}]*\}/', $css, $m );
t( 1 === $cue, 'the wrapper fades the edge where columns wait (data-more, mask-image)' );
$js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/admin/insightweb-screen.js' );
t( false !== strpos( $js, 'function cues()' ) && false !== strpos( $js, "setAttribute('data-more'" ) && false !== strpos( $js, 'cues(); }' ), 'insightweb-screen.js sets data-more on every .insightweb-table-wrap and runs at start' );
t( 1 === $cue && false === strpos( $m[2], 'wp-list-table' ) && false === strpos( $m[2], 'widefat' ), 'the cue rule does not depend on WP_List_Table markup' );
t( 1 === preg_match( '/column-topic[^{]*\{[^}]*min-width:\s*var\(--insightweb-w-col-s\)/', $css ), 'the Topic column keeps the short-text floor' );
t( 1 === preg_match( '/\.insightweb-table-wrap[^{]*:is\([^)]*column-cohort[^)]*column-clicks28[^)]*\)[^{]*\{[^}]*min-width:\s*var\(--insightweb-w-col-xs\)/', $css ), 'number and chip columns keep the floor' );
t( 1 === preg_match( '/\.insightweb-table-wrap[^{]*check-column[^{]*\{[^}]*vertical-align:\s*middle/', $css ), 'the checkbox column is centred on the row' );
echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
