<?php
/**
 * The plain run lines: what a source's last run asked for and what came back, in words, from the info that run logged.
 * One helper serves the Connections card and the run log, so a zero reads the same everywhere (live run logs, 12 Dec 2026:
 * "ok, rows 0" hid whether anything was asked). Presentation only: it reads what the run logged, and changes nothing.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a source's last run asked for and got back, in plain words; '' when the run logged nothing to say (a run from
 * before the counts, or a source with no line). Pure: the run's info in, the words out.
 *
 * @param string $src  Run-log key.
 * @param array  $info The run's info (insightweb_si_runs()[ $src ]['info']).
 */
function insightweb_si_run_words( string $src, array $info ): string {
	switch ( $src ) {
		case 'ga4':
			if ( ! isset( $info['reports'] ) ) {
				return '';
			}
			$r = (array) $info['reports'];
			/* translators: 1: days asked, 2: search rows, 3: AI-source rows, 4: organic rows, 5: referral and social rows. */
			return sprintf( _n( 'Asked GA4 for %1$d day, 4 reports a day: rows search %2$d, AI sources %3$d, organic %4$d, referrals and social %5$d.', 'Asked GA4 for %1$d days, 4 reports a day: rows search %2$d, AI sources %3$d, organic %4$d, referrals and social %5$d.', (int) ( $r['days'] ?? 0 ), 'insightweb' ), (int) ( $r['days'] ?? 0 ), (int) ( $r['search'] ?? 0 ), (int) ( $r['ai'] ?? 0 ), (int) ( $r['organic'] ?? 0 ), (int) ( $r['ref'] ?? 0 ) );

		case 'gsc_types':
			$days = count( array_unique( array_merge( array_keys( (array) ( $info['discover'] ?? array() ) ), array_keys( (array) ( $info['gnews'] ?? array() ) ) ) ) );
			if ( ! $days ) {
				return '';
			}
			$disc = array_sum( array_map( 'intval', (array) ( $info['discover'] ?? array() ) ) );
			$news = array_sum( array_map( 'intval', (array) ( $info['gnews'] ?? array() ) ) );
			/* translators: 1: days read, 2: Discover rows, 3: Google News rows. */
			$line = sprintf( _n( 'Asked Search Console for Discover and Google News on %1$d day: Discover %2$d rows, Google News %3$d rows.', 'Asked Search Console for Discover and Google News on %1$d days: Discover %2$d rows, Google News %3$d rows.', $days, 'insightweb' ), $days, $disc, $news );
			$skip = count( (array) ( $info['skipped'] ?? array() ) );
			if ( $skip ) {
				/* translators: %d: days not reached this run. */
				$line .= ' ' . sprintf( _n( '%d day was not reached this run.', '%d days were not reached this run.', $skip, 'insightweb' ), $skip );
			}
			return $line;

		case 'psi':
			if ( ! isset( $info['by'] ) || ! is_array( $info['by'] ) ) {
				return '';
			}
			$by = $info['by'];
			if ( ! array_sum( array_map( 'intval', $by ) ) ) {
				return __( 'No PageSpeed call worked this run.', 'insightweb' );
			}
			/* translators: 1: calls read by Site Kit, 2: calls read with the saved key. */
			$line = sprintf( __( 'Calls read by Site Kit %1$d, key %2$d', 'insightweb' ), (int) ( $by['site_kit'] ?? 0 ), (int) ( $by['key'] ?? 0 ) );
			if ( ! empty( $by['keyless'] ) ) {
				/* translators: %d: calls read without a key. */
				$line .= sprintf( __( ', keyless %d', 'insightweb' ), (int) $by['keyless'] );
			}
			return $line . '.';

		case 'bing_kw':
			if ( ! isset( $info['keywords'] ) ) {
				return '';
			}
			$k = (int) $info['keywords'];
			if ( ! empty( $info['covered'] ) ) {
				/* translators: %d: keywords in this month's list, all already covered. */
				return sprintf( _n( 'Not asked this run: this month\'s list of %d keyword is covered; the next pass is next month.', 'Not asked this run: this month\'s list of %d keywords is covered; the next pass is next month.', $k, 'insightweb' ), $k );
			}
			/* translators: 1: keywords asked, 2: rows read, 3: keywords left for this month. */
			return sprintf( _n( 'Asked Bing for %1$d keyword: %2$d rows; %3$d left for the next pass this month.', 'Asked Bing for %1$d keywords: %2$d rows; %3$d left for the next pass this month.', $k, 'insightweb' ), $k, (int) ( $info['rows'] ?? 0 ), (int) ( $info['left'] ?? 0 ) );

		case 'inspect':
			if ( ! isset( $info['rows'] ) ) {
				return '';
			}
			/* translators: 1: pages inspected, 2: pages not reached yet. */
			return sprintf( _n( 'Inspected %1$d page; %2$d not reached yet.', 'Inspected %1$d pages; %2$d not reached yet.', (int) $info['rows'], 'insightweb' ), (int) $info['rows'], (int) ( $info['left'] ?? 0 ) );

		case 'crawl-in':
		case 'crawl-out':
			if ( ! isset( $info['checks'] ) ) {
				return '';
			}
			/* translators: 1: checks run, 2: checks with problems. */
			return sprintf( _n( 'Ran %1$d check; %2$d problem.', 'Ran %1$d checks; %2$d problems.', (int) $info['checks'], 'insightweb' ), (int) $info['checks'], (int) ( $info['problems'] ?? 0 ) );

		case 'alerts':
			if ( ! isset( $info['rows'] ) ) {
				return '';
			}
			$read = (int) $info['rows'];
			$bad  = (int) ( $info['failed'] ?? 0 );
			/* translators: 1: links read, 2: links saved, 3: links that could not be saved. */
			return sprintf( _n( 'Read %1$d link; saved %2$d; %3$d could not be saved.', 'Read %1$d links; saved %2$d; %3$d could not be saved.', $read, 'insightweb' ), $read, $read - $bad, $bad );

		case 'clarity':
			if ( ! isset( $info['pages'], $info['devices'] ) ) {
				return '';
			}
			$pages = (int) $info['pages'];
			$devs  = (int) $info['devices'];
			$figs  = (int) ( $info['rows'] ?? 0 );
			if ( '' !== (string) ( $info['up_to'] ?? '' ) ) {
				/* translators: 1: pages read, 2: devices read, 3: the day read, 4: figures stored. */
				return sprintf( _n( 'Clarity: read %1$d page and %2$d device for %3$s; %4$d figures stored.', 'Clarity: read %1$d pages and %2$d devices for %3$s; %4$d figures stored.', $pages, 'insightweb' ), $pages, $devs, (string) $info['up_to'], $figs );
			}
			/* translators: 1: pages read, 2: devices read, 3: figures stored. */
			return sprintf( _n( 'Clarity: read %1$d page and %2$d device; %3$d figures stored.', 'Clarity: read %1$d pages and %2$d devices; %3$d figures stored.', $pages, 'insightweb' ), $pages, $devs, $figs );

		case 'glimpse':
			if ( ! isset( $info['keywords'] ) ) {
				return '';
			}
			$asked = (int) $info['keywords'];
			/* translators: 1: keywords asked, 2: answers that were empty, 3: figures stored. */
			return sprintf( _n( 'Asked Glimpse for %1$d keyword; %2$d came back empty; %3$d figures stored.', 'Asked Glimpse for %1$d keywords; %2$d came back empty; %3$d figures stored.', $asked, 'insightweb' ), $asked, (int) ( $info['empty'] ?? 0 ), (int) ( $info['rows'] ?? 0 ) );
	}
	// The rising sources: the Trends RSS feed's counts when it logged them, else the status the run recorded.
	if ( isset( $info['worker']['trending'] ) ) {
		$w = (array) $info['worker'];
		/* translators: 1: trending items read, 2: items kept, 3: items excluded by the filters. */
		return sprintf( _n( 'Read %1$d trending item; kept %2$d; excluded %3$d.', 'Read %1$d trending items; kept %2$d; excluded %3$d.', (int) $w['trending'], 'insightweb' ), (int) $w['trending'], (int) ( $w['kept'] ?? 0 ), (int) ( $w['excluded'] ?? 0 ) );
	}
	if ( ! isset( $info['status'] ) ) {
		return '';
	}
	switch ( (string) $info['status'] ) {
		case 'ok':
			/* translators: %d: terms kept. */
			return sprintf( _n( 'Kept %d term.', 'Kept %d terms.', (int) ( $info['rows'] ?? 0 ), 'insightweb' ), (int) ( $info['rows'] ?? 0 ) );
		case 'baseline':
			return __( 'The first run only recorded the usual level of each term; trending terms show from the next run.', 'insightweb' );
		case 'no rows':
			return __( 'Asked; no term passed the filters.', 'insightweb' );
	}
	return ''; // 'source failed': the error says it.
}
