<?php
/**
 * The SEO Score: one 0 to 100 number per page, built from six cohorts (SEO-C1 to SEO-C6), as approved on the Notion
 * page "SEO Score" (owner, 2 Dec 2026, with the 3 Dec 2026 rules). Pure PHP, no WordPress, so tests/SeoScoreTest.php
 * runs it. Every number below comes from that page; none is tuned here.
 *
 * Four states for every check:
 * - a number from 0 to 100: checked (pass, partial or fail; a field that was read and is empty is a fail, 0);
 * - NA: not applicable, left out of the score and of coverage;
 * - MISSING: should exist but the source was not read or failed, left out of the score and lowers coverage.
 *
 * Cohort = weighted mean of its scored checks. SEO Score = weighted mean of the cohorts that have data. Page coverage =
 * the cohort coverages averaged with the cohort weights, over the cohorts that apply. Below the minimum coverage the page
 * shows "not enough data". Gates (noindex, robots.txt, 4xx/5xx) come first and show a label instead of a score.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The SEO Score model. */
final class RankWeb_Seo_Score {

	/** Check state: not applicable. */
	const NA = 'na';

	/** Check state: should exist, source not read. */
	const MISSING = 'missing';

	/** Page statuses. */
	const SCORED         = 'scored';
	const NOT_INDEXABLE  = 'not_indexable';
	const REDIRECTS      = 'redirects';
	const REMOVED        = 'removed';
	const NOT_ENOUGH     = 'not_enough_data';

	/** Minimum page coverage, percent (Decision 4). */
	const MIN_COVERAGE = 60;

	/** The version of these weights, stored with every score so a run can be told from a later one. */
	const WEIGHTS_VERSION = '2026-12-02';

	/**
	 * Cohort weights. A: First Page Sage 2026 mapped (approved, Decision 1). B: judgment, kept for the weight check.
	 *
	 * @return array<string,array<string,int>>
	 */
	public static function cohort_weights(): array {
		return array(
			'A' => array(
				'C1' => 67,
				'C2' => 8,
				'C3' => 0,
				'C4' => 19,
				'C5' => 0,
				'C6' => 6,
			),
			'B' => array(
				'C1' => 35,
				'C2' => 25,
				'C3' => 10,
				'C4' => 15,
				'C5' => 10,
				'C6' => 5,
			),
		);
	}

	/**
	 * Check weights inside each cohort (C1: check B, approved Decision 2). A weight of 0 means "show it, do not score it".
	 *
	 * @return array<string,array<string,int>>
	 */
	public static function check_weights(): array {
		return array(
			'C1' => array(
				'title'         => 25,
				'description'   => 8,
				'kw_early_body' => 12,
				'kw_subheading' => 12,
				'length'        => 5,
				'images_alt'    => 8,
				'readability'   => 10,
				'url'           => 4,
				'freshness'     => 10,
				'share'         => 6,
				'kw_density'    => 0,
				'title_extras'  => 0,
			),
			'C2' => array(
				'cwv'             => 30,
				'indexed'         => 20,
				'canonical'       => 20,
				'sitemap'         => 10,
				'structured_data' => 10,
				'images'          => 5,
				'https_mobile'    => 5,
			),
			'C4' => array(
				'not_orphan'     => 30,
				'links_fine'     => 20,
				'links_out'      => 15,
				'anchor'         => 15,
				'depth'          => 10,
				'external'       => 10,
				'too_many_links' => 0,
			),
			'C5' => array(
				'snippet'     => 25,
				'citability'  => 25,
				'ai_summary'  => 20,
				'takeaways'   => 10,
				'schema_type' => 10,
				'aeo'         => 10,
			),
			'C6' => array(
				'review'     => 30,
				'overlap'    => 20,
				'disclosure' => 15,
				'author'     => 15,
				'scale'      => 10,
				'ai_images'  => 10,
			),
		);
	}

	/**
	 * SEO-C3 rule weights by Accessibility Checker severity: weight => number of rules (11 + 16 + 8; maximum 246).
	 *
	 * @return array<int,int>
	 */
	public static function c3_rules(): array {
		return array(
			10 => 11,
			7  => 16,
			3  => 8,
		);
	}

	/**
	 * One cohort.
	 *
	 * @param array<string,mixed> $results check => number | NA | MISSING (a check not named is MISSING).
	 * @param array<string,int>   $weights Check weights.
	 * @return array{score:?float,coverage:?float,applies:float} coverage null: the cohort does not apply.
	 */
	public static function cohort( array $results, array $weights ): array {
		$applies = 0.0;
		$data    = 0.0;
		$sum     = 0.0;
		foreach ( $weights as $check => $w ) {
			if ( $w <= 0 ) {
				continue;
			}
			$v = $results[ $check ] ?? self::MISSING;
			if ( self::NA === $v ) {
				continue;
			}
			$applies += $w;
			if ( self::MISSING === $v || ! is_numeric( $v ) ) {
				continue;
			}
			$data += $w;
			$sum  += $w * max( 0.0, min( 100.0, (float) $v ) );
		}
		if ( $applies <= 0 ) {
			return array(
				'score'    => null,
				'coverage' => null,
				'applies'  => 0.0,
			);
		}
		return array(
			'score'    => $data > 0 ? $sum / $data : null,
			'coverage' => $data / $applies * 100,
			'applies'  => $applies,
		);
	}

	/**
	 * SEO-C3: the weighted pass share of the Accessibility Checker rules.
	 *
	 * @param array<int,int> $failed  Severity weight => rules that failed.
	 * @param bool           $scanned Whether the page was scanned (not scanned: no data).
	 * @param array<int,int> $na      Severity weight => rules not applicable to the page.
	 * @return array{score:?float,coverage:?float,applies:float}
	 */
	public static function c3( array $failed, bool $scanned = true, array $na = array() ): array {
		if ( ! $scanned ) {
			return array(
				'score'    => null,
				'coverage' => 0.0,
				'applies'  => 1.0,
			);
		}
		$total = 0.0;
		foreach ( self::c3_rules() as $w => $n ) {
			$total += $w * max( 0, $n - (int) ( $na[ $w ] ?? 0 ) );
		}
		$lost = 0.0;
		foreach ( $failed as $w => $n ) {
			$lost += (int) $w * (int) $n;
		}
		return array(
			'score'    => $total > 0 ? max( 0.0, ( $total - $lost ) / $total * 100 ) : null,
			'coverage' => 100.0,
			'applies'  => 1.0,
		);
	}

	/**
	 * The score of one page.
	 *
	 * @param array  $page   gate ('' | 'noindex' | 'robots' | 'error' | 'redirect' | 'removed' | 'missing'), checks (cohort
	 *                       => check => value), c3 ( { failed, scanned, na } or absent).
	 * @param string $option 'A' (approved) or 'B' (for the weight check).
	 * @param array|null $cohort_weights Override (the weight check moves them).
	 * @param array|null $check_weights  Override.
	 * @param float|null $min_coverage   Override.
	 * @return array{status:string,score:?int,exact:?float,coverage:?int,coverage_exact:?float,cohorts:array}
	 */
	public static function page( array $page, string $option = 'A', ?array $cohort_weights = null, ?array $check_weights = null, ?float $min_coverage = null ): array {
		$none = array(
			'score'          => null,
			'exact'          => null,
			'coverage'       => null,
			'coverage_exact' => null,
			'cohorts'        => array(),
		);
		$gate = (string) ( $page['gate'] ?? '' );
		if ( in_array( $gate, array( 'noindex', 'robots', 'error' ), true ) ) {
			return array( 'status' => self::NOT_INDEXABLE ) + $none;
		}
		if ( 'redirect' === $gate ) {
			return array( 'status' => self::REDIRECTS ) + $none;
		}
		if ( 'removed' === $gate ) {
			return array( 'status' => self::REMOVED ) + $none;
		}
		if ( 'missing' === $gate ) {
			return array( 'status' => self::NOT_ENOUGH ) + $none;
		}

		$weights = $cohort_weights ?? self::cohort_weights()[ 'B' === $option ? 'B' : 'A' ];
		$cw      = $check_weights ?? self::check_weights();
		$min     = $min_coverage ?? (float) self::MIN_COVERAGE;

		$out = array();
		foreach ( array( 'C1', 'C2', 'C4', 'C5', 'C6' ) as $c ) {
			$out[ $c ] = self::cohort( (array) ( $page['checks'][ $c ] ?? array() ), $cw[ $c ] );
		}
		if ( isset( $page['c3'] ) && is_array( $page['c3'] ) ) {
			$out['C3'] = self::c3( (array) ( $page['c3']['failed'] ?? array() ), (bool) ( $page['c3']['scanned'] ?? true ), (array) ( $page['c3']['na'] ?? array() ) );
		} else {
			$out['C3'] = array(
				'score'    => null,
				'coverage' => null,
				'applies'  => 0.0,
			);
		}
		ksort( $out );

		$num     = 0.0;
		$den     = 0.0;
		$cov_num = 0.0;
		$cov_den = 0.0;
		foreach ( $out as $c => $r ) {
			$w = (float) ( $weights[ $c ] ?? 0 );
			if ( null === $r['coverage'] || $w <= 0 ) { // the cohort does not apply, or weighs 0 (shown, not scored).
				continue;
			}
			$cov_num += $w * $r['coverage'];
			$cov_den += $w;
			if ( null !== $r['score'] ) {
				$num += $w * $r['score'];
				$den += $w;
			}
		}
		$coverage = $cov_den > 0 ? $cov_num / $cov_den : 0.0;
		if ( $den <= 0 || $coverage < $min ) {
			return array(
				'status'         => self::NOT_ENOUGH,
				'score'          => null,
				'exact'          => null,
				'coverage'       => (int) self::round( $coverage ),
				'coverage_exact' => $coverage,
				'cohorts'        => $out,
			);
		}
		$exact = $num / $den;
		return array(
			'status'         => self::SCORED,
			'score'          => (int) self::round( $exact ),
			'exact'          => $exact,
			'coverage'       => (int) self::round( $coverage ),
			'coverage_exact' => $coverage,
			'cohorts'        => $out,
		);
	}

	/**
	 * Round half up on the exact decimal result, the same on every PHP version (a binary 57.4999999 still reads 57.5).
	 *
	 * @param float $x A value of 0 or more.
	 */
	public static function round( float $x ): float {
		return floor( round( $x, 6 ) + 0.5 );
	}

	/**
	 * Gate for a page from what was read (null: not read).
	 *
	 * @param bool|null $noindex Noindex on the page.
	 * @param bool|null $robots_blocked Blocked by robots.txt for the search crawler.
	 * @param int|null  $status HTTP status of the page.
	 * @return string '' (open), 'noindex', 'robots', 'error', 'redirect', 'removed' or 'missing' (a gate input was not read).
	 */
	public static function gate( ?bool $noindex, ?bool $robots_blocked, ?int $status ): string {
		if ( null === $noindex || null === $robots_blocked || null === $status ) {
			return 'missing';
		}
		if ( 301 === $status || 302 === $status || 307 === $status || 308 === $status ) {
			return 'redirect';
		}
		if ( 410 === $status ) {
			return 'removed';
		}
		if ( $status >= 400 ) {
			return 'error';
		}
		if ( $noindex ) {
			return 'noindex';
		}
		return $robots_blocked ? 'robots' : '';
	}

	/* ---------- SEO-C1 · Content and on-page (check B) ---------- */

	/**
	 * The SEO-C1 checks for one page. A field that was read and is empty is a fail (0); a source that was not read is
	 * MISSING. A check with several parts scores all parts or 0; a part that is not applicable drops out.
	 *
	 * @param array $in title, description (what the rendered page prints), keyword (first part of the focus keyword),
	 *                  body (plain text), headings (text of h2 to h6), images (alt text of each image), videos (count),
	 *                  paragraph_words (words per paragraph), has_toc (bool), slug (characters), modified (unix time),
	 *                  now (unix time), share ( { title, description, image_w, image_h } or null: not read), rendered
	 *                  (bool: a rendered type, where length, subheadings and the table of contents do not apply).
	 * @return array<string,float|string>
	 */
	public static function c1( array $in ): array {
		$title    = trim( (string) ( $in['title'] ?? '' ) );
		$desc     = trim( (string) ( $in['description'] ?? '' ) );
		$kw       = self::lower( trim( (string) ( $in['keyword'] ?? '' ) ) );
		$body     = (string) ( $in['body'] ?? '' );
		$rendered = ! empty( $in['rendered'] );
		$out      = array();

		// Title: present, 30 to 60 characters, has the focus keyword.
		$tl               = self::len( $title );
		$out['title']     = self::all( array( $tl > 0, $tl >= 30 && $tl <= 60, '' !== $kw && false !== strpos( self::lower( $title ), $kw ) ) );
		// Description: present, 70 to 160 characters (a 180-character one fails), has the keyword.
		$dl                = self::len( $desc );
		$out['description'] = self::all( array( $dl > 0, $dl >= 70 && $dl <= 160, '' !== $kw && false !== strpos( self::lower( $desc ), $kw ) ) );

		// Focus keyword used early (first 10 % of the text) and in the body.
		$lower_body          = self::lower( $body );
		$early               = function_exists( 'mb_substr' ) ? mb_substr( $lower_body, 0, (int) ceil( self::len( $body ) * 0.1 ) ) : substr( $lower_body, 0, (int) ceil( strlen( $body ) * 0.1 ) );
		$out['kw_early_body'] = self::all( array( '' !== $kw && false !== strpos( $early, $kw ), '' !== $kw && false !== strpos( $lower_body, $kw ) ) );

		// Keyword in a subheading, and content length: not applicable for rendered types.
		if ( $rendered ) {
			$out['kw_subheading'] = self::NA;
			$out['length']        = self::NA;
		} else {
			$found = false;
			foreach ( (array) ( $in['headings'] ?? array() ) as $h ) {
				if ( '' !== $kw && false !== strpos( self::lower( (string) $h ), $kw ) ) {
					$found = true;
					break;
				}
			}
			$out['kw_subheading'] = $found ? 100.0 : 0.0;
			$out['length']        = self::length_points( self::words( $body ) ) / 8 * 100;
		}

		// Images and video present, keyword in alt text. Rank Math points: assets (capped at 6) + keyword in alt (2) = 8.
		$images = array_values( (array) ( $in['images'] ?? array() ) );
		$videos = (int) ( $in['videos'] ?? 0 );
		$alt_ok = false;
		foreach ( $images as $alt ) {
			if ( '' !== $kw && false !== strpos( self::lower( (string) $alt ), $kw ) ) {
				$alt_ok = true;
				break;
			}
		}
		$n_img                = count( $images );
		$assets               = ( 0 === $n_img ? 0 : ( 1 === $n_img ? 1 : ( 2 === $n_img ? 2 : ( 3 === $n_img ? 4 : 6 ) ) ) ) + ( 0 === $videos ? 0 : ( 1 === $videos ? 1 : 2 ) );
		$out['images_alt']    = ( min( 6, $assets ) + ( $alt_ok ? 2 : 0 ) ) / 8 * 100;

		// Readability: short paragraphs (every paragraph 120 words or fewer) and a table of contents (not applicable for rendered types).
		$short = true;
		foreach ( (array) ( $in['paragraph_words'] ?? array() ) as $n ) {
			if ( (int) $n > 120 ) {
				$short = false;
				break;
			}
		}
		$out['readability'] = self::all( $rendered ? array( $short ) : array( $short, ! empty( $in['has_toc'] ) ) );

		// URL: the keyword in the address and 75 characters or fewer (characters, not bytes).
		$slug    = (string) ( $in['slug'] ?? '' );
		$kw_slug = trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', '-', $kw ), '-' ); // the keyword as it would be written in an address.
		$out['url'] = self::all( array( '' !== $kw_slug && false !== strpos( self::lower( $slug ), $kw_slug ), self::len( $slug ) <= 75, '' !== $slug ) );

		// Freshness: reviewed or updated in the last 12 months.
		$modified = (int) ( $in['modified'] ?? 0 );
		$now      = (int) ( $in['now'] ?? time() );
		if ( $modified > 0 ) {
			$out['freshness'] = ( $now - $modified ) <= 365 * 86400 ? 100.0 : 0.0;
		} else {
			$out['freshness'] = self::MISSING;
		}

		// Share text: title, description and a 1200 x 630 image; not read: MISSING.
		$share = $in['share'] ?? null;
		if ( is_array( $share ) ) {
			$out['share'] = self::all(
				array(
					'' !== trim( (string) ( $share['title'] ?? '' ) ),
					'' !== trim( (string) ( $share['description'] ?? '' ) ),
					(int) ( $share['image_w'] ?? 0 ) >= 1200 && (int) ( $share['image_h'] ?? 0 ) >= 630,
				)
			);
		} else {
			$out['share'] = self::MISSING;
		}

		// Shown, not scored (weight 0): keyword density and title extras are left to the sidebar's hints.
		return $out;
	}

	/** Rank Math's lengthContent points (of 8): 2500 / 2000 / 1500 / 1000 / 600 words. */
	public static function length_points( int $words ): int {
		foreach ( array( 2500 => 8, 2000 => 5, 1500 => 4, 1000 => 3, 600 => 2 ) as $min => $pts ) {
			if ( $words >= $min ) {
				return $pts;
			}
		}
		return 0;
	}

	/* ---------- SEO-C2 · Technical and indexing ---------- */

	/**
	 * Core Web Vitals from field data (75th percentile): each metric a third, good 100, needs improvement 50, poor 0.
	 * Any metric not read: MISSING (never a fail).
	 *
	 * @param float|null $lcp_s LCP in seconds.
	 * @param float|null $inp_ms INP in milliseconds.
	 * @param float|null $cls CLS.
	 * @return float|string
	 */
	public static function cwv( ?float $lcp_s, ?float $inp_ms, ?float $cls ) {
		if ( null === $lcp_s || null === $inp_ms || null === $cls ) {
			return self::MISSING;
		}
		$band = static function ( float $v, float $good, float $poor ): float {
			return $v <= $good ? 100.0 : ( $v > $poor ? 0.0 : 50.0 );
		};
		return ( $band( $lcp_s, 2.5, 4.0 ) + $band( $inp_ms, 200.0, 500.0 ) + $band( $cls, 0.1, 0.25 ) ) / 3;
	}

	/**
	 * Canonical from the address check's verdict (RankWeb_Site_Checks::verdict).
	 *
	 * @param string|null $verdict 'ok', 'temporary', 'chain', 'elsewhere', 'duplicate', 'none', 'error' or null (not read).
	 * @return float|string
	 */
	public static function canonical( ?string $verdict ) {
		if ( null === $verdict || 'error' === $verdict ) {
			return self::MISSING; // an error in the check is a failed source, never a fail of the page.
		}
		if ( 'ok' === $verdict ) {
			return 100.0;
		}
		return in_array( $verdict, array( 'temporary', 'chain' ), true ) ? 50.0 : 0.0;
	}

	/**
	 * Structured data: a valid, allowed type 100; errors or a banned type (FAQPage, HowTo) 0; unset on a type that needs
	 * one 0; unset on a type that needs none: not applicable.
	 *
	 * @param string|null $type       The schema type ('' unset, null not read).
	 * @param bool        $needs_type Whether the page type needs one.
	 * @param bool        $valid      Whether the type is a known type.
	 * @return float|string
	 */
	public static function structured_data( ?string $type, bool $needs_type, bool $valid ) {
		if ( null === $type ) {
			return self::MISSING;
		}
		if ( '' === $type ) {
			return $needs_type ? 0.0 : self::NA;
		}
		if ( in_array( $type, array( 'FAQPage', 'HowTo' ), true ) ) {
			return 0.0;
		}
		return $valid ? 100.0 : 0.0;
	}

	/**
	 * Images: the share of images that have width and height set and, from the second one on (the first is taken to be
	 * above the fold), load lazily, times 100. No images: NA. The size budget is not read here.
	 *
	 * @param array[] $tags One per image, in order: ['sized' => bool, 'lazy' => bool].
	 * @return float|string
	 */
	public static function images( array $tags ) {
		if ( ! $tags ) {
			return self::NA;
		}
		$pass = 0;
		foreach ( array_values( $tags ) as $i => $t ) {
			if ( ! empty( $t['sized'] ) && ( 0 === $i || ! empty( $t['lazy'] ) ) ) {
				++$pass;
			}
		}
		return (float) ( $pass / count( $tags ) * 100 );
	}

	/**
	 * HTTPS and mobile: both 100, one 50, none 0; a part not read: MISSING.
	 *
	 * @param bool|null $https    The page is on https.
	 * @param bool|null $viewport The page has a viewport tag.
	 * @return float|string
	 */
	public static function https_mobile( ?bool $https, ?bool $viewport ) {
		if ( null === $https || null === $viewport ) {
			return self::MISSING;
		}
		return ( ( $https ? 50.0 : 0.0 ) + ( $viewport ? 50.0 : 0.0 ) );
	}

	/* ---------- SEO-C4 · Links ---------- */

	/**
	 * The SEO-C4 checks from one row of the link audit (null: the audit has not run for this page).
	 *
	 * @param array|null $row links_in, links_out, depth, flags (list), broken (int), redirected (int).
	 * @param array      $extra anchor_warn (bool|null), external (int), links_internal (int).
	 * @return array<string,float|string>
	 */
	public static function c4( ?array $row, array $extra = array() ): array {
		$out = array();
		if ( null === $row ) {
			foreach ( array( 'not_orphan', 'links_fine', 'links_out', 'depth' ) as $k ) {
				$out[ $k ] = self::MISSING;
			}
		} else {
			$flags              = (array) ( $row['flags'] ?? array() );
			$links_out          = (int) ( $row['links_out'] ?? 0 );
			$bad                = (int) ( $row['broken'] ?? 0 ) + (int) ( $row['redirected'] ?? 0 );
			$out['not_orphan']  = in_array( 'orphan', $flags, true ) ? 0.0 : 100.0;
			$out['links_fine']  = $links_out > 0 ? max( 0.0, ( $links_out - $bad ) / $links_out * 100 ) : self::NA;
			$out['links_out']   = $links_out >= 1 ? 100.0 : 0.0;
			$out['depth']       = (int) ( $row['depth'] ?? 0 ) <= 3 ? 100.0 : 0.0;
		}
		$aw             = $extra['anchor_warn'] ?? null;
		$out['anchor']  = null === $aw ? self::MISSING : ( $aw ? 50.0 : 100.0 );
		$ext            = (int) ( $extra['external'] ?? 0 );
		$int            = (int) ( $extra['links_internal'] ?? 0 );
		// External links handled right: with no external link, not applicable. The "paid or user-made" part is not
		// applicable until a link is known to be paid or user-made; so the check is "not all links are external".
		$out['external'] = 0 === $ext ? self::NA : ( $int > 0 ? 100.0 : 0.0 );
		return $out;
	}

	/* ---------- helpers ---------- */

	/** 100 when every part passes, else 0. */
	private static function all( array $parts ): float {
		foreach ( $parts as $p ) {
			if ( ! $p ) {
				return 0.0;
			}
		}
		return 100.0;
	}

	private static function len( string $s ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s ) : strlen( $s );
	}

	private static function lower( string $s ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s ) : strtolower( $s );
	}

	private static function words( string $s ): int {
		return count( preg_split( '/\s+/u', trim( $s ), -1, PREG_SPLIT_NO_EMPTY ) ?: array() );
	}
}
