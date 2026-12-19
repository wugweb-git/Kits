# Handover prompt: update Recommendations in InsightWeb to match the approved spec

Written 18 Dec 2026. Paste this into the session that takes over the recommendation work.

## The spec
Recommendation Engine (Notion): https://app.notion.com/p/429bb710b9ab81439ad1c025d72ac42e
Read it in full before doing anything else. It is the approved model: decisions from 2 Dec 2026, owner rulings from 18 Dec 2026, cohorts REC-C1 to REC-C4, Opportunity Intelligence, weights and formula, and the Data dictionary.

Related pages, read only where the spec points to them:
- Scoring System hub (shared value types, cohorts, weights): https://app.notion.com/p/42abb710b9ab819196dbf29aba875889
- Keyword Rank (REC-C1 depends on its eligibility, ruling F3): https://app.notion.com/p/429bb710b9ab817f951afe50eb260ab5
- SEO Score (the REC-C3 AI-made content block comes from SEO-C6): https://app.notion.com/p/429bb710b9ab8193ad9dc286336f7821

In this repository, `plugins/insightweb/docs/recommendations-spec.md` is the build spec for the stored records (the `insightweb_rec_*` tables, lifecycle and history). Read it too. A gap between it and the Notion page goes in the report.

## The feature already exists (checked 18 Dec 2026)
Recommendations are already built in InsightWeb 1.7.0 on Kits `main`. `main` is changing every day, so pull it first and work from the latest commit. The code has about ten recommendation types: `striking`, `gap`, `duplicate`, `low-ctr`, `not-indexed`, `pagespeed-flag`, `clarity-flag`, `crawler-access`, `bing-crawl` and `real-conflict`, and `tests/rec-rule-ready-test.php` expects eleven rules. Map every rule to its spec cohort (REC-C1 to REC-C4), and list any rule that fits no cohort and any cohort check that has no rule.

This job is to bring the existing code in line with the spec, not to build it again. Do not rewrite or replace working code because the spec words something differently. Change only what the spec actually requires.

These files make up the feature, all in plugins/insightweb/. Re-read each one before relying on the spec's "Logic compiled from the code (1 Dec 2026)" section:
- includes/functions/: recommendations.php, recommendation-log.php, rec-carry.php, rec-check.php, rec-conflicts.php, rec-labels.php, rec-patterns.php, rec-sources.php, rec-view.php, keyword-disposition.php, score.php, compute.php, content-gaps.php, rising.php, site-notes.php
- admin/pages/recommendations.php
- admin/sections/overview/recommendations.php

## Step 1: gap report (read-only; change nothing)
Compare the current code with the spec, item by item, and write a gap report. For each item give:
- the spec section, with a link to it
- what the code does today, with file:line
- what the spec requires
- the status: matches / differs / missing / not applicable
- the smallest change that would close the gap

Cover at least:
- **Cohorts:**
  - REC-C1 Visibility
  - REC-C2 Click-capture
  - REC-C3 Content: duplicate pages, content gaps, AI-made content
  - REC-C4 Page-quality

  Check each one's triggers and its check notes.
- **The 18 Dec 2026 rulings.** Work from "Reconciliation with the 18 Dec 2026 rulings" on the page, covering every ruling listed there. In particular:
  - F3: REC-C1 only for keywords that pass Keyword Rank eligibility.
  - F5: search volume from Keyword Planner and Glimpse only.
  - F8: brand terms kept out of the ranked list.
  - F9: floor 55, provisional.
  - F10: whether a source has data is decided per site and window at run time, never assumed.
  - F11: zero expected click rate counts as Missing.
- **Missing data:** the four states and the formula, as in "Weights, missing data and formula". Missing must never be counted as 0.
- **Opportunity Intelligence:** the recommendation object, patterns, evidence and confidence, lifecycle, and the implementation sequence (sections 1 to 10).
- **Data dictionary:** every input, setting and output. Check names, types, defaults and where each one is stored.
- **The recommendation log, the admin screen and the overview section:** do they show what the spec says they should?

End the report with a short list of the gaps in the order you would fix them, with the reason for that order. Then send the report to the owner and wait for approval before writing any code. The owner may approve some items and not others.

## Step 2: changes (only after the owner approves)
- Work on a branch and open a PR in the usual Kits flow. Do not merge it yourself.
- Make one focused commit per gap, with the gap and the spec section in the commit message.
- Add tests for every rule you change, in particular:
  - Missing is not 0
  - F3 eligibility
  - F8 brand exclusion
  - F11 zero expected click rate counts as Missing
- Run the repository's lint, static analysis and tests, and report their actual output.

## Rules (from the owner)
- Do only what is asked. Make no changes outside the recommendation feature and no "while I'm here" changes. If something is unclear, ask before acting.
- Do not change weights, the floor (55) or any threshold. The spec sets them, and testing them comes later.
- The InsightWeb version stays at 1.7.0. Do not bump it.
- Make no changes to the Kits repository beyond what the owner approves from the gap report.
- Keyword Rank work runs separately (see `handover-keyword-rank.md`). Where a change touches shared files (score.php, compute.php, rec-sources.php, keyword-disposition.php), say so in the report before changing anything.
- Do not touch production. Use databases with SELECT only, and print no secrets.
- No dummy inputs, no invented validation and no fake data. Live data will exist only once this is built, so missing live data is not a blocker and does not need raising.
- Do not touch the untracked files j82.txt and t82-ga4-keys.txt in Kits. They are not yours.
- Do not edit the Notion pages. If the code shows the spec is wrong, list it in the report and the owner will decide.
- Do not claim anything is done without fresh evidence: test output, a diff, or file:line.
