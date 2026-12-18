<?php
/**
 * Which mail provider MailWeb reads mail through, and the settings of the generic IMAP one.
 *
 * - Provider (option mailweb_provider_kind): 'hostinger' (the Hostinger Mail API, token in Settings) or 'imap' (any IMAP
 *   mailbox). Empty keeps what an install already did: Hostinger when a token is set, otherwise nothing is connected.
 * - IMAP (option mailweb_imap): server, port, security (TLS from the first byte, or STARTTLS), mailbox, "keep a copy in
 *   Sent". The password is MAILWEB_IMAP_PASSWORD (constant or server environment) or a stored encrypted option; it is
 *   never printed back or logged. "Hostinger" and the other names are presets that fill the server and port, not defaults.
 * - State: one answer, "is a provider connected, and if not what is missing", that the inbox, the Dashboard and the
 *   Connected services list show instead of an error.
 * - Screen: Mail → Settings → Mail provider (sub=provider).
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Presets for the IMAP server and port. They fill the form; nothing is selected until the owner chooses one.
 *
 * @return array<string, array{label: string, host: string, port: int, security: string}>
 */
function mailweb_imap_presets(): array {
	return array(
		'hostinger' => array( 'label' => 'Hostinger Mail', 'host' => 'imap.hostinger.com', 'port' => 993, 'security' => 'ssl' ),
		'gmail'     => array( 'label' => 'Google / Gmail', 'host' => 'imap.gmail.com', 'port' => 993, 'security' => 'ssl' ),
		'outlook'   => array( 'label' => 'Microsoft 365 / Outlook', 'host' => 'outlook.office365.com', 'port' => 993, 'security' => 'ssl' ),
		'custom'    => array( 'label' => 'Custom IMAP', 'host' => '', 'port' => 993, 'security' => 'ssl' ),
	);
}

/**
 * The saved IMAP settings with defaults (no server, no mailbox: nothing is assumed). The password is not in this list.
 *
 * @return array{host: string, port: int, security: string, user: string, append_sent: bool}
 */
function mailweb_imap_settings(): array {
	$s = array_merge(
		array(
			'host'        => '',
			'port'        => 993,
			'security'    => 'ssl',
			'user'        => '',
			'append_sent' => true,
		),
		(array) get_option( 'mailweb_imap', array() )
	);
	return array(
		'host'        => (string) $s['host'],
		'port'        => (int) $s['port'],
		'security'    => 'starttls' === $s['security'] ? 'starttls' : 'ssl',
		'user'        => (string) $s['user'],
		'append_sent' => ! empty( $s['append_sent'] ),
	);
}

/** Is the IMAP password fixed in wp-config or the server environment (MAILWEB_IMAP_PASSWORD)? */
function mailweb_imap_password_fixed(): bool {
	return (bool) getenv( 'MAILWEB_IMAP_PASSWORD' ) || ( defined( 'MAILWEB_IMAP_PASSWORD' ) && MAILWEB_IMAP_PASSWORD );
}

/** The IMAP password: MAILWEB_IMAP_PASSWORD, else the stored encrypted one. Never log or print it. */
function mailweb_imap_password(): string {
	$env = getenv( 'MAILWEB_IMAP_PASSWORD' );
	if ( $env ) {
		return (string) $env;
	}
	if ( defined( 'MAILWEB_IMAP_PASSWORD' ) && MAILWEB_IMAP_PASSWORD ) {
		return (string) MAILWEB_IMAP_PASSWORD;
	}
	return mailweb_decrypt( (string) get_option( 'mailweb_imap_pass', '' ) );
}

/** Is the generic IMAP connection filled in (server, mailbox and password)? */
function mailweb_imap_configured(): bool {
	$s = mailweb_imap_settings();
	return '' !== $s['host'] && '' !== $s['user'] && '' !== mailweb_imap_password();
}

/**
 * IMAP settings from a form, as stored. Pure apart from WordPress's sanitizers.
 *
 * @param array<string, mixed> $in host, port, security, user, append_sent.
 * @return array{host: string, port: int, security: string, user: string, append_sent: bool}
 */
function mailweb_imap_clean( array $in ): array {
	$host = strtolower( trim( sanitize_text_field( (string) ( $in['host'] ?? '' ) ) ) );
	$host = preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host ) ? $host : '';
	$port = absint( $in['port'] ?? 0 );
	return array(
		'host'        => $host,
		'port'        => $port >= 1 && $port <= 65535 ? $port : 993,
		'security'    => 'starttls' === ( $in['security'] ?? '' ) ? 'starttls' : 'ssl',
		'user'        => sanitize_email( (string) ( $in['user'] ?? '' ) ),
		'append_sent' => ! empty( $in['append_sent'] ),
	);
}

/**
 * Problems with the IMAP form, field => message, for a clear message instead of a silent save.
 *
 * @param array<string, mixed> $in Raw form values.
 * @return array<string, string>
 */
function mailweb_imap_problems( array $in ): array {
	$c   = mailweb_imap_clean( $in );
	$out = array();
	if ( '' === $c['host'] ) {
		$out['host'] = __( 'Enter the IMAP server name, for example imap.example.com.', 'mailweb' );
	}
	$port = trim( (string) ( $in['port'] ?? '' ) );
	if ( '' === $port || ! ctype_digit( $port ) || (int) $port < 1 || (int) $port > 65535 ) {
		$out['port'] = __( 'The port is a number from 1 to 65535 (993 for TLS).', 'mailweb' );
	}
	if ( '' === $c['user'] ) {
		$out['user'] = __( 'Enter the mailbox as an email address.', 'mailweb' );
	}
	return $out;
}

/**
 * The provider in use. Empty means none was chosen: an install that has a Hostinger token keeps using it.
 *
 * @param string $saved     The saved choice.
 * @param bool   $has_token A Hostinger Mail API token is set.
 * @return string 'hostinger', 'imap' or ''.
 */
function mailweb_provider_kind_for( string $saved, bool $has_token ): string {
	if ( in_array( $saved, array( 'hostinger', 'imap' ), true ) ) {
		return $saved;
	}
	return $has_token ? 'hostinger' : '';
}

/** The provider in use now: 'hostinger', 'imap' or '' (none). */
function mailweb_provider_kind(): string {
	return mailweb_provider_kind_for( (string) get_option( 'mailweb_provider_kind', '' ), '' !== mailweb_setting( 'api_token' ) );
}

/**
 * Whether a provider is connected, and what is missing when it is not. "Connected" means filled in; whether the server
 * answers is only known when mail is fetched.
 *
 * @param string               $kind      Result of mailweb_provider_kind_for().
 * @param bool                 $has_token A Hostinger token is set.
 * @param array<string, mixed> $imap      mailweb_imap_settings().
 * @param bool                 $has_pass  An IMAP password is set.
 * @return array{kind: string, configured: bool, label: string, missing: string[], message: string}
 */
function mailweb_provider_state_for( string $kind, bool $has_token, array $imap, bool $has_pass ): array {
	if ( 'imap' === $kind ) {
		$missing = array();
		if ( '' === (string) ( $imap['host'] ?? '' ) ) {
			$missing[] = __( 'IMAP server', 'mailweb' );
		}
		if ( '' === (string) ( $imap['user'] ?? '' ) ) {
			$missing[] = __( 'mailbox', 'mailweb' );
		}
		if ( ! $has_pass ) {
			$missing[] = __( 'mailbox password', 'mailweb' );
		}
		return array(
			'kind'       => 'imap',
			'configured' => ! $missing,
			'label'      => __( 'Generic IMAP', 'mailweb' ),
			'missing'    => $missing,
			/* translators: %s: the missing settings, comma separated. */
			'message'    => $missing ? sprintf( __( 'Not connected: Generic IMAP needs the %s. Set them in Mail → Settings → Mail provider.', 'mailweb' ), implode( ', ', $missing ) ) : __( 'Generic IMAP is set up.', 'mailweb' ),
		);
	}
	if ( 'hostinger' === $kind ) {
		return array(
			'kind'       => 'hostinger',
			'configured' => $has_token,
			'label'      => __( 'Hostinger Mail API', 'mailweb' ),
			'missing'    => $has_token ? array() : array( __( 'Mail API token', 'mailweb' ) ),
			'message'    => $has_token ? __( 'The Hostinger Mail API token is set.', 'mailweb' ) : __( 'Not connected: the Hostinger Mail API needs its token. Set it in Mail → Settings, or choose another provider in Mail → Settings → Mail provider.', 'mailweb' ),
		);
	}
	return array(
		'kind'       => '',
		'configured' => false,
		'label'      => __( 'None', 'mailweb' ),
		'missing'    => array( __( 'a provider', 'mailweb' ) ),
		'message'    => __( 'Not connected: choose a provider (Hostinger Mail API or Generic IMAP) in Mail → Settings → Mail provider.', 'mailweb' ),
	);
}

/**
 * The state for this site.
 *
 * @return array{kind: string, configured: bool, label: string, missing: string[], message: string}
 */
function mailweb_provider_state(): array {
	return mailweb_provider_state_for( mailweb_provider_kind(), '' !== mailweb_setting( 'api_token' ), mailweb_imap_settings(), '' !== mailweb_imap_password() );
}

/** Is a provider filled in (so mailboxes can be looked up)? */
function mailweb_provider_ready(): bool {
	return mailweb_provider_state()['configured'];
}

/** The URL of the Mail provider screen. */
function mailweb_provider_url(): string {
	return add_query_arg( array( 'page' => 'mailweb-settings', 'sub' => 'provider' ), admin_url( 'admin.php' ) );
}

/**
 * The "not connected" notice for the inbox: what is missing and where to set it. Empty when connected.
 *
 * @return string Escaped HTML.
 */
function mailweb_not_connected_html(): string {
	$st = mailweb_provider_state();
	if ( $st['configured'] ) {
		return '';
	}
	$link = current_user_can( 'manage_options' )
		? ' <a href="' . esc_url( mailweb_provider_url() ) . '">' . esc_html__( 'Mail provider settings', 'mailweb' ) . '</a>'
		: ' ' . esc_html__( 'An administrator sets this up.', 'mailweb' );
	return esc_html( $st['message'] ) . $link;
}

/**
 * Send a message for the IMAP provider through wp_mail() (so the site's SMTP settings apply).
 *
 * @param array<string, mixed>  $req     The inbox's send request: to, cc, bcc, subject, html, text, displayName, attachments.
 * @param array<string, string> $headers Extra headers (In-Reply-To, References).
 */
function mailweb_imap_send( array $req, array $headers ): bool {
	$clean = static fn( $v ) => trim( preg_replace( '/[\r\n]+/', ' ', (string) $v ) );
	$user  = mailweb_imap_settings()['user'];
	$name  = $clean( $req['displayName'] ?? '' );
	$h     = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( '' !== $user ) {
		$h[] = 'From: ' . ( '' !== $name ? '"' . str_replace( array( '\\', '"' ), '', $name ) . '" ' : '' ) . '<' . $user . '>';
	}
	foreach ( array( 'cc' => 'Cc', 'bcc' => 'Bcc' ) as $k => $label ) {
		if ( ! empty( $req[ $k ] ) ) {
			$h[] = $label . ': ' . implode( ', ', array_map( $clean, (array) $req[ $k ] ) );
		}
	}
	foreach ( $headers as $k => $v ) {
		if ( preg_match( '/^[A-Za-z-]+$/', (string) $k ) ) {
			$h[] = $k . ': ' . $clean( $v );
		}
	}
	$files = array();
	foreach ( (array) ( $req['attachments'] ?? array() ) as $a ) {
		$tmp = wp_tempnam( sanitize_file_name( (string) ( $a['filename'] ?? 'attachment' ) ) );
		if ( $tmp && false !== file_put_contents( $tmp, (string) base64_decode( (string) ( $a['content'] ?? '' ) ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions
			$files[] = $tmp;
		}
	}
	$alt = (string) ( $req['text'] ?? '' );
	$set = static function ( $mailer ) use ( $alt ) {
		$mailer->AltBody = $alt; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	};
	add_action( 'phpmailer_init', $set );
	$ok = (bool) wp_mail( array_map( $clean, (array) ( $req['to'] ?? array() ) ), $clean( $req['subject'] ?? '' ), (string) ( $req['html'] ?? '' ), $h, $files );
	remove_action( 'phpmailer_init', $set );
	foreach ( $files as $f ) {
		wp_delete_file( $f );
	}
	return $ok;
}

/** Mail → Settings → Mail provider. */
function mailweb_section_settings_provider(): void {
	$st    = mailweb_provider_state();
	$kind  = $st['kind'];
	$imap  = mailweb_imap_settings();
	$fixed = mailweb_imap_password_fixed();
	$note  = sanitize_key( wp_unslash( $_GET['mailweb_provider'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice after the nonced save
	echo mailweb_h( 2, __( 'Mail provider', 'mailweb' ), 'plug' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( 'saved' === $note ) {
		wp_admin_notice( esc_html__( 'Saved.', 'mailweb' ), array( 'type' => 'success' ) );
	} elseif ( 'invalid' === $note ) {
		$p = get_transient( 'mailweb_imap_problems_' . get_current_user_id() );
		wp_admin_notice( esc_html( is_array( $p ) && $p ? implode( ' ', $p ) : __( 'Check the fields and try again.', 'mailweb' ) ), array( 'type' => 'error', 'additional_classes' => array( 'inline' ) ) );
	}
	echo '<ul class="mailweb-rows">' . mailweb_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		mailweb_brand_chip( 'hostinger' === $kind ? 'hostinger' : ( 'imap' === $kind ? 'imap' : 'provider' ), (string) $st['label'] ),
		(string) $st['label'],
		(string) $st['message'],
		$st['configured'] ? mailweb_pill( 'success', __( 'Connected', 'mailweb' ), 'plug' ) : mailweb_pill( 'warning', __( 'Not connected', 'mailweb' ), 'unplug' )
	) . '</ul>';
	echo '<p>' . esc_html__( 'Where MailWeb reads and files your mail. Sending still uses Site sending.', 'mailweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="mailweb-provider-form">';
	wp_nonce_field( 'mailweb_provider' );
	echo '<input type="hidden" name="action" value="mailweb_provider_save"><div class="mailweb-card">';
	$pick = '<select id="mailweb-provider-kind" name="kind" aria-describedby="mailweb-provider-kind-hint">';
	foreach ( array( '' => __( 'Choose a provider', 'mailweb' ), 'hostinger' => __( 'Hostinger Mail API', 'mailweb' ), 'imap' => __( 'Generic IMAP', 'mailweb' ) ) as $k => $label ) {
		$pick .= '<option value="' . esc_attr( $k ) . '"' . selected( $kind, $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	$pick .= '</select>';
	echo mailweb_field( 'mailweb-provider-kind', __( 'Provider', 'mailweb' ), $pick, __( 'The Hostinger Mail API token is saved on the Settings screen. Generic IMAP works with any mailbox that has IMAP.', 'mailweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$presets = mailweb_imap_presets();
	$pre     = '<select id="mailweb-imap-preset" aria-describedby="mailweb-imap-preset-hint"><option value="">' . esc_html__( 'Choose to fill in the server and port', 'mailweb' ) . '</option>';
	foreach ( $presets as $pk => $p ) {
		$pre .= '<option value="' . esc_attr( $pk ) . '">' . esc_html( $p['label'] ) . '</option>';
	}
	$pre .= '</select>';
	echo '<div class="mailweb-imap-row">' . mailweb_field( 'mailweb-imap-preset', __( 'IMAP preset', 'mailweb' ), $pre, __( 'Only fills in the server, port and security below. Nothing is saved until you press Save.', 'mailweb' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$rows = array(
		'host' => array( __( 'IMAP server', 'mailweb' ), 'text', $imap['host'], 'imap.example.com' ),
		'port' => array( __( 'Port', 'mailweb' ), 'number', (string) $imap['port'], '993' ),
		'user' => array( __( 'Mailbox (email address)', 'mailweb' ), 'email', $imap['user'], 'name@yourdomain.com' ),
	);
	foreach ( $rows as $k => $r ) {
		echo '<div class="mailweb-imap-row">' . mailweb_field( 'mailweb-imap-' . $k, $r[0], '<input id="mailweb-imap-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" type="' . esc_attr( $r[1] ) . '" value="' . esc_attr( $r[2] ) . '" placeholder="' . esc_attr( $r[3] ) . '" autocomplete="off"' . ( 'port' === $k ? ' min="1" max="65535"' : '' ) . '>' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	$sec = '<select id="mailweb-imap-security" name="security" aria-describedby="mailweb-imap-security-hint"><option value="ssl"' . selected( $imap['security'], 'ssl', false ) . '>' . esc_html__( 'TLS from the start (port 993)', 'mailweb' ) . '</option><option value="starttls"' . selected( $imap['security'], 'starttls', false ) . '>' . esc_html__( 'STARTTLS (port 143)', 'mailweb' ) . '</option></select>';
	echo '<div class="mailweb-imap-row">' . mailweb_field( 'mailweb-imap-security', __( 'Security', 'mailweb' ), $sec, __( 'The server\'s certificate is always checked.', 'mailweb' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $fixed ) {
		$pass = mailweb_field( '', __( 'Mailbox password', 'mailweb' ), '<span class="mailweb-hint">' . mailweb_icon( 'lock' ) . ' ' . esc_html__( 'Set in wp-config or the server environment (MAILWEB_IMAP_PASSWORD).', 'mailweb' ) . '</span>' );
	} else {
		$has  = '' !== mailweb_decrypt( (string) get_option( 'mailweb_imap_pass', '' ) );
		$ctl  = '<input id="mailweb-imap-pass" name="pass" type="password" value="" autocomplete="new-password" aria-describedby="mailweb-imap-pass-hint"' . ( $has ? ' placeholder="' . esc_attr__( 'Saved. Leave empty to keep it.', 'mailweb' ) . '"' : '' ) . '>';
		$ctl .= $has ? mailweb_check( 'mailweb-imap-clear', 'clear_pass', __( 'Remove the saved password', 'mailweb' ), false ) : '';
		$pass = mailweb_field( 'mailweb-imap-pass', __( 'Mailbox password', 'mailweb' ), $ctl, __( 'Stored encrypted and never shown again.', 'mailweb' ) );
	}
	echo '<div class="mailweb-imap-row">' . $pass . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<div class="mailweb-imap-row">' . mailweb_field( 'mailweb-imap-sent', __( 'Sent copy', 'mailweb' ), mailweb_check( 'mailweb-imap-sent', 'append_sent', __( 'Keep a copy of each message sent from the Inbox in the Sent folder', 'mailweb' ), (bool) $imap['append_sent'] ), __( 'Turn this off if your mail provider already saves sent messages by itself.', 'mailweb' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div><p class="mailweb-actions">' . mailweb_btn( __( 'Save', 'mailweb' ), 'save', array( 'type' => 'submit', 'variant' => 'primary', 'attrs' => ' id="mailweb-provider-save"' ) ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	wp_register_script( 'mailweb-provider', false, array(), MAILWEB_VERSION, true );
	wp_enqueue_script( 'mailweb-provider' );
	wp_add_inline_script(
		'mailweb-provider',
		'(function(){var p=' . wp_json_encode( $presets ) . ',k=document.getElementById("mailweb-provider-kind"),s=document.getElementById("mailweb-imap-preset"),f=document.getElementById("mailweb-provider-form");if(!k||!f)return;'
		. 'function show(){var on=k.value==="imap";f.querySelectorAll(".mailweb-imap-row").forEach(function(r){r.hidden=!on;});}'
		. 'k.addEventListener("change",show);show();'
		. 'if(s){s.addEventListener("change",function(){var x=p[s.value];if(!x||!x.host)return;document.getElementById("mailweb-imap-host").value=x.host;document.getElementById("mailweb-imap-port").value=x.port;document.getElementById("mailweb-imap-security").value=x.security;});}'
		. 'f.addEventListener("submit",function(){var b=document.getElementById("mailweb-provider-save"),l=b.querySelector("span");setTimeout(function(){b.disabled=true;if(l){l.textContent=' . wp_json_encode( __( 'Saving…', 'mailweb' ) ) . ';}},0);});})();'
	);
}

add_action(
	'admin_post_mailweb_provider_save',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mailweb_provider' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
		}
		$kind = sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
		$kind = in_array( $kind, array( 'hostinger', 'imap' ), true ) ? $kind : '';
		$in   = array();
		foreach ( array( 'host', 'port', 'security', 'user' ) as $k ) {
			$in[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
		}
		$in['append_sent'] = ! empty( $_POST['append_sent'] );
		if ( 'imap' === $kind ) {
			$problems = mailweb_imap_problems( $in );
			if ( $problems ) {
				set_transient( 'mailweb_imap_problems_' . get_current_user_id(), $problems, MINUTE_IN_SECONDS );
				wp_safe_redirect( add_query_arg( 'mailweb_provider', 'invalid', mailweb_provider_url() ) );
				exit;
			}
			update_option( 'mailweb_imap', mailweb_imap_clean( $in ), false );
			$pass = (string) wp_unslash( $_POST['pass'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a password: any characters
			if ( ! empty( $_POST['clear_pass'] ) ) {
				delete_option( 'mailweb_imap_pass' );
			} elseif ( '' !== $pass && ! mailweb_imap_password_fixed() ) {
				update_option( 'mailweb_imap_pass', mailweb_encrypt( $pass ), false );
			}
		}
		// Another provider or mailbox means other mailboxes: forget the ones found before, they are looked up again.
		delete_option( 'mailweb_box_ids' );
		delete_option( 'mailweb_box_addresses' );
		delete_transient( 'mailweb_box_ids_wait' );
		update_option( 'mailweb_provider_kind', $kind, false );
		wp_safe_redirect( add_query_arg( 'mailweb_provider', 'saved', mailweb_provider_url() ) );
		exit;
	}
);
