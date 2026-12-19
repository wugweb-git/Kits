<?php
/**
 * MailWeb → Dashboard (admin.php?page=mailweb-overview, admin/tab-nav.php): the figures kept by the hourly job, the
 * mailboxes and the feature table (no mailbox call is made).
 *
 * Order: what needs attention (only when something does), the figures and mailboxes, then the plugin's areas (Mail, Sending,
 * Integrations), each a short row with its state and one button. It reads saved options and the plugin's own table; it makes
 * no API call.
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
	mailweb_section_dashboard_setup();
	mailweb_section_dashboard_attention();
	mailweb_section_dashboard_trend();
	mailweb_section_dashboard_mailboxes();
	mailweb_section_dashboard_areas();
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
	// The figures and the mailboxes, from the stored counts.
	$stored = mailweb_widget_boxes();
	if ( $stored ) {
		echo mailweb_dash_cards( mailweb_dash_total_cards( $stored ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the cards escape their parts.
		echo mailweb_section( __( 'Mailboxes', 'mailweb' ), 'inbox', mailweb_dashboard_mailbox_rows( $stored ), 'mailweb-home-mailboxes' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} elseif ( function_exists( 'mailweb_provider_state' ) && mailweb_provider_state()['configured'] ) {
		echo mailweb_section( __( 'Mailboxes', 'mailweb' ), 'inbox', mailweb_state( 'empty', __( 'No mailboxes yet', 'mailweb' ), __( 'The provider reported no mailbox.', 'mailweb' ) ), 'mailweb-home-mailboxes' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} // not connected: "Needs attention" above says so, once.
}

/** The facts the "needs attention" list reads, from saved options and the plugin's own table (no mail server is called). */
function mailweb_dashboard_facts(): array {
	global $wpdb;
	$st   = function_exists( 'mailweb_provider_state' ) ? mailweb_provider_state() : array( 'configured' => false, 'message' => '' );
	$smtp = function_exists( 'mailweb_smtp_settings' ) ? mailweb_smtp_settings() : array();
	$held = 0;
	if ( function_exists( 'mailweb_table' ) ) {
		$held = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'held'", mailweb_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own queue table; a count for the Dashboard.
	}
	return array(
		'connected'   => ! empty( $st['configured'] ),
		'message'     => (string) ( $st['message'] ?? '' ),
		'paused'      => function_exists( 'mailweb_paused' ) && mailweb_paused(),
		'held'        => $held,
		'has_pass'    => '' !== (string) ( $smtp['pass'] ?? '' ),
		'external'    => function_exists( 'mailweb_defer_to_external_smtp' ) && mailweb_defer_to_external_smtp(),
		'tested'      => (int) get_option( 'mailweb_test_sent_at', 0 ) > 0,
		'can_admin'   => current_user_can( 'manage_options' ),
	);
}

/**
 * What needs attention, most urgent first: [ { state: error|warning, title, text, label, url } ]. Pure: the facts come in.
 *
 * @param array $f Facts from mailweb_dashboard_facts().
 */
function mailweb_dashboard_attention( array $f ): array {
	$out = array();
	if ( empty( $f['connected'] ) ) {
		$out[] = array(
			'state' => 'warning',
			'title' => __( 'No mail provider connected', 'mailweb' ),
			'text'  => '' !== (string) ( $f['message'] ?? '' ) ? (string) $f['message'] : __( 'The Inbox cannot read mail until a provider is connected.', 'mailweb' ),
			'label' => __( 'Connect a provider', 'mailweb' ),
			'url'   => function_exists( 'mailweb_provider_url' ) ? mailweb_provider_url() : '',
			'admin' => true,
		);
	}
	if ( ! empty( $f['paused'] ) ) {
		$out[] = array(
			'state' => 'error',
			'title' => __( 'Sending is paused', 'mailweb' ),
			'text'  => __( 'The mail server refused an email, so MailWeb stopped sending. Waiting emails go out once sending is resumed.', 'mailweb' ),
			'label' => __( 'Open Daily limit', 'mailweb' ),
			'url'   => function_exists( 'mailweb_settings_url' ) ? mailweb_settings_url( 'sending', array(), 'cap' ) : '',
			'admin' => true,
		);
	}
	if ( (int) ( $f['held'] ?? 0 ) > 0 ) {
		$out[] = array(
			'state' => 'warning',
			/* translators: %d: number of held emails. */
			'title' => sprintf( _n( '%d email is on hold', '%d emails are on hold', (int) $f['held'], 'mailweb' ), (int) $f['held'] ),
			'text'  => __( 'These did not send after several tries. Retry or clear them from Email Logs.', 'mailweb' ),
			'label' => __( 'Open Email Logs', 'mailweb' ),
			'url'   => function_exists( 'mailweb_ui_url' ) ? mailweb_ui_url( 'logs' ) : '',
			'admin' => false,
		);
	}
	if ( empty( $f['has_pass'] ) && empty( $f['external'] ) ) {
		$out[] = array(
			'state' => 'warning',
			'title' => __( 'Site email uses the server default', 'mailweb' ),
			'text'  => __( 'No mailbox password is saved, so the site\'s email is not sent through a mailbox.', 'mailweb' ),
			'label' => __( 'Open Site sending', 'mailweb' ),
			'url'   => function_exists( 'mailweb_settings_url' ) ? mailweb_settings_url( 'sending' ) : '',
			'admin' => true,
		);
	}
	return $out;
}

/** Dashboard → Needs attention: only printed when something does. */
function mailweb_section_dashboard_attention(): void {
	$f     = mailweb_dashboard_facts();
	$items = mailweb_dashboard_attention( $f );
	if ( ! $items ) {
		return;
	}
	$list = '';
	foreach ( $items as $it ) {
		$act   = ! empty( $it['admin'] ) && empty( $f['can_admin'] ) ? mailweb_pill( 'neutral', __( 'Administrators', 'mailweb' ), 'lock', 'sm' ) : mailweb_btn( $it['label'], 'arrow-right', array( 'href' => $it['url'], 'size' => 'sm' ) );
		$list .= mailweb_row( mailweb_icon( 'error' === $it['state'] ? 'error' : 'warning' ), $it['title'], $it['text'], mailweb_pill( 'error' === $it['state'] ? 'error' : 'warning', 'error' === $it['state'] ? __( 'Not working', 'mailweb' ) : __( 'Needs attention', 'mailweb' ) ), $act );
	}
	echo mailweb_section( __( 'Needs attention', 'mailweb' ), 'warning', '<ul class="mailweb-rows">' . $list . '</ul>', 'mailweb-home-attention' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

/**
 * The areas of the plugin, grouped as the menu is: Mail (read and answer), Sending (how the site's email leaves), Integrations
 * (what MailWeb works with). Each row: what it is, its state on this site, one button to where it is set up. Pure of output: the
 * rows are returned as [ group => [ { icon, name, desc, status (html), label, url, admin } ] ].
 */
function mailweb_dashboard_areas(): array {
	$boxes   = array_filter( (array) get_option( 'mailweb_box_addresses', array() ), 'is_email' );
	$unread  = function_exists( 'mailweb_overview_unread' ) ? (int) mailweb_overview_unread() : 0;
	$forms   = function_exists( 'mailweb_forms_unread' ) ? (int) mailweb_forms_unread() : 0;
	$smtp    = function_exists( 'mailweb_smtp_settings' ) ? mailweb_smtp_settings() : array();
	$cap     = function_exists( 'mailweb_cap_settings' ) ? mailweb_cap_settings() : array( 'budget' => 0 );
	$sent    = function_exists( 'mailweb_sent_24h' ) ? (int) mailweb_sent_24h() : 0;
	$queued  = function_exists( 'mailweb_queued' ) ? (int) mailweb_queued() : 0;
	$aliases = function_exists( 'mailweb_aliases' ) ? count( mailweb_aliases() ) : 0;
	$st      = function_exists( 'mailweb_provider_state' ) ? mailweb_provider_state() : array( 'configured' => false, 'label' => '' );
	$other   = function_exists( 'mailweb_external_smtp_plugin' ) ? mailweb_external_smtp_plugin() : '';
	$crm_has = function_exists( 'FluentCrmApi' );
	$crm_on  = function_exists( 'mailweb_crm_on' ) && mailweb_crm_on();

	$limit = function_exists( 'mailweb_cap_active' ) && ! mailweb_cap_active()
		? mailweb_pill( 'neutral', __( 'Off: emails are sent at once', 'mailweb' ), 'power', 'sm' )
		: mailweb_pill( function_exists( 'mailweb_paused' ) && mailweb_paused() ? 'error' : 'success', sprintf( /* translators: 1: sent, 2: budget, 3: queued */ __( '%1$d of %2$d sent in 24 h, %3$d queued', 'mailweb' ), $sent, (int) $cap['budget'], $queued ), function_exists( 'mailweb_paused' ) && mailweb_paused() ? 'pause' : 'gauge', 'sm' );

	return array(
		__( 'Mail', 'mailweb' )         => array(
			array( 'icon' => 'inbox', 'name' => __( 'Inbox', 'mailweb' ), 'desc' => __( 'Read, reply, forward and write from every mailbox.', 'mailweb' ), 'status' => mailweb_pill( ( $unread + $forms ) ? 'info' : 'neutral', sprintf( /* translators: 1: unread emails, 2: unread form messages */ __( '%1$d unread, %2$d form messages', 'mailweb' ), $unread, $forms ), 'mail', 'sm' ), 'label' => __( 'Open Inbox', 'mailweb' ), 'url' => mailweb_ui_url( 'inbox' ), 'admin' => false ),
			array( 'icon' => 'users', 'name' => __( 'Mailboxes and aliases', 'mailweb' ), 'desc' => __( 'Which mailboxes can send, the default From and the aliases.', 'mailweb' ), 'status' => $st['configured'] ? mailweb_dashboard_status( (bool) $boxes, sprintf( /* translators: 1: mailboxes, 2: aliases */ __( '%1$d mailboxes, %2$d aliases', 'mailweb' ), count( $boxes ), $aliases ) ) : mailweb_dashboard_status( false, __( 'No provider', 'mailweb' ) ), 'label' => __( 'Open Settings', 'mailweb' ), 'url' => mailweb_settings_url( 'incoming', array(), 'addresses' ), 'admin' => true ),
			array( 'icon' => 'plug', 'name' => __( 'Mail provider', 'mailweb' ), 'desc' => __( 'Where MailWeb reads and files your mail.', 'mailweb' ), 'status' => $st['configured'] ? mailweb_pill( 'success', (string) $st['label'], 'plug', 'sm' ) : mailweb_pill( 'warning', __( 'Not connected', 'mailweb' ), 'unplug', 'sm' ), 'label' => __( 'Open Mail provider', 'mailweb' ), 'url' => mailweb_provider_url(), 'admin' => true ),
		),
		__( 'Sending', 'mailweb' )      => array(
			array( 'icon' => 'mail', 'name' => __( 'Site sending', 'mailweb' ), 'desc' => __( 'Send the site\'s email through one of your mailboxes.', 'mailweb' ), 'status' => mailweb_dashboard_status( '' !== (string) ( $smtp['pass'] ?? '' ), '' === (string) ( $smtp['pass'] ?? '' ) ? __( 'No password set', 'mailweb' ) : sprintf( '%s:%s', (string) ( $smtp['host'] ?? '' ), (string) ( $smtp['port'] ?? '' ) ) ), 'label' => __( 'Open Site sending', 'mailweb' ), 'url' => mailweb_settings_url( 'sending' ), 'admin' => true ),
			array( 'icon' => 'gauge', 'name' => __( 'Daily limit and queue', 'mailweb' ), 'desc' => __( 'A daily budget with priorities, retries and a pause.', 'mailweb' ), 'status' => $limit, 'label' => __( 'Open Daily limit', 'mailweb' ), 'url' => mailweb_settings_url( 'sending', array(), 'cap' ), 'admin' => true ),
			array( 'icon' => 'history', 'name' => __( 'Email Logs', 'mailweb' ), 'desc' => __( 'What the site sent, with a test email and resend.', 'mailweb' ), 'status' => mailweb_pill( 'neutral', __( 'Automatic', 'mailweb' ), 'sparkles', 'sm' ), 'label' => __( 'Open Email Logs', 'mailweb' ), 'url' => mailweb_ui_url( 'logs' ), 'admin' => false ),
		),
		__( 'Integrations', 'mailweb' ) => array(
			array( 'icon' => 'refresh', 'brand' => 'fluentcrm', 'name' => 'FluentCRM', 'desc' => __( 'Note incoming email and replies on the sender\'s contact.', 'mailweb' ), 'status' => $crm_on ? mailweb_pill( 'success', __( 'On', 'mailweb' ), 'check', 'sm' ) : mailweb_pill( 'neutral', $crm_has ? __( 'Off', 'mailweb' ) : __( 'Not installed', 'mailweb' ), 'power', 'sm' ), 'label' => __( 'Open Settings', 'mailweb' ), 'url' => mailweb_settings_url( 'incoming', array(), 'fluentcrm' ), 'admin' => true ),
			array( 'icon' => 'send', 'brand' => '' !== $other ? sanitize_title( $other ) : '', 'brand_name' => $other, 'name' => __( 'Another SMTP plugin', 'mailweb' ), 'desc' => __( 'When one sends the site\'s email, MailWeb leaves From, limits and queue to it.', 'mailweb' ), 'status' => '' !== $other ? mailweb_pill( 'info', $other, 'plug', 'sm' ) : mailweb_pill( 'neutral', __( 'None found', 'mailweb' ), 'minus', 'sm' ), 'label' => __( 'Open Site sending', 'mailweb' ), 'url' => mailweb_settings_url( 'sending' ), 'admin' => true ),
			array( 'icon' => 'link', 'name' => __( 'Incoming mail webhook', 'mailweb' ), 'desc' => rest_url( 'mailweb/v1/mail-in' ), 'status' => mailweb_pill( 'neutral', __( 'Counts refresh on arrival', 'mailweb' ), 'sparkles', 'sm' ), 'label' => __( 'Open Settings', 'mailweb' ), 'url' => mailweb_settings_url( 'incoming' ), 'admin' => true ),
		),
	);
}

/** Dashboard → Mail, Sending and Integrations: one section each, a row per area. */
function mailweb_section_dashboard_areas(): void {
	$admin = current_user_can( 'manage_options' );
	$icons = array( 0 => 'inbox', 1 => 'send', 2 => 'plug' );
	$n     = 0;
	foreach ( mailweb_dashboard_areas() as $group => $items ) {
		$list = '';
		foreach ( $items as $it ) {
			$act   = ! empty( $it['admin'] ) && ! $admin ? mailweb_pill( 'neutral', __( 'Administrators', 'mailweb' ), 'lock', 'sm' ) : mailweb_btn( $it['label'], 'arrow-right', array( 'href' => $it['url'], 'size' => 'sm' ) );
			$mark  = ! empty( $it['brand'] ) ? mailweb_brand_chip( (string) $it['brand'], (string) ( $it['brand_name'] ?? $it['name'] ) ) : mailweb_icon( $it['icon'] ); // a named brand or tool shows its logo (Settings → Logos), else its monogram
			$list .= mailweb_row( $mark, $it['name'], $it['desc'], $it['status'], $act );
		}
		echo mailweb_section( $group, $icons[ $n ] ?? 'dot', '<ul class="mailweb-rows">' . $list . '</ul>', 'mailweb-home-' . sanitize_key( $group ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		++$n;
	}
}

/**
 * The setup steps, in order, each with what the plugin knows: [ { key, title, text, done, label, url, admin } ]. Only a step
 * whose state is known is counted: the plugin keeps no record of a DNS check, so that step is a link, never "done". Pure: the
 * facts come in.
 *
 * @param array $f Facts from mailweb_dashboard_facts().
 */
function mailweb_dashboard_setup( array $f ): array {
	$steps   = array();
	$steps[] = array(
		'key'   => 'provider',
		'title' => __( 'Connect your mail provider', 'mailweb' ),
		'text'  => __( 'So the Inbox can read and file your mail.', 'mailweb' ),
		'done'  => ! empty( $f['connected'] ),
		'label' => __( 'Connect provider', 'mailweb' ),
		'url'   => function_exists( 'mailweb_provider_url' ) ? mailweb_provider_url() : '',
		'admin' => true,
	);
	$steps[] = array(
		'key'   => 'mailbox',
		'title' => __( 'Send site email through a mailbox', 'mailweb' ),
		'text'  => __( 'Save the mailbox password so password resets and notices leave from your address.', 'mailweb' ),
		'done'  => ! empty( $f['has_pass'] ) || ! empty( $f['external'] ),
		'label' => __( 'Open Site sending', 'mailweb' ),
		'url'   => function_exists( 'mailweb_settings_url' ) ? mailweb_settings_url( 'sending' ) : '',
		'admin' => true,
	);
	$steps[] = array(
		'key'   => 'test',
		'title' => __( 'Send a test email', 'mailweb' ),
		'text'  => __( 'Check that the mail server accepts a message from this site.', 'mailweb' ),
		'done'  => ! empty( $f['tested'] ),
		'label' => __( 'Open Email Logs', 'mailweb' ),
		'url'   => function_exists( 'mailweb_ui_url' ) ? mailweb_ui_url( 'logs' ) : '',
		'admin' => false,
	);
	$steps[] = array(
		'key'   => 'dns',
		'title' => __( 'Check SPF and DKIM', 'mailweb' ),
		'text'  => __( 'These DNS records help your email reach the inbox instead of Spam.', 'mailweb' ),
		'done'  => null, // not recorded: always a link
		'label' => __( 'Check records', 'mailweb' ),
		'url'   => function_exists( 'mailweb_settings_url' ) ? mailweb_settings_url( 'sending' ) : '',
		'admin' => true,
	);
	return $steps;
}

/** Overview → Setup: shown until the steps the plugin can know are done; gone after that. */
function mailweb_section_dashboard_setup(): void {
	$f     = mailweb_dashboard_facts();
	$steps = mailweb_dashboard_setup( $f );
	$known = array_filter( $steps, fn( $s ) => null !== $s['done'] );
	if ( ! array_filter( $known, fn( $s ) => ! $s['done'] ) ) {
		return; // everything the plugin can know is done
	}
	$list = '';
	foreach ( $steps as $s ) {
		$done  = true === $s['done'];
		$act   = $done ? '' : ( ! empty( $s['admin'] ) && empty( $f['can_admin'] ) ? mailweb_pill( 'neutral', __( 'Administrators', 'mailweb' ), 'lock', 'sm' ) : mailweb_btn( $s['label'], 'arrow-right', array( 'href' => $s['url'], 'size' => 'sm' ) ) );
		$state = $done ? mailweb_pill( 'success', __( 'Done', 'mailweb' ) ) : ( null === $s['done'] ? mailweb_pill( 'neutral', __( 'Not checked', 'mailweb' ) ) : mailweb_pill( 'warning', __( 'To do', 'mailweb' ) ) );
		$list .= mailweb_row( mailweb_icon( $done ? 'success' : 'circle' ), $s['title'], $s['text'], $state, $act );
	}
	$left = count( array_filter( $known, fn( $s ) => ! $s['done'] ) );
	/* translators: %d: steps left. */
	$title = $left ? sprintf( _n( 'Setup: %d step left', 'Setup: %d steps left', $left, 'mailweb' ), $left ) : __( 'Setup', 'mailweb' );
	echo mailweb_section( $title, 'checklist', '<ul class="mailweb-rows">' . $list . '</ul>', 'mailweb-home-setup' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the rows escape their parts.
}

/**
 * The last days, oldest first: [ { day (Y-m-d), label, sent, lost } ]. Pure: the stored per-day counts and "now" come in.
 *
 * @param array $sent Sent per day, Y-m-d => n.
 * @param array $lost Failed or held per day, Y-m-d => n.
 * @param int   $now  Unix time.
 * @param int   $span Days to show, today included.
 */
function mailweb_dashboard_trend( array $sent, array $lost, int $now, int $span = 7 ): array {
	$out = array();
	for ( $i = $span - 1; $i >= 0; $i-- ) {
		$day   = wp_date( 'Y-m-d', $now - $i * DAY_IN_SECONDS );
		$out[] = array(
			'day'   => $day,
			'label' => wp_date( 'D j M', $now - $i * DAY_IN_SECONDS ),
			'sent'  => (int) ( $sent[ $day ] ?? 0 ),
			'lost'  => (int) ( $lost[ $day ] ?? 0 ),
		);
	}
	return $out;
}

/** Overview → Sending, last 7 days: from the counts the hourly job keeps (no mail server is called). */
function mailweb_section_dashboard_trend(): void {
	$c = get_transient( MAILWEB_DASH );
	if ( ! is_array( $c ) || empty( $c['perDay'] ) && empty( $c['lostDay'] ) ) {
		return; // nothing recorded yet: the areas below say what to turn on
	}
	$rows = mailweb_dashboard_trend( (array) ( $c['perDay'] ?? array() ), (array) ( $c['lostDay'] ?? array() ), time() );
	$max  = max( 1, max( array_column( $rows, 'sent' ) ) );
	$body = '';
	foreach ( $rows as $r ) {
		$body .= '<tr><th scope="row">' . esc_html( $r['label'] ) . '</th><td><progress class="mailweb-bar" max="' . (int) $max . '" value="' . (int) $r['sent'] . '" aria-label="' . esc_attr( $r['label'] ) . '">' . (int) $r['sent'] . '</progress> ' . esc_html( number_format_i18n( $r['sent'] ) ) . '</td><td>' . esc_html( number_format_i18n( $r['lost'] ) ) . '</td></tr>';
	}
	$table = '<table class="widefat striped mailweb-trend"><thead><tr><th scope="col">' . esc_html__( 'Day', 'mailweb' ) . '</th><th scope="col">' . esc_html__( 'Sent', 'mailweb' ) . '</th><th scope="col">' . esc_html__( 'Failed or on hold', 'mailweb' ) . '</th></tr></thead><tbody>' . $body . '</tbody></table>';
	echo mailweb_section( __( 'Sending, last 7 days', 'mailweb' ), 'bar-chart', $table, 'mailweb-home-trend' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
}
