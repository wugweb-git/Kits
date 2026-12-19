# MailWeb changelog

Each version's notes also sit in `readme.txt`. Newest first.

## 3.9.0 (30 Nov 2026)

- Housekeeping from the docs check (19 Dec 2026, no version change): the plugin header and readme short description are provider-neutral and 109 characters (was 250, Hostinger-only); the readme tag `hostinger` is now `imap`; the readme's External services names the Generic IMAP server; the `.pot` bug-report address is the Wugweb plugin page (and `composer make-pot` sets it); new `tests/rest-permissions-test.php` (every route has a permission, only the GET ready answer on /mail-in is open, no password, token or secret option is shown in `/wp/v2/settings`).
- UI and information architecture (19 Dec 2026, no version change):
  - The bar is Inbox, Delivery (Overview, Email Logs), Settings, More from Kits. The Plugins screen link and the submenu say "Delivery".
  - Overview: a setup checklist (provider, mailbox password, test email, SPF and DKIM; shown until done, and SPF/DKIM is "Not checked" because MailWeb keeps no record of a check) and a 7-day table of sent against failed or held, drawn only from counts MailWeb already stores.
  - Drafts: the folder shows in the Inbox, a draft opens with Edit draft, and on a generic IMAP mailbox Save draft keeps the message in the Drafts folder (sending a draft removes it, one UID only). The Hostinger Mail API has no draft route here, so it shows no Save draft button.
  - Provider servers and DNS records (SPF, DKIM, selector, IMAP and SMTP names) are in one file, `includes/core/mail-presets.php`, with the `mailweb_mail_presets` filter. DNS records show only for a provider that publishes them. A test fails if one is written anywhere else.
  - The site-email shell is `templates/emails/base.php`; its colours, font and width come from the `mailweb_email_style` filter. The markup is unchanged.
  - Email Logs: a date range (from, to) beside status and word, and Download as CSV (same capability, a nonce, every cell quoted, cells starting with = + - @ made text).
  - React UI wrappers (inside MailWeb): `src/ui` (HelpTip on a Radix Popover, DataTable on TanStack Table, Pill, ConfirmDialog, RowActions, Tabs, Select, Switch, Toast; the unified `radix-ui` package, pinned) and MailWeb's Email Logs table as a React screen (`src/email-logs.js`, built into `build/` with @wordpress/scripts; React and the WordPress packages are WordPress's own). It reads GET /mailweb/v1/logs (capability checked) and keeps the PHP table as the fallback.
  - Email Logs status pills are short with an icon: Accepted (tick), Fallback, Queued, Failed. The longer meaning moved into the line above the table.
  - Five long help texts are one short sentence each (failure alerts, fallback SMTP, keep email text, reply From, provider).
  - Translation template (`languages/mailweb.pot`) regenerated: 826 strings, including the React screen's.
  - Email Logs: select rows (checkboxes, select all shown), then Resend the ones that can be retried, or Remove them from the log after a confirmation. Administrators only; the route is `POST /mailweb/v1/logs/delete` (capability checked, at most 200 keys). Test: `tests/logs-bulk-test.php`.
  - Settings: Logos is its own screen (Settings → Logos, also in the Settings drop-down) instead of the foot of the main page, which now ends with a link row to it.
  - Dashboard first (owner, 19 Dec 2026): the bar, the WordPress menu and the wordmark start at Delivery (the Overview); the Inbox is second. Clicking MailWeb in the menu opens the Overview. No address changed.
  - Email Logs: each row has a ⋯ menu (Resend when it can be retried, Remove from log), and results show as toasts instead of a line of text. First screen to use the Radix menu and Toast wrappers.
  - Brand marks: FluentCRM and a detected SMTP plugin show a brand chip on the Overview (Settings → Logos).
  - Tests added: `mail-presets-test.php`, `email-layout-test.php`, `logs-filter-test.php`, `dashboard-setup-test.php` (in CI), and draft checks in the IMAP simulator.
  - Dashboard: a "Needs attention" list that appears only when something is wrong (no provider, sending paused, held emails, no mailbox password), then the figures and mailboxes, then Mail, Sending and Integrations as short rows (state and one button each), in the order of the menu. It replaces the four-column feature table.
  - Field help is one "?" button beside the label (hover, keyboard focus, tap; Escape closes), tied to the control with aria-describedby, as RankWeb does. Paragraphs under fields and the bare title attribute on row descriptions are gone.
  - The Skills tab is off for now (no menu item, no tab, its handlers refuse). The code stays; the filter `mailweb_skills_enabled` turns it on.
  - Tests: `help-tip-test.php`, `dashboard-attention-test.php` (in CI); the navigation test covers the bar without Skills.

- Navigation bar (18 Dec 2026, no version change), the same as InsightWeb's: one dark bar under the WordPress admin bar, printed in the admin header so WordPress's notices print below it, full width. It holds the wordmark (mail in white, web in grey, to the Inbox) and the tabs in their order (Inbox, Dashboard, Settings, Email Logs, Skills, More from Kits), each with its icon; Settings is a drop-down of its screens (All settings, Mail provider, Site sending), a button with aria-expanded and aria-controls, opened by click, Enter, Space or the arrow keys and closed by Escape (focus returns to it) or a click outside; without scripts it links to the main Settings screen. Skills starts a right-hand group after a rule; More from Kits is the lighter item. At 699 px and below the tabs move into a Menu button (measured: the row needs 685 to 697 px, and the plugin area is always wider with the WordPress menu open or folded), and on phones the bar stays at the top. Every address, page slug and tab key is unchanged.
- Each screen's title is its tab name (it was "MailWeb"); the provider and mailbox count, a pause, and the open screen when it is not the tab itself (Message, Mail provider, Site sending) sit beside it; the version moves to one quiet line at the bottom. The WordPress tab row under the title is gone. Styles in the shared layer's extras (`tools/build/vanilla-css/extras/mailweb.admin.css`), tokens only; script `assets/js/mailweb-nav.js`. Test: `tests/header-nav-test.php`.
- New Skills tab (MailWeb → Skills, `admin.php?page=mailweb-skills`, `MAILWEB_CAP`): one plain list of everything MailWeb does by itself or when asked, 30 entries in seven groups (reading and answering mail; how the site's email is sent; daily limit, queue and pause; logs, alerts and checks; FluentCRM; Dashboard and counts; access, updates and removal). Each entry says what happens, why, when, what it reads, what it stores, what leaves the site and the code file. Entries behind a switch that is off on the site are marked. Written by hand from the code in `admin/pages/skills-entries.php`; the filter `mailweb_skills` adds, changes or removes entries.
- Download as a skill: the same list as a SKILL.md file (`name: mailweb`). Add a skill keeps the owner's own entries in the option `mailweb_skills_own` (not autoloaded), listed and downloaded with the rest, with a Remove button; `uninstall.php` deletes it when data deletion is ticked.
- Card styles in the shared layer's extras (`tools/build/vanilla-css/extras/mailweb.admin.css`), tokens only. Tests: unique ids, every field filled, known groups, no tenant names, every code file exists.

## 3.8.0 (29 Nov 2026)

- Code layout (30 Nov 2026, no version change) follows the WordPress plugin handbook, like RankWeb. `includes/core/` (caps, crypto, uninstall-backup), `includes/settings/` (sending-mode, settings-save), `includes/models/addresses.php`, `includes/rest/` (rest, standalone-fallback), `includes/cron/dashboard-counts.php`, `includes/integrations/` (providers, crm-sync, fluentcrm, fluentsmtp, and `imap/` for the IMAP parser, client and settings), and one folder per module under `includes/modules/` (inbox, sending, mailboxes, dns, utm). `admin/` has `tab-nav.php` and `help-tab.php` at its root, then `pages/` (home, settings-tab, native-screens), `dashboard/` (overview, widget-cards), `settings-ui/logos.php`, `views/components.php` and `tables/`. The generated files stay where the build tools write them (`includes/plugin-info.php`, `registry-updates.php`, `more-from-kits.php`, `mailweb-icons.php`, `assets/admin.css`, `assets/js/`). No function, option, hook, table or REST route changed.
- One shared admin layout: the same header (name, meta line, one row of icon tabs), shared tokens, icons, buttons, pills, tables, forms, toasts and charts, all left-aligned. The plugin stands alone, with no shared core plugin. The WordPress.org build loads without the update-info file.


- Stands alone: the screens are drawn by WordPress and the plugin no longer hooks into any other Kits plugin (the Kits admin tab, status row, settings export and tab-row hooks are gone, and so are the shell-drawn screens, their script and build files). Removed from the screens with them: the bulk actions in the Inbox list, the Profiles editor and the FluentCRM feed switches. The saved settings are untouched.
- Site sending form: fields run provider, server, port, mailbox, password, sender name, each with help text; a bad mailbox, server or port is refused with a message under the field and what was typed is kept; the buttons turn off and say "Saving…" or "Sending the test email…" while it works; a test without a password says so instead of sending the server's default way.
- Replied: a message in the Inbox shows Replied when a message in Sent names its Message-ID in In-Reply-To or References (newest 100 Sent messages, cached five minutes); the server's Answered flag still counts as the fallback.
- A new Mail provider setting (Mail → Settings → Mail provider): the Hostinger Mail API (unchanged) or Generic IMAP with its own server, port, TLS or STARTTLS, mailbox and password (MAILWEB_IMAP_PASSWORD or stored encrypted), a Hostinger IMAP preset that only fills the form, and an optional copy of sent mail in Sent; no provider shows "Not connected: choose a provider" with what is missing, in the Inbox, Dashboard and Connected services.

## 3.7.5

- Plugin Check clean-up: hook names, variables and request-method reads carry each plugin's own prefix (hooks named aw_si_*, aw_enrich_* and similar are now insightweb_*, sourceweb_*, kits_*, rankweb_*, directoryweb_*), and the update code no longer touches WordPress's update cache.

## 3.7.4

- Checks for its own updates from the registry. Log lines go through one helper and are written only with WP_DEBUG_LOG on. The bundled vendor/ ships with its composer.json.

## 3.7.3

- The first screens read Inbox, Dashboard, Settings in the menu and the header, and the Overview item reads Dashboard. Checkboxes and radios in labels have a 24px hit area.

## 3.7.2

- The Dashboard and queue show "No limit" instead of a huge number when the daily limit is off. The provider picker preselects the saved provider. DNS values are visible text. Inbox and Email Logs empty states link to the setting that fixes them. Resend buttons are named for the message. The More from Kits link of a plugin goes to Kits Core's page when Core is active.

## 3.7.1

- The Plugins screen now shows Version, By, View details (Description, Installation, FAQ, Changelog, Screenshots, Reviews), Getting Started and Documentation for this plugin, and the plugin carries its screenshots. The More from Kits page registers after the plugin's own menu and a deep link goes to Kits Core's page when Core is active. The Dashboard says "No daily limit set" instead of a huge number when the limit is off.

## 3.7.0

- A new More from Kits page lists the other Wugweb plugins with their release version and lets an administrator install and activate one (direct build only; nothing is requested until Install is clicked; the download is checked against its SHA-256; not in the WordPress.org build).

## 3.6.0

- Resend: on Mail → Email Logs a message that is waiting to be retried (failed, or held by the daily limit or a pause) has a Resend button. It puts the queue row back in the queue; a row that is already queued or sent, or whose text was not kept, is refused. The log now carries the queue row id (a failed direct send and a queued mail), so the button knows which row to act on. `mailweb_resend_email()` checks the row's status first.
- Inbox: every message shows its state, New, Read, Replied or Forwarded (the mail server's Answered and Forwarded flags; a website form marked replied), in the shell list and as a Status column in the classic list (`mailweb_row_status()`).
- Site sending: a Provider picker fills the SMTP server and port for Hostinger, Gmail, Microsoft 365, SendGrid, Mailgun, Postmark and Amazon SES. Nothing is saved until Save.
- Tests: `tests/delivery.php` covers resend, the queue row id in the log, the status words and the presets.
- Not run on a live WordPress or against a real mail server.

## 3.5.0

- Removed all Animal Writes-only code from the plugin. Moved unchanged to `sites/animalwrites/mailweb/`: `includes/website-forms.php`, `includes/newsletter.php`, `includes/fluentcrm-compat.php`, and the Animal Writes part of `includes/fluentcrm.php` (now `fluentcrm-aw.php` there: junk-address block list, tag titles, volunteer and form fields, update link and `{{aw.*}}` smart code, Contact and Claim notes, unticked-box handling, campaign signer, Pro one-off email headers and retry, unsubscribe sync, `wp aw crm-setup`, the Fluent Forms submission hook). `site.php` there loads them at `plugins_loaded` 6.
- `mailweb.php` loads only `includes/fluentcrm.php` (generic) when FluentCRM or Fluent Forms is active; `aw_nl_ff_phone_sync` is no longer unscheduled on deactivation or uninstall (it lives with the site layer).
- `includes/fluentcrm.php`: the block list is the filter `mailweb_fcrm_blocked_emails` (default empty; `mailweb_fcrm_blocked_hashes()`); tag titles are `mailweb_fcrm_tag_titles()` with the filter of the same name (defaults: the two organisation tags DirectoryWeb uses). Kept as they were: `mailweb_fcrm_on()`, `mailweb_fcrm_list_id()`, `mailweb_fcrm_tag_ids()`, `mailweb_fcrm_subscribe()`, `mailweb_fcrm_contact_for()`, `mailweb_fcrm_reply_to()`, `mailweb_fcrm_site_name()`, the campaign UTM tags, the Fluent Forms feed guard for blocked addresses, the dashboard tidy-up.
- Kept deliberately: the sending switches, the daily-limit grandfathering for sites set up before 3.3.4 (`mailweb_is_configured_site()`), the default limit 90, the Hostinger defaults, the `mailweb_forms_source` filter.
- Tests: `tests/run.php` neutral names and a check that the plugin PHP names no site; the site layer's own check is `sites/animalwrites/mailweb/tests/site-tests.php`.

## 3.4.1

- FluentCRM: the Reply-To name, the `{{aw.*}}` smart-code group name and the `wp aw crm-setup` sender and business name come from the site name (`mailweb_fcrm_site_name()`, safe for a header) instead of the fixed text "Animal Writes". Option, hook, function and smart-code names are unchanged.
- Inbox: the "In step with Hostinger webmail" line names the provider only when the active provider is the Hostinger one (`mailweb_provider_name()`, passed as `provider`); otherwise "In step with your webmail".
- Inbox: an empty list says "No messages yet." and the reading pane's "Choose a message to read it." shows only when there are messages.
- Inbox page heading: h1 "MailWeb" (as the other plugins), with a visually hidden h2 "Inbox". Rebuilt `build/`.

## 3.4.0

- New, all off on a clean install (Mail → Settings → Site sending → "Delivery log, fallback and alerts"):
  - Delivery log: one line per email (time, recipients, subject, status, error; never the text) with the status WordPress reported: accepted by the mail server (not "delivered"), failed, accepted by the fallback, or held in the queue. The Email Logs screen has a Status column. The test email is logged the same way, and only when the switch is on.
  - Fallback SMTP: a second SMTP connection (password stored encrypted, never shown again). When the primary send fails, the message is sent once through it. Not used while another SMTP plugin is active.
  - Failure alerts: an email to the site administrator (or an address you set) when an email cannot be sent, at most one an hour, with the count and the last error but no recipient or text.
- The "Email sending is paused" notice has a "Dismiss for me" link (per user, until the next pause). Sending stays paused.
- The webhook alert code (never called) is removed; alerts are email only.
- Still not built: the Status column in the Inbox lists (New / Read / Replied / Forwarded), a resend button, an SMTP presets screen.

## 3.3.6

- The 'Email sending is paused' notice now shows only on the Dashboard and the MailWeb screens. It used to show on every admin screen with no way to dismiss it.

## 3.3.5

- Corrects release notes that described work not yet built: the Status column in lists (3.3.0), email logging for real mail (only test emails are logged), the fallback SMTP connection (saved but not used to send), failure alert webhooks (the setting exists, nothing sends an alert), the per-user pause-notice dismissal (no button), and a resend control. The Failure Alert Webhook entry is removed from External services because MailWeb never calls it.
- Nothing else changes.

## 3.3.4

- Activating MailWeb no longer takes over the site's email. Forcing the From address, the daily limit and queue, and keeping the text of sent emails are separate switches in Mail → Settings → Site sending, off on a new install. A site that already had MailWeb settings keeps the From address and limit on; the text of sent emails is kept only if you turn that on, for 1 to 365 days (default 30), and a daily job deletes older text.
- MailWeb stands down while FluentSMTP, Post SMTP or WP Mail SMTP is active (filter `mailweb_defer_to_external_smtp`).
- Without Kits Core the Dashboard, Inbox and Settings are drawn by WordPress itself instead of showing an error.
- The FluentCRM, Fluent Forms and newsletter code loads only when FluentCRM or Fluent Forms is active, and the "New form entries" notice on every admin screen is gone (the Mail menu badge still counts them).
- Only administrators can read the mailboxes; editors need the filter `mailweb_caps_from`. Editors who had access lose it on this update unless the filter is set.
- Uninstall with "delete data" ticked now also removes the sending switches, email log, fallback SMTP and alert webhook settings, the capability, the pause marker and every scheduled job; deactivation stops all jobs. The readme now matches the code on uninstall, logging and who can read mailboxes, and lists the SMTP presets and DNS lookups under External services.
- Admin screens use style sheets instead of inline styles and script.

## 3.3.3

- Fix: 3.3.2 loaded the sender-profile and retry-queue code, which is not ready. It is no longer loaded, and the failed mail it kept in the database, its schedule and its profiles are removed once.

## 3.3.2

- The "Upgrade to Premium" link is gone from the Plugins screen (there is no premium product).

## 3.3.1

- The direct (non-WordPress.org) build now carries an Update URI header, so the site checks the Kits registry for new versions. The WordPress.org build still omits it.

## 3.3.0

- Lists: a Status column (New, Read, Replied, Forwarded) was announced here. It was never built; see 3.3.5.

## 3.2.1

- Shown as MailWeb (was Mailweb). The folder, text domain, settings, webhook address and everything saved stay the same.
- With Kits Core: a MailWeb tab on the Kits screens and a MailWeb row in Kits → Welcome → System Status.
- Update URI header, so WordPress.org never offers another plugin as an update.

## 3.2.0

- Message view: no remote content loads while pictures are hidden (a Content-Security-Policy in the frame; protocol-relative and escaped URLs included), and an email's own CSS cannot break out of its style tag.
- Replying or forwarding always flags the original Answered / Forwarded.
- All mailboxes: paging reads deeper into each mailbox, so later pages no longer skip messages or come up empty; dates are compared as dates.
- The mailbox lookup runs once per request and waits 5 minutes after a failure, so admin pages do not stall when the Mail API is down.
- Mailboxes with the same name on different domains get their own key.
- Queue: an email with no confirmation from the server is held after 4 tries instead of being resent; only errors about our own mailbox pause sending, not a refused recipient.
- FluentCRM: the sync no longer marks mail unread, runs one at a time and does not duplicate notes.
- Overview and dashboard: read and unread shown as in the inbox. No PHP warnings from crafted URLs.

## 3.1.1

- Opening a message marks it read, and replying to or forwarding a message marks the original read. The Mail API does not do this when the text is fetched.
- Translation template (languages/mailweb.pot) brought up to date.

## 3.1.0

- Mail menu: Inbox, Overview and Settings; Settings and Overview links on the Plugins screen.
- Mail lists are WordPress list tables: checkboxes, bulk actions, row actions, search and pagination.
- One address parser for every input; the 5-minute schedule is registered once.
- Unused functions removed.

## 3.0.0

- Now a standalone product: slug, folder and text domain `mailweb`; functions, options, hooks and the queue table renamed to `mailweb_`.
- Mailboxes come only from the API token; choose which may send and the default From in Mail → Settings. Webhook secrets per mailbox.
- Webhook address is now `/wp-json/mailweb/v1/mail-in`.
- Secrets saved on the settings screen are encrypted.
- Uploaded attachments are checked against the 10 MB total before they are read.
- FluentCRM feed settings: on/off, tag and mailboxes.
- Website forms folder and the block under signatures are now extension points (`mailweb_forms_source`, `mailweb_after_signature`).
- All text translatable (text domain `mailweb`, `languages/mailweb.pot`).
- Removed: copying mail into WordPress posts, and the old reply screen (both had been switched off).

## 2.9.3

- FluentCRM's dashboard no longer shows the "Set Up FluentSMTP" card; Mailweb sends the site's email.

## 2.9.2

- Removed the 2.9.1 change (no second signature on emails with their own); back to 2.9.0 behaviour.

## 2.9.0

- FluentCRM sync for mail is back: each incoming email from a person finds or creates their contact (tag "Emailed us") with a note holding the full text and an "Open in Mail" link; replies sent from Mail are noted too. Checked every 5 minutes and when the webhook fires; `wp mailweb crm-sync --all` catches up.

## 2.8.0

- Renamed from Wug Mail to Mailweb. The folder, settings, webhook address and everything saved stay the same.

## 2.7.0

- The SMTP connection (mailbox, password, server, port, sender name, default Reply-To) moved here from Kits Core: all of a site's mail is now in Mailweb. Same saved settings; nothing to re-enter.

## 2.6.0

- Plugin Check fixes: output escaped where it is printed, request values sanitised, nonce checks where uploads are read, translator comment for the unread count.
- Plugin information and this readme.

## 2.5.2

- Countdown campaign strip under signatures, with a line on what the campaign is about.

## 2.4.0

- Campaign strip under signatures.

## 2.3.0

- Signatures keep their line breaks. Replies go from a chosen mailbox.

## 2.2.0

- Inbox redesigned with the WordPress list table, an "All mailboxes" view and edit-screen layouts.

## 2.0.0

- A real inbox in WordPress through the Hostinger Mail API.

## 1.0.0

- Incoming mail, Mail menu with unread count, dashboard widget.
