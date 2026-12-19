<?php
/**
 * The provider presets: one place for servers, ports and DNS records. Checks that the IMAP and SMTP lists read from it, that a
 * site's filter can change it, and that no provider's DKIM key, SPF value or server name is written anywhere else in the plugin.
 *
 * @package mailweb
 */
// phpcs:disable -- a command-line test with WordPress stand-ins.
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['t_filters'] = array();
function apply_filters( $t, $v ) { return isset( $GLOBALS['t_filters'][ $t ] ) ? $GLOBALS['t_filters'][ $t ]( $v ) : $v; }
function __( $s ) { return $s; }
function get_option( $n, $d = false ) { return $d; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function home_url() { return 'https://example.test'; }
function get_bloginfo() { return 'Site'; }
function mailweb_decrypt( $s ) { return $s; }
$root = dirname( __DIR__ ) . '/';
require_once $root . 'includes/core/mail-presets.php';
$m = file_get_contents( $root . 'includes/integrations/fluentsmtp.php' );
preg_match( '/function mailweb_smtp_presets\(\): array \{.*?\n\}\n/s', $m, $a );
eval( $a[0] );
$m = file_get_contents( $root . 'includes/integrations/imap/imap-settings.php' );
preg_match( '/function mailweb_imap_presets\(\): array \{.*?\n\}\n/s', $m, $a );
eval( $a[0] );
$m = file_get_contents( $root . 'includes/modules/sending/smtp.php' );
foreach ( array( 'mailweb_dns_preset', 'mailweb_server_protocols', 'mailweb_dns_records' ) as $fn ) {
	preg_match( '/function ' . $fn . '\(.*?\n\}\n/s', $m, $a );
	eval( $a[0] );
}
$fails = 0;
function t( $ok, $label ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n"; $fails += $ok ? 0 : 1; }

t( 'smtp.hostinger.com' === mailweb_smtp_presets()['hostinger']['host'] && 465 === mailweb_smtp_presets()['hostinger']['port'] && 'ssl' === mailweb_smtp_presets()['hostinger']['encryption'], 'smtp presets come from the registry' );
t( 'imap.hostinger.com' === mailweb_imap_presets()['hostinger']['host'] && 993 === mailweb_imap_presets()['hostinger']['port'], 'imap presets come from the registry' );
t( 'Custom SMTP' === mailweb_smtp_presets()['custom']['label'] && 'Custom IMAP' === mailweb_imap_presets()['custom']['label'], 'the custom preset keeps a label for each form' );
t( ! isset( mailweb_imap_presets()['sendgrid'] ) && isset( mailweb_smtp_presets()['sendgrid'] ), 'a send-only provider is in the SMTP list and not the IMAP list' );
t( 'hostinger' === mailweb_default_preset(), 'the default preset is Hostinger' );
t( 'hostinger' === mailweb_dns_preset( 'SMTP.Hostinger.com ' ) && '' === mailweb_dns_preset( 'smtp.gmail.com' ) && '' === mailweb_dns_preset( '' ), 'DNS records belong to the provider that publishes them, never to another' );
$p = mailweb_server_protocols( 'hostinger' );
t( 3 === count( $p ) && 'imap.hostinger.com' === $p['imap']['hostname'] && '465' === $p['smtp']['port'] && 'SSL' === $p['smtp']['security'] && ! empty( $p['pop3']['warning'] ), 'server table is built from the preset' );
t( array() === mailweb_server_protocols( 'gmail' ) || ! isset( mailweb_server_protocols( 'gmail' )['pop3'] ), 'a provider without POP3 shows none' );
$d = mailweb_dns_records( 'hostinger' );
t( 'v=spf1 include:_spf.mail.hostinger.com ~all' === $d['spf']['value'] && 0 === strpos( $d['dkim']['value'], 'v=DKIM1;' ) && 'hostingermail1._domainkey.example.test' === $d['dkim']['fqdn'], 'DNS records are built from the preset for this site\'s domain' );
t( array() === mailweb_dns_records( 'gmail' ), 'no records are invented for a provider with none' );
$GLOBALS['t_filters']['mailweb_mail_presets'] = function ( $p ) { $p['hostinger']['smtp']['host'] = 'smtp.changed.test'; return $p; };
t( 'smtp.changed.test' === mailweb_smtp_presets()['hostinger']['host'], 'a site can change a preset with the mailweb_mail_presets filter' );
$GLOBALS['t_filters'] = array();
// The values live in one file only.
$hits = array();
$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$path = $f->getPathname();
	if ( '.php' !== substr( $path, -4 ) || false !== strpos( $path, '/tests/' ) || false !== strpos( $path, '/vendor/' ) || false !== strpos( $path, '/skills/' ) || 'mail-presets.php' === basename( $path ) ) {
		continue;
	}
	$src = (string) file_get_contents( $path );
	if ( false !== strpos( $src, 'MIIBIjANBgkqhkiG9w0' ) || false !== strpos( $src, "'v=spf1 include:" ) || false !== strpos( $src, "'smtp.hostinger.com'" ) || false !== strpos( $src, "'imap.hostinger.com'" ) ) {
		$hits[] = substr( $path, strlen( $root ) );
	}
}
t( array() === $hits, 'no DKIM key, SPF value or Hostinger server name outside mail-presets.php' . ( $hits ? ' (' . implode( ', ', $hits ) . ')' : '' ) );
echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
