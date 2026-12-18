<?php
/**
 * Google Alerts feeds on Settings → Connections, through the real admin-post handler (insightweb_alerts_feeds_save): Add another
 * feed, Save feeds (valid, then a refused list), Remove, a key feed typed on the list, the ceiling, and the card's markup
 * (one form, the default button first so Enter saves, one Remove per added row).
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It stores the added feeds and rewrites the feed key option for its checks:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/alerts-feeds-wp-test.php
 * With WordPress loaded by a runner instead, require this file after wp-load.php.
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
if ( ! defined( 'ABSPATH' ) ) {
	exit( "Run via: wp eval-file <this file>\n" );
}

$aw_fail = 0;
$aw_ok   = 0;
$aw_chk  = function ( bool $ok, string $what ) use ( &$aw_fail, &$aw_ok ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	$ok ? ++$aw_ok : ++$aw_fail;
};

/** Stops the handler at its redirect, which is where it ends (it calls exit after it). */
class AwRedirect extends Exception {}
add_filter(
	'wp_redirect',
	function ( $location ) {
		throw new AwRedirect( (string) $location );
	},
	1
);

$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
if ( ! $admins ) {
	exit( "No administrator on this install.\n" );
}
wp_set_current_user( (int) $admins[0] );
$uid = get_current_user_id();

/** Post the form as the card does; returns the location the handler redirects to. */
$aw_post = function ( array $post ): string {
	$_POST                     = $post + array( '_wpnonce' => wp_create_nonce( 'insightweb_alerts_feeds_save' ) );
	$_REQUEST                  = $_POST;
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$location                  = '';
	try {
		do_action( 'admin_post_insightweb_alerts_feeds_save' );
	} catch ( AwRedirect $e ) {
		$location = $e->getMessage();
	}
	$_POST    = array();
	$_REQUEST = array();
	return $location;
};
$draft = function () use ( $uid ) {
	return get_transient( 'insightweb_alerts_draft_' . $uid );
};

$K1    = 'https://www.google.com/alerts/feeds/1/one';
$A     = 'https://www.google.co.uk/alerts/feeds/4/four';
$B     = 'https://www.google.com/alerts/feeds/5/five';
$WANT  = 'This is not a Google Alerts feed address. It starts https://www.google.com/alerts/feeds/';
$keys_before = get_option( 'insightweb_keys', array() );
delete_option( 'insightweb_alerts_feeds' );
delete_transient( 'insightweb_alerts_draft_' . $uid );

// 1. Add another feed: nothing is stored; the draft gets one more empty row.
$loc = $aw_post( array( 'add' => '1', 'feed' => array() ) );
$d   = $draft();
$aw_chk( false !== strpos( $loc, 'iw_row=alerts' ) && is_array( $d ) && array( '' ) === $d['rows'], 'add another feed: one empty row is shown, the handler redirects to the Alerts row' );
$aw_chk( array() === get_option( 'insightweb_alerts_feeds', array() ), 'add another feed: nothing is stored' );

// 2. Save feeds with two valid addresses: both are stored, in order, and the page says so.
$aw_post( array( 'save' => '1', 'feed' => array( $A, $B ) ) );
$d = $draft();
$aw_chk( array( $A, $B ) === get_option( 'insightweb_alerts_feeds' ), 'save: two valid addresses are stored in order' );
$aw_chk( is_array( $d ) && 'success' === $d['notice']['tone'] && 'Feeds saved.' === substr( $d['notice']['text'], 0, 12 ), 'save: the page says Feeds saved' );

// 3. A list with one address that is not a feed is refused as a whole: the stored list stays, the row is marked with today's message.
$aw_post( array( 'save' => '1', 'feed' => array( $A, 'https://example.com/alerts/feeds/9' ) ) );
$d = $draft();
$aw_chk( array( $A, $B ) === get_option( 'insightweb_alerts_feeds' ), 'refused list: the stored list is unchanged' );
$aw_chk( is_array( $d ) && isset( $d['errors'][1] ) && $WANT === $d['errors'][1] && 'error' === $d['notice']['tone'], 'refused list: the bad row carries today\'s message and the page says not saved' );

// 4. Remove the first added row: the other is kept.
$aw_post( array( 'remove' => '0', 'feed' => array( $A, $B ) ) );
$aw_chk( array( $B ) === get_option( 'insightweb_alerts_feeds' ), 'remove: the first row is dropped and the rest saved' );

// 5. A key feed typed on the list is dropped as a duplicate (set the key so the check has an address to compare with).
update_option( 'insightweb_keys', array( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1' => $K1 ), false );
$aw_post( array( 'save' => '1', 'feed' => array( $K1, $A ) ) );
$d = $draft();
$aw_chk( array( $A ) === get_option( 'insightweb_alerts_feeds' ), 'key feed on the list: dropped, the other address stored' );
$aw_chk( is_array( $d ) && false !== strpos( (string) $d['notice']['text'], 'already read' ), 'key feed on the list: the page says one address was already read' );

// 6. The ceiling: 18 added feeds are refused (17 is the most); the stored list stays.
$many = array();
for ( $i = 0; $i < 18; $i++ ) {
	$many[] = 'https://www.google.com/alerts/feeds/9/n' . $i;
}
$aw_post( array( 'save' => '1', 'feed' => $many ) );
$d = $draft();
$aw_chk( array( $A ) === get_option( 'insightweb_alerts_feeds' ) && is_array( $d ) && false !== strpos( (string) $d['notice']['text'], '17 can be added' ), 'ceiling: 18 added feeds are refused and say 17 can be added' );

// 7. The card: one form, its default button is Save (Enter in a feed field saves), one Remove per row, Add another feed.
update_option( 'insightweb_alerts_feeds', array( $A, $B ), false );
delete_transient( 'insightweb_alerts_draft_' . $uid ); // a refused list is shown once, on the page after the post: this check is about the stored list
$card = insightweb_alerts_feeds_card_html();
$aw_chk( 1 === substr_count( $card, '<form' ), 'card: one form of its own' );
$first_button = preg_match( '/<button type="submit" name="([a-z]+)"/', $card, $m ) ? $m[1] : '';
$aw_chk( 'save' === $first_button, 'card: the first submit button is Save, so Enter in a feed field saves' );
$aw_chk( 2 === substr_count( $card, 'name="feed[]"' ) && 2 === substr_count( $card, 'name="remove"' ), 'card: one feed field and one Remove for each added feed' );
$aw_chk( false !== strpos( $card, 'name="add"' ) && false !== strpos( $card, 'Add another feed' ), 'card: an Add another feed control' );

// 8. The Connections row shows three key rows for Google Alerts feeds, and the card in the Google Alerts row.
if ( function_exists( 'insightweb_conn_html' ) ) {
	$page = insightweb_conn_html();
	$aw_chk( false !== strpos( $page, 'Google Alerts feed 3 (RSS address)' ) || false !== strpos( $page, 'INSIGHTWEB_GOOGLE_ALERTS_FEED_3' ), 'connections: the third feed key is on the page' );
	$aw_chk( false !== strpos( $page, 'iw-alerts-feed-0' ), 'connections: the added feed row is on the page' );
}

// Tidy: the stored list and the key option go back as they were.
delete_option( 'insightweb_alerts_feeds' );
delete_transient( 'insightweb_alerts_draft_' . $uid );
update_option( 'insightweb_keys', $keys_before, false );

echo $aw_fail ? "$aw_fail failed, $aw_ok ok\n" : "all ok ($aw_ok checks)\n";
if ( $aw_fail && defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::error( 'alerts feeds WordPress checks failed' );
}
