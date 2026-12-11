<?php
/**
 * What each kind of integration provides, and how its rows reach the plugin's tables.
 *
 * An integration the owner adds (custom-integrations.php) has a kind. The registry below maps a kind to what
 * it provides (keywords, positions, ...) and to a driver: a function that reads the service and returns rows. A driver
 * is shipped only where the service's API is documented. OpenSEO and OpenRush have no documentation supplied, so those
 * kinds are stored and tested only: nothing is read from them, and the row offers "Import a file instead".
 *
 * A driver is fn( array $data ): array|WP_Error, where $data is what insightweb_custom_integration_data returns
 * (id, label, type, value, test_url, header, module), and the result is a list of rows:
 *   keyword (string, required), position (number), page (site path), date (Y-m-d), clicks, impressions.
 * insightweb_integration_ingest() writes them through insightweb_si_kw_ids() and insightweb_si_obs_put(), the same
 * functions the importers use. A site or another plugin adds a kind, or a driver for one, with the filter
 * insightweb_integration_kinds.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The kinds: id => [ label, provides (what it is meant to give), driver (callable or null), src (obs source), note ].
 * Pure apart from the filter.
 *
 * @return array<string, array>
 */
function insightweb_integration_kinds(): array {
	$list = array(
		'generic'  => array(
			'label'    => __( 'Generic key', 'insightweb' ),
			'provides' => array(),
			'driver'   => null,
			'src'      => '',
			'note'     => __( 'Stored here. Check calls the service once with the key.', 'insightweb' ),
		),
		'openseo'  => array(
			'label'    => __( 'OpenSEO', 'insightweb' ),
			'provides' => array( 'keywords', 'positions' ),
			'driver'   => null, // no API documentation supplied yet
			'src'      => defined( 'INSIGHTWEB_SI_OPENSEO_POS' ) ? INSIGHTWEB_SI_OPENSEO_POS : 'openseo_serp',
			'note'     => __( 'Stored here. Nothing is read from OpenSEO automatically yet; import its export instead.', 'insightweb' ),
		),
		'openrush' => array(
			'label'    => __( 'OpenRush', 'insightweb' ),
			'provides' => array( 'keywords', 'positions' ),
			'driver'   => null, // no API documentation supplied yet
			'src'      => 'ext_openrush',
			'test_url' => 'https://api.openrush.com/v1/me/credits', // free; Authorization: Bearer or_… (docs: openrush.com/docs/fundamentals/authentication)
			'note'     => __( 'Stored here. Nothing is read from OpenRush automatically yet; import its export instead.', 'insightweb' ),
		),
		'serp'     => array(
			'label'    => __( 'SERP or ranking API', 'insightweb' ),
			'provides' => array( 'positions' ),
			'driver'   => null, // a driver is added per service once its API is documented
			'src'      => 'ext_serp',
			'note'     => __( 'Stored here. Nothing is read from it automatically yet; import its export instead.', 'insightweb' ),
		),
	);
	$out  = array();
	foreach ( (array) apply_filters( 'insightweb_integration_kinds', $list ) as $id => $k ) {
		$id = sanitize_key( (string) $id );
		if ( '' !== $id && is_array( $k ) && '' !== (string) ( $k['label'] ?? '' ) ) {
			$out[ $id ] = array_merge(
				array(
					'provides' => array(),
					'driver'   => null,
					'src'      => '',
					'note'     => '',
				),
				$k
			);
		}
	}
	return $out;
}

/** The kind of an integration, falling back to generic when it is unknown. Pure apart from the registry. */
function insightweb_integration_kind( string $kind ): string {
	return isset( insightweb_integration_kinds()[ $kind ] ) ? $kind : 'generic';
}

/** The words for a kind's state on its row: what it provides and whether anything is read automatically. */
function insightweb_integration_state_line( string $kind ): string {
	$k = insightweb_integration_kinds()[ insightweb_integration_kind( $kind ) ];
	return (string) $k['note'];
}

/**
 * The one check for a stored position, used by driver rows and the OpenSEO import: a number above 0 or a short text
 * such as ">100", and a day that reads as a date. A number at or below 0, an empty cell or an unreadable day is refused.
 *
 * @param mixed  $pos Position cell or value.
 * @param string $day Day as given (any date text strtotime() reads).
 * @return array{value: ?float, txt: string, d: string}|null Null when refused; value is null for a text position.
 */
function insightweb_position_check( $pos, string $day ): ?array {
	$txt = is_scalar( $pos ) ? trim( (string) $pos ) : '';
	$ts  = '' !== trim( $day ) ? strtotime( trim( $day ) ) : false;
	if ( '' === $txt || ! $ts || ( is_numeric( $txt ) && (float) $txt <= 0 ) ) {
		return null;
	}
	return array(
		'value' => is_numeric( $txt ) ? (float) $txt : null,
		'txt'   => mb_substr( $txt, 0, 16 ),
		'd'     => gmdate( 'Y-m-d', $ts ),
	);
}

/**
 * Write driver rows into the tables. Positions go to the kind's source as month rows, as the OpenSEO import does, and only
 * for keywords we already have; when the kind provides keywords and $create is true, unknown keywords are added first.
 *
 * @param array         $rows   Driver rows.
 * @param string        $src    Observation source (at most 24 characters).
 * @param bool          $create Add keywords that do not exist yet.
 * @param callable|null $ids    fn( string[] $labels ): array<norm => id>. Default insightweb_si_kw_ids with the tracked role.
 * @param callable|null $put    fn( int $kw, string $page, string $src, string $metric, string $period, string $d, array $m ): bool. Default insightweb_si_obs_put.
 * @return array{rows: int, skipped: int}
 */
function insightweb_integration_ingest( array $rows, string $src, bool $create = false, ?callable $ids = null, ?callable $put = null ): array {
	$out = array( 'rows' => 0, 'skipped' => 0 );
	$ids = $ids ?? static fn( array $labels ) => insightweb_si_kw_ids( $labels, defined( 'INSIGHTWEB_SI_ROLE_TRACKED' ) ? INSIGHTWEB_SI_ROLE_TRACKED : 0 );
	$put = $put ?? 'insightweb_si_obs_put';
	$map   = array();
	$today = gmdate( 'Y-m-d' );
	// Each row is checked first; a row that will be skipped (no usable position) creates no keyword (observations, A12).
	$checks = array();
	foreach ( $rows as $i => $r ) {
		$checks[ $i ] = is_array( $r ) ? insightweb_position_check( $r['position'] ?? '', ! empty( $r['date'] ) ? (string) $r['date'] : $today ) : null;
	}
	if ( $create ) {
		$labels = array();
		foreach ( $rows as $i => $r ) {
			if ( ! is_array( $r ) || null === $checks[ $i ] || null === $checks[ $i ]['value'] ) {
				continue;
			}
			$label = trim( (string) ( $r['keyword'] ?? '' ) );
			if ( '' !== $label ) {
				$labels[] = $label;
			}
		}
		$map = (array) $ids( array_values( array_unique( $labels ) ) );
	} elseif ( function_exists( 'insightweb_si_kw_map' ) ) {
		$map = (array) insightweb_si_kw_map();
	}
	foreach ( $rows as $i => $r ) {
		$label = is_array( $r ) ? trim( (string) ( $r['keyword'] ?? '' ) ) : '';
		$norm  = function_exists( 'insightweb_si_norm' ) ? insightweb_si_norm( $label ) : strtolower( $label );
		$id    = (int) ( $map[ $norm ] ?? 0 );
		$chk   = $checks[ $i ];
		if ( ! $id || null === $chk || null === $chk['value'] ) { // a driver row needs a number
			++$out['skipped'];
			continue;
		}
		$day = $chk['d'];
		$ok  = (bool) $put( $id, (string) ( $r['page'] ?? '' ), $src, 'position', 'month', $day, array( 'value' => $chk['value'], 'txt' => $chk['txt'] ) );
		if ( isset( $r['clicks'] ) && is_numeric( $r['clicks'] ) ) {
			$ok = (bool) $put( $id, (string) ( $r['page'] ?? '' ), $src, 'clicks', 'month', $day, array( 'value' => (float) $r['clicks'] ) ) && $ok;
		}
		$ok ? ++$out['rows'] : ++$out['skipped'];
	}
	return $out;
}

/**
 * Read one integration through its kind's driver and store what it returns. With no driver (the kind is stored and tested
 * only) it says so and writes nothing.
 *
 * @param string $conn_id custom-<slug>.
 * @param array  $data    What insightweb_custom_integration_data returned (for tests; empty = ask the filter).
 * @return array{rows: int, skipped: int}|WP_Error
 */
function insightweb_integration_run( string $conn_id, array $data = array() ) {
	$data = $data ? $data : (array) apply_filters( 'insightweb_custom_integration_data', array(), $conn_id );
	if ( ! $data ) {
		return new WP_Error( 'insightweb_driver', __( 'The integration is off or unknown.', 'insightweb' ) );
	}
	$kind = insightweb_integration_kinds()[ insightweb_integration_kind( (string) ( $data['kind'] ?? 'generic' ) ) ];
	if ( ! is_callable( $kind['driver'] ) ) {
		return new WP_Error( 'insightweb_driver', __( 'Nothing is read from this integration automatically yet. Import a file instead.', 'insightweb' ) );
	}
	$rows = call_user_func( $kind['driver'], $data );
	if ( is_wp_error( $rows ) ) {
		return $rows;
	}
	return insightweb_integration_ingest( (array) $rows, (string) $kind['src'], in_array( 'keywords', (array) $kind['provides'], true ) );
}

/**
 * Where "Import a file instead" goes: the Import screen's anchor with the integration preselected. The screen is built in
 * search-insights/imports.php; a site or that file can point it elsewhere with the filter insightweb_import_url.
 *
 * @param string $id Integration id (gsc, ga4, custom-open-rush ...).
 */
function insightweb_import_url( string $id ): string {
	$url = insightweb_si_url( 'settings' ) . '&section=import&kind=' . rawurlencode( $id ) . '#iw-import';
	return (string) apply_filters( 'insightweb_import_url', $url, $id );
}
