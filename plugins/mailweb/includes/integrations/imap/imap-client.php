<?php
/**
 * A small IMAP client for MailWeb's generic IMAP provider (PHP streams, TLS), and the layer that answers the inbox's
 * Mail-API-shaped requests from an IMAP mailbox.
 *
 * - Mailweb_Imap_Transport: the line-and-bytes channel. The stream transport is the only one that touches the network;
 *   tests use a scripted one with canned server text.
 * - Mailweb_Imap_Client: LOGIN, CAPABILITY, STARTTLS, LIST, STATUS, SELECT, UID SEARCH, UID FETCH, UID STORE, UID MOVE
 *   (or COPY + delete), CREATE, APPEND, LOGOUT. It never writes a command, a password or a message to any log; errors
 *   carry the server's own words, never what was sent.
 * - Mailweb_Imap_Rest: turns "GET /api/v1/mailboxes/{id}/folders/{folder}/messages" and its siblings into IMAP and
 *   back into the same shapes, so no call site in the inbox changes. Folders are named INBOX, INBOX.Sent, INBOX.Junk,
 *   INBOX.Trash and INBOX.Archive whatever the server calls them (imap-parse.php).
 *
 * ext-imap is not used: it is unbundled from current PHP, and one tested path is better than two. See PENDING.md.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** An IMAP failure: the connection, the login or a NO/BAD answer. The message never contains what was sent. */
class Mailweb_Imap_Exception extends RuntimeException {}

/** The channel to an IMAP server. */
interface Mailweb_Imap_Transport {

	/** One line with its CRLF, or null when the connection is closed or times out. */
	public function read_line(): ?string;

	/**
	 * Exactly $n bytes (fewer only when the connection ends).
	 *
	 * @param int $n Bytes.
	 */
	public function read_bytes( int $n ): string;

	/**
	 * Send bytes.
	 *
	 * @param string $data Bytes.
	 */
	public function write( string $data ): bool;

	/** Start TLS on an open plain connection (after STARTTLS). */
	public function starttls(): bool;

	/** Close. */
	public function close(): void;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- a raw TCP/TLS socket to the mail server: WordPress has no wrapper for it.

/** The real transport: a TCP stream, TLS from the first byte (port 993) or after STARTTLS. */
final class Mailweb_Imap_Stream implements Mailweb_Imap_Transport {

	/** @var resource|null */
	private $fp;

	/**
	 * Open a connection. The certificate and host name are always checked.
	 *
	 * @param string $host    Server.
	 * @param int    $port    Port.
	 * @param bool   $implicit TLS from the first byte.
	 * @param int    $timeout Seconds.
	 * @throws Mailweb_Imap_Exception When the server cannot be reached.
	 */
	public function __construct( private string $host, int $port, bool $implicit, int $timeout = 15 ) {
		$ctx = stream_context_create(
			array(
				'ssl' => array(
					'verify_peer'       => true,
					'verify_peer_name'  => true,
					'peer_name'         => $host,
					'SNI_enabled'       => true,
					'allow_self_signed' => false,
				),
			)
		);
		$errno = 0;
		$err   = '';
		$fp    = @stream_socket_client( ( $implicit ? 'ssl://' : 'tcp://' ) . $host . ':' . $port, $errno, $err, $timeout, STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! is_resource( $fp ) ) {
			throw new Mailweb_Imap_Exception( 'Could not connect to the mail server.' );
		}
		stream_set_timeout( $fp, $timeout );
		$this->fp = $fp;
	}

	/** {@inheritDoc} */
	public function read_line(): ?string {
		if ( ! is_resource( $this->fp ) ) {
			return null;
		}
		$l = fgets( $this->fp, 1048576 );
		return false === $l ? null : $l;
	}

	/** {@inheritDoc} */
	public function read_bytes( int $n ): string {
		$out = '';
		while ( strlen( $out ) < $n && is_resource( $this->fp ) && ! feof( $this->fp ) ) {
			$c = fread( $this->fp, min( 65536, $n - strlen( $out ) ) );
			if ( false === $c || '' === $c ) {
				break;
			}
			$out .= $c;
		}
		return $out;
	}

	/** {@inheritDoc} */
	public function write( string $data ): bool {
		if ( ! is_resource( $this->fp ) ) {
			return false;
		}
		$len = strlen( $data );
		for ( $sent = 0; $sent < $len; ) {
			$w = fwrite( $this->fp, substr( $data, $sent ) );
			if ( false === $w || 0 === $w ) {
				return false;
			}
			$sent += $w;
		}
		return true;
	}

	/** {@inheritDoc} */
	public function starttls(): bool {
		return is_resource( $this->fp ) && true === @stream_socket_enable_crypto( $this->fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/** {@inheritDoc} */
	public function close(): void {
		if ( is_resource( $this->fp ) ) {
			fclose( $this->fp );
		}
		$this->fp = null;
	}
}

// phpcs:enable WordPress.WP.AlternativeFunctions

/** The IMAP conversation. */
final class Mailweb_Imap_Client {

	/** @var int Command counter for tags. */
	private int $n = 0;

	/** @var string[] Capabilities, upper case. */
	private array $caps = array();

	/** @var string The folder now selected ('' for none). */
	private string $selected = '';

	/**
	 * @param Mailweb_Imap_Transport $tr Channel.
	 */
	public function __construct( private Mailweb_Imap_Transport $tr ) {}

	/**
	 * Read the server's greeting.
	 *
	 * @throws Mailweb_Imap_Exception When it is not an OK or PREAUTH.
	 */
	public function greet(): void {
		$l = $this->tr->read_line();
		if ( null === $l || ! preg_match( '/^\* (OK|PREAUTH)\b/i', $l ) ) {
			throw new Mailweb_Imap_Exception( 'The mail server did not greet us.' );
		}
		if ( preg_match( '/\[CAPABILITY ([^\]]+)\]/i', $l, $m ) ) {
			$this->caps = preg_split( '/\s+/', strtoupper( trim( $m[1] ) ) ) ?: array();
		}
	}

	/**
	 * Does the server announce a capability?
	 *
	 * @param string $c Name, e.g. MOVE.
	 */
	public function has( string $c ): bool {
		return in_array( strtoupper( $c ), $this->caps, true );
	}

	/** Ask for the capabilities. */
	public function capability(): void {
		$r = $this->command( 'CAPABILITY' );
		foreach ( $r['untagged'] as $u ) {
			if ( preg_match( '/^\* CAPABILITY (.*)$/i', $u, $m ) ) {
				$this->caps = preg_split( '/\s+/', strtoupper( trim( $m[1] ) ) ) ?: array();
			}
		}
	}

	/**
	 * Upgrade a plain connection to TLS.
	 *
	 * @throws Mailweb_Imap_Exception When the server or the handshake refuses.
	 */
	public function starttls(): void {
		$this->command( 'STARTTLS' );
		if ( ! $this->tr->starttls() ) {
			throw new Mailweb_Imap_Exception( 'The secure connection could not be started.' );
		}
		$this->caps = array();
		$this->capability();
	}

	/**
	 * Log in. The password is sent as a quoted string and kept nowhere.
	 *
	 * @param string $user Mailbox.
	 * @param string $pass Password.
	 * @throws Mailweb_Imap_Exception With a fixed message when the server refuses.
	 */
	public function login( string $user, string $pass ): void {
		try {
			$this->command( 'LOGIN ' . mailweb_imap_quote( $user ) . ' ' . mailweb_imap_quote( $pass ) );
		} catch ( Mailweb_Imap_Exception $e ) {
			throw new Mailweb_Imap_Exception( 'The mail server refused the login. Check the mailbox and password.' );
		}
		$this->capability();
	}

	/**
	 * One command and its answer. Parts are strings, or [ 'literal' => bytes ] sent as an IMAP literal.
	 *
	 * @param string|array<int, string|array{literal: string}> $parts The command, without the tag.
	 * @return array{status: string, text: string, untagged: string[]}
	 * @throws Mailweb_Imap_Exception On a NO or BAD answer, or a lost connection.
	 */
	public function command( $parts ): array {
		$tag   = 'A' . sprintf( '%04d', ++$this->n );
		$parts = is_array( $parts ) ? $parts : array( $parts );
		$out   = $tag . ' ';
		foreach ( $parts as $p ) {
			if ( is_array( $p ) ) {
				$lit = (string) $p['literal'];
				if ( ! $this->tr->write( $out . '{' . strlen( $lit ) . "}\r\n" ) ) {
					throw new Mailweb_Imap_Exception( 'The connection to the mail server was lost.' );
				}
				$l = $this->tr->read_line();
				if ( null === $l || '+' !== substr( $l, 0, 1 ) ) {
					throw new Mailweb_Imap_Exception( 'The mail server refused the message.' );
				}
				$out = $lit;
			} else {
				$out .= $p;
			}
		}
		if ( ! $this->tr->write( $out . "\r\n" ) ) {
			throw new Mailweb_Imap_Exception( 'The connection to the mail server was lost.' );
		}
		return $this->read_response( $tag );
	}

	/**
	 * Read until the tagged line. Literals are kept inside their line as `{n}\r\n<bytes>`.
	 *
	 * @param string $tag Command tag.
	 * @return array{status: string, text: string, untagged: string[]}
	 * @throws Mailweb_Imap_Exception On NO, BAD or a lost connection.
	 */
	private function read_response( string $tag ): array {
		$untagged = array();
		while ( true ) {
			$line = $this->tr->read_line();
			if ( null === $line ) {
				throw new Mailweb_Imap_Exception( 'The connection to the mail server was lost.' );
			}
			while ( preg_match( '/\{(\d+)\}\r?\n$/', $line, $m ) ) {
				if ( (int) $m[1] > 104857600 ) {
					throw new Mailweb_Imap_Exception( 'The mail server sent a message that is too large.' );
				}
				$line .= $this->tr->read_bytes( (int) $m[1] );
				$more  = $this->tr->read_line();
				if ( null === $more ) {
					throw new Mailweb_Imap_Exception( 'The connection to the mail server was lost.' );
				}
				$line .= $more;
			}
			if ( 0 === strpos( $line, $tag . ' ' ) ) {
				if ( ! preg_match( '/^' . preg_quote( $tag, '/' ) . ' (OK|NO|BAD)\b\s*(.*?)\r?\n?$/is', $line, $m ) ) {
					throw new Mailweb_Imap_Exception( 'The mail server sent an answer MailWeb cannot read.' );
				}
				$st = strtoupper( $m[1] );
				if ( 'OK' !== $st ) {
					throw new Mailweb_Imap_Exception( esc_html( 'The mail server said: ' . ( '' !== $m[2] ? preg_replace( '/[^\x20-\x7e]/', '', $m[2] ) : $st ) ) );
				}
				return array( 'status' => $st, 'text' => $m[2], 'untagged' => $untagged );
			}
			if ( '*' === ( $line[0] ?? '' ) ) {
				$untagged[] = rtrim( $line, "\r\n" );
			}
		}
	}

	/**
	 * The server's folders.
	 *
	 * @return array<int, array{name: string, delimiter: string, flags: string[]}>
	 */
	public function list_folders(): array {
		return mailweb_imap_parse_list( $this->command( 'LIST "" "*"' )['untagged'] );
	}

	/**
	 * Message and unread counts of a folder.
	 *
	 * @param string $name Folder.
	 * @return array{messages: int, unseen: int}
	 */
	public function status( string $name ): array {
		return mailweb_imap_parse_status( $this->command( 'STATUS ' . mailweb_imap_mailbox_arg( $name ) . ' (MESSAGES UNSEEN)' )['untagged'] );
	}

	/**
	 * Open a folder.
	 *
	 * @param string $name Folder.
	 */
	public function select( string $name ): void {
		if ( $this->selected === $name ) {
			return;
		}
		$this->selected = '';
		$this->command( 'SELECT ' . mailweb_imap_mailbox_arg( $name ) );
		$this->selected = $name;
	}

	/**
	 * UIDs matching search keys in the selected folder.
	 *
	 * @param string|array<int, string|array{literal: string}> $criteria Search keys.
	 * @return int[]
	 */
	public function uid_search( $criteria ): array {
		$parts = is_array( $criteria ) ? $criteria : array( $criteria );
		array_unshift( $parts, 'UID SEARCH ' );
		return mailweb_imap_parse_search( $this->command( $parts )['untagged'] );
	}

	/**
	 * Fetch items for UIDs of the selected folder.
	 *
	 * @param int[]  $uids  UIDs.
	 * @param string $items Fetch items, e.g. "(UID FLAGS BODY.PEEK[])".
	 * @return array<int, array<string, mixed>> From mailweb_imap_parse_fetch().
	 */
	public function uid_fetch( array $uids, string $items ): array {
		$uids = array_values( array_filter( array_map( 'intval', $uids ), static fn( $u ) => $u > 0 ) );
		if ( ! $uids ) {
			return array();
		}
		return mailweb_imap_parse_fetch( $this->command( 'UID FETCH ' . implode( ',', $uids ) . ' ' . $items )['untagged'] );
	}

	/**
	 * Add or remove flags on one message. Flags that are not plain words are dropped.
	 *
	 * @param int      $uid   UID.
	 * @param bool     $add   True to add, false to remove.
	 * @param string[] $flags Flags.
	 */
	public function uid_store( int $uid, bool $add, array $flags ): void {
		$flags = array_values( array_filter( $flags, static fn( $f ) => (bool) preg_match( '/^[\\\\$]?[A-Za-z0-9_-]+$/', (string) $f ) ) );
		if ( $uid < 1 || ! $flags ) {
			return;
		}
		$this->command( 'UID STORE ' . $uid . ' ' . ( $add ? '+' : '-' ) . 'FLAGS.SILENT (' . implode( ' ', $flags ) . ')' );
	}

	/**
	 * Move one message to another folder (MOVE when the server has it, else COPY, mark deleted and expunge).
	 *
	 * @param int    $uid  UID in the selected folder.
	 * @param string $dest Destination folder.
	 */
	public function uid_move( int $uid, string $dest ): void {
		if ( $this->has( 'MOVE' ) ) {
			$this->command( 'UID MOVE ' . $uid . ' ' . mailweb_imap_mailbox_arg( $dest ) );
			return;
		}
		$this->command( 'UID COPY ' . $uid . ' ' . mailweb_imap_mailbox_arg( $dest ) );
		$this->command( 'UID STORE ' . $uid . ' +FLAGS.SILENT (\\Deleted)' );
		$this->command( $this->has( 'UIDPLUS' ) ? 'UID EXPUNGE ' . $uid : 'EXPUNGE' );
	}

	/**
	 * Remove one message for good: mark it deleted and expunge only that UID. Without UIDPLUS the server would expunge every
	 * message marked deleted in the folder, so this returns false and does nothing.
	 *
	 * @param int $uid UID in the selected folder.
	 * @return bool Whether it was removed.
	 */
	public function uid_delete( int $uid ): bool {
		if ( $uid < 1 || ! $this->has( 'UIDPLUS' ) ) {
			return false;
		}
		$this->command( 'UID STORE ' . $uid . ' +FLAGS.SILENT (\\Deleted)' );
		$this->command( 'UID EXPUNGE ' . $uid );
		return true;
	}

	/**
	 * Make a folder.
	 *
	 * @param string $name Folder.
	 */
	public function create( string $name ): void {
		$this->command( 'CREATE ' . mailweb_imap_mailbox_arg( $name ) );
	}

	/**
	 * Add a message to a folder (the copy kept in Sent).
	 *
	 * @param string   $name  Folder.
	 * @param string[] $flags Flags.
	 * @param string   $msg   The message.
	 */
	public function append( string $name, array $flags, string $msg ): void {
		$flags = array_values( array_filter( $flags, static fn( $f ) => (bool) preg_match( '/^[\\\\$]?[A-Za-z0-9_-]+$/', (string) $f ) ) );
		$this->command( array( 'APPEND ' . mailweb_imap_mailbox_arg( $name ) . ' (' . implode( ' ', $flags ) . ') ', array( 'literal' => $msg ) ) );
	}

	/** Say goodbye and close. Never throws. */
	public function logout(): void {
		try {
			$this->command( 'LOGOUT' );
		} catch ( Mailweb_Imap_Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
			unset( $e ); // closing anyway
		}
		$this->tr->close();
	}
}

/**
 * Answers the inbox's Mail-API-shaped requests from one IMAP mailbox. The shapes are those the inbox reads (inbox.php,
 * admin/widgets/mail.php, crm-sync.php); a path or method it does not know returns a 404 triple.
 */
final class Mailweb_Imap_Rest {

	/** @var Mailweb_Imap_Client|null */
	private ?Mailweb_Imap_Client $client = null;

	/** @var array<string, array{name: string, special: string}>|null */
	private ?array $folders = null;

	/** @var array{0: string, 1: int, 2: string}|null Last whole message read: folder, uid, raw. */
	private ?array $last = null;

	/**
	 * @param callable $connect    Returns a logged-in Mailweb_Imap_Client (throws Mailweb_Imap_Exception).
	 * @param string   $address    The mailbox address.
	 * @param callable $sender     Sends a message: ( array $req, array $headers ): bool.
	 * @param bool     $append_sent Keep a copy of a sent message in the Sent folder.
	 */
	public function __construct( private $connect, private string $address, private $sender, private bool $append_sent = true ) {}

	/** Close the connection, when one is open. */
	public function close(): void {
		if ( $this->client ) {
			$this->client->logout();
			$this->client = null;
		}
	}

	/**
	 * One request, as Mailweb_Provider::request().
	 *
	 * @param string     $method  GET, POST, PATCH, DELETE.
	 * @param string     $path    The Mail API path.
	 * @param array|null $body    JSON body.
	 * @param bool       $raw     Return raw bytes.
	 * @return array{0:int,1:mixed,2:array} [status, data, headers]; [0, null, []] when the server cannot be reached.
	 */
	public function handle( string $method, string $path, $body = null, bool $raw = false ): array {
		$q = array();
		if ( false !== strpos( $path, '?' ) ) {
			list( $path, $qs ) = explode( '?', $path, 2 );
			parse_str( $qs, $q );
		}
		if ( '/api/v1/me' === $path && 'GET' === $method ) {
			return array( 200, array( 'mailboxes' => array( array( 'address' => $this->address, 'resourceId' => 'imap' ) ) ), array() );
		}
		if ( ! preg_match( '#^/api/v1/mailboxes/[^/]+(/.*)?$#', $path, $m ) ) {
			return array( 404, null, array() );
		}
		$rest = $m[1] ?? '';
		try {
			return $this->route( $method, $rest, $q, is_array( $body ) ? $body : array(), $raw );
		} catch ( Mailweb_Imap_Exception $e ) {
			unset( $e );
			$this->client = null; // the connection may be broken: start again next time
			return array( 0, null, array() );
		}
	}

	/**
	 * Route one request below the mailbox.
	 *
	 * @param string               $method Method.
	 * @param string               $rest   Path after the mailbox.
	 * @param array<string, mixed> $q      Query.
	 * @param array<string, mixed> $body   Body.
	 * @param bool                 $raw    Raw bytes wanted.
	 * @return array{0:int,1:mixed,2:array}
	 */
	private function route( string $method, string $rest, array $q, array $body, bool $raw ): array {
		if ( '/folders' === $rest && 'GET' === $method ) {
			return array( 200, array( 'data' => $this->folder_rows() ), array() );
		}
		if ( '/folders' === $rest && 'POST' === $method ) {
			return $this->create_folder( (string) ( $body['name'] ?? '' ) );
		}
		if ( '/send' === $rest && 'POST' === $method ) {
			return $this->send( $body );
		}
		if ( '/drafts' === $rest && 'POST' === $method ) {
			return $this->save_draft( $body );
		}
		if ( ! preg_match( '#^/folders/([^/]+)/messages(?:/(\d+))?(/search|/text|/move|/attachments/([\d.]+))?$#', $rest, $m ) ) {
			return array( 404, null, array() );
		}
		$folder = rawurldecode( $m[1] );
		$uid    = isset( $m[2] ) ? (int) $m[2] : 0;
		$tail   = $m[3] ?? '';
		if ( 0 === $uid && '' === $tail && 'GET' === $method ) {
			return $this->list_messages( $folder, (int) ( $q['page'] ?? 1 ), (int) ( $q['perPage'] ?? 20 ), '' );
		}
		if ( 0 === $uid && '/search' === $tail && 'POST' === $method ) {
			return $this->list_messages( $folder, (int) ( $q['page'] ?? 1 ), (int) ( $q['perPage'] ?? 20 ), (string) ( $body['text'] ?? '' ) );
		}
		if ( $uid > 0 && '' === $tail && 'GET' === $method ) {
			$msg = $this->read( $folder, $uid );
			return $msg ? array( 200, array( 'data' => $this->detail( $msg, $uid ) ), array() ) : array( 404, null, array() );
		}
		if ( $uid > 0 && '/text' === $tail && 'GET' === $method ) {
			$msg = $this->read( $folder, $uid );
			return $msg ? array( 200, array( 'data' => array( 'html' => $msg['parsed']['html'], 'text' => $msg['parsed']['text'] ) ), array() ) : array( 404, null, array() );
		}
		if ( $uid > 0 && 0 === strpos( $tail, '/attachments/' ) && 'GET' === $method ) {
			$msg = $this->read( $folder, $uid );
			if ( ! $msg ) {
				return array( 404, null, array() );
			}
			$one = mailweb_imap_parse_message( $msg['raw'], (string) $m[4] );
			return isset( $one['data'] ) ? array( 200, $raw ? $one['data'] : base64_encode( $one['data'] ), array() ) : array( 404, null, array() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
		if ( $uid > 0 && '' === $tail && 'DELETE' === $method ) {
			return $this->delete_draft( $folder, $uid );
		}
		if ( $uid > 0 && '' === $tail && 'PATCH' === $method ) {
			$this->select( $folder );
			$this->client()->uid_store( $uid, true, array_map( 'strval', (array) ( $body['addFlags'] ?? array() ) ) );
			$this->client()->uid_store( $uid, false, array_map( 'strval', (array) ( $body['removeFlags'] ?? array() ) ) );
			$this->last = null;
			return array( 200, array( 'data' => array() ), array() );
		}
		if ( $uid > 0 && '/move' === $tail && 'POST' === $method ) {
			$dest = $this->real_name( (string) ( $body['targetFolder'] ?? '' ) );
			if ( '' === $dest ) {
				return array( 404, null, array() );
			}
			$this->select( $folder );
			$this->client()->uid_move( $uid, $dest );
			$this->last = null;
			return array( 200, array( 'data' => array() ), array() );
		}
		return array( 404, null, array() );
	}

	/** The connection, made on first use. */
	private function client(): Mailweb_Imap_Client {
		if ( ! $this->client ) {
			$this->client = ( $this->connect )();
		}
		return $this->client;
	}

	/**
	 * The server's folders by the paths the inbox uses.
	 *
	 * @return array<string, array{name: string, special: string}>
	 */
	private function folder_map(): array {
		if ( null === $this->folders ) {
			$this->folders = mailweb_imap_canonical_folders( $this->client()->list_folders() );
		}
		return $this->folders;
	}

	/**
	 * The server's name for an inbox path ('' when there is no such folder).
	 *
	 * @param string $canonical Path such as INBOX.Sent.
	 */
	private function real_name( string $canonical ): string {
		return $this->folder_map()[ $canonical ]['name'] ?? '';
	}

	/**
	 * Open a folder by its inbox path.
	 *
	 * @param string $canonical Path.
	 * @throws Mailweb_Imap_Exception When the folder does not exist.
	 */
	private function select( string $canonical ): void {
		$name = $this->real_name( $canonical );
		if ( '' === $name ) {
			throw new Mailweb_Imap_Exception( 'No such folder.' );
		}
		$this->client()->select( $name );
	}

	/**
	 * The folders as the API lists them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function folder_rows(): array {
		$rows = array();
		foreach ( $this->folder_map() as $canonical => $f ) {
			$st     = $this->client()->status( $f['name'] );
			$rows[] = array(
				'path'         => $canonical,
				'name'         => $f['name'],
				'specialUse'   => $f['special'],
				'unreadCount'  => $st['unseen'],
				'messageCount' => $st['messages'],
			);
		}
		return $rows;
	}

	/**
	 * One page of a folder, newest first (highest UID first), or the messages that match a text search.
	 *
	 * @param string $folder  Inbox path.
	 * @param int    $page    Page, from 1.
	 * @param int    $per     Per page.
	 * @param string $text    Search text.
	 * @return array{0:int,1:mixed,2:array}
	 */
	private function list_messages( string $folder, int $page, int $per, string $text ): array {
		$this->select( $folder );
		$per  = max( 1, min( 100, $per ) );
		$page = max( 1, $page );
		if ( '' === $text ) {
			$uids = $this->client()->uid_search( 'ALL' );
		} else {
			$uids = $this->client()->uid_search( array( 'CHARSET UTF-8 TEXT ', array( 'literal' => $text ) ) );
		}
		rsort( $uids );
		$total = count( $uids );
		$slice = array_slice( $uids, ( $page - 1 ) * $per, $per );
		$rows  = array();
		if ( $slice ) {
			$got = $this->client()->uid_fetch( $slice, '(UID FLAGS BODY.PEEK[HEADER.FIELDS (FROM TO CC SUBJECT DATE MESSAGE-ID IN-REPLY-TO REFERENCES CONTENT-TYPE)])' );
			foreach ( $slice as $u ) {
				if ( isset( $got[ $u ] ) ) {
					$h      = mailweb_imap_parse_headers( (string) reset( $got[ $u ]['sections'] ) );
					$rows[] = mailweb_imap_summary( $h, $u, $got[ $u ]['flags'] );
				}
			}
		}
		return array( 200, array( 'data' => $rows, 'pagination' => array( 'total' => $total, 'page' => $page, 'perPage' => $per ) ), array() );
	}

	/**
	 * A whole message, read once and kept for the next calls about it (text, attachments).
	 *
	 * @param string $folder Inbox path.
	 * @param int    $uid    UID.
	 * @return array{raw: string, flags: string[], parsed: array<string, mixed>}|null
	 */
	private function read( string $folder, int $uid ): ?array {
		if ( $this->last && $this->last[0] === $folder && $this->last[1] === $uid ) {
			$raw   = $this->last[2];
			$flags = $this->last_flags;
		} else {
			$this->select( $folder );
			$got = $this->client()->uid_fetch( array( $uid ), '(UID FLAGS BODY.PEEK[])' );
			if ( ! isset( $got[ $uid ] ) ) {
				return null;
			}
			$raw              = (string) ( $got[ $uid ]['sections'][''] ?? '' );
			$flags            = $got[ $uid ]['flags'];
			$this->last       = array( $folder, $uid, $raw );
			$this->last_flags = $flags;
		}
		return array( 'raw' => $raw, 'flags' => $flags, 'parsed' => mailweb_imap_parse_message( $raw ) );
	}

	/** @var string[] Flags of the last whole message read. */
	private array $last_flags = array();

	/**
	 * The message's details as the API gives them.
	 *
	 * @param array{raw: string, flags: string[], parsed: array<string, mixed>} $msg Message.
	 * @param int                                                              $uid UID.
	 * @return array<string, mixed>
	 */
	private function detail( array $msg, int $uid ): array {
		$s = mailweb_imap_summary( $msg['parsed']['headers'], $uid, $msg['flags'] );
		unset( $s['attachments'] );
		$s['attachments'] = $msg['parsed']['attachments'];
		return $s;
	}

	/**
	 * Make a folder; the Archive folder goes where the server's other folders are (under INBOX. or at the top).
	 *
	 * @param string $name Folder name.
	 * @return array{0:int,1:mixed,2:array}
	 */
	private function create_folder( string $name ): array {
		$name = trim( str_replace( array( "\r", "\n", '"', '\\' ), '', $name ) );
		if ( '' === $name ) {
			return array( 400, null, array() );
		}
		$prefix = '';
		foreach ( $this->folder_map() as $f ) {
			if ( 0 === stripos( $f['name'], 'INBOX.' ) ) {
				$prefix = substr( $f['name'], 0, 6 );
				break;
			}
			if ( 0 === stripos( $f['name'], 'INBOX/' ) ) {
				$prefix = substr( $f['name'], 0, 6 );
				break;
			}
		}
		$this->client()->create( $prefix . $name );
		$this->folders = null;
		return array( 201, array( 'data' => array( 'path' => 'INBOX.' . $name ) ), array() );
	}

	/**
	 * Send a message, then keep a copy in Sent. The copy is best effort: a failure there does not fail the send.
	 *
	 * @param array<string, mixed> $req The inbox's send request.
	 * @return array{0:int,1:mixed,2:array}
	 */
	/**
	 * Keep a message in the Drafts folder, flagged Draft and Seen, as webmail does.
	 *
	 * @param array $req The message, as for send().
	 */
	private function save_draft( array $req ): array {
		$drafts = $this->real_name( 'INBOX.Drafts' );
		if ( '' === $drafts ) {
			return array( 404, null, array() ); // this server has no Drafts folder
		}
		try {
			$domain = (string) substr( strrchr( $this->address, '@' ) ?: '@localhost', 1 );
			$id     = bin2hex( random_bytes( 12 ) ) . '@' . $domain;
			$msg    = mailweb_imap_build_message( $req, $this->address, gmdate( 'r' ), $id, array() );
			$this->client()->append( $drafts, array( '\\Draft', '\\Seen' ), $msg );
		} catch ( \Throwable $e ) {
			unset( $e );
			return array( 502, null, array() );
		}
		$this->last = null;
		return array( 200, array( 'data' => array( 'saved' => true ) ), array() );
	}

	/**
	 * Remove a draft for good. Only the Drafts folder, and only when the server can expunge one UID.
	 *
	 * @param string $folder Folder path as the API names it.
	 * @param int    $uid    The draft's UID.
	 */
	private function delete_draft( string $folder, int $uid ): array {
		if ( 'INBOX.Drafts' !== $folder ) {
			return array( 404, null, array() ); // nothing else is ever deleted for good from here
		}
		try {
			$this->select( $folder );
			$done = $this->client()->uid_delete( $uid );
		} catch ( \Throwable $e ) {
			unset( $e );
			return array( 502, null, array() );
		}
		$this->last = null;
		return $done ? array( 200, array( 'data' => array() ), array() ) : array( 501, null, array() );
	}

	private function send( array $req ): array {
		$headers = array();
		$irt     = (array) ( $req['inReplyTo'] ?? array() );
		if ( ! empty( $irt['uid'] ) && ! empty( $irt['folder'] ) ) {
			try {
				$this->select( (string) $irt['folder'] );
				$got = $this->client()->uid_fetch( array( (int) $irt['uid'] ), '(UID FLAGS BODY.PEEK[HEADER.FIELDS (MESSAGE-ID REFERENCES)])' );
				$h   = mailweb_imap_parse_headers( (string) reset( $got[ (int) $irt['uid'] ]['sections'] ) );
				$id  = mailweb_imap_message_ids( $h['message-id'] ?? '' );
				if ( $id ) {
					$refs                   = array_merge( mailweb_imap_message_ids( $h['references'] ?? '' ), array( $id[0] ) );
					$headers['In-Reply-To'] = '<' . $id[0] . '>';
					$headers['References']  = '<' . implode( '> <', array_slice( array_unique( $refs ), -20 ) ) . '>';
				}
			} catch ( \Throwable $e ) {
				unset( $e ); // the reply still goes, unthreaded
			}
		}
		if ( ! ( $this->sender )( $req, $headers ) ) {
			return array( 502, null, array() );
		}
		if ( $this->append_sent ) {
			try {
				$sent = $this->real_name( 'INBOX.Sent' );
				if ( '' !== $sent ) {
					$domain = (string) substr( strrchr( $this->address, '@' ) ?: '@localhost', 1 );
					$id     = bin2hex( random_bytes( 12 ) ) . '@' . $domain;
					$msg    = mailweb_imap_build_message( $req, $this->address, gmdate( 'r' ), $id, $headers );
					$this->client()->append( $sent, array( '\\Seen' ), $msg );
				}
			} catch ( \Throwable $e ) {
				unset( $e ); // sent, but not copied to Sent
			}
		}
		return array( 200, array( 'data' => array( 'sent' => true ) ), array() );
	}
}
