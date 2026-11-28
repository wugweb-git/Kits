<?php
/**
 * Dashboard stat cards, the plugin's own (owner, 28 Nov 2026: every plugin stands alone and looks the same with or
 * without Kits Core). Plain HTML, no script, no chart library, and no call into any other plugin. Same look as the
 * Kits cards (black, white and greys; red only for a fault); a state is said in words and an icon, never by colour alone.
 * Class names carry the plugin's prefix so nothing clashes when Kits Core's cards are on the same screen.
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
		$out .= '<li class="mailweb-dash-card' . ( '' !== $tone ? ' mailweb-dash-card--' . $tone : '' ) . '"><span class="mailweb-dash-label">' . esc_html( (string) ( $c['label'] ?? '' ) ) . '</span>';
		$val  = esc_html( (string) ( $c['value'] ?? '' ) );
		$out .= '<span class="mailweb-dash-value">' . $val . '</span>';
		if ( ! empty( $c['sub'] ) ) {
			$out .= '<span class="mailweb-dash-sub">' . esc_html( (string) $c['sub'] ) . '</span>';
		}
		if ( '' !== $tone ) {
			$text = array_key_exists( 'tone_text', $c ) ? (string) $c['tone_text'] : ( 'error' === $tone ? __( 'Not working', 'mailweb' ) : __( 'Needs attention', 'mailweb' ) );
			$out .= '<span class="mailweb-dash-tone mailweb-dash-tone--' . esc_attr( $tone ) . '"><span class="dashicons dashicons-' . ( 'error' === $tone ? 'dismiss' : 'warning' ) . '" aria-hidden="true"></span>' . ( '' !== $text ? ' ' . esc_html( $text ) : '<span class="screen-reader-text">' . esc_html( 'error' === $tone ? __( 'Not working', 'mailweb' ) : __( 'Needs attention', 'mailweb' ) ) . '</span>' ) . '</span>';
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
		),
	);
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
		/* translators: %d: number of mailboxes the mail server is not answering for. */
		$status = array(
			'label' => __( 'Status', 'mailweb' ),
			'value' => sprintf( __( '%d not answering', 'mailweb' ), count( $bad ) ),
			'sub'   => $bad[0],
			'tone'  => 'error',
			'tone_text' => '',
		);
	} elseif ( $wait ) {
		$status = array(
			'label' => __( 'Status', 'mailweb' ),
			'value' => __( 'Checking…', 'mailweb' ),
			'sub'   => __( 'The first count runs in the background', 'mailweb' ),
		);
	} else {
		$status = array(
			'label' => __( 'Status', 'mailweb' ),
			'value' => $n ? __( 'OK', 'mailweb' ) : '–',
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
		$out  .= '<li><span class="mailweb-dash-dot mailweb-dash-dot--' . $state . '" aria-hidden="true">●</span><span class="screen-reader-text">' . esc_html( $words ) . ': </span>'
			. '<span class="mailweb-dash-addr">' . esc_html( (string) ( $b['address'] ?? '' ) ) . '</span>'
			. '<span class="mailweb-dash-n">' . esc_html( mailweb_dash_known( (array) $b, 'unread' ) ? number_format_i18n( (int) $b['unread'] ) : '–' ) . ' ' . esc_html__( 'unread', 'mailweb' ) . '</span></li>';
	}
	return $out . '</ul>';
}

/** The card rules, one string. */
function mailweb_dash_css(): string {
	return implode(
		"\n",
		array(
			'#mailweb_widget' . ',.mailweb-dash-cards,.mailweb-dash-lines' . '{--mailweb-line:color-mix(in srgb,currentColor 16%,transparent);--mailweb-card:color-mix(in srgb,currentColor 5%,transparent);--mailweb-mute:color-mix(in srgb,currentColor 68%,transparent);--mailweb-err:color-mix(in srgb,#d63638 60%,currentColor)}',
			'.mailweb-dash-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,11em),1fr));gap:10px;margin:0 0 14px;padding:0;list-style:none}',
			'.mailweb-dash-card{min-width:0;margin:0;padding:12px 12px 10px;border:1px solid var(--mailweb-line);border-radius:12px;background:var(--mailweb-card);display:flex;flex-direction:column;gap:4px}',
			'.mailweb-dash-label{color:var(--mailweb-mute);font-size:12px;font-weight:500;letter-spacing:.02em;overflow-wrap:anywhere}',
			'.mailweb-dash-value{color:currentColor;font-size:clamp(18px,5.5vw,26px);font-weight:700;line-height:1.1;letter-spacing:-.02em;font-variant-numeric:tabular-nums;white-space:nowrap;overflow-wrap:normal;max-width:100%}',
			'.mailweb-dash-card--error .mailweb-dash-value{color:var(--mailweb-err);font-size:18px}',
			'.mailweb-dash-sub{color:var(--mailweb-mute);font-size:12px}',
			'.mailweb-dash-tone{font-size:12px;font-weight:600}',
			'.mailweb-dash-tone .dashicons{font-size:14px;width:14px;height:14px;vertical-align:text-bottom}',
			'.mailweb-dash-tone--warn{color:currentColor}',
			'.mailweb-dash-tone--error{color:var(--mailweb-err)}',
			'.mailweb-dash-lines{margin:0 0 10px;padding:0;list-style:none}',
			'.mailweb-dash-lines li{display:flex;gap:6px;align-items:baseline;margin:0;padding:5px 0;border-top:1px solid var(--mailweb-line);font-size:13px}',
			'.mailweb-dash-addr{flex:1;min-width:0;overflow-wrap:anywhere;color:currentColor}',
			'.mailweb-dash-n{color:var(--mailweb-mute);white-space:nowrap}',
			'.mailweb-dash-dot{font-size:10px}',
			'.mailweb-dash-dot--good{color:currentColor}',
			'.mailweb-dash-dot--bad{color:var(--mailweb-err)}',
			'.mailweb-dash-dot--wait{color:var(--mailweb-mute)}',
			'.mailweb-dash-actions{margin:14px 0 0}',
			'.mailweb-dash-box{margin:0 0 6px;font-size:13px;font-weight:600;color:currentColor;overflow-wrap:anywhere}',
		)
	);
}

// The styles, once, on the Dashboard only.
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'index.php' !== $hook ) {
			return;
		}
		wp_register_style( 'mailweb-dash-cards', false, array(), MAILWEB_VERSION ); // No file: the rules above only.
		wp_enqueue_style( 'mailweb-dash-cards' );
		wp_add_inline_style( 'mailweb-dash-cards', mailweb_dash_css() );
	}
);
