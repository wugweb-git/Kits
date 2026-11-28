<?php
/**
 * MailWeb mail-provider seam.
 *
 * The inbox and the CRM feed talk to a *provider adapter* for their transport, not to a hardcoded service, so other
 * mailbox backends can be added later without touching the call sites (owner, 17 Nov 2026: "make it independent — can
 * instead map other emails as well"). Today the only adapter is the Hostinger Mail API, which is the default; a future
 * generic IMAP adapter implements the same interface and is swapped in with the `mailweb_provider` filter.
 *
 * This file introduces the seam only; it does not change behaviour. `mailweb_call()` (inbox.php) and `mailweb_api()`
 * (mail-in.php) now delegate here; the Hostinger adapter's request body is the transport code moved verbatim from
 * `mailweb_call()`, so the HTTP it makes is identical.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A MailWeb mail provider: the transport the inbox uses to reach a mailbox backend.
 *
 * The current interface is the low-level request the Hostinger Mail API needs. A later generic-IMAP adapter will add
 * higher-level methods (list folders, list/read messages, flags, move, send, attachments) behind the same resolver;
 * when it does, the call sites in inbox.php move onto those methods. For now `request()` is the single seam.
 */
interface Mailweb_Provider {

	/**
	 * One transport request to the mailbox backend.
	 *
	 * @param string     $method HTTP method (GET, POST, PATCH, DELETE).
	 * @param string     $path   Path after the backend's base URL.
	 * @param array|null $body   Optional JSON body.
	 * @param bool       $raw    Return the raw body (attachments) instead of decoded JSON.
	 * @param int        $timeout Request timeout in seconds; 0 uses the adapter's default.
	 * @return array{0:int,1:mixed,2:array} [status code, data (decoded JSON or raw body), headers].
	 */
	public function request( string $method, string $path, $body = null, bool $raw = false, int $timeout = 0 ): array;
}

/**
 * The Hostinger Mail API adapter — the default, and today the only, provider.
 *
 * Supports both direct REST transport (zero dependency, WordPress native) and the official
 * Hostinger Mail API PHP SDK (hostinger/mail-api-php-sdk: Hostinger\MailApi\Api\SendApi) when installed in vendor/.
 * The base URL is `MAILWEB_API_HOST`, overridable with the `mailweb_api_base` filter.
 */
final class Mailweb_Hostinger_Provider implements Mailweb_Provider {

	/**
	 * Returns whether the Hostinger Mail API PHP SDK is loaded.
	 */
	public static function has_sdk(): bool {
		// The SDK needs PHP 8.2+; older hosts use the REST transport.
		if ( PHP_VERSION_ID < 80200 ) {
			return false;
		}
		if ( ! class_exists( 'Hostinger\\Configuration' ) && defined( 'MAILWEB_DIR' ) && is_readable( MAILWEB_DIR . 'vendor/autoload.php' ) ) {
			require_once MAILWEB_DIR . 'vendor/autoload.php';
		}
		return class_exists( 'Hostinger\\Configuration' ) && class_exists( 'Hostinger\\Api\\SendApi' );
	}

	/**
	 * Returns an authenticated Hostinger SendApi client instance when SDK is available.
	 *
	 * @return \Hostinger\Api\SendApi|null
	 */
	public static function get_send_api(): ?\Hostinger\Api\SendApi {
		if ( ! self::has_sdk() ) {
			return null;
		}
		$token = function_exists( 'mailweb_setting' ) ? (string) mailweb_setting( 'api_token' ) : '';
		if ( '' === $token ) {
			return null;
		}
		$config = \Hostinger\Configuration::getDefaultConfiguration();
		$config->setAccessToken( $token );
		$base = (string) apply_filters( 'mailweb_api_base', defined( 'MAILWEB_API_HOST' ) ? MAILWEB_API_HOST : 'https://api.mail.hostinger.com' );
		$config->setHost( $base );
		return new \Hostinger\Api\SendApi( null, $config );
	}

	/**
	 * {@inheritDoc}
	 */
	public function request( string $method, string $path, $body = null, bool $raw = false, int $timeout = 0 ): array {
		$token = function_exists( 'mailweb_setting' ) ? mailweb_setting( 'api_token' ) : '';
		if ( '' === $token ) {
			return array( 0, null, array() );
		}

		// Use the official Hostinger Mail API PHP SDK when dispatching /send and SDK is available
		if ( 'POST' === $method && preg_match( '#^/api/v1/mailboxes/([^/]+)/send$#', $path, $matches ) && self::has_sdk() ) {
			$send_api = self::get_send_api();
			if ( $send_api && is_array( $body ) ) {
				try {
					$mailbox_id = rawurldecode( $matches[1] );
					$send_req   = ( new \Hostinger\Model\V1SendRequest() )
						->setTo( (array) ( $body['to'] ?? array() ) )
						->setSubject( (string) ( $body['subject'] ?? '' ) )
						->setHtml( (string) ( $body['html'] ?? '' ) )
						->setText( (string) ( $body['text'] ?? '' ) );
					if ( ! empty( $body['cc'] ) ) {
						$send_req->setCc( (array) $body['cc'] );
					}
					if ( ! empty( $body['bcc'] ) ) {
						$send_req->setBcc( (array) $body['bcc'] );
					}
					if ( ! empty( $body['displayName'] ) ) {
						$send_req->setDisplayName( (string) $body['displayName'] );
					}
					$response = $send_api->sendEmail( $mailbox_id, $send_req );
					return array( 200, (array) $response, array() );
				} catch ( \Throwable $e ) {
					// Fall through to native wp_remote_request transport seamlessly
				}
			}
		}

		$args = array(
			'method'  => $method,
			'timeout' => $timeout > 0 ? $timeout : ( $raw ? 60 : 20 ),
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => $raw ? '*/*' : 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$base = (string) apply_filters( 'mailweb_api_base', defined( 'MAILWEB_API_HOST' ) ? MAILWEB_API_HOST : 'https://api.mail.hostinger.com' );
		$r    = wp_remote_request( $base . $path, $args );
		if ( is_wp_error( $r ) ) {
			return array( 0, null, array() );
		}
		$b = wp_remote_retrieve_body( $r );
		return array( (int) wp_remote_retrieve_response_code( $r ), $raw ? $b : json_decode( $b, true ), wp_remote_retrieve_headers( $r ) );
	}
}

/**
 * Generic IMAP adapter: MailWeb reads and files mail in any IMAP mailbox, not only through the Hostinger Mail API.
 * The protocol work is in imap-client.php (a small socket client, TLS) and imap-parse.php (pure parsing and building);
 * this class only reads the settings and hands requests to them. It answers the inbox's Mail-API-shaped requests with
 * the same shapes, so the inbox, the overview and the CRM feed are unchanged.
 *
 * Settings (Mail → Settings → Mail provider, or wp-config): host, port, security (TLS from the first byte, or
 * STARTTLS), mailbox, password and "keep a copy in Sent". The password is MAILWEB_IMAP_PASSWORD (constant or server
 * environment) or the stored, encrypted option; it is never printed back or logged. Not configured, or the server
 * cannot be reached, gives the same transport-failure triple the inbox already shows as "not connected".
 *
 * Sending goes through wp_mail() (and so the site's SMTP settings, smtp.php); a copy is then added to the Sent folder.
 */
final class Mailweb_Imap_Provider implements Mailweb_Provider {

	/** @var Mailweb_Imap_Rest|null */
	private ?Mailweb_Imap_Rest $rest = null;

	/**
	 * {@inheritDoc}
	 */
	public function request( string $method, string $path, $body = null, bool $raw = false, int $timeout = 0 ): array {
		unset( $timeout );
		$rest = $this->rest();
		return $rest ? $rest->handle( $method, $path, $body, $raw ) : array( 0, null, array() );
	}

	/** The request handler, or null while the connection is not set up. */
	private function rest(): ?Mailweb_Imap_Rest {
		if ( null === $this->rest ) {
			$s = mailweb_imap_settings();
			if ( ! mailweb_imap_configured() ) {
				return null;
			}
			$this->rest = new Mailweb_Imap_Rest(
				static function () use ( $s ): Mailweb_Imap_Client {
					$tr = new Mailweb_Imap_Stream( (string) $s['host'], (int) $s['port'], 'ssl' === $s['security'] );
					$c  = new Mailweb_Imap_Client( $tr );
					$c->greet();
					$c->capability();
					if ( 'ssl' !== $s['security'] ) {
						$c->starttls();
					}
					$c->login( (string) $s['user'], mailweb_imap_password() );
					return $c;
				},
				(string) $s['user'],
				'mailweb_imap_send',
				! empty( $s['append_sent'] )
			);
			register_shutdown_function( array( $this->rest, 'close' ) );
		}
		return $this->rest;
	}
}

/**
 * The active mail provider. Swap the backend with the `mailweb_provider` filter (return a Mailweb_Provider).
 *
 * @return Mailweb_Provider
 */
function mailweb_provider(): Mailweb_Provider {
	static $provider = null;
	if ( null === $provider ) {
		$default  = function_exists( 'mailweb_provider_kind' ) && 'imap' === mailweb_provider_kind() ? new Mailweb_Imap_Provider() : new Mailweb_Hostinger_Provider();
		$provider = apply_filters( 'mailweb_provider', $default );
		if ( ! $provider instanceof Mailweb_Provider ) {
			$provider = new Mailweb_Hostinger_Provider();
		}
	}
	return $provider;
}

/**
 * The webmail brand the configured mailbox belongs to, for words shown to the user: "Hostinger" when the active
 * provider is the Hostinger adapter, '' otherwise (the screens then say "your webmail").
 */
function mailweb_provider_name(): string {
	return mailweb_provider() instanceof Mailweb_Hostinger_Provider ? 'Hostinger' : '';
}
