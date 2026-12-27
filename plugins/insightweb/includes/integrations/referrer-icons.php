<?php
/**
 * Names and site icons of the referring sources (Top referrers, AI referrals, the Pages columns).
 *
 * The icon comes from the publishers' icons (sourceweb_favicon_url() in SourceWeb) when the host is a known publisher, else
 * from option insightweb_ref_icons (host => attachment ID, 0 = tried and none found). That option fills on the hourly
 * insightweb_fetch_favicons event, five hosts a run: the icon the site names in its own <link rel="icon">, then its
 * /favicon.ico, saved once into the Media Library as "Favicon: host". Only the referring site's own domain is asked, never
 * another service (11 Dec 2026). Nothing is fetched while a page is drawn; until then a monogram shows.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_REF_ICONS    = 'insightweb_ref_icons';
const INSIGHTWEB_SI_REF_ICONS_ON = 'insightweb_ref_icons_on';

/**
 * Whether referring-site favicon/logo fetching and display are enabled (default on).
 * Toggle via Settings option insightweb_ref_icons_on.
 */
function insightweb_si_ref_icons_enabled(): bool {
	return (bool) ( function_exists( 'get_option' ) ? get_option( INSIGHTWEB_SI_REF_ICONS_ON, 1 ) : 1 );
}

/**
 * The site a GA4 source stands for: "ig" and l.instagram.com are Instagram, t.co is X, and so on. '' when the source is
 * not a site (direct, a campaign name).
 *
 * @param string $src GA4 session source.
 */
function insightweb_si_ref_host( string $src ): string {
	$src   = strtolower( trim( $src ) );
	$alias = array(
		'ig'               => 'instagram.com',
		'instagram'        => 'instagram.com',
		'l.instagram.com'  => 'instagram.com',
		'facebook'         => 'facebook.com',
		'm.facebook.com'   => 'facebook.com',
		'l.facebook.com'   => 'facebook.com',
		'lm.facebook.com'  => 'facebook.com',
		't.co'             => 'x.com',
		'twitter.com'      => 'x.com',
		'linkedin'         => 'linkedin.com',
		'lnkd.in'          => 'linkedin.com',
		'reddit'           => 'reddit.com',
		'out.reddit.com'   => 'reddit.com',
		'whatsapp'         => 'whatsapp.com',
		'wa.me'            => 'whatsapp.com',
		'web.whatsapp.com' => 'whatsapp.com',
		'telegram'         => 'telegram.org',
		't.me'             => 'telegram.org',
		'l.threads.com'    => 'threads.com',
		'l.threads.net'    => 'threads.com',
	);
	if ( isset( $alias[ $src ] ) ) {
		return $alias[ $src ];
	}
	$host = preg_replace( '/^www\./', '', $src );
	return preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', (string) $host ) ? (string) $host : '';
}

/**
 * The icon of a source as HTML (16 px, decorative: the name is printed beside it).
 *
 * @param string $src GA4 session source.
 */
function insightweb_si_ref_icon( string $src ): string {
	$host = insightweb_si_ref_host( $src );
	$on   = insightweb_si_ref_icons_enabled();
	$url  = $on && '' !== $host && function_exists( 'sourceweb_favicon_url' ) ? sourceweb_favicon_url( $host ) : '';
	if ( $on && '' === $url && '' !== $host ) {
		$id  = (int) ( ( (array) get_option( INSIGHTWEB_SI_REF_ICONS, array() ) )[ $host ] ?? 0 );
		$url = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
	}
	if ( '' === $url ) {
		// No icon of the source's own: a neutral monogram (or a plain globe for a source that is not a site). A site can supply a logo through the insightweb_brand_icon filter.
		return insightweb_brand_icon( $host, 'source', '' !== $host ? '' : insightweb_icon( 'globe' ), $host );
	}
	return insightweb_brand_icon( $host, 'source', '<img src="' . esc_url( $url ) . '" alt="" width="16" height="16" loading="lazy" decoding="async">' );
}

/**
 * The name a source is shown under: one name per site, so "ig" and l.instagram.com are both Instagram. A site without a
 * name of its own shows its host; a source that is not a site (direct, a campaign name) shows as GA4 gives it.
 *
 * @param string $src GA4 session source.
 */
function insightweb_si_referrer_label( string $src ): string {
	$host  = insightweb_si_ref_host( $src );
	$names = array(
		'instagram.com'         => 'Instagram',
		'facebook.com'          => 'Facebook',
		'x.com'                 => 'X',
		'linkedin.com'          => 'LinkedIn',
		'reddit.com'            => 'Reddit',
		'whatsapp.com'          => 'WhatsApp',
		'telegram.org'          => 'Telegram',
		'threads.com'           => 'Threads',
		'youtube.com'           => 'YouTube',
		'linktr.ee'             => 'Linktree',
		'chatgpt.com'           => 'ChatGPT',
		'chat.openai.com'       => 'ChatGPT',
		'perplexity.ai'         => 'Perplexity',
		'gemini.google.com'     => 'Gemini',
		'copilot.microsoft.com' => 'Copilot',
		'claude.ai'             => 'Claude',
		'google.com'            => 'Google',
		'bing.com'              => 'Bing',
		'duckduckgo.com'        => 'DuckDuckGo',
	);
	$names = (array) apply_filters( 'insightweb_si_referrer_names', $names );
	if ( '' === $host ) {
		return trim( $src );
	}
	return (string) ( $names[ $host ] ?? $host );
}

/**
 * Rows of one source each, merged into one row per name (insightweb_si_referrer_label()): the number fields are added up, the
 * earliest "since" is kept. Order: as the first row of each name came.
 *
 * @param object[] $rows   Rows with a txt field.
 * @param string[] $fields Number fields to add up.
 * @return object[] Rows with txt = the source of the biggest row and label = the name.
 */
function insightweb_si_ref_merge( array $rows, array $fields ): array {
	$out = array();
	foreach ( $rows as $r ) {
		$label = insightweb_si_referrer_label( (string) $r->txt );
		$key   = strtolower( $label );
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ]        = clone $r;
			$out[ $key ]->label = $label;
			continue;
		}
		foreach ( $fields as $f ) {
			$out[ $key ]->$f = (float) $out[ $key ]->$f + (float) $r->$f;
		}
		if ( isset( $r->since ) && (string) $r->since < (string) $out[ $key ]->since ) {
			$out[ $key ]->since = $r->since;
		}
	}
	return array_values( $out );
}

/**
 * The two names that sent most, each with its icon, as HTML (the Pages columns).
 *
 * @param array $by Source => sessions.
 */
function insightweb_si_ref_top( array $by ): string {
	$n   = array();
	$src = array();
	foreach ( $by as $s => $v ) {
		$label         = insightweb_si_referrer_label( (string) $s );
		$n[ $label ]   = ( $n[ $label ] ?? 0 ) + (int) $v;
		$src[ $label ] = $src[ $label ] ?? (string) $s;
	}
	arsort( $n );
	$out = array();
	foreach ( array_slice( array_keys( $n ), 0, 2 ) as $label ) {
		$out[] = insightweb_si_ref_icon( $src[ $label ] ) . ' ' . esc_html( (string) $label );
	}
	return implode( ', ', $out );
}

/**
 * A source with its icon and its name, as HTML.
 *
 * @param string $src GA4 session source.
 */
function insightweb_si_ref_html( string $src ): string {
	return insightweb_si_ref_icon( $src ) . ' ' . esc_html( insightweb_si_referrer_label( $src ) );
}

/** The hosts the Overview shows (the 90 days of referral and AI rows) that have no icon yet and were not tried. */
function insightweb_si_ref_icons_wanted(): array {
	global $wpdb;
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return array();
	}
	$o     = insightweb_si_table( 'obs' );
	$since = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-90 days' )->format( 'Y-m-d' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$srcs = (array) $wpdb->get_col( $wpdb->prepare( "SELECT txt FROM %i WHERE src = 'ga4' AND metric IN ('ref', 'ai') AND period = 'day' AND d >= %s GROUP BY txt ORDER BY SUM(value) DESC LIMIT 60", $o, $since ) );
	// The linking sites of the Backlinks tab too (30 Nov 2026), the ones with the most links first.
	$l = insightweb_si_table( 'links' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$srcs = array_merge( $srcs, (array) $wpdb->get_col( $wpdb->prepare( 'SELECT domain FROM %i WHERE hidden = 0 GROUP BY domain ORDER BY COUNT(*) DESC LIMIT 60', $l ) ) );
	$have = (array) get_option( INSIGHTWEB_SI_REF_ICONS, array() );
	$want = array();
	foreach ( $srcs as $src ) {
		$host = insightweb_si_ref_host( (string) $src );
		if ( '' !== $host && ! array_key_exists( $host, $have ) && ( ! function_exists( 'sourceweb_favicon_url' ) || '' === sourceweb_favicon_url( $host ) ) ) {
			$want[ $host ] = true;
		}
	}
	return array_keys( $want );
}

/**
 * Whether Insightweb may fetch a site icon from this host. A public DNS name only (no address, no single-label or
 * local-looking name), and, when the site sets an allow-list with the `insightweb_favicon_hosts` filter, only those hosts
 * and their subdomains.
 *
 * @param string $host Host name.
 * @return bool
 */
function insightweb_favicon_host_ok( $host ) {
	$host = strtolower( trim( (string) $host ) );
	if ( strlen( $host ) > 253 || ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $host ) ) {
		return false;
	}
	if ( preg_match( '/\.(?:local|localhost|internal|lan|home|corp|test|invalid|example|onion)$/', $host ) ) {
		return false;
	}
	$allow = apply_filters( 'insightweb_favicon_hosts', array() );
	if ( is_array( $allow ) && $allow ) {
		foreach ( $allow as $ok ) {
			$ok = strtolower( trim( (string) $ok ) );
			if ( '' !== $ok && ( $host === $ok || substr( $host, -strlen( $ok ) - 1 ) === '.' . $ok ) ) {
				return true;
			}
		}
		return false;
	}
	return true;
}

/**
 * The places an icon is asked for, in order: the icons the referring site's home page names in its <link rel="icon">
 * tags, then its /favicon.ico. Nothing else is asked (11 Dec 2026: Google's favicon service was removed, so no visitor's
 * referrer is sent to a third party).
 *
 * @param string   $host Host name.
 * @param string[] $meta Icon addresses from the home page (insightweb_favicon_meta_icons()).
 * @return string[]
 */
function insightweb_favicon_sources( $host, $meta = array() ) {
	$out   = array_values( array_filter( (array) $meta, fn( $u ) => is_string( $u ) && insightweb_favicon_same_site( $u, $host ) ) );
	$out[] = 'https://' . $host . '/favicon.ico';
	return array_values( array_unique( $out ) );
}

/** Second-level labels that sit under a country code (co.uk, com.au): the registrable domain then has one more label. */
const INSIGHTWEB_FAVICON_SECOND_LEVEL = array( 'co', 'com', 'org', 'net', 'gov', 'edu', 'ac', 'ne', 'go', 'gob', 'or' );

/**
 * The registrable domain of a host: example.com for shop.example.com, example.co.uk for shop.example.co.uk.
 *
 * @param string $host Host name.
 * @return string
 */
function insightweb_favicon_registrable( string $host ): string {
	$parts = explode( '.', strtolower( trim( $host, '. ' ) ) );
	$n     = count( $parts );
	if ( $n < 2 ) {
		return implode( '.', $parts );
	}
	$last2 = $parts[ $n - 2 ] . '.' . $parts[ $n - 1 ];
	if ( $n >= 3 && 2 === strlen( $parts[ $n - 1 ] ) && in_array( $parts[ $n - 2 ], INSIGHTWEB_FAVICON_SECOND_LEVEL, true ) ) {
		return $parts[ $n - 3 ] . '.' . $last2; // a country-code ending: example.co.uk, shop.example.com.au
	}
	return $last2;
}

/**
 * Whether an address is on the referring site's own domain: the host itself, www. and its subdomains. Nothing else
 * (a CDN or another domain is refused, so a visitor's referrer is never sent to a third party).
 *
 * @param string $url  Address.
 * @param string $site The referring host.
 * @return bool
 */
function insightweb_favicon_same_site( string $url, string $site ): bool {
	$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
	$h      = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $h ) {
		return false;
	}
	$reg = insightweb_favicon_registrable( $site );
	return $h === $reg || substr( $h, -strlen( $reg ) - 1 ) === '.' . $reg;
}

/**
 * An absolute address from a Location header, relative to the address it came from ('' when it cannot be read).
 *
 * @param string $location Header value.
 * @param string $base     The address that answered.
 * @return string
 */
function insightweb_favicon_abs( string $location, string $base ): string {
	$location = trim( $location );
	if ( '' === $location ) {
		return '';
	}
	if ( preg_match( '#^https?://#i', $location ) ) {
		return $location;
	}
	$b = wp_parse_url( $base );
	if ( empty( $b['scheme'] ) || empty( $b['host'] ) ) {
		return '';
	}
	if ( 0 === strpos( $location, '//' ) ) {
		return $b['scheme'] . ':' . $location;
	}
	$origin = $b['scheme'] . '://' . $b['host'] . ( isset( $b['port'] ) ? ':' . $b['port'] : '' );
	if ( 0 === strpos( $location, '/' ) ) {
		return $origin . $location;
	}
	return $origin . rtrim( dirname( $b['path'] ?? '/' ), '/' ) . '/' . $location;
}

/** The largest icon kept, in bytes (300 KB). */
const INSIGHTWEB_FAVICON_MAX = 307200;

/**
 * Downloads one icon from an address the referring site named, with the safe HTTP API: no redirect to a private or local
 * address, at most two redirects, at most 300 KB. The file's own bytes must be PNG, ICO, JPEG, GIF or WebP (not SVG, not
 * HTML): the bytes decide, not the Content-Type header.
 *
 * @param string $url Address.
 * @return array{0: string, 1: string}|WP_Error The temporary file and its MIME type, or the reason.
 */
function insightweb_favicon_download( $url, $host = '' ) {
	$cur  = (string) $url;
	$hops = 0;
	while ( true ) {
		if ( '' !== $host && ! insightweb_favicon_same_site( $cur, $host ) ) {
			return new WP_Error( 'no_icon', __( 'The icon is on another domain, so it is not fetched.', 'insightweb' ) );
		}
		$res = wp_safe_remote_get(
			$cur,
			array(
				'timeout'             => 8,
				'redirection'         => 0, // each redirect is checked and followed here, never by the HTTP API
				'limit_response_size' => INSIGHTWEB_FAVICON_MAX,
				'user-agent'          => 'InsightWeb site-icon reader; ' . home_url( '/' ),
				'headers'             => array( 'Accept' => 'image/png,image/x-icon,image/jpeg,image/gif,image/webp;q=0.9' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'no_icon', __( 'The site did not answer with an icon.', 'insightweb' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
			$next = insightweb_favicon_abs( (string) wp_remote_retrieve_header( $res, 'location' ), $cur );
			if ( '' === $next || ++$hops > 2 ) {
				return new WP_Error( 'no_icon', __( 'The icon address redirects too far or to an unreadable address.', 'insightweb' ) );
			}
			$cur = $next;
			continue;
		}
		if ( 200 !== $code ) {
			return new WP_Error( 'no_icon', __( 'The site did not answer with an icon.', 'insightweb' ) );
		}
		break;
	}
	$body = (string) wp_remote_retrieve_body( $res );
	if ( strlen( $body ) >= INSIGHTWEB_FAVICON_MAX ) {
		return new WP_Error( 'too_big', __( 'The icon file is larger than 300 KB.', 'insightweb' ) );
	}
	if ( strlen( $body ) < 100 ) {
		return new WP_Error( 'no_icon', __( 'The address did not return an icon.', 'insightweb' ) );
	}
	$tmp = wp_tempnam( 'favicon' );
	if ( ! $tmp || false === file_put_contents( $tmp, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return new WP_Error( 'save_failed', __( 'The icon could not be saved to a temporary file.', 'insightweb' ) );
	}
	$type = (string) wp_get_image_mime( $tmp );
	if ( ! in_array( $type, array( 'image/png', 'image/x-icon', 'image/vnd.microsoft.icon', 'image/jpeg', 'image/gif', 'image/webp' ), true ) ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'no_icon', __( 'The address did not return an icon image (PNG, ICO, JPEG, GIF or WebP).', 'insightweb' ) );
	}
	return array( $tmp, $type );
}

/**
 * The icons a page names in its head: <link rel="icon">, "shortcut icon" and "apple-touch-icon", the largest first,
 * as absolute http(s) addresses. SVG is left out (it is not stored). No network: tests call it directly.
 *
 * @param string $html Page HTML (the head is enough).
 * @param string $host The page's host, for relative addresses.
 * @return string[]
 */
function insightweb_favicon_meta_icons( $html, $host ) {
	$found = array();
	if ( ! preg_match_all( '/<link\b[^>]*>/i', (string) $html, $tags ) ) {
		return array();
	}
	foreach ( $tags[0] as $tag ) {
		$attr = array();
		if ( preg_match_all( '/([a-z-]+)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $a ) {
				$attr[ strtolower( $a[1] ) ] = html_entity_decode( $a[3] ?? '' ) . ( $a[4] ?? '' ) . ( $a[5] ?? '' );
			}
		}
		$rel  = ' ' . strtolower( trim( (string) ( $attr['rel'] ?? '' ) ) ) . ' ';
		$href = trim( (string) ( $attr['href'] ?? '' ) );
		if ( '' === $href || ( false === strpos( $rel, ' icon ' ) && false === strpos( $rel, 'apple-touch-icon' ) ) ) {
			continue;
		}
		if ( 0 === strpos( $href, '//' ) ) {
			$href = 'https:' . $href;
		} elseif ( 0 === strpos( $href, '/' ) ) {
			$href = 'https://' . $host . $href;
		} elseif ( ! preg_match( '#^https?://#i', $href ) ) {
			if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $href ) ) {
				continue; // data:, javascript: and the like
			}
			$href = 'https://' . $host . '/' . ltrim( $href, './' );
		}
		$path = strtolower( (string) wp_parse_url( $href, PHP_URL_PATH ) );
		if ( '.svg' === substr( $path, -4 ) || 'image/svg+xml' === strtolower( (string) ( $attr['type'] ?? '' ) ) ) {
			continue;
		}
		$size           = preg_match( '/(\d+)x\d+/i', (string) ( $attr['sizes'] ?? '' ), $sz ) ? (int) $sz[1] : ( false !== strpos( $rel, 'apple-touch-icon' ) ? 180 : 32 );
		$found[ $href ] = max( $found[ $href ] ?? 0, $size );
	}
	arsort( $found );
	return array_slice( array_keys( $found ), 0, 3 );
}

/**
 * The icons named on a host's home page (one request, at most 256 KB read, never redirected off the safe list).
 *
 * @param string $host Host name.
 * @return string[]
 */
function insightweb_favicon_meta_fetch( $host ) {
	$res = wp_safe_remote_get(
		'https://' . $host . '/',
		array(
			'timeout'             => 6,
			'redirection'         => 2,
			'limit_response_size' => 262144,
			'user-agent'          => 'InsightWeb site-icon reader; ' . home_url( '/' ),
		)
	);
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return array();
	}
	return insightweb_favicon_meta_icons( (string) wp_remote_retrieve_body( $res ), $host );
}

/**
 * Download one site icon into the Media Library: the site's own icon first (insightweb_favicon_sources()). Never
 * called while a page is drawn; used by the hourly run and by an integration right after it is saved.
 *
 * @param string $host Host name.
 * @return int|WP_Error Attachment id, or an error whose code says why: bad_host, no_icon, too_big, save_failed.
 */
function insightweb_favicon_fetch( $host ) {
	if ( ! insightweb_favicon_host_ok( $host ) ) {
		return new WP_Error( 'bad_host', __( 'Not a public site name, so no icon was asked for.', 'insightweb' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$types  = array(
		'image/png'                => 'png',
		'image/x-icon'             => 'ico',
		'image/vnd.microsoft.icon' => 'ico',
		'image/jpeg'               => 'jpg',
		'image/gif'                => 'gif',
		'image/webp'               => 'webp',
	);
	$reason = new WP_Error( 'no_icon', __( 'The site names no icon in its page and has none at /favicon.ico.', 'insightweb' ) );
	foreach ( insightweb_favicon_sources( $host, insightweb_favicon_meta_fetch( $host ) ) as $from ) {
		$got = insightweb_favicon_download( $from, $host );
		if ( is_wp_error( $got ) ) {
			$reason = $got;
			continue;
		}
		list( $tmp, $type ) = $got;
		// WordPress allows one mime for .ico and checks the file against it; an ICO can be detected under the other name, so the
		// name it is allowed under is the one the file was detected as, for this upload only.
		$ico = static function ( $mimes ) use ( $type, $types ) {
			if ( 'ico' === ( $types[ $type ] ?? '' ) ) {
				$mimes['ico'] = $type;
			}
			return $mimes;
		};
		add_filter( 'upload_mimes', $ico );
		$id = media_handle_sideload(
			array(
				'name'     => 'favicon-' . sanitize_title( $host ) . '.' . ( $types[ $type ] ?? 'png' ),
				'tmp_name' => $tmp,
			),
			0,
			'Favicon: ' . $host
		);
		remove_filter( 'upload_mimes', $ico );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			$reason = new WP_Error( 'save_failed', $id->get_error_message() );
			continue;
		}
		update_post_meta( $id, '_insightweb_favicon_host', $host );
		insightweb_attachment_mark( (int) $id, 'favicon' ); // Marked so an uninstall removes it, and only it (includes/core/uninstall-attachments.php).
		return (int) $id;
	}
	return $reason;
}

// The hourly favicon run, booked once.
add_action(
	'init',
	function () {
		if ( ! insightweb_si_ref_icons_enabled() ) {
			wp_clear_scheduled_hook( 'insightweb_fetch_favicons' );
			return;
		}
		if ( ! wp_next_scheduled( 'insightweb_fetch_favicons' ) ) {
			wp_schedule_event( time() + 60, 'hourly', 'insightweb_fetch_favicons' );
		}
	}
);

// On the hourly favicon run: also fetch the icons of the referring sites (five a run at most).
add_action(
	'insightweb_fetch_favicons',
	function () {
		if ( ! insightweb_si_ref_icons_enabled() ) {
			return;
		}
		$want = array_slice( insightweb_si_ref_icons_wanted(), 0, 5 );
		if ( ! $want ) {
			return;
		}
		$have = (array) get_option( INSIGHTWEB_SI_REF_ICONS, array() );
		foreach ( $want as $host ) {
			$att           = insightweb_favicon_fetch( $host );
			$have[ $host ] = is_wp_error( $att ) ? 0 : (int) $att; // 0: tried, none found: the letter fallback
		}
		update_option( INSIGHTWEB_SI_REF_ICONS, $have, false );
	},
	30
);
