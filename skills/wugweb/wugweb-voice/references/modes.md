# Modes

One voice; each mode is a setting of it. Format rules (sizes, counts, layout) for each form live in `wugweb-work`. This file says only how each mode sounds.

Every mode below is waiting on samples. The "draft text" lines come from the draft "Tone by form" in `docs/skills/wugweb-work/PLAN.md` section 5 and are candidates, not rules.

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
| `translated` | Translated copy | 0 | None | Out of scope for now (owner, 2026-11-16); revisit when a translated piece is needed |

## Proposed modes

Proposed by an outside assistant on 2026-12-07 (P-04 in `corpus.md`). Not approved by the owner, so they are not modes yet: nothing is filed under them and the check does not know them. The "how it might sound" lines describe the owner as two AI agents read him, so they are candidates twice over (C-16 to C-21 in `voice.md`).

| Proposed mode | How it might sound (candidate) |
| --- | --- |
| Service page (hero, capability sections, approach, call to action) | Clear, credible, restrained. No forced sarcasm or punchlines |
| One-liner | Compression, contrast, the last line left unexplained |
| Product and UX critique | Direct and analytical, evidence before the last line |
| Strategic and technical writing | Precise and clear, less performance |

Six samples (S-001 to S-006) are service-page copy filed under card and tile. If the service-page mode is approved they move to it.

## Pronouns

"We" for studio copy, "I" in bylined or first-person writing, one per piece. The voice rules are the same for both. The owner picks per piece; it is not a fixed rule (his ruling, 2026-11-17).

## Interface wording: points held for the owner

From the kits docs (`kits_design_system/docs/components.md`, `tokens/layout-shell.md`). Candidates until he rules:

- Existing shipped button labels: "Start a project", "View all articles", "Chat with us", "Get the deck". Real copy, so usable as on-voice examples once he confirms them as his voice.
- Hidden labels and hidden headings are written in the same voice as visible ones.
- Link text says where the link goes.
