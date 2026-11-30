<?php
/**
 * PHPUnit tests for verification tags and crawler rules (includes/modules/titles-meta/class-rankweb-site-tags.php). No WordPress.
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

require_once dirname( __DIR__ ) . '/includes/modules/titles-meta/class-rankweb-site-tags.php';

/** Site tags. */
final class SiteTagsTest extends PHPUnit\Framework\TestCase {

	public function testACodeOrAWholeTagGivesTheSameTag(): void {
		$esc  = static fn( $s ) => htmlspecialchars( $s, ENT_QUOTES );
		$a    = RankWeb_Site_Tags::verify_tags( array( 'google' => 'abc123_-X' ), $esc );
		$b    = RankWeb_Site_Tags::verify_tags( array( 'google' => '<meta name="google-site-verification" content="abc123_-X" />' ), $esc );
		$this->assertSame( $a, $b );
		$this->assertSame( array( '<meta name="google-site-verification" content="abc123_-X" />' ), $a );
	}

	public function testEmptyAndHostileCodesPrintNothingHarmful(): void {
		$esc = static fn( $s ) => $s;
		$this->assertSame( array(), RankWeb_Site_Tags::verify_tags( array( 'google' => '', 'bing' => '   ' ), $esc ) );
		$t = RankWeb_Site_Tags::verify_tags( array( 'bing' => 'x"><script>alert(1)</script>' ), $esc );
		$this->assertSame( array( '<meta name="msvalidate.01" content="xscriptalert1script" />' ), $t );
	}

	public function testCrawlersAreAddedOnceAndExistingGroupsKept(): void {
		$txt = "User-agent: *\nDisallow: /wp-admin/\n\nUser-agent: GPTBot\nDisallow: /private/\n";
		$out = RankWeb_Site_Tags::robots( $txt, array( 'GPTBot', 'ClaudeBot', 'ClaudeBot', 'bad name', '' ) );
		$this->assertSame( 1, substr_count( $out, 'User-agent: GPTBot' ) );
		$this->assertSame( 1, substr_count( $out, 'User-agent: ClaudeBot' ) );
		$this->assertTrue( false !== strpos( $out, "User-agent: ClaudeBot\nDisallow: /" ) );
		$this->assertTrue( false === strpos( $out, 'bad name' ) );
		$this->assertSame( $txt, RankWeb_Site_Tags::robots( $txt, array() ) );
	}

	public function testRobotsTxtExtrasAreAddedOnceAndNeverTwice(): void {
		$txt = "User-agent: *\nDisallow: /wp-admin/\n";
		$a   = RankWeb_Site_Tags::robots( $txt, array( 'GPTBot' ) );
		$this->assertStringContainsString( "User-agent: GPTBot\nDisallow: /\n", $a );
		$this->assertSame( $a, RankWeb_Site_Tags::robots( $a, array( 'GPTBot' ) ), 'a second pass changes nothing' );
		$b = RankWeb_Site_Tags::sitemap_line( $a, 'https://example.org/image-sitemap.xml' );
		$this->assertStringContainsString( "\nSitemap: https://example.org/image-sitemap.xml\n", $b );
		$this->assertSame( $b, RankWeb_Site_Tags::sitemap_line( $b, 'https://example.org/image-sitemap.xml' ), 'the sitemap line is added once' );
		$c = RankWeb_Site_Tags::sitemap_line( $b, 'https://example.org/video-sitemap.xml' );
		$this->assertSame( 2, substr_count( $c, 'Sitemap:' ), 'a second sitemap gets its own line' );
		$this->assertStringContainsString( 'User-agent: *', $c, 'the original rules stay' );
	}

	public function testRobotsTxtSitemapLineMatchesOnWholeLinesOnly(): void {
		$txt = "Sitemap: https://example.org/image-sitemap.xml.bak\n";
		$out = RankWeb_Site_Tags::sitemap_line( $txt, 'https://example.org/image-sitemap.xml' );
		$this->assertSame( 2, substr_count( $out, 'Sitemap:' ), 'a longer address is not the same sitemap' );
		$this->assertSame( 'x', RankWeb_Site_Tags::sitemap_line( 'x', '' ), 'an empty address adds nothing' );
		$same = "sitemap: https://example.org/image-sitemap.xml\n";
		$this->assertSame( $same, RankWeb_Site_Tags::sitemap_line( $same, 'https://example.org/image-sitemap.xml' ), 'letter case in the field name is ignored' );
	}

	public function testBlockedCrawlerIsMatchedCaseInsensitivelyAndEmptyTextWorks(): void {
		$txt = "user-agent: gptbot\nDisallow: /private/\n";
		$this->assertSame( $txt, RankWeb_Site_Tags::robots( $txt, array( 'GPTBot' ) ), 'a group that exists in another case is left alone' );
		$out = RankWeb_Site_Tags::robots( '', array( 'ClaudeBot' ) );
		$this->assertStringContainsString( "User-agent: ClaudeBot\nDisallow: /", $out );
	}
}
