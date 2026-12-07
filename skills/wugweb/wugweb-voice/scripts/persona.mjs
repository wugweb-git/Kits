#!/usr/bin/env node
// Persona import and stats for wugweb-voice. Plain Node, no packages, no network.
//
//   node scripts/persona.mjs import <snapshot.json>   take in a persona snapshot, then write the stats
//   node scripts/persona.mjs stats                    recompute the stats from the skill's files only
//   node scripts/persona.mjs render                   rewrite references/persona.md from the last recorded ingestion
//
// The owner keeps a persona system outside this repository. It takes in his writing,
// re-derives his persona on a schedule and shows it to him. This script is the bridge:
// it reads one snapshot of that persona and turns the parts about how he writes into
// this skill's own terms.
//
// What a snapshot is: one JSON file with `capturedAt`, `source`, `style`
// (`writingStyle`, `communicationStyle`), `traits` (name, value, confidence,
// evidenceCount) and `timeline` (createdAt, reason).
// It is read from a path outside the repository and is never copied into it.
//
// What is taken: how he writes (voice words, sentence and punctuation measures,
// directness, formality, verbosity, abstraction, urgency) and how often he accepts
// what the persona produces. What is never taken: how he decides, what he values, any
// summary of him as a person, any of his raw text, and the persona system's one overall
// confidence figure or its changes (owner, 2026-12-07, ruling R-016). A snapshot that
// still carries that figure is read without it. This skill holds style only.
//
// Everything taken enters as a CANDIDATE. A persona is a model's summary of his
// writing, not his writing, so nothing here becomes a rule until he confirms it or
// three of his own unedited samples in one mode show it.
//
// Writes: references/persona.md (generated), stats/ingestions.jsonl (one line appended
// per import), stats/current.json and stats/README.md (regenerated).

import { existsSync, readFileSync, writeFileSync, mkdirSync, appendFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const read = (p) => readFileSync(join(ROOT, p), 'utf8');
const has = (p) => existsSync(join(ROOT, p));
const pct = (n) => (n == null ? '' : `${Math.round(n * 100)}%`);
const round = (n, d = 2) => (n == null ? null : Math.round(n * 10 ** d) / 10 ** d);

// Traits about writing are taken; traits about deciding are left in the persona system.
const VOICE_TRAITS = { directness: 'Directness', verbosity: 'Verbosity', abstraction_preference: 'Abstraction', urgency_bias: 'Urgency' };
const OUTPUT_TRAIT = 'alignment_feedback';

/** Rows of the first markdown table after a heading, as arrays of cells. */
function tableAfter(md, heading) {
  const i = heading ? md.indexOf(heading) : 0;
  if (i < 0) return [];
  const lines = md.slice(i).split('\n');
  const rows = [];
  let seen = false;
  for (const l of lines) {
    if (/^\|/.test(l)) { seen = true; if (!/^\|\s*-{3}/.test(l)) rows.push(l.split('|').slice(1, -1).map((c) => c.trim())); }
    else if (seen) break;
  }
  return rows;
}

function skillStats() {
  // Samples: the ledger is the only count that matters for confidence.
  const corpus = read('references/corpus.md');
  const rows = tableAfter(corpus, '## Samples');
  const head = rows[0] || [];
  const col = (name) => head.findIndex((h) => h.toLowerCase() === name.toLowerCase());
  const samples = rows.slice(1).filter((r) => /^S-\d+/.test(r[0]));
  const byMode = {};
  let words = 0;
  for (const r of samples) {
    const mode = r[col('Mode')] || 'unknown';
    const m = byMode[mode] || (byMode[mode] = { total: 0, counted: 0 });
    m.total++;
    const derived = col('Derived from') >= 0 ? (r[col('Derived from')] || '').toLowerCase() : 'none';
    const counted = r[col('Status')] === 'in use' && r[col('Edit status')] === 'unedited' && r[col('Held back')] !== 'yes' && derived === 'none';
    if (counted) m.counted++;
    words += parseInt((r[col('Words')] || '').replace(/[^0-9]/g, ''), 10) || 0;
  }
  const rulings = tableAfter(corpus, '## Owner edits and rulings').slice(1).filter((r) => /^R-\d+/.test(r[0])).length;

  // Modes and their confidence, by the same rule the voice check uses: three unedited samples in use.
  const modes = tableAfter(read('references/modes.md'), '| Key |').slice(1).map((r) => {
    const key = r[0].replace(/`/g, '');
    const counted = (byMode[key] || {}).counted || 0;
    return { key, name: r[1], samples: (byMode[key] || {}).total || 0, counted, confidence: counted >= 3 ? 'medium at most' : 'low' };
  });

  // Rules by level.
  const voice = read('references/voice.md');
  const count = (heading) => tableAfter(voice, heading).slice(1).filter((r) => /^[A-Z]+-?\d+/.test(r[0])).length;
  const words_md = read('references/words.md');
  const block = (name) => { const m = words_md.match(new RegExp('```' + name + '\\n([\\s\\S]*?)```')); return m ? m[1].split('\n').map((x) => x.trim()).filter(Boolean).length : 0; };

  // Output quality: the last graded eval run, and lessons.
  let evals = null;
  const results = has('evals') ? ['evals/results-2026-11-19.json'].filter(has) : [];
  if (results.length) { const j = JSON.parse(read(results[0])); evals = { date: j.date, version: j.version, ...j.totals, notRun: (j.not_run || []).length }; }
  const lessons = has('LESSONS.md') ? read('LESSONS.md') : '';
  const lessonEntries = (lessons.split('## Lessons')[1] || '').split('\n').filter((l) => /^### \d{4}-\d{2}-\d{2}/.test(l)).length;
  const openLessons = (lessons.match(/^Changed: not yet changed/gm) || []).length;

  const version = (read('SKILL.md').match(/version:\s*"?([\d.]+)"?/) || [])[1];
  return {
    version,
    samples: { total: samples.length, words, byMode },
    rulings,
    rules: { confirmed: count('## Confirmed'), observed: count('## Observed'), candidates: count('## Candidates') },
    words: { bannedConfirmed: block('banned-confirmed'), bannedCandidate: block('banned-candidate') },
    modes,
    modesCalibrated: modes.filter((m) => m.confidence !== 'low').length,
    evals,
    lessons: { entries: lessonEntries, open: openLessons },
  };
}

function personaPart(snap) {
  const ws = snap.style?.writingStyle || {};
  const cs = snap.style?.communicationStyle || {};
  const traits = {};
  for (const t of snap.traits || []) if (VOICE_TRAITS[t.traitName]) traits[t.traitName] = { value: round(t.traitValue), confidence: round(t.confidence), evidence: t.evidenceCount };
  const fb = (snap.traits || []).find((t) => t.traitName === OUTPUT_TRAIT);
  return {
    capturedAt: snap.capturedAt,
    voiceWords: String(cs.synthesis?.voice || '').split(',').map((w) => w.trim()).filter(Boolean),
    writing: { sentences: ws.sentenceCount ?? null, paragraphs: ws.paragraphCount ?? null, avgSentenceWords: round(ws.avgSentenceLength, 1), punctuationDensity: round(ws.punctuationDensity, 3), usesBullets: ws.usesBullets ?? null },
    communication: { directness: round(cs.directness), formality: round(cs.formality), passiveLikelihood: round(cs.passiveLikelihood), urgency: round(cs.urgency) },
    traits,
    accepted: fb ? { rate: round(fb.traitValue), confidence: round(fb.confidence), responses: fb.evidenceCount } : null,
    rebuilds: (snap.timeline || []).filter((e) => e.reason === 'persona_rebuild').map((e) => ({ date: String(e.createdAt).slice(0, 10) })),
  };
}

function writePersonaMd(p, source) {
  const t = Object.entries(p.traits).map(([k, v]) => `| ${VOICE_TRAITS[k]} | ${pct(v.value)} | ${pct(v.confidence)} | ${v.evidence} |`);
  const md = `# Persona snapshot (generated)

> Generated by \`scripts/persona.mjs\` from the owner's persona system. Do not edit by hand: run the import again. Captured ${p.capturedAt}. Source: ${source}.

**Everything on this page is a candidate.** A persona is a model's summary of how the owner writes, built from his text by another system. It is not his writing, so nothing here is a rule, nothing here raises the confidence of any mode, and none of it may be quoted as how he writes. It becomes a rule only when he confirms it, or when three of his own unedited samples in one mode show it (\`SKILL.md\`, Rule labels).

Only the parts about writing are taken. How he decides, what he values and any description of him as a person stay in the persona system; this skill holds style only.

## Voice words (candidates)

${p.voiceWords.length ? p.voiceWords.map((w) => `- ${w}`).join('\n') : 'None in this snapshot.'}

## Measures of his writing

| Measure | Value |
|---|---|
| Sentences analysed | ${p.writing.sentences ?? 'not given'} |
| Paragraphs analysed | ${p.writing.paragraphs ?? 'not given'} |
| Average sentence length | ${p.writing.avgSentenceWords ?? 'not given'} words |
| Uses bullets | ${p.writing.usesBullets == null ? 'not given' : p.writing.usesBullets ? 'yes' : 'no'} |
| Punctuation density | ${p.writing.punctuationDensity ?? 'not given'} |
| Directness | ${pct(p.communication.directness)} |
| Formality | ${pct(p.communication.formality)} |
| Passive voice likelihood | ${pct(p.communication.passiveLikelihood)} |
| Urgency | ${pct(p.communication.urgency)} |

## Traits about writing

| Trait | Value | How sure the persona system is | Examples behind it |
|---|---|---|---|
${t.join('\n') || '| None | | | |'}

## How to use this page

- In a voice check, a draft that runs against a candidate here is reported as a question ("the persona reads him as concise; this paragraph runs 40 words a sentence"), never as a fail.
- When writing, the fixed owner rules come first. A candidate here may break a tie between two phrasings and is named when it does.
- The traits rest on ${Math.min(...Object.values(p.traits).map((v) => v.evidence), Infinity) === Infinity ? 'no' : Math.min(...Object.values(p.traits).map((v) => v.evidence))} to ${Math.max(0, ...Object.values(p.traits).map((v) => v.evidence))} examples each. Weigh a trait by its own example count. The persona system's one overall figure is not taken into this skill.
- Where a candidate here disagrees with a confirmed rule or with his samples, the rule and the samples win and the difference is reported.
`;
  writeFileSync(join(ROOT, 'references', 'persona.md'), md);
}

/** A persona part without the overall figure or its changes. Rows recorded before 2026-12-07 still hold them; they are dropped as the row is read. */
function withoutOverall(persona) {
  if (!persona) return persona;
  const { confidence, ...rest } = persona;
  return { ...rest, rebuilds: (persona.rebuilds || []).map((r) => ({ date: r.date })) };
}

function readLog() {
  const p = join(ROOT, 'stats', 'ingestions.jsonl');
  if (!existsSync(p)) return [];
  return readFileSync(p, 'utf8').split('\n').filter(Boolean).map((l) => {
    const e = JSON.parse(l);
    const change = e.change ? (({ personaConfidence, ...c }) => c)(e.change) : e.change;
    return { ...e, persona: withoutOverall(e.persona), change };
  });
}

function delta(a, b) { return a == null || b == null ? null : round(b - a, 3); }

function writeStats(persona) {
  mkdirSync(join(ROOT, 'stats'), { recursive: true });
  const s = skillStats();
  const log = readLog();
  const last = log[log.length - 1];
  const p = withoutOverall(persona || (last && last.persona) || null);
  const current = { generated: new Date().toISOString().slice(0, 10), skill: s, persona: p, ingestions: log.length };
  writeFileSync(join(ROOT, 'stats', 'current.json'), JSON.stringify(current, null, 2) + '\n');

  const sign = (n, unit = '') => (n == null ? '' : n === 0 ? 'no change' : `${n > 0 ? '+' : ''}${n}${unit}`);
  const md = [`# wugweb-voice: growth and current stats`, '', `Generated ${current.generated} by \`scripts/persona.mjs\`. Do not edit by hand. Skill version ${s.version}.`, '',
    '## Where the skill stands', '',
    '| What | Now | What it means |', '|---|---|---|',
    `| Samples of the owner's own writing | ${s.samples.total} (${s.samples.words} words) | Only these can set a rule |`,
    `| Owner rulings | ${s.rulings} | Each is a decision he made, recorded with its date |`,
    `| Confirmed rules | ${s.rules.confirmed} | Always applied |`,
    `| Observed rules | ${s.rules.observed} | Seen in three or more unedited samples of one mode |`,
    `| Candidates waiting on him | ${s.rules.candidates} | Never applied until he says yes |`,
    `| Banned words: confirmed / candidate | ${s.words.bannedConfirmed} / ${s.words.bannedCandidate} | Candidates are raised as questions, never removed |`,
    `| Modes calibrated | ${s.modesCalibrated} of ${s.modes.length} | A mode needs three unedited samples in use |`,
    `| Lessons recorded / still open | ${s.lessons.entries} / ${s.lessons.open} | A correction that changed a rule |`, '',
    '## Confidence by mode', '',
    '| Mode | Samples | Unedited and in use | Confidence |', '|---|---|---|---|',
    ...s.modes.map((m) => `| ${m.name} | ${m.samples} | ${m.counted} | ${m.confidence} |`), '',
    '## Output', '',
    'How good what the skill produces is, from the two places that measure it.', '',
    '| Measure | Value | Source |', '|---|---|---|',
    s.evals ? `| Test expectations met | ${s.evals.passed} of ${s.evals.expectations} (${s.evals.failed} failed, ${s.evals.not_gradable} could not be graded) | Eval run of ${s.evals.date} on version ${s.evals.version} |` : '| Test expectations met | not run | |',
    s.evals ? `| Test cases passed in full | ${s.evals.cases_passed_in_full} of ${s.evals.cases}, with ${s.evals.notRun} not run | The cases not run wait on samples |` : '',
    p && p.accepted ? `| Persona output the owner accepted | ${pct(p.accepted.rate)} of ${p.accepted.responses} responses | His accept, reject and ignore marks in the persona system, as of ${p.capturedAt} |` : '| Persona output the owner accepted | no snapshot yet | |',
    '| Voice checks run on real pieces | not recorded | The skill does not log its checks yet |', '',
    '## Growth per ingestion', '',
    'One row each time a persona snapshot is taken in. "Before" is the state at the previous ingestion.', '',
    '| # | Date | Sentences analysed | Accepted | Samples here | Candidates | Observed rules | Modes calibrated |', '|---|---|---|---|---|---|---|---|',
    ...(log.length ? log.map((e, i) => {
      const d = e.change || {};
      const cell = (now, ch, unit = '') => `${now ?? ''}${ch == null ? '' : ` (${sign(ch, unit)})`}`;
      return `| ${i + 1} | ${e.date} | ${cell(e.persona.writing.sentences, d.sentences)} | ${e.persona.accepted ? cell(`${pct(e.persona.accepted.rate)} of ${e.persona.accepted.responses}`, d.responses, ' responses') : ''} | ${cell(e.skill.samples, d.samples)} | ${cell(e.skill.candidates, d.candidates)} | ${cell(e.skill.observed, d.observed)} | ${cell(e.skill.modesCalibrated, d.modesCalibrated)} |`;
    }) : ['| | none yet | | | | | | |']), '',
    '## Persona rebuilds, from the persona system', '',
    'Each date the persona system re-derived the persona from his text. This is its record, not this skill\'s.', '',
    '| # | Date |', '|---|---|',
    ...(p && p.rebuilds && p.rebuilds.length ? p.rebuilds.map((r, i) => `| ${i + 1} | ${r.date} |`) : ['| | none recorded |']), '',
    '## How to read this', '',
    '- The skill grows only three ways: a sample of his own writing, a ruling from him, or a correction that changes a rule. A persona snapshot adds candidates and context; it never adds a rule.',
    '- A trait with few examples behind it is a reason for care, not for trust. Read each trait by its own example count.',
    '- "Modes calibrated" is the number to watch. Until it moves, every voice check reports low confidence, which is correct.', ''].filter((l) => l !== '').join('\n').replace(/\n(## )/g, '\n\n$1').replace(/\n(\| [^|]+ \|[^\n]*\n\|---)/g, '\n\n$1');
  writeFileSync(join(ROOT, 'stats', 'README.md'), md + '\n');
  return { s, p, log };
}

const [cmd, file] = process.argv.slice(2);
if (cmd === 'import') {
  if (!file || !existsSync(file)) { console.error('Usage: node scripts/persona.mjs import <snapshot.json>   (a path outside the repository)'); process.exit(2); }
  if (resolve(file).startsWith(resolve(ROOT, '..', '..', '..') + '/')) {
    console.error('The snapshot must sit outside this repository: it holds more than this skill takes, and the repository is public. Nothing was imported.'); process.exit(2);
  }
  let snap; try { snap = JSON.parse(readFileSync(file, 'utf8')); } catch (e) { console.error(`The snapshot could not be read as JSON (${e.message}). Nothing was imported.`); process.exit(2); }
  if (!snap.capturedAt || !snap.style) { console.error('The snapshot has no capturedAt or style. Nothing was imported.'); process.exit(2); }
  const p = personaPart(snap);
  const log = readLog();
  const prev = log[log.length - 1];
  if (prev && JSON.stringify(prev.persona) === JSON.stringify(p)) { writeStats(p); console.log('No change since the last ingestion: nothing appended. Stats rewritten.'); process.exit(0); }
  writePersonaMd(p, snap.source || 'the owner\'s persona system');
  const s = skillStats();
  const skill = { samples: s.samples.total, words: s.samples.words, rulings: s.rulings, confirmed: s.rules.confirmed, observed: s.rules.observed, candidates: s.rules.candidates, modesCalibrated: s.modesCalibrated };
  const change = prev ? {
    sentences: delta(prev.persona.writing.sentences, p.writing.sentences),
    responses: delta(prev.persona.accepted?.responses, p.accepted?.responses), samples: delta(prev.skill.samples, skill.samples), candidates: delta(prev.skill.candidates, skill.candidates),
    observed: delta(prev.skill.observed, skill.observed), modesCalibrated: delta(prev.skill.modesCalibrated, skill.modesCalibrated),
    voiceWordsAdded: p.voiceWords.filter((w) => !prev.persona.voiceWords.includes(w)), voiceWordsDropped: prev.persona.voiceWords.filter((w) => !p.voiceWords.includes(w)),
    traits: Object.fromEntries(Object.keys(p.traits).map((k) => [k, delta(prev.persona.traits[k]?.value, p.traits[k].value)])),
  } : null;
  mkdirSync(join(ROOT, 'stats'), { recursive: true });
  appendFileSync(join(ROOT, 'stats', 'ingestions.jsonl'), JSON.stringify({ date: p.capturedAt, persona: p, skill, change }) + '\n');
  writeStats(p);
  console.log(`Ingestion ${log.length + 1} recorded for ${p.capturedAt}.`);
  console.log(`Taken as candidates: ${p.voiceWords.length} voice words, ${Object.keys(p.traits).length} writing traits, ${Object.values(p.writing).filter((v) => v != null).length} writing measures.`);
  console.log(`Left in the persona system: decision style, the summary of him as a person, ${(snap.traits || []).filter((t) => !VOICE_TRAITS[t.traitName] && t.traitName !== OUTPUT_TRAIT).length} traits about deciding.`);
  if (change) console.log(`Since the last ingestion: sentences analysed ${change.sentences >= 0 ? '+' : ''}${change.sentences ?? 0}, samples here ${change.samples >= 0 ? '+' : ''}${change.samples}.`);
  console.log('Wrote references/persona.md, stats/ingestions.jsonl, stats/current.json, stats/README.md. No rule was added.');
} else if (cmd === 'stats') {
  const { s } = writeStats();
  console.log(`Stats rewritten: ${s.samples.total} samples, ${s.rules.confirmed} confirmed, ${s.rules.observed} observed, ${s.rules.candidates} candidates, ${s.modesCalibrated} of ${s.modes.length} modes calibrated.`);
} else if (cmd === 'render') {
  // Rewrites the generated persona page from the last recorded ingestion. Reads no snapshot.
  const log = readLog();
  const last = log[log.length - 1];
  if (!last) { console.error('No ingestion is recorded, so there is nothing to render.'); process.exit(2); }
  const old = has('references/persona.md') ? read('references/persona.md') : '';
  const source = (old.match(/Source: (.+?)\.\n/) || [])[1] || 'the owner\'s persona system';
  writePersonaMd(last.persona, source);
  writeStats();
  console.log(`Rendered references/persona.md from the ingestion of ${last.date}. Stats rewritten. No rule was added.`);
} else {
  console.error('Usage: node scripts/persona.mjs import <snapshot.json> | stats | render'); process.exit(2);
}
