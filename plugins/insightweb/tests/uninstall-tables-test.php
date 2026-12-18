<?php
/**
 * Uninstall with "Delete this plugin's data" on drops every table InsightWeb creates: the list in uninstall.php matches
 * insightweb_si_table_names() (schema.php). The list had 'visits' (no such table) where it should name 'scores', so
 * wp_insightweb_scores was left behind (test report T20).
 *
 * Usage: php plugins/insightweb/tests/uninstall-tables-test.php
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

// The tables the install creates: the array returned by insightweb_si_table_names().
$schema = (string) file_get_contents( $root . '/includes/db/schema.php' );
preg_match( '/function insightweb_si_table_names\(\): array \{\s*return array\( ([^)]*) \);/', $schema, $m_schema );
$created = isset( $m_schema[1] ) ? array_map( fn( $s ) => trim( $s, " '" ), explode( ',', $m_schema[1] ) ) : array();
$check( count( $created ) >= 10, 'the install\'s table names are read from schema.php (' . count( $created ) . ')' );

// The tables uninstall.php drops when the data is deleted.
$uninstall = (string) file_get_contents( $root . '/includes/core/site-cleanup.php' ); // the clean-up moved here from uninstall.php.
preg_match( "/\\\$insightweb_tables = array_map\( fn\( \\\$t \) => \\\$wpdb->prefix \. 'insightweb_' \. \\\$t, array\( ([^)]*) \) \);/", $uninstall, $m_un );
$dropped = isset( $m_un[1] ) ? array_map( fn( $s ) => trim( $s, " '" ), explode( ',', $m_un[1] ) ) : array();
$check( count( $dropped ) >= 10, 'the uninstall drop list is read from uninstall.php (' . count( $dropped ) . ')' );

foreach ( $created as $t ) {
	$check( in_array( $t, $dropped, true ), "uninstall drops the table insightweb_{$t}" );
}
foreach ( $dropped as $t ) {
	$check( in_array( $t, $created, true ), "uninstall names only tables the install creates: {$t}" );
}

echo $failed ? "$failed failed\n" : "all ok\n";
exit( $failed ? 1 : 0 );
