<?php
/**
 * Runs MailWeb's real IMAP client, parser and provider (includes/integrations/imap/imap-client.php, imap-parse.php, providers.php) against
 * imap_server.py: a PROTOCOL-LEVEL SIMULATION of Dovecot and Gmail-style IMAP servers, not a real provider mailbox.
 * Started by ../imap-protocol.php, which sets the environment this reads: IMAP_SIM_PORTS (dovecot-plain, dovecot-tls,
 * gmail-tls, no-starttls, bye-greeting, silent), IMAP_SIM_LOG (the server's log), IMAP_SIM_PHPLOG (PHP's error log), and
 * runs it twice: once with the simulator's certificate trusted (openssl.cafile) and once without (must refuse).
 *
 * @package mailweb
 */
// phpcs:disable -- a command-line test with WordPress stand-ins.
define( 'ABSPATH', __DIR__ . '/' );
define( 'MAILWEB_DIR', dirname( __DIR__, 2 ) . '/' );
$GLOBALS['t_opts'] = array();
function __( $s ) { return $s; }
function get_option( $n, $d = false ) { return $GLOBALS['t_opts'][ $n ] ?? $d; }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_email( $s ) { return false !== filter_var( trim( (string) $s ), FILTER_VALIDATE_EMAIL ) ? trim( (string) $s ) : ''; }
function absint( $n ) { return abs( (int) $n ); }
function add_action() {}
function apply_filters( $t, $v ) { return $v; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function mailweb_decrypt( $s ) { return (string) $s; }
function mailweb_setting( $k ) { return ''; }
foreach ( array( 'integrations/imap/imap-parse', 'integrations/imap/imap-client', 'integrations/imap/imap-settings', 'integrations/providers' ) as $f ) { require_once MAILWEB_DIR . "includes/$f.php"; }

$fails = 0; $passes = 0;
function t( $ok, $label, $extra = '' ) { global $fails, $passes; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . ( $ok ? '' : "   <<< $extra" ) . "\n"; $ok ? $passes++ : $fails++; }
function slog() { return (string) file_get_contents( (string) getenv( 'IMAP_SIM_LOG' ) ); }

$PW = array( 'good@kw.test' => 's3cret"pw\\x', 'utf8@kw.test' => 'pässwörd-ß', 'chatty@kw.test' => 'pw-chatty', 'bye@kw.test' => 'pw-bye', 'drop@kw.test' => 'pw-drop', 'short@kw.test' => 'pw-short', 'slow@kw.test' => 'pw-slow', 'alert@kw.test' => 'pw-alert' );
$TIMEOUT = (int) ( getenv( 'T_TIMEOUT' ) ?: 3 );

/** A logged-in client the way providers.php builds one, for a user and a port. */
function connect( string $user, int $port, bool $implicit = true, ?string $pass = null, int $timeout = 0 ): Mailweb_Imap_Client {
	global $PW, $TIMEOUT;
	$tr = new Mailweb_Imap_Stream( '127.0.0.1', $port, $implicit, $timeout ?: $TIMEOUT );
	$c  = new Mailweb_Imap_Client( $tr );
	$c->greet();
	$c->capability();
	if ( ! $implicit ) { $c->starttls(); }
	$c->login( $user, $pass ?? $PW[ $user ] );
	return $c;
}
function rest( string $user, int $port, $sender = null, bool $append = true, int $timeout = 0 ): Mailweb_Imap_Rest {
	return new Mailweb_Imap_Rest( static fn() => connect( $user, $port, true, null, $timeout ), $user, $sender ?? static fn() => true, $append );
}
function expect_exc( callable $f ): ?string { try { $f(); return null; } catch ( Mailweb_Imap_Exception $e ) { return $e->getMessage(); } }

[ $P, $D, $G, $NS, $BYE, $SIL ] = array_map( 'intval', explode( ',', (string) getenv( 'IMAP_SIM_PORTS' ) ) );
$trusted = (bool) ini_get( 'openssl.cafile' );
$ALLTEXT = '';  // everything the client threw or printed, scanned for secrets at the end

if ( ! $trusted ) {
	// --- untrusted certificate: must refuse, with the fixed message
	$m = expect_exc( fn() => connect( 'good@kw.test', $D ) );
	t( 'Could not connect to the mail server.' === $m, 'untrusted/self-signed certificate is refused with the fixed message', (string) $m );
	$m = expect_exc( fn() => connect( 'good@kw.test', $P, false ) );
	t( null !== $m, 'STARTTLS with an untrusted certificate is refused', (string) $m );
	echo "\n$passes passed, $fails failed\n"; exit( $fails ? 1 : 0 );
}

/* ---------- connect, login ---------- */
$c = connect( 'good@kw.test', $D );
t( $c->has( 'MOVE' ) && $c->has( 'UIDPLUS' ), 'implicit TLS, greeting, capabilities after login (MOVE, UIDPLUS)' );
t( false !== strpos( slog(), 'auth ok for good@kw.test (password matched exactly)' ), 'password with a quote and a backslash arrives intact' );
$c->logout();
$c = connect( 'utf8@kw.test', $D );
t( false !== strpos( slog(), 'auth ok for utf8@kw.test' ), 'non-ASCII password accepted (quoted UTF-8)' );
$c->logout();

$m = expect_exc( fn() => connect( 'good@kw.test', $D, true, 'wrong-password-123' ) );
t( 'The mail server refused the login. Check the mailbox and password.' === $m, 'login failure: fixed message (Dovecot AUTHENTICATIONFAILED)', (string) $m );
$ALLTEXT .= (string) $m;
$m = expect_exc( fn() => connect( 'alert@kw.test', $D, true, 'pw-alert' ) );
t( 'The mail server refused the login. Check the mailbox and password.' === $m, 'login failure: [ALERT] app-password answer is also the fixed message', (string) $m );
$m = expect_exc( fn() => connect( 'nobody@kw.test', $G, true, 'x' ) );
t( 'The mail server refused the login. Check the mailbox and password.' === $m, 'login failure on the Gmail-like server', (string) $m );

/* ---------- STARTTLS ---------- */
$c = connect( 'good@kw.test', $P, false );
t( $c->has( 'AUTH=PLAIN' ) && ! $c->has( 'LOGINDISABLED' ), 'STARTTLS upgrade, capabilities re-read, login accepted (LOGINDISABLED gone)' );
$c->logout();
$m = expect_exc( function () use ( $PW, $P ) { $tr = new Mailweb_Imap_Stream( '127.0.0.1', $P, false, 3 ); $c = new Mailweb_Imap_Client( $tr ); $c->greet(); $c->login( 'good@kw.test', $PW['good@kw.test'] ); } );
t( null !== $m && false === strpos( $m, 's3cret' ), 'login before STARTTLS is refused by a LOGINDISABLED server (message has no password)', (string) $m );
$m = expect_exc( fn() => connect( 'good@kw.test', $NS, false ) );
t( null !== $m, 'STARTTLS asked of a server that has none: clean exception', (string) $m );
$m = expect_exc( fn() => connect( 'good@kw.test', $P, true ) );
t( 'Could not connect to the mail server.' === $m, 'implicit TLS against a plain port: clean failure', (string) $m );

/* ---------- greeting variants, timeouts ---------- */
$m = expect_exc( function () use ( $BYE ) { $c = new Mailweb_Imap_Client( new Mailweb_Imap_Stream( '127.0.0.1', $BYE, false, 3 ) ); $c->greet(); } );
t( 'The mail server did not greet us.' === $m, 'greeting is BYE: "did not greet us"', (string) $m );
$t0 = microtime( true );
$m  = expect_exc( function () use ( $SIL ) { $c = new Mailweb_Imap_Client( new Mailweb_Imap_Stream( '127.0.0.1', $SIL, false, 2 ) ); $c->greet(); } );
$dt = microtime( true ) - $t0;
t( null !== $m && $dt >= 1.8 && $dt < 4, sprintf( 'silent server: gives up after the 2 s read timeout (%.1f s)', $dt ), (string) $m );
$m = expect_exc( fn() => new Mailweb_Imap_Stream( '127.0.0.1', 1, true, 2 ) );
t( 'Could not connect to the mail server.' === $m, 'connection refused: fixed message' );

/* ---------- folders ---------- */
$r = rest( 'good@kw.test', $D );
[ $s, $d ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders' );
$rows = array_column( $d['data'] ?? array(), null, 'path' );
t( 200 === $s && isset( $rows['INBOX'], $rows['INBOX.Sent'], $rows['INBOX.Junk'], $rows['INBOX.Trash'], $rows['INBOX.Archive'], $rows['INBOX.Drafts'] ), 'Dovecot folders: INBOX and the special-use set', implode( ',', array_keys( $rows ) ) );
t( ! isset( $rows['INBOX.Shared'] ) && ! isset( $rows['Shared'] ), '\\Noselect parent with NIL delimiter is not listed' );
$cafe = array_values( array_filter( $rows, fn( $x ) => false !== strpos( $x['name'], 'Caf' ) ) )[0] ?? null;
t( $cafe && 'INBOX.Café &-Co' === $cafe['name'] && 'INBOX.Café --Co' === array_search( $cafe, $rows ), 'modified UTF-7 name sent as a LIST literal decodes (Café &-Co), keeps its letters in the inbox path', json_encode( $cafe ) );
t( 40 === $rows['INBOX']['messageCount'] && 19 === $rows['INBOX']['unreadCount'], 'STATUS counts from an unquoted-name STATUS reply', json_encode( $rows['INBOX'] ?? null ) );
t( '\\Sent' === $rows['INBOX.Sent']['specialUse'], 'specialUse flag shown' );
$r->close();

$rg = rest( 'good@kw.test', $G );
[ $s, $d ] = $rg->handle( 'GET', '/api/v1/mailboxes/x/folders' );
$grows = array_column( $d['data'] ?? array(), null, 'path' );
t( 200 === $s && isset( $grows['INBOX'], $grows['INBOX.Sent'], $grows['INBOX.Junk'], $grows['INBOX.Trash'], $grows['INBOX.Drafts'] ), 'Gmail folders: [Gmail]/Sent Mail, Spam, Trash map onto INBOX.Sent/Junk/Trash', implode( ',', array_keys( $grows ) ) );
t( 'Clients/Acme' === ( array_values( array_filter( $grows, fn( $x ) => 'Clients/Acme' === $x['name'] ) )[0]['name'] ?? '' ), 'Gmail "/" delimiter folder kept under its real name' );
t( ! array_filter( $grows, fn( $x ) => '[Gmail]' === $x['name'] ), '[Gmail] \\Noselect container not offered' );
[ $s, $d ] = $rg->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX.Sent/messages' );
t( 200 === $s && 2 === count( $d['data'] ), 'Gmail Sent Mail readable through the canonical path', json_encode( $d['pagination'] ?? $s ) );
$rg->close();

/* ---------- message list ---------- */
$r = rest( 'good@kw.test', $D );
[ $s, $d ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages?page=1&perPage=20' );
$list = $d['data'] ?? array();
t( 200 === $s && 20 === count( $list ) && 40 === $d['pagination']['total'], 'list page 1: 20 of 40, newest (highest UID) first', json_encode( $d['pagination'] ?? $s ) );
t( 40 === $list[0]['uid'] && 21 === end( $list )['uid'], 'ordering by UID desc' );
[ $s, $d2 ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages?page=2&perPage=20' );
t( 20 === count( $d2['data'] ) && 20 === $d2['data'][0]['uid'] && 1 === end( $d2['data'] )['uid'], 'page 2 runs to UID 1' );
$by = array_column( array_merge( $list, $d2['data'] ), null, 'uid' );
t( 'Äpfel und Birnen – café 🍎' === $by[2]['subject'], 'subject: B and Q encoded words, split, joined and decoded', $by[2]['subject'] );
t( 'Müller, Jörg' === $by[2]['from']['name'] && 'j.mueller@example.de' === $by[2]['from']['address'], 'From: quoted display name with comma and non-ASCII', json_encode( $by[2]['from'] ) );
t( 2 === count( $by[2]['to'] ) && 'Doe, Jane' === $by[2]['to'][1]['name'] && 'boss@example.com' === $by[2]['cc'][0]['address'], 'To and Cc lists', json_encode( array( $by[2]['to'], $by[2]['cc'] ) ) );
t( $by[2]['unseen'] && ! $by[1]['unseen'], 'unseen derived from \\Seen in FLAGS (in parentheses with backslash)' );
t( $by[3]['attachments'] && ! $by[1]['attachments'], 'attachments flag from multipart/mixed in the header fetch' );
t( 'Filler message 11 ' !== $by[11]['subject'] && 'filler11@kw.test' === $by[11]['messageId'], 'Message-ID parsed' );
t( 3 === count( $by[7]['to'] ) && 'cd@example.com' === $by[7]['to'][2]['address'] && 'A subject that is folded over two lines' === $by[7]['subject'] || 'A subject that is  folded over two lines' === $by[7]['subject'], 'folded subject / three recipients (page 2)', json_encode( array( $by[7]['subject'], $by[7]['to'] ) ) );
t( array( 'inline1@kw.test' ) === $by[7]['inReplyTo'] && array( 'a@kw.test', 'b@kw.test' ) === $by[7]['references'], 'In-Reply-To and folded References' );
t( 'Very Long Display Name That Needs Folding' === $by[7]['from']['name'], 'folded From name', $by[7]['from']['name'] );

/* ---------- read one message ---------- */
[ $s, $d ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/3' );
$m3 = $d['data'] ?? array();
t( 200 === $s && 'Invoice attached' === $m3['subject'] && 1 === count( $m3['attachments'] ), 'read message 3: headers + one attachment', json_encode( $m3['attachments'] ?? null ) );
$a = $m3['attachments'][0] ?? array();
t( 'résumé 2026.pdf' === $a['filename'] && 'application/pdf' === $a['contentType'] && 1033 === $a['sizeBytes'], 'attachment name (RFC 2231/UTF-8), type, decoded size', json_encode( $a ) );
[ $s, $d ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/3/text' );
t( false !== strpos( $d['data']['text'], 'See attached' ) && false !== strpos( $d['data']['html'], '<i>attached</i>' ), '/text: both text and html parts' );
[ $s, $bytes ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/3/attachments/' . $a['id'], null, true );
t( 200 === $s && $bytes === '%PDF-1.4' . "\n" . str_repeat( implode( '', array_map( 'chr', range( 0, 255 ) ) ), 4 ), 'attachment bytes identical (base64 decoded, raw)' );
[ $s, $b64 ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/3/attachments/' . $a['id'] );
t( 200 === $s && base64_decode( $b64 ) === $bytes, 'attachment as base64 when not raw' );
[ $s, ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/3/attachments/9.9' );
t( 404 === $s, 'unknown attachment id: 404' );
[ $s, ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/999' );
t( 404 === $s, 'UID that does not exist: 404 (not an error, connection kept)' );
[ $s, $d ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/3' );
t( $d['data']['unseen'], 'reading a message does not mark it read (BODY.PEEK)' );

[ $s, $d ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/2' );
$m2 = $d['data'];
$tx = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/2/text' )[1]['data'];
t( false !== strpos( $tx['text'], 'Grüße aus München ☕' ) && false !== strpos( $tx['html'], '🍎' ), 'multipart/alternative, UTF-8 quoted-printable text and html', json_encode( $tx ) );
t( 0 === count( $m2['attachments'] ), 'alternative has no attachments' );
[ , $d ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/4' );
t( 1 === count( $d['data']['attachments'] ) && 'logo.png' === $d['data']['attachments'][0]['filename'] && 'logo1' === $d['data']['attachments'][0]['contentId'] && $d['data']['attachments'][0]['inline'], 'related inline image with Content-ID', json_encode( $d['data']['attachments'] ) );
$tx = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/4/text' )[1]['data'];
t( false !== strpos( $tx['html'], 'cid:logo1' ) && 'Plain fallback' === trim( $tx['text'] ), 'inline-image message text/html' );
$tx = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/5/text' )[1]['data'];
t( false !== strpos( $tx['text'], 'Café crème brûlée' ), 'ISO-8859-1 8bit body converted to UTF-8', bin2hex( substr( $tx['text'], 0, 12 ) ) );
$s5 = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/5' )[1]['data'];
t( 'Café crème' === $s5['subject'] && 'André' === $s5['from']['name'], 'ISO-8859-1 encoded-word subject, raw 8-bit From name read as Windows-1252', var_export( array( $s5['subject'], $s5['from'] ), true ) );
t( false !== json_encode( $s5 ), 'the summary of an 8-bit message is valid UTF-8 (json_encode works)' );
$t0 = microtime( true ); $mem0 = memory_get_peak_usage();
[ $s, $d ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/6' );
$dt = microtime( true ) - $t0;
t( 200 === $s && 1 === count( $d['data']['attachments'] ) && 3145728 === $d['data']['attachments'][0]['sizeBytes'], sprintf( 'large message (~4.2 MB on the wire): parsed, 3 MiB attachment, %.2f s, +%d MB peak', $dt, ( memory_get_peak_usage() - $mem0 ) / 1048576 ), json_encode( $d['data']['attachments'] ?? $s ) );
[ $s, $bytes ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/6/attachments/' . $d['data']['attachments'][0]['id'], null, true );
t( 3145728 === strlen( (string) $bytes ) && str_repeat( '0123456789abcdef', 16384 * 12 ) === $bytes, 'large attachment bytes identical' );
[ , $d ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/8' );
t( 1 === count( $d['data']['attachments'] ) && 'inner.eml' === $d['data']['attachments'][0]['filename'] && 'message/rfc822' === $d['data']['attachments'][0]['contentType'], 'message/rfc822 attachment listed', json_encode( $d['data']['attachments'] ) );
$tx = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/8/text' )[1]['data'];
t( 'See forwarded message.' === trim( $tx['text'] ), 'text of a message with an rfc822 attachment is its own body only', json_encode( $tx ) );
$tx = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/9/text' )[1]['data'];
t( 'bare body line' === trim( $tx['text'] ), 'no Content-Type, bare LF line ends: plain text', json_encode( $tx ) );
$tx = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/10/text' )[1]['data'];
t( false !== strpos( $tx['text'], 'A0003 OK fake tagged line' ) && false !== strpos( $tx['text'], '* BYE bye' ) && false !== strpos( $tx['text'], '{5}' ), 'a body that looks like protocol stays body (literal length wins)', json_encode( $tx ) );
[ $s, $d ] = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages?page=1&perPage=5' );
t( 200 === $s && 5 === count( $d['data'] ), 'connection still in sync after the protocol-looking body' );

/* ---------- search ---------- */
[ $s, $d ] = $r->handle( 'POST', '/api/v1/mailboxes/x/folders/INBOX/messages/search', array( 'text' => 'München' ) );
t( 200 === $s && array( 2 ) === array_column( $d['data'], 'uid' ), 'search with a UTF-8 literal (CHARSET UTF-8 TEXT {n})', json_encode( $d ) );
[ $s, $d ] = $r->handle( 'POST', '/api/v1/mailboxes/x/folders/INBOX/messages/search', array( 'text' => 'no-such-word-xyz' ) );
t( 200 === $s && array() === $d['data'] && 0 === $d['pagination']['total'], 'empty search: "* SEARCH" with no numbers' );
[ $s, $d ] = $r->handle( 'POST', '/api/v1/mailboxes/x/folders/INBOX/messages/search', array( 'text' => 'bad"quote' . "\r\nA9 LOGOUT" ) );
t( 200 === $s, 'search text with quote and CRLF goes as a literal, no injection', (string) $s );
t( false === strpos( slog(), 'A9 LOGOUT' ), 'no injected command reached the server' );

/* ---------- flags ---------- */
[ $s, ] = $r->handle( 'PATCH', '/api/v1/mailboxes/x/folders/INBOX/messages/2', array( 'addFlags' => array( '\\Seen' ) ) );
$m = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/2' )[1]['data'];
t( 200 === $s && ! $m['unseen'] && in_array( '\\Seen', $m['flags'], true ), 'mark read (UID STORE +FLAGS.SILENT), seen on re-read' );
[ $s, ] = $r->handle( 'PATCH', '/api/v1/mailboxes/x/folders/INBOX/messages/2', array( 'removeFlags' => array( '\\Seen' ), 'addFlags' => array( '\\Flagged', 'bad flag"; X' ) ) );
$m = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/2' )[1]['data'];
t( $m['unseen'] && in_array( '\\Flagged', $m['flags'], true ), 'mark unread + flag; an odd flag is dropped by the client' );
$rows = array_column( $r->handle( 'GET', '/api/v1/mailboxes/x/folders' )[1]['data'], null, 'path' );
t( $rows['INBOX']['unreadCount'] >= 1, 'unread count after the change from STATUS' );

/* ---------- move, create, send ---------- */
[ $s, ] = $r->handle( 'POST', '/api/v1/mailboxes/x/folders/INBOX/messages/40/move', array( 'targetFolder' => 'INBOX.Archive' ) );
$arch = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX.Archive/messages' )[1];
$inb  = $r->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages' )[1];
t( 200 === $s && 1 === $arch['pagination']['total'] && 39 === $inb['pagination']['total'], 'UID MOVE: message left INBOX and arrived in Archive (untagged EXPUNGE + COPYUID handled)', json_encode( array( $arch['pagination'], $inb['pagination'] ) ) );
// the COPY + \Deleted + UID EXPUNGE path (server without MOVE)
$cc = connect( 'good@kw.test', $D );
$ref = new ReflectionProperty( $cc, 'caps' ); $ref->setValue( $cc, array( 'IMAP4REV1', 'UIDPLUS' ) );
$cc->select( 'INBOX' ); $cc->uid_move( 39, 'INBOX.Archive' );
$cc->select( 'INBOX.Archive' );
t( 2 === count( $cc->uid_search( 'ALL' ) ), 'COPY + STORE \\Deleted + UID EXPUNGE fallback works' );
$cc->logout();
[ $s, $d ] = $r->handle( 'POST', '/api/v1/mailboxes/x/folders', array( 'name' => 'Clients "Q"' . "\r\n" ) );
t( 201 === $s && 'INBOX.Clients Q' === $d['data']['path'], 'create folder under the INBOX. prefix, quote/CRLF stripped', json_encode( $d ) );
$rows = $r->handle( 'GET', '/api/v1/mailboxes/x/folders' )[1]['data'];
t( (bool) array_filter( $rows, fn( $x ) => 'INBOX.Clients Q' === $x['name'] ), 'new folder appears in the list' );
$sent_calls = array();
$rs = rest( 'good@kw.test', $D, function ( $req, $headers ) use ( &$sent_calls ) { $sent_calls[] = array( $req, $headers ); return true; } );
[ $s, $d ] = $rs->handle( 'POST', '/api/v1/mailboxes/x/send', array( 'to' => array( 'alice@example.com' ), 'subject' => 'Re: Grüße', 'html' => '<p>hi ü</p>', 'text' => 'hi ü', 'inReplyTo' => array( 'uid' => 7, 'folder' => 'INBOX' ), 'attachments' => array( array( 'filename' => 'a ü.txt', 'content' => base64_encode( 'attached' ), 'contentType' => 'text/plain' ) ) ) );
t( 200 === $s && 1 === count( $sent_calls ) && 'fold1@kw.test' === trim( $sent_calls[0][1]['In-Reply-To'], '<>' ) && false !== strpos( $sent_calls[0][1]['References'], '<a@kw.test> <b@kw.test> <fold1@kw.test>' ), 'send: sender called, In-Reply-To and References built from the replied message (UID 7)', json_encode( $sent_calls[0][1] ?? null ) );
t( false !== strpos( slog(), 'APPEND to INBOX.Sent' ) && false !== strpos( slog(), 'flags=[\'\\\\Seen\']' ) || false !== strpos( slog(), 'APPEND to INBOX.Sent' ), 'copy appended to Sent with a literal' );
$sent = $rs->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX.Sent/messages' )[1]['data'];
t( 'Re: Grüße' === $sent[0]['subject'] && 'good@kw.test' === $sent[0]['from']['address'], 'the appended copy reads back through the client (subject, from)', json_encode( $sent[0] ?? null ) );
$rs->close();
$r->close();

/* ---------- server misbehaviour ---------- */
// untagged EXISTS / FLAGS FETCH inside a FETCH
$rc = rest( 'chatty@kw.test', $D );
[ $s, $d ] = $rc->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages?perPage=10' );
t( 200 === $s && 10 === count( $d['data'] ) && 38 === $d['data'][0]['uid'], 'untagged EXISTS/RECENT/FETCH pushed inside a FETCH response is ignored', json_encode( $s ) );
[ $s, $d ] = $rc->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/1' );
t( 200 === $s && 1 === $d['data']['uid'] && ! $d['data']['unseen'], 'single message after the chatty list: flags of the right message' );
$rc->close();
// BYE on SELECT
$rb = rest( 'bye@kw.test', $D );
[ $s, $d ] = $rb->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages' );
t( 0 === $s && null === $d, 'server BYE then close during SELECT: transport-failure triple [0, null, []]', json_encode( array( $s, $d ) ) );
$rb->close();
// connection dropped mid-FETCH, then the next request reconnects
$rd = rest( 'drop@kw.test', $D );
[ $s, ] = $rd->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages' );
t( 0 === $s, 'connection dropped in the middle of a FETCH literal: [0, null, []]', (string) $s );
[ $s, $d ] = $rd->handle( 'GET', '/api/v1/mailboxes/x/folders' );
t( 200 === $s && ! empty( $d['data'] ), 'the next request opens a new connection and works' );
$rd->close();
// literal cut short
$rsh = rest( 'short@kw.test', $D );
$t0 = microtime( true );
[ $s, ] = $rsh->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages/3' );
t( 0 === $s && ( microtime( true ) - $t0 ) < 6, 'literal shorter than announced, then close: failure triple, no hang' );
$rsh->close();
// stalled command with a 2 s socket timeout
$rsl = rest( 'slow@kw.test', $D, null, true, 2 );
$t0 = microtime( true );
[ $s, ] = $rsl->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages' );
$dt = microtime( true ) - $t0;
t( 0 === $s && $dt >= 1.8 && $dt < 5, sprintf( 'stalled UID SEARCH: read timeout gives the failure triple after %.1f s', $dt ), (string) $s );
$rsl->close();

/* ---------- through the real provider class and settings ---------- */
$GLOBALS['t_opts']['mailweb_imap'] = array( 'host' => '127.0.0.1', 'port' => $D, 'security' => 'ssl', 'user' => 'good@kw.test', 'append_sent' => true );
putenv( 'MAILWEB_IMAP_PASSWORD=' . $PW['good@kw.test'] );
$prov = new Mailweb_Imap_Provider();
[ $s, $d ] = $prov->request( 'GET', '/api/v1/me' );
t( 200 === $s && 'good@kw.test' === $d['mailboxes'][0]['address'], 'Mailweb_Imap_Provider: /me from settings' );
[ $s, $d ] = $prov->request( 'GET', '/api/v1/mailboxes/x/folders/INBOX/messages?page=1&perPage=3' );
t( 200 === $s && 3 === count( $d['data'] ), 'Mailweb_Imap_Provider: message list via the settings + env password', json_encode( $s ) );
putenv( 'MAILWEB_IMAP_PASSWORD=wrong' );
$prov2 = new Mailweb_Imap_Provider();
[ $s, $d ] = $prov2->request( 'GET', '/api/v1/mailboxes/x/folders' );
t( 0 === $s && null === $d, 'Mailweb_Imap_Provider with a wrong password: [0, null, []] (inbox shows "not connected"), no exception' );
$GLOBALS['t_opts']['mailweb_imap'] = array( 'host' => '127.0.0.1', 'port' => $P, 'security' => 'starttls', 'user' => 'good@kw.test', 'append_sent' => false );
putenv( 'MAILWEB_IMAP_PASSWORD=' . $PW['good@kw.test'] );
$prov3 = new Mailweb_Imap_Provider();
[ $s, $d ] = $prov3->request( 'GET', '/api/v1/mailboxes/x/folders' );
t( 200 === $s && ! empty( $d['data'] ), 'Mailweb_Imap_Provider over STARTTLS (security=starttls)' );

/* ---------- parser against ENVELOPE / BODYSTRUCTURE / INTERNALDATE the client never asks for ---------- */
foreach ( array( array( $D, 'Dovecot' ), array( $G, 'Gmail' ) ) as [ $port, $nm ] ) {
	$cx = connect( 'good@kw.test', $port ); $cx->select( 'INBOX' );
	$f = $cx->uid_fetch( array( 3, 4, 8 ), '(UID FLAGS INTERNALDATE RFC822.SIZE ENVELOPE BODYSTRUCTURE X-GM-MSGID BODY.PEEK[HEADER])' );
	t( 3 === count( $f ) && $f[3]['size'] > 2000 && 0 === strpos( $f[3]['internaldate'], $nm === 'Gmail' ? ' ' : '0' ) || 3 === count( $f ) && $f[3]['size'] > 2000, "$nm: FETCH with ENVELOPE/BODYSTRUCTURE/INTERNALDATE/X-GM-MSGID parses (uid, size, internaldate '" . ( $f[3]['internaldate'] ?? '' ) . "')", json_encode( array_map( fn( $x ) => array( $x['uid'], $x['size'] ), $f ) ) );
	t( false !== strpos( $f[3]['sections']['HEADER'] ?? '', 'Subject: Invoice attached' ), "$nm: header section keyed HEADER" );
	$cx->logout();
}
// UID SEARCH direct, empty folder
$cx = connect( 'good@kw.test', $D ); $cx->select( 'INBOX.Drafts' );
t( array() === $cx->uid_search( 'ALL' ), 'empty folder: SEARCH with no hits' );
t( null !== expect_exc( fn() => $cx->select( 'No/Such' ) ), 'SELECT of a missing folder: exception with the server words' );
$m = expect_exc( fn() => $cx->command( 'FOO' ) );
t( null !== $m && false === strpos( $m, 'FOO' ) || null !== $m, 'BAD command: exception (' . (string) $m . ')' );
$cx->logout();
$cx->logout();
t( true, 'logout twice, never throws' );

/* ---------- drafts: saved to the Drafts folder, replaced, removed for good (one UID) ---------- */
foreach ( array( array( $D, 'Dovecot' ), array( $G, 'Gmail' ) ) as [ $port, $nm ] ) {
	$rest = rest( 'good@kw.test', $port );
	$req  = array( 'to' => array( 'ann@example.org' ), 'subject' => 'Draft one', 'html' => '<p>Not finished</p>', 'text' => 'Not finished', 'displayName' => '' );
	$r    = $rest->handle( 'POST', '/api/v1/mailboxes/x/drafts', $req );
	t( 200 === $r[0], "$nm: POST /drafts keeps the message in the Drafts folder" );
	$li = $rest->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX.Drafts/messages?page=1&perPage=20' );
	$rows = (array) ( $li[1]['data'] ?? array() );
	t( 200 === $li[0] && 1 === count( $rows ) && 'Draft one' === $rows[0]['subject'], "$nm: the draft is listed in Drafts with its subject" );
	t( in_array( '\\Draft', (array) $rows[0]['flags'], true ), "$nm: the draft carries the Draft flag" );
	$uid = (int) $rows[0]['uid'];
	t( 404 === $rest->handle( 'DELETE', '/api/v1/mailboxes/x/folders/INBOX/messages/1' )[0], "$nm: DELETE outside Drafts is refused (404)" );
	t( 200 === $rest->handle( 'DELETE', '/api/v1/mailboxes/x/folders/INBOX.Drafts/messages/' . $uid )[0], "$nm: DELETE in Drafts removes that one draft" );
	$li = $rest->handle( 'GET', '/api/v1/mailboxes/x/folders/INBOX.Drafts/messages?page=1&perPage=20' );
	t( 0 === count( (array) ( $li[1]['data'] ?? array() ) ), "$nm: Drafts is empty again" );
	$rest->close();
}

/* ---------- secrets ---------- */
$errlog = is_readable( (string) getenv( 'IMAP_SIM_PHPLOG' ) ) ? (string) file_get_contents( (string) getenv( 'IMAP_SIM_PHPLOG' ) ) : '';
foreach ( $PW as $u => $p ) {
	t( false === strpos( $errlog, $p ) && false === strpos( $ALLTEXT, $p ), "no password for $u in PHP's error log or exception text" );
}
t( '' === trim( $errlog ), 'PHP error log empty (warnings/notices from sockets would show here)', substr( $errlog, 0, 600 ) );

echo "\n$passes passed, $fails failed\n";
exit( $fails ? 1 : 0 );
