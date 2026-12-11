<?php
/**
 * Ahrefs, read only (owner, 11 Dec 2026): one domain-rating read for the site, on the button press. Off until the Ahrefs key
 * passes its test, and off again when the key changes. Every request sent counts against a monthly unit cap, even one that
 * fails, because Ahrefs bills at least 50 units per call (site-explorer-domain-rating). The Connections card shows the last
 * read and the units used this month.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_AHREFS_CALL_UNITS = 50;               // Ahrefs' minimum charge per call (domain rating, per-row cost with a minimum of 50).
const INSIGHTWEB_AHREFS_DEFAULT_CAP = 100;             // Units per calendar month (two reads) unless the owner sets the cap.
const INSIGHTWEB_AHREFS_KEY_ID      = 'INSIGHTWEB_AHREFS_KEY';
const INSIGHTWEB_AHREFS_OPT_VERIFIED = 'insightweb_ahrefs_verified'; // Fingerprint of the key that passed its test (never the key).
const INSIGHTWEB_AHREFS_OPT_LEDGER   = 'insightweb_ahrefs_ledger';  // Month and units sent in it.
const INSIGHTWEB_AHREFS_OPT_LAST     = 'insightweb_ahrefs_last';    // The last read: domain, date, rating, rank, units.
const INSIGHTWEB_AHREFS_OPT_CAP      = 'insightweb_ahrefs_cap';     // Units per month.

/** A fingerprint of a key for "did this key pass its test": keyed with the site's salt, so the key itself is not stored. */
function insightweb_ahrefs_fingerprint( string $key ): string {
	return hash_hmac( 'sha256', $key, wp_salt( 'auth' ) );
}

/** The calendar month a unit is counted in (UTC). */
function insightweb_ahrefs_month( int $now = 0 ): string {
	return gmdate( 'Y-m', $now > 0 ? $now : time() );
}

/** The monthly cap in units. Never below one call. */
function insightweb_ahrefs_cap(): int {
	return max( INSIGHTWEB_AHREFS_CALL_UNITS, (int) get_option( INSIGHTWEB_AHREFS_OPT_CAP, INSIGHTWEB_AHREFS_DEFAULT_CAP ) );
}

/** Units sent this month. A ledger from another month counts as none. */
function insightweb_ahrefs_used( int $now = 0 ): int {
	$l = get_option( INSIGHTWEB_AHREFS_OPT_LEDGER, array() );
	if ( ! is_array( $l ) || ( $l['month'] ?? '' ) !== insightweb_ahrefs_month( $now ) ) {
		return 0;
	}
	return (int) ( $l['units'] ?? 0 );
}

/** Pure: whether one more call fits under the cap. */
function insightweb_ahrefs_can_spend( int $used, int $cap, int $cost = INSIGHTWEB_AHREFS_CALL_UNITS ): bool {
	return $used + $cost <= $cap;
}

/** Whether the saved key is the one that passed its test. A changed or cleared key is off again. */
function insightweb_ahrefs_verified(): bool {
	$key = insightweb_key( INSIGHTWEB_AHREFS_KEY_ID );
	if ( '' === $key ) {
		return false;
	}
	$fp = (string) get_option( INSIGHTWEB_AHREFS_OPT_VERIFIED, '' );
	return '' !== $fp && hash_equals( $fp, insightweb_ahrefs_fingerprint( $key ) );
}

/** The key test passed: remember the fingerprint of the Ahrefs key, when that is the key that passed. */
function insightweb_ahrefs_on_pass( string $id ): void {
	if ( INSIGHTWEB_AHREFS_KEY_ID !== $id ) {
		return;
	}
	$key = insightweb_key( INSIGHTWEB_AHREFS_KEY_ID );
	if ( '' !== $key ) {
		update_option( INSIGHTWEB_AHREFS_OPT_VERIFIED, insightweb_ahrefs_fingerprint( $key ), false );
	}
}
add_action( 'insightweb_key_test_passed', 'insightweb_ahrefs_on_pass' );

/** Pure: the rating and rank from a domain-rating reply. An error when the rating is missing, so a zero is never shown. */
function insightweb_ahrefs_parse_dr( string $body ) {
	$json = json_decode( $body, true );
	$dr   = is_array( $json ) ? ( $json['domain_rating'] ?? null ) : null;
	if ( ! is_array( $dr ) || ! isset( $dr['domain_rating'] ) || ! is_numeric( $dr['domain_rating'] ) ) {
		return new WP_Error( 'insightweb_ahrefs', __( 'Ahrefs answered, but the reply had no domain rating.', 'insightweb' ) );
	}
	return array(
		'dr'   => (float) $dr['domain_rating'],
		'rank' => isset( $dr['ahrefs_rank'] ) && is_numeric( $dr['ahrefs_rank'] ) ? (int) $dr['ahrefs_rank'] : null,
	);
}

/** Counts units sent this month. Called for every request sent, before its answer is read. */
function insightweb_ahrefs_spend( int $units, int $now = 0 ): void {
	$m    = insightweb_ahrefs_month( $now );
	$used = insightweb_ahrefs_used( $now );
	update_option( INSIGHTWEB_AHREFS_OPT_LEDGER, array( 'month' => $m, 'units' => $used + $units ), false );
}

/**
 * One domain-rating read for $domain as of $date (YYYY-MM-DD). Refused, with nothing sent, unless the key passed its test and
 * the month's cap has room for one more call. A request that is sent counts, whatever it returns.
 *
 * @param string $domain Host to read, for example example.com.
 * @param string $date   As-of date, YYYY-MM-DD.
 * @param int    $now    Time (0 for now).
 * @return array|WP_Error The last read: dr, rank, domain, date, units.
 */
function insightweb_ahrefs_read_now( string $domain, string $date, int $now = 0 ) {
	$key = insightweb_key( INSIGHTWEB_AHREFS_KEY_ID );
	if ( '' === $key ) {
		return new WP_Error( 'insightweb_ahrefs', __( 'Save the Ahrefs key first.', 'insightweb' ) );
	}
	if ( ! insightweb_ahrefs_verified() ) {
		return new WP_Error( 'insightweb_ahrefs', __( 'Off until the Ahrefs key passes its test: press Check on the Ahrefs row first.', 'insightweb' ) );
	}
	$used = insightweb_ahrefs_used( $now );
	$cap  = insightweb_ahrefs_cap();
	if ( ! insightweb_ahrefs_can_spend( $used, $cap ) ) {
		/* translators: 1: units used this month, 2: the monthly cap. */
		return new WP_Error( 'insightweb_ahrefs', sprintf( __( 'The Ahrefs unit cap is reached: %1$d of %2$d units used this month. The next read waits for next month, or raise the cap.', 'insightweb' ), $used, $cap ) );
	}
	$url = 'https://api.ahrefs.com/v3/site-explorer/domain-rating?target=' . rawurlencode( $domain ) . '&date=' . rawurlencode( $date );
	$res = wp_remote_get(
		$url,
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Accept'        => 'application/json',
			),
		)
	);
	insightweb_ahrefs_spend( INSIGHTWEB_AHREFS_CALL_UNITS, $now ); // Counted now: a request that was sent is billed.
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_ahrefs', insightweb_key_scrub( $res->get_error_message(), $key ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 401 === $code ) {
		return new WP_Error( 'insightweb_ahrefs', __( 'Ahrefs refused the key (401). Check the key with Check on the Ahrefs row. If it still fails, make a new key under Account settings, then API keys.', 'insightweb' ) );
	}
	if ( 403 === $code ) {
		return new WP_Error( 'insightweb_ahrefs', __( 'Ahrefs refused the call (403). The plan or workspace has no API access for domain ratings: check the plan in Ahrefs.', 'insightweb' ) );
	}
	if ( 429 === $code ) {
		return new WP_Error( 'insightweb_ahrefs', __( 'Ahrefs is rate limiting this key (429). Try again later.', 'insightweb' ) );
	}
	if ( 200 !== $code ) {
		/* translators: %d: HTTP status. */
		return new WP_Error( 'insightweb_ahrefs', sprintf( __( 'Ahrefs answered %d.', 'insightweb' ), $code ) );
	}
	$parsed = insightweb_ahrefs_parse_dr( (string) wp_remote_retrieve_body( $res ) );
	if ( is_wp_error( $parsed ) ) {
		return $parsed;
	}
	$last = array(
		'domain' => $domain,
		'date'   => $date,
		'dr'     => $parsed['dr'],
		'rank'   => $parsed['rank'],
		'units'  => INSIGHTWEB_AHREFS_CALL_UNITS,
	);
	update_option( INSIGHTWEB_AHREFS_OPT_LAST, $last, false );
	return $last;
}

/**
 * The Connections card under the Ahrefs row: whether the read is on, the last read, the units used against the cap, and the
 * read button. Shows the result of the last press once. Empty for users who cannot manage InsightWeb.
 *
 * @param int $now Time (0 for now).
 * @return string HTML.
 */
function insightweb_ahrefs_card_html( int $now = 0 ): string {
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$key_saved = '' !== insightweb_key( INSIGHTWEB_AHREFS_KEY_ID );
	$verified  = insightweb_ahrefs_verified();
	$used      = insightweb_ahrefs_used( $now );
	$cap       = insightweb_ahrefs_cap();
	$last      = get_option( INSIGHTWEB_AHREFS_OPT_LAST, array() );
	$msg       = function_exists( 'get_transient' ) ? get_transient( 'insightweb_ahrefs_msg_' . get_current_user_id() ) : false;
	if ( function_exists( 'delete_transient' ) && is_array( $msg ) ) {
		delete_transient( 'insightweb_ahrefs_msg_' . get_current_user_id() );
	}

	if ( ! $key_saved ) {
		$state = __( 'Off: save the Ahrefs key first.', 'insightweb' );
	} elseif ( ! $verified ) {
		$state = __( 'Off until the key passes its test: press Check on the Ahrefs row.', 'insightweb' );
	} else {
		/* translators: %d: units per read. */
		$state = sprintf( __( 'On: one domain-rating read per press, %d units each.', 'insightweb' ), INSIGHTWEB_AHREFS_CALL_UNITS );
	}

	$out = '<div class="insightweb-ahrefs-card">';
	if ( is_array( $msg ) ) {
		$out .= '<p>' . esc_html( (string) ( $msg['message'] ?? '' ) ) . '</p>';
	}
	$out .= '<p>' . esc_html( $state ) . '</p>';
	if ( is_array( $last ) && ! empty( $last ) ) {
		$rank = null === ( $last['rank'] ?? null ) ? __( 'no rank', 'insightweb' ) : sprintf( /* translators: %d: rank. */ __( 'rank %d', 'insightweb' ), (int) $last['rank'] );
		/* translators: 1: date of the read, 2: domain, 3: domain rating, 4: rank text, 5: units. */
		$out .= '<p>' . esc_html( sprintf( __( 'Last read %1$s for %2$s: domain rating %3$s, %4$s, %5$d units.', 'insightweb' ), (string) $last['date'], (string) $last['domain'], rtrim( rtrim( number_format( (float) $last['dr'], 1, '.', '' ), '0' ), '.' ), $rank, (int) $last['units'] ) ) . '</p>';
	} else {
		$out .= '<p>' . esc_html__( 'No read yet.', 'insightweb' ) . '</p>';
	}
	/* translators: 1: units used this month, 2: monthly cap. */
	$out .= '<p>' . esc_html( sprintf( __( '%1$d of %2$d API units used this month.', 'insightweb' ), $used, $cap ) ) . '</p>';
	if ( $verified ) {
		$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'insightweb_ahrefs_read', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="insightweb_ahrefs_read"><button type="submit" class="button">' . esc_html__( 'Read domain rating now', 'insightweb' ) . '</button></form>';
	}
	return $out . '</div>';
}

/** Button handler: one read for the site's host, then back to Connections with the result. */
add_action(
	'admin_post_insightweb_ahrefs_read',
	function () {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'insightweb_ahrefs_read' ) ) {
			wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$r    = insightweb_ahrefs_read_now( $host, gmdate( 'Y-m-d' ) );
		$ok   = ! is_wp_error( $r );
		$text = $ok
			/* translators: 1: domain, 2: domain rating. */
			? sprintf( __( 'Read %1$s: domain rating %2$s.', 'insightweb' ), (string) $r['domain'], (string) $r['dr'] )
			: $r->get_error_message();
		set_transient( 'insightweb_ahrefs_msg_' . get_current_user_id(), array( 'ok' => $ok, 'message' => $text ), 60 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=insightweb' ) );
		exit;
	}
);
