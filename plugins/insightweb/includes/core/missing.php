<?php
/**
 * The words for a missing value. A file of its own so the REST, email and cron code can print them without the screen components.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a table cell or tile prints when it has no figure: words, never a bare dash (a dash is announced inconsistently by screen readers and reads as "zero or
 * unknown" to everyone else). One form per state (design audit, 18 Dec 2026):
 * not_yet = no figure stored or counted yet; not_applicable = the field does not apply to this row; none = the field exists and is empty; failed = it could not
 * be read (put the reason beside it); no_rise = a Trending growth of zero or less, the one dash kept, with text for screen readers. Zero is a number: print 0.
 * The words are safe to print and to put in plain text (email).
 *
 * @param string $state not_yet, not_applicable, none, failed or no_rise. Anything else is not_yet.
 */
function insightweb_missing( string $state ): string {
	switch ( $state ) {
		case 'not_applicable':
			return __( 'Not applicable', 'insightweb' );
		case 'none':
			return __( 'None', 'insightweb' );
		case 'failed':
			return __( 'Could not be read', 'insightweb' );
		case 'no_rise':
			return '–<span class="screen-reader-text">' . esc_html__( 'no rise', 'insightweb' ) . '</span>';
		default:
			return __( 'Not yet', 'insightweb' );
	}
}
