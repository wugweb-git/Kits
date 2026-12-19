<?php
/**
 * Pure DNS judgement for MailWeb's daily email-setup check (no DNS call, no WordPress call besides translation), so it
 * can be tested on the command line. The live lookups and the cron are in smtp.php.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Judges a domain's TXT records for SPF. Pure: no DNS call, so it can be tested.
 *
 * Valid when one `v=spf1` record includes the provider's sender list (the `include:` domain of its preset, mail-presets.php); "mismatch" when there is an SPF record without it;
 * "pending" when there is none; "multiple" when there are several (SPF allows only one, receivers then ignore all).
 *
 * @param string[] $txt     TXT record strings of the domain.
 * @param string   $include The sender-list domain the record must include (default: the default preset's).
 * @param string   $name    The provider's name, for the messages.
 * @return array{status: string, message: string}
 */
function mailweb_spf_status( array $txt, string $include = '', string $name = '' ): array {
	if ( '' === $include ) {
		$dns     = function_exists( 'mailweb_mail_preset_part' ) ? mailweb_mail_preset_part( mailweb_default_preset(), 'dns' ) : array();
		$include = (string) ( $dns['spf_include'] ?? '' );
		$name    = '' !== $name ? $name : (string) ( $dns['name'] ?? '' );
	}
	$spf = array_values(
		array_filter(
			$txt,
			static function ( $t ) {
				return 0 === stripos( ltrim( (string) $t ), 'v=spf1' );
			}
		)
	);
	if ( count( $spf ) > 1 ) {
		return array(
			'status'  => 'multiple',
			'message' => __( 'More than one SPF record found; keep only one.', 'mailweb' ),
		);
	}
	if ( ! $spf ) {
		return array(
			'status'  => 'pending',
			'message' => __( 'No SPF record detected yet (DNS propagation may take up to 24h).', 'mailweb' ),
		);
	}
	if ( '' !== $include && false === stripos( $spf[0], $include ) ) {
		return array(
			'status'  => 'mismatch',
			/* translators: %s: the mail provider's name. */
			'message' => sprintf( __( 'SPF record found but it does not include %s mail.', 'mailweb' ), $name ),
		);
	}
	return array(
		'status'  => 'valid',
		/* translators: %s: the mail provider's name. */
		'message' => sprintf( __( 'SPF record includes %s mail.', 'mailweb' ), $name ),
	);
}
