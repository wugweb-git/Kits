<?php
/**
 * Tests (no WordPress) for the list-table header wrap rule: a header label breaks between words only, on every list table.
 * Read from the source (tools/build/vanilla-css/extras/insightweb.admin.css) and from the generated stylesheet the browser
 * loads (assets/admin.css), so the two cannot drift apart.
 *
 * 1. The header rule exists: the list-table headers (thead and tfoot cells, and the widefat table headers) and every element
 *    inside them set overflow-wrap and word-break to normal. The descendants matter: the label sits in a span that the
 *    shared rule would otherwise break.
 * 2. No rule after it gives a list-table header or its contents a word-splitting value (break-word, anywhere, break-all, keep-all).
 * 3. No list-table header uses break-all.
 *
 * Usage: php plugins/insightweb/tests/list-table-header-wrap-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test that reads two files.
$root  = dirname( __DIR__ );
$src   = file_get_contents( dirname( dirname( dirname( __DIR__ ) ) ) . '/tools/build/vanilla-css/extras/insightweb.admin.css' );
$built = file_get_contents( $root . '/assets/admin.css' );
$fail  = 0;
$check = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

// One rule: the header cells and everything inside them, for thead and tfoot, and the widefat headers.
$rule = '/body\.pw-ui \.wp-list-table thead th, body\.pw-ui \.wp-list-table thead th \*[^{]*\{ overflow-wrap: normal; word-break: normal; \}/';
$check( 1 === preg_match( $rule, $src ), 'source: the header rule sets overflow-wrap and word-break to normal on list-table headers and their contents' );
$check( 1 === preg_match( $rule, $built ), 'built: the generated stylesheet carries the same rule' );
$check( 1 === preg_match( '/body\.pw-ui \.wp-list-table tfoot th \*[^{]*\{[^}]*overflow-wrap: normal/', $src ), 'source: the rule covers the tfoot cells too' );

// Every rule after the header rule: none may give a list-table header or its contents a word-splitting value.
$pos   = preg_match( $rule, $src, $m, PREG_OFFSET_CAPTURE ) ? $m[0][1] : false;
$after = false === $pos ? '' : substr( $src, $pos + strlen( $m[0][0] ) );
$splitter = '/(thead|tfoot)\s+th[^{]*\{[^}]*(break-word|anywhere|break-all|keep-all)/';
$check( '' !== $after && 0 === preg_match( $splitter, $after ), 'no later rule gives a list-table header a word-splitting value' );
$check( 0 === preg_match( '/\.wp-list-table\s+th[^{]*\{[^}]*word-break:\s*break-all/', $src ), 'no list-table header uses break-all' );

echo $fail ? "\n$fail FAILED\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
