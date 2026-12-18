<?php
/**
 * AdSense through Site Kit, read only: once a day at 07:40 site time, as the adsense module's own owner (Site Kit's
 * AdSense module, the GET:report datapoint). Nothing is sent to AdSense and nothing in AdSense changes. Three days each run,
 * because AdSense finishes its figures late; a day already stored is replaced.
 *
 * One report per day, by DATE, with four shared metrics: estimated earnings, impressions, page views CTR and page views RPM.
 * Stored in obs: src adsense, period day, one row per metric (page empty, metric earnings | impressions | ctr | rpm).
 *
 * A reply Site Kit does not map to these columns is an error for that day, never a zero (the reply shape is read from the
 * headers, so a missing column stops the run and says which one).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_ADSENSE_DAYS = 3;
const INSIGHTWEB_SI_ADSENSE_CRON = 'insightweb_adsense';
const INSIGHTWEB_SI_ADSENSE_METRICS = array( 'ESTIMATED_EARNINGS', 'IMPRESSIONS', 'PAGE_VIEWS_CTR', 'PAGE_VIEWS_RPM' ); // Shared metrics, Site Kit's AdSense module (AdSense.php).

/** The AdSense metric name → the obs metric name stored for it. */
function insightweb_si_adsense_columns(): array {
	return array(
		'ESTIMATED_EARNINGS' => 'earnings',
		'IMPRESSIONS'        => 'impressions',
		'PAGE_VIEWS_CTR'     => 'ctr',
		'PAGE_VIEWS_RPM'     => 'rpm',
	);
}

/**
 * Pure: the figures of one day from a Site Kit AdSense report. An array with headers and rows, or an object with getHeaders() and
 * getRows(). Returns array() for a day with no rows (no activity), an error when a column is missing.
 *
 * @param mixed $resp The reply.
 * @return array|WP_Error Metric name (AdSense) => float, or array() for no rows.
 */
function insightweb_si_adsense_parse( $resp ) {
	$headers = null;
	$rows    = null;
	if ( is_array( $resp ) ) {
		$headers = $resp['headers'] ?? null;
		$rows    = $resp['rows'] ?? null;
	} elseif ( is_object( $resp ) && method_exists( $resp, 'getHeaders' ) && method_exists( $resp, 'getRows' ) ) {
		$headers = $resp->getHeaders();
		$rows    = $resp->getRows();
	}
	if ( ! is_array( $headers ) || ! is_array( $rows ) ) {
		return new WP_Error( 'insightweb_adsense', __( 'AdSense answered, but the report had no headers or rows.', 'insightweb' ) );
	}
	$index = array();
	foreach ( array_values( $headers ) as $i => $h ) {
		$name = is_array( $h ) ? ( $h['name'] ?? '' ) : ( is_object( $h ) && method_exists( $h, 'getName' ) ? $h->getName() : '' );
		if ( '' !== (string) $name ) {
			$index[ (string) $name ] = $i;
		}
	}
	foreach ( INSIGHTWEB_SI_ADSENSE_METRICS as $metric ) {
		if ( ! isset( $index[ $metric ] ) ) {
			/* translators: %s: the AdSense column name that is missing. */
			return new WP_Error( 'insightweb_adsense', sprintf( __( 'AdSense answered, but the report has no %s column.', 'insightweb' ), $metric ) );
		}
	}
	if ( array() === $rows ) {
		return array();
	}
	$row   = array_values( $rows )[0];
	$cells = is_array( $row ) ? ( $row['cells'] ?? array() ) : ( is_object( $row ) && method_exists( $row, 'getCells' ) ? $row->getCells() : array() );
	$cells = array_values( (array) $cells );
	$out   = array();
	foreach ( INSIGHTWEB_SI_ADSENSE_METRICS as $metric ) {
		$cell = $cells[ $index[ $metric ] ] ?? null;
		$v    = is_array( $cell ) ? ( $cell['value'] ?? null ) : ( is_object( $cell ) && method_exists( $cell, 'getValue' ) ? $cell->getValue() : null );
		if ( null === $v || ! is_numeric( $v ) ) {
			/* translators: %s: the AdSense column name. */
			return new WP_Error( 'insightweb_adsense', sprintf( __( 'AdSense answered, but the %s value was not a number.', 'insightweb' ), $metric ) );
		}
		$out[ $metric ] = (float) $v;
	}
	return $out;
}

/**
 * The obs rows for one day's figures, in the shape insightweb_si_obs_replace_day() stores.
 *
 * @param array $figures From insightweb_si_adsense_parse().
 * @return array
 */
function insightweb_si_adsense_obs_rows( array $figures ): array {
	$out = array();
	foreach ( insightweb_si_adsense_columns() as $metric => $name ) {
		if ( isset( $figures[ $metric ] ) ) {
			$out[] = array( 0, '', md5( 'adsense:' . $name ), $name, $figures[ $metric ], '' );
		}
	}
	return $out;
}

/**
 * One day's report through Site Kit's AdSense module.
 *
 * @param object $module Site Kit's adsense module.
 * @param string $day    Date (Y-m-d).
 * @return array|WP_Error Figures (see insightweb_si_adsense_parse()).
 */
function insightweb_si_adsense_fetch_day( $module, string $day ) {
	try {
		$resp = $module->get_data(
			'report',
			array(
				'startDate'  => $day,
				'endDate'    => $day,
				'dimensions' => array( 'DATE' ),
				'metrics'    => array_values( INSIGHTWEB_SI_ADSENSE_METRICS ),
			)
		);
	} catch ( Throwable $e ) {
		return new WP_Error( 'insightweb_adsense', $e->getMessage() );
	}
	if ( is_wp_error( $resp ) ) {
		return $resp;
	}
	return insightweb_si_adsense_parse( $resp );
}

/**
 * The daily run. Under the run log: start, then a good run or a failure, as GA4 does.
 *
 * @param array $args Optional: days (array of Y-m-d), dry (bool, nothing stored).
 * @return array The report: days, rows, error.
 */
function insightweb_si_adsense_run( array $args = array() ): array {
	return insightweb_si_run_guard( 'adsense', 'insightweb_si_adsense_run_unguarded', $args );
}

/** The job itself, run under the guard by insightweb_si_adsense_run(). */
function insightweb_si_adsense_run_unguarded( array $args = array() ): array {
	if ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'adsense' ) && empty( $args['days'] ) ) {
		return array(
			'off'   => true,
			'error' => '',
		); // Disconnected: nothing is read or logged.
	}
	$dry  = ! empty( $args['dry'] );
	$days = $args['days'] ?? array_map( fn( $i ) => ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( "-{$i} days" )->format( 'Y-m-d' ), range( 1, INSIGHTWEB_SI_ADSENSE_DAYS ) );
	if ( ! $dry ) {
		insightweb_si_run_start( 'adsense' );
	}
	$rep = array(
		'days'  => array(),
		'rows'  => 0,
		'error' => '',
	);
	$got = insightweb_si_with_module(
		'adsense',
		function ( $module ) use ( $days, $dry, &$rep ) {
			foreach ( $days as $day ) {
				$figures = insightweb_si_adsense_fetch_day( $module, $day );
				if ( is_wp_error( $figures ) ) {
					/* translators: 1: date, 2: error message. */
					$rep['error'] = sprintf( __( 'AdSense could not be read for %1$s: %2$s', 'insightweb' ), $day, $figures->get_error_message() );
					break;
				}
				$rows = insightweb_si_adsense_obs_rows( $figures );
				if ( array() === $figures ) {
					$rep['days'][ $day ] = 0; // No activity that day: nothing stored, and the earlier figures for it stay.
					continue;
				}
				$n = $dry ? count( $rows ) : insightweb_si_obs_replace_day( 'adsense', $day, $rows );
				if ( is_wp_error( $n ) ) {
					$rep['error'] = $n->get_error_message();
					break;
				}
				$rep['days'][ $day ] = count( $rows );
				$rep['rows']        += $n;
			}
			return $rep;
		}
	);
	if ( is_wp_error( $got ) ) {
		$rep['error'] = $got->get_error_message();
	}
	if ( $dry ) {
		return $rep;
	}
	if ( '' !== $rep['error'] ) {
		insightweb_si_run_fail( 'adsense', $rep['error'] );
	} else {
		insightweb_si_run_ok( 'adsense', array( 'days' => $rep['days'], 'rows' => $rep['rows'] ) );
	}
	return $rep;
}

add_action( INSIGHTWEB_SI_ADSENSE_CRON, fn() => get_option( 'insightweb_off' ) ? null : insightweb_si_adsense_run() );
