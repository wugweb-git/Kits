<?php
/**
 * Keyword disposition (pure): the owner's decision on a keyword that is not worth acting on, its reason, and when it
 * reopens. A decided keyword stays tracked; the decision only takes it off the open list (owner item 5, 11 Dec 2026).
 * Stop tracking is a different thing: it removes the Tracked role, and a decision does not.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The fixed reasons for a decision: key => label. "other" needs a note; "another page" needs that page's path. */
function insightweb_kw_disposition_reasons(): array {
	return array(
		'brand'      => __( 'Brand, or handled elsewhere', 'insightweb' ),
		'not_worth'  => __( 'Not worth a page', 'insightweb' ),
		'other_page' => __( 'Another page covers it', 'insightweb' ),
		'other'      => __( 'Other', 'insightweb' ),
	);
}

/**
 * The reason and note to store, or null when the reason is not one of the four or its note is not valid. Brand and
 * not-worth keep no note. Another page keeps a path (starting with a slash, no spaces, at most 200 characters). Other
 * keeps a note of 3 to 200 characters, with extra spaces removed.
 *
 * @param string $reason The reason key.
 * @param string $note   The note as typed.
 * @return array{reason:string,note:string}|null
 */
function insightweb_kw_disposition_clean( string $reason, string $note ): ?array {
	if ( ! array_key_exists( $reason, insightweb_kw_disposition_reasons() ) ) {
		return null;
	}
	$note = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $note ) ) ?? '' );
	if ( 'other_page' === $reason ) {
		return preg_match( '#^/[^\s]{0,199}$#', $note ) ? array( 'reason' => $reason, 'note' => $note ) : null;
	}
	if ( 'other' === $reason ) {
		$n = mb_strlen( $note );
		return $n >= 3 && $n <= 200 ? array( 'reason' => $reason, 'note' => $note ) : null;
	}
	return array( 'reason' => $reason, 'note' => '' );
}

/**
 * The figures a decision is judged against, as stored: impact (impressions), trigger (position), evidence (the keyword's
 * status: a conflict or a gap that appears later reopens it).
 *
 * @param int         $impr   Impressions in 28 days.
 * @param float|null  $pos    Average position, or null when not known.
 * @param string      $status The keyword's status.
 */
function insightweb_kw_disposition_fig( int $impr, ?float $pos, string $status ): string {
	return (string) wp_json_encode(
		array(
			'impact'   => (float) $impr,
			'trigger'  => $pos,
			'evidence' => '' === $status ? array() : array( $status ),
		)
	);
}

/**
 * What a decided keyword does on this day (pure). A decision without a snapshot (made before this version) gets one now
 * and is not reopened. Otherwise the same material-change test as the recommendations decides: 'figures changed' reopens
 * it, and the snapshot stays as it was decided.
 *
 * @param string     $fig    The snapshot stored at the decision ('' when none).
 * @param int        $impr   Impressions now.
 * @param float|null $pos    Position now.
 * @param string     $status Status now.
 * @return array{reopen:bool,fig:string,why:string}
 */
function insightweb_kw_disposition_next( string $fig, int $impr, ?float $pos, string $status ): array {
	if ( '' === $fig ) {
		return array( 'reopen' => false, 'fig' => insightweb_kw_disposition_fig( $impr, $pos, $status ), 'why' => '' );
	}
	$then = json_decode( $fig, true );
	$then = is_array( $then ) ? $then : array();
	$now  = array(
		'impact'   => (float) $impr,
		'trigger'  => $pos,
		'evidence' => '' === $status ? array() : array( $status ),
	);
	$why = insightweb_rec_material_change( $then, $now, insightweb_rec_trigger_thresholds( 'striking' ) );
	if ( $why ) {
		return array( 'reopen' => true, 'fig' => $fig, 'why' => 'figures changed' );
	}
	return array( 'reopen' => false, 'fig' => $fig, 'why' => '' );
}
