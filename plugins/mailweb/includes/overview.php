<?php
/**
 * Mail menu, unread badge and dashboard widget, for administrators and editors. For each mailbox:
 * the unread count of the Inbox folder (Hostinger Mail API, folder list "unreadCount") and the latest messages (sender,
 * subject, date; no bodies), each with "Open in webmail". Counts and lists are cached for 5 minutes and refreshed as
 * soon as the webhook files a new email. Nothing is read, moved, sent or deleted from here.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MAILWEB_CACHE = 5 * MINUTE_IN_SECONDS;

/**
 * One mailbox's Inbox: unread count and the newest messages, cached. null when the API cannot be reached.
 *
 * @param string $key Mailbox key (the address's local part).
 * @return array|null { unread: int, messages: list of { from, subject, date, unseen } }
 */
function mailweb_overview_box( $key ) {
	$cached = get_transient( 'mailweb_overview_' . $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	// The last good answer (3 Nov 2026: support@ showed "Not reachable" after one failed call, then answered at once):
	// a failed call is tried once more, and while the API is down the box shows the last good figures, marked stale.
	$last = get_option( 'mailweb_overview_last_' . $key );
	$last = is_array( $last ) ? $last : null;
	if ( get_transient( 'mailweb_overview_down_' . $key ) ) {
		return $last ? $last + array( 'stale' => true ) : null; // the API failed a moment ago: no new try for 5 minutes
	}
	$box     = function_exists( 'mailweb_box_id' ) ? mailweb_box_id( $key ) : '';
	$folders = '' !== $box ? mailweb_api( '/api/v1/mailboxes/' . rawurlencode( $box ) . '/folders' ) : null;
	if ( '' !== $box && ! is_array( $folders ) ) {
		$folders = mailweb_api( '/api/v1/mailboxes/' . rawurlencode( $box ) . '/folders' ); // once more: one-off failures happen
	}
	if ( ! is_array( $folders ) ) {
		set_transient( 'mailweb_overview_down_' . $key, 1, MAILWEB_CACHE );
		return $last ? $last + array( 'stale' => true ) : null;
	}
	$counts = mailweb_folder_counts( $folders ); // Inbox unread, Trash and Spam totals from the same folder list: no extra call.
	$unread = $counts['unread'];
	$list = mailweb_api( '/api/v1/mailboxes/' . rawurlencode( $box ) . '/folders/INBOX/messages?perPage=10&sort=-date&page=1' );
	$msgs = array();
	foreach ( is_array( $list ) ? $list : array() as $m ) {
		$from = $m['from'] ?? '';
		if ( is_array( $from ) && ! isset( $from['address'] ) && isset( $from[0] ) ) {
			$from = $from[0];
		}
		$name   = is_array( $from ) ? trim( (string) ( $from['name'] ?? '' ) ) : trim( preg_replace( '/<[^>]*>/', '', (string) $from ) );
		$addr   = is_array( $from ) ? (string) ( $from['address'] ?? '' ) : implode( '', mailweb_addresses( $from ) );
		$msgs[] = array(
			'from'    => '' !== $name ? $name . ( $addr ? ' <' . $addr . '>' : '' ) : $addr,
			'name'    => '' !== $name ? $name : $addr,
			'subject' => trim( wp_strip_all_tags( (string) ( $m['subject'] ?? '' ) ) ),
			'date'    => (string) ( $m['date'] ?? '' ),
			'unseen'  => ! empty( $m['unseen'] ),
		);
	}
	$out = array( 'unread' => $unread, 'trash' => $counts['trash'], 'spam' => $counts['spam'], 'messages' => $msgs );
	set_transient( 'mailweb_overview_' . $key, $out, MAILWEB_CACHE );
	update_option( 'mailweb_overview_last_' . $key, $out + array( 'at' => time() ), false );
	return $out;
}

/** Unread emails across our mailboxes (cached). */
function mailweb_overview_unread() {
	$n = 0;
	foreach ( array_keys( mailweb_all_boxes() ) as $key ) {
		$n += (int) ( mailweb_overview_box( $key )['unread'] ?? 0 );
	}
	return $n;
}

/** Forget the cached counts and lists (a new email arrived). */
function mailweb_overview_flush() {
	foreach ( array_keys( mailweb_all_boxes() ) as $key ) {
		delete_transient( 'mailweb_overview_' . $key );
		delete_transient( 'mailweb_overview_down_' . $key );
	}
}

/** A message date as "j M Y" (the site's one date format) with the calendar icon. */
function mailweb_overview_date( $date ) {
	$t = $date ? strtotime( $date ) : false;
	return $t ? '<span class="dashicons dashicons-calendar-alt mailweb-icon-sm" aria-hidden="true"></span> ' . esc_html( wp_date( 'j M Y', $t ) ) : '–';
}

/**
 * Per mailbox: heading with the unread count and a table of the newest $max messages. The Mail page shows the full
 * sender and a webmail link on each row; the narrow dashboard widget shows the sender's name and one link per mailbox.
 *
 * @param int  $max     Messages per mailbox.
 * @param bool $compact Dashboard widget layout.
 */
function mailweb_overview_render( $max, $compact = false ) {
	if ( $compact ) {
		mailweb_overview_widget( $max );
		return;
	}
	$link = '<a href="' . esc_url( admin_url( 'admin.php?page=mailweb' ) ) . '">' . esc_html__( 'Open Mail', 'mailweb' ) . '</a>';
	foreach ( mailweb_all_boxes() as $key => $addr ) {
		$box   = mailweb_overview_box( $key );
		$alias = mailweb_aliases_of( $addr );
		$n      = (int) ( $box['unread'] ?? 0 );
		/* translators: %d: number of unread messages. */
		$unread = sprintf( _n( '%d unread', '%d unread', $n, 'mailweb' ), $n );
		/* translators: %s: comma-separated list of the mailbox's alias addresses. */
		$also = $alias ? ' ' . sprintf( __( '(also %s)', 'mailweb' ), implode( ', ', $alias ) ) : '';
		if ( $box && ! empty( $box['stale'] ) ) {
			/* translators: %s: time of the last good answer. */
			$unread .= ' ' . sprintf( __( '(the mail server is not answering; shown from %s)', 'mailweb' ), wp_date( 'g:i a', (int) ( $box['at'] ?? 0 ) ) );
		}
		echo '<h3>' . ( function_exists( 'mailweb_profile_picture' ) ? wp_kses_post( mailweb_profile_picture( $addr, 24 ) ) : '' ) . esc_html( $addr . $also ) . ' — ' . ( $box ? esc_html( $unread ) : esc_html__( 'not available', 'mailweb' ) ) . '</h3>';
		if ( ! $box ) {
			echo '<p>' . esc_html__( 'The mail server could not be reached for this mailbox (check the provider settings and credentials).', 'mailweb' ) . ' ' . $link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
			continue;
		}
		$msgs = array_slice( $box['messages'], 0, $max );
		if ( ! $msgs ) {
			echo '<p>' . esc_html__( 'No messages in the Inbox.', 'mailweb' ) . '</p>';
			continue;
		}
		$cols = array( 'from' => esc_html__( 'From', 'mailweb' ), 'subject' => esc_html__( 'Subject', 'mailweb' ), 'date' => esc_html__( 'Date', 'mailweb' ) );
		if ( ! $compact ) {
			$cols['webmail'] = '<span class="screen-reader-text">' . esc_html__( 'Webmail', 'mailweb' ) . '</span>';
		}
		$rows = array();
		foreach ( $msgs as $m ) {
			$b      = $m['unseen'] ? array( '<strong>', '</strong>' ) : array( '', '' );
			$from   = $compact ? (string) ( $m['name'] ?? $m['from'] ) : $m['from'];
			$rows[] = array(
				'from'    => $b[0] . esc_html( $from ) . $b[1],
				'subject' => $b[0] . esc_html( '' !== $m['subject'] ? $m['subject'] : __( '(no subject)', 'mailweb' ) ) . $b[1] . ( $m['unseen'] ? ' <span class="screen-reader-text">' . esc_html__( '(unread)', 'mailweb' ) . '</span>' : '' ),
				'date'    => mailweb_overview_date( $m['date'] ),
				'webmail' => $link,
			);
		}
		mailweb_simple_table( 'mail-' . sanitize_key( $key ), $cols, $rows, array( 'fixed' => true ) ); // fixed: long addresses wrap in the narrow dashboard box
		if ( $compact ) {
			echo '<p>' . $link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
		}
	}
}

/**
 * What the dashboard widget shows per mailbox, from stored figures only (owner, 28 Nov 2026: no mail-server call while
 * the Dashboard loads). The hourly job mailweb_dashboard_build keeps them in the transient mailweb_dashboard; before its
 * first run the last good answer kept by mailweb_overview_box() is used. When the stored counts are missing or older
 * than 15 minutes, a count is asked for in the background (a scheduled event), never made here.
 *
 * @return array key => { address, ok (bool|null), unread, trash, spam, stale, staleAt }
 */
function mailweb_widget_boxes(): array {
	$c      = get_transient( MAILWEB_DASH );
	$stored = is_array( $c ) ? (array) ( $c['boxes'] ?? array() ) : array();
	if ( ! is_array( $c ) || time() - (int) ( $c['at'] ?? 0 ) > MAILWEB_DASH_FRESH ) {
		mailweb_dashboard_request();
	}
	$out = array();
	foreach ( mailweb_all_boxes() as $key => $addr ) {
		$row = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : null;
		if ( ! $row ) {
			$last = get_option( 'mailweb_overview_last_' . $key );
			$row  = is_array( $last ) ? array(
				'ok'      => true,
				'unread'  => $last['unread'] ?? null,
				'trash'   => $last['trash'] ?? null,
				'spam'    => $last['spam'] ?? null,
				'stale'   => true,
				'staleAt' => (int) ( $last['at'] ?? 0 ),
			) : array( 'ok' => null );
		}
		$out[ $key ] = $row + array( 'address' => $addr );
	}
	return $out;
}

/**
 * The dashboard widget (owner, 28 Nov 2026: simple KPI cards): one row of combined cards (Mailboxes, Unread, Trash, Spam,
 * Status) for all mailboxes, a compact line per mailbox when there are several, then one link to the inbox. The newest messages are not listed here (the Inbox shows them).
 *
 * @param int $max Unused; kept so the caller's signature stays.
 */
function mailweb_overview_widget( $max = 0 ) {
	unset( $max );
	$inbox = admin_url( 'admin.php?page=mailweb' );
	$boxes = mailweb_widget_boxes();
	if ( ! $boxes ) {
		echo '<p>' . esc_html__( 'No mailboxes yet.', 'mailweb' ) . '</p>';
	}
	if ( $boxes ) {
		echo mailweb_dash_cards( mailweb_dash_total_cards( $boxes ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- the cards escape their parts.
		echo mailweb_dash_box_lines( $boxes ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the builder.
	}
	echo '<p class="mailweb-dash-actions"><a class="button" href="' . esc_url( $inbox ) . '">' . esc_html__( 'Open Mail', 'mailweb' ) . '</a></p>';
}

// Plugins → MailWeb with the unread badge (hidden at 0), opening the inbox (owner, 11 Nov 2026: "all plugins" under
// Plugins); Overview and Settings are its tabs (mailweb_screen_tabs()).
add_action(
	'admin_menu',
	function () {
		if ( ! current_user_can( MAILWEB_CAP ) ) {
			return;
		}
		$n     = mailweb_overview_unread() + ( function_exists( 'mailweb_forms_unread' ) ? mailweb_forms_unread() : 0 );
		$badge = $n ? ' <span class="awaiting-mod count-' . (int) $n . '"><span class="pending-count">' . (int) $n . '</span></span>' : '';
		// The Wugweb block (owner, 12 Nov 2026): Kits, DirectoryWeb, SourceWeb, RankWeb, InsightWeb, MailWeb, PlanWeb at 58.1-58.7,
		// after one separator (58.05), before WordPress's second separator (59).
		// The icon is the plugin's one-colour SVG as a data URI, which WordPress paints in the admin colour scheme.
		$icon = dirname( __DIR__ ) . '/assets/menu-icon.svg';
		$icon = is_readable( $icon ) ? 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $icon ) ) : 'dashicons-email'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own small SVG file.
		add_menu_page( __( 'MailWeb', 'mailweb' ), __( 'MailWeb', 'mailweb' ) . $badge, MAILWEB_CAP, 'mailweb', 'mailweb_inbox_page', $icon, '58.6' ); // the inbox (inbox.php); screens toplevel_page_mailweb, mailweb_page_…
		$GLOBALS['admin_page_hooks'][ 'mailweb' ] = 'mailweb'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screens' hook prefix (mailweb_page_…), whatever the title.
		if ( ! isset( $GLOBALS['menu']['58.05'] ) ) {
			$GLOBALS['menu']['58.05'] = array( '', 'read', 'separator-wugweb', '', 'wp-menu-separator', 'separator-wugweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one separator above the block, as core adds its own.
		}
		add_submenu_page( 'mailweb', __( 'MailWeb', 'mailweb' ), __( 'Inbox', 'mailweb' ), MAILWEB_CAP, 'mailweb', 'mailweb_inbox_page' );
		add_submenu_page( 'mailweb', __( 'MailWeb overview', 'mailweb' ), __( 'Dashboard', 'mailweb' ), MAILWEB_CAP, 'mailweb-overview', 'mailweb_home_page' ); // home.php
		add_submenu_page( 'mailweb', __( 'MailWeb settings', 'mailweb' ), __( 'Settings', 'mailweb' ), 'manage_options', 'mailweb-settings', 'mailweb_settings_page' ); // settings-tab.php
	}
);

// Dashboard widget "Mail": one row of combined cards, from stored counts.
add_action(
	'wp_dashboard_setup',
	function () {
		if ( current_user_can( MAILWEB_CAP ) ) {
			wp_add_dashboard_widget( 'mailweb_widget', __( 'MailWeb', 'mailweb' ), 'mailweb_overview_widget' );
		}
	}
);

// FluentCRM's dashboard: no "Set Up FluentSMTP" card; MailWeb sends the site's email.
add_filter( 'fluent_crm/fluentmail_suggest', '__return_true' );

/** MailWeb's screens as tabs under a screen's heading (Inbox, Dashboard, Settings; those the user may open). */
function mailweb_screen_tabs() {
	echo '<nav class="nav-tab-wrapper mailweb-native-nav" aria-label="' . esc_attr__( 'MailWeb screens', 'mailweb' ) . '">';
	foreach ( mailweb_ui_tabs( '' ) as $t ) {
		echo '<a class="nav-tab" href="' . esc_url( $t['url'] ) . '">' . esc_html( $t['label'] ) . '</a>';
	}
	echo '</nav>';
}
