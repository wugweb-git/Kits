# PlanWeb: Pending & Roadmap

## Status, 28 Nov 2026, second batch (0.7.1)

Released from kits-suite with CI green on a3db44c. Tests run: version, held-code and brand checks, more-page and plugin-info tests, the plugin's own suite, `php -l`; screenshots captured in Playground with headless Chrome. Not run on a live WordPress.

- Unreleased, 28 Nov 2026: the Connected services list takes site tools through `planweb_services`; Animal Writes' four tools moved to its site layer. Not run on a live WordPress.
- Done: Plugins-screen row (Version | By | View details | Getting Started | Documentation) and the View details modal (Description, Installation, FAQ, Changelog, Screenshots, Reviews) from readme.txt and assets/screenshot-N.png; screenshots and captions; .pot regenerated; UX audit fixes 01, 07, 08, 09, 10 that touch this plugin; More from Kits registered after the plugin's own menu with a redirect to Kits Core's page when Core is active.
- Table layout at 1280 and 375 (UX 12) and the Scheduled jobs placement: the fixes shipped in 0.7.2 are in the code (Entries table: Link under the title, stacked cells at 782px and below in `assets/admin.css`; Settings: Scheduled jobs is its own group in the shell, `JobsGroup`). Checked in the source on 28 Nov 2026 only; not looked at in a browser at 1280 or 375, so keep them open until someone does.
- Unreleased: no drag-and-drop (owner: "no dragging"). The Timeline's Move form (entry + date, optimistic move, revert with the reason on failure) is the only way to move an entry from the Timeline; REST date logic tested in `tests/run.php`; a guard test fails if drag code returns.
- Open, whole suite: official Plugin Check on a live WordPress (deferred by the owner); WordPress.org submission (when everything is done; Claude confirms each product first); staging then live deploy; UX findings listed in docs/ux-audit-2026-11-28.md; screen reader, Safari and real phones.

## Built 28 Nov 2026 (0.6.0)

- Shell Entries: From / To date range, and a Timeline (lanes by type, weekly ticks, Earlier and Later). Range logic tested in `tests/run.php`; the Timeline REST route and the React screens were built and linted, not run on a live WordPress or in a browser.
- Still not built: campaign bars spanning dates. Drag-and-drop is dropped by owner decision.

## Verified status, 27 Nov 2026 (this section overrides any 'done' or 'resolved' mark below)

Checked line by line against the code on 27 Nov 2026.

- Built in 0.4.0 (27 Nov 2026): a Timeline view and a From / To date-range filter on the classic Calendar page (`planweb_timeline_view()` in `admin.php`; pure `planweb_timeline_range()`, `planweb_timeline_lanes()` and the date keys of `planweb_calendar_filter()` in `model.php`; tested in `tests/run.php`). Type, status, owner and channel filters already existed there.
- Superseded: the shell Entries screen has the Timeline and From / To since 0.6.0. Not built: drag-and-drop rescheduling (dropped by owner decision); campaign bars spanning dates (an entry has one date). Not run on a live WordPress.
- DEAD (file written, not loaded, not held): `calendar-views.php`, which `planweb.php` does not load. Its campaign-timeline and author / category / campaign-tag filters have no data (no entry has those fields); the timeline and date filter now live in `model.php` and `admin.php` instead. Its earlier 'done' marks are wrong.
- Stale: 'Help tab: not built' (it exists: `help-tab.php`); 'the shell entry form has no Repeat field' (added in 0.3.2).
- Not tested: the cron run functions, saving, uninstall, the switch.
- 0.5.0 (27 Nov 2026): all Animal Writes-only code left the plugin (see CHANGELOG). The site layer at `sites/animalwrites/planweb/` must be deployed with it on the live site; not run on a live WordPress.

## Active Scope & Responsibilities
The editorial calendar and campaign planning plugin owns:
- Editorial planning calendar and post-status workflow.
- Campaign roadmap timelines and milestone tracking.
- Content scheduling guards and date validation.

---

## Open Tasks & Enhancements (Resolved 26 Nov 2026)

1. **Editorial Calendar Flow**:
   - Written, not wired (the file is not loaded and no script calls it): monthly and weekly calendar grid builders (`includes/calendar-views.php`: `planweb_calendar_month_grid()`, `planweb_calendar_week_grid()`).
   - Removed (28 Nov 2026): the drag AJAX handler `wp_ajax_planweb_reschedule_entry`; the owner said no dragging.

2. **Deferred Tasks from 17 Nov Session (`claude/planweb-deferred-1117`)**:
   - Superseded: those two functions sit in the unloaded `calendar-views.php`, so those 'added' marks never applied. What exists is in 0.4.0: a Timeline (lane per type, marker per entry) and filters by type, status, owner, channel and From / To date on the classic Calendar.

## Carried over from docs/org (26 Nov 2026)

Open items from the retired plan docs, each checked against the code on 26 Nov. The full old text is in git history (kits-suite `9f81e36` and earlier, `docs/org/`).

- Done in 0.5.0: `team-dates.php` and the `aw_team_dates` name left the plugin; `import.php` keeps a generic, off-by-default import from a source named by the filter `planweb_import_source`. Remaining before WordPress.org submission: decide whether to drop the generic import too. `migrate.php` (the 14 Nov one-time channel and Done move, with Animal Writes entry IDs 25181 to 25187) moved to the site layer too.
- Drag-and-drop schedule: dropped by owner decision ("no dragging"; the Help tab exists). The classic Calendar (used without Kits Core) now has filters by type, status, owner and channel and a week view (26 Nov), and from 0.4.0 a Timeline and a From / To date range; the shell's Entries list filters by the same four plus date presets. No entry has an author, category or campaign field, so those filters do not exist.
- Screenshots, Plugin Check on a clean WordPress, and the submission itself.
- Scheduled jobs: built in 0.3.0 on WP-cron (no Action Scheduler, no new dependency), all off by default, switched in PlanWeb Settings (`includes/jobs.php`, pure rules in `includes/jobs-model.php`, covered by `tests/run.php`).
  - Built: overdue sweep (daily 06:00, sets the `planweb_flag` = overdue on open past entries), repeats (daily 06:15, weekly/monthly, one next entry, `planweb_repeated_to` marks the source, 50 a run), email reminders (daily 08:00, one email per site user, deduped by entry ID and date), weekly digest (Monday 08:30, to `admin_email`, optional first line). Filters `planweb_job_email`, `planweb_repeat_entry`, `planweb_reminder_user`. Cron hooks and options are removed by Delete data.
  - Not built: the Settings group in the shell (React) screen. The six settings are a server-rendered form under the shell's groups (and on the classic Calendar) and the route `POST settings/jobs` is ready; a native group needs `src/index.js` changed and `npm run build` run. The shell's entry form has no Repeat field for the same reason (the REST API takes `repeat`). A reminder's "owner" is the entry's WordPress author, because the Owner list holds team labels, not users. No per-user opt-out, no reminder time setting, no "Run now" button. Daily events are fixed 24 hours apart, so after a clock change they may run an hour off site time until rescheduled.
  - Not verified on a live WordPress (owner rule: no local WordPress): real WP-Cron runs and real mail delivery.

## On hold (owner, 29 Nov 2026): work saved, not finished

Owner decision: only InsightWeb and RankWeb are worked on now. MailWeb and PlanWeb are parked. State when parked:

Done and committed with this note
- Dashboard widget `planweb_next`: KPI cards (Due today, Next 7 days, Overdue, Calendar feed; "Scheduled on the site" when the site schedule is on) from the stored hourly counts; own renderer (`includes/planweb-cards.php`), no Kits Core needed; no links, one Open the calendar button.
- Drag-and-drop removed by owner decision ("no dragging"): source, build, CSS and the dead AJAX handler; the Move form with its date field stays; a guard test fails if drag code returns.
- "More from Kits" as the last tab (hidden screen `planweb-more`); no visible "Kits Core" text; tenant-data scan test.

Known gap (breaks the standalone rule)
- Without Kits Core the Timeline and From / To screens are not served (found on the local site with Kits Core deleted). The classic Calendar has them, but no Timeline markup appeared on any PlanWeb page fetched standalone.

Not verified
- The Timeline and From / To rendered in a browser; the new cards seen in a browser.

Open when work resumes
- Make Timeline and From / To work standalone; author, category and campaign-tag filters stay unbuilt (no such fields on entries).
