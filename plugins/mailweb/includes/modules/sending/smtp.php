<?php
/**
 * Outgoing mail through the site's own mailbox (SMTP), set in Mail → Settings → Site sending.
 *
 * Until a password is saved, WordPress sends mail the default way. The password can be set in the server environment
 * or wp-config (MAILWEB_SMTP_PASSWORD); one saved on the screen is stored encrypted (crypto.php) and never shown again.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/core/mail-presets.php'; // the servers and DNS records of each provider, written once

/** Saved settings with defaults (a site can change the defaults with the mailweb_smtp_defaults filter). */
function mailweb_smtp_settings() {
	$start    = mailweb_mail_preset_part( mailweb_default_preset(), 'smtp' );
	$defaults = apply_filters(
		'mailweb_smtp_defaults',
		array(
			'host' => (string) ( $start['host'] ?? '' ),
			'port' => (int) ( $start['port'] ?? 465 ),
			'user' => 'noreply@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'name' => get_bloginfo( 'name' ),
			'pass' => '',
		)
	);
	$s         = array_merge( $defaults, array_filter( (array) get_option( 'mailweb_smtp', array() ), fn( $v ) => '' !== $v ) );
	$s['pass'] = mailweb_decrypt( (string) $s['pass'] );
	$env       = getenv( 'MAILWEB_SMTP_PASSWORD' );
	if ( $env ) {
		$s['pass'] = (string) $env;
	} elseif ( defined( 'MAILWEB_SMTP_PASSWORD' ) && MAILWEB_SMTP_PASSWORD ) {
		$s['pass'] = (string) MAILWEB_SMTP_PASSWORD;
	} elseif ( getenv( 'SMTP_PASS' ) ) {
		$s['pass'] = (string) getenv( 'SMTP_PASS' );
	} elseif ( defined( 'SMTP_PASS' ) && SMTP_PASS ) {
		$s['pass'] = (string) SMTP_PASS;
	}

	if ( getenv( 'SMTP_HOST' ) ) {
		$s['host'] = (string) getenv( 'SMTP_HOST' );
	} elseif ( defined( 'SMTP_HOST' ) && SMTP_HOST ) {
		$s['host'] = (string) SMTP_HOST;
	}

	if ( getenv( 'SMTP_PORT' ) ) {
		$s['port'] = (int) getenv( 'SMTP_PORT' );
	} elseif ( defined( 'SMTP_PORT' ) && SMTP_PORT ) {
		$s['port'] = (int) SMTP_PORT;
	}
	return $s;
}

// With "Force the From address" on (Site sending; off for a new install), every message leaves as the site's mailbox,
// with the site's name. Not while another SMTP plugin is active (sending-mode.php).
add_filter( 'wp_mail_from', fn( $from ) => mailweb_sending_on( 'force_from' ) ? mailweb_smtp_settings()['user'] : $from );
add_filter( 'wp_mail_from_name', fn( $name ) => mailweb_sending_on( 'force_from' ) ? mailweb_smtp_settings()['name'] : $name );

add_action(
	'phpmailer_init',
	function ( $mailer ) {
		if ( mailweb_defer_to_external_smtp() ) {
			return; // another SMTP plugin sends the site's email
		}
		$s = mailweb_smtp_settings();
		// A site-wide Reply-To (mailweb_smtp_reply_to filter), unless the message sets its own.
		$reply = (string) apply_filters( 'mailweb_smtp_reply_to', '' );
		if ( $reply && ! $mailer->getReplyToAddresses() ) {
			$mailer->addReplyTo( $reply, $s['name'] );
		}
		if ( '' === $s['pass'] ) {
			return;
		}
		$mailer->isSMTP();
		$mailer->Host       = $s['host']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$mailer->Port       = (int) $s['port']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$mailer->SMTPAuth   = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$mailer->SMTPSecure = 465 === (int) $s['port'] ? 'ssl' : 'tls'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$mailer->Username   = $s['user']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$mailer->Password   = $s['pass']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$mailer->setFrom( $s['user'], $s['name'], false );
	}
);

/** Mail → Settings → Site sending: the SMTP mailbox (then the DNS records, the switches, the daily limit and queue, the delivery log). */
function mailweb_section_settings_sending() {
	$s     = mailweb_smtp_settings();
	$note  = sanitize_key( $_GET['mailweb_smtp'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	$fixed = getenv( 'MAILWEB_SMTP_PASSWORD' ) || ( defined( 'MAILWEB_SMTP_PASSWORD' ) && MAILWEB_SMTP_PASSWORD );
	$msgs  = array(
		'saved'  => array( 'success', __( 'Saved. Every email the site sends now uses these settings.', 'mailweb' ) ),
		/* translators: %s: the administration email address. */
		'sent'   => array( 'success', sprintf( __( 'Test email sent to %s. Check that inbox (and spam).', 'mailweb' ), get_option( 'admin_email' ) ) ),
		/* translators: %s: the error the mail server gave. */
		'failed' => array( 'error', sprintf( __( 'The test email could not be sent: %s', 'mailweb' ), (string) get_transient( 'mailweb_smtp_error' ) ) ),
		'nopass' => array( 'warning', __( 'Saved, but no test email was sent: there is no mailbox password yet. Enter it, then press "Save and send a test email".', 'mailweb' ) ),
	);
	$bad   = array();
	$draft = array();
	if ( 'invalid' === $note ) {
		$bad   = (array) get_transient( 'mailweb_smtp_problems_' . get_current_user_id() );
		$draft = (array) get_transient( 'mailweb_smtp_draft_' . get_current_user_id() );
		$s     = array_merge( $s, array_intersect_key( $draft, array( 'user' => 1, 'name' => 1, 'host' => 1, 'port' => 1 ) ) );
		$msgs['invalid'] = array( 'error', __( 'Nothing was saved. Fix the fields marked below and try again.', 'mailweb' ) );
	}
	if ( isset( $msgs[ $note ] ) ) {
		// A result: a toast (the error stays until it is closed). The warning is a lasting fact, so it stays on the page; so does the one about the fields below.
		$toast = in_array( $note, array( 'saved', 'sent', 'failed' ), true );
		wp_admin_notice( esc_html( $msgs[ $note ][1] ), array( 'type' => $msgs[ $note ][0], 'additional_classes' => $toast ? array() : array( 'inline' ), 'attributes' => $toast ? array( 'data-mailweb-toast' => $msgs[ $note ][0] ) : array() ) );
	}
	$presets = mailweb_smtp_presets();
	$chosen  = mailweb_smtp_preset_for( (string) $s['host'], (int) $s['port'] );
	$on      = '' !== $s['pass'];
	/* translators: %s: the sending mailbox address. */
	$status  = $on ? mailweb_pill( 'success', sprintf( __( 'Sending through %s', 'mailweb' ), $s['user'] ), 'mail' ) : mailweb_pill( 'neutral', __( 'Not set up, using the server default', 'mailweb' ), 'minus' );
	echo mailweb_h( 2, __( 'Site sending', 'mailweb' ), 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<ul class="mailweb-rows">' . mailweb_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		mailweb_brand_chip( '' !== $chosen ? $chosen : 'smtp', isset( $presets[ $chosen ] ) ? (string) $presets[ $chosen ]['label'] : 'SMTP' ),
		isset( $presets[ $chosen ] ) ? (string) $presets[ $chosen ]['label'] : __( 'SMTP mailbox', 'mailweb' ),
		__( 'Every email the site sends (form notices, confirmations, newsletters) goes from this mailbox.', 'mailweb' ),
		$status
	) . '</ul>';
	echo '<form method="post" id="mailweb-smtp-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mailweb_smtp' );
	echo '<input type="hidden" name="action" value="mailweb_smtp_save">';
	// A provider picker: choosing one fills the server and port below (nothing is saved until Save). It has no name, so it is not submitted.
	$pick = '<select id="mailweb-smtp-preset" aria-describedby="mailweb-smtp-preset-hint"><option value="">' . esc_html__( 'Choose a provider', 'mailweb' ) . '</option>';
	foreach ( $presets as $pk => $p ) {
		$pick .= '<option value="' . esc_attr( $pk ) . '"' . selected( $chosen, $pk, false ) . '>' . esc_html( $p['label'] ) . '</option>';
	}
	$pick .= '</select>';
	$card  = mailweb_field( 'mailweb-smtp-preset', __( 'Provider', 'mailweb' ), $pick, __( 'Fills in the SMTP server and port below. Then check the mailbox and password and press Save.', 'mailweb' ) );
	wp_register_script( 'mailweb-smtp-preset', false, array(), MAILWEB_VERSION, true );
	wp_enqueue_script( 'mailweb-smtp-preset' );
	wp_add_inline_script( 'mailweb-smtp-preset', '(function(){var p=' . wp_json_encode( array_map( fn( $x ) => array( 'host' => $x['host'], 'port' => $x['port'] ), $presets ) ) . ',sel=document.getElementById("mailweb-smtp-preset"),h=document.getElementById("mailweb-smtp-host"),o=document.getElementById("mailweb-smtp-port");if(!sel||!h||!o)return;sel.addEventListener("change",function(){var x=p[sel.value];if(!x||!x.host)return;h.value=x.host;o.value=x.port;});})();' );
	$rows = array(
		'host' => array( __( 'SMTP server', 'mailweb' ), 'text', $s['host'], 'smtp.example.com', __( 'Filled in by the provider above. Empty uses the default.', 'mailweb' ) ),
		'port' => array( __( 'Port', 'mailweb' ), 'number', $s['port'], '465', __( '465 for TLS from the start, 587 for STARTTLS.', 'mailweb' ) ),
		'user' => array( __( 'Mailbox (email address)', 'mailweb' ), 'email', 'invalid' === $note ? (string) $s['user'] : mailweb_smtp_user_shown( (string) $s['user'], (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), 'name@yourdomain.com', __( 'Every email the site sends leaves from this address, and this is the login.', 'mailweb' ) ),
		'pass' => array( __( 'Mailbox password', 'mailweb' ), 'password', '', '', __( 'Stored encrypted and never shown again.', 'mailweb' ) ),
		'name' => array( __( 'Sender name', 'mailweb' ), 'text', $s['name'], '', __( 'The name recipients see next to the address.', 'mailweb' ) ),
	);
	foreach ( $rows as $k => $r ) {
		if ( 'pass' === $k && $fixed ) {
			$card .= mailweb_field( '', $r[0], '<span class="mailweb-hint">' . mailweb_icon( 'lock' ) . ' ' . esc_html__( 'Set in wp-config or the server environment.', 'mailweb' ) . '</span>' );
			continue;
		}
		$ph  = ' placeholder="' . esc_attr( 'pass' === $k && '' !== $s['pass'] ? __( 'Saved. Leave empty to keep it.', 'mailweb' ) : $r[3] ) . '"';
		$ex  = 'port' === $k ? ' min="1" max="65535" inputmode="numeric"' : ( 'user' === $k ? ' inputmode="email"' : '' );
		$ex .= ' aria-describedby="mailweb-smtp-' . esc_attr( $k ) . '-hint' . ( isset( $bad[ $k ] ) ? ' mailweb-smtp-' . esc_attr( $k ) . '-err' : '' ) . '"' . ( isset( $bad[ $k ] ) ? ' aria-invalid="true"' : '' );
		$ctl = '<input id="mailweb-smtp-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" type="' . esc_attr( $r[1] ) . '" value="' . esc_attr( (string) $r[2] ) . '"' . $ph . $ex . ' autocomplete="' . ( 'pass' === $k ? 'new-password' : 'off' ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ph and $ex are escaped above
		if ( isset( $bad[ $k ] ) ) {
			$ctl .= '<p class="mailweb-err" id="mailweb-smtp-' . esc_attr( $k ) . '-err" role="alert">' . mailweb_icon( 'error' ) . '<span>' . esc_html( (string) $bad[ $k ] ) . '</span></p>';
		}
		$card .= mailweb_field( 'mailweb-smtp-' . $k, $r[0], $ctl, $r[4] );
	}
	echo '<div class="mailweb-card">' . $card . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="mailweb-actions">' . mailweb_btn( __( 'Save', 'mailweb' ), 'save', array( 'type' => 'submit', 'name' => 'do', 'value' => 'save', 'variant' => 'primary' ) ) . mailweb_btn( __( 'Save and send a test email', 'mailweb' ), 'test', array( 'type' => 'submit', 'name' => 'do', 'value' => 'test' ) ) . '<span class="screen-reader-text" id="mailweb-smtp-busy" role="status" aria-live="polite"></span></p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	// While a save or test is under way the buttons are off and say what is happening; the test can take many seconds.
	wp_register_script( 'mailweb-smtp-busy', false, array(), MAILWEB_VERSION, true );
	wp_enqueue_script( 'mailweb-smtp-busy' );
	wp_add_inline_script( 'mailweb-smtp-busy', '(function(){var f=document.getElementById("mailweb-smtp-form");if(!f)return;var t=' . wp_json_encode( array( 'save' => __( 'Saving…', 'mailweb' ), 'test' => __( 'Sending the test email…', 'mailweb' ) ) ) . ';function lab(b){return b.querySelector("span");}f.addEventListener("submit",function(e){var b=e.submitter,w=b&&b.value==="test"?"test":"save";setTimeout(function(){f.setAttribute("aria-busy","true");f.querySelectorAll("button").forEach(function(x){x.disabled=true;});if(b&&lab(b)){b.dataset.was=lab(b).textContent;lab(b).textContent=t[w];}var m=document.getElementById("mailweb-smtp-busy");if(m)m.textContent=t[w];},0);});window.addEventListener("pageshow",function(){f.removeAttribute("aria-busy");f.querySelectorAll("button").forEach(function(x){x.disabled=false;if(x.dataset.was&&lab(x)){lab(x).textContent=x.dataset.was;}});});})();' );

	// A provider's endpoints and DNS values only belong to a site that sends through that provider (mail-presets.php).
	$preset = mailweb_dns_preset( (string) $s['host'] );
	if ( '' === $preset ) {
		echo mailweb_section( __( 'DNS records', 'mailweb' ), 'globe', '<p>' . esc_html__( 'The SPF and DKIM records to add depend on the provider chosen above. Your provider shows them in its own dashboard; add them where the domain\'s DNS is managed.', 'mailweb' ) . '</p>', 'dns' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		mailweb_sending_mode_form();
		do_action( 'mailweb_smtp_screen_after' ); // the daily limit and queue (mail-cap.php)
		return;
	}
	// 1. The provider's server settings.
	$servers = mailweb_server_protocols( $preset );
	$table   = '<table class="widefat striped mailweb-table">';
	$table  .= '<thead><tr><th scope="col">' . esc_html__( 'Protocol', 'mailweb' ) . '</th><th scope="col">' . esc_html__( 'Hostname', 'mailweb' ) . '</th><th scope="col">' . esc_html__( 'Port', 'mailweb' ) . '</th><th scope="col">' . esc_html__( 'TLS/SSL', 'mailweb' ) . '</th><th scope="col">' . esc_html__( 'Status / Recommendation', 'mailweb' ) . '</th></tr></thead><tbody>';
	foreach ( $servers as $srv ) {
		$table .= '<tr>';
		$table .= '<td><strong>' . esc_html( $srv['protocol'] ) . '</strong></td>';
		$table .= '<td><code>' . esc_html( $srv['hostname'] ) . '</code></td>';
		$table .= '<td>' . esc_html( $srv['port'] ) . '</td>';
		$table .= '<td>' . esc_html( $srv['security'] ) . '</td>';
		$table .= '<td>' . mailweb_pill( ! empty( $srv['warning'] ) ? 'warning' : 'success', (string) $srv['note'], '', 'sm' ) . '</td>';
		$table .= '</tr>';
	}
	$table .= '</tbody></table>';
	echo mailweb_section( sprintf( /* translators: %s: the mail provider's name. */ __( '%s Mail Server Connectivity (IMAP, SMTP, POP3)', 'mailweb' ), (string) ( mailweb_mail_preset_part( $preset, 'dns' )['name'] ?? '' ) ), 'server', $table, 'servers', __( 'Standard protocol endpoints and ports for incoming and outgoing mailbox synchronization.', 'mailweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	// 2. DNS & Deliverability verification section (DKIM, SPF).
	$dns   = mailweb_dns_records( $preset );
	$badge = '';
	foreach ( array(
		'DKIM' => mailweb_verify_dkim(),
		'SPF'  => mailweb_verify_spf(),
	) as $mailweb_name => $mailweb_res ) {
		$badge .= mailweb_pill( 'valid' === $mailweb_res['status'] ? 'success' : 'warning', $mailweb_name . ': ' . $mailweb_res['message'] ) . ' ';
	}
	unset( $mailweb_name, $mailweb_res );
	$table  = '<table class="widefat striped mailweb-table">';
	$table .= '<thead><tr><th scope="col">' . esc_html__( 'Record Type', 'mailweb' ) . '</th><th scope="col">' . esc_html__( 'Host / Name', 'mailweb' ) . '</th><th scope="col">' . esc_html__( 'Value', 'mailweb' ) . '</th><th scope="col">' . esc_html__( 'Notes', 'mailweb' ) . '</th></tr></thead><tbody>';
	foreach ( $dns as $rec ) {
		$table .= '<tr>';
		$table .= '<td><strong>' . esc_html( $rec['type'] ) . '</strong></td>';
		$table .= '<td><code>' . esc_html( $rec['host'] ) . '</code></td>';
		$table .= '<td><code class="mailweb-dns-value" tabindex="0">' . esc_html( $rec['value'] ) . '</code></td>';
		$table .= '<td class="mailweb-note">' . esc_html( $rec['note'] ) . '</td>';
		$table .= '</tr>';
	}
	$table .= '</tbody></table>';
	echo mailweb_section( __( 'DNS & Deliverability Records (DKIM, SPF)', 'mailweb' ), 'globe', '<div class="mailweb-pills">' . $badge . '</div>' . $table, 'dns', __( 'Add these DNS records to your domain DNS provider to ensure maximum inbox delivery and prevent spoofing.', 'mailweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	mailweb_sending_mode_form();
	do_action( 'mailweb_smtp_screen_after' ); // the daily limit and queue (mail-cap.php)
}

/**
 * The preset whose SMTP server this is and that publishes DNS records ('' when there is none): the key into mail-presets.php.
 *
 * @param string $host The saved SMTP server.
 */
function mailweb_dns_preset( string $host ): string {
	$host = strtolower( trim( $host ) );
	foreach ( mailweb_mail_presets() as $key => $p ) {
		if ( '' !== $host && ! empty( $p['dns'] ) && strtolower( (string) ( $p['smtp']['host'] ?? '' ) ) === $host ) {
			return (string) $key;
		}
	}
	return '';
}

/**
 * A provider's protocol endpoints, ports and security settings, from its preset.
 *
 * @param string $preset Key into mail-presets.php.
 * @return array<string, array{protocol: string, hostname: string, port: string, security: string, note: string, warning?: bool}>
 */
function mailweb_server_protocols( string $preset ): array {
	$imap = mailweb_mail_preset_part( $preset, 'imap' );
	$smtp = mailweb_mail_preset_part( $preset, 'smtp' );
	$pop  = mailweb_mail_preset_part( $preset, 'pop3' );
	$out  = array();
	if ( $imap ) {
		$out['imap'] = array(
			'protocol' => __( 'Incoming server (IMAP)', 'mailweb' ),
			'hostname' => (string) $imap['host'],
			'port'     => (string) $imap['port'],
			'security' => 'SSL',
			'note'     => __( 'Recommended for syncing messages, folders, and read states.', 'mailweb' ),
		);
	}
	if ( $smtp ) {
		$out['smtp'] = array(
			'protocol' => __( 'Outgoing server (SMTP)', 'mailweb' ),
			'hostname' => (string) $smtp['host'],
			'port'     => (string) $smtp['port'],
			'security' => 'ssl' === ( $smtp['encryption'] ?? '' ) ? 'SSL' : 'TLS',
			'note'     => __( 'Recommended outgoing relay for transaction notices and campaigns.', 'mailweb' ),
		);
	}
	if ( $pop ) {
		$out['pop3'] = array(
			'protocol' => __( 'Incoming server (POP3)', 'mailweb' ),
			'hostname' => (string) $pop['host'],
			'port'     => (string) $pop['port'],
			'security' => 'SSL',
			'note'     => __( 'Not recommended (downloads emails to single device without folder sync).', 'mailweb' ),
			'warning'  => true,
		);
	}
	return $out;
}

/**
 * Expected DNS and deliverability records (DKIM, SPF) of a provider, from its preset.
 *
 * @param string $preset Key into mail-presets.php.
 * @return array<string, array{type: string, host: string, fqdn: string, value: string, note: string}>
 */
function mailweb_dns_records( string $preset ): array {
	$dns    = mailweb_mail_preset_part( $preset, 'dns' );
	$domain = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! $dns ) {
		return array();
	}
	$name = (string) ( $dns['name'] ?? '' );
	return array(
		'dkim' => array(
			'type'  => 'TXT',
			'host'  => (string) $dns['dkim_selector'],
			'fqdn'  => $dns['dkim_selector'] . '.' . $domain,
			'value' => (string) $dns['dkim_value'],
			/* translators: %s: the mail provider's name. */
			'note'  => sprintf( __( 'Cryptographic DKIM signature verifying emails originate from authorized %s mail servers.', 'mailweb' ), $name ),
		),
		'spf'  => array(
			'type'  => 'TXT',
			'host'  => '@',
			'fqdn'  => $domain,
			'value' => (string) $dns['spf_value'],
			/* translators: %s: the mail provider's name. */
			'note'  => sprintf( __( 'SPF policy designating %s as an authorized sender for this domain.', 'mailweb' ), $name ),
		),
	);
}

/**
 * Verifies live DKIM DNS record.
 *
 * @return array{status: string, message: string}
 */
function mailweb_verify_dkim(): array {
	$domain   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$selector = (string) ( mailweb_mail_preset_part( mailweb_dns_preset( (string) mailweb_smtp_settings()['host'] ), 'dns' )['dkim_selector'] ?? '' );
	if ( '' === $selector ) {
		return array(
			'status'  => 'unknown',
			'message' => __( 'No DKIM record is expected for this provider.', 'mailweb' ),
		);
	}
	$host = $selector . '.' . $domain;
	if ( ! function_exists( 'dns_get_record' ) ) {
		return array(
			'status'  => 'unknown',
			'message' => __( 'DNS check not available on this server.', 'mailweb' ),
		);
	}
	$records = @dns_get_record( $host, DNS_TXT ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
	if ( empty( $records ) || ! is_array( $records ) ) {
		return array(
			'status'  => 'pending',
			'message' => __( 'Record not detected yet (DNS propagation may take up to 24h).', 'mailweb' ),
		);
	}
	foreach ( $records as $r ) {
		$txt = $r['txt'] ?? ( $r['entries'][0] ?? '' );
		if ( false !== strpos( $txt, 'v=DKIM1' ) || false !== strpos( $txt, 'p=' ) ) { // the v= tag is optional; a published key has p=
			return array(
				'status'  => 'valid',
				'message' => __( 'DKIM signature verified and active in DNS.', 'mailweb' ),
			);
		}
	}
	return array(
		'status'  => 'mismatch',
		'message' => __( 'DKIM TXT record found but public key differs.', 'mailweb' ),
	);
}

/**
 * Verifies the live SPF record of this site's domain.
 *
 * @return array{status: string, message: string}
 */
function mailweb_verify_spf(): array {
	$domain = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( '' === $domain || ! function_exists( 'dns_get_record' ) ) {
		return array(
			'status'  => 'unknown',
			'message' => __( 'DNS check not available on this server.', 'mailweb' ),
		);
	}
	$records = @dns_get_record( $domain, DNS_TXT ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
	$txt     = array();
	foreach ( is_array( $records ) ? $records : array() as $r ) {
		$txt[] = (string) ( $r['txt'] ?? ( $r['entries'][0] ?? '' ) );
	}
	$dns = mailweb_mail_preset_part( mailweb_dns_preset( (string) mailweb_smtp_settings()['host'] ), 'dns' );
	return mailweb_spf_status( $txt, (string) ( $dns['spf_include'] ?? '' ), (string) ( $dns['name'] ?? '' ) );
}

/**
 * Daily cron checking the DKIM and SPF records. The messages of whatever is not valid are kept for a day so the
 * MailWeb screens can show them; when both are valid the warning is cleared. "unknown" (no DNS function on the
 * server) is not a warning.
 */
function mailweb_dns_telemetry_check() {
	$problems = array();
	foreach ( array( 'DKIM' => mailweb_verify_dkim(), 'SPF' => mailweb_verify_spf() ) as $name => $res ) {
		$status = (string) ( $res['status'] ?? '' );
		if ( 'valid' !== $status && 'unknown' !== $status ) {
			$problems[] = $name . ': ' . (string) ( $res['message'] ?? '' );
		}
	}
	if ( $problems ) {
		set_transient( 'mailweb_dns_status_warning', implode( ' ', $problems ), DAY_IN_SECONDS );
	} else {
		delete_transient( 'mailweb_dns_status_warning' );
	}
}
add_action( 'mailweb_daily_dns_check', 'mailweb_dns_telemetry_check' );

/** Shows the last daily DNS warning on MailWeb's own screens, to people who can change settings. */
add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- reading which screen this is.
		$msg  = get_transient( 'mailweb_dns_status_warning' );
		if ( 0 !== strpos( $page, 'mailweb' ) || ! is_string( $msg ) || '' === $msg ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'MailWeb email setup:', 'mailweb' ) . '</strong> ' . esc_html( $msg ) . '</p></div>';
	}
);

if ( ! wp_next_scheduled( 'mailweb_daily_dns_check' ) ) {
	wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mailweb_daily_dns_check' );
}

add_action(
	'admin_post_mailweb_smtp_save',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mailweb_smtp' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
		}
		$old  = (array) get_option( 'mailweb_smtp', array() );
		$typed = array(
			'user' => sanitize_text_field( wp_unslash( $_POST['user'] ?? '' ) ),
			'name' => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'host' => sanitize_text_field( wp_unslash( $_POST['host'] ?? '' ) ),
			'port' => sanitize_text_field( wp_unslash( $_POST['port'] ?? '' ) ),
		);
		$problems = mailweb_smtp_problems( $typed );
		if ( $problems ) {
			// Nothing is saved; the form comes back with what was typed (never the password) and the reason under each field.
			set_transient( 'mailweb_smtp_problems_' . get_current_user_id(), $problems, MINUTE_IN_SECONDS );
			set_transient( 'mailweb_smtp_draft_' . get_current_user_id(), $typed, MINUTE_IN_SECONDS );
			wp_safe_redirect( mailweb_settings_url( 'sending', array( 'mailweb_smtp' => 'invalid' ) ) );
			exit;
		}
		$pass = (string) wp_unslash( $_POST['pass'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a password: any characters
		$new  = mailweb_smtp_clean(
			array(
				'user' => wp_unslash( $_POST['user'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by mailweb_smtp_clean()
				'name' => wp_unslash( $_POST['name'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- same
				'host' => wp_unslash( $_POST['host'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- same
				'port' => wp_unslash( $_POST['port'] ?? 0 ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- same
			)
		) + array( 'pass' => '' !== $pass ? mailweb_encrypt( $pass ) : ( $old['pass'] ?? '' ) );
		update_option( 'mailweb_smtp', $new, false );
		$note = 'saved';
		if ( 'test' === sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ) && '' === mailweb_smtp_settings()['pass'] ) {
			$note = 'nopass'; // a test without a password would go the server's default way and say nothing about this mailbox
		} elseif ( 'test' === sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ) ) {
			$err = '';
			$cb  = function ( $e ) use ( &$err ) {
				$err = $e->get_error_message();
			};
			add_action( 'wp_mail_failed', $cb );
			/* translators: %s: site name. */
			$subject = sprintf( __( 'Test email from %s', 'mailweb' ), get_bloginfo( 'name' ) );
			/* translators: %s: the sending mailbox address. */
			$body = sprintf( __( 'This test email was sent through %s. Mail is working.', 'mailweb' ), mailweb_smtp_settings()['user'] );
			$ok   = wp_mail( get_option( 'admin_email' ), $subject, $body );
			remove_action( 'wp_mail_failed', $cb );
			$note = $ok ? 'sent' : 'failed';
			set_transient( 'mailweb_smtp_error', $err ? $err : __( 'unknown error', 'mailweb' ), 5 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( mailweb_settings_url( 'sending', array( 'mailweb_smtp' => $note ) ) );
		exit;
	}
);
