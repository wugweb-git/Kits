<?php
/**
 * Accessible names, roles and heading order in InsightWeb's own markup (18 Dec 2026, from a read of the accessibility tree of the bar,
 * Overview, Keywords, Trending and Pages at 1440 and 375 px; a tree read, not a pass with a real screen reader):
 * 1. The wordmark link is named "InsightWeb" (it read "insight web", which a voice command for the visible word would miss: WCAG 2.5.3).
 * 2. A data table with no caption gets its region's name as its own accessible name (it was announced as an unnamed table: WCAG 1.3.1, 4.1.2).
 * 3. A group of radios is named: the paste form's "What it is" fieldset is labelled by its visible label (WCAG 1.3.1, 3.3.2).
 * 4. Job names on Overview are h3 under the box's h2, not h4 (no skipped level: WCAG 1.3.1, 2.4.6).
 *
 * Usage: php plugins/insightweb/tests/a11y-names-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const INSIGHTWEB_SI_SLUG = 'insightweb';
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s ) { return $s; }
function esc_attr__( $s ) { return $s; }
function esc_url( $s ) { return $s; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function apply_filters( $t, $v ) { return $v; }
function add_filter() {}
function add_action() {}
function insightweb_icon( $n ) { return '<svg class="insightweb-ico"></svg>'; }
require dirname( __DIR__ ) . '/admin/components.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$nav = (string) file_get_contents( dirname( __DIR__ ) . '/admin/tab-nav.php' );
t( false !== strpos( $nav, "insightweb-topnav__brand\" href=\"' . esc_url( insightweb_si_url( 'overview' ) ) . '\" aria-label=\"InsightWeb\"" ), 'the wordmark link is named InsightWeb' );

$out = insightweb_wrap_tables( '<h2>Alpha list</h2><table class="wp-list-table"><tr><td>1</td></tr></table><h2>Beta</h2><table class="x"><caption class="screen-reader-text">Own caption</caption><tr><td>2</td></tr></table><table role="presentation"><tr><td>layout</td></tr></table>' );
t( 1 === preg_match( '#<div class="insightweb-table-wrap" tabindex="0" role="region" aria-label="Alpha list"><table class="wp-list-table" aria-label="Alpha list">#', $out ), 'a table with no caption is named after its region' );
t( 1 === preg_match( '#aria-label="Beta"><table class="x"><caption#', $out ), 'a table that has a caption keeps it and gets no second name' );
t( false !== strpos( $out, '<table role="presentation">' ) && 1 === substr_count( $out, 'role="presentation"' ), 'a layout table is left alone' );
t( 2 === substr_count( insightweb_wrap_tables( '<h2>Same</h2><table class="a"><tr><td>1</td></tr></table><table class="b"><tr><td>2</td></tr></table>' ), 'aria-label="Same' ), 'a second table under one heading is numbered, region and table the same' );

$f = insightweb_field( '', 'What it is', '<fieldset class="c"></fieldset>', '', 'insightweb-paste-kind-label' );
t( false !== strpos( $f, '<span class="insightweb-label" id="insightweb-paste-kind-label">What it is</span>' ), 'a label without a control gets an id when one is passed' );
t( false === strpos( insightweb_field( 'x', 'L', '<input id="x">' ), ' id="insightweb-' ), 'a field with a control is unchanged' );
$page = (string) file_get_contents( dirname( __DIR__ ) . '/admin/pages/rising.php' );
t( false !== strpos( $page, 'insightweb-choices insightweb-choices--aligned" aria-labelledby="insightweb-paste-kind-label">' ) && false !== strpos( $page, "'insightweb-paste-kind-label' )" ), 'the paste form\'s radio group is labelled by its visible label' );

$sched = (string) file_get_contents( dirname( __DIR__ ) . '/admin/sections/settings/schedule.php' );
t( false !== strpos( $sched, '<h3 class="insightweb-row__name">\' . esc_html( $r[\'job\'] )' ) && false === strpos( $sched, '<h4 class="insightweb-row__name">' ), 'a job\'s name is an h3 (the box above it is an h2)' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
