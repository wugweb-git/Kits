<?php
/**
 * Daily calculation per keyword (plan §7): 28-day Search Console figures (sums of daily rows), the previous 28 days'
 * position, the latest live check, the owning page, priority, status and a suggested action. Results are copied onto
 * the keyword record so the lists sort without aggregating obs. Suggestions only: nothing else on the site changes.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Keyword map rule: high demand is Trends T ≥ 20, or ≥ 50 Search Console impressions in 28 days.
// INSIGHTWEB_SI_HIGH_TRENDS: RankWeb → Settings (settings.php).
// INSIGHTWEB_SI_HIGH_IMPR: RankWeb → Settings (settings.php).
// INSIGHTWEB_SI_QUICK_MIN: RankWeb → Settings (settings.php).
// INSIGHTWEB_SI_MOVERS: RankWeb → Settings (settings.php).

/** Suggested actions (plan §7). Keys are stored; labels are shown. */
function insightweb_si_actions(): array {
	return array(
		'fix-conflict'   => __( 'Fix conflict', 'insightweb' ),
		'new-guide'      => __( 'New page: guide', 'insightweb' ),
		'new-district'   => __( 'New page: district or state page', 'insightweb' ),
		'new-page'       => __( 'New page', 'insightweb' ), // Before 25 Oct; the next daily calculation replaces it.
		'guide-update'   => __( 'Update the page', 'insightweb' ),
		'add-secondary'  => __( 'Add as secondary keyphrase', 'insightweb' ),
		'faq-answer'     => __( 'FAQ answer', 'insightweb' ),
		'news-explainer' => __( 'News explainer', 'insightweb' ),
		'sourcing'       => __( 'Consider adding as an included keyword', 'insightweb' ),
		'page-quality'   => __( 'Check page quality', 'insightweb' ),
	);
}

/**
 * The keyword map's priority rule, unchanged.
 *
 * @param int|null   $trends   Trends index (T), or null.
 * @param int        $impr     Search Console impressions, 28 days.
 * @param float|null $pos      Latest position (live check or Search Console), or null.
 * @param bool       $has_page A page owns or fits the keyword.
 */
function insightweb_si_priority( ?int $trends, int $impr, ?float $pos, bool $has_page ): string {
	if ( null !== $pos && $pos > 0 && $pos <= 3 ) {
		return 'P3'; // Already in the top 3.
	}
	$high = ( null !== $trends && $trends >= INSIGHTWEB_SI_HIGH_TRENDS ) || $impr >= INSIGHTWEB_SI_HIGH_IMPR;
	if ( ! $high ) {
		return 'P3';
	}
	// High demand: P1 when we rank below the top 3 but within 20 (e.g. 3.4) or a page fits, else P2 (a content gap).
	return $has_page || ( null !== $pos && $pos > 3 && $pos <= 20 ) ? 'P1' : 'P2';
}

/**
 * Whether a search reads as a question, so it fits an FAQ answer.
 *
 * @param string $label Search phrase.
 */
function insightweb_si_is_question( string $label ): bool {
	$label = trim( $label );
	$extra = array_filter( array_map( 'preg_quote', array_map( 'strval', (array) apply_filters( 'insightweb_si_who_words', array() ) ) ) ); // a site's subject words (a disease name) after "who"
	if ( preg_match( '/^who\b.*\b(' . implode( '|', array_merge( $extra, array( 'guidelines?', 'report', 'recommend\w*', 'vaccin\w*' ) ) ) . ')\b/i', $label ) ) {
		return false; // WHO, the World Health Organization, not "who".
	}
	return false !== strpos( $label, '?' ) || (bool) preg_match( '/^(how|what|why|when|where|which|who|whom|whose|can|could|is|are|was|were|does|do|did|should|will|would)\b/i', $label );
}

/**
 * Whether a search is about news: an event, a case or a date, so it fits a news explainer.
 *
 * @param string $label Search phrase.
 */
function insightweb_si_is_news( string $label ): bool {
	if ( preg_match( '/\b(news|latest|today|yesterday|case|court|verdict|judgement|judgment|ruling|ban|banned|arrest|arrested|fir|attack|attacked|mauled|killed|viral|incident|protest)\b/i', $label ) ) {
		return true;
	}
	// A year alone is news, but not in the name of a law (the ABC Rules 2023, an Act or Bill of a year).
	return (bool) preg_match( '/\b20[0-9]{2}\b/', $label ) && ! preg_match( '/\b(act|acts|rules?|bill|amendment|law|laws|guidelines?|regulations?|order)\b/i', $label );
}

/**
 * Whether a search names a place (a Directory pattern or "near me"), so a gap fits a
 * Directory district or state page.
 *
 * @param string $label Search phrase.
 */
function insightweb_si_is_place( string $label ): bool {
	return (bool) preg_match( '/\{(district|city|state)\}|\bnear me\b/i', $label );
}

/**
 * Suggested page type for a content gap (plan §7): FAQ answer, news explainer, district or state page, or guide.
 *
 * @param string $label Search phrase.
 */
function insightweb_si_gap_action( string $label ): string {
	if ( insightweb_si_is_question( $label ) ) {
		return 'faq-answer';
	}
	if ( insightweb_si_is_news( $label ) ) {
		return 'news-explainer';
	}
	return insightweb_si_is_place( $label ) ? 'new-district' : 'new-guide';
}

/**
 * Pages flagged for quality in the last 28 days (plan §5.2: Clarity rage or dead clicks, quick-backs; PageSpeed).
 * Phase 2 writes these as obs rows src clarity or psi, metric flag, value 1. Filter insightweb_si_quality_pages adds more.
 * Clarity counts a page only when it was flagged on at least 3 different days (filter insightweb_si_quality_min_days), so one
 * bad day no longer marks a page for 28 days; a PageSpeed flag counts at once.
 *
 * @return array<string, true> path => true.
 */
function insightweb_si_quality_pages(): array {
	global $wpdb;
	$o     = insightweb_si_table( 'obs' );
	$since = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-28 days' )->format( 'Y-m-d' );
	$days  = max( 1, (int) apply_filters( 'insightweb_si_quality_min_days', 3 ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$clarity = (array) $wpdb->get_col( $wpdb->prepare( "SELECT page FROM %i WHERE src = 'clarity' AND metric = 'flag' AND value > 0 AND d >= %s AND page <> '' GROUP BY page HAVING COUNT(DISTINCT d) >= %d", $o, $since, $days ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$psi   = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT page FROM %i WHERE src = 'psi' AND metric = 'flag' AND value > 0 AND d >= %s AND page <> ''", $o, $since ) );
	$paths = array_values( array_unique( array_merge( $clarity, $psi ) ) );
	$paths = (array) apply_filters( 'insightweb_si_quality_pages', $paths );
	return array_fill_keys( array_map( 'strval', $paths ), true );
}

/**
 * Listing names (entity records) that moved most: shown one by one in the Keywords list, the rest as one row.
 *
 * @return int[] Keyword record IDs.
 */
function insightweb_si_entity_movers(): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$k = insightweb_si_table( 'keywords' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE entity = 1 AND pos28 IS NOT NULL AND pos_prev IS NOT NULL ORDER BY ABS(pos_prev - pos28) DESC, impr28 DESC, id LIMIT %d', $k, INSIGHTWEB_SI_MOVERS ) ) );
}

/**
 * SQL condition that keeps listing names out of a list or count, except the ones that moved most (plan §8).
 *
 * @param int[]|null $movers insightweb_si_entity_movers(), when the caller already has it.
 */
function insightweb_si_entity_sql( ?array $movers = null ): string {
	$movers = null === $movers ? insightweb_si_entity_movers() : $movers;
	return $movers ? '(entity = 0 OR id IN (' . implode( ',', array_map( 'intval', $movers ) ) . '))' : 'entity = 0';
}

/**
 * How many keyword records a view counts, as the Keywords tab and the Priorities box count them: listing names folded
 * (only the INSIGHTWEB_SI_MOVERS that moved most count one by one; insightweb_si_entity_sql()).
 *
 * @param string     $view   A key of insightweb_si_view_sql().
 * @param int[]|null $movers insightweb_si_entity_movers(), when the caller already has it.
 */
function insightweb_si_view_count( string $view, ?array $movers = null ): int {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return 0;
	}
	$t   = insightweb_si_table( 'keywords' );
	$sql = insightweb_si_view_sql( $view ) . ' AND ' . insightweb_si_entity_sql( $movers );
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$sql}", $t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed conditions from this file (no %).
}

/**
 * Whether position and impressions make a quick win.
 *
 * @param float|null $pos  Position.
 * @param int        $impr Impressions, 28 days.
 */
function insightweb_si_quick_win( ?float $pos, int $impr ): bool {
	list( $from, $to ) = insightweb_si_quick_range();
	return null !== $pos && $pos >= $from && $pos <= $to && $impr >= INSIGHTWEB_SI_QUICK_MIN;
}

/**
 * The striking-distance positions: from and to (Settings, default 4 to 20). A from above to is read the other way round.
 *
 * @return array{0: int, 1: int}
 */
function insightweb_si_quick_range(): array {
	$from = max( 1, (int) ( defined( 'INSIGHTWEB_SI_QUICK_FROM' ) ? INSIGHTWEB_SI_QUICK_FROM : 4 ) );
	$to   = max( 1, (int) ( defined( 'INSIGHTWEB_SI_QUICK_TO' ) ? INSIGHTWEB_SI_QUICK_TO : 20 ) );
	return $from <= $to ? array( $from, $to ) : array( $to, $from );
}

/**
 * Whether a position stands on too few impressions to mean much (under the quick-win floor), such as position 1.0
 * from three impressions.
 *
 * @param int $impr Impressions, 28 days.
 */
function insightweb_si_thin( int $impr ): bool {
	return $impr > 0 && $impr < (int) INSIGHTWEB_SI_QUICK_MIN;
}

/**
 * This site's own typical click rate by rounded position (1 to 20): the median of its search terms with at least the
 * quick-win impressions over 28 days, for positions with at least 5 such terms. Brand terms (the stored brand role) are
 * left out, so the curve is the site's typical rate for other terms (B10). Kept for a day.
 *
 * @param array|null $rows For tests: rows of [pos, clicks, impr, brand (optional, 1 for a brand term)]; null reads the
 *                         keyword table.
 * @return array<int, float> position => click rate.
 */
function insightweb_si_ctr_curve( ?array $rows = null ): array {
	global $wpdb;
	if ( null === $rows ) {
		$kept = get_transient( 'insightweb_si_ctr_curve' );
		if ( is_array( $kept ) ) {
			return $kept;
		}
		$rows = insightweb_si_ready() ? array_map( fn( $r ) => array( (float) $r[0], (int) $r[1], (int) $r[2] ), (array) $wpdb->get_results( $wpdb->prepare( 'SELECT pos28, clicks28, impr28 FROM %i WHERE pos28 IS NOT NULL AND pos28 <= 20.5 AND impr28 >= %d AND ( roles & %d ) = 0', insightweb_si_table( 'keywords' ), (int) INSIGHTWEB_SI_QUICK_MIN, (int) INSIGHTWEB_SI_ROLE_BRAND ), ARRAY_N ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$save = true;
	} else {
		// The test seam: the same exclusion the query makes, on the row's fourth value.
		$rows = array_values( array_filter( $rows, fn( $r ) => empty( $r[3] ) ) );
	}
	$out = insightweb_si_median_curve( $rows, 5 );
	if ( ! empty( $save ) ) {
		set_transient( 'insightweb_si_ctr_curve', $out, DAY_IN_SECONDS );
	}
	return $out;
}

/**
 * The median click rate per rounded position (1 to 20) from rows of [position, clicks, impressions]. A position counts
 * only with at least $min_n rows. Pure: shared by the term curve and the page curve.
 *
 * @param array $rows  Rows of [pos, clicks, impr].
 * @param int   $min_n Fewest rows a position needs.
 * @return array<int, float> position => click rate.
 */
function insightweb_si_median_curve( array $rows, int $min_n = 5 ): array {
	$by = array();
	foreach ( $rows as $r ) {
		$b = (int) round( (float) $r[0] );
		if ( $b >= 1 && $b <= 20 && (int) $r[2] > 0 ) {
			$by[ $b ][] = (int) $r[1] / (int) $r[2];
		}
	}
	$out = array();
	foreach ( $by as $b => $list ) {
		if ( count( $list ) < $min_n ) {
			continue;
		}
		sort( $list );
		$n         = count( $list );
		$out[ $b ] = $n % 2 ? $list[ intdiv( $n, 2 ) ] : ( $list[ $n / 2 - 1 ] + $list[ $n / 2 ] ) / 2;
	}
	ksort( $out );
	return $out;
}

/**
 * B10 device-split click curve (pure): median click rate per rounded position (1 to 20) grouped by device
 * (desktop, mobile, tablet). Excludes brand rows (index 3 truthy) and keeps the existing $min_n=5 bucket
 * sufficiency rule (never pools across devices, never adds an arbitrary impression floor).
 *
 * @param array $rows  Rows of [pos, clicks, impr, brand (optional), device (optional)].
 * @param int   $min_n Fewest rows a position bucket needs inside a device.
 * @return array<string, array<int, float>> device => (position => click rate).
 */
function insightweb_si_ctr_curve_by_device( array $rows, int $min_n = 5 ): array {
	$buckets = array(
		'desktop' => array(),
		'mobile'  => array(),
		'tablet'  => array(),
	);
	foreach ( $rows as $r ) {
		if ( ! empty( $r[3] ) ) {
			continue; // brand term excluded (B10).
		}
		$dev = strtolower( trim( (string) ( $r[4] ?? '' ) ) );
		if ( ! isset( $buckets[ $dev ] ) ) {
			continue;
		}
		$buckets[ $dev ][] = array( (float) ( $r[0] ?? 0 ), (int) ( $r[1] ?? 0 ), (int) ( $r[2] ?? 0 ) );
	}
	$out = array();
	foreach ( $buckets as $dev => $list ) {
		$out[ $dev ] = insightweb_si_median_curve( $list, max( 1, $min_n ) );
	}
	return $out;
}

/**
 * Compute B10 device-split CTR curve from true per-position samples (read-only).
 * Stored insightweb_gsc_dims holds only one aggregate row per device, so it is NEVER fed
 * into a median-by-position curve; when $position_rows is empty, empty device curves return.
 *
 * @param array $position_rows Rows of [pos, clicks, impr, brand (optional), device (optional)].
 * @param int   $min_n         Fewest rows a position bucket needs inside a device.
 * @return array<string, array<int, float>>
 */
function insightweb_si_ctr_curve_by_device_from_dims( int $min_n = 5, ?array $position_rows = null ): array {
	if ( null === $position_rows ) {
		$dims          = function_exists( 'insightweb_si_gsc_get_dims' ) ? insightweb_si_gsc_get_dims() : array();
		$position_rows = is_array( $dims['device_positions'] ?? null ) ? $dims['device_positions'] : array();
	}
	return insightweb_si_ctr_curve_by_device( $position_rows, max( 1, $min_n ) );
}

/**
 * This site's typical click rate by rounded position (1 to 20) for pages, built the same way as the term curve but from
 * the by-page rows: pages with at least 10 impressions over 28 days, at least 5 pages per position. Kept for a day.
 * Used by the low click-rate rule (REC-C2), so pages are compared with pages.
 *
 * @param array|null $rows For tests: rows of [pos, clicks, impr]; null reads the by-page figures.
 * @return array<int, float> position => click rate.
 */
function insightweb_si_page_ctr_curve( ?array $rows = null ): array {
	if ( null === $rows ) {
		$kept = get_transient( 'insightweb_si_page_ctr_curve' );
		if ( is_array( $kept ) ) {
			return $kept;
		}
		$rows = array();
		if ( function_exists( 'insightweb_si_page_metrics' ) ) {
			foreach ( insightweb_si_page_metrics( array(), 28 ) as $m ) {
				if ( null !== $m['pos'] && (int) $m['impr'] >= 10 ) {
					$rows[] = array( (float) $m['pos'], (int) $m['clicks'], (int) $m['impr'] );
				}
			}
		}
		$out = insightweb_si_median_curve( $rows, 5 );
		set_transient( 'insightweb_si_page_ctr_curve', $out, DAY_IN_SECONDS );
		return $out;
	}
	return insightweb_si_median_curve( $rows, 5 );
}

/**
 * Whether a search term is clicked far less than this site's own terms at that position: under half the median.
 * False when the site has too few terms at that position to say.
 *
 * @param float|null $pos    Position.
 * @param int        $clicks Clicks.
 * @param int        $impr   Impressions.
 * @param array      $curve  insightweb_si_ctr_curve().
 */
function insightweb_si_ctr_low( ?float $pos, int $clicks, int $impr, array $curve ): bool {
	$b = null === $pos ? 0 : (int) round( $pos );
	if ( $impr < (int) INSIGHTWEB_SI_QUICK_MIN || ! isset( $curve[ $b ] ) || $curve[ $b ] <= 0 ) {
		return false;
	}
	return $clicks / $impr < $curve[ $b ] / 2;
}

/** SQL condition of a quick win: the stored flag (keyword table version 3), else the same rule on the stored figures. */
function insightweb_si_quick_sql(): string {
	return function_exists( 'insightweb_kw_ready' ) && insightweb_kw_ready() ? 'quick_win = 1' : 'pos28 BETWEEN ' . (int) insightweb_si_quick_range()[0] . ' AND ' . (int) insightweb_si_quick_range()[1] . ' AND impr28 >= ' . (int) INSIGHTWEB_SI_QUICK_MIN;
}

/**
 * The effective priority: the owner's override, else the calculated one.
 *
 * @param string $alias Table alias with its dot (e.g. "k."), or ''.
 */
function insightweb_si_eff_sql( string $alias = '' ): string {
	return "IF({$alias}priority_override <> '', {$alias}priority_override, {$alias}priority)";
}

/**
 * SQL condition of each keyword view (Keywords tab, Priorities box, check list, exports), so every count uses one rule.
 *
 * @param string $view all, p1, p2, p3, gap, conflict, quick, notranked or entity; '' for the whole map.
 * @return string|array<string, string> The condition of $view (1=0 when unknown), or view => condition.
 */
function insightweb_si_view_sql( string $view = '' ) {
	$eff = insightweb_si_eff_sql();
	$map = array(
		'all'       => '1=1',
		'p1'        => "{$eff} = 'P1'",
		'p2'        => "{$eff} = 'P2'",
		'p3'        => "{$eff} = 'P3'",
		'gap'       => "status = 'gap'",
		'conflict'  => "status = 'conflict'",
		'quick'     => insightweb_si_quick_sql(),
		'decided'   => 'dismissed = 1',
		'notranked' => 'roles & ' . (int) INSIGHTWEB_SI_ROLE_TRACKED . " AND impr28 = 0 AND LOCATE('{', label) = 0", // Directory patterns are not searched; no % here, as views pass through prepare().
		'entity'    => 'entity = 1',
	);
	return '' === $view ? $map : ( $map[ $view ] ?? '1=0' );
}

/**
 * Priority, status and suggested action of one keyword (used by the daily calculation and by the dry run).
 *
 * @param int|null   $trends   Trends index.
 * @param int        $impr     Search Console impressions, 28 days.
 * @param float|null $pos28    Search Console position, 28 days.
 * @param float|null $live     Latest live-check position.
 * @param string[]   $owners   Paths of the pages that own the keyword.
 * @param bool       $has_page Some page owns or carries it.
 * @param array      $top      [path, impressions] of the page Google showed most.
 * @param array      $ctx      label (search phrase), sourcing (already a Sourcing keyword), quality (paths
 *                             flagged for page quality, as path => true), main (the owners that are not News items
 *                             or archives; all owners when missing), shown_minor (the shown page is a News item or
 *                             an archive).
 * @return array{priority: string, status: string, action: string, conflict: bool, pos: float|null, owners: string[], shown: string}
 */
function insightweb_si_decide( ?int $trends, int $impr, ?float $pos28, ?float $live, array $owners, bool $has_page, array $top, array $ctx = array() ): array {
	// Position: the live check, or Search Console when it has figures newer than the check (plan §7).
	$pos   = null !== $pos28 ? $pos28 : $live;
	$shown = (string) ( $top[0] ?? '' );
	// Owners still in their grace period (ctx young) are not judged. A conflict needs an owner that ranks (ctx ranking: it
	// has impressions): either two owners rank, or another page beats the owner that ranks. Two owner pages with no owner
	// ranking yet are a different status, 'owners-unranked' (no owner ranks yet), not a conflict. Without ctx ranking (the
	// dry run) the owners stand in for it.
	$young   = (array) ( $ctx['young'] ?? array() );
	$main    = array_values( array_diff( (array) ( $ctx['main'] ?? $owners ), $young ) );
	$ranking = (array) ( $ctx['ranking'] ?? $owners );
	// News items and archives share topic phrases by nature, so only other pages count as two owners. When only News
	// items or archives own it, Google showing another News item or archive is no conflict either.
	$conflict = $ranking && (
		count( $main ) > 1
		|| ( '' !== $shown && (int) ( $top[1] ?? 0 ) >= INSIGHTWEB_SI_QUICK_MIN && ! in_array( $shown, $owners, true ) && ( $main || empty( $ctx['shown_minor'] ) ) && ! insightweb_si_same_subject( $shown, $owners ) ) // the owner's own Directory type or Library item is no conflict
	);
	$unranked = ! $conflict && ! $ranking && count( $main ) > 1; // two owner pages, and none of them ranks yet
	$priority = insightweb_si_priority( $trends, $impr, $pos, $has_page );
	$status   = $conflict ? 'conflict' : ( $unranked ? 'owners-unranked' : ( $has_page ? 'has-page' : ( 'P2' === $priority ? 'gap' : '' ) ) );
	$label    = (string) ( $ctx['label'] ?? '' );
	$page     = $owners ? $owners[0] : $shown;
	$action   = '';
	// One action per keyword, the first that applies (plan §7).
	if ( $conflict ) {
		$action = 'fix-conflict';
	} elseif ( 'P2' === $priority ) {
		$action = insightweb_si_gap_action( $label ); // A content gap, with the page type that fits it.
	} elseif ( insightweb_si_quick_win( $pos, $impr ) ) {
		$action = $has_page ? 'guide-update' : 'add-secondary';
	} elseif ( $impr > 0 && '' !== $page && isset( $ctx['quality'][ $page ] ) ) {
		$action = 'page-quality'; // Searchers land on a page flagged by Clarity or PageSpeed.
	} elseif ( ! $has_page && $impr >= INSIGHTWEB_SI_QUICK_MIN && insightweb_si_is_question( $label ) ) {
		$action = 'faq-answer';
	} elseif ( ! $has_page && $impr >= INSIGHTWEB_SI_QUICK_MIN && insightweb_si_is_news( $label ) ) {
		$action = 'news-explainer';
	} elseif ( $impr >= INSIGHTWEB_SI_QUICK_MIN && empty( $ctx['sourcing'] ) && insightweb_path_in( $shown, insightweb_si_news_paths() ) && insightweb_si_is_news( $label ) ) {
		$action = 'sourcing'; // Our news items already show for it: more of them would help.
	}
	return compact( 'priority', 'status', 'action', 'conflict', 'pos', 'owners', 'shown', 'unranked' );
}

/**
 * Whether the shown page is the owner's own subject: a Directory place × type page whose type is the slug of an owning
 * tag or category (/directory/region/city/type-slug/ for /tag/type-slug/), or a Library item an
 * owning guide lists by hand (owner, 10 Nov 2026).
 *
 * @param string   $shown  Path Google showed most.
 * @param string[] $owners Owner paths.
 */
function insightweb_si_same_subject( string $shown, array $owners ): bool {
	$cfg = insightweb_si_subject_paths();
	// An old address that redirects to the current one counts as the current one.
	$is_lib = false;
	foreach ( $cfg['library_old'] as $from => $to ) {
		if ( '' !== (string) $from && 0 === strpos( $shown, (string) $from ) ) {
			$shown  = (string) $to . substr( $shown, strlen( (string) $from ) );
			$is_lib = true;
			break;
		}
	}
	if ( $is_lib || insightweb_path_in( $shown, $cfg['library'] ) ) {
		return insightweb_si_library_of_owner( $shown, $owners );
	}
	$m = null;
	foreach ( $cfg['listing'] as $prefix ) {
		if ( preg_match( '#^' . preg_quote( (string) $prefix, '#' ) . '[^/]+/(?:[^/]+/)?([a-z0-9-]+)/$#', $shown, $found ) ) {
			$m = $found;
			break;
		}
	}
	if ( null === $m ) {
		return false;
	}
	foreach ( $owners as $o ) {
		if ( preg_match( '#^/(?:tag|category)/' . preg_quote( $m[1], '#' ) . '/$#', (string) $o ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The address families of the owner's-own-subject check. Filter insightweb_si_subject_paths returns library (prefixes of
 * the Library items), library_old (an old prefix => the current prefix it redirects to) and listing (prefixes of the
 * Directory place x type pages, as /prefix/{place}/{optional second place}/{type}/). Default: the archive of the library
 * type if the site has one; nothing else.
 *
 * @return array{library: string[], library_old: array<string,string>, listing: string[]}
 */
function insightweb_si_subject_paths(): array {
	$lib = insightweb_role_archive_path( 'library' );
	$set = apply_filters(
		'insightweb_si_subject_paths',
		array(
			'library'     => '' !== $lib ? array( $lib ) : array(),
			'library_old' => array(),
			'listing'     => array(),
		)
	);
	$set = is_array( $set ) ? $set : array();
	return array(
		'library'     => array_values( array_filter( array_map( 'strval', (array) ( $set['library'] ?? array() ) ), 'strlen' ) ),
		'library_old' => array_map( 'strval', (array) ( $set['library_old'] ?? array() ) ),
		'listing'     => array_values( array_filter( array_map( 'strval', (array) ( $set['listing'] ?? array() ) ), 'strlen' ) ),
	);
}

/**
 * Whether the shown Library item is one an owning guide lists by hand as its Library item. A site that does this names the
 * guide address prefix and the post meta key that lists the items, with the filter insightweb_si_library_link (array with
 * owner_prefix and meta_key); without it no item counts.
 *
 * @param string   $shown  Library path Google showed most.
 * @param string[] $owners Owner paths.
 */
function insightweb_si_library_of_owner( string $shown, array $owners ): bool {
	$link   = apply_filters( 'insightweb_si_library_link', array() );
	$prefix = is_array( $link ) ? (string) ( $link['owner_prefix'] ?? '' ) : '';
	$key    = is_array( $link ) ? (string) ( $link['meta_key'] ?? '' ) : '';
	if ( '' === $prefix || '' === $key ) {
		return false;
	}
	$lib = (int) url_to_postid( home_url( $shown ) );
	if ( ! $lib ) {
		return false;
	}
	foreach ( $owners as $o ) {
		if ( 0 !== strpos( (string) $o, $prefix ) ) {
			continue;
		}
		$guide = (int) url_to_postid( home_url( (string) $o ) );
		if ( $guide && in_array( $lib, array_map( 'intval', (array) get_post_meta( $guide, $key ) ), true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a path is a News item or a term archive (tag, category, or another archive in $archives).
 *
 * @param string $path     Site path.
 * @param array  $archives Term archive paths without a trailing slash, as path => true.
 */
function insightweb_si_is_minor_path( string $path, array $archives ): bool {
	return insightweb_path_in( $path, insightweb_si_news_paths() ) || 0 === strpos( $path, '/tag/' ) || 0 === strpos( $path, '/category/' ) || isset( $archives[ untrailingslashit( $path ) ] );
}

/**
 * What insightweb_si_decide() needs to know about a keyword besides its figures.
 *
 * @param object|array $r       Keyword record (label, roles).
 * @param array        $quality Paths flagged for page quality (insightweb_si_quality_pages()).
 */
function insightweb_si_ctx( $r, array $quality ): array {
	$r = (object) $r;
	return array(
		'label'    => (string) $r->label,
		'sourcing' => (bool) ( (int) $r->roles & INSIGHTWEB_SI_ROLE_SOURCING ),
		'quality'  => $quality,
	);
}

/**
 * Write (insert or replace) one keyword's score-store row, keyed by keyword id. The store is InsightWeb's own table
 * (wp_insightweb_scores); the shared keyword table is not touched.
 *
 * @param int                  $id  Keyword id.
 * @param array<string, mixed> $row insightweb_si_score_row() columns (score, the four parts, recommended, focus_health), and optionally the kr_* model columns (insightweb_si_kr_store_columns(); NULL stays NULL = not computed yet).
 * @return void
 */
function insightweb_si_score_set( int $id, array $row ): void {
	global $wpdb;
	foreach ( array_keys( $row ) as $k ) { // a kr_ key that is not a column of the table would fail the write
		if ( 0 === strpos( (string) $k, 'kr_' ) && ! in_array( $k, insightweb_si_kr_store_keys(), true ) ) {
			unset( $row[ $k ] );
		}
	}
	$row['kw_id']   = $id;
	$row['updated'] = insightweb_si_now();
	$wpdb->replace( insightweb_si_table( 'scores' ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Recalculate every keyword record, and write each keyword's score store.
 *
 * @return array Counts by priority and status.
 */
function insightweb_si_compute(): array {
	global $wpdb;
	$k   = insightweb_si_table( 'keywords' );
	$o   = insightweb_si_table( 'obs' );
	$p   = insightweb_si_table( 'kw_pages' );
	$tz  = wp_timezone();
	$end = ( new DateTimeImmutable( 'today', $tz ) )->modify( '-1 day' );
	$s28 = $end->modify( '-27 days' )->format( 'Y-m-d' );
	$s56 = $end->modify( '-55 days' )->format( 'Y-m-d' );
	$e56 = $end->modify( '-28 days' )->format( 'Y-m-d' );
	$e28 = $end->format( 'Y-m-d' );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only.
	$now28 = $wpdb->get_results( $wpdb->prepare( "SELECT kw_id, SUM(clicks) c, SUM(impr) i, SUM(pos * impr) / NULLIF(SUM(impr), 0) p FROM %i WHERE src = 'gsc' AND metric = 'q' AND period = 'day' AND d BETWEEN %s AND %s GROUP BY kw_id", $o, $s28, $e28 ), OBJECT_K );
	$prev  = $wpdb->get_results( $wpdb->prepare( "SELECT kw_id, SUM(impr) i, SUM(pos * impr) / NULLIF(SUM(impr), 0) p FROM %i WHERE src = 'gsc' AND metric = 'q' AND period = 'day' AND d BETWEEN %s AND %s GROUP BY kw_id", $o, $s56, $e56 ), OBJECT_K );
	// Every page Google showed for each query over 28 days (the page shown most, and all candidate pages for the
	// canonical-owner pass), with clicks and the impression-weighted position.
	$top   = $wpdb->get_results( $wpdb->prepare( "SELECT kw_id, page, SUM(impr) i, SUM(clicks) c, SUM(pos * impr) / NULLIF(SUM(impr), 0) p FROM %i WHERE src = 'gsc' AND metric = 'qp' AND period = 'day' AND d BETWEEN %s AND %s GROUP BY kw_id, page ORDER BY kw_id, i DESC", $o, $s28, $e28 ) );
	$live  = $wpdb->get_results( $wpdb->prepare( "SELECT o.kw_id, o.value, o.txt, o.d FROM %i o JOIN (SELECT kw_id, MAX(d) d FROM %i WHERE src = 'live' AND metric = 'position' GROUP BY kw_id) l ON l.kw_id = o.kw_id AND l.d = o.d WHERE o.src = 'live' AND o.metric = 'position'", $o, $o ), OBJECT_K );
	$trend = $wpdb->get_results( $wpdb->prepare( "SELECT o.kw_id, o.value FROM %i o JOIN (SELECT kw_id, MAX(d) d FROM %i WHERE src = 'trends' AND metric = 'index' GROUP BY kw_id) l ON l.kw_id = o.kw_id AND l.d = o.d WHERE o.src = 'trends' AND o.metric = 'index'", $o, $o ), OBJECT_K );
	$links = $wpdb->get_results( $wpdb->prepare( 'SELECT kw_id, obj_type, obj_id, path, role, src FROM %i', $p ) );
	$qw    = function_exists( 'insightweb_kw_ready' ) && insightweb_kw_ready(); // the quick_win column (keyword table version 3)
	$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, label, topic, roles, priority, priority_override, status, action, page, impr28, clicks28, pos28, pos_prev, live_pos, live_txt, live_date, trends' . ( $qw ? ', quick_win, dismissed, disposition_fig' : '' ) . ' FROM %i', $k ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- a fixed column name, no input
	// Score inputs: the volume per keyword (Keyword Planner import or Glimpse, glimpse.php), picked by the one volume rule
	// (volume.php, F5: the newest dated month, Keyword Planner wins a same-date tie, undated left out; the score takes its 28-day figure),
	// and the rising growth, for the score store.
	$vol_rows = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT kw_id, src, d, value FROM %i WHERE src IN ('kp', 'glimpse') AND metric = 'volume'", $o ) ) as $v ) {
		$vol_rows[ (int) $v->kw_id ][] = array( 'src' => (string) $v->src, 'd' => (string) $v->d, 'value' => null === $v->value ? null : (float) $v->value );
	}
	$vol_excluded = array(); // kw_id => the figures volume.php left out (volume_undated).
	$vol = array(); // kw_id => the pick (volume_28d, monthly, source, date) of insightweb_si_volume_28d().
	foreach ( $vol_rows as $kw => $list ) {
		$res = insightweb_si_volume_pick( $list );
		if ( null !== $res['pick'] ) {
			$vol[ $kw ] = $res['pick'];
		}
		if ( $res['excluded'] ) {
			$vol_excluded[ $kw ] = $res['excluded']; // undated figures: left out of the score, kept for the audit column
		}
	}
	// The model's run-wide inputs (Keyword Rank): which sources worked this run, and the site's click-rate curve.
	$kr_avail = insightweb_si_kr_availability_now();
	// The drop-out record of each keyword (F1), read before the rows are replaced.
	$kr_prev  = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kw_id, kr_prev_cohort, kr_prev_pos, kr_prev_at FROM %i', insightweb_si_table( 'scores' ) ), ARRAY_A ) as $pr ) {
		$kr_prev[ (int) $pr['kw_id'] ] = array( 'cohort' => $pr['kr_prev_cohort'], 'pos' => $pr['kr_prev_pos'], 'at' => $pr['kr_prev_at'] );
	}
	$kr_curve = insightweb_si_ctr_curve();
	$growth = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kw_id, MAX(growth) g FROM %i WHERE kw_id > 0 GROUP BY kw_id', insightweb_si_table( 'rising' ) ) ) as $g ) {
		$growth[ (int) $g->kw_id ] = null === $g->g ? null : (float) $g->g;
	}
	// phpcs:enable

	// An old address counts as the page it redirects to (plan §12, phase 2), so a redirected URL is no conflict.
	$by_page = array(); // kw_id => final path => impressions.
	$cand    = array(); // kw_id => final path => [impr, clicks, pos*impr] for the canonical-owner pass (Part 6).
	foreach ( (array) $top as $t ) {
		$final                      = insightweb_si_final_path( (string) $t->page );
		$kwid                       = (int) $t->kw_id;
		$by_page[ $kwid ][ $final ] = ( $by_page[ $kwid ][ $final ] ?? 0 ) + (int) $t->i;
		$c                          = $cand[ $kwid ][ $final ] ?? array( 0, 0, 0.0 );
		$cand[ $kwid ][ $final ]    = array( $c[0] + (int) $t->i, $c[1] + (int) $t->c, $c[2] + ( null === $t->p ? 0.0 : (float) $t->p * (int) $t->i ) );
	}
	$top_page = array();
	foreach ( $by_page as $kw => $pages ) {
		arsort( $pages );
		$top_page[ $kw ] = array( (string) key( $pages ), (int) current( $pages ) );
	}
	// Candidate pages per keyword as flat rows for insightweb_si_canonical_owner() (position = weighted average; type by path).
	$cands = array();
	foreach ( $cand as $kw => $pages ) {
		foreach ( $pages as $path => $m ) {
			$cands[ $kw ][] = array(
				'path'      => (string) $path,
				'impr'      => (int) $m[0],
				'clicks'    => (int) $m[1],
				'pos'       => $m[0] > 0 ? round( $m[2] / $m[0], 1 ) : null,
				'post_type' => '',
			);
		}
	}
	$owners   = array(); // kw_id => owning paths (focus primaries and keyword-map pages).
	$main     = array(); // kw_id => owning paths that are not News items or archives.
	$fits     = array(); // kw_id => true when some page owns or carries it.
	$archives = array(); // term archive paths => true.
	foreach ( (array) $links as $l ) {
		if ( 'term' === $l->obj_type && '' !== $l->path ) {
			$archives[ untrailingslashit( insightweb_si_final_path( $l->path ) ) ] = true;
		}
	}
	foreach ( (array) $links as $l ) {
		if ( in_array( $l->role, array( 'owner', 'secondary' ), true ) ) {
			$fits[ $l->kw_id ] = true;
		}
		if ( 'owner' === $l->role && 0 === strpos( $l->path, '/' ) && false === strpos( $l->path, '{' ) ) { // Real paths only: map labels and patterns are not compared.
			$final                         = insightweb_si_final_path( $l->path );
			$owners[ $l->kw_id ][ $final ] = true;
			if ( 'term' !== $l->obj_type && ! insightweb_si_is_minor_path( $final, $archives ) ) {
				$main[ $l->kw_id ][ $final ] = true;
			}
		}
	}

	// Owner pages published within the grace period (owner-age.php): not judged for conflicts until a full window has passed.
	$young = insightweb_si_young_owners( (array) $links, insightweb_si_owner_grace_days() );

	$quality = insightweb_si_quality_pages();
	$styp    = insightweb_si_sourcing_types(); // topic => sourcing type, from SourceWeb (empty when absent).
	$store   = insightweb_si_ready();          // the score store exists (schema version 3).
	$count   = array();
	foreach ( (array) $rows as $r ) {
		$id       = (int) $r->id;
		$impr     = (int) ( $now28[ $id ]->i ?? 0 );
		$clicks   = (int) ( $now28[ $id ]->c ?? 0 );
		$pos28    = isset( $now28[ $id ] ) && null !== $now28[ $id ]->p ? round( (float) $now28[ $id ]->p, 1 ) : null;
		$posprev  = isset( $prev[ $id ] ) && null !== $prev[ $id ]->p ? round( (float) $prev[ $id ]->p, 1 ) : null;
		$lv       = $live[ $id ] ?? null;
		$trends   = isset( $trend[ $id ] ) ? (int) $trend[ $id ]->value : null;
		$tp       = $top_page[ $id ] ?? array( '', 0 );
		$ctx      = insightweb_si_ctx( $r, $quality ) + array(
			'main'        => array_keys( $main[ $id ] ?? array() ),
			'shown_minor' => insightweb_si_is_minor_path( $tp[0], $archives ),
			'young'       => array_keys( $young[ $id ] ?? array() ),
			'ranking'     => insightweb_si_ranking_owners( $cands[ $id ] ?? array(), array_keys( $owners[ $id ] ?? array() ), array_keys( $young[ $id ] ?? array() ) ),
		);
		$d        = insightweb_si_decide( $trends, $impr, $pos28, $lv && null !== $lv->value ? (float) $lv->value : null, array_keys( $owners[ $id ] ?? array() ), ! empty( $fits[ $id ] ), $tp, $ctx );
		$priority = $d['priority'];
		$status   = $d['status'];
		$action   = $d['action'];
		$own      = $d['owners'];
		$shown    = $d['shown'];
		$page     = $own ? $own[0] : $shown;
		$set      = array(
			'priority'  => $priority,
			'status'    => $status,
			'action'    => $action,
			'page'      => mb_substr( $page, 0, 255 ),
			'impr28'    => $impr,
			'clicks28'  => $clicks,
			'pos28'     => $pos28,
			'pos_prev'  => $posprev,
			'live_pos'  => $lv && null !== $lv->value ? (float) $lv->value : null,
			'live_txt'  => $lv ? mb_substr( (string) $lv->txt, 0, 16 ) : '',
			'live_date' => $lv ? $lv->d : null,
			'trends'    => $trends,
		);
		if ( $qw ) {
			$set['quick_win'] = insightweb_si_quick_win( $d['pos'], $impr ) ? 1 : 0;
		}
		// F6/F10: the Search Console 28-day position is primary only while Search Console is available. Not connected (switched off or
		// disconnected), the rows it stored earlier are not this run's figure, so the live position is used (or none). A failed run keeps
		// the stored position, which the model reads as Opportunity Missing (the owner's rule for a failed position source).
		$kr_sc_pos = null !== ( $now28[ $id ]->p ?? null ) && 'not_connected' !== ( $kr_avail['gsc'] ?? 'not_connected' ) ? (float) $now28[ $id ]->p : null;
		if ( $store ) {
			$kr_pos = null !== $kr_sc_pos ? $kr_sc_pos : ( $lv && null !== $lv->value ? (float) $lv->value : null ); // the position the model uses (Search Console only while connected), before the one-decimal rounding
			$srow = insightweb_si_score_row(
				array(
					'impr'     => $impr,
					'pos'      => $d['pos'],
					// The Keyword Rank model's inputs (G4). A keyword with no Search Console row has no impressions or clicks figure (null, not 0).
					'kr'       => array(
						'pos'      => null !== $kr_sc_pos ? $kr_sc_pos : ( $lv && null !== $lv->value ? (float) $lv->value : null ), // before the one-decimal rounding
						'pos_from' => null !== $kr_sc_pos ? 'search_console' : ( $lv && null !== $lv->value ? 'live' : null ),
						'impr'     => isset( $now28[ $id ] ) ? $impr : null,
						'clicks'   => isset( $now28[ $id ] ) ? $clicks : null,
						'growth'   => $growth[ $id ] ?? null,
						'trends'   => $trends,
						'volume'   => isset( $vol[ $id ] ) ? (float) $vol[ $id ]['volume_28d'] : null,
						'curve'    => $kr_curve,
						'avail'    => $kr_avail,
						'ctx'      => array(
							'input_from'    => $s28,
							'pos'           => $kr_pos,
							'prev'          => $kr_prev[ $id ] ?? null,
							'input_to'      => $e28,
							'volume_source'   => isset( $vol[ $id ] ) ? $vol[ $id ]['source'] : null,
							'volume_excluded' => $vol_excluded[ $id ] ?? array(),
						),
					),
					'has_page' => ! empty( $fits[ $id ] ),
					'roles'    => (int) $r->roles,
					'topic'    => (string) $r->topic,
					'is_minor' => ! empty( $ctx['shown_minor'] ),
				),
				$styp
			);
			// Canonical owner (Part 6): the page that should own the keyword across the pages it ranks for, plus a flag.
			$own                = insightweb_si_canonical_owner( $cands[ $id ] ?? array(), insightweb_si_query_intent( (string) $r->label ) );
			$owner_path         = $own['owner'] ? (string) ( $own['owner']['path'] ?? '' ) : '';
			$srow['owner_path'] = mb_substr( $owner_path, 0, 255 );
			$srow['owner_type'] = '' !== $owner_path ? insightweb_si_page_class( $owner_path, '' ) : '';
			$srow['owner_flag'] = (string) $own['flag'];
			insightweb_si_score_set( $id, $srow );
		}
		// A decided keyword stays decided unless its figures change materially (the recommendations' test, keyword-disposition.php).
		if ( isset( $r->dismissed ) && (int) $r->dismissed ) {
			insightweb_kw_daily_decision( (int) $id, $r, (int) $impr, null === $pos28 ? null : (float) $pos28, (string) $status, $set );
		}
		$changed = false;
		foreach ( $set as $col => $val ) {
			$old = $r->$col;
			if ( null === $val ? null !== $old : ( null === $old || (string) $old !== (string) $val ) ) {
				// Floats come back from MySQL as strings such as "6.4": compare as numbers.
				if ( null !== $val && null !== $old && is_numeric( $val ) && is_numeric( $old ) && abs( (float) $old - (float) $val ) < 0.05 ) {
					continue;
				}
				$changed = true;
				break;
			}
		}
		if ( $changed ) {
			$set['updated'] = insightweb_si_now();
			if ( false === $wpdb->update( $k, $set, array( 'id' => $id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$count['failed'] = ( $count['failed'] ?? 0 ) + 1;
				if ( empty( $count['errors'] ) ) {
					$count['errors'] = array( __( 'Some keyword records could not be updated: ', 'insightweb' ) . $wpdb->last_error );
				}
			}
		}
		$eff                                 = $r->priority_override ? $r->priority_override : $priority;
		$count[ $eff ]                       = ( $count[ $eff ] ?? 0 ) + 1;
		$count[ $status ? $status : 'none' ] = ( $count[ $status ? $status : 'none' ] ?? 0 ) + 1;
	}
	return $count;
}
