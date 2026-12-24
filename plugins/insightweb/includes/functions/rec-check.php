<?php
/**
 * The check after "mark done" (owner-approved, B2; plan iw-research-plan-honest-check.md). Pure functions: no WordPress calls
 * beyond __() for the one sentence a person reads (a test that loads this file on its own defines a stub), so the plain tests load it by itself. The daily job reads the figures (insightweb_rec_check_inputs(), in
 * recommendation-log.php) and calls insightweb_rec_check_eval().
 *
 * Each window summary is array{days: int, impr: int, clicks: int, pos_x_impr: float}: the days of data present, the
 * impressions, the clicks, and the position times the impressions (so the average position is summed, never averaged).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Days from marking done to the check: the window before, the lag, the window after, and the lag again.
 *
 * @param int $window Length of each window, in days.
 * @param int $lag    Days of data lag (the after-window starts this long after done, and waits this long after it ends).
 */
function insightweb_rec_check_due_days( int $window, int $lag ): int {
	return $lag + $window + $lag;
}

/**
 * The two windows of a check, as Y-m-d dates in the site's time zone, and the unix time the check is due.
 *
 * The day "done" is day 0. The before-window is the window's days ending the day before it. The after-window starts
 * $lag days after it, so it holds only days Search Console has finalised by the check. The check is due at midnight
 * that many days after the done day (20 with the defaults).
 *
 * @param int           $done_at Unix time the item was marked done.
 * @param int           $days    Length of each window.
 * @param int           $lag     Data lag in days.
 * @param DateTimeZone|null $tz  Site time zone (the WordPress zone when it is loaded; UTC otherwise).
 * @return array{before: array{from: string, to: string}, after: array{from: string, to: string}, due: int}
 */
function insightweb_rec_check_windows( int $done_at, int $days, int $lag, ?DateTimeZone $tz = null ): array {
	if ( null === $tz ) {
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	}
	$days = max( 1, $days );
	$lag  = max( 0, $lag );
	$d    = ( new DateTimeImmutable( '@' . $done_at ) )->setTimezone( $tz )->setTime( 0, 0 );
	$a0   = $d->modify( '+' . $lag . ' days' );
	return array(
		'before' => array(
			'from' => $d->modify( '-' . $days . ' days' )->format( 'Y-m-d' ),
			'to'   => $d->modify( '-1 day' )->format( 'Y-m-d' ),
		),
		'after'  => array(
			'from' => $a0->format( 'Y-m-d' ),
			'to'   => $a0->modify( '+' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' ),
		),
		'due'    => $d->modify( '+' . insightweb_rec_check_due_days( $days, $lag ) . ' days' )->getTimestamp(),
	);
}

/**
 * Content decay, judged after "done" (Plan B9): helped when the page's clicks after the change, scaled by the site, are 10%
 * or more above its clicks before it. The page is scaled by the site's clicks in each window, so a fall across the whole site
 * is not read as the page's own. Pure, in whole numbers: 10 x pa x sb >= 11 x pb x sa. The plan defines "helped" only, so
 * anything else reads as same; nothing here calls a page worse.
 *
 * @param int $pb Page clicks in the before-window.
 * @param int $pa Page clicks in the after-window.
 * @param int $sb Site clicks in the before-window.
 * @param int $sa Site clicks in the after-window.
 * @return array{result: string, reason: string}
 */
function insightweb_rec_decay_judge( int $pb, int $pa, int $sb, int $sa ): array {
	if ( $pb <= 0 ) {
		return array(
			'result' => 'unclear',
			'reason' => 'the page had no clicks before the change',
		);
	}
	if ( $sb <= 0 || $sa <= 0 ) {
		return array(
			'result' => 'unclear',
			'reason' => 'the site had no clicks in one of the two periods to scale by',
		);
	}
	if ( 10 * $pa * $sb >= 11 * $pb * $sa ) {
		return array(
			'result' => 'helped',
			'reason' => 'scaled by the site, the page\'s clicks rose by 10% or more',
		);
	}
	return array(
		'result' => 'same',
		'reason' => 'scaled by the site, the page\'s clicks did not rise by 10%',
	);
}

/**
 * Judge one recommendation from its two windows against the rest of the site (the control).
 *
 * Click types (low-ctr) compare click rates: the control's click rate change is taken out, and a two-proportion z-test
 * decides between helped, same and worse (|z| of 1.96 or more). Striking compares the average position, with the control's
 * shift taken out. Each needs a minimum: 100 impressions (low-ctr) or 50 (striking) in each window, and 10 days present.
 * Types without click figures use what they were meant to fix (opts: indexed_now, term_impr_after, fires_now, addresses),
 * and say "too little data" when the source was not evaluated.
 *
 * @param string $type    striking, low-ctr, duplicate, not-indexed, gap, crawler-access, bing-crawl, clarity-flag or pagespeed-flag.
 * @param array  $target  array{before: array, after: array} window summaries of the item.
 * @param array  $control array{before: array, after: array} window summaries of the rest of the site (days 0 when none).
 * @param array  $opts    evaluated, indexed_now, term_impr_after, fires_now, addresses; min_impr, min_pos_impr, min_days.
 * @return array{result: string, effect: ?float, z: ?float, reason: string, control: bool}
 */
function insightweb_rec_check_eval( string $type, array $target, array $control, array $opts = array() ): array {
	$min_impr     = (int) ( $opts['min_impr'] ?? 100 );
	$min_pos_impr = (int) ( $opts['min_pos_impr'] ?? 50 );
	$min_days     = (int) ( $opts['min_days'] ?? 10 );
	$b            = $target['before'] ?? array();
	$a            = $target['after'] ?? array();
	$cb           = $control['before'] ?? array();
	$ca           = $control['after'] ?? array();
	$has_control  = (int) ( $cb['impr'] ?? 0 ) > 0 && (int) ( $ca['impr'] ?? 0 ) > 0;
	$out          = fn( string $result, string $reason, ?float $effect = null, ?float $z = null ) => array(
		'result'  => $result,
		'effect'  => $effect,
		'z'       => $z,
		'reason'  => $reason,
		'control' => $has_control,
	);
	$unclear      = fn( string $why ) => $out( 'unclear', 'Too little data to tell: ' . $why . '.' );

	if ( 'low-ctr' === $type || 'striking' === $type ) {
		if ( (int) ( $b['days'] ?? 0 ) < $min_days || (int) ( $a['days'] ?? 0 ) < $min_days ) {
			/* translators: %d: the fewest days of Search Console data a period needs. */
			return $unclear( sprintf( __( 'Search Console had data on fewer than %d days in one of the two periods', 'insightweb' ), $min_days ) );
		}
	}

	if ( 'decay' === $type ) {
		// Plan B9: the page's clicks against the site's, each window. Only "helped" is a verdict the plan defines.
		if ( (int) ( $b['days'] ?? 0 ) < $min_days || (int) ( $a['days'] ?? 0 ) < $min_days ) {
			/* translators: %d: the fewest days of Search Console data a period needs. */
			return $unclear( sprintf( __( 'Search Console had data on fewer than %d days in one of the two periods', 'insightweb' ), $min_days ) );
		}
		$j = insightweb_rec_decay_judge( (int) ( $b['clicks'] ?? 0 ), (int) ( $a['clicks'] ?? 0 ), (int) ( $cb['clicks'] ?? 0 ), (int) ( $ca['clicks'] ?? 0 ) );
		if ( 'unclear' === $j['result'] ) {
			return $unclear( $j['reason'] );
		}
		return array(
			'result'  => $j['result'],
			'effect'  => null,
			'z'       => null,
			'reason'  => ucfirst( $j['reason'] ) . '.',
			'control' => true,
		);
	}

	if ( 'low-ctr' === $type ) {
		$ib = (int) ( $b['impr'] ?? 0 );
		$ia = (int) ( $a['impr'] ?? 0 );
		if ( $ib < $min_impr || $ia < $min_impr ) {
			return $unclear( sprintf( '%d impressions after the change (%d needed)', min( $ib, $ia ), $min_impr ) );
		}
		$cbk  = (int) ( $b['clicks'] ?? 0 ) / $ib;
		$cak  = (int) ( $a['clicks'] ?? 0 ) / $ia;
		$ratio = 1.0;
		if ( $has_control && (int) ( $cb['clicks'] ?? 0 ) > 0 && (int) ( $ca['clicks'] ?? 0 ) > 0 ) {
			$ratio = ( (int) $ca['clicks'] / (int) $ca['impr'] ) / ( (int) $cb['clicks'] / (int) $cb['impr'] );
		}
		$adj  = $cak / $ratio;
		$p    = ( (int) $b['clicks'] + (int) $a['clicks'] ) / ( $ib + $ia );
		$se   = sqrt( max( 0.0, $p * ( 1 - $p ) * ( 1 / $ib + 1 / $ia ) ) );
		$z    = $se > 0 ? ( $adj - $cbk ) / $se : 0.0;
		$eff  = $cbk > 0 ? $adj / $cbk - 1 : null;
		$move = sprintf( 'click rate %.1f%% to %.1f%%, before against after the change', $cbk * 100, $adj * 100 );
		$site = $has_control ? sprintf( '; the rest of the site moved %+.0f%%', ( $ratio - 1 ) * 100 ) : '; no control (the rest of the site had no data), so the change is not separated from the site';
		if ( abs( $z ) >= 1.96 ) {
			return $out( $adj > $cbk ? 'helped' : 'worse', ucfirst( $move ) . $site . '.', $eff, $z );
		}
		return $out( 'same', ucfirst( $move ) . $site . '; the difference is within chance.', $eff, $z );
	}

	if ( 'striking' === $type ) {
		$ib = (int) ( $b['impr'] ?? 0 );
		$ia = (int) ( $a['impr'] ?? 0 );
		if ( $ib < $min_pos_impr || $ia < $min_pos_impr ) {
			return $unclear( sprintf( '%d impressions after the change (%d needed)', min( $ib, $ia ), $min_pos_impr ) );
		}
		$pb    = (float) $b['pos_x_impr'] / $ib;
		$pa    = (float) $a['pos_x_impr'] / $ia;
		$shift = 0.0;
		if ( $has_control && (int) $cb['impr'] > 0 && (int) $ca['impr'] > 0 ) {
			$shift = ( (float) $ca['pos_x_impr'] / (int) $ca['impr'] ) - ( (float) $cb['pos_x_impr'] / (int) $cb['impr'] );
		}
		$adj  = $pa - $shift;
		$eff  = $adj - $pb;
		$move = sprintf( 'average position %.1f to %.1f', $pb, $adj );
		if ( $adj <= $pb - 1 || ( $adj <= 10 && $pb > 10 ) ) {
			return $out( 'helped', ucfirst( $move ) . ' (the rest of the site moved ' . sprintf( '%+.1f', $shift ) . ').', $eff );
		}
		if ( $adj >= $pb + 1 ) {
			return $out( 'worse', ucfirst( $move ) . ' (the rest of the site moved ' . sprintf( '%+.1f', $shift ) . ').', $eff );
		}
		return $out( 'same', ucfirst( $move ) . '; the change is under one place.', $eff );
	}

	if ( 'duplicate' === $type ) {
		$n = (int) ( $opts['addresses'] ?? 2 );
		return $n <= 1 ? $out( 'helped', 'One address for this page now.' ) : $out( 'same', $n . ' addresses still serve this page.' );
	}

	if ( 'not-indexed' === $type ) {
		if ( empty( $opts['evaluated'] ) ) {
			return $unclear( 'the page was not inspected since it was marked done' );
		}
		return ! empty( $opts['indexed_now'] ) ? $out( 'helped', 'Google now indexes the page.' ) : $out( 'same', 'Google still does not index the page.' );
	}

	if ( 'gap' === $type ) {
		if ( empty( $opts['evaluated'] ) ) {
			return $unclear( 'the term was not read after the change' );
		}
		return (int) ( $opts['term_impr_after'] ?? 0 ) > 0 ? $out( 'helped', 'The term now shows on the named page.' ) : $out( 'same', 'The term does not show on the named page yet.' );
	}

	if ( in_array( $type, array( 'crawler-access', 'bing-crawl', 'clarity-flag', 'pagespeed-flag' ), true ) ) {
		if ( empty( $opts['evaluated'] ) ) {
			return $unclear( 'the source was not evaluated since the change' );
		}
		return empty( $opts['fires_now'] ) ? $out( 'helped', 'The rule no longer fires for this page.' ) : $out( 'same', 'The rule still fires for this page.' );
	}

	return $unclear( 'this kind of recommendation has no check yet' );
}

/** Days of source data a site-level read needs before a check can say "no change" (the scorer's default min_days). */
const INSIGHTWEB_REC_CHECK_READ_DAYS = 10;

/**
 * Reader for a gap item (pure): the site's Search Console query days in the window, and the term's impressions on any
 * page of the site. Evaluated only with enough site days, so a term that is absent on a quiet site is not read as gone.
 *
 * @param int $site_days Days with Search Console query rows in the window (all terms).
 * @param int $term_impr Impressions of the term in the window, on any page.
 * @return array{evaluated: bool, term_impr_after: int}
 */
function insightweb_rec_check_read_gap( int $site_days, int $term_impr ): array {
	return array(
		'evaluated'       => $site_days >= INSIGHTWEB_REC_CHECK_READ_DAYS,
		'term_impr_after' => max( 0, $term_impr ),
	);
}

/**
 * Reader for a not-indexed item (pure): evaluated only for a page (a path) that was inspected again after it was marked
 * done. A group item (no single page) and a page with no inspection after done are unclear.
 *
 * @param string     $target  The item's target.
 * @param array|null $row     The page's stored inspection: value (1 indexed), fetched (Unix time); null when none.
 * @param int        $done_at Unix time the item was marked done.
 * @return array{evaluated: bool, indexed_now: bool}
 */
function insightweb_rec_check_read_not_indexed( string $target, ?array $row, int $done_at ): array {
	$ok = '/' === substr( $target, 0, 1 ) && null !== $row && (int) ( $row['fetched'] ?? 0 ) > $done_at;
	return array(
		'evaluated'   => $ok,
		'indexed_now' => $ok && (float) ( $row['value'] ?? 0 ) >= 1,
	);
}

/**
 * Reader for the crawler-access rule (pure): evaluated when a crawl run that started after the done time covers the page.
 * It fires when a covering check of such a run is not ok and not expected, which is the rule the feed uses.
 *
 * @param array  $runs    Each: at (Unix time), checks: each with path, result, expected (bool). Runs that did not happen are not passed.
 * @param string $target  The page path.
 * @param int    $done_at Unix time the item was marked done.
 * @return array{evaluated: bool, fires_now: bool}
 */
function insightweb_rec_check_read_crawl( array $runs, string $target, int $done_at ): array {
	$covered = false;
	$fires   = false;
	foreach ( $runs as $run ) {
		if ( (int) ( $run['at'] ?? 0 ) <= $done_at ) {
			continue;
		}
		foreach ( (array) ( $run['checks'] ?? array() ) as $c ) {
			if ( ( $c['path'] ?? '' ) !== $target ) {
				continue;
			}
			$covered = true;
			if ( 'ok' !== ( $c['result'] ?? '' ) && empty( $c['expected'] ) ) {
				$fires = true;
			}
		}
	}
	return array(
		'evaluated' => $covered,
		'fires_now' => $covered && $fires,
	);
}

/**
 * Reader for the bing-crawl rule (pure, site-level): evaluated when the site has Bing finding rows on at least the read days
 * in the window. It fires when a finding (4xx, 5xx or robots-blocked) is above zero on a day in the window.
 *
 * @param array  $rows Each: metric, d (Y-m-d), value.
 * @param string $from Window start (Y-m-d).
 * @param string $to   Window end (Y-m-d).
 * @return array{evaluated: bool, fires_now: bool}
 */
function insightweb_rec_check_read_bing( array $rows, string $from, string $to ): array {
	$days  = array();
	$fires = false;
	foreach ( $rows as $r ) {
		$d = (string) ( $r['d'] ?? '' );
		if ( $d < $from || $d > $to || ! in_array( (string) ( $r['metric'] ?? '' ), array( 'code-4xx', 'code-5xx', 'robots-blocked' ), true ) ) {
			continue;
		}
		$days[ $d ] = true;
		if ( (float) ( $r['value'] ?? 0 ) > 0 ) {
			$fires = true;
		}
	}
	return array(
		'evaluated' => count( $days ) >= INSIGHTWEB_REC_CHECK_READ_DAYS,
		'fires_now' => $fires,
	);
}

/**
 * Reader for the clarity-flag rule (pure): evaluated when Clarity has any row for the page on a day in the window (Clarity
 * writes a row per measured page and day). It fires when a flag row (value above zero) is in the window. No flag row with
 * Clarity data is a fix; no data at all is unclear.
 *
 * @param array  $rows Each: metric, d (Y-m-d), value, for the page.
 * @param string $from Window start (Y-m-d), the done day.
 * @param string $to   Window end (Y-m-d).
 * @return array{evaluated: bool, fires_now: bool}
 */
function insightweb_rec_check_read_clarity( array $rows, string $from, string $to ): array {
	$seen  = false;
	$fires = false;
	foreach ( $rows as $r ) {
		$d = (string) ( $r['d'] ?? '' );
		if ( $d < $from || $d > $to ) {
			continue;
		}
		$seen = true;
		if ( 'flag' === ( $r['metric'] ?? '' ) && (float) ( $r['value'] ?? 0 ) > 0 ) {
			$fires = true;
		}
	}
	return array(
		'evaluated' => $seen,
		'fires_now' => $seen && $fires,
	);
}

/**
 * Reader for the pagespeed-flag rule (pure): evaluated when PageSpeed measured the page on a day in the window (a flag or
 * a mobile score row). It fires when a flag row is 1 or more in the window, which is the rule the feed uses.
 *
 * @param array  $rows Each: metric (flag or score-mobile), d (Y-m-d), value, for the page.
 * @param string $from Window start (Y-m-d), the done day.
 * @param string $to   Window end (Y-m-d).
 * @return array{evaluated: bool, fires_now: bool}
 */
function insightweb_rec_check_read_psi( array $rows, string $from, string $to ): array {
	$seen  = false;
	$fires = false;
	foreach ( $rows as $r ) {
		$d = (string) ( $r['d'] ?? '' );
		if ( $d < $from || $d > $to ) {
			continue;
		}
		$seen = true;
		if ( 'flag' === ( $r['metric'] ?? '' ) && (float) ( $r['value'] ?? 0 ) >= 1 ) {
			$fires = true;
		}
	}
	return array(
		'evaluated' => $seen,
		'fires_now' => $seen && $fires,
	);
}
