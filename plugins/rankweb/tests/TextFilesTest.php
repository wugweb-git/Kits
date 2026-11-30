<?php
/**
 * PHPUnit tests for text files at the site root (includes/modules/titles-meta/class-rankweb-text-files.php). No WordPress.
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

require_once dirname( __DIR__ ) . '/includes/modules/titles-meta/class-rankweb-text-files.php';

/** Text files. */
final class TextFilesTest extends PHPUnit\Framework\TestCase {

	public function testNamesAtTheRootOrInWellKnownOnly(): void {
		$this->assertSame( 'security.txt', RankWeb_Text_Files::name( '/Security.txt' ) );
		$this->assertSame( '.well-known/security.txt', RankWeb_Text_Files::name( '.well-known/security.txt' ) );
		$this->assertSame( 'ai-context.txt', RankWeb_Text_Files::name( 'ai-context.txt' ) );
		foreach ( array( 'robots.txt', 'llms.txt', 'llms-full.txt', '../wp-config.txt', 'a/b.txt', 'notes.md', 'x .txt', '.txt', 'wp-content/x.txt', '.well-known/../x.txt' ) as $bad ) {
			$this->assertSame( '', RankWeb_Text_Files::name( $bad ), $bad );
		}
	}

	public function testTheFieldBecomesFilesAndBack(): void {
		$field = "=== .well-known/security.txt\r\nContact: mailto:security@example.org\r\nExpires: 2027-11-30T00:00:00.000Z\r\n\r\n=== ai-context.txt\nAbout this site.\n\n=== robots.txt\nUser-agent: *\n=== empty.txt\n\n";
		$files = RankWeb_Text_Files::parse( $field );
		$this->assertSame( array( '.well-known/security.txt', 'ai-context.txt' ), array_keys( $files ), 'robots.txt is refused and an empty file is dropped' );
		$this->assertSame( "Contact: mailto:security@example.org\nExpires: 2027-11-30T00:00:00.000Z\n", $files['.well-known/security.txt'] );
		$this->assertSame( $files, RankWeb_Text_Files::parse( RankWeb_Text_Files::to_text( $files ) ), 'the field text reads back as the same files' );
	}

	public function testTextBeforeTheFirstMarkAndRepeatsAreIgnored(): void {
		$files = RankWeb_Text_Files::parse( "stray line\n=== a.txt\none\n=== A.txt\ntwo\n" );
		$this->assertSame( array( 'a.txt' => "one\n" ), $files );
	}

	public function testControlCharactersAndSizeAreLimited(): void {
		$this->assertSame( "ab\tc\n", RankWeb_Text_Files::body( "a\x00b\tc\x07" ) );
		$big = RankWeb_Text_Files::body( str_repeat( 'x', RankWeb_Text_Files::MAX_BYTES + 100 ) );
		$this->assertSame( RankWeb_Text_Files::MAX_BYTES + 1, strlen( $big ) );
		$this->assertSame( array(), RankWeb_Text_Files::clean( array( 'robots.txt' => 'x', 'ok.txt' => array( 'not text' ) ) ) );
	}

	public function testOnlyTheExactAddressIsAnswered(): void {
		$files = array(
			'security.txt'             => "Contact: x\n",
			'.well-known/security.txt' => "Contact: y\n",
		);
		$this->assertSame( "Contact: x\n", RankWeb_Text_Files::match( '/security.txt', '/', $files ) );
		$this->assertSame( "Contact: y\n", RankWeb_Text_Files::match( '/.well-known/security.txt', '/', $files ) );
		$this->assertSame( "Contact: y\n", RankWeb_Text_Files::match( '/blog/.well-known/security.txt', '/blog/', $files ), 'a site in a folder' );
		$this->assertSame( null, RankWeb_Text_Files::match( '/SECURITY.txt', '/', $files ) );
		$this->assertSame( null, RankWeb_Text_Files::match( '/other.txt', '/', $files ) );
		$this->assertSame( null, RankWeb_Text_Files::match( '/security.txt', '/blog/', $files ), 'outside the site folder' );
	}
}
