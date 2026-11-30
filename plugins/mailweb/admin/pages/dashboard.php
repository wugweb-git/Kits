<?php
/**
 * MailWeb → Dashboard (admin.php?page=mailweb-overview, admin/tab-nav.php): the figures kept by the hourly job, the
 * mailboxes and the feature table (no mailbox call is made).
 *
 * The Dashboard's feature table lists every feature with where to find it and its state from the plugin's own options;
 * it makes no API call.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A status cell: a pill with its icon and the words (never colour alone). */
function mailweb_dashboard_status( $ok, $text ) {
	return mailweb_pill( $ok ? 'success' : 'warning', (string) $text );
}

/** MailWeb → Dashboard: the figures kept by the hourly job, the mailboxes and the feature table (no mailbox call is made). */
function mailweb_page_dashboard() {
	if ( ! current_user_can( MAILWEB_CAP ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
	}
	mailweb_screen_open( 'dashboard' );
	if ( function_exists( 'mailweb_defer_to_external_smtp' ) && mailweb_defer_to_external_smtp() ) {
		$other = function_exists( 'mailweb_external_smtp_plugin' ) ? mailweb_external_smtp_plugin() : '';
		wp_admin_notice(
			esc_html(
				'' !== $other
					/* translators: %s: name of the other SMTP plugin. */
					? sprintf( __( '%s sends this site\'s email, so MailWeb is not changing the From address, limiting or queuing it.', 'mailweb' ), $other )
					: __( 'Another plugin sends this site\'s email, so MailWeb is not changing the From address, limiting or queuing it.', 'mailweb' )
			),
			array( 'type' => 'info', 'additional_classes' => array( 'inline' ) )
		);
	}
	mailweb_section_dashboard_mailboxes();
	mailweb_section_dashboard_features();
	mailweb_screen_close();
}

/** The mailboxes as compact rows, from the figures the hourly job keeps (no call to the mail server). */
function mailweb_dashboard_mailbox_rows( array $boxes ): string {
	$rows = '';
	foreach ( $boxes as $key => $b ) {
		$ok   = $b['ok'] ?? null;
		$addr = (string) ( $b['address'] ?? $key );
		$num  = fn( $metric ) => mailweb_dash_known( (array) $b, $metric ) ? number_format_i18n( (int) $b[ $metric ] ) : '–';
		if ( null === $ok ) {
			$state = mailweb_pill( 'running', __( 'Checking', 'mailweb' ) );
			$desc  = __( 'The first count runs in the background.', 'mailweb' );
		} elseif ( false === $ok ) {
			$state = mailweb_pill( 'error', __( 'Not answering', 'mailweb' ) );
			$desc  = __( 'The mail server did not answer, and there are no earlier figures.', 'mailweb' );
		} elseif ( ! empty( $b['stale'] ) ) {
			$state = mailweb_pill( 'warning', __( 'Old figures', 'mailweb' ) );
			/* translators: 1: unread, 2: trash, 3: spam. */
			$desc = sprintf( __( '%1$s unread, %2$s in Trash, %3$s in Spam (the mail server is not answering).', 'mailweb' ), $num( 'unread' ), $num( 'trash' ), $num( 'spam' ) );
		} else {
			$state = mailweb_pill( 'success', __( 'OK', 'mailweb' ) );
			/* translators: 1: unread, 2: trash, 3: spam. */
			$desc = sprintf( __( '%1$s unread, %2$s in Trash, %3$s in Spam.', 'mailweb' ), $num( 'unread' ), $num( 'trash' ), $num( 'spam' ) );
		}
		$rows .= mailweb_row( mailweb_brand_chip( $addr, $addr ), $addr, $desc, $state, mailweb_btn( __( 'Open inbox', 'mailweb' ), 'inbox', array( 'href' => mailweb_inbox_url( array( 'box' => (string) $key ) ), 'size' => 'sm' ) ) );
	}
	return '<ul class="mailweb-rows">' . $rows . '</ul>';
}

/** Dashboard → the figures and the mailboxes, from the stored counts. */
function mailweb_section_dashboard_mailboxes() {
	$admin = current_user_can( 'manage_options' );
	// The figures and the mailboxes, from the stored counts.
	$stored = mailweb_widget_boxes();
	if ( $stored ) {
		echo mailweb_dash_cards( mailweb_dash_total_cards( $stored ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the cards escape their parts.
		echo mailweb_section( __( 'Mailboxes', 'mailweb' ), 'inbox', mailweb_dashboard_mailbox_rows( $stored ), 'mailweb-home-mailboxes' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		$st = function_exists( 'mailweb_provider_state' ) ? mailweb_provider_state() : array( 'configured' => false, 'message' => '' );
		echo mailweb_section( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			__( 'Mailboxes', 'mailweb' ),
			'inbox',
			$st['configured']
				? mailweb_state( 'empty', __( 'No mailboxes yet', 'mailweb' ), __( 'The provider reported no mailbox.', 'mailweb' ) )
				: mailweb_state( 'disconnected', __( 'Not connected', 'mailweb' ), (string) $st['message'], $admin ? mailweb_btn( __( 'Mail provider settings', 'mailweb' ), 'plug', array( 'href' => mailweb_provider_url(), 'variant' => 'primary', 'size' => 'sm' ) ) : '' ),
			'mailweb-home-mailboxes'
		);
	}
}

/** Dashboard → Features: each feature with where it is set up and its state on this site. */
function mailweb_section_dashboard_features() {
	$admin   = current_user_can( 'manage_options' );
	$set     = fn( $label, $sub = 'incoming', $anchor = '' ) => $admin ? mailweb_btn( $label, 'settings', array( 'href' => mailweb_settings_url( $sub, array(), $anchor ), 'size' => 'sm' ) ) : mailweb_pill( 'neutral', __( 'Administrators', 'mailweb' ), 'lock', 'sm' );
	$boxes   = array_filter( (array) get_option( 'mailweb_box_addresses', array() ), 'is_email' );
	$token   = mailweb_provider_ready();
	$unread  = function_exists( 'mailweb_overview_unread' ) ? (int) mailweb_overview_unread() : 0;
	$forms   = function_exists( 'mailweb_forms_unread' ) ? (int) mailweb_forms_unread() : 0;
	$smtp    = function_exists( 'mailweb_smtp_settings' ) ? mailweb_smtp_settings() : array();
	$cap     = function_exists( 'mailweb_cap_settings' ) ? mailweb_cap_settings() : array( 'budget' => 0 );
	$sent    = function_exists( 'mailweb_sent_24h' ) ? (int) mailweb_sent_24h() : 0;
	$queued  = function_exists( 'mailweb_queued' ) ? (int) mailweb_queued() : 0;
	$pause   = function_exists( 'mailweb_paused' ) ? mailweb_paused() : false;
	$crm     = function_exists( 'mailweb_crm_on' ) && mailweb_crm_on();
	$aliases = function_exists( 'mailweb_aliases' ) ? count( mailweb_aliases() ) : 0;

	$open = fn( $label, $url ) => mailweb_btn( $label, 'arrow-right', array( 'href' => $url, 'size' => 'sm' ) );
	$rows = array(
		array(
			__( 'Inbox', 'mailweb' ),
			'inbox',
			__( 'Read, reply, reply all, forward and write from every mailbox; folders, search, archive, spam, trash, attachments. Website forms appear as their own folder.', 'mailweb' ),
			$open( __( 'Open Inbox', 'mailweb' ), admin_url( 'admin.php?page=mailweb' ) ),
			mailweb_pill( ( $unread + $forms ) ? 'info' : 'neutral', sprintf( /* translators: 1: unread emails, 2: unread form messages */ __( '%1$d unread emails, %2$d unread form messages.', 'mailweb' ), $unread, $forms ), 'mail' ),
		),
		array(
			__( 'Mailboxes', 'mailweb' ),
			'users',
			__( 'Mailboxes found from the Mail API token; per mailbox "send from it", the default From, aliases.', 'mailweb' ),
			$set( __( 'Open Settings', 'mailweb' ), 'incoming', 'addresses' ),
			$token ? mailweb_dashboard_status( (bool) $boxes, sprintf( /* translators: 1: mailboxes, 2: aliases */ __( '%1$d mailboxes, %2$d aliases.', 'mailweb' ), count( $boxes ), $aliases ) ) : mailweb_dashboard_status( false, mailweb_provider_state()['message'] ),
		),
		array(
			__( 'Incoming mail (webhook)', 'mailweb' ),
			'link',
			__( 'Hostinger calls the site when mail arrives; per-mailbox secrets; counts refresh at once.', 'mailweb' ),
			$set( __( 'Open Settings', 'mailweb' ) ),
			'<code>' . esc_html( rest_url( 'mailweb/v1/mail-in' ) ) . '</code>',
		),
		array(
			__( 'Profiles and signatures', 'mailweb' ),
			'pen-line',
			__( 'Per-mailbox display name, signature and picture; site emails laid out with the signature.', 'mailweb' ),
			$set( __( 'Open Settings', 'mailweb' ), 'incoming', 'profiles' ),
			mailweb_pill( 'neutral', __( 'Automatic', 'mailweb' ), 'sparkles' ),
		),
		array(
			__( 'Site sending (SMTP)', 'mailweb' ),
			'mail',
			__( 'When a mailbox password is saved, the site\'s email goes through that Hostinger mailbox (not while another SMTP plugin is active); test email.', 'mailweb' ),
			$set( __( 'Open Site sending', 'mailweb' ), 'sending' ),
			mailweb_dashboard_status( '' !== (string) ( $smtp['pass'] ?? '' ), '' === (string) ( $smtp['pass'] ?? '' ) ? __( 'No password set', 'mailweb' ) : sprintf( '%s:%s, %s', (string) ( $smtp['host'] ?? '' ), (string) ( $smtp['port'] ?? '' ), (string) ( $smtp['user'] ?? '' ) ) ),
		),
		array(
			__( 'Daily limit and queue', 'mailweb' ),
			'gauge',
			__( 'A daily sending budget with priorities (replies first, newsletters last), retries, and a pause when Hostinger refuses.', 'mailweb' ),
			$set( __( 'Open Daily limit', 'mailweb' ), 'sending', 'cap' ),
			function_exists( 'mailweb_cap_active' ) && ! mailweb_cap_active()
				? mailweb_pill( 'neutral', __( 'Off: emails are sent at once.', 'mailweb' ), 'power' )
				: ( $pause
					? mailweb_pill( 'error', sprintf( /* translators: 1: sent, 2: budget, 3: queued */ __( '%1$d of %2$d sent in 24 h, %3$d queued.', 'mailweb' ), $sent, (int) $cap['budget'], $queued ) . ' ' . __( 'Sending is paused.', 'mailweb' ), 'pause' )
					: mailweb_dashboard_status( true, sprintf( /* translators: 1: sent, 2: budget, 3: queued */ __( '%1$d of %2$d sent in 24 h, %3$d queued.', 'mailweb' ), $sent, (int) $cap['budget'], $queued ) ) ),
		),
		array(
			__( 'FluentCRM feed', 'mailweb' ),
			'refresh',
			__( 'Incoming email and replies noted on the sender\'s contact (transactional), every 5 minutes and on each webhook.', 'mailweb' ),
			$set( __( 'Open Settings', 'mailweb' ), 'incoming', 'fluentcrm' ),
			$crm ? mailweb_pill( 'success', __( 'On.', 'mailweb' ) ) : mailweb_pill( 'neutral', __( 'Off.', 'mailweb' ), 'power' ),
		),
		array(
			__( 'Dashboard widget', 'mailweb' ),
			'dashboard',
			__( 'Unread counts and the mailbox status, on the WordPress Dashboard.', 'mailweb' ),
			$open( __( 'Open the Dashboard', 'mailweb' ), admin_url( 'index.php' ) ),
			mailweb_pill( 'neutral', __( 'Automatic', 'mailweb' ), 'sparkles' ),
		),
	);
	$cells = array();
	foreach ( $rows as $r ) {
		$cells[] = array(
			'feature' => '<strong class="mailweb-name">' . mailweb_icon( $r[1] ) . ' ' . esc_html( $r[0] ) . '</strong>',
			'what'    => esc_html( $r[2] ),
			'status'  => $r[4],
			'where'   => $r[3],
		);
	}
	echo '<section class="mailweb-section">' . mailweb_h( 2, __( 'Features', 'mailweb' ), 'checklist' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	mailweb_simple_table(
		'mailweb-overview',
		array( 'feature' => __( 'Feature', 'mailweb' ), 'what' => __( 'What it does', 'mailweb' ), 'status' => __( 'On this site', 'mailweb' ), 'where' => __( 'Where', 'mailweb' ) ),
		$cells,
		array( 'primary' => 'feature', 'foot' => false, 'caption' => __( 'Features and their state on this site', 'mailweb' ) )
	);
	echo '</section>';
}

