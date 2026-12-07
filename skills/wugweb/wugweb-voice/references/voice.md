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
