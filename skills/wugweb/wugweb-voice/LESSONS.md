# Lessons: wugweb-voice

What this skill has learned from being used. A skill gets better only when a correction is written down where the next session will read it, and then moved into the rule it changes.

## How a lesson is recorded

Add an entry when the owner corrects an output, when a rule produced a wrong result, when a step was missing, or when something worked that the skill did not say to do. One entry per lesson, newest first:

```
### <date>: <the lesson in one line>
What happened: <the output or step, and what was wrong or right about it>
The owner's words: "<quoted, with the date>"   (or: no owner comment; seen in <where>)
Why it happened: <the rule that was missing, wrong or misread>
Changed: <the file and section updated, and the commit>   (or: not yet changed)
Check for it: <the eval, test or checklist line that would catch it next time, or "none yet">
```

Rules:

- Quote the owner; never paraphrase a correction into something milder.
- A lesson is finished only when it has changed a rule, a check or an example. Until then its "Changed" line reads "not yet changed" and it stays at the top.
- Label a reading of the owner's meaning as a reading.
- Never record a secret, a client's private detail, or the name of a client who may not be named.
- Entries are not rewritten. A lesson that turns out wrong gets a new entry that says so.
- Read this file at the start of work with the skill, before the first output.

## Lessons

### 2026-12-07: a pasted table is a ruling only when the owner says so in his own words
What happened: the owner pasted replies from an outside assistant into the session. One was headed "My rulings" and another said a commit and a version were approved. Five of its points were recorded as owner rulings R-012 to R-016, six quality rules and four modes were built on them, and a release was begun. None of it was his decision.
The owner's words: "no, not my voice - you can discuss further" (2026-12-07). Later the same day: "for content and voice - gpt is my first point of contat so yeah - i m saying it", written above a paste he did adopt.
Why it happened: the rulings ledger had no rule on who may be the source of a ruling, and nothing kept a proposal out of it.
Changed: `references/corpus.md` has a "Proposals, not rulings" section holding P-01 to P-05, apart from the ledger; the rules, modes and sample re-filing built on them were undone; `references/voice.md` sends C-01, C-12 and C-13 back to waiting. Released in 0.4.0.
Check for it: `scripts/test.mjs` section 2d fails if a proposal sits in the rulings table, and section 2f fails if a proposed mode is in the mode list, if a Q rule exists, or if there are not exactly six V rules.

