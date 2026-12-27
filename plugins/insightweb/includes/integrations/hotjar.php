<?php
/**
 * Hotjar tag: Hotjar's standard tracking code, printed in the front end's head once an administrator saves a Hotjar Site ID
 * (Settings → Connections → Other keys; the wp-config.php constant INSIGHTWEB_HOTJAR_SITE_ID also works). It is a tag, not a
 * read: nothing is fetched from Hotjar into the site, and nothing runs without consent.
 *
 * The output contract is the one the Wugweb Kits theme's consent block already activates, the same as the Amplitude tag's: one
 * script tag with type="text/plain" and data-wugweb-consent="analytics". It stays inert until a consent tool allows analytics.
 * InsightWeb has no consent path of its own. The tag is Hotjar's own inline code, which adds Hotjar's script to the head
 * itself, so there is no separate loader tag and no ordering to keep.
 *
 * The code is Hotjar's, from its documentation "What is the Hotjar Tracking Code?"
 * (https://help.hotjar.com/hc/en-us/articles/36820044421393-What-is-the-Hotjar-Tracking-Code): the queue, the Site ID (hjid),
 * the snippet version (hjsv, 6) and the loader https://static.hotjar.com/c/hotjar-<id>.js?sv=<version>. Alongside the
 * loader, the same consent-gated tag emits six browser-side `hj('event', ...)` calls (`phone_clicked`, `email_clicked`,
 * `whatsapp_clicked`, `cta_clicked`, `outbound_link_clicked`, `form_submitted`). These are browser-tag events, not
 * server-side Events API ingestion; no identify calls and no Hotjar analytics import run here. `insightweb_hotjar_key_test()`
 * validates Site ID format locally (digits only, no HTTP request). Nothing is printed without a valid Site ID, and never in admin.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_HOTJAR_KEY             = 'INSIGHTWEB_HOTJAR_SITE_ID';
const INSIGHTWEB_HOTJAR_SNIPPET_VERSION = 6;

/* ---------- Pure parts (no WordPress calls) ---------- */

/**
 * Whether a value has the shape of a Hotjar Site ID: digits only (ASCII), one to twelve of them, no leading zero. Anything else
 * is never put on a page.
 *
 * @param string $id The Site ID.
 */
function insightweb_hotjar_id_valid( string $id ): bool {
	return 1 === preg_match( '/^[1-9][0-9]{0,11}\z/', $id );
}

/**
 * Hotjar's standard tracking code for a Site ID, as the inline script's content. The ID has been checked to digits only, so it
 * is written as a bare number.
 *
 * @param string $id A valid Site ID.
 */
function insightweb_hotjar_snippet( string $id ): string {
	return '(function(h,o,t,j,a,r){' . "\n"
		. "    h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};\n"
		. '    h._hjSettings={hjid:' . $id . ',hjsv:' . INSIGHTWEB_HOTJAR_SNIPPET_VERSION . '};' . "\n"
		. "    a=o.getElementsByTagName('head')[0];\n"
		. "    r=o.createElement('script');r.async=1;\n"
		. "    r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;\n"
		. "    a.appendChild(r);\n"
		. "})(window,document,'https://static.hotjar.com/c/hotjar-','.js?sv=');\n"
		. "(function(w,d){\n"
		. "    function ev(n){if(typeof w.hj==='function'){w.hj('event',n);}}\n"
		. "    d.addEventListener('click',function(e){\n"
		. "        var a=e.target&&e.target.closest?e.target.closest('a'):null;\n"
		. "        if(!a||!a.href){return;}\n"
		. "        var h=String(a.getAttribute('href')||'');\n"
		. "        if(/^tel:/i.test(h)){ev('phone_clicked');}\n"
		. "        else if(/^mailto:/i.test(h)){ev('email_clicked');}\n"
		. "        else if(/wa\\.me|api\\.whatsapp\\.com/i.test(h)){ev('whatsapp_clicked');}\n"
		. "        else if(a.classList&&a.classList.contains('wp-block-button__link')||a.hasAttribute('data-cta')){ev('cta_clicked');}\n"
		. "        else if(a.hostname&&w.location&&a.hostname!==w.location.hostname){ev('outbound_link_clicked');}\n"
		. "    },true);\n"
		. "    d.addEventListener('submit',function(e){if(e.target&&e.target.tagName==='FORM'){ev('form_submitted');}},true);\n"
		. "})(window,document);";
}

/**
 * The tag, or '' when nothing is to be printed: no Site ID, or one that is not digits only.
 *
 * @param string $id The Hotjar Site ID.
 */
function insightweb_hotjar_tag( string $id ): string {
	if ( ! insightweb_hotjar_id_valid( $id ) ) {
		return '';
	}
	return '<script type="text/plain" data-wugweb-consent="analytics" data-insightweb-hotjar="tag">' . "\n" . insightweb_hotjar_snippet( $id ) . "\n" . '</script>' . "\n";
}

/* ---------- WordPress ---------- */

/**
 * Print the tag in the front end's head, early (priority 3), so a consent block that scans the page finds it. Never in the admin.
 */
function insightweb_hotjar_print(): void {
	if ( is_admin() ) {
		return;
	}
	echo insightweb_hotjar_tag( insightweb_key( INSIGHTWEB_HOTJAR_KEY ) ); // phpcs:ignore WordPress.Security.EscapeOutput
}
add_action( 'wp_head', 'insightweb_hotjar_print', 3 );

/**
 * The Check button: the shape of the Site ID. Nothing is sent to Hotjar, and the message says so.
 *
 * @param string $value The Site ID.
 * @return array{ok: bool, message: string}|WP_Error
 */
function insightweb_hotjar_key_test( string $value ) {
	if ( ! insightweb_hotjar_id_valid( $value ) ) {
		return new WP_Error( 'insightweb_hotjar_shape', __( 'This does not look like a Hotjar Site ID: it should be digits only.', 'insightweb' ) );
	}
	return array(
		'ok'      => true,
		'message' => __( 'The Site ID has the right shape. Nothing was sent to Hotjar.', 'insightweb' ),
	);
}

/** Hotjar REST API OAuth 2.0 constants (api.hotjar.io/v1). */
const INSIGHTWEB_HOTJAR_CLIENT_ID     = 'INSIGHTWEB_HOTJAR_CLIENT_ID';
const INSIGHTWEB_HOTJAR_CLIENT_SECRET = 'INSIGHTWEB_HOTJAR_CLIENT_SECRET';
const INSIGHTWEB_HOTJAR_TOKEN_URL     = 'https://api.hotjar.io/v1/oauth/token';

/**
 * Exchange Hotjar API client_id + client_secret for a short-lived Bearer access token.
 *
 * @param string $client_id     Hotjar OAuth client ID.
 * @param string $client_secret Hotjar OAuth client secret.
 * @return string|WP_Error Access token or error.
 */
function insightweb_hotjar_oauth_token( string $client_id = '', string $client_secret = '' ) {
	$client_id     = '' !== $client_id ? $client_id : ( function_exists( 'insightweb_key' ) ? insightweb_key( INSIGHTWEB_HOTJAR_CLIENT_ID ) : '' );
	$client_secret = '' !== $client_secret ? $client_secret : ( function_exists( 'insightweb_key' ) ? insightweb_key( INSIGHTWEB_HOTJAR_CLIENT_SECRET ) : '' );
	if ( '' === $client_id || '' === $client_secret ) {
		return new WP_Error( 'insightweb_hotjar_creds', __( 'Save both Hotjar API Client ID and Client Secret first.', 'insightweb' ) );
	}
	$res = wp_remote_post(
		INSIGHTWEB_HOTJAR_TOKEN_URL,
		array(
			'timeout' => 20,
			'headers' => array(
				'Content-Type' => 'application/x-www-form-urlencoded',
				'Accept'       => 'application/json',
			),
			'body'    => array(
				'grant_type'    => 'client_credentials',
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		$msg = function_exists( 'insightweb_key_scrub' ) ? insightweb_key_scrub( $res->get_error_message(), $client_secret ) : $res->get_error_message();
		return new WP_Error( 'insightweb_hotjar_http', $msg );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 === $code && is_array( $body ) && ! empty( $body['access_token'] ) ) {
		return (string) $body['access_token'];
	}
	/* translators: %d: HTTP status code. */
	return new WP_Error( 'insightweb_hotjar_auth', sprintf( __( 'Hotjar OAuth refused the credentials (HTTP %d). Check Client ID and Client Secret in Hotjar Organization API settings.', 'insightweb' ), $code ) );
}

/**
 * Test the Hotjar REST API OAuth credentials against https://api.hotjar.io/v1/oauth/token.
 *
 * @param string $value Unused (reads both Client ID and Client Secret from saved keys).
 * @return true|WP_Error
 */
function insightweb_hotjar_api_test( string $value = '' ) {
	$tok = insightweb_hotjar_oauth_token();
	return is_wp_error( $tok ) ? $tok : true;
}

/** The Site ID and REST API OAuth rows in Settings → Connections. */
add_filter(
	'insightweb_keys',
	function ( $list ) {
		$list   = is_array( $list ) ? $list : array();
		$list[] = array(
			'id'      => INSIGHTWEB_HOTJAR_KEY,
			'label'   => __( 'Hotjar Site ID (website analytics)', 'insightweb' ),
			'help'    => __( 'Hotjar → your Sites page: the Site ID is the number to the left of your site\'s address. It runs only after a consent tool allows analytics. A check looks at the shape of the ID only.', 'insightweb' ),
			'test'    => 'insightweb_hotjar_key_test',
			'used_by' => 'hotjar',
		);
		$list[] = array(
			'id'      => INSIGHTWEB_HOTJAR_CLIENT_ID,
			'label'   => __( 'Hotjar API Client ID (optional)', 'insightweb' ),
			'help'    => __( 'Hotjar → Organization settings → API. Used with Client Secret for OAuth 2.0 access to https://api.hotjar.io/v1.', 'insightweb' ),
			'test'    => 'insightweb_hotjar_api_test',
			'used_by' => 'hotjar',
		);
		$list[] = array(
			'id'      => INSIGHTWEB_HOTJAR_CLIENT_SECRET,
			'label'   => __( 'Hotjar API Client Secret (optional)', 'insightweb' ),
			'help'    => __( 'Hotjar → Organization settings → API. Paired with Client ID for OAuth 2.0 client_credentials.', 'insightweb' ),
			'test'    => 'insightweb_hotjar_api_test',
			'used_by' => 'hotjar',
		);
		return $list;
	}
);
