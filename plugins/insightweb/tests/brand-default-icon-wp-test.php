<?php
/**
 * A brand or tool with no shipped icon and no stored logo shows the Default icon, never a letter tile (owner rule, 19 Dec 2026).
 * Run it on a local site only:  wp eval-file wp-content/plugins/insightweb/tests/brand-default-icon-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.Security.EscapeOutput -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_brand_icon' ) ) {
	fwrite( STDERR, "Run with wp eval-file on a site where InsightWeb is active.\n" );
	exit( 1 );
}
$fail = 0;
$ok   = function ( $name, $cond ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		$fail++;
	}
};
$keep = get_option( INSIGHTWEB_LOGOS_OPTION, null );
delete_option( INSIGHTWEB_LOGOS_OPTION );

foreach ( array( 'mistral' => 'Mistral' ) as $slug => $name ) {
	$chip = insightweb_brand_chip( $slug, $name );
	$ok( "$slug: no letter tile", false === strpos( $chip, 'insightweb-monogram' ) && false === strpos( $chip, 'monogram' ) );
	$ok( "$slug: the Default icon (key.svg) is shown", false !== strpos( $chip, 'assets/admin/icons/key.svg' ) );
	$ok( "$slug: the chip holds no letters", '' === trim( wp_strip_all_tags( $chip ) ) );
	$ok( "$slug: the chip stays decorative (aria-hidden, empty alt)", false !== strpos( $chip, 'aria-hidden="true"' ) && false !== strpos( $chip, 'alt=""' ) );
}
foreach ( array( 'amplitude' => 'Amplitude project API key', 'hotjar' => 'Hotjar Site ID', 'contextdev' => 'Context.dev API key' ) as $slug => $name ) {
	$chip = insightweb_brand_chip( $slug, $name );
	$ok( "$slug: no letter tile", false === strpos( $chip, 'insightweb-monogram' ) && false === strpos( $chip, 'monogram' ) );
	$ok( "$slug: uses its shipped icon ({$slug}.svg)", false !== strpos( $chip, 'assets/admin/icons/' . $slug . '.svg' ) );
	$ok( "$slug: the chip holds no letters", '' === trim( wp_strip_all_tags( $chip ) ) );
	$ok( "$slug: the chip stays decorative (aria-hidden, empty alt)", false !== strpos( $chip, 'aria-hidden="true"' ) && false !== strpos( $chip, 'alt=""' ) );
}
$ok( 'a service with a shipped file keeps its own icon', false !== strpos( insightweb_brand_chip( 'gsc', 'Search Console' ), 'search-console.svg' ) );
$ok( 'the AI service uses its shipped file', false !== strpos( insightweb_brand_chip( 'ai', 'AI' ), 'assets/admin/icons/ai.svg' ) );
$ok( 'insightweb_logo_source still says monogram for "nothing found" (its callers use that word)', 'monogram' === insightweb_logo_source( 'mistral' ) );
$src = insightweb_source_mark( 'no_such_source_key', 'No such source' );
$ok( 'a source mark with no logo stays a named text chip, not a letter tile', false !== strpos( $src, 'insightweb-pill--tag' ) && false === strpos( $src, 'monogram' ) );

if ( null === $keep ) {
	delete_option( INSIGHTWEB_LOGOS_OPTION );
} else {
	update_option( INSIGHTWEB_LOGOS_OPTION, $keep );
}
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
