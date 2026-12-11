<?php
/**
 * Integrations the owner adds on Settings → Connections ("Add integration"), without code.
 *
 * What a custom integration does: the plugin stores it (the key or token masked, never sent back to the browser),
 * tests it (one light request), switches reading on and off, and hands its saved details to code or another plugin
 * through the filter insightweb_custom_integration_data. Each has a kind (generic key, OpenSEO, OpenRush, SERP or ranking
 * API: integration-drivers.php) saying what it is meant to provide. Nothing is read from it unless a driver
 * exists for its kind or code reads it; the row then offers "Import a file instead".
 *
 * Saving one with a website (or a test or feed address) fetches its icon once, without ever blocking the save.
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
 * @param array    $in       Posted: label, type, kind, value, site, test_url, header, icon, module.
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
	if ( 'url' === $type && '' !== $value && ! preg_match( '#^https://[^\s/$.?\#][^\s]*$#i', $value ) ) {
		$err[] = __( 'The address must start with https://.', 'insightweb' ); // Settings → Keys keeps https addresses only.
	}
	$test = trim( (string) ( $in['test_url'] ?? '' ) );
	if ( '' !== $test && ! preg_match( '#^https://[^\s/$.?\#][^\s]*$#i', $test ) ) {
		$err[] = __( 'The test address must start with https://.', 'insightweb' );
	}
	$header = trim( (string) ( $in['header'] ?? '' ) );
	if ( '' !== $header && ! preg_match( '/^[A-Za-z0-9-]{1,40}$/', $header ) ) {
		$err[] = __( 'The header name may hold only letters, numbers and dashes.', 'insightweb' );
	}
	$query_param = trim( (string) ( $in['query_param'] ?? '' ) );
	if ( '' !== $query_param && ! preg_match( '/^[A-Za-z0-9_.-]{1,40}$/', $query_param ) ) {
		$err[] = __( 'The query parameter may hold only letters, numbers, dots, dashes and underscores.', 'insightweb' );
	}
	if ( '' !== $header && '' !== $query_param ) {
		$err[] = __( 'Send the key in a header or in a query parameter, not both. Leave one of them empty.', 'insightweb' );
	}
	$kind = (string) ( $in['kind'] ?? 'generic' );
	if ( '' === $kind ) {
		$kind = 'generic';
	}
	if ( function_exists( 'insightweb_integration_kinds' ) && ! isset( insightweb_integration_kinds()[ $kind ] ) ) {
		$err[] = __( 'Choose what the integration is for from the list.', 'insightweb' );
		$kind  = 'generic';
	}
	$site   = trim( (string) ( $in['site'] ?? '' ) );
	$domain = '';
	if ( function_exists( 'insightweb_domain_of' ) ) {
		if ( '' !== $site ) {
			$domain = insightweb_domain_of( $site );
			if ( '' === $domain ) {
				$err[] = __( 'The website must be a site name such as example.com.', 'insightweb' );
			}
		} else {
			$domain = insightweb_domain_of( '' !== $test ? $test : ( 'url' === $type ? $value : '' ) );
		}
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
			'kind'     => $kind,
			'domain'   => $domain,
			'icon'     => $icon,
			'test_url' => $test,
			'header'   => $header,
			'query_param' => $query_param,
			'module'   => 'sitekit' === $type ? $module : '',
			'value'    => $value,
		),
		$err,
	);
}

/**
 * Where a key goes on a request, as the service documents it: a query parameter when one is named, else a header
 * when one is named, else an Authorization: Bearer header. Returns the address (with the key added for a query
 * parameter) and the headers to send. Pure. Only key definitions carry a key.
 *
 * @param array  $def   Definition (type, header, query_param).
 * @param string $value The key.
 * @param string $url   The address the request goes to.
 * @return array{0: string, 1: array<string, string>}
 */
function insightweb_custom_auth_parts( array $def, string $value, string $url ): array {
	$headers = array();
	if ( 'key' !== (string) ( $def['type'] ?? '' ) || '' === $value ) {
		return array( $url, $headers );
	}
	$param = (string) ( $def['query_param'] ?? '' );
	if ( '' !== $param ) {
		return array( $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( $param ) . '=' . rawurlencode( $value ), $headers );
	}
	if ( '' !== (string) ( $def['header'] ?? '' ) ) {
		$headers[ (string) $def['header'] ] = $value;
		return array( $url, $headers );
	}
	$headers['Authorization'] = 'Bearer ' . $value;
	return array( $url, $headers );
}

/**
 * The one-request test for a custom definition. The request goes to the test address (or, for an address type, to the
 * address itself) with the key where insightweb_custom_auth_parts() puts it. An address that still holds a placeholder
 * is not called. Without any address there is nothing to call, and it says so.
 *
 * @param array  $def   Definition.
 * @param string $value The saved value.
 * @return true|WP_Error|array{ok: true, message: string} True, an error, or an accepted key with what the check covers.
 */
function insightweb_custom_test( array $def, string $value ) {
	$kind_fn = function_exists( 'insightweb_integration_kinds' ) ? ( insightweb_integration_kinds()[ (string) ( $def['kind'] ?? '' ) ]['test'] ?? null ) : null;
	if ( is_callable( $kind_fn ) ) {
		return call_user_func( $kind_fn, $value, (string) ( $def['slug'] ?? '' ) ); // a driver's own free check (credit balance), never a paid call
	}
	$kind_test = function_exists( 'insightweb_integration_kinds' ) ? (string) ( insightweb_integration_kinds()[ (string) ( $def['kind'] ?? '' ) ]['test_url'] ?? '' ) : '';
	$url       = '' !== (string) $def['test_url'] ? (string) $def['test_url'] : ( '' !== $kind_test ? $kind_test : ( 'url' === $def['type'] ? $value : '' ) ); // A kind may carry its own free test call (OpenRush: the credit balance).
	if ( '' === $url ) {
		return new WP_Error( 'insightweb_key_test', __( 'Saved. No test address was given, so there is nothing to call.', 'insightweb' ) );
	}
	$left = insightweb_reader_unfilled( $url );
	if ( $left ) {
		/* translators: %s: the placeholders still in the test address. */
		return new WP_Error( 'insightweb_key_test', sprintf( __( 'Not checked: the address still holds %s. Replace it with the real value.', 'insightweb' ), implode( ', ', $left ) ) );
	}
	list( $url, $auth ) = insightweb_custom_auth_parts( $def, $value, $url );
	$headers            = array_merge( array( 'Accept' => 'application/json, application/xml, text/xml, */*' ), $auth );
	if ( 0 !== stripos( $url, 'https://' ) ) {
		return new WP_Error( 'insightweb_key_test', __( 'Not checked: the test address must start with https://.', 'insightweb' ) );
	}
	// The safe call refuses local and private addresses; no redirects, so the key is never sent on to another host.
	$res = wp_safe_remote_get(
		$url,
		array(
			'timeout'             => 20,
			'redirection'         => 0,
			'headers'             => $headers,
			'limit_response_size' => 65536,
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( $code >= 200 && $code < 300 ) {
		return true;
	}
	$body = (string) wp_remote_retrieve_body( $res );
	// OpenAI: a 403 whose error names a missing scope means the key authenticated (a restricted key). Only
	// OpenAI's own hosts, and only when the body says so: a bare 403 is still a failure.
	if ( 403 === $code && preg_match( '/(^|\.)openai\.com$/i', (string) parse_url( $url, PHP_URL_HOST ) ) ) {
		$json = json_decode( $body, true );
		$e    = is_array( $json ) && is_array( $json['error'] ?? null ) ? $json['error'] : array();
		$text = strtolower( (string) ( $e['message'] ?? '' ) . ' ' . (string) ( $e['code'] ?? '' ) );
		if ( false !== strpos( $text, 'scope' ) ) {
			return array(
				'ok'      => true,
				'message' => __( 'Key accepted. It is a restricted key without model-list permission. Text generation is not checked by this test.', 'insightweb' ),
			);
		}
		// A plain refusal names no missing scope: OpenAI gives the same 403 for a key without access, so it is not accepted.
		return new WP_Error( 'insightweb_key_test', __( 'OpenAI refused the key (HTTP 403). Check the key\'s project and its permissions in the OpenAI dashboard, then save the key again.', 'insightweb' ) );
	}
	// Pinterest's 401 carries its own code: 2 is an expired or invalid access token, 3 is an app still on trial access.
	if ( 401 === $code && preg_match( '/(^|\.)pinterest\.com$/i', (string) parse_url( $url, PHP_URL_HOST ) ) ) {
		$json  = json_decode( $body, true );
		$pcode = is_array( $json ) ? (string) ( $json['code'] ?? '' ) : '';
		if ( '2' === $pcode ) {
			return new WP_Error( 'insightweb_key_test', __( 'Pinterest says the access token has expired (code 2). Make a new access token for the app in the Pinterest developer console, and save it here.', 'insightweb' ) );
		}
		if ( '3' === $pcode ) {
			return new WP_Error( 'insightweb_key_test', __( 'Pinterest says this app is on trial access (code 3), which cannot call this endpoint. Request standard access for the app in the Pinterest developer console.', 'insightweb' ) );
		}
	}
	return new WP_Error( 'insightweb_key_test', insightweb_service_message( $code, $body, $value ) );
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
					'kind'     => 'generic',
					'domain'   => '',
					'icon'     => 'key',
					'test_url' => '',
					'header'   => '',
					'query_param' => '',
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
			'help'    => __( 'An integration you added. It is stored and tested here.', 'insightweb' ),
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
			'summary'  => function_exists( 'insightweb_integration_kinds' ) ? (string) insightweb_integration_kinds()[ insightweb_integration_kind( (string) $d['kind'] ) ]['label'] : __( 'Generic key', 'insightweb' ),
			'kind'     => $d['kind'],
			'provides' => function_exists( 'insightweb_integration_kinds' ) ? (array) ( insightweb_integration_kinds()[ insightweb_integration_kind( (string) $d['kind'] ) ]['provides'] ?? array() ) : array(),
			'source'   => function_exists( 'insightweb_drv_specs' ) && isset( insightweb_drv_specs()[ (string) $d['kind'] ] ) ? 'custom-' . $slug : '',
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
		'kind'     => $d['kind'],
		'site'     => $d['domain'],
		'icon'     => $d['icon'],
		'test_url' => $d['test_url'],
		'header'   => $d['header'],
		'module'   => $d['module'],
		'query_param' => (string) $d['query_param'],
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
	$before_domain       = (string) ( $all[ $def['slug'] ]['domain'] ?? '' );
	$all[ $def['slug'] ] = $def;
	update_option( INSIGHTWEB_CUSTOM_OPTION, $all, false );
	if ( '' !== $value && 'sitekit' !== $def['type'] ) {
		$name = insightweb_custom_key_name( $def['slug'] );
		update_option( INSIGHTWEB_KEYS_OPTION, array_merge( (array) get_option( INSIGHTWEB_KEYS_OPTION, array() ), array( $name => $value ) ), false );
	}
	insightweb_connections( true );
	insightweb_custom_icon( 'custom-' . $def['slug'], $before_domain !== $def['domain'] );
	return array( 'id' => 'custom-' . $def['slug'] );
}

/**
 * Fetch the icon of a saved integration. After the save and never part of it: whatever happens, the integration is saved.
 * Runs only where WordPress's HTTP and media functions exist, and a site can switch it off with the filter
 * insightweb_icon_autofetch.
 *
 * @param string $id      custom-<slug>.
 * @param bool   $changed The website changed, so a logo fetched for the old one goes.
 */
function insightweb_custom_icon( string $id, bool $changed ): void {
	if ( ! function_exists( 'insightweb_icon_fetch' ) || ! function_exists( 'wp_safe_remote_get' ) || ! apply_filters( 'insightweb_icon_autofetch', true, $id ) ) {
		return;
	}
	if ( $changed ) {
		insightweb_logo_set( $id, 0 );
	}
	if ( '' === insightweb_icon_domain( $id ) || 'monogram' !== insightweb_logo_source( $id ) ) {
		return;
	}
	try {
		insightweb_icon_fetch( $id );
	} catch ( \Throwable $e ) {
		insightweb_icon_status_set( $id, false, '', __( 'The icon could not be fetched.', 'insightweb' ) );
	}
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
	unset( $keys[ insightweb_custom_key_name( $slug ) ] );
	update_option( INSIGHTWEB_KEYS_OPTION, $keys, false );
	delete_option( insightweb_conn_option( 'custom-' . $slug ) );
	if ( function_exists( 'insightweb_logo_set' ) ) {
		insightweb_logo_set( 'custom-' . $slug, 0 );
	}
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
		'kind'     => $d['kind'],
		'value'    => insightweb_key( insightweb_custom_key_name( $slug ) ),
		'test_url' => $d['test_url'],
		'header'   => $d['header'],
		'query_param' => (string) $d['query_param'],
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

/* ---------- Native screen helpers (Settings → Connections and Keys, without the shell) ---------- */

/**
 * A secret as the screen may show it: dots only, with the last four characters when it is long enough that they give
 * nothing away. Never the whole value. Pure.
 *
 * @param string $value The saved value.
 */
function insightweb_custom_mask( string $value ): string {
	if ( '' === $value ) {
		return '';
	}
	return strlen( $value ) >= 16 ? '••••••••' . substr( $value, -4 ) : '••••••••';
}

/** The address of Settings with the edit form open for one integration. */
function insightweb_custom_edit_url( string $slug ): string {
	return add_query_arg( 'iw_edit', $slug, insightweb_si_url( 'settings' ) ) . '#iw-add';
}

/**
 * The Remove form of one integration (asks first). With $form_id the form is empty and hidden: a button elsewhere on
 * the screen, outside any other form, submits it through its form attribute (the Keys table does).
 *
 * @param string $slug    Slug.
 * @param string $form_id Form id for a button elsewhere, or '' for the form with its own Remove button.
 */
function insightweb_custom_remove_form( string $slug, string $form_id = '' ): string {
	$confirm = ' data-insightweb-confirm="' . esc_attr( __( 'Remove it and its saved key?', 'insightweb' ) ) . '"'; // asked by assets/js/insightweb-ui.js; the nonce and capability check on save stay the real guard
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $form_id ? ' id="' . esc_attr( $form_id ) . '" hidden' : '' ) . $confirm . '>'
		. wp_nonce_field( 'insightweb_custom', '_wpnonce', false, false )
		. '<input type="hidden" name="action" value="insightweb_custom"><input type="hidden" name="do" value="remove"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">'
		. ( '' === $form_id ? insightweb_btn( __( 'Remove', 'insightweb' ), 'delete', array( 'type' => 'submit', 'variant' => 'danger', 'size' => 'sm' ) ) : '' )
		. '</form>';
}

/** The fields a failed add or edit keeps for the next draw of the form. The key is never among them. */
function insightweb_custom_draft_fields(): array {
	return array( 'label', 'type', 'kind', 'site', 'module', 'test_url', 'header', 'query_param', 'icon' );
}

/** Keep what was typed (without the key) for five minutes, for the form to show again after a refusal. */
function insightweb_custom_draft_set( array $post, string $slug = '' ): void {
	$d = array( '_slug' => $slug );
	foreach ( insightweb_custom_draft_fields() as $f ) {
		$d[ $f ] = isset( $post[ $f ] ) && is_scalar( $post[ $f ] ) ? sanitize_text_field( (string) $post[ $f ] ) : '';
	}
	set_transient( 'insightweb_custom_draft_' . get_current_user_id(), $d, 300 );
}

/** What a refused form held, once; false when there is nothing. */
function insightweb_custom_draft_take() {
	$d = get_transient( 'insightweb_custom_draft_' . get_current_user_id() );
	if ( is_array( $d ) ) {
		delete_transient( 'insightweb_custom_draft_' . get_current_user_id() );
		return $d;
	}
	return false;
}

/**
 * The "Add integration" panel: one button that opens a compact form (name, what it is for, key, Add), with the rest under
 * "More options". With ?iw_edit=<slug> the same form opens filled in to edit that integration (its key stays unseen; empty
 * keeps it). After a refusal it opens again with what was typed (not the key). Server-rendered; no script.
 */
function insightweb_custom_form_html(): string {
	$slug  = isset( $_GET['iw_edit'] ) ? sanitize_key( wp_unslash( $_GET['iw_edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which row to show.
	$draft = isset( $_GET['iw_draft'] ) ? insightweb_custom_draft_take() : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a flag only.
	if ( is_array( $draft ) && '' === $slug && '' !== (string) $draft['_slug'] ) {
		$slug = sanitize_key( (string) $draft['_slug'] );
	}
	$edit = '' !== $slug ? insightweb_custom_edit_fields( 'custom-' . $slug ) : null;
	$f    = array_merge(
		array(
			'label'    => '',
			'type'     => 'key',
			'kind'     => 'generic',
			'site'     => '',
			'icon'     => 'key',
			'test_url' => '',
			'header'   => '',
			'query_param' => '',
			'module'   => '',
			'hasValue' => false,
		),
		(array) $edit,
		is_array( $draft ) ? array_diff_key( $draft, array( '_slug' => 1 ) ) : array()
	);
	$types = array(
		'key'     => __( 'API key or token', 'insightweb' ),
		'url'     => __( 'Feed or endpoint address', 'insightweb' ),
		'sitekit' => __( 'Site Kit service', 'insightweb' ),
	);
	$kinds = function_exists( 'insightweb_integration_kinds' ) ? insightweb_integration_kinds() : array( 'generic' => array( 'label' => __( 'Generic key', 'insightweb' ) ) );
	$more  = $edit || is_array( $draft );
	$out   = '<div class="iw-add" id="iw-add"' . '><p class="insightweb-subhead">' . insightweb_label( $edit ? 'edit' : 'add', $edit ? __( 'Edit integration', 'insightweb' ) : __( 'Add integration', 'insightweb' ) ) . '</p>';
	$out  .= '<form class="iw-form iw-form--compact" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'insightweb_custom', '_wpnonce', false, false ) . '<input type="hidden" name="action" value="insightweb_custom"><input type="hidden" name="do" value="' . ( $edit ? 'edit' : 'add' ) . '">';
	if ( $edit ) {
		$out .= '<input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">';
	}
	$out .= '<div class="iw-form__line">';
	$out .= '<label>' . esc_html__( 'Name', 'insightweb' ) . '<input type="text" name="label" maxlength="60" required value="' . esc_attr( $f['label'] ) . '"></label>';
	$out .= '<label>' . esc_html__( 'For', 'insightweb' ) . '<select name="kind">';
	foreach ( $kinds as $k => $kd ) {
		$out .= '<option value="' . esc_attr( $k ) . '"' . selected( $f['kind'], $k, false ) . '>' . esc_html( $kd['label'] ) . '</option>';
	}
	$out .= '</select></label>';
	if ( ! $edit ) { // a documented service: its address, method, body and key placement are filled in on the row
		$out .= '<label>' . esc_html__( 'Start from a service', 'insightweb' ) . '<select name="preset"><option value="">' . esc_html__( 'None', 'insightweb' ) . '</option>';
		foreach ( insightweb_reader_presets() as $pid => $p ) {
			$out .= '<option value="' . esc_attr( (string) $pid ) . '">' . esc_html( (string) $p['label'] ) . '</option>';
		}
		$out .= '</select></label>';
		foreach ( insightweb_reader_presets() as $p ) { // what each service needs before it reads (Pinterest's path is unverified: say so)
			$out .= '<p class="description">' . esc_html( (string) $p['label'] ) . '. ' . esc_html( (string) $p['help'] ) . '</p>';
		}
	}
	$out .= '<label>' . esc_html__( 'Key, token or address', 'insightweb' ) . '<input type="password" name="value" autocomplete="new-password" placeholder="' . esc_attr( $f['hasValue'] ? __( '•••••••• saved. Leave empty to keep it.', 'insightweb' ) : '' ) . '"></label>';
	// Adding is only the fields (owner, 1 Dec 2026): Check, and the address it calls, belong to the row once it is added.
	$out .= '<p class="description">' . ( $edit ? esc_html__( 'Which credential: OpenRush takes its API key (starts with or_); its check reads your credit balance, which is free. Brandfetch is set under Keys and takes the Brand API key, not the Logo API client ID. OpenSEO signs in with an account, so use "Import a file instead".', 'insightweb' ) : esc_html__( 'Which credential: OpenRush takes its API key (starts with or_). Brandfetch is set under Keys and takes the Brand API key, not the Logo API client ID. OpenSEO signs in with an account, so use "Import a file instead".', 'insightweb' ) ) . '</p>';
	$out .= '<div class="iw-form__actions">' . insightweb_btn( $edit ? __( 'Save changes', 'insightweb' ) : __( 'Add integration', 'insightweb' ), $edit ? 'save' : 'add', array( 'type' => 'submit', 'variant' => 'primary' ) );
	if ( $edit ) {
		$out .= insightweb_btn( __( 'Cancel', 'insightweb' ), 'x', array( 'href' => insightweb_si_url( 'settings' ) . '#iw-conn' ) );
	}
	$out .= '</div></div>';
	$out .= '<div class="iw-more"' . '><p class="insightweb-subhead">' . esc_html__( 'More options', 'insightweb' ) . '</p><div class="iw-form__grid">';
	$out .= '<label>' . esc_html__( 'Type', 'insightweb' ) . '<select name="type">';
	foreach ( $types as $k => $l ) {
		$out .= '<option value="' . esc_attr( $k ) . '"' . selected( $f['type'], $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	$out .= '</select></label>';
	$out .= '<label>' . esc_html__( 'Website (for its icon)', 'insightweb' ) . '<input type="text" name="site" placeholder="example.com" value="' . esc_attr( $f['site'] ) . '"></label>';
	if ( $edit ) { // the address Check calls: set on the added row, not while adding
		$out .= '<label>' . esc_html__( 'Check address', 'insightweb' ) . '<input type="url" name="test_url" value="' . esc_attr( $f['test_url'] ) . '"></label>';
	}
	$out .= '<label>' . esc_html__( 'Header for the key (blank: Authorization: Bearer)', 'insightweb' ) . '<input type="text" name="header" placeholder="X-API-Key" value="' . esc_attr( $f['header'] ) . '"></label>';
	$out .= '<label>' . esc_html__( 'Or a query parameter for the key', 'insightweb' ) . '<input type="text" name="query_param" placeholder="access_token" value="' . esc_attr( (string) $f['query_param'] ) . '"></label>';
	$out .= '<label>' . esc_html__( 'Site Kit service name (Site Kit type only)', 'insightweb' ) . '<input type="text" name="module" placeholder="adsense" value="' . esc_attr( $f['module'] ) . '"></label>';
	$out .= '<fieldset class="iw-icons"><legend>' . esc_html__( 'Fallback icon', 'insightweb' ) . '</legend>';
	foreach ( insightweb_conn_icon_choices() as $name => $icon ) {
		$out .= '<label title="' . esc_attr( $name ) . '"><input type="radio" name="icon" value="' . esc_attr( $name ) . '"' . checked( $f['icon'], $name, false ) . '><img src="' . esc_url( $icon ) . '" alt="' . esc_attr( $name ) . '" width="28" height="28"></label>';
	}
	return $out . '</fieldset></div></div></form></div>';
}

/**
 * Do one add, edit or remove from the plain form post. The caller has checked nonce and capability.
 *
 * @param string $do   add | edit | remove.
 * @param string $slug The integration (edit, remove).
 * @param array  $post Unslashed $_POST.
 * @return string added | saved | removed | error:<url-encoded message>
 */
function insightweb_custom_handle( string $do, string $slug, array $post ): string {
	if ( 'remove' === $do ) {
		return insightweb_custom_remove( $slug ) ? 'removed' : 'error:' . rawurlencode( __( 'Unknown integration.', 'insightweb' ) );
	}
	if ( 'add' !== $do && 'edit' !== $do ) {
		return 'error:' . rawurlencode( __( 'Unknown action.', 'insightweb' ) );
	}
	$in = array();
	foreach ( array( 'label', 'type', 'kind', 'value', 'site', 'module', 'test_url', 'header', 'query_param', 'icon' ) as $field ) {
		$in[ $field ] = isset( $post[ $field ] ) && is_scalar( $post[ $field ] ) ? sanitize_text_field( (string) $post[ $field ] ) : '';
	}
	$r = insightweb_custom_save( $in, 'edit' === $do ? $slug : null );
	if ( is_wp_error( $r ) ) {
		return 'error:' . rawurlencode( $r->get_error_message() );
	}
	if ( 'add' === $do ) {
		insightweb_custom_apply_preset( (string) $r['id'], sanitize_key( (string) ( $post['preset'] ?? '' ) ) );
	}
	return 'edit' === $do ? 'saved' : 'added';
}

/**
 * Give a new integration the setup of a documented service (insightweb_reader_presets()): its address, method, body and
 * results path go to its "Read automatically" setup, switched off until the owner has checked it. Where the key goes
 * is set only when the form left the placement empty. Nothing is called here.
 *
 * @param string $id        custom-<slug>.
 * @param string $preset_id Preset id, or ''.
 */
function insightweb_custom_apply_preset( string $id, string $preset_id ): void {
	$presets = insightweb_reader_presets();
	if ( '' === $preset_id || ! isset( $presets[ $preset_id ] ) ) {
		return;
	}
	$p    = $presets[ $preset_id ];
	$slug = substr( $id, 7 );
	$all  = insightweb_custom_all();
	if ( ! isset( $all[ $slug ] ) ) {
		return;
	}
	if ( 'query' === $p['placement'] && '' === (string) $all[ $slug ]['query_param'] && '' === (string) $all[ $slug ]['header'] ) {
		$all[ $slug ]['query_param'] = (string) $p['param'];
		update_option( INSIGHTWEB_CUSTOM_OPTION, $all, false );
	}
	$readers           = insightweb_readers();
	$readers[ $slug ]  = array(
		'url'    => (string) $p['url'],
		'method' => (string) $p['method'],
		'body'   => (string) $p['body'],
		'path'   => (string) $p['path'],
		'map'    => array_fill_keys( array_keys( insightweb_reader_fields() ), '' ),
		'vars'   => array(),
		'on'     => false,
	);
	update_option( INSIGHTWEB_READERS_OPTION, $readers, false );
}
