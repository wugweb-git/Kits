<?php
/**
 * Google Alerts → Links (3 Nov 2026): the owner creates alerts (Google Alerts → Deliver to: RSS feed) and pastes each feed
 * address on InsightWeb → Settings → Connections: three key feeds, and more added there (20 feeds in all). Daily at 08:10 site time each feed is read and every item is a Links row of type
 * "Mention": the page that mentions us (Google's redirect removed), its title as the anchor, source "Google Alerts",
 * linked page = our home page (a mention, not necessarily a link). The owner's type and hidden flag are never changed.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_ALERTS_CRON = 'insightweb_alerts';
const INSIGHTWEB_SI_ALERTS_KEYS = array( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_2', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_3' );
/** The feeds added on Settings → Connections: one option holding a list of addresses. They carry a feed token, so uninstall deletes them with the keys. */
const INSIGHTWEB_ALERTS_FEEDS_OPTION = 'insightweb_alerts_feeds';
/** Feeds read in all, the key feeds included. Each feed is one request in the daily run, so the list is capped. */
const INSIGHTWEB_ALERTS_FEEDS_MAX = 20;
/** Feeds that can be added on Settings → Connections: the cap less the three key feeds. */
const INSIGHTWEB_ALERTS_FEEDS_ADDED_MAX = INSIGHTWEB_ALERTS_FEEDS_MAX - 3;

/**
 * A Google Alerts feed address: the rule the daily run uses, and today's message when an address breaks it.
 *
 * @param string $value Feed address.
 * @return true|WP_Error
 */
function insightweb_si_alerts_feed_check( string $value ) {
	if ( preg_match( '#^https://www\.google\.[a-z.]+/alerts/feeds/#', trim( $value ) ) ) {
		return true;
	}
	return new WP_Error( 'insightweb_key_test', __( 'This is not a Google Alerts feed address. It starts https://www.google.com/alerts/feeds/', 'insightweb' ) );
}

/** The feeds added on Settings → Connections. The option holds a list; anything else stored is read as no feeds. */
function insightweb_alerts_feeds_stored(): array {
	$list = get_option( INSIGHTWEB_ALERTS_FEEDS_OPTION, array() );
	return is_array( $list ) ? array_values( array_filter( $list, 'is_string' ) ) : array();
}

/** The feed addresses that are set and look like Google Alerts feeds: the key feeds, then the added ones, each once, at most the cap. */
function insightweb_si_alerts_feeds(): array {
	$out = array();
	if ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'alerts' ) ) {
		return $out; // disconnected on Settings → Connections
	}
	$candidates = array();
	foreach ( INSIGHTWEB_SI_ALERTS_KEYS as $name ) {
		$candidates[] = insightweb_si_key( $name );
	}
	foreach ( insightweb_alerts_feeds_stored() as $url ) {
		$candidates[] = $url;
	}
	foreach ( $candidates as $url ) {
		$url = trim( (string) $url );
		if ( '' !== $url && true === insightweb_si_alerts_feed_check( $url ) && ! in_array( $url, $out, true ) ) {
			$out[] = $url;
		}
	}
	return array_slice( $out, 0, INSIGHTWEB_ALERTS_FEEDS_MAX );
}

/**
 * The rows of the Connections card, checked before anything is stored. A blank row is ignored. An address must be a Google
 * Alerts feed (insightweb_si_alerts_feed_check). An address already read (a key feed, or an earlier row) is dropped as a
 * duplicate. No more than INSIGHTWEB_ALERTS_FEEDS_ADDED_MAX are kept; a row past that sets 'over'.
 *
 * @param array $rows  The rows in order, as typed.
 * @param array $fixed The addresses the key feeds read.
 * @return array{list: string[], errors: array<int, string>, duplicates: int, over: bool}
 */
function insightweb_alerts_feeds_check_rows( array $rows, array $fixed ): array {
	$out   = array(
		'list'       => array(),
		'errors'     => array(),
		'duplicates' => 0,
		'over'       => false,
	);
	$fixed = array_map( 'trim', array_map( 'strval', $fixed ) );
	foreach ( array_values( $rows ) as $i => $raw ) {
		$url = trim( (string) $raw );
		if ( '' === $url ) {
			continue;
		}
		$ok = insightweb_si_alerts_feed_check( $url );
		if ( is_wp_error( $ok ) ) {
			$out['errors'][ $i ] = $ok->get_error_message();
			continue;
		}
		if ( in_array( $url, $fixed, true ) || in_array( $url, $out['list'], true ) ) {
			++$out['duplicates'];
			continue;
		}
		if ( count( $out['list'] ) >= INSIGHTWEB_ALERTS_FEEDS_ADDED_MAX ) {
			$out['over'] = true;
			continue;
		}
		$out['list'][] = $url;
	}
	return $out;
}

add_filter(
	'insightweb_si_sources',
	function ( $s ) {
		if ( insightweb_si_alerts_feeds() ) {
			$s['alerts'] = array(
				'label' => __( 'Google Alerts (mentions)', 'insightweb' ),
				'every' => DAY_IN_SECONDS,
			);
		}
		return $s;
	}
);
add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_SI_ALERTS_CRON ) ) );
add_filter(
	'insightweb_si_link_types',
	fn( $t ) => (array) $t + array( 'mention' => __( 'Mention', 'insightweb' ) )
);

add_action(
	'init',
	function () {
		if ( ! get_option( 'insightweb_off' ) && ! wp_next_scheduled( INSIGHTWEB_SI_ALERTS_CRON ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'tomorrow 08:10', wp_timezone() ) )->getTimestamp(), 'daily', INSIGHTWEB_SI_ALERTS_CRON );
		}
	}
);

/**
 * The page behind a Google Alerts link (https://www.google.com/url?…&url=REAL&…), or the link itself.
 *
 * @param string $link Link from the feed.
 */
function insightweb_si_alerts_target( string $link ): string {
	$q = array();
	wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $q );
	return ! empty( $q['url'] ) && false !== strpos( (string) wp_parse_url( $link, PHP_URL_HOST ), 'google.' ) ? (string) $q['url'] : $link;
}

/**
 * Read the feeds and add their items to Links.
 *
 * @param bool $dry Read, do not write.
 */
function insightweb_si_alerts_run( bool $dry = false ): array {
	return insightweb_si_run_guard( 'alerts', 'insightweb_si_alerts_run_unguarded', $dry );
}

/**
 * The run itself; insightweb_si_alerts_run() calls it so a PHP error closes the run.
 *
 * @param bool $dry See above.
 */
function insightweb_si_alerts_run_unguarded( bool $dry = false ): array {
	$feeds = insightweb_si_alerts_feeds();
	if ( ! $feeds || get_option( 'insightweb_off' ) || ! insightweb_si_ready() ) {
		return array( 'off' => true );
	}
	if ( ! $dry ) {
		insightweb_si_run_start( 'alerts' );
	}
	require_once ABSPATH . WPINC . '/feed.php';
	$rep  = array(
		'rows'     => 0,
		'added'    => 0,
		'failed'   => 0, // Links read that could not be saved (audit A20).
		'warnings' => array(),
	);
	$home = wp_parse_url( home_url(), PHP_URL_HOST );
	foreach ( $feeds as $i => $url ) {
		$feed = fetch_feed( $url );
		if ( is_wp_error( $feed ) ) {
			/* translators: 1: feed number, 2: the problem. */
			$rep['warnings'][] = sprintf( __( 'Feed %1$d could not be read: %2$s', 'insightweb' ), $i + 1, $feed->get_error_message() );
			continue;
		}
		foreach ( (array) $feed->get_items( 0, 50 ) as $item ) {
			$from = insightweb_si_alerts_target( (string) $item->get_permalink() );
			if ( '' === $from || wp_parse_url( $from, PHP_URL_HOST ) === $home ) {
				continue; // Our own pages are not mentions.
			}
			++$rep['rows'];
			if ( $dry ) {
				continue;
			}
			$seen = $item->get_date( 'Y-m-d' );
			$n    = insightweb_si_link_put(
				array(
					'from_url'   => $from,
					'linked_url' => home_url( '/' ),
					'anchor'     => html_entity_decode( wp_strip_all_tags( (string) $item->get_title() ), ENT_QUOTES, 'UTF-8' ),
					'first_seen' => $seen ? $seen : '',
					'last_seen'  => $seen ? $seen : '',
					'source'     => 'Google Alerts',
					'type'       => 'mention',
				)
			);
			$rep['added'] += 1 === $n ? 1 : 0;
			$rep['failed'] += -1 === $n ? 1 : 0;
		}
	}
	if ( $dry ) {
		return $rep;
	}
	// A run is logged by what was saved: links read and none saved is a failure, not a good run (audit A20).
	$unsaved = $rep['rows'] > 0 && $rep['failed'] === $rep['rows'];
	if ( $unsaved ) {
		/* translators: 1: links that could not be saved, 2: links read. */
		insightweb_si_run_fail( 'alerts', sprintf( __( '%1$d of %2$d links read could not be saved.', 'insightweb' ), $rep['failed'], $rep['rows'] ) );
	} elseif ( ! $rep['rows'] && count( $rep['warnings'] ) === count( $feeds ) ) {
		insightweb_si_run_fail( 'alerts', (string) $rep['warnings'][0] );
	} else {
		if ( $rep['failed'] ) {
			/* translators: 1: links that could not be saved, 2: links read. */
			$rep['warnings'][] = sprintf( __( '%1$d of %2$d links read could not be saved.', 'insightweb' ), $rep['failed'], $rep['rows'] );
		}
		insightweb_si_run_ok( 'alerts', $rep );
	}
	return $rep;
}
add_action( INSIGHTWEB_SI_ALERTS_CRON, fn() => insightweb_si_alerts_run() );

add_action( 'admin_post_insightweb_alerts_feeds_save', 'insightweb_alerts_feeds_save_post' );

/**
 * The added feeds, shown on the Google Alerts row of Settings → Connections: one row per feed with Remove, Add another feed,
 * and Save feeds. It is a form of its own (the key form above is another), and every control is a post, so it works with
 * scripts off. What was refused on the last post comes back here once, with its message on the row.
 */
function insightweb_alerts_feeds_card_html(): string {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$key   = 'insightweb_alerts_draft_' . get_current_user_id();
	$draft = get_transient( $key );
	if ( is_array( $draft ) ) {
		delete_transient( $key ); // shown once.
		$rows   = array_values( (array) ( $draft['rows'] ?? array() ) );
		$errors = (array) ( $draft['errors'] ?? array() );
		$notice = is_array( $draft['notice'] ?? null ) ? $draft['notice'] : array();
	} else {
		$rows   = insightweb_alerts_feeds_stored();
		$errors = array();
		$notice = array();
	}

	$out = '<div class="insightweb-alerts-feeds">';
	if ( ! empty( $notice['text'] ) ) {
		$out .= '<p>' . insightweb_pill( (string) ( $notice['tone'] ?? 'neutral' ), (string) $notice['text'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	$out .= '<p class="insightweb-help">' . esc_html__( 'The three key feeds (under Key settings above) are read every day as well. Each feed is one request in the daily run at 08:10, so the list stops at 20 feeds in all, which leaves room for 17 more here.', 'insightweb' ) . '</p>';
	$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	$out .= wp_nonce_field( 'insightweb_alerts_feeds_save', '_wpnonce', true, false );
	$out .= '<input type="hidden" name="action" value="insightweb_alerts_feeds_save">';
	$out .= '<button type="submit" name="save" value="1" class="screen-reader-text" tabindex="-1" aria-hidden="true"></button>'; // Enter in a feed field saves; it never removes a row.
	if ( ! $rows ) {
		$out .= '<p class="insightweb-help">' . esc_html__( 'No feeds added here yet.', 'insightweb' ) . '</p>';
	}
	foreach ( $rows as $i => $url ) {
		$id  = 'iw-alerts-feed-' . (int) $i;
		$err = isset( $errors[ $i ] ) ? (string) $errors[ $i ] : '';
		/* translators: %d: the number of the feed on the list, counting from 4 (the key feeds are 1 to 3). */
		$label  = sprintf( __( 'Feed %d', 'insightweb' ), (int) $i + 4 );
		$out   .= '<div class="insightweb-keyrow"><label class="insightweb-keyrow__label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		$out   .= '<input type="text" id="' . esc_attr( $id ) . '" name="feed[]" value="' . esc_attr( (string) $url ) . '" class="regular-text" inputmode="url" autocomplete="off" spellcheck="false" placeholder="' . esc_attr__( 'https://www.google.com/alerts/feeds/…', 'insightweb' ) . '"'
			. ( '' !== $err ? ' aria-invalid="true" aria-describedby="' . esc_attr( $id ) . '-err"' : '' ) . '> ';
		$remove = insightweb_btn(
			__( 'Remove', 'insightweb' ),
			'unplug',
			array(
				'type'  => 'submit',
				'name'  => 'remove',
				'value' => (string) $i,
				'size'  => 'sm',
			)
		);
		$out   .= $remove;
		if ( '' !== $err ) {
			$out .= ' <span id="' . esc_attr( $id ) . '-err">' . insightweb_pill( 'error', $err ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		$out .= '</div>';
	}

	$add  = insightweb_btn(
		__( 'Add another feed', 'insightweb' ),
		'',
		array(
			'type'  => 'submit',
			'name'  => 'add',
			'value' => '1',
			'size'  => 'sm',
		)
	);
	$out .= '<p class="insightweb-actions">' . $add . ' ' . insightweb_submit( __( 'Save feeds', 'insightweb' ), 'save', 'primary' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$out .= '</form></div>';
	return $out;
}

/**
 * Save the added feeds (Save feeds, or Enter in a feed field), add an empty row (Add another feed), or drop one row (Remove).
 * Nothing is saved while a row is not a Google Alerts feed address or the list is over the cap: the rows come back with the
 * message. The key feeds are not stored here (they are set with the keys).
 */
function insightweb_alerts_feeds_save_post(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer() below verifies the nonce.
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_alerts_feeds_save' ) ) {
		wp_die( 'Not allowed.', 403 );
	}
	$rows = isset( $_POST['feed'] ) ? array_values( (array) map_deep( wp_unslash( $_POST['feed'] ), 'sanitize_text_field' ) ) : array();
	$op   = 'save';
	$at   = -1;
	if ( isset( $_POST['add'] ) ) {
		$op = 'add';
	} elseif ( isset( $_POST['remove'] ) ) {
		$op = 'remove';
		$at = absint( wp_unslash( $_POST['remove'] ) );
	}
	// phpcs:enable
	$key = 'insightweb_alerts_draft_' . get_current_user_id();

	if ( 'add' === $op ) {
		$rows[] = '';
		set_transient(
			$key,
			array(
				'rows'   => $rows,
				'errors' => array(),
				'notice' => array(),
			),
			5 * MINUTE_IN_SECONDS
		);
	} else {
		if ( 'remove' === $op && isset( $rows[ $at ] ) ) {
			unset( $rows[ $at ] );
			$rows = array_values( $rows );
		}
		$fixed = array();
		foreach ( INSIGHTWEB_SI_ALERTS_KEYS as $name ) {
			$fixed[] = trim( (string) insightweb_si_key( $name ) );
		}
		$res = insightweb_alerts_feeds_check_rows( $rows, $fixed );
		if ( $res['errors'] ) {
			set_transient(
				$key,
				array(
					'rows'   => $rows,
					'errors' => $res['errors'],
					'notice' => array(
						'tone' => 'error',
						'text' => __( 'Not saved. Fix the marked feed, then save again.', 'insightweb' ),
					),
				),
				5 * MINUTE_IN_SECONDS
			);
		} elseif ( $res['over'] ) {
			set_transient(
				$key,
				array(
					'rows'   => $rows,
					'errors' => array(),
					'notice' => array(
						'tone' => 'error',
						'text' => __( 'Not saved. 20 feeds in all is the most: 17 can be added here.', 'insightweb' ),
					),
				),
				5 * MINUTE_IN_SECONDS
			);
		} else {
			update_option( INSIGHTWEB_ALERTS_FEEDS_OPTION, $res['list'], false );
			$text = __( 'Feeds saved.', 'insightweb' );
			if ( $res['duplicates'] > 0 ) {
				/* translators: %d: how many addresses were dropped because they were already read. */
				$text .= ' ' . sprintf( _n( '%d address was already read, so it was dropped.', '%d addresses were already read, so they were dropped.', $res['duplicates'], 'insightweb' ), $res['duplicates'] );
			}
			set_transient(
				$key,
				array(
					'rows'   => $res['list'],
					'errors' => array(),
					'notice' => array(
						'tone' => 'success',
						'text' => $text,
					),
				),
				5 * MINUTE_IN_SECONDS
			);
		}
	}

	$from = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['_wp_http_referer'] ?? '' ) ), '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
	wp_safe_redirect( add_query_arg( 'iw_row', 'alerts', '' !== $from ? $from : admin_url( 'admin.php?page=insightweb&tab=settings' ) ) );
	exit;
}
