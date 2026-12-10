<?php
/**
 * The Animal Writes site layer's market (includes/market.php) against what SourceWeb 0.4.1 built in: with the layer loaded,
 * the plugin's neutral functions must give exactly the old output for India (the Google News edition, the IST schedule, noon
 * on the source date, the keyword query, the news-title tails, the stop words, the press-release and document hosts, the
 * issuers). The "old" code below is the 0.4.1 source, copied.
 *
 * Usage: php sites/animalwrites/sourceweb/tests/market-test.php
 *
 * @package animalwrites-sourceweb
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
$fails = 0;
$count = 0;

/**
 * One check.
 *
 * @param mixed  $ok   Truthy when it passes.
 * @param string $what What is checked.
 */
function aw_t( $ok, $what ) {
	global $fails, $count;
	++$count;
	if ( ! $ok ) {
		++$fails;
		fwrite( STDERR, "FAIL: $what\n" );
	}
}

$GLOBALS['hooks'] = array();
/**
 * Stub add_filter.
 *
 * @param string   $tag Hook.
 * @param callable $cb  Callback.
 */
function add_filter( $tag, $cb ) {
	$GLOBALS['hooks'][ $tag ][] = $cb;
}
/**
 * Stub apply_filters.
 *
 * @param string $tag   Hook.
 * @param mixed  $value Value.
 */
function apply_filters( $tag, $value = null ) {
	foreach ( $GLOBALS['hooks'][ $tag ] ?? array() as $cb ) {
		$value = $cb( $value );
	}
	return $value;
}
/** Stub: the site's locale and zone are NOT India's here (the layer must not depend on them). */
function get_locale() {
	return 'en_US';
}
/** Stub: the zone. */
function wp_timezone_string() {
	return 'UTC';
}
/**
 * Stub: no stored options.
 *
 * @param string $k Name.
 * @param mixed  $d Default.
 */
function get_option( $k, $d = false ) {
	return $d;
}
/**
 * Stub for WordPress's tag stripper.
 *
 * @param string $s Text.
 */
function wp_strip_all_tags( $s ) {
	return trim( strip_tags( (string) $s ) );
}

$plugin = dirname( __DIR__, 4 ) . '/plugins/sourceweb';
require $plugin . '/includes/sources/market.php';
require dirname( __DIR__ ) . '/includes/market.php';

/**
 * Loads one function out of a plugin file.
 *
 * @param string $file Path.
 * @param string $name Function name.
 */
function load_fn( $file, $name ) {
	$tokens = token_get_all( (string) file_get_contents( $file ) );
	$n      = count( $tokens );
	for ( $i = 0; $i < $n; $i++ ) {
		if ( is_array( $tokens[ $i ] ) && T_FUNCTION === $tokens[ $i ][0] ) {
			$j = $i + 1;
			while ( is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
				++$j;
			}
			if ( is_array( $tokens[ $j ] ) && $name === $tokens[ $j ][1] ) {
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
				eval( $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test only.
				return;
			}
		}
	}
	throw new RuntimeException( "$name not found" );
}
foreach ( array(
	array( '/includes/sources/sourcing-lists.php', 'sourceweb_gnews_url' ),
	array( '/includes/workers/workers.php', 'sourceweb_workers_cron_field' ),
	array( '/includes/workers/workers.php', 'sourceweb_workers_schedule' ),
	array( '/includes/enhance/news-titles.php', 'sourceweb_news_title_tail' ),
	array( '/includes/rules/auto-review.php', 'sourceweb_title_words' ),
	array( '/includes/keywords/keywords-model.php', 'sourceweb_kw_search_query' ),
	array( '/includes/enhance/issuers.php', 'sourceweb_issuers' ),
) as $f ) {
	load_fn( $plugin . $f[0], $f[1] );
}
// The pure models load as they are (sources-model needs the market file, loaded above).
require $plugin . '/includes/sources/sources-model.php';
require $plugin . '/includes/rules/autoresolve-model.php';

// ---- the 0.4.1 code, copied ----
$old_gnews = static fn( $query ) => 'https://news.google.com/rss/search?q=' . rawurlencode( trim( $query ) ) . '&hl=en-IN&gl=IN&ceid=IN:en';
$old_sched = static function ( array $w ) {
	if ( ! empty( $w['after'] ) ) {
		return 'After "' . $w['after'] . '"' . ( 'tests.yml' === $w['file'] ? ' and every push' : '' );
	}
	if ( empty( $w['crons'] ) ) {
		return 'By hand';
	}
	$ist  = 330;
	$days = array();
	$mins = array();
	foreach ( $w['crons'] as $cron ) {
		list( $m, $h, $dom, , $dow ) = preg_split( '/\s+/', trim( $cron ) );
		foreach ( sourceweb_workers_cron_field( $h, 0, 23 ) as $hh ) {
			foreach ( sourceweb_workers_cron_field( $m, 0, 59 ) as $mm ) {
				$mins[] = ( $hh * 60 + $mm + $ist ) % 1440;
			}
		}
		$days[] = '*' !== $dow ? 'dow:' . $dow : ( '*' !== $dom ? 'dom:' . $dom : '' );
	}
	sort( $mins );
	if ( count( $mins ) > 8 ) {
		$n = (int) $w['interval_min'];
		return 'Every ' . ( 60 === $n ? 'hour' : ( $n > 60 && 0 === $n % 60 ? ( $n / 60 ) . ' h' : $n . ' min' ) );
	}
	$times = implode( ', ', array_map( fn( $x ) => sprintf( '%02d:%02d', intdiv( $x, 60 ), $x % 60 ), $mins ) ) . ' IST';
	$day   = (string) reset( $days );
	if ( 0 === strpos( $day, 'dow:' ) ) {
		$names = array( 'Sundays', 'Mondays', 'Tuesdays', 'Wednesdays', 'Thursdays', 'Fridays', 'Saturdays' );
		return implode( ', ', array_map( fn( $d ) => $names[ $d % 7 ], sourceweb_workers_cron_field( substr( $day, 4 ), 0, 7 ) ) ) . ' ' . $times;
	}
	if ( 0 === strpos( $day, 'dom:' ) ) {
		return 'Day ' . substr( $day, 4 ) . ' of the month, ' . $times;
	}
	return ( 1 === count( $mins ) ? 'Daily ' : '' ) . $times;
};
$old_tail = static function ( $title, $publisher = '' ) {
	$t   = trim( (string) $title );
	$key = static fn( $s ) => preg_replace( '/[^a-z0-9]/', '', preg_replace( '/^the(?=.{4})/', '', strtolower( (string) $s ) ) );
	$pub = $key( $publisher );
	do {
		$before = $t;
		$t      = rtrim( preg_replace( '/\s+[|\-\x{2013}\x{2014}]\s+(?:(?:India|World|City|Mumbai|Delhi|Bengaluru|Kolkata|Chennai|Hyderabad|Pune|Lucknow|Latest|Breaking|Akashvani)\s+news|news|watch|videos?|trending|blogs?|photos?|scc times)\s*$/iu', '', $t ) );
		if ( strlen( $pub ) >= 4 && preg_match( '/^(.{20,}?)\s+([|\-\x{2013}\x{2014}])\s+([^|\-\x{2013}\x{2014}]+)$/u', $t, $m ) ) {
			$tail = $key( $m[3] );
			if ( $tail === $pub || ( '|' === $m[2] && 0 === strpos( $tail, $pub ) ) ) {
				$t = rtrim( $m[1] );
			}
		}
	} while ( $t !== $before );
	return '' !== $t ? $t : trim( (string) $title );
};
$old_title_words = static function ( $title ) {
	$stop  = array( 'the', 'a', 'an', 'of', 'to', 'in', 'on', 'for', 'and', 'with', 'at', 'by', 'from', 'is', 'are', 'as', 'its', 'over', 'after', 'into', 'india', 'indian' );
	$words = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( wp_strip_all_tags( $title ) ), -1, PREG_SPLIT_NO_EMPTY );
	return array_values( array_unique( array_filter( $words, fn( $w ) => mb_strlen( $w ) > 2 && ! in_array( $w, $stop, true ) ) ) );
};
$old_tokens = static function ( $s ) {
	$stop = array( 'india', 'post', 'po', 'p', 'o', 'dist', 'district', 'tal', 'taluka', 'taluk', 'near', 'opp', 'opposite', 'behind', 'the', 'of', 'and', 'at', 'pin', 'pincode', 'state', 'no', 'h', 'hno', 'house', 'plot', 'flat' );
	$s    = strtolower( html_entity_decode( wp_strip_all_tags( (string) $s ) ) );
	$s    = preg_replace( '/\b\d{3}\s?\d{3}\b/', ' ', $s );
	$s    = preg_replace( '/[^a-z0-9\/ ]+/', ' ', $s );
	$out  = array();
	foreach ( preg_split( '/\s+/', $s ) as $w ) {
		if ( '' !== $w && ! in_array( $w, $stop, true ) && ! in_array( $w, $out, true ) ) {
			$out[] = $w;
		}
	}
	return $out;
};
$old_prid = static function ( $url ) {
	$parts = parse_url( (string) $url );
	$host  = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
	if ( ( 'pib.gov.in' !== $host && ! str_ends_with( $host, '.pib.gov.in' ) ) || empty( $parts['query'] ) ) {
		return '';
	}
	parse_str( $parts['query'], $q );
	$q = array_change_key_case( $q, CASE_LOWER );
	return isset( $q['prid'] ) && is_string( $q['prid'] ) && preg_match( '/^\d{4,}$/', $q['prid'] ) ? $q['prid'] : '';
};

// ---- the market ----
$m = sourceweb_market();
aw_t( array( 'IN', 'en', 'en-IN', 'IN:en', 'Asia/Kolkata', 'IST', 'India' ) === array( $m['country'], $m['language'], $m['hl'], $m['ceid'], $m['timezone'], $m['tz_label'], $m['query_term'] ), 'market: IN, en, en-IN, IN:en, Asia/Kolkata, IST, India (whatever the site locale and zone are)' );
aw_t( 330 === sourceweb_market_offset_minutes(), 'market: the offset is 330 minutes' );

foreach ( array( 'dog bites', ' stray dogs  ', '"animal welfare" India', 'a&b=c', 'ünïcode', '(site:livelaw.in OR site:barandbench.com) dogs' ) as $q ) {
	aw_t( $old_gnews( $q ) === sourceweb_gnews_url( $q ), 'Google News URL identical for ' . json_encode( $q ) );
}

foreach ( array(
	array( 'crons' => array( '17 0 * * *' ), 'interval_min' => 1440 ),
	array( 'crons' => array( '47 0 * * *', '17 3 * * *', '17 6 * * *', '47 12 * * *' ), 'interval_min' => 360 ),
	array( 'crons' => array( '10 4 * * 1' ), 'interval_min' => 10080 ),
	array( 'crons' => array( '0 20 1 * *' ), 'interval_min' => 43200 ),
	array( 'crons' => array( '*/15 * * * *' ), 'interval_min' => 15 ),
	array( 'crons' => array( '5 * * * *' ), 'interval_min' => 60 ),
	array( 'crons' => array( '30 18 * * 1,3,5' ), 'interval_min' => 10080 ),
	array( 'crons' => array( '45 23 * * *' ), 'interval_min' => 1440 ),
	array( 'crons' => array(), 'interval_min' => 0 ),
	array( 'after' => 'Fetch', 'crons' => array() ),
) as $w ) {
	$w += array( 'file' => 'x.yml' );
	aw_t( $old_sched( $w ) === sourceweb_workers_schedule( $w ), 'schedule identical: ' . json_encode( $w['crons'] ) . ' -> ' . $old_sched( $w ) );
}
aw_t( 'Daily 05:47 IST' === sourceweb_workers_schedule( array( 'file' => 'x.yml', 'crons' => array( '17 0 * * *' ), 'interval_min' => 1440 ) ), 'schedule: 00:17 UTC is 05:47 IST' );

foreach ( array( '2026-01-15', '2026-10-05', '2026-12-31', '2024-02-29', 'garbage' ) as $d ) { // no empty date: "today" depends on the hour the test runs
	$old = strtotime( $d . ' 12:00:00 Asia/Kolkata' );
	aw_t( (int) $old === sourceweb_market_noon( $d ), 'noon on the source date identical for ' . json_encode( $d ) );
}

aw_t( '"dog bites" India' === sourceweb_kw_search_query( 'dog bites' ), 'keyword search query is the quoted keyword and India, as before' );

foreach ( array(
	array( 'Council votes on new shelter funding - Delhi News', '' ),
	array( 'Council votes on new shelter funding | India news', '' ),
	array( 'Council votes on new shelter funding - Akashvani News', '' ),
	array( 'Council votes on new shelter funding - SCC Times', '' ),
	array( 'Council votes on new shelter funding - World news - watch', '' ),
	array( 'Council votes on new shelter funding - The Hindu', 'The Hindu' ),
	array( 'Council votes on new shelter funding - Lucknow news | Videos', '' ),
	array( 'Short - Pune news', '' ),
	array( 'News', '' ),
) as $c ) {
	aw_t( $old_tail( $c[0], $c[1] ) === sourceweb_news_title_tail( $c[0], $c[1] ), 'news title tail identical for ' . json_encode( $c[0] ) );
}
foreach ( array( 'India dogs and the Indian court', 'The NGT order on stray dogs in Delhi', 'Animals of India' ) as $t ) {
	aw_t( $old_title_words( $t ) === sourceweb_title_words( $t ), 'title words identical for ' . json_encode( $t ) );
}
aw_t( $old_tokens( 'Tal Karjat taluk' ) === sourceweb_ar_tokens( 'Tal Karjat taluk' ), 'address tokens identical for "Tal Karjat taluk"' );
// Since the neutral SourceWeb the plugin keeps post, dist, opp, state and the PIN digits; this layer drops only its own words.
aw_t( array( 'post', 'office', 'dist', 'pune', '411001' ) === sourceweb_ar_tokens( 'Near Post Office, Taluka Dist. Pune, Pincode 411001, India' ), 'address tokens: the layer drops taluka, pincode and India' );
aw_t( array( '5', 'opp', 'maharashtra', 'state', '400', '001' ) === sourceweb_ar_tokens( 'Plot 5, Opp. Behind the House, Maharashtra State PIN 400 001' ), 'address tokens: the layer drops PIN' );
$old_mail = array( 'gmail.com', 'yahoo.com', 'yahoo.co.in', 'yahoo.in', 'hotmail.com', 'outlook.com', 'rediffmail.com', 'live.com', 'icloud.com' );
$new_mail = array_merge( SOURCEWEB_AR_MAIL_DOMAINS, sourceweb_site_words( 'sourceweb_mail_domains' ) );
sort( $old_mail );
sort( $new_mail );
aw_t( $old_mail === $new_mail, 'mail domains identical' );

// ---- press-release hosts, documents, certificates, photo places, relay map ----
foreach ( array(
	'https://www.pib.gov.in/PressReleasePage.aspx?PRID=2320896',
	'https://www.pib.gov.in/PressReleaseDetail.aspx?PRID=2320896&reg=17&lang=1',
	'https://pib.gov.in/PressReleaseIframePage.aspx?prid=2320896',
	'https://example.com/PressReleasePage.aspx?PRID=2320896',
	'https://notpib.gov.in/x?PRID=2320896',
	'https://www.pib.gov.in/allRel.aspx',
	'https://www.pib.gov.in/x.aspx?PRID=12a',
) as $u ) {
	aw_t( $old_prid( $u ) === sourceweb_src_release_id( $u ), 'press release number identical for ' . $u );
}
$rule = sourceweb_release_host_of( 'https://www.pib.gov.in/x.aspx?PRID=2320896' );
aw_t( $rule && 'pib.gov.in' === $rule['host'] && 'official-release' === sourceweb_release_kind( 'pib' ) && '' === sourceweb_release_kind( 'awbi' ), 'press-release host rule: pib.gov.in, kind official-release for source type pib' );
aw_t( 1 === preg_match( $rule['image'], '<img class="a" src="https://static.pib.gov.in/WriteReadData/userfiles/image/x.jpg" />', $mm ) && 'https://static.pib.gov.in/WriteReadData/userfiles/image/x.jpg' === $mm[1], 'press-release picture pattern finds the release photo' );
$p = sourceweb_document_host_patterns();
foreach ( array( 'sci.gov.in', 'www.egazette.gov.in', 'egazette.nic.in', 'indiacode.nic.in', 'ecourts.gov.in', 'awbi.gov.in', 'indian-supreme-court-judgments.s3.ap-south-1.amazonaws.com', 'indian-high-court-judgments.s3.ap-south-1.amazonaws.com', 'example.com', 'notsci.gov.in.example.com' ) as $h ) {
	$old_h = (bool) preg_match( '/(^|\.)(sci\.gov\.in|egazette\.gov\.in|egazette\.nic\.in|indiacode\.nic\.in|indiacode\.gov\.in|ecourts\.gov\.in)$|^indian-(supreme|high)-court-judgments\.s3\.ap-south-1\.amazonaws\.com$/i', $h );
	$old_m = (bool) preg_match( '/(^|\.)(gov\.in|nic\.in)$|^indian-(supreme|high)-court-judgments\.s3\.ap-south-1\.amazonaws\.com$/i', $h );
	aw_t( $old_h === sourceweb_document_host_match( $p['hostable'], $h ) && $old_m === sourceweb_document_host_match( $p['mirror'], $h ), "document hosts identical for $h" );
}
aw_t( array( 'egazette.gov.in' ) === sourceweb_site_words( 'sourceweb_ca_bundle_hosts' ), 'certificate host: egazette.gov.in' );
$old_photo = static fn( $text ) => (bool) preg_match( '/\b(india|indian|kerala|delhi|mumbai|bengal|karnataka|rajasthan|assam|goa|tamil|nepal)\b/i', $text );
$words     = sourceweb_site_words( 'sourceweb_photo_place_words' );
foreach ( array( 'A street dog in Kerala', 'Goa beach', 'Goal keeper', 'Tamil Nadu cow', 'a dog in Paris', 'Indiana' ) as $t ) {
	aw_t( $old_photo( $t ) === (bool) preg_match( '/\b(' . implode( '|', array_map( 'preg_quote', $words ) ) . ')\b/i', $t ), "photo place bonus identical for $t" );
}
aw_t( array( 'substack.com' => 'peopleforanimals.substack.com' ) === sourceweb_src_relay_map(), 'relay map: substack.com narrowed to People for Animals\' Substack' );
aw_t( 'india' === sourceweb_relevance_market_key(), 'relevance: the market verdict key is india, as stored' );
aw_t( '07:10 IST' === apply_filters( 'sourceweb_search_insights_run_note', '' ), 'Search Insights run note: 07:10 IST' );

// ---- issuers: the old list, in the old order, with the site's own AWBI entry in either load order ----
$old_issuers = array(
	'supreme-court'           => 'Supreme Court',
	'high-court'              => 'High Court',
	'national-green-tribunal' => 'National Green Tribunal',
	'central-ministry'        => 'Central Ministry',
	'state-government'        => 'State Government',
	'municipal-body'          => 'Municipal Body',
	'parliament'              => 'Parliament',
	'gazette'                 => 'Gazette of India',
	'pib'                     => 'Press Information Bureau',
	'report'                  => 'Report',
	'research-journal'        => 'Research Journal',
	'awbi'                    => 'Animal Welfare Board of India',
);
$awbi_filter = static fn( $base ) => array_merge( (array) $base, array( 'awbi' => 'Animal Welfare Board of India' ) );
$GLOBALS['hooks']['sourceweb_issuers_base'] = array_merge( array( $awbi_filter ), $GLOBALS['hooks']['sourceweb_issuers_base'] ); // seeds.php first
aw_t( $old_issuers === sourceweb_issuers(), 'issuers: the old list in the old order (site seeds first)' );
$GLOBALS['hooks']['sourceweb_issuers_base'] = array_merge( array_slice( $GLOBALS['hooks']['sourceweb_issuers_base'], 1 ), array( $awbi_filter ) ); // seeds.php last
aw_t( $old_issuers === sourceweb_issuers(), 'issuers: the old list in the old order (site seeds last)' );
$short = (array) apply_filters( 'sourceweb_issuer_short_defaults', array( 'national-green-tribunal' => 'NGT', 'central-ministry' => 'Ministry', 'state-government' => 'State govt', 'municipal-body' => 'Municipal', 'research-journal' => 'Journal' ) );
aw_t( 'PIB' === $short['pib'] && 'Gazette' === $short['gazette'] && 'NGT' === $short['national-green-tribunal'], 'issuer short names: PIB and Gazette are back' );

// ---- the site layer loads it and adds India Post to the enrichment sources, where it was ----
$site = (string) file_get_contents( dirname( __DIR__ ) . '/site.php' );
aw_t( false !== strpos( $site, "includes/market.php" ), 'site.php loads includes/market.php' );
require dirname( __DIR__ ) . '/includes/enrichment.php';
$src = array(
	'claim' => array( 'c' ), 'website' => array( 'w' ), 'social' => array( 's' ), 'osm' => array( 'o' ), 'wikidata' => array( 'wd' ), 'listing' => array( 'l' ), 'google_places' => array( 'g' ),
);
$out = array_keys( apply_filters( 'sourceweb_enrich_sources', $src ) );
aw_t( array( 'claim', 'website', 'social', 'darpan', 'osm', 'wikidata', 'awbi', 'listing', 'india_post', 'google_places' ) === $out, 'enrichment sources: India Post sits right after the listing\'s own details, as before: ' . implode( ',', $out ) );

echo ( $fails ? "FAILED: $fails of $count\n" : "OK: $count checks\n" );
exit( $fails ? 1 : 0 );
