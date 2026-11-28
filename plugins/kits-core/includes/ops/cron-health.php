<?php
/**
 * Scheduled-task (WP-Cron) health (owner, 20 Oct 2026). WordPress's own cron is off (DISABLE_WP_CRON); wp-cron.php is
 * called from outside by more than one trigger, and the first to arrive does the work (WordPress locks the run):
 * - hostinger: the server cron in hPanel, every 5 minutes (/usr/bin/php .../public_html/wp-cron.php, PHP from the shell)
 * - github: the workers repository's "WordPress cron" workflow, every 15 minutes, often late (adds ?aw_tick=)
 * - uptimerobot / cron-job.org: an outside monitor calling https://example.com/wp-cron.php
 * Each call is recorded per trigger (last 48 hours). No run for 30 minutes is an ingestion-watchdog problem
 * (relevance.php), checked by any request that reaches PHP, so the alert does not depend on cron or GitHub.
 *
 * The options (aw_cron_runs, aw_dispatch_log) and the ?aw_tick= flag keep their names. There is no Dashboard box
 * (removed 28 Nov 2026, owner's order): the data stays for the ingestion alert and the Versions and limits row.
 *
 * @package kits-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KITS_CRON_STALE = 30 * MINUTE_IN_SECONDS;
const KITS_CRON_KEEP  = 2 * DAY_IN_SECONDS;

/** Which trigger called wp-cron.php. */
function kits_cron_trigger() {
	if ( 'cli' === PHP_SAPI ) {
		return 'hostinger';
	}
	if ( isset( $_GET['aw_tick'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return 'github';
	}
	$ua = strtolower( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( false !== strpos( $ua, 'uptimerobot' ) ) {
		return 'uptimerobot';
	}
	if ( false !== strpos( $ua, 'cron-job.org' ) ) {
		return 'cron-job.org';
	}
	return 'other';
}

/** Trigger => list of Unix times (last 48 hours). */
function kits_cron_runs() {
	return (array) get_option( 'kits_cron_runs', array() );
}

/** Unix time of the newest call from any trigger, or 0. */
function kits_cron_last() {
	$last = 0;
	foreach ( kits_cron_runs() as $times ) {
		$last = max( $last, (int) max( array_merge( array( 0 ), (array) $times ) ) );
	}
	return $last;
}

add_action(
	'init',
	function () {
		if ( ! wp_doing_cron() ) {
			return;
		}
		$now  = time();
		$runs = kits_cron_runs();
		$key  = kits_cron_trigger();
		foreach ( $runs as $k => $times ) {
			$runs[ $k ] = array_values( array_filter( (array) $times, fn( $t ) => $now - (int) $t < KITS_CRON_KEEP ) );
		}
		$runs[ $key ][] = $now;
		update_option( 'kits_cron_runs', $runs, true ); // autoloaded: every request's alert check reads it.
	},
	0
);

/**
 * Runs in a window and the longest gap between them (from the window's start to the first run, and from the last run
 * to now, included).
 *
 * @param int[] $times Unix times.
 * @param int   $since Window start.
 * @param int   $now   Now.
 * @return array{runs:int,gap:int}
 */
function kits_cron_stats( $times, $since, $now ) {
	$t = array_values( array_filter( array_map( 'intval', (array) $times ), fn( $x ) => $x >= $since ) );
	sort( $t );
	$gap  = 0;
	$prev = $since;
	foreach ( $t as $x ) {
		$gap  = max( $gap, $x - $prev );
		$prev = $x;
	}
	return array(
		'runs' => count( $t ),
		'gap'  => max( $gap, $now - $prev ),
	);
}

/**
 * "2 h 05 min" / "12 min".
 *
 * @param int|float $s Seconds.
 */
function kits_cron_span( $s ) {
	$m = (int) round( $s / 60 );
	return $m >= 60 ? sprintf( '%d h %02d min', intdiv( $m, 60 ), $m % 60 ) : $m . ' min';
}

/*
 * Starting scheduled workflows on time: GitHub's own schedule can run late, so a server cron may start a workflow
 * through GitHub's API instead:
 *   wp eval 'kits_dispatch_workflow("sourcing.yml", array("dry_run" => "false"));'
 * A run started this way begins at once; GitHub's schedule stays as the backup, and the workflow's concurrency group
 * keeps runs from overlapping. The repository comes from the filter kits_dispatch_repo. The token is a fine-grained
 * GitHub token for that repository only, with Actions read and write, kept in wp-config.php as KITS_GITHUB_DISPATCH_TOKEN
 * (never in a repository).
 */

/**
 * Start a workflow in the workers repository now.
 *
 * @param string $file   Workflow file, e.g. sourcing.yml.
 * @param array  $inputs workflow_dispatch inputs (strings).
 * @return true|WP_Error
 */
function kits_dispatch_workflow( $file, $inputs = array() ) {
	$token = defined( 'KITS_GITHUB_DISPATCH_TOKEN' ) ? (string) KITS_GITHUB_DISPATCH_TOKEN : ''; // wp-config.php; a site layer can map an earlier name onto it.
	$repo  = (string) apply_filters( 'kits_dispatch_repo', '' ); // owner/repository whose workflows are started. // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a hook of WordPress core, another plugin, or the shared Kits set
	$file  = sanitize_file_name( $file );
	if ( '' === $token ) {
		$res = new WP_Error( 'aw_dispatch_token', 'KITS_GITHUB_DISPATCH_TOKEN is not set in wp-config.php' );
	} elseif ( '' === $repo ) {
		$res = new WP_Error( 'aw_dispatch_repo', 'No workflow repository is set (filter kits_dispatch_repo).' );
	} else {
		$resp = wp_remote_post(
			'https://api.github.com/repos/' . $repo . '/actions/workflows/' . rawurlencode( $file ) . '/dispatches',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization'        => 'Bearer ' . $token,
					'Accept'               => 'application/vnd.github+json',
					'X-GitHub-Api-Version' => '2022-11-28',
					'User-Agent'           => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
					'Content-Type'         => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'ref'    => 'main',
						'inputs' => (object) array_map( 'strval', $inputs ),
					)
				),
			)
		);
		$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
		$res  = 204 === $code ? true : new WP_Error( 'aw_dispatch_failed', is_wp_error( $resp ) ? $resp->get_error_message() : 'GitHub answered HTTP ' . $code . ': ' . mb_substr( (string) wp_remote_retrieve_body( $resp ), 0, 200 ) );
	}
	$log          = (array) get_option( 'aw_dispatch_log', array() );
	$log[ $file ] = array(
		'at'  => time(),
		'ok'  => true === $res,
		'msg' => true === $res ? 'started' : $res->get_error_message(),
	);
	update_option( 'aw_dispatch_log', $log, false );
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		echo esc_html( $file . ': ' . $log[ $file ]['msg'] ) . "\n";
	}
	return $res;
}
