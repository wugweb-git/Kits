<?php
/**
 * Site checks (module "site-checks", RankWeb → Settings → Indexing), shown on the Dashboard under "Search files and page
 * head":
 * - Canonical host: asks the home page and one page at their other addresses (http or https, with or without www, the
 *   other trailing-slash form) with HEAD requests and no redirects followed by WordPress, up to three hops, and says
 *   whether each one reaches the canonical address in one permanent redirect. Weekly, and on demand. RankWeb does not
 *   redirect hosts: the fix is on the server or the CDN.
 * - Crawler access: whether this site's robots.txt lets the search and AI crawlers in, with blocks set in RankWeb's own
 *   "Crawlers kept out" marked as chosen. With InsightWeb active, its last crawler-access run is shown too.
 * - IndexNow (off until switched on): a key per site served at /<key>.txt, and a ping to api.indexnow.org when a public
 *   item is published or updated, sent from a scheduled event a couple of minutes later so several saves go as one.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-rankweb-site-checks.php';
if ( ! class_exists( 'RankWeb_Site_Tags' ) ) {
	require_once dirname( __DIR__ ) . '/titles-meta/class-rankweb-site-tags.php'; // the AI crawler list
}

const RANKWEB_HOST_CHECK       = 'rankweb_host_check'; // Option: the last host check { at, rows }. Also the weekly job.
const RANKWEB_INDEXNOW_KEY     = 'rankweb_indexnow_key'; // Option: this site's IndexNow key.
const RANKWEB_INDEXNOW_QUEUE   = 'rankweb_indexnow_queue'; // Option: addresses waiting to be sent.
const RANKWEB_INDEXNOW_LAST    = 'rankweb_indexnow_last'; // Option: the last ping { at, code, count }.
const RANKWEB_INDEXNOW_JOB     = 'rankweb_indexnow_send'; // The one-off event that sends the queue.
const RANKWEB_INDEXNOW_ENDPOINT = 'https://api.indexnow.org/indexnow';

/** The site's slash rule, from its permalinks. */
function rankweb_site_slash_mode(): string {
	return RankWeb_Site_Checks::slash_mode( (string) get_option( 'permalink_structure' ) );
}

/* ---------- Canonical host ---------- */

/**
 * Ask one address and follow its redirects by hand, up to three hops.
 *
 * @param string $url The address.
 * @return array<int, array{code: int, location: string}>
 */
function rankweb_host_check_hops( string $url ): array {
	$hops = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$args = array(
			'timeout'     => 5,
			'redirection' => 0,
		);
		$res  = wp_safe_remote_head( $url, $args );
		if ( ! is_wp_error( $res ) && 405 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$res = wp_safe_remote_get( $url, $args );
		}
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$loc  = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_header( $res, 'location' );
		if ( '' !== $loc && class_exists( 'WP_Http' ) ) {
			$loc = WP_Http::make_absolute_url( $loc, $url );
		}
		$hops[] = array(
			'code'     => $code,
			'location' => $loc,
		);
		if ( $code < 300 || $code >= 400 || '' === $loc ) {
			break;
		}
		$url = $loc;
	}
	return $hops;
}

/** Run the host check now and store it. */
function rankweb_host_check_run(): array {
	$home   = home_url( '/' );
	$ids    = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'has_password'   => false,
		)
	);
	$ids    = $ids ? $ids : get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 2,
			'fields'         => 'ids',
			'has_password'   => false,
		)
	);
	$ids    = array_values( array_diff( array_map( 'intval', $ids ), array( (int) get_option( 'page_on_front' ) ) ) ); // not the home page
	$sample = $ids ? (string) get_permalink( (int) $ids[0] ) : '';
	$rows   = array();
	foreach ( RankWeb_Site_Checks::variants( $home, $sample, rankweb_site_slash_mode() ) as $v ) {
		$hops   = rankweb_host_check_hops( $v['url'] );
		$rows[] = array(
			'url'       => $v['url'],
			'canonical' => $v['canonical'],
			'kind'      => $v['kind'],
			'hops'      => $hops,
			'verdict'   => RankWeb_Site_Checks::verdict( $hops, $v['canonical'] ),
		);
	}
	$run = array(
		'at'   => time(),
		'rows' => $rows,
	);
	update_option( RANKWEB_HOST_CHECK, $run, false );
	return $run;
}
add_action( RANKWEB_HOST_CHECK, 'rankweb_host_check_run' );

add_action(
	'admin_init',
	function () {
		if ( ! wp_next_scheduled( RANKWEB_HOST_CHECK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', RANKWEB_HOST_CHECK );
		}
	}
);

add_action(
	'admin_post_rankweb_host_check',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'rankweb_host_check' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'rankweb' ), 403 );
		}
		rankweb_host_check_run();
		wp_safe_redirect( add_query_arg( 'host-checked', '1', wp_get_referer() ? wp_get_referer() : admin_url() ) . '#rankweb-site-checks' );
		exit;
	}
);

/** One verdict in plain words. */
function rankweb_host_check_words( string $verdict ): string {
	$w = array(
		'ok'        => __( 'one permanent redirect to the right address', 'rankweb' ),
		'none'      => __( 'no answer (this address is not in use)', 'rankweb' ),
		'temporary' => __( 'a temporary redirect (302 or 307): make it a 301', 'rankweb' ),
		'chain'     => __( 'more than one redirect: send it to the right address in one step', 'rankweb' ),
		'elsewhere' => __( 'ends on another address', 'rankweb' ),
		'duplicate' => __( 'answers with the page itself: the same page under two addresses', 'rankweb' ),
		'error'     => __( 'answers with an error', 'rankweb' ),
	);
	return $w[ $verdict ] ?? $verdict;
}

/* ---------- Crawler access ---------- */

/** robots.txt as visitors get it: the real file when one exists, else what WordPress builds (with every filter). */
function rankweb_site_robots_txt(): string {
	if ( file_exists( ABSPATH . 'robots.txt' ) ) {
		return (string) file_get_contents( ABSPATH . 'robots.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
	}
	$public = (string) get_option( 'blog_public' );
	$txt    = "User-agent: *\n";
	$txt   .= '0' === $public ? "Disallow: /\n" : "Disallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
	return (string) apply_filters( 'robots_txt', $txt, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
}

/** Crawler rows: robots.txt, then InsightWeb's last run when it is active. */
function rankweb_site_crawler_rows(): array {
	$txt     = rankweb_site_robots_txt();
	$chosen  = array_map( 'strtolower', defined( 'RANKWEB_BLOCK_CRAWLERS' ) ? (array) RANKWEB_BLOCK_CRAWLERS : array() );
	$open    = array();
	$kept    = array();
	$blocked = array();
	foreach ( array_keys( RankWeb_Site_Checks::crawlers() ) as $bot ) {
		$r = RankWeb_Site_Checks::robots_allows( $txt, $bot, '/' );
		if ( $r['allowed'] ) {
			$open[] = $bot;
		} elseif ( in_array( strtolower( $bot ), $chosen, true ) ) {
			$kept[] = $bot;
		} else {
			$blocked[] = $bot;
		}
	}
	$parts = array();
	if ( $open ) {
		/* translators: %s: crawler names. */
		$parts[] = sprintf( __( 'Let in: %s.', 'rankweb' ), implode( ', ', $open ) );
	}
	if ( $kept ) {
		/* translators: %s: crawler names. */
		$parts[] = sprintf( __( 'Kept out as chosen in RankWeb: %s.', 'rankweb' ), implode( ', ', $kept ) );
	}
	if ( $blocked ) {
		/* translators: %s: crawler names. */
		$parts[] = sprintf( __( 'Kept out by robots.txt, not by RankWeb\'s setting: %s. Check this is wanted.', 'rankweb' ), implode( ', ', $blocked ) );
	}
	$rows = array( array( __( 'Crawlers in robots.txt', 'rankweb' ), ! $blocked, implode( ' ', $parts ) ) );
	if ( function_exists( 'insightweb_si_crawl_last' ) && defined( 'INSIGHTWEB_SI_CRAWL_IN' ) ) {
		$run = insightweb_si_crawl_last( (string) INSIGHTWEB_SI_CRAWL_IN );
		if ( ! $run ) {
			$rows[] = array( __( 'Crawlers reaching the site (InsightWeb)', 'rankweb' ), null, __( 'InsightWeb has not run its crawler-access check yet.', 'rankweb' ) );
		} else {
			$names = array_map( 'strtolower', array_keys( RankWeb_Site_Checks::crawlers() ) );
			$bad   = array();
			foreach ( (array) ( $run['checks'] ?? array() ) as $c ) {
				$agent = (string) ( $c['agent'] ?? '' );
				if ( in_array( strtolower( $agent ), $names, true ) && 'ok' !== ( $c['result'] ?? '' ) && ! in_array( strtolower( $agent ), $chosen, true ) ) {
					$bad[ $agent ] = true;
				}
			}
			$when   = wp_date( (string) get_option( 'date_format' ), (int) $run['at'] );
			$rows[] = array(
				__( 'Crawlers reaching the site (InsightWeb)', 'rankweb' ),
				! $bad,
				$bad
					/* translators: 1: date, 2: crawler names. */
					? sprintf( __( 'InsightWeb\'s check of %1$s: refused or challenged: %2$s. See InsightWeb → Server.', 'rankweb' ), $when, implode( ', ', array_keys( $bad ) ) )
					/* translators: %s: date. */
					: sprintf( __( 'InsightWeb\'s check of %s: the crawlers got the pages.', 'rankweb' ), $when ),
			);
		}
	}
	return $rows;
}

/* ---------- IndexNow ---------- */

/** Whether IndexNow is switched on. */
function rankweb_indexnow_on(): bool {
	return defined( 'RANKWEB_INDEXNOW' ) && (int) RANKWEB_INDEXNOW > 0;
}

/** This site's key; made the first time it is needed in an admin or cron request. */
function rankweb_indexnow_key(): string {
	$key = (string) get_option( RANKWEB_INDEXNOW_KEY, '' );
	if ( ! RankWeb_Site_Checks::indexnow_key_ok( $key ) && ( is_admin() || wp_doing_cron() ) ) {
		$key = strtolower( wp_generate_password( 32, false, false ) );
		update_option( RANKWEB_INDEXNOW_KEY, $key, false );
	}
	return RankWeb_Site_Checks::indexnow_key_ok( $key ) ? $key : '';
}

// The key file: /<key>.txt answers with the key, as IndexNow asks.
add_action(
	'init',
	function () {
		if ( ! rankweb_indexnow_on() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$key = (string) get_option( RANKWEB_INDEXNOW_KEY, '' );
		if ( ! RankWeb_Site_Checks::indexnow_key_ok( $key ) ) {
			return;
		}
		$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		$want = (string) wp_parse_url( home_url( '/' . $key . '.txt' ), PHP_URL_PATH );
		if ( $path === $want ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
			echo esc_html( $key );
			exit;
		}
	},
	0
);

// A public item published or updated: its address waits in the queue; one event a couple of minutes later sends it.
add_action(
	'transition_post_status',
	function ( $new, $old, $post ) {
		if ( ! rankweb_indexnow_on() || 'publish' !== $new || ! $post instanceof WP_Post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || '' !== $post->post_password || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		if ( function_exists( 'rankweb_is_noindex_item' ) && rankweb_is_noindex_item( (int) $post->ID ) ) {
			return;
		}
		$url = (string) get_permalink( $post );
		if ( '' === $url ) {
			return;
		}
		$queue         = (array) get_option( RANKWEB_INDEXNOW_QUEUE, array() );
		$queue[ $url ] = true;
		update_option( RANKWEB_INDEXNOW_QUEUE, array_slice( $queue, -500, null, true ), false );
		if ( ! wp_next_scheduled( RANKWEB_INDEXNOW_JOB ) ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, RANKWEB_INDEXNOW_JOB );
		}
	},
	20,
	3
);

/** Send the queue. */
function rankweb_indexnow_send(): void {
	$queue = array_keys( (array) get_option( RANKWEB_INDEXNOW_QUEUE, array() ) );
	delete_option( RANKWEB_INDEXNOW_QUEUE );
	if ( ! rankweb_indexnow_on() || ! $queue ) {
		return;
	}
	$body = RankWeb_Site_Checks::indexnow_body( home_url( '/' ), rankweb_indexnow_key(), $queue );
	if ( ! $body ) {
		return;
	}
	$res = wp_safe_remote_post(
		RANKWEB_INDEXNOW_ENDPOINT,
		array(
			'timeout' => 10,
			'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'    => (string) wp_json_encode( $body ),
		)
	);
	update_option(
		RANKWEB_INDEXNOW_LAST,
		array(
			'at'    => time(),
			'code'  => is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res ),
			'error' => is_wp_error( $res ) ? $res->get_error_message() : '',
			'count' => count( $body['urlList'] ),
		),
		false
	);
}
add_action( RANKWEB_INDEXNOW_JOB, 'rankweb_indexnow_send' );

/** The IndexNow row. */
function rankweb_indexnow_row(): array {
	$label = __( 'IndexNow', 'rankweb' );
	if ( ! rankweb_indexnow_on() ) {
		return array( $label, null, __( 'Off. When on, Bing and other IndexNow engines are told each time a public item is published or updated (RankWeb → Settings → Indexing).', 'rankweb' ) );
	}
	$key  = rankweb_indexnow_key();
	$last = (array) get_option( RANKWEB_INDEXNOW_LAST, array() );
	/* translators: %s: key file address. */
	$text = sprintf( __( 'Key file: %s.', 'rankweb' ), home_url( '/' . $key . '.txt' ) );
	if ( empty( $last['at'] ) ) {
		return array( $label, null, $text . ' ' . __( 'Nothing sent yet: the first ping goes a couple of minutes after an item is published or updated.', 'rankweb' ) );
	}
	$code = (int) $last['code'];
	$ok   = in_array( $code, array( 200, 202 ), true );
	$when = wp_date( (string) get_option( 'date_format' ) . ' H:i', (int) $last['at'] );
	$why  = array(
		0   => '' !== (string) ( $last['error'] ?? '' ) ? (string) $last['error'] : __( 'no answer', 'rankweb' ),
		400 => __( 'the request was not understood', 'rankweb' ),
		403 => __( 'the key was not accepted: check the key file opens', 'rankweb' ),
		422 => __( 'the addresses do not belong to this host or key', 'rankweb' ),
		429 => __( 'too many requests: it will try again with the next item', 'rankweb' ),
	);
	$text .= ' ' . ( $ok
		/* translators: 1: date, 2: number of addresses. */
		? sprintf( _n( 'Last sent %1$s: %2$d address accepted.', 'Last sent %1$s: %2$d addresses accepted.', (int) $last['count'], 'rankweb' ), $when, (int) $last['count'] )
		/* translators: 1: date, 2: status code, 3: reason. */
		: sprintf( __( 'Last sent %1$s: answer %2$d, %3$s.', 'rankweb' ), $when, $code, $why[ $code ] ?? __( 'not accepted', 'rankweb' ) ) );
	return array( $label, $ok, $text );
}

/* ---------- Dashboard rows ---------- */

/** The rows this module adds under "Search files and page head": [label, ok (true, false or null), detail]. */
function rankweb_site_check_rows(): array {
	$rows = array();
	$run  = (array) get_option( RANKWEB_HOST_CHECK, array() );
	if ( empty( $run['at'] ) ) {
		$rows[] = array( __( 'Canonical address', 'rankweb' ), null, __( 'Not checked yet. It runs weekly, or use Check addresses now below.', 'rankweb' ) );
	} else {
		$bad  = array();
		$good = 0;
		foreach ( (array) $run['rows'] as $r ) {
			if ( in_array( $r['verdict'], array( 'ok', 'none' ), true ) ) {
				++$good;
				continue;
			}
			$bad[] = $r['url'] . ': ' . rankweb_host_check_words( (string) $r['verdict'] );
		}
		$when   = wp_date( (string) get_option( 'date_format' ), (int) $run['at'] );
		$rows[] = array(
			__( 'Canonical address', 'rankweb' ),
			! $bad,
			$bad
				/* translators: 1: date, 2: list of problems. */
				? sprintf( __( 'Checked %1$s. %2$s Fix this on the server or CDN: every other address should answer one 301 to the address in Settings → General.', 'rankweb' ), $when, implode( '; ', $bad ) . '.' )
				/* translators: 1: date, 2: number of addresses. */
				: sprintf( __( 'Checked %1$s: all %2$d other addresses (http, www and the trailing slash) reach the right one.', 'rankweb' ), $when, $good ),
		);
	}
	return array_merge( $rows, rankweb_site_crawler_rows(), array( rankweb_indexnow_row() ) );
}

/** The Check addresses now button. */
function rankweb_site_check_button(): string {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	return '<form id="rankweb-site-checks" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. wp_nonce_field( 'rankweb_host_check', '_wpnonce', true, false )
		. '<input type="hidden" name="action" value="rankweb_host_check">'
		. '<button type="submit" class="button">' . esc_html__( 'Check addresses now', 'rankweb' ) . '</button></form>';
}
