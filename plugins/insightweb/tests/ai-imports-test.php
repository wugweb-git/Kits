<?php
/**
 * Tests (no WordPress) for the AI imports: citations and the prompt panel read from any source by column names, the
 * reasons for rows that cannot be stored, detection, and the preview's counts.
 *
 * Usage: php plugins/insightweb/tests/ai-imports-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['flt'] = array();
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function add_action() {}
function add_filter( $h, $cb ) { $GLOBALS['flt'][ $h ][] = $cb; }
function apply_filters( $h, $v, ...$a ) { foreach ( $GLOBALS['flt'][ $h ] ?? array() as $cb ) { $v = $cb( $v, ...$a ); } return $v; }
function get_option( $n, $d = false ) { return 'permalink_structure' === $n ? '/%postname%/' : $d; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? 1764374400 ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function esc_url_raw( $u ) { return (string) $u; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
if ( ! function_exists( 'insightweb_si_norm' ) ) { function insightweb_si_norm( $s ) { return strtolower( trim( (string) $s ) ); } }
require dirname( __DIR__ ) . '/includes/db/keyword-records.php';
require dirname( __DIR__ ) . '/includes/imports/imports.php';
require dirname( __DIR__ ) . '/includes/imports/ai-imports.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$kinds = insightweb_si_import_kinds();
chk( isset( $kinds['ai_citations'], $kinds['prompt_panel'] ), 'both AI kinds are on the Import screen' );

$cite = "Date,Cited URL,Grounding query,Platform,Citations\n2026-11-20,https://www.example.test/guide,how to start,Copilot,4\n2026-11-21,/guide/,best way,Microsoft Copilot,2\n2026-11-21,https://other.test/x,q,Copilot,9\nnot a date,/a/,q,Copilot,1\n2026-11,https://example.test/b/,q,,lots\n";
$r    = insightweb_si_ai_read( 'ai_citations', $cite );
chk( '' === $r['error'] && 5 === count( $r['recs'] ), 'citations: every row is read' );
chk( '/guide/' === $r['recs'][0]['term'] && '/guide/' === $r['recs'][1]['term'] && 4.0 === $r['recs'][0]['value'] && 'how to start' === $r['recs'][0]['txt'], 'citations: a full URL and a path give the same page, with its count and query' );
chk( 'copilot' === $r['recs'][0]['extra']['engine'] && 'microsoft-copilot' === $r['recs'][1]['extra']['engine'], 'citations: the engine becomes a short key' );
chk( '' !== $r['recs'][2]['why'] && '' !== $r['recs'][3]['why'] && '' !== $r['recs'][4]['why'], 'citations: another site, a bad date and a count in words are skipped with the reason' );
chk( 'Page' === array_search( 'cited url', $r['cols'], true ) && 'Citations' === array_search( 'citations', $r['cols'], true ), 'citations: says which column was used for what' );
chk( '' !== insightweb_si_ai_read( 'ai_citations', "Query,Count\nq,1\n" )['error'], 'citations: no page column is an error in plain words' );

$panel = "Checked on,Prompt,Engine,Mentioned,Position,Sources\n2026-11-02,best tool for x,ChatGPT,yes,2,https://example.test/tool https://rival.test/\n2026-11-02,cheap x,Perplexity,no,,\n2026-11-02,,Gemini,yes,1,\n2026-11-02,x near me,Gemini,maybe,,\n";
$p     = insightweb_si_ai_read( 'prompt_panel', $panel );
chk( '' === $p['error'] && 4 === count( $p['recs'] ), 'panel: every row is read' );
chk( 1.0 === $p['recs'][0]['value'] && 2.0 === $p['recs'][0]['extra']['pos'] && '/tool/' === $p['recs'][0]['extra']['page'] && 'chatgpt' === $p['recs'][0]['extra']['engine'], 'panel: mentioned, position and the first cited page of this site' );
chk( 0.0 === $p['recs'][1]['value'] && '' === $p['recs'][1]['why'] && '' === $p['recs'][1]['extra']['page'], 'panel: not mentioned is a row too' );
chk( '' !== $p['recs'][2]['why'] && '' !== $p['recs'][3]['why'], 'panel: no prompt, or a Mentioned that is not yes or no, is skipped with the reason' );
chk( '' !== insightweb_si_ai_read( 'prompt_panel', "Prompt,Engine\nx,y\n" )['error'], 'panel: no Mentioned column is an error in plain words' );

chk( 'ai_citations' === insightweb_si_import_detect( $cite )['kind'], 'detect: a citations column means AI citations' );
chk( 'prompt_panel' === insightweb_si_import_detect( $panel )['kind'], 'detect: prompt and Mentioned columns mean a prompt panel' );
chk( 'kp' === insightweb_si_import_detect( "Keyword,Volume\nbuy,100\n" )['kind'], 'detect: other files are still read as before' );

$pv = insightweb_si_import_preview( 'ai_citations', $cite, array() );
chk( '' === $pv['error'] && 5 === $pv['total'] && 2 === $pv['known'] && 3 === $pv['skipped'] && 0 === $pv['fresh'], 'preview: rows to store and skipped rows, and no new keywords' );

echo $fail ? "FAILED\n" : "All passed\n";
exit( $fail ? 1 : 0 );
