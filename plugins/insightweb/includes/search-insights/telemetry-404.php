<?php
/**
 * InsightWeb privacy-first 404 tracking, internal search query logging, and rising/declining keyword movers.
 *
 * Stores aggregated path/query counts only (no cookies, no IP addresses, no PII).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_404_OPTION             = 'insightweb_404_log';
const INSIGHTWEB_INTERNAL_SEARCH_OPTION = 'insightweb_internal_searches';
const INSIGHTWEB_404_SWITCH             = 'insightweb_404_log_on'; // '1' = logging; absent = off.
const INSIGHTWEB_404_PENDING            = 'insightweb_404_pending'; // hits waiting to be written (transient).
const INSIGHTWEB_404_LAST_WRITE         = 'insightweb_404_last_write'; // when the log was last written.
const INSIGHTWEB_TELEMETRY_CAP          = 100;
const INSIGHTWEB_TELEMETRY_DAYS         = 90; // entries not seen for this long are dropped.
const INSIGHTWEB_TELEMETRY_FLUSH        = 300; // seconds between writes.

/** Is the log switched on? Off until the owner turns it on. */
function insightweb_404_enabled(): bool {
	return '1' === (string) get_option( INSIGHTWEB_404_SWITCH, '0' );
}

/**
 * Normalizes a URL path for privacy-safe 404 aggregation: no query string or fragment, and long token-like or
 * email-like segments replaced, so a path can not carry a secret.
 *
 * @param string $raw_uri Raw request URI.
 * @return string Normalized path starting with '/'.
 */
function insightweb_normalize_404_path( string $raw_uri ): string {
	$path = (string) strtok( $raw_uri, '?#' );
	$path = '/' . ltrim( trim( $path ), '/' );
	$segs = explode( '/', $path );
	foreach ( $segs as $i => $seg ) {
		if ( false !== strpos( $seg, '@' ) || preg_match( '/^[A-Za-z0-9_-]{24,}$/', $seg ) ) {
			$segs[ $i ] = '[hidden]';
		}
	}
	$path = implode( '/', $segs );
	if ( strlen( $path ) > 240 ) {
		$path = substr( $path, 0, 240 );
	}
	return $path;
}

/** A visitor's search words with email-like and long token-like words replaced. */
function insightweb_clean_search_term( string $query ): string {
	$clean = strtolower( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $query ) ) ) );
	$words = array();
	foreach ( explode( ' ', $clean ) as $w ) {
		$words[] = ( false !== strpos( $w, '@' ) || preg_match( '/^[a-z0-9_-]{24,}$/', $w ) ) ? '[hidden]' : $w;
	}
	$clean = implode( ' ', $words );
	return strlen( $clean ) > 120 ? substr( $clean, 0, 120 ) : $clean;
}

/**
 * Pure: add hits to a log. Drops entries older than the retention, and when the log is full removes the entry seen
 * longest ago so a new path always gets in.
 *
 * @param array<string, array<string, mixed>> $log  Current log keyed by path or term.
 * @param string                              $key  Path or term.
 * @param int                                 $hits Hits to add.
 * @param int                                 $zero Hits with no result (searches).
 * @param int                                 $now  Unix timestamp.
 * @param int                                 $cap  Max entries.
 * @param int                                 $days Retention in days.
 * @return array<string, array<string, mixed>>
 */
function insightweb_telemetry_merge( array $log, string $key, int $hits, int $zero, int $now, int $cap = INSIGHTWEB_TELEMETRY_CAP, int $days = INSIGHTWEB_TELEMETRY_DAYS ): array {
	foreach ( $log as $k => $row ) {
		if ( (int) ( $row['last_seen'] ?? 0 ) < $now - $days * 86400 ) {
			unset( $log[ $k ] );
		}
	}
	$prev        = isset( $log[ $key ] ) && is_array( $log[ $key ] ) ? $log[ $key ] : array( 'hits' => 0, 'zero' => 0 );
	$log[ $key ] = array(
		'key'       => $key,
		'hits'      => (int) $prev['hits'] + $hits,
		'zero'      => (int) ( $prev['zero'] ?? 0 ) + $zero,
		'last_seen' => $now,
	);
	while ( count( $log ) > $cap ) {
		$oldest = null;
		foreach ( $log as $k => $row ) {
			if ( $k !== $key && ( null === $oldest || (int) $row['last_seen'] < (int) $log[ $oldest ]['last_seen'] ) ) {
				$oldest = $k;
			}
		}
		if ( null === $oldest ) {
			break;
		}
		unset( $log[ $oldest ] );
	}
	return $log;
}

/** Pure: has the pending batch waited long enough to be written? */
function insightweb_telemetry_should_flush( int $started, int $now, int $interval = INSIGHTWEB_TELEMETRY_FLUSH ): bool {
	return 0 === $started || $now - $started >= $interval;
}

/**
 * Pure: the rows of the screen table, newest first, capped.
 *
 * @param array<string, array<string, mixed>> $log   Log.
 * @param int                                 $limit Rows.
 * @return array<int, array<string, mixed>>
 */
function insightweb_telemetry_rows( array $log, int $limit = 10 ): array {
	$rows = array_values( array_filter( $log, 'is_array' ) );
	usort( $rows, fn( $a, $b ) => ( (int) ( $b['last_seen'] ?? 0 ) ) <=> ( (int) ( $a['last_seen'] ?? 0 ) ) );
	return array_slice( $rows, 0, max( 1, $limit ) );
}

/**
 * Records a hit. Hits are held in a transient and written to the option at most once every few minutes.
 *
 * @param string $kind 'nf' for a 404 path, 'q' for a visitor search.
 * @param string $key  Path or term.
 * @param int    $zero 1 when a search found nothing.
 */
function insightweb_telemetry_hit( string $kind, string $key, int $zero = 0 ): void {
	if ( ! insightweb_404_enabled() || '' === $key ) {
		return;
	}
	$now     = time();
	$pending = (array) get_transient( INSIGHTWEB_404_PENDING );
	if ( ! isset( $pending['nf'], $pending['q'] ) ) {
		$pending = array( 'since' => $now, 'nf' => array(), 'q' => array() );
	}
	$h                        = $pending[ $kind ][ $key ] ?? array( 'hits' => 0, 'zero' => 0 );
	$pending[ $kind ][ $key ] = array( 'hits' => (int) $h['hits'] + 1, 'zero' => (int) $h['zero'] + $zero );
	// The first hit after a quiet interval is written at once; hits in between wait and go out together.
	$last = (int) get_option( INSIGHTWEB_404_LAST_WRITE, 0 );
	if ( ! insightweb_telemetry_should_flush( $last, $now ) ) {
		set_transient( INSIGHTWEB_404_PENDING, $pending, DAY_IN_SECONDS );
		return;
	}
	insightweb_telemetry_flush( $pending, $now );
	delete_transient( INSIGHTWEB_404_PENDING );
}

/** Write a pending batch into the two logs. */
function insightweb_telemetry_flush( array $pending, int $now ): void {
	foreach ( array( 'nf' => INSIGHTWEB_404_OPTION, 'q' => INSIGHTWEB_INTERNAL_SEARCH_OPTION ) as $kind => $opt ) {
		if ( empty( $pending[ $kind ] ) ) {
			continue;
		}
		$log = (array) get_option( $opt, array() );
		foreach ( $pending[ $kind ] as $key => $h ) {
			$log = insightweb_telemetry_merge( $log, (string) $key, (int) $h['hits'], (int) $h['zero'], $now );
		}
		update_option( $opt, $log, false );
	}
	update_option( INSIGHTWEB_404_LAST_WRITE, $now, false );
}

/** Write what is waiting (the Settings screen does this before it draws the table). */
function insightweb_telemetry_flush_pending(): void {
	$pending = (array) get_transient( INSIGHTWEB_404_PENDING );
	if ( isset( $pending['nf'], $pending['q'] ) ) {
		insightweb_telemetry_flush( $pending, time() );
		delete_transient( INSIGHTWEB_404_PENDING );
	}
}

/** Records a 404 hit (kept for callers; goes through the switch and the batch). */
function insightweb_record_404( string $raw_uri ): void {
	insightweb_telemetry_hit( 'nf', insightweb_normalize_404_path( $raw_uri ) );
}

/** Records a visitor search (kept for callers; goes through the switch and the batch). */
function insightweb_record_internal_search( string $query, int $results_count = 0 ): void {
	insightweb_telemetry_hit( 'q', insightweb_clean_search_term( $query ), 0 === $results_count ? 1 : 0 );
}

/** Clear both logs and the waiting batch. */
function insightweb_telemetry_clear(): void {
	delete_option( INSIGHTWEB_404_OPTION );
	delete_option( INSIGHTWEB_INTERNAL_SEARCH_OPTION );
	delete_option( INSIGHTWEB_404_LAST_WRITE );
	delete_transient( INSIGHTWEB_404_PENDING );
}

/**
 * Surfaces rising queries and declining keywords from keyword/momentum rows for the dashboard (Steps 0-9).
 *
 * @param array<int, array<string, mixed>> $rows  Rows with 'keyword'/'query' and 'delta'/'momentum'/'clicks_delta'.
 * @param int                              $limit Max items per bucket.
 * @return array{rising: array<int, array<string, mixed>>, declining: array<int, array<string, mixed>>}
 */
function insightweb_keyword_movers( array $rows, int $limit = 10 ): array {
	$rising    = array();
	$declining = array();

	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$kw    = trim( (string) ( $row['keyword'] ?? $row['query'] ?? '' ) );
		$delta = (float) ( $row['clicks_delta'] ?? $row['momentum'] ?? $row['delta'] ?? 0 );
		if ( '' === $kw || 0.0 === $delta ) {
			continue;
		}
		$item = array(
			'keyword' => $kw,
			'delta'   => $delta,
			'clicks'  => (int) ( $row['clicks'] ?? 0 ),
			'pos'     => isset( $row['position'] ) ? (float) $row['position'] : null,
		);
		if ( $delta > 0 ) {
			$rising[] = $item;
		} else {
			$declining[] = $item;
		}
	}

	usort( $rising, fn( $a, $b ) => $b['delta'] <=> $a['delta'] );
	usort( $declining, fn( $a, $b ) => $a['delta'] <=> $b['delta'] );

	return array(
		'rising'    => array_slice( $rising, 0, max( 1, $limit ) ),
		'declining' => array_slice( $declining, 0, max( 1, $limit ) ),
	);
}

if ( function_exists( 'add_action' ) ) {
	add_action(
		'template_redirect',
		function () {
			if ( is_admin() || ! insightweb_404_enabled() ) {
				return;
			}
			if ( is_404() ) {
				$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalized by insightweb_normalize_404_path()
				insightweb_record_404( $uri );
			} elseif ( is_search() ) {
				global $wp_query;
				insightweb_record_internal_search( (string) get_search_query( false ), isset( $wp_query->found_posts ) ? (int) $wp_query->found_posts : 0 );
			}
		}
	);

	// Switch and Clear from the Settings screen.
	add_action(
		'admin_post_insightweb_404_log',
		function () {
			$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'insightweb_404_log' ) || ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You are not allowed to do this.', 'insightweb' ), '', array( 'response' => 403 ) );
			}
			$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			if ( 'on' === $do ) {
				update_option( INSIGHTWEB_404_SWITCH, '1', false );
			} elseif ( 'off' === $do ) {
				update_option( INSIGHTWEB_404_SWITCH, '0', false );
			} elseif ( 'clear' === $do ) {
				insightweb_telemetry_clear();
			}
			wp_safe_redirect( add_query_arg( 'iw_log', $do, insightweb_si_url( 'settings' ) ) );
			exit;
		}
	);

	// The 404 and search log card on Settings (classic screen; the shell has its own panel).
	add_action(
		'insightweb_si_settings_rows',
		function () {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			echo '<tr id="iw-log"><th scope="row">' . esc_html__( '404 and search log', 'insightweb' ) . '</th><td>';
			echo insightweb_404_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
			echo '</td></tr>';
		},
		7
	);

	add_action(
		'rest_api_init',
		function () {
			$perm = function_exists( 'insightweb_rest_can' ) ? insightweb_rest_can( 'manage_options' ) : fn() => current_user_can( 'manage_options' );
			register_rest_route(
				'insightweb/v1',
				'/telemetry/404-searches',
				array(
					array(
						'methods'             => 'GET',
						'callback'            => function () {
							return rest_ensure_response(
								array(
									'enabled'           => insightweb_404_enabled(),
									'not_found'         => insightweb_telemetry_rows( (array) get_option( INSIGHTWEB_404_OPTION, array() ), 10 ),
									'internal_searches' => insightweb_telemetry_rows( (array) get_option( INSIGHTWEB_INTERNAL_SEARCH_OPTION, array() ), 10 ),
								)
							);
						},
						'permission_callback' => $perm,
					),
					array(
						'methods'             => 'DELETE',
						'callback'            => function () {
							insightweb_telemetry_clear();
							return rest_ensure_response( array( 'cleared' => true ) );
						},
						'permission_callback' => $perm,
					),
				)
			);
		}
	);
}

/**
 * The card: what is stored, the on/off switch, and a table of at most ten rows.
 */
function insightweb_404_card_html(): string {
	insightweb_telemetry_flush_pending();
	$on   = insightweb_404_enabled();
	$nf   = insightweb_telemetry_rows( (array) get_option( INSIGHTWEB_404_OPTION, array() ), 10 );
	$q    = insightweb_telemetry_rows( (array) get_option( INSIGHTWEB_INTERNAL_SEARCH_OPTION, array() ), 10 );
	$rows = array();
	foreach ( $nf as $r ) {
		$rows[] = array( __( '404', 'insightweb' ), (string) $r['key'], (int) $r['hits'], (int) $r['last_seen'] );
	}
	foreach ( $q as $r ) {
		$rows[] = array( __( 'Search', 'insightweb' ), (string) $r['key'], (int) $r['hits'], (int) $r['last_seen'] );
	}
	usort( $rows, fn( $a, $b ) => $b[3] <=> $a[3] );
	$total = count( $rows );
	$rows  = array_slice( $rows, 0, 10 );

	$btn = function ( string $do, string $label, string $class = 'button' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">' . wp_nonce_field( 'insightweb_404_log', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="insightweb_404_log"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form> ';
	};

	$out  = '<div class="iw-conn__row"><strong>' . esc_html( $on ? __( 'On', 'insightweb' ) : __( 'Off', 'insightweb' ) ) . '</strong> ';
	if ( $on ) {
		$out .= $btn( 'off', __( 'Turn off', 'insightweb' ) ); // off and empty: the one button is the empty state's.
	}
	if ( $total ) {
		$out .= $btn( 'clear', __( 'Clear the log', 'insightweb' ) );
	}
	$out .= '</div><p class="description">' . esc_html(
		sprintf(
			/* translators: 1: days kept. */
			__( 'Stores the address of each page that was not found and the words visitors typed in your site search, with a count and the last time seen. Nothing leaves your site. No visitor, cookie or IP is stored; addresses and words that look like an email or a token are hidden. Entries not seen for %d days are removed, and the log keeps at most 100 of each.', 'insightweb' ),
			INSIGHTWEB_TELEMETRY_DAYS
		)
	) . '</p>';

	if ( ! $rows ) {
		$out .= '<p>' . esc_html( $on ? __( 'Nothing logged yet. A page that is not found, or a search on your site, will show here.', 'insightweb' ) : __( 'The log is off, so nothing is stored. Turn it on to see which addresses visitors reach that do not exist.', 'insightweb' ) ) . '</p>';
		if ( ! $on ) {
			$out .= $btn( 'on', __( 'Turn on the log', 'insightweb' ), 'button button-primary' );
		}
		return $out;
	}
	$out .= '<div class="iw-table-wrap"><table class="iw-table"><thead><tr><th scope="col">' . esc_html__( 'Type', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Address or words', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Hits', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Last seen', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$out .= '<tr><td>' . esc_html( $r[0] ) . '</td><td>' . esc_html( $r[1] ) . '</td><td>' . esc_html( number_format_i18n( $r[2] ) ) . '</td><td>' . esc_html( human_time_diff( $r[3] ) . ' ' . __( 'ago', 'insightweb' ) ) . '</td></tr>';
	}
	return $out . '</tbody></table></div>';
}
