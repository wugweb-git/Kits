<?php
/**
 * News attribution, Google News pattern.
 *
 * - [sourceweb_source_row]          favicon (16px) + publisher name, plain text, for cards (the card itself is the link).
 * - [sourceweb_source_row link="1"] the same row on the item page, linked to the original (new tab, noopener nofollow).
 * - Relative time ("3 hours ago", then the date after a week) on news card dates.
 * - Favicons fetched once per publisher host into the media library by a cron job; letter fallback until then.
 * - News and legal slugs never end with the publisher (e.g. -example-com); old URLs 301 via WordPress's old-slug redirect.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A source meta value (sourceweb_source_url, _name or _date).
 *
 * @param int    $id    Post ID.
 * @param string $field url|name|date.
 * @return string
 */
function sourceweb_source_meta( $id, $field ) {
	return (string) get_post_meta( $id, 'sourceweb_source_' . $field, true );
}

/**
 * Publisher name and host for an item.
 *
 * @param int $id Post ID.
 * @return array{0: string, 1: string} name, host.
 */
function sourceweb_publisher_of( $id ) {
	$url  = (string) sourceweb_source_meta( $id, 'url' );
	$host = sourceweb_host( $url );
	$name = (string) sourceweb_source_meta( $id, 'name' );
	$name = preg_replace( '/\s+[–-]\s+(Energy & Environment|Circulars|Notifications)$/u', '', $name ); // feed labels are not the publisher
	return array( $name ? $name : $host, $host );
}

/**
 * Favicon URL for a host from the media library, or '' while it has not been fetched.
 *
 * @param string $host Host.
 * @return string
 */
function sourceweb_favicon_url( $host ) {
	$p  = sourceweb_publishers();
	$id = (int) ( $p[ $host ]['icon'] ?? 0 );
	return $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
}

/**
 * The plugin's own small front-end stylesheet (assets/css/sourceweb-front.css): loaded only where the plugin prints its
 * source row or card date, so a page without them gets nothing extra. It needs no theme and no other plugin.
 */
function sourceweb_front_style(): void {
	if ( ! defined( 'SOURCEWEB_FILE' ) ) {
		return;
	}
	if ( ! wp_style_is( 'sourceweb-front', 'registered' ) ) {
		wp_register_style( 'sourceweb-front', plugins_url( 'assets/css/sourceweb-front.css', SOURCEWEB_FILE ), array(), defined( 'SOURCEWEB_VERSION' ) ? SOURCEWEB_VERSION : false );
	}
	wp_enqueue_style( 'sourceweb-front' );
	wp_enqueue_script( 'sourceweb-ui', plugins_url( 'assets/js/sourceweb-ui.js', SOURCEWEB_FILE ), array(), defined( 'SOURCEWEB_VERSION' ) ? SOURCEWEB_VERSION : false, array( 'in_footer' => true, 'strategy' => 'defer' ) ); // enqueued while the page is drawn, it prints with the footer styles
}

/**
 * Source row: favicon + publisher.
 *
 * @param int  $id   Post ID.
 * @param bool $link Link to the original.
 * @return string
 */
function sourceweb_source_row_html( $id, $link = false ) {
	list( $name, $host ) = sourceweb_publisher_of( $id );
	if ( '' === $name ) {
		return '';
	}
	sourceweb_front_style();
	$icon = $host ? sourceweb_favicon_url( $host ) : '';
	$mark = $icon
		? '<img class="sourceweb-src-icon" src="' . esc_url( $icon ) . '" alt="" width="16" height="16" loading="lazy" decoding="async">' // the name is printed beside it (sourceweb-src-name), so the icon is decorative
		: '<span class="sourceweb-src-icon sourceweb-src-icon--letter" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span>';
	$mark = sourceweb_brand_icon( (string) $host, 'source', $mark, $name ); // the source's own icon first, else the letter chip; a site can supply a logo through the sourceweb_brand_icon filter
	$url  = (string) sourceweb_source_meta( $id, 'url' );
	$text = '<span class="sourceweb-src-name">' . esc_html( $name ) . '</span>';
	if ( $link && $url ) {
		return '<p class="sourceweb-src sourceweb-src--link"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener nofollow">' . $mark . $text . '</a></p>';
	}
	return '<p class="sourceweb-src">' . $mark . $text . '</p>';
}

add_shortcode(
	'sourceweb_source_row',
	function ( $atts ) {
		$a = shortcode_atts( array( 'link' => '0' ), $atts );
		return sourceweb_source_row_html( (int) get_the_ID(), '1' === (string) $a['link'] );
	}
);

/**
 * Best publish timestamp: the ingest time when it is the same day as the source date, else noon on the source date.
 *
 * @param int $id Post ID.
 * @return int
 */
function sourceweb_published_ts( $id ) {
	$src  = (string) sourceweb_source_meta( $id, 'date' );
	$post = (int) get_post_time( 'U', true, $id );
	if ( ! $src ) {
		return $post;
	}
	$day = sourceweb_market_noon( $src ); // noon on the source date, in the market's time zone (sourceweb_market)
	return ( wp_date( 'Y-m-d', $post ) === $src ) ? min( $post, time() ) : $day;
}

/**
 * Relative time, Google News style: "3 hours ago", "2 days ago", then the date in the site format ("5 Oct 2026").
 *
 * @param int $id Post ID.
 * @return string <time> element.
 */
function sourceweb_rel_time_html( $id ) {
	$ts   = sourceweb_published_ts( $id );
	$diff = time() - $ts;
	if ( $diff < 7 * DAY_IN_SECONDS && $diff >= 0 && ! is_front_page() ) { // the home page shows the date, like its Library cards (owner, 18 Oct 2026)
		/* translators: %s: human time difference, e.g. 3 hours. */
		$label = $diff < MINUTE_IN_SECONDS * 2 ? __( 'Just now', 'sourceweb' ) : sprintf( __( '%s ago', 'sourceweb' ), human_time_diff( $ts, time() ) );
	} else {
		$label = wp_date( (string) get_option( 'date_format' ), $ts ); // the site's one date format, with the year
	}
	$src   = (string) sourceweb_source_meta( $id, 'date' );
	$exact = ! $src || wp_date( 'Y-m-d', (int) get_post_time( 'U', true, $id ) ) === $src; // only the date is known otherwise
	return '<time class="sourceweb-rel-time" datetime="' . esc_attr( $exact ? gmdate( 'c', $ts ) : $src ) . '" title="' . esc_attr( wp_date( $exact ? get_option( 'date_format' ) . ', ' . get_option( 'time_format' ) : (string) get_option( 'date_format' ), $ts ) ) . '">' . esc_html( $label ) . '</time>';
}

// News card dates (core post-date block inside query loops) use relative time.
add_filter(
	'render_block_core/post-date',
	function ( $html, $block, $instance ) {
		$id = (int) ( $instance->context['postId'] ?? 0 );
		if ( ! $id || sourceweb_news_type() !== get_post_type( $id ) || ( is_singular() && get_queried_object_id() === $id ) ) {
			return $html;
		}
		sourceweb_front_style();
		return '<div class="wp-block-post-date sourceweb-card-time">' . sourceweb_rel_time_html( $id ) . '</div>';
	},
	20,
	3
);

/* ---------- Favicons: once per host, into the media library ---------- */

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'sourceweb_fetch_favicons' ) ) {
			wp_schedule_event( time() + 60, 'hourly', 'sourceweb_fetch_favicons' );
		}
	}
);

add_action( 'sourceweb_fetch_favicons', 'sourceweb_fetch_favicons_run' ); // the hourly favicon run; a hook name other code may listen on and already booked on live, so it keeps its name

// Switched off: the favicon run comes off (booked again on the next request after it is switched back on).
register_deactivation_hook(
	SOURCEWEB_FILE,
	function () {
		wp_unschedule_hook( 'sourceweb_fetch_favicons' );
	}
);

/**
 * Whether Sourceweb may fetch a site icon from this host. A public DNS name only (no address, no single-label or
 * local-looking name), and, when the site sets an allow-list with the `sourceweb_favicon_hosts` filter, only those hosts
 * and their subdomains. Google's favicon service is used unless `sourceweb_favicon_third_party` returns false.
 *
 * @param string $host Host name.
 * @return bool
 */
function sourceweb_favicon_host_ok( $host ) {
	$host = strtolower( trim( (string) $host ) );
	if ( strlen( $host ) > 253 || ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $host ) ) {
		return false;
	}
	if ( preg_match( '/\.(?:local|localhost|internal|lan|home|corp|test|invalid|example|onion)$/', $host ) ) {
		return false;
	}
	$allow = apply_filters( 'sourceweb_favicon_hosts', array() );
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
 * The places an icon is asked for, in order: Google's favicon service (unless switched off), then the site itself.
 *
 * @param string $host Host name.
 * @return string[]
 */
function sourceweb_favicon_sources( $host ) {
	$out = array();
	if ( apply_filters( 'sourceweb_favicon_third_party', true ) ) {
		$out[] = 'https://www.google.com/s2/favicons?sz=64&domain=' . rawurlencode( $host );
	}
	$out[] = 'https://' . $host . '/favicon.ico';
	return $out;
}

/** Fetch up to 10 publisher favicons into the media library (hourly cron). */
function sourceweb_fetch_favicons_run() {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$pubs = sourceweb_publishers();
	$done = 0;
	foreach ( $pubs as $host => $p ) {
		if ( array_key_exists( 'icon', $p ) || ! (int) ( $p['count'] ?? 0 ) || $done >= 10 || ! sourceweb_favicon_host_ok( $host ) ) {
			continue;
		}
		$done++;
		$att = 0;
		foreach ( sourceweb_favicon_sources( $host ) as $src ) {
			$tmp = download_url( $src, 15 );
			if ( is_wp_error( $tmp ) ) {
				continue;
			}
			$type = wp_get_image_mime( $tmp );
			if ( ! $type || filesize( $tmp ) < 100 ) {
				wp_delete_file( $tmp );
				continue;
			}
			$ext = array( 'image/png' => 'png', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp' )[ $type ] ?? 'png';
			$id  = media_handle_sideload( array( 'name' => 'favicon-' . sanitize_title( $host ) . '.' . $ext, 'tmp_name' => $tmp ), 0, 'Favicon: ' . $host );
			if ( ! is_wp_error( $id ) ) {
				update_post_meta( $id, '_sourceweb_favicon_host', $host );
				$att = (int) $id;
				break;
			}
		}
		$pubs[ $host ]['icon'] = $att; // 0 = tried, use the letter fallback
	}
	if ( $done ) {
		update_option( SOURCEWEB_PUB_OPTION, $pubs, false );
	}
}

/* ---------- Slugs without the publisher ---------- */

/**
 * Slug without a trailing publisher (domain or name).
 *
 * @param string $slug Slug.
 * @param int    $id   Post ID.
 * @return string
 */
function sourceweb_clean_news_slug( $slug, $id ) {
	list( $name, $host ) = sourceweb_publisher_of( $id );
	$cands = array_filter(
		array_unique(
			array(
				sanitize_title( str_replace( '.', '-', $host ) ),
				sanitize_title( preg_replace( '/\.[a-z.]+$/', '', $host ) ),
				sanitize_title( $name ),
				sanitize_title( str_replace( '.', '-', (string) sourceweb_source_meta( $id, 'name' ) ) ),
			)
		)
	);
	usort( $cands, fn( $a, $b ) => strlen( $b ) - strlen( $a ) );
	$title = sanitize_title( get_post_field( 'post_title', $id ) );
	foreach ( $cands as $c ) {
		// Never cut words that are part of the headline itself (e.g. "... Board of Education of Ruritania").
		if ( str_ends_with( $title, '-' . $c ) || $title === $c ) {
			continue;
		}
		if ( strlen( $slug ) > strlen( $c ) + 10 && str_ends_with( $slug, '-' . $c ) ) {
			return substr( $slug, 0, -strlen( $c ) - 1 );
		}
	}
	return $slug;
}

// New items: strip the publisher when the slug is created at publish time.
add_filter(
	'wp_insert_post_data',
	function ( $data, $postarr ) {
		if ( ! in_array( $data['post_type'], sourceweb_sourced_types(), true ) || empty( $postarr['ID'] ) || empty( $data['post_name'] ) ) {
			return $data;
		}
		$clean = sourceweb_clean_news_slug( $data['post_name'], (int) $postarr['ID'] );
		if ( $clean !== $data['post_name'] ) {
			$data['post_name'] = wp_unique_post_slug( $clean, (int) $postarr['ID'], $data['post_status'], $data['post_type'], (int) $data['post_parent'] );
		}
		return $data;
	},
	10,
	2
);

/** The post type whose news cards show relative time (the first sourced type). */
function sourceweb_news_type() {
	$t = sourceweb_sourced_types();
	return (string) reset( $t );
}


