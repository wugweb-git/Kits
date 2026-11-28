<?php
/**
 * Sourcing → Workers: the workflow registry (no functions, so the Deploy check can load it alone).
 *
 * @package aw-sourcing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * The workflows SourceWeb's Workers screens know about, file name => row: name, what, crons (UTC), interval_min (the longest gap
 * between two scheduled runs), timeout_min, runnow (inputs sent by Run now), late_after_h (hours without a report before the
 * workflow is late; null: never late). None by default: SourceWeb names no site's workflows. A site that runs GitHub workers
 * gives its rows through the filter sourceweb_workers_registry (a copy of its workers repository's docs/workers.json, which
 * that repository's test and tools/ci/workers_registry_check.php compare it with). Read once, when the plugin loads, so the
 * filter has to be added by a must-use plugin or the plugin itself.
 */
if ( ! defined( 'SOURCEWEB_WORKERS' ) ) {
	define( 'SOURCEWEB_WORKERS', function_exists( 'apply_filters' ) ? (array) apply_filters( 'sourceweb_workers_registry', array() ) : array() );
}
