<?php
/**
 * The Rising tab is called Trending wherever a person reads it (owner, 18 Dec 2026). Only the label changes: the tab key
 * (?tab=rising), option, table, function, hook and CSS names stay. This reads every PHP string, readme.txt and
 * assets/screenshots.json, so a new "Rising" cannot come back unnoticed.
 *
 * Left as written on purpose, because they are plain verbs or Google's own names, not the screen's name:
 * "a rising term", "demand is rising", "rising on X", and Google Trends' "rising related searches" (also "rising searches").
 *
 * Usage: php plugins/insightweb/tests/trending-label-test.php
 *
 * @package insightweb
 */

$root  = dirname( __DIR__ );
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// Every PHP string literal and inline HTML piece outside tests and vendor.
$strings = array();
$it      = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$p = $f->getPathname();
	if ( ! preg_match( '/\.php$/', $p ) || false !== strpos( $p, '/tests/' ) || false !== strpos( $p, '/vendor/' ) ) { continue; }
	foreach ( token_get_all( file_get_contents( $p ) ) as $tok ) {
		if ( is_array( $tok ) && in_array( $tok[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) {
			$strings[] = array( substr( $p, strlen( $root ) + 1 ) . ':' . $tok[2], $tok[1] );
		}
	}
}

// 1. The label.
$page = (string) file_get_contents( $root . '/admin/pages/rising.php' );
t( false !== strpos( $page, "array( 'rising' => __( 'Trending', 'insightweb' ) )" ), 'the tab key stays rising and its label is Trending' );
t( file_exists( $root . '/admin/tables/class-insightweb-rising-table.php' ) && false !== strpos( $page, "'set_screen_option_insightweb_rising_per_page'" ), 'the file, the table class and the option name keep "rising"' );

// 2. No string says "Rising" as a word (a capital R is the screen's name). Google's own "Rising related searches" stays.
$bad = array();
foreach ( $strings as $s ) {
	$text = str_replace( 'Rising related searches', '', $s[1] );
	if ( 1 === preg_match( '/\bRising\b/', $text ) ) { $bad[] = $s[0]; }
}
t( array() === $bad, 'no PHP string says "Rising" as the screen name' . ( $bad ? ': ' . implode( ', ', $bad ) : '' ) );

// 3. No lowercase use of the screen's name either: "rising terms / rows / feed / tab" (the screen), not "rising related searches".
$bad = array();
foreach ( $strings as $s ) {
	if ( 1 === preg_match( '/\brising (terms|rows|feed|tab)\b/i', $s[1] ) ) { $bad[] = $s[0]; }
}
t( array() === $bad, 'no PHP string says "rising terms", "rising rows", "rising feed" or "rising tab"' . ( $bad ? ': ' . implode( ', ', $bad ) : '' ) );
t( 1 === preg_match( '/\'%s trending\'/', (string) file_get_contents( $root . '/admin/sections/overview/jobs.php' ) ), 'the daily-jobs detail reads "%s trending"' );

// 4. The Overview block, its empty state, and the code that matches the empty state.
$week = (string) file_get_contents( $root . '/admin/sections/overview/rising-week.php' );
t( false !== strpos( $week, 'No trending terms in the last 7 days.' ) && false !== strpos( $week, 'All trending terms' ), 'the Overview block says trending terms, in its empty state and its link' );
t( false !== strpos( (string) file_get_contents( $root . '/admin/pages/overview.php' ), 'Trending this week' ), 'the Overview block is titled "Trending this week"' );
t( false !== strpos( (string) file_get_contents( $root . '/admin/ajax/overview.php' ), 'no trending terms' ), 'the Overview empty-state match follows the new wording' );

// 5. The plain verb and Google's own names are left as written.
$all = implode( "\n", array_column( $strings, 1 ) );
t( false !== strpos( $all, 'A term you saw rising on X' ) && false !== strpos( $all, 'Demand is rising for this topic' ) && false !== strpos( $all, 'rising related searches' ), 'the plain verb ("rising on X", "demand is rising") and Google\'s "rising related searches" are unchanged' );

// 6. readme.txt and the screenshot captions.
// The version history (from "== Changelog ==") is a record of what each version said; it is left as written.
$readme = (string) file_get_contents( $root . '/readme.txt' );
$readme = substr( $readme, 0, (int) strpos( $readme, '== Changelog ==' ) );
t( 0 === preg_match( '/\bRising\b/', $readme ) && 0 === preg_match( '/\brising (terms|rows|feed|tab)\b/i', $readme ), 'readme.txt (before the version history) names the tab Trending: no "Rising", no "rising terms"' );
t( false !== strpos( $readme, 'Tabs: Overview, Keywords, Recommendations, Trending, Pages' ), 'readme.txt lists the Trending tab' );
$shots = (string) file_get_contents( $root . '/assets/screenshots.json' );
t( false !== strpos( $shots, '"4": "Trending: terms that are growing' ) && 0 === preg_match( '/\bRising\b/', $shots ), 'the screenshot caption says Trending' );

// WP-CLI's help text for the command is read by a person too (the command name stays `rising`).
$cli = (string) file_get_contents( $root . '/includes/cli/cli.php' );
t( false !== strpos( $cli, 'Trending terms of the last 7 days' ) && false === strpos( $cli, 'Rising terms of the last 7 days' ), 'the WP-CLI help for the rising command says Trending terms' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
