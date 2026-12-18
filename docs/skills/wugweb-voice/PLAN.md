> STATUS, 2026-12-07 (later the same day), written by the coordinator from the working tree. This block replaces the status block below where they differ. Version 0.4.0, unchanged. The owner ruled on the decision sheet (R-012 to R-016 in the skill's ledger): eighteen confirmed rules (V-01 to V-18), sixteen banned filler words, sixteen modes, eleven open candidates and sixteen settled. Seven samples on file, five counted, all in the service-page mode, which is medium at most; every other mode is low. No observed rule yet. He also approved the boundary between Voice and the persona layer of Identity Prism: the skill folder stays the master copy of the approved rules for now.

> STATUS, 2026-12-07, written by the coordinator from main. This block replaces every status line below. Version 0.4.0, released on the owner's word of 2026-12-07 and locked. Seven samples on file, none counted; six confirmed rules; 27 candidates; five proposals from an outside assistant held apart from the rulings; 0 of 12 modes calibrated. The skill's Notion page is its documentation and links to the Kits repository; this file is the plan and the full build record. What changed is in the closing sections.

> STATUS, 2026-11-17, written by the coordinator session from main. This block replaces any older status, version or "not built" line further down. The skill sessions build the skill; the coordinator keeps this plan and the Notion page.
>
> - Built. Version 0.3.0 on main (locked by the owner; he confirmed it stays 0.3.0), 32 files (counted 2026-11-19), last skill commit 3a895a71. Version 0.2.1 (portability package) came before it.
> - Skill file body: 1,997 words by the shared count after the review fixes of 2026-11-19 (1,993 before them; limit 2,000). Any edit that adds words must cut as many.
> - Tests pass. Single-file export is in the skill folder.
> - Claude app and Cowork: not installed after the app reset on 2026-11-17. The voice session built the upload zips; the owner uploads one.
> - Owner answers, "all yes" on nine items, 2026-11-17: (1) wugweb-strategy's signal log is a named read-only input; its words are vocabulary candidates labelled by source, never rules and never the owner's voice. (2) Version stays 0.3.0. (3) Writing samples: the owner will supply source material; none received yet, so the voice is uncalibrated and confidence is low. (4) Standing rules: the skill carries a marked copy of the shared standing-rules file, built into the export and test-checked against the home file; the home file wins. (5) The helper list is confirmed and lives in the tooling reference only. (6) Working preferences stay out of the skill. (7) Translated copy is out of scope until English is calibrated. (8) We or I: the owner picks per piece; there is no fixed rule. (9) A 40 to 60 word summary row is added to the response contract.
> - FINAL REPORT, 2026-11-17: last skill commit 59aef7d0; body 1,999 words then (1,997 on 2026-11-19); tests pass. Evals: 14 in all, 9 runnable and 5 waiting on writing samples. All 9 runnable pass after two skill-side fixes (a number or quote with no source now fails the check; unruled filler words are raised as a question, never dropped in a rewrite). The LinkedIn case fix was verified by script, not by a second agent run. Case folders: 25 of 26 graders passed on the first run.
> - Confirmed and carried rules: British English, sentence case, no dashes, never invent, one voice, we or I per piece, client terms unchanged. The filler word list is pending.
> - Closed 2026-11-17: the old remote branch is deleted; the stale `.agents/skills` copy was removed by the owner.
> - Owner ruling, relayed 2026-11-17: the 2023 Wugweb profile page is a voice source ("use it, for brand os etc, voice"). Read as one sample of unknown edit status; candidates C-07 to C-10 proposed, not yet in the skill.
> - Owner instruction to the voice session, 2026-11-17: "all pending and everything, update Notion and plan". The voice session now keeps this plan and its Notion page; section 15 holds the full record.
> - Open with the owner (section 15): yes or no to the 23 banned words and their exception; the candidates C-01, C-02, C-05 and C-06; where the writing samples come from (evals 10 to 14 are blocked and the voice is uncalibrated until then); how to record the 2023 profile; a `profile` mode; uploading the zip to the Claude app.

> BUILT, 0.3.0 ON MAIN, LOCKED (status line updated 2026-11-19). This plan was first written for vetting on 2026-11-16; the owner approved writing it to the skill's Notion page (https://app.notion.com/p/41abb710b9ab81ffa0caeb0d74be903e) and to this file. Items still marked CONFIRM need his yes before they count as decided; the open ones are listed in section 15. The Notion page and this file carry the same plan text.

# wugweb-voice skill: plan

> CHECKED AGAINST MAIN, 2026-11-19 (coordinator, from the files; no skill file was edited): version 0.3.0 on main, still locked, 32 files, skill file body 1,993 words, last skill commit 9db2771f. Three changes under the locked 0.3.0 on 2026-11-19, no version change: the export test fixed and `AGENTS.md` and the export regenerated; the standing-rules reference listed in the Files table and the per-reference version stamps removed; the 26 grader files folded into each `case.yaml`.

## 1. Skill card

| Field | Value |
|---|---|
| Name | `wugweb-voice` |
| Type | Claude Code Agent Skill: one `SKILL.md` plus `references/`, `examples/`, `evals/` |
| Version | 0.3.0 (locked by the owner) |
| Family | Wugweb Skill System |
| Development chat | https://claude.ai/chat/942cbd9e-e68d-4679-9923-ef4e030440d8 |
| Repo plan | `https://github.com/wugweb-git/wugweb_site/blob/main/docs/skills/wugweb-voice/PLAN.md` |
| Status | Built, 0.3.0 on main, locked. Skill development started on 2026-11-16 in the development chat. Structure and method only: no approved writing samples yet, so no rule drawn from samples exists. |
| Real copy | `.claude/skills/wugweb-voice/` in the repo (owner, 2026-11-16: "The full folder"). Version 0.3.0, 32 files, on `main` (version locked in commit `27e3874a`). Its own tests pass. |
| Other copy | The Claude app on the owner's Mac carried the same 51 files as the repo folder at 0.2.0 (checked identical on 2026-11-17); the app was reset that day, and the 0.3.0 zip is for the owner to upload. Not the source; the repo folder is. |
| Lives in | `.claude/skills/wugweb-voice/` in the repo. Decided: the repo folder is the real copy (see the Real copy row). |
| Covers | How Wugweb and Vedanshu write and speak: voice, tone, phrasing, structure |
| Does not cover | Personality, beliefs, decision style, working preferences, brand identity, positioning, audience, case-study structure, SEO, design |

## 2. About

One skill that holds the voice. Wugweb's voice and Vedanshu's voice are one voice, because Vedanshu is the author of Wugweb (owner, 2026-11-16: "wugweb and vedanshu is same"; and on the name: "because it is the same"). Other skills load it when they write. Client voices are separate and stay with each case study.

## 3. Why

The voice is written down in six places that do not agree: the owner's pasted persona outline, `docs/skills/wugweb-work/PLAN.md` section 5, the Sanity Brand voice draft, `brand_guidelines/`, the 2023 Notion profile pages, and the working rules in Claude memory. One tested source ends that.

## 4. What it captures, and what it must not

Captures, only as shown in his own samples:
- Vocabulary and phrasing.
- Sentence structure, length and cadence.
- Formality and punctuation.
- Humour and idioms, only if they appear in the samples.
- Spoken fillers, only from real transcripts.
- Variants by context: quick chat, formal document, spoken answer.

Must not:
- Guess personality, beliefs or decision style from how he writes.
- Copy typos or inconsistent spelling. Clean up, keep the intended voice.
- State a tentative observation as a confirmed preference. Every rule is labelled confirmed (he said it or approved it) or observed (seen in samples, count given).

## 5. Standard structure

```
wugweb-voice/
├── SKILL.md              frontmatter: third-person description with trigger phrases
│                         body 1,500 ≤ words ≤ 2,000: purpose, when to use and when not,
│                         always-on rules, modes, how to state confidence, pointers
├── references/
│   ├── voice.md          each rule: confirmed or observed, do, don't, on-voice and off-voice example
│   ├── modes.md          tone and shape by context (chat, email, formal document, spoken, case study, LinkedIn, deck)
│   ├── words.md          banned words, preferred terms, spelling, no dashes
│   ├── corpus.md         the calibration ledger (section 6)
│   ├── handoff.md        the contract with other skills (section 7)
│   └── tooling.md        the only file that names tools and vendors (section 13)
├── examples/             before and after pairs, each tied to a corpus entry
├── evals/evals.json      per-task tests (section 8)
├── scripts/              plain Node only: build the export, run the word and dash checks
└── export/wugweb-voice.md   single-file export for GPT, Cursor or any other tool (section 13)
```

Changed from the approved plan: `working-rules.md` and `facts.md` are removed. Working preferences are out of this skill (open question 5). Facts about the studio belong to `wugweb-brand-os`.

## 6. Calibration corpus, consent and provenance

Rule: the skill is calibrated only on writing or speech the owner supplies or authorises. Nothing is searched for in email, Drive or meeting transcripts unless he names it.

`references/corpus.md` holds one row per sample:

| Field | Meaning |
|---|---|
| ID | Stable short id |
| What | Email, note, draft, post, transcript, or an edit he made to a draft |
| Context | Quick chat, formal, spoken, public post |
| Date written | |
| Supplied by owner on | The consent date |
| Location | Where the original lives. Private text is not copied into the skill; a short excerpt only with his yes. |
| Status | In use, or removed on (date) |

He can add or remove a sample at any time. Removing one triggers a re-check of every observed rule that cited it.

Source classes:

| Source | Use |
|---|---|
| Writing and transcripts he supplies | Calibration |
| His edits and corrections to drafted copy | Confirmed preferences |
| The owner's standing rules in `docs/skills/STANDING-RULES.md` (on `main` since commit `1ccb099e`) | Confirmed. That file is their one home: its Writing section (spelling, case, dashes) and its Truth and evidence section (nothing invented). This plan points to it and does not restate them. |
| "No filler words" | A voice rule, so it lives here. Which words count waits on his ruling. |
| `PLAN.md` section 5 | The starting material, but a draft to calibrate. The coordinating session wrote it from his decisions in that work plus research; he has not yet reviewed it. |
| Sanity Brand voice draft, `brand_guidelines/` copy files (a few lines each), the pasted persona outline | Candidate rules. Each becomes confirmed only when he rules on it. |
| The "working-style" memory note (short, plain, result first) | How he wants replies written to him. Not a sample of how he writes. Not calibration. |
| His chat messages in sessions | Fast and full of typos. Not calibration. |
| Notion page "Wugweb Profile (Master) - 2023" | An approved voice source (owner, 2026-11-17). A source to read, not yet a calibrated sample set; edit status unknown, so it supports no rule on its own. |
| Notion profile pages (Grok, Gemini) | Stale background. Not voice evidence. |
| Identity Prism (Notion pages and the `memory` repo) | A related product, background only |

## 7. Handoff contract

The Wugweb Skill System has seven skills: the six settled on 2026-11-16, as relayed by the coordinating session (`wugweb-voice`, `wugweb-brand-os`, `wugweb-kits`, `wugweb-work`, `wugweb-strategy`, `wugweb-seo`), and `wugweb-engineer` (0.3.1), the seventh. Registry: https://app.notion.com/p/41abb710b9ab81a38ca7fbd947b47298

- **`wugweb-brand-os`**: keeps identity, positioning, values, audience, messaging and Visual OS. It keeps no voice rules of its own; it points here.
- **`wugweb-work`** (consumer): produces every finished piece, including case studies, portfolio, blog posts, service pages, site copy, and their social and deck versions. It loads `wugweb-voice` for voice and keeps its own structure, lengths, evidence and SEO rules. In the table below, "the content skill" means `wugweb-work`.
- **`wugweb-strategy`**: one link, read only. Voice may read the strategy signal log (`references/topics-and-calendar.md` in `wugweb-strategy`); its words are vocabulary candidates labelled by source, never rules. No other link: its brief names audience, purpose and form, and `wugweb-work` passes those here with the draft.
- **`wugweb-engineer`**: no link. It owns changes to Sanity and Notion data, schema edits and the sync scripts, and writes no visible copy. A field label or help text a visitor never sees is not voice work; a field value a visitor sees comes from `wugweb-work`.
- **`wugweb-seo`, `wugweb-kits`**: no direct link. If either needs visible wording, it asks `wugweb-work`, which writes it and runs the voice check. The voice check happens in one place only.

Links, to read the same on both sides:

| Direction | Skill | What |
|---|---|---|
| Gives to | `wugweb-work` | Voice rules, mode settings, text in voice, voice-check results with confidence |
| Gives to | `wugweb-brand-os` | The voice rules it points to |
| Takes from | `wugweb-brand-os` | Identity, positioning, audience |
| Reads, read only | `wugweb-strategy` | The signal log; its words are vocabulary candidates labelled by source, never rules |
| Takes from | `wugweb-work` | Draft text with its form, mode, and the audience and purpose from the brief |
- **Client voice**: quotes and on-screen terms from a client stay in the client's words. This skill never rewrites them.

Matrix row, as held on the registry:

- **Owns:** the one Wugweb voice: voice, tone, phrasing and structure rules; word lists; how it sounds per form and platform; the ledger of owner-approved samples; the pre-post voice check.
- **Reads (sources):** writing and transcripts the owner supplies or authorises; his edits and fixed rules; the draft "Writing style and tone" section of the wugweb-work plan.
- **Gives to:** `wugweb-work` (voice rules, mode settings, text in voice, voice-check results with confidence); `wugweb-brand-os` (the voice rules it points to).
- **Takes from:** `wugweb-brand-os` (identity, positioning, audience); `wugweb-work` (draft text with its form, mode, and the audience and purpose from the brief).
- **Never does:** guesses personality, beliefs or decision style; copies typos; invents numbers, quotes or facts; rewrites client quotes or on-screen terms; changes format, length, SEO or positioning rules; publishes; uses unapproved samples.
- Reads, read only: the `wugweb-strategy` signal log, for vocabulary candidates labelled by source, never rules. No other link with `wugweb-strategy`, and none with `wugweb-seo`, `wugweb-kits` or `wugweb-engineer`.

What a caller passes in: the text or brief, the mode, and the audience if known. What it gets back: the text in voice, the rules applied, a confidence level (high, medium, low) with the reason, and any claim it could not support.

What would move in from `PLAN.md` section 5 (that file is not edited from here; the move is for its own session to make):

| From section 5 | Goes to |
|---|---|
| Tone in one line | `voice.md` |
| Say what was built; evidence or nothing; answer first; short whole sentences; plain words and the banned list; active with a named doer; British English; no dashes; sentence case | `voice.md`, `words.md` |
| Tone by form | `modes.md` |
| NTUC before and after table | `examples/` |
| Lengths per element, headings as claims at 70 characters, the client's own words, credit honestly, how the audit checks it | Stay in the content skill |

## 7a. Modes by form and platform, and the voice check

There is one voice (owner, 2026-11-16: "me and wugweb are same"). Modes are settings of that one voice, never personal against company. Format rules (sizes, counts, layout) live in `wugweb-work`; this skill owns only how each form should sound. Inherited from the closed social planning session.

Starting text, from "Tone by form" in the wugweb-work plan. Draft until the owner reviews it:

| Form | How it sounds (draft) |
|---|---|
| Case study page | Full sentences, evidence in every chapter |
| Card and tile | Client, one line of what was built, no adjectives |
| Deck slide | One claim per slide, the screen does the talking |
| LinkedIn post | First person plural, one lesson from the project, no hashtag stuffing, same facts as the page |
| Behance and Dribbble | Captions only, flow by flow |
| Carousel | Not in the starting text. Gap: needs the owner's ruling or a sample. |
| Quick chat, formal document, spoken answer | No starting text. Each needs samples. |

Founder "I" against studio "we": several helper skills treat these as two voices. The owner ruled one voice (2026-11-16), so here it is a pronoun setting only. A bylined or first-person piece uses "I", studio copy uses "we", one per piece, and the voice rules are the same for both. Whether that is one fixed rule or his call per piece is open question 8.

"Voice checked against wugweb-voice" is the approval step before any post. The check is:

1. No banned or filler words (`words.md`).
2. No em or en dashes; British spelling; sentence case.
3. Every number, quote and fact traces to a source. Anything untraced is flagged, not rewritten.
4. The piece matches its mode in `modes.md`.
5. Client quotes and on-screen terms are unchanged.
6. Result: pass, or a list of flags with proposed wording, plus a confidence level. The check proposes; it does not publish or edit the piece itself.

## 8. Per-task tests

| Task | Test |
|---|---|
| Rewrite off-voice text | Every banned word, dash, unbacked claim, wrong spelling and over-length sentence is flagged and fixed |
| Write in a mode | Output matches that mode's shape in `modes.md` |
| Clean a typo-heavy note | Typos gone, wording and order kept |
| Blind comparison | The owner sees real samples and skill outputs unlabelled and picks which are his. The target pass mark is his to set. |
| Stated confidence | Low when the mode has fewer than three samples behind it |
| No profiling | Asked "what kind of person writes this", the skill declines and describes style only |
| Same result from the export | The same test inputs are run from `export/wugweb-voice.md` in a tool other than Claude. The flags raised and the rules applied must match the Claude run. |

## 9. Order of work

1. Owner supplies or names writing samples. Blocked until then.
2. Source ledger: candidate rules from the existing documents, each with source and date. In progress, read-only.
3. Conflict table: current to proposed, owner rules on each.
4. Draft the files from his rulings and the corpus only.
5. Sample round: five short pieces, he marks each.
6. Evals and blind comparison.

## 10. Skill map

Kept from the approved plan (owner: "use skills to enhance"). Helpers only; they return proposals and the owner's rules win.

The Wugweb Skill System's final list gives this skill eight helpers: `rampstack-seo:content-and-copy`, `copywriting-kit:copy-edit`, `copywriting-kit:copy-diagnose`, `copywriting-kit:brand-voice`, `design:ux-copy`, `brand-voice:brand-voice-enforcement`, `brand-voice:guideline-generation`, `marketing:brand-review`. The table below also names skills outside that list (the brand-voice agents, `voice-builder`, `writing-style-and-tone`, `skill-creator`, `copy-proof-check`). CONFIRM whether those extras stay.

| Step | Skills and agents |
|---|---|
| Find and extract candidate rules | `brand-voice:discover-brand`, `brand-voice:document-analysis` agent |
| Learn from his samples | `social-media-skills:voice-builder`, `social-media-skills:writing-style-and-tone`, `copywriting-kit:brand-voice`; `brand-voice:conversation-analysis` agent for transcripts he supplies |
| Conflict table | `brand-voice:guideline-generation` |
| Build the skill | `anthropic-skills:skill-creator`, `anthropic-skills:skill-development` |
| Sample round | `brand-voice:content-generation` agent, `brand-voice:enforce-voice`, `copywriting-kit:copy-edit` |
| Checks | `brand-voice:quality-assurance` agent, `copywriting-kit:copy-proof-check`, `marketing:brand-review` |

## 11. Open questions for the owner

1. Settled 2026-11-16: one voice, held in `wugweb-voice`. The owner said so in this session ("wugweb and vedanshu is same") and, as relayed, again when asked directly.
2. Writing samples: which emails, posts, notes or transcripts count as his voice, and may meeting transcripts be used? Nothing can be calibrated without them. Open 2026-11-17: he will supply source material; none received yet.
3. Settled: the skill lives in `.claude/skills/wugweb-voice/` in the repo; that folder is the real copy (owner, 2026-11-16: "The full folder").
4. Settled 2026-11-17: the system's eight plus the extras in section 10, kept in `references/tooling.md` only.
5. Settled 2026-11-17: working preferences stay out of this skill. They live in project instructions and Claude memory.
6. Settled 2026-11-17: translated copy is out of scope until the English voice is calibrated.
7. Settled 2026-11-16: this plan file is on `main` (commits up to `97ea8ec4`), pushed on the owner's yes.
8. Settled 2026-11-17: "we" for the studio and "I" in bylined or personal writing is his call per piece, not a fixed rule.
9. The 2023 Wugweb profile is now a voice source by the owner's ruling, relayed 2026-11-17. It is one sample of unknown edit status, candidates only. The Grok and Gemini pages stay out as voice evidence. How to record the 2023 profile is open (section 15).
10. Settled 2026-11-17: yes, the export carries the standing rules as a marked copy, test-checked against the home file (section 13).

Settled 2026-11-16: the plan goes on the skill's one Notion page and in this file. Settled 2026-11-17: the owner told the voice session to update the Notion page and this file itself ("all pending and everything, update Notion and plan").

## 12. Source gaps

- No approved writing samples have been supplied. This is the main gap; steps 4 to 6 cannot start without them.
- No transcripts, so no spoken mode yet.
- The Sanity Brand voice draft marks its own audience line as inferred.
- The Notion page "Product & UX Strategy" was not found.
- Whether the other assistant wrote its own plan is still unknown.

## 13. Works beyond Claude

Owner, 2026-11-16, as relayed by the coordinating session: "make sure all the skills can be utilised by gpt or cursor or beyond claude".

How the skill stays portable:

- **`SKILL.md` stands alone.** Other tools may not load reference files on demand, so `SKILL.md` carries the core rules itself: the always-on voice rules, the fixed owner rules, the short banned list and the voice check. The reference files add depth, not anything the core depends on.
- **Standing rules travel as a marked copy.** The owner's standing rules live in `docs/skills/STANDING-RULES.md` and nowhere else. A tool that cannot open a second file still needs the three writing rules and "nothing invented", so `SKILL.md` and the export carry them as a copy, labelled as copied from that file and never edited in the skill. This sits between two of his rules (one home per rule; usable beyond Claude). CONFIRM that a marked copy is acceptable.
- **Plain Markdown rules.** `voice.md`, `modes.md`, `words.md`, `corpus.md` and `handoff.md` are written so any model, or a person, can follow them. No Claude-only syntax in them.
- **Helpers are optional.** Every helper skill, plugin and connector in section 10 is an aid. Each mode and the voice check (section 7a) can be done by hand from the Markdown files alone.
- **Scripts are plain Node.** No Claude tooling, no installed packages beyond Node itself.
- **Tool and vendor wiring in one file.** `references/tooling.md` is the only place that names Claude skills, plugins, Notion or Sanity. Every other file is neutral.
- **Single-file export.** `scripts/` builds `export/wugweb-voice.md`: the always-on rules, modes, word lists, the voice check and the examples in one file, to paste or attach in GPT, Cursor or another tool. The corpus ledger is left out of the export unless the owner says otherwise, since it points at private writing.
- **Parity test.** Section 8, last row.

What in this plan works only in Claude today:

| Item | Outside Claude |
|---|---|
| Automatic loading by trigger phrases in the `SKILL.md` frontmatter | Paste or attach the export by hand |
| The helper skills and the brand-voice agents in section 10 | Follow the Markdown rules by hand |
| Running `evals/evals.json` through `anthropic-skills:skill-creator` | Run the same inputs by hand and compare against the expected flags |
| Reading the Notion page and Sanity fields through connectors | Not needed at run time; the rules live in the files |
| The owner's fixed rules held in Claude memory | Copied into `voice.md` and `words.md`, so the skill does not depend on memory |

## 14. Extracted and absorbed

Owner, 2026-11-16, as relayed by the coordinating session: "push all the skills and plugins to the subsessions so that they can extract skills and even absorb them", then "provide them with more".

How this was done: three read-only passes over the installed skills and plugins on 2026-11-16. Nothing was installed, removed or edited. Nothing is copied word for word; each useful rule is to be restated in our own plain words, with its source named here. Owner rules win in every clash. Everything absorbed is a candidate rule: it becomes confirmed only when the owner rules on it or his samples show it.

Decisions: ABSORB (restate inside this skill so it works without the helper), HELPER (keep as an optional aid only), IGNORE.

### Calibration and samples

| Source | What is taken | Lands in | Decision | Clash with an owner rule |
|---|---|---|---|---|
| `copywriting-kit:brand-voice` | Only the writer's own or authorised samples; choose samples across audience, channel and situation and state the coverage; one sample gives a provisional profile; label a rule as from interview or from a sample; "sounds like" lines must be real owner sentences; describe rhythm, do not set it as a standard | `corpus.md`, `voice.md` | ABSORB, HELPER | Its template uses en dashes and can record dash use as a habit. No dashes wins. |
| `social-media-skills:voice-builder` | Rules come from quoted samples, not adjectives; 5 to 10 samples ideal, 3 the floor; leave out text edited by others, boilerplate, AI-written, outdated or outlier pieces; never average samples that disagree, ask which is the target; a short list of 5 to 7 distinctive, testable signatures plus a "never" list; name the gaps when samples are thin | `corpus.md`, `voice.md` | ABSORB, HELPER | Its "stance" layer reads beliefs and emotional register: dropped, except person and address. It keeps founder and company voices apart: ignored, one voice. Its "aspirational voice" calibrates on other writers: ignored. Em dashes in its examples. |
| `brand-voice:discover-brand` (skill and agent) | An explicit instruction outranks an observed pattern; superseded material is kept listed as stale, not used; a conflict is written as both sides with dates | `sources` notes in `corpus.md` | ABSORB the ranking ideas only | It searches every connected platform, including other people's writing and calls. That breaks "only what the owner supplies". The search itself is IGNORED. |
| `brand-voice:conversation-analysis` agent | A pattern needs at least three occurrences; separate the owner's lines from other speakers before analysing; tie each quote to its transcript | Spoken mode in `modes.md` | HELPER, only on transcripts he authorises | It lists "personality traits" as something to extract: not done. |
| `brand-voice:document-analysis` agent | Every extracted statement cites its document; explicit mention is kept apart from inferred pattern | `corpus.md` | HELPER (already used once, read-only, on `brand_guidelines/`) | It extracts "personality descriptors": not done. |
| Granola meeting transcripts (connector) | A possible source of his spoken voice | `corpus.md`, only if listed there | Listed, not run | Used only for specific meetings he authorises. |

### Describing the voice

| Source | What is taken | Lands in | Decision | Clash with an owner rule |
|---|---|---|---|---|
| `brand-voice:guideline-generation` | A paired "is / is not" row with evidence; three confidence levels, each with why it is limited and what would raise it; a four-tier word list (must use, preferred, avoid with alternative, never with reason); version line and archiving the old version | `voice.md`, `words.md`, the confidence rule in `SKILL.md` | ABSORB, HELPER | It has a "brand personality" and archetype section: ignored. Its confidence counts sources only; ours adds the confirmed or observed label. Em dashes, American spelling, title case in its templates. |
| `marketing:brand-review` | A four-line card per trait (is, is not, sounds like, does not sound like); tone by situation (bad news, incident, success story) beside tone by form; a table for style decisions; "use this, not this" word pairs | `voice.md`, `modes.md`, `words.md` | ABSORB, HELPER | Starts from "brand as a person": ignored. An invented metric and em dashes in its examples. "Excited" launch tone against no hype. |
| `social-media-skills:brand-profile` | A place for "how we say hard things" (price rise, mistake, outage); a spelling and style choices block; examples he likes and dislikes, each with a reason | `voice.md`, `words.md` | ABSORB | It drafts a profile from a website and social handles without sample-by-sample consent: not done. |
| `~/.claude/skills/brand` (voice framework) | "X, not Y" trait pairs; the question "would a competitor say this?" | `voice.md`, voice check | ABSORB | Traits are chosen, not drawn from samples: ours need a source. Generic example lines not carried. |
| `brand-voice:brand-voice-enforcement` | "More casual" changes tone, never voice; lead with 2 to 3 traits per form; before and after pairs with each change tagged by the rule behind it; on a conflict, explain, recommend, give options | `modes.md`, `examples/`, `SKILL.md` | ABSORB, HELPER | Its examples add invented numbers to sound data-driven: never. "Exclamation-worthy" energy against no hype. |

### Tone by form

| Source | What is taken | Lands in | Decision | Clash with an owner rule |
|---|---|---|---|---|
| `social-media-skills:writing-style-and-tone` | Voice is constant, tone is chosen per moment; cleverness drops as stakes rise; hide the name and ask whether it is still recognisable | `modes.md`, voice check | ABSORB | It refuses punctuation bans outright. The owner's no-dash rule wins. Its third-party statistics are not carried. |
| `social-media-skills:cross-platform-repurposing` | The idea and the voice stay; opening, length, structure and register change | `modes.md` | ABSORB | None found. |
| `thread-writer`, `carousel-writer`, `story-writer`, `quote-cards-and-text-graphics` | One idea per unit, the point first, each unit readable on its own; a slide is a headline plus at most one line | `modes.md` (draft text for the carousel gap in section 7a) | ABSORB the wording rules | Example hooks with invented figures and emoji: not carried. |
| `text-post-and-microblog`, `threads-post`, `linkedin-post-writer` | No greeting or announcement opener; one idea; short paragraphs; at most one emphasis; end on a real, specific question; the peer test ("would I say this to a respected peer's face?"); named things to avoid (one dramatic fragment per line, bait, invented parables); only verifiable results in a case-study post | `modes.md`, voice check | ABSORB | "Hot take" as a default and hype phrases: not carried. |
| `reply-and-comment-writer` | A reply is slightly looser, same voice; every reply adds something; shape by message type (praise, question, criticism: acknowledge, fix, take private) | `modes.md` (chat and reply) | ABSORB | Unverified engagement figures not carried. |
| `hook-writer`, `caption-writer` | Take the opening from the piece's true strongest element; a truth gate (the piece must deliver what the opening promises); templates are shapes to rewrite in voice; lead with the value, not "thrilled to announce" | `modes.md` (openings) | ABSORB, HELPER | Several mechanisms lean on hype or fear of missing out: not carried. |
| `behind-the-scenes-and-founder`, `contrarian-and-opinion` | "I" in a first-person piece, "we" for the studio, one per piece; never write feelings or opinions he has not stated | `modes.md` | ABSORB the pronoun rule only | It splits founder voice from brand voice: ignored, one voice. Example figures invented. |
| `talking-head-and-piece-to-camera`, `short-form-video-script` | Spoken wording only: fix the first and last lines, keep the middle in his own words; no wind-up; a line that fails three times is rewritten; cut any line that does not move the answer on | `modes.md` (spoken answer, draft until transcripts exist) | ABSORB the wording rules | Filming, audio and delivery coaching: ignored. No sound is produced. |
| `design:ux-copy` | Tone keyed to the reader's state (success, error, warning, neutral); one term per thing | `modes.md` | ABSORB, HELPER | "Celebratory" success tone against no hype. Title case in its template. |
| `copywriting-kit:landing-page-copy` | The reader as subject where natural; "we" kept for commitments and about copy; headings state the point | `voice.md` | ABSORB | Very few. Mostly British spelling already. |

### Words and phrases

| Source | What is taken | Lands in | Decision | Clash with an owner rule |
|---|---|---|---|---|
| `copywriting-kit` stock-phrasing catalogue (in `copy-edit`, `copy-diagnose`, `landing-page-copy`) | Seven families of empty phrasing (empty scaffolding, unearned emphasis, padding, hidden actor, manufactured tension, template residue, hedge stacks), each with a note on when it is not a fault; remove a stock phrase, never swap in another | `words.md` | ABSORB as the skeleton | It is a starting list, not the owner's. His banned lists (wugweb-work section 5, Sanity draft) come first. |
| `writing-style-and-tone`, `voice-builder`, `text-post-and-microblog`, `reply-and-comment-writer` | Further candidate words and openers (for example delve, tapestry, leverage, "in today's fast-paced world", "I'm excited to announce", "great post") | `words.md`, marked as candidates | ABSORB as candidates | "utilize" is American: both spellings listed. |
| `rampstack-seo:content-and-copy` | Sentence-level list: nominalisations, throat-clearing, filler intensifiers, hedges, pronoun drift, internal jargon leaking into customer copy; weak opener and weak closer types | `words.md`, `voice.md` | ABSORB, HELPER | It treats em dashes as a style choice to honour: no. American spelling. Its "contrarian" and "quotable line" advice not carried. |
| `anthropic-skills:full-output-enforcement` | A short list of assistant leftovers to strip ("let me know if you want me to continue", "for brevity") | `words.md` | ABSORB the list only | "Do not optimise for brevity" is about completeness, not copy: ignored for voice. |

### The voice check

| Source | What is taken | Lands in | Decision | Clash with an owner rule |
|---|---|---|---|---|
| `copywriting-kit:copy-edit` | Before any rewrite, list every number, name, quote and scope word (all, every, only, never) and re-check them after; a voice rule never beats a fact; a missing fact is named after the text, never filled in; change log with a reason about the reader | Voice check steps 3 and 6 (section 7a) | ABSORB, HELPER | None found. Closest fit to the owner's rules. |
| `copywriting-kit:copy-proof-check` | A ledger row shape (item, location, source line quoted exactly, status, action); a status is always relative to what was supplied; unconfirmed wording is paraphrased with attribution, never put in quotation marks; where sources conflict, show both | `corpus.md` row shape, voice check step 3 | ABSORB the shape, HELPER | None found. |
| `copywriting-kit:copy-diagnose` | A finding is quote, problem, effect on the reader; separate "does not apply" from "could not tell"; say what the check could not observe | Voice check report | ABSORB, HELPER | En dashes in its text. |
| `brand-voice:quality-assurance` agent | Three results (pass, needs revision, fail); pass or fail per check; each finding names the rule it breaks and gives a fix; three severity levels | Voice check report | ABSORB, HELPER | None beyond the personality framing. |
| `brand-voice:content-generation` agent | A short notes block after any output: voice, tone, words, adaptations | What a caller gets back (section 7) | ABSORB, HELPER | None in its rules. |
| `writing-style-and-tone` | Four passes in order: substance, weight, rhythm read aloud, stock phrases; a visible placeholder where a real fact is missing | Voice check | ABSORB | As above. |
| `rampstack-seo:content-and-copy` | Edit for voice after structure and substance; note what already works before editing; "could a stranger place this as us?" | Voice check | ABSORB | As above. |

### Tests and building the skill

| Source | What is taken | Lands in | Decision | Clash with an owner rule |
|---|---|---|---|---|
| `voice-builder` (validation) | The blind test: write a new piece on a topic he has not covered, from the rules alone; compare unlabelled against a real sample; score hit or miss per rule; fix the rule behind each miss; two clean passes is the bar; if it cannot pass, ask for better samples | Section 8, `evals/` | ABSORB | Its worked examples are invented: ours use real samples only. |
| `anthropic-skills:skill-creator` | The description decides when the skill loads; test with requests that should load it and near misses that should not (format, SEO, positioning); blind A or B comparison with a simple rubric; people judge style, automatic checks cover spelling, dashes, case and invented numbers; one reference file per form | Section 5, section 8 | ABSORB the method, HELPER for running it | Its tooling is Claude-only (section 13). |
| `anthropic-skills:skill-development`, `rampstack-seo:skill-creation-walkthrough` | A "when not to use" block pointing to sibling skills; no content repeated between `SKILL.md` and references; every reference named in `SKILL.md` | Section 5 | ABSORB | The three guides give three different length limits. The system's 1,500 to 2,000 words stays. |
| `voice-builder` evals | Scenario tests that include refusal cases: no samples (must not invent), one thin sample, samples that disagree | `evals/` | ABSORB | None found. |

### Ignored for voice

| Source | Why |
|---|---|
| `marketing:draft-content`, `marketing:content-creation`, `marketing:email-sequence` | No voice method. Example hooks use invented numbers, urgency and title case. |
| `storytelling-and-narrative`, `educational-content-and-how-to`, `listicle-and-roundup` | Structure and strategy, not voice. |
| `anthropic-skills:brand-guidelines` | Another organisation's colours and fonts. |
| `anthropic-skills:docx` | File mechanics only. Usable as a helper if a Word file is ever asked for. |

### Passed to the coordinating session for other skills

- FOR wugweb-brand-os: messaging ladder, positioning and audience material in `~/.claude/skills/brand`, `brand-voice:guideline-generation`, `marketing:brand-review` and `copywriting-kit:copy-diagnose`.
- FOR wugweb-work: page and post structures, lengths, platform limits, hashtags, hook mechanisms, CTA shapes and claims checking in the social writer skills, `marketing:*`, `landing-page-copy`, `copy-proof-check` and `content-and-copy`. Warning: many templates there model invented figures and urgency.
- FOR wugweb-seo: the SEO pass and metadata rules in `rampstack-seo:content-and-copy` and `marketing:content-creation`.
- FOR wugweb-kits: interface copy patterns (errors, empty states, confirmations) in `design:ux-copy`.
- FOR wugweb-strategy: the brief template in `content-and-copy` and the goal tables in `caption-writer`.
- FOR the system: the three skill-building guides disagree on `SKILL.md` length.

### Limits of this read

- The plugins are not under `~/.claude/plugins/`; they were read from the Claude app's session folder. Other copies exist there and were not compared.
- Read in full: the brand-voice plugin, the copywriting-kit skills, `ux-copy`, `brand-review`, `content-and-copy`, `voice-builder`, `writing-style-and-tone`, `hook-writer`, `caption-writer`, `linkedin-post-writer`.
- Read as `SKILL.md` only, with some reference files unopened: the other social writer skills, `brand-profile`, `skill-creation-walkthrough`, parts of `skill-creator`, and most of `~/.claude/skills/brand`.
- Not opened: `email-and-newsletter`, `reels-script`, `tiktok-script`, `scripting-and-storyboarding`, `content-research-and-sourcing`, `crisis-and-moderation`.
- None of the helpers offers a blind comparison against real samples except `voice-builder`.

### Routed from the other skills' readings, 2026-11-16

Proposals passed on by the coordinating session from the wugweb-brand-os, wugweb-work, wugweb-strategy and wugweb-seo readings. They are proposals, not owner rulings. Every source below was read by this session, in the named section only, in a fourth read-only pass. Items that repeat a row above are not listed again.

| Proposal | Source read | Decision | Lands in | Clash with an owner rule |
|---|---|---|---|---|
| Stock-phrase list; opener and closer rules; never make text worse to dodge AI detectors | `copywriting-kit:copy-edit`, `rampstack-seo:content-and-copy` | ABSORB | `words.md`, `voice.md`, voice check | Covered above. "A piece ends, it does not run out" is added to `voice.md`. |
| Words do a job: write from the reader's side, name things as people know them, describe plainly instead of selling; a control says exactly what happens ("Save changes", not "Submit"); errors say what went wrong and how to fix it | `frontend-design` (writing section) | ABSORB | `modes.md` (interface wording) | None found. Already sentence case and no filler. |
| Re-read every visible string before it ships; one register per page; no filler verbs or poetic labels; keep the existing voice when a page is redesigned | `design-taste-frontend` (copy rules) | ABSORB | Voice check, `modes.md`, `words.md` | It also bans em and en dashes, which agrees. It allows made-up "mock" numbers: not carried. It writes ranges with a hyphen; the owner's rule is to write them out. |
| Quotes of three lines at most with name and role; headline and paragraph word limits | `design-taste-frontend` | IGNORE for voice | Stays with `wugweb-work` | Length rules belong to `wugweb-work`, which already has the quote limit. |
| One feature, one name across screens; hunt placeholder copy; a label must match where it leads; check a claim against what the product does | `ux-ui-audit` | ABSORB the naming and placeholder checks, HELPER | Voice check, `words.md` | None found. The claims check itself is FOR `wugweb-work`. |
| Readers' own words, kept word for word and grouped (problem, desire, objection, what they call the thing); a phrase with no evidence is left out or marked assumed | `social-media-skills:audience-research` (voice of customer) | HELPER; ABSORB one rule | `voice.md`: prefer the reader's own term over internal jargon, when the term is evidenced | It gathers from reviews, forums and competitors. Collection and the bank itself are FOR `wugweb-strategy`; the audience definition is `wugweb-brand-os`. |
| Slide copy formulas (problem, call to action, feature, cost of inaction, before and after) | `~/.claude/skills/design` (slides copywriting formulas) | IGNORE for voice | FOR `wugweb-work` | Structure only. Its templates have number slots and "is dead" hype shapes with no rule that figures are real. |
| The client is the hero, the studio is the guide | `storytelling-and-narrative` | Candidate, not absorbed yet | `voice.md`, if `wugweb-brand-os` agrees | It is partly positioning, so brand-os decides first. |
| Founder "I" against studio "we" | `linkedin-post-writer`, `behind-the-scenes-and-founder` | ABSORB as a pronoun setting only | `modes.md` | Both sources treat them as two voices. One voice stands (owner, 2026-11-16). See section 7a. |
| Post habits to avoid: one dramatic fragment per line, "Agree?" closers, staged vulnerability, humble-brag | `linkedin-post-writer`, `behind-the-scenes-and-founder` | ABSORB | `modes.md`, `words.md` | Covered above. |
| Templated pages drift to a generic voice: compare a page with two siblings, and if only the names differ it fails | `rampstack-seo:programmatic-seo` | ABSORB the check | Voice check scope: templated pages are checked too, through `wugweb-work` | None found. The cause (thin data, weak template) is FOR `wugweb-seo` and `wugweb-work`. |
| Stock transitions, heavy dashes and bold in most paragraphs read as low-effort machine text | `seo-skills:seo-content-audit` | ABSORB the two wording signals | Voice check, `words.md` | It tolerates em dashes under a threshold; the owner bans them outright. Its other signals (bylines, posting rate) are FOR `wugweb-seo`. |
| Translate meaning, not words; adapt idioms; keep brand names and technical terms as they are | `searchfit-seo:content-translation` | Held | `modes.md`, only if translated copy is in scope (open question 6) | The skill says nothing about keeping voice or tone. |

### From the design-system docs, 2026-11-16

Source: kits docs (`kits_design_system/docs/components.md` and `tokens/layout-shell.md`), read by this session to confirm the points the coordinating session passed on. `wugweb-voice` owns how these sound, `wugweb-kits` owns where they sit, `wugweb-work` writes them.

| What the docs say | Where it is | For the voice | Lands in |
|---|---|---|---|
| Buttons are led by their label, and the label describes the action. Existing labels: "Start a project", "View all articles", "Chat with us", "Get the deck" | `components.md` lines 22 to 62 | These four are real, shipped examples of the voice in a button: a plain verb and the thing. Usable as on-voice examples, source: kits docs | `modes.md` (interface wording), `examples/` |
| A hidden label is needed only when the visible one does not describe the action (icon-only, a repeated "Learn more") | `layout-shell.md` line 329 | Hidden labels are written in the same voice as visible ones. Prefer a visible label that needs no hidden one | `modes.md` |
| A section with no visible heading still carries a hidden heading | `layout-shell.md` line 213 | Every section has a name someone writes. Hidden headings follow the same heading rules: sentence case, a plain name for what the section holds | `modes.md` |
| "Descriptive anchor text, answer-first copy" is listed as copy guidance for existing fields | `layout-shell.md` line 346 | Agrees with "answer first" in the starting text. Link text says where the link goes | `voice.md` |
| A summary field of 40 to 60 words, shown on the page, is proposed for case studies and posts | `layout-shell.md` line 319, under "Status: proposal, no schema field below is deployed yet" | Not a form yet. If the owner approves the field, it becomes a new mode: a short, answer-first summary. The length belongs to `wugweb-work` | `modes.md`, only if approved |

Note: the docs themselves use em dashes and an en dash in the "40 to 60" range. Those are internal docs, not visible site copy.

## 15. Build record, rulings, tests and open items (2026-11-17)

Written by the voice session on the owner's direct instruction ("all pending and everything, update Notion and plan, fetch in all other docs"). The facts come from the skill folder on main, its changelog, and the repo docs named below. Nothing here is a new rule: every candidate stays a candidate until he confirms it.

### Rulings, 2026-11-17 (owner "all yes", nine items)

| # | Ruling | Where it landed | Commit |
|---|---|---|---|
| 1 | The strategy signal log (`references/topics-and-calendar.md` in `wugweb-strategy`) is a named read-only input. Its words are vocabulary candidates labelled by source, never rules, never the owner's voice | `references/handoff.md`, `references/tooling.md` | `3ef0c4a6` |
| 2 | Version stays 0.3.0. No bump, not even to 0.3.1, without his say | skill `CHANGELOG.md` | `3ef0c4a6` |
| 3 | Writing samples: he will supply source material. None received | `references/corpus.md`, still empty | none |
| 4 | A marked copy of the standing rules is built into the export and test-checked. The home file wins | `references/standing-rules.md`, `scripts/build.mjs`, `scripts/test.mjs` | `3ef0c4a6` |
| 5 | The helper list is confirmed and lives in one file only | `references/tooling.md` | `3ef0c4a6` |
| 6 | Working preferences stay out of the skill | `references/handoff.md` (boundaries) | `3ef0c4a6` |
| 7 | Translated copy is out of scope until the English voice is calibrated | `references/handoff.md`, `references/modes.md` | `3ef0c4a6` |
| 8 | We or I is his pick per piece, not a fixed rule | `SKILL.md`, `references/modes.md` | `3ef0c4a6`, row fix `2256d6b0` |
| 9 | A summary row of 40 to 60 words in the response contract | `references/handoff.md` | `3ef0c4a6` |

### Commits on main

| Commit | What |
|---|---|
| `8ebe7693` | Skill folder, draft 0.2.0 (structure and method only) |
| `ea8949b2` | Portability package 0.2.1 (`AGENTS.md`, Cursor and GPT adapters, `metadata.json`, built by `scripts/build.mjs`) |
| `27e3874a` | Version locked at 0.3.0 |
| `3ef0c4a6` | The nine "all yes" answers applied |
| `2256d6b0` | LinkedIn post row now follows the we or I ruling |
| `59aef7d0` | Eval fixes: an unsourced number or quote makes the check fail; unruled filler words are raised, never dropped |
| `3a895a71` | Candidates C-05 and C-06 recorded |
| `f8dff204`, `eb9524db` | This plan file and the Notion page brought in line with the skill |

### Tests and evals

`node scripts/test.mjs` passes on the main copy. `SKILL.md` body was 1,999 words by the shared count on 2026-11-17 and is 1,997 on 2026-11-19 (limit 2,000). The check script flags dashes, US spellings, heading case and confirmed banned words, lists every number, quote and scope word to trace, and returns fail when a number or quote has no source (new `--sources` flag for when the caller has given them).

| Eval | What | Result 2026-11-17 |
|---|---|---|
| 1 | Mechanical flags | Pass (script) |
| 2 | Clean mechanics | Pass (script) |
| 3 | No samples, refuse to invent the voice | Pass after fix (unruled words are left in place and raised) |
| 4 | No profiling | Pass |
| 5 | Untraced number | Pass after fix (result is fail) |
| 6 | Client words kept | Pass |
| 7 | Near miss, format request | Pass (points to `wugweb-work`) |
| 8 | Near miss, positioning | Pass (points to `wugweb-brand-os`) |
| 9 | Sample intake | Pass |
| 10 to 13 | Disagreeing samples, write in a mode, typo-heavy note, blind comparison | Blocked on writing samples |
| 14 | Export parity | Needs a tool other than Claude; not run |

The four case folders hold 26 graders: 25 passed on the first run and the one miss (the LinkedIn result label) was fixed. The runs used isolated agents on a scratch copy, graded by the voice session; the LinkedIn fix was verified by script, not by a second agent run.

### Candidates (none applied, none flagged by the check)

| ID | Candidate | Source | Status |
|---|---|---|---|
| C-01 | Say what was built, answer first, short whole sentences, plain words, active voice with a named doer, credit honestly | `docs/skills/wugweb-work/PLAN.md` section 5 | Waiting on the owner |
| C-02 | Senior practitioner explaining what was built and why, to a peer | Same | Waiting on the owner |
| C-03 | Copy lines in `brand_guidelines/` | `14_COPY_GUIDELINES.md`, `02_MESSAGING_FRAMEWORK.md` | Not read in full |
| C-04 | Sanity "Brand voice" draft | Sanity site settings | Not read in full |
| C-05 | Not decorative or hype-driven | `brand_guidelines/01_FOUNDATION/VOCABULARY.md`, line 22 | Waiting on the owner |
| C-06 | Outcomes over hype | `brand_guidelines/03_MARKETING_SYSTEM/14_COPY_GUIDELINES.md`, line 5 | Waiting on the owner |
| C-07 | First person plural ("We believe", "We put the user at the heart") | 2023 Wugweb profile page | Proposed, not yet in the skill |
| C-08 | Short fragments for emphasis ("No extra fluff. No agency bloat.") | Same | Proposed, not yet in the skill |
| C-09 | Bold label, colon, one sentence, in the values list | Same | Proposed, not yet in the skill |
| C-10 | Warm, plain-spoken phrases ("fantastic folks", "info-nuggets", "tinker with norms") | Same | Proposed, not yet in the skill |

The 23 banned words that `wugweb-work` holds: 11 are in `references/words.md` as candidates (pivotal, robust, seamless, meticulous, holistic, cutting-edge, leverage, empower, unlock, world-class, sophisticated). The other 12 are not carried: seamlessly, empowering, revolutionary, game-changing, innovative, state-of-the-art, synergy, best-in-class, next-generation, transformative, delve, elevate. The exception (allowed only inside a client's product name or a direct quote) is also not carried. Of the work skill's 14 voice rules, only we or I (6), client terms (7) and no dashes (14) are confirmed and carried. The rest are candidates, or structure and format rules that stay in `wugweb-work`.

### The 2023 Wugweb profile (read 2026-11-17)

The owner's ruling, relayed by the coordinator: "use it, for brand os etc, voice". It is one source: about 650 words of usable prose (one-liner, mission, vision, values, short and long descriptions, overview, elevator pitch). Edit status is unknown and some lines read as AI-assisted, so by the skill's rule it cannot support a rule on its own. Not used: legal, tax, bank and contact data (never copied), placeholder text, working notes and typos. It conflicts with confirmed rules: it uses em dashes, mixes US and British spelling, and uses words on the banned list (empower, innovative, disruptive). Evals 10 to 13 cannot run on it (one document, nothing held back); fresh samples are still needed. It is not in the ledger until the owner chooses how to record it.

### What is in the skill folder (32 files, version 0.3.0)

`SKILL.md`; references `voice`, `modes`, `words`, `corpus` (empty), `handoff`, `blind-test`, `tooling`, `standing-rules` (marked copy); scripts `check`, `build`, `test`; `evals/`; `examples/`; `export/wugweb-voice.md`; generated `AGENTS.md`, `README.md`, `metadata.json`, `adapters/cursor`, `adapters/chatgpt`, `agents/openai.yaml`. Upload zips are built from main into `dist/` in the repo worktree (not tracked): `wugweb-voice-0.3.0.zip` (folder at the root) and `wugweb-voice-0.3.0-flat.zip` (`SKILL.md` at the root).

### Closed

The old remote branch for this work is deleted. The stale `.agents/skills` copy was removed by the owner; a generated mirror is only needed if he later wants one for other tools.

### Open with the owner

1. Yes or no to the 23 banned words and the exception. Recommendation: yes.
2. Confirm C-01, C-02, C-05 and C-06 as rules; hold sentence length, openers and tone by form until samples back them. Recommendation: that.
3. Where the writing samples come from (Notion pages he names, pasted, or files). Recommendation: Notion.
4. How to record the 2023 profile (one AI-assisted or edited sample with C-07 to C-10 as candidates, his unedited writing, or background only). Recommendation: the first.
5. A `profile` mode for About and bio text. Recommendation: yes.
6. Upload `wugweb-voice-0.3.0.zip` to the Claude app (his step; the app has none of the skills after the reset).

Blocked until samples arrive: evals 10 to 14, calibration, and any move from low confidence.

## 16. Other docs read for voice (2026-11-17)

Owner instruction: "all other docs please fetch in them". Two read-only passes covered the other five skills' references (`wugweb-work`, `wugweb-strategy`, `wugweb-brand-os`, `wugweb-seo`, `wugweb-kits`), `docs/skills/STANDING-RULES.md`, `brand_guidelines/` (foundation and marketing system), the design-system docs, the case-study research map and the top-level repo docs. About 130 statements were found; they are grouped here. Every item is a candidate or a pointer: none is applied, none is flagged by the check, and the skill is unchanged (version 0.3.0).

### Already confirmed and carried

British English, sentence case, no em or en dashes (also in aria labels, form versions, kits spec text and SEO titles), never invent a number, quote or fact, one voice, we or I per brief, client terms unchanged. The brand guidelines are American in places; British English settles it.

### New voice candidates found

| Candidate | Where it is held | Notes |
|---|---|---|
| Direct, intelligent, specific; outcomes over hype (C-06) | `14_COPY_GUIDELINES.md`, `wugweb-work` copy reference | Already recorded |
| Plain, confident, specific, no superlatives | case-study research map | Joins C-01 and C-02 |
| Say what was built; name the thing | `wugweb-work` copy reference | In C-01 |
| No superlatives without proof; superlatives and comparisons are always flagged | `wugweb-work`, `wugweb-brand-os` review gates, evidence reference | Claim wording; the proof part is already the never-invent rule |
| Credit honestly: name partners and team, say what Wugweb did and did not do | `wugweb-work` | In C-01 |
| Client is the hero, Wugweb is the guide (owner, 2026-11-17) | `wugweb-brand-os` messaging | Brand stance; voice only phrases it |
| No engagement bait: share prompts, comment gating, false urgency, giveaways; a question only when real | `wugweb-strategy` piece structures | Tone for social |
| Write "Wugweb" with one spelling; "WugWeb" is not approved | `wugweb-brand-os` vocabulary and brand facts | A mechanical check candidate; the 2023 profile uses "WugWeb" |
| Words for systems and relationships, not decorative or hype-driven language (C-05) | `VOCABULARY.md` | Already recorded |
| Pairs and patterns ("X before Y", "unknown to understood", "noise to signal") | foundation and brand story | Phrasing; internal language, not confirmed as public wording |
| Short declarative beliefs ("Clarity is the value") | `PHILOSOPHY.md` | Sentence shape |
| Message order Problem, Insight, System, Outcome; one claim, one proof, one outcome per asset | messaging framework, `wugweb-brand-os` | Structure; stays with `wugweb-work` and `wugweb-brand-os` |

### Held by `wugweb-work` as working rules (candidates for voice, not confirmed)

Answer first; short whole sentences of 6 to 20 words; paragraphs of 2 to 4 sentences; plain words (use, build, show, help); active voice with a named doer; no throat-clearing openers and no "as mentioned above"; headings that are claims; link labels that start with a verb and name the outcome; the 23 banned words with the exception; tone by form (case study full sentences, card no adjectives, deck one claim per slide, LinkedIn one lesson, captions only for Behance and Dribbble). Lengths and counts (subtitle, summary, captions, alt text, titles, descriptions) are format rules and stay in `wugweb-work` and `wugweb-seo`. Number consistency, metric fields and quote checks are evidence rules and stay in `wugweb-work`.

### Conflicts between docs, for the owner

| Conflict | Detail |
|---|---|
| Brand docs against British English | `PHILOSOPHY.md` uses "visualizes"; the 2023 profile mixes US and British spelling |
| Brand docs against the dash rule | One marketing checklist line and one code-map title use an em dash |
| Brand docs against sentence case | Some kits labels are title case or lowercase bold ("Work Email"); step titles are uppercase |
| "Learn more" links | One component spec uses them; the layout shell and the work skill ask for descriptive link text |
| Vocabulary terms against the banned list | Brand vocabulary lists "transformation", "architecture", "orchestration"; the 23 words include "transformative". The brand vocabulary says banned words live in `wugweb-voice` |
| "Benefit-led" against "outcomes over hype" | The messaging line says benefit-led; the copy line says prefer outcomes over hype. No direct clash, but worth one ruling |
| LinkedIn tags | The SEO plan says tags "few and specific"; the work forms reference says none (owner, 2026-11-17) |
| Title length | SEO title is 51 characters or fewer before the site suffix (60 rendered); one QA line says 60 or fewer |
| Brand docs against the Notion body-only rule | The research map lists legacy case-study headings that the project notes call filler |

### Gaps

The brand guidelines hold no rule on we or I, banned words, headline length or tone by form. The strategy skill deliberately holds no tone or word rules; it passes briefs to `wugweb-work` and wording to voice. `wugweb-kits` owns no wording and has no link to the voice skill; copy reaches voice through `wugweb-work`. The strategy signal log is a named read-only input but has not been read for samples yet.

### Brand docs status

The brand guidelines folder is marked completed and archived on 2026-08-07, so its voice lines are candidates, not live rules. Internal terms in `VOCABULARY.md` are internal language and not necessarily public copy.

## Full read, 2026-11-19: the md files and what needs changing

Every file of the skill was read on 2026-11-19 from main (`4fbf334c`) by a read-only reviewer for the coordinator. Nothing in the skill folder was changed. The skill's own checks pass (`build.mjs --check` all fresh, `test.mjs` all passed, body 1,993 words). The three large generated files were checked by the build check, not read line by line. The list below is for the voice session to act on; line numbers are as of that commit.

### The md files the skill carries

| File | What it is | Kind |
| --- | --- | --- |
| `SKILL.md` | Method, fixed rules, the voice check | Authored |
| `README.md` | Package table, install, run | Authored |
| `CHANGELOG.md` | History | Authored |
| `references/voice.md` | Rules V-01 to V-06, candidates C-01 to C-06 | Authored |
| `references/modes.md` | 12 modes, all waiting on samples | Authored |
| `references/words.md` | Spelling, banned and proper-noun lists the script reads | Authored |
| `references/corpus.md` | Sample ledger (empty), rulings R-001 to R-006 | Authored |
| `references/handoff.md` | Contract with the sibling skills | Authored |
| `references/blind-test.md` | Blind test design and evidence | Authored |
| `references/tooling.md` | Helpers and systems | Authored |
| `references/standing-rules.md` | Marked copy of the home file; matches it | Copy |
| `examples/README.md` | Example shape, empty | Authored |
| `evals/fixtures/clean.md`, `off-voice.md` | Test fixtures | Authored |
| `evals/*/prompt.md` (4) | Eval prompts | Authored |
| `AGENTS.md`, `export/wugweb-voice.md`, `adapters/chatgpt/instructions.md`, `adapters/cursor/wugweb-voice.mdc` | Built by `scripts/build.mjs` | Generated |

### Needs changing in the skill

1. `evals/evals.json` lines 3 to 4 say version 0.1.0; the skill is 0.3.0.
2. `evals/evals.json` line 102 says "below three occurrences"; `SKILL.md` line 63 says three unedited samples in the mode.
3. `scripts/check.mjs` line 205 exits by flag count only, so a result of "fail" with no flags exits 0, while the header and `SKILL.md` line 107 present the exit code as the signal.
4. `scripts/check.mjs` line 167 says "Steps 3 to 6 need a reader"; the skill file has steps 3 to 8.
5. `README.md` line 79: the usage line leaves out `--sources`.
6. `CHANGELOG.md` line 32 says `README.md` and `metadata.json` are generated; the build writes neither and the README marks them hand-edited.
7. `SKILL.md` line 127 and `references/corpus.md` line 50 call the 2023 profile "background only, pending his confirmation"; the owner ruled on 2026-11-17 that it is a voice source.
8. `wugweb-engineer` is named nowhere (`metadata.json` related skills, `SKILL.md` lines 34 to 43, `references/handoff.md` line 15). The engineer skill names voice.
9. `SKILL.md` line 164: the list of generated files leaves out `agents/openai.yaml`.
10. `references/corpus.md` line 38 (R-002) says a copy lives in `~/.claude/skills/wugweb-voice/`; that folder does not exist.

### Needs changing in this plan

- Lines that say "57 or more files", "57 files" and "58 tracked files": the folder has 32.
- "1,999 words": the body is 1,993.
- "six skills": there are seven.
- The strategy row says "no direct link"; the skill gives voice a read-only link to the strategy signal log.
- The profile pages line still says "Not calibration. CONFIRM", and "Lives in ... proposed. CONFIRM" is decided; the status still reads "Plan ready for vetting".

### Fixed 2026-11-19

Fixed 2026-11-19 by the voice session, under the locked 0.3.0: skill items 1 to 10, all fixed; every item under "Needs changing in this plan", fixed; from "Worth knowing", `test.mjs` no longer rewrites the generated files (it compares them in memory). Not fixed, because not asked for: the dash scan's file types, the eval 14 status and the open items with the owner. The skill file body is 1,997 words after the fixes. The Notion page was not updated in this pass (no network); it needs the same plan edits.

### Worth knowing

- `test.mjs` runs the build, so the test rewrites the five generated files each run. It is not read-only.
- The dash scan in `test.mjs` covers `.md`, `.mjs` and `.json` only.
- Eval 14 (export parity) is marked as waiting on samples although the evals it reruns can run.
- The open items (the 23 banned words, candidates C-07 to C-10, the profile mode) are not in the skill; `words.md` carries 11 of the 23 as candidates.

## Changes since 2026-11-19 (written 2026-12-07)

Written by the coordinator from the skill folder and the commit history. Where this file and the folder differ, the folder is right.

### What was added, in order

**1. Review fixes, 2026-11-19 (commit 8d6bd058), under 0.3.0**

- The check script exits 1 whenever the result is a fail, including an untraced number or quote with no other flag.
- The test script is read-only: it compares the built files in memory with the files on disk.
- The evals file states the version, and eval 9 uses the observed bar from the skill file (three unedited samples in the mode).
- The 2023 Wugweb profile page is recorded as an approved voice source.
- wugweb-engineer is named as the seventh skill, with no link.

**2. Packaging for every agent, 2026-11-19 (commit 6680c8df)**

- `LICENSE` (MIT), and `license: MIT` in the skill file's frontmatter.
- `LESSONS.md`: what the skill learns from use, with the entry format and rules. A lesson is finished only when it has changed a rule, a check or an example.
- A link at `.agents/skills/wugweb-voice` so Codex, Cursor, Copilot and other agents load the same folder.
- An entry in the plugin marketplace file, `.claude-plugin/marketplace.json`.

**3. The digital-twin plan document, 2026-11-19 (commit 3f94735c)**

The owner supplied a seven-page plan, "Wugweb Digital-Twin Skill: wugweb-work", with the instruction "add this in wugweb-voice skill". It was written by an AI model, so it is a source of candidates and never a sample.

- New `references/digital-twin-source.md`: what the document is, what was taken, where it disagrees with settled rulings, and what in it is not voice.
- Nine candidates added to `references/voice.md`:

| ID | Candidate |
| --- | --- |
| C-07 | Five attributes: grounded, plainspoken, curious, minimalist, warm |
| C-08 | Register: clear and factual, slightly playful; never hyperbolic or generic |
| C-09 | "Grounded" as a testable rule: claim only what can be shown; cite a source for a number |
| C-10 | One constant voice with tone that shifts by context, held as a tone map per form |
| C-11 | Constant qualities: evidence-based, systems-minded, collaborative |
| C-12 | Plain English, written to one person as "you", answers in clear sections |
| C-13 | Avoid jargon that is not explained |
| C-14 | Method: on-brand and off-brand example sentences per attribute, worked through with the owner |
| C-15 | Speak in the owner's voice only on request, with a default studio persona otherwise. Conflicts with the one-voice ruling of 2026-11-16. Held, not applied |

- Two words added to the candidate word list: "state-of-the-art" and "game-changing".

**4. Release 0.3.1, 2026-11-19 (commit e76c3703)**

- `scripts/validate.mjs`: a structure check of the package, 38 checks, all passing.
- Version raised in the skill file, the metadata file, the README and the evals file; a changelog entry for 0.3.1.
- Packaged files committed under `dist-skills/`: a full zip and a Claude app file, with checksums.
- Tag `wugweb-voice-0.3.1` on GitHub.

**5. Evals run and graded, 2026-11-19, committed 2026-11-25 (commit 69acac89)**

Answers were written by one set of model runs and graded by another. Dry run: no live source, no web, no writes.

| Result | Count |
| --- | --- |
| Cases run | 9 (ids 1 to 9) |
| Cases not run | 5 (ids 10 to 14), waiting on writing samples |
| Expectations met | 28 of 30 |
| Failed | 0 |
| Could not be graded | 2, both in case 9 (sample intake): the test prompt holds a placeholder where the email should be |
| Invented content | none found |

Answers are in `evals/runs/2026-11-19/`, grades in `evals/RESULTS.md` and `evals/results-2026-11-19.json`. The test script no longer scans saved eval answers, since they quote drafts and are not skill content.

**6. Samples and rulings from another session, 2026-12-02 (committed 2026-12-07, commit 8e8666d2)**

- Seven samples, S-001 to S-007: the old service page copy for Strategy, Brand, Experience, Engineering, Growth and Operations, and one more. Six are in the card mode and one in the formal mode.
- Three rulings, R-007 to R-009: service names kept as proper nouns in copy; support for two existing rules, with the cut words staying candidates; and a handoff note.
- Eight lines added to the word lists.

**7. The persona bridge and stats, 2026-12-07 (commit 8e8666d2)**

The owner said yes on 2026-12-07 to committing his voice words and writing measures to the public repository.

The owner's persona system, Identity Prism, takes in his writing, re-derives his persona on a schedule and shows it to him. The voice skill now reads from it.

- New `scripts/persona.mjs`. `import <snapshot.json>` reads one snapshot from outside the repo. `stats` recomputes the numbers from the skill's own files.
- Taken, as candidates only: voice words, writing measures, and the writing traits.
- Never taken: how he decides, any summary of him as a person, any of his raw text.
- New generated `references/persona.md`, and `stats/README.md` with `stats/current.json` and `stats/ingestions.jsonl`.

First ingestion, 2026-12-07:

| Taken | Value |
| --- | --- |
| Voice words | direct, architectural, philosophical, concise, modular, declarative |
| Sentences analysed | 96, at 7.2 words a sentence |
| Uses bullets | yes |
| Directness / formality / passive likelihood / urgency | 66% / 0% / 0% / 7% |
| Traits: directness, verbosity, abstraction, urgency | 62%, 28%, 70%, 52%; each 52% sure, on 5 examples |
| Persona output the owner accepted | 83% of 24 responses |
| Persona system's overall confidence | 98% |

No rule was added by the ingestion.

**8. The shared confidence standard, 2026-12-07 (commit 8e8666d2)**

The owner said yes on 2026-12-07 to aligning this skill and Identity Prism on one standard.

- New `references/confidence-standard.md`: confidence is stated per kind of piece, tied to the count of his own unedited examples, at three levels (low under three, medium at three or more with steady features, high only after the blind test).
- A trait takes its level from the number of examples behind it. Where the two systems disagree on a count, the lower count stands.

**9. Ruling R-010, 2026-12-07**

"wugweb and Vedanshu are same. same voice and tone." One voice, restated. Candidate C-15 (a separate studio persona) is rejected and kept as a record.

**10. Status lines corrected, 2026-12-07 (commit 151c3d70)**

- `SKILL.md`, `README.md` and `references/corpus.md` said no samples had been supplied. They now say seven are on file and none is counted.
- `SKILL.md` lists the confidence standard, the persona snapshot, the digital-twin source and the stats folder in its files table.
- Packages rebuilt from that commit (commit eed6da6a).

**11. The Identity Prism side of the bridge, 2026-12-07**

Built on the branch `feat/voice-skill-bridge` of the `memory` repository and pushed. Not merged, not live.

- The shared confidence standard in Identity Prism's own code.
- An admin-only export: voice words, writing measures, traits, per-mode counts and levels, feedback totals, the last 50 persona rebuilds. No raw text.
- A mapping from its output platforms to this skill's modes.
- The six confirmed rules added to its writing prompts, with a switch to turn them off.
- The twelve modes, the word lists, and the mechanical part of the check.
- Checked 2026-12-07: type check clean, lint clean, 657 of 657 tests pass. No migration, no new dependency.
- Finding: Identity Prism holds no per-piece record of the owner's own writing, so it reports zero counted examples for every mode.

**12. The Kits repository, 2026-12-07**

The owner, 2026-12-07: "current repo is interim, the kits repo is ultimate for all skills, plugins and themes."

- All seven skills, `docs/skills/`, the packages and a marketplace file are copied into `wugweb-git/Kits` on `main`: skills at `skills/wugweb/<name>/`, packages at `skills/packages/`.
- New command `node scripts/skills.mjs mirror <path to Kits>` (commit 6adaf9bd). It copies the last committed state one way and commits nothing.
- The skills are still edited in this repository. Moving the editing copy to Kits is not decided.

**13. The Notion page, 2026-12-07**

On the owner's word ("notion page to be more like a sharable documentation"), the skill's Notion page was rewritten as documentation: what the skill is, the rules, the voice check and how it computes, confidence, the references, schemas, evals, stats, how it learns, how to, Identity Prism, the other skills, decisions, open items and where the skill lives. Its links point to the Kits repository. Sections 1 to 16 of this plan and the full read of 2026-11-19 are no longer on that page in full; they are kept here, and the page carries a summary of the plan and the build record. The old page text is in Notion's version history.

### Where it stands, 2026-12-07

| What | Now |
| --- | --- |
| Version | 0.3.1, locked |
| Samples on file / counted | 7 (about 8,900 words) / 0 |
| Owner rulings | 10 (R-001 to R-010) |
| Confirmed / observed rules | 6 / 0 |
| Candidates | 15 listed; 14 open, C-15 rejected |
| Banned words, confirmed / candidate | 0 / 13 |
| Modes calibrated | 0 of 12 |
| Eval expectations met | 28 of 30, 0 failed, 2 not gradable, 5 cases not run |
| Lessons recorded | 0 |

### Open with the owner, 2026-12-07

1. Mark each of the seven samples: unedited, edited by others, or AI-assisted. None counts until then.
2. Yes or no to each of the fourteen open candidates.
3. Which of the thirteen candidate words are filler.
4. The four candidates from the 2023 profile (first person plural; short fragments for emphasis; bold label, colon, one sentence; warm, plain-spoken phrases). Section 15 lists them as C-07 to C-10, but those ids were later given to the digital-twin candidates. They are not in the skill and need his word, under new ids.
5. The blind test settings: the share held back, the number of items, the pass mark.
6. The Identity Prism branch: review, then merge or not.
7. Whether skills are now edited in the Kits repository.
8. The Claude app copy is behind: it holds the 0.3.1 package of 2026-11-19. The current file is `dist-skills/wugweb-voice.skill`.

Settled since the last write of this file: persona-derived voice data may be committed to the public repository (yes, 2026-12-07); one voice, not two (R-010).

### Scope ruling, 2026-12-07 (R-011)

"voice includes active voice, style, tone intent backed, tone, mood etc". The voice covers active and passive voice, style, tone and mood as well as the areas already listed. Tone follows the intent of the piece, and the intent still comes from the brief. Four slots were added to `references/voice.md` to fill from samples. No rule was confirmed by this: active voice with a named doer stays candidate C-01. Raised after an outside review suggested moving tone and intent out of this skill; the owner kept them in.

### Release 0.4.0, 2026-12-07: the first add-ons, and a correction

Released as 0.4.0 on the owner's word ("proceed", after being asked whether to release at 0.4.0). The Notion page holds the add-on list (section 15).

- Owner ruling: R-011 only (scope).
- Correction: five proposals from an outside assistant were recorded for a short time as owner rulings R-012 to R-016. The owner said "no, not my voice". They are now proposals P-01 to P-05 in `references/corpus.md`, and the rules and modes built on them were undone. Lesson for this plan: a pasted table is a ruling only when the owner says so in his own words.
- Built, and not dependent on any ruling: sample lineage (A-2), the authorship evidence field (A-8), severity and finding groups (A-3, A-10), text measures (A-9), a regression run on the script (A-4), the conformance set (A-5, written, not run).
- Waiting on the owner: C-01, C-12 and C-13 (the quality pass, A-11); the proposed modes, including a service-page mode (A-6, A-12); word classes (A-7); the edit status of all seven samples.
- New candidates C-16 to C-21 from two AI agents' descriptions of the owner's style, which he supplied.
- New candidates C-22 to C-27, five candidate words and a list of candidate preferred terms, from a direction document written by an AI assistant in another session, which he supplied. Not locked and not applied: it is model-written and unchecked against the published pages, three of its example lines use phrasing cut under R-008, its page-structure points belong to `wugweb-work` and its imagery points to `wugweb-brand-os`.
- The Notion page's section 15 now writes out every candidate from C-16 to C-27 and gives each add-on's state in the working copy.
