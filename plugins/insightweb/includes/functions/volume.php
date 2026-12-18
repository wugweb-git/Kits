<?php
/**
 * The one monthly search volume rule (Keyword Rank, the owner's ruling F5), pure: no WordPress calls.
 *
 * Only Keyword Planner ('kp') and Glimpse ('glimpse') give a volume; Bing does not. The newest dated figure wins; on the
 * same date Keyword Planner wins. A figure with no date is left out. A monthly figure becomes a 28-day figure as
 * monthly × 28 ÷ the days in that figure's own month. There is no cut-off by age. No figure gives null, never 0; a
 * measured zero is 0.
 *
 * Used by the content-gap feed (rec-sources.php) and by the keyword score's volume input (compute.php).
 * Test: tests/volume-test.php.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The date of one monthly figure (pure): 'Y-m-d' when it is a real calendar date, else null (undated, or not a date).
 *
 * @param string $d The stored date.
 * @return string|null
 */
function insightweb_vol_date( string $d ): ?string {
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) ) {
		return null;
	}
	return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $d : null;
}

/**
 * The volume of one keyword from its stored observations, and what was left out (pure, F5).
 *
 * @param array $observations The keyword's rows: array( 'src' => 'kp'|'glimpse'|…, 'd' => 'Y-m-d' or '', 'value' => float|null ).
 * @return array{pick: array|null, excluded: array<int, array{src: string, reason: string, value: float}>}
 *         pick as insightweb_si_volume_28d(). excluded lists every Keyword Planner or Glimpse figure left out because it has no
 *         valid date (reason volume_undated), with its source, so the audit trail keeps what was dropped (F5).
 */
function insightweb_si_volume_pick( array $observations ): array {
	$pick     = null;
	$excluded = array();
	foreach ( $observations as $o ) {
		$src = (string) ( $o['src'] ?? '' );
		if ( ! in_array( $src, array( 'kp', 'glimpse' ), true ) || ! isset( $o['value'] ) ) {
			continue;
		}
		$date = insightweb_vol_date( (string) ( $o['d'] ?? '' ) );
		if ( null === $date ) {
			// Undated figures are left out of the score, and the record and its source are kept for audit.
			$excluded[] = array(
				'src'    => $src,
				'reason' => 'volume_undated',
				'value'  => (float) $o['value'],
			);
			continue;
		}
		// The newest date wins; on the same date Keyword Planner wins.
		if ( null === $pick || $date > $pick['date'] || ( $date === $pick['date'] && 'kp' === $src && 'kp' !== $pick['source'] ) ) {
			$pick = array(
				'source'  => $src,
				'date'    => $date,
				'monthly' => (float) $o['value'],
			);
		}
	}
	if ( null !== $pick ) {
		$days = (int) ( new DateTimeImmutable( $pick['date'] ) )->format( 't' );
		$pick = array(
			'volume_28d' => $pick['monthly'] * 28 / $days,
			'monthly'    => $pick['monthly'],
			'source'     => $pick['source'],
			'date'       => $pick['date'],
		);
	}
	return array(
		'pick'     => $pick,
		'excluded' => $excluded,
	);
}

/**
 * The volume of one keyword from its stored observations (pure, F5).
 *
 * @param array $observations The keyword's rows: array( 'src' => 'kp'|'glimpse'|…, 'd' => 'Y-m-d' or '', 'value' => float|null ).
 * @return array|null Null when no figure qualifies. Else array( 'volume_28d' => float (not rounded), 'monthly' => float (the
 *                    stored monthly figure), 'source' => 'kp'|'glimpse', 'date' => 'Y-m-d' (the month the figure is for) ).
 */
function insightweb_si_volume_28d( array $observations ): ?array {
	return insightweb_si_volume_pick( $observations )['pick'];
}
