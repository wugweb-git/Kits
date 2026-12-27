<?php
/**
 * Amplitude tag: the site's own website analytics in Amplitude, printed in the front end's head once an administrator
 * saves a project API key (Settings → Connections → Other keys; the wp-config.php constant INSIGHTWEB_AMPLITUDE_API_KEY
 * also works). It is a tag, not a read: nothing is fetched from Amplitude into the site, and nothing runs without consent.
 *
 * The output contract is the one the Wugweb Kits theme's consent block already activates: two script tags with
 * type="text/plain" and data-wugweb-consent="analytics", the loader as data-src (https://cdn.amplitude.com/script/<key>.js)
 * and an inline init. They stay inert until a consent tool allows analytics. InsightWeb has no consent path of its own.
 *
 * Events, sent from one delegated click listener and one submit listener: Page Viewed; WhatsApp Clicked, Phone Clicked,
 * Email Clicked, CTA Clicked and Outbound Link Clicked (label, href, page, section); Form Submitted (form, page, section).
 * Session replay and autocapture are two switches, both on by default, and the data region is US or EU.
 *
 * No double load: while the theme's constant WUGWEB_AMPLITUDE_API_KEY is defined, nothing is printed here and the row says
 * the theme is loading Amplitude. Once the theme stops, this takes over with no other change.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_AMPLITUDE_KEY            = 'INSIGHTWEB_AMPLITUDE_API_KEY';
const INSIGHTWEB_AMPLITUDE_OPTION         = 'insightweb_amplitude';
const INSIGHTWEB_AMPLITUDE_THEME_CONSTANT = 'WUGWEB_AMPLITUDE_API_KEY';
const INSIGHTWEB_AMPLITUDE_EVENTS         = array(
	'Page Viewed',
	'WhatsApp Clicked',
	'Phone Clicked',
	'Email Clicked',
	'CTA Clicked',
	'Outbound Link Clicked',
	'Form Submitted',
);

/* ---------- Pure parts (no WordPress calls) ---------- */

/**
 * Read one on/off value: not set means the default; false, 0, "0" and "" are off, anything else on.
 *
 * @param array  $raw     Stored or posted values.
 * @param string $name    Field.
 * @param bool   $default Value when the field is absent.
 */
function insightweb_amplitude_flag( array $raw, string $name, bool $default ): bool {
	if ( ! array_key_exists( $name, $raw ) ) {
		return $default;
	}
	$v = $raw[ $name ];
	return ! ( false === $v || 0 === $v || '0' === $v || '' === $v );
}

/**
 * The settings, whole: region US or EU, session replay and autocapture. Anything unusable reads as the defaults (US, both on).
 * The defaults match what the theme's tag does today.
 *
 * @param mixed $raw The stored option, or the posted fields.
 * @return array{region: string, replay: bool, autocapture: bool}
 */
function insightweb_amplitude_settings( $raw ): array {
	$raw    = is_array( $raw ) ? $raw : array();
	$region = isset( $raw['region'] ) && is_string( $raw['region'] ) && 'eu' === strtolower( $raw['region'] ) ? 'eu' : 'us';
	return array(
		'region'      => $region,
		'replay'      => insightweb_amplitude_flag( $raw, 'replay', true ),
		'autocapture' => insightweb_amplitude_flag( $raw, 'autocapture', true ),
	);
}

/**
 * The settings to store from the Connections form, or null when the form was not there (a save from somewhere else must not
 * turn the switches off). A ticked box is sent; an unticked one is not, so with the form marker an absent switch is off.
 *
 * @param mixed $in The posted amplitude fields.
 * @return array{region: string, replay: bool, autocapture: bool}|null
 */
function insightweb_amplitude_sanitize( $in ): ?array {
	if ( ! is_array( $in ) || empty( $in['present'] ) ) {
		return null;
	}
	return insightweb_amplitude_settings(
		array(
			'region'      => $in['region'] ?? 'us',
			'replay'      => isset( $in['replay'] ) && '0' !== (string) $in['replay'],
			'autocapture' => isset( $in['autocapture'] ) && '0' !== (string) $in['autocapture'],
		)
	);
}

/**
 * Whether a value has the shape of an Amplitude project key: letters and digits only, 8 to 64 of them. Anything else is
 * never put on a page.
 *
 * @param string $key The key.
 */
function insightweb_amplitude_key_valid( string $key ): bool {
	return 1 === preg_match( '/^[A-Za-z0-9]{8,64}$/', $key );
}

/**
 * Whether the theme is still loading Amplitude: its constant is defined with a value.
 *
 * @param string $name The constant; a parameter so a test can try it.
 */
function insightweb_amplitude_theme_loads( string $name = INSIGHTWEB_AMPLITUDE_THEME_CONSTANT ): bool {
	return defined( $name ) && '' !== (string) constant( $name );
}

/**
 * The inline code: replay (when asked for and provided by the script), the init, the page view, and the event listeners.
 * The listeners are the Wugweb Kits theme's, character for character (its inc/amplitude.php): the same event names, the same
 * property names and values, the same selectors and limits, so a report keeps its shape when the tag moves from the theme to
 * this plugin. tests/amplitude-tag-test.php holds the theme's copy (tests/fixtures/theme-amplitude-events.js) and checks it.
 * What differs, and cannot change a value: the setup is in a try block, the key has been checked to letters and digits, and
 * the data region is a setting (the theme's is US).
 *
 * @param string $key      A valid key.
 * @param array  $settings insightweb_amplitude_settings().
 */
function insightweb_amplitude_inline( string $key, array $settings ): string {
	$zone   = 'eu' === $settings['region'] ? 'EU' : 'US';
	$replay = $settings['replay']
		? 'if(window.sessionReplay){window.amplitude.add(window.sessionReplay.plugin({sampleRate:1,serverZone:"' . $zone . '"}));}'
		: '';
	$auto   = $settings['autocapture'] ? 'true' : 'false';
	$events = <<<'JS'
(function(){var A=window.amplitude,d=document;
function sec(el){var s=el.closest('section,.wp-block-group.alignfull,header,footer,aside');if(!s)return '';var h=s.querySelector('h1,h2,h3');return h?h.textContent.trim().slice(0,80):(s.tagName.toLowerCase());}
function lab(el){return (el.getAttribute('aria-label')||el.textContent||'').replace(/\s+/g,' ').trim().slice(0,80);}
d.addEventListener('click',function(e){var a=e.target.closest('a,button');if(!a)return;var h=a.getAttribute('href')||'',p={label:lab(a),href:h,page:location.pathname,section:sec(a)};
if(/wa\.me|whatsapp\.com/i.test(h))return A.track('WhatsApp Clicked',p);
if(/^tel:/i.test(h))return A.track('Phone Clicked',p);
if(/^mailto:/i.test(h))return A.track('Email Clicked',p);
if(a.matches('.wp-block-button__link,.wp-element-button,.btn,[class*="btn-"]'))return A.track('CTA Clicked',p);
if(a.host&&a.host!==location.host)return A.track('Outbound Link Clicked',p);},true);
d.addEventListener('submit',function(e){var f=e.target;A.track('Form Submitted',{form:f.id||f.getAttribute('data-form_id')||f.className.split(' ')[0]||'form',page:location.pathname,section:sec(f)});},true);
})();
JS;
	// One set-up function, called from whichever path finds the SDK first, and never run twice. The consent block releases the
	// loader and then this block, but a consent tool that does not wait for the loader to finish would run this block first:
	// then set-up runs from the loader's load event, with a polling fallback that stops after about ten seconds.
	return '(function(){'
		. 'var done=false;'
		. 'function go(){if(done||!window.amplitude){return;}done=true;'
		. 'try{' . $replay . 'window.amplitude.init("' . $key . '",{serverZone:"' . $zone . '",autocapture:' . $auto . '});'
		. "window.amplitude.track('Page Viewed');}catch(x){return;}"
		. $events
		. '}'
		. 'if(window.amplitude){go();return;}'
		. 'var l=document.querySelector(\'script[data-insightweb-amplitude="loader"]\');'
		. 'if(l){l.addEventListener("load",go);}'
		. 'var n=0,t=setInterval(function(){n++;if(done||window.amplitude||n>40){clearInterval(t);go();}},250);'
		. '})();';
}

/**
 * The two tags, or '' when nothing is to be printed: no key, a key of the wrong shape, or the theme still loading Amplitude.
 *
 * @param string $key          The project API key.
 * @param array  $settings     The settings (insightweb_amplitude_settings() is applied again).
 * @param bool   $theme_loads  The theme is loading Amplitude (insightweb_amplitude_theme_loads()).
 */
function insightweb_amplitude_tag( string $key, array $settings, bool $theme_loads = false ): string {
	if ( $theme_loads || ! insightweb_amplitude_key_valid( $key ) ) {
		return '';
	}
	$settings = insightweb_amplitude_settings( $settings );
	$attrs    = 'type="text/plain" data-wugweb-consent="analytics"';
	return '<script ' . $attrs . ' data-insightweb-amplitude="loader" data-src="https://cdn.amplitude.com/script/' . htmlspecialchars( $key, ENT_QUOTES ) . '.js"></script>' . "\n"
		. '<script ' . $attrs . '>' . insightweb_amplitude_inline( $key, $settings ) . '</script>' . "\n";
}

/* ---------- WordPress ---------- */

/**
 * Print the tag in the front end's head, early (priority 3), so a consent block that scans the page finds it. The theme's
 * constant is looked at first, so while the theme loads Amplitude the saved key is not even read.
 */
function insightweb_amplitude_print(): void {
	if ( is_admin() || insightweb_amplitude_theme_loads() ) {
		return;
	}
	echo insightweb_amplitude_tag( insightweb_key( INSIGHTWEB_AMPLITUDE_KEY ), insightweb_amplitude_settings( get_option( INSIGHTWEB_AMPLITUDE_OPTION, array() ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the key is checked to letters and digits, every other value is a fixed word.
}
add_action( 'wp_head', 'insightweb_amplitude_print', 3 );

/**
 * The Check button: the shape of the key. Nothing is sent to Amplitude, and the message says so.
 *
 * @param string $value The key.
 * @return array{ok: bool, message: string}|WP_Error
 */
function insightweb_amplitude_key_test( string $value ) {
	if ( ! insightweb_amplitude_key_valid( $value ) ) {
		return new WP_Error( 'insightweb_amplitude_shape', __( 'This does not look like an Amplitude project API key: it should be letters and digits only.', 'insightweb' ) );
	}
	return array(
		'ok'      => true,
		'message' => __( 'The key has the right shape. Nothing was sent to Amplitude.', 'insightweb' ),
	);
}

/**
 * The key row's extra controls: the region and the two switches, or, while the theme loads Amplitude, the notice saying so.
 * Printed inside the Other keys form, so the Save credentials button saves them with the key.
 *
 * @param array $entry The registry entry (unused).
 */
function insightweb_amplitude_row_html( array $entry = array() ): string {
	unset( $entry );
	if ( insightweb_amplitude_theme_loads() ) {
		return '<p class="insightweb-row__desc insightweb-row__help">' . insightweb_icon( 'info' ) . ' ' . esc_html__( 'The theme is loading Amplitude (its WUGWEB_AMPLITUDE_API_KEY setting). Remove it there, and this takes over with no other change. Until then InsightWeb prints nothing.', 'insightweb' )  . '</p>';
	}
	$s   = insightweb_amplitude_settings( get_option( INSIGHTWEB_AMPLITUDE_OPTION, array() ) );
	$f   = 'iw_extra[amplitude]';
	$out = '<input type="hidden" name="' . esc_attr( $f ) . '[present]" value="1">';
	$out .= '<p class="insightweb-keyrow"><label class="insightweb-keyrow__label" for="insightweb-amplitude-region">' . esc_html__( 'Data region', 'insightweb' ) . '</label> <select id="insightweb-amplitude-region" name="' . esc_attr( $f ) . '[region]">'
		. '<option value="us"' . selected( 'us', $s['region'], false ) . '>' . esc_html__( 'United States', 'insightweb' ) . '</option>'
		. '<option value="eu"' . selected( 'eu', $s['region'], false ) . '>' . esc_html__( 'European Union', 'insightweb' ) . '</option></select></p>';
	$out .= '<p class="insightweb-keyrow">' . insightweb_switch( $f . '[replay]', __( 'Session replay', 'insightweb' ), $s['replay'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$out .= '<p class="insightweb-keyrow">' . insightweb_switch( $f . '[autocapture]', __( 'Autocapture', 'insightweb' ), $s['autocapture'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	return $out;
}

/**
 * Save the row's settings with the keys. The Keys save handler has already checked the nonce and manage_options; the
 * capability is checked here too, so the function is safe to call from anywhere.
 *
 * @param array $extra The posted extra fields, by group.
 */
function insightweb_amplitude_save( array $extra ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$new = insightweb_amplitude_sanitize( $extra['amplitude'] ?? null );
	if ( null !== $new ) {
		update_option( INSIGHTWEB_AMPLITUDE_OPTION, $new, false );
	}
}
add_action( 'insightweb_keys_extra_saved', 'insightweb_amplitude_save' );

const INSIGHTWEB_AMPLITUDE_SECRET_KEY = 'INSIGHTWEB_AMPLITUDE_SECRET_KEY';
const INSIGHTWEB_AMPLITUDE_CRON       = 'insightweb_amplitude_read';

/**
 * Fetch yesterday's event total from Amplitude Dashboard REST API using API key + Secret key.
 *
 * @param string $event Event name (e.g. "Page Viewed").
 * @param string $day   Date in Y-m-d (UTC).
 * @return int|WP_Error Total event count for the day.
 */
function insightweb_amplitude_fetch_event( string $event, string $day ) {
	$api    = function_exists( 'insightweb_key' ) ? insightweb_key( INSIGHTWEB_AMPLITUDE_KEY ) : '';
	$secret = function_exists( 'insightweb_key' ) ? insightweb_key( INSIGHTWEB_AMPLITUDE_SECRET_KEY ) : '';
	if ( '' === $api || '' === $secret ) {
		return new WP_Error( 'insightweb_amplitude_creds', __( 'Save both Amplitude Project API Key and Secret Key to read events.', 'insightweb' ) );
	}
	$s   = insightweb_amplitude_settings( get_option( INSIGHTWEB_AMPLITUDE_OPTION, array() ) );
	$url = ( 'eu' === ( $s['region'] ?? 'us' ) )
		? 'https://analytics.eu.amplitude.com/api/2/events/segmentation'
		: 'https://amplitude.com/api/2/events/segmentation';
	$ymd = str_replace( '-', '', $day );
	$res = wp_remote_get(
		add_query_arg(
			array(
				'e'     => wp_json_encode( array( 'event_type' => $event ) ),
				'start' => $ymd,
				'end'   => $ymd,
				'm'     => 'totals',
			),
			$url
		),
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $api . ':' . $secret ),
				'Accept'        => 'application/json',
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		$msg = function_exists( 'insightweb_key_scrub' ) ? insightweb_key_scrub( $res->get_error_message(), $secret ) : $res->get_error_message();
		return new WP_Error( 'insightweb_amplitude_http', $msg );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 !== $code || ! is_array( $body ) ) {
		/* translators: %d: HTTP status code. */
		return new WP_Error( 'insightweb_amplitude_api', sprintf( __( 'Amplitude API answered %d.', 'insightweb' ), $code ) );
	}
	$series = $body['data']['series'][0] ?? array();
	return is_array( $series ) ? (int) array_sum( array_map( 'intval', $series ) ) : 0;
}

/**
 * Test the optional Amplitude Secret Key against the Dashboard REST API.
 *
 * @param string $value Unused (reads both API key and Secret key).
 * @return true|WP_Error
 */
function insightweb_amplitude_secret_test( string $value = '' ) {
	$r = insightweb_amplitude_fetch_event( 'Page Viewed', gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );
	return is_wp_error( $r ) ? $r : true;
}

/**
 * Daily cron: pull Amplitude event totals into wp_insightweb_obs (src = 'amplitude', period = 'day').
 *
 * @param bool $dry When true, write nothing and trigger no external requests.
 * @return array<string, mixed>
 */
function insightweb_amplitude_run( bool $dry = false ): array {
	$api    = function_exists( 'insightweb_key' ) ? insightweb_key( INSIGHTWEB_AMPLITUDE_KEY ) : '';
	$secret = function_exists( 'insightweb_key' ) ? insightweb_key( INSIGHTWEB_AMPLITUDE_SECRET_KEY ) : '';
	if ( $dry ) {
		return array(
			'dry_run'    => true,
			'rows'       => 0,
			'configured' => '' !== $api && '' !== $secret,
			'events'     => defined( 'INSIGHTWEB_AMPLITUDE_EVENTS' ) ? INSIGHTWEB_AMPLITUDE_EVENTS : array(),
		);
	}
	if ( '' === $api || '' === $secret || ! function_exists( 'insightweb_si_obs_put' ) ) {
		return array( 'rows' => 0, 'skipped' => 'missing_keys' );
	}
	$day   = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
	$saved = 0;
	foreach ( INSIGHTWEB_AMPLITUDE_EVENTS as $ev ) {
		$count = insightweb_amplitude_fetch_event( $ev, $day );
		if ( is_wp_error( $count ) ) {
			return array( 'rows' => $saved, 'error' => $count->get_error_message() );
		}
		$metric = 'ev_' . sanitize_key( str_replace( ' ', '_', strtolower( $ev ) ) );
		if ( insightweb_si_obs_put( 0, '', 'amplitude', $metric, 'day', $day, array( 'value' => (float) $count ) ) ) {
			++$saved;
		}
	}
	return array( 'rows' => $saved, 'day' => $day );
}
add_action( INSIGHTWEB_AMPLITUDE_CRON, 'insightweb_amplitude_run' );

add_action(
	'init',
	function () {
		$has_secret = '' !== ( function_exists( 'insightweb_key' ) ? insightweb_key( INSIGHTWEB_AMPLITUDE_SECRET_KEY ) : '' );
		if ( $has_secret && ! wp_next_scheduled( INSIGHTWEB_AMPLITUDE_CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', INSIGHTWEB_AMPLITUDE_CRON );
		} elseif ( ! $has_secret && wp_next_scheduled( INSIGHTWEB_AMPLITUDE_CRON ) && function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( INSIGHTWEB_AMPLITUDE_CRON );
		}
	}
);

/**
 * Sum stored Amplitude event totals over the last $days days.
 *
 * @param int $days Window size in days.
 * @return array<string, int>
 */
function insightweb_amplitude_event_totals( int $days = 28 ): array {
	global $wpdb;
	if ( ! function_exists( 'insightweb_si_table' ) ) {
		return array();
	}
	$since = gmdate( 'Y-m-d', time() - ( max( 1, $days ) * DAY_IN_SECONDS ) );
	$tbl   = insightweb_si_table( 'obs' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT metric, SUM(value) AS total FROM %i WHERE src = 'amplitude' AND period = 'day' AND d >= %s GROUP BY metric", $tbl, $since ), ARRAY_A );
	$out  = array();
	foreach ( $rows as $r ) {
		$out[ (string) $r['metric'] ] = (int) round( (float) $r['total'] );
	}
	return $out;
}

/** The key's row in Settings → Connections → Other keys. */
add_filter(
	'insightweb_keys',
	function ( $list ) {
		$list   = is_array( $list ) ? $list : array();
		$list[] = array(
			'id'      => INSIGHTWEB_AMPLITUDE_KEY,
			'label'   => __( 'Amplitude project API key (website analytics)', 'insightweb' ),
			'help'    => __( 'Amplitude → Settings → Projects → your project → API key. It runs only after a consent tool allows analytics. A check looks at the shape of the key only.', 'insightweb' ),
			'test'    => 'insightweb_amplitude_key_test',
			'used_by' => 'amplitude',
			'extra'   => 'insightweb_amplitude_row_html',
		);
		$list[] = array(
			'id'      => INSIGHTWEB_AMPLITUDE_SECRET_KEY,
			'label'   => __( 'Amplitude Secret Key (optional, read-back)', 'insightweb' ),
			'help'    => __( 'Amplitude → Settings → Projects → Secret key. Enables daily event count read-back into InsightWeb.', 'insightweb' ),
			'test'    => 'insightweb_amplitude_secret_test',
			'used_by' => 'amplitude',
		);
		return $list;
	}
);
