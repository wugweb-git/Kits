<?php
/**
 * Mail: one inbox in WordPress for every Hostinger mailbox.
 *
 * Everything is read from and written to the Hostinger mailboxes through the Mail API, so webmail and WordPress always
 * show the same mail, flags and folders. Nothing from the mailboxes is copied into WordPress.
 *
 * - Mailboxes: every mailbox the token sees, one at a time or all mixed.
 * - Folders: Inbox, Sent, Archive, Spam, Trash (and any others), with unread counts; plus a "Website forms" folder when
 *   a site supplies its form messages through the `mailweb_forms_source` filter (see mailweb_forms()).
 * - List: 25 a page, newest first, unread in bold, search (sender, subject, body).
 * - Read: the message in a sandboxed frame (no scripts; remote pictures off until "Show pictures"), attachments to
 *   download. Opening a message marks it read in webmail too.
 * - Reply, Reply all, Forward, New message: sent from the mailbox through the Mail API (inReplyTo / forwardOf keep the
 *   thread; the original is flagged Answered / Forwarded); a copy lands in the mailbox's Sent. The mailbox's signature
 *   is added.
 * - Archive, Move, Spam / Not spam, Delete (to Trash only; nothing is ever deleted for good), Mark read / unread.
 * - Who: administrators and editors. Every action checks a nonce. Sending: at most 30 an hour. No message text is
 *   logged anywhere.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

defined( 'MAILWEB_CAP' ) || define( 'MAILWEB_CAP', 'manage_mailweb' ); // includes/core/caps.php: administrators; the filter mailweb_caps_from widens it
const MAILWEB_PER_PAGE  = 25;
const MAILWEB_SEND_HOUR = 30;
const MAILWEB_FORMS     = 'forms'; // the "Website forms" folder (mailweb_forms())
const MAILWEB_MAX_ATTACH = 10485760; // attachments per message: 10 MB in total

/**
 * The website forms source, or null. A site shows its form messages in Mail by returning an array of callables from
 * the `mailweb_forms_source` filter:
 * - label  (string)                   Folder name (default "Website forms").
 * - list   fn( $page, $per ): array   ['items' => list of [id, name, email, subject, date, unread, replied?], 'total' => int].
 * - unread fn(): int                  Unread count.
 * - get    fn( $id ): array|null      [subject, email, date, text, fields => [label => value]].
 * - mark   fn( $id, $what ): bool     $what = read, unread or trash (to the WordPress Trash: restorable).
 * - replied fn( $id ): void           Optional: a reply was sent.
 *
 * @return array|null
 */
function mailweb_forms() {
	static $src = false;
	if ( false === $src ) {
		$s   = apply_filters( 'mailweb_forms_source', null );
		$src = is_array( $s ) && isset( $s['list'], $s['unread'], $s['get'], $s['mark'] ) ? $s + array( 'label' => __( 'Website forms', 'mailweb' ) ) : null;
	}
	return $src;
}

/* ---------- Mail API ---------- */

/**
 * One Mail API call. Returns [code, data (decoded JSON or raw body), headers].
 *
 * @param string     $method GET, POST, PATCH, DELETE.
 * @param string     $path   Path after the host.
 * @param array|null $body   JSON body.
 * @param bool       $raw    Return the raw body (attachments).
 * @return array
 */
function mailweb_call( $method, $path, $body = null, $raw = false ) {
	// Delegates to the active provider (providers.php). The default Hostinger adapter makes the same request this
	// function used to make directly; a future IMAP adapter is swapped in with the `mailweb_provider` filter.
	return mailweb_provider()->request( (string) $method, (string) $path, $body, (bool) $raw );
}

/** The API path of a mailbox's folder. */
function mailweb_fpath( $key, $folder ) {
	return '/api/v1/mailboxes/' . rawurlencode( mailweb_box_id( $key ) ) . '/folders/' . rawurlencode( $folder );
}

/** A mailbox's folders (path => [name, unread, total]), cached for a minute. */
function mailweb_folders( $key, $fresh = false ) {
	$c = get_transient( 'mailweb_folders_' . $key );
	if ( is_array( $c ) && ! $fresh ) {
		return $c;
	}
	list( $code, $j ) = mailweb_call( 'GET', '/api/v1/mailboxes/' . rawurlencode( mailweb_box_id( $key ) ) . '/folders' );
	$out = array();
	foreach ( 200 === $code ? (array) ( $j['data'] ?? $j ) : array() as $f ) {
		$p = (string) ( $f['path'] ?? '' );
		if ( '' === $p ) {
			continue;
		}
		$out[ $p ] = array( mailweb_folder_label( $p, (string) ( $f['specialUse'] ?? '' ) ), (int) ( $f['unreadCount'] ?? 0 ), (int) ( $f['messageCount'] ?? 0 ) );
	}
	$order = array( 'INBOX' => 0, 'INBOX.Drafts' => 1, 'INBOX.Sent' => 2, 'INBOX.Archive' => 3, 'INBOX.Junk' => 4, 'INBOX.Trash' => 5 );
	uksort( $out, fn( $a, $b ) => ( $order[ $a ] ?? 9 ) <=> ( $order[ $b ] ?? 9 ) ?: strcmp( $a, $b ) );
	if ( $out ) {
		set_transient( 'mailweb_folders_' . $key, $out, MINUTE_IN_SECONDS );
	}
	return $out;
}

function mailweb_folder_label( $path, $special = '' ) {
	$names = array( 'INBOX' => __( 'Inbox', 'mailweb' ), 'INBOX.Drafts' => __( 'Drafts', 'mailweb' ), 'INBOX.Sent' => __( 'Sent', 'mailweb' ), 'INBOX.Archive' => __( 'Archive', 'mailweb' ), 'INBOX.Junk' => __( 'Spam', 'mailweb' ), 'INBOX.Trash' => __( 'Trash', 'mailweb' ) );
	$by    = array( '\\Drafts' => __( 'Drafts', 'mailweb' ), '\\Sent' => __( 'Sent', 'mailweb' ), '\\Junk' => __( 'Spam', 'mailweb' ), '\\Trash' => __( 'Trash', 'mailweb' ), '\\Archive' => __( 'Archive', 'mailweb' ) );
	return $names[ $path ] ?? ( $by[ $special ] ?? preg_replace( '/^INBOX\./', '', $path ) );
}

/** The folder with a role (Trash, Junk, Archive) in a mailbox; Archive is made when missing. */
function mailweb_role_folder( $key, $role ) {
	$want = array( 'trash' => 'INBOX.Trash', 'junk' => 'INBOX.Junk', 'archive' => 'INBOX.Archive', 'inbox' => 'INBOX' )[ $role ] ?? 'INBOX';
	$have = mailweb_folders( $key );
	if ( 'INBOX.Archive' === $want && ! isset( $have[ $want ] ) ) {
		mailweb_call( 'POST', '/api/v1/mailboxes/' . rawurlencode( mailweb_box_id( $key ) ) . '/folders', array( 'name' => 'Archive' ) ); // makes INBOX.Archive
		delete_transient( 'mailweb_folders_' . $key );
	}
	return $want;
}

/**
 * The Message-IDs the newest messages in a mailbox's Sent folder answer, cached for five minutes. Empty when the mailbox
 * has no Sent folder or the transport gave no In-Reply-To / References (then only the server's Answered flag counts).
 *
 * @param string $key Mailbox key.
 * @return array<string, true>
 */
function mailweb_sent_refs( $key ) {
	$c = get_transient( 'mailweb_sent_refs_' . $key );
	if ( is_array( $c ) ) {
		return $c;
	}
	$path = mailweb_role_path( 'sent' );
	if ( ! isset( mailweb_folders( $key )[ $path ] ) ) {
		return array();
	}
	$set = mailweb_fetch_sent_references( 'mailweb_call', mailweb_fpath( $key, $path ) );
	if ( null === $set ) {
		return array(); // the transport failed: nothing cached, the next list tries again
	}
	set_transient( 'mailweb_sent_refs_' . $key, $set, 5 * MINUTE_IN_SECONDS );
	return $set;
}

/** "Name <address>" of an API address object (or list). */
function mailweb_who( $a, $name_only = false ) {
	if ( is_array( $a ) && isset( $a[0] ) ) {
		$a = $a[0];
	}
	$n = is_array( $a ) ? trim( (string) ( $a['name'] ?? '' ) ) : '';
	$e = is_array( $a ) ? strtolower( trim( (string) ( $a['address'] ?? '' ) ) ) : '';
	if ( $name_only ) {
		return '' !== $n ? $n : $e;
	}
	return '' !== $n ? $n . ' <' . $e . '>' : $e;
}

/** Our own addresses (mailboxes and aliases). */
function mailweb_own() {
	return array_merge( array_values( mailweb_all_boxes() ), array_keys( mailweb_aliases() ) );
}

/* ---------- Folders by role (so "All mailboxes" can mix them) ---------- */

/** Folder roles shown above the list, in order: role => [label, path]. */
function mailweb_roles() {
	return array(
		'inbox'   => array( __( 'Inbox', 'mailweb' ), 'INBOX' ),
		'drafts'  => array( __( 'Drafts', 'mailweb' ), 'INBOX.Drafts' ),
		'sent'    => array( __( 'Sent', 'mailweb' ), 'INBOX.Sent' ),
		'archive' => array( __( 'Archive', 'mailweb' ), 'INBOX.Archive' ),
		'spam'    => array( __( 'Spam', 'mailweb' ), 'INBOX.Junk' ),
		'trash'   => array( __( 'Trash', 'mailweb' ), 'INBOX.Trash' ),
	);
}

function mailweb_role_path( $role ) {
	return mailweb_roles()[ $role ][1] ?? 'INBOX';
}

function mailweb_role_of( $path ) {
	foreach ( mailweb_roles() as $r => $v ) {
		if ( $v[1] === $path ) {
			return $r;
		}
	}
	return 'inbox';
}

/* ---------- Screen state ---------- */

/** Current view: box (a mailbox key or 'all'), folder role, page, search, message UID or form item. */
function mailweb_view_state() {
	$boxes = mailweb_all_boxes();
	$key   = sanitize_key( wp_unslash( $_GET['box'] ?? 'all' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$key   = isset( $boxes[ $key ] ) ? $key : 'all';
	$f     = sanitize_key( wp_unslash( $_GET['folder'] ?? 'inbox' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$f     = ( MAILWEB_FORMS === $f && mailweb_forms() ) || isset( mailweb_roles()[ $f ] ) ? $f : 'inbox';
	return array(
		'box'    => $key,
		'folder' => $f,
		'page'   => max( 1, absint( $_GET['paged'] ?? 1 ) ), // phpcs:ignore WordPress.Security.NonceVerification
		'q'      => trim( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ), // phpcs:ignore WordPress.Security.NonceVerification
		'uid'    => absint( $_GET['uid'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification
		'item'   => absint( $_GET['item'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification
		'view'   => sanitize_key( wp_unslash( $_GET['view'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification -- the list (box) a message was opened from
	);
}

/** URL of a single action (admin-post, nonced). */
function mailweb_act_url( $act, $args = array() ) {
	return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'mailweb_act', 'do' => $act ), $args ), admin_url( 'admin-post.php' ) ), 'mailweb_act' );
}

/** Mailboxes in the current view. */
function mailweb_view_boxes( $box ) {
	$all = mailweb_all_boxes();
	return 'all' === $box ? $all : array( $box => $all[ $box ] );
}

/** Unread count of a role across the boxes in view. */
function mailweb_role_unread( $role, $box ) {
	$n = 0;
	foreach ( array_keys( mailweb_view_boxes( $box ) ) as $k ) {
		$n += (int) ( mailweb_folders( $k )[ mailweb_role_path( $role ) ][1] ?? 0 );
	}
	return $n;
}

/**
 * The bulk actions a folder offers (the Inbox screen's menu and its route's check).
 *
 * @param string $folder Folder role, or MAILWEB_FORMS.
 * @return array action => label
 */
function mailweb_bulk_actions( $folder ) {
	if ( MAILWEB_FORMS === $folder ) {
		return array(
			'read'   => __( 'Mark read', 'mailweb' ),
			'unread' => __( 'Mark unread', 'mailweb' ),
			'trash'  => __( 'Move to Trash', 'mailweb' ),
		);
	}
	$a = array(
		'read'   => __( 'Mark read', 'mailweb' ),
		'unread' => __( 'Mark unread', 'mailweb' ),
	);
	if ( ! in_array( $folder, array( 'archive', 'trash' ), true ) ) {
		$a['archive'] = __( 'Archive', 'mailweb' );
	}
	if ( 'inbox' !== $folder ) {
		$a['inbox'] = 'spam' === $folder ? __( 'Not spam', 'mailweb' ) : __( 'Move to Inbox', 'mailweb' );
	}
	if ( ! in_array( $folder, array( 'spam', 'sent' ), true ) ) {
		$a['spam'] = __( 'Spam', 'mailweb' );
	}
	if ( 'trash' !== $folder ) {
		$a['trash'] = __( 'Move to Trash', 'mailweb' );
	}
	return $a;
}

/**
 * One page of the list, for one mailbox, all mailboxes mixed (newest first) or the Website forms folder. Read from the
 * Mail API (or the forms source); nothing is marked or moved.
 *
 * @param array $s State: box, folder, page, q (mailweb_view_state()).
 * @return array { items: rows, total: int, failed: bool }
 */
function mailweb_list_rows( $s ) {
	$per  = max( 1, (int) ( $s['per'] ?? MAILWEB_PER_PAGE ) );
	$page = max( 1, (int) $s['page'] );
	if ( MAILWEB_FORMS === $s['folder'] ) {
		$res   = mailweb_forms() ? (array) call_user_func( mailweb_forms()['list'], $page, $per ) : array();
		$items = array();
		foreach ( (array) ( $res['items'] ?? array() ) as $f ) {
			$name    = trim( (string) ( $f['name'] ?? '' ) );
			$email   = trim( (string) ( $f['email'] ?? '' ) );
			$items[] = array(
				'id'      => 'form|' . (int) $f['id'],
				'item'    => (int) $f['id'],
				'from'    => '' !== $name ? $name : $email,
				'email'   => $email,
				'subject' => (string) ( $f['subject'] ?? '' ),
				'date'    => (string) ( $f['date'] ?? '' ),
				'unseen'  => ! empty( $f['unread'] ),
				'files'   => false,
				'answered' => ! empty( $f['replied'] ),
				'ts'      => (int) strtotime( get_gmt_from_date( (string) ( $f['date'] ?? '' ) ) . ' UTC' ), // forms give site time
			);
		}
		return array(
			'items'  => $items,
			'total'  => (int) ( $res['total'] ?? 0 ),
			'failed' => false,
		);
	}
	$path  = mailweb_role_path( $s['folder'] );
	$rows  = array();
	$total = 0;
	$boxes = mailweb_view_boxes( $s['box'] );
	$mixed = count( $boxes ) > 1;
	// Mixed: each mailbox's newest page*per (at most $cap), read in API pages of up to 100, merged by date.
	// One mailbox: its own page.
	$cap  = 500;
	$need = $mixed ? min( $page * $per, $cap ) : $per;
	$size = $mixed ? min( 100, $need ) : $per;
	$asks = $mixed ? (int) ceil( $need / $size ) : 1;
	$okay = 0;
	$sent = 'sent' === $s['folder'];
	foreach ( $boxes as $key => $addr ) {
		if ( ! isset( mailweb_folders( $key )[ $path ] ) ) {
			continue; // this mailbox has no such folder (yet).
		}
		$ok   = false;
		$got  = 0;
		$sum  = 0;
		$refs = null;
		for ( $p = 1; $p <= $asks; $p++ ) {
			$qs = array(
				'page'    => $mixed ? $p : $page,
				'perPage' => $size,
				'sort'    => '-date',
			);
			if ( '' !== $s['q'] ) {
				list( $code, $j ) = mailweb_call( 'POST', mailweb_fpath( $key, $path ) . '/messages/search?' . http_build_query( $qs ), array( 'text' => $s['q'] ) );
			} else {
				list( $code, $j ) = mailweb_call( 'GET', mailweb_fpath( $key, $path ) . '/messages?' . http_build_query( $qs ) );
			}
			if ( 200 !== $code ) {
				break;
			}
			$ok   = true;
			$sum  = (int) ( $j['pagination']['total'] ?? 0 );
			$data = (array) ( $j['data'] ?? array() );
			if ( null === $refs ) {
				// Replied: a message in Sent that names this one in In-Reply-To / References (the Answered flag stays as the fallback).
				$refs = ! $sent && apply_filters( 'mailweb_check_sent_replies', true ) ? mailweb_sent_refs( $key ) : array();
			}
			foreach ( $data as $m ) {
				$rows[] = array(
					'id'      => $key . '|' . (int) $m['uid'],
					'box'     => $key,
					'uid'     => (int) $m['uid'],
					'from'    => $sent ? implode( ', ', array_map( fn( $a ) => mailweb_who( $a, true ), (array) ( $m['to'] ?? array() ) ) ) : mailweb_who( $m['from'] ?? array(), true ),
					'email'   => $sent ? '' : implode( '', mailweb_addresses( array( $m['from'] ?? array() ) ) ),
					'subject' => trim( (string) ( $m['subject'] ?? '' ) ),
					'date'    => (string) ( $m['date'] ?? '' ),
					'unseen'  => ! empty( $m['unseen'] ),
					'files'   => ! empty( $m['attachments'] ),
					'mailbox' => $addr,
					'answered' => mailweb_msg_is_replied(
						array(
							'messageId' => $m['messageId'] ?? '',
							'answered'  => in_array( '\\Answered', (array) ( $m['flags'] ?? array() ), true ),
						),
						$refs
					),
					'forwarded' => in_array( '$Forwarded', (array) ( $m['flags'] ?? array() ), true ),
					'ts'      => (int) strtotime( (string) ( $m['date'] ?? '' ) ),
				);
			}
			$got += count( $data );
			if ( count( $data ) < $size || ( $sum && $got >= $sum ) ) {
				break; // this mailbox has no more.
			}
		}
		if ( ! $ok ) {
			continue;
		}
		++$okay;
		$total += $sum;
	}
	if ( $mixed ) {
		// Each mailbox is read to at most $cap, so only the newest $cap merged messages are in the right order:
		// the pager offers no more than that. Older mail: choose one mailbox.
		$total = min( $total, $cap );
		usort( $rows, fn( $a, $b ) => (int) strtotime( $b['date'] ) <=> (int) strtotime( $a['date'] ) ); // newest first; unreadable dates last.
		$rows = array_slice( $rows, ( $page - 1 ) * $per, $per );
	}
	return array(
		'items'  => $rows,
		'total'  => $total,
		'failed' => ! $okay && $boxes,
	);
}

/* ---------- Bulk actions and the page ---------- */

/**
 * Apply one action to several messages ("box|uid") or website form items ("form|id").
 *
 * @return bool All succeeded.
 */
function mailweb_bulk( $act, $ids, $role ) {
	$boxes = mailweb_all_boxes();
	$ok    = true;
	foreach ( $ids as $id ) {
		list( $key, $uid ) = array_pad( explode( '|', (string) $id, 2 ), 2, '' );
		$uid = absint( $uid );
		if ( 'form' === $key ) {
			if ( mailweb_forms() && in_array( $act, array( 'read', 'unread', 'trash' ), true ) ) {
				$ok = (bool) call_user_func( mailweb_forms()['mark'], $uid, $act ) && $ok;
			}
			continue;
		}
		if ( ! isset( $boxes[ $key ] ) || ! $uid ) {
			continue;
		}
		$path = mailweb_role_path( $role );
		if ( 'read' === $act || 'unread' === $act ) {
			list( $code ) = mailweb_call( 'PATCH', mailweb_fpath( $key, $path ) . '/messages/' . $uid, array( ( 'read' === $act ? 'addFlags' : 'removeFlags' ) => array( '\\Seen' ) ) );
		} else {
			$to = mailweb_role_folder( $key, array( 'archive' => 'archive', 'trash' => 'trash', 'spam' => 'junk', 'inbox' => 'inbox' )[ $act ] ?? 'inbox' );
			if ( $to === $path ) {
				continue;
			}
			list( $code ) = mailweb_call( 'POST', mailweb_fpath( $key, $path ) . '/messages/' . $uid . '/move', array( 'targetFolder' => $to ) );
		}
		$ok = $ok && $code >= 200 && $code < 300;
		delete_transient( 'mailweb_folders_' . $key );
	}
	if ( function_exists( 'mailweb_overview_flush' ) ) {
		mailweb_overview_flush();
	}
	return $ok;
}

/**
 * The Inbox view this request asks for that the page draws itself: 'compose', 'item' (a website form message),
 * 'message' (one mailbox message), or '' for the list (the shell screen).
 *
 * @param array $s State (mailweb_view_state()).
 * @return string
 */
function mailweb_inbox_view( $s ) {
	if ( isset( $_GET['compose'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return 'compose';
	}
	if ( MAILWEB_FORMS === $s['folder'] && $s['item'] ) {
		return 'item';
	}
	return $s['uid'] && 'all' !== $s['box'] ? 'message' : '';
}

/** Result notice after an action: a toast (the success ones go away by themselves, an error stays until it is closed). */
function mailweb_notice() {
	$n = sanitize_key( $_GET['mailweb_done'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	$t = array(
		'sent'     => array( 'success', __( 'Message sent. A copy is in Sent.', 'mailweb' ) ),
		'moved'    => array( 'success', __( 'Message moved.', 'mailweb' ) ),
		'trashed'  => array( 'success', __( 'Moved to Trash.', 'mailweb' ) ),
		'flagged'  => array( 'success', __( 'Done.', 'mailweb' ) ),
		'fail'     => array( 'error', __( 'That did not work: the mail server refused it. Nothing was changed.', 'mailweb' ) ),
		/* translators: %d: number of messages that may be sent per hour. */
		'limit'    => array( 'error', sprintf( __( 'Sending paused: %d messages were sent in the last hour. Try again later.', 'mailweb' ), MAILWEB_SEND_HOUR ) ),
		'missing'  => array( 'error', __( 'Add a recipient and a subject or message.', 'mailweb' ) ),
		'toolarge' => array( 'error', __( 'Attachments are limited to 10 MB in total.', 'mailweb' ) ),
		'drafted'  => array( 'success', __( 'Draft saved.', 'mailweb' ) ),
		'draftoff' => array( 'error', __( 'This mail provider cannot save drafts from MailWeb. Send the message, or keep it in webmail.', 'mailweb' ) ),
	);
	if ( isset( $t[ $n ] ) ) {
		wp_admin_notice( esc_html( $t[ $n ][1] ), array( 'type' => $t[ $n ][0], 'attributes' => array( 'data-mailweb-toast' => $t[ $n ][0] ) ) );
	}
}

/** A date as j M Y with the calendar icon. */
function mailweb_day( $date ) {
	$t = $date ? strtotime( (string) $date ) : false;
	return $t ? '<span class="mailweb-nowrap">' . mailweb_icon( 'calendar' ) . ' ' . esc_html( wp_date( 'j M Y', $t ) ) . '</span>' : '–';
}

/**
 * One single action as a small form with a real button (a POST with the nonce; the handler reads the request as it always did).
 *
 * @param string $act   The action (archive, trash, spam, inbox, unread, formunread, formtrash).
 * @param array  $args  Fields the action needs (box, folder, uid, view, item).
 * @param string $label Button text.
 * @param string $icon  Icon name.
 * @param array  $btn   Extra mailweb_btn() arguments (variant, size).
 */
function mailweb_act_form( string $act, array $args, string $label, string $icon, array $btn = array() ): string {
	$out = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mailweb-inline-form">' . wp_nonce_field( 'mailweb_act', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="mailweb_act"><input type="hidden" name="do" value="' . esc_attr( $act ) . '">';
	foreach ( $args as $k => $v ) {
		$out .= '<input type="hidden" name="' . esc_attr( (string) $k ) . '" value="' . esc_attr( (string) $v ) . '">';
	}
	return $out . mailweb_btn( $label, $icon, $btn + array( 'type' => 'submit' ) ) . '</form>';
}

/** The facts of a message or a form entry: label and value pairs, left-aligned. */
function mailweb_facts( array $rows ): string {
	$out = '<dl class="mailweb-facts">';
	foreach ( $rows as $label => $html ) {
		$out .= '<dt>' . esc_html( (string) $label ) . '</dt><dd>' . $html . '</dd>';
	}
	return $out . '</dl>';
}

/** One mailbox message: the actions on top, then the facts, the message in its frame, the attachments. */
function mailweb_section_inbox_message( $s ) {
	$path = mailweb_role_path( $s['folder'] );
	$msg  = mailweb_get( $s['box'], $path, $s['uid'] );
	$view = 'all' === $s['view'] || isset( mailweb_all_boxes()[ $s['view'] ] ) ? $s['view'] : $s['box'];
	$back = add_query_arg( array( 'page' => 'mailweb', 'box' => $view, 'folder' => $s['folder'] ), admin_url( 'admin.php' ) );
	mailweb_notice();
	if ( ! $msg ) {
		echo '<div class="mailweb-actions">' . mailweb_btn( __( 'Back to the list', 'mailweb' ), 'arrow-left', array( 'href' => $back, 'size' => 'sm' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo mailweb_state( 'error', __( 'This message could not be opened', 'mailweb' ), __( 'It may have been moved or deleted in webmail.', 'mailweb' ), mailweb_btn( __( 'Back to the list', 'mailweb' ), 'arrow-left', array( 'href' => $back, 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	mailweb_mark_seen( $s['box'], $path, (int) $s['uid'], $msg );
	$m                    = $msg['m'];
	$images               = ! empty( $_GET['images'] ); // phpcs:ignore WordPress.Security.NonceVerification
	list( $doc, $remote ) = mailweb_message_doc( $s['box'], $path, (int) $s['uid'], $msg, $images );
	$u                    = array( 'box' => $s['box'], 'folder' => $path, 'uid' => $s['uid'], 'view' => $view );
	$c                    = fn( $mode ) => add_query_arg( array( 'page' => 'mailweb', 'box' => $s['box'], 'folder' => $s['folder'], 'uid' => $s['uid'], 'compose' => $mode, 'view' => $view ), admin_url( 'admin.php' ) );

	echo '<div class="mailweb-actions">';
	echo mailweb_btn( __( 'Back to the list', 'mailweb' ), 'arrow-left', array( 'href' => $back, 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( 'drafts' === $s['folder'] ) {
		echo mailweb_btn( __( 'Edit draft', 'mailweb' ), 'pen-line', array( 'href' => $c( 'draft' ), 'variant' => 'primary', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		echo mailweb_btn( __( 'Reply', 'mailweb' ), 'reply', array( 'href' => $c( 'reply' ), 'variant' => 'primary', 'size' => 'sm' ) ) . mailweb_btn( __( 'Reply all', 'mailweb' ), 'users', array( 'href' => $c( 'all' ), 'size' => 'sm' ) ) . mailweb_btn( __( 'Forward', 'mailweb' ), 'forward', array( 'href' => $c( 'forward' ), 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( 'archive' !== $s['folder'] && 'trash' !== $s['folder'] && 'drafts' !== $s['folder'] ) {
		echo mailweb_act_form( 'archive', $u, __( 'Archive', 'mailweb' ), 'download', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( 'inbox' !== $s['folder'] ) {
		echo mailweb_act_form( 'inbox', $u, 'spam' === $s['folder'] ? __( 'Not spam', 'mailweb' ) : __( 'Move to Inbox', 'mailweb' ), 'inbox', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( 'spam' !== $s['folder'] && 'sent' !== $s['folder'] && 'drafts' !== $s['folder'] ) {
		echo mailweb_act_form( 'spam', $u, __( 'Spam', 'mailweb' ), 'ban', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo mailweb_act_form( 'unread', $u, __( 'Mark unread', 'mailweb' ), 'mail', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( 'trash' !== $s['folder'] ) {
		echo mailweb_act_form( 'trash', $u, __( 'Move to Trash', 'mailweb' ), 'trash', array( 'size' => 'sm', 'variant' => 'danger' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	$others = array_diff_key( mailweb_folders( $s['box'] ), array( $path => 1 ) );
	if ( $others ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mailweb-inline-form mailweb-move">';
		wp_nonce_field( 'mailweb_act' );
		echo '<input type="hidden" name="action" value="mailweb_act"><input type="hidden" name="do" value="move"><input type="hidden" name="box" value="' . esc_attr( $s['box'] ) . '"><input type="hidden" name="folder" value="' . esc_attr( $path ) . '"><input type="hidden" name="uid" value="' . (int) $s['uid'] . '"><input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
		echo '<label class="screen-reader-text" for="awm-move">' . esc_html__( 'Move to folder', 'mailweb' ) . '</label><select id="awm-move" name="to">';
		foreach ( $others as $p => $f ) {
			echo '<option value="' . esc_attr( $p ) . '">' . esc_html( $f[0] ) . '</option>';
		}
		echo '</select>' . mailweb_btn( __( 'Move', 'mailweb' ), 'folder', array( 'type' => 'submit', 'size' => 'sm' ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div>';

	$facts = array(
		__( 'From', 'mailweb' ) => '<strong>' . esc_html( mailweb_who( $m['from'] ?? array() ) ) . '</strong>',
		__( 'To', 'mailweb' )   => esc_html( implode( ', ', array_map( 'mailweb_who', (array) ( $m['to'] ?? array() ) ) ) ),
	);
	if ( ! empty( $m['cc'] ) ) {
		$facts[ __( 'Cc', 'mailweb' ) ] = esc_html( implode( ', ', array_map( 'mailweb_who', (array) $m['cc'] ) ) );
	}
	$facts[ __( 'Date', 'mailweb' ) ] = mailweb_day( $m['date'] ?? '' ) . ( ! empty( $m['date'] ) ? ', ' . esc_html( wp_date( 'g:i a', strtotime( (string) $m['date'] ) ) ) : '' );
	/* translators: %s: mailbox address. */
	$sent_from = esc_html( sprintf( __( 'Sent from %s.', 'mailweb' ), mailweb_all_boxes()[ $s['box'] ] ) );
	echo '<div class="mailweb-card"><h2 class="mailweb-subject">' . esc_html( '' !== trim( (string) ( $m['subject'] ?? '' ) ) ? $m['subject'] : __( '(no subject)', 'mailweb' ) ) . '</h2>' . mailweb_facts( $facts ) . '<p class="mailweb-meta">' . $sent_from . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $remote && ! $images ) {
		wp_admin_notice( esc_html__( 'Pictures from the internet are hidden: they can tell the sender you opened the message.', 'mailweb' ) . ' <a href="' . esc_url( add_query_arg( 'images', 1 ) ) . '">' . esc_html__( 'Show pictures', 'mailweb' ) . '</a>', array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
	}
	echo '<iframe class="awm-frame" title="' . esc_attr__( 'Message', 'mailweb' ) . '" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" srcdoc="' . esc_attr( $doc ) . '"></iframe>';
	$files = array_filter( (array) ( $m['attachments'] ?? array() ), fn( $a ) => empty( $a['inline'] ) || empty( $a['contentId'] ) );
	if ( $files ) {
		echo '<section class="mailweb-section">' . mailweb_h( 2, __( 'Attachments', 'mailweb' ), 'paperclip' ) . '<ul class="mailweb-rows">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		foreach ( $files as $a ) {
			echo mailweb_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
				'<span class="mailweb-brand mailweb-brand--sm" aria-hidden="true">' . mailweb_icon( 'file' ) . '</span>',
				(string) ( $a['filename'] ?? __( 'attachment', 'mailweb' ) ),
				size_format( (int) ( $a['sizeBytes'] ?? 0 ) ),
				'',
				mailweb_btn( __( 'Download', 'mailweb' ), 'download', array( 'href' => mailweb_act_url( 'file', $u + array( 'att' => (string) $a['id'] ) ), 'size' => 'sm' ) )
			);
		}
		echo '</ul></section>';
	}
}

/** Whether this provider can keep a draft: an IMAP mailbox can (the message is appended to its Drafts folder); the Hostinger Mail API has no such route here. */
function mailweb_can_save_drafts(): bool {
	return function_exists( 'mailweb_provider_kind' ) && 'imap' === mailweb_provider_kind();
}

/**
 * Take a draft out of the Drafts folder once it is sent or replaced. An IMAP mailbox removes it for good (one UID, never the whole
 * folder); where that is not possible, or on the Hostinger Mail API, it moves to Trash like every other delete here.
 *
 * @param string $key    Mailbox key.
 * @param string $folder Folder path (INBOX.Drafts).
 * @param int    $uid    The draft's UID.
 */
function mailweb_discard_draft( string $key, string $folder, int $uid ): void {
	if ( 'INBOX.Drafts' !== $folder ) {
		return; // only ever a draft
	}
	if ( mailweb_can_save_drafts() ) {
		list( $code ) = mailweb_call( 'DELETE', mailweb_fpath( $key, $folder ) . '/messages/' . $uid );
		if ( 200 === $code ) {
			return;
		}
	}
	mailweb_call( 'POST', mailweb_fpath( $key, $folder ) . '/messages/' . $uid . '/move', array( 'targetFolder' => 'INBOX.Trash' ) );
}

/** New message / reply / forward: the fields in the shared label/field layout, the editor, then Send. */
function mailweb_section_inbox_compose( $s, $mode ) {
	$mode  = in_array( $mode, array( 'new', 'reply', 'all', 'forward', 'draft' ), true ) ? $mode : 'new';
	$boxes = mailweb_send_boxes();
	$from  = isset( $boxes[ $s['box'] ] ) ? $s['box'] : mailweb_default_from();
	$to    = $cc = array();
	$subj  = '';
	$quote = '';
	$ref   = '';
	$form  = 'new' !== $mode && MAILWEB_FORMS === $s['folder'] && $s['item'] && mailweb_forms() ? call_user_func( mailweb_forms()['get'], $s['item'] ) : null;
	if ( is_array( $form ) ) {
		$from  = mailweb_default_from();
		$to    = array_filter( array( (string) ( $form['email'] ?? '' ) ), 'is_email' );
		$subj  = mailweb_prefix( 'Re:', (string) ( $form['subject'] ?? '' ) );
		$quote = '<p></p><blockquote>' . wpautop( esc_html( (string) ( $form['text'] ?? '' ) ) ) . '</blockquote>';
	} elseif ( 'new' !== $mode && $s['uid'] && 'all' !== $s['box'] ) {
		$path = mailweb_role_path( $s['folder'] );
		$msg  = mailweb_get( $s['box'], $path, $s['uid'] );
		if ( $msg ) {
			$m   = $msg['m'];
			$own = mailweb_own();
			if ( 'draft' === $mode ) {
				$subj  = (string) ( $m['subject'] ?? '' );
				$to    = mailweb_addresses( $m['to'] ?? array() );
				$cc    = mailweb_addresses( $m['cc'] ?? array() );
				$mine  = strtolower( (string) ( $m['from']['address'] ?? ( $m['from'][0]['address'] ?? '' ) ) );
				$found = array_search( $mine, array_map( 'strtolower', $boxes ), true );
				$from  = false !== $found ? (string) $found : $from;
				$body  = trim( (string) ( $msg['t']['html'] ?? '' ) );
				$quote = '' !== $body ? wp_kses_post( preg_replace( '#<(script|style|head|title)[^>]*>.*?</\1>#is', '', $body ) ) : wpautop( esc_html( (string) ( $msg['t']['text'] ?? '' ) ) );
				$ref   = $path . '|' . (int) $s['uid'];
			} elseif ( 'forward' === $mode ) {
				$subj = mailweb_prefix( 'Fwd:', $m['subject'] ?? '' );
			} else {
				$subj = mailweb_prefix( 'Re:', $m['subject'] ?? '' );
				$to   = 'sent' === $s['folder'] ? mailweb_addresses( $m['to'] ?? array() ) : mailweb_addresses( array( $m['from'] ?? array() ) );
				if ( 'all' === $mode ) {
					$cc = array_values( array_diff( array_merge( mailweb_addresses( $m['to'] ?? array() ), mailweb_addresses( $m['cc'] ?? array() ) ), $own, $to ) );
				}
			}
			if ( 'draft' !== $mode ) {
			$ref   = $path . '|' . (int) $s['uid'];
			$body  = trim( (string) ( $msg['t']['html'] ?? '' ) );
			$body  = '' !== $body ? wp_kses_post( preg_replace( '#<(script|style|head|title)[^>]*>.*?</\1>#is', '', $body ) ) : wpautop( esc_html( (string) ( $msg['t']['text'] ?? '' ) ) );
			$when  = ! empty( $m['date'] ) ? wp_date( 'j M Y, g:i a', strtotime( (string) $m['date'] ) ) : '';
			$quote = '<p></p><p>' . esc_html(
				'forward' === $mode
				? __( '---------- Forwarded message ----------', 'mailweb' )
				/* translators: 1: date and time of the original message, 2: its sender. */
				: sprintf( __( 'On %1$s, %2$s wrote:', 'mailweb' ), $when, mailweb_who( $m['from'] ?? array() ) )
			) . '</p><blockquote>' . $body . '</blockquote>';
			}
		}
	}
	if ( ! isset( $boxes[ $from ] ) ) {
		$from = mailweb_default_from(); // only from mailboxes allowed to send
	}
	$sig    = trim( (string) mailweb_profile( $boxes[ $from ] ?? '' )['signature'] );
	$start  = 'draft' === $mode ? $quote : '<p></p>' . ( '' !== $sig ? '<div class="signature">' . wp_kses_post( $sig ) . '</div>' : '' ) . $quote; // a draft opens as it was saved
	$title  = array( 'new' => __( 'New message', 'mailweb' ), 'reply' => __( 'Reply', 'mailweb' ), 'all' => __( 'Reply all', 'mailweb' ), 'forward' => __( 'Forward', 'mailweb' ), 'draft' => __( 'Edit draft', 'mailweb' ) )[ $mode ];
	$cancel = $ref ? add_query_arg( array( 'page' => 'mailweb', 'box' => $s['box'], 'folder' => $s['folder'], 'uid' => $s['uid'], 'view' => $s['view'] ), admin_url( 'admin.php' ) ) : add_query_arg( array( 'page' => 'mailweb', 'box' => $s['box'], 'folder' => 'inbox' ), admin_url( 'admin.php' ) );
	mailweb_notice();
	echo mailweb_h( 2, $title, 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mailweb-compose">';
	wp_nonce_field( 'mailweb_act' );
	echo '<input type="hidden" name="action" value="mailweb_act"><input type="hidden" name="do" value="send"><input type="hidden" name="mode" value="' . esc_attr( $mode ) . '"><input type="hidden" name="ref" value="' . esc_attr( $ref ) . '"><input type="hidden" name="refbox" value="' . esc_attr( $s['box'] ) . '"><input type="hidden" name="item" value="' . (int) $s['item'] . '">';

	$pick = '<select id="awm-from" name="from">';
	foreach ( $boxes as $k => $a ) {
		$p     = function_exists( 'mailweb_profile' ) ? mailweb_profile( $a )['name'] : '';
		$pick .= '<option value="' . esc_attr( $k ) . '"' . selected( $k, $from, false ) . '>' . esc_html( ( '' !== $p ? $p . ' – ' : '' ) . $a ) . '</option>';
	}
	$pick .= '</select>';
	$card  = mailweb_field( 'awm-from', __( 'From', 'mailweb' ), $pick, $ref ? __( 'Sent from a different mailbox than the one the message is in, the reply carries no thread link (most mail apps still group it by subject).', 'mailweb' ) : '' );
	$card .= mailweb_field( 'awm-to', __( 'To', 'mailweb' ), '<input type="text" id="awm-to" name="to" value="' . esc_attr( implode( ', ', $to ) ) . '" required autocomplete="email" placeholder="' . esc_attr__( 'name@example.com, …', 'mailweb' ) . '">', __( 'Separate several addresses with a comma.', 'mailweb' ) );
	$show  = (bool) $cc;
	$card .= '<div class="mailweb-field mailweb-field--inline">' . mailweb_btn( __( 'Add Cc / Bcc', 'mailweb' ), 'add', array( 'variant' => 'ghost', 'size' => 'sm', 'attrs' => ' data-mailweb-toggle="awm-ccbcc" aria-controls="awm-ccbcc" aria-expanded="' . ( $show ? 'true' : 'false' ) . '"' ) ) . '</div>';
	$card .= '<div id="awm-ccbcc"' . ( $show ? '' : ' hidden' ) . '>' . mailweb_field( 'awm-cc', __( 'Cc', 'mailweb' ), '<input type="text" id="awm-cc" name="cc" value="' . esc_attr( implode( ', ', $cc ) ) . '" autocomplete="email">' ) . mailweb_field( 'awm-bcc', __( 'Bcc', 'mailweb' ), '<input type="text" id="awm-bcc" name="bcc" value="" autocomplete="email">' ) . '</div>';
	$card .= mailweb_field( 'title', __( 'Subject', 'mailweb' ), '<input type="text" name="subject" id="title" value="' . esc_attr( $subj ) . '" autocomplete="off">' );
	echo '<div class="mailweb-card">' . $card . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	echo '<section class="mailweb-section">' . mailweb_h( 2, __( 'Message', 'mailweb' ), 'mail' ) . '<div class="mailweb-editor">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	wp_editor( $start, 'awm_body', array( 'textarea_name' => 'body', 'media_buttons' => false, 'textarea_rows' => 18, 'editor_height' => 360 ) );
	$after = (string) apply_filters( 'mailweb_after_signature', '', 'inbox' );
	if ( '' !== $after ) {
		echo '<p class="mailweb-meta mailweb-after-sig">' . esc_html__( 'Added under your signature when sent:', 'mailweb' ) . '</p>' . wp_kses_post( $after );
	}
	echo '</div></section>';

	echo '<section class="mailweb-section">' . mailweb_h( 2, __( 'Attachments', 'mailweb' ), 'paperclip' ) . '<div class="mailweb-card">' . mailweb_field( 'awm-files', __( 'Files', 'mailweb' ), '<input type="file" id="awm-files" name="files[]" multiple>', __( 'Up to 10 MB in total.', 'mailweb' ) . ( 'forward' === $mode ? ' ' . __( 'The forwarded message\'s attachments are included.', 'mailweb' ) : '' ) ) . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<div class="mailweb-actions">' . mailweb_btn( __( 'Send', 'mailweb' ), 'send', array( 'type' => 'submit', 'variant' => 'primary' ) ) . ( mailweb_can_save_drafts() ? mailweb_btn( __( 'Save draft', 'mailweb' ), 'save', array( 'type' => 'submit', 'attrs' => ' name="savedraft" value="1" formnovalidate' ) ) : '' ) . mailweb_btn( __( 'Discard', 'mailweb' ), 'x', array( 'href' => $cancel ) ) . '</div></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( function_exists( 'mailweb_profile' ) ) {
		// Switching From swaps in that mailbox's signature.
		$sigs = array();
		foreach ( $boxes as $k => $a ) {
			$sigs[ $k ] = wp_kses_post( (string) mailweb_profile( $a )['signature'] );
		}
		wp_register_script( 'mailweb-from-signature', false, array(), MAILWEB_VERSION, true );
		wp_enqueue_script( 'mailweb-from-signature' );
		wp_add_inline_script( 'mailweb-from-signature', '(function(){var sigs=' . wp_json_encode( $sigs ) . ',sel=document.getElementById("awm-from");if(!sel)return;sel.addEventListener("change",function(){var html=sigs[sel.value]||"",ed=window.tinymce&&tinymce.get("awm_body");if(ed&&!ed.isHidden()){var d=ed.getDoc().querySelector("div.signature");if(d){html?d.innerHTML=html:d.parentNode.removeChild(d);}else if(html){ed.dom.add(ed.getBody(),"div",{"class":"signature"},html);}ed.save();}else{var t=document.getElementById("awm_body");t.value=t.value.replace(/<div class="signature">[\\s\\S]*?<\\/div>/,html?\'<div class="signature">\'+html+"</div>":"");}});})();' );
	}
}

/** A website form message: the same layout as a mail message. */
function mailweb_section_inbox_form_message( $s ) {
	$id   = $s['item'];
	$src  = mailweb_forms();
	$back = add_query_arg( array( 'page' => 'mailweb', 'box' => $s['box'], 'folder' => MAILWEB_FORMS ), admin_url( 'admin.php' ) );
	mailweb_notice();
	$f = $src ? call_user_func( $src['get'], $id ) : null;
	if ( ! is_array( $f ) ) {
		echo mailweb_state( 'error', __( 'Not found', 'mailweb' ), __( 'This form message is no longer there.', 'mailweb' ), mailweb_btn( __( 'Back to the list', 'mailweb' ), 'arrow-left', array( 'href' => $back, 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	call_user_func( $src['mark'], $id, 'read' );
	echo '<div class="mailweb-actions">' . mailweb_btn( __( 'Back to the list', 'mailweb' ), 'arrow-left', array( 'href' => $back, 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( is_email( (string) ( $f['email'] ?? '' ) ) ) {
		echo mailweb_btn( __( 'Reply', 'mailweb' ), 'reply', array( 'href' => add_query_arg( array( 'page' => 'mailweb', 'box' => $s['box'], 'folder' => MAILWEB_FORMS, 'item' => $id, 'compose' => 'reply' ), admin_url( 'admin.php' ) ), 'variant' => 'primary', 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo mailweb_act_form( 'formunread', array( 'item' => $id ), __( 'Mark unread', 'mailweb' ), 'mail', array( 'size' => 'sm' ) ) . mailweb_act_form( 'formtrash', array( 'item' => $id ), __( 'Move to Trash', 'mailweb' ), 'trash', array( 'size' => 'sm', 'variant' => 'danger' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$facts = array();
	foreach ( (array) ( $f['fields'] ?? array() ) as $k => $v ) {
		if ( '' !== trim( (string) $v ) ) {
			$facts[ (string) $k ] = esc_html( (string) $v );
		}
	}
	$facts[ __( 'Date', 'mailweb' ) ] = mailweb_day( $f['date'] ?? '' );
	echo '<div class="mailweb-card"><h2 class="mailweb-subject">' . esc_html( (string) ( $f['subject'] ?? '' ) ) . '</h2>' . mailweb_facts( $facts ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<div class="mailweb-card mailweb-text">' . wp_kses_post( wpautop( esc_html( (string) ( $f['text'] ?? '' ) ) ) ) . '</div>';
}


/* ---------- Reading ---------- */

/**
 * The state of a message as the list says it: New (not opened yet), Replied or Forwarded (the mail server's Answered and
 * Forwarded flags, or a website form marked replied), otherwise Read. Replied and Forwarded win over Read; a message that
 * is unseen is New whatever else it carries.
 *
 * @param array $item A row from mailweb_list_rows(): unseen, answered, forwarded.
 * @return string new|read|replied|forwarded
 */
function mailweb_row_status( array $item ): string {
	if ( ! empty( $item['unseen'] ) ) {
		return 'new';
	}
	if ( ! empty( $item['forwarded'] ) && empty( $item['answered'] ) ) {
		return 'forwarded';
	}
	if ( ! empty( $item['answered'] ) ) {
		return 'replied';
	}
	if ( ! empty( $item['forwarded'] ) ) {
		return 'forwarded';
	}
	return 'read';
}

/** The word for a status from mailweb_row_status(). */
function mailweb_row_status_label( string $status ): string {
	$labels = array(
		'new'       => __( 'New', 'mailweb' ),
		'read'      => __( 'Read', 'mailweb' ),
		'replied'   => __( 'Replied', 'mailweb' ),
		'forwarded' => __( 'Forwarded', 'mailweb' ),
	);
	return $labels[ $status ] ?? $labels['read'];
}

/**
 * Mark a message read, as webmail does on open (the Mail API does not when its text is fetched), and drop the cached
 * unread counts.
 *
 * @param string $key  Mailbox key.
 * @param string $path Folder path.
 * @param int    $uid  Message.
 * @param array  $msg  From mailweb_get().
 */
function mailweb_mark_seen( $key, $path, $uid, $msg ) {
	if ( ! in_array( '\\Seen', (array) ( $msg['m']['flags'] ?? array() ), true ) ) {
		mailweb_call( 'PATCH', mailweb_fpath( $key, $path ) . '/messages/' . (int) $uid, array( 'addFlags' => array( '\\Seen' ) ) );
	}
	delete_transient( 'mailweb_folders_' . $key );
	if ( function_exists( 'mailweb_overview_flush' ) ) {
		mailweb_overview_flush();
	}
}

/**
 * The message as a safe document for the sandboxed frame, and whether it asks for pictures from the internet.
 *
 * @param string $key    Mailbox key.
 * @param string $path   Folder path.
 * @param int    $uid    Message.
 * @param array  $msg    From mailweb_get().
 * @param bool   $images Show pictures from the internet.
 * @return array [ document, remote pictures (bool) ].
 */
function mailweb_message_doc( $key, $path, $uid, $msg, $images ) {
	$inline = array();
	foreach ( (array) ( $msg['m']['attachments'] ?? array() ) as $a ) {
		if ( ! empty( $a['contentId'] ) && (int) ( $a['sizeBytes'] ?? 0 ) < 1048576 && preg_match( '#^image/(png|jpe?g|gif|webp)$#', (string) ( $a['contentType'] ?? '' ) ) ) {
			list( $code, $bin ) = mailweb_call( 'GET', mailweb_fpath( $key, $path ) . '/messages/' . (int) $uid . '/attachments/' . rawurlencode( (string) $a['id'] ), null, true );
			if ( 200 === $code ) {
				$inline[ trim( (string) $a['contentId'], '<>' ) ] = 'data:' . $a['contentType'] . ';base64,' . base64_encode( $bin ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			}
		}
	}
	$html   = trim( (string) ( $msg['t']['html'] ?? '' ) );
	$doc    = '' !== $html ? mailweb_safe_html( $html, $images, $inline ) : mailweb_text_html( (string) ( $msg['t']['text'] ?? '' ) );
	$remote = '' !== $html && (bool) preg_match( '#<img\b[^>]*src=["\']\s*(?:https?:)?//|url\(\s*[\'"]?\s*(?:https?:)?//#i', $html );
	return array( $doc, $remote );
}

/** One message: meta and text, cached per request. Fetching does not mark it read; mailweb_section_inbox_message() does. */
function mailweb_get( $key, $folder, $uid ) {
	static $cache = array();
	$k = $key . '|' . $folder . '|' . $uid;
	if ( ! isset( $cache[ $k ] ) ) {
		list( $c1, $m ) = mailweb_call( 'GET', mailweb_fpath( $key, $folder ) . '/messages/' . (int) $uid );
		list( $c2, $t ) = 200 === $c1 ? mailweb_call( 'GET', mailweb_fpath( $key, $folder ) . '/messages/' . (int) $uid . '/text' ) : array( 0, null );
		$cache[ $k ]    = 200 === $c1 ? array( 'm' => (array) ( $m['data'] ?? $m ), 't' => (array) ( $t['data'] ?? $t ?? array() ) ) : null;
	}
	return $cache[ $k ];
}

/** Message HTML made safe for the frame: no scripts or active content; remote pictures only when allowed. */
function mailweb_safe_html( $html, $images, $inline ) {
	$html  = (string) $html;
	$style = '';
	if ( preg_match_all( '#<style[^>]*>(.*?)</style>#is', $html, $mm ) ) {
		$style = implode( "\n", $mm[1] );
		$style = str_replace( array( '<!--', '-->' ), '', $style ); // old-style CSS wrappers; escaping them would break the first rule
		$style = str_replace( '<', '\\3C ', $style ); // cannot close the frame's <style> tag
		$style = preg_replace( '#@import[^;]*;#i', '', $style );
		$style = preg_replace( '#expression\s*\(#i', '(', $style );
		if ( ! $images ) {
			$style = preg_replace( '#url\(\s*[\'"]?\s*(?:https?:)?//[^)]*\)#i', 'none', $style );
		}
	}
	$html    = preg_replace( '#<(script|style|head|title|iframe|object|embed|form)[^>]*>.*?</\1>#is', '', $html );
	$allowed = wp_kses_allowed_html( 'post' );
	foreach ( array( 'table', 'td', 'th', 'tr', 'tbody', 'thead', 'div', 'span', 'p', 'img', 'a', 'font', 'center' ) as $t ) {
		$allowed[ $t ] = array_merge( (array) ( $allowed[ $t ] ?? array() ), array( 'style' => true, 'class' => true, 'align' => true, 'valign' => true, 'bgcolor' => true, 'width' => true, 'height' => true, 'border' => true, 'cellpadding' => true, 'cellspacing' => true, 'color' => true, 'face' => true, 'size' => true ) );
	}
	$html = wp_kses( $html, $allowed, array( 'http', 'https', 'mailto', 'tel', 'cid', 'data' ) );
	// Inline (cid:) pictures from the message itself.
	$html = preg_replace_callback( '#src=(["\'])cid:([^"\']+)\1#i', fn( $m ) => isset( $inline[ $m[2] ] ) ? 'src="' . $inline[ $m[2] ] . '"' : 'src=""', $html );
	if ( ! $images ) {
		$html = preg_replace( '#<img\b([^>]*?)\ssrc=(["\'])\s*(?:https?:)?//[^"\']*\2#i', '<img$1 src="" data-blocked="1"', $html );
		$html = preg_replace( '#url\(\s*[\'"]?\s*(?:https?:)?//[^)]*\)#i', 'none', $html );
	}
	// The browser enforces this too, so escaped CSS, image-set() and the like load nothing remote. Inline pictures are data: URIs.
	$csp = $images ? "default-src 'none'; img-src https: http: data:; style-src 'unsafe-inline'; font-src https: data:" : "default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:";
	return '<!doctype html><html><head><meta http-equiv="Content-Security-Policy" content="' . $csp . '"><meta charset="utf-8"><base target="_blank"><style>body{font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1d2327;margin:12px;word-wrap:break-word}img[data-blocked]{display:none}blockquote{border-left:3px solid #dcdcde;margin:0 0 0 4px;padding-left:10px;color:#50575e}</style><style>' . $style . '</style></head><body>' . $html . '</body></html>';
}

/** Plain text as safe frame HTML (links clickable). */
function mailweb_text_html( $text ) {
	return '<!doctype html><html><head><meta charset="utf-8"><base target="_blank"><style>body{font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;margin:12px;white-space:pre-wrap;word-wrap:break-word}</style></head><body>' . make_clickable( esc_html( (string) $text ) ) . '</body></html>';
}

/** "Re: " / "Fwd: " once. */
function mailweb_prefix( $p, $subject ) {
	$subject = trim( (string) $subject );
	return preg_match( '/^' . preg_quote( $p, '/' ) . '/i', $subject ) ? $subject : $p . ' ' . ( '' !== $subject ? $subject : __( '(no subject)', 'mailweb' ) );
}

/**
 * The folders a message of a mailbox can be moved to: its own folders but the one it is in.
 *
 * @param string $key  Mailbox key.
 * @param string $from The folder path it is in.
 * @return array[] [ { value: path, label } ]
 */
function mailweb_move_choices( $key, $from ) {
	$out = array();
	foreach ( mailweb_folders( $key ) as $p => $f ) {
		if ( $p !== $from ) {
			$out[] = array(
				'value' => (string) $p,
				'label' => (string) $f[0],
			);
		}
	}
	return $out;
}

/**
 * Move messages ("box|uid") from a folder role to a folder of their own mailbox (Move to folder). A message whose
 * mailbox has no such folder, or that is in it already, is left where it is.
 *
 * @param array  $ids  Message ids.
 * @param string $role The folder role they are in.
 * @param string $to   The folder path to move them to.
 * @return bool Every message moved.
 */
function mailweb_move_to( $ids, $role, $to ) {
	$boxes = mailweb_all_boxes();
	$from  = mailweb_role_path( $role );
	$ok    = true;
	$moved = 0;
	foreach ( $ids as $id ) {
		list( $key, $uid ) = array_pad( explode( '|', (string) $id, 2 ), 2, '' );
		$uid               = absint( $uid );
		if ( ! isset( $boxes[ $key ] ) || ! $uid || $to === $from || ! isset( mailweb_folders( $key )[ $to ] ) ) {
			$ok = false;
			continue;
		}
		list( $code ) = mailweb_call( 'POST', mailweb_fpath( $key, $from ) . '/messages/' . $uid . '/move', array( 'targetFolder' => $to ) );
		$ok           = $ok && $code >= 200 && $code < 300;
		++$moved;
		delete_transient( 'mailweb_folders_' . $key );
	}
	if ( $moved && function_exists( 'mailweb_overview_flush' ) ) {
		mailweb_overview_flush();
	}
	return $ok && $moved > 0;
}

/* ---------- Website forms ---------- */

/** Unread website form messages (0 without a forms source). */
function mailweb_forms_unread() {
	return mailweb_forms() ? (int) call_user_func( mailweb_forms()['unread'] ) : 0;
}

/* ---------- Single actions ---------- */

add_action(
	'admin_post_mailweb_act',
	function () {
		if ( ! current_user_can( MAILWEB_CAP ) || ! check_admin_referer( 'mailweb_act' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'mailweb' ), 403 );
		}
		$in    = wp_unslash( $_REQUEST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is validated below
		$do    = sanitize_key( $in['do'] ?? '' );
		$boxes = mailweb_all_boxes();
		$key   = sanitize_key( $in['box'] ?? '' );
		$key   = isset( $boxes[ $key ] ) ? $key : (string) array_key_first( $boxes );
		$f     = (string) ( $in['folder'] ?? 'INBOX' );
		$f     = preg_match( '/^INBOX(\.[\w .-]+)?$/', $f ) ? $f : 'INBOX';
		$uid   = absint( $in['uid'] ?? 0 );
		$item  = absint( $in['item'] ?? 0 );
		$view  = sanitize_key( $in['view'] ?? '' );
		$view  = 'all' === $view || isset( $boxes[ $view ] ) ? $view : $key;
		$back  = add_query_arg( array( 'page' => 'mailweb', 'box' => $view, 'folder' => mailweb_role_of( $f ) ), admin_url( 'admin.php' ) );
		$go    = function ( $url, $done ) {
			wp_safe_redirect( add_query_arg( 'mailweb_done', $done, $url ) );
			exit;
		};
		$flush = function () use ( $key ) {
			delete_transient( 'mailweb_folders_' . $key );
			if ( function_exists( 'mailweb_overview_flush' ) ) {
				mailweb_overview_flush();
			}
		};
		switch ( $do ) {
			case 'archive':
			case 'trash':
			case 'spam':
			case 'inbox':
			case 'move':
				$to = 'move' === $do ? (string) ( $in['to'] ?? '' ) : mailweb_role_folder( $key, array( 'archive' => 'archive', 'trash' => 'trash', 'spam' => 'junk', 'inbox' => 'inbox' )[ $do ] );
				if ( ! $uid || ! preg_match( '/^INBOX(\.[\w .-]+)?$/', $to ) || $to === $f ) {
					$go( $back, 'fail' );
				}
				list( $code ) = mailweb_call( 'POST', mailweb_fpath( $key, $f ) . '/messages/' . $uid . '/move', array( 'targetFolder' => $to ) );
				$flush();
				$go( $back, $code >= 200 && $code < 300 ? ( 'trash' === $do ? 'trashed' : 'moved' ) : 'fail' );
				break;
			case 'unread':
			case 'read':
				list( $code ) = mailweb_call( 'PATCH', mailweb_fpath( $key, $f ) . '/messages/' . $uid, array( ( 'read' === $do ? 'addFlags' : 'removeFlags' ) => array( '\\Seen' ) ) );
				$flush();
				$go( $back, $code >= 200 && $code < 300 ? 'flagged' : 'fail' );
				break;
			case 'file':
				$att            = (string) ( $in['att'] ?? '' );
				$msg            = mailweb_get( $key, $f, $uid );
				$meta           = $msg ? current( array_filter( (array) ( $msg['m']['attachments'] ?? array() ), fn( $a ) => (string) ( $a['id'] ?? '' ) === $att ) ) : null;
				list( $code, $bin ) = $meta ? mailweb_call( 'GET', mailweb_fpath( $key, $f ) . '/messages/' . $uid . '/attachments/' . rawurlencode( $att ), null, true ) : array( 0, '' );
				if ( 200 !== $code ) {
					$go( $back, 'fail' );
				}
				nocache_headers();
				header( 'Content-Type: application/octet-stream' );
				header( 'X-Content-Type-Options: nosniff' );
				header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( (string) ( $meta['filename'] ?? 'attachment' ) ) . '"' );
				header( 'Content-Length: ' . strlen( $bin ) );
				echo $bin; // phpcs:ignore WordPress.Security.EscapeOutput -- file download
				exit;
			case 'formread':
			case 'formunread':
			case 'formtrash':
				$what = substr( $do, 4 );
				$ok   = $item && mailweb_forms() && call_user_func( mailweb_forms()['mark'], $item, $what );
				$go( add_query_arg( array( 'page' => 'mailweb', 'folder' => MAILWEB_FORMS ), admin_url( 'admin.php' ) ), $ok ? ( 'trash' === $what ? 'trashed' : 'flagged' ) : 'fail' );
				break;
			case 'send':
				mailweb_send_from_form( $in, $key );
				break;
		}
		$go( $back, 'fail' );
	}
);

function mailweb_send_from_form( $in, $refbox ) {
	check_admin_referer( 'mailweb_act' ); // also checked by the caller; here too because this reads $_FILES
	$boxes = mailweb_send_boxes(); // only mailboxes allowed to send, whatever the form sends
	$from  = sanitize_key( $in['from'] ?? '' );
	$from  = isset( $boxes[ $from ] ) ? $from : mailweb_default_from();
	$mode  = sanitize_key( $in['mode'] ?? 'new' );
	$item  = absint( $in['item'] ?? 0 );
	$to    = mailweb_addresses( $in['to'] ?? '' );
	$cc    = mailweb_addresses( $in['cc'] ?? '' );
	$bcc   = mailweb_addresses( $in['bcc'] ?? '' );
	$subj  = sanitize_text_field( (string) ( $in['subject'] ?? '' ) );
	$html  = wpautop( wp_kses_post( (string) ( $in['body'] ?? '' ) ) ); // the editor saves line breaks as newlines
	$html  = preg_replace( '/<div class="signature"[^>]*>/', '<div class="signature" style="margin-top:28px">', $html, 1 ); // space between message and signature
	$back  = add_query_arg( array( 'page' => 'mailweb', 'box' => $from, 'folder' => 'inbox' ), admin_url( 'admin.php' ) );
	$retry = wp_get_referer() ? wp_get_referer() : $back;
	$draft = ! empty( $in['savedraft'] ); // "Save draft": keep it, send nothing
	if ( $draft && ! mailweb_can_save_drafts() ) {
		wp_safe_redirect( add_query_arg( 'mailweb_done', 'draftoff', $retry ) );
		exit;
	}
	$empty = '' === $subj && '' === trim( wp_strip_all_tags( $html ) );
	if ( $draft ? ( $empty && ! $to ) : ( ! $to || $empty ) ) { // a draft needs something; a message needs a recipient and a subject or text
		wp_safe_redirect( add_query_arg( 'mailweb_done', 'missing', $retry ) );
		exit;
	}
	$log = array_values( array_filter( (array) get_option( 'mailweb_send_log', array() ), fn( $t ) => (int) $t > time() - HOUR_IN_SECONDS ) );
	if ( ! $draft && count( $log ) >= MAILWEB_SEND_HOUR ) { // saving a draft sends nothing
		wp_safe_redirect( add_query_arg( 'mailweb_done', 'limit', $retry ) );
		exit;
	}
	if ( ! $draft ) {
		$html = mailweb_utm_body( $html, (string) apply_filters( 'mailweb_email_type', 'inbox', array() ), true ); // the site's own links tagged (utm.php), when it is sent
	}
	$req = array(
		'to'          => $to,
		'subject'     => '' !== $subj ? $subj : __( '(no subject)', 'mailweb' ),
		'html'        => '<div style="font:14px/1.5 Arial,Helvetica,sans-serif">' . mailweb_add_after_signature( $html, 'inbox' ) . '</div>',
		'text'        => trim( html_entity_decode( wp_strip_all_tags( preg_replace( '#<br\s*/?>|</p>|</div>|</li>#i', "\n", preg_replace( '#<blockquote[^>]*>(.*?)</blockquote>#is', "\n> $1\n", $html ) ) ), ENT_QUOTES ) ),
		'displayName' => '' !== mailweb_profile( $boxes[ $from ] )['name'] ? mailweb_profile( $boxes[ $from ] )['name'] : get_bloginfo( 'name' ),
	);
	if ( $cc ) {
		$req['cc'] = $cc;
	}
	if ( $bcc ) {
		$req['bcc'] = $bcc;
	}
	$ref  = explode( '|', (string) ( $in['ref'] ?? '' ) );
	$orig = null; // the message replied to or forwarded: [mailbox key, folder, uid]
	if ( 2 === count( $ref ) && preg_match( '/^INBOX(\.[\w .-]+)?$/', $ref[0] ) && absint( $ref[1] ) && isset( $boxes[ $refbox ] ) ) {
		$orig = array( $refbox, $ref[0], absint( $ref[1] ) );
		if ( 'draft' !== $mode && $refbox === $from ) { // the API threads only within one mailbox; a draft is nobody's reply
			$req[ 'forward' === $mode ? 'forwardOf' : 'inReplyTo' ] = array( 'uid' => $orig[2], 'folder' => $orig[1] );
		}
	}
	// Attachments: uploaded files, and a forwarded message's own. The uploads' sizes are checked before any is read.
	$atts  = array();
	$total = 0;
	$sizes = isset( $_FILES['files']['size'] ) && is_array( $_FILES['files']['size'] ) ? array_map( 'absint', $_FILES['files']['size'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( array_sum( $sizes ) > MAILWEB_MAX_ATTACH ) {
		wp_safe_redirect( add_query_arg( 'mailweb_done', 'toolarge', $retry ) );
		exit;
	}
	if ( ! empty( $_FILES['files']['tmp_name'] ) && is_array( $_FILES['files']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( $_FILES['files']['tmp_name'] as $i => $tmp ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( ! $tmp || ! is_uploaded_file( $tmp ) || UPLOAD_ERR_OK !== (int) $_FILES['files']['error'][ $i ] ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				continue;
			}
			$size = (int) filesize( $tmp );
			if ( $total + $size > MAILWEB_MAX_ATTACH ) {
				wp_safe_redirect( add_query_arg( 'mailweb_done', 'toolarge', $retry ) );
				exit;
			}
			$bin    = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$total += strlen( $bin );
			$name   = sanitize_file_name( (string) $_FILES['files']['name'][ $i ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$type   = wp_check_filetype( $name )['type'];
			$atts[] = array( 'filename' => $name, 'content' => base64_encode( $bin ), 'contentType' => $type ? $type : 'application/octet-stream' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
	}
	if ( 'forward' === $mode && $orig ) {
		$msg = mailweb_get( $orig[0], $orig[1], $orig[2] );
		foreach ( (array) ( $msg['m']['attachments'] ?? array() ) as $a ) {
			if ( $total + (int) ( $a['sizeBytes'] ?? 0 ) > MAILWEB_MAX_ATTACH ) {
				continue;
			}
			list( $code, $bin ) = mailweb_call( 'GET', mailweb_fpath( $orig[0], $orig[1] ) . '/messages/' . (int) $orig[2] . '/attachments/' . rawurlencode( (string) $a['id'] ), null, true );
			if ( 200 === $code ) {
				$total += strlen( $bin );
				$one    = array( 'filename' => sanitize_file_name( (string) ( $a['filename'] ?? 'attachment' ) ), 'content' => base64_encode( $bin ), 'contentType' => (string) ( $a['contentType'] ?? 'application/octet-stream' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				if ( ! empty( $a['contentId'] ) ) {
					$one['cid'] = trim( (string) $a['contentId'], '<>' );
				}
				$atts[] = $one;
			}
		}
	}
	if ( $total > MAILWEB_MAX_ATTACH ) {
		wp_safe_redirect( add_query_arg( 'mailweb_done', 'toolarge', $retry ) );
		exit;
	}
	if ( $atts ) {
		$req['attachments'] = $atts;
	}
	if ( $draft ) {
		list( $code ) = mailweb_call( 'POST', '/api/v1/mailboxes/' . rawurlencode( mailweb_box_id( $from ) ) . '/drafts', $req );
		if ( $code < 200 || $code >= 300 ) {
			wp_safe_redirect( add_query_arg( 'mailweb_done', 'fail', $retry ) );
			exit;
		}
		if ( $orig && 'draft' === $mode ) {
			mailweb_discard_draft( $orig[0], $orig[1], $orig[2] ); // the saved draft this one replaces
		}
		delete_transient( 'mailweb_folders_' . $from );
		wp_safe_redirect( add_query_arg( 'mailweb_done', 'drafted', add_query_arg( array( 'page' => 'mailweb', 'box' => $from, 'folder' => 'drafts' ), admin_url( 'admin.php' ) ) ) );
		exit;
	}
	list( $code ) = mailweb_call( 'POST', '/api/v1/mailboxes/' . rawurlencode( mailweb_box_id( $from ) ) . '/send', $req );
	if ( $code < 200 || $code >= 300 ) {
		wp_safe_redirect( add_query_arg( 'mailweb_done', 'fail', $retry ) );
		exit;
	}
	if ( $orig && 'draft' === $mode ) {
		mailweb_discard_draft( $orig[0], $orig[1], $orig[2] ); // sent: the draft goes
		$orig = null;
	}
	if ( $orig ) {
		// A replied or forwarded message has been read and is flagged Answered / Forwarded, as webmail would. Adding a
		// flag the Mail API already set does no harm.
		$flags = array( '\\Seen', 'forward' === $mode ? '$Forwarded' : '\\Answered' );
		mailweb_call( 'PATCH', mailweb_fpath( $orig[0], $orig[1] ) . '/messages/' . $orig[2], array( 'addFlags' => $flags ) );
		delete_transient( 'mailweb_folders_' . $orig[0] );
	}
	if ( function_exists( 'mailweb_crm_note_reply' ) ) {
		mailweb_crm_note_reply( $boxes[ $from ], array_merge( $to, $cc ), $req['subject'], $req['html'] ); // "Reply sent" on their FluentCRM contact
	}
	$log[] = time();
	update_option( 'mailweb_send_log', $log, false ); // times only: no addresses, subjects or text
	if ( $item && mailweb_forms() && isset( mailweb_forms()['replied'] ) ) {
		call_user_func( mailweb_forms()['replied'], $item );
	}
	delete_transient( 'mailweb_folders_' . $from );
	$dest = add_query_arg( array( 'page' => 'mailweb', 'box' => 'all', 'folder' => $orig ? mailweb_role_of( $orig[1] ) : 'sent' ), admin_url( 'admin.php' ) );
	wp_safe_redirect( add_query_arg( 'mailweb_done', 'sent', $dest ) );
	exit;
}
