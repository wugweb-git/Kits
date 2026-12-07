# The shared confidence standard

One standard for how sure anything is about the owner's voice, used by this skill and by the owner's persona system (owner, 2026-12-07: "yes" to aligning the two). Where either system reports a confidence about his writing, it reports it this way.

## Why one standard

The two systems measured confidence differently. This skill held every mode at low until it had three of his unedited samples. The persona system used one figure for the whole persona that rose with each rebuild, and reached 98% while each writing trait rested on five examples. A reader, or an agent, could not tell which number to trust. Under this standard the two agree, because both count the same thing.

## The unit is the kind of piece

Confidence is stated per mode, never as one figure for everything. The modes are the twelve in `modes.md`: case study page, card and tile, deck slide, LinkedIn post, carousel, captions, interface wording, quick chat and reply, email, formal document, spoken answer, translated copy.

A system that holds one overall figure may keep it for its own use, but must not show it as the confidence of his voice, and must not use it to decide how freely to write as him.

## What counts as an example

A piece of writing counts toward a mode only when all of these are true:

| Test | Meaning |
|---|---|
| His own | He wrote it. It was supplied or named by him, or it passed the persona system's check that it is human-written and his |
| Not AI-written | It is not text a model produced, and not a model's summary of him. A persona, a profile or a generated draft is never an example |
| Unedited by others | Nobody else rewrote it. An edited piece is recorded and does not count |
| Others' words removed | In an email thread or a transcript, only his lines are kept |
| Long enough | 40 words or more. Shorter text is a weak hint, not an example |
| In use | It has not been removed or held back for the blind test |

Each example is counted once, in one mode.

## The levels

| Level | When | What may be done at this level |
|---|---|---|
| Low | Fewer than three counted examples in the mode | Apply the confirmed rules only. Say the voice is not calibrated for this kind of piece. Never write "in his voice" beyond the confirmed rules |
| Medium | Three or more counted examples in the mode, and the features held steady when the last example was added | Apply confirmed and observed rules for that mode, and say which examples back each |
| High | Medium, and the mode has passed the blind test in `blind-test.md` | Write in the mode without a low-confidence warning. Still check the result |

A mode never rises a level because time passed, because a rebuild ran, or because another mode rose.

## A trait or a measure

A single trait (directness, verbosity and the like) or a measure (sentence length) is reported with the number of examples behind it and takes its level from that number, by the same thresholds: fewer than three is low, three or more is medium. It is never reported as more certain than the mode it was measured in.

## What each system reports

Wherever a confidence about his writing is shown or passed on, it carries: the mode, the level, the count of examples behind it, and the date. For example: "LinkedIn post: low, 1 example, 2026-12-07".

## Where the two systems meet

- The persona system sends, for each mode, the count of examples that pass the tests above. This skill reads those counts and sets the level.
- This skill never raises a level on the persona system's overall figure.
- When the two disagree on a count, the lower count stands and the difference is reported.
