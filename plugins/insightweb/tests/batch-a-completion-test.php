<?php
/**
 * Regression tests for Batch A completion:
 * - B11 daily cron dry-run guard
 * - IW-21 / 14.5.4 Meta organic Graph API fetcher dry-run & missing-token guards
 * - O9 Phase 3b persistent recheck queue (enqueue, day_7/day_21 due logic, indexed stop)
 *
 * Run: php plugins/insightweb/tests/batch-a-completion-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );

function sanitize_key( $k ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) );
}

require_once __DIR__ . '/../includes/integrations/meta-organic.php';
require_once __DIR__ . '/../includes/functions/index-coverage.php';

$pass = 0;
$fail = 0;

function ba_assert( bool $ok, string $label ): void {
	global $pass, $fail;
	if ( $ok ) {
		echo "ok   {$label}\n";
		++$pass;
	} else {
		echo "FAIL {$label}\n";
		++$fail;
	}
}

// --- IW-21 / 14.5.4 Meta organic fetcher guards ---
$dry = insightweb_meta_organic_fetch( true );
ba_assert( true === ( $dry['ok'] ?? false ) && true === ( $dry['skipped'] ?? false ) && 'dry_run' === ( $dry['reason'] ?? '' ), 'meta organic dry-run skips HTTP and DB writes' );

$missing = insightweb_meta_organic_fetch( false );
ba_assert( false === ( $missing['ok'] ?? true ) && true === ( $missing['skipped'] ?? false ) && 'missing_page_token_or_id' === ( $missing['reason'] ?? '' ), 'meta organic skips cleanly without Page token/ID' );

// --- O9 Phase 3b recheck queue ---
$t0 = 1700000000;
$q  = insightweb_index_recheck_enqueue( array(), '/blog/sample/', $t0 );
ba_assert( isset( $q['/blog/sample/'] ), 'O9 recheck enqueue stores entry by path' );
ba_assert( $t0 + 7 * 86400 === $q['/blog/sample/']['day_7'], 'O9 recheck sets day_7 correctly' );
ba_assert( $t0 + 21 * 86400 === $q['/blog/sample/']['day_21'], 'O9 recheck sets day_21 correctly' );
ba_assert( 0 === count( insightweb_index_recheck_due( $q, $t0 + 3 * 86400 ) ), 'O9 recheck not due at day 3' );
ba_assert( 1 === count( insightweb_index_recheck_due( $q, $t0 + 7 * 86400 ) ), 'O9 recheck due at day 7' );

$q['/blog/sample/']['checked_at'] = $t0 + 7 * 86400;
ba_assert( 0 === count( insightweb_index_recheck_due( $q, $t0 + 10 * 86400 ) ), 'O9 recheck not due again at day 10 after day 7 check' );
ba_assert( 1 === count( insightweb_index_recheck_due( $q, $t0 + 21 * 86400 ) ), 'O9 recheck due again at day 21' );

$q['/blog/sample/']['verdict'] = 'indexed';
ba_assert( 1 === count( insightweb_index_recheck_due( $q, $t0 + 21 * 86400 ) ), 'O9 recheck still verifies day-7 indexed URL at day 21' );
$q['/blog/sample/']['checked_at'] = $t0 + 21 * 86400;
ba_assert( 0 === count( insightweb_index_recheck_due( $q, $t0 + 30 * 86400 ) ), 'O9 recheck stops after day-21 check completes' );

// Empty path ignored
$q2 = insightweb_index_recheck_enqueue( array(), '   ', $t0 );
ba_assert( 0 === count( $q2 ), 'O9 recheck ignores blank path' );

// --- Source-level wiring assertions ---
$sc_src = file_get_contents( __DIR__ . '/../includes/integrations/search-console.php' );
ba_assert( false !== strpos( $sc_src, 'insightweb_gsc_branded_daily' ), 'B11 registers daily cron hook' );
ba_assert( false !== strpos( $sc_src, 'function insightweb_si_gsc_branded_cron' ), 'B11 defines cron callback' );

$kw_src = file_get_contents( __DIR__ . '/../admin/tables/class-insightweb-keywords-table.php' );
ba_assert( false !== strpos( $kw_src, '$detail_link' ), 'Keywords table renders explicit inline Evidence link' );

$kwp_src = file_get_contents( __DIR__ . '/../admin/pages/keywords.php' );
ba_assert( false !== strpos( $kwp_src, 'insightweb_si_gsc_get_branded' ), 'Keywords page renders read-only B11 Branded vs Non-Branded card' );

echo "\nTotal: {$pass} passed, {$fail} failed\n";
exit( $fail > 0 ? 1 : 0 );
