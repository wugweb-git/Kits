<?php
/**
 * Tests (no WordPress) for the accepted spellings of a view in a link (includes/functions/view-aliases.php):
 *
 * 1. Keyword views: "conflicts" and "tracked_not_ranking" become the chip keys "conflict" and "notranked".
 * 2. The chip keys and other views pass through unchanged, and an unknown view is kept as written.
 * 3. Pages: "conflict" becomes the Pages key "conflicts"; "conflicts" and other keys pass through.
 *
 * Usage: php plugins/insightweb/tests/view-alias-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
require_once dirname( __DIR__ ) . '/includes/functions/view-aliases.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

chk( 'conflict' === insightweb_si_view_alias( 'conflicts' ), '1: keyword "conflicts" means the conflict chip' );
chk( 'notranked' === insightweb_si_view_alias( 'tracked_not_ranking' ), '1: keyword "tracked_not_ranking" means the not-ranking chip' );
chk( 'conflict' === insightweb_si_view_alias( 'conflict' ) && 'notranked' === insightweb_si_view_alias( 'notranked' ), '2: the chip keys pass through unchanged' );
chk( 'p1' === insightweb_si_view_alias( 'p1' ) && 'all' === insightweb_si_view_alias( 'all' ) && '' === insightweb_si_view_alias( '' ), '2: other views and an empty view pass through' );
chk( 'nonsense' === insightweb_si_view_alias( 'nonsense' ), '2: an unknown view is kept as written (it matches nothing, as before)' );
chk( 'conflicts' === insightweb_si_pages_view_alias( 'conflict' ), '3: Pages "conflict" means the Pages key "conflicts"' );
chk( 'conflicts' === insightweb_si_pages_view_alias( 'conflicts' ) && 'flagged' === insightweb_si_pages_view_alias( 'flagged' ), '3: Pages keys pass through unchanged' );

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
