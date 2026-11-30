<?php
/**
 * Tests for the Animal Writes site layer of SourceWeb 0.4.0 that need no WordPress: the WP-CLI migration files (phases 1
 * to 4) keep their safety rules, and the site files parse and fire the same hooks. They moved here from
 * plugins/sourceweb/tests when the migration code left the plugin.
 *
 * Usage: php sites/animalwrites/sourceweb/tests/run.php
 *
 * @package animalwrites-sourceweb
 */

$fails = 0;
$count = 0;

/**
 * One check.
 *
 * @param mixed  $ok   Truthy when it passes.
 * @param string $what What is checked.
 */
function aw_t( $ok, $what ) {
	global $fails, $count;
	++$count;
	if ( ! $ok ) {
		++$fails;
		fwrite( STDERR, "FAIL: $what\n" );
	}
}

$p2_mg = (string) file_get_contents( dirname( __DIR__ ) . '/includes/lifecycle/sourcing-migrate-phase2.php' );
aw_t( substr_count( $p2_mg, "'aw_sourcing_migrating'" ) >= 3, 'migration sets the flag and clears it when done or rolled back' );
$p2_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/lifecycle/sourcing-migrate-phase2.php' );
aw_t( substr_count( $p2_src, '$save();' ) >= 5, 'phase 2 saves its undo record before each change' );
$p4_mg  = (string) file_get_contents( dirname( __DIR__ ) . '/includes/lifecycle/sourcing-migrate-retire.php' );
$p4_mig = substr( $p4_mg, strpos( $p4_mg, "'aw_sourcing_cli_migrate_4'" ), strpos( $p4_mg, "'aw_sourcing_cli_verify_4'" ) - strpos( $p4_mg, "'aw_sourcing_cli_migrate_4'" ) );
aw_t( ! preg_match( "/(update|delete)_option\(\s*(SOURCEWEB_REL_OPTION|'aw_relevance'|'aw_sources'|'aw_sourcing_dismissed')/", $p4_mig ), 'migrate --phase=4 writes and deletes no old option' );
aw_t( false === strpos( $p4_mg, 'aw-backups' ) || ! preg_match( '/unlink|wp_delete_file|delete_option\(\s*\$name/', $p4_mg ), 'phase 4 deletes no backup' );
aw_t( substr_count( $p4_mig, '$save();' ) >= 3 && false !== strpos( $p4_mig, "'aw_sourcing_migrating', 4" ), 'the record is saved before each step and the migrating flag is set' );

// The site layer: every file is there and loads its hooks (alerts and seeds are filters and actions only).
foreach ( array( 'site.php', 'includes/seeds.php', 'includes/alerts.php', 'includes/enrichment.php', 'includes/not-news-rules.php', 'includes/kits-hub.php', 'data/sources-seed.json' ) as $f ) {
	aw_t( is_file( dirname( __DIR__ ) . '/' . $f ), "$f exists" );
}
$seed = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/data/sources-seed.json' ), true );
aw_t( is_array( $seed ) && ! empty( $seed['sources'] ), 'the starter list is valid JSON with sources' );
$alerts = (string) file_get_contents( dirname( __DIR__ ) . '/includes/alerts.php' );
aw_t( false !== strpos( $alerts, "'sourceweb_ingest_problems'" ) && false !== strpos( $alerts, "'sourceweb_workers_problems'" ) && false !== strpos( $alerts, "'sourceweb_relevance_alert'" ), 'the alert emails hook the three SourceWeb extension points' );
aw_t( false === strpos( $alerts . (string) file_get_contents( dirname( __DIR__ ) . '/includes/seeds.php' ), 'sourceweb_animal_writes_context' ), 'the site layer needs no switch' );

// The Dashboard widget is the plugin's (id sourceweb_dashboard). The layer's old box (aw_sourcing_dashboard) is gone, so a site running both shows one widget, not two.
aw_t( ! is_file( dirname( __DIR__ ) . '/includes/dashboard-box.php' ), 'the layer\'s own Dashboard box file is gone (the plugin\'s widget replaced it)' );
$layer_php = '';
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ), FilesystemIterator::SKIP_DOTS ) ) as $lf ) {
	if ( preg_match( '/\.php$/', (string) $lf ) && false === strpos( (string) $lf, '/tests/' ) ) {
		$layer_php .= (string) file_get_contents( (string) $lf );
	}
}
aw_t( false === strpos( $layer_php, 'wp_add_dashboard_widget' ) && false === strpos( $layer_php, 'aw_sourcing_dashboard' ) && false === strpos( $layer_php, 'dashboard-box' ), 'the layer registers no Dashboard widget of its own and never loads the old box' );
$plugin_widget = (string) file_get_contents( dirname( __DIR__, 4 ) . '/plugins/sourceweb/admin/widgets/dashboard.php' );
aw_t( false !== strpos( $plugin_widget, "'sourceweb_dashboard'" ) && 1 === substr_count( $plugin_widget, 'wp_add_dashboard_widget(' ), 'the plugin registers exactly one Dashboard widget, sourceweb_dashboard' );

// The role map and the Animal Writes enrichment (second pass, 0.4.1): filters only, answering SourceWeb's neutral filters.
$site = (string) file_get_contents( dirname( __DIR__ ) . '/site.php' );
aw_t( false !== strpos( $site, "'sourceweb_post_type_roles'" ) && preg_match( "/'news'\\s*=> 'aw_news'.*'library'\\s*=> 'aw_legal'.*'campaign'\\s*=> 'aw_campaign'.*'opportunity'\\s*=> 'aw_opportunity'.*'listing'\\s*=> 'directoryweb_listing'.*'press'\\s*=> 'aw_press'.*'social'\\s*=> 'aw_social'/s", $site ), 'site.php feeds the seven post types to sourceweb_post_type_roles (listings are directoryweb_listing since 29 Nov 2026)' );

define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['sw_filters'] = array();
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['sw_filters'][ $tag ][] = $cb;
}
function get_post_meta( $id, $key, $single = false ) {
	return 'meta-' . $key;
}
require dirname( __DIR__ ) . '/includes/enrichment.php';
$run = function ( $tag, ...$args ) {
	$v = $args[0];
	foreach ( $GLOBALS['sw_filters'][ $tag ] ?? array() as $cb ) {
		$v = $cb( ...$args );
		$args[0] = $v;
	}
	return $v;
};
$src = $run( 'sourceweb_enrich_sources', array( 'claim' => array( 'C' ), 'social' => array( 'S' ), 'osm' => array( 'O' ), 'wikidata' => array( 'W' ), 'listing' => array( 'L' ), 'google_places' => array( 'G' ) ) );
aw_t( array( 'claim', 'social', 'darpan', 'osm', 'wikidata', 'awbi', 'listing', 'india_post', 'google_places' ) === array_keys( $src ), 'enrichment: NGO Darpan and AWBI return as sources in their old places, and India Post after the listing\'s own details' );
// SourceWeb's own field list has none of the Indian registers, nor the registration number, Donate link and Volunteer link (DirectoryWeb 1.4.0
// dropped them): the layer puts them back where they were, the registers after the registration number.
$neutral = array( 'reg_type' => array( 'Registered as', 'aw_reg_type', 'Legal' ), 'services' => array( 'S' ), 'pincode' => array( 'Postal code', 'aw_pincode', 'Location' ), 'animals' => array( 'Who is helped', 'aw_animals', 'Work' ), 'areas_served' => array( 'Areas served', 'aw_areas_served', 'Work' ), 'upi' => array( 'Payment ID', 'aw_upi', 'Action links' ), 'adopt_url' => array( 'Adopt link', 'aw_adopt_url', 'Action links' ) );
$fl = $run( 'sourceweb_enrich_fields', $neutral );
aw_t( array( 'reg_type', 'registration', 'darpan_id', 'reg_80g', 'reg_12a', 'fcra', 'services', 'pincode', 'animals', 'areas_served', 'donate_url', 'upi', 'volunteer_url', 'adopt_url' ) === array_keys( $fl ) && 'aw_darpan_id' === $fl['darpan_id'][1] && 'aw_fcra' === $fl['fcra'][1] && '80G' === $fl['reg_80g'][0], 'enrichment: the registration number, Donate and Volunteer links and the Darpan ID, 80G, 12A and FCRA fields return in their old places' );
aw_t( 'aw_registration' === $fl['registration'][1] && 'aw_donate_url' === $fl['donate_url'][1] && 'aw_volunteer_url' === $fl['volunteer_url'][1], 'enrichment: the three fields DirectoryWeb dropped keep their stored keys' );
$fl2 = $run( 'sourceweb_enrich_fields', $run( 'sourceweb_enrich_fields', $neutral ) );
aw_t( array_keys( $fl ) === array_keys( $fl2 ), 'enrichment: the field filter is idempotent (no field twice)' );
$fx = json_decode( file_get_contents( dirname( __DIR__, 4 ) . '/plugins/sourceweb/tests/fixtures/phase3_live_sample.json' ), true )['enrich_fields'];
$ex = array_diff_key( $fx, array_flip( array( 'registration', 'donate_url', 'volunteer_url', 'darpan_id', 'reg_80g', 'reg_12a', 'fcra' ) ) );
$fl3 = $run( 'sourceweb_enrich_fields', $ex );
aw_t( array_merge( array_keys( $ex ), array( 'registration', 'darpan_id', 'reg_80g', 'reg_12a', 'fcra', 'donate_url', 'volunteer_url' ) ) === array_keys( $fl3 ) && count( $ex ) + 7 === count( $fl3 ), 'enrichment: the plugin\'s own fields plus this layer\'s seven, in order' );
aw_t( 'PIN code' === $fl['pincode'][0] && 'Animals helped' === $fl['animals'][0] && 'UPI ID' === $fl['upi'][0], 'enrichment: the earlier labels (PIN code, Animals helped, UPI ID) return' );
aw_t( array( 'claim', 'website', 'darpan', 'wikidata', 'osm', 'social', 'awbi', 'google_places' ) === $run( 'sourceweb_enrich_seed_priority', array( 'claim', 'website', 'wikidata', 'osm', 'social', 'google_places' ) ), 'enrichment: the trust order is the earlier one, with NGO Darpan and AWBI in their places' );
aw_t( array( 'address' => 'awbi', 'pincode' => 'awbi' ) === $run( 'sourceweb_enrich_seed_official', array() ), 'enrichment: AWBI is the official source for the address and PIN code' );
aw_t( array( 'awbi_code', 'awbi_recognised', 'awbi_renewed', 'awbi_valid' ) === array_keys( $run( 'sourceweb_enrich_claim_fields', array() ) ), 'enrichment: the four AWBI claim fields return' );
$steps = $run( 'sourceweb_enrich_queue_steps', array( 'new', 'claimed', 'none', 'google', 'all' ), '', array( 'm' => 'pm' ) );
aw_t( 6 === count( $steps ) && false !== strpos( $steps[3], "aw_awbi_code" ) && 'google' === $steps[4], 'enrichment: the AWBI step comes after new, claimed and no way to reach' );
$only = $run( 'sourceweb_enrich_queue_steps', array( 'new', 'claimed' ), 'awbi-bare', array( 'm' => 'pm' ) );
aw_t( 1 === count( $only ) && false !== strpos( $only[0], 'pm a WHERE' ), 'enrichment: group awbi-bare asks for that step alone' );
aw_t( 'meta-aw_awbi_code' === $run( 'sourceweb_enrich_listing_payload', array(), 7 )['awbi_code'] && 'meta-aw_darpan_id' === $run( 'sourceweb_enrich_index_item', array(), 7 )['darpan_id'] && array( 'awbi_address', 'awbi_code', 'darpan_id' ) === array_keys( $run( 'sourceweb_enrich_cleanup_item', array(), 7 ) ), 'enrichment: the payload, the state index and the clean-up export carry the AWBI and Darpan values' );
aw_t( array( 'place_id' => 'aw_place_id', 'darpan_id' => 'aw_darpan_id' ) === $run( 'sourceweb_enrich_duplicate_keys', array( 'place_id' => 'aw_place_id' ) ), 'enrichment: the same Darpan ID is a possible duplicate' );
$nn = (string) file_get_contents( dirname( __DIR__ ) . '/includes/not-news-rules.php' );
aw_t( false !== strpos( $nn, "'sourceweb_not_news_reason'" ) && false !== strpos( $nn, "sourceweb_is_type( \$type, 'opportunity' )" ), 'the job-vacancy rule answers sourceweb_not_news_reason and spares the opportunity type' );

echo $fails ? "FAILED: $fails of $count\n" : "OK: $count checks\n";
exit( $fails ? 1 : 0 );
