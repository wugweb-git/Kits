<?php
/**
 * What the owner did with each recommendation, and whether it helped (owner, 1 Dec 2026).
 *
 * States: open (not in the log), done (the figures of that day are kept; after insightweb_rec_check_days() days the same figures
 * are read again and the result is helped, same or worse) and rejected (with a reason; it can be put back). The log is one
 * option: id => [ state, type, title, target, at, reason, before, after, result, checked ]. Nothing is deleted from it
 * except when a recommendation is put back.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_REC_LOG        = 'insightweb_rec_log';
const INSIGHTWEB_REC_CHECK_DAYS = 14; // default wait before a done recommendation is checked (owner, 6 Dec 2026: 28 was too long)

/** Days between marking a recommendation done and checking it; a site can change it with the filter insightweb_rec_check_days. */
function insightweb_rec_check_days(): int {
	return max( 1, (int) apply_filters( 'insightweb_rec_check_days', INSIGHTWEB_REC_CHECK_DAYS ) );
}

/** The reasons offered when a recommendation is rejected: key => label. */
function insightweb_rec_reasons(): array {
	return array(
		'not-relevant' => __( 'Not relevant', 'insightweb' ),
		'already-done' => __( 'Already done', 'insightweb' ),
		'wrong-data'   => __( 'The figures are wrong', 'insightweb' ),
		'later'        => __( 'Not now', 'insightweb' ),
		'other'        => __( 'Other', 'insightweb' ),
	);
}

/** The log: id => entry. */
function insightweb_rec_log(): array {
	$log = get_option( INSIGHTWEB_REC_LOG, array() );
	return is_array( $log ) ? $log : array();
}

/**
 * The figures a recommendation is judged by, read now: pos, impr, clicks (and addresses for a split page). Empty when
 * Search Console has nothing for it.
 *
 * @param string $type   striking, low-ctr or duplicate.
 * @param string $target The search term, the page path or the page key.
 */
function insightweb_rec_figures( string $type, string $target ): array {
	global $wpdb;
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return array();
	}
	if ( 'striking' === $type ) {
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT impr28, clicks28, pos28 FROM %i WHERE label = %s LIMIT 1', insightweb_si_table( 'keywords' ), $target ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $r ? array(
			'pos'    => null === $r->pos28 ? null : round( (float) $r->pos28, 1 ),
			'impr'   => (int) $r->impr28,
			'clicks' => (int) $r->clicks28,
		) : array();
	}
	if ( 'low-ctr' === $type ) {
		$f = insightweb_si_page_metrics( array( $target ), 28 )[ $target ] ?? null;
		return is_array( $f ) ? array(
			'pos'    => isset( $f['pos'] ) && null !== $f['pos'] ? round( (float) $f['pos'], 1 ) : null,
			'impr'   => (int) ( $f['impr'] ?? 0 ),
			'clicks' => (int) ( $f['clicks'] ?? 0 ),
		) : array();
	}
	if ( 'duplicate' === $type ) {
		$n = 0;
		foreach ( array_keys( insightweb_si_page_metrics( array(), 28 ) ) as $path ) {
			$n += insightweb_rec_path_key( (string) $path ) === $target ? 1 : 0;
		}
		return array( 'addresses' => $n );
	}
	return array();
}

/**
 * Whether it helped: helped, same or worse. Pure.
 *
 * - A term to push: helped when its position rose by a place or more (or reached page one), worse when it fell by one.
 * - A page few click: helped when its click rate rose by a quarter and at least 0.2 points, worse when it fell as much.
 * - A page under several addresses: helped when one address is left.
 *
 * @param string $type   striking, low-ctr or duplicate.
 * @param array  $before Figures when marked done.
 * @param array  $after  Figures now.
 */
function insightweb_rec_verdict( string $type, array $before, array $after ): string {
	if ( 'duplicate' === $type ) {
		return (int) ( $after['addresses'] ?? 2 ) <= 1 ? 'helped' : 'same';
	}
	if ( 'striking' === $type ) {
		$b = $before['pos'] ?? null;
		$a = $after['pos'] ?? null;
		if ( null === $b || null === $a ) {
			return 'same';
		}
		if ( $a <= $b - 1 || ( $a <= 10 && $b > 10 ) ) {
			return 'helped';
		}
		return $a >= $b + 1 ? 'worse' : 'same';
	}
	$ctr = fn( array $f ) => (int) ( $f['impr'] ?? 0 ) > 0 ? (int) ( $f['clicks'] ?? 0 ) / (int) $f['impr'] : 0.0;
	$b   = $ctr( $before );
	$a   = $ctr( $after );
	if ( $a >= $b * 1.25 && $a - $b >= 0.002 ) {
		return 'helped';
	}
	return ( $a <= $b * 0.75 && $b - $a >= 0.002 ) ? 'worse' : 'same';
}

/**
 * Set a recommendation's state. Done keeps today's figures; rejected keeps the reason; open removes it from the log.
 *
 * @param string $id     Recommendation id.
 * @param string $state  open, done or rejected.
 * @param string $reason A key of insightweb_rec_reasons() (rejected only).
 */
function insightweb_rec_set( string $id, string $state, string $reason = '' ): bool {
	$log = insightweb_rec_log();
	if ( 'open' === $state ) {
		unset( $log[ $id ] );
		return update_option( INSIGHTWEB_REC_LOG, $log, false );
	}
	$rec = null;
	foreach ( insightweb_recommendations( 200 ) as $r ) {
		if ( $r['id'] === $id ) {
			$rec = $r;
			break;
		}
	}
	if ( ! $rec || ! in_array( $state, array( 'done', 'rejected' ), true ) ) {
		return false;
	}
	$log[ $id ] = array(
		'state'  => $state,
		'type'   => (string) $rec['type'],
		'title'  => (string) $rec['title'],
		'detail' => (string) $rec['detail'],
		'target' => (string) $rec['target'],
		'at'     => time(),
		'reason' => 'rejected' === $state && isset( insightweb_rec_reasons()[ $reason ] ) ? $reason : '',
		'before' => 'done' === $state ? insightweb_rec_figures( (string) $rec['type'], (string) $rec['target'] ) : array(),
	);
	return update_option( INSIGHTWEB_REC_LOG, $log, false );
}

/** Check every done recommendation whose waiting time is over. Runs with the daily job and when the tab opens. */
function insightweb_rec_check_due(): int {
	$log  = insightweb_rec_log();
	$done = 0;
	foreach ( $log as $id => $e ) {
		if ( 'done' !== ( $e['state'] ?? '' ) || isset( $e['result'] ) || time() < (int) ( $e['at'] ?? 0 ) + insightweb_rec_check_days() * DAY_IN_SECONDS ) {
			continue;
		}
		$after               = insightweb_rec_figures( (string) $e['type'], (string) $e['target'] );
		$log[ $id ]['after']   = $after;
		$log[ $id ]['result']  = insightweb_rec_verdict( (string) $e['type'], (array) ( $e['before'] ?? array() ), $after );
		$log[ $id ]['checked'] = time();
		++$done;
	}
	if ( $done ) {
		update_option( INSIGHTWEB_REC_LOG, $log, false );
	}
	return $done;
}
add_action( 'insightweb_daily', 'insightweb_rec_check_due', 30 );

/** The track record: counts per result, overall and per type. */
function insightweb_rec_record(): array {
	$out = array(
		'all'  => array(
			'helped' => 0,
			'same'   => 0,
			'worse'  => 0,
		),
		'type' => array(),
	);
	foreach ( insightweb_rec_log() as $e ) {
		$r = (string) ( $e['result'] ?? '' );
		if ( isset( $out['all'][ $r ] ) ) {
			++$out['all'][ $r ];
			$t = (string) ( $e['type'] ?? '' );
			$out['type'][ $t ][ $r ] = ( $out['type'][ $t ][ $r ] ?? 0 ) + 1;
		}
	}
	return $out;
}

/** The open recommendations: the current list without the ones in the log. */
function insightweb_rec_open( int $limit = 50 ): array {
	$log = insightweb_rec_log();
	return array_slice( array_values( array_filter( insightweb_recommendations( 200 ), fn( $r ) => ! isset( $log[ $r['id'] ] ) ) ), 0, max( 1, $limit ) );
}

add_action(
	'admin_post_insightweb_rec',
	function () {
		check_admin_referer( 'insightweb_rec' );
		if ( ! current_user_can( function_exists( 'insightweb_si_cap' ) ? insightweb_si_cap() : 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'insightweb' ), '', array( 'response' => 403 ) );
		}
		$id    = isset( $_POST['rec'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_POST['rec'] ) ) ) : '';
		$state = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : '';
		$why   = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
		$view  = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : '';
		$ok    = '' !== $id && insightweb_rec_set( $id, $state, $why );
		$args  = array( 'rec_saved' => $ok ? $state : 'none' );
		if ( '' !== $view ) {
			$args['view'] = $view;
		}
		wp_safe_redirect( add_query_arg( $args, insightweb_si_url( 'recommendations' ) ) );
		exit;
	}
);
