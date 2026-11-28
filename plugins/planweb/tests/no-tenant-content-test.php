<?php
/**
 * Guard: PlanWeb names no tool, product, date or wording of one site. The Connected services list holds only what any site
 * has until a site adds its own through the filter planweb_services, and no string of includes/, src/ or readme.txt
 * (comments excluded) holds a site-only token.
 *
 * Usage: php plugins/planweb/tests/no-tenant-content-test.php
 *
 * @package planweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['F'] = array();
function apply_filters( $t, $v ) { foreach ( $GLOBALS['F'][ $t ] ?? array() as $cb ) { $v = $cb( $v ); } return $v; }
function add_filter( $t, $cb ) { $GLOBALS['F'][ $t ][] = $cb; }
function __( $s ) { return $s; }
$fails = 0;
function chk( $ok, $label ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n"; $fails += $ok ? 0 : 1; }

$dir  = dirname( __DIR__ );
$code = (string) file_get_contents( $dir . '/includes/planweb-rest.php' );
preg_match( '/function planweb_services\(\): array \{.*?\n\}\n/s', $code, $m );
eval( $m[0] ); // phpcs:ignore Squiz.PHP.Eval -- only this one function, to call it without WordPress.
$slugs = array_column( planweb_services(), 'slug' );
chk( array( 'fluentcrm', 'social-posts' ) === $slugs, 'no filter: only the services any site has (' . implode( ', ', $slugs ) . ')' );

// A fresh site: the feed writes times in the site's own zone, with no India default.
function wp_timezone_string() { return 'Europe/Paris'; }
require $dir . '/includes/feed-model.php';
chk( 'Europe/Paris' === planweb_feed_timezone() && ! defined( 'PLANWEB_FEED_TZ' ), 'no filter: the feed zone is the site zone, not a fixed one' );
$GLOBALS['F']['planweb_feed_timezone'] = array( fn( $v ) => 'Asia/Tokyo' );
chk( 'Asia/Tokyo' === planweb_feed_timezone(), 'the filter planweb_feed_timezone overrides it' );
$GLOBALS['F']['planweb_feed_timezone'] = array();

$site = dirname( $dir, 2 ) . '/sites/animalwrites/planweb/site.php';
$src  = (string) file_get_contents( $site );
preg_match( "/add_filter\(\s*'planweb_services',.*\n\);\n/s", $src, $f );
if ( $f ) {
	eval( $f[0] ); // phpcs:ignore Squiz.PHP.Eval -- the site layer's one filter.
}
$slugs = array_column( planweb_services(), 'slug' );
chk( array( 'fluentcrm', 'social-posts', 'meta-business-suite', 'buffer', 'metricool', 'postiz' ) === $slugs, 'site layer: its four tools return (' . implode( ', ', $slugs ) . ')' );

$bad = array();
$re  = '/Animal|Metricool|Postiz|Meta Business Suite|Buffer|\b\d{1,2} (?:Oct|Nov) 2026|Kolkata|\bIST\b|\+91|\x{20B9}|\bINR\b|\bIndia|en-IN|animalwrites|AWBI|FCRA/u';
$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	$p = str_replace( '\\', '/', (string) $file );
	if ( preg_match( '#/(node_modules|build|tests|languages|vendor)/#', $p ) ) {
		continue;
	}
	$rel = substr( $p, strlen( $dir ) + 1 );
	if ( preg_match( '/\.php$/', $p ) && 0 === strpos( $rel, 'includes/' ) ) {
		foreach ( token_get_all( (string) file_get_contents( $p ) ) as $t ) {
			if ( is_array( $t ) && in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) && preg_match( $re, $t[1], $mm ) ) {
				$bad[] = $rel . ':' . $t[2] . ' ' . $mm[0];
			}
		}
	} elseif ( preg_match( '/\.js$/', $p ) && 0 === strpos( $rel, 'src/' ) ) {
		$js = preg_replace( '#/\*.*?\*/|(?<![:"\'])//[^\n]*#s', '', (string) file_get_contents( $p ) );
		if ( preg_match( $re, $js, $mm ) ) {
			$bad[] = $rel . ' ' . $mm[0];
		}
	} elseif ( 'readme.txt' === $rel ) {
		foreach ( file( $p ) as $i => $l ) {
			if ( preg_match( '/Animal|Metricool|Postiz|Meta Business Suite|Kolkata|\bIST\b|\+91|\x{20B9}|\bINR\b|\bIndia|en-IN|animalwrites\.in/u', $l, $mm ) ) {
				$bad[] = $rel . ':' . ( $i + 1 ) . ' ' . $mm[0];
			}
		}
	}
}
chk( ! $bad, 'no site-only token in includes/, src/ or readme.txt strings' . ( $bad ? ': ' . implode( '; ', $bad ) : '' ) );
echo $fails ? "FAILED\n" : "all ok\n";
exit( $fails ? 1 : 0 );
