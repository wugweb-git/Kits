<?php
/**
 * Dashboard stat cards, the plugin's own (owner, 28 Nov 2026: every plugin stands alone). Plain HTML, no script, no chart library, and no call into any other plugin. The look is the
 * shared admin layer's (tokens and status colours, assets/admin.css on MailWeb's screens, assets/dashboard.css on the WordPress
 * Dashboard); a state is said in words and an icon, never by colour alone. Class names carry the plugin's prefix so nothing
 * clashes with another plugin's cards on the same screen.
 *
 * Each card: label, value (already formatted), and optionally sub (one small line), and
 * tone ('warn' or 'error'; 'tone_text' replaces the words shown with it, '' shows the icon only).
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stat cards.
 *
 * @param array $cards Cards.
 * @return string HTML.
 */
function mailweb_dash_cards( array $cards ): string {
	$out = '<ul class="mailweb-dash-cards">';
	foreach ( $cards as $c ) {
		$tone = in_array( $c['tone'] ?? '', array( 'warn', 'error' ), true ) ? (string) $c['tone'] : '';
		$icon = (string) ( $c['icon'] ?? '' );
		$out .= '<li class="mailweb-dash-card' . ( '' !== $tone ? ' mailweb-dash-card--' . $tone : '' ) . '"><span class="mailweb-dash-label">' . ( '' !== $icon ? mailweb_icon( $icon ) : '' ) . '<span>' . esc_html( (string) ( $c['label'] ?? '' ) ) . '</span></span>';
		$out .= '<span class="mailweb-dash-value">' . esc_html( (string) ( $c['value'] ?? '' ) ) . '</span>';
		if ( ! empty( $c['sub'] ) ) {
			$out .= '<span class="mailweb-dash-sub">' . esc_html( (string) $c['sub'] ) . '</span>';
		}
		if ( '' !== $tone ) {
			$words = 'error' === $tone ? __( 'Not working', 'mailweb' ) : __( 'Needs attention', 'mailweb' );
			$text  = array_key_exists( 'tone_text', $c ) ? (string) $c['tone_text'] : $words;
			$state = 'error' === $tone ? 'error' : 'warning';
			$out  .= '<span class="mailweb-status mailweb-status--' . $state . ' mailweb-status--sm">' . mailweb_icon( $state ) . ( '' !== $text ? ' ' . esc_html( $text ) : '<span class="screen-reader-text">' . esc_html( $words ) . '</span>' ) . '</span>';
		}
		$out .= '</li>';
	}
	return $out . '</ul>';
}

/**
 * Inbox, Trash and Spam figures out of the folder list the mail server already gave (no extra call). Trash and Spam are
 * the folders' message counts; null when the server's list has no such folder.
 *
 * @param array $folders The folder rows (path, specialUse, unreadCount, messageCount).
 * @return array { unread: int, trash: int|null, spam: int|null }
 */
function mailweb_folder_counts( array $folders ): array {
	$out = array(
		'unread' => 0,
		'trash'  => null,
		'spam'   => null,
	);
	foreach ( $folders as $f ) {
		if ( ! is_array( $f ) ) {
			continue;
		}
		$path = (string) ( $f['path'] ?? '' );
		$use  = strtolower( (string) ( $f['specialUse'] ?? '' ) );
		if ( 'INBOX' === $path ) {
			$out['unread'] = (int) ( $f['unreadCount'] ?? 0 );
		} elseif ( 'INBOX.Trash' === $path || '\\trash' === $use ) {
			$out['trash'] = (int) ( $f['messageCount'] ?? 0 );
		} elseif ( 'INBOX.Junk' === $path || '\\junk' === $use ) {
			$out['spam'] = (int) ( $f['messageCount'] ?? 0 );
		}
	}
	return $out;
}

/**
 * Whether a stored mailbox row has a usable figure for a metric (unread, trash, spam). A mailbox never counted, or
 * with no figure for it, contributes nothing to that total.
 *
 * @param array  $box    Stored row.
 * @param string $metric unread, trash or spam.
 */
function mailweb_dash_known( array $box, string $metric ): bool {
	return null !== ( $box['ok'] ?? null ) && isset( $box[ $metric ] ) && '' !== $box[ $metric ];
}

/**
 * The combined row, as Apple Mail's "All Inboxes": Mailboxes, Unread (all inboxes), Trash and Spam (all mailboxes) and
 * Status. A mailbox with unknown figures adds nothing to a total, and that total is marked "Partial". Formatting only;
 * the figures come from the stored counts.
 *
 * @param array $boxes key => { address, ok: bool|null (null: not counted yet), unread, trash, spam (int|null), stale: bool, staleAt: int }
 * @return array Cards for mailweb_dash_cards().
 */
function mailweb_dash_total_cards( array $boxes ): array {
	$n       = count( $boxes );
	$num     = fn( $v ) => number_format_i18n( (int) $v );
	$partial = __( 'Partial: some mailboxes are not counted', 'mailweb' );
	$cards   = array(
		array(
			'label' => __( 'Mailboxes', 'mailweb' ),
			'value' => $num( $n ),
			'icon'  => 'inbox',
		),
	);
	$icons = array( 'unread' => 'mail', 'trash' => 'trash', 'spam' => 'ban' );
	foreach ( array(
		'unread' => __( 'Unread', 'mailweb' ),
		'trash'  => __( 'Trash', 'mailweb' ),
		'spam'   => __( 'Spam', 'mailweb' ),
	) as $metric => $label ) {
		$sum   = 0;
		$known = 0;
		foreach ( $boxes as $b ) {
			if ( mailweb_dash_known( (array) $b, $metric ) ) {
				$sum += (int) $b[ $metric ];
				++$known;
			}
		}
		$card = array(
			'label' => $label,
			'value' => $known ? $num( $sum ) : '–',
			'icon'  => $icons[ $metric ],
		);
		if ( $known && $known < $n ) {
			$card['sub'] = $partial;
		}
		$cards[] = $card;
	}
	$down   = array(); // not answering, no figures at all.
	$stale  = array(); // not answering, last good figures kept.
	$wait   = 0;
	foreach ( $boxes as $b ) {
		$ok = $b['ok'] ?? null;
		if ( null === $ok ) {
			++$wait;
		} elseif ( false === $ok ) {
			$down[] = (string) ( $b['address'] ?? '' );
		} elseif ( ! empty( $b['stale'] ) ) {
			$stale[] = (string) ( $b['address'] ?? '' );
		}
	}
	$bad = array_merge( $down, $stale ); // the worst case first: nothing to show beats old figures.
	if ( $bad ) {
		$status = array(
			'label' => __( 'Status', 'mailweb' ),
			/* translators: %d: number of mailboxes the mail server is not answering for. */
			'value' => sprintf( __( '%d not answering', 'mailweb' ), count( $bad ) ),
			'sub'   => $bad[0],
			'tone'  => 'error',
			'icon'  => 'activity',
		);
	} elseif ( $wait ) {
		$status = array(
			'label' => __( 'Status', 'mailweb' ),
			'value' => __( 'Checking…', 'mailweb' ),
			'sub'   => __( 'The first count runs in the background', 'mailweb' ),
			'icon'  => 'activity',
		);
	} else {
		$status = array(
			'label' => __( 'Status', 'mailweb' ),
			'value' => $n ? __( 'OK', 'mailweb' ) : '–',
			'icon'  => 'activity',
		);
	}
	$cards[] = $status;
	return $cards;
}

/**
 * One compact line per mailbox (address, unread, a status dot with its words), only when there is more than one mailbox.
 *
 * @param array $boxes As mailweb_dash_total_cards().
 * @return string HTML, '' for none or one mailbox.
 */
function mailweb_dash_box_lines( array $boxes ): string {
	if ( count( $boxes ) < 2 ) {
		return '';
	}
	$out = '<ul class="mailweb-dash-lines">';
	foreach ( $boxes as $b ) {
		$ok    = $b['ok'] ?? null;
		$state = null === $ok ? 'wait' : ( false === $ok || ! empty( $b['stale'] ) ? 'bad' : 'good' );
		$words = array(
			'wait' => __( 'Checking', 'mailweb' ),
			'bad'  => __( 'Not answering', 'mailweb' ),
			'good' => __( 'OK', 'mailweb' ),
		)[ $state ];
		$icon  = array( 'wait' => 'clock', 'bad' => 'error', 'good' => 'success' )[ $state ];
		$out  .= '<li><span class="mailweb-dash-dot mailweb-dash-dot--' . $state . '">' . mailweb_icon( $icon ) . '<span class="screen-reader-text">' . esc_html( $words ) . ': </span></span>'
			. '<span class="mailweb-dash-addr">' . esc_html( (string) ( $b['address'] ?? '' ) ) . '</span>'
			. '<span class="mailweb-dash-n">' . esc_html( mailweb_dash_known( (array) $b, 'unread' ) ? number_format_i18n( (int) $b['unread'] ) : '–' ) . ' ' . esc_html__( 'unread', 'mailweb' ) . '</span></li>';
	}
	return $out . '</ul>';
}

// The shared layer's tokens and components for the widget, on the WordPress Dashboard only (assets/dashboard.css is the same layer
// as assets/admin.css, scoped to the widget's box).
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'index.php' !== $hook || ! current_user_can( MAILWEB_CAP ) ) {
			return;
		}
		wp_enqueue_style( 'mailweb-dashboard', plugins_url( 'assets/dashboard.css', MAILWEB_FILE ), array(), MAILWEB_VERSION . '-ui3' );
	}
);
