# Calibration corpus

The ledger of writing and speech the owner has supplied or named for calibrating the voice. Status: seven samples on file (S-001 to S-007), none yet marked unedited, so none counts towards confidence.

Rule: only samples the owner supplies or names. Nothing is searched for in email, Drive, Notion or meeting transcripts unless he names the item. Private text is not copied here; the Location column says where the original lives. A short excerpt only with his yes. Provenance: samples are the owner's own writing, shared while he uses the skills. He supplies or approves each piece as work is made; nothing is taken from his chat messages.

This file is left out of the single-file export.

## Samples

`scripts/check.mjs` counts rows per mode that are "in use", "unedited" and not held back, to set confidence. Keep the table shape and column order.

| ID | What | Context | Mode | Date written | Supplied by owner on | Location | Status | Notes | Words | Edit status | Others' words removed | Held back | Used in |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| S-001 | draft: old Strategy service page copy (hero, intro, capabilities, approach, CTA) | public page | card | before 2026-12-02 (older Framer era wording, exact date unknown) | 2026-12-02 | test.wugweb.com page 20, backup `~/svc2026/backup-20261202-180825/strategy.html` on the test server | in use | Named by the owner on 2026-12-02 ("learn the old ones"). Replaced on the page by 2026 copy the same day | 193 | unconfirmed (ask owner: unedited, edited by others or AI-assisted?) | none present | no | none yet |
| S-002 | draft: old Brand service page copy | public page | card | before 2026-12-02 | 2026-12-02 | test.wugweb.com page 21, backup `brand.html` in the same folder | in use | As S-001 | 203 | unconfirmed (ask owner) | none present | no | none yet |
| S-003 | draft: old Experience service page copy | public page | card | before 2026-12-02 | 2026-12-02 | test.wugweb.com page 22, backup `experience.html` in the same folder | in use | As S-001. Calls the service "Experience Design", which the owner says is the old name (R-007) | 214 | unconfirmed (ask owner) | none present | no | none yet |
| S-004 | draft: old Engineering service page copy | public page | card | before 2026-12-02 | 2026-12-02 | test.wugweb.com page 23, backup `engineering.html` in the same folder | in use | As S-001. Holds an unsourced "50 milliseconds" claim, so it is never used as a fact source | 182 | unconfirmed (ask owner) | none present | no | none yet |
| S-005 | draft: old Growth service page copy | public page | card | before 2026-12-02 | 2026-12-02 | test.wugweb.com page 24, backup `growth.html` in the same folder | held back | As S-001. Held back for the blind test (one in five) | 185 | unconfirmed (ask owner) | none present | yes | none |
| S-006 | draft: old Operations service page copy | public page | card | before 2026-12-02 | 2026-12-02 | test.wugweb.com page 25, backup `operations.html` in the same folder | in use | As S-001 | 182 | unconfirmed (ask owner) | none present | no | none yet |
| S-007 | draft: "Wugweb_Services 2026" source document for the six service pages | formal | formal | 2026 | 2026-12-02 | Published Google Doc (owner's link in the 2026-12-02 session); local copy `/Users/abcom/Documents/VS/wugweb artworks/Wugweb_Services 2026.md` | in use | Owner: three versions merged, including the old Framer copy; a reference, not a script. Holds hype phrasing (empower, unlock, "not just") that was cut on the pages | 7775 (whole document, includes headings and lists) | unconfirmed (ask owner; likely partly AI-assisted) | none present | no | none yet |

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

## Not calibration

| Source | Why |
| --- | --- |
| His chat messages in working sessions | Fast and full of typos |
| The working-style memory note | How he wants replies, not how he writes |
| Notion profile pages (Grok, Gemini) | Stale background; not voice evidence |
| Identity Prism pages and the `memory` repo | A related product; background only |

## Approved source, not yet samples

The Notion page "Wugweb Profile (Master) - 2023" is an approved voice source (owner, 2026-11-17). It is a source to read, not yet a calibrated sample set: it has no row in the Samples table, counts towards no confidence level and supports no rule until its pieces are recorded as samples with every field.

## Removing a sample

Set its status to `removed on YYYY-MM-DD`. Then rebuild and re-test every rule and example in its "Used in" column; drop any rule that falls below the observed bar. He may also withdraw part of a sample.

## Other people's words

Email threads and transcripts hold other people's personal data. Keep only his own lines, take out names where they are not needed, and record the step in the row. Under UK and EU data protection guidance the likely lawful basis is legitimate interests, which has to be tested, not assumed. Not legal advice: a lawyer should confirm the basis for client threads and transcripts.
