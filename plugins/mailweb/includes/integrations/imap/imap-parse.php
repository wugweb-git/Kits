<?php
/**
 * Pure IMAP and mail-message helpers for MailWeb's generic IMAP provider: no network, no WordPress calls, so they can
 * be tested on the command line with canned server text (tests/imap.php).
 *
 * - Commands: quoting, modified UTF-7 folder names.
 * - Server text: the response tokenizer (literals inlined as `{n}\r\n<bytes>`), LIST, STATUS, SEARCH and FETCH lines.
 * - Messages: headers (unfolded, RFC 2047 decoded), address lists, Message-IDs, the MIME tree (text, html, attachments),
 *   and a builder for the copy kept in Sent.
 * - Folders: the real server folder names mapped to the INBOX / INBOX.Sent / INBOX.Junk / INBOX.Trash / INBOX.Archive
 *   paths the inbox screens use.
 * - Replied: a message is Replied when a message in Sent names it in In-Reply-To or References.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Commands ---------- */

/**
 * An IMAP quoted string. Line breaks and NUL are removed so a value can never end the command (no injection).
 *
 * @param string $s The value.
 */
function mailweb_imap_quote( string $s ): string {
	$s = str_replace( array( "\r", "\n", "\0" ), '', $s );
	return '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $s ) . '"';
}

/**
 * A folder name as the server wants it: modified UTF-7 (RFC 3501), then quoted.
 *
 * @param string $name Folder name in UTF-8.
 */
function mailweb_imap_mailbox_arg( string $name ): string {
	return mailweb_imap_quote( mailweb_imap_utf7_encode( $name ) );
}

/**
 * UTF-8 to IMAP modified UTF-7.
 *
 * @param string $s UTF-8.
 */
function mailweb_imap_utf7_encode( string $s ): string {
	if ( ! preg_match( '/[^\x20-\x7e]|&/', $s ) ) {
		return $s;
	}
	$out = '';
	$buf = '';
	$flush = static function () use ( &$out, &$buf ) {
		if ( '' !== $buf ) {
			$b64  = rtrim( base64_encode( mb_convert_encoding( $buf, 'UTF-16BE', 'UTF-8' ) ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$out .= '&' . str_replace( '/', ',', $b64 ) . '-';
			$buf  = '';
		}
	};
	foreach ( preg_split( '//u', $s, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $ch ) {
		if ( '&' === $ch ) {
			$flush();
			$out .= '&-';
		} elseif ( strlen( $ch ) === 1 && ord( $ch ) >= 0x20 && ord( $ch ) <= 0x7e ) {
			$flush();
			$out .= $ch;
		} else {
			$buf .= $ch;
		}
	}
	$flush();
	return $out;
}

/**
 * IMAP modified UTF-7 to UTF-8.
 *
 * @param string $s Modified UTF-7.
 */
function mailweb_imap_utf7_decode( string $s ): string {
	return (string) preg_replace_callback(
		'/&([^-]*)-/',
		static function ( $m ) {
			if ( '' === $m[1] ) {
				return '&';
			}
			$bin = base64_decode( str_replace( ',', '/', $m[1] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			return false === $bin ? $m[0] : mb_convert_encoding( $bin, 'UTF-8', 'UTF-16BE' );
		},
		$s
	);
}

/* ---------- Server text ---------- */

/**
 * One value from server text at an offset: a list `( ... )`, a quoted string, a literal `{n}\r\n<bytes>`, NIL (null) or
 * an atom. An atom may carry a bracket section (BODY[HEADER.FIELDS (A B)]).
 *
 * @param string $s Server text with literals inlined.
 * @param int    $i Offset, moved past the value.
 * @return mixed
 */
function mailweb_imap_value( string $s, int &$i ) {
	$n = strlen( $s );
	while ( $i < $n && ' ' === $s[ $i ] ) {
		++$i;
	}
	if ( $i >= $n ) {
		return null;
	}
	$c = $s[ $i ];
	if ( '(' === $c ) {
		++$i;
		$out = array();
		while ( true ) {
			while ( $i < $n && ' ' === $s[ $i ] ) {
				++$i;
			}
			if ( $i >= $n ) {
				break;
			}
			if ( ')' === $s[ $i ] ) {
				++$i;
				break;
			}
			$out[] = mailweb_imap_value( $s, $i );
		}
		return $out;
	}
	if ( '"' === $c ) {
		++$i;
		$v = '';
		while ( $i < $n && '"' !== $s[ $i ] ) {
			if ( '\\' === $s[ $i ] && $i + 1 < $n ) {
				++$i;
			}
			$v .= $s[ $i++ ];
		}
		++$i;
		return $v;
	}
	if ( '{' === $c && preg_match( '/\G\{(\d+)\}\r\n/', $s, $m, 0, $i ) ) {
		$len = (int) $m[1];
		$i  += strlen( $m[0] );
		$v   = substr( $s, $i, $len );
		$i  += $len;
		return $v;
	}
	$start = $i;
	while ( $i < $n && ! in_array( $s[ $i ], array( ' ', '(', ')' ), true ) ) {
		if ( '[' === $s[ $i ] ) {
			$j = strpos( $s, ']', $i );
			$i = false === $j ? $n : $j + 1;
			continue;
		}
		++$i;
	}
	$a = substr( $s, $start, $i - $start );
	return 'NIL' === strtoupper( $a ) ? null : $a;
}

/**
 * Folders from untagged LIST lines (`* LIST (\HasNoChildren \Sent) "." "INBOX.Sent"`).
 *
 * @param string[] $untagged Untagged response lines.
 * @return array<int, array{name: string, delimiter: string, flags: string[]}> Names are UTF-8.
 */
function mailweb_imap_parse_list( array $untagged ): array {
	$out = array();
	foreach ( $untagged as $line ) {
		if ( ! preg_match( '/^\* (?:LIST|LSUB) /i', $line, $m ) ) {
			continue;
		}
		$i     = strlen( $m[0] );
		$flags = mailweb_imap_value( $line, $i );
		$delim = mailweb_imap_value( $line, $i );
		$name  = mailweb_imap_value( $line, $i );
		if ( ! is_array( $flags ) || ! is_string( $name ) || '' === $name ) {
			continue;
		}
		$out[] = array(
			'name'      => mailweb_imap_utf7_decode( $name ),
			'delimiter' => is_string( $delim ) ? $delim : '',
			'flags'     => array_map( 'strval', $flags ),
		);
	}
	return $out;
}

/**
 * Counts from an untagged STATUS line (`* STATUS "INBOX" (MESSAGES 5 UNSEEN 2)`).
 *
 * @param string[] $untagged Untagged response lines.
 * @return array{messages: int, unseen: int}
 */
function mailweb_imap_parse_status( array $untagged ): array {
	$out = array( 'messages' => 0, 'unseen' => 0 );
	foreach ( $untagged as $line ) {
		if ( ! preg_match( '/^\* STATUS /i', $line, $m ) ) {
			continue;
		}
		$i = strlen( $m[0] );
		mailweb_imap_value( $line, $i );
		$kv = mailweb_imap_value( $line, $i );
		for ( $k = 0; is_array( $kv ) && $k + 1 < count( $kv ); $k += 2 ) {
			$key = strtoupper( (string) $kv[ $k ] );
			if ( 'MESSAGES' === $key ) {
				$out['messages'] = (int) $kv[ $k + 1 ];
			} elseif ( 'UNSEEN' === $key ) {
				$out['unseen'] = (int) $kv[ $k + 1 ];
			}
		}
	}
	return $out;
}

/**
 * Numbers from untagged SEARCH lines (`* SEARCH 2 5 9`).
 *
 * @param string[] $untagged Untagged response lines.
 * @return int[]
 */
function mailweb_imap_parse_search( array $untagged ): array {
	$out = array();
	foreach ( $untagged as $line ) {
		if ( preg_match( '/^\* SEARCH\b(.*)$/is', $line, $m ) ) {
			foreach ( preg_split( '/\s+/', trim( $m[1] ) ) ?: array() as $n ) {
				if ( ctype_digit( $n ) ) {
					$out[] = (int) $n;
				}
			}
		}
	}
	return $out;
}

/**
 * Messages from untagged FETCH lines.
 *
 * @param string[] $untagged Untagged response lines.
 * @return array<int, array{uid: int, flags: string[], size: int, internaldate: string, sections: array<string, string>}> Keyed by UID. A section is the text of BODY[...], keyed by what is in the brackets ('' for the whole message).
 */
function mailweb_imap_parse_fetch( array $untagged ): array {
	$out = array();
	foreach ( $untagged as $line ) {
		if ( ! preg_match( '/^\* \d+ FETCH /i', $line, $m ) ) {
			continue;
		}
		$i  = strlen( $m[0] );
		$kv = mailweb_imap_value( $line, $i );
		if ( ! is_array( $kv ) ) {
			continue;
		}
		$msg = array(
			'uid'          => 0,
			'flags'        => array(),
			'size'         => 0,
			'internaldate' => '',
			'sections'     => array(),
		);
		for ( $k = 0; $k + 1 < count( $kv ); $k += 2 ) {
			$key = strtoupper( (string) $kv[ $k ] );
			$val = $kv[ $k + 1 ];
			if ( 'UID' === $key ) {
				$msg['uid'] = (int) $val;
			} elseif ( 'FLAGS' === $key ) {
				$msg['flags'] = is_array( $val ) ? array_map( 'strval', $val ) : array();
			} elseif ( 'RFC822.SIZE' === $key ) {
				$msg['size'] = (int) $val;
			} elseif ( 'INTERNALDATE' === $key ) {
				$msg['internaldate'] = (string) $val;
			} elseif ( preg_match( '/^BODY(?:\.PEEK)?\[(.*)\](?:<\d+>)?$/s', (string) $kv[ $k ], $b ) ) {
				$msg['sections'][ strtoupper( $b[1] ) ] = (string) $val;
			}
		}
		if ( $msg['uid'] > 0 ) {
			$out[ $msg['uid'] ] = $msg;
		}
	}
	return $out;
}

/* ---------- Headers and addresses ---------- */

/**
 * Text that is valid UTF-8, whatever came in. A mailbox hands over 8-bit headers and bodies in no declared charset, or
 * "utf-8" with a stray byte, and one invalid byte makes json_encode() (so the REST answer) fail for the whole message
 * list. Bytes that are not UTF-8 are read as Windows-1252 when $legacy (no charset declared: the usual Western 8-bit
 * mail), otherwise each bad byte becomes "?".
 *
 * @param string $s      Text.
 * @param bool   $legacy Read invalid bytes as Windows-1252 instead of dropping them to "?".
 */
function mailweb_imap_valid_utf8( string $s, bool $legacy = true ): string {
	if ( ! preg_match( '/[\x80-\xff]/', $s ) || 1 === preg_match( '//u', $s ) ) {
		return $s;
	}
	if ( function_exists( 'mb_convert_encoding' ) ) {
		if ( $legacy ) {
			$r = @mb_convert_encoding( $s, 'UTF-8', 'Windows-1252' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( is_string( $r ) && 1 === preg_match( '//u', $r ) ) {
				return $r;
			}
		}
		$r = @mb_convert_encoding( $s, 'UTF-8', 'UTF-8' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( is_string( $r ) && 1 === preg_match( '//u', $r ) ) {
			return $r;
		}
	}
	return (string) preg_replace( '/[\x80-\xff]/', '?', $s );
}

/**
 * A charset's text as UTF-8 (unknown charsets are returned as they are, cleaned to valid UTF-8).
 *
 * @param string $s       Text.
 * @param string $charset Charset name.
 */
function mailweb_imap_to_utf8( string $s, string $charset ): string {
	$c = strtolower( trim( $charset ) );
	if ( '' === $c || 'utf-8' === $c || 'utf8' === $c || 'us-ascii' === $c || 'ascii' === $c ) {
		return mailweb_imap_valid_utf8( $s, '' === $c || 'us-ascii' === $c || 'ascii' === $c );
	}
	if ( function_exists( 'mb_convert_encoding' ) ) {
		try {
			$r = @mb_convert_encoding( $s, 'UTF-8', $charset ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( is_string( $r ) ) {
				return mailweb_imap_valid_utf8( $r, false );
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
			unset( $e ); // an unknown charset name
		}
	}
	return mailweb_imap_valid_utf8( $s );
}

/**
 * RFC 2047 encoded words (=?utf-8?B?...?=) in a header value decoded to UTF-8.
 *
 * @param string $v Header value.
 */
function mailweb_imap_decode_words( string $v ): string {
	$v = mailweb_imap_valid_utf8( $v ); // raw 8-bit text around the encoded words (the words themselves come out as valid UTF-8)
	$v = (string) preg_replace( '/(\?=)\s+(=\?)/', '$1$2', $v );
	return (string) preg_replace_callback(
		'/=\?([^?\s]+)\?([bBqQ])\?([^?]*)\?=/',
		static function ( $m ) {
			$cs   = (string) preg_replace( '/\*.*$/', '', $m[1] ); // RFC 2231 language suffix
			$text = 'B' === strtoupper( $m[2] ) ? base64_decode( $m[3] ) : quoted_printable_decode( str_replace( '_', ' ', $m[3] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			return mailweb_imap_to_utf8( (string) $text, $cs );
		},
		$v
	);
}

/**
 * Headers of a message as name (lower case) => value, unfolded. Stops at the first blank line. Repeated In-Reply-To and
 * References headers are joined; any other repeated header keeps its first value. Values are not decoded.
 *
 * @param string $raw Header block, or a whole message.
 * @return array<string, string>
 */
function mailweb_imap_parse_headers( string $raw ): array {
	$head = preg_split( '/\r?\n\r?\n/', $raw, 2 )[0];
	$head = (string) preg_replace( '/\r?\n[ \t]+/', ' ', $head );
	$out  = array();
	foreach ( preg_split( '/\r?\n/', $head ) ?: array() as $line ) {
		$p = strpos( $line, ':' );
		if ( false === $p || 0 === $p ) {
			continue;
		}
		$name = strtolower( trim( substr( $line, 0, $p ) ) );
		$val  = mailweb_imap_valid_utf8( trim( substr( $line, $p + 1 ) ) );
		if ( ! isset( $out[ $name ] ) ) {
			$out[ $name ] = $val;
		} elseif ( in_array( $name, array( 'references', 'in-reply-to' ), true ) ) {
			$out[ $name ] .= ' ' . $val;
		}
	}
	return $out;
}

/**
 * An address list as [ { name, address } ]. Commas inside quotes or angle brackets do not split. Display names are
 * decoded; addresses are lower case. Group syntax and entries with no address are skipped.
 *
 * @param string $v Header value.
 * @return array<int, array{name: string, address: string}>
 */
function mailweb_imap_parse_addresses( string $v ): array {
	$parts = array();
	$cur   = '';
	$q     = false;
	$a     = 0;
	for ( $i = 0, $n = strlen( $v ); $i < $n; $i++ ) {
		$c = $v[ $i ];
		if ( '\\' === $c && $q && $i + 1 < $n ) {
			$cur .= $c . $v[ ++$i ];
			continue;
		}
		if ( '"' === $c ) {
			$q = ! $q;
		} elseif ( ! $q && '<' === $c ) {
			++$a;
		} elseif ( ! $q && '>' === $c ) {
			$a = max( 0, $a - 1 );
		}
		if ( ',' === $c && ! $q && 0 === $a ) {
			$parts[] = $cur;
			$cur     = '';
			continue;
		}
		$cur .= $c;
	}
	$parts[] = $cur;
	$out     = array();
	foreach ( $parts as $p ) {
		$p = trim( $p );
		if ( preg_match( '/^(.*?)<([^<>]*)>\s*$/s', $p, $m ) && false !== strpos( $m[2], '@' ) ) {
			$name = trim( $m[1] );
			if ( '' !== $name && '"' === $name[0] && '"' === substr( $name, -1 ) ) {
				$name = (string) preg_replace( '/\\\\(.)/', '$1', substr( $name, 1, -1 ) );
			}
			$out[] = array( 'name' => trim( mailweb_imap_decode_words( $name ) ), 'address' => strtolower( trim( $m[2] ) ) );
		} elseif ( preg_match( '/^[^\s<>"]+@[^\s<>"]+$/', $p ) ) {
			$out[] = array( 'name' => '', 'address' => strtolower( $p ) );
		}
	}
	return $out;
}

/**
 * Message-IDs in a Message-ID, In-Reply-To or References value, lower case, without the angle brackets.
 *
 * @param string $v Header value.
 * @return string[]
 */
function mailweb_imap_message_ids( string $v ): array {
	preg_match_all( '/<([^<>\s]+)>/', $v, $m );
	return array_values( array_unique( array_map( 'strtolower', $m[1] ) ) );
}

/**
 * A message's list fields from its headers: the shape the inbox list and the Replied check read.
 *
 * @param array<string, string> $h   From mailweb_imap_parse_headers().
 * @param int                   $uid Message UID.
 * @param string[]              $flags Flags.
 * @return array<string, mixed>
 */
function mailweb_imap_summary( array $h, int $uid, array $flags ): array {
	$from = mailweb_imap_parse_addresses( $h['from'] ?? '' );
	$mid  = mailweb_imap_message_ids( $h['message-id'] ?? '' );
	return array(
		'uid'         => $uid,
		'from'        => $from ? $from[0] : array( 'name' => '', 'address' => '' ),
		'to'          => mailweb_imap_parse_addresses( $h['to'] ?? '' ),
		'cc'          => mailweb_imap_parse_addresses( $h['cc'] ?? '' ),
		'subject'     => trim( mailweb_imap_decode_words( $h['subject'] ?? '' ) ),
		'date'        => (string) ( $h['date'] ?? '' ),
		'unseen'      => ! in_array( '\\Seen', $flags, true ),
		'attachments' => (bool) preg_match( '#^\s*multipart/(mixed|signed|report)#i', $h['content-type'] ?? '' ),
		'flags'       => $flags,
		'messageId'   => $mid ? $mid[0] : '',
		'inReplyTo'   => mailweb_imap_message_ids( $h['in-reply-to'] ?? '' ),
		'references'  => mailweb_imap_message_ids( $h['references'] ?? '' ),
	);
}

/* ---------- MIME ---------- */

/**
 * The parameters of a structured header value (Content-Type, Content-Disposition), names lower case. Handles quoted
 * values, RFC 2231 (name*=utf-8''%E2... and name*0=, name*1= pieces) and encoded words.
 *
 * @param string $v Header value after the main word.
 * @return array<string, string>
 */
function mailweb_imap_params( string $v ): array {
	$raw = array();
	preg_match_all( '/;\s*([\w.-]+(?:\*\d*\*?)?)\s*=\s*("(?:[^"\\\\]|\\\\.)*"|[^;\s]*)/', $v, $mm, PREG_SET_ORDER );
	foreach ( $mm as $m ) {
		$val = $m[2];
		if ( '' !== $val && '"' === $val[0] ) {
			$val = (string) preg_replace( '/\\\\(.)/', '$1', substr( $val, 1, -1 ) );
		}
		$raw[ strtolower( $m[1] ) ] = $val;
	}
	$out    = array();
	$pieces = array();
	foreach ( $raw as $k => $val ) {
		if ( preg_match( '/^([\w.-]+)\*(\d+)(\*?)$/', $k, $m ) ) {
			$pieces[ $m[1] ][ (int) $m[2] ] = array( $val, '*' === $m[3] );
		} elseif ( preg_match( '/^([\w.-]+)\*$/', $k, $m ) ) {
			$pieces[ $m[1] ][0] = array( $val, true );
		} else {
			$out[ $k ] = mailweb_imap_decode_words( $val );
		}
	}
	foreach ( $pieces as $name => $list ) {
		ksort( $list );
		$text = '';
		$cs   = '';
		foreach ( $list as $idx => $pv ) {
			$val = $pv[0];
			if ( $pv[1] ) {
				if ( 0 === $idx && preg_match( "/^([^']*)'[^']*'(.*)$/s", $val, $q ) ) {
					$cs  = $q[1];
					$val = $q[2];
				}
				$val = rawurldecode( $val );
			}
			$text .= $val;
		}
		$out[ $name ] = mailweb_imap_to_utf8( $text, $cs );
	}
	return $out;
}

/**
 * A body part's bytes decoded from its Content-Transfer-Encoding.
 *
 * @param string $body     Body.
 * @param string $encoding The encoding header.
 */
function mailweb_imap_decode_body( string $body, string $encoding ): string {
	switch ( strtolower( trim( $encoding ) ) ) {
		case 'base64':
			return (string) base64_decode( $body ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		case 'quoted-printable':
			return quoted_printable_decode( $body );
		default:
			return $body;
	}
}

/**
 * Walks one MIME entity. Text parts are collected into $out; attachments are listed (their bytes are kept only for the
 * one $want names).
 *
 * @param string               $raw  The entity: headers, blank line, body.
 * @param string               $path Part number ("1", "2.1").
 * @param array<string, mixed> $out  Result being built.
 * @param string               $want Attachment id whose bytes to keep.
 * @param int                  $depth Nesting guard.
 */
function mailweb_imap_walk( string $raw, string $path, array &$out, string $want, int $depth = 0 ): void {
	if ( $depth > 8 ) {
		return;
	}
	$p    = preg_split( '/\r?\n\r?\n/', $raw, 2 );
	$h    = mailweb_imap_parse_headers( $p[0] );
	$body = $p[1] ?? '';
	if ( preg_match( '/^\s*([\w.+-]+\/[\w.+-]+)/', $h['content-type'] ?? 'text/plain', $t ) ) {
		$type = strtolower( $t[1] );
	} else {
		$type = 'text/plain';
	}
	$ct = mailweb_imap_params( (string) ( $h['content-type'] ?? '' ) );
	if ( 0 === strpos( $type, 'multipart/' ) && ! empty( $ct['boundary'] ) ) {
		$b     = preg_quote( $ct['boundary'], '/' );
		$parts = preg_split( '/(?:^|\r?\n)--' . $b . '(?:--)?[ \t]*(?:\r?\n|$)/', $body ) ?: array();
		array_shift( $parts ); // preamble
		$n = 0;
		foreach ( $parts as $sub ) {
			if ( '' === trim( $sub ) ) {
				continue;
			}
			mailweb_imap_walk( $sub, ( '' === $path ? '' : $path . '.' ) . ( ++$n ), $out, $want, $depth + 1 );
		}
		return;
	}
	$path = '' === $path ? '1' : $path;
	$disp = mailweb_imap_params( (string) ( $h['content-disposition'] ?? '' ) );
	$kind = strtolower( trim( (string) preg_replace( '/;.*$/s', '', $h['content-disposition'] ?? '' ) ) );
	$name = $disp['filename'] ?? ( $ct['name'] ?? '' );
	$data = mailweb_imap_decode_body( $body, $h['content-transfer-encoding'] ?? '' );
	$text = in_array( $type, array( 'text/plain', 'text/html' ), true ) && 'attachment' !== $kind && '' === $name;
	if ( $text ) {
		$data = mailweb_imap_to_utf8( $data, $ct['charset'] ?? '' );
		$k    = 'text/html' === $type ? 'html' : 'text';
		$out[ $k ] = ( '' === $out[ $k ] ? '' : $out[ $k ] . "\n\n" ) . $data;
		return;
	}
	if ( 'message/rfc822' === $type && 'attachment' !== $kind && '' === $name ) {
		return; // a quoted message part without a name: not a file
	}
	$cid = trim( (string) ( $h['content-id'] ?? '' ), '<> ' );
	$out['attachments'][] = array(
		'id'          => $path,
		'filename'    => '' !== $name ? $name : 'attachment-' . $path,
		'contentType' => $type,
		'contentId'   => $cid,
		'sizeBytes'   => strlen( $data ),
		'inline'      => 'inline' === $kind && '' !== $cid,
	);
	if ( $want === $path ) {
		$out['data'] = $data;
	}
}

/**
 * A whole message as its text, html and attachment list.
 *
 * @param string $raw  The message (RFC 822).
 * @param string $want An attachment id whose bytes to return as 'data'.
 * @return array{headers: array<string, string>, text: string, html: string, attachments: array<int, array<string, mixed>>, data?: string}
 */
function mailweb_imap_parse_message( string $raw, string $want = '' ): array {
	$out = array(
		'text'        => '',
		'html'        => '',
		'attachments' => array(),
	);
	mailweb_imap_walk( $raw, '', $out, $want );
	$out['headers'] = mailweb_imap_parse_headers( $raw );
	return $out;
}

/* ---------- Building a message (the copy kept in Sent) ---------- */

/**
 * A header value, encoded as RFC 2047 words when it is not plain ASCII. Any line break is removed.
 *
 * @param string $v Value.
 */
function mailweb_imap_encode_header( string $v ): string {
	$v = trim( (string) preg_replace( '/[\r\n\0\s]+/', ' ', $v ) );
	if ( ! preg_match( '/[^\x20-\x7e]/', $v ) ) {
		return $v;
	}
	$words = array();
	$cur   = '';
	foreach ( preg_split( '//u', $v, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $ch ) {
		if ( strlen( $cur . $ch ) > 36 ) {
			$words[] = $cur;
			$cur     = '';
		}
		$cur .= $ch;
	}
	if ( '' !== $cur ) {
		$words[] = $cur;
	}
	return implode( "\r\n ", array_map( static fn( $w ) => '=?UTF-8?B?' . base64_encode( $w ) . '?=', $words ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
}

/**
 * An address header: "Name <address>" with the name encoded.
 *
 * @param string $address Address.
 * @param string $name    Display name.
 */
function mailweb_imap_address_header( string $address, string $name = '' ): string {
	$address = trim( str_replace( array( "\r", "\n", "<", ">", ',' ), '', $address ) );
	if ( '' === trim( $name ) ) {
		return $address;
	}
	$enc = mailweb_imap_encode_header( $name );
	if ( $enc === trim( $name ) ) {
		$enc = '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $enc ) . '"';
	}
	return $enc . ' <' . $address . '>';
}

/**
 * The message as sent, for the copy kept in the Sent folder (RFC 822 with CRLF line ends).
 *
 * @param array<string, mixed> $req   to, cc, bcc (address lists), subject, html, text, displayName, attachments
 *                                    (filename, content as base64, contentType, optional cid).
 * @param string               $from  From address.
 * @param string               $date  Date header value.
 * @param string               $id    Message-ID without angle brackets.
 * @param array<string, string> $extra Extra headers such as In-Reply-To and References.
 * @param string               $boundary Seed for the MIME boundaries (fixed in tests).
 */
function mailweb_imap_build_message( array $req, string $from, string $date, string $id, array $extra = array(), string $boundary = '' ): string {
	$seed = '' !== $boundary ? $boundary : bin2hex( random_bytes( 8 ) );
	$list = static fn( $a ) => implode( ', ', array_map( static fn( $x ) => trim( str_replace( array( "\r", "\n", '<', '>' ), '', (string) $x ) ), (array) $a ) );
	$h    = array(
		'Date: ' . $date,
		'From: ' . mailweb_imap_address_header( $from, (string) ( $req['displayName'] ?? '' ) ),
		'To: ' . $list( $req['to'] ?? array() ),
	);
	if ( ! empty( $req['cc'] ) ) {
		$h[] = 'Cc: ' . $list( $req['cc'] );
	}
	if ( ! empty( $req['bcc'] ) ) {
		$h[] = 'Bcc: ' . $list( $req['bcc'] );
	}
	$h[] = 'Subject: ' . mailweb_imap_encode_header( (string) ( $req['subject'] ?? '' ) );
	$h[] = 'Message-ID: <' . str_replace( array( "\r", "\n", '<', '>', ' ' ), '', $id ) . '>';
	foreach ( $extra as $k => $v ) {
		if ( preg_match( '/^[A-Za-z-]+$/', (string) $k ) ) {
			$h[] = $k . ': ' . trim( str_replace( array( "\r", "\n" ), ' ', (string) $v ) );
		}
	}
	$h[] = 'MIME-Version: 1.0';
	$alt = static function ( string $b ) use ( $req ): string {
		$out  = '--' . $b . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . str_replace( "\n", "\r\n", str_replace( "\r\n", "\n", quoted_printable_encode( (string) ( $req['text'] ?? '' ) ) ) ) . "\r\n";
		$out .= '--' . $b . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . str_replace( "\n", "\r\n", str_replace( "\r\n", "\n", quoted_printable_encode( (string) ( $req['html'] ?? '' ) ) ) ) . "\r\n";
		return $out . '--' . $b . "--\r\n";
	};
	$atts = (array) ( $req['attachments'] ?? array() );
	if ( ! $atts ) {
		$h[] = 'Content-Type: multipart/alternative; boundary="' . $seed . '-a"';
		return implode( "\r\n", $h ) . "\r\n\r\n" . $alt( $seed . '-a' );
	}
	$h[]  = 'Content-Type: multipart/mixed; boundary="' . $seed . '-m"';
	$body = '--' . $seed . '-m' . "\r\nContent-Type: multipart/alternative; boundary=\"" . $seed . "-a\"\r\n\r\n" . $alt( $seed . '-a' );
	foreach ( $atts as $a ) {
		$name  = mailweb_imap_encode_header( (string) ( $a['filename'] ?? 'attachment' ) );
		$type  = preg_match( '#^[\w.+-]+/[\w.+-]+$#', (string) ( $a['contentType'] ?? '' ) ) ? $a['contentType'] : 'application/octet-stream';
		$body .= '--' . $seed . "-m\r\nContent-Type: " . $type . '; name="' . str_replace( '"', '', $name ) . "\"\r\nContent-Transfer-Encoding: base64\r\n";
		$body .= 'Content-Disposition: ' . ( ! empty( $a['cid'] ) ? 'inline' : 'attachment' ) . '; filename="' . str_replace( '"', '', $name ) . "\"\r\n";
		if ( ! empty( $a['cid'] ) ) {
			$body .= 'Content-ID: <' . str_replace( array( "\r", "\n", '<', '>' ), '', (string) $a['cid'] ) . ">\r\n";
		}
		$body .= "\r\n" . chunk_split( (string) ( $a['content'] ?? '' ), 76, "\r\n" );
	}
	return implode( "\r\n", $h ) . "\r\n\r\n" . $body . '--' . $seed . "-m--\r\n";
}

/* ---------- Folders ---------- */

/**
 * The role of a server folder: inbox, sent, junk, trash, archive or drafts ('' for none). A special-use flag wins over
 * the folder's name.
 *
 * @param string   $name  Folder name (UTF-8).
 * @param string[] $flags LIST attributes.
 */
function mailweb_imap_folder_role( string $name, array $flags ): string {
	if ( 'INBOX' === strtoupper( $name ) ) {
		return 'inbox';
	}
	$by = array( '\\sent' => 'sent', '\\junk' => 'junk', '\\trash' => 'trash', '\\archive' => 'archive', '\\drafts' => 'drafts' );
	foreach ( $flags as $f ) {
		if ( isset( $by[ strtolower( $f ) ] ) ) {
			return $by[ strtolower( $f ) ];
		}
	}
	$leaf  = strtolower( trim( (string) preg_replace( '#^.*[./]#', '', $name ) ) );
	$names = array(
		'sent'          => 'sent',
		'sent items'    => 'sent',
		'sent mail'     => 'sent',
		'sent messages' => 'sent',
		'junk'          => 'junk',
		'spam'          => 'junk',
		'junk email'    => 'junk',
		'bulk mail'     => 'junk',
		'trash'         => 'trash',
		'deleted items' => 'trash',
		'deleted messages' => 'trash',
		'bin'           => 'trash',
		'archive'       => 'archive',
		'archives'      => 'archive',
		'drafts'        => 'drafts',
		'draft'         => 'drafts',
	);
	return $names[ $leaf ] ?? '';
}

/**
 * The server's folders keyed by the path the inbox screens use: INBOX, INBOX.Sent, INBOX.Junk, INBOX.Trash,
 * INBOX.Archive, INBOX.Drafts, and INBOX.<name> for any other (characters outside letters, digits, space, dot and dash
 * become a dash). A role is given to the first folder that has it.
 *
 * @param array<int, array{name: string, delimiter: string, flags: string[]}> $listed From mailweb_imap_parse_list().
 * @return array<string, array{name: string, special: string}> canonical path => real name and the special-use flag shown.
 */
function mailweb_imap_canonical_folders( array $listed ): array {
	$roles = array( 'sent' => 'INBOX.Sent', 'junk' => 'INBOX.Junk', 'trash' => 'INBOX.Trash', 'archive' => 'INBOX.Archive', 'drafts' => 'INBOX.Drafts' );
	$spec  = array( 'sent' => '\\Sent', 'junk' => '\\Junk', 'trash' => '\\Trash', 'archive' => '\\Archive', 'drafts' => '\\Drafts' );
	$out   = array();
	foreach ( $listed as $f ) {
		if ( preg_grep( '/^\\\\Noselect$/i', $f['flags'] ) || preg_grep( '/^\\\\NonExistent$/i', $f['flags'] ) ) {
			continue;
		}
		$role = mailweb_imap_folder_role( $f['name'], $f['flags'] );
		if ( 'inbox' === $role ) {
			$out['INBOX'] = array( 'name' => $f['name'], 'special' => '' );
			continue;
		}
		if ( '' !== $role && ! isset( $out[ $roles[ $role ] ] ) ) {
			$out[ $roles[ $role ] ] = array( 'name' => $f['name'], 'special' => $spec[ $role ] );
			continue;
		}
		$leaf = (string) preg_replace( '/[^\w .-]/u', '-', (string) preg_replace( '/^INBOX[.\/]/i', '', $f['name'] ) );
		$key  = 'INBOX.' . $leaf;
		for ( $n = 2; isset( $out[ $key ] ); $n++ ) {
			$key = 'INBOX.' . $leaf . ' ' . $n;
		}
		$out[ $key ] = array( 'name' => $f['name'], 'special' => '' );
	}
	return $out;
}

/* ---------- Replied ---------- */

/**
 * The set of Message-IDs that messages in Sent answer (their In-Reply-To and References).
 *
 * @param array<int, array<string, mixed>> $sent_rows List rows of the Sent folder: inReplyTo and references, as lists
 *                                                    of IDs or as header text.
 * @return array<string, true> Message-ID (lower case, no angle brackets) => true.
 */
function mailweb_sent_reference_set( array $sent_rows ): array {
	$set = array();
	foreach ( $sent_rows as $r ) {
		foreach ( array( 'inReplyTo', 'references' ) as $k ) {
			$v   = $r[ $k ] ?? array();
			$ids = is_array( $v ) ? array_map( static fn( $x ) => strtolower( trim( (string) $x, '<> ' ) ), $v ) : mailweb_imap_message_ids( (string) $v );
			foreach ( $ids as $id ) {
				if ( '' !== $id ) {
					$set[ $id ] = true;
				}
			}
		}
	}
	return $set;
}

/**
 * The Message-IDs that the newest messages in Sent answer, read through the mail transport (the same call the inbox
 * uses, so a test passes a stub). Nothing is cached here.
 *
 * @param callable $call   ( method, path ): [ status, data, headers ], like mailweb_call().
 * @param string   $folder Path of the Sent folder in the transport's API (without the trailing /messages).
 * @param int      $limit  How many of the newest Sent messages to read (at most 100).
 * @return array<string, true>|null The set, or null when the transport failed (the caller then uses the Answered flag only).
 */
function mailweb_fetch_sent_references( callable $call, string $folder, int $limit = 100 ): ?array {
	$r = $call( 'GET', $folder . '/messages?' . http_build_query( array( 'page' => 1, 'perPage' => max( 1, min( 100, $limit ) ), 'sort' => '-date' ) ) );
	if ( ! is_array( $r ) || 200 !== (int) ( $r[0] ?? 0 ) || ! is_array( $r[1] ?? null ) ) {
		return null;
	}
	$rows = isset( $r[1]['data'] ) ? $r[1]['data'] : $r[1];
	return mailweb_sent_reference_set( is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array() );
}

/**
 * Has a message been replied to, as far as Sent shows? True when its Message-ID is in the set, or the server's Answered
 * flag is on (the fallback).
 *
 * @param array<string, mixed> $row         Message row: messageId (list of one ID or text), answered (bool).
 * @param array<string, true>  $sent_set    From mailweb_sent_reference_set().
 */
function mailweb_msg_is_replied( array $row, array $sent_set ): bool {
	if ( ! empty( $row['answered'] ) ) {
		return true;
	}
	$v   = $row['messageId'] ?? '';
	$ids = is_array( $v ) ? array_map( static fn( $x ) => strtolower( trim( (string) $x, '<> ' ) ), $v ) : mailweb_imap_message_ids( (string) $v );
	if ( ! $ids && '' !== trim( (string) $v ) && ! is_array( $v ) ) {
		$ids = array( strtolower( trim( (string) $v, '<> ' ) ) ); // an ID without brackets
	}
	foreach ( $ids as $id ) {
		if ( '' !== $id && isset( $sent_set[ $id ] ) ) {
			return true;
		}
	}
	return false;
}
