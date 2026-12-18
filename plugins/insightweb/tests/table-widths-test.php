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

// Keyword Rank: the default Keywords columns fit at 1280 px. The cohort name stays on one line only from 1440 px (below that it
// wraps at its space), and Coverage starts hidden in Screen Options (its sort stays), so the default table has no sideways scroll.
$cohort_rule = '@media (min-width: 1440px) { body.pw-ui .wp-list-table td.column-cohort { white-space: nowrap; } }';
$chk( false !== strpos( $source, $cohort_rule ), 'source: cohort name nowrap only at 1440 px and wider' );
$chk( false !== strpos( $built, $cohort_rule ), 'generated admin.css: cohort name nowrap only at 1440 px and wider' );
$chk( false === strpos( $source, 'body.pw-ui .wp-list-table td.column-cohort { white-space: nowrap; } /*' ) && 1 === substr_count( $source, 'td.column-cohort { white-space: nowrap; }' ), 'source: the cohort name has one nowrap rule (inside the 1440 px query)' );
// Suggested action wraps at its spaces below 1440 px (the complement of the cohort query); no minimum beyond the longest word.
$action_rule = '@media (max-width: 1439px) { body.pw-ui .wp-list-table.keywords th.column-action, body.pw-ui .wp-list-table.keywords td.column-action { white-space: normal; overflow-wrap: normal; } }';
$chk( false !== strpos( $source, $action_rule ), 'source: Suggested action wraps at its spaces below 1440 px' );
$chk( false !== strpos( $built, $action_rule ), 'generated admin.css: Suggested action wraps at its spaces below 1440 px' );
// Keyword Rank, 1280 px: the label floor is 10 rem below 1440 px only (the width-setter: the Keyword column was 180 px at 11 rem, 164 px at 10 rem).
$floor_rule = '@media (max-width: 1439px) { body.pw-ui .wp-list-table.keywords .column-primary { min-width: 10rem; } }';
$chk( false !== strpos( $source, $floor_rule ), 'source: Keywords label floor is 10 rem below 1440 px' );
$chk( false !== strpos( $built, $floor_rule ), 'generated admin.css: Keywords label floor is 10 rem below 1440 px' );
$chk( false !== strpos( $source, 'body.pw-ui .wp-list-table.keywords .column-primary { min-width: 11rem; }' ), 'Keywords label floor stays 11 rem at 1440 px and wider' );
$comp = (string) file_get_contents( $root . '/plugins/insightweb/admin/components.php' );
$kw   = preg_match( "/'keywords'\s*=>\s*array\(.*?'hidden'\s*=>\s*array\(([^)]*)\)/s", $comp, $m ) ? $m[1] : '';
$chk( false !== strpos( $kw, "'coverage'" ), 'Keywords default hidden columns include coverage (Screen Options shows it)' );
$chk( false !== strpos( (string) file_get_contents( $root . '/plugins/insightweb/admin/tables/class-insightweb-keywords-table.php' ), "'coverage' => array( 'coverage', true )" ), 'coverage stays sortable once shown' );

echo $fail ? "FAILED: $fail\n" : "All passed\n";
exit( $fail ? 1 : 0 );
