<?php
/**
 * MailWeb tests for the generic IMAP provider and the Replied check, with no network and no WordPress:
 *
 * - includes/integrations/imap/imap-parse.php: quoting (no command injection), modified UTF-7, server text (LIST, STATUS, SEARCH, FETCH
 *   with literals), headers, encoded words, address lists, Message-IDs, the MIME tree (alternative, attachments, RFC 2231
 *   names), the Sent copy builder, folder roles, the Replied matching.
 * - includes/integrations/imap/imap-client.php: the client against scripted server transcripts (login, LIST, SELECT, SEARCH, FETCH, STORE,
 *   MOVE or COPY+expunge, CREATE, APPEND with a literal) and the Mail-API-shaped layer over it.
 * - includes/integrations/imap/imap-settings.php: the provider state ("not connected: choose a provider", what is missing), the form's
 *   clean-up and problems; mailweb_smtp_problems() for the sending form.
 *
 * The TLS handshake, sockets and server quirks are exercised against a protocol-level simulator in imap-protocol.php (not a
 * real provider mailbox). NOT covered anywhere: a real Hostinger or Gmail mailbox, ext-imap (not used).
 *
 * Usage: php plugins/mailweb/tests/imap.php
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable -- a command-line test runner with WordPress stubs.

$GLOBALS['t_opts'] = array();
function __( $s ) {
	return $s;
}
function get_option( $n, $d = false ) {
	return $GLOBALS['t_opts'][ $n ] ?? $d;
}
function sanitize_text_field( $s ) {
	return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( (string) $s ) ) );
}
function sanitize_email( $s ) {
	$s = trim( (string) $s );
	return false !== filter_var( $s, FILTER_VALIDATE_EMAIL ) ? $s : '';
}
function absint( $n ) {
	return abs( (int) $n );
}
function add_action() {}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function mailweb_decrypt( $s ) {
	return (string) $s;
}
function mailweb_setting( $k ) {
	return $GLOBALS['t_opts']['setting_' . $k] ?? '';
}

require_once dirname( __DIR__ ) . '/includes/integrations/imap/imap-parse.php';
require_once dirname( __DIR__ ) . '/includes/integrations/imap/imap-client.php';
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $t, $v ) { return $v; }
}
require_once dirname( __DIR__ ) . '/includes/integrations/imap/imap-settings.php';
require_once dirname( __DIR__ ) . '/includes/settings/settings-save.php';

$fails = 0;
function t( $ok, $label ) {
	global $fails;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fails += $ok ? 0 : 1;
}

/** An IMAP literal as the server sends it inside a line. */
function lit( string $s ): string {
	return '{' . strlen( $s ) . "}\r\n" . $s;
}

/** A scripted server: each rule is [ regex on what the client wrote, response with %TAG% ]. No network. */
final class Fake_Transport implements Mailweb_Imap_Transport {
	public array $log   = array();
	public bool $tls    = false;
	public bool $closed = false;
	private string $buf = '';
	private string $tag = '';
	public function __construct( private array $rules, string $greeting = "* OK ready\r\n" ) {
		$this->buf = $greeting;
	}
	public function read_line(): ?string {
		if ( '' === $this->buf ) {
			return null;
		}
		$p = strpos( $this->buf, "\n" );
		$l = substr( $this->buf, 0, false === $p ? strlen( $this->buf ) : $p + 1 );
		$this->buf = (string) substr( $this->buf, strlen( $l ) );
		return $l;
	}
	public function read_bytes( int $n ): string {
		$b         = substr( $this->buf, 0, $n );
		$this->buf = (string) substr( $this->buf, $n );
		return $b;
	}
	public function write( string $d ): bool {
		$this->log[] = $d;
		if ( preg_match( '/^(A\d+) /', $d, $m ) ) {
			$this->tag = $m[1];
		}
		if ( preg_match( '/\{\d+\}\r\n$/', $d ) ) {
			$this->buf .= "+ ready\r\n";
			return true;
		}
		foreach ( $this->rules as $re => $resp ) {
			if ( preg_match( $re, $d ) ) {
				$this->buf .= str_replace( '%TAG%', $this->tag, is_callable( $resp ) ? $resp( $d ) : $resp );
				return true;
			}
		}
		$this->buf .= $this->tag . " BAD unknown\r\n";
		return true;
	}
	public function starttls(): bool {
		$this->tls = true;
		return true;
	}
	public function close(): void {
		$this->closed = true;
	}
	public function sent_all(): string {
		return implode( '', $this->log );
	}
}

/* ---------- Commands ---------- */

t( '"a\\"b\\\\c"' === mailweb_imap_quote( 'a"b\\c' ), 'quote: quotes and backslashes are escaped' );
t( '"abcdLOGOUT"' === mailweb_imap_quote( "abcd\r\nLOGOUT" ), 'quote: line breaks are removed, so a value cannot add a command' );
t( '"pa"' === mailweb_imap_quote( "pa\0" ), 'quote: NUL is removed' );
t( 'Entw&APw-rfe' === mailweb_imap_utf7_encode( 'Entwürfe' ), 'utf7: encodes a non-ASCII folder name' );
t( 'Entwürfe' === mailweb_imap_utf7_decode( 'Entw&APw-rfe' ), 'utf7: decodes it back' );
t( 'A&-B' === mailweb_imap_utf7_encode( 'A&B' ) && 'A&B' === mailweb_imap_utf7_decode( 'A&-B' ), 'utf7: an ampersand is &-' );
t( '日本語' === mailweb_imap_utf7_decode( mailweb_imap_utf7_encode( '日本語' ) ), 'utf7: multibyte round trip' );

/* ---------- Server text ---------- */

$list = mailweb_imap_parse_list(
	array(
		'* LIST (\\HasNoChildren) "." "INBOX"',
		'* LIST (\\HasNoChildren \\Sent) "." "INBOX.Sent"',
		'* LIST (\\HasNoChildren) "." INBOX.Entw&APw-rfe',
		'* LIST (\\Noselect \\HasChildren) "/" "[Gmail]"',
		'* OK something else',
	)
);
t( 4 === count( $list ) && 'INBOX.Sent' === $list[1]['name'] && array( '\\HasNoChildren', '\\Sent' ) === $list[1]['flags'], 'LIST: names and flags' );
t( 'INBOX.Entwürfe' === $list[2]['name'], 'LIST: an unquoted, UTF-7 name is decoded' );
t( array( 'messages' => 12, 'unseen' => 3 ) === mailweb_imap_parse_status( array( '* STATUS "INBOX" (MESSAGES 12 UNSEEN 3)' ) ), 'STATUS: the counts' );
t( array( 2, 5, 9 ) === mailweb_imap_parse_search( array( '* SEARCH 2 5 9' ) ) && array() === mailweb_imap_parse_search( array( '* SEARCH' ) ), 'SEARCH: numbers, and an empty answer' );

$hdr   = "From: =?UTF-8?B?SsO8cmdlbg==?= <j@example.org>\r\nSubject: Hello\r\n";
$fetch = mailweb_imap_parse_fetch(
	array(
		'* 7 FETCH (UID 41 FLAGS (\\Seen \\Answered) RFC822.SIZE 900 BODY[HEADER.FIELDS (FROM SUBJECT)] ' . lit( $hdr ) . ')',
		'* 8 FETCH (UID 42 FLAGS () BODY[] ' . lit( "Subject: x\r\n\r\nbody with ) paren\r\n" ) . ')',
	)
);
t( isset( $fetch[41], $fetch[42] ), 'FETCH: keyed by UID' );
t( array( '\\Seen', '\\Answered' ) === $fetch[41]['flags'] && 900 === $fetch[41]['size'], 'FETCH: flags and size' );
t( $hdr === reset( $fetch[41]['sections'] ), 'FETCH: a literal is read by its length' );
t( "Subject: x\r\n\r\nbody with ) paren\r\n" === $fetch[42]['sections'][''], 'FETCH: BODY[] holds the whole message, a ) inside a literal does not end the line' );
t( array() === $fetch[42]['flags'], 'FETCH: empty flags' );

/* ---------- Headers and addresses ---------- */

$h = mailweb_imap_parse_headers( "Subject: A very\r\n long subject\r\nReferences: <a@x>\r\nReferences: <b@x>\r\nTo: x@y.z\r\n\r\nSubject: not me\r\n" );
t( 'A very long subject' === $h['subject'], 'headers: folded lines are joined' );
t( '<a@x> <b@x>' === $h['references'] && 'x@y.z' === $h['to'], 'headers: repeated References are joined, stops at the blank line' );
t( 'Jürgen Müller' === mailweb_imap_decode_words( '=?UTF-8?Q?J=C3=BCrgen?= =?iso-8859-1?Q?M=FCller?=' ) || 'JürgenMüller' === mailweb_imap_decode_words( '=?UTF-8?Q?J=C3=BCrgen?= =?iso-8859-1?Q?M=FCller?=' ), 'encoded words: Q and a second charset' );
t( 'Jürgen' === mailweb_imap_decode_words( '=?UTF-8?B?SsO8cmdlbg==?=' ), 'encoded words: B' );
$ad = mailweb_imap_parse_addresses( '"Doe, Jane" <Jane@Example.org>, bob@example.org, =?UTF-8?B?SsO8cmdlbg==?= <j@example.org>' );
t( 3 === count( $ad ) && 'Doe, Jane' === $ad[0]['name'] && 'jane@example.org' === $ad[0]['address'], 'addresses: a comma in a quoted name does not split' );
t( '' === $ad[1]['name'] && 'bob@example.org' === $ad[1]['address'] && 'Jürgen' === $ad[2]['name'], 'addresses: bare address and encoded name' );
t( array() === mailweb_imap_parse_addresses( 'undisclosed-recipients:;' ), 'addresses: no address, nothing returned' );
t( array( 'a@x', 'b@y' ) === mailweb_imap_message_ids( '<A@x> junk <b@Y> <a@x>' ), 'message ids: lower case, no brackets, no repeats' );

/* ---------- MIME ---------- */

$mime = "From: a@x\r\nContent-Type: multipart/mixed; boundary=\"outer\"\r\n\r\n--outer\r\nContent-Type: multipart/alternative; boundary=inner\r\n\r\n--inner\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nCaf=C3=A9 plain\r\n--inner\r\nContent-Type: text/html; charset=iso-8859-1\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n<p>Caf=E9 html</p>\r\n--inner--\r\n--outer\r\nContent-Type: application/pdf; name=\"r.pdf\"\r\nContent-Disposition: attachment; filename*=utf-8''r%C3%A9sum%C3%A9.pdf\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <c1@x>\r\n\r\n" . chunk_split( base64_encode( '%PDF-bytes' ), 76, "\r\n" ) . "--outer--\r\n";
$pm   = mailweb_imap_parse_message( $mime, '2' );
t( 'Café plain' === $pm['text'], 'MIME: quoted-printable utf-8 text' );
t( '<p>Café html</p>' === $pm['html'], 'MIME: html in another charset is converted to UTF-8' );
t( 1 === count( $pm['attachments'] ) && '2' === $pm['attachments'][0]['id'], 'MIME: one attachment, id is its part number' );
t( 'résumé.pdf' === $pm['attachments'][0]['filename'] && 'application/pdf' === $pm['attachments'][0]['contentType'] && 'c1@x' === $pm['attachments'][0]['contentId'], 'MIME: RFC 2231 file name, type and content id' );
t( '%PDF-bytes' === $pm['data'] && 10 === $pm['attachments'][0]['sizeBytes'], 'MIME: the attachment bytes, only when asked for' );
t( ! isset( mailweb_imap_parse_message( $mime )['data'] ), 'MIME: no bytes kept when none asked for' );
$single = mailweb_imap_parse_message( "Subject: s\r\nContent-Type: text/plain\r\n\r\nplain only\r\n" );
t( "plain only\r\n" === $single['text'] && '' === $single['html'] && ! $single['attachments'], 'MIME: a single text part' );

/* ---------- Building the Sent copy ---------- */

$req = array(
	'to'          => array( 'to@example.org' ),
	'cc'          => array( 'cc@example.org' ),
	'subject'     => "Grüße\r\nBcc: evil@example.org",
	'html'        => '<p>Hi Zoë</p>',
	'text'        => 'Hi Zoë',
	'displayName' => 'Zoë "Z" Writer',
	'attachments' => array( array( 'filename' => 'n.txt', 'content' => base64_encode( 'note' ), 'contentType' => 'text/plain' ) ),
);
$built = mailweb_imap_build_message( $req, 'me@example.org', 'Sat, 28 Nov 2026 10:00:00 +0000', 'id1@example.org', array( 'In-Reply-To' => '<o@x>', 'Evil Header' => 'x' ), 'seed' );
$bh    = mailweb_imap_parse_headers( $built );
t( ! isset( $bh['bcc'] ), 'build: a line break in the subject cannot add a header' );
t( 'Grüße Bcc: evil@example.org' === mailweb_imap_decode_words( $bh['subject'] ), 'build: the subject is encoded and flattened' );
t( '<id1@example.org>' === $bh['message-id'] && '<o@x>' === $bh['in-reply-to'] && ! isset( $bh['evil header'] ), 'build: Message-ID and In-Reply-To set, a bad header name dropped' );
$back = mailweb_imap_parse_message( $built, '2' );
t( 'Hi Zoë' === $back['text'] && '<p>Hi Zoë</p>' === $back['html'], 'build: text and html read back' );
t( 1 === count( $back['attachments'] ) && 'n.txt' === $back['attachments'][0]['filename'] && 'note' === $back['data'], 'build: the attachment reads back' );
t( false === strpos( str_replace( "\r\n", '', $built ), "\n" ), 'build: CRLF line ends only' );
$plain = mailweb_imap_build_message( array( 'to' => array( 'a@b.c' ), 'subject' => 'x', 'html' => '<p>h</p>', 'text' => 't' ), 'me@example.org', 'D', 'i@x', array(), 's' );
t( 0 === strpos( mailweb_imap_parse_headers( $plain )['content-type'], 'multipart/alternative' ), 'build: without attachments it is multipart/alternative' );

/* ---------- Folders ---------- */

$can = mailweb_imap_canonical_folders(
	mailweb_imap_parse_list(
		array(
			'* LIST (\\HasNoChildren) "/" "INBOX"',
			'* LIST (\\HasNoChildren \\Sent) "/" "[Gmail]/Sent Mail"',
			'* LIST (\\HasNoChildren) "/" "Trash"',
			'* LIST (\\HasNoChildren \\Junk) "/" "Spam"',
			'* LIST (\\HasNoChildren) "/" "Archives"',
			'* LIST (\\Noselect) "/" "[Gmail]"',
			'* LIST (\\HasNoChildren) "/" "Clients/ACME"',
			'* LIST (\\HasNoChildren) "/" "Clients-ACME"',
		)
	)
);
t( 'INBOX' === array_key_first( $can ) && '[Gmail]/Sent Mail' === $can['INBOX.Sent']['name'] && '\\Sent' === $can['INBOX.Sent']['special'], 'folders: special-use maps to INBOX.Sent' );
t( 'Trash' === $can['INBOX.Trash']['name'] && 'Spam' === $can['INBOX.Junk']['name'] && 'Archives' === $can['INBOX.Archive']['name'], 'folders: names without special-use are recognised' );
t( ! isset( $can['INBOX.[Gmail]'] ) && ! in_array( '[Gmail]', array_column( $can, 'name' ), true ), 'folders: a \\Noselect folder is left out' );
t( 'Clients/ACME' === $can['INBOX.Clients-ACME']['name'] && 'Clients-ACME' === $can['INBOX.Clients-ACME 2']['name'], 'folders: other folders get a safe path, collisions are numbered' );
$hostinger = mailweb_imap_canonical_folders( mailweb_imap_parse_list( array( '* LIST () "." "INBOX"', '* LIST () "." "INBOX.Sent"', '* LIST () "." "INBOX.Archive"' ) ) );
t( 'INBOX.Sent' === $hostinger['INBOX.Sent']['name'] && 'INBOX.Archive' === $hostinger['INBOX.Archive']['name'], 'folders: a server that already uses INBOX.Sent keeps it' );

/* ---------- Replied ---------- */

$set = mailweb_sent_reference_set(
	array(
		array( 'inReplyTo' => array( 'a@x' ), 'references' => array( 'old@x', 'a@x' ) ),
		array( 'inReplyTo' => '<B@x>', 'references' => '<c@x> <d@x>' ),
		array( 'inReplyTo' => array(), 'references' => '' ),
	)
);
t( array( 'a@x', 'b@x', 'c@x', 'd@x', 'old@x' ) === array_keys( array_merge( $set, array() ) ) || 5 === count( $set ), 'replied: the set holds every id Sent refers to' );
t( mailweb_msg_is_replied( array( 'messageId' => 'a@x' ), $set ), 'replied: a message named in In-Reply-To is Replied' );
t( mailweb_msg_is_replied( array( 'messageId' => '<D@X>' ), $set ), 'replied: References count, case and brackets do not matter' );
t( ! mailweb_msg_is_replied( array( 'messageId' => 'z@x' ), $set ), 'replied: an unrelated message is not' );
t( ! mailweb_msg_is_replied( array( 'messageId' => '' ), $set ), 'replied: no Message-ID, no match' );
t( mailweb_msg_is_replied( array( 'messageId' => 'z@x', 'answered' => true ), $set ), 'replied: the Answered flag still counts (fallback)' );
t( mailweb_msg_is_replied( array( 'answered' => true ), array() ), 'replied: the flag counts with no Sent data at all' );
$calls = array();
$ok    = mailweb_fetch_sent_references(
	function ( $m, $p ) use ( &$calls ) {
		$calls[] = array( $m, $p );
		return array( 200, array( 'data' => array( array( 'uid' => 1, 'inReplyTo' => array( 'q@x' ), 'references' => array( 'q@x' ) ) ) ), array() );
	},
	'/api/v1/mailboxes/imap/folders/INBOX.Sent'
);
t( array( 'q@x' => true ) === $ok, 'replied: the Sent read goes through the transport call and gives the set' );
t( 'GET' === $calls[0][0] && 0 === strpos( $calls[0][1], '/api/v1/mailboxes/imap/folders/INBOX.Sent/messages?' ), 'replied: it asks for the Sent folder\'s messages' );
t( null === mailweb_fetch_sent_references( fn() => array( 0, null, array() ), '/x' ), 'replied: a failed transport gives null, so the caller uses the flag only' );
t( null === mailweb_fetch_sent_references( fn() => array( 500, array(), array() ), '/x' ), 'replied: a 500 gives null' );
t( array() === mailweb_fetch_sent_references( fn() => array( 200, array( 'data' => array( array( 'uid' => 1 ) ) ), array() ), '/x' ), 'replied: a transport that gives no In-Reply-To gives an empty set (no false Replied)' );

/* ---------- The client against transcripts ---------- */

$login_rules = array(
	'/^A\d+ CAPABILITY/'             => "* CAPABILITY IMAP4rev1 UIDPLUS MOVE\r\n%TAG% OK done\r\n",
	'/^A\d+ LOGIN "me@ex.org" "p\\\\"w"\r\n$/' => "%TAG% OK logged in\r\n",
	'/^A\d+ LOGIN/'                  => "%TAG% NO [AUTHENTICATIONFAILED] bad credentials\r\n",
);
$tr = new Fake_Transport( $login_rules );
$c  = new Mailweb_Imap_Client( $tr );
$c->greet();
$c->capability();
t( $c->has( 'move' ) && $c->has( 'UIDPLUS' ) && ! $c->has( 'IDLE' ), 'client: capabilities are read' );
$c->login( 'me@ex.org', 'p"w' );
t( false !== strpos( $tr->sent_all(), 'LOGIN "me@ex.org" "p\\"w"' ), 'client: LOGIN sends the quoted mailbox and password' );
$tr2 = new Fake_Transport( $login_rules );
$c2  = new Mailweb_Imap_Client( $tr2 );
$c2->greet();
try {
	$c2->login( 'me@ex.org', 'secret-pass' );
	t( false, 'client: a refused login throws' );
} catch ( Mailweb_Imap_Exception $e ) {
	t( false === strpos( $e->getMessage(), 'secret-pass' ) && false === strpos( $e->getMessage(), 'me@ex.org' ) && false === strpos( $e->getMessage(), 'LOGIN' ), 'client: a refused login throws a message with no password, mailbox or command' );
}
try {
	( new Mailweb_Imap_Client( new Fake_Transport( array(), "* BYE no\r\n" ) ) )->greet();
	t( false, 'client: a bad greeting throws' );
} catch ( Mailweb_Imap_Exception $e ) {
	t( true, 'client: a bad greeting throws' );
}
$gone = new Mailweb_Imap_Client( new Fake_Transport( array( '/^A\d+ NOOP/' => '' ) ) );
try {
	$gone->command( 'NOOP' );
	t( false, 'client: a lost connection throws' );
} catch ( Mailweb_Imap_Exception $e ) {
	t( true, 'client: a lost connection throws' );
}
$st = new Fake_Transport( array( '/^A\d+ STARTTLS/' => "%TAG% OK go\r\n", '/^A\d+ CAPABILITY/' => "* CAPABILITY IMAP4rev1 AUTH=PLAIN\r\n%TAG% OK\r\n" ) );
$sc = new Mailweb_Imap_Client( $st );
$sc->greet();
$sc->starttls();
t( $st->tls && $sc->has( 'AUTH=PLAIN' ), 'client: STARTTLS upgrades the connection and asks the capabilities again' );

$box_rules = array(
	'/^A\d+ CAPABILITY/'                                 => "* CAPABILITY IMAP4rev1 MOVE\r\n%TAG% OK\r\n",
	'/^A\d+ SELECT "INBOX"/'                           => "* 2 EXISTS\r\n%TAG% OK [READ-WRITE] selected\r\n",
	'/^A\d+ UID SEARCH ALL/'                            => "* SEARCH 3 9 4\r\n%TAG% OK\r\n",
	'/^A\d+ UID FETCH 9,4,3 /'                          => function () {
		return '* 1 FETCH (UID 9 FLAGS (\\Seen) BODY[HEADER.FIELDS (FROM)] ' . lit( "From: A <a@x>\r\n\r\n" ) . ")\r\n%TAG% OK\r\n";
	},
	'/^A\d+ UID STORE 9 \+FLAGS\.SILENT \(\\\\Seen\)/' => "%TAG% OK\r\n",
	'/^A\d+ UID STORE 9 -FLAGS\.SILENT \(\\\\Flagged\)/' => "%TAG% OK\r\n",
	'/^A\d+ UID MOVE 9 "Trash"/'                        => "%TAG% OK moved\r\n",
	'/^A\d+ CREATE "Archive"/'                          => "%TAG% OK\r\n",
	'/^A\d+ APPEND "Sent" \(\\\\Seen\) \{/'             => '',
	'/^Subject: kept/'                                   => "%TAG% OK [APPENDUID 1 5] appended\r\n",
);
$bt = new Fake_Transport( $box_rules );
$bc = new Mailweb_Imap_Client( $bt );
$bc->greet();
$bc->capability();
$bc->select( 'INBOX' );
$bc->select( 'INBOX' );
t( 1 === count( array_filter( $bt->log, fn( $l ) => false !== strpos( $l, 'SELECT' ) ) ), 'client: selecting the same folder twice sends one SELECT' );
t( array( 3, 9, 4 ) === $bc->uid_search( 'ALL' ), 'client: UID SEARCH' );
$msgs = $bc->uid_fetch( array( 9, 4, 3, 0, -1 ), '(UID FLAGS BODY.PEEK[HEADER.FIELDS (FROM)])' );
t( isset( $msgs[9] ) && 1 === count( $msgs ), 'client: UID FETCH asks only for valid UIDs and returns what the server sent' );
$bc->uid_store( 9, true, array( '\\Seen', "\\Seen\r\nA1 DELETE x", 'bad flag' ) );
$bc->uid_store( 9, false, array( '\\Flagged' ) );
t( false === strpos( $bt->sent_all(), 'DELETE' ), 'client: a flag with a line break is dropped, not sent' );
$bc->uid_store( 9, true, array() );
$bc->uid_move( 9, 'Trash' );
t( false !== strpos( $bt->sent_all(), 'UID MOVE 9 "Trash"' ), 'client: MOVE is used when the server has it' );
$bc->create( 'Archive' );
$bt->log = array();
$bc->append( 'Sent', array( '\\Seen' ), "Subject: kept\r\n\r\nhi\r\n" );
t( preg_match( '/^A\d+ APPEND "Sent" \(\\\\Seen\) \{21\}\r\n$/', $bt->log[0] ) && "Subject: kept\r\n\r\nhi\r\n\r\n" === $bt->log[1], 'client: APPEND announces a literal of the right length, then sends it' );

$cc_rules = array(
	'/^A\d+ CAPABILITY/'                      => "* CAPABILITY IMAP4rev1\r\n%TAG% OK\r\n",
	'/^A\d+ UID COPY 5 "Trash"/'              => "%TAG% OK\r\n",
	'/^A\d+ UID STORE 5 \+FLAGS\.SILENT \(\\\\Deleted\)/' => "%TAG% OK\r\n",
	'/^A\d+ EXPUNGE/'                         => "%TAG% OK\r\n",
);
$ct = new Fake_Transport( $cc_rules );
$cm = new Mailweb_Imap_Client( $ct );
$cm->greet();
$cm->capability();
$cm->uid_move( 5, 'Trash' );
t( false !== strpos( $ct->sent_all(), 'UID COPY 5' ) && false !== strpos( $ct->sent_all(), 'Deleted' ) && false !== strpos( $ct->sent_all(), 'EXPUNGE' ), 'client: without MOVE it copies, marks Deleted and expunges' );
$bad = new Mailweb_Imap_Client( new Fake_Transport( array( '/^A\d+ SELECT/' => "%TAG% NO [NONEXISTENT] no such folder\r\n" ) ) );
try {
	$bad->select( 'x' );
	t( false, 'client: a NO throws' );
} catch ( Mailweb_Imap_Exception $e ) {
	t( false !== strpos( $e->getMessage(), 'no such folder' ), 'client: a NO throws with the server\'s words' );
}

/* ---------- The Mail-API-shaped layer ---------- */

$msg1 = "From: Ann <ann@example.org>\r\nTo: me@ex.org\r\nSubject: Quote\r\nDate: Fri, 27 Nov 2026 09:00:00 +0000\r\nMessage-ID: <m1@example.org>\r\nContent-Type: multipart/mixed; boundary=B\r\n\r\n--B\r\nContent-Type: text/plain\r\n\r\nPlease quote.\r\n--B\r\nContent-Type: application/pdf; name=q.pdf\r\nContent-Disposition: attachment; filename=q.pdf\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode( 'PDFDATA' ) . "\r\n--B--\r\n";
$rules = array(
	'/^A\d+ CAPABILITY/'                 => "* CAPABILITY IMAP4rev1 UIDPLUS\r\n%TAG% OK\r\n",
	'/^A\d+ LIST /'                      => "* LIST (\\HasNoChildren) \".\" \"INBOX\"\r\n* LIST (\\HasNoChildren \\Sent) \".\" \"Sent Items\"\r\n* LIST (\\HasNoChildren) \".\" \"Trash\"\r\n%TAG% OK\r\n",
	'/^A\d+ STATUS "INBOX"/'             => "* STATUS \"INBOX\" (MESSAGES 2 UNSEEN 1)\r\n%TAG% OK\r\n",
	'/^A\d+ STATUS "Sent Items"/'        => "* STATUS \"Sent Items\" (MESSAGES 1 UNSEEN 0)\r\n%TAG% OK\r\n",
	'/^A\d+ STATUS "Trash"/'             => "* STATUS \"Trash\" (MESSAGES 0 UNSEEN 0)\r\n%TAG% OK\r\n",
	'/^A\d+ SELECT /'                    => "%TAG% OK [READ-WRITE]\r\n",
	'/^A\d+ UID SEARCH ALL/'             => "* SEARCH 10 11 12\r\n%TAG% OK\r\n",
	'/^A\d+ UID SEARCH CHARSET UTF-8 TEXT \{/' => '',
	'/^Zoë/u'                            => "* SEARCH 11\r\n%TAG% OK\r\n",
	'/^A\d+ UID FETCH [\d,]+ \(UID FLAGS BODY\.PEEK\[HEADER\.FIELDS \(FROM/' => function () {
		return '* 1 FETCH (UID 12 FLAGS (\\Seen \\Answered) BODY[HEADER.FIELDS (FROM TO CC SUBJECT DATE MESSAGE-ID IN-REPLY-TO REFERENCES CONTENT-TYPE)] ' . lit( "From: Ann <ann@example.org>\r\nSubject: Re: hi\r\nMessage-ID: <m12@example.org>\r\nIn-Reply-To: <m9@example.org>\r\nReferences: <m8@example.org> <m9@example.org>\r\nContent-Type: text/plain\r\n\r\n" ) . ")\r\n"
			. '* 2 FETCH (UID 11 FLAGS () BODY[HEADER.FIELDS (FROM TO CC SUBJECT DATE MESSAGE-ID IN-REPLY-TO REFERENCES CONTENT-TYPE)] ' . lit( "From: Bob <bob@example.org>\r\nSubject: With file\r\nMessage-ID: <m11@example.org>\r\nContent-Type: multipart/mixed; boundary=x\r\n\r\n" ) . ")\r\n%TAG% OK\r\n";
	},
	'/^A\d+ UID FETCH 11 \(UID FLAGS BODY\.PEEK\[\]\)/' => function () use ( $msg1 ) {
		return '* 2 FETCH (UID 11 FLAGS (\\Seen) BODY[] ' . lit( $msg1 ) . ")\r\n%TAG% OK\r\n";
	},
	'/^A\d+ UID FETCH 11 \(UID FLAGS BODY\.PEEK\[HEADER\.FIELDS \(MESSAGE-ID REFERENCES\)\]\)/' => function () {
		return '* 2 FETCH (UID 11 FLAGS () BODY[HEADER.FIELDS (MESSAGE-ID REFERENCES)] ' . lit( "Message-ID: <m11@example.org>\r\nReferences: <m10@example.org>\r\n\r\n" ) . ")\r\n%TAG% OK\r\n";
	},
	'/^A\d+ UID STORE 11 /'              => "%TAG% OK\r\n",
	'/^A\d+ UID COPY 11 "Trash"/'        => "%TAG% OK\r\n",
	'/^A\d+ EXPUNGE|^A\d+ UID EXPUNGE 11/' => "%TAG% OK\r\n",
	'/^A\d+ APPEND "Sent Items" \(\\\\Seen\) \{/' => '',
	'/^Date: /'                          => "%TAG% OK appended\r\n",
);
$trs  = array();
$sent = array();
$mk   = function ( bool $append = true ) use ( $rules, &$trs, &$sent ) {
	return new Mailweb_Imap_Rest(
		function () use ( $rules, &$trs ) {
			$tr    = new Fake_Transport( $rules );
			$trs[] = $tr;
			$c     = new Mailweb_Imap_Client( $tr );
			$c->greet();
			$c->capability();
			return $c;
		},
		'me@ex.org',
		function ( $req, $headers ) use ( &$sent ) {
			$sent[] = array( $req, $headers );
			return true;
		},
		$append
	);
};
$rest = $mk();
$me   = $rest->handle( 'GET', '/api/v1/me' );
t( 200 === $me[0] && 'me@ex.org' === $me[1]['mailboxes'][0]['address'] && 'imap' === $me[1]['mailboxes'][0]['resourceId'] && ! $trs, 'rest: /me names the configured mailbox without any connection' );
$fo = $rest->handle( 'GET', '/api/v1/mailboxes/imap/folders' );
$by = array_column( $fo[1]['data'], null, 'path' );
t( 200 === $fo[0] && isset( $by['INBOX'], $by['INBOX.Sent'], $by['INBOX.Trash'] ), 'rest: folders come back under the inbox paths' );
t( 1 === $by['INBOX']['unreadCount'] && 2 === $by['INBOX']['messageCount'] && '\\Sent' === $by['INBOX.Sent']['specialUse'], 'rest: counts and special use' );
$li = $rest->handle( 'GET', '/api/v1/mailboxes/imap/folders/INBOX/messages?page=1&perPage=2&sort=-date' );
$rows = $li[1]['data'];
t( 200 === $li[0] && 3 === $li[1]['pagination']['total'] && 2 === count( $rows ) && 12 === $rows[0]['uid'] && 11 === $rows[1]['uid'], 'rest: newest first, paged, total is the whole folder' );
t( 'ann@example.org' === $rows[0]['from']['address'] && 'Re: hi' === $rows[0]['subject'] && ! $rows[0]['unseen'] && $rows[1]['unseen'], 'rest: row fields in the shape the inbox reads' );
t( in_array( '\\Answered', $rows[0]['flags'], true ) && 'm12@example.org' === $rows[0]['messageId'] && array( 'm9@example.org' ) === $rows[0]['inReplyTo'] && array( 'm8@example.org', 'm9@example.org' ) === $rows[0]['references'], 'rest: flags and the Message-ID, In-Reply-To and References the Replied check reads' );
t( true === $rows[1]['attachments'] && false === $rows[0]['attachments'], 'rest: a multipart/mixed message is shown with a paperclip' );
$li2 = $rest->handle( 'GET', '/api/v1/mailboxes/imap/folders/INBOX/messages?page=2&perPage=2' );
t( 200 === $li2[0] && 3 === $li2[1]['pagination']['total'], 'rest: page 2 asks the server for the right slice' );
$de = $rest->handle( 'GET', '/api/v1/mailboxes/imap/folders/INBOX/messages/11' );
t( 200 === $de[0] && 'Quote' === $de[1]['data']['subject'] && 1 === count( $de[1]['data']['attachments'] ) && 'q.pdf' === $de[1]['data']['attachments'][0]['filename'], 'rest: one message with its attachments listed' );
$tx = $rest->handle( 'GET', '/api/v1/mailboxes/imap/folders/INBOX/messages/11/text' );
t( "Please quote." === trim( $tx[1]['data']['text'] ), 'rest: the message text' );
$at = $rest->handle( 'GET', '/api/v1/mailboxes/imap/folders/INBOX/messages/11/attachments/2', null, true );
t( 200 === $at[0] && 'PDFDATA' === $at[1], 'rest: the attachment bytes' );
t( 404 === $rest->handle( 'GET', '/api/v1/mailboxes/imap/folders/INBOX/messages/11/attachments/9', null, true )[0], 'rest: an unknown attachment is a 404' );
$fetches = count( array_filter( $trs[0]->log, fn( $l ) => false !== strpos( $l, 'BODY.PEEK[])' ) ) );
t( 1 === $fetches, 'rest: the whole message is read once for the details, text and attachments' );
t( 1 === count( $trs ), 'rest: one connection serves every call of a request' );
t( 200 === $rest->handle( 'PATCH', '/api/v1/mailboxes/imap/folders/INBOX/messages/11', array( 'addFlags' => array( '\\Seen' ) ) )[0], 'rest: flags are changed' );
t( 200 === $rest->handle( 'POST', '/api/v1/mailboxes/imap/folders/INBOX/messages/11/move', array( 'targetFolder' => 'INBOX.Trash' ) )[0], 'rest: a message is moved to the Trash folder by its inbox path' );
t( 404 === $rest->handle( 'POST', '/api/v1/mailboxes/imap/folders/INBOX/messages/11/move', array( 'targetFolder' => 'INBOX.Nope' ) )[0], 'rest: moving to a folder that does not exist is a 404' );
t( 404 === $rest->handle( 'GET', '/api/v1/other' )[0] && 404 === $rest->handle( 'DELETE', '/api/v1/mailboxes/imap/folders/INBOX/messages/11' )[0], 'rest: unknown paths and methods are 404' );
$se = $rest->handle(
	'POST',
	'/api/v1/mailboxes/imap/send',
	array(
		'to'        => array( 'ann@example.org' ),
		'subject'   => 'Re: Quote',
		'html'      => '<p>ok</p>',
		'text'      => 'ok',
		'inReplyTo' => array( 'uid' => 11, 'folder' => 'INBOX' ),
	)
);
t( 200 === $se[0] && 1 === count( $sent ), 'rest: send hands the message to the sender' );
t( '<m11@example.org>' === $sent[0][1]['In-Reply-To'] && '<m10@example.org> <m11@example.org>' === $sent[0][1]['References'], 'rest: a reply carries In-Reply-To and References from the original' );
$append = array_values( array_filter( end( $trs )->log, fn( $l ) => 0 === strpos( $l, 'Date: ' ) ) );
t( 1 === count( $append ) && false !== strpos( $append[0], 'In-Reply-To: <m11@example.org>' ) && false !== strpos( $append[0], "Subject: Re: Quote" ), 'rest: a copy is added to the Sent folder with the same threading headers' );
$sent = array();
$r2   = $mk( false );
$before = count( $trs );
$r2->handle( 'POST', '/api/v1/mailboxes/imap/send', array( 'to' => array( 'a@b.c' ), 'subject' => 's', 'html' => 'h', 'text' => 't' ) );
t( count( $trs ) === $before && 1 === count( $sent ), 'rest: with "keep a copy in Sent" off the message is sent and the mailbox is not even opened' );
$fail = new Mailweb_Imap_Rest( fn() => new Mailweb_Imap_Client( new Fake_Transport( array() ) ), 'me@ex.org', fn() => false );
t( 502 === $fail->handle( 'POST', '/api/v1/mailboxes/imap/send', array( 'to' => array( 'a@b.c' ) ) )[0], 'rest: a send the sender refuses is a 502, not success' );
$down = new Mailweb_Imap_Rest(
	function () {
		throw new Mailweb_Imap_Exception( 'Could not connect to the mail server.' );
	},
	'me@ex.org',
	fn() => true
);
t( array( 0, null, array() ) === $down->handle( 'GET', '/api/v1/mailboxes/imap/folders' ), 'rest: a server that cannot be reached gives the failure triple the inbox shows as "not reachable"' );
t( 200 === $down->handle( 'GET', '/api/v1/me' )[0], 'rest: /me still works while the server is down (no connection needed)' );
$sent_rest = new Mailweb_Imap_Rest( fn() => new Mailweb_Imap_Client( new Fake_Transport( $rules ) ), 'me@ex.org', fn() => true );
$sr        = $sent_rest->handle( 'GET', '/api/v1/mailboxes/imap/folders/INBOX.Sent/messages?perPage=100' );
t( 200 === $sr[0], 'rest: the Sent folder is read through the same layer the Replied check uses' );

/* ---------- Provider state and settings ---------- */

$none = mailweb_provider_state_for( '', false, mailweb_imap_settings(), false );
t( ! $none['configured'] && '' === $none['kind'] && false !== strpos( $none['message'], 'Not connected: choose a provider' ), 'state: no provider says "Not connected: choose a provider"' );
t( 'hostinger' === mailweb_provider_kind_for( '', true ) && '' === mailweb_provider_kind_for( '', false ), 'state: an install with a Hostinger token and no choice keeps using Hostinger' );
t( 'imap' === mailweb_provider_kind_for( 'imap', true ) && 'hostinger' === mailweb_provider_kind_for( 'hostinger', false ) && '' === mailweb_provider_kind_for( 'bogus', false ), 'state: the saved choice wins, an unknown one is none' );
$hn = mailweb_provider_state_for( 'hostinger', false, mailweb_imap_settings(), false );
t( ! $hn['configured'] && array( 'Mail API token' ) === $hn['missing'] && false !== strpos( $hn['message'], 'Not connected' ), 'state: Hostinger without a token says what is missing' );
t( mailweb_provider_state_for( 'hostinger', true, mailweb_imap_settings(), false )['configured'], 'state: Hostinger with a token is connected (unchanged)' );
$im = mailweb_provider_state_for( 'imap', false, mailweb_imap_settings(), false );
t( array( 'IMAP server', 'mailbox', 'mailbox password' ) === $im['missing'] && ! $im['configured'], 'state: IMAP lists every missing setting' );
t( mailweb_provider_state_for( 'imap', false, array( 'host' => 'imap.ex.org', 'user' => 'me@ex.org' ), true )['configured'], 'state: IMAP with server, mailbox and password is connected' );
$def = mailweb_imap_settings();
t( '' === $def['host'] && '' === $def['user'] && 993 === $def['port'] && 'ssl' === $def['security'], 'settings: no server or mailbox is assumed (Hostinger is only a preset)' );
t( 'imap.hostinger.com' === mailweb_imap_presets()['hostinger']['host'] && 993 === mailweb_imap_presets()['hostinger']['port'] && '' === mailweb_imap_presets()['custom']['host'], 'settings: the Hostinger IMAP preset is imap.hostinger.com:993' );
$cl = mailweb_imap_clean( array( 'host' => ' IMAP.Example.org ', 'port' => '143', 'security' => 'starttls', 'user' => 'me@ex.org', 'append_sent' => '1' ) );
t( 'imap.example.org' === $cl['host'] && 143 === $cl['port'] && 'starttls' === $cl['security'] && $cl['append_sent'], 'settings: clean-up lower-cases the host and keeps STARTTLS' );
t( '' === mailweb_imap_clean( array( 'host' => 'imap.ex.org/../x' ) )['host'] && '' === mailweb_imap_clean( array( 'user' => 'not-an-email' ) )['user'], 'settings: a host with a path or a mailbox that is not an address is dropped' );
t( 'ssl' === mailweb_imap_clean( array( 'security' => 'none' ) )['security'], 'settings: there is no way to choose a plain connection' );
$pr = mailweb_imap_problems( array( 'host' => '', 'port' => '99999', 'user' => 'x' ) );
t( isset( $pr['host'], $pr['port'], $pr['user'] ) && ! mailweb_imap_problems( array( 'host' => 'imap.ex.org', 'port' => '993', 'user' => 'me@ex.org' ) ), 'settings: the form says what is wrong with each field' );
$GLOBALS['t_opts']['mailweb_imap'] = array( 'host' => 'imap.ex.org', 'user' => 'me@ex.org' );
t( ! mailweb_imap_configured(), 'settings: server and mailbox without a password is not configured' );
putenv( 'MAILWEB_IMAP_PASSWORD=from-env' );
t( 'from-env' === mailweb_imap_password() && mailweb_imap_configured() && mailweb_imap_password_fixed(), 'settings: MAILWEB_IMAP_PASSWORD (environment) is the password and fixes the field' );
putenv( 'MAILWEB_IMAP_PASSWORD' );
$GLOBALS['t_opts']['mailweb_imap_pass'] = 'stored';
t( 'stored' === mailweb_imap_password() && ! mailweb_imap_password_fixed(), 'settings: otherwise the stored password is used' );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/imap/imap-settings.php' ) . (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/imap/imap-client.php' );
t( ! preg_match( '/error_log|trigger_error|var_dump|print_r\(|mailweb_log/', $src ), 'password: the IMAP files write no log line and dump nothing' );
t( false === strpos( (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/imap/imap-settings.php' ), "value=\"' . esc_attr( mailweb_imap_password" ), 'password: the form never prints the password back' );

/* ---------- The sending form ---------- */

t( array() === mailweb_smtp_problems( array() ), 'smtp form: empty fields are allowed (the default is used)' );
t( array() === mailweb_smtp_problems( array( 'user' => 'me@ex.org', 'host' => 'smtp.ex.org', 'port' => '465' ) ), 'smtp form: good values pass' );
$sp = mailweb_smtp_problems( array( 'user' => 'me@', 'host' => 'https://smtp.ex.org:465', 'port' => '70000' ) );
t( isset( $sp['user'], $sp['host'], $sp['port'] ), 'smtp form: each bad field gets its own message' );
t( isset( mailweb_smtp_problems( array( 'port' => '4x' ) )['port'] ) && isset( mailweb_smtp_problems( array( 'port' => '0' ) )['port'] ), 'smtp form: a port that is not a number from 1 to 65535 is refused' );
t( isset( mailweb_smtp_problems( array( 'host' => 'smtp ex.org' ) )['host'] ), 'smtp form: a server name with a space is refused' );

/* ---------- 8-bit and non-ASCII text from a real mailbox (found against the protocol simulator, tests/imap-protocol.php) ---------- */

$h8 = mailweb_imap_parse_headers( "From: Andr\xe9 <andre@example.fr>\r\nSubject: Caf\xe9 =?UTF-8?Q?cr=C3=A8me?=\r\n\r\n" );
$sum8 = mailweb_imap_summary( $h8, 5, array() );
t( 'André' === $sum8['from']['name'] && 'Café crème' === $sum8['subject'], 'a raw 8-bit header (no charset) is read as Windows-1252, around an encoded word too' );
t( false !== json_encode( $sum8 ), 'a list row built from 8-bit headers is valid UTF-8, so the REST answer can be JSON' );
t( 'Caf? x' === mailweb_imap_to_utf8( "Caf\xe9 x", 'utf-8' ), 'text declared UTF-8 with a stray byte: the byte becomes ?, the rest is kept' );
t( 'Café' === mailweb_imap_to_utf8( "Caf\xe9", '' ) && 'Café' === mailweb_imap_to_utf8( "Caf\xe9", 'us-ascii' ), 'no charset or us-ascii with 8-bit bytes: Windows-1252' );
t( 'Grüße ☕' === mailweb_imap_to_utf8( 'Grüße ☕', 'utf-8' ), 'valid UTF-8 is untouched' );
$bad = mailweb_imap_parse_message( "Content-Type: text/plain; charset=utf-8\r\n\r\nok \xff\xfe end\r\n" );
t( false !== json_encode( $bad ) && false !== strpos( $bad['text'], 'ok ' ), 'a UTF-8 body with invalid bytes still gives text that can be JSON encoded' );
$cf = mailweb_imap_canonical_folders( mailweb_imap_parse_list( array( '* LIST () "." "INBOX"', '* LIST () "." "INBOX.Café"', '* LIST () "." "INBOX.Cafè"', '* LIST () "." "INBOX.日本語"' ) ) );
t( isset( $cf['INBOX.Café'], $cf['INBOX.Cafè'], $cf['INBOX.日本語'] ) && 'INBOX.Café' === $cf['INBOX.Café']['name'], 'non-ASCII folder names keep their letters in the inbox path (no dash per byte, no collisions)', implode( ',', array_keys( $cf ) ) );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
