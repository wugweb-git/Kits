<?php
/**
 * Google service account: Search Console and GA4 read straight from Google's APIs, without Site Kit.
 *
 * - The account's JSON key comes from INSIGHTWEB_GOOGLE_SA_FILE (a wp-config.php constant holding the path of the file,
 *   best kept outside the web root), else from the key pasted on Settings, stored encrypted (sodium, key derived from
 *   this site's salts) in the option insightweb_google_sa, not autoloaded. The key is never printed, logged or sent
 *   anywhere but Google's token address; the screen shows only the account's email.
 * - Read-only scopes: webmasters.readonly and analytics.readonly. The access token is kept for 50 minutes (encrypted).
 * - InsightWeb_Google_SA answers get_data( 'searchanalytics' | 'report', $args ) with the same arguments the importers
 *   already pass to Site Kit's modules, and returns rows in the shapes their parsers read. insightweb_si_with_module()
 *   uses it for search-console and analytics-4 when an account and the property are set; Site Kit stays the fallback.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_GSA_OPTION    = 'insightweb_google_sa';
const INSIGHTWEB_GSA_TOKEN_URL = 'https://oauth2.googleapis.com/token';
const INSIGHTWEB_GSA_SCOPES    = 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly';
const INSIGHTWEB_GSA_TOKEN_TTL = 3000; // 50 minutes; Google's tokens last an hour.

/** The stored settings: blob (encrypted key), email, gsc (property), ga4 (property id). */
function insightweb_gsa_option(): array {
	$o = get_option( INSIGHTWEB_GSA_OPTION, array() );
	return array_merge(
		array(
			'blob'  => '',
			'email' => '',
			'gsc'   => '',
			'ga4'   => '',
		),
		is_array( $o ) ? $o : array()
	);
}

/** The secret box key, from this site's salts. */
function insightweb_gsa_box_key(): string {
	return sodium_crypto_generichash( wp_salt( 'auth' ) . '|insightweb_gsa', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
}

/**
 * Encrypt a string for storage.
 *
 * @param string $plain Text.
 * @return string base64 of nonce and cipher text, or '' when sodium is missing.
 */
function insightweb_gsa_seal( string $plain ): string {
	if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
		return '';
	}
	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	return base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, insightweb_gsa_box_key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- storage encoding of the encrypted key, not obfuscation.
}

/**
 * Decrypt what insightweb_gsa_seal() stored.
 *
 * @param string $sealed Stored value.
 * @return string Text, or '' when it cannot be opened (for example after the salts changed).
 */
function insightweb_gsa_open( string $sealed ): string {
	if ( '' === $sealed || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
		return '';
	}
	$raw = base64_decode( $sealed, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- storage encoding of the encrypted key.
	if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
		return '';
	}
	$out = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), insightweb_gsa_box_key() );
	return false === $out ? '' : $out;
}

/**
 * Check a service account key.
 *
 * @param string $json The key file's text.
 * @return array{email: string, key: string}|WP_Error
 */
function insightweb_gsa_parse( string $json ) {
	$d = json_decode( trim( $json ), true );
	if ( ! is_array( $d ) ) {
		return new WP_Error( 'insightweb_gsa', __( 'This is not a JSON key file.', 'insightweb' ) );
	}
	if ( 'service_account' !== ( $d['type'] ?? '' ) ) {
		return new WP_Error( 'insightweb_gsa', __( 'This JSON is not a service account key (its type is not service_account).', 'insightweb' ) );
	}
	$email = (string) ( $d['client_email'] ?? '' );
	$key   = (string) ( $d['private_key'] ?? '' );
	if ( ! is_email( $email ) || false === strpos( $key, 'PRIVATE KEY' ) ) {
		return new WP_Error( 'insightweb_gsa', __( 'The key file has no client_email or private_key.', 'insightweb' ) );
	}
	return array(
		'email' => $email,
		'key'   => $key,
	);
}

/** Where the key is set: 'config' (the file constant), 'insightweb' (pasted on Settings) or ''. */
function insightweb_gsa_where(): string {
	if ( defined( 'INSIGHTWEB_GOOGLE_SA_FILE' ) && '' !== (string) INSIGHTWEB_GOOGLE_SA_FILE ) {
		return 'config';
	}
	return '' !== insightweb_gsa_option()['blob'] ? 'insightweb' : '';
}

/**
 * The account in use.
 *
 * @return array{email: string, key: string}|WP_Error
 */
function insightweb_gsa_credentials() {
	$where = insightweb_gsa_where();
	if ( 'config' === $where ) {
		$path = (string) INSIGHTWEB_GOOGLE_SA_FILE;
		if ( ! is_readable( $path ) ) {
			return new WP_Error( 'insightweb_gsa', __( 'The file named in INSIGHTWEB_GOOGLE_SA_FILE cannot be read.', 'insightweb' ) );
		}
		return insightweb_gsa_parse( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file named by the site owner in wp-config.php.
	}
	if ( 'insightweb' === $where ) {
		$json = insightweb_gsa_open( insightweb_gsa_option()['blob'] );
		return '' === $json ? new WP_Error( 'insightweb_gsa', __( 'The saved key cannot be opened (the site\'s salts may have changed). Paste it again.', 'insightweb' ) ) : insightweb_gsa_parse( $json );
	}
	return new WP_Error( 'insightweb_gsa', __( 'No service account key is set.', 'insightweb' ) );
}

/**
 * The property for a module: Search Console's (sc-domain:example.com or a URL prefix) or GA4's numeric id.
 *
 * @param string $slug search-console or analytics-4.
 */
function insightweb_gsa_property( string $slug ): string {
	$o = insightweb_gsa_option();
	return 'search-console' === $slug ? (string) $o['gsc'] : ( 'analytics-4' === $slug ? (string) $o['ga4'] : '' );
}

/**
 * Whether the service account reads this module: a key is set and its property is filled in.
 *
 * @param string $slug Module slug.
 */
function insightweb_gsa_active( string $slug ): bool {
	return (bool) apply_filters( 'insightweb_gsa_active', '' !== insightweb_gsa_where() && '' !== insightweb_gsa_property( $slug ), $slug );
}

/**
 * Base64 for URLs, without padding.
 *
 * @param string $s Bytes.
 */
function insightweb_gsa_b64url( string $s ): string {
	return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the JWT format.
}

/**
 * The signed assertion Google exchanges for a token.
 *
 * @param array $cred  insightweb_gsa_credentials().
 * @param int   $now   Unix time.
 * @return string|WP_Error
 */
function insightweb_gsa_jwt( array $cred, int $now ) {
	$head  = insightweb_gsa_b64url( (string) wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
	$claim = insightweb_gsa_b64url(
		(string) wp_json_encode(
			array(
				'iss'   => $cred['email'],
				'scope' => INSIGHTWEB_GSA_SCOPES,
				'aud'   => INSIGHTWEB_GSA_TOKEN_URL,
				'iat'   => $now,
				'exp'   => $now + 3600,
			)
		)
	);
	if ( ! function_exists( 'openssl_pkey_get_private' ) || ! function_exists( 'openssl_sign' ) ) {
		// A server without the openssl extension: say so, rather than a fatal error on the first call.
		return new WP_Error( 'insightweb_gsa', __( 'This server has no OpenSSL, so Google sign-in cannot sign its request. Ask the host to turn the openssl extension on.', 'insightweb' ) );
	}
	$key = openssl_pkey_get_private( $cred['key'] );
	if ( false === $key ) {
		return new WP_Error( 'insightweb_gsa', __( 'The private key in the key file cannot be read.', 'insightweb' ) );
	}
	$sig = '';
	if ( ! openssl_sign( $head . '.' . $claim, $sig, $key, OPENSSL_ALGO_SHA256 ) ) {
		return new WP_Error( 'insightweb_gsa', __( 'The key could not sign the request.', 'insightweb' ) );
	}
	return $head . '.' . $claim . '.' . insightweb_gsa_b64url( $sig );
}

/**
 * An access token, kept for 50 minutes.
 *
 * @param bool $fresh Ask Google again, also when one is kept.
 * @return string|WP_Error
 */
function insightweb_gsa_token( bool $fresh = false ) {
	$cred = insightweb_gsa_credentials();
	if ( is_wp_error( $cred ) ) {
		return $cred;
	}
	$tkey = 'insightweb_gsa_token_' . md5( $cred['email'] );
	if ( ! $fresh ) {
		$kept = insightweb_gsa_open( (string) get_transient( $tkey ) );
		if ( '' !== $kept ) {
			return $kept;
		}
	}
	$jwt = insightweb_gsa_jwt( $cred, time() );
	if ( is_wp_error( $jwt ) ) {
		return $jwt;
	}
	$res = wp_remote_post(
		INSIGHTWEB_GSA_TOKEN_URL,
		array(
			'timeout' => 20,
			'body'    => array(
				'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
				'assertion'  => $jwt,
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_gsa', $res->get_error_message() );
	}
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$tok  = is_array( $body ) ? (string) ( $body['access_token'] ?? '' ) : '';
	if ( '' === $tok ) {
		$why = is_array( $body ) ? (string) ( $body['error_description'] ?? $body['error'] ?? '' ) : '';
		/* translators: 1: HTTP status, 2: Google's reason. */
		return new WP_Error( 'insightweb_gsa', sprintf( __( 'Google refused the service account (HTTP %1$d). %2$s', 'insightweb' ), (int) wp_remote_retrieve_response_code( $res ), wp_strip_all_tags( $why ) ) );
	}
	set_transient( $tkey, insightweb_gsa_seal( $tok ), INSIGHTWEB_GSA_TOKEN_TTL );
	return $tok;
}

/**
 * One JSON call to a Google API with the token.
 *
 * @param string     $url  Address (googleapis.com only).
 * @param array|null $body JSON body, or null for GET.
 * @return array|WP_Error Decoded answer; WP_Error data holds status.
 */
function insightweb_gsa_call( string $url, ?array $body = null ) {
	$pre = apply_filters( 'insightweb_gsa_pre_call', null, $url, $body ); // tests answer without a network
	if ( null !== $pre ) {
		return $pre;
	}
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	if ( ! preg_match( '/(^|\.)googleapis\.com$/', $host ) ) {
		return new WP_Error( 'insightweb_gsa', 'Only googleapis.com is called.' );
	}
	$tok = insightweb_gsa_token();
	if ( is_wp_error( $tok ) ) {
		return $tok;
	}
	$args = array(
		'timeout' => 30,
		'headers' => array(
			'Authorization' => 'Bearer ' . $tok,
			'Content-Type'  => 'application/json',
		),
	);
	$res  = null === $body ? wp_remote_get( $url, $args ) : wp_remote_post( $url, $args + array( 'body' => (string) wp_json_encode( $body ) ) );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_gsa', $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( $code < 200 || $code >= 300 ) {
		$why = is_array( $data ) ? (string) ( $data['error']['message'] ?? '' ) : '';
		/* translators: 1: HTTP status, 2: Google's reason. */
		return new WP_Error( 'insightweb_gsa', sprintf( __( 'Google answered %1$d. %2$s', 'insightweb' ), $code, wp_strip_all_tags( $why ) ), array( 'status' => $code ) );
	}
	return is_array( $data ) ? $data : array();
}

/**
 * Search Console query body from Site Kit's searchanalytics arguments.
 *
 * @param array $args dimensions, startDate, endDate, limit, url, startRow, type.
 */
function insightweb_gsa_sc_body( array $args ): array {
	$body = array(
		'startDate'  => (string) ( $args['startDate'] ?? '' ),
		'endDate'    => (string) ( $args['endDate'] ?? '' ),
		'dimensions' => array_values( array_map( 'strval', (array) ( $args['dimensions'] ?? array() ) ) ),
		'rowLimit'   => max( 1, min( 25000, (int) ( $args['limit'] ?? $args['rowLimit'] ?? 1000 ) ) ),
		'dataState'  => 'final',
	);
	if ( ! empty( $args['startRow'] ) ) {
		$body['startRow'] = (int) $args['startRow'];
	}
	if ( ! empty( $args['type'] ) ) {
		$body['type'] = (string) $args['type'];
	}
	if ( ! empty( $args['url'] ) ) {
		$body['dimensionFilterGroups'] = array(
			array(
				'filters' => array(
					array(
						'dimension'  => 'page',
						'operator'   => 'equals',
						'expression' => (string) $args['url'],
					),
				),
			),
		);
	}
	return $body;
}

/**
 * GA4 runReport body from Site Kit's report arguments.
 *
 * @param array $args startDate, endDate, dimensions, metrics (names or {name}), dimensionFilters (name => value or list), limit.
 */
function insightweb_gsa_ga4_body( array $args ): array {
	$names = static function ( $list ): array {
		$out = array();
		foreach ( (array) $list as $v ) {
			$n = is_array( $v ) ? (string) ( $v['name'] ?? '' ) : (string) $v;
			if ( '' !== $n ) {
				$out[] = array( 'name' => $n );
			}
		}
		return $out;
	};
	$body  = array(
		'dateRanges' => array(
			array(
				'startDate' => (string) ( $args['startDate'] ?? '' ),
				'endDate'   => (string) ( $args['endDate'] ?? '' ),
			),
		),
		'dimensions' => $names( $args['dimensions'] ?? array() ),
		'metrics'    => $names( $args['metrics'] ?? array() ),
		'limit'      => max( 1, (int) ( $args['limit'] ?? 10000 ) ),
	);
	$expr  = array();
	foreach ( (array) ( $args['dimensionFilters'] ?? array() ) as $field => $value ) {
		$expr[] = array(
			'filter' => is_array( $value )
				? array(
					'fieldName'    => (string) $field,
					'inListFilter' => array( 'values' => array_values( array_map( 'strval', $value ) ) ),
				)
				: array(
					'fieldName'    => (string) $field,
					'stringFilter' => array(
						'matchType' => 'EXACT',
						'value'     => (string) $value,
					),
				),
		);
	}
	if ( 1 === count( $expr ) ) {
		$body['dimensionFilter'] = $expr[0];
	} elseif ( $expr ) {
		$body['dimensionFilter'] = array( 'andGroup' => array( 'expressions' => $expr ) );
	}
	return $body;
}

/**
 * Google's Search Console property in a request path.
 *
 * @param string $property sc-domain:… or a URL prefix.
 */
function insightweb_gsa_sc_url( string $property, string $tail ): string {
	return 'https://searchconsole.googleapis.com/webmasters/v3/sites/' . rawurlencode( $property ) . $tail;
}

/**
 * Stands in for Site Kit's search-console and analytics-4 modules.
 */
class InsightWeb_Google_SA {

	/**
	 * Module slug.
	 *
	 * @var string
	 */
	public $slug;

	/**
	 * Constructor.
	 *
	 * @param string $slug search-console or analytics-4.
	 */
	public function __construct( string $slug ) {
		$this->slug = $slug;
	}

	/** Connected when the key and the property are set. */
	public function is_connected(): bool {
		return insightweb_gsa_active( $this->slug );
	}

	/**
	 * Site Kit's get_data(), for the two data points InsightWeb reads.
	 *
	 * @param string $datapoint searchanalytics or report.
	 * @param array  $args      Site Kit's arguments.
	 * @return array|WP_Error searchanalytics: rows as {keys, clicks, impressions, position}; report: the GA4 answer.
	 */
	public function get_data( string $datapoint, array $args = array() ) {
		$prop = insightweb_gsa_property( $this->slug );
		if ( 'searchanalytics' === $datapoint && 'search-console' === $this->slug ) {
			$r = insightweb_gsa_call( insightweb_gsa_sc_url( $prop, '/searchAnalytics/query' ), insightweb_gsa_sc_body( $args ) );
			return is_wp_error( $r ) ? $r : array_values( (array) ( $r['rows'] ?? array() ) );
		}
		if ( 'report' === $datapoint && 'analytics-4' === $this->slug ) {
			$id = preg_replace( '/\D/', '', $prop );
			return insightweb_gsa_call( 'https://analyticsdata.googleapis.com/v1beta/properties/' . $id . ':runReport', insightweb_gsa_ga4_body( $args ) );
		}
		/* translators: %s: data point name. */
		return new WP_Error( 'insightweb_gsa', sprintf( __( 'The service account does not read %s.', 'insightweb' ), $datapoint ) );
	}
}

/**
 * Wraps a decoded Google answer so code written for Google's PHP client (getRows(), getKeys(), getVerdict()…) reads it.
 */
class InsightWeb_GSA_Obj {

	/**
	 * The answer.
	 *
	 * @var array
	 */
	private $d;

	/**
	 * Constructor.
	 *
	 * @param array $d Decoded answer.
	 */
	public function __construct( array $d ) {
		$this->d = $d;
	}

	/**
	 * Wrap one value.
	 *
	 * @param mixed $v Value.
	 * @return mixed
	 */
	private static function wrap( $v ) {
		if ( ! is_array( $v ) ) {
			return $v;
		}
		if ( array() === $v || array_keys( $v ) === range( 0, count( $v ) - 1 ) ) { // a list (array_is_list() needs PHP 8.1)
			return array_map( array( self::class, 'wrap' ), $v );
		}
		return new self( $v );
	}

	/**
	 * getFoo() reads foo.
	 *
	 * @param string $name Method.
	 * @param array  $args Unused.
	 * @return mixed
	 */
	public function __call( $name, $args ) {
		if ( 0 !== strpos( $name, 'get' ) ) {
			return null;
		}
		$key = lcfirst( substr( $name, 3 ) );
		return array_key_exists( $key, $this->d ) ? self::wrap( $this->d[ $key ] ) : ( 'getRows' === $name ? array() : null );
	}
}

/**
 * A request object with setFoo() calls, as the code built for Google's client makes them.
 */
class InsightWeb_GSA_Req {

	/**
	 * Fields set.
	 *
	 * @var array
	 */
	public $data = array();

	/**
	 * setFoo( $v ) stores foo.
	 *
	 * @param string $name Method.
	 * @param array  $args Value.
	 */
	public function __call( $name, $args ) {
		if ( 0 === strpos( $name, 'set' ) ) {
			$this->data[ lcfirst( substr( $name, 3 ) ) ] = $args[0] ?? null;
		}
		return $this;
	}
}

/**
 * Search Console's searchanalytics and urlInspection_index, for the calls Site Kit's data points do not offer.
 */
class InsightWeb_GSA_Service {

	/**
	 * searchanalytics->query().
	 *
	 * @var object
	 */
	public $searchanalytics;

	/**
	 * urlInspection_index->inspect(); the name is Google's client's.
	 *
	 * @var object
	 */
	public $urlInspection_index; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase -- Google's client property name.

	/** Constructor. */
	public function __construct() {
		$this->searchanalytics     = new class() {
			/**
			 * Query.
			 *
			 * @param string             $property Property.
			 * @param InsightWeb_GSA_Req $req      Request.
			 * @throws RuntimeException When Google refuses.
			 */
			public function query( $property, $req ) {
				$d    = $req->data;
				$args = array(
					'startDate'  => $d['startDate'] ?? '',
					'endDate'    => $d['endDate'] ?? '',
					'dimensions' => $d['dimensions'] ?? array(),
					'limit'      => $d['rowLimit'] ?? 1000,
					'type'       => $d['type'] ?? '',
					'startRow'   => $d['startRow'] ?? 0,
				);
				$r    = insightweb_gsa_call( insightweb_gsa_sc_url( (string) $property, '/searchAnalytics/query' ), insightweb_gsa_sc_body( $args ) );
				if ( is_wp_error( $r ) ) {
					throw new RuntimeException( esc_html( $r->get_error_message() ), (int) ( $r->get_error_data()['status'] ?? 0 ) );
				}
				return new InsightWeb_GSA_Obj( $r );
			}
		};
		$this->urlInspection_index = new class() { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Google's client property name.
			/**
			 * Inspect one address.
			 *
			 * @param InsightWeb_GSA_Req $req Request.
			 * @throws RuntimeException When Google refuses.
			 */
			public function inspect( $req ) {
				$r = insightweb_gsa_call(
					'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect',
					array(
						'inspectionUrl' => (string) ( $req->data['inspectionUrl'] ?? '' ),
						'siteUrl'       => (string) ( $req->data['siteUrl'] ?? '' ),
					)
				);
				if ( is_wp_error( $r ) ) {
					throw new RuntimeException( esc_html( $r->get_error_message() ), (int) ( $r->get_error_data()['status'] ?? 0 ) );
				}
				return new InsightWeb_GSA_Obj( $r );
			}
		};
	}
}

/**
 * The Test button: a token, then one day of each set-up property.
 *
 * @return true|WP_Error
 */
function insightweb_gsa_test() {
	$tok = insightweb_gsa_token( true );
	if ( is_wp_error( $tok ) ) {
		return $tok;
	}
	$day = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-3 days' )->format( 'Y-m-d' );
	if ( '' !== insightweb_gsa_property( 'search-console' ) ) {
		$r = ( new InsightWeb_Google_SA( 'search-console' ) )->get_data(
			'searchanalytics',
			array(
				'dimensions' => array( 'date' ),
				'startDate'  => $day,
				'endDate'    => $day,
				'limit'      => 1,
			)
		);
		if ( is_wp_error( $r ) ) {
			/* translators: %s: Google's answer. */
			return new WP_Error( 'insightweb_gsa', sprintf( __( 'Search Console: %s', 'insightweb' ), $r->get_error_message() ) );
		}
	}
	if ( '' !== insightweb_gsa_property( 'analytics-4' ) ) {
		$r = ( new InsightWeb_Google_SA( 'analytics-4' ) )->get_data(
			'report',
			array(
				'startDate' => $day,
				'endDate'   => $day,
				'metrics'   => array( 'sessions' ),
				'limit'     => 1,
			)
		);
		if ( is_wp_error( $r ) ) {
			/* translators: %s: Google's answer. */
			return new WP_Error( 'insightweb_gsa', sprintf( __( 'GA4: %s', 'insightweb' ), $r->get_error_message() ) );
		}
	}
	return true;
}

/**
 * Save what the Settings form sent.
 *
 * @param array $in json (pasted key, empty keeps it), clear (1 removes it), gsc, ga4.
 * @return true|WP_Error
 */
function insightweb_gsa_save( array $in ) {
	$o         = insightweb_gsa_option();
	$old_email = (string) ( $o['email'] ?? '' );
	$gsc       = trim( sanitize_text_field( (string) ( $in['gsc'] ?? '' ) ) );
	if ( '' !== $gsc && ! preg_match( '#^(sc-domain:[a-z0-9.-]+|https?://\S+/)$#i', $gsc ) ) {
		return new WP_Error( 'insightweb_gsa', __( 'The Search Console property is sc-domain:example.com or an address ending in /.', 'insightweb' ) );
	}
	$o['gsc'] = $gsc;
	$o['ga4'] = preg_replace( '/\D/', '', (string) ( $in['ga4'] ?? '' ) );
	if ( ! empty( $in['clear'] ) ) {
		$o['blob']  = '';
		$o['email'] = '';
	}
	$json     = trim( (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) ( $in['json'] ?? '' ) ) ); // a key file saved by Windows tools can start with a byte-order mark
	$replaces = ! empty( $in['clear'] ) || '' !== $json;
	if ( '' !== $json ) {
		$cred = insightweb_gsa_parse( $json );
		if ( is_wp_error( $cred ) ) {
			return $cred;
		}
		$sealed = insightweb_gsa_seal( $json );
		if ( '' === $sealed ) {
			return new WP_Error( 'insightweb_gsa', __( 'This server cannot encrypt the key (sodium is missing). Use INSIGHTWEB_GOOGLE_SA_FILE in wp-config.php instead.', 'insightweb' ) );
		}
		$o['blob']  = $sealed;
		$o['email'] = $cred['email'];
	}
	if ( $replaces ) {
		insightweb_gsa_drop_token( $old_email ); // the token minted from the key this save removes or replaces
	}
	update_option( INSIGHTWEB_GSA_OPTION, $o, false );
	return true;
}

/** Drops the access token cached for an account, so a removed or replaced key stops working here at once. */
function insightweb_gsa_drop_token( string $email ): void {
	if ( '' !== $email ) {
		delete_transient( 'insightweb_gsa_token_' . md5( $email ) );
	}
}

/** The account's email, for the screen (from the file constant or what was saved). */
function insightweb_gsa_email(): string {
	if ( 'config' === insightweb_gsa_where() ) {
		$c = insightweb_gsa_credentials();
		return is_wp_error( $c ) ? '' : $c['email'];
	}
	return (string) insightweb_gsa_option()['email'];
}

add_action(
	'admin_post_insightweb_save_gsa',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_gsa_save' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$in = array(
			'json'  => isset( $_POST['gsa_json'] ) ? wp_unslash( $_POST['gsa_json'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a JSON key, checked by insightweb_gsa_parse() and stored encrypted; sanitising would break the private key.
			'clear' => ! empty( $_POST['gsa_clear'] ),
			'gsc'   => isset( $_POST['gsa_gsc'] ) ? sanitize_text_field( wp_unslash( $_POST['gsa_gsc'] ) ) : '',
			'ga4'   => isset( $_POST['gsa_ga4'] ) ? sanitize_text_field( wp_unslash( $_POST['gsa_ga4'] ) ) : '',
		);
		$r  = insightweb_gsa_save( $in );
		if ( true === $r && ! empty( $_POST['gsa_test'] ) ) {
			$r = insightweb_gsa_test();
		}
		$idle = true === $r && empty( $_POST['gsa_test'] ) && '' !== insightweb_gsa_where() && '' === insightweb_gsa_property( 'search-console' ) && '' === insightweb_gsa_property( 'analytics-4' );
		set_transient(
			'insightweb_gsa_note_' . get_current_user_id(),
			array(
				'ok'      => true === $r,
				'message' => true === $r ? ( ! empty( $_POST['gsa_test'] ) ? __( 'Test passed.', 'insightweb' ) : ( $idle ? __( 'Saved. Nothing is read yet: add a Search Console property or a GA4 property ID.', 'insightweb' ) : __( 'Saved.', 'insightweb' ) ) ) : $r->get_error_message(),
			),
			60
		);
		wp_safe_redirect( insightweb_si_url( 'settings' ) . '#iw-gsa' );
		exit;
	}
);

add_action(
	'insightweb_si_settings_rows',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o     = insightweb_gsa_option();
		$where = insightweb_gsa_where();
		$email = insightweb_gsa_email();
		$note  = get_transient( 'insightweb_gsa_note_' . get_current_user_id() );
		echo '<tr id="iw-gsa"><th scope="row"><label for="iw-gsa-json">' . esc_html__( 'Google service account', 'insightweb' ) . '</label></th><td>';
		echo '<p class="description">' . esc_html__( 'Reads Search Console and GA4 straight from Google instead of through Site Kit. In Google Cloud, create a service account, turn on the Search Console API and the Google Analytics Data API, and download its JSON key. Then add the account\'s email as a user in Search Console and as a Viewer in GA4. Site Kit is still used for anything not set here.', 'insightweb' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'insightweb_gsa_save' );
		echo '<input type="hidden" name="action" value="insightweb_save_gsa">';
		if ( '' !== $email ) {
			/* translators: %s: the service account's email. */
			echo '<p>' . esc_html( sprintf( __( 'Account: %s', 'insightweb' ), $email ) ) . ( 'config' === $where ? ' · ' . esc_html__( 'from INSIGHTWEB_GOOGLE_SA_FILE in wp-config.php', 'insightweb' ) : '' ) . '</p>';
		}
		if ( 'config' !== $where ) {
			echo '<p><textarea id="iw-gsa-json" name="gsa_json" rows="4" class="large-text code" autocomplete="off" spellcheck="false" placeholder="' . esc_attr( '' !== $email ? __( 'Saved. Paste a new key to replace it.', 'insightweb' ) : __( 'Paste the JSON key file…', 'insightweb' ) ) . '"></textarea></p>';
		}
		echo '<p><label>' . esc_html__( 'Search Console property', 'insightweb' ) . ' <input type="text" name="gsa_gsc" class="regular-text" value="' . esc_attr( (string) $o['gsc'] ) . '" placeholder="sc-domain:example.com"></label></p>';
		echo '<p><label>' . esc_html__( 'GA4 property ID', 'insightweb' ) . ' <input type="text" name="gsa_ga4" class="small-text" inputmode="numeric" value="' . esc_attr( (string) $o['ga4'] ) . '" placeholder="123456789"></label></p>';
		if ( 'insightweb' === $where ) {
			echo '<p><label class="insightweb-check"><input type="checkbox" name="gsa_clear" value="1"> ' . esc_html__( 'Remove the saved key', 'insightweb' ) . '</label></p>';
		}
		echo '<p class="insightweb-actions">' . insightweb_submit( __( 'Save', 'insightweb' ), 'save', 'primary' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( '' !== $where ) {
			echo ' ' . insightweb_btn( __( 'Save and test', 'insightweb' ), 'test', array( 'type' => 'submit', 'name' => 'gsa_test', 'value' => '1' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		if ( is_array( $note ) ) {
			echo ' ' . insightweb_pill( $note['ok'] ? 'success' : 'error', (string) $note['message'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		echo '</p></form></td></tr>';
	},
	5
);

// Kept out of autoload: read only by the scheduled jobs and the Settings screen.
add_action(
	'add_option_' . INSIGHTWEB_GSA_OPTION,
	function () {
		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( INSIGHTWEB_GSA_OPTION, false );
		}
	}
);

// Connections: a module read through the service account counts as signed in.
add_filter(
	'insightweb_conn_sitekit_authed',
	function ( $pre, $slug ) {
		return insightweb_gsa_active( (string) $slug ) ? true : $pre;
	},
	10,
	2
);
