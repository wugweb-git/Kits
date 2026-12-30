<?php
/**
 * Semrush, read only: one monthly domain summary for the site, on the button press. Off until the Semrush key passes its test,
 * and off again when the key changes. Every request sent counts against a monthly unit cap, even one that fails, because
 * Semrush bills each request in API units (Monthly Domain Summaries: 10 units per request). Semrush's v3 overview endpoints are
 * deprecated, so this reads v4 Domain Analytics. The Connections card shows the last read and the units used this month.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SEMRUSH_CALL_UNITS   = 10;               // Semrush's price per Monthly Domain Summaries request (v4 docs).
const INSIGHTWEB_SEMRUSH_DEFAULT_CAP  = 100;              // Units per calendar month (ten reads) unless the owner sets the cap.
const INSIGHTWEB_SEMRUSH_KEY_ID       = 'INSIGHTWEB_SEMRUSH_KEY';
const INSIGHTWEB_SEMRUSH_OPT_VERIFIED = 'insightweb_semrush_verified'; // Fingerprint of the key that passed its test (never the key).
const INSIGHTWEB_SEMRUSH_OPT_LEDGER   = 'insightweb_semrush_ledger';  // Month and units sent in it.
const INSIGHTWEB_SEMRUSH_OPT_LAST     = 'insightweb_semrush_last';    // The last read: domain, date, traffic, keywords, units.
const INSIGHTWEB_SEMRUSH_OPT_CAP      = 'insightweb_semrush_cap';     // Units per month.
const INSIGHTWEB_SEMRUSH_COUNTRY      = 'us';                         // Default database when option unset.
const INSIGHTWEB_SEMRUSH_DEVICE       = 'desktop';
const INSIGHTWEB_SEMRUSH_OPT_COUNTRY  = 'insightweb_semrush_country'; // Optional ISO-2 database override (Section 9.30 IW-14).
const INSIGHTWEB_SEMRUSH_OPT_DEVICE   = 'insightweb_semrush_device';  // Optional desktop|mobile override (Section 9.30 IW-14).

/** Configured Semrush country database (2-letter ISO code, default 'us'). Pure when passed $raw. */
function insightweb_semrush_country( ?string $raw = null ): string {
	$val = null !== $raw ? $raw : ( function_exists( 'get_option' ) ? (string) get_option( INSIGHTWEB_SEMRUSH_OPT_COUNTRY, INSIGHTWEB_SEMRUSH_COUNTRY ) : INSIGHTWEB_SEMRUSH_COUNTRY );
	$val = strtolower( preg_replace( '/[^a-zA-Z]/', '', $val ) );
	return 2 === strlen( $val ) ? $val : INSIGHTWEB_SEMRUSH_COUNTRY;
}

/** Configured Semrush device type ('desktop' or 'mobile', default 'desktop'). Pure when passed $raw. */
function insightweb_semrush_device( ?string $raw = null ): string {
	$val = null !== $raw ? $raw : ( function_exists( 'get_option' ) ? (string) get_option( INSIGHTWEB_SEMRUSH_OPT_DEVICE, INSIGHTWEB_SEMRUSH_DEVICE ) : INSIGHTWEB_SEMRUSH_DEVICE );
	$val = strtolower( trim( $val ) );
	return in_array( $val, array( 'desktop', 'mobile' ), true ) ? $val : INSIGHTWEB_SEMRUSH_DEVICE;
}

/** A fingerprint of a key for "did this key pass its test": keyed with the site's salt, so the key itself is not stored. */
function insightweb_semrush_fingerprint( string $key ): string {
	return hash_hmac( 'sha256', $key, wp_salt( 'auth' ) );
}

/** The calendar month a unit is counted in (UTC). */
function insightweb_semrush_month( int $now = 0 ): string {
	return gmdate( 'Y-m', $now > 0 ? $now : time() );
}

/** The monthly cap in units. Never below one request. */
function insightweb_semrush_cap(): int {
	return max( INSIGHTWEB_SEMRUSH_CALL_UNITS, (int) get_option( INSIGHTWEB_SEMRUSH_OPT_CAP, INSIGHTWEB_SEMRUSH_DEFAULT_CAP ) );
}

/** Units sent this month. A ledger from another month counts as none. */
function insightweb_semrush_used( int $now = 0 ): int {
	$l = get_option( INSIGHTWEB_SEMRUSH_OPT_LEDGER, array() );
	if ( ! is_array( $l ) || ( $l['month'] ?? '' ) !== insightweb_semrush_month( $now ) ) {
		return 0;
	}
	return (int) ( $l['units'] ?? 0 );
}

/** Pure: whether one more request fits under the cap. */
function insightweb_semrush_can_spend( int $used, int $cap, int $cost = INSIGHTWEB_SEMRUSH_CALL_UNITS ): bool {
	return $used + $cost <= $cap;
}

/** Whether the saved key is the one that passed its test. A changed or cleared key is off again. */
function insightweb_semrush_verified(): bool {
	$key = insightweb_key( INSIGHTWEB_SEMRUSH_KEY_ID );
	if ( '' === $key ) {
		return false;
	}
	$fp = (string) get_option( INSIGHTWEB_SEMRUSH_OPT_VERIFIED, '' );
	return '' !== $fp && hash_equals( $fp, insightweb_semrush_fingerprint( $key ) );
}

/** The key test passed: remember the fingerprint of the Semrush key, when that is the key that passed. */
function insightweb_semrush_on_pass( string $id ): void {
	if ( INSIGHTWEB_SEMRUSH_KEY_ID !== $id ) {
		return;
	}
	$key = insightweb_key( INSIGHTWEB_SEMRUSH_KEY_ID );
	if ( '' !== $key ) {
		update_option( INSIGHTWEB_SEMRUSH_OPT_VERIFIED, insightweb_semrush_fingerprint( $key ), false );
	}
}
add_action( 'insightweb_key_test_passed', 'insightweb_semrush_on_pass' );

/** Pure: the organic traffic and keywords from a monthly summary reply. An error when traffic is missing, so a zero is never shown. */
function insightweb_semrush_parse_summary( string $body ) {
	$json = json_decode( $body, true );
	$data = is_array( $json ) ? ( $json['data'] ?? null ) : null;
	$row  = is_array( $data ) && isset( $data[0] ) && is_array( $data[0] ) ? $data[0] : $data;
	if ( ! is_array( $row ) || ! isset( $row['organic_traffic'] ) || ! is_numeric( $row['organic_traffic'] ) ) {
		return new WP_Error( 'insightweb_semrush', __( 'Semrush answered, but the reply had no organic traffic figure.', 'insightweb' ) );
	}
	return array(
		'traffic'  => (int) $row['organic_traffic'],
		'keywords' => isset( $row['organic_keywords'] ) && is_numeric( $row['organic_keywords'] ) ? (int) $row['organic_keywords'] : null,
	);
}

/** Counts units sent this month. Called for every request sent, before its answer is read. */
function insightweb_semrush_spend( int $units, int $now = 0 ): void {
	$used = insightweb_semrush_used( $now );
	update_option( INSIGHTWEB_SEMRUSH_OPT_LEDGER, array( 'month' => insightweb_semrush_month( $now ), 'units' => $used + $units ), false );
}

/**
 * One monthly domain summary for $domain. Refused, with nothing sent, unless the key passed its test and the month's cap has room
 * for one more request. A request that is sent counts, whatever it returns.
 *
 * @param string $domain Host to read, for example example.com.
 * @param int    $now    Time (0 for now).
 * @return array|WP_Error The last read: domain, date, traffic, keywords, units.
 */
function insightweb_semrush_read_now( string $domain, int $now = 0 ) {
	$key = insightweb_key( INSIGHTWEB_SEMRUSH_KEY_ID );
	if ( '' === $key ) {
		return new WP_Error( 'insightweb_semrush', __( 'Save the Semrush key first.', 'insightweb' ) );
	}
	if ( ! insightweb_semrush_verified() ) {
		return new WP_Error( 'insightweb_semrush', __( 'Off until the Semrush key passes its test: press Check on the Semrush row first.', 'insightweb' ) );
	}
	$used = insightweb_semrush_used( $now );
	$cap  = insightweb_semrush_cap();
	if ( ! insightweb_semrush_can_spend( $used, $cap ) ) {
		/* translators: 1: units used this month, 2: the monthly cap. */
		return new WP_Error( 'insightweb_semrush', sprintf( __( 'The Semrush unit cap is reached: %1$d of %2$d units used this month. The next read waits for next month, or raise the cap.', 'insightweb' ), $used, $cap ) );
	}
	$url = 'https://api.semrush.com/apis/v4/domain-analytics/v1/domain-summaries/monthly?' . http_build_query(
		array(
			'url'         => $domain,
			'scope'       => 'domain',
			'country'     => insightweb_semrush_country(),
			'device_type' => insightweb_semrush_device(),
		)
	);
	$res = wp_remote_get(
		$url,
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Apikey ' . $key,
				'Accept'        => 'application/json',
			),
		)
	);
	insightweb_semrush_spend( INSIGHTWEB_SEMRUSH_CALL_UNITS, $now ); // Counted now: a request that was sent is billed.
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_semrush', insightweb_key_scrub( $res->get_error_message(), $key ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 401 === $code ) {
		return new WP_Error( 'insightweb_semrush', __( 'Semrush refused the key (401). Check the key with Check on the Semrush row. If it still fails, copy the API key again from Semrush → Profile → API.', 'insightweb' ) );
	}
	if ( 403 === $code ) {
		return new WP_Error( 'insightweb_semrush', __( 'Semrush refused the call (403). The plan or the API units have no access to this report: check the subscription and the API units in Semrush.', 'insightweb' ) );
	}
	if ( 429 === $code ) {
		return new WP_Error( 'insightweb_semrush', __( 'Semrush is rate limiting this key (429). Try again later.', 'insightweb' ) );
	}
	if ( 200 !== $code ) {
		/* translators: %d: HTTP status. */
		return new WP_Error( 'insightweb_semrush', sprintf( __( 'Semrush answered %d.', 'insightweb' ), $code ) );
	}
	$parsed = insightweb_semrush_parse_summary( (string) wp_remote_retrieve_body( $res ) );
	if ( is_wp_error( $parsed ) ) {
		return $parsed;
	}
	$last = array(
		'domain'   => $domain,
		'date'     => gmdate( 'Y-m-d', $now > 0 ? $now : time() ),
		'traffic'  => $parsed['traffic'],
		'keywords' => $parsed['keywords'],
		'units'    => INSIGHTWEB_SEMRUSH_CALL_UNITS,
	);
	update_option( INSIGHTWEB_SEMRUSH_OPT_LAST, $last, false );
	return $last;
}

/**
 * The Connections card under the Semrush row: whether the read is on, the last read, the units used against the cap, and the read
 * button. Shows the result of the last press once. Empty for users who cannot manage InsightWeb.
 *
 * @param int $now Time (0 for now).
 * @return string HTML.
 */
function insightweb_semrush_card_html( int $now = 0 ): string {
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$key_saved = '' !== insightweb_key( INSIGHTWEB_SEMRUSH_KEY_ID );
	$verified  = insightweb_semrush_verified();
	$used      = insightweb_semrush_used( $now );
	$cap       = insightweb_semrush_cap();
	$last      = get_option( INSIGHTWEB_SEMRUSH_OPT_LAST, array() );
	$msg       = function_exists( 'get_transient' ) ? get_transient( 'insightweb_semrush_msg_' . get_current_user_id() ) : false;
	if ( function_exists( 'delete_transient' ) && is_array( $msg ) ) {
		delete_transient( 'insightweb_semrush_msg_' . get_current_user_id() );
	}

	if ( ! $key_saved ) {
		$state = __( 'Off: save the Semrush key first.', 'insightweb' );
	} elseif ( ! $verified ) {
		$state = __( 'Off until the key passes its test: press Check on the Semrush row.', 'insightweb' );
	} else {
		/* translators: %d: units per read. */
		$state = sprintf( __( 'On: one monthly domain summary per press, %d API units each.', 'insightweb' ), INSIGHTWEB_SEMRUSH_CALL_UNITS );
	}

	$out = '<div class="insightweb-semrush-card">';
	if ( is_array( $msg ) ) {
		$out .= '<p>' . esc_html( (string) ( $msg['message'] ?? '' ) ) . '</p>';
	}
	$out .= '<p>' . esc_html( $state ) . '</p>';
	if ( is_array( $last ) && ! empty( $last ) ) {
		$keywords = null === ( $last['keywords'] ?? null ) ? __( 'no keyword count', 'insightweb' ) : sprintf( /* translators: %s: keyword count. */ __( '%s organic keywords', 'insightweb' ), number_format_i18n( (int) $last['keywords'] ) );
		/* translators: 1: date of the read, 2: domain, 3: organic traffic, 4: keyword text, 5: units. */
		$out .= '<p>' . esc_html( sprintf( __( 'Last read %1$s for %2$s: %3$s organic visits a month, %4$s, %5$d units.', 'insightweb' ), (string) $last['date'], (string) $last['domain'], number_format_i18n( (int) $last['traffic'] ), $keywords, (int) $last['units'] ) ) . '</p>';
	} else {
		$out .= '<p>' . esc_html__( 'No read yet.', 'insightweb' ) . '</p>';
	}
	/* translators: 1: units used this month, 2: monthly cap. */
	$out .= '<p>' . esc_html( sprintf( __( '%1$d of %2$d API units used this month.', 'insightweb' ), $used, $cap ) ) . '</p>';
	if ( $verified ) {
		$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'insightweb_semrush_read', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="insightweb_semrush_read"><button type="submit" class="button">' . esc_html__( 'Read now', 'insightweb' ) . '</button></form>';
	}
	return $out . '</div>';
}

/** Button handler: one read for the site's host, then back to Connections with the result. */
add_action(
	'admin_post_insightweb_semrush_read',
	function () {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'insightweb_semrush_read' ) ) {
			wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$r    = insightweb_semrush_read_now( $host );
		$ok   = ! is_wp_error( $r );
		$text = $ok
			/* translators: 1: domain, 2: organic visits a month. */
			? sprintf( __( 'Read %1$s: %2$s organic visits a month.', 'insightweb' ), (string) $r['domain'], number_format_i18n( (int) $r['traffic'] ) )
			: $r->get_error_message();
		set_transient( 'insightweb_semrush_msg_' . get_current_user_id(), array( 'ok' => $ok, 'message' => $text ), 60 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=insightweb' ) );
		exit;
	}
);

/** Form handler: save Semrush country (ISO-2) and device (desktop|mobile) overrides (IW-14). */
add_action(
	'admin_post_insightweb_semrush_locale',
	function () {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'insightweb_semrush_locale' ) ) {
			wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
		}
		$country = insightweb_semrush_country( isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '' );
		$device  = insightweb_semrush_device( isset( $_POST['device'] ) ? sanitize_text_field( wp_unslash( $_POST['device'] ) ) : '' );
		update_option( INSIGHTWEB_SEMRUSH_OPT_COUNTRY, $country, false );
		update_option( INSIGHTWEB_SEMRUSH_OPT_DEVICE, $device, false );
		$back = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=insightweb&tab=settings&sub=connections' );
		wp_safe_redirect( add_query_arg( 'iw_conn', 'saved', $back ) . '#iw-conn' );
		exit;
	}
);
