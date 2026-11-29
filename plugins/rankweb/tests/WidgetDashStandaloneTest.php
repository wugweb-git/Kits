<?php
/**
 * RankWeb's dashboard box draws its own cards and bars: with no Kits Core function defined the box still prints them,
 * no kits_dash_* call is left in the plugin, and the widget id has no rankweb_ prefix.
 *
 * @package rankweb
 */

// phpcs:disable WordPress.Files.FileName, WordPress.NamingConventions.ValidFunctionName, Squiz.Commenting.FunctionComment.Missing, Universal.Files.SeparateFunctionsFromOO -- test harness.

// Named to load after StandaloneSeoTest: tool-stubs.php defines stubs that test must not see first.
require_once __DIR__ . '/tool-stubs.php';
require_once dirname( __DIR__ ) . '/includes/rankweb-widget.php';

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $t ) {
		return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $t ) {
		return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $t ) {
		return (string) $t;
	}
}

/** Standalone look. */
final class DashStandaloneTest extends PHPUnit\Framework\TestCase {

	public function testKitsCoreIsNotNeeded(): void {
		$this->assertFalse( function_exists( 'kits_dash_cards' ) || function_exists( 'kits_dash_bars' ), 'Kits Core functions are undefined in this run' );
	}

	public function testCardsRenderWithTonesAndLinks(): void {
		$d    = array(
			'numbers' => array( 'titles' => 4, 'descs' => 0, 'focus' => 1 ),
			'urls'    => array( 'dashboard' => 'https://example.test/d' ),
		);
		$html = '';
		foreach ( rankweb_widget_kpis( $d ) as $g ) {
			$html .= rankweb_dash_cards( $g['rows'] );
		}
		$this->assertStringContainsString( 'class="rankweb-cards rankweb-dash-cards"', $html );
		$this->assertStringContainsString( 'class="rankweb-kpi"', $html );
		$this->assertStringContainsString( 'Needs attention', $html );
		$this->assertStringContainsString( '>4</strong>', $html );
		$this->assertStringNotContainsString( '<a ', $html, 'a number is never a link' );
		$this->assertStringNotContainsString( '<ul><li>', $html );
	}

	public function testTheBoxLooksLikeTheScreens(): void {
		// The box has no CSS of its own in PHP any more: assets/dashboard.css is the plugin's admin layer scoped to the box.
		$this->assertFalse( function_exists( 'rankweb_dash_css' ) );
		$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/dashboard.css' );
		$this->assertStringContainsString( '#rankweb_dashboard .rankweb-kpi__value', $css );
		$this->assertStringContainsString( 'font-variant-numeric: tabular-nums', $css );
		$this->assertStringNotContainsString( 'body.pw-ui', $css, 'scoped to the box, not to the page' );
		$this->assertStringNotContainsString( 'underline', substr( $css, (int) strpos( $css, '.rankweb-kpi {' ), 400 ) );
	}

	public function testBarsRenderAnSvgAndTheFigures(): void {
		$html = rankweb_dash_bars( array( '1 Nov' => 5, '2 Nov' => 9, '3 Nov' => 0 ), 'Missing, per day', true );
		$this->assertStringContainsString( '<svg', $html );
		$this->assertStringContainsString( 'rankweb-dash-chart', $html );
		$this->assertStringContainsString( '<table', $html, 'the exact figures follow the chart as a table' );
		$this->assertSame( '', rankweb_dash_bars( array(), 'x' ) );
	}

	public function testRatiosAreDrawnAsBars(): void {
		$d = array(
			'numbers'   => array( 'titles' => 25, 'descs' => 0, 'focus' => 50, 'schema' => 5, 'noindex' => 2 ),
			'totals'    => array( 'items' => 100, 'links' => 40, 'faq' => 10 ),
			'faq_drafts' => 4,
			'links'     => array( 'at' => 1, 'orphan' => 8, 'broken' => 2 ),
			'redirects' => array( 'active' => 10, 'hits' => 200, 'log404' => 50 ),
			'urls'      => array(),
		);
		$all  = '';
		foreach ( rankweb_widget_kpis( $d ) as $g ) {
			$bars = array_values( array_filter( $g['rows'], static fn( $r ) => isset( $r['total'] ) ) );
			$all .= $bars ? rankweb_dash_meters( $bars ) : '';
		}
		$this->assertStringContainsString( 'aria-valuenow="25"', $all );
		$this->assertStringContainsString( 'aria-label="Missing a title: 25 of 100"', $all );
		$this->assertStringContainsString( 'width="25"', $all, 'the bar is drawn with an attribute, not a style' );
		$this->assertStringContainsString( ': 4 of 10"', $all, 'FAQ drafts out of every question' );
		$this->assertStringContainsString( ': 8 of 40"', $all, 'orphans out of pages audited' );
		$this->assertStringContainsString( 'width="100"', $all, 'redirect hits are the largest of the three' );
		$this->assertStringNotContainsString( 'of 200', $all, 'relative bars say no total' );
		$this->assertStringNotContainsString( 'style=', $all, 'no inline style' );
	}

	public function testTheBoxStylesAreScopedToItsId(): void {
		$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/dashboard.css' );
		$this->assertStringContainsString( '#rankweb_dashboard {', $css );
		$this->assertStringContainsString( '#rankweb_dashboard .rankweb-meter', $css );
	}

	public function testNoKitsDashCallLeftInThePlugin(): void {
		$bad = array();
		$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ), FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( 'php' !== $f->getExtension() || false !== strpos( $f->getPathname(), '/tests/' ) ) {
				continue;
			}
			if ( preg_match( '/kits_dash_/', (string) file_get_contents( $f->getPathname() ) ) ) {
				$bad[] = $f->getPathname();
			}
		}
		$this->assertSame( array(), $bad );
	}
}
