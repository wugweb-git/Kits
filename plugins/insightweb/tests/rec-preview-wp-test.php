<?php
/**
 * The Recommendations no-run state: with no accepted run, the preview list still opens an item in its inspector, and the
 * decision forms carry the list the item was opened from (kind and page).
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It clears the recommendation store, so reseed afterwards:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/rec-preview-wp-test.php
 * It is run on Playground by tests/playground-runner/rec-preview.php. It is not in ci-suite.yml: the CI suite runs plain PHP
 * only, and this file needs WordPress.
 *
 * @package insightweb
 */

$GLOBALS['rp_n']    = 0;
$GLOBALS['rp_fail'] = 0;

/**
 * Print one check.
 *
 * @param bool   $ok   Whether it passed.
 * @param string $what What it proves.
 */
function rp_chk( bool $ok, string $what ): void {
	++$GLOBALS['rp_n'];
	if ( ! $ok ) {
		++$GLOBALS['rp_fail'];
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
}

// A clean start: the recommendation records and the store option of this test only. No accepted run is left.
insightweb_si_install();
global $wpdb;
foreach ( array( 'rec_links', 'rec_history', 'rec_observations', 'rec_attempts', 'rec_issues' ) as $t ) {
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', insightweb_si_table( $t ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
delete_option( INSIGHTWEB_REC_STORE_OPTION );
wp_set_current_user( 1 );

rp_chk( array() === insightweb_rec_last_run(), 'no accepted run is stored (the no-run state)' );

$list = insightweb_recommendations( 10 );
rp_chk( count( $list ) > 0, 'the preview has items to open (found ' . count( $list ) . ')' );
if ( ! $list ) {
	echo "Stopped: the live list is empty; seed the source rows first.\n";
	return;
}
$rec_id = (string) $list[0]['id'];

// Opening a preview row: the address carries the item (rec) and the view, as the row link does.
$_GET = array(
	'page' => 'insightweb',
	'tab'  => 'recommendations',
	'view' => 'open',
	'rec'  => $rec_id,
);
ob_start();
insightweb_page_recommendations();
$html = (string) ob_get_clean();

rp_chk( false !== strpos( $html, 'No run is stored yet' ), 'the page still says no run is stored' );
rp_chk( false !== strpos( $html, 'id="insightweb-insp"' ), 'a preview row opens its inspector (the item is in the address)' );
rp_chk( false !== strpos( $html, 'insightweb-rec-insp__back' ), 'the inspector has its back link to the list' );
rp_chk( false === strpos( $html, 'name="do"' ), 'a preview shows no decision or action forms' );

// The decision forms carry the list context, so the server can send the user back to the same kind and page.
if ( ! function_exists( 'insightweb_rec_keep_inputs' ) ) {
	rp_chk( false, 'a decision form carries the kind and page it was opened from (insightweb_rec_keep_inputs is missing)' );
} else {
	$keep = insightweb_rec_keep_inputs(
		array(
			'group' => 'pages',
			'page'  => 2,
		)
	);
	$form = insightweb_rec_act_open( $rec_id, 'done', 'open', '', $keep );
	rp_chk( false !== strpos( $form, 'name="rec_group" value="pages"' ), 'a decision form carries the kind it was opened from' );
	rp_chk( false !== strpos( $form, 'name="rec_page" value="2"' ), 'a decision form carries the page it was opened from' );
}

echo "\n" . ( $GLOBALS['rp_fail'] ? $GLOBALS['rp_fail'] . ' FAILED' : 'all ok' ) . ' (' . $GLOBALS['rp_n'] . " checks)\n";
