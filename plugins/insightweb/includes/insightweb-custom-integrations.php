<?php
/**
 * Integrations the owner adds on Settings → Connections ("Add integration"), without code.
 *
 * What a custom integration does: the plugin stores it (the key or token masked, never sent back to the browser),
 * tests it (one light request), switches reading on and off, and hands its saved details to code or another plugin
 * through the filter insightweb_custom_integration_data. It does not invent any data mapping: nothing is imported
 * from it unless code reads it and does so.
 *
 *   $data = apply_filters( 'insightweb_custom_integration_data', array(), 'custom-my-service' );
 *   // array() while it is disconnected or unknown, else: id, label, type, value (the key, token or address), test_url, header, module.
 *
 * Definitions live in one option, insightweb_custom_integrations (not autoloaded; no secrets in it). The key, token or
 * address is stored with the other keys (option insightweb_keys, name INSIGHTWEB_CUSTOM_<NAME>), so it is masked and
 * left out of exports like them. They merge into the same registries as the built-in ones.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_CUSTOM_OPTION = 'insightweb_custom_integrations';

/** The types: key (an API key or token), url (a feed or endpoint address), sitekit (a Site Kit service). */
function insightweb_custom_types(): array {
	return array( 'key', 'url', 'sitekit' );
}

/** The slug of a name: lower case letters, numbers and dashes. Pure. */
function insightweb_custom_slug( string $label ): string {
	return substr( trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $label ) ), '-' ), 0, 40 );
}

/** The key name a custom integration's secret is stored under. Pure. */
function insightweb_custom_key_name( string $slug ): string {
	return 'INSIGHTWEB_CUSTOM_' . strtoupper( str_replace( '-', '_', $slug ) );
}

/**
 * Check what the form sent. Pure apart from the list of icons and ids passed in.
 *
 * @param array    $in       Posted: label, type, value, test_url, header, icon, module.
 * @param string[] $icons    Bundled icon names.
 * @param bool     $is_new   True when adding (a value is then required for key and url types).
 * @param string[] $taken    Slugs already used by other integrations (and built-in ids).
 * @param string   $own_slug The slug being edited ('' when adding).
 * @return array{0: array, 1: string[]} [clean definition + value, error messages]
 */
function insightweb_custom_validate( array $in, array $icons, bool $is_new, array $taken, string $own_slug = '' ): array {
	$err   = array();
	$label = mb_substr( trim( (string) preg_replace( '/[\x00-\x1F<>]/', '', (string) ( $in['label'] ?? '' ) ) ), 0, 60 );
	$type  = (string) ( $in['type'] ?? '' );
	$slug  = $is_new ? insightweb_custom_slug( $label ) : $own_slug;
	if ( '' === $label || '' === $slug ) {
		$err[] = __( 'Give the integration a name (letters or numbers).', 'insightweb' );
	} elseif ( $is_new && in_array( $slug, $taken, true ) ) {
		$err[] = __( 'An integration with that name exists.', 'insightweb' );
	}
	if ( ! in_array( $type, insightweb_custom_types(), true ) ) {
		$err[]  = __( 'Choose what kind of integration it is.', 'insightweb' );
		$type = 'key';
	}
	$value = trim( (string) preg_replace( '/\s+/', '', (string) ( $in['value'] ?? '' ) ) );
	if ( strlen( $value ) > 2048 ) {
		$err[] = __( 'The key or address is too long.', 'insightweb' );
	}
	if ( 'sitekit' === $type ) {
		$value = '';
	} elseif ( $is_new && '' === $value ) {
		$err[] = 'url' === $type ? __( 'Paste the feed or endpoint address.', 'insightweb' ) : __( 'Paste the key or token.', 'insightweb' );
	}
	if ( 'url' === $type && '' !== $value && ! preg_match( '#^https?://[^\s/$.?\#][^\s]*$#i', $value ) ) {
		$err[] = __( 'The address must start with http:// or https://.', 'insightweb' );
	}
	$test = trim( (string) ( $in['test_url'] ?? '' ) );
	if ( '' !== $test && ! preg_match( '#^https?://[^\s/$.?\#][^\s]*$#i', $test ) ) {
		$err[] = __( 'The test address must start with http:// or https://.', 'insightweb' );
	}
	$header = trim( (string) ( $in['header'] ?? '' ) );
	if ( '' !== $header && ! preg_match( '/^[A-Za-z0-9-]{1,40}$/', $header ) ) {
		$err[] = __( 'The header name may hold only letters, numbers and dashes.', 'insightweb' );
	}
	$icon = (string) ( $in['icon'] ?? 'key' );
	if ( '' === $icon ) {
		$icon = 'key';
	}
	if ( ! in_array( $icon, $icons, true ) ) {
		$err[] = __( 'Choose an icon from the list.', 'insightweb' );
		$icon = 'key';
	}
	$module = trim( (string) ( $in['module'] ?? '' ) );
	if ( 'sitekit' === $type && ! preg_match( '/^[a-z0-9-]{1,40}$/', $module ) ) {
		$err[] = __( 'Give the Site Kit service name, for example adsense or tagmanager.', 'insightweb' );
	}
	return array(
		array(
			'slug'     => $slug,
			'label'    => $label,
			'type'     => $type,
			'icon'     => $icon,
			'test_url' => $test,
			'header'   => $header,
			'module'   => 'sitekit' === $type ? $module : '',
			'value'    => $value,
		),
		$err,
	);
}

/**
 * The one-request test for a custom definition. The request goes to the test address (or, for an address type, to the
 * address itself); a header name sends the value in that header, else it is sent as a Bearer token. Without any
 * address there is nothing to call, and it says so.
 *
 * @param array  $def   Definition.
 * @param string $value The saved value.
 * @return true|WP_Error
 */
function insightweb_custom_test( array $def, string $value ) {
	$url = '' !== (string) $def['test_url'] ? (string) $def['test_url'] : ( 'url' === $def['type'] ? $value : '' );
	if ( '' === $url ) {
		return new WP_Error( 'insightweb_key_test', __( 'Saved. No test address was given, so there is nothing to call.', 'insightweb' ) );
	}
	$headers = array( 'Accept' => 'application/json, application/xml, text/xml, */*' );
	if ( 'key' === $def['type'] && '' !== $value ) {
		if ( '' !== (string) $def['header'] ) {
			$headers[ $def['header'] ] = $value;
		} else {
			$headers['Authorization'] = 'Bearer ' . $value;
		}
	}
	$res = wp_remote_get(
		$url,
		array(
			'timeout'             => 20,
			'headers'             => $headers,
			'limit_response_size' => 65536,
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	/* translators: %d: HTTP status. */
	return $code >= 200 && $code < 300 ? true : new WP_Error( 'insightweb_key_test', insightweb_key_scrub( sprintf( __( 'The service answered %d.', 'insightweb' ), $code ), $value ) );
}

/**
 * The saved definitions: slug => definition.
 *
 * @return array<string, array>
 */
function insightweb_custom_all(): array {
	$out = array();
	foreach ( (array) get_option( INSIGHTWEB_CUSTOM_OPTION, array() ) as $slug => $d ) {
		if ( is_string( $slug ) && is_array( $d ) && '' !== (string) ( $d['label'] ?? '' ) ) {
			$out[ $slug ] = array_merge(
				array(
					'type'     => 'key',
					'icon'     => 'key',
					'test_url' => '',
					'header'   => '',
					'module'   => '',
				),
				$d,
				array( 'slug' => $slug )
			);
		}
	}
	return $out;
}

/** Key registry entries for the custom integrations that hold a value (the Keys tab shows them, masked, with Test). */
function insightweb_custom_key_entries(): array {
	$out = array();
	foreach ( insightweb_custom_all() as $slug => $d ) {
		if ( 'sitekit' === $d['type'] ) {
			continue;
		}
		$out[] = array(
			'id'      => insightweb_custom_key_name( $slug ),
			'label'   => $d['label'],
			'help'    => __( 'An integration you added. It is stored and tested here; code reads it through insightweb_custom_integration_data.', 'insightweb' ),
			'used_by' => 'custom-' . $slug,
			'kind'    => 'url' === $d['type'] ? 'url' : 'secret',
			'test'    => static fn( string $v ) => insightweb_custom_test( $d, $v ),
		);
	}
	return $out;
}

/** Connection registry entries for the custom integrations. */
function insightweb_custom_connection_entries(): array {
	$out = array();
	foreach ( insightweb_custom_all() as $slug => $d ) {
		$sk    = 'sitekit' === $d['type'];
		$out[] = array(
			'id'       => 'custom-' . $slug,
			'label'    => $d['label'],
			'icon'     => $d['icon'],
			'provider' => $sk ? 'sitekit' : 'key',
			'summary'  => __( 'Added by you. Stored and tested here; code or another plugin reads it through insightweb_custom_integration_data. Nothing is imported by itself.', 'insightweb' ),
			'source'   => '',
			'module'   => $sk ? $d['module'] : '',
			'keys'     => $sk ? array() : array( insightweb_custom_key_name( $slug ) ),
			'custom'   => true,
			'default_on' => true, // a new one is on; Disconnect turns it off.
		);
	}
	return $out;
}

/**
 * What the edit form needs: the definition without any secret.
 *
 * @param string $conn_id Connection id (custom-<slug>).
 */
function insightweb_custom_edit_fields( string $conn_id ): ?array {
	$slug = 0 === strpos( $conn_id, 'custom-' ) ? substr( $conn_id, 7 ) : '';
	$all  = insightweb_custom_all();
	if ( ! isset( $all[ $slug ] ) ) {
		return null;
	}
	$d = $all[ $slug ];
	return array(
		'label'    => $d['label'],
		'type'     => $d['type'],
		'icon'     => $d['icon'],
		'test_url' => $d['test_url'],
		'header'   => $d['header'],
		'module'   => $d['module'],
		'hasValue' => '' !== insightweb_key( insightweb_custom_key_name( $slug ) ),
	);
}

/**
 * Save (add or edit) one integration. Callers have checked nonce and capability.
 *
 * @param array       $in   Posted fields.
 * @param string|null $slug The integration being edited, or null when adding.
 * @return array|WP_Error { id }
 */
function insightweb_custom_save( array $in, ?string $slug = null ) {
	$all   = insightweb_custom_all();
	$taken = array_merge( array_keys( $all ), array_keys( insightweb_connections() ) );
	if ( null !== $slug && ! isset( $all[ $slug ] ) ) {
		return new WP_Error( 'insightweb_unknown_connection', __( 'Unknown integration.', 'insightweb' ), array( 'status' => 404 ) );
	}
	$taken_slugs = array_map( static fn( $i ) => 0 === strpos( $i, 'custom-' ) ? substr( $i, 7 ) : $i, $taken );
	list( $def, $errors ) = insightweb_custom_validate( $in, array_keys( insightweb_conn_icon_choices() ), null === $slug, $taken_slugs, (string) $slug );
	if ( $errors ) {
		return new WP_Error( 'rest_invalid_param', implode( ' ', $errors ), array( 'status' => 400 ) );
	}
	$value = $def['value'];
	unset( $def['value'] );
	$all[ $def['slug'] ] = $def;
	update_option( INSIGHTWEB_CUSTOM_OPTION, $all, false );
	if ( '' !== $value && 'sitekit' !== $def['type'] ) {
		$name = insightweb_custom_key_name( $def['slug'] );
		update_option( INSIGHTWEB_KEYS_OPTION, array_merge( (array) get_option( INSIGHTWEB_KEYS_OPTION, array() ), array( insightweb_stored_name( $name ) => $value ) ), false );
	}
	insightweb_connections( true );
	return array( 'id' => 'custom-' . $def['slug'] );
}

/**
 * Remove an integration: its definition, its value and its on/off flag.
 *
 * @param string $slug Slug.
 * @return bool Whether it existed.
 */
function insightweb_custom_remove( string $slug ): bool {
	$all = insightweb_custom_all();
	if ( ! isset( $all[ $slug ] ) ) {
		return false;
	}
	unset( $all[ $slug ] );
	update_option( INSIGHTWEB_CUSTOM_OPTION, $all, false );
	$keys = (array) get_option( INSIGHTWEB_KEYS_OPTION, array() );
	unset( $keys[ insightweb_stored_name( insightweb_custom_key_name( $slug ) ) ] );
	update_option( INSIGHTWEB_KEYS_OPTION, $keys, false );
	delete_option( insightweb_conn_option( 'custom-' . $slug ) );
	insightweb_connections( true );
	return true;
}

/**
 * The documented way to read an integration from code: filter insightweb_custom_integration_data.
 *
 * @param array  $data Whatever came before (array() to ask).
 * @param string $id   Connection id, custom-<name>.
 */
function insightweb_custom_integration_data( $data, $id ) {
	$slug = 0 === strpos( (string) $id, 'custom-' ) ? substr( (string) $id, 7 ) : '';
	$all  = insightweb_custom_all();
	if ( ! isset( $all[ $slug ] ) || ! insightweb_conn_enabled( 'custom-' . $slug ) ) {
		return $data;
	}
	$d = $all[ $slug ];
	return array(
		'id'       => 'custom-' . $slug,
		'label'    => $d['label'],
		'type'     => $d['type'],
		'value'    => insightweb_key( insightweb_custom_key_name( $slug ) ),
		'test_url' => $d['test_url'],
		'header'   => $d['header'],
		'module'   => $d['module'],
	);
}
add_filter( 'insightweb_custom_integration_data', 'insightweb_custom_integration_data', 10, 2 );

/**
 * REST permission-checked request gate for add / edit / remove. Pure.
 *
 * @param bool $nonce_ok Nonce valid.
 * @param bool $can      manage_options.
 * @return true|WP_Error
 */
function insightweb_custom_request_ok( bool $nonce_ok, bool $can ) {
	if ( ! $nonce_ok ) {
		return new WP_Error( 'insightweb_bad_nonce', __( 'The page has expired. Reload it and try again.', 'insightweb' ), array( 'status' => 403 ) );
	}
	return $can ? true : new WP_Error( 'insightweb_forbidden', __( 'You are not allowed to do this.', 'insightweb' ), array( 'status' => 403 ) );
}

/** REST: create, edit or delete. */
function insightweb_custom_rest( WP_REST_Request $request ) {
	$ok = insightweb_custom_request_ok( true, current_user_can( 'manage_options' ) );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$slug   = (string) $request['slug'];
	$method = $request->get_method();
	if ( 'DELETE' === $method ) {
		if ( ! insightweb_custom_remove( $slug ) ) {
			return new WP_Error( 'insightweb_unknown_connection', __( 'Unknown integration.', 'insightweb' ), array( 'status' => 404 ) );
		}
		$msg = __( 'Removed.', 'insightweb' );
	} else {
		$r = insightweb_custom_save( (array) $request->get_json_params(), '' === $slug ? null : $slug );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$msg = __( 'Saved.', 'insightweb' );
	}
	return rest_ensure_response(
		array(
			'message'     => $msg,
			'connections' => insightweb_conn_rows(),
			'icons'       => insightweb_conn_icon_choices(),
		)
	);
}

add_action(
	'rest_api_init',
	function () {
		if ( ( ! function_exists( 'insightweb_rest_can' ) && ! function_exists( 'kits_shell_rest_can' ) ) || ! defined( 'INSIGHTWEB_REST' ) ) {
			return;
		}
		$can = function_exists( 'insightweb_rest_can' ) ? 'insightweb_rest_can' : 'kits_shell_rest_can';
		register_rest_route(
			INSIGHTWEB_REST,
			'/integrations',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can( 'manage_options' ),
				'callback'            => 'insightweb_custom_rest',
			)
		);
		register_rest_route(
			INSIGHTWEB_REST,
			'/integrations/(?P<slug>[a-z0-9-]+)',
			array(
				'methods'             => array( 'POST', 'DELETE' ),
				'permission_callback' => $can( 'manage_options' ),
				'callback'            => 'insightweb_custom_rest',
			)
		);
	}
);
