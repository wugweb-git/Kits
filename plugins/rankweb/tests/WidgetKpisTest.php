<?php
/**
 * RankWeb's WordPress dashboard box: the KPI builder (pure, from stored numbers) and the day-log trend.
 * The real file is loaded; WordPress is stubbed.
 *
 * @package rankweb
 */

// phpcs:disable WordPress.Files.FileName, WordPress.NamingConventions.ValidFunctionName, Squiz.Commenting.FunctionComment.Missing, Universal.Files.SeparateFunctionsFromOO -- test harness.

require_once __DIR__ . '/tool-stubs.php';
require_once dirname( __DIR__ ) . '/includes/rankweb-widget.php';

/** Groups, rows, tones and what is left out. */
final class WidgetKpisTest extends PHPUnit\Framework\TestCase {

	private function full(): array {
		return array(
			'numbers'    => array( 'titles' => 4, 'descs' => 0, 'focus' => 12, 'schema' => 3, 'noindex' => 7, 'faq' => 9 ),
			'faq_drafts' => 5,
			'links'      => array( 'at' => 100, 'orphan' => 2, 'broken' => 0, 'flagged' => 2 ),
			'redirects'  => array( 'active' => 40, 'hits' => 1234, 'log404' => 18 ),
			'files'      => array( 'on' => true, 'at' => 100, 'problems' => 1, 'filtered' => 25 ),
			'urls'       => array( 'dashboard' => 'D', 'settings' => 'S', 'faq' => 'F', 'links' => 'L', 'redirects' => 'R' ),
		);
	}

	private function find( array $groups, string $label ): ?array {
		foreach ( $groups as $g ) {
			foreach ( $g['rows'] as $r ) {
				if ( $label === $r['label'] ) {
					return $r;
				}
			}
		}
		return null;
	}

	public function testGroupsFollowTheFunctionsInOrder(): void {
		$g = rankweb_widget_kpis( $this->full() );
		$this->assertSame(
			array( 'Titles, descriptions and schema', 'Internal links', 'FAQ', 'Redirects', 'Sitemaps and files' ),
			array_column( $g, 'heading' )
		);
	}

	public function testNumbersAndTones(): void {
		$g = rankweb_widget_kpis( $this->full() );
		$this->assertSame( array( 'label' => 'Missing a title', 'value' => '4', 'href' => 'D', 'tone' => 'warn' ), $this->find( $g, 'Missing a title' ) );
		$this->assertSame( '', $this->find( $g, 'Missing a description' )['tone'], 'zero is not a warning' );
		$this->assertSame( '3', $this->find( $g, 'Schema gaps' )['value'] );
		$this->assertSame( 'warn', $this->find( $g, 'Orphan pages' )['tone'] );
		$this->assertSame( '', $this->find( $g, 'Broken internal links' )['tone'] );
		$this->assertSame( '5', $this->find( $g, 'Questions waiting for approval' )['value'] );
		$this->assertSame( '1,234', $this->find( $g, 'Redirect hits' )['value'] );
		$this->assertSame( '18', $this->find( $g, 'Missing pages logged' )['value'] );
		$this->assertSame( '25', $this->find( $g, 'Filtered list URLs in the sitemap' )['value'] );
		$this->assertSame( 'error', $this->find( $g, 'Sitemap or llms.txt not answering' )['tone'] );
	}

	public function testRowsWithoutStoredDataAreLeftOut(): void {
		$d = $this->full();
		unset( $d['numbers']['schema'], $d['faq_drafts'] );
		$d['links']     = array( 'at' => 0 ); // no audit has run
		$d['redirects'] = array( 'active' => 3, 'hits' => null, 'log404' => null ); // not counted yet / log off
		$d['files']     = array( 'on' => false, 'at' => 0, 'problems' => 0 );
		$g              = rankweb_widget_kpis( $d );
		$this->assertSame( array( 'Titles, descriptions and schema', 'Redirects' ), array_column( $g, 'heading' ) );
		$this->assertSame( null, $this->find( $g, 'Schema gaps' ) );
		$this->assertSame( null, $this->find( $g, 'Redirect hits' ) );
		$this->assertSame( null, $this->find( $g, 'Missing pages logged' ) );
		$this->assertSame( '3', $this->find( $g, 'Active redirects' )['value'] );
	}

	public function testNothingStoredGivesTheThreeCoreGaps(): void {
		$g = rankweb_widget_kpis( array( 'numbers' => array( 'titles' => 0, 'descs' => 0, 'focus' => 0 ) ) );
		$this->assertCount( 1, $g );
		$this->assertCount( 3, $g[0]['rows'] );
	}

	public function testTrendSumsTheGapsPerDayAndNeedsTwoDays(): void {
		$log = array(
			'2026-11-02' => array( 'titles' => 3, 'descs' => 2, 'focus' => 1 ),
			'2026-11-01' => array( 'titles' => 10, 'descs' => 0, 'focus' => 0 ),
		);
		$this->assertSame( array( '1 Nov' => 10, '2 Nov' => 6 ), rankweb_widget_trend( $log ) );
		$this->assertSame( array(), rankweb_widget_trend( $log, 1 ), 'one day is not a trend' );
		$this->assertSame( array(), rankweb_widget_trend( array_slice( $log, 0, 1 ) ) );
		$this->assertSame( array(), rankweb_widget_trend( array() ) );
	}
}
