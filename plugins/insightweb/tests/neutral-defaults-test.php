<?php
/**
 * Guard: InsightWeb's path, place and market lists are neutral on a fresh site. With no filters registered, nothing names one
 * site's addresses: the PageSpeed and crawl samples come from the site itself (home, blog page, public archives), the path
 * classes and News paths are empty, the Library link is off, and the Rising market follows the WordPress locale.
 *
 * Usage: php plugins/insightweb/tests/neutral-defaults-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const DAY_IN_SECONDS = 86400;
$GLOBALS['F']    = array();
$GLOBALS['S']    = array( 'page_for_posts' => 0, 'locale' => 'en_US', 'tz' => 'UTC', 'types' => array(), 'blog' => '' );
function add_filter( $t, $cb ) { $GLOBALS['F'][ $t ][] = $cb; }
function add_action() {}
function apply_filters( $t, $v ) { foreach ( $GLOBALS['F'][ $t ] ?? array() as $cb ) { $v = $cb( $v ); } return $v; }
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return 'page_for_posts' === $k ? $GLOBALS['S']['page_for_posts'] : $d; }
function get_locale() { return $GLOBALS['S']['locale']; }
function wp_timezone_string() { return $GLOBALS['S']['tz']; }
function home_url( $p = '' ) { return 'https://site.example' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_permalink( $id ) { return 7 === (int) $id ? 'https://site.example' . $GLOBALS['S']['blog'] : 'https://site.example/hello/'; }
function get_post_types() { return array_keys( $GLOBALS['S']['types'] ); }
function get_post_type_archive_link( $t ) { return $GLOBALS['S']['types'][ $t ] ?? false; }
function get_posts( $a ) { return 'post' === ( $a['post_type'] ?? '' ) ? array( 5 ) : array(); }
function post_type_exists( $t ) { return 'post' === $t; }
function url_to_postid() { return 0; }
function get_post_meta() { return array(); }
function wp_list_pluck( $a, $k ) { return array_map( fn( $o ) => $o[ $k ], $a ); }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function insightweb_si_path( $url ) { return (string) wp_parse_url( $url, PHP_URL_PATH ); }
function insightweb_si_object_path( $t, $id ) { return insightweb_si_path( get_permalink( $id ) ); }
define( 'INSIGHTWEB_SI_QUICK_MIN', 50 );
define( 'INSIGHTWEB_SI_HIGH_IMPR', 50 );
define( 'INSIGHTWEB_SI_HIGH_TRENDS', 20 );

$dir = dirname( __DIR__ );
require $dir . '/includes/post-type-roles.php';
require $dir . '/includes/search-insights/compute.php';
require $dir . '/includes/search-insights/score.php';
require $dir . '/includes/search-insights/psi.php';
require $dir . '/includes/search-insights/crawlcheck.php';

/** Load one function out of a file that cannot be required whole here. */
function load_fn( string $file, string $name ) {
	$src = (string) file_get_contents( $file );
	$i   = strpos( $src, 'function ' . $name . '(' );
	$j   = strpos( $src, '{', $i );
	for ( $d = 0, $k = $j; $k < strlen( $src ); $k++ ) {
		$d += '{' === $src[ $k ] ? 1 : ( '}' === $src[ $k ] ? -1 : 0 );
		if ( 0 === $d ) { break; }
	}
	eval( substr( $src, $i, $k - $i + 1 ) );
}
load_fn( $dir . '/includes/search-insights/rising.php', 'insightweb_si_rising_market' );

$fails = 0;
function chk( $ok, $label ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n"; $fails += $ok ? 0 : 1; }

// A fresh site: no blog page, no public custom type.
chk( array() === insightweb_site_hub_paths(), 'fresh site: no hub paths' );
chk( array( '/', '/hello/' ) === insightweb_si_psi_pages(), 'fresh site: the PageSpeed sample is the home page and the newest post' );
$c = insightweb_si_crawl_pages();
chk( array( 'https://site.example/', 'https://site.example/hello/' ) === $c['burst'], 'fresh site: the crawl sample is the home page and posts, no named hub' );
chk( array() === insightweb_si_news_paths(), 'fresh site: no News paths' );
chk( ! insightweb_path_in( '/news/x/', insightweb_si_news_paths() ), 'fresh site: /news/ is not a News path' );
chk( ! insightweb_si_is_minor_path( '/news/x/', array() ) && insightweb_si_is_minor_path( '/tag/x/', array() ), 'fresh site: /news/ is not minor; WordPress tag base still is' );
foreach ( array( '/resources/a/', '/news/a/', '/directory/a/', '/library/a/', '/campaigns/a/' ) as $p ) {
	chk( 'other' === insightweb_si_page_class( $p, 'page' ), 'fresh site: ' . $p . ' is not given a class by its path' );
}
chk( array( 'library' => array(), 'library_old' => array(), 'listing' => array() ) === insightweb_si_subject_paths(), 'fresh site: no subject paths' );
chk( ! insightweb_si_same_subject( '/library/x/', array( '/resources/y/' ) ) && ! insightweb_si_same_subject( '/directory/a/b/dog/', array( '/tag/dog/' ) ), 'fresh site: no shown page is the owner\'s own subject' );
chk( ! insightweb_si_library_of_owner( '/library/x/', array( '/resources/y/' ) ), 'fresh site: no Library link' );
$d = insightweb_si_decide( null, 100, 30.0, null, array( '/p/' ), true, array( '/news/a/', 100 ), array( 'label' => 'dog attack', 'lang' => 'en' ) );
chk( 'sourcing' !== $d['action'], 'fresh site: no Sourcing action from a /news/ page' );

// Rising market: the site language.
$m = insightweb_si_rising_market();
chk( 'US' === $m['country'] && 'en' === $m['language'] && 'en-US' === $m['hl'] && 'US:en' === $m['ceid'] && 'UTC' === $m['timezone'], 'en_US: US, en, en-US, US:en, the site time zone' );
$GLOBALS['S']['locale'] = 'en_GB';
$GLOBALS['S']['tz']     = 'Europe/London';
$m = insightweb_si_rising_market();
chk( 'GB' === $m['country'] && 'en-GB' === $m['hl'] && 'GB:en' === $m['ceid'] && 'Europe/London' === $m['timezone'], 'en_GB: GB, en-GB, GB:en, Europe/London' );
$GLOBALS['S']['locale'] = 'de_DE';
chk( 'DE' === insightweb_si_rising_market()['country'] && 'de' === insightweb_si_rising_market()['language'], 'de_DE: DE and de' );
$GLOBALS['S']['locale'] = 'fr';
chk( 'US' === insightweb_si_rising_market()['country'] && 'fr' === insightweb_si_rising_market()['language'], 'a locale with no country: US, language kept' );
add_filter( 'insightweb_si_rising_market', fn() => array( 'country' => 'nz', 'hl' => 'en-NZ' ) );
$m = insightweb_si_rising_market();
chk( 'NZ' === $m['country'] && 'en-NZ' === $m['hl'] && 'fr' === $m['language'], 'a partial filter answer keeps the default for the rest' );
$GLOBALS['F'] = array();
$GLOBALS['S']['locale'] = 'en_US';

// A site with a blog page and a public type with an archive: its hubs come from the site.
$GLOBALS['S']['page_for_posts'] = 7;
$GLOBALS['S']['blog']           = '/journal/';
$GLOBALS['S']['types']          = array( 'event' => 'https://site.example/events/', 'plain' => false );
chk( array( '/journal/', '/events/' ) === insightweb_site_hub_paths(), 'a site with a blog page and an archive: both are hubs' );
chk( array( '/', '/journal/', '/events/', '/hello/' ) === insightweb_si_psi_pages(), 'PageSpeed sample: home, hubs, newest post' );
chk( array( 'https://site.example/journal/', 'https://site.example/events/' ) === array_slice( insightweb_si_crawl_pages()['burst'], -2 ), 'crawl burst ends with the site\'s hubs' );
$GLOBALS['S']['types'] = array( 'event' => 'https://site.example/?post_type=event' );
chk( array( '/journal/' ) === insightweb_site_hub_paths(), 'plain permalinks give no archive path' );

// Filters change them.
add_filter( 'insightweb_si_psi_fixed_paths', fn() => array( '/', '/shop/' ) );
add_filter( 'insightweb_si_crawl_paths', fn() => array( '/shop/' ) );
add_filter( 'insightweb_si_news_paths', fn() => array( '/press/' ) );
add_filter( 'insightweb_si_page_class_paths', fn() => array( 'news' => array( '/press/' ), 'resource' => array( '*/guides/' ) ) );
chk( array( '/', '/shop/', '/hello/' ) === insightweb_si_psi_pages(), 'filter: the PageSpeed fixed paths' );
chk( 'https://site.example/shop/' === insightweb_si_crawl_pages()['burst'][ count( insightweb_si_crawl_pages()['burst'] ) - 1 ], 'filter: the crawl paths' );
chk( insightweb_si_is_minor_path( '/press/a/', array() ) && 'news' === insightweb_si_page_class( '/press/a/', '' ) && 'resource' === insightweb_si_page_class( '/x/guides/a/', '' ), 'filter: News path and path classes' );
echo $fails ? "FAILED\n" : "all ok\n";
exit( $fails ? 1 : 0 );
