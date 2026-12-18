<?php
/**
 * Plain test (no WordPress): the Recommendations view links are one pill group. No ' | ' text sits between the links
 * (a text node between pills prints as a stray bar); the open view keeps aria-current; the addresses are unchanged.
 *
 * Usage: php plugins/insightweb/tests/rec-view-links-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test that reads the page's source.
$src   = (string) file_get_contents( dirname( __DIR__ ) . '/admin/pages/recommendations.php' );
$fails = 0;
function t( bool $ok, string $name ): void {
	global $fails;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $ok ) {
		++$fails;
	}
}

t( false === strpos( $src, "implode( ' | ', \$links )" ), 'view links: no separator text between the links' );
t( false !== strpos( $src, "implode( '', \$links )" ), 'view links: the links are joined with nothing (the pills carry the spacing)' );
t( false !== strpos( $src, "( \$k === \$view ? ' class=\"current\" aria-current=\"page\"' : '' )" ), 'view links: the open view keeps aria-current' );
t( false !== strpos( $src, "( 'indexing' === \$view ? ' class=\"current\" aria-current=\"page\"' : '' )" ), 'view links: the Indexing link keeps aria-current' );
t( false !== strpos( $src, "add_query_arg( 'view', \$k, insightweb_si_url( 'recommendations' ) )" ) && false !== strpos( $src, "add_query_arg( 'view', 'indexing', insightweb_si_url( 'recommendations' ) )" ), 'view links: the addresses are unchanged' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
