<?php
/**
 * Animal Writes campaign events, skipped day and notes for InsightWeb. InsightWeb names none of these: it shows campaign
 * tables only when a site declares events through insightweb_campaign_events, skips days named through
 * insightweb_ga4_skip_days and shows notes given through insightweb_ga4_notes. Same figures and wording as InsightWeb
 * 1.4.x carried for this one site.
 *
 * @package animalwrites-site
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The campaign events: sessions with campaign_view, objection_sent and objection_confirmed on /campaigns/ pages. */
function aw_insightweb_campaign_events(): array {
	return array(
		'path_prefix' => '/campaigns/',
		'title'       => __( 'Campaigns by source (GA4, 28 days)', 'animalwrites-site' ),
		'rate_label'  => __( 'Confirm rate', 'animalwrites-site' ),
		'view'        => array(
			'event' => 'campaign_view',
			'label' => __( 'Sessions (viewed)', 'animalwrites-site' ),
		),
		'sent'        => array(
			'event' => 'objection_sent',
			'label' => __( 'Objections sent', 'animalwrites-site' ),
		),
		'confirmed'   => array(
			'event' => 'objection_confirmed',
			'label' => __( 'Confirmed', 'animalwrites-site' ),
		),
		'notes'       => array(
			'referrers' => __( 'All key events counts every GA4 key event in those sessions, so one letter can count twice (objection_sent and newsletter_optin). Objections sent and confirmed are the campaign events on campaign pages, 28 days, every campaign: judge a source by these.', 'animalwrites-site' ),
			'detail'    => __( 'Sent: the letter was opened in Gmail or the mail app, or copied (objection_sent). Confirmed: the person came back to the page and said "Yes, I sent it" (objection_confirmed). Someone who sends from the mail app and never comes back is sent but not confirmed, so the true number of letters lies between the two.', 'animalwrites-site' ),
			'campaigns' => __( 'Sessions (viewed), objections sent and confirmed: sessions with a campaign_view, and objection_sent and objection_confirmed events, on the campaign page, by the session\'s source, from every source. 22 Oct 2026 is left out (GA4 test events).', 'animalwrites-site' ),
		),
	);
}

add_filter( 'insightweb_campaign_events', 'aw_insightweb_campaign_events' );
add_filter( 'insightweb_ga4_skip_days', fn() => array( '2026-10-22' ) ); // GA4 test events (owner, 31 Oct 2026).
add_filter(
	'insightweb_ga4_notes',
	fn() => array(
		__( 'GA4 page views changed on 25 Oct 2026, when the site moved to one GA4 tag.', 'animalwrites-site' ),
	)
);
