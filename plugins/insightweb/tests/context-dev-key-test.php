<?php
/**
 * The Context.dev key is one more key (18 Dec 2026, owner: "Context.dev API key to be with other keys and not icons", "remove that icon crap"):
 * - its label is "Context.dev API key", with no "(optional, icons)"; the help line still says in a sentence what the key is for;
 * - it is still registered through the insightweb_keys filter under the same stored name (INSIGHTWEB_CONTEXT_DEV_KEY), with its Test and reader,
 *   so it is listed under Other keys like the rest (keys.php lists every registry key that no Connections row owns);
 * - Settings → Connections has no Icons block: no row is added for it, and the section list is Connections and Other keys only;
 * - the logo fetching, the stored name and the Brandfetch clean-up block stay where they were.
 *
 * Usage: php plugins/insightweb/tests/context-dev-key-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
$GLOBALS['HOOKS'] = array();
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr__( $s ) { return $s; }
function esc_url( $s ) { return $s; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function apply_filters( $t, $v ) { return $v; }
function add_action( $tag, $cb, $prio = 10 ) { $GLOBALS['HOOKS'][ $tag ][] = $cb; }
function add_filter( $tag, $cb, $prio = 10 ) { $GLOBALS['HOOKS'][ $tag ][] = $cb; }
function current_user_can( $c ) { return true; }
function insightweb_icon( $n ) { return '<svg></svg>'; }
function insightweb_key( $n ) { return ''; }
require INSIGHTWEB_DIR . 'admin/components.php';
require INSIGHTWEB_DIR . 'admin/sections/settings/icons.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// The key.
$list = array();
foreach ( $GLOBALS['HOOKS']['insightweb_keys'] ?? array() as $cb ) { $list = $cb( $list ); }
$cd = null;
foreach ( $list as $e ) { if ( 'INSIGHTWEB_CONTEXT_DEV_KEY' === ( $e['id'] ?? '' ) ) { $cd = $e; } }
t( null !== $cd, 'the Context.dev key is registered under its stored name INSIGHTWEB_CONTEXT_DEV_KEY' );
t( 'Context.dev API key' === ( $cd['label'] ?? '' ), 'its label is "Context.dev API key", without "(optional, icons)"' );
t( 1 === preg_match( '/logo/i', (string) ( $cd['help'] ?? '' ) ) && 1 === preg_match( '/domain is sent/', (string) ( $cd['help'] ?? '' ) ), 'its help line still says what the key is for (the logo) and what is sent (the domain)' );
t( 'insightweb_key_test_contextdev' === ( $cd['test'] ?? '' ) && function_exists( 'insightweb_key_test_contextdev' ), 'it keeps its Test' );
t( 'contextdev' === ( $cd['used_by'] ?? '' ), 'it keeps its reader (contextdev), which is no Connections row, so keys.php lists it under Other keys' );
$keys_src = (string) file_get_contents( INSIGHTWEB_DIR . 'admin/sections/settings/keys.php' );
t( false !== strpos( $keys_src, "echo '<tr id=\"iw-keys\"><th scope=\"row\"><label>' . esc_html__( 'Other keys'" ) && false !== strpos( $keys_src, 'continue; // shown once, in its Connections row' ), 'Other keys lists every key that no Connections row owns' );

// The row says what the key is for, in view (it is no longer in the label, and the Icons block's sentence is gone): the help line prints under the key's name.
$inline_src = <<<'SRC'
( $inline_help && '' !== $f[1] ? '<p class="insightweb-row__desc insightweb-row__help">' . esc_html( $f[1] )
SRC;
t( false !== strpos( $keys_src, $inline_src ) && ! empty( $cd['help_in_view'] ), 'the Context.dev row prints its help line in view (it says what is sent), while the other keys put theirs in a "?" tip' );

$css = (string) file_get_contents( dirname( INSIGHTWEB_DIR, 2 ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );
t( 1 === preg_match( '#body\.pw-ui \.insightweb-row__desc\.insightweb-row__help \{ display: block; -webkit-line-clamp: unset; overflow: visible; \}#', $css ), 'the help line is not clamped to two lines (it says what is sent, so a narrow screen must not cut it)' );

// No Icons block.
$rows = '';
foreach ( $GLOBALS['HOOKS']['insightweb_si_settings_rows'] ?? array() as $cb ) { ob_start(); $cb(); $rows .= ob_get_clean(); }
t( false === strpos( $rows, 'iw-icons' ) && false === strpos( $rows, 'Icons appear by themselves' ), 'icons.php adds no Icons row to Settings' );
$groups = insightweb_settings_groups();
t( array( 'Connections', 'Other keys' ) === $groups['connections'][1], 'Settings, Connections holds Connections and Other keys only' );
$all = array();
foreach ( $groups as $g ) { $all = array_merge( $all, $g[1] ); }
t( ! in_array( 'Icons', $all, true ), 'no Settings group lists an Icons section' );

// What stays.
t( function_exists( 'insightweb_icon_fetch' ) && function_exists( 'insightweb_icon_retry_button' ) && function_exists( 'insightweb_icon_problem' ) && function_exists( 'insightweb_contextdev_enabled' ), 'the logo fetching, the Retry on an integration row and the key switch are untouched' );
t( isset( $GLOBALS['HOOKS']['admin_post_insightweb_icons'] ), 'the Retry handler (admin_post_insightweb_icons) is still registered' );
$src = (string) file_get_contents( INSIGHTWEB_DIR . 'admin/sections/settings/icons.php' );
t( false !== strpos( $src, '/* ---------- Brandfetch is removed' ) && false !== strpos( $src, '/* ---------- Why a fetch failed' ), 'the Brandfetch clean-up block markers are intact' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
