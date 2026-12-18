# Calibration corpus

The ledger of writing and speech the owner has supplied or named for calibrating the voice. Status: seven samples on file (S-001 to S-007). The owner said on 2026-12-07 that he wrote the six old service pages alone (R-012), so S-001 to S-006 are unedited. Five of them count towards the service-page mode; S-005 is held back for the blind test. S-007 does not count: its edit status is not confirmed and it is a derived piece. S-007 was merged from older copy that includes S-001 to S-006, so it is a derived piece and would not count on its own.

Rule: only samples the owner supplies or names. Nothing is searched for in email, Drive, Notion or meeting transcripts unless he names the item. Private text is not copied here; the Location column says where the original lives. A short excerpt only with his yes. Provenance: samples are the owner's own writing, shared while he uses the skills. He supplies or approves each piece as work is made; nothing is taken from his chat messages.

This file is left out of the single-file export.

## Samples

`scripts/check.mjs` counts rows per mode that are "in use", "unedited", not held back and not derived from another piece, to set confidence. Columns are found by their heading, so keep the headings as they are.

| ID | What | Context | Mode | Date written | Supplied by owner on | Location | Status | Notes | Words | Edit status | Others' words removed | Held back | Used in | Derived from | Authorship evidence |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| S-001 | draft: old Strategy service page copy (hero, intro, capabilities, approach, CTA) | public page | service-page | before 2026-12-02 (older Framer era wording, exact date unknown) | 2026-12-02 | test.wugweb.com page 20, backup `~/svc2026/backup-20261202-180825/strategy.html` on the test server | in use | Named by the owner on 2026-12-02 ("learn the old ones"). Replaced on the page by 2026 copy the same day | 193 | unedited | none present | no | none yet | none | the owner's statement, 2026-12-07 (R-012): "I wrote it alone". No document on file |
| S-002 | draft: old Brand service page copy | public page | service-page | before 2026-12-02 | 2026-12-02 | test.wugweb.com page 21, backup `brand.html` in the same folder | in use | As S-001 | 203 | unedited | none present | no | none yet | none | the owner's statement, 2026-12-07 (R-012): "I wrote it alone". No document on file |
| S-003 | draft: old Experience service page copy | public page | service-page | before 2026-12-02 | 2026-12-02 | test.wugweb.com page 22, backup `experience.html` in the same folder | in use | As S-001. Calls the service "Experience Design", which the owner says is the old name (R-007) | 214 | unedited | none present | no | none yet | none | the owner's statement, 2026-12-07 (R-012): "I wrote it alone". No document on file |
| S-004 | draft: old Engineering service page copy | public page | service-page | before 2026-12-02 | 2026-12-02 | test.wugweb.com page 23, backup `engineering.html` in the same folder | in use | As S-001. Holds an unsourced "50 milliseconds" claim, so it is never used as a fact source | 182 | unedited | none present | no | none yet | none | the owner's statement, 2026-12-07 (R-012): "I wrote it alone". No document on file |
| S-005 | draft: old Growth service page copy | public page | service-page | before 2026-12-02 | 2026-12-02 | test.wugweb.com page 24, backup `growth.html` in the same folder | held back | As S-001. Held back for the blind test (one in five) | 185 | unedited | none present | yes | none | none | the owner's statement, 2026-12-07 (R-012): "I wrote it alone". No document on file |
| S-006 | draft: old Operations service page copy | public page | service-page | before 2026-12-02 | 2026-12-02 | test.wugweb.com page 25, backup `operations.html` in the same folder | in use | As S-001 | 182 | unedited | none present | no | none yet | none | the owner's statement, 2026-12-07 (R-012): "I wrote it alone". No document on file |
| S-007 | draft: "Wugweb_Services 2026" source document for the six service pages | formal | formal | 2026 | 2026-12-02 | Published Google Doc (owner's link in the 2026-12-02 session); local copy `/Users/abcom/Documents/VS/wugweb artworks/Wugweb_Services 2026.md` | in use | Owner: three versions merged, including the old Framer copy; a reference, not a script. Holds hype phrasing (empower, unlock, "not just") that was cut on the pages | 7775 (whole document, includes headings and lists) | unconfirmed (ask owner; likely partly AI-assisted) | none present | no | none yet | S-001 to S-006 in part (owner, 2026-12-02: three versions merged, including the old Framer copy) | none on file |

Field meanings:

- **ID**: S-001, S-002 and so on. Never reused.
- **What**: email, note, draft, post, transcript, or an edit he made to a draft.
- **Context**: quick chat, formal, spoken, public post.
- **Mode**: a key from `modes.md`.
- **Supplied by owner on**: the consent date.
- **Status**: `in use`, `left out (reason)`, or `removed on YYYY-MM-DD`.
- **Notes**: why left out (boilerplate, AI-written, outlier), and the original purpose of the piece.
- **Words**: word count of his own lines only.
- **Edit status**: `unedited`, `edited by others` or `AI-assisted`. Only unedited samples count towards confidence or support a rule on their own.
- **Others' words removed**: `none present`, or what was taken out (a quoted reply, other speakers' turns) and whether the raw file was deleted.
- **Held back**: `yes` for unseen text kept for the blind test; never used for rules or examples.
- **Used in**: every rule ID and example that rests on this sample, so removing it shows what to rebuild.
- **Derived from**: `none` when the piece is an original; the sample IDs it was written or merged from; or `unverified` when that is not yet known. Only a piece marked `none` counts, so one writing event is never counted twice. An edited, merged or republished version is a derived piece.
- **Authorship evidence**: `none on file`, or what backs the edit status: an authorship report from a writing tool, a version history or a dated draft, with the share typed by him, the share generated or rephrased by AI and the share pasted in. It is evidence, never a verdict: pasted text can be his own earlier writing, so his statement decides the edit status.

## Owner edits and rulings

Edits he makes to drafted copy, and his rulings on candidates. Each becomes a confirmed rule.

| ID | Date | What he changed or ruled | Rule it confirms | Source |
| --- | --- | --- | --- | --- |
| R-001 | 2026-11-16 | "wugweb and vedanshu is same" | V-06 one voice | wugweb-voice session |
| R-002 | 2026-11-16 | The real copy of the skill is the repo folder `.claude/skills/wugweb-voice/` | Not a voice rule; install location | wugweb-voice session |
| R-003 | 2026-11-16 | Helpers: the system's eight plus the extras | Not a voice rule; see `tooling.md` | wugweb-voice session |
| R-004 | 2026-11-16 | Working preferences stay in project instructions and Claude memory, not in this skill | Scope | wugweb-voice session |
| R-005 | 2026-11-16 | Translated copy is out of scope for now | Scope; see `modes.md` | wugweb-voice session |
| R-006 | 2026-11-19 | Samples are shared while using the skills: pieces the owner supplies or approves as work is made, never from chat | Corpus provenance | owner |
| R-007 | 2026-12-02 | "Experience Design" is the old name; the service is now "Experience". The six services (Strategy, Brand, Experience, Engineering, Growth, Operations) are framed as impact based | Service names kept as proper nouns in copy; see `words.md` | wugweb-work service pages session |
| R-008 | 2026-12-02 | No em dashes and no AI-sounding phrasing in page copy ("no dashes and other ai text"). Applied by cutting "not just", "it's about", "unlock", "bespoke", "intelligent" from the service pages | Supports V-03 and V-05; the cut words stay candidates in `words.md` until he rules on each | same session |
| R-009 | 2026-12-02 | A supplied source document is a reference: copy may depart from it, and each departure is reported to him | Handoff behaviour, not a voice rule | same session |
| R-010 | 2026-12-07 | "wugweb and Vedanshu are same. same voice and tone." Said when asked whether the skill and his persona system should share one standard | V-06 one voice, restated. Settles candidate C-15 (a separate studio persona): rejected | coordinator session |
| R-011 | 2026-12-07 | "voice includes active voice, style, tone intent backed, tone, mood etc" | Scope: the voice covers active and passive voice, style, tone and mood, as well as vocabulary, phrasing, structure, cadence, formality and punctuation. Tone is set by the intent of the piece; the intent itself still comes from the brief. It names what the skill covers and confirms no rule on its own: active voice with a named doer stays candidate C-01 until he rules on it | coordinator session |
| R-012 | 2026-12-07 | Asked who wrote the old service page copy filed as S-001 to S-006, he chose "I wrote it alone" | Not a voice rule. S-001 to S-006 are unedited. Each is its own page, so each is an original ("Derived from: none"); that reading is the coordinator's and he can reverse it | coordinator session, answered in a choice dialog |
| R-013 | 2026-12-07 | Asked whether to apply the coordinator's recommendations on the decision sheet as his rulings, he chose "Yes, apply them". For the proposals: P-01, P-02, P-03 and P-05 accepted; P-04 accepted, so four modes are added and S-001 to S-006 move from card to service page | V-07 to V-12 (with R-014); the four modes in `modes.md`; the principle that writing quality, the voice, authorship evidence and the mode are four separate things | same |
| R-014 | 2026-12-07 | The same answer, for the candidates. Confirmed: C-01, C-02, C-05, C-06, C-09, C-12, C-13, C-21, C-24, C-25, C-26. C-10 confirmed as already covered. C-14 accepted as a method. C-20 (profanity): no, until he names a mode. Every other candidate stays open and waits on samples or on being read | V-07 to V-18 in `voice.md` | same |
| R-015 | 2026-12-07 | The same answer, for the words. Sixteen are banned: pivotal, robust, seamless, meticulous, holistic, cutting-edge, leverage, empower, unlock, world-class, state-of-the-art, game-changing, revolutionary, best-in-class, next-generation, synergy. "Innovative" and "sophisticated" stay candidates | Fills the list behind V-05; see `words.md` | same |
| R-016 | 2026-12-07 | Approved the boundary between Voice and the persona layer of Identity Prism: Voice owns rules, samples and rulings; the persona layer owns measures and traits; this skill folder stays the master copy of the approved rules until the app can hold samples and rulings | Not a voice rule; where the voice lives. Restates R-002 for now | same |
| R-017 | 2026-12-07 | Shown the six voice words the persona system wrote about him, he ticked five as true of how he writes: direct, architectural, philosophical, concise, modular. "Declarative" was not ticked and is not accepted. He raised "engaging" himself as a question ("engaging ?"), so it stays open, and he said the list "can be more" | Not a voice rule, and no label in `voice.md` changes. The five words may be used in the persona system's own drafts; "declarative" and any word he has not accepted are left out of them. In this skill the persona's voice words stay candidates (see `persona.md`) | coordinator session, answered in a choice dialog |
| R-018 | 2026-12-07 | Asked about the open voice items (the word "engaging" and the eleven open candidates), he said: "recommend and fill it on my behalf". The session made the call on that delegation; it is not his own judgement of his voice. Outcomes: "engaging" is not added to the accepted persona words (it names an effect on a reader, not a feature of the writing, and no sample supports it) and stays his open question. C-07, C-08, C-11, C-22 and C-23 are settled as "No for now": unsupported by samples, the attribute lists disagree with each other, and V-13 to V-16 already set the tone; a tone map per page is a messaging matter. C-16, C-17, C-18 and C-19 stay open, waiting on samples, because they are claims about his own writing. C-03 and C-04 stay open, not yet read in full | Not a voice rule: nothing is confirmed and no label changes. Five candidates move to the settled table in `voice.md`; six stay open. Any outcome here is reopened on his word | coordinator session, on his delegation |

## Proposals, not rulings

Put forward by an outside assistant. They were not the owner's words, and they are kept here as the record of where each idea came from. On 2026-12-07 he accepted all five (R-013). The rulings table above, not this one, is what confirms a rule or a mode.

| ID | Date | What was proposed | What it would do if he says yes | Source |
| --- | --- | --- | --- | --- |
| P-01 | 2026-12-07 | Confirm C-01 with a refinement: prefer active voice and name the doer when known and relevant; allow passive where appropriate; keep answer first, short sentences, plain words and honest credit | Four confirmed writing-quality rules | An outside assistant (GPT), 2026-12-07. Not the owner's words. Recorded first as owner rulings in error and corrected the same day, after he said "no, not my voice" |
| P-02 | 2026-12-07 | Confirm C-12 as "plain English, written for one reader" | One confirmed writing-quality rule | Same |
| P-03 | 2026-12-07 | Confirm C-13: no unexplained jargon; technical language is fine when the audience and context warrant it | One confirmed writing-quality rule | Same |
| P-04 | 2026-12-07 | Add four modes: service page, one-liner, product and UX critique, strategic and technical writing. Move S-001 to S-006 from card to service page | Four new rows in the mode list, and six samples re-filed | Same |
| P-05 | 2026-12-07 | Keep writing quality, the voice, authorship evidence and the mode as four separate things | A stated principle for how the check and the ledger are built | Same |

## Not calibration

| Source | Why |
| --- | --- |
| His chat messages in working sessions | Fast and full of typos |
| The working-style memory note | How he wants replies, not how he writes |
| Notion profile pages (Grok, Gemini) | Stale background; not voice evidence |
| Identity Prism pages and the `memory` repo | Not samples. The persona snapshot it produces is taken in as candidates only (`persona.md`) |

## Approved source, not yet samples

The Notion page "Wugweb Profile (Master) - 2023" is an approved voice source (owner, 2026-11-17). It is a source to read, not yet a calibrated sample set: it has no row in the Samples table, counts towards no confidence level and supports no rule until its pieces are recorded as samples with every field.

## Removing a sample

Set its status to `removed on YYYY-MM-DD`. Then rebuild and re-test every rule and example in its "Used in" column; drop any rule that falls below the observed bar. He may also withdraw part of a sample.

## Other people's words

Email threads and transcripts hold other people's personal data. Keep only his own lines, take out names where they are not needed, and record the step in the row. Under UK and EU data protection guidance the likely lawful basis is legitimate interests, which has to be tested, not assumed. Not legal advice: a lawyer should confirm the basis for client threads and transcripts.
