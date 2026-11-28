<?php
// No ABSPATH guard: this is a command-line runner that defines ABSPATH itself.
/**
 * Tests that need no WordPress: the Animal Writes site layer for Kits Core 1.4.0 (sites/animalwrites/kits-core/).
 * It loads only with Kits Core 1.4.0 or later; its filters give Kits Core's generic features the values the live site had
 * before they were taken out of the plugin (media groups, error pages and their marker, form references and capability,
 * the first backup choice, the redirect and the Edit screens names); the moved screens still join the Kits frame with their
 * own capability; the drop-ins keep the marker the installed pages carry; and the uninstall extensions are registered.
 *
 * Usage: php sites/animalwrites/kits-core/tests/site-layer-tests.php
 *
 * @package animalwrites-kits-core
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

// phpcs:disable -- a command-line test runner with WordPress stubs.

define( 'ABSPATH', sys_get_temp_dir() . '/aw-site-layer-tests/' );
define( 'KITS_MENU', 'kits' );
define( 'KITS_CORE_DIR', dirname( __DIR__, 4 ) . '/plugins/kits-core/' );

$GLOBALS['t_hooks']   = array();
$GLOBALS['t_options'] = array();
$GLOBALS['t_cron']    = array();

function add_filter( $hook, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['t_hooks'][ $hook ][] = array( $cb, $args );
	return true;
}
function add_action( $hook, $cb, $prio = 10, $args = 1 ) {
	return add_filter( $hook, $cb, $prio, $args );
}
function apply_filters( $hook, $value, ...$rest ) {
	foreach ( $GLOBALS['t_hooks'][ $hook ] ?? array() as $h ) {
		$value = call_user_func_array( $h[0], array_slice( array_merge( array( $value ), $rest ), 0, max( 1, $h[1] ) ) );
	}
	return $value;
}
function get_option( $n, $d = false ) {
	return $GLOBALS['t_options'][ $n ] ?? $d;
}
function wp_next_scheduled( $hook ) {
	return $GLOBALS['t_cron'][ $hook ] ?? false;
}
function plugins_url( $path = '', $plugin = '' ) {
	return 'https://example.test/wp-content/mu-plugins/' . ltrim( $path, '/' );
}
function trailingslashit( $s ) {
	return rtrim( (string) $s, '/\\' ) . '/';
}
function is_singular() {
	return false;
}

$fails = 0;
$n     = 0;
function check( $what, $ok ) {
	global $fails, $n;
	++$n;
	if ( ! $ok ) {
		++$fails;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
}

$site = dirname( __DIR__ ) . '/';

/* ---------- The layer's files ---------- */

$loader = (string) file_get_contents( $site . 'kits-core-site.php' );
preg_match_all( "/^\t\t'([^']+\.php)',$/m", $loader, $m );
check( 'the loader lists the moved files', count( $m[1] ) >= 15 );
foreach ( $m[1] as $f ) {
	check( "loader file exists: $f", is_file( $site . 'includes/' . $f ) );
}
check( 'it waits for Kits Core 1.4.0 (plugins_loaded, version check)', false !== strpos( $loader, "version_compare( KITS_CORE_VERSION, '1.4.0', '<' )" ) && false !== strpos( $loader, "'plugins_loaded', 'animalwrites_kits_core_site_load', 1" ) );
foreach ( array( 'assets/site/dropins/maintenance.php', 'assets/site/dropins/php-error.php', 'assets/site/error/404-wide.webp', 'assets/site/error/404-phone.webp', 'assets/js/sponsored-blocks.js', 'README.md' ) as $f ) {
	check( "file exists: $f", is_file( $site . $f ) );
}
check( 'the plugin no longer ships assets/site', ! is_dir( KITS_CORE_DIR . 'assets/site' ) );

/* ---------- The moved screens still join the Kits frame with their own capability ---------- */

$joined = array(
	'includes/tools/media-reuse.php' => array( 'kits-media-reuse', 'manage_options', 'kits-tools' ),
	'includes/campaign-letters.php'  => array( 'kits-letter-report', 'edit_posts', '' ),
	'includes/taxonomy-rename.php'   => array( 'kits-taxonomy-rename', 'manage_options', 'kits-tools' ),
);
foreach ( $joined as $file => $def ) {
	$src = (string) file_get_contents( $site . $file );
	check( "frame: {$def[0]} joins with its own capability ({$def[1]})", false !== strpos( $src, "'kits_frame_extra_screens'" ) && false !== strpos( $src, "\$screens['{$def[0]}'] = array( '{$def[1]}', '{$def[2]}' )" ) );
	check( "frame: {$def[0]} prints through kits_frame_screen()", false !== strpos( $src, "kits_frame_screen( '{$def[0]}'" ) );
}

/* ---------- The drop-ins keep the marker the installed pages carry ---------- */

foreach ( array( 'php-error.php', 'maintenance.php' ) as $name ) {
	$src = (string) file_get_contents( $site . 'assets/site/dropins/' . $name );
	check( "dropins/$name carries the marker", false !== strpos( $src, 'Animal Writes error page' ) );
	check( "dropins/$name looks for its pictures in the same place as before", false !== strpos( $src, "'/plugins/kits-core/assets/site/dropins/'" ) );
}

/* ---------- Kits Core's generic features, with Animal Writes' values ---------- */

require $site . 'includes/site-uninstall.php';
require $site . 'includes/site-filters.php';
define( 'ANIMALWRITES_KITS_CORE_SITE_DIR', $site );
$carry = null;
foreach ( $GLOBALS['t_hooks']['init'] ?? array() as $h ) { // the carry-over is the layer's only init hook
	$carry = $h[0];
}
require KITS_CORE_DIR . 'includes/media-groups.php';
require KITS_CORE_DIR . 'includes/error-pages.php';

/* The old page slugs of the layer's own screens join Kits Core's legacy map (28 Nov 2026) */
require KITS_CORE_DIR . 'includes/legacy-slugs.php';
$legacy = kits_legacy_page_map();
check( 'legacy slugs: Reuse pictures and Letter report are renamed through the filter', 'kits-media-reuse' === ( $legacy['aw-media-reuse'] ?? '' ) && 'kits-letter-report' === ( $legacy['aw-letter-report'] ?? '' ) && 'kits-media-webp' === ( $legacy['aw-media-webp'] ?? '' ) );
check( 'legacy slugs: the layer keeps the campaign post type on the letter report address', 'http://x.test/wp-admin/edit.php?post_type=aw_campaign&page=kits-letter-report&campaign=7' === kits_legacy_redirect_url( array( 'post_type' => 'aw_campaign', 'page' => 'aw-letter-report', 'campaign' => '7' ), 'http://x.test/wp-admin/edit.php' ) );

check( 'error pages: the folder is this layer\'s', $site . 'assets/site/dropins/' === kits_error_pages_dir() && kits_error_pages_here() );
check( 'error pages: the marker is the live one', 'Animal Writes error page' === kits_error_page_marker() );
foreach ( KITS_ERROR_PAGE_FILES as $name ) {
	check( "the source dropins/$name carries the marker, so it would install", false !== strpos( (string) file_get_contents( kits_error_pages_dir() . $name ), kits_error_page_marker() ) );
}
$pic = apply_filters( 'kits_error_picture_source', array() );
check( 'the 404 pictures are served from this layer', is_file( $pic['dir'] . '404-wide.webp' ) && is_file( $pic['dir'] . '404-phone.webp' ) && 0 === strpos( $pic['url'], 'https://example.test/' ) );

check( 'media groups: a listing\'s photo', 'Listing photo' === kits_media_group_for( 'x', 'x.jpg', 'image/jpeg', 'aw_listing' ) );
check( 'media groups: a Library file beats the PDF rule', 'Library document' === kits_media_group_for( 'x', 'x.pdf', 'application/pdf', 'aw_legal' ) );
check( 'media groups: a press image', 'Press image' === kits_media_group_for( 'x', 'x.jpg', 'image/jpeg', 'aw_press' ) );
check( 'media groups: a campaign photo by title or by file name', 'Campaign photo' === kits_media_group_for( 'Animal Writes campaign photo 3', 'z.jpg', 'image/jpeg', '' ) && 'Campaign photo' === kits_media_group_for( 'z', 'aw1-im-9.jpg', 'image/jpeg', '' ) );
check( 'media groups: the generic rules still decide the rest', 'Stock photo' === kits_media_group_for( 'z', 'photo-3.jpg', 'image/jpeg', '' ) && 'Document' === kits_media_group_for( 'z', 'z.pdf', 'application/pdf', '' ) && 'Guide image' === kits_media_group_for( 'z', 'z.jpg', 'image/jpeg', 'post' ) && 'Other' === kits_media_group_for( 'z', 'z.jpg', 'image/jpeg', '' ) && 'Logo' === kits_media_group_for( 'Site logo', 'z.jpg', 'image/jpeg', 'aw_listing' ) );

$prefix = apply_filters( 'kits_ff_ref_prefixes', array() );
check( 'form references read AW-, AW-V-, AW-C-, AW-R-', array( 'AW-', 'AW-V-', 'AW-C-', 'AW-R-' ) === array_values( $prefix ) );
check( 'private claim files: edit_aw_volunteers', 'edit_aw_volunteers' === apply_filters( 'kits_ff_file_capability', 'manage_options' ) );
check( 'the Overview\'s old address redirects to Kits', 'kits' === apply_filters( 'kits_admin_redirects', array() )['animal-writes'] );
check( 'Edit screens: the site\'s own source name and plugin folders', in_array( 'Animal Writes core', apply_filters( 'kits_edit_screen_own_plugins', array( 'Kits Core' ) ), true ) && in_array( 'aw-sourcing', apply_filters( 'kits_edit_screen_own_folders', array( 'rankweb' ) ), true ) );
check( 'Overview counts the animal-writes pattern category', in_array( 'animal-writes', apply_filters( 'kits_overview_pattern_categories', array( 'kits-lists' ) ), true ) );
check( 'media merge: the groups file is read and the share image keys are added', is_array( apply_filters( 'kits_media_merge_groups', array() ) ) && in_array( 'aw_campaign_share_image', apply_filters( 'kits_media_merge_meta_keys', array() ), true ) );

check( 'backup: no evidence, no first choice', '0' === apply_filters( 'kits_daily_backup_first_choice', '0' ) );
$GLOBALS['t_options']['aw_backup_last'] = array( 'at' => 'x' );
check( 'backup: where it already ran, the first choice is on', '1' === apply_filters( 'kits_daily_backup_first_choice', '0' ) );
$GLOBALS['t_options'] = array();
$GLOBALS['t_cron']['aw_daily_backup'] = 1;
check( 'backup: where a run is booked, the first choice is on', '1' === apply_filters( 'kits_daily_backup_first_choice', '0' ) );

/* ---------- Carry-over (once) ---------- */

function update_option( $n, $v, $autoload = null ) {
	$GLOBALS['t_options'][ $n ] = $v;
	return true;
}
$GLOBALS['t_options'] = array();
$GLOBALS['t_cron']    = array( 'aw_error_count_daily' => 1 );
$carry();
check( 'carry-over: a site that books aw_error_count_daily keeps the five options on', '1' === $GLOBALS['t_options']['kits_tidy_menus'] && '1' === $GLOBALS['t_options']['kits_error_count_daily'] && '1' === $GLOBALS['t_options']['kits_daily_event'] && '1' === $GLOBALS['t_options']['kits_public_gate_routes'] && '1' === $GLOBALS['t_options']['kits_form_raw_capture'] && '1' === $GLOBALS['t_options']['kits_aw_carryover_done'] );
$GLOBALS['t_options'] = array();
$GLOBALS['t_cron']    = array();
$carry();
check( 'carry-over: any other site finds them all off, and it runs once', ! isset( $GLOBALS['t_options']['kits_tidy_menus'] ) && '1' === $GLOBALS['t_options']['kits_aw_carryover_done'] );

/* ---------- Region values: old output == new output (Kits Core 1.5.6 took the India values out of the plugin) ---------- */

defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );
defined( 'MB_IN_BYTES' ) || define( 'MB_IN_BYTES', 1048576 );
if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() {
		return new DateTimeZone( 'UTC' ); // the WordPress default: the layer, not the site setting, gives India time
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $ts = null, $tz = null ) {
		return ( new DateTimeImmutable( '@' . ( $ts ?? time() ) ) )->setTimezone( $tz ?: wp_timezone() )->format( $format );
	}
}
foreach ( array( 'esc_attr', 'esc_html' ) as $kits_fn ) {
	if ( ! function_exists( $kits_fn ) ) {
		eval( "function $kits_fn(\$v) { return htmlspecialchars((string) \$v, ENT_QUOTES); }" );
	}
}
if ( ! function_exists( 'wp_http_validate_url' ) ) {
	function wp_http_validate_url( $u ) {
		return $u;
	}
}
require KITS_CORE_DIR . 'includes/form-kit.php';
require KITS_CORE_DIR . 'includes/primitives.php';
require KITS_CORE_DIR . 'includes/forms.php';
require KITS_CORE_DIR . 'includes/backups.php';
require KITS_CORE_DIR . 'includes/forms/fluentforms.php';

// The code Kits Core carried before (kits_clean_phone in form-kit.php, kits_ff_phone10 and kits_ff_phone_store in forms/fluentforms.php).
function old_clean_phone( $v ) {
	$d = preg_replace( '/\D/', '', (string) $v );
	if ( 12 === strlen( $d ) && 0 === strpos( $d, '91' ) ) {
		$d = substr( $d, 2 );
	} elseif ( 11 === strlen( $d ) && 0 === strpos( $d, '0' ) ) {
		$d = substr( $d, 1 );
	}
	return 10 === strlen( $d ) ? $d : '';
}
function old_ff_phone10( $v ) {
	$d = preg_replace( '/\D+/', '', (string) $v );
	if ( 12 === strlen( $d ) && 0 === strpos( $d, '91' ) ) {
		$d = substr( $d, 2 );
	} elseif ( 11 === strlen( $d ) && '0' === $d[0] ) {
		$d = substr( $d, 1 );
	}
	return preg_match( '/^[1-9]\d{9}$/', $d ) ? $d : '';
}
function old_ff_phone_store( $v ) {
	$d = old_ff_phone10( $v );
	return '' !== $d ? '+91 ' . substr( $d, 0, 5 ) . ' ' . substr( $d, 5 ) : trim( (string) $v );
}
$inputs = array( '9876543210', '98765 43210', '+91 98765 43210', '+91-98765-43210', '919876543210', '09876543210', '0987654321', '0123456789', '1234567890', '123456789', '12345678901', '911234567890', '9112345678', '1962', '', 'abc', '(+91) 98765 43210', '+44 20 7946 0958', '9198765432101', ' 98765 43210 ' );
$same_clean = $same_ff = $same_store = true;
foreach ( $inputs as $in ) {
	$same_clean = $same_clean && old_clean_phone( $in ) === kits_clean_phone( $in );
	$same_ff    = $same_ff && old_ff_phone10( $in ) === kits_ff_phone10( $in );
	$same_store = $same_store && old_ff_phone_store( $in ) === kits_ff_phone_store( $in );
}
check( 'region: the site forms read phones as before (kits_clean_phone, ' . count( $inputs ) . ' inputs)', $same_clean );
check( 'region: Fluent Forms reads phones as before (kits_ff_phone10)', $same_ff );
check( 'region: phones are saved as before ("+91 98765 43210")', $same_store && '+91 98765 43210' === kits_ff_phone_store( '09876543210' ) );
check( 'region: the calling code is +91', '+91' === kits_phone_country_code() );
$js = kits_phone_js_rule( 'form' );
check( 'region: the browser rule carries 91 and ten digits', '91' === $js['code'] && '^\d{10}$' === $js['pattern'] );
check( 'region: the phone message and example are the old ones', 'Enter a 10-digit phone number, like 98765 43210' === kits_field_dict()['phone']['messages']['phone'] && '98765 43210' === kits_field_dict()['whatsapp']['placeholder'] && 'Enter a 10-digit phone number, like 98765 43210' === kits_field_dict()['phone']['attrs']['data-msg-phone'] );
check( 'region: the Fluent Forms messages are the old ones', 'Enter 10 digits.' === kits_phone_settings( 'fluentforms' )['message_mobile'] && 'Enter a 10-digit number, like 9876543210.' === kits_phone_settings( 'fluentforms' )['message_number'] );
$pin = kits_field_dict()['pincode'];
check( 'region: the PIN code field is as before', 'PIN code' === $pin['label'] && '682011' === $pin['placeholder'] && array( 'inputmode' => 'numeric', 'maxlength' => 6, 'autocomplete' => 'postal-code', 'pattern' => '[1-9][0-9]{5}', 'data-pin-lookup' => '1', 'data-msg-pattern' => 'Enter a 6-digit PIN code, like 682011' ) === $pin['attrs'] );
check( 'region: the PIN rule is as before', array() === kits_form_validate( array( 'p' => array( 'pin' ) ), array( 'p' => '682011' ), array() ) && 'Enter a 6-digit PIN code, like 682011' === kits_form_validate( array( 'p' => array( 'pin' ) ), array( 'p' => '082011' ), array() )['p'] && isset( kits_form_validate( array( 'p' => array( 'pin' ) ), array( 'p' => 'SW1A 1AA' ), array() )['p'] ) );
check( 'region: the Area example is as before', 'Edappally' === kits_field_dict()['area']['placeholder'] );
check( 'region: the social host icon comes from the theme when it has one', 'world' === apply_filters( 'kits_social_icon', 'world', 'instagram.com/' ) );
check( 'region: the known phones are the theme\'s when it has them, else none', array() === apply_filters( 'kits_ff_known_phones', array(), 12 ) );

// Dates: today and the backup hour are in India time, whatever the site's own setting says.
$ist = new DateTimeZone( 'Asia/Kolkata' );
check( 'region: the time zone is Asia/Kolkata', 'Asia/Kolkata' === kits_timezone()->getName() );
check( 'region: today is today in Asia/Kolkata', ( new DateTimeImmutable( 'now', $ist ) )->format( 'Y-m-d' ) === kits_timeline_today() );
check( 'region: the backup is next at tomorrow 03:30 Asia/Kolkata (the old strtotime)', strtotime( 'tomorrow 03:30 Asia/Kolkata' ) === kits_daily_backup_next() && '03:30' === kits_daily_backup_time() );
check( 'region: the Backup box says "03:30 (India time)"', 'India time' === kits_daily_backup_zone_label() );
check( 'region: a Unix time becomes its Asia/Kolkata day (kits_datecard)', false !== strpos( kits_datecard( gmmktime( 20, 0, 0, 5, 1, 2026 ) ), '2026-05-02' ) );

/* ---------- Uninstall extensions ---------- */

$opts = apply_filters( 'kits_core_uninstall_options', array() );
check( 'uninstall: the moved features\' options are listed', array( 'aw_category_images', 'aw_thumb_map', 'aw_media_reuse_log', 'kits_form_raw_capture', 'kits_form_raw_days', 'aw_form_raw_db', 'kits_aw_carryover_done' ) === $opts );
check( 'uninstall: the form copy table and the events have hooks', ! empty( $GLOBALS['t_hooks']['kits_core_uninstall_data'] ) && ! empty( $GLOBALS['t_hooks']['kits_core_uninstall'] ) && ! empty( $GLOBALS['t_hooks']['kits_core_deactivated'] ) );

echo "\n" . $n . ' checks, ' . $fails . " failed\n";
exit( $fails ? 1 : 0 );
