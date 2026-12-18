# Recommendations: records specification

Source: the Notion page "Recommendation Engine" (Method: Guardrails; Review tables 4 to 6; Opportunity Intelligence
section 9). This file is the build spec for the stored records. Rules that decide (which items exist, their impact)
belong to the engine (recommendations.php, compute.php); this file says how their results are kept.

## Tables

All tables use the site prefix and `insightweb_rec_*` names, created by `insightweb_si_install()` (schema version 5).

| Table | Purpose | Rows |
| --- | --- | --- |
| `rec_issues` | Identity and current state of each issue | one per issue id; updated |
| `rec_attempts` | One row per evaluation of a run | many; pruned after the window |
| `rec_observations` | Each issue's figures in each attempt | one per issue per attempt; never overwritten; pruned with its attempt |
| `rec_history` | What happened, in order | append only; never updated or deleted |
| `rec_links` | Dependencies and bundles | one per link |

`rec_issues` columns: `id` (char 12, key), `type`, `cohort`, `target`, `title`, `detail`, `place` (ranked, fix_first,
investigate), `state` (lifecycle), `decision`, `hold_reason`, `review_date` (Y-m-d or empty), `reason` (rejection key),
`group_key` and `members` (duplicate groups), `rule_id`, `rule_version`, `impact` and `impact_kind`, `confidence`,
`ease`, `priority`, `figures` (current figures, JSON), `decided` (snapshot at the decision, JSON), `payload` (the latest
accepted engine item, JSON, every key kept), `not_evaluated` (flag), `last_run`, `last_ran`, `state_at`, `checked_at`,
`created`, `updated`.

`rec_attempts`: `attempt_id` (key), `run_id`, `rule_version`, `status` (complete or failed), `accepted` (0 or 1),
`ran_at`, `items`.

`rec_observations`: `id`, `attempt_id`, `issue_id`, `run_id`, `place`, `impact`, `impact_kind`, `confidence`,
`priority`, `rule_version`, `ran_at`, `item` (JSON). Unique on attempt and issue.

`rec_history`: `id`, `issue_id`, `kind` (state, decision, round, check, membership, link, flag), `at`, `from_value`,
`to_value`, `round_no`, `round_ref` (the round a check belongs to), `run_id`, `result` (helped, same, worse),
`what_changed`, `reason`, `before_json`, `after_json`, `explanation` (the explanation record; not `explain`, a MySQL reserved word that stopped schema 6 creating the table), `note`.

`rec_links`: `id`, `kind` (depends or bundle), `issue_id` (the dependant, or a bundle member), `other_id` (the
prerequisite issue, or the bundle id), `created`. Unique on kind, issue and other.

Times are stored in UTC.

## Ids

- Issue id: the engine's 12 hex characters. Built as the first 12 hex of md5 of type and target when an item has none.
  A duplicate group's target is its shared normalised key, so its id does not change when an address joins or leaves.
- Pages not indexed are classed by Google's reason (`insightweb_rec_index_class()`: error, google_choice, unknown,
  intended, other). An error is one issue per page (fix first, tier one). The others are one issue per class and site
  section (`insightweb_rec_section()`, the first path segment, `home` for `/`): target and `group_key` are
  `class:section`, so the id stays when pages join or leave. A group keeps at most 50 sample `members`, its true
  `member_count` and a `members_hash` of every page; a membership line is written when the count or the hash changes,
  with the pages that joined and left only while both lists are complete (50 or fewer), else the counts before and after.
  Google's choice and unknown groups are fix first, tier two; intended and other groups are Investigate. In tier two,
  Google's choice groups (found but not indexed) come first by impressions; unknown groups ("URL is unknown to
  Google") come after them, ordered by page count, and are kept out of the click-ranked list (they have no clicks to
  rank by; agreed 11 Dec 2026). A page left
  out on purpose that had impressions in the window is also an issue of its own (fix first, tier two).
- Run id: rule set version and the end date of the 28-day window, for example `v3:2026-12-06`.
- Attempt id: run id, `@`, the unix time it ran; a second attempt in the same second gets `.1`, `.2`.
- Bundle id: `bn` and 10 hex of md5 of the sorted member ids (the same set gives the same bundle).

## Attempts and the accepted attempt

- Every evaluation of a run is an attempt. Attempts are never overwritten.
- An attempt is `complete` when every source the rules need is working and fresh (or not installed or switched off),
  `partial` when Search Console is working and fresh but another needed source is not, and `failed` otherwise (a site
  with no Search Console is always failed). `insightweb_rec_attempt_status()`.
- Complete and partial attempts can be accepted. Failed attempts are stored with their observations, but never accepted.
- One attempt per run id is accepted: the latest complete or partial one. Current figures and the ranking read only that attempt.
- Each rule is judged on its own sources (`insightweb_rec_rule_eval()`): a rule is evaluated when each of its sources is
  not installed, switched off, not connected, or working and fresh. A rule with a stopped source runs with no items.
  A source the owner never connected is a choice, like switched off: it does not make every run partial.
- The daily run keeps at most 100 items per rule (filter `insightweb_rec_per_rule`), each rule's own best first, and
  does not cut the merged list (`insightweb_rec_daily_list()`). The quota also gives, per rule, how many items it left
  out (the cut count, shown on the screen) and their issue ids (used by this attempt only, not kept). The screens ask
  for no quota and show the first items, as before.
- Per attempt, the option `insightweb_rec_attempt_rules` (not autoloaded, the latest 60 attempts, the oldest pruned)
  keeps which rules were judged, the cut counts, the state of each source that stopped a rule, and the quota. The
  Recommendations tab reads it under "Last run" (rules not judged today, and "100 shown of 300").
- Accepting an attempt sets the issues' current figures and clears their "not evaluated" flag.
- A rerun of the same window adds an attempt; it never adds a second issue and never loses a figure.

## Lifecycle states

| State | Meaning |
| --- | --- |
| open | found and not closed; carries a decision |
| deferred | held on purpose (decision hold), with a hold reason and a review date |
| rejected | the owner says it is not a real issue; has a reason |
| done | the fix is made; a round starts with the figures then |
| checked | the check's result is recorded (day 20) |
| no longer applies | an accepted attempt that judged its rule no longer finds it |

Allowed moves:

- open to deferred, rejected, done, no longer applies
- deferred to open (date, another decision, or material change), rejected
- rejected to open (put back, or material change)
- done to checked (the check), open (put back)
- checked to open (worse at the check; or it fires again in a later accepted attempt)
- no longer applies to open (it fires again)

Any other move is refused. Put back keeps the entry and adds a history line.

## Decisions

Set while the issue is open or deferred. None, act, investigate, monitor, hold.

- act: do the recommended action; looked at again when it is marked done.
- investigate: the impact cannot be worked out or a conflicting signal is present. Also the unranked place.
- monitor: watch with no action; review date set by the owner, default one window (28 days).
- hold: defers the issue (state deferred); needs a hold reason; review date default one window.
- none: no decision yet.

Every decision keeps an explanation record: facts, sources, window (28 days), rule id and version, context, counter
signals and evidence state.

## Material change

Against the snapshot taken at the decision (impact, trigger value, evidence keys), a change is material when:

- impact moves by 20% or more (relative), or goes from a known zero to a value, or becomes known or lost;
- the trigger value crosses a threshold it did not cross (striking: 3.5 and 20.5, that is positions 4 to 20; duplicate: 1.5);
- a source or pattern appears that the snapshot did not have.

A material change reopens a rejected or deferred issue (decision reset to none) and clears monitor on an open one.

## Suppression

- Rejected: hidden from the open list. Comes back only on a material change, or on put back by the owner.
- Deferred: hidden from the open list. Comes back on its review date (the daily job, `insightweb_rec_run_reviews()`), a
  material change, or a decision that is not hold.
A recurring problem is never hidden for good: it returns on a material change.

## Expiry and checking again

- An accepted attempt that does not find an open issue moves it to "no longer applies" (history kept) only when the
  attempt judged the issue's rule (`rule_id`, else `type`) and did not find the issue at all. An issue the attempt
  found but the quota left out of the list stays as it is, not flagged: expiry is decided by the issue's id, never by
  how many items a rule lost, so a rule over its quota every day still expires what it no longer finds. When the rule
  was not judged, the issue stays and is flagged "not evaluated" (`insightweb_rec_rule_expiry()`).
- A failed attempt never expires: the open and deferred issues it did not find are flagged "not evaluated". The flag
  clears on the next accepted attempt that judges the issue's rule.
- An issue whose last accepted run is more than 28 days old is shown as stale until the next run.
- Checked issues and no-longer-applies issues fire again (open) when a later accepted attempt finds them.

## Dependencies

- "Depends": an issue waits on a prerequisite. A dependency that would close a loop is refused; the pair is flagged in history for the owner.
- While the prerequisite is open or deferred, the dependant shows "waiting on" it. A rejected or no-longer-applies
  prerequisite drops the dependency (history line on each dependant).

## Bundles

- A bundle groups issues done as one task. Each member keeps its id, evidence, decision and check.
- A bundle is done when every member is done or checked. One member reopening does not reopen the others.

## Rounds and checks

- Marking done writes a round: the figures then (`before_json`) and "what was changed" (`what_changed`, one line, owner's text).
- The check runs 20 days after marking done: a 3-day lag, a 14-day window, then a 3-day lag so the window is final
  (filters `insightweb_rec_check_days` for the window, default 14, and `insightweb_rec_check_lag`, default 3). It compares
  the 14 days before the change with the 14 days from day 3 after it, against the rest of the site (the control), and
  writes a check row. Its result (helped, same, worse, unclear) comes from `insightweb_rec_check_eval()`. "Unclear" means
  too little data: the item stays checked and the screen says so. Worse reopens the issue on its own.
- Each round is checked once. Rounds stay in history.

## History

Append only. Kinds: `state`, `decision`, `round`, `check`, `membership` (duplicate group addresses added or removed,
as JSON: the pages that joined and left, or the counts before and after for a large group), `link`, `flag`. Nothing in history is updated or deleted.

## Retention

- Attempts and observations older than the daily-rows window (`insightweb_si_keep_days`, default 90) are deleted during
  the daily rollup. Issues, history and links are never deleted, and an issue keeps its current figures.
- Uninstall backs up the five tables and then drops them (uninstall.php, with the other tables).

## Migration of the earlier log

- `insightweb_rec_log` (one option) is copied once into the records by `insightweb_migrate_rec_log()`
  (includes/core/migrate.php), on the first admin request and on the daily job.
- Each entry gives one issue, its state, reason and the round and check it had; the whole old entry is kept in the
  payload under `legacy`. Done entries become done, or checked when they had a result; rejected keep their reason.
- Entries whose issue already exists are skipped, so a second run copies nothing. The option is never written or deleted.
- Marker option `insightweb_rec_store` is set once the copy has run; from then on the screens read the records.
- Before the marker, reads use the old option, and writes run the migration first.
- The copy and the marker need all five tables. Schema 6 recorded its version without the history table on MySQL, so
  issues copied then have no history; from schema 7 the migration copies the history of such an issue once (only when it
  has no history row) and then sets `insightweb_rec_history_fill`. Nothing is deleted.

## Screens and reads

- `insightweb_rec_log()` returns the earlier shape (id => entry) for done, checked, rejected and deferred issues.
- Opening a screen reads only: it creates no issue, attempt, observation or check. The check runs with the daily
  job only (the Recommendations tab no longer runs it on opening).
- The tab draws three places from the store: fix first (tier one, then page quality and duplicates side by side), ranked
  by priority, and investigate. One page appears in one place. The other views are the lifecycle states.
- Before the first accepted run both screens say so and show the on-the-fly list as a preview, with no actions.
- Writes from the tab go through one admin-post action (`insightweb_rec_act`), with a nonce and the capability check.
- What is shown is worked out in `includes/functions/rec-view.php` (pure; `tests/rec-view-test.php`).

## Not in this spec

- Impact kinds other than clicks are carried in `impact_kind`; their scoring is the engine's.
- The explanation text and the screens are the admin's (sub-session E).
