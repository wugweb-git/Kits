<?php
/**
 * The REST addresses the earlier InsightWeb screen (a script app) called, kept so any caller of them still gets an
 * answer. Each one hands over to the function the current screens use; nothing here has logic of its own.
 *
 * GET  insightweb/v1/dashboard            the Overview figures
 * POST insightweb/v1/dashboard/count      ask for the figures to be counted again
 * GET  insightweb/v1/dashboard/box?key=   one Overview box (key, title, html)
 * GET  insightweb/v1/settings             the numbers, GDELT on/off and the seeds
 * POST insightweb/v1/settings/numbers     save numbers (fields: const => number; reset)
 * POST insightweb/v1/settings/rising      save GDELT on/off and the seeds (gdelt, seeds, reset)
 * GET  insightweb/v1/services             the Connections rows
 * GET  insightweb/v1/keys                 where each key is set (never a value)
 * POST insightweb/v1/keys                 save keys (keys: name => value; clear: names)
 *
 * Every route needs a signed-in user with the screen's capability (administrators for settings and keys) and the
 * wp_rest nonce WordPress asks of cookie-signed requests.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The permission check of a route.
 *
 * @param string $cap Capability; '' for the screen's own.
 */
function insightweb_rest_can( string $cap = '' ): callable {
	return static function () use ( $cap ): bool {
		return current_user_can( '' !== $cap ? $cap : ( function_exists( 'insightweb_si_cap' ) ? insightweb_si_cap() : 'manage_options' ) );
	};
}

/** The settings the earlier screen read: numbers (const => value, label, default), GDELT and the seeds. */
function insightweb_rest_settings_payload(): array {
	$out = array();
	if ( current_user_can( 'manage_options' ) && function_exists( 'insightweb_si_setting_fields' ) ) {
		$saved = insightweb_si_settings_saved();
		foreach ( insightweb_si_setting_fields() as $const => $f ) {
			$out['numbers'][ $const ] = array(
				'label'   => (string) ( $f['label'] ?? $const ),
				'default' => $f['default'] ?? null,
				'value'   => $saved[ $const ] ?? ( $f['default'] ?? null ),
			);
		}
	}
	$out['rising'] = array(
		'gdelt' => function_exists( 'insightweb_si_gdelt_on' ) && insightweb_si_gdelt_on(),
		'seeds' => function_exists( 'insightweb_si_tool_seeds' ) ? implode( "\n", insightweb_si_tool_seeds() ) : '',
	);
	return $out;
}

/**
 * POST settings/numbers.
 *
 * @param WP_REST_Request $request Request.
 */
function insightweb_rest_save_numbers( WP_REST_Request $request ) {
	$fields = insightweb_si_setting_fields();
	$known  = array_intersect_key( (array) $request['fields'], $fields );
	foreach ( $known as $const => $v ) {
		if ( ! is_numeric( $v ) ) {
			/* translators: %s: field name. */
			return new WP_Error( 'rest_invalid_param', sprintf( __( '%s must be a whole number.', 'insightweb' ), (string) ( $fields[ $const ]['label'] ?? $const ) ), array( 'status' => 400 ) );
		}
	}
	$saved = insightweb_si_settings_save( $known, (bool) $request['reset'] );
	return rest_ensure_response(
		array(
			'saved'    => $saved,
			'settings' => insightweb_rest_settings_payload(),
		)
	);
}

/**
 * POST settings/rising.
 *
 * @param WP_REST_Request $request Request.
 */
function insightweb_rest_save_rising( WP_REST_Request $request ) {
	$saved = false;
	if ( $request['reset'] ) {
		$saved = insightweb_si_gdelt_save( false ); // GDELT back to off; the seeds are a hand-made list and stay.
	} else {
		if ( null !== $request['gdelt'] ) {
			$saved = insightweb_si_gdelt_save( (bool) $request['gdelt'] ) || $saved;
		}
		if ( null !== $request['seeds'] && function_exists( 'insightweb_si_tool_seeds_save' ) ) {
			$saved = insightweb_si_tool_seeds_save( sanitize_textarea_field( (string) $request['seeds'] ) ) || $saved;
		}
	}
	return rest_ensure_response(
		array(
			'saved'    => $saved,
			'settings' => insightweb_rest_settings_payload(),
		)
	);
}

/**
 * POST keys: the same rules as the Keys form (an empty value keeps what is saved; a key set in wp-config.php is never changed).
 *
 * @param WP_REST_Request $request Request.
 */
function insightweb_rest_save_keys( WP_REST_Request $request ) {
	$known = array_keys( insightweb_key_fields() );
	$in    = array();
	foreach ( (array) $request['keys'] as $name => $value ) {
		if ( in_array( (string) $name, $known, true ) && is_string( $value ) && 'config' !== insightweb_key_where( (string) $name ) ) {
			$in[ (string) $name ] = sanitize_text_field( $value );
		}
	}
	$in['__clear'] = array_values( array_intersect( array_map( 'strval', (array) $request['clear'] ), $known ) );
	update_option( INSIGHTWEB_KEYS_OPTION, $in, false );
	return rest_ensure_response( insightweb_keys_payload() );
}

/**
 * GET dashboard/box.
 *
 * @param WP_REST_Request $request Request.
 */
function insightweb_rest_box( WP_REST_Request $request ) {
	$key   = sanitize_key( (string) $request['key'] );
	$boxes = insightweb_overview_sections();
	$html  = isset( $boxes[ $key ] ) ? insightweb_overview_section_html( $key ) : '';
	if ( '' === $html ) {
		return new WP_Error( 'insightweb_no_box', __( 'No such box.', 'insightweb' ), array( 'status' => 404 ) );
	}
	return rest_ensure_response(
		array(
			'key'   => $key,
			'title' => (string) $boxes[ $key ][0],
			'html'  => $html,
		)
	);
}

add_action(
	'rest_api_init',
	function () {
		$ns = 'insightweb/v1';
		register_rest_route(
			$ns,
			'/dashboard',
			array(
				'methods'             => 'GET',
				'permission_callback' => insightweb_rest_can(),
				'callback'            => fn() => rest_ensure_response( insightweb_dashboard_payload() ),
			)
		);
		register_rest_route(
			$ns,
			'/dashboard/count',
			array(
				'methods'             => 'POST',
				'permission_callback' => insightweb_rest_can(),
				'callback'            => fn() => rest_ensure_response( array( 'waiting' => insightweb_dash_request() ) ),
			)
		);
		register_rest_route(
			$ns,
			'/dashboard/box',
			array(
				'methods'             => 'GET',
				'permission_callback' => insightweb_rest_can(),
				'callback'            => 'insightweb_rest_box',
				'args'                => array(
					'key' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/settings',
			array(
				'methods'             => 'GET',
				'permission_callback' => insightweb_rest_can(),
				'callback'            => fn() => rest_ensure_response( insightweb_rest_settings_payload() ),
			)
		);
		register_rest_route(
			$ns,
			'/settings/numbers',
			array(
				'methods'             => 'POST',
				'permission_callback' => insightweb_rest_can( 'manage_options' ),
				'callback'            => 'insightweb_rest_save_numbers',
				'args'                => array(
					'fields' => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => array( 'string', 'integer' ) ),
						'default'              => array(),
					),
					'reset'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/settings/rising',
			array(
				'methods'             => 'POST',
				'permission_callback' => insightweb_rest_can(),
				'callback'            => 'insightweb_rest_save_rising',
				'args'                => array(
					'gdelt' => array( 'type' => 'boolean' ),
					'seeds' => array( 'type' => 'string' ),
					'reset' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/services',
			array(
				'methods'             => 'GET',
				'permission_callback' => insightweb_rest_can(),
				'callback'            => fn() => rest_ensure_response( array( 'services' => function_exists( 'insightweb_conn_rows' ) ? insightweb_conn_rows() : array() ) ),
			)
		);
		register_rest_route(
			$ns,
			'/keys',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => insightweb_rest_can( 'manage_options' ),
					'callback'            => fn() => rest_ensure_response( insightweb_keys_payload() ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => insightweb_rest_can( 'manage_options' ),
					'callback'            => 'insightweb_rest_save_keys',
					'args'                => array(
						'keys'  => array(
							'type'                 => 'object',
							'additionalProperties' => array(
								'type'      => 'string',
								'maxLength' => 2048,
							),
							'default'              => array(),
						),
						'clear' => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'string' ),
							'default' => array(),
						),
					),
				),
			)
		);
	}
);
