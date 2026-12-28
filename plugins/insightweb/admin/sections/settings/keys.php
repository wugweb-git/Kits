<?php
/**
 * InsightWeb's own service keys (owner, 18 Nov 2026: every Wugweb plugin keeps its own keys, like Yoast, Rank Math and
 * Site Kit).
 *
 * A key's value, first found wins:
 *   1. a wp-config.php constant of the same name (not empty);
 *   2. InsightWeb's own option insightweb_keys (name => value, not autoloaded), set on Settings → Connections.
 * A value is never printed, logged, exported or sent over REST: the screen only says whether a key is set and where.
 * Administrators only (manage_options), as on Kits → Keys.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_KEYS_OPTION = 'insightweb_keys';

/**
 * The registry of keys. Filter insightweb_keys adds, changes or removes entries; Settings → Connections is drawn from it, and
 * the save and Test routes accept only the ids in it. An entry:
 *   id       string    The wp-config.php constant name (INSIGHTWEB_…); the name used everywhere else.
 *   label    string    What the field is called.
 *   help     string    Where to find it (one line).
 *   option   string    The option that stores it: always insightweb_keys (the one option Settings → Connections writes).
 *   test     callable  fn( string $value, array $entry ): true|WP_Error. The lightest real call, or a check of the address.
 *   used_by  string    The connection id (insightweb_connections) or job that reads it.
 *   kind     string    'secret' (default) or 'url'.
 *
 * @return array<string, array> id => entry.
 */
function insightweb_key_registry(): array {
	$list = array(
		array(
			'id'      => 'INSIGHTWEB_CLARITY_TOKEN',
			'label'   => __( 'Clarity Data Export token', 'insightweb' ),
			'help'    => __( 'Clarity → Settings → Data Export → Generate new API token. A test uses 1 of the 10 free calls a day.', 'insightweb' ),
			'test'    => 'insightweb_key_test_clarity',
			'used_by' => 'clarity',
		),
		array(
			'id'      => 'INSIGHTWEB_BING_WEBMASTER_KEY',
			'label'   => __( 'Bing Webmaster API key', 'insightweb' ),
			'help'    => __( 'Bing Webmaster Tools → Settings (gear) → API access. Not an IndexNow key.', 'insightweb' ),
			'test'    => 'insightweb_key_test_bing',
			'used_by' => 'bing',
		),
		array(
			'id'      => 'INSIGHTWEB_PSI_KEY',
			'label'   => __( 'PageSpeed Insights API key (Google, optional)', 'insightweb' ),
			'help'    => __( 'Google Cloud → APIs → PageSpeed Insights API → Credentials. Only needed if Site Kit\'s PageSpeed can\'t be used. A test takes about ten seconds.', 'insightweb' ),
			'test'    => 'insightweb_key_test_psi',
			'used_by' => 'psi',
		),
	);
	foreach ( array( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_2', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_3' ) as $i => $name ) {
		$list[] = array(
			'id'      => $name,
			/* translators: %d: 1 or 2. */
			'label'   => sprintf( __( 'Google Alerts feed %d (RSS address)', 'insightweb' ), $i + 1 ),
			'help'    => __( 'google.com/alerts → create an alert → Show options → Deliver to: RSS feed → copy the feed address (https://www.google.com/alerts/feeds/…).', 'insightweb' ),
			'test'    => 'insightweb_key_test_feed',
			'used_by' => 'alerts',
			'kind'    => 'url',
		);
	}
	$list[] = array(
		'id'      => 'INSIGHTWEB_AHREFS_KEY',
		'label'   => __( 'Ahrefs API key', 'insightweb' ),
		'help'    => __( 'Ahrefs → Account settings → API keys. Kept for later imports: no scheduled import reads it yet.', 'insightweb' ),
		'test'    => 'insightweb_key_test_ahrefs',
		'used_by' => 'ahrefs',
	);
	$list[] = array(
		'id'      => 'INSIGHTWEB_SEMRUSH_KEY',
		'label'   => __( 'Semrush API key', 'insightweb' ),
		'help'    => __( 'Semrush → Profile → API. Read on the Semrush row, on the button press, once the key passes its test.', 'insightweb' ),
		'test'    => 'insightweb_key_test_semrush',
		'used_by' => 'semrush',
	);
	$list[] = array(
		'id'      => 'INSIGHTWEB_SERPAPI_KEY',
		'label'   => __( 'SerpApi key (Google Trends)', 'insightweb' ),
		'help'    => __( 'serpapi.com → Dashboard → Api Key. Used for Google Trends interest (monthly) and rising related searches (weekly), about 30 searches a month. A test uses no searches.', 'insightweb' ),
		'test'    => 'insightweb_key_test_serpapi',
		'used_by' => 'serpapi',
	);
	$list[] = array(
		'id'      => 'INSIGHTWEB_BRIGHTDATA_KEY',
		'label'   => __( 'Bright Data API key (Google Trends)', 'insightweb' ),
		'help'    => __( 'Bright Data → Account settings → API keys. Used for Google Trends interest (monthly) and rising related searches (weekly) when SerpApi has not already answered.', 'insightweb' ),
		'test'    => 'insightweb_key_test_brightdata',
		'used_by' => 'brightdata',
	);
	$list[] = array(
		'id'      => 'INSIGHTWEB_BRIGHTDATA_ZONE',
		'label'   => __( 'Bright Data SERP zone name', 'insightweb' ),
		'help'    => __( 'The name of your SERP API zone in Bright Data. Empty: serp_api1. Not a secret.', 'insightweb' ),
		'used_by' => 'brightdata',
	);
	$list[] = array(
		'id'      => 'INSIGHTWEB_GLIMPSE_KEY',
		'label'   => __( 'Glimpse API key (search volume)', 'insightweb' ),
		'help'    => __( 'meetglimpse.com → API. Used once a month for the absolute monthly search volume of P1 and P2 keywords (one request per keyword, up to 40).', 'insightweb' ),
		'test'    => 'insightweb_key_test_glimpse',
		'used_by' => 'glimpse',
	);
	$list[] = array(
		'id'      => 'INSIGHTWEB_TRENDS_RSS_URL',
		'label'   => __( 'Google Trends RSS feed URL 1', 'insightweb' ),
		'help'    => __( 'Feed base URL (e.g. https://trends.google.com/trending/rss). Leave blank to use the default Google Trends RSS feed.', 'insightweb' ),
		'used_by' => 'trends_rss',
		'kind'    => 'url',
	);
	$list[] = array(
		'id'      => 'INSIGHTWEB_TRENDS_RSS_URL_2',
		'label'   => __( 'Google Trends RSS feed URL 2', 'insightweb' ),
		'help'    => __( 'Optional second Google Trends RSS feed URL.', 'insightweb' ),
		'used_by' => 'trends_rss',
		'kind'    => 'url',
	);
	$list[] = array(
		'id'      => 'INSIGHTWEB_TRENDS_RSS_URL_3',
		'label'   => __( 'Google Trends RSS feed URL 3', 'insightweb' ),
		'help'    => __( 'Optional third Google Trends RSS feed URL.', 'insightweb' ),
		'used_by' => 'trends_rss',
		'kind'    => 'url',
	);
	$list[] = array(
		'id'      => 'INSIGHTWEB_GOOGLE_ADS_KEY',
		'label'   => __( 'Google Ads developer token', 'insightweb' ),
		'help'    => __( 'Google Ads → Tools & Settings → API Center → Developer token.', 'insightweb' ),
		'test'    => static fn( string $v ) => function_exists( 'insightweb_google_ads_test' ) ? insightweb_google_ads_test( $v ) : true,
		'used_by' => 'google-ads',
	);
	$list[] = array(
		'id'      => 'INSIGHTWEB_GOOGLE_ADS_CUSTOMER_ID',
		'label'   => __( 'Google Ads customer ID', 'insightweb' ),
		'help'    => __( 'Optional 10-digit Google Ads account ID (e.g. 123-456-7890). Not a secret.', 'insightweb' ),
		'used_by' => 'google-ads',
	);
	$custom_all = function_exists( 'insightweb_custom_all' ) ? insightweb_custom_all() : array();
	$builtin_extra_keys = array(
		'INSIGHTWEB_OPENSEO_KEY'           => array( __( 'OpenSEO API key', 'insightweb' ), 'openseo' ),
		'INSIGHTWEB_TREG_KEY'              => array( __( 'Treg API key', 'insightweb' ), 'treg' ),
		'INSIGHTWEB_CLORO_KEY'             => array( __( 'Cloro.dev API key', 'insightweb' ), 'cloro-dev' ),
		'INSIGHTWEB_OPENSERP_KEY'          => array( __( 'OpenSERP API key', 'insightweb' ), 'open-serp' ),
		'INSIGHTWEB_SCRAPINGDOG_KEY'       => array( __( 'Scrapingdog API key', 'insightweb' ), 'scrap' ),
		'INSIGHTWEB_OPENRUSH_KEY'          => array( __( 'OpenRush API key', 'insightweb' ), 'open-rush' ),
		'INSIGHTWEB_PINTEREST_TOKEN'       => array( __( 'Pinterest access token', 'insightweb' ), 'pinterest' ),
		'INSIGHTWEB_META_TOKEN'            => array( __( 'Meta access token', 'insightweb' ), 'meta' ),
		'INSIGHTWEB_OPENAI_ADS_KEY'        => array( __( 'OpenAI Ads Advertiser key', 'insightweb' ), 'openai' ),
		'INSIGHTWEB_OPENAI_CONVERSION_KEY' => array( __( 'OpenAI Conversion API key', 'insightweb' ), 'openai-conversion' ),
		'INSIGHTWEB_SERANKING_KEY'         => array( __( 'SE Ranking API key', 'insightweb' ), 'seranking' ),
		'INSIGHTWEB_SUPERMETRICS_KEY'      => array( __( 'Supermetrics API key', 'insightweb' ), 'supermetrics' ),
		'INSIGHTWEB_SUPERMETRICS_DS_ID'    => array( __( 'Supermetrics data source ID', 'insightweb' ), 'supermetrics' ),
		'INSIGHTWEB_SUPERMETRICS_ACCOUNTS' => array( __( 'Supermetrics account IDs', 'insightweb' ), 'supermetrics' ),
		'INSIGHTWEB_MICROSOFT_ADS_TOKEN'   => array( __( 'Microsoft Ads developer token', 'insightweb' ), 'microsoft-ads' ),
		'INSIGHTWEB_MICROSOFT_ADS_CUSTOMER_ID' => array( __( 'Microsoft Ads customer ID', 'insightweb' ), 'microsoft-ads' ),
	);
	foreach ( $builtin_extra_keys as $kid => $meta ) {
		if ( ! isset( $custom_all[ $meta[1] ] ) ) {
			$entry = array(
				'id'      => $kid,
				'label'   => $meta[0],
				'help'    => __( 'API key or token for this built-in connection.', 'insightweb' ),
				'used_by' => $meta[1],
			);
			if ( 'INSIGHTWEB_SERANKING_KEY' === $kid ) {
				$entry['help'] = __( 'SE Ranking → API Dashboard → + Create API key. Sent as Authorization: Token to api.seranking.com.', 'insightweb' );
				$entry['test'] = 'insightweb_key_test_seranking';
			} elseif ( 'INSIGHTWEB_SUPERMETRICS_KEY' === $kid ) {
				$entry['help'] = __( 'Supermetrics Hub (hub.supermetrics.com) → API keys (Admin/Owner role on an API plan). Sent as Authorization: Bearer.', 'insightweb' );
				$entry['test'] = 'insightweb_key_test_supermetrics';
			} elseif ( 'INSIGHTWEB_SUPERMETRICS_DS_ID' === $kid ) {
				$entry['help'] = __( 'Required Supermetrics data source ID (for example: AW for Google Ads, FA for Facebook Ads).', 'insightweb' );
				$entry['kind'] = 'text';
			} elseif ( 'INSIGHTWEB_SUPERMETRICS_ACCOUNTS' === $kid ) {
				$entry['help'] = __( 'Required comma-separated Supermetrics account IDs for the chosen data source.', 'insightweb' );
				$entry['kind'] = 'text';
			}
			$list[] = $entry;
		}
	}
	if ( function_exists( 'insightweb_ai_key_entries' ) ) {
		$list = array_merge( $list, insightweb_ai_key_entries() ); // the AI connection (ai.php)
	}
	if ( function_exists( 'insightweb_custom_key_entries' ) ) {
		$list = array_merge( $list, insightweb_custom_key_entries() ); // the integrations the owner added on Settings → Connections
	}
	return insightweb_key_normalise( apply_filters( 'insightweb_keys', $list ) );
}

/**
 * Ahrefs: the subscription limits call (no units used).
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_ahrefs( string $value ) {
	$res = wp_remote_get(
		'https://api.ahrefs.com/v3/subscription-info/limits-and-usage',
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $value,
				'Accept'        => 'application/json',
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	/* translators: %d: HTTP status. */
	if ( 200 === $code ) {
		return true;
	}
	if ( 401 === $code ) {
		return new WP_Error( 'insightweb_key_test', __( 'Ahrefs refused the key (401). Make a new API key under Account settings, then API keys (a workspace owner or admin can do this), and save it here.', 'insightweb' ) );
	}
	if ( 403 === $code ) {
		return new WP_Error( 'insightweb_key_test', __( 'Ahrefs refused the call (403). The plan or workspace has no API access: check the plan in Ahrefs, then try again.', 'insightweb' ) );
	}
	/* translators: %d: HTTP status. */
	return new WP_Error( 'insightweb_key_test', sprintf( __( 'Ahrefs answered %d.', 'insightweb' ), $code ) );
}

/**
 * Semrush: the API units balance call (no units used).
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_semrush( string $value ) {
	// add_query_arg encodes the key once; rawurlencode before it would encode the key twice.
	$res = wp_remote_get( add_query_arg( 'key', $value, 'https://www.semrush.com/users/countapiunits.html' ), array( 'timeout' => 20 ) );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = trim( (string) wp_remote_retrieve_body( $res ) );
	if ( 200 === $code && ctype_digit( $body ) ) {
		return true;
	}
	// Scrubbed before it is cut to 120 characters, so a key cut by the limit cannot leave its start on screen.
	$reply = mb_substr( insightweb_key_scrub( wp_strip_all_tags( $body ), $value ), 0, 120 );
	/* translators: 1: HTTP status, 2: Semrush's reply. */
	return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( sprintf( __( 'Semrush answered %1$d. %2$s', 'insightweb' ), $code, $reply ), $value ) );
}

/**
 * Entries with an id and a label, defaults filled, ids unique.
 *
 * @param mixed $list What the filter returned.
 * @return array<string, array>
 */
function insightweb_key_normalise( $list ): array {
	$out = array();
	foreach ( (array) $list as $e ) {
		$id = is_array( $e ) ? preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( $e['id'] ?? '' ) ) : '';
		if ( '' === $id || '' === (string) ( $e['label'] ?? '' ) || isset( $out[ $id ] ) ) {
			continue;
		}
		$out[ $id ] = array_merge(
			array(
				'help'    => '',
				'test'    => null,
				'used_by' => '',
				'kind'    => 'secret',
			),
			$e,
			array(
				'id'     => $id,
				'option' => INSIGHTWEB_KEYS_OPTION,
			)
		);
	}
	return $out;
}

/**
 * InsightWeb's keys: constant name => [label, where to find it]. The names are the wp-config.php constants already in
 * use, so a constant set today keeps working. Drawn from insightweb_key_registry().
 *
 * @return array<string, array{0: string, 1: string}>
 */
function insightweb_key_fields(): array {
	$keys = array();
	foreach ( insightweb_key_registry() as $id => $e ) {
		$keys[ $id ] = array( (string) $e['label'], (string) $e['help'] );
	}
	return $keys;
}

/**
 * Take a secret out of a message before it is shown.
 *
 * @param string $message Message.
 * @param string $value   The secret.
 */
function insightweb_key_scrub( string $message, string $value ): string {
	if ( '' === $value ) {
		return $message;
	}
	// Every form a key can take in a URL or an echoed reply: raw, rawurlencode, urlencode, HTML, and either letter case.
	$forms = array( $value, rawurlencode( $value ), urlencode( $value ), htmlspecialchars( $value, ENT_QUOTES ) );
	$forms = array_unique( array_merge( $forms, array_map( 'strtolower', $forms ), array_map( 'strtoupper', $forms ) ) );
	usort( $forms, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) ); // Longest first, so no form is cut by a shorter one.
	$message = str_replace( $forms, '…', $message );
	// A key in a query string, whatever its value turned out to be.
	return (string) preg_replace( '/([?&]key=)[^&\s"\'<>]*/i', '$1…', $message );
}

/**
 * Clarity: the call the daily job makes, without dimensions (one of the day's 10).
 *
 * @param string $value Token.
 * @return true|WP_Error
 */
function insightweb_key_test_clarity( string $value ) {
	$day   = gmdate( 'Y-m-d' );
	$calls = get_option( 'insightweb_clarity_calls', array() );
	$same  = is_array( $calls ) && ( $calls['d'] ?? '' ) === $day;
	$used  = (int) ( $same ? ( $calls['n'] ?? 0 ) : 0 );
	if ( $same && ! empty( $calls['hit_429'] ) ) {
		if ( function_exists( 'insightweb_si_run_last' ) && ! empty( insightweb_si_run_last( 'clarity' )['ok'] ) ) {
			return true;
		}
		return new WP_Error( 'insightweb_key_test', __( 'Clarity answered 429: the daily limit of 10 calls is used up. It resets at 00:00 UTC.', 'insightweb' ) );
	}
	update_option(
		'insightweb_clarity_calls',
		array(
			'd' => $day,
			'n' => $used + 1,
		),
		false
	);
	$res = wp_remote_get(
		add_query_arg( array( 'numOfDays' => 1 ), defined( 'INSIGHTWEB_SI_CLARITY_API' ) ? INSIGHTWEB_SI_CLARITY_API : 'https://www.clarity.ms/export-data/api/v1/project-live-insights' ),
		array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $value,
				'Accept'        => 'application/json',
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 429 === $code ) {
		update_option(
			'insightweb_clarity_calls',
			array(
				'd'       => $day,
				'n'       => $used + 1,
				'hit_429' => true,
			),
			false
		);
		if ( function_exists( 'insightweb_si_run_last' ) && ! empty( insightweb_si_run_last( 'clarity' )['ok'] ) ) {
			return true; // 429 proves the key authenticated; Clarity's 10-call daily quota is simply used up for today.
		}
	}
	$why = function_exists( 'insightweb_si_clarity_reasons' ) ? insightweb_si_clarity_reasons() : array();
	/* translators: 1: HTTP status, 2: reason. */
	return 200 === $code ? true : new WP_Error( 'insightweb_key_test', sprintf( __( 'Clarity answered %1$d: %2$s.', 'insightweb' ), $code, $why[ $code ] ?? __( 'unexpected answer', 'insightweb' ) ) );
}

/**
 * SE Ranking: check account subscription (https://api.seranking.com/v1/account/subscription).
 *
 * @param string $value API key.
 * @return true|WP_Error
 */
function insightweb_key_test_seranking( string $value ) {
	$res = wp_remote_get(
		'https://api.seranking.com/v1/account/subscription',
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Token ' . $value,
				'Accept'        => 'application/json',
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 === $code ) {
		return true;
	}
	/* translators: %d: HTTP status code. */
	return new WP_Error( 'insightweb_key_test', in_array( $code, array( 401, 403 ), true ) ? __( 'SE Ranking refused the API key. Create or copy a valid key from SE Ranking → API Dashboard.', 'insightweb' ) : sprintf( __( 'SE Ranking answered %d.', 'insightweb' ), $code ) );
}

/**
 * Supermetrics: probe enterprise v2 query endpoint with Bearer auth.
 *
 * @param string $value API key.
 * @return true|WP_Error
 */
function insightweb_key_test_supermetrics( string $value ) {
	$res = wp_remote_get(
		'https://api.supermetrics.com/enterprise/v2/query/data/json',
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $value,
				'Accept'        => 'application/json',
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 === $code || 400 === $code ) {
		return true; // 400 means auth passed but no query params were sent.
	}
	/* translators: %d: HTTP status code. */
	return new WP_Error( 'insightweb_key_test', in_array( $code, array( 401, 403 ), true ) ? __( 'Supermetrics refused the API key. Generate a valid key in Supermetrics Hub → API keys (requires an API plan).', 'insightweb' ) : sprintf( __( 'Supermetrics answered %d.', 'insightweb' ), $code ) );
}

/**
 * Bing Webmaster: the first call the monthly job makes (GetLinkCounts, first page).
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_bing( string $value ) {
	$url = add_query_arg(
		array_map(
			'rawurlencode',
			array(
				'siteUrl' => home_url( '/' ),
				'page'    => 0,
				'apikey'  => $value,
			)
		),
		( defined( 'INSIGHTWEB_SI_BING_API' ) ? INSIGHTWEB_SI_BING_API : 'https://ssl.bing.com/webmaster/api.svc/json/' ) . 'GetLinkCounts'
	);
	$res = wp_remote_get(
		$url,
		array(
			'timeout' => 20,
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 === $code && is_array( $body ) && array_key_exists( 'd', $body ) ) {
		return true;
	}
	// Bing's refusal is JSON with a Message, or plain text (ERROR!!! NotAuthorized): keep whichever it gave.
	$raw = (string) wp_remote_retrieve_body( $res );
	$msg = is_array( $body ) && ! empty( $body['Message'] ) ? (string) $body['Message'] : ( is_array( $body ) ? '' : wp_strip_all_tags( $raw ) );
	$msg = insightweb_key_scrub( mb_substr( $msg, 0, 200 ), $value );
	if ( false !== stripos( $msg, 'NotAuthorized' ) ) {
		// The same words as a read's refusal (which sites the key's account holds, and whether this one is among them).
		return new WP_Error( 'insightweb_key_test', insightweb_si_bing_refusal_words( $value ) );
	}
	/* translators: 1: HTTP status, 2: Bing's message. */
	return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( trim( sprintf( __( 'Bing answered %1$d. %2$s', 'insightweb' ), $code, $msg ) ), $value ) );
}

/**
 * PageSpeed Insights: one mobile run of the home page, performance only.
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_psi( string $value ) {
	$res = wp_remote_get(
		add_query_arg(
			array_map(
				'rawurlencode',
				array(
					'url'      => home_url( '/' ),
					'strategy' => 'mobile',
					'category' => 'performance',
					'key'      => $value,
				)
			),
			'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
		),
		array( 'timeout' => 60 )
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 === $code ) {
		return true;
	}
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$gmsg = is_array( $body ) && ! empty( $body['error']['message'] ) ? (string) $body['error']['message'] : '';
	// The two refusals that come from the key's Google Cloud project: say what to change in it.
	if ( false !== stripos( $gmsg, 'API key not valid' ) || 400 === $code && false !== stripos( $gmsg, 'API key' ) ) {
		return new WP_Error( 'insightweb_key_test', __( 'Google says the key is not valid. In Google Cloud, enable the PageSpeed Insights API for the key\'s project, and set the key\'s API restriction to that API only (or none).', 'insightweb' ) );
	}
	if ( false !== stripos( $gmsg, 'has not been used' ) || false !== stripos( $gmsg, 'is disabled' ) ) {
		return new WP_Error( 'insightweb_key_test', __( 'The PageSpeed Insights API is off for the key\'s Google Cloud project. Enable it under APIs and services, then check again.', 'insightweb' ) );
	}
	$msg = insightweb_key_scrub( mb_substr( $gmsg, 0, 220 ), $value );
	$msg = '' === $msg ? '' : ' ' . $msg;
	/* translators: 1: HTTP status, 2: Google's message. */
	return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( trim( sprintf( __( 'Google answered %1$d.%2$s', 'insightweb' ), $code, $msg ) ), $value ) );
}

/**
 * Google Alerts feed: the address must look like a feed (the rule the daily job uses), and it must answer with a feed.
 *
 * @param string $value Feed address.
 * @return true|WP_Error
 */
function insightweb_key_test_feed( string $value ) {
	$address = insightweb_si_alerts_feed_check( $value ); // The rule and its message are the daily run's (includes/integrations/alerts.php).
	if ( is_wp_error( $address ) ) {
		return $address;
	}
	$res = wp_remote_get(
		trim( $value ),
		array(
			'timeout'             => 20,
			'limit_response_size' => 65536,
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 !== $code ) {
		/* translators: %d: HTTP status. */
		return new WP_Error( 'insightweb_key_test', sprintf( __( 'The feed answered %d.', 'insightweb' ), $code ) );
	}
	$body = (string) wp_remote_retrieve_body( $res );
	return false !== stripos( $body, '<feed' ) || false !== stripos( $body, '<rss' ) ? true : new WP_Error( 'insightweb_key_test', __( 'The address answered, but not with a feed.', 'insightweb' ) );
}

/**
 * Run a key's test on the value in use (never one sent by the browser).
 *
 * @param string $id Key id.
 * @return array{ok: bool, message: string}
 */
function insightweb_key_test( string $id ): array {
	$all = insightweb_key_registry();
	if ( ! isset( $all[ $id ] ) ) {
		return array(
			'ok'      => false,
			'message' => __( 'Unknown key.', 'insightweb' ),
		);
	}
	$value = insightweb_key( $id );
	if ( '' === $value ) {
		return array(
			'ok'      => false,
			'message' => __( 'Not set. Save a key first.', 'insightweb' ),
		);
	}
	if ( ! is_callable( $all[ $id ]['test'] ) ) {
		return array(
			'ok'      => true,
			'message' => __( 'Saved. This key has no test.', 'insightweb' ),
		);
	}
	$r = call_user_func( $all[ $id ]['test'], $value, $all[ $id ] );
	if ( is_wp_error( $r ) ) {
		return array(
			'ok'      => false,
			'message' => insightweb_key_scrub( wp_strip_all_tags( $r->get_error_message() ), $value ),
		);
	}
	if ( is_array( $r ) && true === ( $r['ok'] ?? null ) ) { // A test that accepts the key and says what it checked (OpenAI's restricted key).
		$msg = trim( wp_strip_all_tags( (string) ( $r['message'] ?? '' ) ) );
		do_action( 'insightweb_key_test_passed', $id ); // The key passed: a read that needs it may turn on (ahrefs-read.php).
		return array(
			'ok'      => true,
			'message' => '' !== $msg ? insightweb_key_scrub( $msg, $value ) : __( 'OK', 'insightweb' ),
		);
	}
	if ( true === $r ) {
		do_action( 'insightweb_key_test_passed', $id ); // The key passed: a read that needs it may turn on (ahrefs-read.php).
		return array(
			'ok'      => true,
			'message' => __( 'OK', 'insightweb' ),
		);
	}
	// A bare string, null or anything else is not a checked answer, so the key is never marked OK on it.
	return array(
		'ok'      => false,
		'message' => __( 'The key test gave no clear answer, so the key is not marked OK. Check the key and try again.', 'insightweb' ),
	);
}

/**
 * Test the first key of a list that is set (the Connections "Check" for a key service).
 *
 * @param string[] $ids Key ids.
 * @return true|WP_Error
 */
function insightweb_key_test_first( array $ids ) {
	foreach ( $ids as $id ) {
		if ( '' !== insightweb_key( $id ) ) {
			$r = insightweb_key_test( $id );
			return $r['ok'] ? true : new WP_Error( 'insightweb_key_test', $r['message'] );
		}
	}
	return new WP_Error( 'insightweb_key_test', __( 'No key is set.', 'insightweb' ) );
}

/**
 * Request check for Test: nonce, then capability, then a known id.
 *
 * @param string   $id       Key id.
 * @param bool     $nonce_ok The nonce is valid.
 * @param bool     $can      The user may manage options.
 * @param string[] $known    Known key ids.
 * @return true|WP_Error
 */
function insightweb_key_test_request_ok( string $id, bool $nonce_ok, bool $can, array $known ) {
	if ( ! $nonce_ok ) {
		return new WP_Error( 'insightweb_bad_nonce', __( 'The page has expired. Reload it and try again.', 'insightweb' ), array( 'status' => 403 ) );
	}
	if ( ! $can ) {
		return new WP_Error( 'insightweb_forbidden', __( 'You are not allowed to do this.', 'insightweb' ), array( 'status' => 403 ) );
	}
	return in_array( $id, $known, true ) ? true : new WP_Error( 'insightweb_unknown_key', __( 'Unknown key.', 'insightweb' ), array( 'status' => 404 ) );
}

/**
 * A constant's value when it is defined and not empty, else ''.
 *
 * @param string $name Constant name.
 */
function insightweb_key_constant( string $name ): string {
	/** Filter: further constant names that hold this key (an earlier name), tried after the current one. */
	foreach ( (array) apply_filters( 'insightweb_key_constant_names', array( $name ), $name ) as $c ) {
		$c = (string) $c;
		if ( '' !== $c && defined( $c ) && '' !== (string) constant( $c ) ) {
			return (string) constant( $c );
		}
	}
	return '';
}

/**
 * A value saved in an option holding name => value, else ''.
 *
 * @param string $option Option name.
 * @param string $name   Key name.
 */
function insightweb_key_saved( string $option, string $name ): string {
	$saved = get_option( $option, array() );
	return is_array( $saved ) ? (string) ( $saved[ $name ] ?? '' ) : ''; // saved under the stored name.
}

/**
 * Where a key is set and its value: ['config' | 'insightweb' | '', value], first found wins.
 *
 * @param string $name Constant name, e.g. INSIGHTWEB_CLARITY_TOKEN.
 * @return array{0: string, 1: string}
 */
function insightweb_key_found( string $name ): array {
	$sources = array(
		'config'     => fn() => insightweb_key_constant( $name ),
		'insightweb' => fn() => insightweb_key_saved( INSIGHTWEB_KEYS_OPTION, $name ),
	);
	foreach ( $sources as $where => $read ) {
		$v = $read();
		if ( '' !== $v ) {
			return array( $where, $v );
		}
	}
	return array( '', '' );
}

/**
 * Where a key is set: 'config' (wp-config.php), 'insightweb' (Settings → Connections), 'old' (the old Kits → Keys) or ''.
 *
 * @param string $name Constant name, e.g. INSIGHTWEB_CLARITY_TOKEN.
 */
function insightweb_key_where( string $name ): string {
	return insightweb_key_found( $name )[0];
}

/**
 * A key's value: the wp-config.php constant, else InsightWeb's own, else the old Kits → Keys one, else ''. The old
 * place is read directly, also when the earlier Core plugin is off, so a key saved there keeps working until it is copied.
 *
 * @param string $name Constant name, e.g. INSIGHTWEB_CLARITY_TOKEN.
 */
function insightweb_key( string $name ): string {
	return insightweb_key_found( $name )[1];
}

/**
 * Where a key is set, as the Keys section says it ('' for the shell's own "Saved." / "None saved.").
 *
 * @param string $where insightweb_key_where().
 */
function insightweb_key_where_label( string $where ): string {
	return array(
		'config' => __( 'Set in wp-config.php, which wins: change it there.', 'insightweb' ),
	)[ $where ] ?? '';
}

/**
 * Sanitize callback of insightweb_keys. The form sends name => value (empty: keep what is saved) and __clear (names to
 * remove); a whole array from code (the copy command) is saved as given. Unknown names are dropped, values lose their
 * white space and are cut at 2,048 characters: the custom integration limit, so a value that the custom form accepted is
 * not cut on save (A13: it was cut at 512).
 *
 * @param mixed $value Value to store.
 */
function insightweb_keys_sanitize( $value ): array {
	$value = is_array( $value ) ? $value : array();
	$saved = get_option( INSIGHTWEB_KEYS_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	$clear = array_map( 'strval', (array) ( $value['__clear'] ?? array() ) );
	$out   = array();
	$kinds = array_map( fn( $e ) => (string) ( $e['kind'] ?? '' ), insightweb_key_registry() );
	foreach ( array_keys( insightweb_key_fields() ) as $name ) {
		if ( in_array( $name, $clear, true ) ) {
			continue;
		}
		$in = 'config' === insightweb_key_where( $name ) ? '' : ( $value[ $name ] ?? '' ); // wp-config.php wins: nothing typed is kept for it.
		$v  = is_scalar( $in ) ? mb_substr( (string) preg_replace( '/\s+/', '', sanitize_text_field( (string) $in ) ), 0, 2048 ) : '';
		if ( '' !== $v && 'url' === ( $kinds[ $name ] ?? '' ) && ( 0 !== strpos( $v, 'https://' ) || ! wp_http_validate_url( $v ) ) ) {
			$v = ''; // An address field takes an https address only (30 Nov 2026: a key pasted there was kept as the address).
		}
		if ( '' !== $v ) {
			$out[ $name ] = $v;
		} elseif ( isset( $saved[ $name ] ) && '' !== (string) $saved[ $name ] ) {
			$out[ $name ] = (string) $saved[ $name ]; // Left empty: the saved key stays.
		}
	}
	return $out;
}

add_action(
	'init',
	function () {
		// Registered for its sanitize callback (every update_option() goes through it). Not in REST (/wp/v2/settings), not
		// exported. The Keys section saves through the write-only route below.
		register_setting(
			'insightweb_keys',
			INSIGHTWEB_KEYS_OPTION,
			array(
				'type'              => 'object',
				'description'       => 'InsightWeb service keys (never shown).',
				'default'           => array(),
				'sanitize_callback' => 'insightweb_keys_sanitize',
				'show_in_rest'      => false,
			)
		);
	}
);

// Kept out of autoload: read only by the scheduled jobs and the Settings screen.
add_action(
	'add_option_' . INSIGHTWEB_KEYS_OPTION,
	function () {
		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( INSIGHTWEB_KEYS_OPTION, false );
		}
	}
);

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'insightweb keys',
		/**
		 * Where InsightWeb's service keys are set. Never prints a value.
		 */
		function ( $args, $assoc ) {
			foreach ( array_keys( insightweb_key_fields() ) as $name ) {
				$where = insightweb_key_where( $name );
				WP_CLI::log( $name . ': set ' . ( '' === $where ? 'no' : 'yes (' . $where . ')' ) );
			}
		}
	);
}

/**
 * Diagnostic check for an external service connection status.
 *
 * @param string $name Service constant name (e.g. INSIGHTWEB_CLARITY_TOKEN, INSIGHTWEB_BING_WEBMASTER_KEY, INSIGHTWEB_PSI_KEY).
 * @return array{status: string, label: string, detail: string}
 */
function insightweb_check_service_status( string $name ): array {
	$val = insightweb_key( $name );
	if ( '' === $val ) {
		return array(
			'status' => 'not_configured',
			'label'  => __( 'Not set', 'insightweb' ),
			'detail' => '',
		);
	}

	$src_map = array(
		'INSIGHTWEB_CLARITY_TOKEN'      => 'clarity',
		'INSIGHTWEB_BING_WEBMASTER_KEY' => 'bing',
		'INSIGHTWEB_PSI_KEY'            => 'psi',
	);

	if ( isset( $src_map[ $name ] ) ) {
		$src = $src_map[ $name ];
		if ( function_exists( 'insightweb_si_rising_blocked' ) && insightweb_si_rising_blocked( $src ) ) {
			return array(
				'status' => 'quota_exceeded',
				'label'  => __( 'Quota Exceeded', 'insightweb' ),
				'detail' => __( 'Upstream service reported rate limit or quota exceeded (HTTP 429).', 'insightweb' ),
			);
		}
		if ( function_exists( 'insightweb_si_run_problem' ) ) {
			$err = insightweb_si_run_problem( $src );
			if ( $err ) {
				if ( preg_match( '/(401|403|unauthorized|forbidden|invalid key|bad token)/i', $err ) ) {
					return array(
						'status' => 'invalid_key',
						'label'  => __( 'Invalid Key', 'insightweb' ),
						'detail' => $err,
					);
				}
				if ( preg_match( '/(429|quota|rate limit)/i', $err ) ) {
					return array(
						'status' => 'quota_exceeded',
						'label'  => __( 'Quota Exceeded', 'insightweb' ),
						'detail' => $err,
					);
				}
			}
		}
	} elseif ( 0 === strpos( $name, 'INSIGHTWEB_GOOGLE_ALERTS_FEED_' ) ) {
		if ( ! filter_var( $val, FILTER_VALIDATE_URL ) || false === strpos( $val, 'google.com/alerts/feeds' ) ) {
			return array(
				'status' => 'invalid_key',
				'label'  => __( 'Invalid URL', 'insightweb' ),
				'detail' => __( 'Expected a valid Google Alerts RSS feed URL.', 'insightweb' ),
			);
		}
	}

	return array(
		'status' => 'saved',
		'label'  => __( 'Saved', 'insightweb' ),
		'detail' => __( 'Saved. Use Test to try it.', 'insightweb' ),
	);
}

/**
 * The Keys section's data: per key its label, help and where it is set. Never a value.
 *
 * @return array{keys: array<int, array{name: string, label: string, help: string, where: string, state: string, status: string, statusLabel: string, statusDetail: string}>}
 */
function insightweb_keys_payload(): array {
	$out = array();
	foreach ( insightweb_key_registry() as $name => $e ) {
		$where  = insightweb_key_where( $name );
		$status = insightweb_check_service_status( $name );
		$conn   = function_exists( 'insightweb_connections' ) ? ( insightweb_connections()[ $e['used_by'] ]['label'] ?? '' ) : '';
		$out[]  = array(
			'name'         => $name,
			'label'        => $e['label'],
			'help'         => $e['help'],
			'usedBy'       => (string) $conn,
			'testable'     => is_callable( $e['test'] ),
			'kind'         => $e['kind'],
			'where'        => $where,
			'state'        => insightweb_key_where_label( $where ),
			'status'       => $status['status'],
			'statusLabel'  => $status['label'],
			'statusDetail' => $status['detail'],
		);
	}
	return array( 'keys' => $out );
}

add_action(
	'admin_post_insightweb_save_keys',
	function () {
		if ( isset( $_POST['insightweb_test'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- insightweb_key_test_post() checks the nonce.
			insightweb_key_test_post();
		}
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_keys_save' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above via check_admin_referer.
		$keys  = isset( $_POST['keys'] ) ? (array) map_deep( wp_unslash( $_POST['keys'] ), 'sanitize_text_field' ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above via check_admin_referer.
		$clear = isset( $_POST['clear'] ) ? (array) map_deep( wp_unslash( $_POST['clear'] ), 'sanitize_text_field' ) : array();
		$in    = array();
		$known = array_keys( insightweb_key_fields() );
		foreach ( $keys as $name => $value ) {
			if ( in_array( (string) $name, $known, true ) && is_string( $value ) && 'config' !== insightweb_key_where( (string) $name ) ) {
				$in[ (string) $name ] = $value;
			}
		}
		$in['__clear'] = array_values( array_intersect( array_map( 'strval', $clear ), $known ) );
		update_option( INSIGHTWEB_KEYS_OPTION, $in, false );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above via check_admin_referer.
		$extra = isset( $_POST['iw_extra'] ) ? (array) map_deep( wp_unslash( $_POST['iw_extra'] ), 'sanitize_text_field' ) : array();
		/** Action: a row's own settings, posted with the keys (iw_extra[<group>][...]); the nonce and capability are already checked. */
		do_action( 'insightweb_keys_extra_saved', $extra );
		$from = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['_wp_http_referer'] ?? '' ) ), '' );
		// What the admin sees: "Saved." when what was typed is stored, or a plain sentence when a typed value was not kept (an address that is not https, a field of spaces).
		$dropped = array();
		$typed   = 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above; read only to see whether something was typed.
		$raw = isset( $_POST['keys'] ) && is_array( $_POST['keys'] ) ? wp_unslash( $_POST['keys'] ) : array();
		foreach ( $raw as $name => $value ) {
			if ( ! in_array( (string) $name, $known, true ) || 'config' === insightweb_key_where( (string) $name ) || ! is_string( $value ) || '' === $value ) {
				continue; // nothing typed in this field
			}
			$label = (string) ( insightweb_key_fields()[ $name ][0] ?? $name );
			$want  = mb_substr( (string) preg_replace( '/\s+/', '', sanitize_text_field( $value ) ), 0, 2048 );
			++$typed;
			if ( '' === $want || insightweb_key( (string) $name ) !== $want ) {
				$dropped[] = $label; // spaces only, or an address that is not https
			}
		}
		$to = add_query_arg( 'saved', 'keys', '' !== $from ? $from : admin_url( 'admin.php?page=insightweb&tab=settings' ) );
		if ( $dropped ) {
			/* translators: %s: the names of the fields, such as "Clarity token". */
			$to = add_query_arg( 'iw_conn', 'error:' . rawurlencode( sprintf( __( 'Not saved: %s. An address must start with https://, and a key cannot be only spaces.', 'insightweb' ), implode( ', ', $dropped ) ) ), $to );
		} elseif ( $typed ) {
			$to = add_query_arg( 'iw_conn', 'saved', $to );
		}
		$row = isset( $_POST['iw_row'] ) ? sanitize_key( wp_unslash( $_POST['iw_row'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above via check_admin_referer.
		if ( '' !== $row ) {
			$to = add_query_arg( 'iw_row', $row, $to ); // that row is marked, as after an added integration
		}
		wp_safe_redirect( $to );
		exit;
	}
);

/** The key names a Connections row owns: the ones it lists plus every registry key that names it as its reader. */
function insightweb_conn_key_names( string $conn_id, array $listed = array() ): array {
	$names = array_map( 'strval', $listed );
	foreach ( insightweb_key_registry() as $name => $e ) {
		if ( (string) ( $e['used_by'] ?? '' ) === $conn_id ) {
			$names[] = (string) $name;
		}
	}
	return array_values( array_intersect( array_unique( $names ), array_keys( insightweb_key_fields() ) ) );
}

/**
 * The key fields of one Connections row: a small form (no key: the field and Save; a saved key: \"Saved\", and the row's Check and Disconnect act on it) posting to the same handler as
 * the former credentials table. Never prints a value. Open when no key is saved yet.
 */
function insightweb_conn_key_form( string $conn_id, array $names, bool $needs_key = true, bool $focus = false, string $row_tone = '' ): string {
	if ( ! current_user_can( 'manage_options' ) || ! $names ) {
		return '';
	}
	$want_open = $focus; // Edit credentials asked for these settings: they open, even with a saved key (no field to show).
	$registry = insightweb_key_registry();
	$fields   = insightweb_key_fields();
	$last     = get_transient( 'insightweb_keytest_' . get_current_user_id() );
	$any      = false;
	$rows     = '';
	foreach ( $names as $name ) {
		$where = insightweb_key_where( $name );
		$any   = $any || '' !== $where;
		$note  = is_array( $last ) && ( $last['id'] ?? '' ) === $name ? ' ' . insightweb_pill( $last['ok'] ? 'success' : 'error', (string) $last['message'] ) : '';
		$field_id = 'iw-key-' . strtolower( $name );
		$help     = ! empty( $registry[ $name ]['help_in_view'] ) ? '' : insightweb_help_tip( (string) ( $registry[ $name ]['help'] ?? '' ), 'iw-tip-' . strtolower( $name ), (string) $fields[ $name ][0] );
		$rows    .= '<div class="insightweb-keyrow' . ( '' !== $help ? ' insightweb-helptip-host' : '' ) . '"><label class="insightweb-keyrow__label" for="' . esc_attr( $field_id ) . '">' . esc_html( $fields[ $name ][0] ) . '</label>' . $help;
		if ( 'config' === $where ) {
			$rows .= '<span class="insightweb-help">' . insightweb_icon( 'lock' ) . ' ' . esc_html__( 'Defined in wp-config.php', 'insightweb' ) . '</span>';
		} elseif ( 1 === preg_match( '/_(URL(?:_\d+)?|FEED_\d+)$/', $name ) ) {
			$cur_url = 'insightweb' === $where ? insightweb_key( $name ) : '';
			$rows   .= '<input type="url" id="' . esc_attr( $field_id ) . '" name="keys[' . esc_attr( $name ) . ']" class="insightweb-key-input" value="' . esc_attr( $cur_url ) . '" placeholder="https://" spellcheck="false"' . ( $focus ? ' autofocus' : '' ) . '><!--iw-save-->';
			$focus   = false; // only the first field takes the focus
		} else {
			$ph    = 'insightweb' === $where ? __( 'Saved · paste to replace…', 'insightweb' ) : __( 'Paste key…', 'insightweb' );
			$rows .= insightweb_secret_input( 'keys[' . $name . ']', $field_id, (string) $fields[ $name ][0], $ph, $focus ? ' autofocus' : '' ) . '<!--iw-save-->';
			$focus = false; // only the first field takes the focus
		}
		$extra = is_callable( $registry[ $name ]['extra'] ?? null ) ? (string) call_user_func( $registry[ $name ]['extra'], $registry[ $name ] ) : '';
		$rows .= $note . '</div>' . $extra;
	}
	$all_urls = true;
	foreach ( $names as $name ) {
		if ( 1 !== preg_match( '/_(URL(?:_\d+)?|FEED_\d+)$/', $name ) ) {
			$all_urls = false;
			break;
		}
	}
	$save_label = $all_urls ? __( 'Save URLs', 'insightweb' ) : __( 'Save key', 'insightweb' );
	// One Save per form: inline on the key line for single-field rows, or in its own actions row for multi-field rows.
	$at = strrpos( $rows, '<!--iw-save-->' );
	if ( false !== $at ) {
		if ( count( $names ) > 1 ) {
			$rows = str_replace( '<!--iw-save-->', '', $rows ) . '<p class="insightweb-actions">' . insightweb_submit( $save_label, 'save', 'primary' ) . '</p>';
		} else {
			$rows = substr_replace( $rows, insightweb_submit( $save_label, 'save', 'primary' ), $at, strlen( '<!--iw-save-->' ) );
		}
	}
	$rows = str_replace( '<!--iw-save-->', '', $rows );
	$open = $want_open || ( is_array( $last ) && in_array( (string) ( $last['id'] ?? '' ), $names, true ) );
	$checks  = defined( 'INSIGHTWEB_CHECKS_OPTION' ) ? get_option( INSIGHTWEB_CHECKS_OPTION, array() ) : array();
	$chk     = is_array( $checks ) ? ( $checks[ $conn_id ] ?? null ) : null;
	if ( $any && is_array( $chk ) && isset( $chk['ok'] ) ) {
		$summary = ! empty( $chk['ok'] ) ? __( 'Key settings · verified', 'insightweb' ) : __( 'Key settings · check failed', 'insightweb' );
	} elseif ( $any && 'ok' === $row_tone ) {
		$summary = __( 'Key settings · verified', 'insightweb' );
	} else {
		$summary = $any ? __( 'Key settings · saved', 'insightweb' ) : __( 'Add API key', 'insightweb' );
	}
	$ref_url = add_query_arg( 'section', 'connections', insightweb_si_url( 'settings' ) ) . '#iw-row-' . $conn_id;
	return '<details class="insightweb-row__keys"' . ( $open ? ' open' : '' ) . '><summary class="insightweb-row__keys-summary">' . esc_html( $summary ) . '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. wp_nonce_field( 'insightweb_keys_save', '_wpnonce', false, false ) . '<input type="hidden" name="action" value="insightweb_save_keys"><input type="hidden" name="iw_row" value="' . esc_attr( $conn_id ) . '"><button type="submit" name="submit" value="1" class="screen-reader-text" tabindex="-1" aria-hidden="true"></button><input type="hidden" name="_wp_http_referer" value="' . esc_attr( $ref_url ) . '">'
		. $rows . '</form></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/**
 * Renders any key in insightweb_key_fields() not already owned by a Connections row (e.g. Context.dev, Amplitude,
 * Hotjar) as its own Connections list row so no saved key disappears from the UI.
 *
 * @param string $key_focus Optional row id to auto-open.
 * @return string HTML <li> rows.
 */
function insightweb_conn_other_key_rows_html( string $key_focus = '' ): string {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$registry = insightweb_key_registry();
	$conns    = function_exists( 'insightweb_connections' ) ? insightweb_connections() : array();
	$last     = get_transient( 'insightweb_keytest_' . get_current_user_id() );
	$status_pill = array(
		'saved'          => array( 'success', 'success' ),
		'invalid_key'    => array( 'error', 'error' ),
		'quota_exceeded' => array( 'warning', 'warning' ),
		'not_configured' => array( 'neutral', 'minus' ),
	);
	$out = '';
	foreach ( insightweb_key_fields() as $name => $f ) {
		$used = (string) ( $registry[ $name ]['used_by'] ?? '' );
		if ( 0 === strpos( $used, 'custom-' ) || ( '' !== $used && isset( $conns[ $used ] ) ) ) {
			continue; // shown in its own Connections row
		}
		$slug      = '' !== $used ? $used : strtolower( preg_replace( '/^INSIGHTWEB_/', '', (string) preg_replace( '/_(API_)?(KEY|TOKEN|SECRET|ID)$/', '', $name ) ) );
		$where     = insightweb_key_where( $name );
		$diag      = insightweb_check_service_status( $name );
		$pill      = $status_pill[ $diag['status'] ] ?? $status_pill['not_configured'];
		$test_note = is_array( $last ) && ( $last['id'] ?? '' ) === $name ? ' ' . insightweb_pill( $last['ok'] ? 'success' : 'error', (string) $last['message'] ) : '';
		$extra     = is_callable( $registry[ $name ]['extra'] ?? null ) ? (string) call_user_func( $registry[ $name ]['extra'], $registry[ $name ] ) : '';
		$has_extra = '' !== $extra;
		$open      = ( '' !== $key_focus && $key_focus === $slug ) || ( is_array( $last ) && ( $last['id'] ?? '' ) === $name );
		$summary   = '' !== $where ? __( 'Key settings · saved', 'insightweb' ) : __( 'Add API key', 'insightweb' );

		$field_id = 'iw-key-' . strtolower( $name );
		$help_txt = (string) ( $f[1] ?? '' );
		$in_view  = ! empty( $registry[ $name ]['help_in_view'] );
		$tip      = ( ! $in_view && '' !== $help_txt ) ? insightweb_help_tip( $help_txt, 'iw-tip-' . strtolower( $name ), (string) $f[0] ) : '';

		$ref_url = add_query_arg( 'section', 'connections', insightweb_si_url( 'settings' ) ) . '#iw-row-' . $slug;
		$form  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$form .= wp_nonce_field( 'insightweb_keys_save', '_wpnonce', false, false );
		$form .= '<input type="hidden" name="action" value="insightweb_save_keys">';
		$form .= '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( $ref_url ) . '">';
		$form .= '<button type="submit" name="submit" value="1" class="screen-reader-text" tabindex="-1" aria-hidden="true"></button>';
		$form .= '<div class="insightweb-keyrow"><label class="insightweb-keyrow__label" for="' . esc_attr( $field_id ) . '">' . esc_html( (string) $f[0] ) . '</label>';
		if ( 'config' === $where ) {
			$form .= '<span class="insightweb-help">' . insightweb_icon( 'lock' ) . ' ' . esc_html__( 'Defined in wp-config.php', 'insightweb' ) . '</span>';
		} else {
			$ph    = 'insightweb' === $where ? __( 'Saved · paste to replace…', 'insightweb' ) : __( 'Paste key…', 'insightweb' );
			$form .= insightweb_secret_input( 'keys[' . $name . ']', $field_id, (string) $f[0], $ph );
			$form .= insightweb_submit( __( 'Save key', 'insightweb' ), 'save', 'primary' );
		}
		$form .= '</div>' . $extra;
		if ( $has_extra && 'config' === $where ) {
			$form .= '<p class="insightweb-actions">' . insightweb_submit( __( 'Save settings', 'insightweb' ), 'save', 'primary' ) . '</p>';
		}
		$form .= '</form>';

		$actions = '';
		if ( '' !== $where && is_callable( $registry[ $name ]['test'] ?? null ) ) {
			$actions .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php?action=insightweb_key_test' ) ) . '">'
				. wp_nonce_field( 'insightweb_keys_save', '_wpnonce', false, false )
				. '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( $ref_url ) . '">'
				. '<input type="hidden" name="insightweb_test" value="' . esc_attr( $name ) . '">'
				. insightweb_btn( __( 'Test', 'insightweb' ), 'test', array( 'type' => 'submit', 'size' => 'sm' ) )
				. '</form>';
		}
		if ( 'insightweb' === $where ) {
			$actions .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
				. wp_nonce_field( 'insightweb_keys_save', '_wpnonce', false, false )
				. '<input type="hidden" name="action" value="insightweb_save_keys">'
				. '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( $ref_url ) . '">'
				. '<input type="hidden" name="clear[]" value="' . esc_attr( $name ) . '">'
				. insightweb_btn( __( 'Disconnect', 'insightweb' ), 'unplug', array( 'type' => 'submit', 'size' => 'sm' ) )
				. '</form>';
		}

		$desc = ( $in_view && '' !== $help_txt ? '<p class="insightweb-row__desc insightweb-row__help">' . esc_html( $help_txt ) . '</p>' : '' )
			. '<p class="insightweb-row__desc"><code>' . esc_html( $name ) . '</code>' . ( '' !== $where ? ' · ' . esc_html( ucfirst( $where ) ) : '' ) . '</p>';
		$out .= '<li class="insightweb-row" id="iw-row-' . esc_attr( $slug ) . '"><span class="insightweb-row__mark">' . insightweb_brand_chip( $slug, (string) $f[0] ) . '</span>';
		$out .= '<div class="insightweb-row__main"><h3 class="insightweb-row__name' . ( '' !== $tip ? ' insightweb-helptip-host' : '' ) . '">' . esc_html( (string) $f[0] ) . $tip . '</h3>' . $desc . '</div>';
		$out .= '<details class="insightweb-row__keys"' . ( $open ? ' open' : '' ) . '><summary class="insightweb-row__keys-summary">' . esc_html( $summary ) . '</summary>' . $form . '</details>';
		$out .= '<div class="insightweb-row__status">' . insightweb_pill( $pill[0], (string) $diag['label'], $pill[1] ) . $test_note . '</div>';
		$out .= '<div class="insightweb-row__actions">' . $actions . '</div></li>';
	}
	return $out;
}

/**
 * The Test button of the Keys table: runs that key's test and shows the result under it. The nonce is the table's own.
 * The button sits inside the keys form, whose hidden action field is insightweb_save_keys and wins over a formaction
 * query, so the save handler hands a Test click on to this function.
 */
function insightweb_key_test_post(): void {
	$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
	$id    = isset( $_POST['insightweb_test'] ) ? sanitize_text_field( wp_unslash( $_POST['insightweb_test'] ) ) : '';
	$ok    = insightweb_key_test_request_ok( $id, (bool) wp_verify_nonce( $nonce, 'insightweb_keys_save' ), current_user_can( 'manage_options' ), array_keys( insightweb_key_registry() ) );
	if ( is_wp_error( $ok ) ) {
		wp_die( esc_html( $ok->get_error_message() ), '', array( 'response' => (int) ( $ok->get_error_data()['status'] ?? 403 ) ) );
	}
	$res = insightweb_key_test( $id );
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above (insightweb_key_test_request_ok).
	$typed = isset( $_POST['keys'] ) && is_array( $_POST['keys'] ) && '' !== implode( '', array_map( 'trim', array_map( 'strval', array_filter( wp_unslash( $_POST['keys'] ), 'is_scalar' ) ) ) );
	if ( $typed ) { // Check runs the test of the saved key and saves nothing: say so, so a typed value is not lost without a word
		$res['message'] = trim( (string) $res['message'] . ' ' . __( 'What you typed in another field was not saved. Press Save credentials to keep it.', 'insightweb' ) );
	}
	set_transient( 'insightweb_keytest_' . get_current_user_id(), array( 'id' => $id ) + $res, 60 );
	wp_safe_redirect( insightweb_si_url( 'settings' ) . '#iw-keys' );
	exit;
}
add_action( 'admin_post_insightweb_key_test', 'insightweb_key_test_post' );
