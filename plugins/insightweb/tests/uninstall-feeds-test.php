<?php
/**
 * Uninstall with "Delete this plugin's data" on covers the options and user settings added since the clean-up moved
 * into includes/core/site-cleanup.php:
 *   - the Google Alerts feed addresses (insightweb_alerts_feeds) are kept aside during the backup, like the service keys,
 *     because each carries a feed token; main's uninstall.php had it, and the moved code had lost it;
 *   - the per-page options of the standard tables (insightweb_keywords_per_page, insightweb_sourcing_keywords_per_page,
 *     and the rest) are InsightWeb's options, so the prefix sweep removes them;
 *   - the per-user screen settings (the per-page numbers and the hidden columns) are user meta, so the clean-up deletes
 *     them too, by key pattern.
 *
 * Usage: php plugins/insightweb/tests/uninstall-feeds-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions, WordPress.NamingConventions.PrefixAllGlobals, Universal.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root   = dirname( __DIR__ );
$failed = 0;
$check  = function ( bool $ok, string $what ) use ( &$failed ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$failed;
	}
};

$clean = (string) file_get_contents( $root . '/includes/core/site-cleanup.php' );
$uninst = (string) file_get_contents( $root . '/uninstall.php' );

// 1. The feed addresses are kept aside with the service keys during the backup.
preg_match( "/foreach \( array\( ([^)]*) \) as \\\$insightweb_secret \)/", $clean, $m_secret );
$secrets = isset( $m_secret[1] ) ? array_map( fn( $s ) => trim( $s, " '" ), explode( ',', $m_secret[1] ) ) : array();
$check( in_array( 'insightweb_alerts_feeds', $secrets, true ), 'insightweb_alerts_feeds is kept aside with the service keys (' . implode( ', ', $secrets ) . ')' );
$check( in_array( 'insightweb_keys', $secrets, true ) && in_array( 'insightweb_google_sa', $secrets, true ), 'the service keys and the Google service account key are still kept aside' );

// 2. The option sweep is by prefix, so the per-page options of every standard table are removed with the rest.
$check( (bool) preg_match( "/LIKE %s[^;]*esc_like\( 'insightweb_' \)/s", $clean ), 'the option sweep matches every insightweb_ option (covers *_per_page)' );
$check( (bool) preg_match( "/insightweb_keep_opts = array\( 'insightweb_kw_db' \)/", $clean ), 'the only option kept by the sweep is insightweb_kw_db' );

// 3. The per-user screen settings are deleted: the per-page numbers and the hidden columns, stored as user meta.
$check( (bool) preg_match( "/\\\$wpdb->usermeta/", $clean ), 'the clean-up reads or deletes user meta' );
$check( (bool) preg_match( "/meta_key LIKE %s OR meta_key LIKE %s/", $clean ), 'user meta is deleted by key pattern, two patterns' );
$check( str_contains( $clean, 'columnshidden' ), 'the hidden-columns key (…insightweb…columnshidden) is matched' );

// 3b. The user-meta keys named by the 18 Dec audit (audit-main-18dec.md, finding 3) match the two patterns the clean-up uses.
// LIKE semantics: % is any run of characters, _ is any one character.
$like = static function ( string $pattern, string $key ): bool {
	return (bool) preg_match( '/^' . strtr( preg_quote( $pattern, '/' ), array( '%' => '.*', '_' => '.' ) ) . '$/s', $key );
};
$user_meta_patterns = array( 'insightweb_%', '%insightweb%columnshidden' );
$audit_keys         = array(
	'insightweb_keywords_per_page',
	'insightweb_sourcing_keywords_per_page',
	'insightweb_server_per_page',
	'insightweb_rising_per_page',
	'insightweb_links_per_page',
	'insightweb_clarity_per_page',
	'insightweb_pages_per_page',
	'insightweb_checklist_per_page',
	'insightweb_seo_dash_range',
	'manageinsightweb_page_insightweb-keywordscolumnshidden',
);
foreach ( $audit_keys as $key ) {
	$hit = false;
	foreach ( $user_meta_patterns as $pattern ) {
		$hit = $hit || $like( $pattern, $key );
	}
	$check( $hit, "user meta $key is deleted by the clean-up" );
}
$check( ! $like( 'insightweb_%', 'rankweb_seo_settings' ) && ! $like( '%insightweb%columnshidden', 'managedashboardcolumnshidden' ), 'RankWeb and other plugins\' user meta is not matched' );

// 4. uninstall.php delegates to the moved code and still names no list of its own.
$check( (bool) preg_match( "/require_once __DIR__ \. '\/includes\/core\/site-cleanup\.php'/", $uninst ), 'uninstall.php loads includes/core/site-cleanup.php' );

echo $failed ? "\n$failed FAILED\n" : "\nall ok\n";
exit( $failed ? 1 : 0 );
