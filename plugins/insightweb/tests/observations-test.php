<?php
/**
 * Tests (no WordPress, no network) for the observations pass of the owner's review (Dec 2026). Each group is one fix:
 *
 * 1. Rising: a linked term's page and action are named after its keyword; a term with no keyword has no keyword figures.
 *
 * Loaded by tests/run.php (the runner's stubs and iw_check()).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	return; // Loaded by run.php only.
}

require_once dirname( __DIR__ ) . '/includes/functions/observations.php';

/* ---------- 1. Rising: a linked term's figures belong to its keyword ---------- */

$linked = insightweb_si_rising_keyword_view( array( 'kw_id' => 7, 'page' => '/guide/x/', 'action' => 'guide-update' ), 'stray dogs' );
iw_check( true === $linked['linked'] && 'stray dogs' === $linked['keyword'] && '/guide/x/' === $linked['page'], 'rising: a term linked to a keyword shows that keyword\'s page' );
iw_check( false !== strpos( $linked['page_note'], 'stray dogs' ) && false !== strpos( $linked['action_note'], 'stray dogs' ), 'rising: the page and the action of a linked term are labelled with the keyword\'s name' );

$free = insightweb_si_rising_keyword_view( array( 'kw_id' => 0, 'page' => '', 'action' => 'gap-page' ), '' );
iw_check( false === $free['linked'] && '' === $free['keyword'], 'rising: a term with no linked keyword has no keyword' );
iw_check( false !== strpos( $free['page_note'], 'No keyword linked' ) && false !== strpos( $free['action_note'], 'No keyword linked' ), 'rising: a term with no keyword says so in place of the keyword figures' );

$gone = insightweb_si_rising_keyword_view( array( 'kw_id' => 9, 'page' => '/x/', 'action' => '' ), '' );
iw_check( false === $gone['linked'], 'rising: a link to a keyword that no longer exists counts as no keyword' );

$title = insightweb_si_rising_keyword_view( array( 'kw_id' => 0, 'page' => '/news/title-match/', 'action' => 'news-explainer' ), '' );
iw_check( '/news/title-match/' === $title['page'] && false !== strpos( $title['page_note'], 'title' ), 'rising: a page found by its title is kept, and called a title match rather than a keyword page' );
