<?php
/**
 * Tests (no WordPress) for telling an empty Overview box from one with content (admin/ajax/overview.php):
 *
 * 1. A box with list rows has content, whatever its first words are: the Recommendations preview opens with
 *    "No run is stored yet", and a stored row can open with "No ... yet".
 * 2. A box with no rows is empty when it has no text or says so in the empty-state wording.
 * 3. A box with figures and no rows is not empty.
 *
 * Usage: php plugins/insightweb/tests/overview-box-empty-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function add_action( ...$args ) {} // The file registers its ajax hook when it loads.
function wp_strip_all_tags( $text ) {
	return strip_tags( (string) $text );
}
require_once dirname( __DIR__ ) . '/admin/ajax/overview.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$preview = '<p class="description">No run is stored yet: the first one happens with the next daily job. This is a preview, worked out now and not saved.</p>'
	. '<ul class="insightweb-recs"><li id="insightweb-rec-a"><strong>Add a title to 3 pages</strong><br>Fix first</li></ul>';
chk( ! insightweb_overview_box_is_empty( $preview ), '1: the Recommendations preview with its rows is not empty' );

$stored = '<ul class="insightweb-recs"><li id="insightweb-rec-b"><strong>No sitemap yet</strong></li></ul>';
chk( ! insightweb_overview_box_is_empty( $stored ), '1: a stored list whose first row starts "No ... yet" is not empty' );

chk( insightweb_overview_box_is_empty( '<p class="description">Nothing yet</p>' ), '2: "Nothing yet" with no rows is empty' );
chk( insightweb_overview_box_is_empty( '<p class="description">No Clarity rows yet</p>' ), '2: "No ... yet" wording with no rows is empty' );
chk( insightweb_overview_box_is_empty( '' ), '2: no html at all is empty' );

chk( ! insightweb_overview_box_is_empty( '<p>Clicks, 28 days: 1,204</p>' ), '3: a figure with no rows is not empty' );

echo $fail ? "FAILED: $fail\n" : "all passed\n";
exit( $fail ? 1 : 0 );
