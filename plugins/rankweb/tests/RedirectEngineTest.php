<?php
/**
 * PHPUnit tests for the redirect matcher (includes/modules/redirects/class-rankweb-redirect-engine.php). No WordPress.
 *
 * With PHPUnit:    phpunit plugins/rankweb/tests/RedirectEngineTest.php
 * Without PHPUnit: php plugins/rankweb/tests/phpunit-lite.php (runs every *Test.php; the Deploy check runs this)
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

require_once dirname( __DIR__ ) . '/includes/modules/redirects/class-rankweb-redirect-engine.php';

/** Normalising, matching, loop guards, validation, the allowlist and the skip rules. */
final class RedirectEngineTest extends PHPUnit\Framework\TestCase {

	private const HOME = 'example.org';

	private function rule( int $id, string $source, string $dest, string $type = 'exact', int $code = 301, int $active = 1 ): array {
		return array(
			'id'          => $id,
			'source'      => $source,
			'match_type'  => $type,
			'destination' => $dest,
			'status_code' => $code,
			'active'      => $active,
		);
	}

	/** A lookup over an array of rules, as the store's lookup does it. */
	private function lookup( array $rules ): callable {
		return fn( string $path, string $query ) => RankWeb_Redirect_Engine::match( $rules, $path, $query, self::HOME );
	}

	private function resolve( array $rules, string $uri, array $allowed = array() ): array {
		$n = RankWeb_Redirect_Engine::normalise_request( $uri );
		return RankWeb_Redirect_Engine::resolve( $this->lookup( $rules ), $n['path'], $n['query'], self::HOME, $allowed );
	}

	/* ---------- Normalising ---------- */

	public function testRequestIsNormalised(): void {
		$n = RankWeb_Redirect_Engine::normalise_request( '//Old//Page/?b=2&a=1&#frag' );
		$this->assertSame( '/Old/Page', $n['path'], 'slashes collapsed, trailing slash gone, case kept' );
		$this->assertSame( '/old/page', $n['key'], 'the key is lower case' );
		$this->assertSame( 'a=1&b=2', $n['query'], 'parameters in order, fragment dropped' );
		$this->assertSame( '/', RankWeb_Redirect_Engine::normalise_request( '/' )['path'] );
		$this->assertSame( '/', RankWeb_Redirect_Engine::normalise_request( '' )['path'] );
		$this->assertSame( '/a b', RankWeb_Redirect_Engine::normalise_request( '/a%20b/' )['path'], 'percent-decoded' );
		$this->assertSame( '/ab', RankWeb_Redirect_Engine::normalise_request( "/a%00b%0D%0A" )['path'], 'control characters removed' );
	}

	public function testSubfolderIsStripped(): void {
		$this->assertSame( '/old', RankWeb_Redirect_Engine::strip_base( '/blog/old', '/blog' ) );
		$this->assertSame( '/', RankWeb_Redirect_Engine::strip_base( '/blog', '/blog/' ) );
		$this->assertSame( '/blogger/old', RankWeb_Redirect_Engine::strip_base( '/blogger/old', '/blog' ), 'only a whole folder name' );
		$this->assertSame( '/old', RankWeb_Redirect_Engine::strip_base( '/old', '' ) );
	}

	/* ---------- Exact ---------- */

	public function testExactMatchIgnoresTrailingSlashAndCase(): void {
		$rules = array( $this->rule( 1, '/old-page', '/new-page/' ) );
		foreach ( array( '/old-page', '/old-page/', '/OLD-Page/', '//old-page//' ) as $uri ) {
			$r = $this->resolve( $rules, $uri );
			$this->assertSame( 'redirect', $r['result'], $uri );
			$this->assertSame( '/new-page/', $r['target'] );
			$this->assertSame( 301, $r['code'] );
		}
		$this->assertSame( 'none', $this->resolve( $rules, '/old-page/child' )['result'], 'a longer path is not the rule' );
		$this->assertSame( 'none', $this->resolve( $rules, '/other' )['result'] );
	}

	public function testExactSourceWithAQueryMatchesOnlyThatQueryAndWins(): void {
		$rules = array(
			$this->rule( 1, '/shop', '/store/' ),
			$this->rule( 2, '/shop?id=5&x=1', '/store/five/' ),
		);
		$this->assertSame( '/store/five/', $this->resolve( $rules, '/shop?x=1&id=5' )['target'], 'the same parameters in any order, and more specific' );
		$this->assertSame( '/store/', $this->resolve( $rules, '/shop?id=6' )['target'], 'another query falls back to the plain rule' );
		$this->assertSame( '/store/', $this->resolve( $rules, '/shop' )['target'] );
		$only = array( $this->rule( 2, '/shop?id=5', '/store/five/' ) );
		$this->assertSame( 'none', $this->resolve( $only, '/shop' )['result'], 'a source with a query does not match the bare path' );
	}

	public function testInactiveRulesAreIgnored(): void {
		$this->assertSame( 'none', $this->resolve( array( $this->rule( 1, '/a', '/b/', 'exact', 301, 0 ) ), '/a' )['result'] );
	}

	/* ---------- Regex ---------- */

	public function testRegexWithCaptureGroups(): void {
		$rules = array( $this->rule( 1, '^news/(\d{4})/(.+)$', '/blog/$1/${2}/', 'regex' ) );
		$r     = $this->resolve( $rules, '/News/2024/hello-world/' );
		$this->assertSame( 'redirect', $r['result'] );
		$this->assertSame( '/blog/2024/hello-world/', $r['target'] );
		$this->assertSame( 'none', $this->resolve( $rules, '/news/24/x' )['result'] );
	}

	public function testCapturedTextIsEncodedSoItCannotInjectAHeaderOrAHost(): void {
		$rules = array( $this->rule( 1, '^go/(.*)$', '$1', 'regex' ) );
		$m     = RankWeb_Redirect_Engine::match( $rules, '/go/%0D%0ASet-Cookie:x', '', self::HOME );
		$this->assertSame( 'Set-Cookie%3Ax', $m['target'], 'control characters are dropped when the path is cleaned, and the colon stays encoded' );
		$m = RankWeb_Redirect_Engine::match( array( $this->rule( 1, '^go/(.*)$', '/$1', 'regex' ) ), '/go//evil.com/x', '', self::HOME );
		$this->assertSame( '/evil.com/x', $m['target'], 'the doubled slash was collapsed when the request was cleaned, so no protocol-relative address results' );
		$m = RankWeb_Redirect_Engine::match( array( $this->rule( 1, '^go/(.*)$', '//$1', 'regex' ) ), '/go/evil.com/x', '', self::HOME );
		$r = RankWeb_Redirect_Engine::resolve( $this->lookup( array( $this->rule( 1, '^go/(.*)$', '//$1', 'regex' ) ) ), '/go/evil.com/x', '', self::HOME, array() );
		$this->assertSame( 'none', $r['result'], 'a protocol-relative destination is another host, and that host is not allowed' );
	}

	public function testExactIsTriedBeforeRegexWhateverTheOrder(): void {
		$rules = array(
			$this->rule( 1, '^products/(.*)$', '/catalogue/$1', 'regex' ),
			$this->rule( 2, '/products/special', '/offers/' ),
		);
		$this->assertSame( '/offers/', $this->resolve( $rules, '/products/special' )['target'] );
		$this->assertSame( '/catalogue/other', $this->resolve( $rules, '/products/other' )['target'] );
	}

	public function testOnlyTheFirstTwoHundredPatternsAreTried(): void {
		$rules = array();
		for ( $i = 1; $i <= 200; $i++ ) {
			$rules[] = $this->rule( $i, '^never-' . $i . '$', '/x/', 'regex' );
		}
		$rules[] = $this->rule( 201, '^late$', '/found/', 'regex' );
		$this->assertSame( 'none', $this->resolve( $rules, '/late' )['result'], 'rule 201 is past the cap' );
		array_shift( $rules );
		$this->assertSame( 'redirect', $this->resolve( $rules, '/late' )['result'], 'inside the cap it matches' );
	}

	public function testABrokenStoredPatternIsSkippedQuietly(): void {
		$rules = array( $this->rule( 1, '([', '/x/', 'regex' ), $this->rule( 2, '^ok$', '/fine/', 'regex' ) );
		$this->assertSame( '/fine/', $this->resolve( $rules, '/ok' )['target'] );
	}

	/* ---------- Loops and chains ---------- */

	public function testADestinationEqualToTheSourceIsNotServed(): void {
		$rules = array( $this->rule( 1, '/a', '/a/' ), $this->rule( 2, '/b', 'https://example.org/B' ) );
		$this->assertSame( 'none', $this->resolve( $rules, '/a' )['result'] );
		$this->assertSame( 'none', $this->resolve( $rules, '/b' )['result'], 'same page by its full address' );
	}

	public function testALoopOfTwoGetsNoRedirect(): void {
		$rules = array( $this->rule( 1, '/a', '/b/' ), $this->rule( 2, '/b', '/a/' ) );
		$this->assertSame( 'loop', $this->resolve( $rules, '/a' )['result'] );
		$this->assertSame( 'loop', $this->resolve( $rules, '/b' )['result'] );
	}

	public function testAChainIsAnsweredWithOneRedirectToItsEnd(): void {
		$rules = array( $this->rule( 1, '/a', '/b/' ), $this->rule( 2, '/b', '/c/' ), $this->rule( 3, '/c', '/d/' ) );
		$r     = $this->resolve( $rules, '/a' );
		$this->assertSame( 'redirect', $r['result'] );
		$this->assertSame( '/d/', $r['target'] );
		$this->assertSame( array( 1, 2, 3 ), $r['rule_ids'], 'each rule that answered is counted' );
	}

	public function testAChainLongerThanTheLimitGetsNoRedirect(): void {
		$rules = array();
		for ( $i = 1; $i <= 6; $i++ ) {
			$rules[] = $this->rule( $i, '/p' . $i, '/p' . ( $i + 1 ) . '/' );
		}
		$this->assertSame( 'loop', $this->resolve( $rules, '/p1' )['result'], 'six hops is over the four allowed' );
		$this->assertSame( 'redirect', $this->resolve( $rules, '/p3' )['result'], 'a chain of four is allowed' );
		$this->assertSame( '/p7/', $this->resolve( $rules, '/p3' )['target'] );
	}

	public function testAChainKeepsTheWeakestCode(): void {
		$rules = array( $this->rule( 1, '/a', '/b/', 'exact', 301 ), $this->rule( 2, '/b', '/c/', 'exact', 302 ) );
		$this->assertSame( 302, $this->resolve( $rules, '/a' )['code'], 'a temporary step makes the whole redirect temporary' );
		$rules = array( $this->rule( 1, '/a', '/b/', 'exact', 308 ), $this->rule( 2, '/b', '/c/', 'exact', 301 ) );
		$this->assertSame( 308, $this->resolve( $rules, '/a' )['code'] );
	}

	public function testARegexThatKeepsMatchingItsOwnOutputGetsNoRedirect(): void {
		$rules = array( $this->rule( 1, '^(.*)$', '/n/$1', 'regex' ) );
		$this->assertSame( 'loop', $this->resolve( $rules, '/anything' )['result'], 'the path grows each hop until the limit' );
	}

	public function testAChainThatEndsInGoneRedirectsToTheGonePage(): void {
		$rules = array( $this->rule( 1, '/a', '/b/' ), $this->rule( 2, '/b', '', 'exact', 410 ) );
		$r     = $this->resolve( $rules, '/a' );
		$this->assertSame( 'redirect', $r['result'] );
		$this->assertSame( '/b/', $r['target'], 'the visitor reaches /b/ and gets its 410 there' );
	}

	/* ---------- Status ---------- */

	public function testGoneCodesPrintTheStatusAndDoNotRedirect(): void {
		foreach ( array( 410, 451 ) as $code ) {
			$r = $this->resolve( array( $this->rule( 7, '/removed', '', 'exact', $code ) ), '/removed/' );
			$this->assertSame( 'gone', $r['result'] );
			$this->assertSame( $code, $r['code'] );
			$this->assertSame( '', $r['target'] );
			$this->assertSame( array( 7 ), $r['rule_ids'] );
		}
		$this->assertSame( 'gone', RankWeb_Redirect_Engine::code_kind( 410 ) );
		$this->assertSame( 'redirect', RankWeb_Redirect_Engine::code_kind( 308 ) );
		$this->assertSame( 'invalid', RankWeb_Redirect_Engine::code_kind( 200 ) );
		$this->assertSame( 'invalid', RankWeb_Redirect_Engine::code_kind( 303 ) );
	}

	/* ---------- Blocked paths and skipped requests ---------- */

	public function testBlockedPathsAreNeverRedirected(): void {
		foreach ( array( '/wp-admin/', '/WP-Admin/edit.php', '/wp-login.php', '/wp-json/wp/v2/posts', '/wp-cron.php', '/xmlrpc.php', '//wp-admin//x' ) as $p ) {
			$this->assertTrue( RankWeb_Redirect_Engine::is_blocked( $p ), $p );
		}
		foreach ( array( '/', '/wp-admin-guide/', '/blog/wp-admin', '/wp-content/uploads/a.png' ) as $p ) {
			$this->assertFalse( RankWeb_Redirect_Engine::is_blocked( $p ), $p );
		}
		$rules = array( $this->rule( 1, '^wp-admin/(.*)$', '/x/$1', 'regex' ) );
		$this->assertSame( 'none', $this->resolve( $rules, '/wp-admin/x' )['result'], 'even a pattern that would match' );
	}

	public function testAChainThatReachesABlockedPathStopsThere(): void {
		$rules = array( $this->rule( 1, '/dashboard', '/wp-admin/' ), $this->rule( 2, '^wp-admin/?$', '/hacked/', 'regex' ) );
		$r     = $this->resolve( $rules, '/dashboard' );
		$this->assertSame( '/wp-admin/', $r['target'] );
	}

	public function testSkippedRequests(): void {
		$this->assertFalse( RankWeb_Redirect_Engine::skip_request( array( 'method' => 'GET' ) ) );
		$this->assertFalse( RankWeb_Redirect_Engine::skip_request( array( 'method' => 'head' ) ) );
		foreach ( array( 'admin', 'ajax', 'cron', 'rest', 'preview' ) as $flag ) {
			$this->assertTrue( RankWeb_Redirect_Engine::skip_request( array( $flag => true, 'method' => 'GET' ) ), $flag );
		}
		$this->assertTrue( RankWeb_Redirect_Engine::skip_request( array( 'method' => 'POST' ) ) );
		$this->assertTrue( RankWeb_Redirect_Engine::skip_request( array( 'method' => 'DELETE' ) ) );
	}

	/* ---------- Destinations and the allowlist ---------- */

	public function testDestinationsAreClassified(): void {
		$c = fn( string $d, array $allow = array() ) => RankWeb_Redirect_Engine::classify( $d, self::HOME, $allow );
		$this->assertSame( 'internal', $c( '/new/?a=1#top' )['kind'] );
		$this->assertSame( '/new/?a=1#top', $c( '/new/?a=1#top' )['url'] );
		$this->assertSame( 'internal', $c( 'https://example.org/new/' )['kind'] );
		$this->assertSame( '/new/', $c( 'http://www.example.org/new/' )['url'], 'this site by its full address, with or without www' );
		$this->assertSame( '/', $c( 'https://example.org' )['url'] );
		$this->assertSame( 'invalid', $c( 'https://other.test/x' )['kind'], 'another host, not allowed' );
		$ok = $c( 'https://OTHER.test/x?y=1', array( 'other.test' ) );
		$this->assertSame( 'external', $ok['kind'] );
		$this->assertSame( 'https://other.test/x?y=1', $ok['url'] );
		$this->assertSame( 'external', $c( 'https://www.other.test/', array( 'other.test' ) )['kind'], 'www is the same host' );
		$this->assertSame( 'invalid', $c( 'https://other.test.evil.com/', array( 'other.test' ) )['kind'], 'a suffix is not the host' );
		$this->assertSame( 'invalid', $c( 'https://other.test@evil.com/', array( 'other.test' ) )['kind'], 'the host after @ is the real one' );
		$this->assertSame( 'invalid', $c( 'https://user:pw@other.test/', array( 'other.test' ) )['kind'], 'no user name or password' );
	}

	public function testUnsafeDestinationsAreRefused(): void {
		$bad = array( '', 'javascript:alert(1)', 'data:text/html,x', 'ftp://example.org/x', '//evil.com/x', '/\\evil.com', '/a b', "/a\r\nLocation: x", 'new-page/', 'example.org/x', '/a"b', '/<script>' );
		foreach ( $bad as $d ) {
			$this->assertSame( 'invalid', RankWeb_Redirect_Engine::classify( $d, self::HOME, array( 'other.test' ) )['kind'], var_export( $d, true ) );
		}
		$this->assertSame( 'invalid', RankWeb_Redirect_Engine::classify( '/' . str_repeat( 'a', 2001 ), self::HOME, array() )['kind'], 'too long' );
		$this->assertSame( 'external', RankWeb_Redirect_Engine::classify( '//other.test/x', self::HOME, array( 'other.test' ) )['kind'], 'protocol-relative to an allowed host' );
	}

	public function testAHostWithAPortNeedsThePortInTheList(): void {
		$this->assertSame( 'invalid', RankWeb_Redirect_Engine::classify( 'https://other.test:8443/', self::HOME, array( 'other.test' ) )['kind'] );
		$this->assertSame( 'external', RankWeb_Redirect_Engine::classify( 'https://other.test:8443/', self::HOME, array( 'other.test:8443' ) )['kind'] );
	}

	/* ---------- Validation ---------- */

	private function check( array $in, array $allow = array() ): array {
		return RankWeb_Redirect_Engine::validate( $in, self::HOME, $allow );
	}

	public function testAGoodRuleIsTidied(): void {
		$v = $this->check(
			array(
				'source'      => 'Old//Page/?b=2&a=1',
				'destination' => 'https://example.org/new/',
			)
		);
		$this->assertSame( array(), $v['errors'] );
		$this->assertSame( '/Old/Page?a=1&b=2', $v['rule']['source'] );
		$this->assertSame( '/new/', $v['rule']['destination'], 'this site by its full address is stored as a path' );
		$this->assertSame( 301, $v['rule']['status_code'] );
		$this->assertSame( 'exact', $v['rule']['match_type'] );
		$this->assertSame( 1, $v['rule']['active'] );
		$this->assertSame( 0, $this->check( array( 'source' => '/a', 'destination' => '/b', 'active' => false ) )['rule']['active'] );
		$this->assertSame( '/a', $this->check( array( 'source' => 'https://www.example.org/a/', 'destination' => '/b' ) )['rule']['source'], 'a full address of this site as the source' );
	}

	public function testBadRulesAreRefusedWithAReason(): void {
		$err = fn( array $in, array $allow = array() ) => implode( ' ', $this->check( $in, $allow )['errors'] );
		$this->assertStringContainsString( 'No source', $err( array( 'source' => '  ', 'destination' => '/b' ) ) );
		$this->assertStringContainsString( 'status code', $err( array( 'source' => '/a', 'destination' => '/b', 'status_code' => 200 ) ) );
		$this->assertStringContainsString( 'match type', $err( array( 'source' => '/a', 'destination' => '/b', 'match_type' => 'glob' ) ) );
		$this->assertStringContainsString( 'No destination', $err( array( 'source' => '/a' ) ) );
		$this->assertStringContainsString( 'allowed list', $err( array( 'source' => '/a', 'destination' => 'https://other.test/' ) ) );
		$this->assertSame( '', $err( array( 'source' => '/a', 'destination' => 'https://other.test/' ), array( 'other.test' ) ) );
		$this->assertStringContainsString( 'home page', $err( array( 'source' => '/', 'destination' => '/b' ) ) );
		$this->assertStringContainsString( 'cannot be redirected', $err( array( 'source' => '/wp-admin/x', 'destination' => '/b' ) ) );
		$this->assertStringContainsString( 'cannot be redirected', $err( array( 'source' => '/wp-login.php', 'destination' => '/b' ) ) );
		$this->assertStringContainsString( 'path on this site', $err( array( 'source' => 'https://evil.com/a', 'destination' => '/b' ) ) );
		$this->assertStringContainsString( 'too long', $err( array( 'source' => '/' . str_repeat( 'a', 600 ), 'destination' => '/b' ) ) );
		$this->assertStringContainsString( 'control character', $err( array( 'source' => "/a\x01b", 'destination' => '/b' ) ) );
		$this->assertStringContainsString( 'same as the source', $err( array( 'source' => '/a', 'destination' => '/A/' ) ) );
		$this->assertStringContainsString( 'same as the source', $err( array( 'source' => '/a?x=1', 'destination' => 'https://example.org/a?x=1' ) ) );
		$this->assertSame( '', $err( array( 'source' => '/a', 'destination' => '/a?x=1' ) ), 'adding a query is a different address' );
	}

	public function testGoneRulesNeedNoDestination(): void {
		$v = $this->check( array( 'source' => '/gone', 'destination' => 'javascript:x', 'status_code' => 410 ) );
		$this->assertSame( array(), $v['errors'], 'the destination is ignored for 410' );
		$this->assertSame( '', $v['rule']['destination'] );
		$this->assertSame( 451, $this->check( array( 'source' => '/gone', 'status_code' => '451' ) )['rule']['status_code'] );
	}

	public function testRegexRulesAreCheckedBeforeTheyAreStored(): void {
		$err = fn( array $in ) => implode( ' ', $this->check( $in + array( 'match_type' => 'regex' ) )['errors'] );
		$this->assertSame( '', $err( array( 'source' => '^news/(.*)$', 'destination' => '/blog/$1' ) ) );
		$this->assertStringContainsString( 'not a valid regular expression', $err( array( 'source' => '([', 'destination' => '/b' ) ) );
		$this->assertStringContainsString( 'hang the server', $err( array( 'source' => '^(a+)+$', 'destination' => '/b' ) ) );
		$this->assertStringContainsString( 'hang the server', $err( array( 'source' => '^(\w*)*x$', 'destination' => '/b' ) ) );
		$this->assertStringContainsString( 'matches its own destination', $err( array( 'source' => '^(.*)$', 'destination' => '/new/$1' ) ) );
		$this->assertStringContainsString( 'matches its own destination', $err( array( 'source' => '^blog', 'destination' => '/blog/x/' ) ) );
		$this->assertSame( '', $err( array( 'source' => '^old/(.*)$', 'destination' => '/new/$1' ) ) );
		$this->assertStringContainsString( 'allowed list', $err( array( 'source' => '^(.*)$', 'destination' => 'https://other.test/$1' ) ), 'an external destination needs the allowlist' );
	}

	public function testARegexSourceIsKeptAsTyped(): void {
		$v = $this->check( array( 'match_type' => 'regex', 'source' => '^Old/(\d+)$', 'destination' => '/n/$1' ) );
		$this->assertSame( '^Old/(\d+)$', $v['rule']['source'] );
		$this->assertSame( array(), $v['errors'] );
	}

	/* ---------- Hashes ---------- */

	public function testLookupHashesMatchTheSourceKeys(): void {
		$h = RankWeb_Redirect_Engine::lookup_hashes( '/Shop', 'id=5' );
		$this->assertSame( array( md5( '/shop?id=5' ), md5( '/shop' ) ), $h );
		$this->assertSame( array( md5( '/shop' ) ), RankWeb_Redirect_Engine::lookup_hashes( '/Shop', '' ) );
		$this->assertSame( md5( '/shop?id=5' ), md5( RankWeb_Redirect_Engine::source_key( '/Shop/?id=5' ) ) );
	}
}
