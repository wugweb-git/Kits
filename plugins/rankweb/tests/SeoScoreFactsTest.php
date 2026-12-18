<?php
/**
 * PHPUnit tests for what the SEO Score reads out of HTML (includes/modules/content-analysis/class-rankweb-seo-score-facts.php).
 * No WordPress.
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

require_once dirname( __DIR__ ) . '/includes/modules/content-analysis/class-rankweb-seo-score-facts.php';

/** The HTML facts. */
final class SeoScoreFactsTest extends PHPUnit\Framework\TestCase {

	private function html(): string {
		return '<h2>Why a stray dog needs help</h2><p>First paragraph with a stray dog.</p>'
			. '<h3>Who to call</h3><p>' . str_repeat( 'word ', 130 ) . '</p>'
			. '<img src="a.jpg" alt="A stray dog"><img src="b.jpg">'
			. '<a href="/other/">a</a><a href="https://www.example.org/x">b</a><a href="https://other.test/y">c</a><a href="#top">d</a><a href="mailto:a@b.test">e</a>'
			. '<script>var hidden = 1;</script><style>.x{}</style>';
	}

	public function testHeadingsImagesAndText(): void {
		$f = RankWeb_Seo_Score_Facts::from_html( $this->html(), 'example.org' );
		$this->assertSame( array( 'Why a stray dog needs help', 'Who to call' ), $f['headings'] );
		$this->assertSame( array( 'A stray dog', '' ), $f['images'] );
		$this->assertTrue( false !== strpos( $f['body'], 'First paragraph with a stray dog.' ) );
		$this->assertTrue( false === strpos( $f['body'], 'hidden' ), 'script text is not page text' );
	}

	public function testImageSizeAndLoadingAreRead(): void {
		$f = RankWeb_Seo_Score_Facts::from_html( '<img src="a.jpg" width="10" height="5" loading="lazy" alt="a"><img src="b.jpg" alt="b">' );
		$this->assertSame( array( array( 'sized' => true, 'lazy' => true ), array( 'sized' => false, 'lazy' => false ) ), $f['img_tags'] );
	}

	public function testParagraphLengths(): void {
		$f = RankWeb_Seo_Score_Facts::from_html( $this->html(), 'example.org' );
		$this->assertSame( array( 6, 130 ), $f['paragraph_words'] );
	}

	public function testLinksSplitBySiteHost(): void {
		$f = RankWeb_Seo_Score_Facts::from_html( $this->html(), 'example.org' );
		$this->assertSame( 2, $f['internal'], 'a relative address and the same host (www ignored)' );
		$this->assertSame( 1, $f['external'], '#, mailto: are not links to a page' );
		$g = RankWeb_Seo_Score_Facts::from_html( $this->html(), '' );
		$this->assertSame( 2, $g['external'], 'with no known host every absolute address is outside' );
	}

	public function testVideosAndContents(): void {
		$f = RankWeb_Seo_Score_Facts::from_html( '<video src="a.mp4"></video><iframe src="https://www.youtube.com/embed/x"></iframe><iframe src="https://maps.test/"></iframe><div class="wp-block-rank-math-toc-block"></div>' );
		$this->assertSame( 2, $f['videos'] );
		$this->assertTrue( $f['has_toc'] );
		$this->assertTrue( ! RankWeb_Seo_Score_Facts::from_html( '<p>Nothing here.</p>' )['has_toc'] );
	}

	public function testEmptyHtml(): void {
		$f = RankWeb_Seo_Score_Facts::from_html( '' );
		$this->assertSame( '', $f['body'] );
		$this->assertSame( array(), $f['headings'] );
		$this->assertSame( 0, $f['internal'] + $f['external'] );
	}
}
