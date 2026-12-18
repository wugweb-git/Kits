<?php
/**
 * Shared stubs for the Sourcing keywords plain tests: the few WordPress functions the data layer calls, the real keyword rules
 * (the normal form), a tiny assert helper and a made-up SourceWeb report. Made-up data only.
 *
 * @package insightweb
 */

define( 'ABSPATH', __DIR__ . '/' );
// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, Universal.Files.SeparateFunctions -- a command-line test.
function __( $s ) {
	return $s;
}
function wp_strip_all_tags( $s ) {
	return strip_tags( (string) $s );
}
function number_format_i18n( $n ) {
	return number_format( (float) $n );
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
$GLOBALS['sk_ok']   = 0;
$GLOBALS['sk_fail'] = 0;
function sk_ok( $cond, $name ) {
	if ( $cond ) {
		++$GLOBALS['sk_ok'];
		return;
	}
	++$GLOBALS['sk_fail'];
	echo 'FAIL ' . $name . "\n";
}
function sk_done( $name ) {
	echo $name . ': ok=' . $GLOBALS['sk_ok'] . ' FAIL=' . $GLOBALS['sk_fail'] . "\n";
	exit( $GLOBALS['sk_fail'] ? 1 : 0 );
}
require_once dirname( __DIR__, 2 ) . '/includes/db/keyword-rules.php';
require_once dirname( __DIR__, 2 ) . '/includes/functions/sourcing-keywords.php';

/** One made-up row in the shape sourceweb_sourcing_kw_report() documents. */
function sk_report_row( array $over = array() ): array {
	return $over + array(
		'label'     => 'Topic Word',
		'roles'     => 1,
		'is_search' => true,
		'search_on' => true,
		'dismissed' => false,
		'estimated' => false,
		'news_f'    => 3,
		'legal_f'   => 2,
		'news_p'    => 1,
		'legal_p'   => 1,
		'pub_ids'   => array( 11, 12 ),
	);
}
function sk_report( array $rows, bool $records = true ): array {
	return array( 'records' => $records, 'rows' => $rows );
}
