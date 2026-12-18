<?php
/**
 * Tests (no WordPress, no network) for the Google service account: key checks, sealing, the signed assertion, the
 * Search Console and GA4 request bodies, the adapter's answers through the call filter, and the client-style wrappers.
 *
 * Usage: php plugins/insightweb/tests/google-sa-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['opts'] = array();
$GLOBALS['tr']   = array();
$GLOBALS['flt']  = array();
function __( $s ) { return $s; }
function add_action() {}
function add_filter( $h, $cb ) { $GLOBALS['flt'][ $h ] = $cb; }
function apply_filters( $h, $v, ...$a ) { return isset( $GLOBALS['flt'][ $h ] ) ? ( $GLOBALS['flt'][ $h ] )( $v, ...$a ) : $v; }
function get_option( $n, $d = false ) { return $GLOBALS['opts'][ $n ] ?? $d; }
function update_option( $n, $v ) { $GLOBALS['opts'][ $n ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['tr'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['tr'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['tr'][ $k ] ); return true; }
function wp_salt( $s ) { return 'test-salt-' . $s; }
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function esc_html( $s ) { return (string) $s; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error {
	public $m; public $d;
	function __construct( $c = '', $m = '', $d = null ) { $this->m = $m; $this->d = $d; }
	function get_error_message() { return $this->m; }
	function get_error_data() { return $this->d; }
}
require dirname( __DIR__ ) . '/includes/integrations/google-sa.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// A throwaway key, made here and never saved.
$pk = openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ) );
openssl_pkey_export( $pk, $pem );
$pub  = openssl_pkey_get_details( $pk )['key'];
$json = json_encode( array( 'type' => 'service_account', 'client_email' => 'reader@project.iam.gserviceaccount.com', 'private_key' => $pem ) );

chk( is_wp_error( insightweb_gsa_parse( '{bad' ) ), 'text that is not JSON is refused' );
chk( is_wp_error( insightweb_gsa_parse( '{"type":"authorized_user"}' ) ), 'a JSON key of another type is refused' );
$cred = insightweb_gsa_parse( $json );
chk( is_array( $cred ) && 'reader@project.iam.gserviceaccount.com' === $cred['email'], 'a service account key is read' );

$sealed = insightweb_gsa_seal( $json );
chk( '' !== $sealed && false === strpos( $sealed, 'PRIVATE' ) && insightweb_gsa_open( $sealed ) === $json, 'the key is stored sealed and opens again' );
chk( '' === insightweb_gsa_open( 'not-sealed' ), 'something that is not sealed opens to nothing' );

$jwt   = insightweb_gsa_jwt( $cred, 1700000000 );
$parts = explode( '.', (string) $jwt );
$claim = json_decode( base64_decode( strtr( $parts[1], '-_', '+/' ) ), true );
$sig   = base64_decode( strtr( $parts[2], '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $parts[2] ) % 4 ) % 4 ) );
chk( 3 === count( $parts ) && 1 === openssl_verify( $parts[0] . '.' . $parts[1], $sig, $pub, OPENSSL_ALGO_SHA256 ), 'the assertion is signed RS256 with the key' );
chk( 'https://oauth2.googleapis.com/token' === $claim['aud'] && 1700003600 === $claim['exp'] && false !== strpos( $claim['scope'], 'webmasters.readonly' ) && false !== strpos( $claim['scope'], 'analytics.readonly' ) && false === strpos( $claim['scope'], 'webmasters ' ), 'the assertion asks for read-only scopes for one hour' );

$b = insightweb_gsa_sc_body( array( 'dimensions' => array( 'date', 'query' ), 'startDate' => '2026-11-01', 'endDate' => '2026-11-01', 'limit' => 5000, 'url' => 'https://example.test/a/' ) );
chk( 5000 === $b['rowLimit'] && array( 'date', 'query' ) === $b['dimensions'] && 'https://example.test/a/' === $b['dimensionFilterGroups'][0]['filters'][0]['expression'], 'Search Console: limit, dimensions and the page filter carry over' );
$b = insightweb_gsa_sc_body( array( 'dimensions' => array( 'page' ), 'startDate' => 'a', 'endDate' => 'b', 'limit' => 90000, 'type' => 'discover', 'startRow' => 25000 ) );
chk( 25000 === $b['rowLimit'] && 'discover' === $b['type'] && 25000 === $b['startRow'] && ! isset( $b['dimensionFilterGroups'] ), 'Search Console: the limit is capped at 25,000; type and startRow pass' );

$g = insightweb_gsa_ga4_body( array( 'startDate' => '2026-11-01', 'endDate' => '2026-11-01', 'dimensions' => array( 'searchTerm' ), 'metrics' => array( 'eventCount' ), 'dimensionFilters' => array( 'eventName' => 'view_search_results' ), 'limit' => 250 ) );
chk( array( array( 'name' => 'searchTerm' ) ) === $g['dimensions'] && 'EXACT' === $g['dimensionFilter']['filter']['stringFilter']['matchType'] && 250 === $g['limit'], 'GA4: names and one exact filter' );
$g = insightweb_gsa_ga4_body( array( 'metrics' => array( array( 'name' => 'sessions' ) ), 'dimensionFilters' => array( 'sessionSource' => array( 'a.test', 'b.test' ), 'x' => 'y' ) ) );
chk( array( 'a.test', 'b.test' ) === $g['dimensionFilter']['andGroup']['expressions'][0]['filter']['inListFilter']['values'] && 2 === count( $g['dimensionFilter']['andGroup']['expressions'] ) && array( array( 'name' => 'sessions' ) ) === $g['metrics'], 'GA4: a list filter, two filters joined, metric objects kept' );

// The adapter, answered by the call filter.
$GLOBALS['opts']['insightweb_google_sa'] = array( 'blob' => $sealed, 'email' => 'x', 'gsc' => 'sc-domain:example.test', 'ga4' => '123' );
$seen = array();
add_filter(
	'insightweb_gsa_pre_call',
	function ( $pre, $url, $body ) use ( &$seen ) {
		$seen[] = $url;
		if ( false !== strpos( $url, 'searchAnalytics' ) ) {
			return array( 'rows' => array( array( 'keys' => array( '2026-11-01' ), 'clicks' => 3, 'impressions' => 40, 'position' => 6.5 ) ) );
		}
		if ( false !== strpos( $url, 'runReport' ) ) {
			return array( 'rows' => array( array( 'dimensionValues' => array( array( 'value' => 'chatgpt.com' ) ), 'metricValues' => array( array( 'value' => '7' ) ) ) ) );
		}
		if ( false !== strpos( $url, 'index:inspect' ) ) {
			return array( 'inspectionResult' => array( 'indexStatusResult' => array( 'verdict' => 'PASS', 'coverageState' => 'Submitted and indexed' ) ) );
		}
		return new WP_Error( 'x', 'refused', array( 'status' => 429 ) );
	}
);
chk( insightweb_gsa_active( 'search-console' ) && insightweb_gsa_active( 'analytics-4' ) && ! insightweb_gsa_active( 'pagespeed-insights' ), 'active for the two modules whose property is set, not for others' );
$rows = ( new InsightWeb_Google_SA( 'search-console' ) )->get_data( 'searchanalytics', array( 'dimensions' => array( 'date' ), 'startDate' => 'a', 'endDate' => 'a' ) );
chk( 40 === $rows[0]['impressions'] && false !== strpos( $seen[0], 'sites/sc-domain%3Aexample.test/searchAnalytics/query' ), 'Search Console rows come back as the arrays the importer reads, from the encoded property' );
$rep = ( new InsightWeb_Google_SA( 'analytics-4' ) )->get_data( 'report', array( 'metrics' => array( 'sessions' ) ) );
chk( '7' === $rep['rows'][0]['metricValues'][0]['value'] && false !== strpos( $seen[1], 'properties/123:runReport' ), 'GA4 answers come back whole, from the property id' );
chk( is_wp_error( ( new InsightWeb_Google_SA( 'search-console' ) )->get_data( 'report', array() ) ), 'a data point the module does not have is refused' );

$svc = new InsightWeb_GSA_Service();
$req = ( new InsightWeb_GSA_Req() )->setInspectionUrl( 'https://example.test/a/' )->setSiteUrl( 'sc-domain:example.test' );
$res = $svc->urlInspection_index->inspect( $req );
chk( 'PASS' === $res->getInspectionResult()->getIndexStatusResult()->getVerdict(), 'URL Inspection reads through the client-style getters' );
$req = new InsightWeb_GSA_Req();
$req->setStartDate( 'a' );
$req->setDimensions( array( 'page' ) );
$req->setType( 'discover' );
$res = $svc->searchanalytics->query( 'sc-domain:example.test', $req );
chk( array( '2026-11-01' ) === $res->getRows()[0]->getKeys() && 3 === $res->getRows()[0]->getClicks(), 'searchanalytics->query() rows read through getRows() and getKeys()' );
chk( array() === ( new InsightWeb_GSA_Obj( array() ) )->getRows(), 'an answer without rows has an empty list' );

$GLOBALS['flt']['insightweb_gsa_pre_call'] = fn() => new WP_Error( 'x', 'quota', array( 'status' => 429 ) );
try {
	$svc->searchanalytics->query( 'p', new InsightWeb_GSA_Req() );
	chk( false, 'a refusal throws' );
} catch ( RuntimeException $e ) {
	chk( 429 === $e->getCode(), 'a refusal throws with Google\'s status, as Google\'s client does' );
}

chk( is_wp_error( insightweb_gsa_save( array( 'gsc' => 'example.test' ) ) ), 'a property that is not sc-domain: or an address ending in / is refused' );
chk( true === insightweb_gsa_save( array( 'gsc' => 'https://example.test/', 'ga4' => 'properties/987', 'json' => '' ) ) && '987' === get_option( 'insightweb_google_sa' )['ga4'] && $sealed === get_option( 'insightweb_google_sa' )['blob'], 'saving without a new key keeps the key; the GA4 id keeps its digits' );
chk( true === insightweb_gsa_save( array( 'clear' => 1, 'gsc' => '' ) ) && '' === get_option( 'insightweb_google_sa' )['blob'] && ! insightweb_gsa_active( 'search-console' ), 'Remove takes the key away' );

// An access token belongs to the key it was minted from: removing the key, or pasting another, drops the token cached for it.
$tkey = 'insightweb_gsa_token_' . md5( 'reader@project.iam.gserviceaccount.com' );
insightweb_gsa_save( array( 'json' => $json ) );
set_transient( $tkey, insightweb_gsa_seal( 'kept-token' ), 3000 );
insightweb_gsa_save( array( 'clear' => 1 ) );
chk( false === get_transient( $tkey ), 'Remove drops the access token cached for the key, so a removed key cannot keep working for 50 minutes' );
insightweb_gsa_save( array( 'json' => $json ) );
set_transient( $tkey, insightweb_gsa_seal( 'kept-token' ), 3000 );
insightweb_gsa_save( array( 'json' => $json ) );
chk( false === get_transient( $tkey ), 'pasting a key again drops the access token cached for the key before' );

echo $fail ? "FAILED\n" : "All passed\n";
exit( $fail ? 1 : 0 );
