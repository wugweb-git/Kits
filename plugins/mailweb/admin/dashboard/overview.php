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

/**
 * The Dashboard widget. Kept under its old name: it draws the compact widget, which reads stored figures only (no mail-server call).
 *
 * @param int  $max     Unused.
 * @param bool $compact Unused.
 */
function mailweb_overview_render( $max, $compact = false ) {
	unset( $compact );
	mailweb_overview_widget( $max );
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
 * Status) for all mailboxes, a compact line per mailbox when there are several, then one button to the inbox. The newest messages are not listed here (the Inbox shows them).
 *
 * @param int $max Unused; kept so the caller's signature stays.
 */
function mailweb_overview_widget( $max = 0 ) {
	unset( $max );
	$boxes = mailweb_widget_boxes();
	if ( $boxes ) {
		echo mailweb_dash_cards( mailweb_dash_total_cards( $boxes ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- the cards escape their parts.
		echo mailweb_dash_box_lines( $boxes ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the builder.
	} else {
		$st = function_exists( 'mailweb_provider_state' ) ? mailweb_provider_state() : array( 'configured' => false, 'message' => '' );
		echo $st['configured'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			? mailweb_state( 'empty', __( 'No mailboxes yet', 'mailweb' ), __( 'The provider reported no mailbox.', 'mailweb' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			: mailweb_state( 'disconnected', __( 'Not connected', 'mailweb' ), (string) $st['message'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '<p class="mailweb-dash-actions">' . mailweb_btn( __( 'Open MailWeb', 'mailweb' ), 'arrow-right', array( 'href' => admin_url( 'admin.php?page=mailweb' ), 'variant' => 'primary', 'size' => 'sm' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

// Plugins → MailWeb with the unread badge (hidden at 0), opening the inbox (owner, 11 Nov 2026: "all plugins" under
// Plugins); Dashboard, Settings and Email Logs are its tabs (mailweb_ui_tabs()).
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
		$icon = dirname( __DIR__, 2 ) . '/assets/menu-icon.svg';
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

// MailWeb → Skills (admin/pages/skills-page.php), after Email Logs (includes/integrations/fluentsmtp.php, priority 30).
add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'mailweb', __( 'MailWeb skills', 'mailweb' ), __( 'Skills', 'mailweb' ), MAILWEB_CAP, 'mailweb-skills', 'mailweb_skills_page' );
	},
	31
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
