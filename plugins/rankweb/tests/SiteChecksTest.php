<?php
/**
 * PHPUnit tests for the site checks (includes/modules/site-checks/class-rankweb-site-checks.php): address variants and
 * what their answers mean, links to another form of an address, robots.txt access, the IndexNow body. No WordPress.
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
require_once dirname( __DIR__ ) . '/includes/modules/site-checks/class-rankweb-site-checks.php';

/** Site checks. */
final class SiteChecksTest extends PHPUnit\Framework\TestCase {

	public function testTheOtherAddressesOfHomeAndAPageAreAsked(): void {
		$v    = RankWeb_Site_Checks::variants( 'https://example.org/', 'https://example.org/guide/', 'add' );
		$urls = array_column( $v, 'url' );
		$this->assertSame( 7, count( $v ), 'three host forms of each, plus the page without its slash' );
		$this->assertTrue( in_array( 'http://www.example.org/', $urls, true ) );
		$this->assertTrue( in_array( 'https://www.example.org/guide/', $urls, true ) );
		$this->assertTrue( in_array( 'https://example.org/guide', $urls, true ) );
		$this->assertFalse( in_array( 'https://example.org/', $urls, true ), 'the canonical address itself is not asked' );
	}

	public function testOnePermanentRedirectToTheRightAddressIsFine(): void {
		$c = 'https://example.org/';
		$this->assertSame( 'ok', RankWeb_Site_Checks::verdict( array( array( 'code' => 301, 'location' => 'https://EXAMPLE.org/' ) ), $c ) );
		$this->assertSame( 'ok', RankWeb_Site_Checks::verdict( array( array( 'code' => 308, 'location' => 'https://example.org' ) ), $c ) );
		$this->assertSame( 'none', RankWeb_Site_Checks::verdict( array( array( 'code' => 0, 'location' => '' ) ), $c ), 'a host not in use' );
	}

	public function testTemporaryChainedDuplicateAndWrongRedirectsAreProblems(): void {
		$c = 'https://example.org/';
		$this->assertSame( 'temporary', RankWeb_Site_Checks::verdict( array( array( 'code' => 302, 'location' => $c ) ), $c ) );
		$this->assertSame( 'chain', RankWeb_Site_Checks::verdict( array( array( 'code' => 301, 'location' => 'https://www.example.org/' ), array( 'code' => 301, 'location' => $c ), array( 'code' => 200, 'location' => '' ) ), $c ) );
		$this->assertSame( 'duplicate', RankWeb_Site_Checks::verdict( array( array( 'code' => 200, 'location' => '' ) ), $c ) );
		$this->assertSame( 'elsewhere', RankWeb_Site_Checks::verdict( array( array( 'code' => 301, 'location' => 'https://example.org/home' ) ), $c ) );
		$this->assertSame( 'error', RankWeb_Site_Checks::verdict( array( array( 'code' => 500, 'location' => '' ) ), $c ) );
	}

	public function testLinksToAnotherFormOfAnAddressAreFound(): void {
		$h = 'https://example.org/';
		$this->assertTrue( RankWeb_Site_Checks::off_form( 'http://example.org/guide/', $h, 'add' ), 'http' );
		$this->assertTrue( RankWeb_Site_Checks::off_form( 'https://www.example.org/guide/', $h, 'add' ), 'the www twin' );
		$this->assertTrue( RankWeb_Site_Checks::off_form( 'https://example.org/guide', $h, 'add' ), 'no slash' );
		$this->assertTrue( RankWeb_Site_Checks::off_form( '/guide', $h, 'add' ), 'a relative link without its slash' );
		$this->assertTrue( RankWeb_Site_Checks::off_form( 'https://example.org/guide/', $h, 'strip' ), 'a slash where the site has none' );
		$this->assertFalse( RankWeb_Site_Checks::off_form( 'https://example.org/guide/?x=1#a', $h, 'add' ) );
		$this->assertFalse( RankWeb_Site_Checks::off_form( 'https://example.org/sitemap.xml', $h, 'add' ), 'a file' );
		$this->assertFalse( RankWeb_Site_Checks::off_form( 'https://other.org/guide', $h, 'add' ), 'another site' );
		$this->assertFalse( RankWeb_Site_Checks::off_form( 'mailto:a@example.org', $h, 'add' ) );
		$this->assertFalse( RankWeb_Site_Checks::off_form( 'https://example.org/Guide', $h, '' ), 'plain permalinks: no slash rule' );
	}

	public function testRobotsTxtAccessFollowsTheCrawlersOwnGroupThenStar(): void {
		$txt = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nUser-agent: GPTBot\nUser-agent: CCBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow: /private/\n";
		$this->assertSame( array( 'allowed' => false, 'group' => 'gptbot' ), RankWeb_Site_Checks::robots_allows( $txt, 'GPTBot' ) );
		$this->assertFalse( RankWeb_Site_Checks::robots_allows( $txt, 'CCBot' )['allowed'], 'two names share one group' );
		$this->assertTrue( RankWeb_Site_Checks::robots_allows( $txt, 'ClaudeBot' )['allowed'], 'its own group allows /' );
		$this->assertTrue( RankWeb_Site_Checks::robots_allows( $txt, 'Bingbot' )['allowed'], 'the * group' );
		$this->assertTrue( RankWeb_Site_Checks::robots_allows( $txt, 'Bingbot', '/wp-admin/admin-ajax.php' )['allowed'], 'the longer Allow wins' );
		$this->assertFalse( RankWeb_Site_Checks::robots_allows( "User-agent: *\nDisallow: /\n", 'Googlebot' )['allowed'] );
		$this->assertTrue( RankWeb_Site_Checks::robots_allows( "User-agent: *\nDisallow:\n", 'Googlebot' )['allowed'], 'an empty Disallow allows all' );
		$this->assertTrue( isset( RankWeb_Site_Checks::crawlers()['Bingbot'], RankWeb_Site_Checks::crawlers()['GPTBot'] ) );
	}

	public function testIndexNowSendsOnlyThisHostsAddressesOnce(): void {
		$b = RankWeb_Site_Checks::indexnow_body( 'https://example.org/', 'abcd1234efgh', array( 'https://example.org/a/', 'https://example.org/a/', 'https://other.org/b/' ) );
		$this->assertSame( 'example.org', $b['host'] );
		$this->assertSame( 'https://example.org/abcd1234efgh.txt', $b['keyLocation'] );
		$this->assertSame( array( 'https://example.org/a/' ), $b['urlList'] );
		$this->assertSame( array(), RankWeb_Site_Checks::indexnow_body( 'https://example.org/', 'bad key!', array( 'https://example.org/a/' ) ) );
		$this->assertSame( array(), RankWeb_Site_Checks::indexnow_body( 'https://example.org/', 'abcd1234efgh', array( 'https://other.org/' ) ) );
		$this->assertFalse( RankWeb_Site_Checks::indexnow_key_ok( 'short' ) );
	}
}
