<?php
/**
 * The Skills tab: one plain list of everything InsightWeb does by itself or when asked, written for the owner: what exactly
 * happens, why, when it runs, what it reads, what it stores, and whether anything leaves the site. It documents; it runs
 * nothing and sends nothing. The entries are written by hand from the code (the "code" line names the file), so they are
 * the place to correct when behaviour changes. Add, change or remove entries with the filter insightweb_skills; the live
 * times of the scheduled ones are on Settings → Schedule.
 *
 * "Add a skill" keeps the owner's own entries (admin/sections/skills/own.php); they are listed and downloaded with the rest. The same
 * list downloads as a SKILL.md file ("Download as a skill"), so an AI assistant can be told what InsightWeb does on this
 * site.
 *
 * An entry:
 *   id     string  Unique slug.
 *   group  string  collect | calculate | ai | report | import | privacy (see insightweb_skills_groups()).
 *   name   string  What it is called.
 *   what   string  Exactly what happens, step by step, in plain words.
 *   why    string  Why it exists: what the owner gets from it.
 *   when   string  What starts it: a schedule (site time), a button, or every page load.
 *   reads  string  Where the data comes from.
 *   writes string  What is stored, and where.
 *   sends  string  What leaves the site: "Nothing" or the service and what is sent.
 *   code   string  The file (and hook) that does it.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The groups, in the order they are shown.
 *
 * @return array<string,string> slug => title.
 */
function insightweb_skills_groups(): array {
	return array(
		'collect'   => __( 'Collecting data', 'insightweb' ),
		'calculate' => __( 'Calculating and suggesting', 'insightweb' ),
		'ai'        => __( 'AI (optional)', 'insightweb' ),
		'report'    => __( 'Reports and maintenance', 'insightweb' ),
		'import'    => __( 'Imports by hand', 'insightweb' ),
		'privacy'   => __( 'Off until you switch them on', 'insightweb' ),
	);
}

/**
 * The built-in entries.
 *
 * @return array<int,array<string,string>>
 */
function insightweb_skills_builtin(): array {
	return array(
		array(
			'id'     => 'gsc',
			'group'  => 'collect',
			'name'   => __( 'Search Console, every day', 'insightweb' ),
			'what'   => __( 'Asks Search Console, through Site Kit, for each day in three cuts: the site total, by search term, and by search term and page. The last four days are fetched again every morning because Google settles its numbers two to three days late, and a first run walks back up to 90 days, 15 days at a time. A day is fetched first and only then replaces what was stored, so a failed day keeps its old rows. A day that hits the 5,000-row limit is marked as cut short.', 'insightweb' ),
			'why'    => __( 'Every figure on the Dashboard and the Keywords list (impressions, clicks, position, change) is built from these days.', 'insightweb' ),
			'when'   => __( 'Every morning (the daily run, 07:10 site time).', 'insightweb' ),
			'reads'  => __( 'Search Console, through Site Kit.', 'insightweb' ),
			'writes' => __( 'Daily rows in the InsightWeb measurements table.', 'insightweb' ),
			'sends'  => __( 'Nothing of its own: Site Kit makes the call to Google.', 'insightweb' ),
			'code'   => 'includes/integrations/search-console.php',
		),
		array(
			'id'     => 'gsc_types',
			'group'  => 'collect',
			'name'   => __( 'Discover, Google News and URL Inspection', 'insightweb' ),
			'what'   => __( 'Reads clicks and impressions from Discover and Google News per page for the last three days Search Console has. Separately it runs URL Inspection on a limited number of pages a day: pages never checked first, then pages that were not indexed, then the oldest checks. A refused call stops it for the day.', 'insightweb' ),
			'why'    => __( 'Shows which pages Google has not indexed and why, and where Discover and News bring visits.', 'insightweb' ),
			'when'   => __( 'Every day (Discover and News 07:15; URL Inspection from 07:40, a few pages every five minutes).', 'insightweb' ),
			'reads'  => __( 'Search Console, through Site Kit.', 'insightweb' ),
			'writes' => __( 'Per-page rows: Discover and News figures, and each page\'s index state and Google\'s reason.', 'insightweb' ),
			'sends'  => __( 'The address of each page it inspects goes to Google, through Site Kit.', 'insightweb' ),
			'code'   => 'includes/integrations/search-console-types.php',
		),
		array(
			'id'     => 'ga4',
			'group'  => 'collect',
			'name'   => __( 'Google Analytics 4, every day', 'insightweb' ),
			'what'   => __( 'Reads, for the last three days, searches made on your own site, sessions from AI assistants, sessions from organic search by landing page, referrals and social sources, and 404 views for the last 28 days. Terms that look like personal data are dropped. Nothing is written to GA4 or Tag Manager.', 'insightweb' ),
			'why'    => __( 'Shows who sends visitors (AI assistants, referrers, social), what people search for on the site, and which addresses are not found.', 'insightweb' ),
			'when'   => __( 'Every day (07:20 site time).', 'insightweb' ),
			'reads'  => __( 'GA4, through Site Kit.', 'insightweb' ),
			'writes' => __( 'Daily rows in the measurements table.', 'insightweb' ),
			'sends'  => __( 'Nothing of its own: Site Kit makes the call.', 'insightweb' ),
			'code'   => 'includes/integrations/ga4.php',
		),
		array(
			'id'     => 'psi',
			'group'  => 'collect',
			'name'   => __( 'PageSpeed, every week', 'insightweb' ),
			'what'   => __( 'Measures mobile and desktop speed for your key pages and any campaign pages, as a queue of calls run five minutes apart because each can take up to 40 seconds. It uses Site Kit\'s PageSpeed module when that can be used, otherwise Google\'s public PageSpeed service directly, with your free key if you saved one. It stores the score, the main loading, blocking and layout figures, and Chrome\'s real-user figures when Chrome has them. A mobile score under 50 is flagged.', 'insightweb' ),
			'why'    => __( 'Finds slow pages before they cost visits.', 'insightweb' ),
			'when'   => __( 'Sundays at 06:00 site time, or when you press Start PageSpeed.', 'insightweb' ),
			'reads'  => __( 'Site Kit\'s PageSpeed module, or Google\'s PageSpeed service.', 'insightweb' ),
			'writes' => __( 'Per-page rows for each week.', 'insightweb' ),
			'sends'  => __( 'To Google when Site Kit cannot be used: the page address and, if you saved one, your PageSpeed key.', 'insightweb' ),
			'code'   => 'includes/integrations/pagespeed.php',
		),
		array(
			'id'     => 'clarity',
			'group'  => 'collect',
			'name'   => __( 'Clarity, every day', 'insightweb' ),
			'what'   => __( 'Two calls a day to Clarity\'s data export for the last 24 hours, by page and device, then by device. It stops itself at eight calls because the service allows ten a day. Only totals per page and device are kept: sessions, scroll depth, and the share with dead clicks, rage clicks, quick backs and script errors. Never recordings or anything per visitor.', 'insightweb' ),
			'why'    => __( 'Shows where visitors struggle on a page, not only where they arrive.', 'insightweb' ),
			'when'   => __( 'Every day (00:10 site time), only while a Clarity token is saved.', 'insightweb' ),
			'reads'  => __( 'Microsoft Clarity data export.', 'insightweb' ),
			'writes' => __( 'Daily per-page and per-device totals (kept at least 35 days).', 'insightweb' ),
			'sends'  => __( 'Your Clarity token, to Clarity, with each call.', 'insightweb' ),
			'code'   => 'includes/integrations/clarity.php',
		),
		array(
			'id'     => 'bing',
			'group'  => 'collect',
			'name'   => __( 'Bing Webmaster, every month', 'insightweb' ),
			'what'   => __( 'Reads who links to you (counts, then the linking page and anchor for each page) and Bing\'s query and page figures. New links get a first-seen date, known links move their last-seen date, and a new link whose anchor sells links or gambling is typed as spam and hidden. Queries are matched only to keywords you already have; no keyword record is created.', 'insightweb' ),
			'why'    => __( 'Fills the Links tab and adds Bing\'s numbers beside Google\'s.', 'insightweb' ),
			'when'   => __( 'The 2nd of each month (07:40 site time), only with a Bing Webmaster key saved.', 'insightweb' ),
			'reads'  => __( 'Bing Webmaster API.', 'insightweb' ),
			'writes' => __( 'Link rows and weekly Bing figures.', 'insightweb' ),
			'sends'  => __( 'Your Bing key, to Bing, with each call.', 'insightweb' ),
			'code'   => 'includes/integrations/bing.php',
		),
		array(
			'id'     => 'bing_crawl',
			'group'  => 'collect',
			'name'   => __( 'Bing crawl figures and keyword volumes', 'insightweb' ),
			'what'   => __( 'Weekly, reads Bing\'s crawl statistics (pages crawled, crawl errors, pages in the index, 4xx and 5xx answers, blocked by robots.txt) one row a day, and counts crawl issues. Monthly, reads Bing\'s weekly search volumes for your top-priority and quick-win keywords, up to a set number a run, and keeps the last 12 weeks.', 'insightweb' ),
			'why'    => __( 'Shows whether Bing can read the site and how much the keywords you care about are searched on Bing.', 'insightweb' ),
			'when'   => __( 'Mondays 06:45 (crawl) and the 1st of the month 07:00 (volumes), site time, with a Bing key saved.', 'insightweb' ),
			'reads'  => __( 'Bing Webmaster API.', 'insightweb' ),
			'writes' => __( 'Crawl rows per day and a volume row per keyword.', 'insightweb' ),
			'sends'  => __( 'Your Bing key, to Bing; the keyword text for volumes.', 'insightweb' ),
			'code'   => 'includes/integrations/bing-crawl.php',
		),
		array(
			'id'     => 'trends_rss',
			'group'  => 'collect',
			'name'   => __( 'Google Trends trending searches, every day', 'insightweb' ),
			'what'   => __( 'Reads Google\'s trending-now feed for the site\'s country. Each item that names one of your topics or keywords, and has none of your exclude words, becomes a Trending row with its approximate search count; the rest are counted as dropped.', 'insightweb' ),
			'why'    => __( 'Shows a topic of yours that is suddenly being searched, the day it happens.', 'insightweb' ),
			'when'   => __( 'Every day (06:45 site time), only after Connect is pressed for Google Trends RSS.', 'insightweb' ),
			'reads'  => __( 'Google Trends trending RSS feed (no key).', 'insightweb' ),
			'writes' => __( 'Trending rows (source trends_rss).', 'insightweb' ),
			'sends'  => __( 'The site\'s country code, to Google Trends.', 'insightweb' ),
			'code'   => 'includes/integrations/trends.php',
		),
		array(
			'id'     => 'serpapi_trends',
			'group'  => 'collect',
			'name'   => __( 'Google Trends through SerpApi', 'insightweb' ),
			'what'   => __( 'Asks Google Trends, through SerpApi, for the last 12 months of interest in your P1 and P2 keywords (at most 40, four at a time beside your main topic, scaled so that topic is 100), and for the rising related searches of the first five. About 10 searches a month for interest and 5 a week for related.', 'insightweb' ),
			'why'    => __( 'Fills the Trends T column the daily calculation reads, and adds rising searches to the Trending tab.', 'insightweb' ),
			'when'   => __( 'Interest once a month, related searches once a week, from the daily 06:45 event; only with a SerpApi key and Connect pressed.', 'insightweb' ),
			'reads'  => __( 'SerpApi (Google Trends).', 'insightweb' ),
			'writes' => __( 'Monthly interest (source trends_interest) and Trending rows (trends_related).', 'insightweb' ),
			'sends'  => __( 'Your SerpApi key and the keywords asked, to SerpApi.', 'insightweb' ),
			'code'   => 'includes/integrations/trends.php',
		),
		array(
			'id'     => 'brightdata_trends',
			'group'  => 'collect',
			'name'   => __( 'Google Trends through Bright Data', 'insightweb' ),
			'what'   => __( 'The same Trends interest and rising related searches as SerpApi, asked from Bright Data only when SerpApi has not answered for that month or week. When the answer has fewer series than keywords asked, nothing is stored and the run log says why.', 'insightweb' ),
			'why'    => __( 'A second way to fill Trends figures when SerpApi is not connected or out of searches.', 'insightweb' ),
			'when'   => __( 'From the daily 06:45 event, only when a Trends source is due; only with a Bright Data key and zone and Connect pressed.', 'insightweb' ),
			'reads'  => __( 'Bright Data SERP API (Google Trends).', 'insightweb' ),
			'writes' => __( 'Monthly interest and Trending rows, as SerpApi.', 'insightweb' ),
			'sends'  => __( 'Your Bright Data key, zone and the keywords asked, to Bright Data.', 'insightweb' ),
			'code'   => 'includes/integrations/brightdata.php',
		),
		array(
			'id'     => 'glimpse',
			'group'  => 'collect',
			'name'   => __( 'Search volume from Glimpse, every month', 'insightweb' ),
			'what'   => __( 'One request per P1 or P2 keyword (up to 40) for monthly search volume in the site\'s country. The last 12 months that are over are kept for each keyword that has a record; the month still running is left out.', 'insightweb' ),
			'why'    => __( 'Gives a search volume beside the Keyword Planner import; the score reads both, the latest month winning.', 'insightweb' ),
			'when'   => __( 'Once a month, from the daily 06:45 event; only with a Glimpse key and Connect pressed.', 'insightweb' ),
			'reads'  => __( 'Glimpse search volume API.', 'insightweb' ),
			'writes' => __( 'Monthly volume per keyword (source glimpse).', 'insightweb' ),
			'sends'  => __( 'Your Glimpse key and the keywords asked, to Glimpse.', 'insightweb' ),
			'code'   => 'includes/integrations/glimpse.php',
		),
		array(
			'id'     => 'rank_checks',
			'group'  => 'collect',
			'name'   => __( 'Google positions from your own integrations, every week', 'insightweb' ),
			'what'   => __( 'For each integration with a known service (Cloro, OpenSERP, Scrapingdog, Treg, OpenRush, OpenSEO), searches Google in the site\'s country for your P1 and P2 keywords (brands left out, at most 40) and keeps where your site shows on the first page. Each service has a monthly budget kept inside its free plan, and a quarter of it is spent each week, next keywords first. A service out of credits pauses until they come back; one that is busy is skipped without counting; a refused key stops it and its row says so. Treg tries Litescrape, then Crawl4AI, then DataForSEO. OpenSERP asks once more when its answer was only part of the page.', 'insightweb' ),
			'why'    => __( 'Positions for the keywords you care about, besides Search Console\'s averages, from free plans.', 'insightweb' ),
			'when'   => __( 'Every Monday (05:40 site time), for each integration that is connected.', 'insightweb' ),
			'reads'  => __( 'The services\' search APIs, and their free credit-balance calls for the labels.', 'insightweb' ),
			'writes' => __( 'Monthly positions per keyword and the page that ranks; credits left for the row labels.', 'insightweb' ),
			'sends'  => __( 'Each service\'s key and the keywords searched, to that service.', 'insightweb' ),
			'code'   => 'includes/integrations/serp-drivers.php',
		),
		array(
			'id'     => 'icons',
			'group'  => 'collect',
			'name'   => __( 'Service icons', 'insightweb' ),
			'what'   => __( 'When an integration or service is saved, its logo is asked for once: from Context.dev when its key is saved, else the site\'s favicon. With no website given, the service\'s own site is used. Only PNG or SVG files up to 300 KB are kept; SVGs are cleaned first.', 'insightweb' ),
			'why'    => __( 'Each row on Settings → Connections shows the service\'s own icon.', 'insightweb' ),
			'when'   => __( 'Once per service, when it is saved, or when Retry is pressed.', 'insightweb' ),
			'reads'  => __( 'Context.dev or the service\'s website.', 'insightweb' ),
			'writes' => __( 'One image per service in the Media Library.', 'insightweb' ),
			'sends'  => __( 'The service\'s domain, and your Context.dev key, to that service.', 'insightweb' ),
			'code'   => 'admin/sections/settings/icons.php',
		),
		array(
			'id'     => 'referrer-icons',
			'group'  => 'collect',
			'name'   => __( 'Referring-site icons', 'insightweb' ),
			'what'   => __( 'On the hourly icon run, up to five sites a run, fetches the small icon of each site that sends visitors (GA4 referrers, AI assistants, linking sites), so the Overview and the Links tab can show it. It asks only the referring site\'s own domain (the host, www. and its subdomains): the icons its home page names, then its /favicon.ico. A redirect to another domain is refused, and at most two redirects are followed, each checked; only public host names are asked, and only PNG, ICO, JPEG, GIF or WebP files up to 300 KB are kept. A site with no icon shows a monogram.', 'insightweb' ),
			'why'    => __( 'A recognisable mark beside each referrer, without sending visitors\' sources to a third party.', 'insightweb' ),
			'when'   => __( 'Hourly, five sites a run, once per site.', 'insightweb' ),
			'reads'  => __( 'Each referring site\'s home page and its /favicon.ico.', 'insightweb' ),
			'writes' => __( 'One image per site in the Media Library.', 'insightweb' ),
			'sends'  => __( 'Nothing to any other service or domain: only requests to the referring site\'s own domain for its icon.', 'insightweb' ),
			'code'   => 'includes/integrations/referrer-icons.php',
		),
		array(
			'id'     => 'alerts',
			'group'  => 'collect',
			'name'   => __( 'Google Alerts mentions', 'insightweb' ),
			'what'   => __( 'Reads the Google Alerts feeds you pasted on Settings → Connections (three key feeds, and more added there, 20 in all). Every item becomes a Links row of type Mention: the page that mentions you (Google\'s redirect removed), its title as the anchor, linked to your home page. A type or hidden flag you set is never changed.', 'insightweb' ),
			'why'    => __( 'Catches mentions that Search Console and Bing do not list.', 'insightweb' ),
			'when'   => __( 'Every day (08:10 site time), only while a feed address is saved.', 'insightweb' ),
			'reads'  => __( 'The alert feed addresses you saved.', 'insightweb' ),
			'writes' => __( 'Link rows of type Mention.', 'insightweb' ),
			'sends'  => __( 'A request to the feed address; nothing about your site.', 'insightweb' ),
			'code'   => 'includes/integrations/alerts.php',
		),
		array(
			'id'     => 'crawl',
			'group'  => 'collect',
			'name'   => __( 'Crawler access check', 'insightweb' ),
			'what'   => __( 'The server asks your home page and a few sample pages as each search and AI crawler would, by their user-agent names. A page that is not a 200, or a 200 that is not one of your pages (a challenge page), is a problem. Site Health shows it and the administrator gets one email per new set of problems. Results are kept 12 weeks. A second, outside check can post its results from a worker, as signed-in ingest user.', 'insightweb' ),
			'why'    => __( 'Finds a firewall or cache rule that blocks crawlers before rankings fall.', 'insightweb' ),
			'when'   => __( 'Mondays at 08:45 site time.', 'insightweb' ),
			'reads'  => __( 'Your own site\'s pages.', 'insightweb' ),
			'writes' => __( 'The last 12 weekly results.', 'insightweb' ),
			'sends'  => __( 'Requests to your own domain only. One email to the administrator when something new fails.', 'insightweb' ),
			'code'   => 'includes/integrations/crawl-check.php',
		),
		array(
			'id'     => 'selfcheck',
			'group'  => 'collect',
			'name'   => __( 'Server tab daily checks', 'insightweb' ),
			'what'   => __( 'Once a day it measures the home page\'s speed (mobile and desktop, as the weekly PageSpeed run does) and asks the site itself a short list of AI-readiness questions, for example whether robots.txt blocks AI crawlers. The score is items passed out of items checked.', 'insightweb' ),
			'why'    => __( 'Replaces numbers that used to be typed in by hand.', 'insightweb' ),
			'when'   => __( 'Every day.', 'insightweb' ),
			'reads'  => __( 'Your own home page and robots.txt; PageSpeed as above.', 'insightweb' ),
			'writes' => __( 'One result per day.', 'insightweb' ),
			'sends'  => __( 'As PageSpeed above; the rest stays on your domain.', 'insightweb' ),
			'code'   => 'includes/core/selfcheck.php',
		),
		array(
			'id'     => 'server',
			'group'  => 'collect',
			'name'   => __( 'Server counts (crawlers, errors)', 'insightweb' ),
			'what'   => __( 'Counts, per day, crawler requests by name, 4xx and 5xx answers WordPress gave to front-end requests (path only, no query string), and PHP errors by kind from this domain\'s error logs. Pages answered from a cache never reach WordPress, so crawler counts are lower bounds.', 'insightweb' ),
			'why'    => __( 'Shows how often crawlers come and what is failing, with no access log on the host.', 'insightweb' ),
			'when'   => __( 'On the requests as they happen, summed per day.', 'insightweb' ),
			'reads'  => __( 'WordPress requests and PHP error logs.', 'insightweb' ),
			'writes' => __( 'Daily totals, and for AI crawlers only the path they visited (no query string, no address, no user agent text beyond the crawler\'s listed name).', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'admin/pages/server.php',
		),
		array(
			'id'     => 'ai_search',
			'group'  => 'report',
			'name'   => __( 'AI search by page (Pages tab)', 'insightweb' ),
			'what'   => __( 'Per page over 28 days: AI referral sessions from GA4, citations from the citation files you imported, and visits by AI crawlers, with two flags: crawled but never cited, and cited but not crawled lately.', 'insightweb' ),
			'why'    => __( 'Shows whether AI assistants send visits, cite and crawl each page.', 'insightweb' ),
			'when'   => __( 'When you open the AI search view on the Pages tab; nothing runs in the background.', 'insightweb' ),
			'reads'  => __( 'Figures already stored: GA4 AI referrals, imported AI citations, and the Server tab\'s AI crawler counts.', 'insightweb' ),
			'writes' => __( 'Nothing.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'includes/functions/ai-search.php, admin/pages/pages.php',
		),
		array(
			'id'     => 'compute',
			'group'  => 'calculate',
			'name'   => __( 'Daily calculation per keyword', 'insightweb' ),
			'what'   => __( 'For each keyword it adds up the last 28 days of Search Console figures, takes the position of the 28 days before, the latest browser check and the page that owns it, then works out priority, status and a suggested action. It copies the results onto the keyword record so lists sort without recounting. It changes nothing else on the site.', 'insightweb' ),
			'why'    => __( 'It is what turns raw daily rows into the lists you work from: priorities, quick wins, movers.', 'insightweb' ),
			'when'   => __( 'In the daily run.', 'insightweb' ),
			'reads'  => __( 'The measurements already stored.', 'insightweb' ),
			'writes' => __( 'Columns on the keyword record.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'includes/functions/compute.php',
		),
		array(
			'id'     => 'score',
			'group'  => 'calculate',
			'name'   => __( 'Keyword score', 'insightweb' ),
			'what'   => __( 'A score from 0 to 100 made of four parts: demand (35%, how often it is searched, on a log scale), opportunity (30%, highest at positions 5 to 20, low in the top 3 and far down), momentum (20%, how fast demand is rising) and engagement (15%, click rate, 10% reading as full). From it come recommended uses such as "make it a focus keyphrase" or "write a page". The score at which a keyword is worth acting on is 55 unless Settings changes it.', 'insightweb' ),
			'why'    => __( 'Orders hundreds of keywords so the ones worth a person\'s time come first. Suggestions only.', 'insightweb' ),
			'when'   => __( 'With the daily calculation.', 'insightweb' ),
			'reads'  => __( 'The keyword\'s stored figures.', 'insightweb' ),
			'writes' => __( 'The score store.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'includes/functions/score.php',
		),
		array(
			'id'     => 'recommendations',
			'group'  => 'calculate',
			'name'   => __( 'Recommendations', 'insightweb' ),
			'what'   => __( 'Applies eleven rules to the stored figures: search terms in striking distance, pages with a low click rate for their position, one page under several addresses, two pages that share the clicks for one term, content gaps, trending terms, pages not indexed, crawler access failures, Bing crawl errors, and Clarity and PageSpeed flags. Each item gets an estimated number of extra clicks in 28 days, a confidence and a place (fix first, ranked, or investigate when an input is missing). Every run is stored with the sources it used; the issues, your decisions and their history are kept. It also brings held items back on their review date and checks items marked done about 20 days after they were marked, against the rest of the site.', 'insightweb' ),
			'why'    => __( 'Turns the numbers into a short list of things to do, and shows later whether what was done helped.', 'insightweb' ),
			'when'   => __( 'Daily, after the calculation; or by hand with wp insightweb rec-run. The Recommendations tab and the Overview box only read what was stored.', 'insightweb' ),
			'reads'  => __( 'The keyword table, the daily page rows and the other stored sources (volume, Trending, index status, crawler checks, Bing, Clarity, PageSpeed).', 'insightweb' ),
			'writes' => __( 'The recommendation tables: issues, runs, what each run found, history and links.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'includes/functions/recommendations.php, includes/cron/rec-daily.php',
		),
		array(
			'id'     => 'rising',
			'group'  => 'calculate',
			'name'   => __( 'Trending terms', 'insightweb' ),
			'what'   => __( 'Takes the trending terms and figures that a signed-in worker sends for each source, records the source\'s run, and shows the terms with growth, first seen, matching page and a suggested action. You mark each Noted or Dismissed.', 'insightweb' ),
			'why'    => __( 'Finds topics that are starting to be searched before they are big.', 'insightweb' ),
			'when'   => __( 'When a worker posts (daily and weekly, depending on the source), or when you paste figures.', 'insightweb' ),
			'reads'  => __( 'What the worker posts; your keywords and topics for the lists it asks for.', 'insightweb' ),
			'writes' => __( 'Trending rows.', 'insightweb' ),
			'sends'  => __( 'Nothing from the site; the worker runs elsewhere.', 'insightweb' ),
			'code'   => 'includes/functions/rising.php',
		),
		array(
			'id'     => 'rollup',
			'group'  => 'calculate',
			'name'   => __( 'Rollup (keeping the table small)', 'insightweb' ),
			'what'   => __( 'Daily rows older than 90 days become one monthly row per keyword, page, source and metric (clicks and impressions summed, position averaged weighted by impressions), then the daily rows are deleted. Clarity\'s daily rows are kept at least 35 days. Monthly rows are kept.', 'insightweb' ),
			'why'    => __( 'Keeps the database from growing without limit while the long-term trend stays.', 'insightweb' ),
			'when'   => __( 'Every night (23:30 site time).', 'insightweb' ),
			'reads'  => __( 'Daily rows in the measurements table.', 'insightweb' ),
			'writes' => __( 'Monthly rows; deletes the daily rows it summed.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'includes/db/retention.php',
		),
		array(
			'id'     => 'ai',
			'group'  => 'ai',
			'name'   => __( 'Explain with AI', 'insightweb' ),
			'what'   => __( 'When you press the button under a recommendation, the server builds one short prompt from that recommendation\'s own text and figures (up to 6,000 characters) and sends it to the AI connection. WordPress\'s own AI connection is used if it has one for text; otherwise the address, model and key you saved under Keys. The answer is shown under the item and kept for ten minutes. If neither exists the button is not shown.', 'insightweb' ),
			'why'    => __( 'Gives a plain-words reading of a recommendation and what to try first, without leaving the page.', 'insightweb' ),
			'when'   => __( 'Only when an administrator presses the button (or Test beside the key).', 'insightweb' ),
			'reads'  => __( 'The one recommendation.', 'insightweb' ),
			'writes' => __( 'A short-lived stored answer per person and item.', 'insightweb' ),
			'sends'  => __( 'The text of that one recommendation to the AI service you chose. No site name, visitor data or other pages. Test sends only your key.', 'insightweb' ),
			'code'   => 'includes/integrations/ai.php',
		),
		array(
			'id'     => 'report',
			'group'  => 'report',
			'name'   => __( 'Search report by email', 'insightweb' ),
			'what'   => __( 'A short plain-text summary of the Dashboard\'s stored figures, mailed to the site administrator. A change is shown only against a fully stored earlier window.', 'insightweb' ),
			'why'    => __( 'A regular read of how search is going without opening the screen.', 'insightweb' ),
			'when'   => __( 'Weekly (Monday) or monthly (the 1st), only after you switch it on in Settings.', 'insightweb' ),
			'reads'  => __( 'The Dashboard\'s stored figures.', 'insightweb' ),
			'writes' => __( 'The period last mailed.', 'insightweb' ),
			'sends'  => __( 'One email to the administrator; nothing else leaves the site.', 'insightweb' ),
			'code'   => 'includes/cron/report-email.php',
		),
		array(
			'id'     => 'change-log',
			'group'  => 'report',
			'name'   => __( 'Record site changes', 'insightweb' ),
			'what'   => __( 'Notes by itself, on the day, when a page is published, taken down, or its title, address, SEO title, SEO description or length of text changes; when plugins, themes or WordPress are updated; when a plugin is switched on or off or the theme is switched; and when a recommendation is marked done. The notes show on the Overview chart beside the ones you type, marked as added by InsightWeb.', 'insightweb' ),
			'why'    => __( 'A change in the figures can be read against what changed on the site, without anyone writing it down.', 'insightweb' ),
			'when'   => __( 'When the change is saved (editor, REST API, WP-CLI or the automatic updater). Never on page views. On by default; switch it off under Settings, Reports and counting.', 'insightweb' ),
			'reads'  => __( 'The page being saved (title, address, status, length of text) and its Rank Math or Yoast SEO title and description, by meta key only.', 'insightweb' ),
			'writes' => __( 'One note per page, kind and day: the kind, the page address and a short label. No user and no text of the page.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'includes/functions/change-log.php',
		),
		array(
			'id'     => 'health',
			'group'  => 'report',
			'name'   => __( 'Site Health: sources fresh', 'insightweb' ),
			'what'   => __( 'Adds a test to WordPress Site Health that warns when a source has never run, last failed, or is more than twice its schedule late.', 'insightweb' ),
			'why'    => __( 'A silent failure of a daily fetch is found in a day, not in a month.', 'insightweb' ),
			'when'   => __( 'Whenever Site Health runs its tests.', 'insightweb' ),
			'reads'  => __( 'The run log.', 'insightweb' ),
			'writes' => __( 'Nothing.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'includes/core/health.php',
		),
		array(
			'id'     => 'snapshot',
			'group'  => 'report',
			'name'   => __( 'Monthly snapshot files', 'insightweb' ),
			'what'   => __( 'Builds a CSV of the keywords with their figures, priority, status and action, and a keyword map in Markdown rebuilt from the keyword table, as downloads.', 'insightweb' ),
			'why'    => __( 'A dated copy you can keep outside the site.', 'insightweb' ),
			'when'   => __( 'When you download it under Settings, or run the WP-CLI command.', 'insightweb' ),
			'reads'  => __( 'The keyword table.', 'insightweb' ),
			'writes' => __( 'Nothing stored: the files are generated for download.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'includes/cron/snapshot.php',
		),
		array(
			'id'     => 'migrate',
			'group'  => 'report',
			'name'   => __( 'Carry-over of earlier stored names', 'insightweb' ),
			'what'   => __( 'Copies the tables and options an earlier version saved under the old aw_si_ names to the current insightweb_ names, but only into a table that has no rows and an option that is empty or missing, and adds the INSIGHTWEB_ twin of each AW_ key inside the saved numbers and keys. It never deletes, renames or overwrites, and does nothing if you deleted the data.', 'insightweb' ),
			'why'    => __( 'So a site that already holds data does not open an empty plugin after the rename.', 'insightweb' ),
			'when'   => __( 'Once, on the first admin request after an update, before the tables are checked.', 'insightweb' ),
			'reads'  => __( 'The old tables and options.', 'insightweb' ),
			'writes' => __( 'Copies in the current tables and options.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'includes/core/migrate.php',
		),
		array(
			'id'     => 'imports',
			'group'  => 'import',
			'name'   => __( 'Imports (keyword tools, links, OpenSEO positions)', 'insightweb' ),
			'what'   => __( 'Takes files or pasted text on Settings → Import: Ubersuggest, vidIQ, Semrush and OpenSEO figures, Search Console Links exports, and OpenSEO positions. Each is checked row by row. Tool figures go on a keyword you already have; a term that is not a keyword yet goes to Trending, never into the keyword table. Each tool has its own rows and column and never replaces Search Console, Keyword Planner or Bing figures.', 'insightweb' ),
			'why'    => __( 'Brings in numbers you already have elsewhere without connecting another service.', 'insightweb' ),
			'when'   => __( 'Only when you upload or paste.', 'insightweb' ),
			'reads'  => __( 'The file or text you give it.', 'insightweb' ),
			'writes' => __( 'Rows for that tool; importing the same month again replaces it.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'includes/imports/tool-imports.php, includes/imports/links-import.php, includes/imports/openseo-positions.php',
		),
		array(
			'id'     => 'sitesearch',
			'group'  => 'privacy',
			'name'   => __( 'Searches on your own site', 'insightweb' ),
			'what'   => __( 'Counts the searches visitors make on your own site, per term per day. No address, user agent, user, cookie or request line is stored, and terms that look like personal data are dropped. A page served from a cache never reaches WordPress, so the figures are a floor.', 'insightweb' ),
			'why'    => __( 'Shows what visitors look for and cannot find.', 'insightweb' ),
			'when'   => __( 'On each search.', 'insightweb' ),
			'reads'  => __( 'The search request.', 'insightweb' ),
			'writes' => __( 'Daily counts per term.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'public/site-search.php',
		),
		array(
			'id'     => 'telemetry404',
			'group'  => 'privacy',
			'name'   => __( '404 and search log', 'insightweb' ),
			'what'   => __( 'Keeps the address of each page not found (no query string; email-like or token-like parts replaced) and each search typed into site search (lowercased, personal-looking words replaced), with a hit count and last time seen. At most 100 of each; entries not seen for 90 days are removed.', 'insightweb' ),
			'why'    => __( 'Shows broken links and unmet searches.', 'insightweb' ),
			'when'   => __( 'Off by default. Once you switch it on under Settings, on each 404 and search.', 'insightweb' ),
			'reads'  => __( 'The request.', 'insightweb' ),
			'writes' => __( 'Two options with the counts.', 'insightweb' ),
			'sends'  => __( 'Nothing.', 'insightweb' ),
			'code'   => 'public/telemetry-404.php',
		),
		array(
			'id'     => 'visitors',
			'group'  => 'privacy',
			'name'   => __( 'Visitor counting', 'insightweb' ),
			'what'   => __( 'Adds one to a daily count for the country and the shortened IP address of each front-end request that reaches WordPress (not logged-in users, admin, REST, AJAX, cron or WP-CLI). The address is shortened (IPv4 last number zeroed, IPv6 cut to 48 bits). Shortened addresses are deleted after 30 days.', 'insightweb' ),
			'why'    => __( 'To spot scrapers and see where requests come from.', 'insightweb' ),
			'when'   => __( 'Off by default. Counts only after you switch it on under Settings; turning it off deletes its table and files.', 'insightweb' ),
			'reads'  => __( 'The request; the country from the CDN\'s header or a free country file kept on your server.', 'insightweb' ),
			'writes' => __( 'Daily counts; the country file about once a month.', 'insightweb' ),
			'sends'  => __( 'The monthly download of the free country file (nothing about your site or visitors is sent).', 'insightweb' ),
			'code'   => 'public/visitors.php',
		),
	);
}

require_once __DIR__ . '/../sections/skills/own.php'; // the owner's own entries: Add a skill, Remove

/**
 * Every entry, cleaned. Filter insightweb_skills adds, changes or removes entries.
 *
 * @return array<int,array<string,string>>
 */
function insightweb_skills(): array {
	$groups = insightweb_skills_groups();
	$fields = array( 'id', 'group', 'name', 'what', 'why', 'when', 'reads', 'writes', 'sends', 'code' );
	$out    = array();
	$seen   = array();
	foreach ( (array) apply_filters( 'insightweb_skills', array_merge( insightweb_skills_builtin(), insightweb_skills_own() ) ) as $e ) {
		if ( ! is_array( $e ) ) {
			continue;
		}
		$row = array();
		foreach ( $fields as $f ) {
			$row[ $f ] = isset( $e[ $f ] ) && is_scalar( $e[ $f ] ) ? trim( (string) $e[ $f ] ) : '';
		}
		$row['id'] = preg_replace( '/[^a-z0-9_-]/i', '', $row['id'] );
		if ( '' === $row['id'] || '' === $row['name'] || isset( $seen[ $row['id'] ] ) ) {
			continue;
		}
		$row['group']      = isset( $groups[ $row['group'] ] ) ? $row['group'] : 'report';
		$seen[ $row['id'] ] = true;
		$out[]             = $row;
	}
	return $out;
}

/** The labels of an entry's facts, in order. */
function insightweb_skill_labels(): array {
	return array(
		'what'   => __( 'What happens', 'insightweb' ),
		'why'    => __( 'Why', 'insightweb' ),
		'when'   => __( 'When', 'insightweb' ),
		'reads'  => __( 'Reads', 'insightweb' ),
		'writes' => __( 'Stores', 'insightweb' ),
		'sends'  => __( 'Leaves the site', 'insightweb' ),
	);
}

/** The list as a SKILL.md file. */
function insightweb_skills_markdown(): string {
	$skills = insightweb_skills();
	$md     = "---\nname: insightweb\ndescription: What the InsightWeb plugin does on this WordPress site: what it reads from Search Console, GA4 and other sources, its schedules, imports, keyword records, reports and what it sends out. Use when working on this site's search data, keyword tracking or reports.\n---\n\n";
	/* translators: %s: version. */
	$md .= '# ' . sprintf( __( 'InsightWeb %s on this site', 'insightweb' ), defined( 'INSIGHTWEB_VERSION' ) ? INSIGHTWEB_VERSION : '' ) . "\n\n";
	$md .= __( 'Everything InsightWeb does by itself or when asked. Written from the plugin code; the Code line names the file. Times are site time.', 'insightweb' ) . "\n";
	foreach ( insightweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		$md .= "\n## " . $title . "\n";
		foreach ( $in as $s ) {
			$md .= "\n### " . $s['name'] . ( insightweb_skill_is_own( $s ) ? ' (' . __( 'added on this site', 'insightweb' ) . ')' : '' ) . "\n\n";
			foreach ( insightweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					$md .= '- **' . $label . ':** ' . $s[ $key ] . "\n";
				}
			}
			if ( '' !== $s['code'] ) {
				$md .= '- **' . __( 'Code', 'insightweb' ) . ':** `' . $s['code'] . "`\n";
			}
		}
	}
	return $md;
}

add_action(
	'admin_post_insightweb_skills_md',
	function () {
		insightweb_skills_gate();
		if ( ! current_user_can( insightweb_skills_cap() ) || ! check_admin_referer( 'insightweb_skills_md' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="SKILL.md"' );
		echo insightweb_skills_markdown(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a Markdown download, not HTML.
		exit;
	}
);

/** The tab's content. */
function insightweb_page_skills(): void {
	$skills = insightweb_skills();
	insightweb_skills_notice();
	echo '<p class="description">' . esc_html__( 'Everything InsightWeb does by itself or when asked: what exactly happens, why, when it runs, what it reads, what it stores, and what leaves your site. Times are site time; Settings → Schedule shows the live ones. This page only describes; it runs nothing.', 'insightweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'insightweb_skills_md' );
	echo '<input type="hidden" name="action" value="insightweb_skills_md">';
	echo insightweb_btn( __( 'Download as a skill (SKILL.md)', 'insightweb' ), 'download', array( 'type' => 'submit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	insightweb_skills_add_form();
	foreach ( insightweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		echo '<h2>' . esc_html( $title ) . '</h2>';
		foreach ( $in as $s ) {
			echo '<section class="insightweb-card insightweb-skill" id="skill-' . esc_attr( $s['id'] ) . '"><h3>' . esc_html( $s['name'] ) . ( insightweb_skill_is_own( $s ) ? ' ' . insightweb_pill( 'neutral', __( 'Added by you', 'insightweb' ), 'pencil' ) : '' ) . '</h3><dl class="insightweb-skill__facts">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			foreach ( insightweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $s[ $key ] ) . '</dd>';
				}
			}
			if ( '' !== $s['code'] ) {
				echo '<dt>' . esc_html__( 'Code', 'insightweb' ) . '</dt><dd><code>' . esc_html( $s['code'] ) . '</code></dd>';
			}
			echo '</dl>' . insightweb_skill_own_tools( $s ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
}

/**
 * The one switch for the Skills tab. Off by default: the owner asked for the section to be switched off for now (19 Dec 2026).
 * While it is off the tab is not in the navigation, its screen does not render, and its handlers answer "not available" and
 * change nothing. Switching it on brings all of it back as it was. Filter: insightweb_skills_enabled.
 *
 * @return bool
 */
function insightweb_skills_enabled(): bool {
	return (bool) apply_filters( 'insightweb_skills_enabled', false );
}

/**
 * The tab list entry (filter insightweb_si_tabs): Skills is listed only while the switch is on.
 *
 * @param array $tabs Tab key => label.
 * @return array
 */
function insightweb_skills_tab_label( $tabs ): array {
	$tabs = (array) $tabs;
	if ( insightweb_skills_enabled() ) {
		$tabs['skills'] = __( 'Skills', 'insightweb' );
	}
	return $tabs;
}

/** The tab's screen (action insightweb_si_tab_skills): nothing while the switch is off. */
function insightweb_skills_render_tab(): void {
	if ( ! insightweb_skills_enabled() ) {
		return;
	}
	if ( current_user_can( function_exists( 'insightweb_si_cap' ) ? insightweb_si_cap() : 'manage_options' ) ) {
		insightweb_page_skills();
	}
}

/**
 * The first step of every Skills handler: while the switch is off it answers "not available" and stops, before a nonce is
 * read or anything is written.
 */
function insightweb_skills_gate(): void {
	if ( insightweb_skills_enabled() ) {
		return;
	}
	wp_die( esc_html__( 'This is not available.', 'insightweb' ), esc_html__( 'InsightWeb', 'insightweb' ), array( 'response' => 404, 'back_link' => true ) );
}

add_filter( 'insightweb_si_tabs', 'insightweb_skills_tab_label', 40 );
add_action( 'insightweb_si_tab_skills', 'insightweb_skills_render_tab' );
