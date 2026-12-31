<?php
/**
 * Connections: one registry of the services InsightWeb reads, each with an icon, a provider, a ready check, a state
 * and Connect / Disconnect. Adding a service later is one entry in the filter insightweb_connections.
 *
 * An entry is an array:
 *   id            string  Unique, lower case (the option is insightweb_conn_<id>).
 *   label         string  The service name.
 *   icon          string  File name (no extension) in assets/admin/icons/, or a full URL from the site's own uploads.
 *   provider      string  Key of insightweb_connection_providers(): sitekit, rankmath, key, or one added by the filter.
 *   summary       string  One line: what is read, and how often.
 *   fallback      array   Run-log keys that stand in while the service's own keys have no run yet (SerpApi and Bright
 *                         Data read the shared Trends sources an existing site already has). Optional.
 *   source        string|array  Run-log key (insightweb_si_runs()) for "last data" and the last error, or a list of keys
 *                         when the service logs more than one run (Bing: links, crawl, keyword volumes). The card shows
 *                         the newest good run and the newest problem among them. Optional.
 *   module        string  Site Kit module slug (search-console, analytics-4, pagespeed-insights). Optional.
 *   keys          array   Key ids (insightweb_keys) this service needs; it is "ready" when any one is set. Optional.
 *   key_fallback  bool    A key can stand in for the provider (PageSpeed: Site Kit, or its own key).
 *   ready         callable|null  fn( array $entry ): bool|null|string. Provider-specific "signed in / usable" check:
 *                         true, false (needs sign-in), or null (cannot tell). Default: by provider.
 *   check         callable|null  fn( array $entry ): true|WP_Error. The light "Check" call. Default: by provider.
 *   default_on    callable|bool|null  Whether reading is on before anyone pressed Connect or Disconnect.
 *
 * Reading is on when the stored flag (option insightweb_conn_<id>, '1' or '0') says so; with no flag stored, when the
 * service already supplied data (a good run in the run log), its key is set (key services), or Rank Math is active
 * (the Rank Math entry). So a site where a service already works keeps working, and nothing is turned off by the update.
 * Disconnect turns reading off and never deletes stored data.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_CONN_OPTION_PREFIX = 'insightweb_conn_';

/* ---------- Pure parts (no WordPress calls): the state machine ---------- */

/**
 * The state of one connection, from facts. No WordPress calls: tests feed it every case.
 *
 * @param array $in {
 *     @type string      $provider_label Name of the provider, e.g. "Site Kit".
 *     @type string      $plugin         'active' | 'inactive' | 'missing' | 'none' (the provider is not a plugin).
 *     @type bool        $needs_key      A key must be set for this service (key services).
 *     @type bool        $key_set        At least one needed key is set.
 *     @type bool|null   $authed         Signed in at the provider: true, false, or null (cannot tell).
 *     @type bool        $enabled        Reading is on.
 *     @type string      $error          The last run's error message, or ''.
 *     @type int         $last           Time of the last good data, or 0.
 *     @type bool        $can_install    The user may install plugins here.
 *     @type bool        $can_activate   The user may activate plugins.
 * }
 * @return array{state: string, label: string, tone: string, button: array{kind: string, label: string}|null, note: string}
 */
function insightweb_conn_resolve( array $in ): array {
	$in   = $in + array(
		'provider_label' => '',
		'plugin'         => 'none',
		'needs_key'      => false,
		'key_set'        => false,
		'authed'         => null,
		'enabled'        => false,
		'error'          => '',
		'last'           => 0,
		'can_install'    => true,
		'can_activate'   => true,
	);
	$name = (string) $in['provider_label'];
	$out  = static function ( string $state, string $label, string $tone, ?array $button, string $note = '' ): array {
		return array(
			'state'  => $state,
			'label'  => $label,
			'tone'   => $tone,
			'button' => $button,
			'note'   => $note,
		);
	};
	if ( 'missing' === $in['plugin'] ) {
		/* translators: %s: provider name, e.g. Site Kit. */
		$label = sprintf( __( 'Needs %s', 'insightweb' ), $name );
		return $out(
			'needs_provider',
			$label,
			'warn',
			$in['can_install'] ? array(
				'kind'  => 'install',
				/* translators: %s: provider name. */
				'label' => sprintf( __( 'Install %s', 'insightweb' ), $name ),
			) : null,
			$in['can_install'] ? '' : __( 'Ask an administrator to install it.', 'insightweb' )
		);
	}
	if ( 'inactive' === $in['plugin'] ) {
		/* translators: %s: provider name. */
		$label = sprintf( __( 'Needs %s', 'insightweb' ), $name );
		return $out(
			'needs_provider',
			$label,
			'warn',
			$in['can_activate'] ? array(
				'kind'  => 'activate',
				/* translators: %s: provider name. */
				'label' => sprintf( __( 'Activate %s', 'insightweb' ), $name ),
			) : null,
			$in['can_activate'] ? '' : __( 'Ask an administrator to activate it.', 'insightweb' )
		);
	}
	if ( $in['needs_key'] && ! $in['key_set'] ) {
		return $out(
			'needs_key',
			__( 'Needs a key', 'insightweb' ),
			'warn',
			array(
				'kind'  => 'keys',
				'label' => __( 'Add key', 'insightweb' ),
			)
		);
	}
	if ( ! $in['enabled'] ) {
		return $out(
			'not_connected',
			__( 'Not connected', 'insightweb' ),
			'',
			array(
				'kind'  => 'connect',
				'label' => __( 'Connect', 'insightweb' ),
			),
			$in['last'] ? __( 'Reading is paused. Stored data is kept.', 'insightweb' ) : ''
		);
	}
	if ( false === $in['authed'] ) {
		return $out(
			'signin',
			__( 'Not connected', 'insightweb' ),
			'warn',
			array(
				'kind'  => 'signin',
				/* translators: %s: provider name. */
				'label' => sprintf( __( 'Finish sign-in in %s', 'insightweb' ), $name ),
			)
		);
	}
	$disconnect = array(
		'kind'  => 'disconnect',
		'label' => __( 'Disconnect', 'insightweb' ),
	);
	if ( '' !== (string) $in['error'] ) {
		return $out( 'error', __( 'Error', 'insightweb' ), 'error', $disconnect, (string) $in['error'] );
	}
	return $out( 'connected', __( 'Connected', 'insightweb' ), 'ok', $disconnect );
}

/**
 * Check a request to change a connection: the nonce first, then the capability, then the action and the id.
 * Pure: the caller says whether the nonce and capability passed.
 *
 * @param string   $id       Connection id.
 * @param string   $action   connect | disconnect | check.
 * @param bool     $nonce_ok The nonce is valid.
 * @param bool     $can      The user may manage options.
 * @param string[] $known    Known connection ids.
 * @return true|WP_Error
 */
function insightweb_conn_request_ok( string $id, string $action, bool $nonce_ok, bool $can, array $known ) {
	if ( ! $nonce_ok ) {
		return new WP_Error( 'insightweb_bad_nonce', __( 'The page has expired. Reload it and try again.', 'insightweb' ), array( 'status' => 403 ) );
	}
	if ( ! $can ) {
		return new WP_Error( 'insightweb_forbidden', __( 'You are not allowed to do this.', 'insightweb' ), array( 'status' => 403 ) );
	}
	if ( ! in_array( $action, array( 'connect', 'disconnect', 'check' ), true ) ) {
		return new WP_Error( 'insightweb_bad_action', __( 'Unknown action.', 'insightweb' ), array( 'status' => 400 ) );
	}
	if ( ! in_array( $id, $known, true ) ) {
		return new WP_Error( 'insightweb_unknown_connection', __( 'Unknown service.', 'insightweb' ), array( 'status' => 404 ) );
	}
	return true;
}

/**
 * Normalise what the filter returned: entries without an id or a label are dropped, defaults filled, ids unique.
 *
 * @param mixed $list The filtered list.
 * @return array<string, array> id => entry.
 */
function insightweb_conn_normalise( $list ): array {
	$out = array();
	foreach ( (array) $list as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$id = strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $entry['id'] ?? '' ) ) );
		if ( '' === $id || '' === (string) ( $entry['label'] ?? '' ) || isset( $out[ $id ] ) ) {
			continue;
		}
		$sources  = array_values( array_filter( array_map( 'strval', (array) ( $entry['source'] ?? array() ) ), 'strlen' ) );
		$fallback = array_values( array_filter( array_map( 'strval', (array) ( $entry['fallback'] ?? array() ) ), 'strlen' ) );
		$out[ $id ] = array_merge(
			array(
				'icon'         => 'key',
				'provider'     => 'key',
				'summary'      => '',
				'source'       => '',
				'fallback'     => array(),
				'module'       => '',
				'keys'         => array(),
				'key_fallback' => false,
				'ready'        => null,
				'check'        => null,
				'default_on'   => null,
			),
			$entry,
			array(
				'id'      => $id,
				'keys'    => array_values( array_map( 'strval', (array) ( $entry['keys'] ?? array() ) ) ),
				'source'  => $sources[0] ?? '', // Stays a string for code that reads one key.
				'sources'  => $sources,
				'fallback' => $fallback,
			)
		);
	}
	return $out;
}

/* ---------- Providers ---------- */

/**
 * The providers a connection can come through. Each: label, plugin (file) and slug when it is a plugin, search (the
 * plugin-install search words), dashboard (page of the provider to finish signing in), active (callable).
 */
function insightweb_connection_providers(): array {
	$list = array(
		'sitekit'  => array(
			'label'     => __( 'Site Kit', 'insightweb' ),
			'full'      => __( 'Site Kit by Google', 'insightweb' ),
			'icon'      => 'site-kit',
			'plugin'    => 'google-site-kit/google-site-kit.php',
			'search'    => 'site kit',
			'dashboard' => 'admin.php?page=googlesitekit-splash',
			'active'    => static fn() => class_exists( '\Google\Site_Kit\Plugin' ),
		),
		'rankmath' => array(
			'label'     => __( 'Rank Math', 'insightweb' ),
			'full'      => __( 'Rank Math SEO', 'insightweb' ),
			'icon'      => 'rank-math',
			'plugin'    => 'seo-by-rank-math/rank-math.php',
			'search'    => 'rank math seo',
			'dashboard' => 'admin.php?page=rank-math',
			'active'    => static fn() => defined( 'RANK_MATH_VERSION' ),
		),
		'key'      => array(
			'label' => __( 'Own key', 'insightweb' ),
			'full'  => __( 'Own key', 'insightweb' ),
			'icon'  => 'key',
		),
	);
	return (array) apply_filters( 'insightweb_connection_providers', $list );
}

/**
 * Whether a provider plugin is active, installed but off, or missing. Filter insightweb_conn_plugin_state lets tests
 * and unusual hosts say it.
 *
 * @param array  $provider A provider from insightweb_connection_providers().
 * @param string $name     The provider key.
 * @return string 'active' | 'inactive' | 'missing' | 'none'
 */
function insightweb_conn_plugin_state( array $provider, string $name = '' ): string {
	$pre = apply_filters( 'insightweb_conn_plugin_state', null, $name, $provider );
	if ( is_string( $pre ) && in_array( $pre, array( 'active', 'inactive', 'missing', 'none' ), true ) ) {
		return $pre;
	}
	if ( empty( $provider['plugin'] ) ) {
		return 'none';
	}
	if ( isset( $provider['active'] ) && is_callable( $provider['active'] ) && call_user_func( $provider['active'] ) ) {
		return 'active';
	}
	if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( function_exists( 'is_plugin_active' ) && is_plugin_active( (string) $provider['plugin'] ) ) {
		return 'active';
	}
	$all = function_exists( 'get_plugins' ) ? get_plugins() : array();
	return isset( $all[ $provider['plugin'] ] ) ? 'inactive' : 'missing';
}

/**
 * Where the Install / Activate / Finish sign-in buttons go, with the capability each needs. '' when the user may not.
 *
 * @param array  $provider A provider.
 * @param string $kind     install | activate | signin.
 */
function insightweb_conn_provider_url( array $provider, string $kind ): string {
	if ( 'install' === $kind ) {
		if ( ! current_user_can( 'install_plugins' ) || ( function_exists( 'wp_is_file_mod_allowed' ) && ! wp_is_file_mod_allowed( 'install_plugins' ) ) ) {
			return '';
		}
		return add_query_arg(
			array(
				's'    => (string) ( $provider['search'] ?? '' ),
				'tab'  => 'search',
				'type' => 'term',
			),
			admin_url( 'plugin-install.php' )
		);
	}
	if ( 'activate' === $kind ) {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return '';
		}
		$file = (string) ( $provider['plugin'] ?? '' );
		return wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file );
	}
	return admin_url( (string) ( $provider['dashboard'] ?? 'index.php' ) );
}

/* ---------- The registry ---------- */

/** The built-in connections. Every one goes through the same filter below, so a site or another plugin can change or add. */
function insightweb_connections_builtin(): array {
	$custom       = function_exists( 'insightweb_custom_connection_entries' ) ? insightweb_custom_connection_entries() : array();
	$custom_slugs = array();
	foreach ( $custom as $c ) {
		$s = preg_replace( '/^custom-/', '', (string) ( $c['id'] ?? '' ) );
		if ( '' !== $s ) {
			$custom_slugs[ $s ] = true;
		}
	}
	$builtin = array_values(
		array_filter(
			insightweb_connections_builtin_list(),
			static fn( array $b ): bool => empty( $custom_slugs[ (string) ( $b['id'] ?? '' ) ] )
		)
	);
	return array_merge( $builtin, $custom );
}

/** The connections that ship with the plugin. */
function insightweb_connections_builtin_list(): array {
	return array(
		array(
			'id'       => 'gsc',
			'label'    => __( 'Search Console', 'insightweb' ),
			'icon'     => 'search-console',
			'provider' => 'sitekit',
			'summary'  => __( 'Clicks, impressions and positions by search and page, every day.', 'insightweb' ),
			'source'   => array( 'gsc', 'inspect', 'gsc_types' ), // The daily reports, URL Inspection and the property types (A22: their failures show here).
			'module'   => 'search-console',
		),
		array(
			'id'       => 'ga4',
			'label'    => __( 'Google Analytics 4', 'insightweb' ),
			'icon'     => 'analytics',
			'provider' => 'sitekit',
			'summary'  => __( 'Site searches, referrals and landing pages, every day.', 'insightweb' ),
			'source'   => 'ga4',
			'module'   => 'analytics-4',
		),
		array(
			'id'           => 'psi',
			'label'        => __( 'PageSpeed Insights', 'insightweb' ),
			'icon'         => 'pagespeed',
			'provider'     => 'sitekit',
			'summary'      => __( 'Lab scores and real-user figures for the key pages, every week. Its own key also works.', 'insightweb' ),
			'source'       => array( 'psi', 'psi-repair' ), // The weekly runs and the monthly repair (A22: its failure shows here).
			'module'       => 'pagespeed-insights',
			'keys'         => array( 'INSIGHTWEB_PSI_KEY' ),
			'key_fallback' => true,
		),
		array(
			'id'       => 'rankmath',
			'label'    => __( 'Rank Math', 'insightweb' ),
			'icon'     => 'rank-math',
			'provider' => 'rankmath',
			'summary'  => __( 'SEO scores and focus keywords, read only. Nothing is written to Rank Math.', 'insightweb' ),
			'source'   => 'roles',
		),
		array(
			'id'       => 'adsense',
			'label'    => __( 'AdSense', 'insightweb' ),
			'icon'     => 'adsense',
			'provider' => 'sitekit',
			'summary'  => __( 'Through Site Kit. Read daily: earnings, impressions, CTR and RPM for the last 3 days.', 'insightweb' ),
			'source'   => '',
			'module'   => 'adsense',
		),
		array(
			'id'       => 'clarity',
			'label'    => __( 'Microsoft Clarity', 'insightweb' ),
			'icon'     => 'clarity',
			'provider' => 'key',
			'summary'  => __( 'Page behaviour totals, every day. Uses 2 of the 10 free calls.', 'insightweb' ) . ( ( defined( 'CLARITY_VERSION' ) || function_exists( 'clarity_add_settings_page' ) ) ? ' ' . __( 'Microsoft Clarity WordPress plugin detected.', 'insightweb' ) : '' ),
			'source'   => 'clarity',
			'keys'     => array( 'INSIGHTWEB_CLARITY_TOKEN' ),
		),
		array(
			'id'       => 'bing',
			'label'    => __( 'Bing Webmaster', 'insightweb' ),
			'icon'     => 'bing',
			'provider' => 'key',
			'summary'  => __( 'Links to us, clicks and impressions, every month.', 'insightweb' ),
			'source'   => array( 'bing', 'bing_crawl', 'bing_kw' ), // Links, the weekly crawl and the monthly keyword volumes.
			'keys'     => array( 'INSIGHTWEB_BING_WEBMASTER_KEY' ),
		),
		array(
			'id'       => 'ahrefs',
			'label'    => __( 'Ahrefs', 'insightweb' ),
			'icon'     => 'ahrefs',
			'provider' => 'key',
			'summary'  => __( 'Kept for later imports: no scheduled import reads it yet.', 'insightweb' ),
			'keys'     => array( 'INSIGHTWEB_AHREFS_KEY' ),
		),
		array(
			'id'       => 'semrush',
			'label'    => __( 'Semrush', 'insightweb' ),
			'icon'     => 'semrush',
			'provider' => 'key',
			'summary'  => __( 'One domain summary a month on the button press, once the key passes its test.', 'insightweb' ),
			'keys'     => array( 'INSIGHTWEB_SEMRUSH_KEY' ),
		),
		array(
			'id'         => 'seranking',
			'label'      => __( 'SE Ranking', 'insightweb' ),
			'icon'       => 'seranking',
			'provider'   => 'key',
			'summary'    => __( 'Rank tracking, domain analysis, and backlink data via SE Ranking API.', 'insightweb' ),
			'source'     => 'seranking',
			'keys'       => array( 'INSIGHTWEB_SERANKING_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'supermetrics',
			'label'      => __( 'Supermetrics', 'insightweb' ),
			'icon'       => 'supermetrics',
			'provider'   => 'key',
			'summary'    => __( 'Unified marketing and ads data via Supermetrics Query API (requires an API plan in Supermetrics Hub).', 'insightweb' ),
			'source'     => 'supermetrics',
			'keys'       => array( 'INSIGHTWEB_SUPERMETRICS_KEY', 'INSIGHTWEB_SUPERMETRICS_DS_ID', 'INSIGHTWEB_SUPERMETRICS_ACCOUNTS' ),
			'default_on' => false,
		),
		array(
			'id'       => 'ai',
			'label'    => __( 'OpenRouter (AI)', 'insightweb' ),
			'icon'     => 'ai',
			'provider' => 'key',
			'summary'  => __( 'Explains a recommendation in words via OpenRouter (or an OpenAI-compatible endpoint), only when you press Explain with AI.', 'insightweb' ),
			'keys'     => array( 'INSIGHTWEB_AI_KEY' ),
		),
		array(
			'id'         => 'trends_rss',
			'label'      => __( 'Google Trends RSS', 'insightweb' ),
			'icon'       => 'trends-rss',
			'provider'   => 'key',
			'summary'    => __( 'Trending searches in the site\'s country that name our topics or keywords, on the Trending tab, every day.', 'insightweb' ),
			'source'     => 'rising_trends_rss',
			'keys'       => array( 'INSIGHTWEB_TRENDS_RSS_URL', 'INSIGHTWEB_TRENDS_RSS_URL_2', 'INSIGHTWEB_TRENDS_RSS_URL_3' ),
			'default_on' => false,
			'check'      => static fn() => function_exists( 'insightweb_si_trends_rss_check' ) ? insightweb_si_trends_rss_check() : true,
		),
		array(
			'id'         => 'serpapi',
			'label'      => __( 'SerpApi (Google Trends)', 'insightweb' ),
			'icon'       => 'serpapi',
			'provider'   => 'key',
			'summary'    => __( 'Trends interest for P1 and P2 keywords every month, and rising related searches every week. About 30 searches a month.', 'insightweb' ),
			'source'     => 'trends_serpapi', // Its own runs only: Bright Data writes to the same Trends sources.
			'fallback'   => array( 'rising_trends_interest', 'rising_trends_related' ), // Until its own key has run.
			'keys'       => array( 'INSIGHTWEB_SERPAPI_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'brightdata',
			'label'      => __( 'Bright Data (Google Trends)', 'insightweb' ),
			'icon'       => 'brightdata',
			'provider'   => 'key',
			'summary'    => __( 'Trends interest for P1 and P2 keywords every month, and rising related searches every week, when SerpApi has not already answered.', 'insightweb' ),
			'source'     => 'trends_brightdata', // Its own runs only: SerpApi writes to the same Trends sources.
			'fallback'   => array( 'rising_trends_interest', 'rising_trends_related' ), // Until its own key has run.
			'keys'       => array( 'INSIGHTWEB_BRIGHTDATA_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'glimpse',
			'label'      => __( 'Glimpse (search volume)', 'insightweb' ),
			'icon'       => 'glimpse',
			'provider'   => 'key',
			'summary'    => __( 'Absolute monthly search volume for P1 and P2 keywords, once a month. One request per keyword, up to 40.', 'insightweb' ),
			'source'     => 'glimpse',
			'keys'       => array( 'INSIGHTWEB_GLIMPSE_KEY' ),
			'default_on' => false,
		),
		array(
			'id'       => 'alerts',
			'label'    => __( 'Google Alerts', 'insightweb' ),
			'icon'     => 'alerts',
			'provider' => 'key',
			'summary'  => __( 'Alert feeds, as mentions on the Links tab, every day: three set with the keys, and more added below.', 'insightweb' ),
			'source'   => 'alerts',
			'keys'     => array( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_2', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_3' ),
		),
		array(
			'id'           => 'google-ads',
			'label'        => __( 'Google Ads', 'insightweb' ),
			'icon'         => 'google-ads',
			'provider'     => 'sitekit',
			'summary'      => __( 'Google Ads campaign insights through Site Kit\'s Ads module. Its own developer token and customer ID also work.', 'insightweb' ),
			'source'       => 'google_ads',
			'module'       => 'ads',
			'keys'         => array( 'INSIGHTWEB_GOOGLE_ADS_KEY', 'INSIGHTWEB_GOOGLE_ADS_CUSTOMER_ID' ),
			'key_fallback' => true,
			'default_on'   => false,
		),
		array(
			'id'         => 'microsoft-ads',
			'label'      => __( 'Microsoft Ads', 'insightweb' ),
			'icon'       => 'microsoft-ads',
			'provider'   => 'key',
			'summary'    => __( 'Microsoft Advertising campaign insights (developer token and customer ID).', 'insightweb' ),
			'source'     => 'microsoft_ads',
			'keys'       => array( 'INSIGHTWEB_MICROSOFT_ADS_TOKEN', 'INSIGHTWEB_MICROSOFT_ADS_CUSTOMER_ID' ),
			'default_on' => false,
		),
		array(
			'id'         => 'contextdev',
			'label'      => __( 'Context.dev', 'insightweb' ),
			'icon'       => 'contextdev',
			'provider'   => 'key',
			'summary'    => __( 'API key for Context.dev service integrations.', 'insightweb' ),
			'source'     => 'contextdev',
			'keys'       => array( 'INSIGHTWEB_CONTEXT_DEV_KEY' ),
		),
		array(
			'id'         => 'amplitude',
			'label'      => __( 'Amplitude', 'insightweb' ),
			'icon'       => 'amplitude',
			'provider'   => 'key',
			'summary'    => __( 'Website analytics, session replay, and autocapture via Amplitude project API key.', 'insightweb' ),
			'source'     => 'amplitude',
			'keys'       => array( 'INSIGHTWEB_AMPLITUDE_API_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'hotjar',
			'label'      => __( 'Hotjar', 'insightweb' ),
			'icon'       => 'hotjar',
			'provider'   => 'key',
			'summary'    => __( 'Website heatmaps and behavior tracking via Hotjar Site ID.', 'insightweb' ),
			'source'     => 'hotjar',
			'keys'       => array( 'INSIGHTWEB_HOTJAR_SITE_ID' ),
			'default_on' => false,
		),
		array(
			'id'         => 'openseo',
			'label'      => __( 'OpenSEO', 'insightweb' ),
			'icon'       => 'openseo',
			'provider'   => 'key',
			'summary'    => __( 'Google SERP position checks via OpenSEO.', 'insightweb' ),
			'source'     => 'openseo',
			'keys'       => array( 'INSIGHTWEB_OPENSEO_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'treg',
			'label'      => __( 'Treg', 'insightweb' ),
			'icon'       => 'treg',
			'provider'   => 'key',
			'summary'    => __( 'Google SERP position checks via Treg.', 'insightweb' ),
			'source'     => 'treg',
			'keys'       => array( 'INSIGHTWEB_TREG_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'cloro-dev',
			'label'      => __( 'Cloro.dev', 'insightweb' ),
			'icon'       => 'cloro',
			'provider'   => 'key',
			'summary'    => __( 'Google SERP position checks via Cloro.dev.', 'insightweb' ),
			'source'     => 'cloro',
			'keys'       => array( 'INSIGHTWEB_CLORO_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'open-serp',
			'label'      => __( 'OpenSERP', 'insightweb' ),
			'icon'       => 'open-serp',
			'provider'   => 'key',
			'summary'    => __( 'Google SERP position checks via OpenSERP.', 'insightweb' ),
			'source'     => 'openserp',
			'keys'       => array( 'INSIGHTWEB_OPENSERP_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'scrap',
			'label'      => __( 'Scrapingdog', 'insightweb' ),
			'icon'       => 'scrap',
			'provider'   => 'key',
			'summary'    => __( 'Google SERP position checks via Scrapingdog.', 'insightweb' ),
			'source'     => 'scrapingdog',
			'keys'       => array( 'INSIGHTWEB_SCRAPINGDOG_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'open-rush',
			'label'      => __( 'OpenRush', 'insightweb' ),
			'icon'       => 'open-rush',
			'provider'   => 'key',
			'summary'    => __( 'Google SERP position checks via OpenRush.', 'insightweb' ),
			'source'     => 'openrush',
			'keys'       => array( 'INSIGHTWEB_OPENRUSH_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'pinterest',
			'label'      => __( 'Pinterest', 'insightweb' ),
			'icon'       => 'pinterest',
			'provider'   => 'key',
			'summary'    => __( 'Pinterest Ads and organic analytics.', 'insightweb' ),
			'source'     => 'pinterest',
			'keys'       => array( 'INSIGHTWEB_PINTEREST_TOKEN' ),
			'default_on' => false,
		),
		array(
			'id'         => 'meta',
			'label'      => __( 'Meta (Facebook)', 'insightweb' ),
			'icon'       => 'meta',
			'provider'   => 'key',
			'summary'    => __( 'Meta Ads, Facebook Page, and Pixel match quality.', 'insightweb' ),
			'source'     => 'meta',
			'keys'       => array( 'INSIGHTWEB_META_TOKEN' ),
			'default_on' => false,
		),
		array(
			'id'         => 'openai',
			'label'      => __( 'OpenAI Ads', 'insightweb' ),
			'icon'       => 'openai',
			'provider'   => 'key',
			'summary'    => __( 'OpenAI ad account insights and pixel events.', 'insightweb' ),
			'source'     => 'openai-ads',
			'keys'       => array( 'INSIGHTWEB_OPENAI_ADS_KEY' ),
			'default_on' => false,
		),
		array(
			'id'         => 'openai-conversion',
			'label'      => __( 'OpenAI Conversion', 'insightweb' ),
			'icon'       => 'openai',
			'provider'   => 'key',
			'summary'    => __( 'OpenAI Ads API conversion insights.', 'insightweb' ),
			'source'     => 'openai-conversion',
			'keys'       => array( 'INSIGHTWEB_OPENAI_CONVERSION_KEY' ),
			'default_on' => false,
		),
	);
}

/**
 * Every connection, by id. Filter insightweb_connections: add, change or remove entries (see the file header).
 *
 * @param bool $fresh Rebuild (tests change the filter between calls).
 * @return array<string, array>
 */
function insightweb_connections( bool $fresh = false ): array {
	static $cache = null;
	if ( $fresh ) {
		$cache = null;
	}
	if ( null !== $cache ) {
		return $cache;
	}
	$list = insightweb_conn_normalise( apply_filters( 'insightweb_connections', insightweb_connections_builtin() ) );
	if ( did_action( 'init' ) ) {
		$cache = $list; // before init the translations are not ready: nothing is kept.
	}
	return $list;
}

/** The option that holds a connection's on/off flag. */
function insightweb_conn_option( string $id ): string {
	return INSIGHTWEB_CONN_OPTION_PREFIX . strtolower( preg_replace( '/[^a-z0-9_]/i', '_', $id ) );
}

/** Whether a good run is logged for a source. */
function insightweb_conn_has_data( string $source ): bool {
	if ( '' === $source || ! function_exists( 'insightweb_si_runs' ) ) {
		return false;
	}
	return (int) ( insightweb_si_runs()[ $source ]['ok'] ?? 0 ) > 0;
}

/**
 * The run-log keys a card reads for its own runs, failures and problems. Only its own keys: the fallback keys are the
 * shared Trends keys, and a card must never show another service's failure (SerpApi's on Bright Data's card).
 *
 * @param array $entry A normalised entry.
 * @return string[]
 */
function insightweb_conn_run_keys( array $entry ): array {
	return (array) ( $entry['sources'] ?? array() );
}

/**
 * The run-log keys a card reads for its last good time: its own, or, while none of its own has a run yet, the fallback
 * keys (so a site that already had data from the shared Trends sources keeps its "last data" time after this update).
 * Only the time comes from the fallback; runs, failures and problems never do (see insightweb_conn_run_keys()).
 *
 * @param array $entry A normalised entry.
 * @return string[]
 */
function insightweb_conn_time_keys( array $entry ): array {
	$own  = insightweb_conn_run_keys( $entry );
	$fall = (array) ( $entry['fallback'] ?? array() );
	if ( ! $fall || ! function_exists( 'insightweb_si_runs' ) ) {
		return $own;
	}
	$runs = insightweb_si_runs();
	foreach ( $own as $src ) {
		if ( isset( $runs[ $src ] ) ) {
			return $own;
		}
	}
	return $fall;
}

/**
 * The newest good run among an entry's run-log keys (0 when none).
 *
 * @param array $entry A normalised entry.
 */
function insightweb_conn_last_ok( array $entry ): int {
	if ( ! function_exists( 'insightweb_si_runs' ) ) {
		return 0;
	}
	$runs = insightweb_si_runs();
	$last = 0;
	foreach ( insightweb_conn_time_keys( $entry ) as $src ) {
		$last = max( $last, (int) ( $runs[ $src ]['ok'] ?? 0 ) );
	}
	return $last;
}

/**
 * What the entry's last good runs asked for and got back, in plain words (the shared run lines), joined. A run with an
 * error has no line here: the error says it.
 *
 * @param array $entry A normalised entry.
 */
function insightweb_conn_run_lines( array $entry ): string {
	if ( ! function_exists( 'insightweb_si_runs' ) || ! function_exists( 'insightweb_si_run_words' ) ) {
		return '';
	}
	$runs = insightweb_si_runs();
	$out  = array();
	foreach ( insightweb_conn_run_keys( $entry ) as $src ) {
		$r = $runs[ $src ] ?? array();
		if ( empty( $r['ok'] ) || ! empty( $r['error'] ) ) {
			continue;
		}
		$line = insightweb_si_run_words( (string) $src, is_array( $r['info'] ?? null ) ? $r['info'] : array() );
		if ( '' !== $line ) {
			$out[] = $line;
		}
	}
	return implode( ' ', $out );
}

/**
 * The newest problem among an entry's run-log keys, in plain words, or ''. A key whose last run went well has none, so
 * one good run does not hide another run that failed after it (a Bing crawl failing while the links read works).
 *
 * @param array $entry A normalised entry.
 */
function insightweb_conn_problem( array $entry ): string {
	if ( ! function_exists( 'insightweb_si_run_problem' ) || ! function_exists( 'insightweb_si_runs' ) ) {
		return '';
	}
	$runs = insightweb_si_runs();
	$best = '';
	$at   = -1;
	foreach ( insightweb_conn_run_keys( $entry ) as $src ) {
		$problem = insightweb_si_run_problem( $src );
		if ( '' === $problem ) {
			continue;
		}
		$when = max( (int) ( $runs[ $src ]['error']['time'] ?? 0 ), (int) ( $runs[ $src ]['started'] ?? 0 ) );
		if ( $when > $at ) {
			$best = $problem;
			$at   = $when;
		}
	}
	return $best;
}

/** Whether any of the entry's keys is set. */
function insightweb_conn_key_set( array $entry ): bool {
	foreach ( (array) $entry['keys'] as $key ) {
		if ( function_exists( 'insightweb_key' ) && '' !== insightweb_key( $key ) ) {
			return true;
		}
	}
	return false;
}

/**
 * What reading is when no flag was stored: on when this service already works here.
 *
 * @param array $entry A normalised entry.
 */
function insightweb_conn_default_on( array $entry ): bool {
	$d = $entry['default_on'];
	if ( is_callable( $d ) ) {
		return (bool) call_user_func( $d, $entry );
	}
	if ( is_bool( $d ) ) {
		return $d;
	}
	if ( 'sitekit' === $entry['provider'] ) {
		return insightweb_conn_last_ok( $entry ) > 0 || ( $entry['key_fallback'] && insightweb_conn_key_set( $entry ) );
	}
	if ( 'rankmath' === $entry['provider'] ) {
		return defined( 'RANK_MATH_VERSION' ); // always read before: nothing turns off.
	}
	if ( $entry['keys'] ) {
		return insightweb_conn_key_set( $entry ); // a key that is set was already being used.
	}
	return insightweb_conn_last_ok( $entry ) > 0;
}

/**
 * Whether reading is on for a connection. Unknown ids are on (code that asks about a service this registry no longer
 * lists must not stop working).
 *
 * @param string $id Connection id.
 */
function insightweb_conn_enabled( string $id ): bool {
	$flag = get_option( insightweb_conn_option( $id ), null );
	if ( '1' === (string) $flag ) {
		return true;
	}
	if ( '0' === (string) $flag ) {
		return false;
	}
	$all = insightweb_connections();
	if ( ! isset( $all[ $id ] ) ) {
		return true;
	}
	return insightweb_conn_default_on( $all[ $id ] );
}

/**
 * The scheduled imports and reads call this first: true when the connection is switched off.
 *
 * @param string $id Connection id.
 */
function insightweb_conn_blocked( string $id ): bool {
	return ! insightweb_conn_enabled( $id );
}

/** The connection id that reads a Site Kit module, or ''. */
function insightweb_conn_id_for_module( string $slug ): string {
	foreach ( insightweb_connections() as $id => $entry ) {
		if ( 'sitekit' === $entry['provider'] && $slug === $entry['module'] ) {
			return $id;
		}
	}
	return '';
}

/**
 * Whether Site Kit is signed in for a module: true, false, or null when Site Kit cannot be asked. Only Site Kit's own
 * module layer is used, and only when it is there (the same layer the imports use).
 *
 * @param string $slug Module slug.
 * @return bool|null
 */
function insightweb_conn_sitekit_authed( string $slug ): ?bool {
	$pre = apply_filters( 'insightweb_conn_sitekit_authed', null, $slug );
	if ( null !== $pre ) {
		return (bool) $pre;
	}
	if ( ! class_exists( '\Google\Site_Kit\Core\Modules\Modules' ) || ! function_exists( 'insightweb_si_with_module' ) ) {
		return null;
	}
	return true === insightweb_si_with_module( $slug, static fn() => true, true );
}

/**
 * The light check for a connection (the "Check" button). Never changes stored data.
 *
 * @param array $entry A normalised entry.
 * @return true|WP_Error
 */
function insightweb_conn_check( array $entry ) {
	if ( is_callable( $entry['check'] ) ) {
		$r = call_user_func( $entry['check'], $entry );
		return true === $r ? true : ( is_wp_error( $r ) ? $r : new WP_Error( 'insightweb_check', (string) $r ) );
	}
	$providers = insightweb_connection_providers();
	$provider  = $providers[ $entry['provider'] ] ?? array();
	if ( 'sitekit' === $entry['provider'] ) {
		if ( $entry['module'] && function_exists( 'insightweb_gsa_active' ) && insightweb_gsa_active( (string) $entry['module'] ) ) {
			return insightweb_gsa_test(); // read through the Google service account (google-sa.php), not Site Kit
		}
		if ( 'active' !== insightweb_conn_plugin_state( $provider, 'sitekit' ) ) {
			return new WP_Error( 'insightweb_check', __( 'Site Kit is not active.', 'insightweb' ) );
		}
		$ok = $entry['module'] ? insightweb_conn_sitekit_authed( (string) $entry['module'] ) : null;
		if ( null === $ok ) {
			return new WP_Error( 'insightweb_check', __( 'Site Kit cannot be asked from here. Open its dashboard to see its state.', 'insightweb' ) );
		}
		if ( ! $ok && $entry['key_fallback'] && insightweb_conn_key_set( $entry ) ) {
			return true;
		}
		return $ok ? true : new WP_Error( 'insightweb_check', __( 'Site Kit is not signed in for this service yet.', 'insightweb' ) );
	}
	if ( 'rankmath' === $entry['provider'] ) {
		return 'active' === insightweb_conn_plugin_state( $provider, 'rankmath' ) ? true : new WP_Error( 'insightweb_check', __( 'Rank Math is not active.', 'insightweb' ) );
	}
	if ( $entry['keys'] && function_exists( 'insightweb_key_test_first' ) ) {
		return insightweb_key_test_first( $entry['keys'] );
	}
	return true;
}

/**
 * Turn reading on or off. Never touches stored data.
 *
 * @param string $id     Connection id.
 * @param bool   $on     On or off.
 * @return bool Whether the flag changed.
 */
function insightweb_conn_set( string $id, bool $on ): bool {
	$opt = insightweb_conn_option( $id );
	if ( (string) get_option( $opt, '' ) === ( $on ? '1' : '0' ) ) {
		return false;
	}
	update_option( $opt, $on ? '1' : '0', false );
	return true;
}

/**
 * One row for the screen: the entry and its state.
 *
 * @param array $entry A normalised entry.
 */
function insightweb_conn_row( array $entry ): array {
	$providers = insightweb_connection_providers();
	$provider  = $providers[ $entry['provider'] ] ?? array(
		'label' => (string) $entry['provider'],
		'full'  => (string) $entry['provider'],
	);
	$plugin    = insightweb_conn_plugin_state( $provider, (string) $entry['provider'] );
	$key_set   = $entry['keys'] ? insightweb_conn_key_set( $entry ) : false;
	$via_key   = 'sitekit' === $entry['provider'] && $entry['key_fallback'] && $key_set && 'active' !== $plugin;
	$enabled   = insightweb_conn_enabled( (string) $entry['id'] );
	$authed    = null;
	if ( 'active' === $plugin && 'sitekit' === $entry['provider'] && $entry['module'] && $enabled ) {
		$authed = insightweb_conn_sitekit_authed( (string) $entry['module'] );
		if ( is_callable( $entry['ready'] ) ) {
			$authed = call_user_func( $entry['ready'], $entry );
		}
	} elseif ( is_callable( $entry['ready'] ) && 'active' === $plugin && $enabled ) {
		$authed = call_user_func( $entry['ready'], $entry );
	}
	if ( 'sitekit' === $entry['provider'] && $entry['module'] && function_exists( 'insightweb_gsa_active' ) && insightweb_gsa_active( (string) $entry['module'] ) ) {
		$plugin = 'active'; // read through the Google service account: Site Kit is not needed for this row
		$authed = true;
		$via_key = false;
	}
	if ( $via_key ) {
		$plugin = 'none';
		$authed = null;
	}
	$error  = $enabled ? insightweb_conn_problem( $entry ) : '';
	$last   = insightweb_conn_last_ok( $entry );
	$state  = insightweb_conn_resolve(
		array(
			'provider_label' => (string) $provider['label'],
			'plugin'         => $plugin,
			'needs_key'      => 'key' === $entry['provider'] && $entry['keys'],
			'key_set'        => $key_set,
			'authed'         => $authed,
			'enabled'        => $enabled,
			'error'          => $error,
			'last'           => $last,
			'can_install'    => '' !== insightweb_conn_provider_url( $provider, 'install' ),
			'can_activate'   => '' !== insightweb_conn_provider_url( $provider, 'activate' ),
		)
	);
	if ( ! empty( $entry['custom'] ) && function_exists( 'insightweb_custom_row_status' ) && in_array( $state['state'], array( 'connected', 'error' ), true ) ) {
		// An added integration says what is true: its key check and its automatic reading, never a bare "Connected".
		$cs             = insightweb_custom_row_status( (string) preg_replace( '/^custom-/', '', (string) $entry['id'] ) );
		$state['label'] = $cs['label'];
		$state['tone']  = $cs['tone'];
		$state['note']  = $cs['note'];
	}
	$button = $state['button'];
	if ( $button && in_array( $button['kind'], array( 'install', 'activate', 'signin' ), true ) ) {
		$button['href'] = insightweb_conn_provider_url( $provider, $button['kind'] );
	}
	$line = $via_key ? __( 'Own key', 'insightweb' ) : (string) ( $provider['full'] ?? $provider['label'] );
	$custom = ! empty( $entry['custom'] ) && function_exists( 'insightweb_custom_edit_fields' ) ? insightweb_custom_edit_fields( (string) $entry['id'] ) : null;
	return array(
		'custom'   => null !== $custom,
		'edit'     => $custom,
		'id'       => (string) $entry['id'],
		'label'    => (string) $entry['label'],
		'icon'     => insightweb_conn_icon_url( (string) $entry['icon'] ),
		'provider' => $line,
		'keys'     => (array) $entry['keys'],
		'viaKey'   => (bool) $via_key,
		'summary'  => (string) $entry['summary'],
		'state'    => $state['state'],
		'status'   => $state['label'],
		'tone'     => $state['tone'],
		'note'     => $state['note'],
		'runs'     => insightweb_conn_run_lines( $entry ), // what the last runs asked for and got back, in words
		'last'     => $last ? wp_date( 'j M Y, H:i', $last ) : '',
		'button'   => $button,
		'canCheck' => in_array( $state['state'], array( 'connected', 'error' ), true ), // only a connected service can be checked (owner, 1 Dec 2026)
	);
}

/** All rows for the screen. */
function insightweb_conn_rows(): array {
	return array_values( array_map( 'insightweb_conn_row', insightweb_connections( true ) ) );
}

/** The bundled icons an owner can pick for an integration: name => url. Never a remote image. */
function insightweb_conn_icon_choices(): array {
	$out = array();
	foreach ( (array) glob( INSIGHTWEB_DIR . 'assets/admin/icons/*.svg' ) as $f ) {
		$name         = basename( $f, '.svg' );
		$out[ $name ] = insightweb_conn_icon_url( $name );
	}
	return $out;
}

/**
 * Icon URL: a file of assets/admin/icons/ shipped in this plugin (inline SVG files, never a remote image), or a URL on this site.
 *
 * @param string $icon File name or a URL.
 */
function insightweb_conn_icon_url( string $icon ): string {
	if ( preg_match( '#^https?://#i', $icon ) ) {
		return 0 === strpos( $icon, home_url() ) || 0 === strpos( $icon, content_url() ) ? $icon : plugins_url( 'assets/admin/icons/key.svg', INSIGHTWEB_DIR . 'insightweb.php' ); // not a remote image
	}
	$name = preg_replace( '/[^a-z0-9_-]/i', '', $icon );
	$file = INSIGHTWEB_DIR . 'assets/admin/icons/' . $name . '.svg';
	return plugins_url( 'assets/admin/icons/' . ( file_exists( $file ) ? $name : 'key' ) . '.svg', INSIGHTWEB_DIR . 'insightweb.php' );
}

/* ---------- Doing it ---------- */

/**
 * Keep the outcome of a Check for an added integration, so its row can say when the key last passed or failed. The
 * message never holds the key (the checks scrub it). Other services are not stored here.
 *
 * @param string     $id Connection id.
 * @param true|mixed $r  The check's result.
 */
function insightweb_conn_store_check( string $id, $r ): void {
	if ( ! defined( 'INSIGHTWEB_CHECKS_OPTION' ) ) {
		return;
	}
	$checks        = (array) get_option( INSIGHTWEB_CHECKS_OPTION, array() );
	$checks[ $id ] = array(
		'ok'      => true === $r,
		'message' => true === $r ? __( 'OK', 'insightweb' ) : (string) ( is_wp_error( $r ) ? $r->get_error_message() : '' ),
		'at'      => time(),
	);
	update_option( INSIGHTWEB_CHECKS_OPTION, $checks, false );
}

/**
 * Apply connect / disconnect / check for one connection. The caller has checked the nonce and capability.
 *
 * @param string $id     Connection id.
 * @param string $action connect | disconnect | check.
 * @return array|WP_Error { message, row, check? }
 */
function insightweb_conn_apply( string $id, string $action ) {
	$all = insightweb_connections();
	if ( ! isset( $all[ $id ] ) ) {
		return new WP_Error( 'insightweb_unknown_connection', __( 'Unknown service.', 'insightweb' ), array( 'status' => 404 ) );
	}
	$entry   = $all[ $id ];
	$message = '';
	$check   = null;
	if ( 'connect' === $action ) {
		insightweb_conn_set( $id, true );
		$message = __( 'Connected. It is read from the next scheduled run.', 'insightweb' );
	} elseif ( 'disconnect' === $action ) {
		insightweb_conn_set( $id, false );
		$message = __( 'Disconnected. Nothing new is read; the stored data is kept.', 'insightweb' );
		if ( 'key' === (string) $entry['provider'] && function_exists( 'insightweb_conn_key_names' ) && defined( 'INSIGHTWEB_KEYS_OPTION' ) ) { // a service read with a key: Disconnect removes the saved key too, so the row offers Save again
			$names = array_values(
				array_filter(
					insightweb_conn_key_names( $id, (array) $entry['keys'] ),
					fn( $n ) => 'insightweb' === insightweb_key_where( (string) $n )
				)
			);
			if ( $names ) {
				update_option( INSIGHTWEB_KEYS_OPTION, array( '__clear' => $names ), false );
				insightweb_conn_set( $id, true ); // with no key the row says "Needs a key"; saving one connects it again
				$message = __( 'Disconnected. The key is removed; the stored data is kept.', 'insightweb' );
			}
		}
	} elseif ( ! insightweb_conn_row( $entry )['canCheck'] ) { // a service that is not connected has nothing to check
		$check   = array(
			'ok'      => false,
			'message' => __( 'Not connected. Connect it first, then check it.', 'insightweb' ),
		);
		$message = $check['message'];
	} else {
		$r       = insightweb_conn_check( $entry );
			insightweb_conn_store_check( $id, $r );
		$check   = is_wp_error( $r ) ? array(
			'ok'      => false,
			'message' => $r->get_error_message(),
		) : array(
			'ok'      => true,
			'message' => __( 'OK', 'insightweb' ),
		);
		$message = $check['message'];
	}
	return array(
		'message' => $message,
		'check'   => $check,
		'row'     => insightweb_conn_row( $entry ),
	);
}

// The same, for a plain form post (no script): admin-post.php?action=insightweb_conn, nonce insightweb_conn.
add_action(
	'admin_post_insightweb_conn',
	function () {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		$id    = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$act   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$ok    = insightweb_conn_request_ok( $id, $act, (bool) wp_verify_nonce( $nonce, 'insightweb_conn' ), current_user_can( 'manage_options' ), array_keys( insightweb_connections() ) );
		if ( is_wp_error( $ok ) ) {
			wp_die( esc_html( $ok->get_error_message() ), '', array( 'response' => (int) ( $ok->get_error_data()['status'] ?? 403 ) ) );
		}
		$res = insightweb_conn_apply( $id, $act );
		if ( 'check' === $act && is_array( $res ) && is_array( $res['check'] ) ) {
			set_transient(
				'insightweb_conntest_' . get_current_user_id(),
				array(
					'id'      => $id,
					'ok'      => (bool) $res['check']['ok'],
					'message' => (string) $res['check']['message'],
				),
				60
			);
		}
		wp_safe_redirect( add_query_arg( 'connected', $id, insightweb_si_url( 'settings' ) ) . '#iw-conn' );
		exit;
	}
);

/* ---------- The Connections panel as plain WordPress admin HTML ---------- */

/** The Connections panel as HTML (one row per service, buttons only), for the Settings screen. */
/**
 * The Manage menu of a row: a details disclosure (works with scripts off). Items: Edit credentials, Import key file,
 * Disconnect, and for an added integration only, Remove integration (last, separated, asks first). Only the items
 * insightweb_conn_actions() offers for this row are written.
 *
 * @param array  $r    The row (insightweb_conn_row()).
 * @param array  $act  insightweb_conn_actions() for the row.
 * @param string $url  The admin-post URL.
 * @param string $nonce The hidden nonce fields of the connections form.
 * @param string $hid  The hidden id fields.
 */
function insightweb_conn_manage_html( array $r, array $act, string $url, string $nonce, string $hid ): string {
	if ( empty( $act['manage'] ) ) {
		return '';
	}
	$is_builtin = in_array( preg_replace( '/^custom-/', '', (string) $r['id'] ), array( 'openseo', 'treg', 'cloro-dev', 'open-serp', 'scrap', 'open-rush', 'pinterest', 'meta', 'openai', 'openai-conversion' ), true );
	$items = '';
	foreach ( (array) $act['menu'] as $m ) {
		switch ( (string) $m['id'] ) {
			case 'edit':
				// The key settings open inline (custom: the edit form; built-in: the key field, focused). No #row fragment here: after the load it would take the focus from that field.
				$href = ( ! empty( $r['custom'] ) && ! $is_builtin ) ? add_query_arg( 'iw_edit', (string) preg_replace( '/^custom-/', '', (string) $r['id'] ), insightweb_si_url( 'settings' ) ) : add_query_arg( 'iw_key', (string) $r['id'], insightweb_si_url( 'settings' ) );
				$items .= '<li role="none"><a role="menuitem" class="insightweb-menu__item" href="' . esc_url( $href ) . '">' . esc_html__( 'Edit credentials', 'insightweb' ) . '</a></li>';
				break;
			case 'import':
				$items .= '<li role="none"><a role="menuitem" class="insightweb-menu__item" href="' . esc_url( insightweb_import_url( (string) $r['id'] ) ) . '">' . esc_html__( 'Import key file', 'insightweb' ) . '</a></li>';
				break;
			case 'disconnect':
				$items .= '<li role="none"><form method="post" action="' . esc_url( $url ) . '">' . $nonce . $hid . '<button type="submit" role="menuitem" class="insightweb-menu__item" name="do" value="disconnect">' . esc_html__( 'Disconnect', 'insightweb' ) . '</button></form></li>';
				break;
			case 'remove':
				if ( $is_builtin ) {
					break;
				}
				// Remove asks on its own screen (a second explicit submit), so it does not depend on scripts.
				$items .= '<li role="none" class="insightweb-menu__danger"><a role="menuitem" class="insightweb-menu__item" href="' . esc_url( add_query_arg( 'iw_confirm', (string) preg_replace( '/^custom-/', '', (string) $r['id'] ), insightweb_si_url( 'settings' ) ) . '#iw-row-' . sanitize_html_class( (string) $r['id'] ) ) . '">' . insightweb_icon( 'delete' ) . ' ' . esc_html__( 'Remove integration', 'insightweb' ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the form is escaped where built.
				break;
		}
	}
	return '<details class="insightweb-manage"><summary class="insightweb-btn insightweb-btn--sm insightweb-btn--outline">' . esc_html__( 'Manage', 'insightweb' ) . '</summary><ul class="insightweb-menu" role="menu">' . $items . '</ul></details>';
}

/**
 * The right-hand usage block of a row: the credits left out of the stored total (a bar and "x / y left") and when the
 * integration was last checked. Only what is already stored is shown; a dash where nothing is.
 *
 * @param array $r The row (insightweb_conn_row()).
 */
function insightweb_conn_usage_html( array $r ): string {
	$left  = null;
	$total = null;
	$at    = 0;
	if ( ! empty( $r['custom'] ) ) {
		$slug = (string) preg_replace( '/^custom-/', '', (string) $r['id'] );
		$d    = function_exists( 'insightweb_custom_all' ) ? ( insightweb_custom_all()[ $slug ] ?? null ) : null;
		if ( $d && function_exists( 'insightweb_drv_specs' ) && isset( insightweb_drv_specs()[ (string) $d['kind'] ] ) && function_exists( 'insightweb_drv_state' ) ) {
			$st    = insightweb_drv_state( (string) $d['kind'], (string) $r['id'] );
			$left  = isset( $st['left'] ) && is_numeric( $st['left'] ) ? (float) $st['left'] : null;
			$total = isset( $st['total'] ) && is_numeric( $st['total'] ) && (float) $st['total'] > 0 ? (float) $st['total'] : null;
		}
		$checks = get_option( defined( 'INSIGHTWEB_CHECKS_OPTION' ) ? INSIGHTWEB_CHECKS_OPTION : 'insightweb_checks', array() );
		$at     = is_array( $checks ) ? (int) ( $checks[ $r['id'] ]['at'] ?? 0 ) : 0;
	}
	$u    = insightweb_conn_usage( $left, $total );
	$text = $u['known'] && null !== $total ? sprintf( /* translators: 1: credits left, 2: credits in the free tier. */ __( '%1$s / %2$s left', 'insightweb' ), number_format_i18n( (float) $left ), number_format_i18n( (float) $total ) ) : '';
	$bar  = null !== $u['pct'] ? '<progress class="insightweb-usage__bar" max="100" value="' . (int) $u['pct'] . '" aria-label="' . esc_attr( $text ) . '"></progress>' : '';
	$when = '';
	if ( $at ) {
		$when = sprintf( /* translators: %s: how long ago. */ __( 'Last checked %s ago', 'insightweb' ), human_time_diff( $at, time() ) );
	} elseif ( ! ( 'ok' === (string) ( $r['tone'] ?? '' ) && ( ! empty( $r['last'] ) || 'connected' === (string) ( $r['state'] ?? '' ) ) ) ) {
		$when = __( 'Not checked yet', 'insightweb' );
	}
	if ( '' === $text && '' === $bar && '' === $when ) {
		return '';
	}
	return '<div class="insightweb-row__usage">' . ( '' !== $text ? '<p class="insightweb-usage__text">' . esc_html( $text ) . '</p>' : '' ) . $bar . ( '' !== $when ? '<p class="insightweb-usage__checked">' . esc_html( $when ) . '</p>' : '' ) . '</div>';
}

/** The Remove confirmation of one added integration, shown in its row: a second, explicit submit. No script needed. */
function insightweb_conn_remove_confirm_html( string $slug, string $row_id ): string {
	return '<div class="iw-confirm"><p>' . esc_html__( 'Remove this integration and its saved key? This cannot be undone.', 'insightweb' ) . '</p><div class="iw-confirm__actions">'
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'insightweb_custom', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="insightweb_custom"><input type="hidden" name="do" value="remove"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">'
		. insightweb_btn( __( 'Remove integration', 'insightweb' ), 'delete', array( 'type' => 'submit', 'variant' => 'danger', 'size' => 'sm' ) ) . '</form>'
		. insightweb_btn( __( 'Cancel', 'insightweb' ), 'x', array( 'href' => insightweb_si_url( 'settings' ) . '#iw-row-' . sanitize_html_class( $row_id ), 'size' => 'sm' ) )
		. '</div></div>';
}

function insightweb_conn_html(): string {
	$url   = admin_url( 'admin-post.php' );
	$edit_slug    = isset( $_GET['iw_edit'] ) ? sanitize_key( wp_unslash( $_GET['iw_edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which row opens for editing.
	$confirm_slug = isset( $_GET['iw_confirm'] ) ? sanitize_key( wp_unslash( $_GET['iw_confirm'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which row asks to be removed.
	$key_focus    = isset( $_GET['iw_key'] ) ? sanitize_key( wp_unslash( $_GET['iw_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which key field to focus.
	$nonce = wp_nonce_field( 'insightweb_conn', '_wpnonce', true, false );
	$saved = isset( $_GET['iw_row'] ) ? insightweb_service_canon( sanitize_key( wp_unslash( $_GET['iw_row'] ) ) ) : ( isset( $_GET['connected'] ) ? insightweb_service_canon( sanitize_key( wp_unslash( $_GET['connected'] ) ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which row to mark.
	// The search box filters the rows on this page (assets/admin/insightweb-screen.js); with scripts off every row stays shown.
	$out   = ( function_exists( 'insightweb_reader_notice' ) ? insightweb_reader_notice() : '' ) . '<p class="iw-search"><label>' . esc_html__( 'Search integrations', 'insightweb' ) . '<input type="search" id="iw-search" autocomplete="off"></label> <span class="screen-reader-text" role="status" aria-live="polite" id="iw-search-count" data-one="%d integration shown" data-many="%d integrations shown" data-none="No integrations match"></span></p><ul class="insightweb-rows" id="iw-rows">';
	$primary_taken = false; // One primary action on the page: the first Install, Activate or Connect; the repeats are secondary.
	foreach ( insightweb_conn_rows() as $r ) {
		$detail = ! empty( $r['custom'] ) ? (string) $r['note'] : ( 'connected' === $r['state'] ? ( $r['last'] ? sprintf( /* translators: %s: date and time. */ __( 'Last data %s', 'insightweb' ), $r['last'] ) : __( 'No data yet. The first read is at the next run.', 'insightweb' ) ) : $r['note'] );
		$why    = function_exists( 'insightweb_icon_problem' ) ? insightweb_icon_problem( (string) $r['id'] ) : '';
		$desc   = trim( $r['provider'] . ' · ' . $r['summary'] . ( '' !== $detail ? ' · ' . $detail : '' ) . ( '' !== (string) ( $r['runs'] ?? '' ) ? ' · ' . $r['runs'] : '' ) . ( '' !== $why ? ' · ' . sprintf( /* translators: %s: reason the icon could not be fetched. */ __( 'Icon: %s', 'insightweb' ), $why ) : '' ), ' ·' );
		$icon   = 'connected' === $r['state'] ? 'success' : ( 'error' === $r['tone'] ? 'error' : ( 'warn' === $r['tone'] ? 'warning' : 'power' ) );
		$mark   = '' !== $saved && insightweb_service_canon( (string) $r['id'] ) === $saved;
		$out   .= '<li class="insightweb-row' . ( $mark ? ' insightweb-row--saved' : '' ) . '" id="iw-row-' . esc_attr( $r['id'] ) . '"><span class="insightweb-row__mark">' . insightweb_brand_chip_img( (string) $r['id'], (string) $r['label'], (string) $r['icon'] ) . '</span>';
		$out   .= '<div class="insightweb-row__main"><h3 class="insightweb-row__name">' . esc_html( $r['label'] ) . '</h3><p class="insightweb-row__desc" title="' . esc_attr( $desc ) . '">' . esc_html( $desc ) . '</p>' . ( function_exists( 'insightweb_drv_labels_html' ) ? insightweb_drv_labels_html( (string) $r['id'] ) : '' ) . ( function_exists( 'insightweb_meta_card_html' ) ? insightweb_meta_card_html( (string) $r['id'] ) : '' ) . ( function_exists( 'insightweb_pinterest_card_html' ) ? insightweb_pinterest_card_html( (string) $r['id'] ) : '' ) . ( function_exists( 'insightweb_openai_card_html' ) ? insightweb_openai_card_html( (string) $r['id'] ) : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the labels are escaped where they are built.
		$out   .= function_exists( 'insightweb_conn_key_form' ) ? insightweb_conn_key_form( (string) $r['id'], insightweb_conn_key_names( (string) $r['id'], (array) ( $r['keys'] ?? array() ) ), ! empty( $r['viaKey'] ), '' !== $key_focus && $key_focus === (string) $r['id'], (string) ( $r['tone'] ?? '' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the key form is escaped where it is built. An added integration has the same key area as the others.
		$out   .= '<div class="insightweb-row__status">' . insightweb_tone_pill( (string) $r['tone'], (string) $r['status'], $icon ) . insightweb_conn_usage_html( $r ) . '</div><div class="insightweb-row__actions">';
		$b      = $r['button'];
		$hid    = '<input type="hidden" name="action" value="insightweb_conn"><input type="hidden" name="id" value="' . esc_attr( $r['id'] ) . '">';
		if ( $b ) {
			if ( 'connect' === $b['kind'] ) { // Disconnect is in Manage (connected rows only).
				$out .= '<form method="post" action="' . esc_url( $url ) . '">' . $nonce . $hid . insightweb_btn( (string) $b['label'], 'plug', array( 'type' => 'submit', 'name' => 'do', 'value' => $b['kind'], 'variant' => insightweb_first_primary( $primary_taken ), 'size' => 'sm' ) ) . '</form>';
			} elseif ( 'keys' === $b['kind'] ) {
				$out .= ''; // The key form sits in this row (below); no separate button.
			} elseif ( ! empty( $b['href'] ) ) {
				$out .= insightweb_btn( (string) $b['label'], in_array( $b['kind'], array( 'install', 'activate' ), true ) ? 'download' : 'external-link', array( 'href' => $b['href'], 'variant' => insightweb_first_primary( $primary_taken ), 'size' => 'sm' ) );
			}
		}
		$act = insightweb_conn_actions( array( 'state' => (string) $r['state'], 'custom' => ! empty( $r['custom'] ), 'key_service' => ! empty( $r['viaKey'] ), 'can_import' => function_exists( 'insightweb_import_url' ) && ( ! empty( $r['viaKey'] ) || ! empty( $r['custom'] ) ) && ( 'ok' !== (string) $r['tone'] || ! empty( $r['custom'] ) ) ) );
		if ( $r['canCheck'] ) {
			$out .= '<form method="post" action="' . esc_url( $url ) . '">' . $nonce . $hid . insightweb_btn( __( 'Test', 'insightweb' ), 'test', array( 'type' => 'submit', 'name' => 'do', 'value' => 'check', 'size' => 'sm' ) ) . '</form>';
		}
		if ( function_exists( 'insightweb_icon_retry_button' ) ) { // only when this row's icon could not be fetched
			$out .= insightweb_icon_retry_button( (string) $r['id'] );
		}
		$out .= insightweb_conn_manage_html( $r, $act, $url, $nonce, $hid );
		$out .= '</div>';
		if ( 'alerts' === (string) $r['id'] && function_exists( 'insightweb_alerts_feeds_card_html' ) ) {
			$out .= insightweb_alerts_feeds_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		if ( 'ahrefs' === (string) $r['id'] && function_exists( 'insightweb_ahrefs_card_html' ) ) {
			$out .= insightweb_ahrefs_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		if ( 'semrush' === (string) $r['id'] && function_exists( 'insightweb_semrush_card_html' ) ) {
			$out .= insightweb_semrush_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		if ( $r['custom'] && function_exists( 'insightweb_reader_form' ) && ! ( function_exists( 'insightweb_drv_specs' ) && isset( insightweb_drv_specs()[ (string) ( $r['edit']['kind'] ?? '' ) ] ) || in_array( (string) ( $r['edit']['kind'] ?? '' ), array( 'meta', 'openai-ads', 'pinterest' ), true ) ) ) { // a kind with a driver reads by itself
			$out .= insightweb_reader_form( (string) preg_replace( '/^custom-/', '', (string) $r['id'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		// An added integration's edit form and Remove confirmation open inside its row.
		if ( ! empty( $r['custom'] ) ) {
			$slug = (string) preg_replace( '/^custom-/', '', (string) $r['id'] );
			if ( '' !== $edit_slug && $slug === $edit_slug ) {
				$out .= insightweb_custom_form_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
				$edit_placed = true;
			}
			if ( '' !== $confirm_slug && $slug === $confirm_slug ) {
				$out .= insightweb_conn_remove_confirm_html( $slug, (string) $r['id'] );
			}
		}
		$out .= '</li>';
	}
	if ( function_exists( 'insightweb_conn_other_key_rows_html' ) ) {
		$out .= insightweb_conn_other_key_rows_html( $key_focus ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	$out .= '</ul>';
	if ( empty( $edit_placed ) ) { // the Add form, unless an edit has opened in its row
		$out .= '<details class="insightweb-add-integration"><summary class="insightweb-btn insightweb-btn--sm insightweb-btn--outline">' .
			esc_html__( 'Add integration', 'insightweb' ) . '</summary>' .
			insightweb_custom_form_html() .
			'</details>';
	}
	return $out;
}

add_action(
	'admin_post_insightweb_custom',
	function () {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		$ok    = insightweb_custom_request_ok( (bool) wp_verify_nonce( $nonce, 'insightweb_custom' ), current_user_can( 'manage_options' ) );
		if ( is_wp_error( $ok ) ) {
			wp_die( esc_html( $ok->get_error_message() ), '', array( 'response' => 403 ) );
		}
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$msg  = insightweb_custom_handle( $do, $slug, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; every field is cleaned in insightweb_custom_handle().
		$to   = insightweb_si_url( 'settings' );
		if ( 0 === strpos( $msg, 'error:' ) ) {
			insightweb_custom_draft_set( wp_unslash( $_POST ), 'edit' === $do ? $slug : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; each field is cleaned there.
			$to = add_query_arg( 'iw_draft', '1', $to ); // the form opens again with what was typed (not the key)
			if ( 'edit' === $do && '' !== $slug ) {
				$to = add_query_arg( 'iw_edit', $slug, $to ); // the edit form reopens in its row
			}
		} elseif ( in_array( $msg, array( 'added', 'saved' ), true ) ) {
			$row = 'custom-' . ( 'edit' === $do ? $slug : insightweb_custom_slug( (string) ( wp_unslash( $_POST['label'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; reduced to a slug.
			$to  = add_query_arg( 'iw_row', $row, $to ); // that row is marked
		}
		wp_safe_redirect( add_query_arg( 'iw_conn', $msg, $to ) . '#iw-conn' );
		exit;
	}
);

add_action(
	'insightweb_si_settings_rows',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$m = isset( $_GET['iw_conn'] ) ? sanitize_text_field( wp_unslash( $_GET['iw_conn'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result message only.
		echo '<tr id="iw-conn"><th scope="row">' . esc_html__( 'Connections', 'insightweb' ) . '</th><td>';
		if ( '' !== $m ) {
			$bad   = 0 === strpos( $m, 'error:' );
			$texts = array(
				'removed' => __( 'Removed.', 'insightweb' ),
				'added'   => __( 'Saved.', 'insightweb' ),
				'saved'   => __( 'Saved.', 'insightweb' ),
			);
			echo '<div class="notice notice-' . ( $bad ? 'error' : 'success' ) . ' inline"' . ( $bad ? '' : ' data-insightweb-toast="success"' ) . '><p>' . esc_html( $bad ? rawurldecode( substr( $m, 6 ) ) : ( $texts[ $m ] ?? __( 'Saved.', 'insightweb' ) ) ) . '</p></div>';
		}
		$test = get_transient( 'insightweb_conntest_' . get_current_user_id() );
		if ( is_array( $test ) && isset( $_GET['connected'] ) && sanitize_key( wp_unslash( $_GET['connected'] ) ) === ( $test['id'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result message only.
			delete_transient( 'insightweb_conntest_' . get_current_user_id() );
			$label = (string) ( insightweb_connections()[ $test['id'] ]['label'] ?? $test['id'] );
			/* translators: 1: service name, 2: result of the test. */
			echo '<div class="notice notice-' . ( $test['ok'] ? 'success' : 'error' ) . ' inline"' . ( $test['ok'] ? ' data-insightweb-toast="success"' : '' ) . '><p>' . esc_html( sprintf( __( '%1$s: %2$s', 'insightweb' ), $label, (string) $test['message'] ) ) . '</p></div>';
		}
		echo function_exists( 'insightweb_si_cron_notice_html' ) ? insightweb_si_cron_notice_html() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<p class="description">' . esc_html__( 'Where the figures come from. Connect keeps reading a service every day; Disconnect pauses it and keeps what is stored.', 'insightweb' ) . '</p>';
		echo insightweb_conn_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
		if ( function_exists( 'insightweb_conn_methods' ) ) {
			$methods_map = insightweb_conn_methods();
			$prefs       = function_exists( 'insightweb_conn_method_prefs' ) ? insightweb_conn_method_prefs() : array();
			echo '<h3>' . esc_html__( 'Connection methods & fallback order', 'insightweb' ) . '</h3>';
			echo '<p class="description">' . esc_html__( 'Choose the preferred connection method for providers that support multiple auth paths. Existing stored credentials stay intact.', 'insightweb' ) . '</p>';
			echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
				. '<th scope="col">' . esc_html__( 'Provider', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Active method', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Fallback order', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Action', 'insightweb' ) . '</th>'
				. '</tr></thead><tbody>';
			foreach ( $methods_map as $pid => $meta ) {
				$first  = (string) ( $meta['methods'][0]['id'] ?? '' );
				$active = (string) ( $prefs[ $pid ] ?? $first );
				echo '<tr><td><strong>' . esc_html( (string) $meta['label'] ) . '</strong></td>'
					. '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="insightweb-actions iw-inline-form">'
					. '<input type="hidden" name="action" value="insightweb_conn_method">'
					. '<input type="hidden" name="provider" value="' . esc_attr( (string) $pid ) . '">'
					. wp_nonce_field( 'insightweb_conn_method', '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_nonce_field() returns escaped HTML.
					. '<select name="method" aria-label="' . esc_attr( sprintf( /* translators: %s: provider name. */ __( 'Method for %s', 'insightweb' ), (string) $meta['label'] ) ) . '">';
				foreach ( (array) $meta['methods'] as $m ) {
					$mid = (string) ( $m['id'] ?? '' );
					echo '<option value="' . esc_attr( $mid ) . '"' . selected( $active, $mid, false ) . '>' . esc_html( (string) ( $m['label'] ?? $mid ) ) . '</option>';
				}
				echo '</select></td>'
					. '<td><code>' . esc_html( (string) ( $meta['fallback'] ?? '' ) ) . '</code></td>'
					. '<td><button type="submit" class="button button-small">' . esc_html__( 'Save', 'insightweb' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table></div>';
		}
		if ( function_exists( 'insightweb_semrush_country' ) && function_exists( 'insightweb_semrush_device' ) ) {
			$sr_country = insightweb_semrush_country();
			$sr_device  = insightweb_semrush_device();
			echo '<h3>' . esc_html__( 'Semrush market & device', 'insightweb' ) . '</h3>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="iw-inline-form iw-inline-form--wrap">'
				. '<input type="hidden" name="action" value="insightweb_semrush_locale">'
				. wp_nonce_field( 'insightweb_semrush_locale', '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_nonce_field() returns escaped HTML.
				. '<label>' . esc_html__( 'Country (ISO-2)', 'insightweb' ) . ' '
				. '<input type="text" name="country" value="' . esc_attr( $sr_country ) . '" maxlength="2" pattern="[A-Za-z]{2}" class="small-text iw-text-lower" aria-label="' . esc_attr__( 'Semrush country code', 'insightweb' ) . '"></label>'
				. '<label>' . esc_html__( 'Device', 'insightweb' ) . ' '
				. '<select name="device" aria-label="' . esc_attr__( 'Semrush device', 'insightweb' ) . '">'
				. '<option value="desktop"' . selected( $sr_device, 'desktop', false ) . '>' . esc_html__( 'Desktop', 'insightweb' ) . '</option>'
				. '<option value="mobile"' . selected( $sr_device, 'mobile', false ) . '>' . esc_html__( 'Mobile', 'insightweb' ) . '</option>'
				. '</select></label>'
				. '<button type="submit" class="button button-small">' . esc_html__( 'Save', 'insightweb' ) . '</button>'
				. '</form>';
		}
		echo '</td></tr>';
	},
	1
);
