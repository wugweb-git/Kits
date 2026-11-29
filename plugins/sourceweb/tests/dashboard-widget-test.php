<?php
/**
 * The WordPress Dashboard widget "SourceWeb" (includes/admin/dashboard-widget-model.php and dashboard-widget.php):
 * status, the AI and not-AI split, efficacy (a ratio, zero capacity, cron slots), failed jobs, the 7-day series with
 * gaps, and what the drawn HTML contains. WordPress is stubbed for the drawing only; the model needs none.
 *
 * Usage: php plugins/sourceweb/tests/dashboard-widget-test.php
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security, Squiz.Commenting, Generic.Files.OneObjectStructurePerFile -- a command-line test with stubs.

$fails = 0;
$count = 0;
function sourceweb_t( $ok, $what ) {
	global $fails, $count;
	++$count;
	if ( ! $ok ) {
		++$fails;
		fwrite( STDERR, "FAIL: $what\n" );
	}
}

// Stubs for the drawing.
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function esc_attr( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function esc_url( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function esc_html__( $s, $d = '' ) {
	return esc_html( $s );
}
function __( $s, $d = '' ) {
	return $s;
}
function _n( $a, $b, $n, $d = '' ) {
	return 1 === (int) $n ? $a : $b;
}
function number_format_i18n( $n, $dec = 0 ) {
	return number_format( (float) $n, $dec );
}
function admin_url( $p = '' ) {
	return 'https://example.test/wp-admin/' . $p;
}
function wp_date( $f, $t = null ) {
	return gmdate( $f, null === $t ? 1764000000 : (int) $t );
}
function current_user_can( $cap ) {
	return true;
}
function apply_filters( $tag, $value = null ) {
	return $value;
}
function do_action( $tag, ...$args ) {
	if ( 'sourceweb_dashboard_widget_after' === $tag ) {
		echo '<p class="extra-ran"></p>';
	}
}
function add_action() {}
function add_filter() {}
function sourceweb_sourcing_overview_link( $label, $url, $cap = '' ) {
	return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
}
const SOURCEWEB_DASH_JOB = 'sourceweb_dashboard_build';

require dirname( __DIR__ ) . '/includes/sourceweb-icons.php'; // the icons and the pill and button helpers the cards print
require dirname( __DIR__ ) . '/includes/admin/sourceweb-components.php';
require dirname( __DIR__ ) . '/includes/admin/dashboard-widget-model.php';
require dirname( __DIR__ ) . '/includes/admin/dashboard-widget.php';

// ---- status ----
sourceweb_t( 'stopped' === sourceweb_dash_status( array( 'reporting' => 0 ) )['state'], 'status: nothing has reported: stopped' );
sourceweb_t( 'stopped' === sourceweb_dash_status( array( 'reporting' => 3, 'stalled' => 3 ) )['state'], 'status: every reporting worker late or stuck: stopped' );
sourceweb_t( 'running' === sourceweb_dash_status( array( 'reporting' => 3, 'stalled' => 1 ) )['state'], 'status: one of three late: still running' );
sourceweb_t( 'paused' === sourceweb_dash_status( array( 'reporting' => 3, 'stalled' => 0, 'backoff' => 1, 'running' => 0 ) )['state'], 'status: waiting to retry and nothing running: paused' );
sourceweb_t( 'running' === sourceweb_dash_status( array( 'reporting' => 3, 'backoff' => 1, 'running' => 1 ) )['state'], 'status: a run in progress beats a back-off: running' );
sourceweb_t( 'stopped' === sourceweb_dash_status( array( 'reporting' => 2, 'stalled' => 2, 'backoff' => 2 ) )['state'], 'status: late beats back-off' );
sourceweb_t( 'stopped' === sourceweb_dash_status( array() )['state'], 'status: empty input is stopped, not an error' );
sourceweb_t( false !== strpos( sourceweb_dash_status( array( 'reporting' => 4, 'stalled' => 1 ) )['note'], '3 of 4' ), 'status: the note counts the workers on time' );

// ---- AI and not AI ----
$sp = sourceweb_dash_ai_split(
	array(
		array( 'ai' => 'relevance, summary' ),
		array( 'ai' => 'titles' ),
		array( 'ai' => '' ),
		array( 'ai' => '   ' ),
		array(),
		array( 'ai' => 'search', 'planned' => true ),
	)
);
sourceweb_t( 2 === $sp['ai'] && 3 === $sp['other'] && 5 === $sp['total'], 'split: two use AI, three do not, a planned worker is not counted' );
sourceweb_t( array( 'total' => 0, 'ai' => 0, 'other' => 0 ) === sourceweb_dash_ai_split( array() ), 'split: no workers is all zero' );

// ---- cron slots ----
$from = gmmktime( 0, 0, 0, 11, 21, 2026 );
$to   = gmmktime( 0, 0, 0, 11, 28, 2026 );
sourceweb_t( 7 === sourceweb_dash_cron_slots( array( '23 2 * * *' ), $from, $to ), 'slots: a daily cron fires 7 times in 7 days' );
sourceweb_t( 336 === sourceweb_dash_cron_slots( array( '7,37 * * * *' ), $from, $to ), 'slots: twice an hour for 7 days is 336' );
sourceweb_t( 56 === sourceweb_dash_cron_slots( array( '17 */6 * * *', '47 2-23/6 * * *' ), $from, $to ), 'slots: the two Sourcing lines give 8 a day (56)' );
sourceweb_t( 0 === sourceweb_dash_cron_slots( array( '23 2 * * *' ), $to, $from ), 'slots: an empty or backwards window is 0' );
sourceweb_t( 1 === sourceweb_dash_cron_slots( array( '0 9 * * 1' ), $from, $to ), 'slots: a weekly Monday cron fires once' );
sourceweb_t( 0 === sourceweb_dash_cron_slots( array( 'not a cron' ), $from, $to ), 'slots: a bad line counts nothing' );
sourceweb_t( 7 === sourceweb_dash_cron_slots( array( '23 2 * * *', '23 2 * * *' ), $from, $to ), 'slots: the same minute from two lines counts once' );

// ---- efficacy ----
$e = sourceweb_dash_efficacy( 45, 56 );
sourceweb_t( 80 === $e['pct'] && 45 === $e['output'] && 56 === $e['capacity'], 'efficacy: 45 of 56 is 80%' );
sourceweb_t( null === sourceweb_dash_efficacy( 0, 0 )['pct'], 'efficacy: zero capacity has no percentage (never a divide by zero, never 0% or 100%)' );
sourceweb_t( null === sourceweb_dash_efficacy( 5, 0 )['pct'] && 0 === sourceweb_dash_efficacy( 5, 0 )['output'], 'efficacy: output with no capacity is held at 0' );
sourceweb_t( 100 === sourceweb_dash_efficacy( 70, 56 )['pct'] && 56 === sourceweb_dash_efficacy( 70, 56 )['output'], 'efficacy: output above capacity is held at capacity' );
sourceweb_t( 0 === sourceweb_dash_efficacy( 0, 10 )['pct'], 'efficacy: nothing done with capacity is 0%' );
sourceweb_t( 0 === sourceweb_dash_efficacy( -3, 10 )['output'], 'efficacy: a negative output is held at 0' );

$now  = $to;
$runs = array();
for ( $i = 1; $i <= 7; $i++ ) { // a daily worker: seven days of reports, one missed, one by hand
	$runs[ $i ] = array(
		'started' => $now - $i * 86400 + 2 * 3600 + 24 * 60,
		'result'  => 4 === $i ? 'failed' : 'success',
		'event'   => 'schedule',
	);
}
$runs[8] = array( 'started' => $now - 3600, 'result' => 'success', 'event' => 'workflow_dispatch' );
$w       = sourceweb_dash_worker_efficacy( array( '23 2 * * *' ), $runs, $now );
sourceweb_t( 7 === $w['capacity'] && 6 === $w['output'], 'worker efficacy: 6 successful scheduled runs of 7 slots; the hand run and the failure are not output (got ' . $w['output'] . ' of ' . $w['capacity'] . ')' );
sourceweb_t( array( 'output' => 0, 'capacity' => 0 ) === sourceweb_dash_worker_efficacy( array(), $runs, $now ), 'worker efficacy: a worker with no schedule has nothing to measure' );
sourceweb_t( array( 'output' => 0, 'capacity' => 0 ) === sourceweb_dash_worker_efficacy( array( '23 2 * * *' ), array(), $now ), 'worker efficacy: a worker that never reported is not a miss' );
$young = sourceweb_dash_worker_efficacy( array( '23 2 * * *' ), array( array( 'started' => $now - 2 * 86400 + 2 * 3600 + 24 * 60, 'result' => 'success', 'event' => 'schedule' ) ), $now );
sourceweb_t( 2 === $young['capacity'] && 1 === $young['output'], 'worker efficacy: the window opens at the first report, not 7 days back (got ' . $young['output'] . ' of ' . $young['capacity'] . ')' );

// ---- failed jobs ----
$f = sourceweb_dash_failures(
	array(
		'Sourcing workers' => array(
			array( 'started' => $now - 86400, 'ended' => $now - 86400 + 60, 'result' => 'failed' ),
			array( 'started' => $now - 3 * 86400, 'ended' => $now - 3 * 86400 + 60, 'result' => 'cancelled' ),
			array( 'started' => $now - 20 * 86400, 'ended' => $now - 20 * 86400 + 60, 'result' => 'failed' ),
			array( 'started' => $now - 3600, 'result' => 'success' ),
		),
		'Sources sync'     => array(
			array( 'started' => $now - 2 * 3600, 'ended' => $now - 2 * 3600 + 30, 'result' => 'failed' ),
			array( 'started' => $now - 100, 'result' => 'skipped' ),
		),
	),
	$now
);
sourceweb_t( 3 === $f['count'], 'failures: three in the last 7 days; the 20-day-old one, the success and the skip are not counted (got ' . $f['count'] . ')' );
sourceweb_t( 'Sources sync' === $f['worker'] && $now - 2 * 3600 + 30 === $f['latest'], 'failures: the latest one names its worker and the time it ended' );
sourceweb_t( array( 'count' => 0, 'latest' => 0, 'worker' => '' ) === sourceweb_dash_failures( array(), $now ), 'failures: none gives zero and no time' );

// ---- the 7 days ----
$log = array(
	'2026-11-22' => array( 'new' => 4 ),
	'2026-11-23' => array( 'new' => 0 ),
	'2026-11-25' => array( 'new' => 9, 'published' => 2 ),
	'2026-11-28' => array( 'new' => 3 ),
	'2026-11-10' => array( 'new' => 99 ),
);
$wk = sourceweb_dash_week( $log, '2026-11-28' );
sourceweb_t( 7 === count( $wk ) && '22 Nov' === array_key_first( $wk ) && '28 Nov' === array_key_last( $wk ), 'week: seven days, oldest first, ending today' );
sourceweb_t( 4 === $wk['22 Nov'] && 0 === $wk['23 Nov'] && null === $wk['24 Nov'] && 9 === $wk['25 Nov'] && null === $wk['26 Nov'] && null === $wk['27 Nov'] && 3 === $wk['28 Nov'], 'week: a counted zero stays 0, a day with no row is a gap (null)' );
sourceweb_t( ! in_array( 99, $wk, true ), 'week: a day outside the window is not used' );
sourceweb_t( array_fill_keys( array_keys( $wk ), null ) === sourceweb_dash_week( array(), '2026-11-28' ), 'week: an empty log is seven gaps' );
sourceweb_t( null === sourceweb_dash_week( array( '2026-11-28' => array( 'review' => 5 ) ), '2026-11-28' )['28 Nov'], 'week: a row without the new count is a gap' );
sourceweb_t( 3 === count( sourceweb_dash_week( $log, '2026-11-28', 3 ) ), 'week: the length can be changed' );

// ---- the whole build ----
$b = sourceweb_dash_widget_build(
	array(
		'now'            => $now,
		'today'          => '2026-11-28',
		'status'         => array( 'reporting' => 2, 'stalled' => 0 ),
		'workers'        => array( array( 'ai' => 'summary' ), array( 'ai' => '' ) ),
		'output'         => 3,
		'capacity'       => 4,
		'runs_by_worker' => array(),
		'log'            => $log,
		'reported'       => true,
	)
);
sourceweb_t( 'running' === $b['status']['state'] && 1 === $b['workers']['ai'] && 75 === $b['efficacy']['pct'] && 0 === $b['failures']['count'] && 7 === count( $b['week'] ), 'build: the parts come together' );

// ---- the drawing ----
$bars = sourceweb_dash_bars( $b['week'], 'Items fetched per day, last 7 days', true, 'Items fetched' );
sourceweb_t( 3 === substr_count( $bars, '<path' ), 'bars: a bar for 22, 25 and 28 Nov; 23 Nov is a counted zero, so no bar: ' . substr_count( $bars, '<path' ) );
sourceweb_t( 3 === substr_count( $bars, 'class="sourceweb-dash-gap"' ), 'bars: a gap mark for 24, 26 and 27 Nov, the days with no count' );
sourceweb_t( false !== strpos( $bars, 'no count recorded' ) && false !== strpos( $bars, '–' ), 'bars: gaps are said in words and in the table' );
sourceweb_t( false !== strpos( $bars, 'aria-label=' ) && false !== strpos( $bars, '<table' ), 'bars: one sentence for screen readers and a table of the figures' );
sourceweb_t( '' === sourceweb_dash_bars( array(), 'x' ), 'bars: nothing to draw gives nothing' );
$two = sourceweb_dash_bars( array( 'Scheduled' => 56, 'Completed' => 45 ), 'Runs' );
sourceweb_t( false !== strpos( $two, '>Scheduled<' ) && false !== strpos( $two, '>Completed<' ), 'bars: a chart of up to three bars names each bar' );
$zero = sourceweb_dash_bars( array( 'A' => 0, 'B' => 0 ), 'Zero' );
sourceweb_t( 0 === substr_count( $zero, '<path' ), 'bars: all zero draws no bar and does not divide by zero' );
$evil = sourceweb_dash_cards( array( array( 'label' => '<b>x</b>', 'value' => '"><script>', 'sub' => '<i>', 'href' => 'https://example.test/?a=1&b=2' ) ) );
sourceweb_t( false === strpos( $evil, '<a ' ), 'cards: a number is never a link, even with an href' );
sourceweb_t( false === strpos( $evil, '<script' ) && false === strpos( $evil, '<b>' ) && false === strpos( $evil, '<i>' ), 'cards: label, value and sub are escaped' );

$html = sourceweb_dash_widget_html( $b );
sourceweb_t( false !== strpos( $html, 'Running' ) && false !== strpos( $html, '1 use AI, 1 do not' ), 'html: the status and the AI split are on the page' );
sourceweb_t( false !== strpos( $html, '3 of 4 scheduled runs' ) && false !== strpos( $html, '75%' ), 'html: efficacy says what it counts' );
sourceweb_t( false === strpos( $html, 'No job failed' ) && false === strpos( $html, 'sourceweb-dash-fail' ), 'html: no failure shows nothing (no "no failure" filler)' );
sourceweb_t( false === strpos( $html, '<a href' ) && 2 === substr_count( $html, 'class="sourceweb-btn' ), 'html: figures are never links; buttons only (Open workers, Open SourceWeb)' );
sourceweb_t( false !== strpos( $html, 'extra-ran' ), 'html: the extension action runs' );

$bad            = $b;
$bad['status']  = sourceweb_dash_status( array( 'reporting' => 2, 'stalled' => 2 ) );
$bad['failures'] = array( 'count' => 2, 'latest' => $now, 'worker' => 'Sourcing workers' );
$html2          = sourceweb_dash_widget_html( $bad );
sourceweb_t( false !== strpos( $html2, 'Stopped' ) && false !== strpos( $html2, 'Not working' ), 'html: a stopped status is said in words' );
sourceweb_t( false !== strpos( $html2, '2 jobs failed in the last 7 days. The latest was Sourcing workers, on 28 Nov' ), 'html: a failure says how many and when the latest was' );

$none = $b;
$none['efficacy'] = sourceweb_dash_efficacy( 0, 0 );
$none['reported'] = false;
$h3 = sourceweb_dash_widget_html( $none );
sourceweb_t( false === strpos( $h3, 'Nothing to measure' ) && false === strpos( $h3, 'Efficacy' ) && false === strpos( $h3, 'NAN' ) && false === strpos( $h3, 'No job failed' ), 'html: zero capacity shows no efficacy block, and no "no failure" claim' );
sourceweb_t( false === strpos( $h3, 'Status' ), 'html: no worker has reported, so no Status card' );

// Nothing set up: one short line and one button, no cards, no chart, no headings.
$empty = sourceweb_dash_widget_build( array( 'now' => $now, 'today' => '2026-11-28' ) );
$he    = sourceweb_dash_widget_html( $empty );
sourceweb_t( false !== strpos( $he, 'No workers are set up yet.' ), 'empty: one short setup line' );
sourceweb_t( 1 === substr_count( $he, '<a ' ) && 1 === substr_count( $he, 'class="sourceweb-btn' ) && false !== strpos( $he, 'page=sourceweb-sourcing&amp;tab=workers' ), 'empty: exactly one button, to the workers screen' );
foreach ( array( 'sourceweb-dash-cards', 'sourceweb-dash-card', '<figure', '<h3', 'Stopped', 'Not working', 'Workers</', 'Efficacy', 'Nothing to measure', 'Work done' ) as $gone ) {
	sourceweb_t( false === strpos( $he, $gone ), 'empty: no "' . $gone . '"' );
}
// A failed job keeps the widget visible even with no worker listed.
$failed             = $empty;
$failed['failures'] = array( 'count' => 1, 'latest' => $now, 'worker' => 'Sources sync' );
$hf                 = sourceweb_dash_widget_html( $failed );
sourceweb_t( false !== strpos( $hf, '1 job failed' ) && false === strpos( $hf, 'No workers are set up yet.' ), 'failure: a failed job is shown, not hidden by the empty prompt' );
// Workers set up, nothing reported or fetched yet: the Workers card only (non-zero), no Status, no chart.
$cfg = sourceweb_dash_widget_build( array( 'now' => $now, 'today' => '2026-11-28', 'workers' => array( array( 'ai' => '' ) ) ) );
$hc  = sourceweb_dash_widget_html( $cfg );
sourceweb_t( 1 === substr_count( $hc, 'class="sourceweb-dash-card"' ) && false !== strpos( $hc, 'Workers' ) && false === strpos( $hc, 'Status' ) && false === strpos( $hc, '<figure' ), 'non-zero: only the Workers card' );

// ---- wiring ----
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/admin/dashboard-widget.php' );
sourceweb_t( false !== strpos( $src, "'sourceweb_dashboard'" ) && false !== strpos( $src, 'wp_add_dashboard_widget' ) && false !== strpos( $src, 'current_user_can( sourceweb_dash_widget_cap() )' ), 'wiring: the widget is sourceweb_dashboard, behind the menu capability' );
sourceweb_t( ! preg_match( '/wp_remote_|file_get_contents\(\s*[\'"]http|curl_/', $src ), 'wiring: no outside request' );
sourceweb_t( ! preg_match( '/' . 'kits' . '_dash_|' . 'KITS' . '_CORE|function_exists\(\s*[\'"]' . 'kits' . '_/', $src . (string) file_get_contents( dirname( __DIR__ ) . '/includes/admin/dashboard-widget-model.php' ) ), 'wiring: no function or constant of a shared core plugin' );
$main = (string) file_get_contents( dirname( __DIR__ ) . '/sourceweb.php' );
sourceweb_t( false !== strpos( $main, 'includes/admin/dashboard-widget.php' ) && strpos( $main, 'dashboard-widget-model.php' ) < strpos( $main, 'includes/admin/dashboard-widget.php' ), 'wiring: sourceweb.php loads the model, then the widget' );
sourceweb_t( false !== strpos( $src, 'SOURCEWEB_DASH_WIDGET_CACHE' ) && false !== strpos( $src, '10 * MINUTE_IN_SECONDS' ), 'wiring: the figures are kept in a transient' );

echo ( $fails ? "FAILED: $fails of $count\n" : "OK: $count checks\n" );
exit( $fails ? 1 : 0 );
