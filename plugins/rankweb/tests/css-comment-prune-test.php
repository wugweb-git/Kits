<?php
/**
 * The CSS optimiser and a stylesheet that opens with a comment (PENDING.md, note of 3 Dec 2026): runs the real
 * rankweb_pipeline_css() from includes/modules/speed/speed-pipeline.php, with pruning on, over stylesheet files on disk, and
 * reads the <style data-rankweb-from="…"> it prints. A comment before the first rule (with a comma in it, or without one)
 * must not cost that rule; comment-like text in strings and urls stays as it is; a rule whose selector cannot be read is
 * kept unchanged. WordPress is not loaded.
 *
 * Usage: php plugins/rankweb/tests/css-comment-prune-test.php
 *
 * @package rankweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$tmp = sys_get_temp_dir() . '/rankweb-css-comment-' . getmypid();
@mkdir( $tmp . '/wp-content/themes/t', 0777, true );
define( 'ABSPATH', $tmp . '/' );
define( 'RANKWEB_PRUNE_CSS', true );

function add_action() {}
function add_filter() {}
function home_url() { return 'https://example.test'; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/\\' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }

require dirname( __DIR__ ) . '/includes/modules/speed/speed-pipeline.php';

$failed = 0;
$count  = 0;
$check  = function ( bool $ok, string $what, string $got = '' ) use ( &$failed, &$count ): void {
	++$count;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . ( $ok ? '' : "\n     got: " . $got ) . "\n";
	if ( ! $ok ) {
		++$failed;
	}
};

/** The inline style the pipeline prints for one stylesheet file, on a page with the given body. */
$inline = function ( string $file, string $css, string $body ) use ( $tmp ): string {
	file_put_contents( $tmp . '/wp-content/themes/t/' . $file, $css );
	$page = '<html><head><link rel="stylesheet" href="https://example.test/wp-content/themes/t/' . $file . '?ver=1" /></head><body>' . $body . '</body></html>';
	$out  = rankweb_pipeline_css( $page );
	return preg_match( '#<style data-rankweb-from="' . preg_quote( $file, '#' ) . '">(.*?)</style>#s', $out, $m ) ? $m[1] : '(no style printed) ' . $out;
};

// 1. A comment with a comma in it before the first rule (the cookie panel lost position:fixed).
$css = "/* Cookie panel (see #consent-docs), modal = --layer-overlay. */\n.cookie-banner-wrap { position: fixed; bottom: 0 }\n.unused-thing { color: red }\n";
$got = $inline( 'cookie.css', $css, '<div class="cookie-banner-wrap">x</div>' );
$check( '.cookie-banner-wrap{position: fixed;bottom: 0}' === $got, 'comment with a comma: the first rule is kept whole, the unused rule dropped', $got );
$check( false === strpos( $got, '*/' ) && false === strpos( $got, 'modal' ), 'comment with a comma: no comment text left in the output', $got );

// 2. A comment without a comma before the first rule (.post-card vanished with the comment).
$css = "/* Post cards. Layout notes in cards.md */\n.post-card { display: grid }\n.post-card__gone { a: 1 }\n";
$got = $inline( 'post-card.css', $css, '<article class="post-card">x</article>' );
$check( '.post-card{display: grid}' === $got, 'comment without a comma: the first rule is kept', $got );

// 3. A comment before an @media block: the block is read as @media and pruned inside.
$css = "/* tablet */ @media (min-width: 600px) { .post-card { gap: 1rem } .gone { a: 1 } }";
$got = $inline( 'media.css', $css, '<article class="post-card">x</article>' );
$check( '@media (min-width: 600px){.post-card{gap: 1rem}}' === $got, 'comment before @media: the block is pruned, not passed through', $got );

// 4. Comment-like text in strings and urls is left alone.
$css = "/* lead */\n.quote::before { content: \"/*\" }\n.quote::after { content: '*/' }\na[href^=\"/*\"] { color: red }\n.icon { background: url(\"data:image/svg+xml,%3Csvg/*x*/%3E\") }\n.dot { background: url(data:image/png;base64,iVBORw0KGgo=) }\n";
$got = $inline( 'strings.css', $css, '<p class="quote icon dot">x</p>' );
$want = '.quote::before{content: "/*"}.quote::after{content: \'*/\'}a[href^="/*"]{color: red}.icon{background: url("data:image/svg+xml,%3Csvg/*x*/%3E")}.dot{background: url(data:image/png;base64,iVBORw0KGgo=)}';
$check( $want === $got, 'strings and data urls with comment-like text are unchanged', $got );

// 5. A rule whose selector cannot be read is kept unchanged, never dropped.
$css = ".gone-a) .gone-b { a: 1 }\n.gone-c,,.gone-d { b: 2 }\n.gone-e { c: 3 }\n";
$got = $inline( 'odd.css', $css, '<p>x</p>' );
$check( '.gone-a) .gone-b{a: 1}.gone-c,,.gone-d{b: 2}' === $got, 'unreadable selectors are kept unchanged; a readable unused rule is still dropped', $got );

// 6. Comments between and inside selectors of later rules.
$css = ".a-used /* one */, /* two, three */ .b-gone { a: 1 }\n/* mid */ .c-used { b: 2 }\n";
$got = $inline( 'mid.css', $css, '<p class="a-used c-used">x</p>' );
$check( '.a-used{a: 1}.c-used{b: 2}' === $got, 'comments inside a selector list do not split or hide selectors', $got );

array_map( 'unlink', glob( $tmp . '/wp-content/themes/t/*' ) );
foreach ( array( '/wp-content/themes/t', '/wp-content/themes', '/wp-content', '' ) as $d ) {
	@rmdir( $tmp . $d );
}
echo "\n" . ( $count - $failed ) . " of $count passed\n";
exit( $failed ? 1 : 0 );
