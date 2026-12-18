# Handover prompt: update Keyword Rank in InsightWeb to match the approved spec

Written 18 Dec 2026. Paste this into the session that takes over the Keyword Rank work. Run it before the Recommendations handover (`handover-recommendations.md`), because Recommendations' REC-C1 depends on Keyword Rank eligibility (F3).

## The spec
Keyword Rank (Notion): https://app.notion.com/p/429bb710b9ab817f951afe50eb260ab5
Read it in full before doing anything else, in particular:
- Decisions (2 Dec 2026)
- Audit (17 Dec 2026): Verdict, Main code findings (P0), Conclusions, Blocking decisions (both decided 18 Dec), Synthetic-data audit
- Method, the cohorts KR-C1 to KR-C5, and Weights, missing data and formula
- Data dictionary
- The owner rulings F1 to F11 of 18 Dec 2026, written in where each one applies

Related pages, read only where the spec points to them:
- Scoring System hub: https://app.notion.com/p/42abb710b9ab819196dbf29aba875889
- Recommendation Engine (its REC-C1 uses Keyword Rank eligibility, ruling F3): https://app.notion.com/p/429bb710b9ab81439ad1c025d72ac42e

## What exists today (checked 18 Dec 2026)
InsightWeb 1.7.0 on Kits `main`. `main` is changing every day, so pull it first and work from the latest commit.
- `includes/functions/score.php` has a single keyword score with a floor of 55 (`insightweb_si_score_floor()`, line 140) and the dispositions focus-page (has a page, ranks 4 to 20) and write-page (no page, not ranking, score at or above the floor).
- No implementation of the approved five-cohort model (KR-C1 to KR-C5, Option B weights, coverage, minimum coverage) was found. Confirm this or prove it wrong.
- Some rulings are already in: B10 keeps brand terms out of the click curve (F8), and bug 24 makes content-gap volume read Glimpse and Keyword Planner (F5). Check each one against the spec; do not redo it.

Files, all present. Re-read each one before relying on the spec's "Logic compiled from the code (1 Dec 2026)" section:
- plugins/insightweb/includes/functions/: score.php, compute.php, rising.php, rising-drops.php, content-gaps.php, dry-run.php, keyword-disposition.php, rec-sources.php (the Keyword Rank gap feed)
- plugins/insightweb/includes/integrations/serp-drivers.php
- plugins/insightweb/includes/db/: keyword-sync.php, keyword-rules.php
- plugins/insightweb/includes/cron/snapshot.php
- plugins/insightweb/admin/tables/class-insightweb-keywords-table.php
- plugins/rankweb/includes/modules/content-analysis/focus-keywords.php (read only; RankWeb is out of scope unless the owner approves)

Test harness (read-only, outside Kits): the `keyword-rank-harness` folder next to the Kits checkout on the owner's machine. It is not a git repository.
- SPEC.md has the approved model written as a contract: cohorts by position, Option B weights, score and coverage formula, the 50% minimum coverage, and the floor of 55.
- audit/ lists the numbers hard-coded in the current PHP scoring path.
- oracle/ is an independent implementation of the expected results.
Use it to check your work. Do not copy it into Kits, and do not change it.

## Step 1: gap report (read-only; change nothing)
For each item give:
- the spec section, with a link to it
- what the code does today, with file:line
- what the spec requires
- the status: matches / differs / missing / not applicable
- the smallest change that would close the gap

Cover at least:
- **The P0 code findings in "Audit (17 Dec 2026)":** is each one still open?
- **Cohorts by position** (p = 28-day position, else live position):
  - KR-C1: position 3 or better
  - KR-C2: above 3, up to 10
  - KR-C3: above 10, up to 20
  - KR-C4: above 20
  - KR-C5: not ranking
- **The four signal states and the formula:**
  - score = sum(W × S over scored signals) ÷ sum(W over scored signals)
  - coverage = weight that has data ÷ weight that applies
  - below 50% coverage the result is "not enough data"; exactly 50% is scored
  - Missing is never counted as 0; Not applicable is left out of both sums
- **Option B weights per cohort,** as on the page (Option A is for comparison only).
- **Rulings F1 to F11,** each one: in the code, partly in, or missing. In particular:
  - F3: the eligibility that REC-C1 relies on
  - F5: volume from Keyword Planner and Glimpse only
  - F8: brand terms kept out of the ranked list
  - F9: floor 55, provisional
  - F10: availability decided per site and window at run time
  - F11: zero expected click rate counts as Missing
- **How focus-page and write-page relate to the cohorts and the floor.**
- **Data dictionary:** band edges by source, inputs, settings, outputs and telemetry. Check names, types, defaults and where each one is stored.
- **The AI Overviews and AI Mode measurement** (approved 2 Dec).
- **The Keywords table in admin:** does it show what the spec says?

End the report with the gaps in the order you would fix them, with the reason for that order. Then send the report to the owner and wait for approval before writing any code. The owner may approve some items and not others.

## Step 2: changes (only after the owner approves)
- Work on a branch and open a PR in the usual Kits flow. Do not merge it yourself.
- Make one focused commit per gap, with the gap and the spec section in the commit message.
- Add tests for every rule you change, in particular:
  - each cohort edge (3, 10, 20, not ranking)
  - Missing is not 0
  - coverage at, just below and just above 50%
  - F3, F8 and F11
- Where it fits, check your results against the harness oracle and report any difference.
- Run the repository's lint, static analysis and tests, and report their actual output.

## Rules (from the owner)
- Do only what is asked. Make no changes outside Keyword Rank and no "while I'm here" changes. If something is unclear, ask before acting.
- Do not change weights, the floor (55), the 50% minimum coverage or any threshold. The spec sets them, and testing them comes later.
- The InsightWeb version stays at 1.7.0. Do not bump it.
- Make no changes to the Kits repository beyond what the owner approves from the gap report.
- Recommendations work runs separately (see `handover-recommendations.md`). Where a change touches shared files (score.php, compute.php, rec-sources.php, keyword-disposition.php), say so in the report before changing anything.
- Do not touch production. Use databases with SELECT only, and print no secrets.
- No dummy inputs, no invented validation and no fake data. Live data will exist only once this is built, so missing live data is not a blocker and does not need raising.
- Do not touch the untracked files j82.txt and t82-ga4-keys.txt in Kits. They are not yours.
- Do not edit the Notion pages. If the code shows the spec is wrong, list it in the report and the owner will decide.
- Do not claim anything is done without fresh evidence: test output, a diff, or file:line.
