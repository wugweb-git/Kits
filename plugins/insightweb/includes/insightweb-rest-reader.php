<?php
/**
 * Reads data from an integration you added, with no driver written for it.
 *
 * An integration (insightweb-custom-integrations.php) holds a key. This file adds the call that uses it: the address,
 * where the key goes (the integration's own header or Bearer), an optional JSON body, where the list of results sits in
 * the response, and which field of each result is the keyword, the position, the page and the date. "Fetch sample" shows
 * the real response and guesses the fields; "Save" keeps the setup; a daily job then reads it and writes the rows through
 * insightweb_integration_ingest(), the function the importers' sibling code uses. Nothing is stored before a sample has
 * been looked at, and the key never appears on screen or in an error.
 *
 * Settings live in one option, insightweb_readers (slug => setup, no secrets, not autoloaded).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_READERS_OPTION = 'insightweb_readers';
const INSIGHTWEB_READER_EVENT   = 'insightweb_reader_run';

/** The fields a result can give, in the order shown: key => label. Pure. */
function insightweb_reader_fields(): array {
	return array(
		'keyword'     => __( 'Keyword', 'insightweb' ),
		'position'    => __( 'Position', 'insightweb' ),
		'page'        => __( 'Page', 'insightweb' ),
		'date'        => __( 'Date', 'insightweb' ),
		'clicks'      => __( 'Clicks', 'insightweb' ),
		'impressions' => __( 'Impressions', 'insightweb' ),
	);
}

/** One value out of a decoded structure by dotted path ("data.0.rank"). Null when it is not there. Pure. */
function insightweb_reader_get( $data, string $path ) {
	if ( '' === $path ) {
		return $data;
	}
	foreach ( explode( '.', $path ) as $part ) {
		if ( is_array( $data ) && array_key_exists( $part, $data ) ) {
			$data = $data[ $part ];
		} else {
			return null;
		}
	}
	return $data;
}

/**
 * The list of results in a decoded response. With a path it is what the path names; without, the response itself when it
 * is a list, else the first list of records found up to two levels down. Null when there is none. Pure.
 *
 * @param mixed  $data Decoded JSON.
 * @param string $path Dotted path or ''.
 * @return array|null
 */
function insightweb_reader_list( $data, string $path = '' ): ?array {
	$is_list = static fn( $v ) => is_array( $v ) && $v && array_keys( $v ) === range( 0, count( $v ) - 1 ) && is_array( $v[0] );
	if ( '' !== $path ) {
		$v = insightweb_reader_get( $data, $path );
		return $is_list( $v ) ? $v : null;
	}
	if ( $is_list( $data ) ) {
		return $data;
	}
	if ( is_array( $data ) ) {
		foreach ( $data as $v ) {
			if ( $is_list( $v ) ) {
				return $v;
			}
			if ( is_array( $v ) ) {
				foreach ( $v as $w ) {
					if ( $is_list( $w ) ) {
						return $w;
					}
				}
			}
		}
	}
	return null;
}

/** Every dotted path of scalar fields in one record, to pick from. Pure. */
function insightweb_reader_paths( array $rec, string $prefix = '', int $depth = 0 ): array {
	$out = array();
	foreach ( $rec as $k => $v ) {
		$p = '' === $prefix ? (string) $k : $prefix . '.' . $k;
		if ( is_array( $v ) ) {
			if ( $depth < 2 ) {
				$out = array_merge( $out, insightweb_reader_paths( $v, $p, $depth + 1 ) );
			}
		} elseif ( is_scalar( $v ) ) {
			$out[] = $p;
		}
	}
	return $out;
}

/** A first guess of the mapping from the field names of one record. Pure. */
function insightweb_reader_guess( array $rec ): array {
	$words = array(
		'keyword'     => array( 'keyword', 'query', 'term', 'phrase', 'search' ),
		'position'    => array( 'position', 'rank', 'pos' ),
		'page'        => array( 'url', 'page', 'link', 'landing' ),
		'date'        => array( 'date', 'day', 'month', 'updated', 'checked' ),
		'clicks'      => array( 'click' ),
		'impressions' => array( 'impression' ),
	);
	$paths = insightweb_reader_paths( $rec );
	$map   = array();
	foreach ( $words as $field => $needles ) {
		$map[ $field ] = '';
		foreach ( $needles as $n ) {
			foreach ( $paths as $p ) {
				$leaf = strtolower( (string) substr( strrchr( '.' . $p, '.' ), 1 ) );
				if ( false !== strpos( $leaf, $n ) && ! in_array( $p, $map, true ) ) {
					$map[ $field ] = $p;
					break 2;
				}
			}
		}
	}
	return $map;
}

/**
 * The rows for insightweb_integration_ingest() out of a decoded response. Records without a keyword are left out. Pure.
 *
 * @param mixed $data   Decoded JSON.
 * @param array $reader Setup: path, map.
 * @return array<int, array>
 */
function insightweb_reader_rows( $data, array $reader ): array {
	$list = insightweb_reader_list( $data, (string) ( $reader['path'] ?? '' ) );
	$map  = (array) ( $reader['map'] ?? array() );
	$rows = array();
	foreach ( (array) $list as $rec ) {
		if ( ! is_array( $rec ) ) {
			continue;
		}
		$row = array();
		foreach ( array_keys( insightweb_reader_fields() ) as $f ) {
			$v = '' !== (string) ( $map[ $f ] ?? '' ) ? insightweb_reader_get( $rec, (string) $map[ $f ] ) : null;
			if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
				$row[ $f ] = is_string( $v ) ? trim( $v ) : $v;
			}
		}
		if ( isset( $row['keyword'] ) && '' !== (string) $row['keyword'] ) {
			$rows[] = $row;
		}
	}
	return $rows;
}

/**
 * Check what the form sent. Pure.
 *
 * @param array $in Posted: url, method, body, path, map[field].
 * @return array{0: array, 1: string[]} [clean setup, errors]
 */
function insightweb_reader_validate( array $in ): array {
	$err    = array();
	$url    = esc_url_raw( trim( (string) ( $in['url'] ?? '' ) ), array( 'https' ) );
	$method = 'POST' === strtoupper( (string) ( $in['method'] ?? 'GET' ) ) ? 'POST' : 'GET';
	$body   = trim( (string) ( $in['body'] ?? '' ) );
	$path   = (string) preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) ( $in['path'] ?? '' ) );
	if ( '' === $url || ! wp_parse_url( $url, PHP_URL_HOST ) ) {
		$err[] = __( 'Give the address to read, starting with https://.', 'insightweb' );
	}
	if ( '' !== $body && null === json_decode( $body, true ) ) {
		$err[] = __( 'The body is not valid JSON.', 'insightweb' );
	}
	$map = array();
	foreach ( array_keys( insightweb_reader_fields() ) as $f ) {
		$map[ $f ] = (string) preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) ( $in['map'][ $f ] ?? '' ) );
	}
	return array(
		array(
			'url'    => $url,
			'method' => $method,
			'body'   => mb_substr( $body, 0, 4000 ),
			'path'   => $path,
			'map'    => $map,
			'on'     => ! empty( $in['on'] ),
		),
		$err,
	);
}

/** The saved setups: slug => setup. */
function insightweb_readers(): array {
	$all = get_option( INSIGHTWEB_READERS_OPTION, array() );
	return is_array( $all ) ? $all : array();
}

/**
 * Call the service once. The integration's key goes where its own definition says: its header name, else Bearer.
 *
 * @param string $slug   Integration slug.
 * @param array  $reader Setup (url, method, body).
 * @return array|WP_Error Decoded JSON.
 */
function insightweb_reader_call( string $slug, array $reader ) {
	$data = (array) apply_filters( 'insightweb_custom_integration_data', array(), 'custom-' . $slug );
	if ( ! $data ) {
		return new WP_Error( 'insightweb_reader', __( 'The integration is off or unknown.', 'insightweb' ) );
	}
	$value   = (string) ( $data['value'] ?? '' );
	$headers = array( 'Accept' => 'application/json' );
	if ( '' !== $value ) {
		if ( '' !== (string) ( $data['header'] ?? '' ) ) {
			$headers[ $data['header'] ] = $value;
		} else {
			$headers['Authorization'] = 'Bearer ' . $value;
		}
	}
	$args = array(
		'method'              => (string) ( $reader['method'] ?? 'GET' ),
		'timeout'             => 30,
		'redirection'         => 0,
		'headers'             => $headers,
		'limit_response_size' => 2097152,
	);
	if ( 'POST' === $args['method'] && '' !== (string) ( $reader['body'] ?? '' ) ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = str_replace( '{domain}', (string) wp_parse_url( home_url(), PHP_URL_HOST ), (string) $reader['body'] );
	}
	$res = wp_safe_remote_request( (string) $reader['url'], $args );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_reader', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( $code < 200 || $code >= 300 ) {
		/* translators: %d: HTTP status. */
		return new WP_Error( 'insightweb_reader', insightweb_key_scrub( sprintf( __( 'The service answered %d.', 'insightweb' ), $code ), $value ) );
	}
	$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	return null === $json ? new WP_Error( 'insightweb_reader', __( 'The answer is not JSON.', 'insightweb' ) ) : $json;
}

/**
 * Read one integration now and store the rows. Positions go to the source ext_<slug>.
 *
 * @return array{rows: int, skipped: int}|WP_Error
 */
function insightweb_reader_run( string $slug ) {
	$reader = insightweb_readers()[ $slug ] ?? null;
	if ( ! is_array( $reader ) || empty( $reader['on'] ) ) {
		return new WP_Error( 'insightweb_reader', __( 'No automatic reading is set up for this integration.', 'insightweb' ) );
	}
	$json = insightweb_reader_call( $slug, $reader );
	if ( is_wp_error( $json ) ) {
		return $json;
	}
	$rows = insightweb_reader_rows( $json, $reader );
	if ( ! $rows ) {
		return new WP_Error( 'insightweb_reader', __( 'The answer had no rows with a keyword. Check the field names.', 'insightweb' ) );
	}
	$res = insightweb_integration_ingest( $rows, substr( 'ext_' . $slug, 0, 24 ), true );
	$all = insightweb_readers();
	$all[ $slug ]['last'] = array( 'at' => time(), 'rows' => $res['rows'], 'skipped' => $res['skipped'] );
	update_option( INSIGHTWEB_READERS_OPTION, $all, false );
	return $res;
}

/** The daily job: every integration with automatic reading on. A failure of one never stops the others. */
function insightweb_reader_cron(): void {
	foreach ( array_keys( insightweb_readers() ) as $slug ) {
		$r = insightweb_reader_run( (string) $slug );
		if ( is_wp_error( $r ) ) {
			$all                     = insightweb_readers();
			$all[ $slug ]['last']    = array( 'at' => time(), 'error' => $r->get_error_message() );
			update_option( INSIGHTWEB_READERS_OPTION, $all, false );
		}
	}
}
add_action( INSIGHTWEB_READER_EVENT, 'insightweb_reader_cron' );
add_action(
	'admin_init',
	function () {
		if ( insightweb_readers() && ! wp_next_scheduled( INSIGHTWEB_READER_EVENT ) ) {
			wp_schedule_event( time() + 600, 'daily', INSIGHTWEB_READER_EVENT );
		}
	}
);

/**
 * The "Read automatically" form for one custom integration row.
 *
 * @param string $slug Integration slug.
 */
function insightweb_reader_form( string $slug ): string {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$saved  = insightweb_readers()[ $slug ] ?? array();
	$sample = get_transient( 'insightweb_reader_sample_' . get_current_user_id() . '_' . $slug );
	$cur    = array_merge( array( 'url' => '', 'method' => 'GET', 'body' => '', 'path' => '', 'map' => array(), 'on' => false ), $saved, is_array( $sample ) && isset( $sample['draft'] ) ? $sample['draft'] : array() );
	$out    = '<div class="insightweb-row__keys"' . '><p class="insightweb-subhead">' . esc_html__( 'Read automatically', 'insightweb' ) . '</p>';
	$out   .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'insightweb_reader', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="insightweb_reader"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">';
	$out   .= '<p class="description">' . esc_html__( 'The key saved above is sent with the call. Fetch a sample first: you see the real answer and pick the fields before anything is stored.', 'insightweb' ) . '</p>';
	$out   .= '<div class="insightweb-keyrow"><label>' . esc_html__( 'Address', 'insightweb' ) . ' <input type="url" name="reader[url]" class="regular-text" value="' . esc_attr( $cur['url'] ) . '" placeholder="https://"></label>';
	$out   .= '<label>' . esc_html__( 'Method', 'insightweb' ) . ' <select name="reader[method]"><option' . selected( $cur['method'], 'GET', false ) . '>GET</option><option' . selected( $cur['method'], 'POST', false ) . '>POST</option></select></label></div>';
	$out   .= '<div class="insightweb-keyrow"><label>' . esc_html__( 'Body (JSON, for POST; {domain} becomes this site)', 'insightweb' ) . '<br><textarea name="reader[body]" rows="3" class="large-text code">' . esc_textarea( $cur['body'] ) . '</textarea></label></div>';
	$out   .= '<div class="insightweb-keyrow"><label>' . esc_html__( 'Where the results are (blank: found automatically)', 'insightweb' ) . ' <input type="text" name="reader[path]" value="' . esc_attr( $cur['path'] ) . '" placeholder="data.items"></label></div>';
	if ( is_array( $sample ) && ! empty( $sample['paths'] ) ) {
		$out .= '<div class="insightweb-keyrow">';
		foreach ( insightweb_reader_fields() as $f => $label ) {
			$out .= '<label>' . esc_html( $label ) . ' <select name="reader[map][' . esc_attr( $f ) . ']"><option value="">—</option>';
			foreach ( $sample['paths'] as $p ) {
				$out .= '<option value="' . esc_attr( $p ) . '"' . selected( (string) ( $cur['map'][ $f ] ?? '' ), $p, false ) . '>' . esc_html( $p ) . '</option>';
			}
			$out .= '</select></label>';
		}
		$out .= '</div>';
		$out .= '<p class="description">' . esc_html( sprintf( /* translators: %d: number of records. */ __( 'The sample has %d records. The first one:', 'insightweb' ), (int) $sample['count'] ) ) . '</p><pre class="insightweb-sample">' . esc_html( (string) $sample['first'] ) . '</pre>';
	}
	if ( ! empty( $saved['last'] ) ) {
		$l    = $saved['last'];
		$out .= '<p class="description">' . esc_html( isset( $l['error'] ) ? sprintf( /* translators: 1: date, 2: error. */ __( 'Last read %1$s failed: %2$s', 'insightweb' ), wp_date( 'j M Y, H:i', (int) $l['at'] ), $l['error'] ) : sprintf( /* translators: 1: date, 2: rows stored, 3: rows skipped. */ __( 'Last read %1$s: %2$d stored, %3$d skipped.', 'insightweb' ), wp_date( 'j M Y, H:i', (int) $l['at'] ), (int) $l['rows'], (int) $l['skipped'] ) ) . '</p>';
	}
	$out .= '<label class="insightweb-check"><input type="checkbox" name="reader[on]" value="1"' . checked( ! empty( $cur['on'] ), true, false ) . '> ' . esc_html__( 'Read every day', 'insightweb' ) . '</label> ';
	$out .= '<p class="insightweb-actions">' . insightweb_btn( __( 'Fetch sample', 'insightweb' ), 'test', array( 'type' => 'submit', 'name' => 'do', 'value' => 'sample', 'size' => 'sm' ) )
		. ' ' . insightweb_btn( __( 'Save', 'insightweb' ), 'save', array( 'type' => 'submit', 'name' => 'do', 'value' => 'save', 'variant' => 'primary', 'size' => 'sm' ) )
		. ( $saved ? ' ' . insightweb_btn( __( 'Read now', 'insightweb' ), 'play', array( 'type' => 'submit', 'name' => 'do', 'value' => 'run', 'size' => 'sm' ) ) : '' ) . '</p></form></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	return $out;
}

add_action(
	'admin_post_insightweb_reader',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_reader' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( ! isset( insightweb_custom_all()[ $slug ] ) ) {
			wp_die( esc_html__( 'Unknown integration.', 'insightweb' ), 404 );
		}
		$tkey = 'insightweb_reader_sample_' . get_current_user_id() . '_' . $slug;
		$msg  = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above; every field is cleaned in insightweb_reader_validate().
		$in = isset( $_POST['reader'] ) ? (array) wp_unslash( $_POST['reader'] ) : array();
		if ( 'run' === $do ) {
			$r   = insightweb_reader_run( $slug );
			$msg = is_wp_error( $r ) ? $r->get_error_message() : sprintf( /* translators: 1: rows stored, 2: rows skipped. */ __( 'Read: %1$d stored, %2$d skipped.', 'insightweb' ), $r['rows'], $r['skipped'] );
		} else {
			list( $setup, $errors ) = insightweb_reader_validate( $in );
			if ( $errors ) {
				$msg = implode( ' ', $errors );
			} elseif ( 'sample' === $do ) {
				$json = insightweb_reader_call( $slug, $setup );
				if ( is_wp_error( $json ) ) {
					$msg = $json->get_error_message();
				} else {
					$list = insightweb_reader_list( $json, $setup['path'] );
					if ( ! $list ) {
						$msg = __( 'The answer has no list of results at that place. Set "Where the results are".', 'insightweb' );
					} else {
						$guess = insightweb_reader_guess( $list[0] );
						$setup['map'] = array_filter( $setup['map'] ) ? $setup['map'] : $guess;
						set_transient( $tkey, array( 'draft' => $setup, 'paths' => insightweb_reader_paths( $list[0] ), 'count' => count( $list ), 'first' => wp_json_encode( $list[0], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ), 600 );
						$msg = __( 'Sample read. Check the fields, then Save.', 'insightweb' );
					}
				}
			} else {
				$all          = insightweb_readers();
				$all[ $slug ] = array_merge( (array) ( $all[ $slug ] ?? array() ), $setup );
				update_option( INSIGHTWEB_READERS_OPTION, $all, false );
				delete_transient( $tkey );
				$msg = __( 'Saved.', 'insightweb' );
			}
		}
		set_transient( 'insightweb_reader_msg_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( insightweb_si_url( 'settings' ) . '#iw-row-custom-' . $slug );
		exit;
	}
);

/** The one-line result of the last reader action, shown once above the Connections list. */
function insightweb_reader_notice(): string {
	$k   = 'insightweb_reader_msg_' . get_current_user_id();
	$msg = get_transient( $k );
	if ( ! is_string( $msg ) || '' === $msg ) {
		return '';
	}
	delete_transient( $k );
	return '<div class="notice notice-info inline"><p>' . esc_html( $msg ) . '</p></div>';
}
