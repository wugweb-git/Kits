#!/usr/bin/env node
// wugweb-voice: regress.mjs
// Runs the mechanical check on the saved test drafts and compares the findings with the
// saved baseline, so a change to a rule or a word list cannot quietly change an old result.
// Plain Node, no packages, no network.
//
//   node scripts/regress.mjs            compare; exit 1 on any difference
//   node scripts/regress.mjs --update   save the current findings as the new baseline
//
// It covers the script only. Model answers are compared by re-running the evals and
// grading them against evals/runs/.

import { readFileSync, writeFileSync, existsSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { check } from './check.mjs';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const FIX = join(ROOT, 'evals', 'fixtures');
const BASE = join(ROOT, 'evals', 'baseline.json');

const shape = (r) => ({
  result: r.result.split(' (')[0],
  counts: r.counts,
  flags: r.flags.map((f) => `${f.line} ${f.severity} ${f.group} ${f.rule} | ${f.found} | ${f.proposed ?? ''}`),
  questions: r.questions.map((q) => `${q.line} ${q.found}`),
  facts: r.facts.map((f) => `${f.line} ${f.kind} ${f.text}`),
});

const now = {};
for (const f of readdirSync(FIX).filter((x) => x.endsWith('.md')).sort()) {
  const text = readFileSync(join(FIX, f), 'utf8');
  now[`${f} without sources`] = shape(check(text, { mode: 'case-study' }));
  now[`${f} with sources`] = shape(check(text, { mode: 'case-study', sources: true }));
}

if (process.argv.includes('--update')) {
  // Dashes are saved as escapes, so the baseline file itself holds no dash character.
  writeFileSync(BASE, JSON.stringify(now, null, 2).replace(/[\u2013\u2014]/g, (c) => '\\u' + c.charCodeAt(0).toString(16)) + '\n');
  console.log(`Baseline saved: ${Object.keys(now).length} runs.`);
  process.exit(0);
}
if (!existsSync(BASE)) { console.error('No baseline. Run with --update once the findings are right.'); process.exit(1); }

const was = JSON.parse(readFileSync(BASE, 'utf8'));
let diffs = 0;
for (const key of new Set([...Object.keys(was), ...Object.keys(now)])) {
  const a = JSON.stringify(was[key] ?? null); const b = JSON.stringify(now[key] ?? null);
  if (a === b) { console.log(`same     ${key}`); continue; }
  diffs++;
  console.log(`CHANGED  ${key}`);
  for (const part of ['result', 'counts', 'flags', 'questions', 'facts']) {
    const x = JSON.stringify(was[key]?.[part]); const y = JSON.stringify(now[key]?.[part]);
    if (x !== y) console.log(`         ${part}\n           was ${x}\n           now ${y}`);
  }
}
console.log(diffs ? `\n${diffs} changed. If the change is meant, run with --update and say why in CHANGELOG.md.` : '\nno change from the baseline');
process.exit(diffs ? 1 : 0);
