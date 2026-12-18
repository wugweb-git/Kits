<?php
/**
 * Tests (no WordPress, no network) for the Amplitude tag builder (includes/integrations/amplitude.php): nothing is
 * printed without a key, with a key shaped wrongly, or while the theme still loads Amplitude (WUGWEB_AMPLITUDE_API_KEY);
 * with a key it is two script tags that stay inert until a consent tool allows analytics (type text/plain,
 * data-wugweb-consent="analytics", the loader as data-src); the region, session replay and autocapture choices reach the
 * init; every event name and property is there; a hostile key or region cannot break out of the tag.
 *
 * Usage: php plugins/insightweb/tests/amplitude-tag-test.php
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

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$key = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
$on  = insightweb_amplitude_settings( array() );

// Settings: the defaults match what the theme does today (US, replay on, autocapture on); junk falls back to them.
chk( array( 'region' => 'us', 'replay' => true, 'autocapture' => true ) === $on, 'defaults: US, session replay on, autocapture on' );
chk( 'eu' === insightweb_amplitude_settings( array( 'region' => 'EU' ) )['region'], 'region: EU, in any case' );
chk( 'us' === insightweb_amplitude_settings( array( 'region' => 'eu"};alert(1)//' ) )['region'], 'region: anything else is US' );
chk( 'us' === insightweb_amplitude_settings( 'not an array' )['region'], 'settings: a stored non-array reads as the defaults' );
$off = insightweb_amplitude_settings( array( 'replay' => false, 'autocapture' => '0' ) );
chk( false === $off['replay'] && false === $off['autocapture'], 'switches: false and "0" read as off' );

// Saving from the form: a switch that is not sent is off; the marker says the form was there.
$saved = insightweb_amplitude_sanitize( array( 'present' => '1', 'region' => 'eu' ) );
chk( 'eu' === $saved['region'] && false === $saved['replay'] && false === $saved['autocapture'], 'save: unticked switches are stored as off' );
$saved = insightweb_amplitude_sanitize( array( 'present' => '1', 'region' => 'us', 'replay' => '1', 'autocapture' => '1' ) );
chk( true === $saved['replay'] && true === $saved['autocapture'], 'save: ticked switches are stored as on' );
chk( null === insightweb_amplitude_sanitize( array( 'region' => 'eu' ) ), 'save: without the form marker nothing is stored' );

// Key shape.
chk( insightweb_amplitude_key_valid( $key ), 'a project key (letters and digits) is valid' );
foreach ( array( '', 'abc', 'a b c d e f g h', 'abc"></script><script>alert(1)</script>', "abcdefgh12345678'", 'abcdefgh1234567-8' ) as $bad ) {
	chk( ! insightweb_amplitude_key_valid( $bad ), 'not a key: ' . substr( str_replace( "\n", ' ', $bad ), 0, 30 ) );
}

// No key, or the theme loads it: nothing.
chk( '' === insightweb_amplitude_tag( '', $on ), 'no key: nothing is printed' );
chk( '' === insightweb_amplitude_tag( $key, $on, true ), 'theme constant defined: nothing is printed' );

// With a key: two tags in the order the consent block expects, both inert.
$html = insightweb_amplitude_tag( $key, $on );
preg_match_all( '#<script\b([^>]*)>(.*?)</script>#s', $html, $m, PREG_SET_ORDER );
chk( 2 === count( $m ), 'a key: exactly two script tags' );
chk( 1 === preg_match( '#^\s*<script type="text/plain" data-wugweb-consent="analytics" data-insightweb-amplitude="loader" data-src="https://cdn\.amplitude\.com/script/' . $key . '\.js"></script>#', $html ), 'first tag: the loader as data-src, inert, empty body' );
chk( 0 === strpos( trim( $m[1][1] ), 'type="text/plain" data-wugweb-consent="analytics"' ) && false === strpos( $m[1][1], 'src=' ), 'second tag: inline, inert, no src' );
chk( 0 === preg_match( '#<script(?![^>]*type="text/plain")#', $html ), 'no tag that runs by itself' );
chk( 0 === preg_match( '#\ssrc=#', $html ), 'no src attribute: nothing is fetched before consent' );
chk( 0 === substr_count( strtolower( $m[1][2] ), '</script' ), 'the inline code has no closing script tag inside it' );

// The init: the key, the region, autocapture and session replay, as the theme does.
$js = $m[1][2];
chk( false !== strpos( $js, 'amplitude.init("' . $key . '"' ), 'init: the key, as a string' );
chk( false !== strpos( $js, 'serverZone:"US"' ), 'init: server zone US by default' );
chk( false !== strpos( $js, 'autocapture:true' ), 'init: autocapture on by default' );
chk( false !== strpos( $js, "if(window.sessionReplay){window.amplitude.add(window.sessionReplay.plugin({sampleRate:1,serverZone:\"US\"}));}" ), 'replay: the theme\'s line, with the zone passed to the plugin as the theme does' );
$eu = insightweb_amplitude_tag( $key, insightweb_amplitude_settings( array( 'region' => 'eu' ) ) );
chk( false !== strpos( $eu, 'serverZone:"EU"' ) && false === strpos( $eu, 'serverZone:"US"' ), 'EU: server zone EU' );
chk( false !== strpos( $eu, 'plugin({sampleRate:1,serverZone:"EU"})' ) && false !== strpos( $eu, 'init("' . $key . '",{serverZone:"EU"' ), 'EU: the zone reaches the session replay plugin and the init' );
chk( false !== strpos( $eu, 'https://cdn.amplitude.com/script/' . $key . '.js' ), 'EU: the same loader address' );
$none = insightweb_amplitude_tag( $key, $off );
chk( false === strpos( $none, 'sessionReplay' ), 'replay off: no session replay code' );
chk( false !== strpos( $none, 'autocapture:false' ), 'autocapture off: autocapture:false in the init' );
chk( false !== strpos( $none, 'Page Viewed' ), 'switches off: the events still go' );

// Order: the consent block releases the loader and then this block, but a tool that does not wait for the loader would run this
// block first. Set-up is one function, called from the SDK-present path, the loader's load event and a bounded timer, and it
// guards itself against a second run (tests/amplitude-order-test.php runs it in Node in each order).
chk( 1 === substr_count( $js, 'function go(){' ), 'order: the set-up is one function' );
chk( false !== strpos( $js, 'function go(){if(done||!window.amplitude){return;}done=true;' ), 'order: it returns when already done or when the SDK is missing, and marks itself done first' );
chk( false !== strpos( $js, 'if(window.amplitude){go();return;}' ), 'order: SDK already there: set-up now' );
chk( false !== strpos( $js, 'addEventListener("load",go)' ), 'order: otherwise set-up runs from the loader\'s load event' );
chk( 1 === preg_match( '/setInterval\(function\(\)\{n\+\+;if\(done\|\|window\.amplitude\|\|n>40\)\{clearInterval\(t\);go\(\);\}\},250\)/', $js ), 'order: a timer is the fallback, and it stops (at most 40 x 250 ms) and when done' );
chk( 1 === substr_count( $js, 'amplitude.init(' ) && 1 === substr_count( $js, "track('Page Viewed')" ), 'order: one init and one Page Viewed in the code, both inside the one function' );
chk( 1 === preg_match( '/try\{.*amplitude\.init\(.*Page Viewed.*\}catch\(x\)\{return;\}/s', $js ), 'order: the try/catch is kept around init and the page view' );
chk( false !== strpos( $js, 'script[data-insightweb-amplitude="loader"]' ) && false !== strpos( $m[0][1], 'data-insightweb-amplitude="loader"' ), 'order: the loader tag carries the marker the inline code looks for' );
chk( false === strpos( $m[1][1], 'data-insightweb-amplitude' ), 'order: the inline tag\'s own attributes do not carry the loader marker' );

// Events: the same code as the theme's (inc/amplitude.php of the Wugweb Kits theme), so a report keeps its shape when the tag moves
// from the theme to the plugin. The fixture is the theme's listener code, copied as it is.
$theme = rtrim( (string) file_get_contents( __DIR__ . '/fixtures/theme-amplitude-events.js' ) );
chk( '' !== $theme && false !== strpos( $js, $theme ), 'events: the listener code is the theme\'s, character for character' );
chk( false !== strpos( $js, "window.amplitude.track('Page Viewed');" ) && 1 === substr_count( $js, "'Page Viewed'" ), 'Page Viewed carries no properties, as in the theme' );
foreach ( array( 'WhatsApp Clicked', 'Phone Clicked', 'Email Clicked', 'CTA Clicked', 'Outbound Link Clicked', 'Form Submitted' ) as $ev ) {
	chk( false !== strpos( $js, "'" . $ev . "'" ), 'event: ' . $ev );
}
chk( 7 === count( INSIGHTWEB_AMPLITUDE_EVENTS ), 'the event list holds the seven events' );
// The selectors and limits, as strings, in case the fixture is ever edited by hand.
foreach (
	array(
		"closest('section,.wp-block-group.alignfull,header,footer,aside')" => 'section: the closest section, full-width group, header, footer or aside',
		"querySelector('h1,h2,h3')"                                        => 'section: the first heading in it',
		"h.textContent.trim().slice(0,80)"                                 => 'section: the heading text, trimmed, 80 characters',
		"s.tagName.toLowerCase()"                                          => 'section: else the tag name',
		".replace(/\\s+/g,' ').trim().slice(0,80)"                         => 'label: spaces collapsed, trimmed, 80 characters',
		"el.getAttribute('aria-label')||el.textContent"                    => 'label: aria-label, else the text',
		"closest('a,button')"                                              => 'click: a link or a button',
		"getAttribute('href')||''"                                         => 'href: the attribute as written',
		"/wa\\.me|whatsapp\\.com/i.test(h)"                                => 'WhatsApp: wa.me or whatsapp.com in the href',
		"/^tel:/i.test(h)"                                                 => 'Phone: tel:',
		"/^mailto:/i.test(h)"                                              => 'Email: mailto:',
		"a.matches('.wp-block-button__link,.wp-element-button,.btn,[class*=\"btn-\"]')" => 'CTA: the block button, the element button, .btn, btn-',
		"a.host&&a.host!==location.host"                                   => 'Outbound: another host',
		"f.id||f.getAttribute('data-form_id')||f.className.split(' ')[0]||'form'" => 'form: id, data-form_id, first class, else "form"',
		"},true);"                                                         => 'both listeners run in the capture phase',
	) as $needle => $what
) {
	chk( false !== strpos( $js, $needle ), $what );
}
chk( 1 === preg_match( '/label:[^;]*href:[^;]*page:[^;]*section:/', $js ), 'link events carry label, href, page, section' );
chk( 1 === preg_match( '/form:[^;]*page:[^;]*section:/', $js ), 'form event carries form, page, section' );
chk( 1 === substr_count( $js, "addEventListener('click'" ) && 1 === substr_count( $js, "addEventListener('submit'" ), 'one click listener and one submit listener, each added once' );
// The order of the checks decides which event a click is: WhatsApp, phone, email, CTA, outbound.
$order = array_map( fn( $n ) => strpos( $js, "'" . $n . "'" ), array( 'WhatsApp Clicked', 'Phone Clicked', 'Email Clicked', 'CTA Clicked', 'Outbound Link Clicked' ) );
$sorted = $order;
sort( $sorted );
chk( $order === $sorted, 'the click checks run in the theme\'s order' );

// Uninstall: the option sits under the insightweb_ prefix the clean-up sweeps, and the header of uninstall.php lists it.
$un = (string) file_get_contents( __DIR__ . '/../uninstall.php' );
$sc = (string) file_get_contents( __DIR__ . '/../includes/core/site-cleanup.php' );
chk( 0 === strpos( INSIGHTWEB_AMPLITUDE_OPTION, 'insightweb_' ), 'uninstall: the option name is under the insightweb_ prefix' );
chk( false !== strpos( $sc, "esc_like( 'insightweb_' )" ), 'uninstall: the clean-up sweeps every option under that prefix' );
chk( false !== strpos( $un, INSIGHTWEB_AMPLITUDE_OPTION ), 'uninstall: the header of uninstall.php lists the Amplitude option' );

// Hostile input cannot leave the tag.
foreach ( array( 'abc"></script><script>alert(1)</script>', "x');alert(1);//abcdefghij", 'k' . str_repeat( 'a', 70 ) ) as $bad ) {
	$h = insightweb_amplitude_tag( $bad, $on );
	chk( '' === $h, 'hostile key prints nothing: ' . substr( $bad, 0, 28 ) );
}
$hostile = insightweb_amplitude_tag( $key, array( 'region' => 'eu"};alert(1)//', 'replay' => true, 'autocapture' => true ) );
chk( false === strpos( $hostile, 'alert(1)' ), 'a hostile region never reaches the page' );
chk( false !== strpos( $hostile, 'serverZone:"US"' ), 'a hostile region reads as US' );

// The theme constant.
chk( false === insightweb_amplitude_theme_loads(), 'the theme is not loading Amplitude while its constant is undefined' );
define( 'WUGWEB_AMPLITUDE_API_KEY', '' );
chk( false === insightweb_amplitude_theme_loads(), 'an empty theme constant does not count' );
define( 'IW_TEST_THEME_KEY', 'something' );
chk( true === insightweb_amplitude_theme_loads( 'IW_TEST_THEME_KEY' ), 'a theme constant with a value counts (the name is a parameter)' );
chk( 'WUGWEB_AMPLITUDE_API_KEY' === INSIGHTWEB_AMPLITUDE_THEME_CONSTANT, 'the constant looked for is the theme\'s own: WUGWEB_AMPLITUDE_API_KEY' );
chk( 'INSIGHTWEB_AMPLITUDE_API_KEY' === INSIGHTWEB_AMPLITUDE_KEY, 'the key is the Connections key INSIGHTWEB_AMPLITUDE_API_KEY' );
chk( 0 === strpos( INSIGHTWEB_AMPLITUDE_OPTION, 'insightweb_' ), 'the option is under insightweb_, so the uninstall sweep removes it' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
