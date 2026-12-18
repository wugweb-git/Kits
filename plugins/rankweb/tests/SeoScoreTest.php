<?php
/**
 * PHPUnit tests for the SEO Score model (includes/modules/content-analysis/class-rankweb-seo-score.php). No WordPress.
 * Every worked example on the Notion page "SEO Score" is reproduced here, so the code and the page cannot drift apart.
 *
 * @package rankweb
 */

// phpcs:disable WordPress.Files.FileName, WordPress.NamingConventions.ValidFunctionName, Squiz.Commenting.FunctionComment.Missing -- PHPUnit naming.

if ( ! defined( 'ABSPATH' ) && 'cli' !== PHP_SAPI ) {
	exit;
}
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require_once dirname( __DIR__ ) . '/includes/modules/content-analysis/class-rankweb-seo-score.php';

/** The SEO Score. */
final class SeoScoreTest extends PHPUnit\Framework\TestCase {

	/** The page's worked example: a blog post (a rendered type), so length and subheading are not applicable. */
	private function example(): array {
		return array(
			'title'         => 100,
			'description'   => 0, // 180 characters: a fail under the 70-160 ruling.
			'kw_early_body' => 100,
			'kw_subheading' => RankWeb_Seo_Score::NA,
			'length'        => RankWeb_Seo_Score::NA,
			'images_alt'    => 100,
			'readability'   => 100,
			'url'           => 100,
			'freshness'     => 0, // updated 20 months ago.
			'share'         => 100,
			'kw_density'    => RankWeb_Seo_Score::NA,
			'title_extras'  => 100,
		);
	}

	private function c1( array $r ): array {
		return RankWeb_Seo_Score::cohort( $r, RankWeb_Seo_Score::check_weights()['C1'] );
	}

	public function testEveryCohortsCheckWeightsAddUpTo100(): void {
		foreach ( RankWeb_Seo_Score::check_weights() as $cohort => $w ) {
			$this->assertSame( 100, array_sum( $w ), $cohort );
		}
		// S5 (owner, 18 Dec 2026): SEO-C6 moved out of the score to the Governance figure, so its share (A 6, B 5) is now 0
		// and the other cohorts' weights are used as they were; the weighted mean rescales them.
		foreach ( RankWeb_Seo_Score::cohort_weights() as $option => $w ) {
			$this->assertSame( 0, $w['C6'], $option );
			$this->assertSame( 'A' === $option ? 94 : 95, array_sum( $w ), $option );
		}
	}

	public function testC1WorkedExample(): void {
		$r = $this->c1( $this->example() );
		$this->assertSame( 74, (int) RankWeb_Seo_Score::round( $r['score'] ) ); // S3 weights: 63 / 85 x 100 = 74.1.
		$this->assertSame( 100, (int) RankWeb_Seo_Score::round( $r['coverage'] ) );
		$this->assertSame( 85.0, $r['applies'] ); // 100 - 5 (subheading) - 10 (length).
	}

	public function testAnEmptyOpenGraphImageIsAFailNotMissing(): void {
		$r = $this->c1( array( 'share' => 0 ) + $this->example() );
		$this->assertSame( 62, (int) RankWeb_Seo_Score::round( $r['score'] ) ); // 53 / 85.
		$this->assertSame( 100, (int) RankWeb_Seo_Score::round( $r['coverage'] ) );
	}

	public function testAShareSourceNotReadIsMissing(): void {
		$r = $this->c1( array( 'share' => RankWeb_Seo_Score::MISSING ) + $this->example() );
		$this->assertSame( 71, (int) RankWeb_Seo_Score::round( $r['score'] ) ); // 53 / 75.
		$this->assertSame( 88, (int) RankWeb_Seo_Score::round( $r['coverage'] ) ); // 75 / 85.
	}

	public function testC3WorkedExample(): void {
		$r = RankWeb_Seo_Score::c3( array( 10 => 1, 7 => 1 ) );
		$this->assertSame( 93, (int) RankWeb_Seo_Score::round( $r['score'] ) );
		$total = 0;
		foreach ( RankWeb_Seo_Score::c3_rules() as $w => $n ) {
			$total += $w * $n;
		}
		$this->assertSame( 246, $total );
	}

	public function testAPageWithOnlyC1DataIsNotEnoughDataS1(): void {
		// S1 (owner, 18 Dec 2026): SEO-C2 must have data. Before, this page was scored at 67% coverage.
		$r = RankWeb_Seo_Score::page( array( 'checks' => array( 'C1' => $this->example() ) ) );
		$this->assertSame( RankWeb_Seo_Score::NOT_ENOUGH, $r['status'] );
		$this->assertSame( null, $r['score'] );
	}

	public function testOneC2CheckWithDataLetsThePageBeScored(): void {
		$r = RankWeb_Seo_Score::page( array( 'checks' => array( 'C1' => $this->example(), 'C2' => array( 'canonical' => 100 ) ) ) );
		$this->assertSame( RankWeb_Seo_Score::SCORED, $r['status'] );
		// Score: C1 74.1 (weight 67) and C2 100 (weight 8): (67 x 74.1 + 8 x 100) / 75 = 76.9. Coverage also counts SEO-C4
		// (weight 19, no data): (67 x 100 + 8 x 20 + 19 x 0) / 94 = 73.0.
		$this->assertSame( 77, $r['score'] );
		$this->assertSame( 73, $r['coverage'] );
	}

	public function testNotIndexedIsAFlagBesideTheScoreS2(): void {
		$c2 = array( 'canonical' => 100, 'indexed' => 0 );
		$r  = RankWeb_Seo_Score::page( array( 'checks' => array( 'C1' => $this->example(), 'C2' => $c2 ) ) );
		$this->assertSame( RankWeb_Seo_Score::SCORED, $r['status'], 'still scored' );
		$this->assertSame( array( RankWeb_Seo_Score::FLAG_NOT_INDEXED ), $r['flags'] );
		$ok = RankWeb_Seo_Score::page( array( 'checks' => array( 'C1' => $this->example(), 'C2' => array( 'indexed' => 100 ) ) ) );
		$this->assertSame( array(), $ok['flags'] );
		$miss = RankWeb_Seo_Score::page( array( 'checks' => array( 'C1' => $this->example(), 'C2' => array( 'canonical' => 100, 'indexed' => RankWeb_Seo_Score::MISSING ) ) ) );
		$this->assertSame( array(), $miss['flags'], 'not read is not a flag' );
	}

	public function testKeywordPlacementIs35Of100S3(): void {
		$w = RankWeb_Seo_Score::check_weights()['C1'];
		$this->assertSame( 35, $w['title'] + $w['description'] + $w['kw_early_body'] + $w['kw_subheading'] );
	}

	public function testC6IsGovernanceNotInTheScoreS5(): void {
		$base = array( 'checks' => array( 'C1' => $this->example(), 'C2' => array( 'canonical' => 100 ) ) );
		$bad  = $base;
		$bad['checks']['C6'] = array_fill_keys( array_keys( RankWeb_Seo_Score::check_weights()['C6'] ), 0 );
		$a = RankWeb_Seo_Score::page( $base );
		$b = RankWeb_Seo_Score::page( $bad );
		$this->assertSame( $a['score'], $b['score'], 'SEO-C6 does not move the score' );
		$this->assertSame( $a['coverage'], $b['coverage'] );
		$this->assertSame( null, $a['governance']['score'] );
		$this->assertSame( 0.0, $b['governance']['score'] );
		$this->assertSame( 100.0, $b['governance']['coverage'] );
	}

	public function testC3FromAccessibilityCheckerRules(): void {
		$in = RankWeb_Seo_Score::c3_from_rules( array( 'img_alt_missing', 'color_contrast_failure', 'img_alt_missing', 'text_justified', 'no_such_rule' ) );
		$this->assertSame( array( 10 => 1, 7 => 1 ), $in['failed'], 'one fail per rule; weight-0 and unknown rules left out' );
		$this->assertSame( 93, (int) RankWeb_Seo_Score::round( RankWeb_Seo_Score::c3( $in['failed'] )['score'] ) ); // the worked example
		$off = RankWeb_Seo_Score::c3_from_rules( array( 'link_blank' ), true );
		$this->assertSame( array(), $off['failed'], 'link_blank is not loaded with New Window Warnings' );
		$this->assertSame( 100.0, RankWeb_Seo_Score::c3( $off['failed'], true, $off['na'] )['score'] );
		$counts = array_count_values( array_filter( RankWeb_Seo_Score::c3_rule_weights() ) );
		ksort( $counts );
		$this->assertSame( array( 3 => 8, 7 => 16, 10 => 11 ), $counts, 'matches c3_rules()' );
		$this->assertSame( 44, count( RankWeb_Seo_Score::c3_rule_weights() ) );
	}

	public function testC5Fields(): void {
		$this->assertSame( RankWeb_Seo_Score::MISSING, RankWeb_Seo_Score::ai_summary( null ) );
		$this->assertSame( 0.0, RankWeb_Seo_Score::ai_summary( '  ' ) );
		$this->assertSame( 50.0, RankWeb_Seo_Score::ai_summary( 'Explains outcome-driven product strategy.' ) );
		$this->assertSame( 100.0, RankWeb_Seo_Score::ai_summary( trim( str_repeat( 'word ', 45 ) ) ) );
		$this->assertSame( 50.0, RankWeb_Seo_Score::ai_summary( trim( str_repeat( 'word ', 61 ) ) ) );
		$this->assertSame( RankWeb_Seo_Score::MISSING, RankWeb_Seo_Score::takeaways( null ) );
		$this->assertSame( 0.0, RankWeb_Seo_Score::takeaways( array( '', ' ' ) ) );
		$this->assertSame( 100.0, RankWeb_Seo_Score::takeaways( array( 'a', 'b' ) ) );
		$this->assertSame( 50.0, RankWeb_Seo_Score::takeaways( array( 'a', 'b', 'c', 'd', 'e', 'f' ) ) );
		$this->assertSame( RankWeb_Seo_Score::MISSING, RankWeb_Seo_Score::stored_percent( '' ) );
		$this->assertSame( 64.0, RankWeb_Seo_Score::stored_percent( '64' ) );
		$this->assertSame( 100.0, RankWeb_Seo_Score::stored_percent( 140 ) );
	}

	public function testC6FromTheAiLog(): void {
		$keys = array_keys( RankWeb_Seo_Score::check_weights()['C6'] );
		$this->assertSame( array_fill_keys( $keys, RankWeb_Seo_Score::MISSING ), RankWeb_Seo_Score::c6( array( 'log_available' => false ) ) );
		$this->assertSame( array_fill_keys( $keys, RankWeb_Seo_Score::NA ), RankWeb_Seo_Score::c6( array( 'log_available' => true, 'ai_fields' => array() ) ) );
		$r = RankWeb_Seo_Score::c6(
			array(
				'log_available'  => true,
				'ai_fields'      => array( 'summary' ),
				'reviewed'       => true,
				'review_time'    => 100,
				'published'      => 200,
				'disclosure'     => 'Parts of this item were drafted with AI.',
				'author_profile' => true,
				'overlap'        => 30,
				'ai_images'      => array( 'total' => 2, 'labelled' => 1 ),
			)
		);
		$this->assertSame( array( 'review' => 100.0, 'overlap' => 50.0, 'disclosure' => 100.0, 'author' => 100.0, 'scale' => 100.0, 'ai_images' => 0.0 ), $r );
		$late = RankWeb_Seo_Score::c6( array( 'log_available' => true, 'ai_fields' => array( 'title' ), 'reviewed' => true, 'review_time' => 300, 'published' => 200 ) );
		$this->assertSame( 0.0, $late['scale'], 'reviewed after it was published' );
		$this->assertSame( RankWeb_Seo_Score::MISSING, $late['overlap'] );
		$none = RankWeb_Seo_Score::c6( array( 'log_available' => true, 'ai_fields' => array( 'title' ), 'reviewed' => false ) );
		$this->assertSame( 0.0, $none['review'] );
		$this->assertSame( 0.0, $none['scale'] );
	}

	public function testAPageWithNoC1DataIsNotEnoughData(): void {
		$ok = array_fill_keys( array_keys( RankWeb_Seo_Score::check_weights()['C2'] ), 100 );
		$r  = RankWeb_Seo_Score::page( array( 'checks' => array( 'C2' => $ok ) ) );
		$this->assertSame( RankWeb_Seo_Score::NOT_ENOUGH, $r['status'] );
		$this->assertSame( null, $r['score'] );
	}

	public function testGatesShowALabelNotANumber(): void {
		$this->assertSame( RankWeb_Seo_Score::NOT_INDEXABLE, RankWeb_Seo_Score::page( array( 'gate' => 'noindex' ) )['status'] );
		$this->assertSame( RankWeb_Seo_Score::NOT_INDEXABLE, RankWeb_Seo_Score::page( array( 'gate' => 'robots' ) )['status'] );
		$this->assertSame( RankWeb_Seo_Score::NOT_INDEXABLE, RankWeb_Seo_Score::page( array( 'gate' => 'error' ) )['status'] );
		$this->assertSame( RankWeb_Seo_Score::REDIRECTS, RankWeb_Seo_Score::page( array( 'gate' => 'redirect' ) )['status'] );
		$this->assertSame( RankWeb_Seo_Score::REMOVED, RankWeb_Seo_Score::page( array( 'gate' => 'removed' ) )['status'] );
		$this->assertSame( RankWeb_Seo_Score::NOT_ENOUGH, RankWeb_Seo_Score::page( array( 'gate' => 'missing' ) )['status'] );
	}

	public function testGateFromWhatWasRead(): void {
		$this->assertSame( '', RankWeb_Seo_Score::gate( false, false, 200 ) );
		$this->assertSame( 'noindex', RankWeb_Seo_Score::gate( true, false, 200 ) );
		$this->assertSame( 'robots', RankWeb_Seo_Score::gate( false, true, 200 ) );
		$this->assertSame( 'error', RankWeb_Seo_Score::gate( false, false, 404 ) );
		$this->assertSame( 'error', RankWeb_Seo_Score::gate( false, false, 503 ) );
		$this->assertSame( 'redirect', RankWeb_Seo_Score::gate( false, false, 301 ) );
		$this->assertSame( 'redirect', RankWeb_Seo_Score::gate( false, false, 302 ) );
		$this->assertSame( 'removed', RankWeb_Seo_Score::gate( false, false, 410 ) );
		$this->assertSame( 'missing', RankWeb_Seo_Score::gate( null, false, 200 ), 'a gate input not read is not enough data' );
		$this->assertSame( 'missing', RankWeb_Seo_Score::gate( false, null, 200 ) );
		$this->assertSame( 'missing', RankWeb_Seo_Score::gate( false, false, null ) );
	}

	public function testACohortWithWeightZeroDoesNotChangeTheScoreOrCoverage(): void {
		$base = array( 'checks' => array( 'C1' => $this->example() ) );
		$a    = RankWeb_Seo_Score::page( $base );
		$b    = RankWeb_Seo_Score::page( $base + array( 'c3' => array( 'failed' => array( 10 => 5 ) ) ) );
		$this->assertSame( $a['score'], $b['score'] );
		$this->assertSame( $a['coverage'], $b['coverage'] );
		$this->assertTrue( null !== $b['cohorts']['C3']['score'], 'SEO-C3 is still shown' );
	}

	public function testCohortBCountsC3(): void {
		$base = array(
			'checks' => array( 'C1' => $this->example(), 'C2' => array( 'canonical' => 100 ) ),
			'c3'     => array( 'failed' => array( 10 => 11 ) ),
		);
		$a = RankWeb_Seo_Score::page( $base, 'A' );
		$b = RankWeb_Seo_Score::page( $base, 'B' );
		$this->assertNotSame( $a['score'], $b['score'] );
	}

	public function testEmptyIsAFailAndMissingIsNot(): void {
		$w = array(
			'a' => 50,
			'b' => 50,
		);
		$fail = RankWeb_Seo_Score::cohort( array( 'a' => 100, 'b' => 0 ), $w );
		$this->assertSame( 50.0, $fail['score'] );
		$this->assertSame( 100.0, $fail['coverage'] );
		$miss = RankWeb_Seo_Score::cohort( array( 'a' => 100, 'b' => RankWeb_Seo_Score::MISSING ), $w );
		$this->assertSame( 100.0, $miss['score'] );
		$this->assertSame( 50.0, $miss['coverage'] );
		$na = RankWeb_Seo_Score::cohort( array( 'a' => 100, 'b' => RankWeb_Seo_Score::NA ), $w );
		$this->assertSame( 100.0, $na['score'] );
		$this->assertSame( 100.0, $na['coverage'] );
	}

	public function testACohortWhoseEveryCheckIsNotApplicableDoesNotApply(): void {
		$r = RankWeb_Seo_Score::cohort( array( 'a' => RankWeb_Seo_Score::NA ), array( 'a' => 100 ) );
		$this->assertSame( null, $r['coverage'] );
		$this->assertSame( null, $r['score'] );
	}

	public function testRoundingIsHalfUpOnTheExactDecimal(): void {
		$this->assertSame( 58.0, RankWeb_Seo_Score::round( 2.875 / 5.0 * 100 ) ); // 57.5 stored as 57.4999999999999929.
		$this->assertSame( 78.0, RankWeb_Seo_Score::round( 78.313 ) );
		$this->assertSame( 0.0, RankWeb_Seo_Score::round( 0.0 ) );
	}

	public function testBelowTheMinimumCoverageThereIsNoNumber(): void {
		$r = RankWeb_Seo_Score::page( array( 'checks' => array( 'C1' => array( 'title' => 100 ) ) ) );
		$this->assertSame( RankWeb_Seo_Score::NOT_ENOUGH, $r['status'] );
		$this->assertSame( null, $r['score'] );
		$this->assertTrue( null !== $r['coverage'] );
	}

	/* ---------- SEO-C1 from the page itself ---------- */

	private function post( array $over = array() ): array {
		return $over + array(
			'title'           => 'How to help a stray dog in the monsoon season',
			'description'     => 'A short guide to keeping a stray dog safe and dry in the monsoon, with the first steps to take and who to call.',
			'keyword'         => 'stray dog',
			'body'            => 'Helping a stray dog starts with staying calm. ' . str_repeat( 'word ', 700 ),
			'headings'        => array( 'Why a stray dog needs help', 'Who to call' ),
			'images'          => array( 'A stray dog under a shelter', 'Rain', 'Street', 'Shelter' ),
			'videos'          => 0,
			'paragraph_words' => array( 40, 60, 80 ),
			'has_toc'         => true,
			'slug'            => 'help-a-stray-dog-monsoon',
			'modified'        => 1_800_000_000,
			'now'             => 1_800_000_000 + 30 * 86400,
			'share'           => array(
				'title'       => 'x',
				'description' => 'y',
				'image_w'     => 1200,
				'image_h'     => 630,
			),
			'rendered'        => false,
		);
	}

	public function testAGoodPageScoresFullOnEveryCheckItCanMeasure(): void {
		$c = RankWeb_Seo_Score::c1( $this->post() );
		foreach ( array( 'title', 'description', 'kw_early_body', 'kw_subheading', 'images_alt', 'readability', 'url', 'freshness', 'share' ) as $k ) {
			$this->assertSame( 100.0, (float) $c[ $k ], $k );
		}
		$this->assertSame( 25.0, (float) $c['length'], '700 words is the 600-word tier: 2 of 8' );
	}

	public function testAChecksPartsAreAllOrNothing(): void {
		$long  = RankWeb_Seo_Score::c1( $this->post( array( 'title' => str_repeat( 'stray dog ', 8 ) ) ) );
		$short = RankWeb_Seo_Score::c1( $this->post( array( 'title' => 'Stray dog' ) ) );
		$nokw  = RankWeb_Seo_Score::c1( $this->post( array( 'title' => 'How to help a poor animal in the monsoon season' ) ) );
		$this->assertSame( 0.0, $long['title'] );
		$this->assertSame( 0.0, $short['title'] );
		$this->assertSame( 0.0, $nokw['title'] );
	}

	public function testADescriptionOf180CharactersFails(): void {
		$c = RankWeb_Seo_Score::c1( $this->post( array( 'description' => 'stray dog ' . str_repeat( 'a', 170 ) ) ) );
		$this->assertSame( 0.0, $c['description'] );
		$c = RankWeb_Seo_Score::c1( $this->post( array( 'description' => 'stray dog ' . str_repeat( 'a', 60 ) ) ) );
		$this->assertSame( 100.0, $c['description'], '70 characters is inside the range' );
	}

	public function testTheSlugIsCountedInCharactersNotBytes(): void {
		$slug = 'stray-dog-' . str_repeat( 'é', 65 ); // 75 characters, 140 bytes.
		$c    = RankWeb_Seo_Score::c1( $this->post( array( 'slug' => $slug ) ) );
		$this->assertSame( 100.0, $c['url'] );
		$c = RankWeb_Seo_Score::c1( $this->post( array( 'slug' => $slug . 'é' ) ) );
		$this->assertSame( 0.0, $c['url'], '76 characters is too long' );
	}

	public function testARenderedTypeLeavesLengthAndSubheadingAndContentsOut(): void {
		$c = RankWeb_Seo_Score::c1( $this->post( array( 'rendered' => true, 'has_toc' => false ) ) );
		$this->assertSame( RankWeb_Seo_Score::NA, $c['kw_subheading'] );
		$this->assertSame( RankWeb_Seo_Score::NA, $c['length'] );
		$this->assertSame( 100.0, $c['readability'], 'the table of contents part drops out' );
		$d = RankWeb_Seo_Score::c1( $this->post( array( 'rendered' => false, 'has_toc' => false ) ) );
		$this->assertSame( 0.0, $d['readability'], 'for other types the table of contents counts' );
	}

	public function testLengthTiersFollowRankMath(): void {
		$tiers = array(
			599  => 0,
			600  => 2,
			1000 => 3,
			1500 => 4,
			2000 => 5,
			2500 => 8,
		);
		foreach ( $tiers as $words => $pts ) {
			$this->assertSame( $pts, RankWeb_Seo_Score::length_points( $words ), (string) $words );
		}
	}

	public function testFreshnessIsTwelveMonths(): void {
		$c = RankWeb_Seo_Score::c1( $this->post( array( 'now' => 1_800_000_000 + 364 * 86400 ) ) );
		$this->assertSame( 100.0, $c['freshness'] );
		$c = RankWeb_Seo_Score::c1( $this->post( array( 'now' => 1_800_000_000 + 400 * 86400 ) ) );
		$this->assertSame( 0.0, $c['freshness'] );
		$c = RankWeb_Seo_Score::c1( $this->post( array( 'modified' => 0 ) ) );
		$this->assertSame( RankWeb_Seo_Score::MISSING, $c['freshness'] );
	}

	public function testShareTextNotReadIsMissingAndEmptyIsAFail(): void {
		$c = RankWeb_Seo_Score::c1( $this->post( array( 'share' => null ) ) );
		$this->assertSame( RankWeb_Seo_Score::MISSING, $c['share'] );
		$c = RankWeb_Seo_Score::c1( $this->post( array( 'share' => array( 'title' => 'x', 'description' => 'y', 'image_w' => 0, 'image_h' => 0 ) ) ) );
		$this->assertSame( 0.0, $c['share'] );
	}

	public function testAssetPointsFollowRankMath(): void {
		$one  = RankWeb_Seo_Score::c1( $this->post( array( 'images' => array( 'a' ) ) ) );
		$four = RankWeb_Seo_Score::c1( $this->post( array( 'images' => array( 'a', 'b', 'c', 'd' ) ) ) );
		$this->assertSame( 12.5, (float) $one['images_alt'], '1 image: 1 of 8, no keyword in alt' );
		$this->assertSame( 75.0, (float) $four['images_alt'], '4 images: 6 of 8' );
	}

	/* ---------- SEO-C2 and SEO-C4 ---------- */

	public function testCoreWebVitalsUseGoogleThreeBands(): void {
		$this->assertSame( 100.0, RankWeb_Seo_Score::cwv( 2.5, 200.0, 0.1 ) );
		$this->assertSame( 0.0, RankWeb_Seo_Score::cwv( 4.1, 501.0, 0.26 ) );
		$this->assertSame( 50.0, RankWeb_Seo_Score::cwv( 3.0, 300.0, 0.2 ) );
		$this->assertSame( 83, (int) RankWeb_Seo_Score::round( RankWeb_Seo_Score::cwv( 2.0, 300.0, 0.05 ) ) ); // 100 + 50 + 100, a third each.
		$this->assertSame( RankWeb_Seo_Score::MISSING, RankWeb_Seo_Score::cwv( 2.0, null, 0.05 ) );
	}

	public function testCanonicalFromTheAddressCheck(): void {
		$this->assertSame( 100.0, RankWeb_Seo_Score::canonical( 'ok' ) );
		$this->assertSame( 50.0, RankWeb_Seo_Score::canonical( 'temporary' ) );
		$this->assertSame( 50.0, RankWeb_Seo_Score::canonical( 'chain' ) );
		foreach ( array( 'elsewhere', 'duplicate', 'none' ) as $v ) {
			$this->assertSame( 0.0, RankWeb_Seo_Score::canonical( $v ), $v );
		}
		$this->assertSame( RankWeb_Seo_Score::MISSING, RankWeb_Seo_Score::canonical( 'error' ), 'a failed source is Missing, never a fail' );
		$this->assertSame( RankWeb_Seo_Score::MISSING, RankWeb_Seo_Score::canonical( null ) );
	}

	public function testStructuredDataRules(): void {
		$this->assertSame( 100.0, RankWeb_Seo_Score::structured_data( 'Article', true, true ) );
		$this->assertSame( 0.0, RankWeb_Seo_Score::structured_data( 'FAQPage', true, true ), 'banned by the owner rule' );
		$this->assertSame( 0.0, RankWeb_Seo_Score::structured_data( 'HowTo', true, true ) );
		$this->assertSame( 0.0, RankWeb_Seo_Score::structured_data( '', true, false ) );
		$this->assertSame( RankWeb_Seo_Score::NA, RankWeb_Seo_Score::structured_data( '', false, false ) );
		$this->assertSame( RankWeb_Seo_Score::MISSING, RankWeb_Seo_Score::structured_data( null, true, false ) );
	}

	public function testImagesShareThatHaveSizeAndLazyLoading(): void {
		$this->assertSame( 'na', RankWeb_Seo_Score::images( array() ) );
		$ok   = array( 'sized' => true, 'lazy' => true );
		$top  = array( 'sized' => true, 'lazy' => false ); // the first image is above the fold: it need not be lazy
		$bare = array( 'sized' => false, 'lazy' => true );
		$this->assertSame( 100.0, RankWeb_Seo_Score::images( array( $top, $ok, $ok ) ) );
		$this->assertSame( 50.0, RankWeb_Seo_Score::images( array( $top, $bare ) ) );
		$this->assertSame( 50.0, RankWeb_Seo_Score::images( array( $ok, $top ) ), 'a second image that is not lazy fails' );
	}

	public function testHttpsAndMobile(): void {
		$this->assertSame( 100.0, RankWeb_Seo_Score::https_mobile( true, true ) );
		$this->assertSame( 50.0, RankWeb_Seo_Score::https_mobile( true, false ) );
		$this->assertSame( 0.0, RankWeb_Seo_Score::https_mobile( false, false ) );
		$this->assertSame( RankWeb_Seo_Score::MISSING, RankWeb_Seo_Score::https_mobile( true, null ) );
	}

	public function testLinksFromTheAuditRow(): void {
		$row = array(
			'links_in'   => 0,
			'links_out'  => 4,
			'depth'      => 5,
			'flags'      => array( 'orphan', 'deep' ),
			'broken'     => 1,
			'redirected' => 0,
		);
		$c = RankWeb_Seo_Score::c4( $row, array( 'anchor_warn' => true, 'external' => 2, 'links_internal' => 3 ) );
		$this->assertSame( 0.0, $c['not_orphan'] );
		$this->assertSame( 75.0, $c['links_fine'] );
		$this->assertSame( 100.0, $c['links_out'] );
		$this->assertSame( 50.0, $c['anchor'] );
		$this->assertSame( 0.0, $c['depth'] );
		$this->assertSame( 100.0, $c['external'] );
	}

	public function testNoAuditRowMeansTheLinkChecksAreMissing(): void {
		$c = RankWeb_Seo_Score::c4( null );
		foreach ( array( 'not_orphan', 'links_fine', 'links_out', 'depth', 'anchor' ) as $k ) {
			$this->assertSame( RankWeb_Seo_Score::MISSING, $c[ $k ], $k );
		}
		$this->assertSame( RankWeb_Seo_Score::NA, $c['external'], 'no external link: not applicable' );
	}

	public function testALinkFreePageHasNothingToJudgeInLinksFine(): void {
		$c = RankWeb_Seo_Score::c4( array( 'links_out' => 0, 'flags' => array(), 'depth' => 1 ) );
		$this->assertSame( RankWeb_Seo_Score::NA, $c['links_fine'] );
		$this->assertSame( 0.0, $c['links_out'] );
	}
}
