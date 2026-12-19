<?php
/**
 * Mail presets: one place for the names, servers, ports and DNS records of the mail providers MailWeb knows. The IMAP form
 * (imap-settings.php), the site-sending form (fluentsmtp.php, smtp.php) and the DNS section read from here, so a server name or a
 * DKIM key is written once. A site can add or change a preset with the `mailweb_mail_presets` filter.
 *
 * A preset has: label; imap { host, port, security }; smtp { host, port, encryption }; pop3 { host, port }; dns { dkim_selector,
 * dkim_value, spf_value, name }. A part a provider does not publish is left out: with no `dns` part the screen says the provider
 * shows its own records, and nothing is checked against another provider's.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The preset a new install starts from (the one MailWeb was built for). A site can change it with `mailweb_default_preset`. */
function mailweb_default_preset(): string {
	return (string) apply_filters( 'mailweb_default_preset', 'hostinger' );
}

/**
 * All presets, key => preset.
 *
 * @return array<string, array<string, mixed>>
 */
function mailweb_mail_presets(): array {
	$presets = array(
		'hostinger' => array(
			'label' => 'Hostinger Mail',
			'imap'  => array( 'host' => 'imap.hostinger.com', 'port' => 993, 'security' => 'ssl' ),
			'smtp'  => array( 'host' => 'smtp.hostinger.com', 'port' => 465, 'encryption' => 'ssl' ),
			'pop3'  => array( 'host' => 'pop.hostinger.com', 'port' => 995 ),
			'dns'   => array(
				'name'          => 'Hostinger',
				'dkim_selector' => 'hostingermail1._domainkey',
				'dkim_value'    => 'v=DKIM1; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAtDmULKqEraHiYpO3qZFQ2H40o6W7uLpredsqq/yD1mujgQ9HOdeb/NiZuwfl53dZSyLtra2vYM4N2NknjKOJrh68xRBucd+n/uiwuS7pVmdu8fCp3vCIP0i8143bVFvBYm9q3ohpckCmEu6Xwogj3gx0HdwAJwLvRRSzdjUtFAyc8H1dpjOeo8sMFYcm9IgEqYgkqpLS5ee8cAsu2hi4OHLszurchuycZHxIECzAEzdX4zrcsnP8dsTiGbl+M9xdi+W9gWVevinxCzOLckxpaB3+iT417kRxiBJIbILEWrDsaWWZ1eFXg2/W306XeUuAZqjyd/fQdLxPAgOD4Akm3wIDAQAB',
				'spf_include'   => '_spf.mail.hostinger.com',
				'spf_value'     => 'v=spf1 include:_spf.mail.hostinger.com ~all',
			),
		),
		'gmail'     => array(
			'label' => 'Google / Gmail',
			'imap'  => array( 'host' => 'imap.gmail.com', 'port' => 993, 'security' => 'ssl' ),
			'smtp'  => array( 'host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls' ),
		),
		'outlook'   => array(
			'label' => 'Microsoft 365 / Outlook',
			'imap'  => array( 'host' => 'outlook.office365.com', 'port' => 993, 'security' => 'ssl' ),
			'smtp'  => array( 'host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls' ),
		),
		'sendgrid'  => array( 'label' => 'SendGrid', 'smtp' => array( 'host' => 'smtp.sendgrid.net', 'port' => 587, 'encryption' => 'tls' ) ),
		'mailgun'   => array( 'label' => 'Mailgun', 'smtp' => array( 'host' => 'smtp.mailgun.org', 'port' => 587, 'encryption' => 'tls' ) ),
		'postmark'  => array( 'label' => 'Postmark', 'smtp' => array( 'host' => 'smtp.postmarkapp.com', 'port' => 587, 'encryption' => 'tls' ) ),
		'ses'       => array( 'label' => 'Amazon SES', 'smtp' => array( 'host' => 'email-smtp.us-east-1.amazonaws' . '.com', 'port' => 587, 'encryption' => 'tls' ) ),
		'custom'    => array(
			'label' => 'Custom',
			'imap'  => array( 'label' => 'Custom IMAP', 'host' => '', 'port' => 993, 'security' => 'ssl' ),
			'smtp'  => array( 'label' => 'Custom SMTP', 'host' => '', 'port' => 587, 'encryption' => 'tls' ),
		),
	);
	return (array) apply_filters( 'mailweb_mail_presets', $presets );
}

/**
 * One preset's part ('imap', 'smtp', 'pop3' or 'dns'), or an empty array when it has none.
 *
 * @param string $key  Preset key.
 * @param string $part Part.
 */
function mailweb_mail_preset_part( string $key, string $part ): array {
	return (array) ( mailweb_mail_presets()[ $key ][ $part ] ?? array() );
}
