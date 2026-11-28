<?php
// No ABSPATH guard: this is a command-line runner.
/**
 * A fresh Kits Core install knows no region: the phone calling code, the phone and postal code rules and words, the time
 * zone ("today" on the timeline, the backup hour) all come from the site (wp_timezone()) or from a filter, never from
 * code. The Animal Writes values live in sites/animalwrites/kits-core/ (its own test proves the old output is unchanged).
 *
 * Usage: php plugins/kits-core/tests/region-neutral-tests.php
 *
 * @package kits-core
 */

// phpcs:disable -- a command-line test runner with WordPress stubs.

require __DIR__ . '/wp-stubs.php';
defined( 'MB_IN_BYTES' ) || define( 'MB_IN_BYTES', 1048576 );

$GLOBALS['t_tz'] = 'America/New_York';
function wp_timezone() {
	return new DateTimeZone( $GLOBALS['t_tz'] );
}
function wp_date( $format, $ts = null, $tz = null ) {
	return ( new DateTimeImmutable( '@' . ( $ts ?? time() ) ) )->setTimezone( $tz ?: wp_timezone() )->format( $format );
}
function wp_http_validate_url( $u ) {
	return $u;
}

$root = dirname( __DIR__ ) . '/';
require $root . 'includes/form-kit.php';
require $root . 'includes/primitives.php';
require $root . 'includes/forms.php';
require $root . 'includes/backups.php';
require $root . 'includes/forms/fluentforms.php';

// Phones: no calling code, 6 to 15 digits, kept as typed.
t( '' === kits_phone_country_code(), 'phone: no calling code by default' );
t( '02079460958' === kits_clean_phone( '020 7946 0958' ) && '' === kits_clean_phone( '12345' ) && '' === kits_clean_phone( 'abc' ), 'phone: 6 to 15 digits, spaces allowed; otherwise empty' );
t( '919876543210' === kits_clean_phone( '+91 98765 43210' ), 'phone: no country is assumed (a leading 91 stays)' );
t( '+44 20 7946 0958' === kits_ff_phone_store( '+44 20 7946 0958' ) && '020 7946 0958' === kits_ff_phone_store( ' 020 7946 0958 ' ), 'phone: saved as typed (trimmed) with no calling code' );
$s = kits_phone_settings();
t( ! preg_match( '/\d{2}-digit|98765|\+91|India/i', $s['message'] . $s['example'] . $s['message_mobile'] . $s['message_number'] ), 'phone: neutral words and no example number' );
$d = kits_field_dict();
t( '' === $d['phone']['placeholder'] && ! isset( $d['phone']['attrs']['data-phone-code'] ) && '^\d{6,15}$' === $d['phone']['attrs']['data-phone-pattern'], 'phone: the field carries the neutral rule for the browser' );
t( array( 'phone' => 'Enter a valid phone number' ) === kits_form_validate( array( 'phone' => array( 'phone' ) ), array( 'phone' => '12' ), array() ), 'phone: the server rule and message' );

// A site can set them.
add_filter( 'kits_phone_country_code', fn() => '44' );
t( '+44' === kits_phone_country_code() && '2079460958' === kits_clean_phone( '+44 2079460958' ) && '2079460958' === kits_clean_phone( '02079460958' ), 'phone: a site sets the calling code (kits_phone_country_code): code and leading 0 dropped' );
t( '+44 2079460958' === kits_ff_phone_store( '020 7946 0958' ), 'phone: saved with the calling code' );
t_reset( true );

// Postal code.
$pc = kits_postal_code_settings();
$pf = $d['pincode'];
t( 'Postal code' === $pc['label'] && 'Postal code' === $pf['label'] && '' === $pf['placeholder'] && ! isset( $pf['attrs']['pattern'] ) && ! isset( $pf['attrs']['data-pin-lookup'] ), 'postal code: neutral label, no pattern, no lookup' );
t( array() === kits_form_validate( array( 'p' => array( 'pin' ) ), array( 'p' => 'SW1A 1AA' ), array() ) && array() === kits_form_validate( array( 'p' => array( 'pin' ) ), array( 'p' => '10001' ), array() ) && 'Enter a valid postal code' === kits_form_validate( array( 'p' => array( 'pin' ) ), array( 'p' => '!!' ), array() )['p'], 'postal code: letters, digits, spaces and hyphens pass' );
t( '' === $d['area']['placeholder'], 'no example place in the Area field' );

// Time zone: the site's own.
t( 'America/New_York' === kits_timezone()->getName(), 'time zone: the site\'s (wp_timezone) by default' );
$today = ( new DateTimeImmutable( 'now', new DateTimeZone( 'America/New_York' ) ) )->format( 'Y-m-d' );
t( $today === kits_timeline_today(), 'time zone: today on the timeline is today on the site' );
$GLOBALS['t_tz'] = 'Pacific/Auckland';
t( ( new DateTimeImmutable( 'now', new DateTimeZone( 'Pacific/Auckland' ) ) )->format( 'Y-m-d' ) === kits_timeline_today(), 'time zone: follows a changed site setting' );
t( false !== strpos( kits_datecard( gmmktime( 20, 0, 0, 5, 1, 2026 ) ), '2026-05-02' ), 'time zone: a Unix time becomes the site\'s day' );
add_filter( 'kits_timezone', fn() => 'Asia/Tokyo' );
t( 'Asia/Tokyo' === kits_timezone()->getName(), 'time zone: a site can name another (kits_timezone)' );
t_reset( true );
$GLOBALS['t_tz'] = 'Europe/London';

// Backup hour: 03:30 on the site's clock, worded without a country.
$at = kits_daily_backup_next();
$lt = ( new DateTimeImmutable( '@' . $at ) )->setTimezone( new DateTimeZone( 'Europe/London' ) );
$tm = ( new DateTimeImmutable( 'tomorrow', new DateTimeZone( 'Europe/London' ) ) )->format( 'Y-m-d' );
t( '03:30' === $lt->format( 'H:i' ) && $tm === $lt->format( 'Y-m-d' ), 'backup: tomorrow at 03:30 on the site\'s clock' );
t( 'Europe/London time' === kits_daily_backup_zone_label(), 'backup: the zone is named from the site, not a country' );
add_filter( 'kits_daily_backup_time', fn() => '01:15' );
t( '01:15' === kits_daily_backup_time() && '01:15' === ( new DateTimeImmutable( '@' . kits_daily_backup_next() ) )->setTimezone( new DateTimeZone( 'Europe/London' ) )->format( 'H:i' ), 'backup: a site can set the hour (kits_daily_backup_time)' );
add_filter( 'kits_daily_backup_time', fn() => 'late' );
t( '03:30' === kits_daily_backup_time(), 'backup: a bad hour falls back to 03:30' );
t_reset( true );

// No Fluent Forms call to a site function, no tenant number in the demo.
$ff = (string) file_get_contents( $root . 'includes/forms/fluentforms.php' );
t( false === strpos( $ff, 'aw_social_icon' ) && false === strpos( $ff, "function_exists( 'aw_listing_phones' )" ), 'Fluent Forms: no call to a theme function (kits_social_icon, kits_ff_known_phones)' );
t( '' === apply_filters( 'kits_social_icon', '', 'instagram.com/' ) && array() === apply_filters( 'kits_ff_known_phones', array(), 5 ), 'Fluent Forms: the filters answer nothing by default' );
t( false === strpos( (string) file_get_contents( $root . 'includes/demo.php' ), '+91' ), 'demo: no tenant phone number' );

t_done();
