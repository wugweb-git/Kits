<?php
/**
 * Keyword Rank G9 (Keywords table: cohort, coverage, sort within cohort), with no WordPress: ONE eligibility rule for every "worth doing" decision. A keyword is eligible
 * when it has a valid score, coverage of 50% or more, and the unrounded score at or above the floor. Recommended use
 * (write-page, focus-page, exclude), the focus candidate and the REC-C1 striking rule all read it, so they cannot disagree.
 *
 * Usage: php plugins/insightweb/tests/kr-eligible-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = '' ) { // The text itself, as WordPress returns it.
		return $text;
	}
}
foreach ( array( 'add_action' => null, '__' => null, 'apply_filters' => null, 'esc_html' => null ) as $fn => $_ ) {
	if ( ! function_exists( $fn ) ) {
		eval( 'function ' . $fn . '( $a = null, $b = null ) { return $b ?? $a; }' );
	}
}
function insightweb_si_now() {
	return '2026-12-18 10:00:00';
}
foreach ( array( 'DAY_IN_SECONDS' => 86400, 'MINUTE_IN_SECONDS' => 60 ) as $c => $v ) {
	if ( ! defined( $c ) ) {
		define( $c, $v );
	}
}
foreach ( array( 'add_filter' => null, 'get_transient' => false, 'set_transient' => true ) as $fn => $ret ) {
	if ( ! function_exists( $fn ) ) {
		eval( 'function ' . $fn . '() { return ' . var_export( $ret, true ) . '; }' );
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $one, $many, $n ) {
		return 1 === (int) $n ? $one : $many;
	}
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $n, $d = 0 ) {
		return number_format( (float) $n, (int) $d );
	}
}
if ( ! defined( 'INSIGHTWEB_SI_ROLE_BRAND' ) ) {
	define( 'INSIGHTWEB_SI_ROLE_BRAND', 8 ); // Matches keyword-rules.php.
}
if ( ! defined( 'INSIGHTWEB_KW_ROLE_EXCLUDE' ) ) {
	define( 'INSIGHTWEB_KW_ROLE_EXCLUDE', 128 );
}
foreach ( array( 'score', 'score-model', 'score-inputs', 'score-store', 'compute', 'rec-sources', 'recommendations', 'recommendation-log' ) as $f ) {
	require_once dirname( __DIR__ ) . '/includes/functions/' . $f . '.php';
}
if ( ! function_exists( 'insightweb_si_clarity_flagged' ) ) {
	function insightweb_si_clarity_flagged( array $m ): bool {
		return false;
	}
}

$ok  = 0;
$bad = 0;
function el( bool $c, string $w ): void {
	global $ok, $bad;
	if ( $c ) {
		++$ok;
		return;
	}
	++$bad;
	echo "FAIL: {$w}\n";
}

// The rule set is raised for G7: brand terms leave the striking list and the gap list (what is recommended changes).
// The Keywords table shows the cohort (name), the coverage (text), and sorts within each cohort.
el( 4 === INSIGHTWEB_REC_RULE_SET_VERSION, 'rule set stays 4 (G9 changes the table, not the recommendations)' );

// 1. Cohort names, from the spec's cohort table.
el( 'Top 3' === insightweb_si_kr_cohort_name( 'KR-C1' ), 'cohort name: KR-C1 is Top 3' );
el( 'Page 1' === insightweb_si_kr_cohort_name( 'KR-C2' ), 'cohort name: KR-C2 is Page 1' );
el( 'Striking distance' === insightweb_si_kr_cohort_name( 'KR-C3' ), 'cohort name: KR-C3 is Striking distance' );
el( 'Far' === insightweb_si_kr_cohort_name( 'KR-C4' ), 'cohort name: KR-C4 is Far' );
el( 'Gap' === insightweb_si_kr_cohort_name( 'KR-C5' ), 'cohort name: KR-C5 is Gap' );
el( '' === insightweb_si_kr_cohort_name( null ) && '' === insightweb_si_kr_cohort_name( 'KR-C9' ), 'cohort name: no cohort or an unknown one has no name' );

// 2. Coverage as text: a whole percentage, one decimal when it has one, and "Not yet" when it is not known.
el( '50%' === insightweb_si_kr_coverage_text( 50.0 ), 'coverage text: 50 is 50%' );
el( '49.6%' === insightweb_si_kr_coverage_text( 49.6 ), 'coverage text: 49.6 keeps its decimal (below the 50% rule, not rounded up)' );
el( '100%' === insightweb_si_kr_coverage_text( 100.0 ), 'coverage text: 100 is 100%' );
el( 'Not yet' === insightweb_si_kr_coverage_text( null ), 'coverage text: not known is "Not yet", not 0' );

// 3. Sort: the cohort is the first key in every direction (each cohort ordered on its own), then unscored last, then score.
$asc  = insightweb_si_kr_score_order_sql( 'ASC' );
$desc = insightweb_si_kr_score_order_sql( 'DESC' );
el( 0 === strpos( $desc, 's.kr_cohort IS NULL, s.kr_cohort ASC' ), 'sort: the cohort comes first (KR-C1 at the top), whatever the score direction' );
el( false !== strpos( $desc, 's.score DESC' ) && false !== strpos( $asc, 's.score ASC' ), 'sort: score follows the direction within each cohort' );
el( false !== strpos( $desc, "s.kr_status = 'not_enough_data'" ) && strpos( $desc, "s.kr_status = 'not_enough_data'" ) < strpos( $desc, 's.score DESC' ), 'sort: "not enough data" is last inside its cohort' );

// The cohort name stays on one line at 1440 px: the rule is in the admin stylesheet source and its generated outputs.
$admin = (string) file_get_contents( __DIR__ . '/../assets/admin.css' );
el( 1 === preg_match( '/body\.pw-ui \.wp-list-table td\.column-cohort\s*\{[^}]*white-space:\s*nowrap/', $admin ), 'the cohort column does not wrap (admin.css, the Keywords tab)' );
$dash = (string) file_get_contents( __DIR__ . '/../assets/dashboard.css' );
el( 1 === preg_match( '/td\.column-cohort\s*\{[^}]*white-space:\s*nowrap/', $dash ), 'the cohort column does not wrap (dashboard.css)' );

echo $bad ? "kr-cohort-column: {$bad} FAIL, {$ok} ok\n" : "kr-cohort-column: ok={$ok} FAIL=0\n";
exit( $bad ? 1 : 0 );
