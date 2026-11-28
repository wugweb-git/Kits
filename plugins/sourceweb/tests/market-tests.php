<?php
/**
 * Neutral-default checks for the market, run by tests/run.php (it needs run.php's helpers and stubs): with no site layer,
 * SourceWeb derives its country, language, time zone and label from the site, adds nothing for any publisher or country,
 * and the plugin's own strings name no country, zone or publisher (comments excluded).
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

/**
 * Loads one function out of a plugin file (the file itself needs WordPress).
 *
 * @param string $file Path.
 * @param string $name Function name.
 */
function sw_load_fn( $file, $name ) {
	if ( function_exists( $name ) ) {
		return;
	}
	$tokens = token_get_all( (string) file_get_contents( $file ) );
	$n      = count( $tokens );
	for ( $i = 0; $i < $n; $i++ ) {
		if ( is_array( $tokens[ $i ] ) && T_FUNCTION === $tokens[ $i ][0] ) {
			$j = $i + 1;
			while ( is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
				++$j;
			}
			if ( is_array( $tokens[ $j ] ) && T_STRING === $tokens[ $j ][0] && $name === $tokens[ $j ][1] ) {
				$code  = '';
				$depth = 0;
				$seen  = false;
				for ( $k = $i; $k < $n; $k++ ) {
					$t     = $tokens[ $k ];
					$code .= is_array( $t ) ? $t[1] : $t;
					if ( '{' === $t || ( is_array( $t ) && in_array( $t[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
						++$depth;
						$seen = true;
					} elseif ( '}' === $t ) {
						--$depth;
					}
					if ( $seen && 0 === $depth ) {
						break;
					}
				}
				eval( $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test only: the function's own source.
				return;
			}
		}
	}
	throw new RuntimeException( "function $name not found in $file" );
}

$sw_dir = dirname( __DIR__ );
foreach ( array(
	array( 'includes/sources/sourcing-lists.php', 'sourceweb_gnews_url' ),
	array( 'includes/workers/workers.php', 'sourceweb_workers_cron_field' ),
	array( 'includes/workers/workers.php', 'sourceweb_workers_schedule' ),
	array( 'includes/enhance/news-titles.php', 'sourceweb_news_title_tail' ),
	array( 'includes/rules/auto-review.php', 'sourceweb_title_words' ),
	array( 'includes/keywords/keywords-model.php', 'sourceweb_kw_search_query' ),
	array( 'includes/enhance/issuers.php', 'sourceweb_issuers' ),
) as $sw_fn ) {
	sw_load_fn( $sw_dir . '/' . $sw_fn[0], $sw_fn[1] );
}
if ( ! function_exists( 'get_option' ) ) {
	/**
	 * Stub: no stored options.
	 *
	 * @param string $k Name.
	 * @param mixed  $d Default.
	 */
	function get_option( $k, $d = false ) {
		return $d;
	}
}

$GLOBALS['sw_test_neutral'] = true; // the plugin alone, as on any new install

// Defaults from the locale: language and country, or the US when the locale names none.
$GLOBALS['sw_test_locale'] = 'en_GB';
$GLOBALS['sw_test_tz']     = 'Europe/London';
$m                         = sourceweb_market();
aw_t( 'GB' === $m['country'] && 'en' === $m['language'] && 'en-GB' === $m['hl'] && 'GB:en' === $m['ceid'], 'market: en_GB gives GB, en, en-GB, GB:en' );
aw_t( 'Europe/London' === $m['timezone'] && 'site time' === $m['tz_label'] && '' === $m['query_term'] && array() === $m['places'], 'market: the site time zone, the label "site time", no query term, no places' );
$GLOBALS['sw_test_locale'] = 'de';
$m                         = sourceweb_market();
aw_t( 'US' === $m['country'] && 'de' === $m['language'] && 'de-US' === $m['hl'] && 'US:de' === $m['ceid'], 'market: a locale with no country gives US' );
$GLOBALS['sw_test_locale'] = 'en_US';
$GLOBALS['sw_test_tz']     = '';
aw_t( 'UTC' === sourceweb_market()['timezone'], 'market: no site zone gives UTC' );

// The Google News URL follows the market.
$GLOBALS['sw_test_locale'] = 'en_GB';
aw_t( 'https://news.google.com/rss/search?q=dog%20bites&hl=en-GB&gl=GB&ceid=GB:en' === sourceweb_gnews_url( ' dog bites ' ), 'the Google News URL is the site\'s own edition (en_GB)' );
$GLOBALS['sw_test_locale'] = 'en';
aw_t( 'https://news.google.com/rss/search?q=a&hl=en-US&gl=US&ceid=US:en' === sourceweb_gnews_url( 'a' ), 'the Google News URL with no country in the locale is the US edition' );

// The schedule label and offset follow the site zone.
$GLOBALS['sw_test_tz'] = 'Asia/Kathmandu';
aw_t( 345 === sourceweb_market_offset_minutes(), 'offset: a +05:45 zone is 345 minutes' );
$GLOBALS['sw_test_tz'] = 'America/Sao_Paulo';
aw_t( sourceweb_market_offset_minutes() < 0, 'offset: a zone west of UTC is negative' );
$reg = array( 'file' => 'x.yml', 'crons' => array( '30 6 * * *' ), 'interval_min' => 1440 );
$GLOBALS['sw_test_tz'] = 'UTC';
aw_t( 'Daily 06:30 site time' === sourceweb_workers_schedule( $reg ), 'schedule: UTC, labelled "site time"' );
$GLOBALS['sw_test_tz'] = 'Asia/Kathmandu';
aw_t( 'Daily 12:15 site time' === sourceweb_workers_schedule( $reg ), 'schedule: the offset of the site zone, labelled "site time"' );
$GLOBALS['sw_test_tz'] = 'Etc/GMT+8'; // 8 hours west
aw_t( 'Daily 22:30 site time' === sourceweb_workers_schedule( $reg ), 'schedule: a negative offset wraps to the evening before' );
$GLOBALS['sw_test_tz'] = 'Europe/London';
aw_t( 0 === sourceweb_market_noon( 'nonsense' ), 'noon: a bad date gives 0' );
aw_t( '2026-01-15 12:00' === gmdate( 'Y-m-d H:i', sourceweb_market_noon( '2026-01-15' ) ), 'noon: noon on the source date in the site zone (London in January is UTC)' );

// Nothing is added for any country, publisher or place.
aw_t( '"dog bites"' === sourceweb_kw_search_query( 'dog bites' ), 'keyword search query is the quoted keyword and nothing else' );
$tail = sourceweb_news_title_tail( 'Council votes on new shelter funding - Delhi news' );
aw_t( 'Council votes on new shelter funding - Delhi news' === $tail, 'news titles: a place tail is stripped only where the site named the place' );
aw_t( 'Council votes on new shelter funding' === sourceweb_news_title_tail( 'Council votes on new shelter funding - World news' ), 'news titles: the generic "World news" tail is stripped' );
aw_t( array( 'india', 'dogs' ) === array_values( sourceweb_title_words( 'India dogs' ) ), 'title words: no country is a stop word' );
aw_t( array() === sourceweb_release_hosts() && null === sourceweb_release_host_of( 'https://example.org/a?id=12345' ) && '' === sourceweb_src_release_id( 'https://example.org/a?id=12345' ) && '' === sourceweb_release_kind( 'any' ), 'release hosts: none by default' );
$pat = sourceweb_document_host_patterns();
aw_t( '' === $pat['hostable'] && '' === $pat['mirror'] && ! sourceweb_document_host_match( $pat['mirror'], 'example.gov' ), 'document hosts: none by default' );
aw_t( 'in_market' === sourceweb_relevance_market_key(), 'relevance: the market verdict key is in_market by default' );
aw_t( array() === sourceweb_site_words( 'sourceweb_title_stop_words' ) && array() === sourceweb_src_relay_map(), 'word lists and the relay map are empty by default' );
$iss = sourceweb_issuers();
aw_t( ! isset( $iss['gazette'] ) && ! isset( $iss['pib'] ), 'issuers: no country\'s gazette or press office by default' );

// With a site's own market the same functions follow it (the shape of the filter).
$GLOBALS['sw_test_neutral'] = false;
$GLOBALS['sw_test_hooks']['sourceweb_market'][] = static fn( $set ) => array( 'country' => 'fr', 'language' => 'fr', 'hl' => 'fr-FR', 'ceid' => 'FR:fr', 'timezone' => 'Europe/Paris', 'tz_label' => 'Paris time', 'query_term' => 'France' );
$m = sourceweb_market();
aw_t( 'FR' === $m['country'] && 'Paris time' === $m['tz_label'] && 'France' === $m['query_term'] && 'fr-FR' === $m['hl'], 'market: the filter sets the country (upper-cased), the label and the query term' );
aw_t( '"x" France' === sourceweb_kw_search_query( 'x' ), 'keyword search: the market\'s query term follows the keyword' );
array_pop( $GLOBALS['sw_test_hooks']['sourceweb_market'] );
$GLOBALS['sw_test_neutral'] = true;

// The plugin's own strings (comments excluded) name no country, zone or publisher. Held on purpose, with the reason:
// workers-registry.php is an exact copy of the workers repository's docs/workers.json (its test compares them), so its
// two Animal Writes lines wait for that repository (PENDING.md).
$sw_tokens = '/\bIndia\b|\bIndian\b|\bIST\b|\+05:30|Asia\/Kolkata|\ben-IN\b|hl=en|gl=in|ceid=IN|\.gov\.in|\.nic\.in|\.co\.in|yahoo\.in|\bpib\b|\bPIB\b|Kolkata|Mumbai|Delhi|Bengaluru|peopleforanimals|postalpincode|rediffmail|egazette|indiacode|Akashvani|\bIN:|india/i';
$sw_held   = array( 'includes/workers/workers-registry.php' );
$sw_files  = array( dirname( __DIR__ ) . '/sourceweb.php', dirname( __DIR__ ) . '/uninstall.php' );
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	if ( preg_match( '/\.php$/', (string) $f ) ) {
		$sw_files[] = (string) $f;
	}
}
$sw_hits = array();
foreach ( $sw_files as $f ) {
	$rel = substr( $f, strlen( dirname( __DIR__ ) ) + 1 );
	if ( in_array( $rel, $sw_held, true ) ) {
		continue;
	}
	foreach ( token_get_all( (string) file_get_contents( $f ) ) as $t ) {
		if ( ! is_array( $t ) ) {
			continue;
		}
		if ( in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) && preg_match( $sw_tokens, $t[1], $mm ) ) {
			$sw_hits[] = $rel . ':' . $t[2] . ' ' . $mm[0];
		} elseif ( T_LNUMBER === $t[0] && '330' === $t[1] ) {
			$sw_hits[] = $rel . ':' . $t[2] . ' 330';
		} elseif ( T_CONSTANT_ENCAPSED_STRING === $t[0] && preg_match( '/^[\'"]IN[\'"]$/', $t[1] ) ) {
			$sw_hits[] = $rel . ':' . $t[2] . ' IN';
		}
	}
}
aw_t( array() === $sw_hits, 'no code string in the plugin names a country, zone or publisher: ' . implode( '; ', $sw_hits ) );
// The same for the admin screens' source (the built file is checked for the two schedule labels it had).
$sw_js = (string) file_get_contents( dirname( __DIR__ ) . '/src/index.js' ) . (string) file_get_contents( dirname( __DIR__ ) . '/build/index.js' );
aw_t( ! preg_match( '/Schedule \(IST\)|06:00 IST/', $sw_js ), 'the admin screens do not label the schedule IST' );
$GLOBALS['sw_test_neutral'] = false;
unset( $GLOBALS['sw_test_locale'], $GLOBALS['sw_test_tz'] );
