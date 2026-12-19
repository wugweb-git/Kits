<?php
/**
 * MailWeb tests that need no WordPress (owner rule: no local WordPress or MySQL), for the new screens:
 *
 * 1. Save only what changed (includes/settings/settings-save.php): an unchanged Save writes nothing, whether the option
 *    is absent (defaults shown) or stored; a changed field is written, cleaned the way today's forms clean it.
 * 2. Each clean-up keeps today's rules: the limit's clamps, the alias lines, "Send from it", profiles, the FluentCRM
 *    feed (no mailbox ticked is [ '-' ]) and the SMTP port.
 * 3. The Dashboard tiles (includes/cron/dashboard-counts.php): every tile has its fields, a pause shows as "Not working",
 *    the forms tile is hidden without a forms source, and the day's log row has the compared numbers.
 *
 * Usage: php plugins/mailweb/tests/run.php
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! function_exists( 'mailweb_tests_code_files' ) ) {
	/** Every PHP file under includes/ and admin/ (the handbook layout has subfolders). */
	function mailweb_tests_code_files( string $root ): array {
		$out = array();
		foreach ( array( 'includes', 'admin' ) as $dir ) {
			if ( ! is_dir( $root . '/' . $dir ) ) {
				continue;
			}
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
				if ( 'php' === $f->getExtension() ) {
					$out[] = $f->getPathname();
				}
			}
		}
		sort( $out );
		return $out;
	}
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.GlobalVariablesOverride, WordPress.DateTime.RestrictedFunctions, Squiz.Commenting.FunctionComment.MissingParamTag, Universal.Files.SeparateFunctionsFromOO -- a command-line test runner with WordPress stubs.

define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['mw_options'] = array();
$GLOBALS['mw_writes']  = 0;

/** Stub: options in memory; the fallback when absent, as WordPress. */
function get_option( $name, $fallback = false ) {
	return array_key_exists( $name, $GLOBALS['mw_options'] ) ? $GLOBALS['mw_options'][ $name ] : $fallback;
}

/** Stub: counts writes. */
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	++$GLOBALS['mw_writes'];
	$GLOBALS['mw_options'][ $name ] = $value;
	return true;
}

/** Stub: hooks are not run here. */
function add_action() {}

/** Stub: no translation. */
function __( $s ) {
	return $s;
}

/** Stub: singular or plural. */
function _n( $one, $many, $n ) {
	return 1 === (int) $n ? $one : $many;
}

/** Stub: plain thousands. */
function number_format_i18n( $n ) {
	return number_format( (float) $n );
}

/** Stub: UTC dates. */
function wp_date( $format, $t = null ) {
	return gmdate( $format, null === $t ? time() : (int) $t );
}

/** WordPress's absint. */
function absint( $n ) {
	return abs( (int) $n );
}

/** WordPress's sanitize_key. */
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

/** Close to WordPress's sanitize_text_field: tags out, whitespace folded. */
function sanitize_text_field( $str ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $str ) ) );
}

/** Close to WordPress's sanitize_textarea_field: tags out, line breaks kept. */
function sanitize_textarea_field( $str ) {
	return trim( strip_tags( (string) $str ) );
}

/** WordPress core's is_email() checks, without filters (as tools/ci/mailweb_addresses_test.php). */
function is_email( $email ) {
	if ( strlen( $email ) < 6 || false === strpos( $email, '@', 1 ) ) {
		return false;
	}
	list( $local, $domain ) = explode( '@', $email, 2 );
	if ( ! preg_match( '/^[a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~\.-]+$/', $local ) || ! preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $domain ) ) {
		return false;
	}
	return $email;
}

/** Close to sanitize_email: an address or ''. */
function sanitize_email( $email ) {
	$email = strtolower( trim( (string) $email ) );
	return is_email( $email ) ? $email : '';
}

/** Close to wp_kses_post: scripts out. */
function wp_kses_post( $html ) {
	return preg_replace( '@<script[^>]*>.*?</script>@si', '', (string) $html );
}

require dirname( __DIR__ ) . '/includes/settings/settings-save.php';
require dirname( __DIR__ ) . '/includes/cron/dashboard-counts.php';

$fails = 0;
/** Report one check. */
function check( $label, $ok ) {
	global $fails;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fails += $ok ? 0 : 1;
}

/** Reset the stored options. */
function reset_options( array $o = array() ) {
	$GLOBALS['mw_options'] = $o;
	$GLOBALS['mw_writes']  = 0;
}

// 1. The daily limit.
reset_options();
check(
	'limit: unchanged Save with the option absent writes nothing',
	! mailweb_save_changed(
		'mailweb_cap',
		mailweb_cap_current(),
		array(
			'budget'  => 90,
			'reserve' => 10,
		),
		'mailweb_cap_clean'
	) && 0 === $GLOBALS['mw_writes'] && ! array_key_exists(
		'mailweb_cap',
		$GLOBALS['mw_options']
	)
);
check( 'limit: an empty Save writes nothing', ! mailweb_save_changed( 'mailweb_cap', mailweb_cap_current(), array(), 'mailweb_cap_clean' ) );
reset_options(
	array(
		'mailweb_cap' => array(
			'budget'  => 90,
			'reserve' => 10,
		),
	)
);
check(
	'limit: unchanged Save of stored values writes nothing',
	! mailweb_save_changed(
		'mailweb_cap',
		mailweb_cap_current(),
		array(
			'budget'  => '90',
			'reserve' => '10',
		),
		'mailweb_cap_clean'
	) && 0 === $GLOBALS['mw_writes']
);
check(
	'limit: a changed budget is written, reserve kept',
	mailweb_save_changed( 'mailweb_cap', mailweb_cap_current(), array( 'budget' => 80 ), 'mailweb_cap_clean' ) && array(
		'budget'  => 80,
		'reserve' => 10,
	) === get_option( 'mailweb_cap' )
);
check(
	'limit: budget clamped 1–10,000 and reserve a whole number, as today',
	array(
		'budget'  => 10000,
		'reserve' => 3,
	) === mailweb_cap_clean(
		array(
			'budget'  => 99999,
			'reserve' => -3,
		)
	) && 1 === mailweb_cap_clean( array( 'budget' => 0 ) )['budget']
);
check( 'limit: fields not in the form are ignored', ! mailweb_save_changed( 'mailweb_cap', mailweb_cap_current(), array( 'other' => 5 ), 'mailweb_cap_clean' ) );

// 2. Aliases and mailboxes.
$map = array(
	'hello@example.in'   => 'support@example.in',
	'contact@example.in' => 'support@example.in',
);
check( 'aliases: lines and map round trip', mailweb_aliases_clean( mailweb_aliases_text( $map ) ) === $map );
check( 'aliases: bad lines left out, case folded', array( 'a@example.in' => 'b@example.in' ) === mailweb_aliases_clean( "A@Example.in = B@example.in\nnot an alias\nx@y = z@example.in" ) );
reset_options( array( 'mailweb_aliases' => $map ) );
$cur = array( 'v' => mailweb_aliases_text( $map ) );
check( 'aliases: unchanged Save writes nothing', ! mailweb_save_changed( 'mailweb_aliases', $cur, $cur, fn( $v ) => mailweb_aliases_clean( (string) $v['v'] ) ) );
check(
	'mailboxes: every mailbox stored, ticked or not',
	array(
		'support'      => array( 'send' => true ),
		'partnerships' => array( 'send' => false ),
	) === mailweb_mailboxes_clean( array( 'support' => 1 ), array( 'support', 'partnerships' ) )
);
reset_options();
$now = array(
	'support'      => true,
	'partnerships' => false,
);
$cl  = fn( $v ) => mailweb_mailboxes_clean( $v, array( 'support', 'partnerships' ) );
check( 'mailboxes: unchanged Save with the option absent writes nothing', ! mailweb_save_changed( 'mailweb_mailboxes', $now, $now, $cl ) && 0 === $GLOBALS['mw_writes'] );
check( 'mailboxes: unknown mailbox keys are ignored', ! mailweb_save_changed( 'mailweb_mailboxes', $now, array( 'other' => true ), $cl ) );
check( 'mailboxes: a ticked box is written', mailweb_save_changed( 'mailweb_mailboxes', $now, array( 'partnerships' => true ), $cl ) && true === get_option( 'mailweb_mailboxes' )['partnerships']['send'] );

// 3. Profiles, FluentCRM, SMTP.
$p = mailweb_profile_clean(
	array(
		'name'      => ' Support <b>team</b> ',
		'signature' => 'Hi<script>x()</script> <b>there</b>',
		'picture'   => '12',
	)
);
check(
	'profile: cleaned as today',
	array(
		'name'      => 'Support team',
		'signature' => 'Hi <b>there</b>',
		'picture'   => 12,
	) === $p
);
check( 'profile: clean is stable (an unchanged Save compares equal)', mailweb_profile_clean( $p ) === $p );
check( 'fluentcrm: no mailbox ticked is kept as [ "-" ]', array( '-' ) === mailweb_crm_clean( array( 'boxes' => array() ), array( 'support' ) )['boxes'] );
check( 'fluentcrm: only known mailboxes', array( 'support' ) === mailweb_crm_clean( array( 'boxes' => array( 'support', 'evil' ) ), array( 'support' ) )['boxes'] );
reset_options();
$crm = array(
	'on'    => true,
	'tag'   => 'Emailed us',
	'boxes' => array( 'support' ),
);
$cc  = fn( $v ) => mailweb_crm_clean( $v, array( 'support' ) );
check( 'fluentcrm: unchanged Save with the option absent writes nothing', ! mailweb_save_changed( 'mailweb_crm', $crm, $crm, $cc ) && 0 === $GLOBALS['mw_writes'] );
check( 'fluentcrm: switching off is written', mailweb_save_changed( 'mailweb_crm', $crm, array( 'on' => false ), $cc ) && false === get_option( 'mailweb_crm' )['on'] );
$smtp = array(
	'user' => 'noreply@example.in',
	'name' => 'Example Site',
	'host' => 'smtp.hostinger.com',
	'port' => 465,
);
check( 'smtp: unchanged fields compare equal (port as number or text)', mailweb_smtp_clean( $smtp ) === mailweb_smtp_clean( array_merge( $smtp, array( 'port' => '465' ) ) ) );
check( 'smtp: no port is stored as empty, as today', '' === mailweb_smtp_clean( array( 'port' => '0' ) )['port'] );
check( 'smtp: the password is never part of the cleaned fields', ! array_key_exists( 'pass', mailweb_smtp_clean( $smtp + array( 'pass' => 'secret' ) ) ) );

// 4. Dashboard tiles and the day's log row.
$live  = array(
	'paused'    => false,
	'lastError' => array(),
	'smtp'      => array(
		'user' => 'noreply@example.in',
		'host' => 'smtp.hostinger.com',
		'port' => '465',
		'pass' => 'set',
	),
	'replies'   => 2,
	'perHour'   => 30,
	'budget'    => 90,
	'urls'      => array(
		'inbox' => 'i',
		'forms' => 'f',
	),
);
$c     = array(
	'at'     => time(),
	'boxes'  => array(
		'support' => array(
			'address' => 'support@example.in',
			'aliases' => array(),
			'ok'      => true,
			'unread'  => 3,
			'stale'   => false,
			'staleAt' => 0,
			'newest'  => array(),
		),
	),
	'forms'  => null,
	'sent24' => 12,
	'room1'  => 78,
	'room3'  => 68,
	'queued' => array( 0, 1, 0, 4 ),
	'failed' => 1,
	'held'   => 2,
	'perDay' => array( gmdate( 'Y-m-d' ) => 5 ),
);
$tiles = mailweb_dashboard_tiles( $c, $live );
$keys  = array_column( $tiles, 'key' );
check( 'tiles: the seven tiles of the plan, in order', array( 'unread', 'forms', 'sent24', 'waiting', 'failed', 'sending', 'replies' ) === $keys );
$ok = true;
foreach ( $tiles as $t ) {
	$ok = $ok && isset( $t['label'], $t['value'], $t['sub'], $t['tone'] ) && array_key_exists( 'href', $t );
}
check( 'tiles: each has label, value, sub, href and tone', $ok );
$by = array_column( $tiles, null, 'key' );
check( 'tiles: unread is the sum of the mailboxes', '3' === $by['unread']['value'] && 'support@ 3' === $by['unread']['sub'] );
check( 'tiles: sent in 24 hours shows the limit', '12 of 90' === $by['sent24']['value'] );
check( 'tiles: waiting adds the priorities', 5 === $by['waiting']['raw'] );
check( 'tiles: held emails need attention', 3 === $by['failed']['raw'] && 'warn' === $by['failed']['tone'] );
check( 'tiles: no forms source hides the forms tile', true === $by['forms']['hide'] );
check( 'tiles: running, through the SMTP mailbox', 'Running' === $by['sending']['value'] && '' === $by['sending']['tone'] );
$live['paused'] = array(
	'at'    => time(),
	'error' => 'SMTP Error: Could not authenticate.',
);
check( 'tiles: a pause shows as not working', 'error' === array_column( mailweb_dashboard_tiles( $c, $live ), null, 'key' )['sending']['tone'] );
$c['boxes']['support']['ok'] = false;
check( 'tiles: a mailbox not reachable needs attention', 'warn' === array_column( mailweb_dashboard_tiles( $c, $live ), null, 'key' )['unread']['tone'] );
check( 'tiles: while the first count runs, every tile still has its fields', 7 === count( mailweb_dashboard_tiles( array(), $live ) ) && false === mailweb_dashboard_tiles( array(), $live )[1]['hide'] );
$n = mailweb_dashboard_numbers( $c );
check(
	'log row: the compared numbers',
	array(
		'unread'  => 3,
		'sent24'  => 12,
		'waiting' => 5,
		'failed'  => 3,
		'sent'    => 5,
	) === $n
);

// Writes from a settings file (Kits import and undo) are cleaned like the screens' fields.
if ( ! function_exists( 'mailweb_all_boxes' ) ) {
	/** Two mailboxes. */
	function mailweb_all_boxes() {
		return array(
			'support'      => 'support@example.com',
			'partnerships' => 'partnerships@example.com',
		);
	}
}
$clean = array(
	'budget'  => 80,
	'reserve' => 10,
);
check(
	'import: the limit is made whole numbers',
	array(
		'budget'  => 5,
		'reserve' => 0,
	) === mailweb_option_clean(
		array(
			'budget'  => -5,
			'reserve' => 'x',
		),
		'mailweb_cap'
	)
);
check( 'import: a clean limit is kept', mailweb_option_clean( $clean, 'mailweb_cap' ) === $clean );
check( 'import: a signature loses its script', 'Hi' === mailweb_option_clean( array( 'support@example.com' => array( 'signature' => 'Hi<script>x</script>' ) ), 'mailweb_profiles' )['support@example.com']['signature'] );
check(
	'import: unknown mailboxes are dropped, absent ones stay unset',
	array( 'support' => array( 'send' => false ) ) === mailweb_option_clean(
		array(
			'support' => array( 'send' => 0 ),
			'other'   => array( 'send' => 1 ),
		),
		'mailweb_mailboxes'
	)
);
check(
	'import: an empty feed list still means every mailbox',
	array() === mailweb_option_clean(
		array(
			'on'    => 1,
			'boxes' => array(),
		),
		'mailweb_crm'
	)['boxes']
);
check( 'import: feed boxes of another site mean none', array( '-' ) === mailweb_option_clean( array( 'boxes' => array( 'elsewhere' ) ), 'mailweb_crm' )['boxes'] );
check(
	'import: aliases keep address pairs only',
	array( 'hello@example.com' => 'support@example.com' ) === mailweb_option_clean(
		array(
			'hello@example.com' => 'support@example.com',
			'bad'               => 'x',
		),
		'mailweb_aliases'
	)
);

// Backup before uninstall deletes (includes/core/uninstall-backup.php): the lines, the 500-row batches, the folder guard.
require_once dirname( __DIR__ ) . '/includes/core/uninstall-backup.php';
$ub_t = static function ( bool $ok, string $what ): void {
	check( $what, $ok );
};
$ub_h = json_decode( mailweb_backup_header( 'mailweb', '1.2.3', 'https://example.org/', 1763000000, array( 'a_opt', 'b_opt' ), array( 'wp_x' ) ), true );
$ub_t( 'header' === $ub_h['type'] && 'mailweb' === $ub_h['plugin'] && '1.2.3' === $ub_h['version'] && 'https://example.org/' === $ub_h['site'], 'backup: header names the plugin, version and site' );
$ub_t( '2025-11-13T02:13:20Z' === $ub_h['time'] && array( 'a_opt', 'b_opt' ) === $ub_h['options'] && array( 'wp_x' ) === $ub_h['tables'], 'backup: header has the time, the options and the tables' );
$ub_l = mailweb_backup_option_line( 'a_opt', 'a:1:{s:1:"k";s:3:"é/";}', 'yes' );
$ub_o = json_decode( $ub_l, true );
$ub_t( "\n" === substr( $ub_l, -1 ) && 1 === substr_count( $ub_l, "\n" ), 'backup: one line per option' );
$ub_t( 'option' === $ub_o['type'] && 'a:1:{s:1:"k";s:3:"é/";}' === $ub_o['value'] && 'yes' === $ub_o['autoload'] && ! isset( $ub_o['b64'] ), 'backup: option value kept exactly as stored' );
$ub_o = json_decode( mailweb_backup_option_line( 'bin', "\xff\x00\xfe", 'no' ), true );
$ub_t( array( 'value' ) === $ub_o['b64'] && "\xff\x00\xfe" === base64_decode( $ub_o['value'] ), 'backup: a value that is not UTF-8 is kept base64-encoded' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the test reads the value back
$ub_r = json_decode( mailweb_backup_row_line( 'wp_x', array( 'id' => '7', 'note' => null, 'blob' => "\x80" ) ), true );
$ub_t( 'row' === $ub_r['type'] && 'wp_x' === $ub_r['table'] && '7' === $ub_r['row']['id'] && null === $ub_r['row']['note'] && array( 'blob' ) === $ub_r['b64'], 'backup: row line keeps every column, null and binary' );
$ub_t( '{}' === substr( trim( mailweb_backup_row_line( 'wp_x', array() ) ), -3, 2 ), 'backup: an empty row is an object' );
$ub_t( 500 === MAILWEB_BACKUP_BATCH, 'backup: tables are read 500 rows at a time' );
$ub_calls = array();
$ub_seen  = 0;
$ub_fetch = static function ( int $offset, int $limit ) use ( &$ub_calls ) {
	$ub_calls[] = array( $offset, $limit );
	return array_fill( 0, max( 0, min( $limit, 1203 - $offset ) ), array( 'id' => '1' ) );
};
$ub_n     = mailweb_backup_rows(
	$ub_fetch,
	static function ( array $row ) use ( &$ub_seen ): bool {
		++$ub_seen;
		return true;
	}
);
$ub_t( 1203 === $ub_n && 1203 === $ub_seen && array( array( 0, 500 ), array( 500, 500 ), array( 1000, 500 ) ) === $ub_calls, 'backup: 1203 rows in batches of 500' );
$ub_calls = array();
$ub_n     = mailweb_backup_rows( static fn( int $o, int $l ) => $o < 1000 ? array_fill( 0, $l, array() ) : array(), static fn( array $r ): bool => true );
$ub_t( 1000 === $ub_n, 'backup: an exact multiple of 500 ends on the empty batch' );
$ub_t( false === mailweb_backup_rows( static fn( int $o, int $l ) => null, static fn( array $r ): bool => true ), 'backup: a read error stops the backup' );
$ub_w = 0;
$ub_n = mailweb_backup_rows(
	static fn( int $o, int $l ) => array_fill( 0, $l, array() ),
	static function ( array $r ) use ( &$ub_w ): bool {
		return ++$ub_w < 3;
	}
);
$ub_t( false === $ub_n && 3 === $ub_w, 'backup: a write error stops the backup at once' );
$ub_t( 1 === preg_match( '/^mailweb-uninstall-\d{8}-\d{6}\.jsonl\.gz$/', mailweb_backup_name( 'mailweb', 1763000000 ) ) && 'mailweb-uninstall-20251113-021320.jsonl.gz' === mailweb_backup_name( 'mailweb', 1763000000 ), 'backup: file name' );
$ub_dir = sys_get_temp_dir() . '/mailweb-ub-' . getmypid();
@mkdir( $ub_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- a temporary folder for the test
file_put_contents( $ub_dir . '/index.php', 'kept' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own file
$ub_t( mailweb_backup_protect( $ub_dir ) && false !== strpos( (string) file_get_contents( $ub_dir . '/.htaccess' ), 'Require all denied' ) && 'kept' === file_get_contents( $ub_dir . '/index.php' ), 'backup: folder guarded by .htaccess and index.php, an existing file kept' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own files
$ub_gz = gzopen( $ub_dir . '/t.jsonl.gz', 'wb6' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own file
gzwrite( $ub_gz, mailweb_backup_header( 'mailweb', '1', 's', 0, array( 'a' ), array() ) . mailweb_backup_option_line( 'a', 'v', 'yes' ) );
gzclose( $ub_gz );
$ub_lines = gzfile( $ub_dir . '/t.jsonl.gz' );
$ub_t( 2 === count( $ub_lines ) && 'header' === json_decode( $ub_lines[0], true )['type'] && 'v' === json_decode( $ub_lines[1], true )['value'], 'backup: gzip JSON lines read back' );
foreach ( array( 'index.php', '.htaccess', 't.jsonl.gz' ) as $ub_f ) {
	unlink( $ub_dir . '/' . $ub_f ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own files
}
rmdir( $ub_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own folder
$ub_dir = sys_get_temp_dir() . '/mailweb-ub-ro-' . getmypid();
@mkdir( $ub_dir, 0555 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- a read-only folder for the test
$ub_t( 0 === getmyuid() || ! @mailweb_backup_protect( $ub_dir ), 'backup: a folder that cannot be written is refused' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the warning is the expected failure
rmdir( $ub_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the test's own folder

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value = null ) { // phpcs:ignore -- stub: no filters run here
		unset( $hook );
		return $value;
	}
}
require_once dirname( __DIR__ ) . '/includes/core/mail-presets.php';
require_once dirname( __DIR__ ) . '/includes/modules/dns/dns-status.php';
$ub_t( 'valid' === mailweb_spf_status( array( 'google-site-verification=x', 'v=spf1 include:_spf.mail.hostinger.com ~all' ) )['status'], 'spf: the Hostinger include is valid, other TXT records ignored' );
$ub_t( 'pending' === mailweb_spf_status( array( 'google-site-verification=x' ) )['status'] && 'pending' === mailweb_spf_status( array() )['status'], 'spf: no SPF record is pending' );
$ub_t( 'mismatch' === mailweb_spf_status( array( 'v=spf1 include:_spf.google.com ~all' ) )['status'], 'spf: a record without Hostinger is a mismatch' );
$ub_t( 'valid' === mailweb_spf_status( array( 'v=spf1 include:_spf.example.net ~all' ), '_spf.example.net', 'Example' )['status'] && 'mismatch' === mailweb_spf_status( array( 'v=spf1 include:_spf.mail.hostinger.com ~all' ), '_spf.example.net', 'Example' )['status'], 'spf: the include to look for comes from the provider, not a fixed name' );
$ub_t( 'multiple' === mailweb_spf_status( array( 'v=spf1 a ~all', 'v=spf1 include:_spf.mail.hostinger.com ~all' ) )['status'], 'spf: two SPF records are reported, not accepted' );
$ub_t( 'valid' === mailweb_spf_status( array( '  V=SPF1 include:_SPF.MAIL.HOSTINGER.COM -all' ) )['status'], 'spf: case and leading space do not matter' );

require_once dirname( __DIR__ ) . '/includes/modules/mailboxes/tenant-profiles.php';
$p_alerts = mailweb_normalize_sender_profile( 'Alerts', array( 'from_email' => 'alerts@tenant.com', 'from_name' => 'Tenant Alerts', 'daily_limit' => 500 ) );
$ub_t( 'alerts' === $p_alerts['slug'] && 'alerts@tenant.com' === $p_alerts['from_email'] && 500 === $p_alerts['daily_limit'], 'tenant profile: normalized slug, email, limit' );
$applied = mailweb_apply_sender_profile_to_args( array( 'headers' => array( 'X-Mailweb-Profile: alerts', 'From: old@example.com' ) ), $p_alerts );
$ub_t( in_array( 'From: Tenant Alerts <alerts@tenant.com>', $applied['headers'], true ) && ! in_array( 'X-Mailweb-Profile: alerts', $applied['headers'], true ), 'tenant profile: From header replaced and routing header stripped' );
$ub_t( 300 === mailweb_retry_backoff_seconds( 0 ) && 900 === mailweb_retry_backoff_seconds( 1 ) && 3600 === mailweb_retry_backoff_seconds( 2 ), 'retry backoff: 5m, 15m, 60m progression' );

// 3.4.1: no site's name in visible text; the inbox words follow the real provider and the real list.
$src = static fn( string $f ): string => (string) file_get_contents( dirname( __DIR__ ) . '/' . $f );
$aw_literals = 0;
foreach ( array( 'includes/integrations/fluentcrm.php' ) as $f ) {
	foreach ( explode( "\n", $src( $f ) ) as $line ) {
		$code = trim( $line );
		if ( '' === $code || 0 === strpos( $code, '*' ) || 0 === strpos( $code, '/*' ) || 0 === strpos( $code, '//' ) ) {
			continue;
		}
		$aw_literals += preg_match( "/'[^']*Animal Writes[^']*'/", $code );
	}
}
$ub_t( 0 === $aw_literals, 'fluentcrm.php: no "Animal Writes" string literal (Reply-To, smart code, setup names use the site name)' );
$ub_t( false !== strpos( $src( 'includes/integrations/fluentcrm.php' ), 'function mailweb_fcrm_site_name' ), 'fluentcrm.php: the sender name comes from the site name' );
$ub_t( false !== strpos( $src( 'includes/integrations/providers.php' ), 'function mailweb_provider_name' ), 'providers: mailweb_provider_name exists' );

if ( ! function_exists( 'esc_html' ) ) {
	/** Stand-in. */
	function esc_html( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES );
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	/** Stand-in. */
	function esc_html__( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES );
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	/** Stand-in. */
	function esc_attr( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	/** Stand-in. */
	function esc_url( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES );
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	/** Stand-in. */
	function wp_date( $f, $t = null ) {
		return gmdate( $f, null === $t ? time() : (int) $t );
	}
}
require_once dirname( __DIR__ ) . '/includes/core/icons.php'; // the cards carry icons now
require_once dirname( __DIR__ ) . '/admin/widgets/mail-cards.php';

// 4. The Dashboard widget cards (admin/widgets/mail-cards.php): standalone, from stored figures, no mail-server call.
$fold = mailweb_folder_counts(
	array(
		array( 'path' => 'INBOX', 'unreadCount' => 4, 'messageCount' => 90 ),
		array( 'path' => 'INBOX.Trash', 'unreadCount' => 0, 'messageCount' => 12 ),
		array( 'path' => 'INBOX.Junk', 'unreadCount' => 2, 'messageCount' => 7 ),
		array( 'path' => 'INBOX.Sent', 'messageCount' => 30 ),
	)
);
check( 'cards: Inbox unread, Trash and Spam totals come from the folder list', array( 'unread' => 4, 'trash' => 12, 'spam' => 7 ) === $fold );
$fold = mailweb_folder_counts( array( array( 'path' => 'Deleted', 'specialUse' => '\\Trash', 'messageCount' => 3 ), array( 'path' => 'INBOX', 'unreadCount' => 1 ) ) );
check( 'cards: a folder is found by its role too; a missing Spam folder is null, not 0', 3 === $fold['trash'] && null === $fold['spam'] && 1 === $fold['unread'] );
$A  = array( 'address' => 'a@example.org', 'ok' => true, 'unread' => 1200, 'trash' => 5, 'spam' => 1 );
$B  = array( 'address' => 'b@example.org', 'ok' => true, 'unread' => 34, 'trash' => 7, 'spam' => 0 );
$cards = mailweb_dash_total_cards( array( 'a' => $A, 'b' => $B ) );
$ub_t( array( 'Mailboxes', 'Unread', 'Trash', 'Spam', 'Status' ) === array_column( $cards, 'label' ), 'cards: Mailboxes, Unread, Trash, Spam, Status in that order' );
$ub_t( array( '2', '1,234', '12', '1', 'OK' ) === array_column( $cards, 'value' ) && empty( $cards[4]['tone'] ) && empty( $cards[1]['sub'] ), 'cards: totals over all mailboxes, all answering is OK' );
$cards = mailweb_dash_total_cards( array( 'a' => $A, 'b' => array( 'address' => 'b@example.org', 'ok' => false ) ) );
$ub_t( array( '2', '1,200', '5', '1', '1 not answering' ) === array_column( $cards, 'value' ) && 'error' === $cards[4]['tone'] && 'b@example.org' === $cards[4]['sub'], 'cards: a mailbox without figures adds nothing, status names it' );
$ub_t( str_contains( (string) $cards[1]['sub'], 'Partial' ) && str_contains( (string) $cards[2]['sub'], 'Partial' ) && str_contains( (string) $cards[3]['sub'], 'Partial' ), 'cards: each total with a missing mailbox is marked partial' );
$cards = mailweb_dash_total_cards( array( 'a' => $A, 'b' => array( 'address' => 'b@example.org', 'ok' => true, 'unread' => 3, 'trash' => null, 'spam' => 2, 'stale' => true, 'staleAt' => 1795000000 ) ) );
$ub_t( '1,203' === $cards[1]['value'] && '5' === $cards[2]['value'] && 'Partial: some mailboxes are not counted' === $cards[2]['sub'] && empty( $cards[1]['sub'] ) && '1 not answering' === $cards[4]['value'], 'cards: an unknown count is left out of that total only; old figures still count, status says not answering' );
$cards = mailweb_dash_total_cards( array( 'a' => $A, 'b' => array( 'address' => 'b@example.org', 'ok' => false ), 'c' => array( 'address' => 'c@example.org', 'ok' => true, 'stale' => true, 'unread' => 1, 'trash' => 1, 'spam' => 1 ) ) );
$ub_t( '2 not answering' === $cards[4]['value'] && 'b@example.org' === $cards[4]['sub'], 'cards: status names the worst case (no figures at all before old figures)' );
$cards = mailweb_dash_total_cards( array( 'a' => $A ) );
$ub_t( array( '1', '1,200', '5', '1', 'OK' ) === array_column( $cards, 'value' ), 'cards: one mailbox, the same cards' );
$ub_t( '' === mailweb_dash_box_lines( array( 'a' => $A ) ) && '' === mailweb_dash_box_lines( array() ), 'lines: none for one mailbox or none' );
$lines = mailweb_dash_box_lines( array( 'a' => $A, 'b' => array( 'address' => 'b@example.org', 'ok' => false ) ) );
$ub_t( 2 === substr_count( $lines, '<li>' ) && str_contains( $lines, 'a@example.org' ) && str_contains( $lines, '1,200 unread' ) && str_contains( $lines, '– unread' ) && str_contains( $lines, 'mailweb-dash-dot--bad' ) && str_contains( $lines, 'Not answering' ), 'lines: a line per mailbox with unread and a status dot that also has words' );
$cards = mailweb_dash_total_cards( array() );
$ub_t( '0' === $cards[0]['value'] && array( '–', '–', '–', '–' ) === array_slice( array_column( $cards, 'value' ), 1 ), 'cards: no mailboxes, zero and dashes' );
$cards = mailweb_dash_total_cards( array( 'a' => array( 'address' => 'a@example.org', 'ok' => null ) ) );
$ub_t( 'Checking…' === $cards[4]['value'] && '–' === $cards[1]['value'] && empty( $cards[4]['tone'] ), 'cards: before the first count the status says it is checking' );
$html = mailweb_dash_cards( mailweb_dash_total_cards( array( 'a' => array( 'address' => 'a@example.org', 'ok' => false ) ) ) );
$ub_t( 5 === substr_count( $html, '<li class="mailweb-dash-card' ) && str_contains( $html, 'mailweb-dash-card--error' ) && str_contains( $html, 'mailweb-status--error' ) && str_contains( $html, 'Not working' ) && ! str_contains( $html, 'aw-dash' ) && ! str_contains( $html, 'kits' ), 'cards: own markup and class names, a fault also has an icon and visible words' );
$ub_t( str_contains( mailweb_dash_cards( array( array( 'label' => '<b>x</b>', 'value' => '1' ) ) ), '&lt;b&gt;' ), 'cards: labels are escaped' );
$ub_t( ! preg_match( '/\bkits_[a-z_]+\s*\(/', (string) file_get_contents( dirname( __DIR__ ) . '/admin/widgets/mail-cards.php' ) ), 'cards: no call into Kits Core' );
$ub_t( ! str_contains( mailweb_dash_cards( array( array( 'label' => 'x', 'value' => '12', 'href' => 'https://example.test/' ) ) ), '<a ' ), 'cards: a number is text, never a link' );
$dash_css = (string) file_get_contents( dirname( __DIR__, 3 ) . '/tools/build/vanilla-css/extras/mailweb.admin.css' ); // the card rules moved into the shared layer's extras (tokens), no inline <style> any more
$ub_t( ! function_exists( 'mailweb_dash_css' ) && str_contains( $dash_css, '.mailweb-dash-card ' ) && str_contains( $dash_css, 'tabular-nums' ) && ! str_contains( $dash_css, 'underline' ) && ! preg_match( '/#[0-9a-f]{3,6}\b/i', $dash_css ) && ! preg_match( '/\b\d+px\b/', preg_replace( array( '#/\*.*?\*/#s', '/@media[^{]*/' ), '', $dash_css ) ), 'cards: CSS (the shared layer\'s extras) keeps numbers whole, uses tokens only (no hex, no raw px) and no underline' );

// 3.5.0: nothing site-specific left in the plugin (it lives in sites/<site>/mailweb/).
$named = array();
foreach ( array_merge( mailweb_tests_code_files( dirname( __DIR__ ) ), array( dirname( __DIR__ ) . '/mailweb.php', dirname( __DIR__ ) . '/uninstall.php' ) ) as $f ) {
	if ( preg_match( '/animal\s*writes|animalwrites|\bAW_[A-Z]|\baw_[a-z]|\{\{aw\.|wp aw |X-AW-/i', (string) file_get_contents( $f ), $m ) ) {
		$named[] = basename( $f ) . ': ' . $m[0];
	}
}
$ub_t( array() === $named, 'no Animal Writes name, aw_ name or X-AW header in the plugin PHP' . ( $named ? ' (' . implode( '; ', $named ) . ')' : '' ) );
$ub_t( ! file_exists( dirname( __DIR__ ) . '/includes/website-forms.php' ) && ! file_exists( dirname( __DIR__ ) . '/includes/newsletter.php' ) && ! file_exists( dirname( __DIR__ ) . '/includes/fluentcrm-compat.php' ), 'the Animal Writes files are not in the plugin' );

/* ---------- 3.9.0: the Skills tab registry ---------- */
if ( ! function_exists( 'apply_filters' ) ) {
	/** Stub: no filters run here. */
	function apply_filters( $hook, $value = null ) {
		unset( $hook );
		return $value;
	}
}
require_once dirname( __DIR__ ) . '/admin/pages/skills.php';
$sk     = mailweb_skills();
$sk_ids = array_column( $sk, 'id' );
$sk_ok  = true;
foreach ( $sk as $e ) {
	foreach ( array( 'name', 'what', 'why', 'when', 'reads', 'writes', 'sends', 'code' ) as $f ) {
		$sk_ok = $sk_ok && '' !== $e[ $f ];
	}
	$sk_ok = $sk_ok && isset( mailweb_skills_groups()[ $e['group'] ] );
}
$sk_raw_groups = array_column( mailweb_skills_builtin(), 'group' );
check( 'skills: at least 15 entries, every id unique (' . count( $sk ) . ')', count( $sk ) >= 15 && count( mailweb_skills_builtin() ) === count( $sk ) && count( $sk_ids ) === count( array_unique( $sk_ids ) ) );
check( 'skills: every entry says what, why, when, reads, stores, leaves the site and the code file, in a known group', $sk_ok && array() === array_diff( $sk_raw_groups, array_keys( mailweb_skills_groups() ) ) );
check( 'skills: the list names no tenant or site', 0 === preg_match( '/animal\s*writes|animalwrites|wugweb\.com/i', (string) json_encode( $sk ) ) );
$sk_missing = array();
foreach ( $sk as $e ) {
	foreach ( explode( ',', $e['code'] ) as $c ) {
		$c = trim( $c );
		if ( '' === $c || ! file_exists( dirname( __DIR__ ) . '/' . $c ) ) {
			$sk_missing[] = $c;
		}
	}
}
check( 'skills: every code file named exists (' . implode( ', ', $sk_missing ) . ')', array() === $sk_missing );
check( 'skills: the SKILL.md download is named mailweb', 0 === strpos( mailweb_skills_markdown(), "---\nname: mailweb\n" ) );
reset_options( array( 'mailweb_skills_own' => array( array( 'id' => 'own-x-abc123', 'group' => 'nope', 'name' => 'Own', 'what' => 'W' ), 'bad', array( 'id' => 'smtp', 'name' => 'Dup' ) ) ) );
$sk2 = mailweb_skills();
$own = array_values( array_filter( $sk2, 'mailweb_skill_is_own' ) );
check( 'skills: an own entry is listed, marked as added, an unknown group falls back; a duplicate id and a non-entry are dropped', 1 === count( $own ) && 'report' === $own[0]['group'] && count( $sk ) + 1 === count( $sk2 ) );
reset_options();

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
