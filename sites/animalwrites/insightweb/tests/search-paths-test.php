<?php
/**
 * Guard: with the Animal Writes site layer loaded, InsightWeb's path and market filters give exactly what its code held before
 * they became filters (1.4.x). The "old" functions below are copies of that code (psi.php, crawlcheck.php, score.php,
 * compute.php); each is compared with the new function on the same inputs.
 *
 * Usage: php sites/animalwrites/insightweb/tests/search-paths-test.php
 *
 * @package animalwrites-site
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const DAY_IN_SECONDS = 86400;
$GLOBALS['F'] = array();
function add_filter( $t, $cb ) { $GLOBALS['F'][ $t ][] = $cb; }
function add_action() {}
function apply_filters( $t, $v ) { foreach ( $GLOBALS['F'][ $t ] ?? array() as $cb ) { $v = $cb( $v ); } return $v; }
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return $d; }
function get_locale() { return 'en_IN'; }
function wp_timezone_string() { return 'Asia/Kolkata'; }
function home_url( $p = '' ) { return 'https://animalwrites.in' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function add_query_arg( $a, $u ) { return $u . '?' . http_build_query( $a ); }
function admin_url( $p = '' ) { return 'https://animalwrites.in/wp-admin/' . $p; }
function wp_list_pluck( $a, $k ) { return array_map( fn( $o ) => $o[ $k ], $a ); }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function post_type_exists() { return true; }
function get_post_types() { return array(); }
function get_post_type_archive_link() { return false; }
function get_posts( $a ) {
	$t = $a['post_type'];
	if ( 'aw_campaign' === $t ) { return array( 11, 12 ); }
	return 'post' === $t ? array( 32, 31, 33 ) : array( 100 + strlen( $t ) );
}
function get_permalink( $id ) {
	$map = array( 11 => '/campaigns/a/', 12 => '/campaigns/b/', 31 => '/resources/a/', 32 => '/blog/b/', 33 => '/resources/c/' );
	return 'https://animalwrites.in' . ( $map[ $id ] ?? '/p' . $id . '/' );
}
function insightweb_si_path( $url ) { return (string) wp_parse_url( $url, PHP_URL_PATH ); }
function insightweb_si_object_path( $t, $id ) { return insightweb_si_path( get_permalink( $id ) ); }
function directoryweb_directory_url( $slug ) { return 'https://animalwrites.in/directory/' . $slug . '/'; }
function url_to_postid( $u ) { return array( 'https://animalwrites.in/library/x/' => 21, 'https://animalwrites.in/resources/guide/' => 22 )[ $u ] ?? 0; }
function get_post_meta( $id, $k ) { return 22 === $id && 'aw_rel_resource' === $k ? array( '21' ) : array(); }
define( 'INSIGHTWEB_SI_QUICK_MIN', 50 );
define( 'INSIGHTWEB_SI_HIGH_IMPR', 50 );
define( 'INSIGHTWEB_SI_HIGH_TRENDS', 20 );
define( 'INSIGHTWEB_SI_SLUG', 'insightweb' );

$plugin = dirname( __DIR__, 4 ) . '/plugins/insightweb';
require $plugin . '/includes/post-type-roles.php';
require $plugin . '/includes/search-insights/compute.php';
require $plugin . '/includes/search-insights/score.php';
require $plugin . '/includes/search-insights/psi.php';
require $plugin . '/includes/search-insights/crawlcheck.php';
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
load_fn( $plugin . '/includes/search-insights/rising.php', 'insightweb_si_rising_market' );
load_fn( $plugin . '/includes/search-insights/checklist.php', 'insightweb_si_bookmarklet' );

$fails = 0;
function chk( $ok, $label ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n"; $fails += $ok ? 0 : 1; }

// The roles the site layer's site.php feeds, then the path layer.
$site = (string) file_get_contents( dirname( __DIR__ ) . '/site.php' );
chk( false !== strpos( $site, "require_once __DIR__ . '/search-paths.php'" ), 'site.php loads search-paths.php' );
add_filter( 'insightweb_post_type_roles', fn() => array( 'news' => 'aw_news', 'library' => 'aw_legal', 'campaign' => 'aw_campaign', 'opportunity' => 'aw_opportunity', 'listing' => 'aw_listing' ) );
require dirname( __DIR__ ) . '/search-paths.php';

/* ---- the old code, as it was before the filters ---- */
function old_psi_pages() {
	$paths = array( '/', '/news/', '/directory/', '/library/', '/resources/', '/opportunities/', '/campaigns/', '/about/' );
	if ( function_exists( 'directoryweb_directory_url' ) ) {
		foreach ( array( 'kerala', 'pune' ) as $slug ) {
			$paths[] = insightweb_si_path( (string) directoryweb_directory_url( $slug ) );
		}
	}
	$camps = ! insightweb_type( 'campaign' ) ? array() : get_posts( array( 'post_type' => insightweb_type( 'campaign' ) ) );
	foreach ( $camps as $id ) {
		$paths[] = insightweb_si_object_path( 'post', (int) $id );
	}
	foreach ( insightweb_types_with( array( 'news', 'library', 'opportunity', 'listing' ), array( 'post' ) ) as $type ) {
		$ids = get_posts( array( 'post_type' => $type ) );
		if ( $ids ) {
			$paths[] = insightweb_si_object_path( 'post', (int) $ids[0] );
		}
	}
	return array_values( array_unique( array_filter( (array) apply_filters( 'insightweb_si_psi_pages', $paths ) ) ) );
}
function old_crawl_burst() {
	$pages = array( array( 'kind' => 'home', 'url' => home_url( '/' ) ) );
	$extra = array();
	$kinds = array( 'listing' => insightweb_type( 'listing' ), 'news' => insightweb_type( 'news' ), 'library' => insightweb_type( 'library' ), 'resource' => 'post', 'opportunity' => insightweb_type( 'opportunity' ) );
	foreach ( $kinds as $kind => $type ) {
		if ( '' === $type || ! post_type_exists( $type ) ) {
			continue;
		}
		$urls = array();
		foreach ( get_posts( array( 'post_type' => $type ) ) as $id ) {
			$url = (string) get_permalink( $id );
			if ( 'resource' === $kind && false === strpos( $url, '/resources/' ) ) {
				continue;
			}
			$urls[] = $url;
		}
		if ( $urls ) {
			$pages[] = array( 'kind' => $kind, 'url' => array_shift( $urls ) );
			$extra   = array_merge( $extra, array_slice( $urls, 0, 3 ) );
		}
	}
	foreach ( array( '/about/', '/contact/', '/directory/', '/library/', '/news/', '/campaigns/' ) as $path ) {
		$extra[] = home_url( $path );
	}
	return array_slice( array_values( array_unique( array_merge( wp_list_pluck( $pages, 'url' ), $extra ) ) ), 0, 20 );
}
function old_page_class( string $path, string $post_type ): string {
	$map = array();
	foreach ( array( 'library' => 'library', 'campaign' => 'campaign', 'news' => 'news', 'listing' => 'directory' ) as $role => $class ) {
		if ( '' !== insightweb_type( $role ) ) {
			$map[ insightweb_type( $role ) ] = $class;
		}
	}
	if ( isset( $map[ $post_type ] ) ) {
		return $map[ $post_type ];
	}
	$path = strtolower( $path );
	if ( false !== strpos( $path, '/resources/' ) || false !== strpos( $path, '/resource/' ) ) { return 'resource'; }
	if ( 0 === strpos( $path, '/news/' ) ) { return 'news'; }
	if ( 0 === strpos( $path, '/directory/' ) ) { return 'directory'; }
	if ( 0 === strpos( $path, '/library/' ) ) { return 'library'; }
	if ( 0 === strpos( $path, '/campaign' ) ) { return 'campaign'; }
	return 'other';
}
function old_same_subject( string $shown, array $owners ): bool {
	if ( 0 === strpos( $shown, '/library/' ) || 0 === strpos( $shown, '/legal-watch/' ) ) {
		return old_library_of_owner( (string) preg_replace( '#^/legal-watch/#', '/library/', $shown ), $owners );
	}
	if ( ! preg_match( '#^/directory/[^/]+/(?:[^/]+/)?([a-z0-9-]+)/$#', $shown, $m ) ) {
		return false;
	}
	foreach ( $owners as $o ) {
		if ( preg_match( '#^/(?:tag|category)/' . preg_quote( $m[1], '#' ) . '/$#', (string) $o ) ) {
			return true;
		}
	}
	return false;
}
function old_library_of_owner( string $shown, array $owners ): bool {
	$lib = (int) url_to_postid( home_url( $shown ) );
	if ( ! $lib ) {
		return false;
	}
	foreach ( $owners as $o ) {
		if ( 0 !== strpos( (string) $o, '/resources/' ) ) {
			continue;
		}
		$guide = (int) url_to_postid( home_url( (string) $o ) );
		if ( $guide && in_array( $lib, array_map( 'intval', (array) get_post_meta( $guide, 'aw_rel_resource' ) ), true ) ) {
			return true;
		}
	}
	return false;
}
function old_is_minor_path( string $path, array $archives ): bool {
	return 0 === strpos( $path, '/news/' ) || 0 === strpos( $path, '/tag/' ) || 0 === strpos( $path, '/category/' ) || isset( $archives[ untrailingslashit( $path ) ] );
}
/** insightweb_si_decide() as it was (the /news/ test written in). */
function old_decide( ?int $trends, int $impr, ?float $pos28, ?float $live, array $owners, bool $has_page, array $top, array $ctx = array() ): array {
	// Position: the live check, or Search Console when it has figures newer than the check (plan §7).
	$pos   = null !== $pos28 ? $pos28 : $live;
	$shown = (string) ( $top[0] ?? '' );
	$main  = (array) ( $ctx['main'] ?? $owners );
	// News items and archives share topic phrases by nature, so only other pages count as two owners. When only News
	// items or archives own it, Google showing another News item or archive is no conflict either.
	$conflict = count( $main ) > 1
		|| ( $owners && '' !== $shown && (int) ( $top[1] ?? 0 ) >= INSIGHTWEB_SI_QUICK_MIN && ! in_array( $shown, $owners, true ) && ( $main || empty( $ctx['shown_minor'] ) ) && ! insightweb_si_same_subject( $shown, $owners ) ); // the owner's own Directory type or Library item is no conflict
	$priority = insightweb_si_priority( $trends, $impr, $pos, $has_page );
	$status   = $conflict ? 'conflict' : ( $has_page ? 'has-page' : ( 'P2' === $priority ? 'gap' : '' ) );
	$label    = (string) ( $ctx['label'] ?? '' );
	$page     = $owners ? $owners[0] : $shown;
	$action   = '';
	// One action per keyword, the first that applies (plan §7).
	if ( $conflict ) {
		$action = 'fix-conflict';
	} elseif ( 'P2' === $priority ) {
		$action = insightweb_si_gap_action( $label ); // A content gap, with the page type that fits it.
	} elseif ( insightweb_si_quick_win( $pos, $impr ) ) {
		$action = $has_page ? 'guide-update' : 'add-secondary';
	} elseif ( $impr > 0 && '' !== $page && isset( $ctx['quality'][ $page ] ) ) {
		$action = 'page-quality'; // Searchers land on a page flagged by Clarity or PageSpeed.
	} elseif ( ! $has_page && $impr >= INSIGHTWEB_SI_QUICK_MIN && insightweb_si_is_question( $label ) ) {
		$action = 'faq-answer';
	} elseif ( ! $has_page && $impr >= INSIGHTWEB_SI_QUICK_MIN && insightweb_si_is_news( $label ) ) {
		$action = 'news-explainer';
	} elseif ( $impr >= INSIGHTWEB_SI_QUICK_MIN && 'en' === ( $ctx['lang'] ?? 'en' ) && empty( $ctx['sourcing'] ) && 0 === strpos( $shown, '/news/' ) && insightweb_si_is_news( $label ) ) {
		$action = 'sourcing'; // Our news items already show for it: more of them would help. Never for Hindi or Hinglish.
	}
	return compact( 'priority', 'status', 'action', 'conflict', 'pos', 'owners', 'shown' );
}

/* ---- comparisons ---- */
chk( old_psi_pages() === insightweb_si_psi_pages(), 'PageSpeed sample is identical (' . count( insightweb_si_psi_pages() ) . ' pages)' );
chk( array( '/', '/news/', '/directory/', '/library/', '/resources/', '/opportunities/', '/campaigns/', '/about/', '/directory/kerala/', '/directory/pune/' ) === array_slice( insightweb_si_psi_pages(), 0, 10 ), 'PageSpeed fixed pages and places, in the old order' );
chk( old_crawl_burst() === insightweb_si_crawl_pages()['burst'], 'crawl burst is identical (' . count( insightweb_si_crawl_pages()['burst'] ) . ' URLs)' );

$types = array( '', 'page', 'post', 'aw_legal', 'aw_news', 'aw_campaign', 'aw_listing', 'aw_opportunity', 'other' );
$paths = array( '/', '/x/', '/resources/y/', '/Resources/Y/', '/a/resource/b/', '/news/z/', '/news', '/directory/a/', '/library/q/', '/legal-watch/q/', '/campaign', '/campaigns/a/', '/campaign-x/', '/tag/x/' );
$ok    = true;
foreach ( $types as $t ) {
	foreach ( $paths as $p ) {
		$ok = $ok && old_page_class( $p, $t ) === insightweb_si_page_class( $p, $t );
	}
}
chk( $ok, 'page class is identical over ' . count( $types ) * count( $paths ) . ' path and type pairs' );

$shown_list = array( '/library/x/', '/library/other/', '/legal-watch/x/', '/directory/maharashtra/mumbai/animal-ambulance/', '/directory/kerala/dog-shelter/', '/directory/x/', '/news/a/', '/', '/resources/guide/' );
$owner_list = array( array( '/tag/animal-ambulance/' ), array( '/resources/guide/' ), array( '/category/dog-shelter/' ), array( '/tag/dog-shelter/', '/resources/guide/' ), array() );
$ok = true;
foreach ( $shown_list as $s ) {
	foreach ( $owner_list as $o ) {
		$ok = $ok && old_same_subject( $s, $o ) === insightweb_si_same_subject( $s, $o );
	}
}
chk( $ok, 'same-subject check is identical over ' . count( $shown_list ) * count( $owner_list ) . ' pairs' );
chk( insightweb_si_same_subject( '/legal-watch/x/', array( '/resources/guide/' ) ) && insightweb_si_same_subject( '/directory/m/n/animal-ambulance/', array( '/tag/animal-ambulance/' ) ), 'same-subject: the old Library address and a Directory type page match' );

$ok = true;
foreach ( array_merge( $paths, array( '/category/x/', '/news/', '/zzz/' ) ) as $p ) {
	foreach ( array( array(), array( '/zzz' => true ) ) as $arch ) {
		$ok = $ok && old_is_minor_path( $p, $arch ) === insightweb_si_is_minor_path( $p, $arch );
	}
}
chk( $ok, 'minor-path check is identical' );

$ok = true;
$n  = 0;
foreach ( array( '/news/a/', '/library/a/', '/', '' ) as $shown ) {
	foreach ( array( 10, 60 ) as $impr ) {
		foreach ( array( array( 'label' => 'dog attack', 'lang' => 'en' ), array( 'label' => 'dog attack', 'lang' => 'hi' ), array( 'label' => 'dog attack', 'lang' => 'en', 'sourcing' => true ), array( 'label' => 'rabies', 'lang' => 'en' ), array( 'label' => 'dog attack', 'lang' => 'en', 'shown_minor' => true ) ) as $ctx ) {
			foreach ( array( array( '/p/' ), array( '/news/a/' ), array() ) as $owners ) {
				foreach ( array( 'has' => true, 'no' => false ) as $has ) {
					$args = array( null, $impr, 30.0, null, $owners, $has, array( $shown, 100 ), $ctx );
					$ok   = $ok && old_decide( ...$args ) === insightweb_si_decide( ...$args );
					++$n;
				}
			}
		}
	}
}
$sourcing = insightweb_si_decide( null, 60, 30.0, null, array( '/news/a/' ), true, array( '/news/a/', 100 ), array( 'label' => 'dog attack', 'lang' => 'en' ) );
chk( $ok && 'sourcing' === $sourcing['action'], 'insightweb_si_decide() is identical over ' . $n . ' cases, and a /news/ page still gives the Sourcing action' );

// The Rising market and the live check.
$m = insightweb_si_rising_market();
chk( array( 'country' => 'IN', 'language' => 'en', 'hl' => 'en-IN', 'ceid' => 'IN:en', 'timezone' => 'Asia/Kolkata' ) === $m, 'Rising market is India: IN, en, en-IN, IN:en, Asia/Kolkata' );
$js = insightweb_si_bookmarklet( 'tok' );
chk( false !== strpos( rawurldecode( $js ), '"/search?q="+encodeURIComponent(s)+"&gl=in&hl=en&num=20&pws=0"' ), 'the live-check bookmarklet still asks Google for gl=in&hl=en' );

// Wording the plugin now keeps generic returns with the layer, exactly as it was.
chk( in_array( 'rabies', array_merge( array( 'news', 'species', 'series', 'scabies', 'diabetes', 'herpes', 'mumps', 'measles', 'always', 'perhaps', 'whereas', 'christmas' ), apply_filters( 'insightweb_si_not_plural_words', array() ) ), true ), 'rabies is still a word that is not folded to "rabie"' );
chk( array( 'rabies' ) === apply_filters( 'insightweb_si_who_words', array() ), 'the WHO check still knows "rabies"' );
chk( "stray dog bite, +140%\nstray dog bite, https://x.com/…" === apply_filters( 'insightweb_si_paste_placeholder', 'x' ), 'the paste box placeholder is the old one' );
chk( array( 'https://www.google.com', 'https://www.google.co.in' ) === apply_filters( 'insightweb_si_live_origins', array( 'https://www.google.com' ) ), 'the live check still opens google.co.in' );
chk( 'Directory PIN code' === apply_filters( 'insightweb_si_search_places', array( 'dir-pin' => 'Directory postal code' ) )['dir-pin'], 'the search table says Directory PIN code' );
chk( 'data.gov.in / IDSP figures (paste: state, measure, value, as of, source URL)' === apply_filters( 'insightweb_si_import_kinds', array( 'gov' => 'Official figures' ) )['gov'], 'the gov import is labelled data.gov.in / IDSP again' );

echo $fails ? "FAILED\n" : "all ok\n";
exit( $fails ? 1 : 0 );
