<?php
/**
 * The Skills tab's built-in entries (admin/pages/skills.php), written by hand from the code. Correct them here when
 * behaviour changes.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The built-in entries. */
function planweb_skills_builtin(): array {
	return array(
		// ---------- calendar ----------
		array(
			'id'     => 'switch_setup',
			'group'  => 'calendar',
			'name'   => __( 'Switching on and who may use it', 'planweb' ),
			'what'   => __( 'Activating PlanWeb switches it on. Once on, editors and administrators get the rights to add and change calendar entries, and administrators also get the right to set Approved or Sent. The fixed lists (Type, Channel, Owner) are added once. Deactivating switches it off: the rights come off the roles and the scheduled jobs are taken off the clock. Entries and settings are kept either way.', 'planweb' ),
			'why'    => __( 'Only the people who plan work see the calendar, and only an administrator can mark something approved or sent.', 'planweb' ),
			'when'   => __( 'When the plugin is activated or deactivated; the setup runs once on the next page load after it is switched on.', 'planweb' ),
			'reads'  => __( 'The site\'s user roles.', 'planweb' ),
			'writes' => __( 'The on/off setting, the setup marker, the rights on the Editor and Administrator roles, and the list values.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'includes/core/switch.php',
		),
		array(
			'id'     => 'entries_store',
			'group'  => 'calendar',
			'name'   => __( 'Calendar entries and their checks', 'planweb' ),
			'what'   => __( 'Each entry is a private item with a date, an optional time, a title, a note, a Type (content, social, email, campaign, reminder), any number of Channels, a team Owner, a Status and a link. Before an entry is saved PlanWeb refuses a missing title or date, a time not like 09:30, a link to anywhere but this site or the social sites it knows, and an email address or phone number in the title or note. Only an administrator can set Approved or Sent, and Due cannot be picked by hand.', 'planweb' ),
			'why'    => __( 'The calendar stays the team\'s plan: no personal data and no links to unknown sites.', 'planweb' ),
			'when'   => __( 'Each time an entry is added or changed, from the Calendar\'s form or through the routes.', 'planweb' ),
			'reads'  => __( 'The entry as typed, and its status before the change.', 'planweb' ),
			'writes' => __( 'The entry (a hidden post type), its details and its Type, Channel and Owner.', 'planweb' ),
			'sends'  => __( 'Nothing. Nothing is posted to any social network.', 'planweb' ),
			'code'   => 'includes/core/store.php',
		),
		array(
			'id'     => 'calendar_views',
			'group'  => 'calendar',
			'name'   => __( 'Month, week and timeline', 'planweb' ),
			'what'   => __( 'The Calendar shows the entries as a month grid (Monday first, today marked), a week with one row per day, or a timeline with one lane per Type and a list of the same entries under it. A filter bar narrows it by Type, Status, Owner, Channel and a From and To date. The add and edit form sits under it; if a save is refused, what was typed is kept for five minutes so it is not lost.', 'planweb' ),
			'why'    => __( 'See the plan the way that suits the moment, and fix a refused entry without typing it again.', 'planweb' ),
			'when'   => __( 'When someone who works with entries opens PlanWeb → Calendar or saves the form.', 'planweb' ),
			'reads'  => __( 'The calendar entries for the dates shown.', 'planweb' ),
			'writes' => __( 'Nothing while looking. A saved entry; a refused one is kept for five minutes for that user only.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'admin/pages/calendar.php',
		),
		array(
			'id'     => 'entries_screens',
			'group'  => 'calendar',
			'name'   => __( 'Dashboard and Entries tabs', 'planweb' ),
			'what'   => __( 'The Dashboard tab lists what is coming up in the next 60 days; the Entries tab lists the last 30 days and the next year. Each row has the date, the entry, its Type and Status and an Edit button, with the add form below. The header line shows how many entries fall in the next 7 days (from the stored counts) and whether the calendar feed is on.', 'planweb' ),
			'why'    => __( 'A quick list of what is next without opening the month grid.', 'planweb' ),
			'when'   => __( 'When the tab is opened.', 'planweb' ),
			'reads'  => __( 'The calendar entries in the range, and the stored counts for the header.', 'planweb' ),
			'writes' => __( 'Nothing.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'admin/pages/dashboard.php, admin/pages/entries.php',
		),
		array(
			'id'     => 'channel_logos',
			'group'  => 'calendar',
			'name'   => __( 'Channel logos', 'planweb' ),
			'what'   => __( 'An administrator can pick an image from the Media Library as the logo of a channel (Site, X, LinkedIn and the rest). A channel with no logo shows a monogram. Only PNG, SVG, JPEG, WebP and GIF images are taken.', 'planweb' ),
			'why'    => __( 'Channels are easier to tell apart at a glance.', 'planweb' ),
			'when'   => __( 'When an administrator sets or clears a logo in PlanWeb → Settings.', 'planweb' ),
			'reads'  => __( 'The Media Library.', 'planweb' ),
			'writes' => __( 'Which image belongs to which channel.', 'planweb' ),
			'sends'  => __( 'Nothing. No logo is fetched from any service.', 'planweb' ),
			'code'   => 'admin/sections/settings/logos.php',
		),

		// ---------- jobs ----------
		array(
			'id'     => 'job_overdue',
			'group'  => 'jobs',
			'name'   => __( 'Overdue sweep, every day at 06:00', 'planweb' ),
			'what'   => __( 'Marks every entry whose date has passed and that is still open (Idea, Draft, Approved or Due) as overdue, and takes the mark off an entry that is no longer overdue. Dates are never changed and nothing is deleted. When anything changed, the Dashboard counts are made again.', 'planweb' ),
			'why'    => __( 'The Calendar and the Dashboard show what slipped.', 'planweb' ),
			'when'   => __( 'Every day at 06:00 site time, once switched on under Scheduled jobs in PlanWeb → Settings (off by default).', 'planweb' ),
			'reads'  => __( 'Every calendar entry\'s date and status.', 'planweb' ),
			'writes' => __( 'An overdue mark on each late entry.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'includes/modules/jobs/jobs.php',
		),
		array(
			'id'     => 'job_repeats',
			'group'  => 'jobs',
			'name'   => __( 'Repeats, every day at 06:15', 'planweb' ),
			'what'   => __( 'For each entry set to repeat every week or every month whose date has passed, makes one next entry on the first weekly or monthly date from today on (a month that is too short uses its last day), with the same title, time, Type, Channels and Owner, status Idea, and no note or link. The old entry is marked so it never repeats twice and is otherwise left as it is. At most 50 are made a run.', 'planweb' ),
			'why'    => __( 'Regular work (a weekly post, a monthly newsletter) appears on the calendar without being typed again.', 'planweb' ),
			'when'   => __( 'Every day at 06:15 site time, once switched on under Scheduled jobs (off by default).', 'planweb' ),
			'reads'  => __( 'Past entries and their repeat setting.', 'planweb' ),
			'writes' => __( 'The new entries, and a mark on each entry that has repeated.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'includes/modules/jobs/jobs.php',
		),
		array(
			'id'     => 'job_reminders',
			'group'  => 'jobs',
			'name'   => __( 'Reminder emails, every day at 08:00', 'planweb' ),
			'what'   => __( 'Sends each site user one plain-text email listing their entries that are due within the chosen number of days (1 to 14, default 1) and still open. "Their" means the user who created the entry; an entry with no such user is skipped. An entry is reminded once for its date; an email that fails is tried again on the next run. A remembered list of what was sent is cleared of dates more than 35 days old.', 'planweb' ),
			'why'    => __( 'People hear about their own work before it is due.', 'planweb' ),
			'when'   => __( 'Every day at 08:00 site time, once switched on under Scheduled jobs (off by default).', 'planweb' ),
			'reads'  => __( 'Entries due soon, and each entry author\'s name and email address.', 'planweb' ),
			'writes' => __( 'Which entry and date has been reminded.', 'planweb' ),
			'sends'  => __( 'An email through the site\'s own email (wp_mail) to the site user who owns the entry: their name, and the date, time, title and status of each entry, with a link to the calendar. Never to anyone without an account on this site.', 'planweb' ),
			'code'   => 'includes/modules/jobs/jobs.php',
		),
		array(
			'id'     => 'job_digest',
			'group'  => 'jobs',
			'name'   => __( 'Weekly digest email, Monday at 08:30', 'planweb' ),
			'what'   => __( 'Sends one plain-text email listing the next 7 days (not yet sent or done) and everything overdue. An optional first line of up to 120 characters can be set. When there is nothing to list, no email is sent. It goes once a week; if sending fails it is tried again on the next run.', 'planweb' ),
			'why'    => __( 'The week ahead in one email, without opening the site.', 'planweb' ),
			'when'   => __( 'Every Monday at 08:30 site time, once switched on under Scheduled jobs (off by default).', 'planweb' ),
			'reads'  => __( 'Entries up to 7 days ahead and the overdue ones, the site name and the administration email address (Settings → General).', 'planweb' ),
			'writes' => __( 'The week last mailed.', 'planweb' ),
			'sends'  => __( 'An email through the site\'s own email (wp_mail) to the administration email address: the date, time, title and status of each entry, with a link to the calendar.', 'planweb' ),
			'code'   => 'includes/modules/jobs/jobs.php',
		),
		array(
			'id'     => 'jobs_clock',
			'group'  => 'jobs',
			'name'   => __( 'Putting the jobs on the clock', 'planweb' ),
			'what'   => __( 'Each of the four jobs is put on WordPress\'s own scheduler when it is switched on and taken off when it is switched off or PlanWeb is off. The times are in the site\'s time zone. The switches, the reminder days and the digest\'s first line are saved from the Scheduled jobs form or the settings/jobs route; a bad value is refused before anything is saved. The planweb_job_email filter can stop any email or change its text, never who it goes to.', 'planweb' ),
			'why'    => __( 'Nothing runs or emails anyone until you choose it.', 'planweb' ),
			'when'   => __( 'On each admin page load (only when something must change) and right after the jobs are saved.', 'planweb' ),
			'reads'  => __( 'The job switches.', 'planweb' ),
			'writes' => __( 'The job settings and the scheduled events.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'includes/modules/jobs/jobs.php',
		),

		// ---------- counts ----------
		array(
			'id'     => 'dashboard_counts',
			'group'  => 'counts',
			'name'   => __( 'Dashboard counts, every hour', 'planweb' ),
			'what'   => __( 'Reads every entry once and counts: the total, due today, the next 7, 30 and 90 days by Type, overdue (and the oldest), waiting (Draft), ready (Approved or Due), each Status, entries per month for the last six months and the next entry. When the site schedule is on it also counts the site\'s scheduled and missed posts and newsletters. The counts are kept for three hours.', 'planweb' ),
			'why'    => __( 'The Dashboard box and the header read stored numbers, so nothing is counted while a screen loads.', 'planweb' ),
			'when'   => __( 'Every hour (first run a minute after an admin visit), and again in the background soon after an entry is saved, trashed or restored, or a job changed entries. Count now (the dashboard/count route) counts at once.', 'planweb' ),
			'reads'  => __( 'Every calendar entry, and the site schedule when it is on.', 'planweb' ),
			'writes' => __( 'A stored copy of the counts (three hours).', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'includes/cron/dashboard-counts.php',
		),
		array(
			'id'     => 'wp_dashboard_box',
			'group'  => 'counts',
			'name'   => __( 'The "PlanWeb: next 7 days" box', 'planweb' ),
			'what'   => __( 'A box on the WordPress Dashboard with cards for Due today, Next 7 days, Overdue, Scheduled on the site and the calendar feed (only figures above zero get a card), then up to ten items for the next 7 days: PlanWeb entries and, when the site schedule is on, scheduled and missed posts and newsletters. With nothing planned it is one line and one button. If the counts are missing or from yesterday, it asks for a count in the background.', 'planweb' ),
			'why'    => __( 'The week ahead is the first thing seen after signing in.', 'planweb' ),
			'when'   => __( 'Each time the WordPress Dashboard is opened by someone who works with entries.', 'planweb' ),
			'reads'  => __( 'The stored counts, the next 7 days of entries and the site schedule.', 'planweb' ),
			'writes' => __( 'Nothing, apart from asking for a count when it is missing.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'admin/widgets/next.php',
		),

		// ---------- share ----------
		array(
			'id'     => 'calendar_feed',
			'group'  => 'share',
			'name'   => __( 'Calendar feed (.ics)', 'planweb' ),
			'what'   => __( 'A read-only iCalendar feed at /wp-json/planweb/v1/calendar.ics with a secret key, for Google Calendar, Apple Calendar or Outlook to subscribe to. It holds PlanWeb\'s entries from 90 days ago on, and the site schedule from 90 days ago to a year ahead: date, time, title, Type, Channels, Status and link, never the note. A title that looks like it holds an email address or phone number is replaced. It can be narrowed to marketing items or to open ones. A wrong or missing key gets a "not found" answer, and the feed is never cached or indexed. It is off until an administrator makes a key; making a new key stops the old address.', 'planweb' ),
			'why'    => __( 'The plan shows in the calendar app the team already uses.', 'planweb' ),
			'when'   => __( 'Whenever a calendar app asks for the address with the key. The key is made or removed by an administrator in PlanWeb → Settings → Calendar feed.', 'planweb' ),
			'reads'  => __( 'The calendar entries and the site schedule.', 'planweb' ),
			'writes' => __( 'The feed key (only when an administrator makes or removes it).', 'planweb' ),
			'sends'  => __( 'Only to whoever asks with the key, usually a calendar service: the date, time, title, Type, Channels, Status and link of each item. Nothing is pushed, and nothing comes back.', 'planweb' ),
			'code'   => 'includes/modules/feed/feed.php',
		),
		array(
			'id'     => 'site_schedule',
			'group'  => 'share',
			'name'   => __( 'The site schedule beside the entries', 'planweb' ),
			'what'   => __( 'Reads, live and read only, the posts this site has published or scheduled (every public post type by default) and, when FluentCRM is there, its newsletter campaigns (title, status and send time; never recipients). A scheduled post more than five minutes past its time is shown as "Missed schedule". These show beside PlanWeb\'s entries in the Dashboard box, its counts, the calendar feed and the dashboard and month routes. Nothing is copied into PlanWeb and PlanWeb publishes nothing.', 'planweb' ),
			'why'    => __( 'One schedule instead of two, and a missed post is easy to spot.', 'planweb' ),
			'when'   => __( 'Each time one of those places is drawn or asked for. On unless switched off in PlanWeb → Settings → Site schedule.', 'planweb' ),
			'reads'  => __( 'Published and scheduled posts, and FluentCRM\'s campaigns table.', 'planweb' ),
			'writes' => __( 'Only the switch and, through the settings/site route, which sources show.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'includes/modules/jobs/site-schedule.php',
		),

		// ---------- access ----------
		array(
			'id'     => 'rest_routes',
			'group'  => 'access',
			'name'   => __( 'PlanWeb\'s REST routes', 'planweb' ),
			'what'   => __( 'Routes under planweb/v1 for the dashboard numbers, Count now, the entry list, the timeline, a month, one entry, adding, changing and trashing entries (for people who work with entries), and the settings, the import, the services list, the feed key, the scheduled jobs and the site schedule (administrators only). Each route needs a signed-in user with the right capability and, in a browser, a valid security token; an application password needs no token. The built-in WordPress routes for entries are limited to people who work with entries too.', 'planweb' ),
			'why'    => __( 'Other tools and scripts on the team\'s side can read and change the plan with the same checks as the screens.', 'planweb' ),
			'when'   => __( 'When a signed-in user or an app with an application password calls a route.', 'planweb' ),
			'reads'  => __( 'Entries, the stored counts, settings and the site schedule.', 'planweb' ),
			'writes' => __( 'Entries and PlanWeb\'s settings, only through the change routes.', 'planweb' ),
			'sends'  => __( 'Nothing beyond the answer to the caller.', 'planweb' ),
			'code'   => 'includes/rest/rest.php',
		),
		array(
			'id'     => 'services_list',
			'group'  => 'access',
			'name'   => __( 'Connected services list', 'planweb' ),
			'what'   => __( 'Lists the services the plan names with their state: FluentCRM (active or not) and Social posts (on, off or not available, as a site says through the planweb_social_posts_on filter). A site can add its own posting tools through the planweb_services filter; none are listed by default. None of them is connected.', 'planweb' ),
			'why'    => __( 'Shows at a glance which tools the calendar knows about.', 'planweb' ),
			'when'   => __( 'When an administrator asks the services route.', 'planweb' ),
			'reads'  => __( 'Whether FluentCRM is active, and the two filters.', 'planweb' ),
			'writes' => __( 'Nothing.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'includes/rest/rest.php',
		),
		array(
			'id'     => 'cli',
			'group'  => 'access',
			'name'   => __( 'Command line: wp planweb', 'planweb' ),
			'what'   => __( 'wp planweb verify compares an earlier Dates list with the imported entries one for one and lists the differences (it only reads). wp planweb import runs the Dates import again, adding only dates not imported yet. Both stop when PlanWeb is switched off.', 'planweb' ),
			'why'    => __( 'Check or repeat the import from a terminal.', 'planweb' ),
			'when'   => __( 'When someone runs the command with WP-CLI.', 'planweb' ),
			'reads'  => __( 'The earlier Dates list and the imported entries.', 'planweb' ),
			'writes' => __( 'verify: nothing. import: the new entries and the import result.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'includes/cli/class-planweb-cli.php',
		),

		// ---------- upkeep ----------
		array(
			'id'     => 'dates_import',
			'group'  => 'upkeep',
			'name'   => __( 'Import from an earlier Dates list', 'planweb' ),
			'what'   => __( 'Only when a site names an earlier Dates list through the planweb_import_source filter (none by default). Each date in it becomes one entry with its date, title and note, Type Reminder and Status Idea. A date already imported is skipped, even if its entry is in the Trash, so running it again adds nothing twice. Entries that look as if they hold an email address or phone number are listed for checking. A one-for-one check shows what is the same, different, missing or extra. The earlier list is never changed.', 'planweb' ),
			'why'    => __( 'Moving from the old list loses nothing and can be checked.', 'planweb' ),
			'when'   => __( 'Once, on the first admin page an administrator opens after PlanWeb is switched on; again when Run the import again is pressed or wp planweb import is run.', 'planweb' ),
			'reads'  => __( 'The named Dates list and the entries already imported.', 'planweb' ),
			'writes' => __( 'The new entries, where each came from, and the import result.', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'includes/modules/import/import.php',
		),
		array(
			'id'     => 'registry_updates',
			'group'  => 'upkeep',
			'name'   => __( 'Update check', 'planweb' ),
			'what'   => __( 'In the direct build only, asks the project\'s public release list on GitHub Pages for a newer stable PlanWeb and offers it on WordPress\'s Updates screen. A downloaded update is kept only when its checksum matches the list. Switched off with the PLANWEB_NO_REGISTRY_UPDATES constant or the planweb_registry_updates filter; the WordPress.org build does not carry it.', 'planweb' ),
			'why'    => __( 'New releases arrive through the normal Updates screen, checked before they are installed.', 'planweb' ),
			'when'   => __( 'When WordPress checks for plugin updates, at most every 12 hours (1 hour after a failed check).', 'planweb' ),
			'reads'  => __( 'The public release list.', 'planweb' ),
			'writes' => __( 'A cached copy of the release list (12 hours).', 'planweb' ),
			'sends'  => __( 'A plain request to the public release list on GitHub Pages with a generic user agent, carrying no site address or data; and, when you update, the download from the project\'s GitHub releases.', 'planweb' ),
			'code'   => 'includes/registry-updates.php',
		),
		array(
			'id'     => 'uninstall_backup',
			'group'  => 'upkeep',
			'name'   => __( 'Uninstall, with a backup first', 'planweb' ),
			'what'   => __( 'Deleting the plugin always takes its scheduled events off the clock. By default nothing else is deleted. Only when "Delete this plugin\'s data" is ticked in PlanWeb → Settings does it first write a compressed backup of every PlanWeb setting to wp-content/uploads/wugweb-backups (a folder closed to visitors) and then delete those settings and its cached counts. If the backup cannot be written, nothing is deleted. Calendar entries, their lists and the user rights are never deleted.', 'planweb' ),
			'why'    => __( 'Removing the plugin never loses the plan, and settings can be restored from the backup.', 'planweb' ),
			'when'   => __( 'When the plugin is deleted from the Plugins screen.', 'planweb' ),
			'reads'  => __( 'PlanWeb\'s settings.', 'planweb' ),
			'writes' => __( 'The backup file, then removes the settings (only when ticked).', 'planweb' ),
			'sends'  => __( 'Nothing.', 'planweb' ),
			'code'   => 'uninstall.php, includes/core/uninstall-backup.php',
		),
		array(
			'id'     => 'plugin_screens',
			'group'  => 'upkeep',
			'name'   => __( 'Plugins screen details, help and More from Kits', 'planweb' ),
			'what'   => __( 'On the Plugins screen PlanWeb shows its icon, links and a View details window read from its own readme and screenshots. Its screens carry an About PlanWeb help tab. The last tab, More from Kits, lists the other Kits plugins with one link each.', 'planweb' ),
			'why'    => __( 'Information about the plugin without leaving the site.', 'planweb' ),
			'when'   => __( 'When the Plugins screen, a PlanWeb screen or the More from Kits tab is opened.', 'planweb' ),
			'reads'  => __( 'The plugin\'s own readme and image files, and which plugins are installed.', 'planweb' ),
			'writes' => __( 'Nothing.', 'planweb' ),
			'sends'  => __( 'Nothing. No request is made and nothing is tracked.', 'planweb' ),
			'code'   => 'includes/plugin-info.php, admin/help-tab.php, includes/more-from-kits.php',
		),
	);
}

/** The tab's content. */
function planweb_section_skills_entries(): void {
	$skills = planweb_skills();
	planweb_skills_notice();
	echo '<p class="planweb-help">' . esc_html__( 'Everything PlanWeb does by itself or when asked: what exactly happens, why, when it runs, what it reads, what it stores, and what leaves your site. This page only describes; it runs nothing.', 'planweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'planweb_skills_md' );
	echo '<input type="hidden" name="action" value="planweb_skills_md">';
	echo '<p class="planweb-actions">' . planweb_btn( __( 'Download as a skill (SKILL.md)', 'planweb' ), 'download', array( 'type' => 'submit' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	planweb_section_skills_own();
	foreach ( planweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		echo planweb_h( 2, $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		foreach ( $in as $s ) {
			echo '<section class="planweb-card planweb-skill" id="skill-' . esc_attr( $s['id'] ) . '"><h3>' . esc_html( $s['name'] );
			if ( planweb_skill_off( $s ) ) {
				echo ' ' . planweb_pill( 'info', __( 'Switched off', 'planweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			if ( planweb_skill_is_own( $s ) ) {
				echo ' ' . planweb_pill( 'neutral', __( 'Added by you', 'planweb' ), 'pencil' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			echo '</h3><dl class="planweb-skill__facts">';
			foreach ( planweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $s[ $key ] ) . '</dd>';
				}
			}
			if ( '' !== $s['code'] ) {
				echo '<dt>' . esc_html__( 'Code', 'planweb' ) . '</dt><dd><code>' . esc_html( $s['code'] ) . '</code></dd>';
			}
			echo '</dl>' . planweb_skill_own_tools( $s ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
}
