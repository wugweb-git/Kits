<?php
/**
 * Every place that printed a bare dash for a missing value now goes through insightweb_missing() (Batch B2, design audit 18 Dec 2026, DECISIONS.md 3c).
 * A single-character literal '–' or '—' in one of these files is a missing value printed as a glyph. (The one dash kept lives in insightweb_missing('no_rise').)
 * Each commit of Batch B2 adds its files to the list below.
 *
 * Usage: php plugins/insightweb/tests/missing-sites-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
$dir   = dirname( __DIR__ );
$files = array(
	// B2a
	'admin/tables/class-insightweb-keywords-table.php',
	// B2b
	'admin/tables/class-insightweb-pages-table.php',
	'admin/tables/class-insightweb-links-table.php',
	'admin/tables/class-insightweb-clarity-table.php',
	'admin/tables/class-insightweb-checklist-table.php',
	// B2c
	'admin/tables/class-insightweb-rising-table.php',
	// B2d
	'admin/pages/overview.php',
	'admin/pages/pages.php',
	'admin/sections/overview/campaigns.php',
	'admin/sections/overview/clarity.php',
	'admin/sections/overview/index-status.php',
	'admin/sections/overview/referrers.php',
	'admin/sections/overview/rising-week.php',
	'admin/sections/overview/top.php',
	// B2e
	'admin/widgets/dashboard.php',
	// B2f
	'includes/rest/routes.php',
	'includes/cron/report-email.php',
	'includes/core/selfcheck.php',
	'includes/imports/links-import.php',
	'includes/functions/rising-drops.php',
	'admin/sections/settings/connections.php',
);
foreach ( $files as $f ) {
	$src  = (string) file_get_contents( $dir . '/' . $f );
	$code = preg_replace( '#/\*.*?\*/|(?<![:\'"])//[^\n]*#s', '', $src );
	preg_match_all( '/[\'"][–—][\'"]|&[nm]dash;/u', $code, $m );
	t( ! $m[0], "$f prints no bare dash" . ( $m[0] ? ' (' . count( $m[0] ) . ' left)' : '' ) );
	if ( 'admin/sections/settings/connections.php' !== $f ) { // Connections intentionally omits unknown credit usage instead of printing "Not yet".
		t( false !== strpos( $src, 'insightweb_missing(' ), "$f uses insightweb_missing()" );
	}
}
// A placeholder inside a translated sentence is the same defect.
t( false === strpos( (string) file_get_contents( $dir . '/admin/sections/settings/connections.php' ), "Last checked: —" ), 'Connections: Last checked has no dash placeholder inside the sentence' );
$sch = (string) file_get_contents( $dir . '/admin/sections/settings/schedule.php' );
t( false === strpos( $sch, "'—' !== \$r['last']" ), 'Schedule: the last-run test does not compare with a dash that is never stored' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
