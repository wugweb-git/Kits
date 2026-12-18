<?php
/**
 * Plain test (no WordPress): the 1280 px table-width rules are in the generator source and in the generated admin CSS.
 * The layout itself is measured in a browser (see the commit message); this checks that the rules are shipped.
 *
 * Run: php plugins/insightweb/tests/table-widths-test.php
 */
$root   = dirname( __DIR__, 3 );
$source = (string) file_get_contents( $root . '/tools/build/vanilla-css/extras/insightweb.admin.css' );
$built  = (string) file_get_contents( $root . '/plugins/insightweb/assets/admin.css' );

$fail = 0;
$chk  = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

// The rules a 1280 px table needs, one per table class on the standard list table.
$rules = array(
	'clarity-pages thead th'  => 'body.pw-ui .wp-list-table.clarity-pages thead th',
	'links thead th'          => 'body.pw-ui .wp-list-table.links thead th',
	'checklist thead th'      => 'body.pw-ui .wp-list-table.checklist thead th',
	'pages thead th'          => 'body.pw-ui .wp-list-table.pages thead th',
	'pages data cells'        => 'body.pw-ui .wp-list-table.pages td:not(.column-primary)',
	'keywords header cells'   => 'body.pw-ui .wp-list-table.keywords thead th { white-space: normal; }',
	'keywords bing cell'      => 'body.pw-ui .wp-list-table.keywords td.column-bing { white-space: normal; }',
	'keywords label floor'    => 'body.pw-ui .wp-list-table.keywords .column-primary { min-width: 11rem; }',
);
foreach ( $rules as $what => $selector ) {
	$chk( false !== strpos( $source, $selector ), 'source: ' . $what );
	$chk( false !== strpos( $built, $selector ), 'generated admin.css: ' . $what );
}
$chk( false !== strpos( $source, 'min-width: 11rem' ) && false === strpos( $source, 'insightweb-responsive--wide' ), 'no rule targets the table class that main does not use (insightweb-responsive--wide)' );

echo $fail ? "FAILED: $fail\n" : "All passed\n";
exit( $fail ? 1 : 0 );
