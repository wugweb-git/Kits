<?php
/**
 * Icons for services and integrations. Nothing to choose by hand: an icon resolves by itself.
 *
 * Order (the insightweb_brand_icon filter in admin/components.php):
 *   1. an icon tile shipped in assets/admin/icons (origin and licence: unknown, owner to confirm),
 *   2. a logo fetched when the integration was saved (option insightweb_brand_logos: service id => attachment id),
 *   3. the monogram chip.
 *
 * Fetching happens once, right after an integration with a website, URL or domain is saved, and never blocks the save:
 * Brandfetch when it is switched on (Settings → Icons) and a key is saved under Other keys, else the site's
 * favicon (insightweb_favicon_fetch() in search-insights/referrer-icons.php). A failure is stored with its real reason
 * (key refused, no brand, quota, no answer, file too big) and shown on the row beside a Retry button; the next save
 * tries again. Nothing is fetched while a page loads.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_LOGOS_OPTION      = 'insightweb_brand_logos';
const INSIGHTWEB_ICON_STATUS       = 'insightweb_icon_status';
const INSIGHTWEB_BRANDFETCH_ON     = 'insightweb_brandfetch_on';
const INSIGHTWEB_BRANDFETCH_MAX    = 307200; // bytes: the largest file taken.
const INSIGHTWEB_BRANDFETCH_HOSTS  = array( 'api.brandfetch.io', 'cdn.brandfetch.io' );
const INSIGHTWEB_CONTEXTDEV_HOSTS  = array( 'media.context.dev' ); // A15: Context.dev's logo host (from its sample answer; a live check confirms it).

/* ---------- Pure helpers (tested on their own) ---------- */

/** True for an https address on one of the two Brandfetch hosts. */
function insightweb_brandfetch_host_ok( string $url ): bool {
	$p = wp_parse_url( $url );
	return is_array( $p ) && 'https' === ( $p['scheme'] ?? '' ) && empty( $p['port'] ) && empty( $p['user'] ) && in_array( strtolower( (string) ( $p['host'] ?? '' ) ), INSIGHTWEB_BRANDFETCH_HOSTS, true );
}

/** True for an https address on Context.dev's logo host (no port, no user). A15: a logo from any other host is never fetched. */
function insightweb_contextdev_host_ok( string $url ): bool {
	$p = wp_parse_url( $url );
	return is_array( $p ) && 'https' === ( $p['scheme'] ?? '' ) && empty( $p['port'] ) && empty( $p['user'] ) && in_array( strtolower( (string) ( $p['host'] ?? '' ) ), INSIGHTWEB_CONTEXTDEV_HOSTS, true );
}

/**
 * Clean an SVG: no scripts, no foreign objects, no event attributes, no external references. '' when it is not safe or not an SVG.
 *
 * @param string $svg Markup.
 */
function insightweb_svg_clean( string $svg ): string {
	$svg = trim( $svg );
	if ( '' === $svg || strlen( $svg ) > INSIGHTWEB_BRANDFETCH_MAX || false === stripos( $svg, '<svg' ) || preg_match( '/<!(DOCTYPE|ENTITY)/i', $svg ) ) {
		return '';
	}
	$svg = (string) preg_replace( '#<(script|foreignObject|iframe|object|embed|audio|video|style)\b.*?</\1\s*>#is', '', $svg );
	$svg = (string) preg_replace( '#<(script|foreignObject|iframe|object|embed|audio|video|style)\b[^>]*/?>#i', '', $svg );
	$svg = (string) preg_replace( '#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $svg );
	// A link may point inside the file (#id) or at an inline PNG or JPEG; anything else goes.
	$svg = (string) preg_replace_callback(
		'#\s(xlink:href|href)\s*=\s*("([^"]*)"|\'([^\']*)\')#i',
		function ( $m ) {
			$v = trim( '' !== ( $m[3] ?? '' ) ? $m[3] : ( $m[4] ?? '' ) );
			return ( 0 === strpos( $v, '#' ) || preg_match( '#^data:image/(png|jpeg);base64,#i', $v ) ) ? $m[0] : '';
		},
		$svg
	);
	$svg = (string) preg_replace( '#javascript\s*:#i', '', $svg );
	return false !== stripos( $svg, '<svg' ) ? $svg : '';
}

/**
 * The files worth taking from a Brandfetch brand answer, best first: [ [ src, format ], ... ]. Icons and symbols before wide logos,
 * SVG before PNG, only the two formats, only addresses on cdn.brandfetch.io.
 *
 * @param array $brand Decoded answer.
 */
function insightweb_brandfetch_pick( array $brand ): array {
	$out = array();
	foreach ( array( 'icon', 'symbol', 'logo' ) as $type ) {
		foreach ( (array) ( $brand['logos'] ?? array() ) as $logo ) {
			if ( ! is_array( $logo ) || ( $logo['type'] ?? '' ) !== $type ) {
				continue;
			}
			foreach ( array( 'svg', 'png' ) as $fmt ) {
				foreach ( (array) ( $logo['formats'] ?? array() ) as $f ) {
					if ( is_array( $f ) && ( $f['format'] ?? '' ) === $fmt && isset( $f['src'] ) && is_string( $f['src'] ) && insightweb_brandfetch_host_ok( $f['src'] ) ) {
						$out[] = array( $f['src'], $fmt );
					}
				}
			}
		}
	}
	return $out;
}

/** A PNG starts with its eight signature bytes. */
function insightweb_is_png( string $bytes ): bool {
	return 0 === strncmp( $bytes, "\x89PNG\r\n\x1a\n", 8 );
}

/* ---------- The stored logos ---------- */

/** Service id => attachment id of the logo fetched for it. */
function insightweb_logo_ids(): array {
	$ids = array();
	foreach ( (array) get_option( INSIGHTWEB_LOGOS_OPTION, array() ) as $k => $v ) {
		$k = sanitize_key( (string) $k );
		if ( '' !== $k && (int) $v > 0 ) {
			$ids[ $k ] = (int) $v;
		}
	}
	return $ids;
}

/**
 * The built-in services that have a public site: canonical id => [ name, domain ]. A site changes it with the filter
 * insightweb_logo_services. An integration the owner adds carries its own domain.
 */
function insightweb_logo_services(): array {
	$list = array(
		'gsc'        => array( 'Google Search Console', 'search.google.com' ),
		'ga4'        => array( 'Google Analytics', 'analytics.google.com' ),
		'bing'       => array( 'Bing Webmaster', 'bing.com' ),
		'clarity'    => array( 'Microsoft Clarity', 'clarity.microsoft.com' ),
		'rankmath'   => array( 'Rank Math', 'rankmath.com' ),
		'sitekit'    => array( 'Site Kit', 'sitekit.withgoogle.com' ),
		'psi'        => array( 'PageSpeed Insights', 'pagespeed.web.dev' ),
		'adsense'    => array( 'AdSense', 'adsense.google.com' ),
		'ahrefs'     => array( 'Ahrefs', 'ahrefs.com' ),
		'semrush'    => array( 'Semrush', 'semrush.com' ),
		'alerts'     => array( 'Google Alerts', 'google.com' ),
		'brandfetch' => array( 'Brandfetch', 'brandfetch.com' ),
	);
	$out = array();
	foreach ( (array) apply_filters( 'insightweb_logo_services', $list ) as $id => $v ) {
		$id = insightweb_service_canon( sanitize_key( (string) $id ) );
		if ( '' !== $id && is_array( $v ) && isset( $v[0] ) ) {
			$out[ $id ] = array( (string) $v[0], (string) ( $v[1] ?? '' ) );
		}
	}
	return $out;
}

/**
 * The host an icon is asked for, from a website, an address or a host. Pure. '' when there is none. A leading www. or
 * api. is dropped: the brand lives on the bare site.
 *
 * @param string $in Website, address or host.
 */
function insightweb_domain_of( string $in ): string {
	$in = strtolower( trim( $in ) );
	if ( '' === $in ) {
		return '';
	}
	$host = false === strpos( $in, '://' ) ? $in : (string) wp_parse_url( $in, PHP_URL_HOST );
	$host = (string) preg_replace( '#[/:?\#].*$#', '', $host );
	$host = (string) preg_replace( '/^(www|api)\./', '', $host );
	return preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $host ) ? $host : '';
}

/** The domain an icon is asked for, for a service id or a custom integration (custom-<slug>). '' when it has none. */
function insightweb_icon_domain( string $id ): string {
	$id = insightweb_service_canon( $id );
	if ( 0 === strpos( $id, 'custom-' ) && function_exists( 'insightweb_custom_all' ) ) {
		$def  = (array) ( insightweb_custom_all()[ substr( $id, 7 ) ] ?? array() );
		$site = array( // a driver's own site, when no website was given
			'treg'        => 'treg.to',
			'cloro'       => 'cloro.dev',
			'openserp'    => 'openserp.org',
			'scrapingdog' => 'scrapingdog.com',
			'openrush'    => 'openrush.com',
			'openseo'     => 'openseo.so',
		);
		foreach ( array( $def['domain'] ?? '', $site[ (string) ( $def['kind'] ?? '' ) ] ?? '', $def['test_url'] ?? '' ) as $cand ) {
			$d = insightweb_domain_of( (string) $cand );
			if ( '' !== $d ) {
				return $d;
			}
		}
		return '';
	}
	$domain = insightweb_domain_of( insightweb_logo_services()[ $id ][1] ?? '' );
	return '' !== $domain ? $domain : insightweb_domain_of( insightweb_bot_brand_domains()[ $id ] ?? '' );
}

/**
 * The site of each crawler brand on the Server tab (the brand slugs of insightweb_crawler_brand()), so their icons are
 * fetched by themselves like any service's. A site changes it with the filter insightweb_bot_brand_domains.
 *
 * @return array<string, string> brand slug => domain
 */
function insightweb_bot_brand_domains(): array {
	$list = array(
		'openai'      => 'openai.com',
		'anthropic'   => 'anthropic.com',
		'perplexity'  => 'perplexity.ai',
		'mistral'     => 'mistral.ai',
		'cohere'      => 'cohere.com',
		'youcom'      => 'you.com',
		'google'      => 'google.com',
		'apple'       => 'apple.com',
		'amazon'      => 'amazon.com',
		'duckduckgo'  => 'duckduckgo.com',
		'yandex'      => 'yandex.com',
		'baidu'       => 'baidu.com',
		'meta'        => 'meta.com',
		'bytedance'   => 'bytedance.com',
		'commoncrawl' => 'commoncrawl.org',
		'huawei'      => 'huawei.com',
		'diffbot'     => 'diffbot.com',
	);
	$out  = array();
	foreach ( (array) apply_filters( 'insightweb_bot_brand_domains', $list ) as $slug => $domain ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' !== $slug && '' !== insightweb_domain_of( (string) $domain ) ) {
			$out[ $slug ] = (string) $domain;
		}
	}
	return $out;
}

/**
 * The crawler brands with no icon yet that are worth asking for now: no shipped file, nothing fetched, and not tried in the
 * last 7 days (a failure is kept with its reason and tried again later, not every page load).
 *
 * @return string[] brand slugs
 */
function insightweb_bot_icons_wanted(): array {
	$status = insightweb_icon_status();
	$out    = array();
	foreach ( array_keys( insightweb_bot_brand_domains() ) as $slug ) {
		$s = $status[ $slug ] ?? null;
		if ( 'monogram' !== insightweb_logo_source( $slug ) || ( is_array( $s ) && (int) ( $s['time'] ?? 0 ) > time() - WEEK_IN_SECONDS ) ) {
			continue;
		}
		$out[] = $slug;
	}
	return $out;
}

const INSIGHTWEB_BOT_ICON_EVENT = 'insightweb_fetch_bot_icons';

// A few icons a run (five), by WP-Cron, so nothing waits on a page: Brandfetch when on and keyed, else the site's favicon.
add_action(
	INSIGHTWEB_BOT_ICON_EVENT,
	function () {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		foreach ( array_slice( insightweb_bot_icons_wanted(), 0, 5 ) as $slug ) {
			insightweb_icon_fetch( $slug );
		}
		if ( insightweb_bot_icons_wanted() && ! wp_next_scheduled( INSIGHTWEB_BOT_ICON_EVENT ) ) {
			wp_schedule_single_event( time() + 120, INSIGHTWEB_BOT_ICON_EVENT );
		}
	}
);

// Opening the Server tab asks for the missing crawler icons once (the run itself happens in the background).
add_action(
	'admin_init',
	function () {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'server' === $tab && defined( 'INSIGHTWEB_SI_SLUG' ) && INSIGHTWEB_SI_SLUG === $page && current_user_can( 'manage_options' ) && insightweb_bot_icons_wanted() && ! wp_next_scheduled( INSIGHTWEB_BOT_ICON_EVENT ) ) {
			wp_schedule_single_event( time() + 15, INSIGHTWEB_BOT_ICON_EVENT );
		}
	}
);

/** Where a service's icon comes from now: 'tile' (shipped), 'fetched' or 'monogram'. */
function insightweb_logo_source( string $slug ): string {
	$slug = insightweb_service_canon( $slug );
	$file = insightweb_brand_files()[ $slug ] ?? '';
	if ( '' !== $file && file_exists( INSIGHTWEB_DIR . 'assets/admin/icons/' . $file . '.svg' ) ) {
		return 'tile';
	}
	$id = insightweb_logo_ids()[ $slug ] ?? 0;
	return $id && '' !== (string) wp_get_attachment_image_url( $id, 'thumbnail' ) ? 'fetched' : 'monogram';
}

function insightweb_brandfetch_enabled(): bool {
	return (bool) get_option( INSIGHTWEB_BRANDFETCH_ON, false ) && '' !== insightweb_key( 'INSIGHTWEB_BRANDFETCH_KEY' );
}

/** Save or clear one fetched logo. */
function insightweb_logo_set( string $slug, int $attachment ): bool {
	$slug = insightweb_service_canon( $slug );
	$ids  = insightweb_logo_ids();
	if ( 0 === $attachment ) {
		unset( $ids[ $slug ] );
	} elseif ( $attachment > 0 && 'attachment' === get_post_type( $attachment ) && count( $ids ) < 200 ) {
		$ids[ $slug ] = $attachment;
	} else {
		return false;
	}
	update_option( INSIGHTWEB_LOGOS_OPTION, $ids, false );
	return true;
}

/* ---------- Why a fetch failed ---------- */

/**
 * The reason a Brandfetch call failed, in words. Pure.
 *
 * @param int    $http  HTTP status, or 0 when there was no answer.
 * @param string $error The transport error text when there was no answer.
 * @return string
 */
function insightweb_brandfetch_reason( int $http, string $error = '', string $bf = '' ): string {
	if ( 0 === $http ) {
		$timeout = false !== stripos( $error, 'timed out' ) || false !== stripos( $error, 'timeout' );
		return $timeout ? __( 'Brandfetch did not answer in time (timeout).', 'insightweb' ) : __( 'Brandfetch could not be reached.', 'insightweb' );
	}
	if ( 402 === $http ) {
		return __( 'Brandfetch got no usable key (402). Save a Brand API key (not a Logo API client ID).', 'insightweb' );
	}
	if ( in_array( $http, array( 401, 403 ), true ) ) {
		// Brandfetch says why in x-bf-error or the body: say what the owner has to change, not only that it was refused.
		$bf = strtolower( $bf );
		if ( false !== strpos( $bf, 'no_api_credits' ) ) {
			return __( 'Brandfetch has no API credits on this account (403). Add credits in the Brandfetch dashboard; the key itself is fine.', 'insightweb' );
		}
		if ( false !== strpos( $bf, 'api_key_invalid' ) ) {
			return __( 'Brandfetch says the key is not valid (403). Create a new Brand API key in the Brandfetch developer dashboard (keys page) and save it here.', 'insightweb' );
		}
		if ( false !== strpos( $bf, 'paid_plan_required' ) ) {
			return __( 'This Brandfetch plan does not include this call (403). A paid plan is needed for it.', 'insightweb' );
		}
		/* translators: %d: HTTP status. */
		return sprintf( __( 'Brandfetch refused the key (%d). Check it is a Brand API key.', 'insightweb' ), $http );
	}
	if ( 404 === $http ) {
		return __( 'Brandfetch has no brand for this domain (404).', 'insightweb' );
	}
	if ( 429 === $http ) {
		return __( 'Brandfetch quota used up (429). Try again later.', 'insightweb' );
	}
	/* translators: %d: HTTP status. */
	return sprintf( __( 'Brandfetch answered %d.', 'insightweb' ), $http );
}

/** The stored result of the last icon fetch per service: id => [ time, ok, via, message ]. */
function insightweb_icon_status(): array {
	return (array) get_option( INSIGHTWEB_ICON_STATUS, array() );
}

function insightweb_icon_status_set( string $id, bool $ok, string $via, string $message ): void {
	$all        = insightweb_icon_status();
	$all[ $id ] = array( 'time' => time(), 'ok' => $ok, 'via' => $via, 'message' => mb_substr( $message, 0, 300 ) );
	update_option( INSIGHTWEB_ICON_STATUS, array_slice( $all, -100, null, true ), false );
}

/* ---------- The key test and key entry for Brandfetch ---------- */

/**
 * The key test for the Other keys section: one call for brandfetch.com.
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_brandfetch( string $value ) {
	// The credential check (Brandfetch's viewer call), not a brand lookup: it spends no credit and shows whether the key itself is valid.
	$r = wp_safe_remote_get( 'https://api.brandfetch.io/v2/viewer', array( 'timeout' => 10, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . $value, 'Accept' => 'application/json' ) ) );
	if ( is_wp_error( $r ) ) {
		return new WP_Error( 'insightweb_bf', insightweb_brandfetch_reason( 0, $r->get_error_message() ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	$bf   = (string) wp_remote_retrieve_header( $r, 'x-bf-error' ) . ' ' . (string) wp_remote_retrieve_body( $r );
	return 200 === $code ? true : new WP_Error( 'insightweb_bf', insightweb_brandfetch_reason( $code, '', $bf ) );
}

add_filter(
	'insightweb_keys',
	function ( $list ) {
		$list   = (array) $list;
		$list[] = array(
			'id'      => 'INSIGHTWEB_BRANDFETCH_KEY',
			'label'   => __( 'Brandfetch API key (optional, icons)', 'insightweb' ),
			'help'    => __( 'Only used when "Fetch icons from Brandfetch" is on under Settings → Icons: when you save an integration with a website, its domain is sent to Brandfetch once. Without it the site\'s favicon is used. Paste the Brand API key (a secret). The Logo API client ID is a different, public credential and will not work here.', 'insightweb' ),
			'test'    => 'insightweb_key_test_brandfetch',
			'used_by' => 'brandfetch',
		);
		return $list;
	}
);

/* ---------- Context.dev (icons, second source) ---------- */

/** True when a Context.dev key is saved: saving it is the opt-in, the domain is sent only then. */
function insightweb_contextdev_enabled(): bool {
	return '' !== insightweb_key( 'INSIGHTWEB_CONTEXT_DEV_KEY' );
}

/**
 * The key test: GET /v1/org/usage, which costs no credits. A key without the logs:read permission still works for logos.
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_contextdev( string $value ) {
	$r = wp_safe_remote_get( 'https://api.context.dev/v1/org/usage', array( 'timeout' => 10, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . $value, 'Accept' => 'application/json' ) ) );
	if ( is_wp_error( $r ) ) {
		return new WP_Error( 'insightweb_cd', insightweb_brandfetch_reason( 0, $r->get_error_message() ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	$j    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	if ( 200 === $code || ( 403 === $code && 'INSUFFICIENT_PERMISSIONS' === ( $j['error_code'] ?? '' ) ) ) {
		return true;
	}
	/* translators: 1: HTTP status, 2: the service's message. */
	return new WP_Error( 'insightweb_cd', trim( sprintf( __( 'Context.dev answered %1$d. %2$s', 'insightweb' ), $code, mb_substr( wp_strip_all_tags( (string) ( $j['message'] ?? '' ) ), 0, 140 ) ) ) );
}

add_filter(
	'insightweb_keys',
	function ( $list ) {
		$list   = (array) $list;
		$list[] = array(
			'id'      => 'INSIGHTWEB_CONTEXT_DEV_KEY',
			'label'   => __( 'Context.dev API key (optional, icons)', 'insightweb' ),
			'help'    => __( 'With a key saved, an integration\'s logo is asked from Context.dev when Brandfetch has none (its domain is sent once; 10 credits of the free 1,000 a month). Without it the site\'s favicon is used.', 'insightweb' ),
			'test'    => 'insightweb_key_test_contextdev',
			'used_by' => 'contextdev',
		);
		return $list;
	}
);

/**
 * The logo files worth taking from a Context.dev brand answer, best first: icons before wide logos, a light or
 * opaque-background one before a dark one, SVG before other files. Only https addresses on Context.dev's logo host. Pure.
 *
 * @param array $j Decoded answer of POST /v1/brand/retrieve.
 * @return string[] addresses.
 */
function insightweb_contextdev_pick( array $j ): array {
	$scored = array();
	foreach ( (array) ( $j['brand']['logos'] ?? array() ) as $i => $l ) {
		$url = is_array( $l ) && is_string( $l['url'] ?? null ) ? $l['url'] : '';
		if ( ! insightweb_contextdev_host_ok( $url ) ) {
			continue;
		}
		$score    = ( 'icon' === ( $l['type'] ?? '' ) ? 0 : 10 ) + ( 'dark' === ( $l['mode'] ?? '' ) ? 5 : 0 ) + ( preg_match( '/\.svg(\?|$)/i', $url ) ? 0 : 1 );
		$scored[] = array( $score, $i, $url );
	}
	sort( $scored );
	return array_column( $scored, 2 );
}

/**
 * The host of the first Context.dev logo the picker refused for its host, lower case; '' when none was refused. Pure.
 *
 * @param array $j Context.dev answer.
 * @return string
 */
function insightweb_contextdev_refused_host( array $j ): string {
	foreach ( (array) ( $j['brand']['logos'] ?? array() ) as $l ) {
		$url = is_array( $l ) && is_string( $l['url'] ?? null ) ? $l['url'] : '';
		$p   = wp_parse_url( $url );
		$h   = is_array( $p ) ? strtolower( (string) ( $p['host'] ?? '' ) ) : '';
		if ( '' !== $h && ! in_array( $h, INSIGHTWEB_CONTEXTDEV_HOSTS, true ) ) {
			return (string) preg_replace( '/[^a-z0-9.\-]/', '', $h );
		}
	}
	return '';
}

/**
 * The message for a logo refused for its host: it names the host, so a wrong host can be seen and reported. Pure.
 *
 * @param string $host The host the logo came from.
 * @return string
 */
function insightweb_contextdev_host_message( string $host ): string {
	/* translators: %s: the host the logo came from. */
	return sprintf( __( 'Context.dev returned a logo from %s, which is not an allowed host.', 'insightweb' ), $host );
}

/**
 * Take one logo for a domain from Context.dev into the Media Library.
 *
 * @param string $slug   Service id (the file's name).
 * @param string $domain Public domain: the only thing sent.
 * @return int|WP_Error Attachment id, or an error whose message is the real reason.
 */
function insightweb_contextdev_get( string $slug, string $domain ) {
	$r = wp_safe_remote_post(
		'https://api.context.dev/v1/brand/retrieve',
		array(
			'timeout'     => 15,
			'redirection' => 0,
			'headers'     => array( 'Authorization' => 'Bearer ' . insightweb_key( 'INSIGHTWEB_CONTEXT_DEV_KEY' ), 'Accept' => 'application/json', 'Content-Type' => 'application/json' ),
			'body'        => wp_json_encode( array( 'type' => 'by_domain', 'domain' => $domain ) ),
		)
	);
	if ( is_wp_error( $r ) ) {
		return new WP_Error( 'cd_net', insightweb_brandfetch_reason( 0, $r->get_error_message() ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	$j    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	$j    = is_array( $j ) ? $j : array();
	if ( 200 !== $code ) {
		$why = array(
			'NOT_FOUND'      => __( 'Context.dev has no brand for this domain.', 'insightweb' ),
			'USAGE_EXCEEDED' => __( 'Context.dev: this month\'s credits are used up.', 'insightweb' ),
		)[ (string) ( $j['error_code'] ?? '' ) ] ?? ( 401 === $code ? __( 'Context.dev refused the key.', 'insightweb' ) : sprintf( /* translators: %d: HTTP status. */ __( 'Context.dev answered %d.', 'insightweb' ), $code ) );
		return new WP_Error( 'cd_' . $code, $why );
	}
	$refused = insightweb_contextdev_refused_host( $j );
	$last    = '' !== $refused ? new WP_Error( 'cd_host', insightweb_contextdev_host_message( $refused ) ) : new WP_Error( 'cd_none', __( 'Context.dev has this brand but no PNG or SVG logo.', 'insightweb' ) );
	foreach ( array_slice( insightweb_contextdev_pick( $j ), 0, 4 ) as $src ) {
		$id = insightweb_logo_sideload( $src, '', $slug );
		if ( ! is_wp_error( $id ) ) {
			return $id;
		}
		$last = $id;
	}
	return $last;
}

/* ---------- Fetching ---------- */

/**
 * Take one logo for a domain from Brandfetch into the Media Library.
 *
 * @param string $slug   Service id (the file's name).
 * @param string $domain Public domain: the only thing sent.
 * @return int|WP_Error Attachment id, or an error whose message is the real reason.
 */
function insightweb_brandfetch_get( string $slug, string $domain ) {
	$r = wp_safe_remote_get( 'https://api.brandfetch.io/v2/brands/' . rawurlencode( $domain ), array( 'timeout' => 6, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . insightweb_key( 'INSIGHTWEB_BRANDFETCH_KEY' ), 'Accept' => 'application/json' ) ) );
	if ( is_wp_error( $r ) ) {
		return new WP_Error( 'bf_net', insightweb_brandfetch_reason( 0, $r->get_error_message() ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	if ( 200 !== $code ) {
		return new WP_Error( 'bf_' . $code, insightweb_brandfetch_reason( $code ) );
	}
	$brand = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	$last  = new WP_Error( 'bf_none', __( 'Brandfetch has this brand but no PNG or SVG logo.', 'insightweb' ) );
	foreach ( is_array( $brand ) ? insightweb_brandfetch_pick( $brand ) : array() as $cand ) {
		$id = insightweb_brandfetch_sideload( $cand[0], $cand[1], $slug );
		if ( ! is_wp_error( $id ) ) {
			return $id;
		}
		$last = $id;
	}
	return $last;
}

/**
 * Download one file from cdn.brandfetch.io (size cap, PNG or SVG only, SVG cleaned) and add it to the Media Library.
 *
 * @param string $src    Address on cdn.brandfetch.io.
 * @param string $format 'png' or 'svg'.
 * @param string $slug   Service id (the file's name).
 * @return int|WP_Error Attachment id.
 */
function insightweb_brandfetch_sideload( string $src, string $format, string $slug ) {
	if ( ! insightweb_brandfetch_host_ok( $src ) || ! in_array( $format, array( 'png', 'svg' ), true ) ) {
		return new WP_Error( 'bf_bad', __( 'Brandfetch gave an address that is not on its own host.', 'insightweb' ) );
	}
	return insightweb_logo_sideload( $src, $format, $slug );
}

/**
 * Download one logo file (https only, public addresses only, size cap, PNG or SVG only, SVG cleaned) into the Media Library.
 * With $format '' the file's own bytes decide.
 *
 * @param string $src    https address.
 * @param string $format 'png', 'svg' or ''.
 * @param string $slug   Service id (the file's name).
 * @return int|WP_Error Attachment id.
 */
function insightweb_logo_sideload( string $src, string $format, string $slug ) {
	if ( 0 !== strpos( $src, 'https://' ) || ! in_array( $format, array( 'png', 'svg', '' ), true ) ) {
		return new WP_Error( 'bf_bad', __( 'The logo address is not https.', 'insightweb' ) );
	}
	$r = wp_safe_remote_get( $src, array( 'timeout' => 6, 'redirection' => 0, 'limit_response_size' => INSIGHTWEB_BRANDFETCH_MAX + 1 ) );
	if ( is_wp_error( $r ) ) {
		return new WP_Error( 'bf_net', insightweb_brandfetch_reason( 0, $r->get_error_message() ) );
	}
	if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
		return new WP_Error( 'bf_file', __( 'The Brandfetch logo file could not be downloaded.', 'insightweb' ) );
	}
	$body = (string) wp_remote_retrieve_body( $r );
	if ( '' === $format ) {
		$format = insightweb_is_png( $body ) ? 'png' : 'svg';
	}
	if ( strlen( $body ) > INSIGHTWEB_BRANDFETCH_MAX ) {
		return new WP_Error( 'bf_big', __( 'The Brandfetch logo is larger than 300 KB.', 'insightweb' ) );
	}
	if ( '' === $body || ( 'png' === $format ? ! insightweb_is_png( $body ) : '' === ( $body = insightweb_svg_clean( $body ) ) ) ) {
		return new WP_Error( 'bf_unsafe', __( 'The Brandfetch logo is not a safe PNG or SVG.', 'insightweb' ) );
	}
	$allow_svg = static function ( $mimes ) {
		$mimes['svg'] = 'image/svg+xml';
		return $mimes;
	};
	add_filter( 'upload_mimes', $allow_svg );
	$up = wp_upload_bits( 'logo-' . $slug . '.' . $format, null, $body );
	remove_filter( 'upload_mimes', $allow_svg );
	if ( ! empty( $up['error'] ) || empty( $up['file'] ) ) {
		return new WP_Error( 'bf_save', __( 'The logo could not be saved to the uploads folder.', 'insightweb' ) );
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'png' === $format ? 'image/png' : 'image/svg+xml',
			'post_title'     => sanitize_text_field( 'Logo ' . $slug ),
			'post_status'    => 'inherit',
		),
		$up['file']
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return new WP_Error( 'bf_save', __( 'The logo could not be added to the Media Library.', 'insightweb' ) );
	}
	if ( 'png' === $format ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( (int) $id, wp_generate_attachment_metadata( (int) $id, $up['file'] ) );
	}
	return (int) $id;
}

/**
 * Fetch and keep the icon of one service or integration: Brandfetch when on and keyed, then Context.dev when keyed,
 * else (or when they fail) the favicon. Never throws and never blocks: the result is stored (insightweb_icon_status) and returned.
 *
 * @param string $id Service id or custom-<slug>.
 * @return array{ok: bool, via: string, message: string}
 */
function insightweb_icon_fetch( string $id ): array {
	$id     = insightweb_service_canon( $id );
	$domain = insightweb_icon_domain( $id );
	$done   = static function ( bool $ok, string $via, string $message ) use ( $id ): array {
		insightweb_icon_status_set( $id, $ok, $via, $message );
		return array( 'ok' => $ok, 'via' => $via, 'message' => $message );
	};
	if ( '' === $domain ) {
		return $done( false, '', __( 'No website, so no icon was asked for. Add a website to the integration.', 'insightweb' ) );
	}
	if ( 'tile' === insightweb_logo_source( $id ) ) {
		return $done( true, 'tile', '' );
	}
	$why = array();
	if ( insightweb_brandfetch_enabled() ) {
		$att = insightweb_brandfetch_get( $id, $domain );
		if ( ! is_wp_error( $att ) ) {
			insightweb_logo_set( $id, $att );
			return $done( true, 'brandfetch', '' );
		}
		$why[] = $att->get_error_message();
	}
	if ( insightweb_contextdev_enabled() ) {
		$att = insightweb_contextdev_get( $id, $domain );
		if ( ! is_wp_error( $att ) ) {
			insightweb_logo_set( $id, $att );
			return $done( true, 'contextdev', '' );
		}
		$why[] = $att->get_error_message();
	}
	if ( function_exists( 'insightweb_favicon_fetch' ) ) {
		$att = insightweb_favicon_fetch( $domain );
		if ( ! is_wp_error( $att ) ) {
			insightweb_logo_set( $id, $att );
			return $done( true, 'favicon', '' );
		}
		/* translators: %s: reason. */
		$why[] = sprintf( __( 'Favicon: %s', 'insightweb' ), $att->get_error_message() );
	}
	return $done( false, '', implode( ' ', $why ) );
}

/** The one-line reason of a failed icon fetch for a row, or '' (it worked, was never tried, or the icon is there). */
function insightweb_icon_problem( string $id ): string {
	$id = insightweb_service_canon( $id );
	$s  = insightweb_icon_status()[ $id ] ?? null;
	return is_array( $s ) && empty( $s['ok'] ) && 'monogram' === insightweb_logo_source( $id ) ? (string) $s['message'] : '';
}

/** A Retry button for a row whose icon fetch failed, else ''. */
function insightweb_icon_retry_button( string $id ): string {
	if ( ! current_user_can( 'manage_options' ) || '' === insightweb_icon_problem( $id ) || '' === insightweb_icon_domain( $id ) ) {
		return '';
	}
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'insightweb_icons', '_wpnonce', false, false )
		. '<input type="hidden" name="action" value="insightweb_icons"><input type="hidden" name="act" value="retry"><input type="hidden" name="id" value="' . esc_attr( insightweb_service_canon( $id ) ) . '">'
		. insightweb_btn( __( 'Retry icon', 'insightweb' ), 'refresh', array( 'type' => 'submit', 'size' => 'sm' ) ) . '</form>';
}

add_action(
	'admin_post_insightweb_icons',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_icons' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$act = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$to  = insightweb_si_url( 'settings' );
		if ( 'brandfetch' === $act ) {
			update_option( INSIGHTWEB_BRANDFETCH_ON, ! empty( $_POST['on'] ) ? 1 : 0, false );
			wp_safe_redirect( $to . '#iw-icons' );
			exit;
		}
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		if ( 'retry' === $act && '' !== $id && '' !== insightweb_icon_domain( $id ) ) {
			insightweb_icon_fetch( $id );
		}
		wp_safe_redirect( add_query_arg( 'iw_row', $id, $to ) . '#iw-conn' );
		exit;
	}
);

/* ---------- Settings → Icons: only the Brandfetch switch ---------- */

add_action(
	'insightweb_si_settings_rows',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<tr id="iw-icons"><th scope="row"><label>' . esc_html__( 'Icons', 'insightweb' ) . '</label></th><td>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="insightweb-field insightweb-field--inline">';
		wp_nonce_field( 'insightweb_icons' );
		echo '<input type="hidden" name="action" value="insightweb_icons"><input type="hidden" name="act" value="brandfetch">';
		echo '<label class="insightweb-check"><input type="checkbox" name="on" value="1"' . checked( (bool) get_option( INSIGHTWEB_BRANDFETCH_ON, false ), true, false ) . '> ' . esc_html__( 'Fetch icons from Brandfetch (off by default)', 'insightweb' ) . '</label> ';
		echo insightweb_btn( __( 'Save', 'insightweb' ), 'save', array( 'type' => 'submit', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<span class="insightweb-hint">' . esc_html__( 'Icons appear by themselves: the one shipped with the plugin, else one fetched when you save an integration with a website, else a letter. Brandfetch needs its key under Other keys; without it the site favicon is used. Only the public domain is sent, and only when you save.', 'insightweb' ) . '</span></form>';
		echo '</td></tr>';
	},
	7
);

/* ---------- The browser tab title ---------- */

add_filter(
	'admin_title',
	function ( $admin_title ) {
		if ( ! isset( $_GET['page'] ) || ! defined( 'INSIGHTWEB_SI_SLUG' ) || INSIGHTWEB_SI_SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
			return $admin_title;
		}
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$items = function_exists( 'insightweb_si_submenu_items' ) ? insightweb_si_submenu_items() : array();
		$label = (string) ( $items[ $tab ] ?? ( 'more' === $tab ? __( 'More from Kits', 'insightweb' ) : '' ) );
		return "InsightWeb \u{2039} " . ( '' !== $label ? $label . " \u{2039} " : '' ) . get_bloginfo( 'name' );
	},
	20
);
