<?php
/**
 * Tests (no WordPress, no network) for the Hotjar tag builder (includes/integrations/hotjar.php): nothing is printed without a
 * Site ID or with one that is not digits only; with a valid ID it is one script tag holding Hotjar's standard tracking code, held
 * until a consent tool allows analytics (type text/plain, data-wugweb-consent="analytics", the same attributes as the Amplitude
 * tag); the snippet is Hotjar's own (the version, the loader address, the head, async); no events, no identify calls; a hostile
 * ID cannot break out of the tag.
 *
 * The snippet is from Hotjar's documentation, "What is the Hotjar Tracking Code?"
 * (https://help.hotjar.com/hc/en-us/articles/36820044421393-What-is-the-Hotjar-Tracking-Code), version (hjsv) 6.
 *
 * Usage: php plugins/insightweb/tests/hotjar-tag-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
require dirname( __DIR__ ) . '/includes/integrations/amplitude.php';
require dirname( __DIR__ ) . '/includes/integrations/hotjar.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$id = '1234567';

// The ID: digits only, no leading zero, a sane length.
chk( insightweb_hotjar_id_valid( $id ), 'a Site ID (digits only) is valid' );
chk( insightweb_hotjar_id_valid( '1' ) && insightweb_hotjar_id_valid( '123456789012' ), 'one to twelve digits are valid' );
foreach ( array( '', '0', '0123456', 'abc', '12 34', ' 1234567', "1234567\n", '-1234567', '1e6', '12.5', '1234567890123', '١٢٣٤٥٦٧', '1234567"};alert(1)//', '1234567</script><script>alert(1)</script>', "1234567'" ) as $bad ) {
	chk( ! insightweb_hotjar_id_valid( $bad ), 'not a Site ID: ' . substr( str_replace( "\n", ' ', $bad ), 0, 30 ) );
}

// No ID, or one of the wrong shape: nothing at all.
chk( '' === insightweb_hotjar_tag( '' ), 'no Site ID: nothing is printed' );
chk( '' === insightweb_hotjar_tag( 'abc1234' ), 'a Site ID with letters: nothing is printed' );
chk( '' === insightweb_hotjar_tag( '1234567"};alert(1)//' ), 'a hostile Site ID: nothing is printed' );
chk( '' === insightweb_hotjar_tag( '0' ), 'a Site ID of 0: nothing is printed' );

// With an ID: one tag, held until consent, the same attributes as the Amplitude tag.
$html = insightweb_hotjar_tag( $id );
preg_match_all( '#<script\b([^>]*)>(.*?)</script>#s', $html, $m, PREG_SET_ORDER );
chk( 1 === count( $m ), 'a Site ID: exactly one script tag' );
chk( 1 === preg_match( '#^<script type="text/plain" data-wugweb-consent="analytics" data-insightweb-hotjar="tag">#', $html ), 'the tag is inert (text/plain), held for analytics consent, and marked' );
$amp = insightweb_amplitude_tag( 'a1b2c3d4e5f60718293a4b5c6d7e8f90', insightweb_amplitude_settings( array() ) );
preg_match( '#<script (type="text/plain" data-wugweb-consent="analytics")#', $amp, $am );
chk( isset( $am[1] ) && false !== strpos( $html, '<script ' . $am[1] ), 'the consent attributes are the ones the Amplitude tag uses, character for character' );
chk( 0 === preg_match( '#<script(?![^>]*type="text/plain")#', $html ), 'no tag that runs by itself' );
chk( 0 === preg_match( '#\ssrc=#', $html ) && 0 === preg_match( '#\sdata-src=#', $html ), 'no src attribute: nothing is fetched before consent' );
chk( 0 === substr_count( strtolower( $m[0][2] ), '</script' ), 'the code has no closing script tag inside it' );
chk( "\n" === substr( $html, -1 ), 'the tag ends in a newline' );

// The code: Hotjar's standard tracking code, with the Site ID and the version.
$js = $m[0][2];
chk( 6 === INSIGHTWEB_HOTJAR_SNIPPET_VERSION, 'the snippet version is 6 (hjsv), the one Hotjar documents and runs' );
chk( false !== strpos( $js, '(function(h,o,t,j,a,r){' ), 'code: the standard wrapper' );
chk( false !== strpos( $js, "h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};" ), 'code: the queue, so calls made before the script loads are kept' );
chk( false !== strpos( $js, 'h._hjSettings={hjid:' . $id . ',hjsv:6};' ), 'code: the Site ID and the version, as numbers' );
chk( false !== strpos( $js, "a=o.getElementsByTagName('head')[0];" ), 'code: placed in the head' );
chk( false !== strpos( $js, "r=o.createElement('script');r.async=1;" ), 'code: loaded asynchronously' );
chk( false !== strpos( $js, 'r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;' ), 'code: the address is built from the Site ID and the version' );
chk( false !== strpos( $js, 'a.appendChild(r);' ), 'code: the script is added' );
chk( false !== strpos( $js, "})(window,document,'https://static.hotjar.com/c/hotjar-','.js?sv=');" ), 'code: the loader address is Hotjar\'s, over https' );
chk( 1 === substr_count( $js, $id ), 'the Site ID is in the code once' );
chk( 1 === preg_match( '/hjid:' . $id . ',/', $js ) && false === strpos( $js, '"' . $id ) && false === strpos( $js, "'" . $id ), 'the Site ID is a bare number, never inside quotes' );
chk( 1 === preg_match_all( '#https?://#', $js, $urls ) && 'https://' === $urls[0][0], 'one address in the code, and it is https' );

// Events API click/form triggers are enabled (owner request, 24 Dec 2026); no identify calls or extra storage/network calls.
foreach ( array( "hj('identify'", 'stateChange', 'hj.q.push', 'hjSiteSettings', 'localStorage', 'document.cookie', 'XMLHttpRequest', 'fetch(' ) as $no ) {
	chk( false === strpos( $js, $no ), 'no extras: the code has no ' . $no );
}
foreach ( array( 'phone_clicked', 'email_clicked', 'whatsapp_clicked', 'cta_clicked', 'outbound_link_clicked', 'form_submitted' ) as $ev ) {
	chk( false !== strpos( $js, $ev ), 'events: triggers ' . $ev );
}
chk( $html === insightweb_hotjar_tag( $id ), 'the same ID gives the same tag each time' );
chk( false !== strpos( insightweb_hotjar_tag( '9' ), 'hjid:9,hjsv:6' ), 'a one-digit Site ID is carried as it is' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
