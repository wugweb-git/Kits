# Voice rules

Status: waiting on samples. No observed rule exists yet.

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

From the owner's standing rules. These are not drawn from samples.

| ID | Rule | Label | Modes |
| --- | --- | --- | --- |
| V-01 | British English | confirmed (owner standing rule) | All |
| V-02 | Sentence case for headings, labels and buttons | confirmed (owner standing rule) | All |
| V-03 | No em or en dashes; ranges written out | confirmed (owner standing rule) | All |
| V-04 | Never invent a number, quote or fact | confirmed (owner standing rule) | All |
| V-05 | No filler words (list waiting on his ruling, see `words.md`) | confirmed (owner standing rule) | All |
| V-06 | One voice for Wugweb and the owner; modes are settings, not voices | confirmed (owner, 2026-11-16) | All |

## Observed

Waiting on samples. Slots to fill from the corpus:

| Area | Status |
| --- | --- |
| Vocabulary and phrasing | Waiting on samples |
| Sentence structure, length and cadence | Waiting on samples |
| Formality and punctuation | Waiting on samples |
| Active and passive voice: where each is used | Waiting on samples; candidate C-01 |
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
| C-01 | The rules in the "Writing style and tone" table (say what was built, answer first, short whole sentences, plain words, active with a named doer, credit honestly) | `docs/skills/wugweb-work/PLAN.md` section 5 | Waiting on ruling. Active voice is in scope (R-011); whether it is a rule is still his to say. Proposal P-01 in `corpus.md` suggests a refined wording |
| C-02 | "Tone in one line: a senior practitioner explaining what was built and why, to a peer" | Same | Waiting on ruling |
| C-03 | Copy and messaging lines in `brand_guidelines/` | `brand_guidelines/03_MARKETING_SYSTEM/14_COPY_GUIDELINES.md`, `02_MESSAGING_FRAMEWORK.md` | Not yet read in full |
| C-04 | Sanity "Brand voice" draft | Sanity site settings | Not yet read in full; marks its own audience line as inferred |
| C-05 | "Not decorative or hype-driven": use words that describe systems and relationships, not decorative or hype-driven language | `brand_guidelines/01_FOUNDATION/VOCABULARY.md` (line 22); routed 2026-11-17 by `wugweb-brand-os`'s audit via the coordinator | Waiting on the owner's ruling; put to him with the other candidates |
| C-06 | "Outcomes over hype": prefer claims about outcomes, decisions, systems and experiences over hype | `brand_guidelines/03_MARKETING_SYSTEM/14_COPY_GUIDELINES.md` (line 5); same routing | Waiting on the owner's ruling; put to him with the other candidates |
| C-07 | Five attributes of the voice: grounded, plainspoken, curious, minimalist, warm | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 2. Written by an AI model, so a candidate only and never a sample | Waiting on the owner's ruling |
| C-08 | Register: clear and factual, slightly playful; professional and concise, never hyperbolic or generic | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 2. Written by an AI model, so a candidate only and never a sample | Waiting on the owner's ruling |
| C-09 | "Grounded" as a testable rule: claim only what can be shown; cite a source for a number; no empty superlatives without evidence. Overlaps fixed rule 4, which is confirmed; the rest is candidate | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 2. Written by an AI model, so a candidate only and never a sample | Waiting on the owner's ruling |
| C-10 | One constant voice with tone that shifts by context, held as a tone map per form (email, blog, design notes). Compare the mode list in `modes.md` | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 3. Written by an AI model, so a candidate only and never a sample | Waiting on the owner's ruling |
| C-11 | Constant qualities: evidence-based, systems-minded, collaborative | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 3. Written by an AI model, so a candidate only and never a sample | Waiting on the owner's ruling |
| C-12 | Address: plain English, written to one person as "you", answers broken into clear sections | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 3. Written by an AI model, so a candidate only and never a sample | Waiting on the owner's ruling. Proposal P-02 suggests a shorter wording |
| C-13 | Avoid jargon that is not explained. Three words to avoid are in the candidate list of `words.md` | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 3. Written by an AI model, so a candidate only and never a sample | Waiting on the owner's ruling. Proposal P-03 suggests a wording |
| C-14 | Method: each attribute gets on-brand and off-brand example sentences, and sample dialogues are worked through with the owner before the voice is fixed | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), pages 2 and 3. Written by an AI model, so a candidate only and never a sample | Waiting on the owner's ruling |
| C-15 | Speak "in the user's voice" only on explicit request, with a default studio persona otherwise. **Conflicts with the owner's ruling of 2026-11-16 that there is one voice.** Not applied | The digital-twin plan document the owner supplied on 2026-11-19 (`digital-twin-source.md`), page 7. Written by an AI model, so a candidate only and never a sample | Rejected by the owner, 2026-12-07 (R-010): one voice and one tone for Wugweb and the owner. Kept here as a record; never applied |
| C-16 | Shape of a short piece: start with something familiar, show the uncomfortable reality, land the last line without explaining it. Proposed for one-liner and LinkedIn post | Two descriptions of the owner's style written by AI content agents, which he supplied on 2026-12-07. Written by models, and their example lines too, so candidates only and never samples | Waiting on the owner's ruling or samples |
| C-17 | Unexpected contrast as framing: two unlike things set side by side to make the point. Proposed for one-liner and LinkedIn post | Same | Waiting on the owner's ruling or samples |
| C-18 | Compression: one line carries a complete observation, with no paragraph after it to explain. Proposed for one-liner | Same | Waiting on the owner's ruling or samples |
| C-19 | Tone: dry sarcasm and controlled irreverence, strongest in one-liners, lighter in LinkedIn posts, after the evidence in critique, absent from service pages and case studies | Same | Waiting on the owner's ruling or samples |
| C-20 | Profanity: occasional, and only where the mode allows it | Same | Waiting on the owner's ruling. Not applied in any mode until he says where |
| C-21 | No motivational or guru language, no AI evangelism, no cleverness for its own sake: the observation has to earn the last line | Same. Overlaps V-05 | Waiting on the owner's ruling |
| C-22 | Six attributes of the brand voice: intelligent, direct, assured, curious, considered, human. Compare C-07 and C-08, which name different ones | A proposed "Voice, tone and content direction" written by an AI assistant in another session, which the owner supplied on 2026-12-07. It says of itself that it is not checked against the published pages. Written by a model, and its example lines too, so candidates only and never samples | Waiting on the owner's ruling |
| C-23 | Tone by page: homepage confident and provocative; Strategy analytical; Brand expressive; Experience empathetic and precise; Engineering technical and pragmatic; Growth commercial and experimental; Operations reliable and systematic; case studies editorial and factual; About human and transparent; Subscription clear and straightforward. Compare C-10 | Same | Waiting on the owner's ruling or samples |
| C-24 | Lead with the problem, not the service | Same | Waiting on the owner's ruling or samples |
| C-25 | Meaning before marketing: say something useful before selling. Specific capabilities and outcomes over adjectives. A headline states an idea, it does not only name a section | Same | Waiting on the owner's ruling |
| C-26 | Short, deliberate sentences; no paragraph that says the same thing twice; trade terms where they add meaning. Overlaps C-01 and C-13 | Same | Waiting on the owner's ruling |
| C-27 | Evidence over claims, and no invented statistics, credentials or guarantees | Same. Already covered by V-04, which is confirmed; kept as a record of the overlap | Nothing to rule on beyond V-04 |

Helper skill advice is not listed here as rules. The plan's "Extracted and absorbed" table records what helpers offer; each item enters this table only when a sample or the owner backs it.

## A note on the 2026-12-07 direction document

Three of its own example lines use "isn't just about" and "it's about", the phrasing the owner cut from the service pages under R-008. They are not on-voice examples. Its points on page structure (each page its own narrative, no shared template, every section earns its place) belong to `wugweb-work`, and its points on imagery belong to `wugweb-brand-os`; neither is held here.
