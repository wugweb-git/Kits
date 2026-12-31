<?php
/**
 * WP-CLI, one root: wp insightweb status | dry-run | run | fetch <source> [--dry] | integrations [--format=table|json]
 * | export [--source=ads|keywords|connections] [--format=json|csv] [--days=28] | links add | rising [top] | crawl [--dry-run]
 * | rollup | rec-run | keyphrase-guard | delete-data --yes. The older `wp insightweb-rising` and `wp insightweb-crawl` still work (aliases).
 *
 * `dry-run` writes nothing: it reads the seed, Rank Math, Sourcing and one day of Search Console (through Site Kit, as
 * the module's owner) and reports what phase 1 would store.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'insightweb',
		new class() {

			/**
			 * Run log per source and table sizes.
			 */
			public function status() {
				global $wpdb;
				foreach ( insightweb_si_sources() as $src => $s ) {
					$r = insightweb_si_runs()[ $src ] ?? array();
					WP_CLI::log( sprintf( '%-40s ok %s%s', $s['label'], ! empty( $r['ok'] ) ? wp_date( 'Y-m-d H:i', (int) $r['ok'] ) : 'never', ! empty( $r['error'] ) ? ' | error: ' . $r['error']['message'] : '' ) );
				}
				if ( insightweb_si_ready() ) {
					foreach ( array( 'keywords', 'kw_pages', 'obs', 'rising', 'links' ) as $t ) {
						WP_CLI::log( sprintf( '%-10s %s rows', $t, number_format( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', insightweb_si_table( $t ) ) ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					}
				} else {
					WP_CLI::log( 'Tables not created yet.' );
				}
			}

			/**
			 * Read-only rehearsal: what phase 1 would store today. Writes nothing.
			 *
			 * [--day=<Y-m-d>]
			 * : Search Console day to read. Default: 3 days ago (final figures).
			 *
			 * @subcommand dry-run
			 *
			 * @param array $args  Positional arguments.
			 * @param array $assoc Named arguments.
			 */
			public function dry_run( $args, $assoc ) {
				$day = (string) ( $assoc['day'] ?? ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-3 days' )->format( 'Y-m-d' ) );
				$rep = insightweb_si_dry_report( $day );
				if ( ! empty( $rep['error'] ) ) {
					WP_CLI::warning( 'Search Console: ' . $rep['error'] );
				}
				unset( $rep['error'] );
				foreach ( $rep as $section => $data ) {
					WP_CLI::log( '== ' . $section );
					WP_CLI::log( (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				}
				WP_CLI::success( 'Dry run done. Nothing was written.' );
			}

			/**
			 * The daily run now: tables, seed (once), Search Console, roles, priorities.
			 */
			public function run() {
				$out = insightweb_si_daily( true );
				WP_CLI::log( wp_json_encode( array_diff_key( $out, array( 'gsc' => 1 ) ) ) );
				WP_CLI::log( 'gsc: ' . wp_json_encode( array_intersect_key( (array) $out['gsc'], array_flip( array( 'rows', 'truncated', 'split', 'error' ) ) ) ) . ' days ' . implode( ', ', array_keys( (array) ( $out['gsc']['days'] ?? array() ) ) ) );
				$this->status();
			}

			/**
			 * One source now: ga4 (last 3 days, or --day), psi (one key page, mobile and desktop, with --dry; the
			 * full weekly queue without it), clarity (2 of its 10 daily calls), bing (Bing Webmaster links and figures),
			 * gsc-types (Discover and Google News, the last 3 days), inspect (today's URL Inspection queue; --dry lists
			 * the next 20 pages), bing-crawl (crawl figures), bing-kw (search volumes) or alerts (Google Alerts feeds).
			 *
			 * <source>
			 * : ga4, psi, clarity, bing, gsc-types, gsc-branded, inspect, bing-crawl, bing-kw, alerts, trends, ads, meta-organic, amplitude or seranking.
			 *
			 * [--day=<Y-m-d>]
			 * : GA4 only: one day.
			 *
			 * [--dry]
			 * : Fetch and report; write nothing.
			 *
			 * @param array $args  Positional arguments.
			 * @param array $assoc Named arguments.
			 */
			public function fetch( $args, $assoc ) {
				$dry = ! empty( $assoc['dry'] );
				$src = (string) ( $args[0] ?? '' );
				if ( 'ga4' === $src ) {
					$out = insightweb_si_ga4_run(
						array_filter(
							array(
								'dry'  => $dry,
								'days' => isset( $assoc['day'] ) ? array( (string) $assoc['day'] ) : null,
							)
						)
					);
				} elseif ( 'psi' === $src ) {
					$path = insightweb_si_psi_pages()[0] ?? '/';
					if ( $dry ) {
						if ( ! insightweb_si_psi_may_run() ) {
							WP_CLI::error( 'PageSpeed is off, its connection is switched off, or the site is not ready: nothing was called.' );
						}
						$out = array(
							'pages'            => insightweb_si_psi_pages(),
							$path . ' mobile'  => insightweb_si_psi_call( $path, 'mobile' ),
							$path . ' desktop' => insightweb_si_psi_call( $path, 'desktop' ),
						);
					} else {
						insightweb_si_psi_start(); // The first calls now; WP-cron runs the rest every five minutes.
						$out = get_option( INSIGHTWEB_SI_PSI_QUEUE );
					}
				} elseif ( 'clarity' === $src ) {
					$out = insightweb_si_clarity_run( array( 'dry' => $dry ) );
				} elseif ( 'bing' === $src ) {
					if ( ! insightweb_si_bing_on() ) {
						WP_CLI::error( 'Bing Webmaster is not set up: add its API key under InsightWeb → Settings → Connections.' );
					}
					$out = insightweb_si_bing_run( array( 'dry' => $dry ) );
				} elseif ( 'gsc-types' === $src ) {
					$out = insightweb_si_gsc_types_run( $dry );
				} elseif ( 'gsc-branded' === $src ) {
					$start   = gmdate( 'Y-m-d', time() - ( 28 * DAY_IN_SECONDS ) );
					$end     = gmdate( 'Y-m-d', time() - ( 3 * DAY_IN_SECONDS ) );
					$sa_on   = function_exists( 'insightweb_gsa_active' ) && insightweb_gsa_active( 'search-console' ) && class_exists( 'InsightWeb_Google_SA' );
					$sk_set  = get_option( 'googlesitekit_search-console_settings', array() );
					$sk_on   = class_exists( '\Google\Site_Kit\Core\Modules\Modules' ) && is_array( $sk_set ) && ! empty( $sk_set['ownerID'] ) && ! empty( $sk_set['propertyID'] );
					$via     = $sa_on ? 'service-account' : ( $sk_on ? 'site-kit' : 'none' );
					if ( $dry ) {
						$out = array(
							'dry_run'       => true,
							'start'         => $start,
							'end'           => $end,
							'sa_ready'      => $sa_on,
							'sitekit_ready' => $sk_on,
							'property'      => is_array( $sk_set ) ? (string) ( $sk_set['propertyID'] ?? '' ) : '',
							'via'           => $via,
							'dimension'     => 'brandedClassification',
						);
					} elseif ( ! function_exists( 'insightweb_si_with_module' ) || ! function_exists( 'insightweb_si_gsc_sa_branded_query' ) ) {
						$out = array( 'error' => 'Search Console branded query helper is not available.' );
					} else {
						$res = insightweb_si_with_module(
							'search-console',
							fn( $client ) => insightweb_si_gsc_sa_branded_query( $client, $start, $end )
						);
						if ( ! is_wp_error( $res ) && function_exists( 'insightweb_si_gsc_store_branded' ) ) {
							insightweb_si_gsc_store_branded( $res, $start, $end );
						}
						$out = is_wp_error( $res ) ? array( 'error' => $res->get_error_message() ) : array( 'start' => $start, 'end' => $end, 'via' => $via, 'rows' => $res );
					}
				} elseif ( 'inspect' === $src ) {
					if ( $dry ) {
						$out = array( 'next' => insightweb_si_inspect_todo( 20 ) );
					} else {
						insightweb_si_inspect_start(); // The first pages now; WP-cron runs the rest every five minutes.
						$until = isset( $assoc['until'] ) ? max( 0, (int) $assoc['until'] ) : 0; // --until=<n>: keep going until n pages are done (indexing project, phase 1).
						for ( $i = 0; $until > 0 && $i < 100000; $i++ ) {
							$q = get_option( INSIGHTWEB_SI_INSPECT_QUEUE );
							if ( ! is_array( $q ) || (int) ( $q['done'] ?? 0 ) >= $until || empty( $q['todo'] ) || '' !== ( $q['refused'] ?? '' ) ) {
								break;
							}
							$before = (int) ( $q['done'] ?? 0 );
							insightweb_si_inspect_step();
							$after = get_option( INSIGHTWEB_SI_INSPECT_QUEUE );
							if ( ! is_array( $after ) || (int) ( $after['done'] ?? 0 ) <= $before ) {
								break; // No progress: stop rather than loop.
							}
						}
						$out = get_option( INSIGHTWEB_SI_INSPECT_QUEUE );
						unset( $out['todo'] );
					}
				} elseif ( 'bing-crawl' === $src ) {
					$out = insightweb_si_bing_crawl_run( $dry );
				} elseif ( 'bing-kw' === $src ) {
					$out = insightweb_si_bing_kw_run( $dry );
				} elseif ( 'alerts' === $src ) {
					$out = insightweb_si_alerts_run( $dry );
				} elseif ( 'trends' === $src ) {
					if ( $dry ) {
						$out = array(
							'dry_run'   => true,
							'rss_on'    => function_exists( 'insightweb_si_trends_rss_on' ) && insightweb_si_trends_rss_on(),
							'serpapi'   => function_exists( 'insightweb_si_serpapi_on' ) && insightweb_si_serpapi_on(),
							'brightdata' => function_exists( 'insightweb_si_brightdata_on' ) && insightweb_si_brightdata_on(),
						);
					} else {
						$out = function_exists( 'insightweb_si_trends_refresh_now' ) ? insightweb_si_trends_refresh_now() : insightweb_si_trends_cron();
					}
				} elseif ( 'ads' === $src ) {
					$out = function_exists( 'insightweb_ads_daily_run' ) ? insightweb_ads_daily_run( $dry ) : array( 'error' => 'Ads ingest module not loaded.' );
				} elseif ( 'meta-organic' === $src ) {
					$out = function_exists( 'insightweb_meta_organic_fetch' ) ? insightweb_meta_organic_fetch( $dry ) : array( 'error' => 'Meta organic module not loaded.' );
				} elseif ( 'amplitude' === $src ) {
					$out = function_exists( 'insightweb_amplitude_run' ) ? insightweb_amplitude_run( $dry ) : array( 'error' => 'Amplitude reader not loaded.' );
				} elseif ( 'seranking' === $src ) {
					$out = function_exists( 'insightweb_seranking_run' ) ? insightweb_seranking_run( $dry ) : array( 'error' => 'SE Ranking reader not loaded.' );
				} else {
					WP_CLI::error( 'Source must be ga4, psi, clarity, bing, gsc-types, gsc-branded, inspect, bing-crawl, bing-kw, alerts, trends, ads, meta-organic, amplitude or seranking.' );
				}
				foreach ( (array) $out as $k => $v ) {
					if ( is_wp_error( $v ) ) {
						$out[ $k ] = 'error: ' . $v->get_error_message();
					}
				}
				WP_CLI::log( (string) wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				if ( $dry ) {
					WP_CLI::success( 'Dry run done. Nothing was written.' );
				}
			}

			/**
			 * List built-in connections/integrations, their configured state, and last check result.
			 *
			 * [--format=<format>]
			 * : Output format: table (default) or json.
			 */
			public function integrations( $args, $assoc ) {
				$format = (string) ( $assoc['format'] ?? 'table' );
				$conns  = function_exists( 'insightweb_connections' ) ? insightweb_connections() : array();
				$checks = defined( 'INSIGHTWEB_CHECKS_OPTION' ) ? (array) get_option( INSIGHTWEB_CHECKS_OPTION, array() ) : array();
				$rows   = array();
				foreach ( $conns as $id => $meta ) {
					$chk    = $checks[ $id ] ?? $checks[ 'custom-' . $id ] ?? null;
					$status = is_array( $chk ) && isset( $chk['ok'] ) ? ( ! empty( $chk['ok'] ) ? 'ok' : 'error' ) : 'unchecked';
					$rows[] = array(
						'id'       => (string) $id,
						'label'    => (string) ( $meta['label'] ?? $id ),
						'provider' => (string) ( $meta['provider'] ?? 'key' ),
						'status'   => $status,
						'checked'  => is_array( $chk ) && ! empty( $chk['at'] ) ? wp_date( 'Y-m-d H:i', (int) $chk['at'] ) : 'never',
					);
				}
				if ( 'json' === $format ) {
					WP_CLI::log( (string) wp_json_encode( $rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
					return;
				}
				foreach ( $rows as $r ) {
					WP_CLI::log( sprintf( '%-18s %-10s %-10s %s', $r['id'], $r['provider'], $r['status'], $r['checked'] ) );
				}
			}

			/**
			 * Export stored InsightWeb data as JSON or CSV.
			 *
			 * [--source=<source>]
			 * : ads (default), keywords or connections.
			 *
			 * [--format=<format>]
			 * : json (default) or csv.
			 *
			 * [--days=<days>]
			 * : Window in days for ads summary (default 28).
			 */
			public function export( $args, $assoc ) {
				$source = sanitize_key( (string) ( $assoc['source'] ?? 'ads' ) );
				$format = 'csv' === strtolower( (string) ( $assoc['format'] ?? 'json' ) ) ? 'csv' : 'json';
				$days   = max( 1, (int) ( $assoc['days'] ?? 28 ) );
				if ( 'ads' === $source && function_exists( 'insightweb_ads_summary' ) ) {
					$raw  = insightweb_ads_summary( $days );
					$cols = array( 'channel' => 'Channel', 'spend' => 'Spend', 'impressions' => 'Impressions', 'clicks' => 'Clicks', 'conversions' => 'Conversions', 'value' => 'Value' );
					$rows = array();
					foreach ( $raw as $ch => $m ) {
						$rows[] = array_merge( array( 'channel' => $ch ), $m );
					}
				} elseif ( 'keywords' === $source && insightweb_si_ready() ) {
					global $wpdb;
					$cols = array( 'label' => 'Keyword', 'priority' => 'Priority', 'status' => 'Status', 'clicks28' => 'Clicks (28d)', 'impr28' => 'Impressions (28d)', 'live_pos' => 'Position' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT label, priority, status, clicks28, impr28, live_pos FROM %i ORDER BY clicks28 DESC, impr28 DESC LIMIT 500', insightweb_si_table( 'keywords' ) ), ARRAY_A );
				} elseif ( 'connections' === $source ) {
					$cols = array( 'id' => 'ID', 'label' => 'Label', 'provider' => 'Provider' );
					$rows = array();
					foreach ( ( function_exists( 'insightweb_connections' ) ? insightweb_connections() : array() ) as $id => $meta ) {
						$rows[] = array( 'id' => (string) $id, 'label' => (string) ( $meta['label'] ?? $id ), 'provider' => (string) ( $meta['provider'] ?? 'key' ) );
					}
				} else {
					WP_CLI::error( 'Source must be ads, keywords or connections.' );
				}
				$cell = fn( $r, $k ) => (string) ( $r[ $k ] ?? '' );
				WP_CLI::log( 'csv' === $format ? insightweb_table_csv( $cols, $rows, $cell ) : insightweb_table_json( $cols, $rows, $cell ) );
			}

			/**
			 * Links tab rows: `add` adds one link, e.g. from the monthly Search Console Links read.
			 *
			 * <what>
			 * : add.
			 *
			 * [--from=<url>]
			 * : add: the linking page.
			 *
			 * [--domain=<domain>]
			 * : add: the linking site, when there is no page address (else taken from --from).
			 *
			 * [--to=<url>]
			 * : add: our page it links to (a full URL or a site path).
			 *
			 * [--anchor=<text>]
			 * : add: the anchor text.
			 *
			 * [--source=<text>]
			 * : add: where the link was found. Default: "Search Console Links" (the read date is --seen).
			 *
			 * [--type=<type>]
			 * : add: press, organisation, social, directory, copy or spam (spam is hidden). Default: spam for link-selling
			 * anchors, else unsorted.
			 *
			 * [--seen=<Y-m-d>]
			 * : add: the date seen. Default: today.
			 *
			 * [--links=<n>]
			 * : add: how many links. Default: 1.
			 *
			 * [--note=<text>]
			 * : add: a note.
			 *
			 * ## EXAMPLES
			 *
			 *     wp insightweb links add --from=https://example.org/post/ --to=/about/ --anchor="Example site" --type=press
			 *
			 * @param array $args  Positional arguments.
			 * @param array $assoc Named arguments.
			 */
			public function links( $args, $assoc ) {
				insightweb_si_install();
				$what = (string) ( $args[0] ?? '' );
				if ( 'add' !== $what ) {
					WP_CLI::error( 'Say add.' );
				}
				$to = (string) ( $assoc['to'] ?? '' );
				if ( '' !== $to && 0 === strpos( $to, '/' ) ) {
					$to = home_url( $to );
				}
				if ( '' === $to || ( empty( $assoc['from'] ) && empty( $assoc['domain'] ) ) ) {
					WP_CLI::error( 'Give --to and --from (or --domain).' );
				}
				$type = (string) ( $assoc['type'] ?? '' );
				if ( '' !== $type && ! isset( insightweb_si_link_types()[ $type ] ) ) {
					WP_CLI::error( 'Type must be one of: ' . implode( ', ', array_keys( insightweb_si_link_types() ) ) . '.' );
				}
				$anchor = (string) ( $assoc['anchor'] ?? '' );
				$seen   = (string) ( $assoc['seen'] ?? wp_date( 'Y-m-d' ) );
				if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $seen ) ) {
					WP_CLI::error( '--seen must be Y-m-d.' );
				}
				$n = insightweb_si_link_put(
					array(
						'from_url'   => (string) ( $assoc['from'] ?? '' ),
						'domain'     => (string) ( $assoc['domain'] ?? '' ),
						'linked_url' => $to,
						'anchor'     => $anchor,
						'links'      => (int) ( $assoc['links'] ?? 1 ),
						'first_seen' => $seen,
						'last_seen'  => $seen,
						'source'     => (string) ( $assoc['source'] ?? 'Search Console Links' ), // The read date is --seen (last_seen).
						'type'       => '' !== $type ? $type : insightweb_si_link_auto_type( $anchor ),
						'note'       => (string) ( $assoc['note'] ?? '' ),
					)
				);
				if ( $n < 0 ) {
					WP_CLI::error( 'Not saved (check --from, --domain and --to).' );
				}
				WP_CLI::success( 1 === $n ? 'Link added.' : 'Link was there already: dates updated.' );
			}

			/**
			 * Trending terms of the last 7 days, fastest growing first.
			 *
			 * [--limit=<n>]
			 * : Terms. Default: 10.
			 *
			 * @param array $args  Positional arguments.
			 * @param array $assoc Named arguments.
			 */
			public function rising( $args, $assoc ) {
				WP_CLI\Utils\format_items( 'table', insightweb_si_rising_top( (int) ( $assoc['limit'] ?? 10 ) ), array( 'term', 'sources', 'growth', 'first_seen', 'kw_label', 'page', 'action', 'status' ) );
			}

			/**
			 * Crawler access from this server: every agent on every sample page.
			 *
			 * [--dry-run]
			 * : Check and print only; store nothing, send no email.
			 *
			 * @param array $args  Positional arguments.
			 * @param array $assoc Named arguments.
			 */
			public function crawl( $args, $assoc ) {
				$run = insightweb_si_crawl_run( isset( $assoc['dry-run'] ) );
				WP_CLI\Utils\format_items( 'table', $run['checks'], array( 'agent', 'kind', 'code', 'ms', 'result' ) );
				$problems = insightweb_si_crawl_problems( $run );
				WP_CLI::log( $problems ? 'Problems: ' . implode( '; ', $problems ) : 'Every agent got every page.' );
			}

			/**
			 * The monthly snapshot to standard output: the CSV, or the rebuilt keyword map.
			 *
			 * <what>
			 * : csv or map.
			 *
			 * ## EXAMPLES
			 *
			 *     wp insightweb snapshot csv > docs/seo/search-insights-2026-11.csv
			 *     wp insightweb snapshot map > docs/seo/keyword-map.md
			 *
			 * @param array $args Positional arguments.
			 */
			public function snapshot( $args ) {
				$what = (string) ( $args[0] ?? '' );
				if ( ! in_array( $what, array( 'csv', 'map' ), true ) ) {
					WP_CLI::error( 'Say csv or map.' );
				}
				echo 'csv' === $what ? insightweb_si_snapshot_csv() : insightweb_si_keyword_map_md(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- command-line output.
			}

			/**
			 * The 90-day rollup now.
			 *
			 * [--dry]
			 * : Count only.
			 *
			 * @param array $args  Positional arguments.
			 * @param array $assoc Named arguments.
			 */
			public function rollup( $args, $assoc ) {
				WP_CLI::log( wp_json_encode( insightweb_si_rollup( ! empty( $assoc['dry'] ) ) ) );
			}

			/**
			 * Repair the PageSpeed monthly rows that the old rollup summed (owner decision (c)): each is set to the last daily
			 * value of its month, or deleted when no daily rows are left. Rows fetched after the cut-off are never touched.
			 * With --dry-run, prints the counts per metric and changes nothing.
			 *
			 * [--dry-run]
			 * : Count only.
			 *
			 * [--undo]
			 * : Write the last repair run's copies back into the monthly rows (byte for byte). Safe to run more than once.
			 *
			 * @subcommand psi-repair
			 *
			 * @param array $args  Positional arguments.
			 * @param array $assoc Named arguments.
			 */
			public function psi_repair( $args, $assoc ) {
				$wait = insightweb_si_psi_repair_guard();
				if ( null !== $wait ) {
					WP_CLI::error( $wait );
				}
				if ( ! empty( $assoc['undo'] ) ) {
					$run = (string) get_option( INSIGHTWEB_SI_PSI_REPAIR_RUN, '' );
					if ( '' === $run ) {
						WP_CLI::error( 'No repair run is recorded, so there is nothing to undo.' );
					}
					$u = insightweb_si_psi_repair_undo( $run );
					WP_CLI::log( sprintf( 'Run %s: %d rows restored (%d put back under their id); %d left alone because their key is now another row.', $run, $u['restored'], $u['inserted'], $u['conflicts'] ) );
					insightweb_si_run_ok( 'psi-repair-undo', array( 'run' => $run, 'restored' => $u['restored'], 'inserted' => $u['inserted'], 'conflicts' => $u['conflicts'], 'by' => 'cli' ) );
					WP_CLI::success( 'Undo done. Running it again changes nothing more.' );
				}
				$dry    = ! empty( $assoc['dry-run'] );
				$cutoff = (string) get_option( INSIGHTWEB_SI_PSI_REPAIR_CUTOFF, '' );
				if ( '' === $cutoff ) {
					$cutoff = insightweb_si_now(); // not run yet: the rows it would repair are all those fetched before now
				}
				$run = $dry ? '' : insightweb_si_psi_new_run_id(); // the copies of this run; --undo writes them back
				$res = insightweb_si_psi_repair_run( $dry, 0, $cutoff, 0, $run );
				if ( ! $dry ) {
					insightweb_si_psi_repair_remember( $res ); // the undo pointer moves only if this run backed up rows
				}
				foreach ( $res['counts'] as $metric => $c ) {
					WP_CLI::log( sprintf( '%-20s backed up %d, recomputed %d, deleted %d, untouched %d', $metric, $c['backed'], $c['recomputed'], $c['deleted'], $c['untouched'] ) );
				}
				if ( ! empty( $res['failed'] ) ) {
					WP_CLI::error( 'A backup copy could not be written, so the repair stopped before that row. Nothing was changed without its copy. Run it again.' );
				}
				if ( ! $dry ) {
					update_option( INSIGHTWEB_SI_PSI_REPAIR_DONE, insightweb_si_now(), false );
					insightweb_si_run_ok( 'psi-repair', array( 'counts' => $res['counts'], 'cutoff' => $cutoff, 'run' => $run, 'by' => 'cli' ) );
				}
				WP_CLI::success( $dry ? 'Dry run: nothing changed.' : 'Repair done. Undo with: wp insightweb psi-repair --undo' );
			}

			/**
			 * The recommendations' daily job now: stores today's attempt for the run (once per run, however often it is
			 * run), then brings held issues back on their review date and runs the check on items marked done (20 days after). Screens only read the
			 * result. Runs even when Search Insights is switched off, because it was started by hand.
			 *
			 * @subcommand rec-run
			 *
			 * @param array $args  Positional arguments.
			 * @param array $assoc Named arguments.
			 */
			public function rec_run( $args, $assoc ) {
				$out = insightweb_rec_daily( true );
				WP_CLI::log( (string) wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				if ( ! empty( $out['error'] ) ) {
					WP_CLI::error( 'Recommendations run failed: ' . $out['error'] );
				}
				WP_CLI::success( 'Recommendations run done.' );
			}

			/**
			 * Read-only: replays the one-page-per-keyphrase rule (focus-keywords.php) over today's conflicts. For each keyword
			 * with status conflict, the pages that own it: the first (an evergreen page, else the oldest) keeps it and every
			 * later one would have been refused by RankWeb's one-page-per-keyphrase rule. Writes nothing.
			 *
			 * [--list]
			 * : One line per keyword: the page kept and the pages refused.
			 *
			 * @subcommand keyphrase-guard
			 *
			 * @param array $args  Positional arguments.
			 * @param array $assoc Named arguments.
			 */
			public function keyphrase_guard( $args, $assoc ) {
				global $wpdb;
				if ( ! insightweb_si_ready() || ! function_exists( 'rankweb_seo_kp_replay' ) ) {
					WP_CLI::error( 'Search Insights tables or the focus-keyword module are not loaded.' );
				}
				$k    = insightweb_si_table( 'keywords' );
				$pg   = insightweb_si_table( 'kw_pages' );
				$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT k.id, k.label, k.impr28, l.obj_type, l.obj_id, p.post_type, p.post_date FROM %i k JOIN %i l ON l.kw_id = k.id AND l.role = 'owner' AND l.obj_type IN ('post', 'term') AND l.obj_id > 0 LEFT JOIN {$wpdb->posts} p ON l.obj_type = 'post' AND p.ID = l.obj_id WHERE k.status = 'conflict' ORDER BY k.impr28 DESC, k.id", $k, $pg ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only.
				$by   = array();
				foreach ( $rows as $r ) {
					$by[ (int) $r->id ]['label']   = (string) $r->label;
					$by[ (int) $r->id ]['impr']    = (int) $r->impr28;
					$by[ (int) $r->id ]['pages'][] = array(
						'type' => 'term' === $r->obj_type ? 'term' : (string) $r->post_type,
						'id'   => (int) $r->obj_id,
						'date' => 'term' === $r->obj_type ? '0000' : (string) $r->post_date,
					);
				}
				$all       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'conflict'", $k ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$prevented = 0;
				$refused   = 0;
				$news      = 0;
				foreach ( $by as $kw ) {
					if ( count( $kw['pages'] ) < 2 ) {
						continue; // one owner: a conflict only because Google shows another page; the guard cannot prevent that
					}
					$r = rankweb_seo_kp_replay( $kw['pages'] );
					++$prevented;
					$refused += count( $r['refused'] );
					$news    += count( array_filter( $r['refused'], fn( $x ) => insightweb_is_type( $x['type'], 'news' ) ) );
					if ( ! empty( $assoc['list'] ) ) {
						WP_CLI::log( sprintf( '%s (%d impr): keep %s %d; refuse %s', $kw['label'], $kw['impr'], $r['keep']['type'], $r['keep']['id'], implode( ', ', array_map( fn( $x ) => $x['type'] . ' ' . $x['id'], $r['refused'] ) ) ) );
					}
				}
				WP_CLI::log( sprintf( 'Conflict keywords: %d. With two or more owner pages (the guard would have prevented them): %d. Keyphrase writes it would have refused: %d (News items: %d). The other %d are conflicts because Google shows a page that does not own the keyword.', $all, $prevented, $refused, $news, $all - $prevented ) );
				WP_CLI::success( 'Dry run. Nothing was written.' );
			}

			/**
			 * Drop the Search Insights tables and options.
			 *
			 * [--yes]
			 * : Required: confirms the deletion.
			 *
			 * @subcommand delete-data
			 *
			 * @param array $args  Positional arguments.
			 * @param array $assoc Named arguments.
			 */
			public function delete_data( $args, $assoc ) {
				if ( empty( $assoc['yes'] ) ) {
					WP_CLI::error( 'Add --yes to delete the Search Insights data.' );
				}
				insightweb_si_drop_all();
				WP_CLI::success( 'Search Insights data deleted.' );
			}
		}
	);
}
