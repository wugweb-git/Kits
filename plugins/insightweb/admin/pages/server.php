<?php
/**
 * Server tab (owner, 3 Nov 2026): what the server itself sees, aggregate counts only, kept for good (nothing is deleted).
 *
 * - The host gives this account no access log (only PHP error logs), so bandwidth and requests the CDN answers are
 *   not available here; hPanel shows them. What is counted:
 *   - AI and search crawler requests per bot, by user agent, for requests that reach WordPress. Pages the CDN or the
 *     server's LiteSpeed page cache answer from a stored copy never reach WordPress, so these are lower bounds until
 *     those caches let crawlers through (docs/cdn.md (not in this repo), step C).
 *   - 4xx and 5xx answers WordPress gave to front-end requests (not wp-admin, cron or the REST API), with the top
 *     addresses (path only, no query string).
 *   - PHP errors per day by kind from this domain's PHP error logs (the same files as the daily error count,
 *     error-count.php), with the most frequent messages.
 * - Visitors by country and shortened IP address: visitors.php.
 * - No full IP address, full user agent or query string is stored; a crawler is kept only as its name.
 * - Counts are kept in one option per day (insightweb_srv_YYYYMMDD, site time zone, not autoloaded); a request is written
 *   only when it is a listed crawler or a 4xx/5xx answer. The daily run (insightweb_si_daily) adds yesterday's PHP errors.
 *   Every day is kept (owner, 3 Nov 2026: nothing is dropped).
 * - Speed and AI visibility are checked automatically every morning: selfcheck.php.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_SRV_URLS = 100; // distinct addresses kept per day and kind; more are counted as "(other)".

/**
 * The crawler watch list (owner, 3 Nov 2026), as name => user-agent token, matched case-insensitively; the first match
 * wins, so the more specific tokens come first. Every name always has a row on the tab, with 0 when it made no
 * requests. An empty token is a robots.txt name only (Google-Extended, Applebot-Extended: Google and Apple crawl with
 * Googlebot and Applebot), which never visits and so is never counted.
 *
 * @return array<string,string>
 */
function insightweb_si_srv_bots(): array {
	return (array) apply_filters(
		'insightweb_si_srv_bots',
		array(
			'OAI-SearchBot'         => 'OAI-SearchBot',
			'ChatGPT-User'          => 'ChatGPT-User',
			'GPTBot'                => 'GPTBot',
			'Claude-User'           => 'Claude-User',
			'Claude-SearchBot'      => 'Claude-SearchBot',
			'ClaudeBot'             => 'ClaudeBot',
			'Perplexity-User'       => 'Perplexity-User',
			'PerplexityBot'         => 'PerplexityBot',
			'MistralAI-User'        => 'MistralAI-User',
			'cohere-ai'             => 'cohere-ai',
			'YouBot'                => 'YouBot',
			'Google-InspectionTool' => 'Google-InspectionTool',
			'GoogleOther'           => 'GoogleOther',
			'Googlebot'             => 'Googlebot',
			'Google-Extended'       => '',
			'Bingbot'               => 'bingbot',
			'Applebot'              => 'Applebot',
			'Applebot-Extended'     => '',
			'Amazonbot'             => 'Amazonbot',
			'DuckDuckBot'           => 'DuckDuckBot',
			'YandexBot'             => 'YandexBot',
			'Baiduspider'           => 'Baiduspider',
			'meta-externalagent'    => 'meta-externalagent',
			'meta-webindexer'       => 'meta-webindexer',
			'Bytespider'            => 'Bytespider',
			'CCBot'                 => 'CCBot',
			'PetalBot'              => 'PetalBot',
			'Diffbot'               => 'Diffbot',
		)
	);
}

/**
 * The brand and the kind of a crawler: [ brand slug, kind label ]. The brand slug is the one insightweb_brand_icon() resolves
 * (the owner's logo from the Media Library, else a monogram); an unknown crawler gets '' and the generic bot icon.
 * Kinds: AI (assistants and model trainers), Search (search engines), SEO tool, or '' when not known. Filter insightweb_crawler_brand.
 *
 * @param string $name Crawler name as on the watch list.
 * @return array{0: string, 1: string}
 */
function insightweb_crawler_brand( string $name ): array {
	$n   = strtolower( $name );
	$map = array(
		'oai-' => array( 'openai', 'AI' ), 'chatgpt' => array( 'openai', 'AI' ), 'gptbot' => array( 'openai', 'AI' ), 'claude' => array( 'anthropic', 'AI' ),
		'perplexity' => array( 'perplexity', 'AI' ), 'mistral' => array( 'mistral', 'AI' ), 'cohere' => array( 'cohere', 'AI' ), 'youbot' => array( 'youcom', 'AI' ),
		'google-extended' => array( 'google', 'AI' ), 'google' => array( 'google', 'Search' ), 'bingbot' => array( 'bing', 'Search' ), 'applebot-extended' => array( 'apple', 'AI' ), 'applebot' => array( 'apple', 'Search' ),
		'amazonbot' => array( 'amazon', 'AI' ), 'duckduck' => array( 'duckduckgo', 'Search' ), 'yandex' => array( 'yandex', 'Search' ), 'baidu' => array( 'baidu', 'Search' ),
		'meta-' => array( 'meta', 'AI' ), 'bytespider' => array( 'bytedance', 'AI' ), 'ccbot' => array( 'commoncrawl', 'AI' ), 'petalbot' => array( 'huawei', 'Search' ), 'diffbot' => array( 'diffbot', 'AI' ),
		'semrush' => array( 'semrush', 'SEO tool' ), 'ahrefs' => array( 'ahrefs', 'SEO tool' ),
	);
	$out = array( '', '' );
	foreach ( $map as $k => $v ) {
		if ( 0 === strpos( $n, $k ) || ( 'google' === $k && false !== strpos( $n, 'google' ) ) ) {
			$out = $v;
			break;
		}
	}
	return (array) apply_filters( 'insightweb_crawler_brand', $out, $name );
}

/**
 * The crawler a user agent belongs to, or ''.
 *
 * @param string $ua User agent.
 */
function insightweb_si_srv_bot( string $ua ): string {
	if ( '' === $ua ) {
		return '';
	}
	foreach ( insightweb_si_srv_bots() as $name => $token ) {
		if ( '' !== (string) $token && false !== stripos( $ua, (string) $token ) ) {
			return (string) $name;
		}
	}
	return '';
}

/**
 * Option name for a day.
 *
 * @param string $ymd Day as Ymd (site time zone).
 */
function insightweb_si_srv_key( string $ymd ): string {
	return 'insightweb_srv_' . preg_replace( '/\D/', '', $ymd );
}

/**
 * Add one to a counted address, keeping at most INSIGHTWEB_SI_SRV_URLS per kind.
 *
 * @param array  $urls Address => count (changed in place).
 * @param string $path Path.
 */
function insightweb_si_srv_tally( array &$urls, string $path ): void {
	if ( ! isset( $urls[ $path ] ) && count( $urls ) >= INSIGHTWEB_SI_SRV_URLS ) {
		$path = '(other)';
	}
	$urls[ $path ] = (int) ( $urls[ $path ] ?? 0 ) + 1;
}

/**
 * The kind of an AI crawler: training (model builders), search (answers that cite sites), user (a fetch an assistant
 * makes for one user), or '' for every other crawler. Filter insightweb_ai_bot_kinds (name => kind).
 *
 * @param string $bot Crawler name as on the watch list.
 */
function insightweb_ai_bot_kind( string $bot ): string {
	$kinds = (array) apply_filters(
		'insightweb_ai_bot_kinds',
		array(
			'GPTBot'              => 'training',
			'ClaudeBot'           => 'training',
			'CCBot'               => 'training',
			'Bytespider'          => 'training',
			'meta-externalagent'  => 'training',
			'cohere-ai'           => 'training',
			'Diffbot'             => 'training',
			'OAI-SearchBot'       => 'search',
			'Claude-SearchBot'    => 'search',
			'PerplexityBot'       => 'search',
			'YouBot'              => 'search',
			'meta-webindexer'     => 'search',
			'ChatGPT-User'        => 'user',
			'Claude-User'         => 'user',
			'Perplexity-User'     => 'user',
			'MistralAI-User'      => 'user',
		)
	);
	return '' !== $bot ? (string) ( $kinds[ $bot ] ?? '' ) : '';
}

/**
 * Count one AI crawler visit to a path in a day. Only a listed AI crawler changes the day, and only its ai_urls key;
 * every other key is left as it is. Paths are kept as sent (no query string), at most INSIGHTWEB_SI_SRV_URLS per kind.
 *
 * @param array  $day  The day's option value.
 * @param string $bot  Crawler name, or '' for an ordinary visitor.
 * @param string $path Path of the request.
 * @return array The day, changed only for an AI crawler.
 */
function insightweb_si_srv_ai_tally( array $day, string $bot, string $path ): array {
	$kind = insightweb_ai_bot_kind( $bot );
	if ( '' === $kind ) {
		return $day;
	}
	$day['ai_urls']          = (array) ( $day['ai_urls'] ?? array() );
	$day['ai_urls'][ $kind ] = (array) ( $day['ai_urls'][ $kind ] ?? array() );
	insightweb_si_srv_tally( $day['ai_urls'][ $kind ], $path );
	return $day;
}

/**
 * Per path, the AI crawler counts over the days: path => [ training, search, user, last ] (last = newest day seen).
 *
 * @param array<string,array> $days Ymd => day.
 * @return array<string,array{training:int,search:int,user:int,last:string}>
 */
function insightweb_ai_crawl_rows( array $days ): array {
	ksort( $days );
	$out = array();
	foreach ( $days as $ymd => $day ) {
		foreach ( (array) ( $day['ai_urls'] ?? array() ) as $kind => $paths ) {
			if ( ! in_array( $kind, array( 'training', 'search', 'user' ), true ) ) {
				continue;
			}
			foreach ( (array) $paths as $path => $n ) {
				$path = (string) $path;
				if ( ! isset( $out[ $path ] ) ) {
					$out[ $path ] = array( 'training' => 0, 'search' => 0, 'user' => 0, 'last' => '' );
				}
				$out[ $path ][ $kind ] += (int) $n;
				$out[ $path ]['last']   = (string) $ymd;
			}
		}
	}
	return $out;
}

/** The path of this request, without its query string (at most 200 characters). */
function insightweb_si_srv_request_path(): string {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	return '' !== $path ? mb_substr( $path, 0, 200 ) : '/';
}

/** At the end of a front-end request: count a listed crawler, and a 4xx or 5xx answer. */
function insightweb_si_srv_count(): void {
	if ( is_admin() || wp_doing_cron() || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	$bot  = insightweb_si_srv_bot( $ua );
	$code = (int) http_response_code();
	$rest = defined( 'REST_REQUEST' ) && REST_REQUEST;
	$bad  = ! $rest && $code >= 400 && $code < 600;
	if ( '' === $bot && ! $bad ) {
		return; // most requests: nothing written.
	}
	$key = insightweb_si_srv_key( wp_date( 'Ymd' ) );
	$day = get_option( $key, array() );
	$day = is_array( $day ) ? $day : array();
	if ( '' !== $bot ) {
		$day['bots'][ $bot ] = (int) ( $day['bots'][ $bot ] ?? 0 ) + 1;
		$day                 = insightweb_si_srv_ai_tally( $day, $bot, insightweb_si_srv_request_path() );
	}
	if ( $bad ) {
		$kind                  = $code >= 500 ? '5xx' : '4xx';
		$day['codes'][ $kind ] = (int) ( $day['codes'][ $kind ] ?? 0 ) + 1;
		$uri                   = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path                  = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$path                  = '' !== $path ? mb_substr( $path, 0, 200 ) : '/';
		$day['urls'][ $kind ]  = (array) ( $day['urls'][ $kind ] ?? array() );
		insightweb_si_srv_tally( $day['urls'][ $kind ], ( '4xx' === $kind && 404 !== $code ? $code . ' ' : '' ) . $path );
	}
	update_option( $key, $day, false );
}
add_action( 'shutdown', 'insightweb_si_srv_count', 0 );

/**
 * PHP errors on one day (site time zone) by kind, with the most frequent messages, from this domain's PHP error logs.
 *
 * @param string $ymd Day as Ymd.
 * @return array{status:string,kinds:array<string,int>,top:array<string,int>}
 */
function insightweb_si_srv_php_errors( string $ymd ): array {
	$out = array(
		'status'  => 'not_found',
		'kinds'   => array(),
		'top'     => array(),
		'callers' => array(),
	);
	require_once INSIGHTWEB_DIR . 'includes/functions/error-log.php'; // InsightWeb's own log reader.
	$tz    = wp_timezone();
	$start = ( new DateTimeImmutable( $ymd . ' 00:00:00', $tz ) )->getTimestamp();
	$end   = $start + DAY_IN_SECONDS;
	$res   = insightweb_errlog_resolve( insightweb_errlog_php_candidates() );
	if ( empty( $res['files'] ) ) {
		$out['status'] = ! empty( $res['unreadable'] ) ? 'unreadable' : 'not_found';
		return $out;
	}
	$kinds   = array();
	$top     = array();
	$callers = array();
	foreach ( (array) $res['files'] as $f ) {
		if ( (int) filemtime( $f ) < $start ) {
			continue;
		}
		insightweb_errlog_each_line(
			$f,
			function ( $line ) use ( $start, $end, &$kinds, &$top, &$callers ) {
				if ( '[' !== substr( $line, 0, 1 ) || ! preg_match( '/^\[([^\]]+)\]\s*(.*)$/', $line, $m ) ) {
					return;
				}
				$t = (int) strtotime( $m[1] );
				if ( $t < $start || $t >= $end ) {
					return;
				}
				$msg = $m[2];
				if ( preg_match( '/^PHP (Fatal error|Parse error|Warning|Notice|Deprecated):\s*(.*)$/', $msg, $k ) ) {
					$kind = $k[1];
					$msg  = $k[2];
				} elseif ( 0 === strpos( $msg, 'WordPress database error' ) ) {
					$kind = 'Database error';
					$by   = insightweb_si_srv_db_caller( $msg ); // the call stack names who ran the query: kept apart from the message.
					if ( '' !== $by ) {
						insightweb_errlog_tally( $callers, $by );
					}
					$msg = preg_replace( '/^WordPress database error\s*| made by (?:(?! made by ).)*$/', '', $msg ); // drop the label and the call stack from the message itself.
				} else {
					$kind = 'Other';
				}
				$kinds[ $kind ] = (int) ( $kinds[ $kind ] ?? 0 ) + 1;
				insightweb_errlog_tally( $top, insightweb_errlog_clean_message( $kind . ': ' . $msg ) );
			}
		);
	}
	$out['status']  = 'ok';
	$out['kinds']   = $kinds;
	$out['top']     = insightweb_errlog_top( $top );
	$out['callers'] = insightweb_errlog_top( $callers );
	return $out;
}

/**
 * Who ran a failed query: the last three calls of the "made by ..." stack WordPress writes after a database error
 * (the innermost calls ran the query). Empty when the line has no stack.
 *
 * @param string $msg Log message starting "WordPress database error".
 */
function insightweb_si_srv_db_caller( string $msg ): string {
	if ( ! preg_match( '/ made by ((?:(?! made by ).)+)$/', $msg, $m ) ) { // the last "made by": a query's own text may contain the words.
		return '';
	}
	$calls = array_filter( array_map( 'trim', explode( ', ', $m[1] ) ) );
	return mb_substr( implode( ' > ', array_slice( $calls, -3 ) ), 0, 240 );
}

/**
 * A PHP error message as HTML, with its file:line. A file of this site's own plugins or themes links to that line in
 * the public repository (the live branch); any other file is shown as text.
 *
 * @param string $msg Message (paths relative to the site root).
 */
function insightweb_si_srv_msg_html( string $msg ): string {
	if ( ! preg_match( '#(wp-content/(plugins|themes)/([^/\s]+)/\S+?\.php)(?: on line |:)(\d+)#', $msg, $m ) ) {
		return esc_html( $msg );
	}
	$own  = (array) apply_filters( 'insightweb_si_srv_repo_dirs', array() ); // folder names that have a public repository
	$base = (string) apply_filters( 'insightweb_si_srv_repo_url', '' ); // e.g. https://github.com/owner/repo/blob/main/ (with the trailing slash)
	$file = $m[1] . ':' . $m[4];
	$link = '' !== $base && in_array( $m[3], $own, true ) ? $base . substr( $m[1], strlen( 'wp-content/' ) ) . '#L' . $m[4] : '';
	return esc_html( $msg ) . ' (' . ( '' !== $link ? '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html( $file ) . '</a>' : esc_html( $file ) ) . ')';
}

/** The daily step: yesterday's PHP errors into its day. Every day is kept. */
function insightweb_si_srv_daily(): void {
	$ymd        = wp_date( 'Ymd', time() - DAY_IN_SECONDS );
	$key        = insightweb_si_srv_key( $ymd );
	$day        = get_option( $key, array() );
	$day        = is_array( $day ) ? $day : array();
	$day['php'] = insightweb_si_srv_php_errors( $ymd );
	update_option( $key, $day, false );
}
add_action( INSIGHTWEB_SI_CRON_DAILY, 'insightweb_si_srv_daily', 20 );

/**
 * The stored days, newest first.
 *
 * @return array<string,array> Ymd => day.
 */
function insightweb_si_srv_days(): array {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name DESC", $wpdb->esc_like( 'insightweb_srv_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a prefix scan of our own options
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$v   = maybe_unserialize( $r->option_value );
		$ymd = substr( (string) $r->option_name, strlen( 'insightweb_srv_' ) );
		if ( is_array( $v ) && preg_match( '/^\d{8}$/', $ymd ) ) { // day options only, not insightweb_srv_checks
			$out[ $ymd ] = $v;
		}
	}
	return $out;
}

/**
 * Text for a count map: "a 3, b 2", the largest first.
 *
 * @param array $map   Name => count.
 * @param int   $limit How many.
 */
function insightweb_si_srv_list( array $map, int $limit = 5 ): string {
	arsort( $map );
	$parts = array();
	foreach ( array_slice( $map, 0, $limit, true ) as $k => $n ) {
		$parts[] = $k . ' ' . number_format_i18n( (int) $n );
	}
	return implode( ', ', $parts );
}

/**
 * Crawler requests by week (Monday to Sunday), the last 12 weeks: all crawlers, the five busiest by name, the rest.
 *
 * @param array $days What insightweb_si_srv_days() returned.
 */
function insightweb_si_srv_weeks_table( array $days ): void {
	$monday = new DateTimeImmutable( 'monday this week', wp_timezone() );
	$weeks  = array();
	for ( $i = 0; $i < 12; $i++ ) {
		$weeks[ $monday->modify( '-' . ( 7 * $i ) . ' days' )->format( 'Ymd' ) ] = array();
	}
	$first = (string) array_key_last( $weeks );
	$tot   = array();
	foreach ( $days as $ymd => $d ) {
		if ( (string) $ymd < $first ) {
			continue;
		}
		$wk = ( new DateTimeImmutable( (string) $ymd, wp_timezone() ) )->modify( 'monday this week' )->format( 'Ymd' );
		foreach ( (array) ( $d['bots'] ?? array() ) as $b => $n ) {
			$weeks[ $wk ][ $b ] = (int) ( $weeks[ $wk ][ $b ] ?? 0 ) + (int) $n;
			$tot[ $b ]          = (int) ( $tot[ $b ] ?? 0 ) + (int) $n;
		}
	}
	if ( ! $tot ) {
		return;
	}
	arsort( $tot );
	$top = array_slice( array_keys( $tot ), 0, 5 );
	echo '<h2>' . esc_html__( 'Crawler requests by week (12 weeks)', 'insightweb' ) . '</h2>';
	// Columns: the week, all crawlers, the top five crawlers (bot0 … bot4: crawler names are not column keys), others.
	$cols = array(
		'week' => esc_html__( 'Week from', 'insightweb' ),
		'all'  => esc_html__( 'All crawlers', 'insightweb' ),
	);
	foreach ( $top as $i => $b ) {
		$cols[ 'bot' . $i ] = esc_html( $b );
	}
	$cols['others'] = esc_html__( 'Others', 'insightweb' );
	$cells          = array();
	foreach ( $weeks as $wk => $by ) {
		$all  = array_sum( $by );
		$rest = $all;
		$row  = array(
			'week'  => esc_html( wp_date( 'j M', ( new DateTimeImmutable( (string) $wk, wp_timezone() ) )->getTimestamp() ) ),
			'all'   => esc_html( number_format_i18n( $all ) ),
			'_sort' => array(
				'week' => (string) $wk,
				'all'  => $all,
			),
		);
		foreach ( $top as $i => $b ) {
			$rest                      -= (int) ( $by[ $b ] ?? 0 );
			$row[ 'bot' . $i ]          = esc_html( number_format_i18n( (int) ( $by[ $b ] ?? 0 ) ) );
			$row['_sort'][ 'bot' . $i ] = (int) ( $by[ $b ] ?? 0 );
		}
		$row['others']          = esc_html( number_format_i18n( $rest ) );
		$row['_sort']['others'] = $rest;
		$cells[]                = $row;
	}
	insightweb_si_simple_table(
		'crawler-weeks',
		$cols,
		$cells,
		array(
			'fixed'    => true,
			'sortable' => array_fill_keys( array_keys( $cols ), true ),
		)
	);
	echo '<p class="description">' . esc_html__( 'Weeks before counting started show 0.', 'insightweb' ) . '</p>';
}

/* ---------- The tab ---------- */

add_filter(
	'insightweb_si_tabs',
	function ( $tabs ) {
		$tabs           = (array) $tabs;
		$tabs['server'] = __( 'Server', 'insightweb' );
		return $tabs;
	},
	30
);

add_filter(
	'set_screen_option_insightweb_server_per_page',
	function ( $keep, $option, $value ) {
		return max( 10, min( 200, (int) $value ) );
	},
	10,
	3
);

add_action(
	'insightweb_si_load_tab_server',
	function () {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Days per page', 'insightweb' ),
				'default' => 30,
				'option'  => 'insightweb_server_per_page',
			)
		);
		require_once __DIR__ . '/../tables/class-insightweb-server-table.php';
	}
);

add_action(
	'insightweb_si_tab_server',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) || ! class_exists( 'InsightWeb_SI_Server_Table' ) ) {
			return;
		}
		$days = insightweb_si_srv_days();
		echo '<p>' . esc_html__( 'What the server sees, per day, kept for good. A request is counted when it reaches WordPress. A page that a CDN or the server\'s page cache answers from a stored copy is not counted, unless that cache lets the request through.', 'insightweb' ) . '</p>';
		echo '<p>' . esc_html__( 'Bandwidth is not counted here: your host\'s control panel shows it. No full IP address or user agent is stored.', 'insightweb' ) . '</p>';

		// Every crawler on the watch list, with 0 when it made no requests.
		$today   = wp_date( 'Ymd' );
		$periods = array(
			'today' => array( __( 'Today', 'insightweb' ), 1 ),
			'd7'    => array( __( 'Last 7 days', 'insightweb' ), 7 ),
			'd30'   => array( __( 'Last 30 days', 'insightweb' ), 30 ),
			'all'   => array( __( 'All days', 'insightweb' ), PHP_INT_MAX ),
		);
		$sums    = array();
		foreach ( $days as $ymd => $d ) {
			$age = (int) round( ( strtotime( $today ) - strtotime( (string) $ymd ) ) / DAY_IN_SECONDS );
			foreach ( (array) ( $d['bots'] ?? array() ) as $b => $n ) {
				foreach ( $periods as $pk => $per ) {
					if ( $age < $per[1] ) {
						$sums[ $b ][ $pk ] = (int) ( $sums[ $b ][ $pk ] ?? 0 ) + (int) $n;
					}
				}
			}
		}
		echo '<h2>' . esc_html__( 'Crawler requests', 'insightweb' ) . '</h2>';
		$cols = array( 'crawler' => esc_html__( 'Crawler', 'insightweb' ) );
		foreach ( $periods as $pk => $per ) {
			$cols[ $pk ] = esc_html( $per[0] );
		}
		$cols['note'] = esc_html__( 'Note', 'insightweb' );
		$names        = array_keys( insightweb_si_srv_bots() );
		foreach ( array_keys( $sums ) as $b ) {
			if ( ! in_array( $b, $names, true ) ) {
				$names[] = $b; // a crawler counted under a name since taken off the list.
			}
		}
		$cells  = array();
		$max_by = array();
		foreach ( array_keys( $periods ) as $pk ) {
			$max_by[ $pk ] = 0;
			foreach ( $names as $b ) {
				$max_by[ $pk ] = max( $max_by[ $pk ], (int) ( $sums[ $b ][ $pk ] ?? 0 ) );
			}
		}
		foreach ( $names as $b ) {
			$only = '' === (string) ( insightweb_si_srv_bots()[ $b ] ?? 'x' );
			$br   = insightweb_crawler_brand( (string) $b );
			$mark = '' !== $br[0] ? insightweb_brand_chip( $br[0], ucfirst( $br[0] ), 'sm', 'ai' ) : '<span class="insightweb-brand insightweb-brand--sm" aria-hidden="true">' . insightweb_icon( 'bot' ) . '</span>';
			$row  = array(
				'crawler' => '<span class="insightweb-name">' . $mark . '<span>' . esc_html( $b ) . '</span>' . ( '' !== $br[1] ? ' <span class="insightweb-pill insightweb-pill--count">' . esc_html( $br[1] ) . '</span>' : '' ) . '</span>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
				'_sort'   => array(),
			);
			foreach ( array_keys( $periods ) as $pk ) {
				$v                   = (int) ( $sums[ $b ][ $pk ] ?? 0 );
				$row[ $pk ]          = '<span class="insightweb-barcell"><span>' . esc_html( number_format_i18n( $v ) ) . '</span>' . ( $max_by[ $pk ] > 0 ? insightweb_progress( 100 * $v / $max_by[ $pk ], sprintf( /* translators: 1: crawler, 2: share of the busiest crawler in percent. */ __( '%1$s: %2$d%% of the busiest crawler', 'insightweb' ), $b, round( 100 * $v / $max_by[ $pk ] ) ) ) : '' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
				$row['_sort'][ $pk ] = $v;
			}
			$row['note'] = $only ? esc_html__( 'robots.txt name only, never visits', 'insightweb' ) : '';
			$cells[]     = $row;
		}
		insightweb_si_simple_table(
			'crawlers',
			$cols,
			$cells,
			array( 'sortable' => array( 'crawler' => false ) + array_fill_keys( array_keys( $periods ), true ) )
		);
		// 12 Nov 2026: Googlebot showed 2,099 requests in 30 days because cached hits never reach PHP. There is no access
		// log on this host to read instead (only PHP error logs), so the table says what it leaves out.
		echo '<p class="description">' . esc_html__( 'These are lower bounds. Most crawler hits are answered from a stored copy by a page cache or CDN in front of WordPress; those requests never reach PHP, so they are not counted here. Your host\'s own traffic report shows the full figure.', 'insightweb' ) . '</p>';
		insightweb_si_srv_weeks_table( $days );

		if ( function_exists( 'insightweb_si_vis_section' ) ) {
			insightweb_si_vis_section();
		}

		echo '<h2>' . esc_html__( 'Per day', 'insightweb' ) . '</h2>';
		$table = new InsightWeb_SI_Server_Table( $days );
		$table->prepare_items();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( INSIGHTWEB_SI_SLUG ) . '"><input type="hidden" name="tab" value="server">';
		insightweb_table_toolbar( $table, __( 'Search days', 'insightweb' ), 'insightweb-server-days' );
		echo '</form>';

		if ( function_exists( 'insightweb_si_chk_section' ) ) {
			insightweb_si_chk_section();
		}
	}
);
