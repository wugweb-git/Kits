<?php
/**
 * InsightWeb's own service keys (owner, 18 Nov 2026: every Wugweb plugin keeps its own keys, like Yoast, Rank Math and
 * Site Kit; the shared Kits → Keys vault is retired, migrate first and delete second). Plan: docs/plugins/keys-per-plugin.md.
 *
 * A key's value, first found wins:
 *   1. a wp-config.php constant of the same name (not empty);
 *   2. InsightWeb's own option insightweb_keys (name => value, not autoloaded), set on Settings → Keys.
 *   (Stage 3 Step 2: the legacy aw_keys read fallback was removed; insightweb_keys_copy() remains available for one-time migration.)
 * A value is never printed, logged, exported or sent over REST: the screen only says whether a key is set and where.
 * Administrators only (manage_options), as on Kits → Keys.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/insightweb-names.php'; // the stored names of the keys.

const INSIGHTWEB_KEYS_OPTION = 'insightweb_keys';

/** The old shared vault's option (the earlier Core plugin's includes/keys.php), read only, until it is retired. */
const INSIGHTWEB_KEYS_OLD_OPTION = 'aw_keys';

/**
 * The registry of keys. Filter insightweb_keys adds, changes or removes entries; Settings → Keys is drawn from it, and
 * the save and Test routes accept only the ids in it. An entry:
 *   id       string    The wp-config.php constant name (INSIGHTWEB_…); the name used everywhere else.
 *   label    string    What the field is called.
 *   help     string    Where to find it (one line).
 *   option   string    The option that stores it: always insightweb_keys (the one option Settings → Keys writes).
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
	foreach ( array( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_2' ) as $i => $name ) {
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
		'help'    => __( 'Semrush → Profile → API. Kept for later imports: no scheduled import reads it yet.', 'insightweb' ),
		'test'    => 'insightweb_key_test_semrush',
		'used_by' => 'semrush',
	);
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
	return 200 === $code ? true : new WP_Error( 'insightweb_key_test', sprintf( __( 'Ahrefs answered %d. The key is wrong, expired or has no API access.', 'insightweb' ), $code ) );
}

/**
 * Semrush: the API units balance call (no units used).
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_semrush( string $value ) {
	$res = wp_remote_get( add_query_arg( 'key', rawurlencode( $value ), 'https://www.semrush.com/users/countapiunits.html' ), array( 'timeout' => 20 ) );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = trim( (string) wp_remote_retrieve_body( $res ) );
	if ( 200 === $code && ctype_digit( $body ) ) {
		return true;
	}
	/* translators: 1: HTTP status, 2: Semrush's reply. */
	return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( sprintf( __( 'Semrush answered %1$d. %2$s', 'insightweb' ), $code, mb_substr( wp_strip_all_tags( $body ), 0, 120 ) ), $value ) );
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
	return str_replace( array( $value, rawurlencode( $value ) ), '…', $message );
}

/**
 * Clarity: the call the daily job makes, without dimensions (one of the day's 10).
 *
 * @param string $value Token.
 * @return true|WP_Error
 */
function insightweb_key_test_clarity( string $value ) {
	$res = wp_remote_get(
		add_query_arg( array( 'numOfDays' => 1 ), defined( 'INSIGHTWEB_SI_CLARITY_API' ) ? INSIGHTWEB_SI_CLARITY_API : 'https://www.clarity.ms/export-data/api/v1/project-live-insights' ),
		array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $value,
				'Content-Type'  => 'application/json',
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$why  = array(
		401 => __( 'the token is wrong or expired', 'insightweb' ),
		403 => __( 'the token may not export data (use a token made under Data Export)', 'insightweb' ),
		429 => __( 'the daily limit of 10 calls is used up (the key itself may be fine)', 'insightweb' ),
	);
	/* translators: 1: HTTP status, 2: reason. */
	return 200 === $code ? true : new WP_Error( 'insightweb_key_test', sprintf( __( 'Clarity answered %1$d: %2$s.', 'insightweb' ), $code, $why[ $code ] ?? __( 'unexpected answer', 'insightweb' ) ) );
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
	$msg = is_array( $body ) && ! empty( $body['Message'] ) ? ' ' . mb_substr( (string) $body['Message'], 0, 200 ) : '';
	/* translators: 1: HTTP status, 2: Bing's message. */
	return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( trim( sprintf( __( 'Bing answered %1$d.%2$s', 'insightweb' ), $code, $msg ) ), $value ) );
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
	$msg  = is_array( $body ) && ! empty( $body['error']['message'] ) ? ' ' . mb_substr( (string) $body['error']['message'], 0, 220 ) : '';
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
	if ( ! preg_match( '#^https://www\.google\.[a-z.]+/alerts/feeds/#', trim( $value ) ) ) {
		return new WP_Error( 'insightweb_key_test', __( 'This is not a Google Alerts feed address. It starts https://www.google.com/alerts/feeds/', 'insightweb' ) );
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
	return array(
		'ok'      => true,
		'message' => __( 'OK', 'insightweb' ),
	);
}

/**
 * Test the first key of a list that is set (the Connections "Check now" for a key service).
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

/** REST: POST insightweb/v1/keys/test. The route's permission callback has checked the nonce and manage_options. */
function insightweb_rest_test_key( WP_REST_Request $request ) {
	$id = (string) $request->get_param( 'id' );
	$ok = insightweb_key_test_request_ok( $id, true, current_user_can( 'manage_options' ), array_keys( insightweb_key_registry() ) );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	return rest_ensure_response( array( 'id' => $id ) + insightweb_key_test( $id ) );
}

/**
 * A constant's value when it is defined and not empty, else ''.
 *
 * @param string $name Constant name.
 */
function insightweb_key_constant( string $name ): string {
	return defined( $name ) && '' !== (string) constant( $name ) ? (string) constant( $name ) : '';
}

/**
 * A value saved in an option holding name => value, else ''.
 *
 * @param string $option Option name.
 * @param string $name   Key name.
 */
function insightweb_key_saved( string $option, string $name ): string {
	$saved = get_option( $option, array() );
	return is_array( $saved ) ? (string) ( $saved[ insightweb_stored_name( $name ) ] ?? '' ) : ''; // saved under the stored name.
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
 * Where a key is set: 'config' (wp-config.php), 'insightweb' (Settings → Keys), 'old' (the old Kits → Keys) or ''.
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
 * white space and are cut at 512 characters, as on Kits → Keys.
 *
 * @param mixed $value Value to store.
 */
function insightweb_keys_sanitize( $value ): array {
	$value = is_array( $value ) ? $value : array();
	$saved = get_option( INSIGHTWEB_KEYS_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	$clear = array_map( 'strval', (array) ( $value['__clear'] ?? array() ) );
	$out   = array();
	foreach ( array_keys( insightweb_key_fields() ) as $name ) {
		if ( in_array( $name, $clear, true ) ) {
			continue;
		}
		$in = 'config' === insightweb_key_where( $name ) ? '' : ( $value[ $name ] ?? $value[ insightweb_stored_name( $name ) ] ?? '' ); // wp-config.php wins: nothing typed is kept for it.
		$v  = is_scalar( $in ) ? mb_substr( (string) preg_replace( '/\s+/', '', sanitize_text_field( (string) $in ) ), 0, 512 ) : '';
		if ( '' !== $v ) {
			$out[ $name ] = $v;
		} elseif ( isset( $saved[ insightweb_stored_name( $name ) ] ) && '' !== (string) $saved[ insightweb_stored_name( $name ) ] ) {
			$out[ $name ] = (string) $saved[ insightweb_stored_name( $name ) ]; // Left empty: the saved key stays.
		}
	}
	return insightweb_map_names( $out, true ); // stored under the earlier names.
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

// Kept out of autoload, like aw_keys: read only by the scheduled jobs and the Settings screen.
add_action(
	'add_option_' . INSIGHTWEB_KEYS_OPTION,
	function () {
		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( INSIGHTWEB_KEYS_OPTION, false );
		}
	}
);

/**
 * The copy step of the move (docs/plugins/keys-per-plugin.md, stage 3): each InsightWeb key that is saved in the old shared
 * vault (option aw_keys) and not yet in InsightWeb's own option is copied over. Guarded: it copies only keys InsightWeb
 * owns, only into an empty place, and never when a wp-config.php constant sets the key. Idempotent: running it again
 * copies nothing. Reversible: it never deletes or changes aw_keys, so removing a key from Settings → Keys (or deleting
 * insightweb_keys) puts things back as they were. It never prints, logs or returns a value: only the names.
 *
 * @param bool $write False for a rehearsal (nothing is written).
 * @return array<string,string> Key name => 'copied' | 'already set' | 'set in wp-config.php' | 'not in the old place'.
 */
function insightweb_keys_copy( bool $write = true ): array {
	$own    = get_option( INSIGHTWEB_KEYS_OPTION, array() );
	$own    = is_array( $own ) ? $own : array();
	$result = array();
	$new    = array();
	foreach ( array_keys( insightweb_key_fields() ) as $name ) {
		if ( '' !== insightweb_key_constant( $name ) ) {
			$result[ $name ] = 'set in wp-config.php';
		} elseif ( isset( $own[ insightweb_stored_name( $name ) ] ) && '' !== (string) $own[ insightweb_stored_name( $name ) ] ) {
			$result[ $name ] = 'already set';
		} elseif ( '' === insightweb_key_saved( INSIGHTWEB_KEYS_OLD_OPTION, $name ) ) {
			$result[ $name ] = 'not in the old place';
		} else {
			$new[ $name ]    = insightweb_key_saved( INSIGHTWEB_KEYS_OLD_OPTION, $name );
			$result[ $name ] = 'copied';
		}
	}
	if ( $write && $new ) {
		update_option( INSIGHTWEB_KEYS_OPTION, array_merge( $own, insightweb_map_names( $new, true ) ), false ); // stored under the earlier names (insightweb_keys_sanitize() takes either); not autoloaded
	}
	return $result;
}

// The copy runs by itself, once, on the first administrator request after this version is deployed (nothing is copied
// when the old vault has none of InsightWeb's keys). The flag only saves reading the old option on every admin request;
// delete the option insightweb_keys_copied to run it again.
add_action(
	'admin_init',
	function () {
		if ( '1' === (string) get_option( 'insightweb_keys_copied', '' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		insightweb_keys_copy( true );
		if ( ! in_array( 'copied', insightweb_keys_copy( false ), true ) ) { // nothing left to copy: it worked (or there was nothing). Otherwise try again next time.
			update_option( 'insightweb_keys_copied', '1', false );
		}
	}
);

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'insightweb keys',
		/**
		 * Where InsightWeb's service keys are set, and the copy from the old Kits → Keys vault. Never prints a value.
		 *
		 * ## OPTIONS
		 *
		 * <action>
		 * : status (where each key is set), or copy (copy keys from the old vault into InsightWeb's own option).
		 *
		 * [--dry-run]
		 * : With copy: say what would be copied and write nothing.
		 */
		function ( $args, $assoc ) {
			$action = (string) ( $args[0] ?? 'status' );
			if ( 'copy' === $action ) {
				foreach ( insightweb_keys_copy( empty( $assoc['dry-run'] ) ) as $name => $what ) {
					WP_CLI::log( $name . ': ' . $what );
				}
				return;
			}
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

/**
 * [A] admin. POST insightweb/v1/keys: save new keys and remove ticked ones. Write-only: the answer is the state again
 * (set / where), never a value. An empty or missing value keeps the saved key; a key set in wp-config.php is left alone.
 *
 * @param WP_REST_Request $request Request: keys (name => new value), clear (names).
 * @return WP_REST_Response
 */
function insightweb_rest_save_keys( WP_REST_Request $request ): WP_REST_Response {
	$in    = array();
	$known = array_keys( insightweb_key_fields() );
	foreach ( (array) $request->get_param( 'keys' ) as $name => $value ) {
		if ( in_array( (string) $name, $known, true ) && is_string( $value ) && 'config' !== insightweb_key_where( (string) $name ) ) {
			$in[ (string) $name ] = $value;
		}
	}
	$clear   = array_values( array_intersect( array_map( 'strval', (array) $request->get_param( 'clear' ) ), $known ) );
	$changed = false;
	if ( $clear || array_filter( $in, fn( $v ) => '' !== trim( $v ) ) ) { // Nothing typed or ticked: nothing to write.
		$in['__clear'] = $clear;
		$changed       = update_option( INSIGHTWEB_KEYS_OPTION, $in, false );
	}
	return rest_ensure_response(
		insightweb_keys_payload() + array(
			'message' => $changed ? __( 'Keys saved.', 'insightweb' ) : __( 'Nothing changed.', 'insightweb' ),
		)
	);
}

add_action(
	'rest_api_init',
	function () {
		if ( ( ! function_exists( 'insightweb_rest_can' ) && ! function_exists( 'kits_shell_rest_can' ) ) || ! defined( 'INSIGHTWEB_REST' ) ) {
			return;
		}
		$can = function_exists( 'insightweb_rest_can' ) ? 'insightweb_rest_can' : 'kits_shell_rest_can';
		// Administrators only, with the wp_rest nonce (insightweb_rest_can), as Kits → Keys was.
		register_rest_route(
			INSIGHTWEB_REST,
			'/keys/test',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can( 'manage_options' ),
				'args'                => array(
					'id' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				'callback'            => 'insightweb_rest_test_key',
			)
		);
		register_rest_route(
			INSIGHTWEB_REST,
			'/keys',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $can( 'manage_options' ),
					'callback'            => fn() => rest_ensure_response( insightweb_keys_payload() ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $can( 'manage_options' ),
					'args'                => array(
						'keys'  => array(
							'type'                 => 'object',
							'additionalProperties' => array(
								'type'      => 'string',
								'maxLength' => 2048,
							),
							'default'              => array(),
						),
						'clear' => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'string' ),
							'default' => array(),
						),
					),
					'callback'            => 'insightweb_rest_save_keys',
				),
			)
		);
	}
);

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
		$from = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['_wp_http_referer'] ?? '' ) ), '' );
		wp_safe_redirect( add_query_arg( 'saved', 'keys', '' !== $from ? $from : admin_url( 'admin.php?page=insightweb&tab=settings' ) ) );
		exit;
	}
);

add_action(
	'insightweb_si_settings_rows',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ( function_exists( 'insightweb_ui_ready' ) && insightweb_ui_ready() ) ) {
			return; // On the shell screen the keys are the Keys tab (drawn from the registry), not a second form here.
		}
		echo '<tr id="iw-keys"><th scope="row"><label>' . esc_html__( 'Service Credentials', 'insightweb' ) . '</label></th><td>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'insightweb_keys_save' );
		echo '<input type="hidden" name="action" value="insightweb_save_keys">';
		echo '<table class="widefat striped" style="max-width:800px; margin-bottom:12px;">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Service', 'insightweb' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'insightweb' ) . '</th>';
		echo '<th>' . esc_html__( 'Source', 'insightweb' ) . '</th>';
		echo '<th>' . esc_html__( 'New Key / Token', 'insightweb' ) . '</th>';
		echo '<th>' . esc_html__( 'Clear', 'insightweb' ) . '</th>';
		echo '</tr></thead><tbody>';

		$status_colors = array(
			'saved'          => array( '#007017', '#e7f7ed' ),
			'invalid_key'    => array( '#d63638', '#fcf0f1' ),
			'quota_exceeded' => array( '#dba617', '#fef7e0' ),
			'not_configured' => array( '#50575e', '#f0f0f1' ),
		);

		$last      = get_transient( 'insightweb_keytest_' . get_current_user_id() );
		$test_note = static function ( string $name ) use ( $last ): string {
			return is_array( $last ) && ( $last['id'] ?? '' ) === $name ? '<br><strong style="color:' . ( $last['ok'] ? '#111' : '#b32d2e' ) . '">' . esc_html( (string) $last['message'] ) . '</strong>' : '';
		};
		$hidden   = '';
		$registry = insightweb_key_registry();
		foreach ( insightweb_key_fields() as $name => $f ) {
			$custom = 0 === strpos( $name, 'INSIGHTWEB_CUSTOM_' ) && 0 === strpos( (string) ( $registry[ $name ]['used_by'] ?? '' ), 'custom-' ) ? substr( (string) $registry[ $name ]['used_by'], 7 ) : '';
			$where  = insightweb_key_where( $name );
			$diag   = insightweb_check_service_status( $name );
			$colors = $status_colors[ $diag['status'] ] ?? $status_colors['not_configured'];

			echo '<tr>';
			echo '<td><strong>' . esc_html( $f[0] ) . '</strong><br><small class="description">' . esc_html( $name ) . '</small>' . $test_note( $name ) . ( '' !== $where && is_callable( insightweb_key_registry()[ $name ]['test'] ?? null ) ? '<br><button class="button" style="margin-top:6px" name="insightweb_test" value="' . esc_attr( $name ) . '" formaction="' . esc_url( admin_url( 'admin-post.php?action=insightweb_key_test' ) ) . '">' . esc_html__( 'Test', 'insightweb' ) . '</button>' : '' ) . '</td>';
			echo '<td><span style="display:inline-block; padding:3px 8px; border-radius:4px; font-weight:600; font-size:12px; color:' . esc_attr( $colors[0] ) . '; background:' . esc_attr( $colors[1] ) . ';">' . esc_html( $diag['label'] ) . '</span></td>';
			echo '<td>' . ( '' !== $where ? esc_html( ucfirst( $where ) ) : '–' ) . '</td>';
			echo '<td>';
			if ( 'config' === $where ) {
				echo '<small><em>' . esc_html__( 'Defined in wp-config.php', 'insightweb' ) . '</em></small>';
			} else {
				if ( '' !== $custom && '' !== $where ) {
					echo '<code class="iw-masked">' . esc_html( insightweb_custom_mask( insightweb_key( $name ) ) ) . '</code> ';
				}
				echo '<input type="password" name="keys[' . esc_attr( $name ) . ']" class="regular-text code" style="width:100%;" placeholder="' . ( '' !== $where ? ( '' !== $custom ? esc_attr__( 'Replace key...', 'insightweb' ) : '•••••••• (saved)' ) : esc_attr__( 'Paste key...', 'insightweb' ) ) . '" autocomplete="new-password">';
			}
			echo '</td>';
			echo '<td style="text-align:center;">';
			if ( '' !== $custom ) {
				$hidden .= insightweb_custom_remove_form( $custom, 'iw-rm-' . $custom );
				echo '<a class="button" role="button" href="' . esc_url( insightweb_custom_edit_url( $custom ) ) . '">' . esc_html__( 'Edit', 'insightweb' ) . '</a> <button class="button" form="iw-rm-' . esc_attr( $custom ) . '">' . esc_html__( 'Remove', 'insightweb' ) . '</button>';
			} elseif ( 'config' !== $where && '' !== $where ) {
				echo '<input type="checkbox" name="clear[]" value="' . esc_attr( $name ) . '" title="' . esc_attr__( 'Remove saved key', 'insightweb' ) . '">';
			} else {
				echo '–';
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		submit_button( __( 'Save Credentials', 'insightweb' ), 'primary', 'submit', false );
		echo '</form>' . $hidden . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	}
);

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
	set_transient( 'insightweb_keytest_' . get_current_user_id(), array( 'id' => $id ) + insightweb_key_test( $id ), 60 );
	wp_safe_redirect( insightweb_si_url( 'settings' ) . '#iw-keys' );
	exit;
}
add_action( 'admin_post_insightweb_key_test', 'insightweb_key_test_post' );
