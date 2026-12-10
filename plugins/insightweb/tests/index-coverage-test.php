<?php
/**
 * Tests (no WordPress) for the not-indexed coverage (includes/functions/index-coverage.php), indexing project phase 1 task 1:
 *
 * 1. 1,732 indexed of 7,593 inspected gives a share of 0.228 with a 95% interval of 0.219 to 0.238 (to three places).
 * 2. Nothing inspected gives no share at all.
 * 3. The 90th-percentile check age ignores one 300-day-old outlier among 100 fresh checks.
 * 4. The coverage counts: not indexed, never inspected, and the line that says so; the share is added under 90% coverage only.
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

$now    = 1_800_000_000;
$states = array();
for ( $i = 0; $i < 99; $i++ ) {
	$states[ '/fresh/' . $i ] = array( 'indexed' => true, 'fetched' => $now - DAY_IN_SECONDS );
}
$states['/old'] = array( 'indexed' => false, 'fetched' => $now - 300 * DAY_IN_SECONDS );
$cov = insightweb_index_coverage( $states, 150, $now );
chk( 1 === $cov['age_p90_days'], '3: the 90th-percentile age is 1 day, not 300, with one outlier among 100 checks' );
chk( 100 === $cov['inspected'] && 99 === $cov['indexed'] && 1 === $cov['not_indexed'] && 50 === $cov['never'], '4: 100 inspected, 99 indexed, 1 not indexed, 50 never inspected' );

$fmt  = '%1$d not indexed of %2$d inspected (%3$d published pages never inspected; checks are up to %4$s old)';
$line = insightweb_index_coverage_line( $cov, $fmt, 'about %1$d%% indexed (± %2$d)', '%d day', '%d days' );
chk( '1 not indexed of 100 inspected (50 published pages never inspected; checks are up to 1 day old) about 99% indexed (± 4)' === $line, '4: the line says what it covers, in the singular for one day; coverage is 67%, so the share is added' );
$two = insightweb_index_coverage( array( '/a' => array( 'indexed' => true, 'fetched' => $now - 2 * DAY_IN_SECONDS ) ), 1, $now );
chk( false !== strpos( insightweb_index_coverage_line( $two, $fmt, 'about %1$d%% indexed (± %2$d)', '%d day', '%d days' ), 'up to 2 days old' ), '4: the plural for other counts' );

$full = insightweb_index_coverage( $states, 100, $now );
$line = insightweb_index_coverage_line( $full, $fmt, 'about %1$d%% indexed (± %2$d)', '%d day', '%d days' );
chk( false === strpos( $line, 'about' ), '4: at 100% coverage no share is added' );


// 5. A section's share, from the stored states (path => [indexed, state, fetched]).
$st = array(
	'/blog/a/' => array( true, '', '' ),
	'/blog/b/' => array( true, '', '' ),
	'/blog/c/' => array( false, 'Crawled - currently not indexed', '' ),
	'/shop/x/' => array( false, '', '' ),
);
$blog = insightweb_index_section_coverage( $st, 'blog' );
chk( 3 === $blog['inspected'] && 2 === $blog['indexed'] && 1 === $blog['not_indexed'], '5: the blog section counts three inspected pages, two indexed' );
$all  = insightweb_index_section_coverage( $st, '' );
chk( 4 === $all['inspected'] && 2 === $all['indexed'], '5: an empty section counts the whole site' );
$none = insightweb_index_section_coverage( $st, 'news' );
chk( 0 === $none['inspected'] && '' === insightweb_index_section_line( $none, '%1$d not indexed of %2$d inspected in this section', 'about %1$d%% indexed (± %2$d)' ), '5: a section with nothing inspected has no line' );
$line = insightweb_index_section_line( $blog, '%1$d not indexed of %2$d inspected in this section', 'about %1$d%% indexed (± %2$d)' );
chk( 0 === strpos( $line, '1 not indexed of 3 inspected in this section about 67% indexed' ), '5: the line states the counts and the share' );

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
