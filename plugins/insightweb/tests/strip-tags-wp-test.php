<?php
/**
 * Plugin Check: the four error-message cleaners use wp_strip_all_tags() instead of strip_tags(). For the messages these calls
 * see (an API's error text: plain words, a little markup, a key to remove) the shown reason is the same as before; the one
 * difference, on purpose, is that the contents of <script> and <style> are dropped too, and the ends are trimmed.
 *
 * RUN ON A THROWAWAY INSTALL ONLY (it reads, writes nothing). Run with wp eval-file:
 *
 *   wp eval-file plugins/insightweb/tests/strip-tags-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'wp_strip_all_tags' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
require_once $dir . 'includes/integrations/pinterest.php';
require_once $dir . 'includes/integrations/meta.php';
require_once $dir . 'includes/integrations/openai.php';
require_once $dir . 'includes/integrations/rest-reader.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

// The messages these calls see: an API's own text. Each is cleaned the old way for the reference.
$messages = array(
	'plain words'          => 'The token is not valid',
	'a little markup'      => 'Invalid <b>token</b>, see <a href="https://example.test/docs">the docs</a>',
	'padded'               => "  padded words \n",
	'less-than in prose'   => 'value is a < b and c > d',
	'accents'              => 'Ungültiges Token — erneut versuchen',
	'only a tag'           => '<br>',
	'empty'                => '',
);

foreach ( $messages as $label => $m ) {
	$old = trim( strip_tags( $m ) );
	$ok( wp_strip_all_tags( $m ) === $old, "wp_strip_all_tags matches trim(strip_tags()) for: $label" );

	// Pinterest: the cleaned message is what the reason carries.
	$p = insightweb_pinterest_reason( array( 'message' => $m ), '', 400 );
	$ok( '' === $old || false !== strpos( $p, $old ), "Pinterest reason carries the cleaned message: $label" );
	$ok( false === strpos( $p, '<b>' ) && false === strpos( $p, '<a ' ), "Pinterest reason has no markup: $label" );

	// OpenAI: the same, with the key taken out.
	$o = insightweb_openai_reason( array( 'error' => array( 'message' => $m ) ), 'sk-SECRET', 400 );
	$ok( '' === $old || false !== strpos( $o, $old ), "OpenAI reason carries the cleaned message: $label" );

	// Meta: the same (a plain 400, so no special wording applies).
	$g = insightweb_meta_reason( array( 'message' => $m, 'code' => 100 ), '', 400 );
	$ok( '' === $old || false !== strpos( $g, $old ), "Meta reason carries the cleaned message: $label" );

	// Reader: the cleaned message, whitespace folded, cut at 160.
	$ref = mb_substr( trim( (string) preg_replace( '/\s+/', ' ', strip_tags( $m ) ) ), 0, 160 );
	$r   = insightweb_service_message( 400, wp_json_encode( array( 'error' => array( 'message' => $m ) ) ) );
	$ok( '' === $ref || false !== strpos( $r, $ref ), "Reader message carries the cleaned message: $label" );
}

// A key inside a tag is still taken out.
$o = insightweb_openai_reason( array( 'error' => array( 'message' => 'bad key <i>sk-SECRET</i>' ) ), 'sk-SECRET', 401 );
$ok( false === strpos( $o, 'sk-SECRET' ) && false !== strpos( $o, '[key]' ), 'OpenAI reason still removes the key' );
$pn = insightweb_pinterest_reason( array( 'message' => 'bad <i>tok-123</i>' ), 'tok-123', 401 );
$ok( false === strpos( $pn, 'tok-123' ), 'Pinterest reason still removes the token' );

// Reader: a long message is still cut at 160.
$long = str_repeat( 'word ', 80 );
$r    = insightweb_service_message( 500, wp_json_encode( array( 'message' => $long ) ) );
$ok( false !== strpos( $r, trim( mb_substr( trim( (string) preg_replace( '/\s+/', ' ', $long ) ), 0, 160 ) ) ), 'Reader message is still cut at 160' );

// The one difference, on purpose: script and style contents go too.
$ok( 'Oops' === wp_strip_all_tags( '<style>p{color:red}</style>Oops' ) && 'p{color:red}Oops' === strip_tags( '<style>p{color:red}</style>Oops' ), 'script and style contents are dropped (the one change)' );

// The files no longer call strip_tags().
foreach ( array( 'pinterest', 'meta', 'openai', 'rest-reader' ) as $f ) {
	$src = (string) file_get_contents( $dir . 'includes/integrations/' . $f . '.php' );
	$ok( 0 === preg_match( '/(?<![_a-z])strip_tags\(/', $src ), "$f.php does not call strip_tags()" );
}

echo $fail ? "FAILED: $fail\n" : "All ok\n";
