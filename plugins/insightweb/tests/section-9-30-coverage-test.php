<?php
/**
 * Unit tests for Section 9.30 code coverage gaps (IW-01 GSC dims, IW-14 Semrush config, IW-03 PSI opportunities).
 *
 * Run: php plugins/insightweb/tests/section-9-30-coverage-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );

function add_action( $hook, $cb, $prio = 10, $args = 1 ) {}

require_once __DIR__ . '/../includes/integrations/search-console.php';
require_once __DIR__ . '/../includes/integrations/semrush-read.php';

$pass = 0;
$fail = 0;

function s930_assert( bool $ok, string $label ): void {
	global $pass, $fail;
	if ( $ok ) {
		echo "ok   {$label}\n";
		++$pass;
	} else {
		echo "FAIL {$label}\n";
		++$fail;
	}
}

// --- IW-01 GSC device & searchAppearance ---
$dev = insightweb_si_gsc_shape_device(
	array(
		array( 'keys' => array( 'mobile' ), 'clicks' => 12, 'impressions' => 200, 'position' => 6.45 ),
		array( 'keys' => array( 'DESKTOP' ), 'clicks' => 30, 'impressions' => 500, 'position' => 4.2 ),
		array( 'keys' => array( 'SMARTWATCH' ), 'clicks' => 99, 'impressions' => 999 ),
	)
);
s930_assert( 12 === ( $dev['MOBILE']['clicks'] ?? 0 ) && 30 === ( $dev['DESKTOP']['clicks'] ?? 0 ), 'IW-01 normalizes MOBILE and DESKTOP device rows' );
s930_assert( ! isset( $dev['SMARTWATCH'] ), 'IW-01 ignores unknown device keys' );

$app = insightweb_si_gsc_shape_search_appearance(
	array(
		array( 'keys' => array( 'RICH_RESULT' ), 'clicks' => 8, 'impressions' => 120, 'position' => 3.1 ),
		array( 'keys' => array( '' ), 'clicks' => 5, 'impressions' => 50 ),
	)
);
s930_assert( 8 === ( $app['RICH_RESULT']['clicks'] ?? 0 ) && 1 === count( $app ), 'IW-01 normalizes searchAppearance rows and drops empty keys' );

// --- IW-14 Semrush configurable country & device ---
s930_assert( 'in' === insightweb_semrush_country( 'IN' ), 'IW-14 accepts valid 2-letter Semrush country code' );
s930_assert( 'us' === insightweb_semrush_country( 'INVALID' ), 'IW-14 falls back to us for invalid Semrush country' );
s930_assert( 'mobile' === insightweb_semrush_device( 'mobile' ), 'IW-14 accepts mobile device type' );
s930_assert( 'desktop' === insightweb_semrush_device( 'tablet' ), 'IW-14 falls back to desktop for unsupported device type' );

// --- IW-03 PSI opportunities extractor (load pure function without WP hooks) ---
$psi_src = file_get_contents( __DIR__ . '/../includes/integrations/pagespeed.php' );
$pos     = strpos( $psi_src, 'function insightweb_psi_extract_opportunities' );
s930_assert( false !== $pos, 'IW-03 defines insightweb_psi_extract_opportunities()' );
if ( false !== $pos ) {
	eval( substr( $psi_src, $pos ) );
	$opps = insightweb_psi_extract_opportunities(
		array(
			'audits' => array(
				'render-blocking-resources' => array(
					'title'        => 'Eliminate render-blocking resources',
					'score'        => 0.4,
					'displayValue' => 'Potential savings of 350 ms',
					'details'      => array( 'type' => 'opportunity', 'overallSavingsMs' => 350 ),
				),
				'unused-css-rules' => array(
					'title'        => 'Reduce unused CSS',
					'score'        => 0.2,
					'displayValue' => 'Potential savings of 720 ms',
					'details'      => array( 'type' => 'opportunity', 'overallSavingsMs' => 720 ),
				),
				'passing-audit' => array(
					'title'   => 'Passing',
					'score'   => 1.0,
					'details' => array( 'type' => 'opportunity', 'overallSavingsMs' => 0 ),
				),
			),
		),
		2
	);
	s930_assert( 2 === count( $opps ), 'IW-03 keeps only actionable opportunities capped at limit' );
	s930_assert( 'unused-css-rules' === ( $opps[0]['id'] ?? '' ), 'IW-03 sorts opportunities by highest savings_ms first' );
	s930_assert( 720.0 === (float) ( $opps[0]['savings_ms'] ?? 0 ), 'IW-03 preserves numeric savings_ms' );
}

echo "\nTotal: {$pass} passed, {$fail} failed\n";
exit( $fail > 0 ? 1 : 0 );
