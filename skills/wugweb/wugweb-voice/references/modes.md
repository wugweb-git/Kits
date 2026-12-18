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
