<?php
/**
 * The Skills tab's switch (filter insightweb_skills_enabled, default false): while it is off the tab is not in the
 * navigation, its screen does not render, its handlers answer "not available" and change nothing, and nothing links to it.
 * With the switch on, each of these is as it was.
 *
 * Usage: php plugins/insightweb/tests/skills-switch-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['SKILLS_ON'] = false;
$GLOBALS['DIED']      = null;
$GLOBALS['RENDERED']  = false;
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function apply_filters( $tag, $value ) { return 'insightweb_skills_enabled' === $tag ? (bool) $GLOBALS['SKILLS_ON'] : $value; }
function current_user_can( $cap ) { return true; }
function insightweb_si_cap() { return 'manage_options'; }
function wp_die( $message = '', $title = '', $args = array() ) { $GLOBALS['DIED'] = (string) $message; throw new RuntimeException( 'wp_die' ); }
function insightweb_page_skills() { $GLOBALS['RENDERED'] = true; }

/** Copy one function's source out of a file, so the test runs the code that ships. */
function skills_switch_load( string $file, array $names ): void {
	$src = file_get_contents( $file );
	foreach ( $names as $fn ) {
		if ( ! preg_match( '/\nfunction ' . $fn . '\(.*?\n}\n/s', $src, $m ) ) {
			throw new RuntimeException( "missing $fn in $file" );
		}
		eval( $m[0] );
	}
}
$root = dirname( __DIR__ );
skills_switch_load( $root . '/admin/pages/skills.php', array( 'insightweb_skills_enabled', 'insightweb_skills_tab_label', 'insightweb_skills_render_tab', 'insightweb_skills_gate' ) );

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// The switch: off by default, on only through the filter.
t( false === insightweb_skills_enabled(), 'the switch is off by default' );
$GLOBALS['SKILLS_ON'] = true;
t( true === insightweb_skills_enabled(), 'the filter insightweb_skills_enabled can switch it on' );
$GLOBALS['SKILLS_ON'] = false;

// The navigation: the tab is in the tab list only while the switch is on.
$base = array( 'recommendations' => 'Recommendations', 'settings' => 'Settings' );
t( $base === insightweb_skills_tab_label( $base ), 'switch off: the tab list is unchanged, with no Skills entry' );
t( ! isset( insightweb_skills_tab_label( $base )['skills'] ), 'switch off: no skills key in the tab list' );
$GLOBALS['SKILLS_ON'] = true;
$on = insightweb_skills_tab_label( $base );
t( isset( $on['skills'] ) && 'Skills' === $on['skills'], 'switch on: Skills is added to the tab list as it was' );
$GLOBALS['SKILLS_ON'] = false;

// The screen: nothing renders while the switch is off.
$GLOBALS['RENDERED'] = false;
insightweb_skills_render_tab();
t( false === $GLOBALS['RENDERED'], 'switch off: the Skills screen does not render' );
$GLOBALS['SKILLS_ON'] = true;
insightweb_skills_render_tab();
t( true === $GLOBALS['RENDERED'], 'switch on: the Skills screen renders' );
$GLOBALS['SKILLS_ON'] = false;

// The handlers' gate: off answers "not available" and stops; on lets the handler carry on.
$GLOBALS['DIED'] = null;
$stopped = false;
try { insightweb_skills_gate(); } catch ( RuntimeException $e ) { $stopped = 'wp_die' === $e->getMessage(); }
t( $stopped && 'This is not available.' === $GLOBALS['DIED'], 'switch off: a handler stops with "This is not available."' );
$GLOBALS['SKILLS_ON'] = true;
$GLOBALS['DIED'] = null;
$carried_on = true;
try { insightweb_skills_gate(); } catch ( RuntimeException $e ) { $carried_on = false; }
t( $carried_on && null === $GLOBALS['DIED'], 'switch on: the gate lets the handler carry on' );
$GLOBALS['SKILLS_ON'] = false;

// Every handler calls the gate first, before it reads a nonce or writes anything.
$handlers = array(
	'skills.php' => array( 'admin_post_insightweb_skills_md' ),
	'own.php'    => array( 'admin_post_insightweb_skill_add', 'admin_post_insightweb_skill_remove' ),
);
foreach ( $handlers as $file => $hooks ) {
	$src = (string) file_get_contents( $root . '/admin/' . ( 'skills.php' === $file ? 'pages/skills.php' : 'sections/skills/own.php' ) );
	foreach ( $hooks as $hook ) {
		t( 1 === preg_match( '/' . $hook . "',\\s*function \\(\\) \\{\\s*insightweb_skills_gate\\(\\);/", $src ), "$file: $hook calls the gate before anything else" );
	}
}

// Nothing else links to the tab: no address of the Skills tab outside its own files and the tests.
$hits = array();
$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root ) );
foreach ( $it as $f ) {
	$path = $f->getPathname();
	if ( ! preg_match( '/\.(php|js)$/', $path ) || false !== strpos( $path, '/tests/' ) || false !== strpos( $path, '/vendor/' ) ) {
		continue;
	}
	$rel = substr( $path, strlen( $root ) + 1 );
	if ( 'admin/pages/skills.php' === $rel || 'admin/sections/skills/own.php' === $rel || 'admin/tab-nav.php' === $rel ) {
		continue;
	}
	$src = (string) file_get_contents( $path );
	if ( preg_match( "/tab=skills|insightweb_si_url\\(\\s*'skills'\\s*\\)/", $src ) ) {
		$hits[] = $rel;
	}
}
t( array() === $hits, 'nothing links to the Skills tab outside its own files (' . implode( ', ', $hits ) . ')' );

echo $fails ? "$fails failed\n" : "all ok\n";
exit( $fails ? 1 : 0 );
