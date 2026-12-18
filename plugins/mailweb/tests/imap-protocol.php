<?php
/**
 * MailWeb's IMAP client over real sockets and real TLS, against a protocol-level IMAP SIMULATOR (tests/imap-sim/imap_server.py,
 * Python 3 asyncio). This is NOT a real provider mailbox: it speaks IMAP4rev1 (CAPABILITY, STARTTLS, LOGIN, LIST, STATUS,
 * SELECT, UID SEARCH, UID FETCH, UID STORE, UID COPY/MOVE, EXPUNGE, CREATE, APPEND, LOGOUT) with literals, modified UTF-7 folders,
 * UTF-8 and encoded headers, alternative/mixed/related/rfc822 messages, a 4 MB message, and the quirks of Dovecot and
 * Gmail (see the header of imap_server.py), plus a BYE greeting, a dropped connection, a short literal and a stalled command.
 * The checks are in tests/imap-sim/harness.php. tests/imap.php covers the same code with scripted transcripts and no network.
 *
 * It needs python3 and the openssl command; without them it says SKIP and exits 0. It listens on 127.0.0.1 only (six free
 * ports), uses a throwaway self-signed certificate in a temporary folder, and deletes everything it made. It takes about 6 s
 * (the timeout checks wait for real timeouts).
 *
 * Usage: php plugins/mailweb/tests/imap-protocol.php
 *
 * @package mailweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.NoSilencedErrors, Squiz.Commenting -- a command-line test.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$which = static fn( string $b ): string => trim( (string) @shell_exec( 'command -v ' . escapeshellarg( $b ) . ' 2>/dev/null' ) );
$py    = $which( 'python3' );
$ssl   = $which( 'openssl' );
if ( '' === $py || '' === $ssl || ! function_exists( 'proc_open' ) ) {
	echo "SKIP: needs python3, the openssl command and proc_open.\n";
	exit( 0 );
}

$tmp = sys_get_temp_dir() . '/mailweb-imap-sim-' . getmypid();
mkdir( $tmp, 0700, true );
$cleanup = static function () use ( $tmp ): void {
	foreach ( (array) glob( $tmp . '/*' ) as $f ) {
		@unlink( $f );
	}
	@rmdir( $tmp );
};

// A free block of six ports on the loopback address.
$ports = array();
for ( $try = 0; $try < 50 && 6 !== count( $ports ); $try++ ) {
	$base  = random_int( 20000, 60000 );
	$socks = array();
	$ports = array();
	for ( $i = 0; $i < 6; $i++ ) {
		$s = @stream_socket_server( 'tcp://127.0.0.1:' . ( $base + $i ) );
		if ( ! $s ) {
			break;
		}
		$socks[]  = $s;
		$ports[] = $base + $i;
	}
	foreach ( $socks as $s ) {
		fclose( $s );
	}
}
if ( 6 !== count( $ports ) ) {
	echo "SKIP: no free ports.\n";
	$cleanup();
	exit( 0 );
}

$cmd = sprintf(
	'%s req -x509 -newkey rsa:2048 -nodes -keyout %s -out %s -days 2 -subj "/CN=localhost" -addext "subjectAltName=DNS:localhost,IP:127.0.0.1" -addext "basicConstraints=critical,CA:TRUE" 2>&1',
	escapeshellarg( $ssl ),
	escapeshellarg( $tmp . '/key.pem' ),
	escapeshellarg( $tmp . '/cert.pem' )
);
exec( $cmd, $o, $rc );
if ( 0 !== $rc || ! is_file( $tmp . '/cert.pem' ) ) {
	echo "SKIP: openssl could not make a certificate.\n";
	$cleanup();
	exit( 0 );
}

$env  = array_merge( getenv(), array( 'IMAP_SIM_CERT_DIR' => $tmp ) );
$args = array( $py, __DIR__ . '/imap-sim/imap_server.py', '--dovecot-plain', $ports[0], '--dovecot-tls', $ports[1], '--gmail-tls', $ports[2], '--nostarttls', $ports[3], '--bye-greeting', $ports[4], '--silent', $ports[5], '--log', $tmp . '/server.log' );
$proc = proc_open( array_map( 'strval', $args ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'file', $tmp . '/server.err', 'w' ) ), $pipes, null, $env );
if ( ! is_resource( $proc ) ) {
	echo "SKIP: could not start python3.\n";
	$cleanup();
	exit( 0 );
}
stream_set_blocking( $pipes[1], false );
$ready = false;
for ( $i = 0; $i < 100 && ! $ready; $i++ ) {
	usleep( 100000 );
	$ready = false !== strpos( (string) fgets( $pipes[1] ), 'READY' );
}
$fail = 0;
if ( ! $ready ) {
	echo 'FAIL the simulator did not start: ' . trim( (string) @file_get_contents( $tmp . '/server.err' ) ) . "\n";
	$fail = 1;
} else {
	$run = static function ( array $ini ) use ( $ports, $tmp ): array {
		$cmd = array_merge( array( PHP_BINARY ), $ini, array( __DIR__ . '/imap-sim/harness.php' ) );
		$e   = array_merge( getenv(), array( 'IMAP_SIM_PORTS' => implode( ',', $ports ), 'IMAP_SIM_LOG' => $tmp . '/server.log', 'IMAP_SIM_PHPLOG' => $tmp . '/php-errors.log' ) );
		$p   = proc_open( $cmd, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pp, null, $e );
		$out = stream_get_contents( $pp[1] ) . stream_get_contents( $pp[2] );
		return array( $out, proc_close( $p ) );
	};
	// 1. certificate NOT trusted: the client must refuse it.
	[ $out, $rc ] = $run( array( '-d', 'openssl.cafile=', '-d', 'openssl.capath=', '-d', 'error_reporting=E_ALL', '-d', 'display_errors=1' ) );
	echo $out;
	$fail += $rc ? 1 : 0;
	// 2. certificate trusted: the whole conversation.
	[ $out, $rc ] = $run( array( '-d', 'openssl.cafile=' . $tmp . '/cert.pem', '-d', 'log_errors=1', '-d', 'error_log=' . $tmp . '/php-errors.log', '-d', 'error_reporting=E_ALL', '-d', 'display_errors=1' ) );
	echo $out;
	$fail += $rc ? 1 : 0;
}
proc_terminate( $proc );
proc_close( $proc );
$cleanup();
echo $fail ? "\nIMAP protocol simulation: FAILED\n" : "\nIMAP protocol simulation: all passed (a simulation, not a real mailbox)\n";
exit( $fail ? 1 : 0 );
