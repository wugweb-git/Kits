<?php
/**
 * Logos for services and referrers.
 *
 * Order of resolution (insightweb_brand_icon filter in insightweb-ui.php):
 *   1. a logo the owner chose in the Media Library (option insightweb_brand_logos: service id => attachment id),
 *   2. an icon tile already shipped in assets/icons (origin and licence: unknown, owner to confirm),
 *   3. the monogram chip.
 *
 * Optional, off by default: Brandfetch. When the owner switches it on and saves a key (Settings → Keys), a click on "Fetch" for one
 * service asks api.brandfetch.io once for that service's domain, downloads one PNG or SVG from cdn.brandfetch.io and adds it to the
 * Media Library. Nothing is fetched while a page loads, and a service that has a logo, or was tried in the last 30 days, is not asked again.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_LOGOS_OPTION      = 'insightweb_brand_logos';
const INSIGHTWEB_BRANDFETCH_ON     = 'insightweb_brandfetch_on';
const INSIGHTWEB_BRANDFETCH_TRIED  = 'insightweb_brandfetch_tried';
const INSIGHTWEB_BRANDFETCH_MAX    = 307200; // bytes: the largest file taken.
const INSIGHTWEB_BRANDFETCH_HOSTS  = array( 'api.brandfetch.io', 'cdn.brandfetch.io' );

/* ---------- Pure helpers (tested on their own) ---------- */

/** True for an https address on one of the two Brandfetch hosts. */
function insightweb_brandfetch_host_ok( string $url ): bool {
	$p = wp_parse_url( $url );
	return is_array( $p ) && 'https' === ( $p['scheme'] ?? '' ) && empty( $p['port'] ) && empty( $p['user'] ) && in_array( strtolower( (string) ( $p['host'] ?? '' ) ), INSIGHTWEB_BRANDFETCH_HOSTS, true );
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

/** Service id => attachment id. */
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
 * The services the Logos section lists: id => [ name, domain (for Brandfetch) ].
 * A site adds or changes entries with the filter insightweb_logo_services.
 */
function insightweb_logo_services(): array {
	$list = array(
		'search-console' => array( 'Google Search Console', 'search.google.com' ),
		'analytics'      => array( 'Google Analytics', 'analytics.google.com' ),
		'bing'           => array( 'Bing Webmaster', 'bing.com' ),
		'clarity'        => array( 'Microsoft Clarity', 'clarity.microsoft.com' ),
		'rank-math'      => array( 'Rank Math', 'rankmath.com' ),
		'site-kit'       => array( 'Site Kit', 'sitekit.withgoogle.com' ),
		'pagespeed'      => array( 'PageSpeed Insights', 'pagespeed.web.dev' ),
		'adsense'        => array( 'AdSense', 'adsense.google.com' ),
		'ahrefs'         => array( 'Ahrefs', 'ahrefs.com' ),
		'semrush'        => array( 'Semrush', 'semrush.com' ),
		'alerts'         => array( 'Google Alerts', 'google.com' ),
		'brandfetch'     => array( 'Brandfetch', 'brandfetch.com' ),
		'openai'         => array( 'OpenAI', 'openai.com' ),
		'anthropic'      => array( 'Anthropic', 'anthropic.com' ),
		'perplexity'     => array( 'Perplexity', 'perplexity.ai' ),
		'mistral'        => array( 'Mistral', 'mistral.ai' ),
		'google'         => array( 'Google', 'google.com' ),
		'apple'          => array( 'Apple', 'apple.com' ),
		'amazon'         => array( 'Amazon', 'amazon.com' ),
		'duckduckgo'     => array( 'DuckDuckGo', 'duckduckgo.com' ),
		'meta'           => array( 'Meta', 'meta.com' ),
	);
	$out = array();
	foreach ( (array) apply_filters( 'insightweb_logo_services', $list ) as $id => $v ) {
		$id = sanitize_key( (string) $id );
		if ( '' !== $id && is_array( $v ) && isset( $v[0] ) ) {
			$out[ $id ] = array( (string) $v[0], (string) ( $v[1] ?? '' ) );
		}
	}
	return $out;
}

/** Where a service's logo comes from now: 'library', 'tile' or 'monogram'. */
function insightweb_logo_source( string $slug ): string {
	if ( isset( insightweb_logo_ids()[ $slug ] ) && '' !== (string) wp_get_attachment_image_url( insightweb_logo_ids()[ $slug ], 'thumbnail' ) ) {
		return 'library';
	}
	$file = insightweb_brand_files()[ $slug ] ?? '';
	return '' !== $file && file_exists( INSIGHTWEB_DIR . 'assets/icons/' . $file . '.svg' ) ? 'tile' : 'monogram';
}

function insightweb_brandfetch_enabled(): bool {
	return (bool) get_option( INSIGHTWEB_BRANDFETCH_ON, false ) && '' !== insightweb_key( 'INSIGHTWEB_BRANDFETCH_KEY' );
}

/* ---------- The controls ---------- */

/**
 * Choose, Replace, Remove (and Fetch when Brandfetch is on) for one service. They are plain buttons: assets/js/insightweb-logos.js opens the
 * Media Library and posts the choice, so they sit inside other forms without nesting one.
 *
 * @param string $slug Service id.
 * @param string $name Display name.
 */
function insightweb_logo_controls( string $slug, string $name ): string {
	if ( ! current_user_can( 'manage_options' ) || '' === $slug ) {
		return '';
	}
	$has  = 'library' === insightweb_logo_source( $slug );
	$data = ' data-insightweb-logo="' . esc_attr( $slug ) . '" data-name="' . esc_attr( $name ) . '"';
	/* translators: %s: service name. */
	$choose = sprintf( $has ? __( 'Replace logo of %s', 'insightweb' ) : __( 'Choose logo for %s', 'insightweb' ), $name );
	$out    = '<span class="insightweb-logo-controls">' . insightweb_btn( $has ? __( 'Replace logo', 'insightweb' ) : __( 'Choose logo', 'insightweb' ), 'image', array( 'size' => 'sm', 'attrs' => $data . ' data-act="choose" aria-label="' . esc_attr( $choose ) . '"' ) );
	if ( $has ) {
		/* translators: %s: service name. */
		$out .= insightweb_btn( __( 'Remove logo', 'insightweb' ), 'trash', array( 'size' => 'sm', 'attrs' => $data . ' data-act="remove" aria-label="' . esc_attr( sprintf( __( 'Remove logo of %s', 'insightweb' ), $name ) ) . '"' ) );
	} elseif ( insightweb_brandfetch_enabled() && '' !== ( insightweb_logo_services()[ $slug ][1] ?? '' ) ) {
		/* translators: %s: service name. */
		$out .= insightweb_btn( __( 'Fetch logo', 'insightweb' ), 'download', array( 'size' => 'sm', 'attrs' => $data . ' data-act="fetch" aria-label="' . esc_attr( sprintf( __( 'Fetch logo of %s from Brandfetch', 'insightweb' ), $name ) ) . '"' ) );
	}
	return $out . '</span>';
}

add_action(
	'admin_enqueue_scripts',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['page'] ) || ! defined( 'INSIGHTWEB_SI_SLUG' ) || INSIGHTWEB_SI_SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'insightweb-logos', plugins_url( 'assets/js/insightweb-logos.js', INSIGHTWEB_DIR . 'insightweb.php' ), array( 'media-editor' ), '1.4.4-logos1', array( 'in_footer' => true ) );
		wp_localize_script(
			'insightweb-logos',
			'insightwebLogos',
			array(
				'post'  => admin_url( 'admin-post.php' ),
				'nonce' => wp_create_nonce( 'insightweb_logo' ),
				'title' => __( 'Choose a logo', 'insightweb' ),
				'use'   => __( 'Use this logo', 'insightweb' ),
			)
		);
	}
);

/* ---------- Saving ---------- */

/** The notice after a change. */
function insightweb_logo_notice( string $code ): array {
	$m = array(
		'saved'    => array( 'success', __( 'Logo saved.', 'insightweb' ) ),
		'removed'  => array( 'success', __( 'Logo removed. The shipped icon or the monogram shows instead.', 'insightweb' ) ),
		'fetched'  => array( 'success', __( 'Logo fetched from Brandfetch and added to the Media Library.', 'insightweb' ) ),
		'bad'      => array( 'error', __( 'That file is not a PNG, SVG, JPEG, WebP or GIF image of yours.', 'insightweb' ) ),
		'off'      => array( 'warning', __( 'Brandfetch is off, or no Brandfetch key is saved (Settings → Keys).', 'insightweb' ) ),
		'tried'    => array( 'warning', __( 'Brandfetch was asked for this service in the last 30 days and had nothing usable. Choose a logo by hand.', 'insightweb' ) ),
		'failed'   => array( 'error', __( 'Brandfetch gave no usable logo (key refused, no answer, or the file was too big or not a safe PNG or SVG).', 'insightweb' ) ),
		'settings' => array( 'success', __( 'Logo settings saved.', 'insightweb' ) ),
	);
	return $m[ $code ] ?? array( '', '' );
}

add_action(
	'admin_notices',
	function () {
		if ( ! isset( $_GET['insightweb_logo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message only.
			return;
		}
		$n = insightweb_logo_notice( sanitize_key( wp_unslash( $_GET['insightweb_logo'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $n[0] ) {
			wp_admin_notice( esc_html( $n[1] ), array( 'type' => $n[0] ) );
		}
	}
);

/** Is this attachment an image the owner may use as a logo? */
function insightweb_logo_attachment_ok( int $id ): bool {
	return $id > 0 && 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id )
		&& in_array( (string) get_post_mime_type( $id ), array( 'image/png', 'image/svg+xml', 'image/jpeg', 'image/webp', 'image/gif' ), true );
}

/** Save or remove one logo. */
function insightweb_logo_set( string $slug, int $attachment ): bool {
	$ids = insightweb_logo_ids();
	if ( 0 === $attachment ) {
		unset( $ids[ $slug ] );
	} elseif ( insightweb_logo_attachment_ok( $attachment ) && count( $ids ) < 200 ) {
		$ids[ $slug ] = $attachment;
	} else {
		return false;
	}
	update_option( INSIGHTWEB_LOGOS_OPTION, $ids, false );
	return true;
}

add_action(
	'admin_post_insightweb_logo',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_logo' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$slug = isset( $_POST['service'] ) ? sanitize_key( wp_unslash( $_POST['service'] ) ) : '';
		$act  = isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '';
		$code = 'bad';
		if ( '' !== $slug && strlen( $slug ) <= 40 ) {
			if ( 'choose' === $act ) {
				$code = insightweb_logo_set( $slug, isset( $_POST['attachment'] ) ? absint( wp_unslash( $_POST['attachment'] ) ) : 0 ) ? 'saved' : 'bad';
			} elseif ( 'remove' === $act ) {
				$code = insightweb_logo_set( $slug, 0 ) ? 'removed' : 'bad';
			} elseif ( 'fetch' === $act ) {
				$code = insightweb_brandfetch_fetch( $slug );
			} elseif ( 'brandfetch' === $act ) {
				update_option( INSIGHTWEB_BRANDFETCH_ON, ! empty( $_POST['on'] ) ? 1 : 0, false );
				$code = 'settings';
			}
		}
		wp_safe_redirect( add_query_arg( 'insightweb_logo', $code, remove_query_arg( 'insightweb_logo', (string) wp_get_referer() ) ?: admin_url( 'admin.php?page=insightweb&tab=settings' ) ) );
		exit;
	}
);

/* ---------- Brandfetch (off by default) ---------- */

/**
 * The key test for Settings → Keys: one call for brandfetch.com.
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_brandfetch( string $value ) {
	$r = wp_safe_remote_get( 'https://api.brandfetch.io/v2/brands/brandfetch.com', array( 'timeout' => 10, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . $value, 'Accept' => 'application/json' ) ) );
	if ( is_wp_error( $r ) ) {
		return new WP_Error( 'insightweb_bf', __( 'Brandfetch did not answer.', 'insightweb' ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	if ( 200 === $code ) {
		return true;
	}
	if ( in_array( $code, array( 401, 403 ), true ) ) {
		return new WP_Error( 'insightweb_bf', __( 'Brandfetch refused the key.', 'insightweb' ) );
	}
	if ( 429 === $code ) {
		return new WP_Error( 'insightweb_bf', __( 'Brandfetch quota used up.', 'insightweb' ) );
	}
	/* translators: %d: HTTP status. */
	return new WP_Error( 'insightweb_bf', sprintf( __( 'Brandfetch answered %d.', 'insightweb' ), $code ) );
}

add_filter(
	'insightweb_keys',
	function ( $list ) {
		$list   = (array) $list;
		$list[] = array(
			'id'      => 'INSIGHTWEB_BRANDFETCH_KEY',
			'label'   => __( 'Brandfetch API key (optional, logos)', 'insightweb' ),
			'help'    => __( 'Only used when "Fetch logos from Brandfetch" is switched on under Settings → Logos, and only when you press Fetch for one service.', 'insightweb' ),
			'test'    => 'insightweb_key_test_brandfetch',
			'used_by' => 'brandfetch',
		);
		return $list;
	}
);

/**
 * Take one logo for a service from Brandfetch into the Media Library. Only from the Fetch button, never at page load.
 *
 * @param string $slug Service id.
 * @return string Notice code.
 */
function insightweb_brandfetch_fetch( string $slug ): string {
	if ( ! insightweb_brandfetch_enabled() ) {
		return 'off';
	}
	$domain = insightweb_logo_services()[ $slug ][1] ?? '';
	if ( '' === $domain || isset( insightweb_logo_ids()[ $slug ] ) ) {
		return 'bad';
	}
	$tried = (array) get_option( INSIGHTWEB_BRANDFETCH_TRIED, array() );
	if ( ! empty( $tried[ $slug ] ) && (int) $tried[ $slug ] > time() - 30 * DAY_IN_SECONDS ) {
		return 'tried';
	}
	$tried[ $slug ] = time();
	update_option( INSIGHTWEB_BRANDFETCH_TRIED, $tried, false );
	$url = 'https://api.brandfetch.io/v2/brands/' . rawurlencode( $domain ); // The only thing sent: the service's public domain.
	$r   = wp_safe_remote_get( $url, array( 'timeout' => 10, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . insightweb_key( 'INSIGHTWEB_BRANDFETCH_KEY' ), 'Accept' => 'application/json' ) ) );
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
		return 'failed';
	}
	$brand = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	foreach ( is_array( $brand ) ? insightweb_brandfetch_pick( $brand ) : array() as $cand ) {
		$id = insightweb_brandfetch_sideload( $cand[0], $cand[1], $slug );
		if ( $id > 0 ) {
			insightweb_logo_set( $slug, $id );
			return 'fetched';
		}
	}
	return 'failed';
}

/**
 * Download one file from cdn.brandfetch.io (size cap, PNG or SVG only, SVG cleaned) and add it to the Media Library.
 *
 * @param string $src    Address on cdn.brandfetch.io.
 * @param string $format 'png' or 'svg'.
 * @param string $slug   Service id (the file's name).
 * @return int Attachment id, 0 on any problem.
 */
function insightweb_brandfetch_sideload( string $src, string $format, string $slug ): int {
	if ( ! insightweb_brandfetch_host_ok( $src ) || ! in_array( $format, array( 'png', 'svg' ), true ) ) {
		return 0;
	}
	$r = wp_safe_remote_get( $src, array( 'timeout' => 15, 'redirection' => 0, 'limit_response_size' => INSIGHTWEB_BRANDFETCH_MAX + 1 ) );
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
		return 0;
	}
	$body = (string) wp_remote_retrieve_body( $r );
	if ( '' === $body || strlen( $body ) > INSIGHTWEB_BRANDFETCH_MAX ) {
		return 0;
	}
	if ( 'png' === $format ? ! insightweb_is_png( $body ) : '' === ( $body = insightweb_svg_clean( $body ) ) ) {
		return 0;
	}
	$allow_svg = static function ( $mimes ) {
		$mimes['svg'] = 'image/svg+xml';
		return $mimes;
	};
	add_filter( 'upload_mimes', $allow_svg );
	$up = wp_upload_bits( 'logo-' . $slug . '.' . $format, null, $body );
	remove_filter( 'upload_mimes', $allow_svg );
	if ( ! empty( $up['error'] ) || empty( $up['file'] ) ) {
		return 0;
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
		return 0;
	}
	if ( 'png' === $format ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( (int) $id, wp_generate_attachment_metadata( (int) $id, $up['file'] ) );
	}
	return (int) $id;
}

/* ---------- Settings → Logos ---------- */

add_action(
	'insightweb_si_settings_rows',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<tr id="iw-logos"><th scope="row"><label>' . esc_html__( 'Logos', 'insightweb' ) . '</label></th><td>';
		echo '<p class="insightweb-help">' . esc_html__( 'Each service shows the logo you choose from the Media Library. Without one it shows the icon shipped with the plugin, or a letter in a circle.', 'insightweb' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="insightweb-field insightweb-field--inline">';
		wp_nonce_field( 'insightweb_logo' );
		echo '<input type="hidden" name="action" value="insightweb_logo"><input type="hidden" name="act" value="brandfetch">';
		echo '<label class="insightweb-check"><input type="checkbox" name="on" value="1"' . checked( (bool) get_option( INSIGHTWEB_BRANDFETCH_ON, false ), true, false ) . '> ' . esc_html__( 'Fetch logos from Brandfetch (off by default)', 'insightweb' ) . '</label> ';
		echo insightweb_btn( __( 'Save', 'insightweb' ), 'save', array( 'type' => 'submit', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<span class="insightweb-hint">' . esc_html__( 'When on, and a Brandfetch key is saved under Keys, pressing Fetch sends that service\'s domain (for example ahrefs.com) to Brandfetch once and adds the logo to your Media Library. Nothing is sent when a page loads.', 'insightweb' ) . '</span></form>';
		echo '<ul class="insightweb-rows">';
		$src_label = array(
			'library'  => array( 'success', __( 'Your logo', 'insightweb' ), 'image' ),
			'tile'     => array( 'neutral', __( 'Shipped icon', 'insightweb' ), 'image' ),
			'monogram' => array( 'neutral', __( 'Letter', 'insightweb' ), 'minus' ),
		);
		foreach ( insightweb_logo_services() as $slug => $s ) {
			$state = insightweb_logo_source( $slug );
			echo '<li class="insightweb-row"><span class="insightweb-row__mark">' . insightweb_brand_chip( $slug, $s[0] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			echo '<div class="insightweb-row__main"><h3 class="insightweb-row__name">' . esc_html( $s[0] ) . '</h3><p class="insightweb-row__desc">' . esc_html( $s[1] ) . '</p></div>';
			echo '<div class="insightweb-row__status">' . insightweb_pill( $src_label[ $state ][0], $src_label[ $state ][1], $src_label[ $state ][2] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			echo '<div class="insightweb-row__actions">' . insightweb_logo_controls( $slug, $s[0] ) . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</ul></td></tr>';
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
