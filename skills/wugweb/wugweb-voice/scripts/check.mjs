#!/usr/bin/env node
// wugweb-voice: check.mjs
// Read-only. The mechanical part of the voice check (SKILL.md, steps 1, 2 and the
// confidence rule). Lists facts to trace, flags dashes, US spellings, heading case and
// confirmed banned words, reports candidate words as questions, and gives confidence
// from the corpus ledger. Each finding carries a severity (error, warning, information)
// and a group (correctness, clarity, facts). Text measures are printed as information
// only: no measure is ever a flag or a rule. Plain Node, no packages. Writes to stdout only.
//
// Usage:
//   node scripts/check.mjs <file.md | -> [--mode <key>] [--sources] [--json]
// Exit code: 1 on any error-level finding or a fail result, 0 otherwise (warnings alone
// exit 0 and ask for a reader), 2 on bad input.

import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const ref = (f) => readFileSync(join(ROOT, 'references', f), 'utf8');

// ------------------------------------------------------------ lists from words.md
export function fencedBlock(md, info) {
  const m = md.match(new RegExp('```' + info + '\\n([\\s\\S]*?)```'));
  if (!m) return [];
  return m[1].split('\n').map((l) => l.trim()).filter(Boolean);
}

export function loadLists() {
  const words = ref('words.md');
  const spelling = {};
  for (const line of fencedBlock(words, 'spelling')) {
    const [us, gb] = line.split('=').map((s) => s.trim().toLowerCase());
    if (us && gb) spelling[us] = gb;
  }
  return {
    spelling,
    bannedConfirmed: fencedBlock(words, 'banned-confirmed').map((w) => w.toLowerCase()),
    bannedCandidate: fencedBlock(words, 'banned-candidate').map((w) => w.toLowerCase()),
    properNouns: new Set(fencedBlock(words, 'proper-nouns')),
  };
}

// ------------------------------------------------------------ corpus and confidence
// A sample counts when it is in use, unedited, not held back and not derived from another
// piece. Columns are found by heading. An older ledger with no "Derived from" column is
// read as before. Pass a corpus text to test the rule without touching the real ledger.
export function samplesInUse(corpusText) {
  const corpus = corpusText ?? ref('corpus.md');
  const section = corpus.split(/^## Samples\s*$/m)[1]?.split(/^## /m)[0] ?? '';
  const rows = section.split('\n').filter((l) => l.startsWith('|') && !/^\|\s*-/.test(l))
    .map((l) => l.split('|').slice(1, -1).map((c) => c.trim()));
  const head = (rows.find((r) => r[0] === 'ID') || []).map((h) => h.toLowerCase());
  const col = (name, fallback) => { const i = head.indexOf(name); return i >= 0 ? i : fallback; };
  const iMode = col('mode', 3), iStatus = col('status', 7), iEdit = col('edit status', 10);
  const iHeld = col('held back', 12), iDerived = col('derived from', -1);
  const counts = {};
  for (const cells of rows) {
    if (cells[0] === 'ID' || cells.length < 8) continue;
    const status = (cells[iStatus] || '').toLowerCase();
    const edit = (cells[iEdit] || '').toLowerCase();
    const held = (cells[iHeld] || '').toLowerCase();
    const original = iDerived < 0 || (cells[iDerived] || '').toLowerCase() === 'none';
    if (status === 'in use' && edit === 'unedited' && held !== 'yes' && original) counts[cells[iMode]] = (counts[cells[iMode]] || 0) + 1;
  }
  return counts;
}
export function confidence(mode) {
  const n = samplesInUse()[mode] || 0;
  if (!mode) return { level: 'low', reason: 'no mode given, so no samples can be counted' };
  if (n < 3) return { level: 'low', reason: `${n} unedited, original sample(s) in use for mode "${mode}"; fewer than three` };
  return { level: 'medium at most', reason: `${n} unedited samples in use for mode "${mode}". Medium only if the features held steady when the last sample was added; high also needs confirmed rules and a blind test that did not detect the drafts. The script cannot see those; a reader decides.` };
}

// ------------------------------------------------------------ text preparation
// Code is not visible copy: fenced blocks and inline code are blanked, keeping line numbers.
export function stripCode(text) {
  let inFence = false;
  return text.split('\n').map((line) => {
    if (/^\s*```/.test(line)) { inFence = !inFence; return ''; }
    if (inFence) return '';
    return line.replace(/`[^`]*`/g, (m) => ' '.repeat(m.length));
  });
}

// ------------------------------------------------------------ text measures (information only)
// Descriptive counts for a draft or a sample. No thresholds, no flags, no rules: a reader
// compares a draft with the samples of its mode. The passive share is a rough guess from
// word shapes and is marked as such.
export function measures(text) {
  const prose = stripCode(text).filter((l) => l.trim() && !/^\s{0,3}#{1,6}\s/.test(l) && !/^\s*\|/.test(l))
    .map((l) => l.replace(/^\s*(?:[-*>]|\d+\.)\s+/, '')).join(' ');
  const sentences = prose.split(/(?<=[.!?])\s+/).map((s) => s.trim()).filter((s) => /[A-Za-z]/.test(s));
  const wordsOf = (s) => s.match(/[A-Za-z][A-Za-z'’-]*/g) || [];
  const lens = sentences.map((s) => wordsOf(s).length).filter((n) => n > 0);
  const all = wordsOf(prose);
  if (!lens.length || !all.length) return null;
  const mean = lens.reduce((a, b) => a + b, 0) / lens.length;
  const spread = Math.sqrt(lens.reduce((a, b) => a + (b - mean) ** 2, 0) / lens.length);
  const r1 = (n) => Math.round(n * 10) / 10;
  const passive = sentences.filter((s) => /\b(?:is|are|was|were|be|been|being)\s+(?:\w+ly\s+)?\w+(?:ed|en|wn|lt|pt)\b/i.test(s)).length;
  const openers = {};
  for (const s of sentences) { const w = (wordsOf(s)[0] || '').toLowerCase(); if (w) openers[w] = (openers[w] || 0) + 1; }
  return {
    words: all.length,
    sentences: lens.length,
    sentenceLength: { mean: r1(mean), spread: r1(spread), shortest: Math.min(...lens), longest: Math.max(...lens) },
    wordLength: r1(all.reduce((a, w) => a + w.length, 0) / all.length),
    uniqueWords: Math.round((new Set(all.map((w) => w.toLowerCase())).size / all.length) * 100),
    passiveShare: Math.round((passive / lens.length) * 100),
    openers: Object.entries(openers).sort((a, b) => b[1] - a[1]).slice(0, 5).map(([word, count]) => ({ word, count })),
  };
}
const escapeRe = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

// ------------------------------------------------------------ the check
export function check(text, { mode, sources = false } = {}) {
  const lists = loadLists();
  const lines = stripCode(text);
  const flags = [];
  const questions = [];
  const facts = [];
  // severity: error (a definite break), warning (a rule of thumb fired; a reader decides),
  // information (a candidate or a note). group: correctness, clarity or facts.
  const add = (arr, line, rule, label, found, proposed, note, severity = 'error', group = 'correctness') =>
    arr.push({ line, rule, label, found, proposed, note, severity, group });

  lines.forEach((raw, i) => {
    const n = i + 1;
    if (!raw.trim()) return;

    // Dashes (V-03)
    for (const m of raw.matchAll(/[\u2014\u2013]/g)) {
      const ctx = raw.slice(Math.max(0, m.index - 20), m.index + 21).trim();
      add(flags, n, 'V-03 no em or en dashes', 'confirmed', ctx,
        /\d\s*[\u2013\u2014]\s*\d/.test(ctx) ? 'write the range out ("3 to 5")' : 'rewrite as two sentences, a comma or a colon');
    }
    if (/\S \- \S/.test(raw) && !/^\s*[-*] /.test(raw.replace(/\S \- \S/, ''))) {
      for (const m of raw.matchAll(/\S \- \S/g)) {
        add(flags, n, 'V-03 no em or en dashes', 'confirmed', raw.slice(Math.max(0, m.index - 15), m.index + 18).trim(),
          'a spaced hyphen reads as a dash; rewrite', undefined, 'warning');
      }
    }

    // Hyphen ranges such as "3-5" (V-03: ranges are written out). Dates are skipped.
    for (const m of raw.matchAll(/(?<![\d-])\d{1,3}-\d{1,3}(?![\d-])/g)) {
      const [a, b] = m[0].split('-');
      add(flags, n, 'V-03 ranges written out', 'confirmed', m[0], `${a} to ${b}`);
    }

    // Spelling (V-01)
    for (const [us, gb] of Object.entries(lists.spelling)) {
      const re = new RegExp(`\\b${escapeRe(us)}\\b`, 'gi');
      for (const m of raw.matchAll(re)) {
        const code = us === 'program' || us === 'programs';
        add(flags, n, 'V-01 British English', 'confirmed', m[0], gb,
          code ? 'keep "program" for software code' : undefined, code ? 'warning' : 'error');
      }
    }

    // Banned words: confirmed are flags, candidates are questions (V-05)
    for (const w of lists.bannedConfirmed) {
      const re = new RegExp(`\\b${escapeRe(w)}\\w*\\b`, 'gi');
      for (const m of raw.matchAll(re)) add(flags, n, 'V-05 no filler words', 'confirmed', m[0], 'cut or say the plain thing', undefined, 'error', 'clarity');
    }
    for (const w of lists.bannedCandidate) {
      const re = new RegExp(`\\b${escapeRe(w)}\\w*\\b`, 'gi');
      for (const m of raw.matchAll(re)) add(questions, n, 'V-05 candidate word', 'candidate', m[0], undefined,
        'on the candidate list, not ruled on; ask the owner, do not flag', 'information', 'clarity');
    }

    // Heading case (V-02): Markdown headings only
    const h = raw.match(/^\s{0,3}#{1,6}\s+(.*)$/);
    if (h) {
      const words = h[1].replace(/[()[\]"“”'‘’,.;!?]/g, ' ').split(/\s+/).filter(Boolean);
      const caps = words.slice(1).filter((w) => {
        const bare = w.replace(/:$/, '');
        if (!/^[A-Z]/.test(bare)) return false;
        if (bare === 'I') return false;
        if (/^[A-Z0-9]{2,}s?$/.test(bare)) return false; // acronyms
        if (/\d/.test(bare)) return false;
        if (lists.properNouns.has(bare)) return false;
        return true;
      });
      if (caps.length) add(flags, n, 'V-02 sentence case', 'confirmed', h[1].trim(),
        'lower case: ' + caps.join(', '), 'heuristic; a proper noun not in words.md can trip it', 'warning');
    }

    // Facts to trace (step 1). Listed, never flagged here: tracing needs the sources.
    for (const m of raw.matchAll(/(?:[£$€₹]\s?)?\b\d(?:[\d,.]*\d)?(?:\s?%|\s?percent\b|(?:x|k|mb|gb|px|ms)\b)?/gi)) {
      if (/^#{1,6}$/.test(m[0])) continue;
      facts.push({ line: n, kind: 'number', text: m[0].trim() });
    }
    for (const m of raw.matchAll(/[“"]([^”"]{2,})[”"]/g)) facts.push({ line: n, kind: 'quote', text: m[1] });
    for (const m of raw.matchAll(/\b(all|every|only|never|always|none|no one)\b/gi)) {
      facts.push({ line: n, kind: 'scope word', text: m[0] });
    }
  });

  const conf = confidence(mode);
  const untraced = !sources && facts.some((f) => f.kind === 'number' || f.kind === 'quote');
  const errors = flags.filter((f) => f.severity === 'error').length;
  const warnings = flags.length - errors;
  const result = untraced
    ? 'fail (a number or quote has no source supplied; pass --sources once the caller has given them)'
    : errors ? 'needs revision'
      : warnings ? 'pass with warnings (mechanical part only; a reader decides each warning)'
        : 'pass (mechanical part only)';
  return {
    result,
    note: 'Mechanical part only. Steps 3 to 8 of the voice check (trace, mode, client words, voice rules, failure checks, report) need a reader. Delivery (tone, formality, mood) is never judged here. Voice not calibrated: no observed rules yet.',
    counts: { errors, warnings, information: questions.length },
    mode: mode || null,
    confidence: conf,
    flags,
    questions,
    facts,
    measures: measures(text),
  };
}

// ------------------------------------------------------------ report
export function formatReport(r) {
  const out = [];
  out.push(`Result: ${r.result}`);
  out.push(`Confidence: ${r.confidence.level} (${r.confidence.reason})`);
  out.push(`Findings: ${r.counts.errors} error(s), ${r.counts.warnings} warning(s), ${r.counts.information} for information`);
  out.push(r.note, '');
  const line = (f) => `  line ${f.line}  ${f.severity}  ${f.rule} [${f.label}]  "${f.found}"${f.proposed ? ` → ${f.proposed}` : ''}${f.note ? `  (${f.note})` : ''}`;
  for (const [group, title] of [['correctness', 'Correctness: spelling, dashes, heading case'], ['clarity', 'Clarity: filler and candidate words']]) {
    const items = [...r.flags, ...r.questions].filter((f) => f.group === group);
    out.push(`${title} (${items.length})`);
    for (const f of items) out.push(line(f));
    out.push('');
  }
  out.push(`Facts to trace before and after any rewrite (${r.facts.length})`);
  for (const f of r.facts) out.push(`  line ${f.line}  ${f.kind}: ${f.text}`);
  out.push('', 'Delivery (tone, formality, mood) and writing quality: need a reader');
  if (r.measures) {
    const m = r.measures;
    out.push('', 'Measures (information only; no measure is a flag or a rule)');
    out.push(`  words ${m.words}, sentences ${m.sentences}`);
    out.push(`  sentence length: mean ${m.sentenceLength.mean}, spread ${m.sentenceLength.spread}, shortest ${m.sentenceLength.shortest}, longest ${m.sentenceLength.longest}`);
    out.push(`  word length: mean ${m.wordLength} letters; unique words ${m.uniqueWords}%`);
    out.push(`  passive sentences: about ${m.passiveShare}% (a rough guess from word shapes)`);
    out.push(`  most common first words: ${m.openers.map((o) => `${o.word} (${o.count})`).join(', ')}`);
  }
  return out.join('\n');
}
// ------------------------------------------------------------ CLI
const isMain = process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1];
if (isMain) {
  const args = process.argv.slice(2);
  const json = args.includes('--json');
  const mi = args.indexOf('--mode');
  const mode = mi >= 0 ? args[mi + 1] : undefined;
  const file = args.find((a, i) => !a.startsWith('--') && (mi < 0 || i !== mi + 1));
  if (!file) { console.error('Usage: node scripts/check.mjs <file.md | -> [--mode <key>] [--sources] [--json]'); process.exit(2); }
  let text;
  try { text = readFileSync(file === '-' ? 0 : file, 'utf8'); }
  catch (e) { console.error(`Cannot read ${file}: ${e.message}`); process.exit(2); }
  const r = check(text, { mode, sources: args.includes('--sources') });
  console.log(json ? JSON.stringify(r, null, 2) : formatReport(r));
  process.exit(r.counts.errors || r.result.startsWith('fail') ? 1 : 0);
}
