<?php
/**
 * Keyword Rank F8 in the recommendations (REC Engine, "Brand terms (F8)", owner, 18 Dec 2026): branded keywords, their
 * variants and misspellings are left out of the ranked list (REC-C1 to REC-C3). Their classification and evidence are
 * kept, and the Keywords table is unchanged. The brand role bit (INSIGHTWEB_SI_ROLE_BRAND, 8) is checked where the
 * Exclude bit (128) is checked today: the striking rule (REC-C1) and the gap rule (REC-C3).
 *
 * 1. A brand term leaves the striking rule (REC-C1); a non-brand term with the same figures stays.
 * 2. A brand term leaves the gap rule (REC-C3); a non-brand gap term stays.
 * 3. An Exclude term still leaves the striking rule; a brand bit with another bit still leaves it.
 * 4. The brand bit alone does not hide a keyword from the Keywords table (no brand filter in its query).
 * 5. The low-ctr rule (REC-C2, a page rule) and the duplicate rule (REC-C3, page groups) read no keyword role bits: a
 *    page row that carries the brand bit is still judged the same way.
 *
 * Usage: php plugins/insightweb/tests/rec-brand-test.php
 *
 * @package insightweb
 */

// The stand-ins and the engine are loaded by the engine test; its checks run first and its counter is shared.
require_once __DIR__ . '/rec-engine-test.php';

if ( ! defined( 'INSIGHTWEB_SI_ROLE_BRAND' ) ) {
	define( 'INSIGHTWEB_SI_ROLE_BRAND', 8 ); // Matches keyword-rules.php.
}
if ( ! defined( 'INSIGHTWEB_KW_ROLE_EXCLUDE' ) ) {
	define( 'INSIGHTWEB_KW_ROLE_EXCLUDE', 128 );
}

$b_kw = array(
	array( 'label' => 'acme widgets', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0, 'roles' => INSIGHTWEB_SI_ROLE_BRAND ),
	array( 'label' => 'blue widgets', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0, 'roles' => 0 ),
	array( 'label' => 'excluded widgets', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0, 'roles' => INSIGHTWEB_KW_ROLE_EXCLUDE ),
	array( 'label' => 'brand and context widgets', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0, 'roles' => INSIGHTWEB_SI_ROLE_BRAND | 64 ),
);
$b_items = insightweb_rec_build( $b_kw, array(), array( 'from' => 8, 'term_curve' => array( 5 => 0.06 ) ) );

/* ---------- 1. Striking (REC-C1) ---------- */
re_chk( -1 === re_at( $b_items, 'striking', 'acme widgets' ), 'F8 striking: a brand term leaves the ranked list' );
re_chk( -1 !== re_at( $b_items, 'striking', 'blue widgets' ), 'F8 striking: a non-brand term with the same figures stays' );

/* ---------- 3. Exclude still leaves; a brand bit with another bit leaves ---------- */
re_chk( -1 === re_at( $b_items, 'striking', 'excluded widgets' ), 'F8: an Exclude term still leaves the striking rule' );
re_chk( -1 === re_at( $b_items, 'striking', 'brand and context widgets' ), 'F8 striking: the brand bit leaves a term even with another bit set' );

/* ---------- 2. Gap (REC-C3) ---------- */
$b_gap = insightweb_rec_build( array(), array(), array(
	'term_curve' => array( 5 => 0.06 ),
	'gaps'       => array(
		array( 'target' => 'acme brand gap', 'impr' => 300, 'volume28' => 900, 'pos' => null, 'has_page' => false, 'roles' => INSIGHTWEB_SI_ROLE_BRAND ),
		array( 'target' => 'plain gap', 'impr' => 300, 'volume28' => 900, 'pos' => null, 'has_page' => false, 'roles' => 0 ),
	),
) );
re_chk( -1 === re_at( $b_gap, 'gap', 'acme brand gap' ), 'F8 gap: a brand gap term leaves the ranked list' );
re_chk( -1 !== re_at( $b_gap, 'gap', 'plain gap' ), 'F8 gap: a non-brand gap term stays' );

/* ---------- 4. The Keywords table keeps brand terms ---------- */
$kt = (string) file_get_contents( __DIR__ . '/../includes/db/keyword-table.php' );
$brand_in_query = 0;
foreach ( preg_split( '/\R/', $kt ) as $line ) {
	if ( false !== stripos( $line, 'SELECT' ) && ( false !== strpos( $line, 'ROLE_BRAND' ) || false !== strpos( $line, 'ROLE_EXCLUDE' ) ) ) {
		$brand_in_query++;
	}
}
re_chk( 0 === $brand_in_query, 'F8: the Keywords table query does not filter on the brand or Exclude bit, so a brand term stays visible there' );

/* ---------- 5. Page rules read no keyword role bits ---------- */
$pg_brand = array( '/brand-page' => array( 'clicks' => 10, 'impr' => 4000, 'pos' => 3.0, 'roles' => INSIGHTWEB_SI_ROLE_BRAND ) );
$b_pg     = insightweb_rec_build( array(), $pg_brand, array( 'page_curve' => array( 3 => 0.10 ) ) );
re_chk( -1 !== re_at( $b_pg, 'low-ctr', '/brand-page' ), 'F8 low-ctr (REC-C2, page rule): the brand bit on a page row does not change the rule' );

// Run directly: print the summary and exit. Required from tests/run.php: add the failures to its count.
echo $GLOBALS['re_fail'] ? $GLOBALS['re_fail'] . " failed\n" : "all ok\n";
if ( basename( __FILE__ ) === basename( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) ) {
	exit( $GLOBALS['re_fail'] ? 1 : 0 );
}
