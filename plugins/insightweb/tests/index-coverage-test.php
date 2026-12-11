<?php
/**
 * Tests (no WordPress) for the not-indexed coverage (includes/functions/index-coverage.php), indexing project phase 1 task 1:
 *
 * 1. 1,732 of 7,593 gives a share of 0.228 with a Wilson 95% interval of 0.219 to 0.238 (kept for the record; not shown).
 * 2. Nothing inspected gives no share at all.
 * 3. The 90th-percentile check age ignores one 300-day-old outlier among 100 fresh checks.
 * 4. The line says how many checked pages are indexed, how many published pages are not checked yet, and how old the
 *    checks are. It shows no interval: the checked pages are chosen by priority, not sampled at random.
 * 5. The section line gives the same kind of count for one section.
 *
 * Usage: php plugins/insightweb/tests/index-coverage-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
require_once dirname( __DIR__ ) . '/includes/functions/index-coverage.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$s = insightweb_index_share( 1732, 7593 );
chk( 0.228 === round( $s['share'], 3 ) && 0.219 === round( $s['low'], 3 ) && 0.238 === round( $s['high'], 3 ), '1: 1,732 of 7,593 gives 0.228, interval 0.219 to 0.238' );

$none = insightweb_index_share( 0, 0 );
chk( null === $none['share'] && null === $none['low'] && null === $none['high'], '2: nothing inspected gives no share' );

$now    = 1800000000;
$states = array();
for ( $i = 0; $i < 99; $i++ ) {
	$states[ '/fresh/' . $i ] = array( 'indexed' => true, 'fetched' => $now - DAY_IN_SECONDS );
}
$states['/old'] = array( 'indexed' => false, 'fetched' => $now - 300 * DAY_IN_SECONDS );
$cov = insightweb_index_coverage( $states, 150, $now );
chk( 1 === $cov['age_p90_days'], '3: the 90th-percentile age is 1 day, not 300, with one outlier among 100 checks' );
chk( 100 === $cov['inspected'] && 99 === $cov['indexed'] && 1 === $cov['not_indexed'] && 50 === $cov['never'], '3: 100 inspected, 99 indexed, 1 not indexed, 50 never inspected' );

$fmt  = '%1$s of %2$s checked pages are indexed (%3$s published pages not checked yet; checks are up to %4$s old)';
$line = insightweb_index_coverage_line( $cov, $fmt, '%d day', '%d days' );
chk( '99 of 100 checked pages are indexed (50 published pages not checked yet; checks are up to 1 day old)' === $line, '4: the line counts the checked pages that are indexed, with no interval' );
chk( false === strpos( $line, 'about' ) && false === strpos( $line, '±' ), '4: no interval or "about" appears on the line' );

$two = insightweb_index_coverage( array( '/a' => array( 'indexed' => true, 'fetched' => $now - 2 * DAY_IN_SECONDS ) ), 1, $now );
chk( false !== strpos( insightweb_index_coverage_line( $two, $fmt, '%d day', '%d days' ), 'up to 2 days old' ), '4: the plural for other counts' );

$full = insightweb_index_coverage( $states, 100, $now );
chk( '99 of 100 checked pages are indexed (0 published pages not checked yet; checks are up to 1 day old)' === insightweb_index_coverage_line( $full, $fmt, '%d day', '%d days' ), '4: at full coverage the same line, with no share added' );

$blog = insightweb_index_section_coverage( array(
	'/blog/a/' => array( true, '', '' ),
	'/blog/b/' => array( true, '', '' ),
	'/blog/c/' => array( false, 'Crawled - currently not indexed', '' ),
	'/shop/x/' => array( false, '', '' ),
), 'blog' );
chk( 3 === $blog['inspected'] && 2 === $blog['indexed'], '5: the blog section counts three checked pages, two indexed' );
chk( '2 of 3 checked pages in this section are indexed' === insightweb_index_section_line( $blog, '%1$d of %2$d checked pages in this section are indexed' ), '5: the section line counts the same way, with no interval' );
$live = insightweb_index_section_coverage( array(
	'/blog/a/'    => array( true, '', '' ),
	'/blog/gone/' => array( true, '', '' ),
), 'blog', array( '/blog/a/' => true ) );
chk( 1 === $live['inspected'] && 1 === $live['indexed'], '5: a page no longer published is left out of the section count' );
chk( 2 === insightweb_index_section_coverage( array( '/blog/a/' => array( true, '', '' ), '/blog/gone/' => array( true, '', '' ) ), 'blog' )['inspected'], '5: with no live list the count is unchanged' );
chk( '' === insightweb_index_section_line( insightweb_index_section_coverage( array(), 'news' ), '%1$d of %2$d checked pages in this section are indexed' ), '5: a section with nothing checked has no line' );

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
