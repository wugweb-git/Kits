<?php
/**
 * One word for a missing figure, and a true reason for it (19 Dec 2026, copy deck, branch 2, with the corrections of the peer).
 * "Not yet" only where a figure will come; a value that is never filled reads "Not recorded" or "None"; a stale check says how old it is in words.
 * Failing-first: this test fails until the old words are replaced.
 *
 * Usage: php plugins/insightweb/tests/copy-missing-words-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test that reads the source; no WordPress needed.

$root = dirname( __DIR__ );
$fails = 0;

// Old words that must be gone from the code.
$gone = array(
	'admin/sections/settings/schedule.php'   => array( "'Not run yet'" ),
	'includes/rest/routes.php'               => array( "'Not run yet'", "'Awaiting first Search Console sync'", "'No figures yet.'" ),
	'includes/rest/dashboard-counts.php'     => array( "'Awaiting first Search Console sync'" ),
	'includes/db/run-log.php'                => array( "'unknown'", "'none yet'" ),
	'includes/functions/rec-view.php'        => array( "pos'] ?? null ) ? '?' :" ),
	'includes/functions/rec-patterns.php'    => array( "rule_id'] : '-'", "rule_version'] : '-'" ),
	'includes/functions/recommendations.php' => array( "'not known'", "Missing (the site curve has 0 there)", "known for %d of %d pages" ),
	'admin/pages/recommendations.php'        => array( "'Not evaluated in the last run'", "'Stale: last run over 28 days ago'" ),
	'admin/sections/overview/recommendations.php' => array( "'Not evaluated in the last run'", "'Stale: last run over 28 days ago'" ),
);
// New words that must be present.
$here = array(
	'includes/rest/routes.php'               => array( "__( 'Not yet. Search Console figures appear after the first daily run.', 'insightweb' )", "__( 'Not yet', 'insightweb' )" ),
	'includes/functions/rec-patterns.php'    => array( "__( 'Not recorded', 'insightweb' )" ),
	'includes/db/run-log.php'                => array( "__( 'None', 'insightweb' )", "__( 'Not yet', 'insightweb' )" ),
	'admin/pages/recommendations.php'        => array( "Not checked in the latest run", "Out of date: the last check is more than four weeks old. Run the checks again." ),
	'includes/functions/recommendations.php' => array( "__( 'Not yet', 'insightweb' )", "__( 'Not recorded', 'insightweb' )" ),
);

foreach ( $gone as $file => $list ) {
	$src = (string) file_get_contents( $root . '/' . $file );
	foreach ( $list as $k => $old ) {
		$needle = is_int( $k ) ? $old : $k;
		if ( false !== strpos( $src, $needle ) ) {
			$fails++;
			echo 'FAIL old word still in ' . $file . ': ' . $needle . "\n";
		}
	}
}
foreach ( $here as $file => $list ) {
	$src = (string) file_get_contents( $root . '/' . $file );
	foreach ( $list as $new ) {
		if ( false === strpos( $src, $new ) ) {
			$fails++;
			echo 'FAIL new wording missing in ' . $file . ': ' . $new . "\n";
		}
	}
}

if ( 0 === $fails ) {
	echo "ok: missing figures read Not yet, Not recorded or None; the stale and not-checked pills say what happened\n";
	exit( 0 );
}
echo 'FAIL=' . $fails . "\n";
exit( 1 );
