<?php
/**
 * Guard: the shipped files of insightweb (PHP strings, JSON and other data files, src/ and assets/ code, readme before the
 * changelog) hold no word of one site: animal welfare, India, Indian bodies and registers. A site's own data lives in
 * sites/<site>/insightweb/ and reaches the plugin through a filter. Comments, tests/, languages/, build/, CHANGELOG, PENDING and
 * the .md docs are not scanned. Shared scan: tests/lib/tenant-scan.php.
 *
 * Usage: php plugins/insightweb/tests/no-tenant-shipped-data-test.php
 */
require dirname( __DIR__, 3 ) . '/tests/lib/tenant-scan.php';
// The country-name list (ISO code to name) names every country, India among them: data of the world, not of one site.
kits_tenant_scan_run( 'insightweb', array( 'includes/insightweb-country.php' ) );
