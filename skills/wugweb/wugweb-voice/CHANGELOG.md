# Changelog

## Owner rulings of 2026-12-07, after the 0.4.0 release (version stays 0.4.0 until the owner raises it)

The owner answered four questions in a choice dialog. The answers are recorded as R-012 to R-016 in `references/corpus.md`; later answers the same day are R-017 and R-018.

- Samples: he wrote the six old service pages alone (R-012). S-001 to S-006 are unedited originals. Five count in the service-page mode; S-005 is held back. Reading each page as its own original is the coordinator's reading and he can reverse it.
- Proposals P-01 to P-05 accepted (R-013). Four modes added to `references/modes.md`: service page, one-liner, product and UX critique, strategic and technical writing. The mode list now has sixteen keys. S-001 to S-006 moved from card to service page.
- Candidates (R-014): twelve new confirmed rules, V-07 to V-18 in `references/voice.md`, from C-01, C-02, C-05, C-06, C-09, C-12, C-13, C-21, C-24, C-25 and C-26. C-10 confirmed as already covered. C-14 accepted as a method. C-20 not for now. Eleven candidates stay open; sixteen are in a new "Settled candidates" table.
- Words (R-015): sixteen filler words confirmed in `references/words.md`. The check now flags each as an error in the clarity group. "Innovative" and "sophisticated" stay candidates.
- Boundary (R-016): Voice is to be a capability of its own inside Identity Prism; this folder stays the master copy of the approved rules for now.
- Overall persona figure: `scripts/persona.mjs` no longer reads or shows the persona system's one overall confidence figure or its changes, on the approved boundary (R-016) and the owner's word of 2026-12-07. The sentence in `references/persona.md`, the "Persona confidence" column in the growth table and the change value are gone; the rebuilds table lists dates only. A new `render` command rewrites `references/persona.md` from the last recorded ingestion without reading a snapshot. The row already in `stats/ingestions.jsonl` is unchanged and still holds the old figure; it is dropped as the row is read.
- Persona voice words (R-017): he accepted five of the persona system's six voice words as true of how he writes (direct, architectural, philosophical, concise, modular). "Declarative" is not accepted, "engaging" is his open question, and he said the list can be more. This adds no voice rule and changes no label; the words are for the persona system's own drafts.
- Open items settled on delegation (R-018): the owner said "recommend and fill it on my behalf". The session, not the owner, made the call: C-07, C-08, C-11, C-22 and C-23 are "No for now"; C-16 to C-19, C-03 and C-04 stay open; "engaging" is not added. Six candidates are open and twenty-one settled. Nothing is confirmed as a rule, and he can reopen any of it.

What a caller will notice: a draft holding one of the sixteen words now gets an error where it used to get a question, so `scripts/check.mjs` exits 1 on it. The regression baseline was saved again for that reason: "robust" in the off-voice test draft moved from a question to an error. The service-page mode reports "medium at most"; every other mode still reports low.

Not done: the five counted samples have not been read for features (the originals are on the test server), so no observed rule exists. V-07 to V-18 are checked by a reader, not by the script. Eval cases 1 and 3 had one expectation each reworded to match; neither has been re-run, and the saved results of 2026-11-19 are against the old wording.

Also changed: `SKILL.md` and `README.md` status lines; `references/corpus.md` no longer calls Identity Prism "background only"; `scripts/test.mjs` tests the new state; `stats/README.md` regenerated.

## [0.4.0] 2026-12-07

Released on the owner's word of 2026-12-07.

- 2026-12-07, after the release, version stays 0.4.0: `scripts/validate.mjs` counts only the eval cases, so it reports 14, not 29. `README.md` lists `scripts/validate.mjs`, `LESSONS.md` and `LICENSE`. Saved runs, graded results, the regression baseline and the conformance set are still parsed.

Ruling recorded (`references/corpus.md`):

- R-011: the voice covers active and passive voice, style, tone and mood. Scope only. This is the only owner ruling in this release.

Correction, same day: five proposals from an outside assistant (confirm C-01, C-12 and C-13; four new modes; a four-way separation) were first recorded as owner rulings R-012 to R-016. The owner said they were not his. They are now P-01 to P-05 under "Proposals, not rulings", and everything built on them was undone: no quality rule is confirmed, no mode was added, and S-001 to S-006 are filed under card again.

Changed:

- `references/voice.md`: a "What the voice covers" section; four new empty slots (active and passive voice, tone by intent, mood, style); six new candidates, C-16 to C-21, from two AI agents' descriptions of the owner's style. Six more, C-22 to C-27, from a direction document written by an AI assistant in another session.
- `references/modes.md`: a "Proposed modes" section. The mode list itself is unchanged.
- `references/corpus.md`: two new columns, "Derived from" and "Authorship evidence"; S-007 recorded as derived in part from S-001 to S-006; a "Proposals, not rulings" table.
- `references/words.md`: five more candidate words (innovative, revolutionary, best-in-class, next-generation, synergy) and a list of candidate preferred terms. The check now raises the five as questions.
- `scripts/check.mjs`: a derived or unverified piece never counts towards confidence; columns are found by heading. Every finding has a severity (error, warning, information) and a group (correctness, clarity). Heading case, the spaced hyphen and "program" are warnings. Warnings alone now give "pass with warnings" and exit 0. Text measures are printed as information only.
- `scripts/persona.mjs`: the same counting rule.
- `scripts/regress.mjs` and `evals/baseline.json`: new. The findings on the two test drafts are compared with a saved baseline.
- `evals/conformance.json`: new. Five prompts for every supported agent. Not run.
- `scripts/test.mjs`: tests for all of the above.
- `SKILL.md`: severity, and the two new sample fields. The note on the EU AI Act moved to `references/handoff.md` to keep the file inside its word limit.

Behaviour that changes for a caller: a draft with only warnings used to exit 1 and now exits 0.

## [0.3.1] 2026-11-19

### 2026-12-07 (status lines corrected, no version change)

- `SKILL.md`, `README.md` and `references/corpus.md` said no samples had been supplied and the ledger was empty. Seven samples are on file and none is counted; the three files now say so and point to `stats/README.md`.
- `SKILL.md` lists `references/confidence-standard.md`, `references/persona.md`, `references/digital-twin-source.md` and `stats/` in its files table, and the confidence section points to the standard.
- `README.md` status gives the eval run of 2026-11-19 (28 of 30 expectations met, five cases waiting on samples).

### 2026-12-07 (owner: connect the persona system, and show growth per ingestion and current stats)

- New `scripts/persona.mjs`. `import <snapshot.json>` reads one snapshot of the owner's persona from outside the repository and takes in only the parts about writing: voice words, sentence and punctuation measures, directness, formality, verbosity, abstraction and urgency. How he decides and any summary of him as a person are left where they are. Everything taken is a candidate; no rule is added.
- New generated `references/persona.md`, and `stats/README.md` with `stats/current.json` and `stats/ingestions.jsonl`: where the skill stands, confidence by mode, output measures (test expectations met, and how often he accepted what the persona produced), and one row per ingestion with the change since the last.
- First ingestion recorded for 2026-12-07.
- New `references/confidence-standard.md` (owner, 2026-12-07): one standard shared with the persona system. Confidence is per kind of piece, tied to the count of his own examples, at three levels. An overall figure is never shown as the confidence of his voice.
- Ruling R-010 (owner, 2026-12-07): Wugweb and the owner are the same, with the same voice and tone. Candidate C-15 (a separate studio persona) is rejected.
- The seven samples and rulings R-007 to R-009 that another session added on 2026-12-02 are committed with this change.

Raised from the locked 0.3.0 on the owner's word of 2026-11-19 ("Version numbers are unchanged ... fix").

- Packaging for use in any agent (owner, 2026-11-19): `LICENSE` (MIT), `LESSONS.md` (what the skill learns from use, and which rule each lesson changed), a link under `.agents/skills/` so Codex and the other agents that read the Agent Skills layout load this folder, and an entry in the plugin marketplace file. No rule of the skill changed in this release.
- `scripts/validate.mjs` added: a structure check of the package.
- Includes the two same-day entries listed under 0.3.0 below: the review fixes, and the digital-twin plan document recorded as a source of candidates.
- The skill is still structure only: no voice rule drawn from samples exists until the owner supplies samples.

## [0.3.0] 2026-11-17

### 2026-11-19 (owner: "add this in wugweb-voice skill", under the locked 0.3.0, no version change)

- New `references/digital-twin-source.md`: a record of the plan document "Wugweb Digital-Twin Skill: wugweb-work" the owner supplied. It was written by an AI model, so it is a source of candidates and never a sample.
- `references/voice.md`: candidates C-07 to C-15 from that document's persona and voice section. C-15 (a separate studio persona, with the owner's voice only on request) conflicts with the one-voice ruling of 2026-11-16 and is held, not applied.
- `references/words.md`: "state-of-the-art" and "game-changing" added to the candidate word list on that source.
- Nothing confirmed or observed was changed. The parts of the document that are not voice are listed in the new file with the skill each belongs to.

### 2026-11-19 (review fixes, under the locked 0.3.0, no version change)

- `scripts/check.mjs` now exits 1 whenever the result is fail, including an untraced number or quote with no other flag; before, it exited by flag count only. Its note names steps 3 to 8 as the ones that need a reader. `SKILL.md` and the script header say the same. New test for the exit code.
- `scripts/test.mjs` is read-only: it compares the built files in memory against the files on disk and no longer rewrites them. `scripts/build.mjs` exports its outputs for that.
- `evals/evals.json` says 0.3.0, and eval 9 uses the observed bar from `SKILL.md` (three unedited samples in the mode).
- The Notion page "Wugweb Profile (Master) - 2023" is recorded as an approved voice source (owner, 2026-11-17) in `SKILL.md` and `references/corpus.md`: a source to read, not yet a calibrated sample set.
- `wugweb-engineer` named as the seventh skill, no link, in the same words as its own handoff file: `SKILL.md` table, `references/handoff.md`, `metadata.json`.
- `references/corpus.md` R-002: the real copy is the repo folder; the claim of a copy in the user skills folder is removed.
- `SKILL.md` lists `agents/openai.yaml` among the generated files; the README usage line shows `--sources`; the 0.2.1 entry below now says `README.md` and `metadata.json` are edited by hand.

### 2026-11-19 (eval graders folded, owner request)

- Folded the 26 per-assertion grader files into each case's `case.yaml` under `expected_outcome`. Each test case is now `prompt.md` plus `case.yaml`; `.md` count dropped from 47 to 21. Note: this diverges from the sibling eval layout (siblings keep one grader per assertion) and the cases are no longer in the `claude plugin eval` grader format. The skill's own `test.mjs` and `evals/evals.json` are unaffected and pass. No version change.

### 2026-11-19 (sibling conformance, under the locked 0.3.0)

- Listed `references/standing-rules.md` in the SKILL.md Files table, matching wugweb-seo, wugweb-kits and wugweb-work.
- Removed the per-reference `Version` stamps from the reference files; siblings carry none, and the version lives once in SKILL.md and metadata.json. No version change.

### 2026-11-19 (under the locked 0.3.0, no version change)

- Fixed the export test: it now looks for the standing-rules marker in the file's own case (`marked copy`), matching the file and the wugweb-seo convention. Regenerated `AGENTS.md` and `export/wugweb-voice.md`, which were stale on main.
- Recorded sample provenance (R-006): samples are shared while using the skills, pieces the owner supplies or approves as work is made.

- Two candidates recorded in `references/voice.md` (C-05 not decorative or hype-driven, C-06 outcomes over hype), from `brand_guidelines/`. Candidates only; not applied, not flagged. No version change.

- Eval run, 2026-11-17: fixes only, no version change. `scripts/check.mjs` now returns fail when a number or quote has no source supplied (new `--sources` flag for when the caller has given them); `SKILL.md` and `references/words.md` say to raise unruled filler candidates and never drop them in a rewrite. `scripts/test.mjs` updated.

- Fix, no version change: `references/modes.md` linkedin-post row said "First person plural", which clashed with the owner's we or I ruling. It now says the pronoun is his pick per piece.

- Owner answered "all yes" on the pending list, 2026-11-17. Version stays 0.3.0 (his lock). Applied: `references/handoff.md` names the `wugweb-strategy` signal log (`references/topics-and-calendar.md`) as a read-only input, its words vocabulary candidates only; a 40 to 60 word `summary` field in the response; translated copy and working preferences recorded as out of scope; the "we" or "I" choice is the owner's per piece, not a fixed rule (`SKILL.md`, `references/modes.md`); helper list confirmed, kept in `references/tooling.md` only; `references/standing-rules.md` is a marked copy of the standing rules, built into the export and checked against `docs/skills/STANDING-RULES.md` by `scripts/test.mjs`. Writing samples: the owner will supply source material; none received yet, so the voice is still uncalibrated.
- Version locked at 0.3.0 by the owner. Do not bump, not even to 0.3.1, without the owner's say.
- No change to the method, the rules or the files; the version number is set and pinned only. The 0.2.1 portability package carries forward.


## [0.2.1] 2026-11-17

- Portability package, matching the other Wugweb skills: `AGENTS.md`, `adapters/cursor/wugweb-voice.mdc`, `adapters/chatgpt/instructions.md`, `agents/openai.yaml`, all generated by `scripts/build.mjs`, plus `README.md` and `metadata.json`, which are edited by hand. Every generated file leaves out the corpus ledger.
- `scripts/build.mjs` now compiles the whole package, not just the export.
- No change to the method or to any rule.

## [0.2.0] 2026-11-16 (draft)

Method only, from the research report "Voice calibration method". No voice rule added.

- Observed bar: three unedited samples in the mode, stable features, more than one topic for word rules; never sentence length alone.
- Confidence: evidence stated with the level; high needs confirmed rules and a blind test.
- Voice check: new failure checks (overuse, caricature, flattening); AI judges run in both orders; a pass means "not detected".
- Ledger: word count, edit status, others' words removed, held back, used in.
- New `references/blind-test.md`.
- Four test cases as folders under `evals/`.

## [0.1.0] 2026-11-16 (draft, not installed)

- Structure only, from the plan on the wugweb-voice Notion page and `docs/skills/wugweb-voice/PLAN.md`.
- Fixed owner rules confirmed; every voice and mode rule waiting on samples.
- Voice check method in `SKILL.md`; mechanical part in `scripts/check.mjs`.
- Calibration ledger in `references/corpus.md`, empty.
- Candidate words and rules listed, not applied.
- Export build and tests.
- Owner rulings recorded (R-002 to R-005): lives in repo and personal folder, eight helpers plus extras, working preferences stay in project instructions, translated copy out of scope for now.
