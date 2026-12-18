<!-- wugweb-voice 0.4.0. Built by scripts/build.mjs. Do not edit; edit the source files. -->

# wugweb-voice

Wugweb and Vedanshu write in one voice, because Vedanshu is the author of Wugweb. This skill holds that voice and checks copy against it. Other skills ask for it; they never keep voice rules of their own.

## Status: read this first

Seven samples are on file. Five count, all service-page copy (owner, 2026-12-07), so that mode is medium at most and every other mode is low. No rule is drawn from samples yet. `stats/README.md` has the numbers. What works today:

- The confirmed rules: the fixed five below, and V-07 to V-18 in `references/voice.md`.
- The voice check method, with its mechanical parts in `scripts/check.mjs`.
- The ledger in `references/corpus.md`: samples and rulings.
- The persona snapshot in `references/persona.md`: candidates only.
- The mode list in `references/modes.md`.

What does not work yet: writing or rewriting "in the voice" beyond the confirmed rules. When asked to do that, apply them, say plainly that the voice is not calibrated, and give confidence as low. Never fill the gap from helper skills, from the draft wugweb-work section 5 or from general good-writing advice. Those are candidates until the owner rules on them.

## When to use

- A draft of visible Wugweb copy needs a voice pass: a case study, a post, a page, a deck, an email, a caption, a button label.
- Someone asks whether text sounds like Wugweb or like the owner.
- A post is about to go out. "Voice checked against wugweb-voice" is the approval step before any post.
- The owner supplies a writing sample, an edit he made to a draft, or a ruling on a candidate rule. Record it (see "Adding a sample").

## When not to use

| Matter | Owner |
| --- | --- |
| Structure, lengths, evidence rules, forms, SEO fields of a piece | `wugweb-work` |
| Identity, positioning, values, audience, messaging, Visual OS | `wugweb-brand-os` |
| Keywords, schema, on-page SEO, reporting | `wugweb-seo` |
| Where wording sits in the interface | `wugweb-kits` |
| Briefs: audience, purpose, form | `wugweb-strategy`, through `wugweb-work` |
| Sanity and Notion data changes, schema edits, sync scripts | `wugweb-engineer` |
| Client voices, quotes and on-screen terms | Stay as the client wrote them |
| Personality, beliefs, decision style, working preferences | Out of scope. Decline. |

If asked "what kind of person writes this", describe the style only and say the skill does not profile people.

## Fixed owner rules (confirmed, always on)

These come from the owner's standing rules, not from samples. They apply to all visible copy.

1. British English.
2. Sentence case for headings, labels and buttons.
3. No em or en dashes in visible copy. Write ranges out ("3 to 5").
4. Never invent a number, quote or fact. A claim needs a screen, a sourced number or a named fact.
5. No filler words. Sixteen are confirmed (`references/words.md`); raise candidates, never remove them.

## Rule labels

Every rule in `references/` carries one label:

- **confirmed**: the owner said it or approved it, with the date.
- **observed**: seen in his samples, with the sample IDs and a count. Needs at least three unedited samples in the mode, a feature that did not shift when the latest sample was added, and, for a word or phrase rule, more than one topic. Prefer rules on function words, punctuation and structure; never base a rule on sentence length alone, because it changes with topic.
- **candidate**: found in a document or helper skill, not yet ruled on. Never applied as a rule. May be shown to the owner as a question.
- **waiting on samples**: a slot that exists so the structure is complete, with nothing in it.

Never state an observed or candidate rule as a confirmed preference. Never average two samples that disagree; ask which one is the target. Meeting the observed bar only earns the right to ask; the owner's yes is what confirms. Research finds no word count that makes a voice reliable, so treat counts as minimums and stability as the test (`references/blind-test.md` has the sources).

## Modes

There is one voice. Modes are settings of it, never a second voice. The modes are listed in `references/modes.md`: case study page, card and tile, deck slide, LinkedIn post, carousel, Behance and Dribbble captions, interface wording, quick chat and reply, email, formal document, spoken answer, service page, one-liner, critique, strategic writing. Only service page has counted samples. Format rules for each form (sizes, counts, layout) live in `wugweb-work`.

Pronouns: "we" for studio copy, "I" in bylined or first-person writing, one per piece. The owner picks per piece; it is not a fixed rule.

## The voice check

Run this on any draft before it is posted or published. The check proposes; it never publishes or edits the piece itself.

1. **List the facts first.** Before any change, list every number, name, quote and scope word (all, every, only, never). `scripts/check.mjs` prints this list. Re-check the list after any rewrite. A voice rule never beats a fact.
2. **Mechanical rules.** Dashes, US spellings, heading case and confirmed banned words. `scripts/check.mjs` flags these.
3. **Trace.** Every number, quote and fact traces to a source the caller supplied. Anything untraced is flagged as "no source", not rewritten and not filled in.
4. **Mode.** The piece matches its mode in `references/modes.md`. While a mode is waiting on samples, report "mode not calibrated" and skip this step.
5. **Client words.** Client quotes and on-screen terms are unchanged.
6. **Voice rules.** Apply confirmed and observed rules from `references/voice.md`. While none is observed, report "voice not calibrated". Candidate rules may be listed as questions for the owner, never as flags.
7. **Failure checks.** Once a mode has samples, compare the draft with them: a phrase used far more often than in his samples (overuse), a trait pushed further than he takes it (caricature), and sentence lengths or openings more uniform than his (flattening). If an AI judge is used, run it with the two texts in both orders and drop any verdict that flips; one judge never passes a draft alone.
8. **Report.** Result: pass, needs revision, or fail. Each finding gives the quoted text, the rule it breaks with its label, and proposed wording shown as current → proposed. Say what the check could not observe.

### Results and confidence

- **pass**: no flags in steps 2, 3 and 5, and no rule broken in 6 or 7. A pass means "not detected", never "proven on voice": small checks catch clear misses but cannot prove a match. A fail is strong evidence and blocks.
- **needs revision**: flags with proposed wording, nothing untraced.
- **fail**: any untraced number, quote or fact, or any changed client word.

Confidence is high, medium or low, set per mode by `references/confidence-standard.md`. Always give the evidence with it: samples in use, pooled words, how many are unedited, whether the features held steady when the last sample was added, and the latest blind test result with its number of items.

- **low** when the mode has fewer than three unedited samples in use in `references/corpus.md`, or its features are still moving. That is every mode today. Short modes (chat, captions) may stay low; pool their samples rather than force rules.
- **medium** when the mode has at least three unedited samples, its features held steady, and the rules applied are observed.
- **high** only when, in addition, the rules applied are confirmed and a blind test (`references/blind-test.md`) did not detect the drafts at the stated number of items.

Run the mechanical part with:

```
node scripts/check.mjs <file.md> [--mode <mode>] [--sources] [--json]
cat draft.txt | node scripts/check.mjs - --mode linkedin-post
```

Findings are errors, warnings or information. It exits 1 on an error or a fail result, otherwise 0. Its text measures are information only.

## What a caller passes and gets back

Passes: the text or brief, the form and mode, the audience and purpose if known, and the sources for any facts. Gets back: the text in voice (or the check report), the rules applied with their labels, the confidence with its reason, and every claim it could not support. Full contract: `references/handoff.md`.

## Adding a sample

Calibration uses only writing or speech the owner supplies or names. Never search email, Drive, Notion or meeting transcripts for samples unless he names the item.

1. Add a row to `references/corpus.md` with every field, including word count, edit status (unedited, edited by others, AI-assisted), lineage, authorship evidence and where the original lives. Private text is not copied into the skill; a short excerpt only with his yes.
2. Keep only his own lines. In an email thread or transcript, other people's words are personal data: leave them out before reading, and note in the row what was removed.
3. Clean typos before reading the sample for voice. Typos are never copied as voice.
4. Leave out boilerplate, AI-written text and outliers. Text edited by others or drafted with AI may be kept but never supports a rule on its own. Note why in the row.
5. Read for vocabulary, phrasing, sentence length and cadence, formality, punctuation, openings and endings. Humour, idioms and spoken fillers only if they appear.
6. Write any pattern as an observed rule in `references/voice.md` or `references/modes.md`, citing sample IDs and the count. Below the observed bar it stays a note. Record the rule ID in the sample's "Used in" column.
7. Show the owner each new observed rule as a question. His yes makes it confirmed.
8. Hold back some samples per mode as unseen text (suggested one in five; the owner sets the share): never used for rules or examples, kept for the blind test.
9. Removing a sample: set its status to removed with the date, then rebuild and re-test every rule listed in its "Used in" column.

His chat messages in working sessions, fast and full of typos, are not samples. Nor is the working-style memory note, which says how he wants replies. The Notion page "Wugweb Profile (Master) - 2023" is an approved voice source (owner, 2026-11-17): a source to read, not yet a calibrated sample set.

## Order of work

1. Owner supplies or names samples. Everything below waits on this.
2. Candidate ledger: candidates from existing documents, each with source and date. Read-only.
3. Conflict table: current → proposed; the owner rules on each.
4. Fill `voice.md`, `modes.md` and `words.md` from his rulings and the corpus only.
5. Sample round: five short pieces in different modes; he marks each.
6. Evals and the blind test in `references/blind-test.md`.

## Files

| File | Holds |
| --- | --- |
| `references/voice.md` | Voice rules with labels; slots waiting on samples |
| `references/modes.md` | One section per mode; all waiting on samples |
| `references/words.md` | Confirmed and candidate word lists, spelling list, proper nouns |
| `references/corpus.md` | The calibration ledger: samples and owner rulings |
| `references/confidence-standard.md` | How confidence is set per mode |
| `references/persona.md` | Generated: persona candidates |
| `references/digital-twin-source.md` | A supplied plan document and its candidates |
| `stats/` | Generated: current numbers and growth |
| `references/handoff.md` | The contract with other skills |
| `references/blind-test.md` | How to run and score the blind test; evidence behind the thresholds |
| `references/tooling.md` | The only file that names tools, vendors and helper skills |
| `references/standing-rules.md` | Marked copy of the shared standing rules |
| `examples/` | Before and after pairs tied to corpus entries; empty until samples exist |
| `evals/evals.json` | Per-task tests; some runnable now, the rest waiting on samples |
| `scripts/check.mjs`, `scripts/regress.mjs` | Mechanical voice check; its regression run |
| `scripts/build.mjs` | Compiles the portable files |
| `scripts/test.mjs` | Tests the scripts and the skill's own files |
| `AGENTS.md`, `adapters/`, `agents/openai.yaml`, `export/wugweb-voice.md` | Portable copies for other agents (generated) |
| `README.md`, `metadata.json`, `CHANGELOG.md` | Install steps, version and history |

## Works outside Claude

The folder is a standard Agent Skill, so any agent that reads `SKILL.md` loads it as it is. This file carries the fixed rules, the labels and the voice check, so it stands alone. Scripts are plain Node with no packages; helpers are optional.

`scripts/build.mjs` compiles the portable files. Edit the sources, not the output. Every generated file leaves out the corpus ledger.

## Never

- Guess personality, beliefs or decision style.
- Copy typos.
- Invent a number, quote or fact, or fill a missing one.
- Rewrite client quotes or on-screen terms.
- Change format, length, SEO or positioning rules.
- Publish, post or write to Notion or Sanity.
- Use a sample the owner has not supplied or named.
- Turn a helper skill's advice into a rule without the owner's ruling.

---

<!-- references/voice.md -->

# Voice rules

Status: eighteen confirmed rules. No observed rule exists yet: five samples count in the service-page mode, and they have not yet been read for features.

Each rule has this shape:

| Field | Meaning |
| --- | --- |
| ID | V-01, V-02 and so on |
| Rule | One sentence, testable |
| Label | confirmed (date) / observed (sample IDs, count) / candidate (source) |
| Do | An on-voice line. From a sample only; never invented |
| Don't | An off-voice line, with the reason |
| Modes | All, or the modes it applies to |

## What the voice covers

Vocabulary and phrasing; active and passive voice; style; sentence structure, length and cadence; formality and punctuation; tone and mood (owner, R-011, 2026-12-07). Tone is set by the intent of the piece. The intent, the audience and the form come from the brief through `wugweb-work`; this skill decides how the voice sounds once they are given. A scope line is not a rule: each area below still fills from samples or a ruling.

## Confirmed

V-01 to V-06 come from the owner's standing rules. V-07 to V-18 are candidates he confirmed on 2026-12-07 (R-013 and R-014 in `corpus.md`). None is drawn from samples, so none has a "Do" line from his own writing yet. V-07 to V-18 need a reader: the script does not check them.

| ID | Rule | Label | Modes |
| --- | --- | --- | --- |
| V-01 | British English | confirmed (owner standing rule) | All |
| V-02 | Sentence case for headings, labels and buttons | confirmed (owner standing rule) | All |
| V-03 | No em or en dashes; ranges written out | confirmed (owner standing rule) | All |
| V-04 | Never invent a number, quote or fact | confirmed (owner standing rule) | All |
| V-05 | No filler words. Sixteen are confirmed (R-015); the list is in `words.md` | confirmed (owner standing rule; list 2026-12-07) | All |
| V-06 | One voice for Wugweb and the owner; modes are settings, not voices | confirmed (owner, 2026-11-16) | All |
| V-07 | Answer first: say what was built or decided before the background | confirmed (owner, 2026-12-07, R-014; from C-01) | All |
| V-08 | Short, whole sentences. No paragraph that says the same thing twice | confirmed (owner, 2026-12-07, R-014; from C-01 and C-26) | All |
| V-09 | Plain words: plain English, written for one reader | confirmed (owner, 2026-12-07, R-013 and R-014; from C-01, C-12 and P-02) | All |
| V-10 | Prefer active voice and name the doer when known and relevant. Passive is allowed where it fits | confirmed (owner, 2026-12-07, R-013; from C-01 and P-01) | All |
| V-11 | Credit honestly: say who did what | confirmed (owner, 2026-12-07, R-014; from C-01) | All |
| V-12 | No unexplained jargon. Technical and trade terms are fine when the audience and context warrant them and they add meaning | confirmed (owner, 2026-12-07, R-013 and R-014; from C-13, C-26 and P-03) | All |
| V-13 | Use words that describe systems, relationships and outcomes, not decorative or hype-driven language | confirmed (owner, 2026-12-07, R-014; from C-05 and C-06) | All |
| V-14 | Claim only what can be shown. No superlative without evidence. Extends V-04 | confirmed (owner, 2026-12-07, R-014; from C-09) | All |
| V-15 | Tone: a senior practitioner explaining what was built and why, to a peer | confirmed (owner, 2026-12-07, R-014; from C-02) | All |
| V-16 | No motivational or guru language, no AI evangelism, no cleverness for its own sake | confirmed (owner, 2026-12-07, R-014; from C-21) | All |
| V-17 | Lead with the problem, not the service | confirmed (owner, 2026-12-07, R-014; from C-24) | All |
| V-18 | Say something useful before selling. Specific capabilities and outcomes over adjectives. A headline states an idea, it does not only name a section | confirmed (owner, 2026-12-07, R-014; from C-25) | All |

## Observed

Waiting on samples. Slots to fill from the corpus:

| Area | Status |
| --- | --- |
| Vocabulary and phrasing | Waiting on samples |
| Sentence structure, length and cadence | Waiting on samples |
| Formality and punctuation | Waiting on samples |
| Active and passive voice: where each is used | Waiting on samples. The rule itself is V-10 |
| Tone by intent (explain, persuade, announce, document, say no) | Waiting on samples |
| Mood: the feeling a piece leaves, and how far it moves between pieces | Waiting on samples |
| Style: how a piece is framed, how the argument moves, how it ends | Waiting on samples |
| Openings and endings | Waiting on samples |
| How hard things are said (a mistake, bad news, a no) | Waiting on samples |
| Humour and idioms (only if present) | Waiting on samples |
| Spoken fillers (only from transcripts) | Waiting on samples |

## Candidates

Not applied. Each waits on the owner's ruling, and is shown to him as current → proposed in the conflict table (order of work, step 3).

| ID | Candidate | Source | Status |
| --- | --- | --- | --- |
| C-03 | Copy and messaging lines in `brand_guidelines/` | `brand_guidelines/03_MARKETING_SYSTEM/14_COPY_GUIDELINES.md`, `02_MESSAGING_FRAMEWORK.md` | Not yet read in full |
| C-04 | Sanity "Brand voice" draft | Sanity site settings | Not yet read in full; marks its own audience line as inferred |
| C-16 | Shape of a short piece: start with something familiar, show the uncomfortable reality, land the last line without explaining it. Proposed for one-liner and LinkedIn post | Two descriptions of the owner's style written by AI content agents, which he supplied on 2026-12-07. Written by models, and their example lines too, so candidates only and never samples | Waiting on the owner's ruling or samples |
| C-17 | Unexpected contrast as framing: two unlike things set side by side to make the point. Proposed for one-liner and LinkedIn post | Same | Waiting on the owner's ruling or samples |
| C-18 | Compression: one line carries a complete observation, with no paragraph after it to explain. Proposed for one-liner | Same | Waiting on the owner's ruling or samples |
| C-19 | Tone: dry sarcasm and controlled irreverence, strongest in one-liners, lighter in LinkedIn posts, after the evidence in critique, absent from service pages and case studies | Same | Waiting on the owner's ruling or samples |

## Settled candidates

Ruled on by the owner, or settled on his delegation where the outcome says so (R-018). Kept as the record of where each rule came from.

| ID | Candidate | Source | Outcome |
| --- | --- | --- | --- |
| C-01 | The rules in the "Writing style and tone" table (say what was built, answer first, short whole sentences, plain words, active with a named doer, credit honestly) | `docs/skills/wugweb-work/PLAN.md` section 5 | Confirmed 2026-12-07 as V-07 to V-11 |
| C-02 | "Tone in one line: a senior practitioner explaining what was built and why, to a peer" | `docs/skills/wugweb-work/PLAN.md` section 5 | Confirmed 2026-12-07 as V-15 |
| C-05 | "Not decorative or hype-driven": use words that describe systems and relationships, not decorative or hype-driven language | `brand_guidelines/01_FOUNDATION/VOCABULARY.md` (line 22); routed 2026-11-17 by `wugweb-brand-os`'s audit via the coordinator | Confirmed 2026-12-07 as V-13 |
| C-06 | "Outcomes over hype": prefer claims about outcomes, decisions, systems and experiences over hype | `brand_guidelines/03_MARKETING_SYSTEM/14_COPY_GUIDELINES.md` (line 5); same routing | Confirmed 2026-12-07 as V-13, merged with C-05 |
| C-07 | Five attributes of the voice: grounded, plainspoken, curious, minimalist, warm | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 2. Written by an AI model, so a candidate only and never a sample | No for now (R-018, delegated, 2026-12-07): unsupported by samples and inconsistent with C-08 and C-22; V-13 to V-16 already set the tone. Reopened on the owner's word or when a mode has three counted samples |
| C-08 | Register: clear and factual, slightly playful; professional and concise, never hyperbolic or generic | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 2. Written by an AI model, so a candidate only and never a sample | No for now (R-018, delegated, 2026-12-07): unsupported by samples and inconsistent with C-07 and C-22; V-13 to V-16 already set the tone. Reopened on the owner's word or when a mode has three counted samples |
| C-09 | "Grounded" as a testable rule: claim only what can be shown; cite a source for a number; no empty superlatives without evidence. Overlaps fixed rule 4, which is confirmed; the rest is candidate | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 2. Written by an AI model, so a candidate only and never a sample | Confirmed 2026-12-07 as V-14 |
| C-10 | One constant voice with tone that shifts by context, held as a tone map per form (email, blog, design notes). Compare the mode list in `modes.md` | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 3. Written by an AI model, so a candidate only and never a sample | Confirmed 2026-12-07 as already covered by V-06 and the mode list |
| C-11 | Constant qualities: evidence-based, systems-minded, collaborative | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 3. Written by an AI model, so a candidate only and never a sample | No for now (R-018, delegated, 2026-12-07): unsupported by samples; V-13 to V-16 already set the tone. Reopened on the owner's word or when a mode has three counted samples |
| C-12 | Address: plain English, written to one person as "you", answers broken into clear sections | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 3. Written by an AI model, so a candidate only and never a sample | Confirmed 2026-12-07 as V-09. The pronoun stays his pick per piece |
| C-13 | Avoid jargon that is not explained. Three words to avoid are in the candidate list of `words.md` | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 3. Written by an AI model, so a candidate only and never a sample | Confirmed 2026-12-07 as V-12 |
| C-14 | Method: each attribute gets on-brand and off-brand example sentences, and sample dialogues are worked through with the owner before the voice is fixed | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), pages 2 and 3. Written by an AI model, so a candidate only and never a sample | Accepted 2026-12-07 as a method, to use once the attributes are settled (C-07, C-08 and C-22 were set aside for now by R-018, so the method waits until attributes are reopened) |
| C-15 | Speak "in the user's voice" only on explicit request, with a default studio persona otherwise. **Conflicts with the owner's ruling of 2026-11-16 that there is one voice.** Not applied | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 7. Written by an AI model, so a candidate only and never a sample | Rejected 2026-12-07 (R-010) |
| C-20 | Profanity: occasional, and only where the mode allows it | Two descriptions of the owner's style written by AI content agents, which he supplied on 2026-12-07. Written by models, and their example lines too, so candidates only and never samples | No for now (owner, 2026-12-07, R-014): not applied in any mode until he names one |
| C-21 | No motivational or guru language, no AI evangelism, no cleverness for its own sake: the observation has to earn the last line | Two descriptions of the owner's style written by AI content agents, which he supplied on 2026-12-07. Written by models, and their example lines too, so candidates only and never samples Overlaps V-05 | Confirmed 2026-12-07 as V-16 |
| C-22 | Six attributes of the brand voice: intelligent, direct, assured, curious, considered, human. Compare C-07 and C-08, which name different ones | A proposed "Voice, tone and content direction" written by an AI assistant in another session, which the owner supplied on 2026-12-07. It says of itself that it is not checked against the published pages. Written by a model, and its example lines too, so candidates only and never samples | No for now (R-018, delegated, 2026-12-07): unsupported by samples and inconsistent with C-07 and C-08; V-13 to V-16 already set the tone. Reopened on the owner's word or when a mode has three counted samples |
| C-23 | Tone by page: homepage confident and provocative; Strategy analytical; Brand expressive; Experience empathetic and precise; Engineering technical and pragmatic; Growth commercial and experimental; Operations reliable and systematic; case studies editorial and factual; About human and transparent; Subscription clear and straightforward. Compare C-10 | Same | No for now (R-018, delegated, 2026-12-07): a tone map per page is a messaging matter and no samples per page exist. Reopened on the owner's word or when a mode has three counted samples |
| C-24 | Lead with the problem, not the service | A proposed "Voice, tone and content direction" written by an AI assistant in another session, which the owner supplied on 2026-12-07. It says of itself that it is not checked against the published pages. Written by a model, and its example lines too, so candidates only and never samples | Confirmed 2026-12-07 as V-17 |
| C-25 | Meaning before marketing: say something useful before selling. Specific capabilities and outcomes over adjectives. A headline states an idea, it does not only name a section | A proposed "Voice, tone and content direction" written by an AI assistant in another session, which the owner supplied on 2026-12-07. It says of itself that it is not checked against the published pages. Written by a model, and its example lines too, so candidates only and never samples | Confirmed 2026-12-07 as V-18 |
| C-26 | Short, deliberate sentences; no paragraph that says the same thing twice; trade terms where they add meaning. Overlaps C-01 and C-13 | A proposed "Voice, tone and content direction" written by an AI assistant in another session, which the owner supplied on 2026-12-07. It says of itself that it is not checked against the published pages. Written by a model, and its example lines too, so candidates only and never samples | Confirmed 2026-12-07, folded into V-08 and V-12 |
| C-27 | Evidence over claims, and no invented statistics, credentials or guarantees | A proposed "Voice, tone and content direction" written by an AI assistant in another session, which the owner supplied on 2026-12-07. It says of itself that it is not checked against the published pages. Written by a model, and its example lines too, so candidates only and never samples Already covered by V-04, which is confirmed; kept as a record of the overlap | Nothing to rule on: covered by V-04 |

## A note on helper skills

Helper skill advice is not listed here as rules. The plan's "Extracted and absorbed" table records what helpers offer; each item enters this table only when a sample or the owner backs it.

## A note on the 2026-12-07 direction document

Three of its own example lines use "isn't just about" and "it's about", the phrasing the owner cut from the service pages under R-008. They are not on-voice examples. Its points on page structure (each page its own narrative, no shared template, every section earns its place) belong to `wugweb-work`, and its points on imagery belong to `wugweb-brand-os`; neither is held here.

---

<!-- references/modes.md -->

# Modes

One voice; each mode is a setting of it. Format rules (sizes, counts, layout) for each form live in `wugweb-work`. This file says only how each mode sounds.

One mode has counted samples: service page, with five. Every other mode is waiting on samples. The "draft text" lines come from the draft "Tone by form" in `docs/skills/wugweb-work/PLAN.md` section 5 and are candidates, not rules.

Each mode section, once calibrated, holds:

- Samples in use (corpus IDs) and the count. Fewer than three means confidence is low.
- How it sounds: sentence length, formality, openings, endings, pronoun.
- Observed rules specific to this mode, with labels.
- One on-voice example from a real sample.

| Key | Mode | Samples in use | Draft text (candidate) | Status |
| --- | --- | --- | --- | --- |
| `case-study` | Case study page | 0 | Full sentences, evidence in every chapter | Waiting on samples |
| `card` | Card and tile | 0 | Client, one line of what was built, no adjectives | Waiting on samples |
| `deck` | Deck slide | 0 | One claim per slide, the screen does the talking | Waiting on samples |
| `linkedin-post` | LinkedIn post | 0 | Pronoun is the owner's pick per piece (we or I), one lesson from the project, same facts as the page | Waiting on samples |
| `carousel` | Carousel | 0 | None | Waiting on samples or a ruling |
| `captions` | Behance and Dribbble captions | 0 | Captions only, flow by flow | Waiting on samples |
| `interface` | Interface wording (buttons, labels, errors, hidden labels and headings) | 0 | None | Waiting on samples |
| `chat` | Quick chat and reply | 0 | None | Waiting on samples |
| `email` | Email | 0 | None | Waiting on samples |
| `formal` | Formal document | 0 | None | Waiting on samples |
| `spoken` | Spoken answer | 0 | None | Waiting on transcripts |
| `service-page` | Service page (hero, capability sections, approach, call to action) | 5 (S-001, S-002, S-003, S-004, S-006; S-005 is held back) | Clear, credible, restrained. No forced sarcasm or punchlines | Medium at most. Added by the owner's ruling R-013. The five originals have not yet been read for features, so no observed rule exists |
| `one-liner` | One-liner | 0 | Compression, contrast, the last line left unexplained | Waiting on samples. Added by R-013 |
| `critique` | Product and UX critique | 0 | Direct and analytical, evidence before the last line | Waiting on samples. Added by R-013 |
| `strategic` | Strategic and technical writing | 0 | Precise and clear, less performance | Waiting on samples. Added by R-013 |
| `translated` | Translated copy | 0 | None | Out of scope for now (owner, 2026-11-16); revisit when a translated piece is needed |

## Modes added on 2026-12-07

Service page, one-liner, product and UX critique, and strategic and technical writing were proposed by an outside assistant (P-04 in `corpus.md`) and accepted by the owner on 2026-12-07 (R-013). They are in the list above. Their "draft text" lines are still candidates: how each mode sounds is set by samples or by his ruling, not by the proposal.

The six old service pages (S-001 to S-006) moved from card and tile to service page under the same ruling.

## Pronouns

"We" for studio copy, "I" in bylined or first-person writing, one per piece. The voice rules are the same for both. The owner picks per piece; it is not a fixed rule (his ruling, 2026-11-17).

## Interface wording: points held for the owner

From the kits docs (`kits_design_system/docs/components.md`, `tokens/layout-shell.md`). Candidates until he rules:

- Existing shipped button labels: "Start a project", "View all articles", "Chat with us", "Get the deck". Real copy, so usable as on-voice examples once he confirms them as his voice.
- Hidden labels and hidden headings are written in the same voice as visible ones.
- Link text says where the link goes.

---

<!-- references/words.md -->

# Words

Lists that `scripts/check.mjs` reads are the fenced blocks below. Change a list here only; nothing else holds a copy.

Labels: confirmed (owner said or approved, with date), observed (from samples, with IDs and count), candidate (found in a document, not ruled on). Only confirmed and observed entries are flagged by the check. Candidates are reported as questions.

## Dashes (confirmed, owner standing rule)

No em dash and no en dash in visible copy. Write ranges out: "3 to 5", not `3-5`. The check also flags a spaced hyphen used as a dash (`a - b`).

## Spelling (confirmed: British English, owner standing rule)

The pairs below are mechanical spelling, not voice. Format: `us = british`. Add pairs as they turn up.

```spelling
color = colour
colors = colours
colored = coloured
favorite = favourite
behavior = behaviour
behaviors = behaviours
organization = organisation
organizations = organisations
organize = organise
organized = organised
centralize = centralise
centralized = centralised
optimize = optimise
optimized = optimised
optimization = optimisation
prioritize = prioritise
prioritized = prioritised
customize = customise
customized = customised
realize = realise
recognize = recognise
analyze = analyse
analyzed = analysed
utilize = use
center = centre
centers = centres
program = programme
programs = programmes
catalog = catalogue
dialog = dialogue
license = licence
defense = defence
traveling = travelling
modeling = modelling
labeled = labelled
canceled = cancelled
gray = grey
```

Note: `program` stays as it is for software code. The check flags it; the reader decides.

## Banned words (confirmed)

Sixteen words, confirmed by the owner on 2026-12-07 (R-015 in `corpus.md`). The check flags each as an error in the clarity group, with its word endings ("leveraged", "unlocking"). Entries move here from the candidate list only with his yes. A client quote or an on-screen term that holds one of these words is kept as the client wrote it.

```banned-confirmed
pivotal
robust
seamless
meticulous
holistic
cutting-edge
leverage
empower
unlock
world-class
state-of-the-art
game-changing
revolutionary
best-in-class
next-generation
synergy
```

## Banned words (candidate, waiting on the owner's ruling)

Two words stay here by the owner's ruling of 2026-12-07 (R-015): "innovative" and "sophisticated" have honest uses, so they are raised as questions and not banned. The other sixteen that were listed here are now confirmed, above. The notes below record where each word first came from.

Source: the draft "Writing style and tone" section of `docs/skills/wugweb-work/PLAN.md` (section 5), written from his decisions but not yet reviewed by him as his voice. Not flagged; reported as questions. In a rewrite or a proposed change, leave candidate and unruled words in place and ask the owner; never drop or replace a word as filler on your own judgment.

```banned-candidate
innovative
sophisticated
```

Also named as words to avoid, with "seamless", in the digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`): "state-of-the-art" and "game-changing". Added to the candidate list above on that source. They are candidates like the rest: reported as questions, never removed from a draft.

Also added to the candidate list above on 2026-12-07: "innovative", "revolutionary", "best-in-class", "next-generation" and "synergy", from the direction document recorded under C-22 in `voice.md`. That document lists them as words to avoid overusing, which is a softer ask than a ban; the owner decides which it is.

## Preferred terms

Waiting on samples. Candidates, from the same document and not applied: systems, complexity, clarity, context, intelligence, experience, architecture, direction, possibility, progress, evolution, outcomes, thinking, building, improving. A preferred word used in every paragraph is the caricature the check warns about.

## Proper nouns and terms kept as written

Used by the heading-case check so these are not flagged. Client terms are kept exactly as the client writes them.

```proper-nouns
Wugweb
British
English
Vedanshu
NTUC
iCube
LinkedIn
Behance
Dribbble
Notion
Sanity
Cloudflare
GPT
Cursor
Claude
Strategy
Brand
Experience
Engineering
Growth
Operations
```

The six service names are proper nouns when they name the service, for example "your Brand service" (owner, R-007, 2026-12-02). As ordinary words they stay lower case.

---

<!-- references/handoff.md -->

# Handoff contract

Matches the matrix row on the Wugweb Skill Management System registry and the wugweb-voice Notion page.

## Links

| Direction | Skill | What |
| --- | --- | --- |
| Gives to | `wugweb-work` | Voice rules, mode settings, text in voice, voice-check results with confidence |
| Gives to | `wugweb-brand-os` | The voice rules it points to |
| Takes from | `wugweb-brand-os` | Identity, positioning, audience |
| Reads, read only | `wugweb-strategy` | `references/topics-and-calendar.md` in `wugweb-strategy`, its signal log of reader words. Words found there are vocabulary candidates labelled by source: never rules, never the owner's voice (his ruling, relayed 2026-11-17) |
| Takes from | `wugweb-work` | Draft text with its form, mode, and the audience and purpose from the brief |

No other link with `wugweb-strategy`, and none with `wugweb-seo` or `wugweb-kits`. If either of the last two needs visible wording, it asks `wugweb-work`, which writes it and runs the voice check. The check happens in one place only.

No link with `wugweb-engineer`, the seventh skill, which owns changes to Sanity and Notion data, schema edits and the sync scripts. It writes no visible copy. A field label or help text a visitor never sees is not voice work; a field value a visitor sees comes from `wugweb-work`.

## Request

| Field | Required | Notes |
| --- | --- | --- |
| text or brief | Yes | The draft, or the brief to write from |
| form | Yes | As named by `wugweb-work` |
| mode | Yes | A key from `modes.md` |
| audience, purpose | If known | From the `wugweb-strategy` brief, passed through `wugweb-work` |
| sources | If the text has facts | For every number, quote and named fact |
| client terms | If any | Quotes and on-screen terms to keep unchanged |

## Response

| Field | Notes |
| --- | --- |
| summary | 40 to 60 words: the result, the main findings and the confidence, for a caller that shows one short line |
| result | pass, needs revision, or fail |
| text | The text in voice, or proposed wording as current → proposed |
| rules applied | Each with its ID and label |
| confidence | high, medium or low, with the reason |
| untraced | Every number, quote or fact with no source |
| not observed | What the check could not see |

## Boundaries

- The response is a proposal. `wugweb-work` decides what ships; the owner approves.
- This skill never changes format, length, evidence, SEO or positioning rules.
- Client quotes and on-screen terms are returned unchanged.
- Translated copy is out of scope for now. It waits until the English voice is calibrated.
- Working preferences (how the owner wants replies to him) stay in project instructions and memory, never in this skill.
- Helper skills return proposals only. Only a Wugweb skill writes anything, and only after the owner's approval.

## When a piece is published

`wugweb-work` records who reviewed it and took editorial responsibility; under the EU AI Act (Article 50(4)) reviewed text is exempt from the AI-disclosure duty. A lawyer should confirm how it applies.

---

<!-- references/blind-test.md -->

# Blind test

How to test whether drafts written with this skill can be told apart from the owner's real writing. Status: waiting on samples; it needs held-back samples in a mode before it can run.

The method comes from the research report "Voice calibration method" (2026-11-16, in this project). No source sets a pass mark or a confidence scale for a voice test, so every threshold below is a starting point for the owner to set.

## What the evidence says

| Finding | Why it shapes the test | Source |
| --- | --- | --- |
| Style signal appears at a few hundred words, but often settles only at 2,000 to 5,000, and some authors never settle | Counts are minimums; stability is the test | Eder 2010, 2017 |
| Function words and punctuation hold across topics; vocabulary and character patterns partly measure topic; sentence length can reverse between topics | Prefer structure rules; treat word rules as topic-bound until seen across topics | Stamatatos 2017; survey arXiv 2310.00436 |
| Training on one genre and testing on another gave 36%; training on five genres gave 75 to 82% | Calibrate per mode, and pool modes for cross-mode rules | Goldstein-Stewart et al. 2009 |
| Real unseen text by the same author matched its own style model only 69 to 82% of the time | Score drafts against a ceiling (his unseen text), not against 100% | arXiv 2509.14543 |
| Untrained human judges scored at chance; experts who knew the author picked the real text 51% of the time against 20% chance | People are weak judges; report results against chance | Clark et al. 2021; Schwitzgebel et al. |
| A poetry study used 5 real and 5 generated items, the first outputs with no selection, and left out famous pieces | The item design below | Porter and Machery 2024 |
| Starting a generated text with a real opening roughly doubled its "human" rating | Never copy his openings into drafts | arXiv 2509.14543 |
| Swapping the order of two texts flipped an AI judge's verdict 88% of the time | Run AI judges in both orders; drop flipped verdicts | ExPerT, arXiv 2501.14956 |
| Three kinds of judge barely agreed with each other | Never let one judge pass a draft | ICML 2026 |
| Writers did not feel more ownership of text closer to their style | Record the owner's sign-off as a separate result | Draxler et al. |

## Design

1. **Items.** For a mode, take five held-back real pieces. For each, write a short content brief (what it says, not how) and generate one draft from that brief with the skill. That gives five real and five generated items on the same content and of similar length.
2. **No picking.** Use the first draft generated for each brief. Leave out his best-known pieces.
3. **No openers copied.** Never start a draft with his real opening line.
4. **Blind and shuffled.** Remove labels, shuffle the order, and give each judge the same set.
5. **Judges.** The owner, and one or two colleagues who know his writing. Show each judge two labelled real examples first. Ask for a reason with every guess.
6. **Floor.** Add one piece on the same topic by another writer, if one is available, to check the judges can spot an outsider at all.

## Scoring

- Count correct guesses per judge. With 10 items, a judge needs 9 or 10 right to beat guessing at the usual 5% level (exact binomial, worked here, not from a source: 9 or more of 10 by guessing has about a 1.1% chance, 8 or more about 5.5%).
- Report the result as "detected" or "not detected at 10 items". Never as "indistinguishable" or "passed": with this few items, a judge who can really spot drafts most of the time will often still score below the line.
- Report agreement between judges when there are two or more. Krippendorff's alpha bands: 0.800 or more reliable, 0.667 to 0.800 tentative, below 0.667 discard.
- Record the owner's own sign-off separately from the judges' score.
- Keep every judge's reasons. A reason repeated by two judges ("too tidy", "he never opens like that") becomes a candidate rule for the owner to rule on.

## When a mode is tested

- After the first fill of that mode's rules (order of work, step 6).
- After any change to a rule that applies to the mode.
- After a sample cited by its rules is removed.

## Not decided (owner)

- The share of samples held back per mode (suggested one in five).
- How many items a test uses.
- What result moves a mode to high confidence.

---

<!-- references/standing-rules.md -->

# Standing rules (marked copy)

# Owner's standing rules

These apply to every skill in the Wugweb Skill System and to every session.
Each skill reads this file and repeats none of it. A skill's own rules live in
that skill. Where a helper skill or tool disagrees with a rule here, this file
wins. Dates show when the owner set or confirmed a rule, where known.

## Truth and evidence

- Nothing is invented: no numbers, quotes or facts.
- A claim needs a screen, a sourced number or a named fact. "Unvalidated" is a complete answer.
- Existing content is an input, not the benchmark. (2026-10-19)
- Every number in a report is computed, never estimated.

## Sources and approval

- Notion is the source for case studies and blog posts. (2026-10-13)
- One source, from the owner. Content is enriched only as a proposal. (2026-10-19)
- Changes are shown as current to proposed, with the reason.
- Nothing is written to the content source or the CMS without the owner's approval of that exact change, with a backup first.
- Nothing is deleted without asking: no data, files, records or pages.
- Nothing is posted or scheduled without the owner's yes for that post. (2026-11-16)
- Third-party helper skills return proposals or reports. Only a Wugweb skill writes, and only after approval. (2026-11-16)
- Nothing goes to development until the owner says so. (2026-11-16)

## Media

- Media lives in the owner's media store only: no uploads, no local copies.
- Files are never cropped or re-encoded.
- Media may be shown at any size if the original aspect ratio is kept. Clipping masks are allowed. (2026-11-16)
- Resizing and masks are done on the page, never by making new files. (confirmed 2026-11-16)
- A mask must not hide the part of a screen that proves the claim. (confirmed 2026-11-16)
- A file shown above its natural size is flagged, not banned. (confirmed 2026-11-16)
- No sound anywhere. Every video is muted. (2026-11-11)
- A new image file is made only when nothing existing fits, one file at a time, on the owner's yes for that file. (2026-11-11)

## Writing

- British English.
- Sentence case.
- No em or en dashes in anything a visitor reads. Ranges are written out.

## Working with the owner

- Replies are short and plain, result first.
- Do exactly what is asked. No side tasks.
- Full output: complete files, no placeholders, no "rest unchanged".
- Do not raise the domain cutover, asset clean-up or the cookie policy unless asked.

## Limits

- Never exceed any vendor's free tier. No feature that needs a paid plan unless the owner asks.
- No dependency on Framer: no Framer URLs, redirects or assets. (2026-10-13)
- One slug per page; no redirects for old URLs. (2026-10-13)

## The skill system

- One home per rule. Each rule lives in exactly one skill; the others point to it. (2026-11-16)
- One Notion page per skill: no sub-pages, nothing elsewhere. The repo keeps one copy as that skill's PLAN file. (2026-11-16)
- Every skill must be usable in GPT, Cursor and other tools, not only Claude. (2026-11-16)
- The layout values in the design system's layout shell document are binding. Skills read that document and point to `wugweb-kits`. (2026-11-16)

## API keys and secrets

- The standard lives in `docs/skills/SECRETS.md`. Every skill follows it.
- One name per use, UPPER_SNAKE_CASE, provider named: `OPENROUTER_API_KEY`, `NOTION_API_TOKEN`, `SANITY_SYNC_TOKEN`.
- No secret in the repo, in a URL, in a commit message, or in a file this session writes. Local `.env` is gitignored; the repo tracks `.env.example` with placeholders only.
- Paid providers are blocked by policy, whatever their balance: DeepSeek, OpenAI, Moonshot, MiniMax, xAI, Anthropic. A free-tier call through a router must pin to one verified free model.
- A key that reaches a chat, a file, a log or a commit is not echoed, written or sent further. What happens to that key after is the owner's call: no key rotation, never. (2026-11-19)

## Git, only when asked to commit

- Commit by path. Never add everything at once.
- The only trailer is `Co-Authored-By: Wugweb <admin@wugweb.com>`.
- Check for an index lock first; other sessions share the checkout.
- Every commit adds a line to the changelog.
- Push only on the owner's go.

## Working caution, not an owner rule

- When writing to Notion, never write a bare word-colon-word pattern or a bare
  file name ending in a dot and "md". Notion turns them into links and can
  corrupt the page. Put them in inline code or reword. (found 2026-11-16)
