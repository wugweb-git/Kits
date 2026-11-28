<?php
/**
 * The Animal Writes layer gives back what SourceWeb no longer ships (28 Nov 2026), exactly as it was: the summary rules'
 * defaults file, the workers repository's workflow list, the CC0 photo finder's search words, the document and extra-search
 * filters. The "old" values are the plugin's own of 0.4.1 (the recorded hashes and rows come from that version's files).
 * The plugin alone (no layer) returns the generic values.
 *
 * Usage: php sites/animalwrites/sourceweb/tests/neutral-layer-test.php
 *
 * @package animalwrites-sourceweb
 */

define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['F'] = array();
function add_filter( $tag, $cb ) { $GLOBALS['F'][ $tag ][] = $cb; }
function apply_filters( $tag, $v = null ) { foreach ( $GLOBALS['F'][ $tag ] ?? array() as $cb ) { $v = $cb( $v ); } return $v; }
function sanitize_title( $s ) { return strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '-', (string) $s ), '-' ) ); }
$GLOBALS['T'] = '';
$GLOBALS['C'] = array();
function get_the_title() { return $GLOBALS['T']; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_get_object_terms() { return $GLOBALS['C']; }
function is_wp_error() { return false; }

$fails = 0;
$count = 0;
function aw_t( $ok, $what ) {
	global $fails, $count;
	++$count;
	if ( ! $ok ) {
		++$fails;
		fwrite( STDERR, "FAIL: $what\n" );
	}
}
$layer  = dirname( __DIR__ );
$plugin = dirname( __DIR__, 4 ) . '/plugins/sourceweb';

// ---- Summary rules: the plugin's file is generic, the layer's file is the old one byte for byte ----
aw_t( '7244008cb087c6d1a35e5615a920edeea3c0009a1a279fd78f5b1b4505b887c2' === hash_file( 'sha256', $layer . '/data/summary-rules-default.json' ), 'summary rules: the layer file is the plugin\'s 0.4.1 file, byte for byte' );
$gen = json_decode( (string) file_get_contents( $plugin . '/data/summary-rules-default.json' ), true );
aw_t( is_array( $gen ) && array( 'news', 'library', 'research' ) === array_keys( $gen['sections'] ) && array() === $gen['entities'] && array() === $gen['searched_terms'], 'summary rules: the plugin file keeps the three sections and names no entity or searched word' );
$site = (string) file_get_contents( $layer . '/site.php' );
aw_t( false !== strpos( $site, "'sourceweb_summary_rules_defaults_file'" ) && false !== strpos( $site, '/data/summary-rules-default.json' ), 'summary rules: site.php points the plugin at the layer file' );

// ---- Workers registry: empty in the plugin, the old list from the layer ----
require $layer . '/includes/workers-registry.php';
$rows = apply_filters( 'sourceweb_workers_registry', array() );
aw_t( '704195d7302dd7099f050b6dca2638c4697f7d47' === sha1( json_encode( $rows ) ) && 12 === count( $rows ), 'workers: the filter returns the 12 workflows of 0.4.1, identical (hash of the registry)' );
aw_t( 'Research (India, Europe PMC and Crossref)' === $rows['research.yml']['name'], 'workers: the research workflow keeps its name' );
$reg = (string) file_get_contents( $plugin . '/includes/workers/workers-registry.php' );
aw_t( false !== strpos( $reg, "apply_filters( 'sourceweb_workers_registry', array() )" ) && false === strpos( $reg, "'sourcing.yml'" ), 'workers: the plugin registry is the filter over an empty list' );

// ---- CC0 photo finder: with the layer's profile the queries equal 0.4.1's for 960 titles, categories and items ----
$src = (string) file_get_contents( $plugin . '/includes/enhance/cc0-images.php' );
preg_match_all( '/^function (sourceweb_cc0_(?:profile|nouns|category_query|queries))\(.*?^}\n/ms', $src, $m );
foreach ( $m[0] as $f ) {
	eval( $f );
}
$cases = function () {
	$titles = array( 'Stray dogs bitten in Kerala', 'Cow rescued from gaushala', 'Elephant dies at temple', 'Tiger reserve fire', 'Rabies cases rise', 'New rules on slaughter notified', 'Court order on feeders', 'Pet shop rules 2026', 'Birds poisoned in lake', 'Monkey menace in Delhi', 'A puppy found', 'Supreme Court hearing on ABC', 'Wildlife trade busted', 'Camel transport', 'Nothing special here', 'Sterilisation drive for street dogs', 'Cat café opens', 'Deer in park', 'Vets strike', 'Sloth bear cubs rescued' );
	$cats   = array( array(), array( 'community-dogs' ), array( 'cattle-gaushalas' ), array( 'wildlife' ), array( 'veterinary-care' ), array( 'rabies-public-health' ), array( 'birds' ), array( 'adoption' ) );
	$out    = array();
	foreach ( $titles as $t ) {
		foreach ( $cats as $c ) {
			foreach ( array( 1, 2, 3, 4, 5, 11 ) as $id ) {
				$GLOBALS['T'] = $t;
				$GLOBALS['C'] = $c;
				$out[]        = array( $t, $c, $id, sourceweb_cc0_queries( $id ) );
			}
		}
	}
	return $out;
};
$bare = $cases();
aw_t( 960 === count( $bare ) && array() === array_values( array_filter( array_column( $bare, 3 ) ) ), 'photo finder: with no profile no query is made (the plugin names no subject)' );
require $layer . '/includes/cc0-profile.php';
$with = $cases();
aw_t( 'e47e54d9815553307921bee1c4833e489d3d6a7829d820c8c41915b80f451b7f' === hash( 'sha256', json_encode( $with ) ), 'photo finder: with the layer all 960 query lists equal 0.4.1\'s (hash of their JSON)' );
aw_t( array( array( 'stray dog', 'wordpress', 'dogs?|pupp(?:y|ies)|canine' ), array( 'street dog', 'wordpress', 'dogs?|pupp(?:y|ies)|canine' ), array( 'dog', 'wordpress', 'dogs?|pupp(?:y|ies)|canine' ), array( 'stray dog', 'flickr,rawpixel,wikimedia', 'dogs?|pupp(?:y|ies)|canine' ), array( 'dog', 'flickr,rawpixel,wikimedia', 'dogs?|pupp(?:y|ies)|canine' ) ) === $with[0][3], 'photo finder: "Stray dogs bitten" searches stray dog, street dog, dog on both source sets' );
aw_t( 'dog' === sourceweb_cc0_category_query( 'rabies-public-health' ) && 'cow' === sourceweb_cc0_category_query( 'cattle-gaushalas' ) && 'veterinary-care' === sourceweb_cc0_profile()['injury_category'], 'photo finder: the category animals and the veterinary-care category return' );

// ---- Extra searches, relevance tags, PDF refetch hosts: in the layer's market file ----
require_once $layer . '/includes/market.php';
$mk = (string) file_get_contents( $layer . '/includes/market.php' );
aw_t( array( 'stray dogs' ) === apply_filters( 'sourceweb_extra_searches', array() ), 'extra searches: "stray dogs" returns through sourceweb_extra_searches' );
aw_t( array( 'animal-welfare-organisation', 'abc-centre', 'wildlife-rescue' ) === apply_filters( 'sourceweb_relevance_directory_tags', array() ), 'relevance: the three Directory tag slugs return' );
$pat = apply_filters( 'sourceweb_document_host_patterns', array() );
foreach ( array( 'awbi.gov.in', 'www.egazette.nic.in', 'example.com', 'indian-supreme-court-judgments.s3.ap-south-1.amazonaws.com', 'notgov.in.example.com' ) as $h ) {
	$old = (bool) preg_match( '/(^|\.)(gov\.in|nic\.in)$/i', $h ); // the refetch check as 0.4.1 wrote it
	aw_t( $old === (bool) preg_match( $pat['refetch'], $h ), "refetch host identical for $h" );
}
aw_t( isset( apply_filters( 'sourceweb_issuers_base', array( 'supreme-court' => 'x', 'high-court' => 'y', 'parliament' => 'z' ) )['national-green-tribunal'] ) && 'NGT' === apply_filters( 'sourceweb_issuer_short_defaults', array() )['national-green-tribunal'], 'issuers: the National Green Tribunal and its short name return' );

echo $fails ? "FAILED: $fails of $count\n" : "OK: $count checks\n";
exit( $fails ? 1 : 0 );
