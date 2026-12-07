#!/usr/bin/env node
// wugweb-voice: test.mjs
// Tests the check script, the export and the skill's own files. Plain Node.
// Read-only: the generated files are compared in memory, never rewritten.
// Usage: node scripts/test.mjs

import { readFileSync, readdirSync, statSync, existsSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { check, samplesInUse, measures } from './check.mjs';
import { outputs } from './build.mjs';
import { spawnSync } from 'node:child_process';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const read = (p) => readFileSync(join(ROOT, p), 'utf8');
let failed = 0;
const t = (name, ok, detail = '') => {
  console.log(`${ok ? 'pass' : 'FAIL'}  ${name}${!ok && detail ? `\n      ${detail}` : ''}`);
  if (!ok) failed++;
};

// 1. Off-voice fixture
const off = check(read('evals/fixtures/off-voice.md'), { mode: 'case-study' });
const rules = off.flags.map((f) => f.rule);
const found = off.flags.map((f) => f.found.toLowerCase());
t('flags the em dash', off.flags.some((f) => f.rule.startsWith('V-03') && f.found.includes('\u2014')));
t('flags the hyphen range "3-5" as "3 to 5"', off.flags.some((f) => f.found === '3-5' && f.proposed === '3 to 5'));
t('flags the spaced hyphen', off.flags.filter((f) => f.rule.startsWith('V-03')).length >= 2);
for (const w of ['organize', 'customize', 'color', 'program']) t(`flags US spelling "${w}"`, found.includes(w));
t('flags heading case', rules.some((r) => r.startsWith('V-02')));
t('"robust" is a confirmed filler word: an error in the clarity group', off.flags.some((f) => f.found.toLowerCase() === 'robust' && f.severity === 'error' && f.group === 'clarity'));
t('"innovative" stays a question, not a flag', (() => { const r = check('An innovative plan.\n'); return r.flags.length === 0 && r.questions.some((q) => q.found.toLowerCase() === 'innovative'); })());
t('a confirmed filler word is caught with its ending', check('We leveraged the data.\n').flags.some((f) => f.found === 'leveraged'));
t('lists 40% as a fact', off.facts.some((f) => f.text === '40%'));
t('lists the quote as a fact', off.facts.some((f) => f.kind === 'quote' && f.text.includes('changed everything')));
t('lists "every" as a scope word', off.facts.some((f) => f.text.toLowerCase() === 'every'));
t('confidence low with no samples', off.confidence.level === 'low');
t('result is fail: numbers and a quote with no source', off.result.startsWith('fail'));
t('with sources supplied the result is needs revision', check(readFileSync(join(ROOT, 'evals', 'fixtures', 'off-voice.md'), 'utf8'), { mode: 'case-study', sources: true }).result === 'needs revision');

// 1b. Exit code: a fail result exits 1 even with no flags
{
  const cli = join(ROOT, 'scripts', 'check.mjs');
  const draft = 'We shipped twelve screens in 6 weeks.\n';
  const bare = check(draft);
  t('untraced number with no flags is a fail result', bare.flags.length === 0 && bare.result.startsWith('fail'));
  t('fail with no flags exits 1', spawnSync(process.execPath, [cli, '-'], { input: draft }).status === 1);
  t('same draft with sources exits 0', spawnSync(process.execPath, [cli, '-', '--sources'], { input: draft }).status === 0);
}

// 2. Clean fixture
const clean = check(read('evals/fixtures/clean.md'), { mode: 'case-study' });
t('clean fixture has no flags', clean.flags.length === 0, JSON.stringify(clean.flags));
t('clean result is mechanical only', clean.result.includes('mechanical part only'));

// 2b. Severity, groups and exit codes
const sev = (needle) => off.flags.find((f) => f.found.includes(needle))?.severity;
t('an em dash is an error', sev('\u2014') === 'error');
t('a US spelling is an error', sev('organize') === 'error');
t('"program" is a warning, since it may be code', off.flags.some((f) => f.found === 'program' && f.severity === 'warning'));
t('heading case is a warning, since it is a rule of thumb', off.flags.some((f) => f.rule.startsWith('V-02') && f.severity === 'warning'));
t('a candidate word is information', off.questions.every((q) => q.severity === 'information'));
t('every finding has a group', [...off.flags, ...off.questions].every((f) => ['correctness', 'clarity'].includes(f.group)));
t('the counts add up', off.counts.errors + off.counts.warnings === off.flags.length && off.counts.information === off.questions.length);
{
  const warnOnly = '# Our Big Plan\n\nStaff set the fields once.\n';
  const w = check(warnOnly);
  t('warnings alone give "pass with warnings"', w.counts.errors === 0 && w.counts.warnings === 1 && w.result.startsWith('pass with warnings'));
  const cli = join(ROOT, 'scripts', 'check.mjs');
  t('warnings alone exit 0', spawnSync(process.execPath, [cli, '-'], { input: warnOnly }).status === 0);
  t('an error exits 1', spawnSync(process.execPath, [cli, '-'], { input: 'We organize the files.\n' }).status === 1);
}

// 2c. Measures are information only
{
  const m = measures(read('evals/fixtures/clean.md'));
  t('measures count the sentences of the clean draft', m.sentences === 2, JSON.stringify(m));
  t('measures leave out the heading', m.words === 25, String(m.words));
  t('measures carry mean and spread of sentence length', m.sentenceLength.mean === 12.5 && typeof m.sentenceLength.spread === 'number');
  t('measures never change the result', clean.flags.length === 0 && clean.result === 'pass (mechanical part only)');
  t('measures of an empty text are null', measures('') === null);
}

// 2d. Lineage: a derived piece never counts
{
  const row = (id, edit, derived, status = 'in use', held = 'no') => `| ${id} | post | public post | linkedin-post | 2026 | 2026-12-07 | here | ${status} | n | 100 | ${edit} | none present | ${held} | none | ${derived} | none on file |`;
  const ledger = (rows) => `## Samples\n\n| ID | What | Context | Mode | Date written | Supplied by owner on | Location | Status | Notes | Words | Edit status | Others' words removed | Held back | Used in | Derived from | Authorship evidence |\n| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |\n${rows.join('\n')}\n\n## Next\n`;
  t('three unedited originals count as three', samplesInUse(ledger([row('S-1', 'unedited', 'none'), row('S-2', 'unedited', 'none'), row('S-3', 'unedited', 'none')]))['linkedin-post'] === 3);
  t('a derived piece does not count', samplesInUse(ledger([row('S-1', 'unedited', 'none'), row('S-2', 'unedited', 'S-1'), row('S-3', 'unedited', 'none')]))['linkedin-post'] === 2);
  t('unverified lineage does not count', samplesInUse(ledger([row('S-1', 'unedited', 'unverified')]))['linkedin-post'] === undefined);
  t('an edited, held back or removed piece does not count', Object.keys(samplesInUse(ledger([row('S-1', 'AI-assisted', 'none'), row('S-2', 'unedited', 'none', 'in use', 'yes'), row('S-3', 'unedited', 'none', 'removed on 2026-12-07')]))).length === 0);
  const real = read('references/corpus.md');
  t('the real ledger has the lineage and evidence columns', /\| Derived from \| Authorship evidence \|/.test(real));
  const modeKeys = new Set([...read('references/modes.md').matchAll(/^\| `([a-z-]+)` \|/gm)].map((m) => m[1]));
  const filed = [...real.matchAll(/^\| S-\d+ \|[^|]*\|[^|]*\| ([^|]+) \|/gm)].map((m) => m[1].trim());
  t('every sample is filed under a mode in the mode list', filed.length === 7 && filed.every((k) => modeKeys.has(k)), filed.join(', '));
  t('the accepted proposals are recorded as a dated owner ruling, and the proposals table is kept', /^\| R-013 \| 2026-12-07 \|[^\n]*P-04/m.test(real) && /^\| P-05 /m.test(real));
}

// 2e. Regression: the two fixtures still give the saved findings
{
  const r = spawnSync(process.execPath, [join(ROOT, 'scripts', 'regress.mjs')]);
  t('regression baseline matches', r.status === 0, String(r.stdout).trim().split('\n').slice(-3).join(' | '));
}

// 2f. What is live is what the owner ruled on
{
  const modes = read('references/modes.md');
  for (const k of ['service-page', 'one-liner', 'critique', 'strategic']) t(`mode added by ruling R-013 is in the mode list: ${k}`, new RegExp('^\\| `' + k + '` \\|[^\\n]*R-013', 'm').test(modes));
  const voice = read('references/voice.md');
  const confirmed = voice.split('## Confirmed')[1].split('## Observed')[0].match(/^\| V-\d+ \|.*$/gm) || [];
  t('eighteen confirmed rules, each with its source', confirmed.length === 18 && confirmed.every((r) => /confirmed \(owner/.test(r)));
  t('every rule after V-06 names the ruling that confirmed it', confirmed.slice(6).every((r) => /R-01[34]/.test(r)));
  const open = (voice.split('## Candidates')[1].split('## Settled candidates')[0].match(/^\| C-\d+ /gm) || []).length;
  const settled = (voice.split('## Settled candidates')[1].split(/^## /m)[0].match(/^\| C-\d+ /gm) || []).length;
  t('27 candidates: 11 open, 16 settled', open === 11 && settled === 16, `${open} open, ${settled} settled`);
  const lists = read('references/words.md');
  t('sixteen confirmed filler words, two candidates', lists.split('```banned-confirmed\n')[1].split('```')[0].trim().split('\n').length === 16 && lists.split('```banned-candidate\n')[1].split('```')[0].trim().split('\n').length === 2);
}

// 3. Five samples count, all in the service-page mode; every other mode is low
const counts = samplesInUse();
t('five samples count, all service-page', Object.keys(counts).length === 1 && counts['service-page'] === 5, JSON.stringify(counts));
t('service-page is medium at most, never high from the script', check('Text.', { mode: 'service-page' }).confidence.level === 'medium at most');

// 4. Skill's own files: no em or en dashes, headings in sentence case
const files = [];
const walk = (d) => {
  for (const f of readdirSync(d)) {
    const p = join(d, f);
    if (statSync(p).isDirectory()) { if (!['fixtures', 'node_modules', 'runs'].includes(f) && !existsSync(join(p, 'prompt.md'))) walk(p); } // 'runs' holds saved eval answers: records of a run, which quote drafts, not skill content
    else if (/\.(md|mjs|json)$/.test(f)) files.push(p);
  }
};
walk(ROOT);
for (const p of files) {
  const rel = relative(ROOT, p);
  const txt = readFileSync(p, 'utf8');
  const dashes = (txt.match(/[\u2014\u2013]/g) || []).length;
  // check.mjs and test.mjs hold the dash characters as escapes, not literals
  t(`no em or en dashes in ${rel}`, dashes === 0, `${dashes} found`);
  if (rel.endsWith('.md') && !rel.startsWith('export')) {
    const h = check(txt).flags.filter((f) => f.rule.startsWith('V-02'));
    t(`sentence case headings in ${rel}`, h.length === 0, h.map((f) => f.found).join(' | '));
  }
}

// 5. SKILL.md shape
const skill = read('SKILL.md');
const fm = skill.match(/^---\n([\s\S]*?)\n---\n/);
t('frontmatter present', !!fm);
t('frontmatter has name', /^name:\s*wugweb-voice$/m.test(fm?.[1] || ''));
t('frontmatter has a third-person description', /description:\s*"Holds /.test(fm?.[1] || ''));
t('version under metadata, not top level', /metadata:[\s\S]*version:/.test(fm?.[1] || '') && !/^version:/m.test(fm?.[1] || ''));
const body = skill.slice(fm[0].length);
const words = body.replace(/```[\s\S]*?```/g, ' ').split(/\s+/).filter((w) => /[A-Za-z0-9]/.test(w)).length;
t(`SKILL.md body is 1,500 to 2,000 words (${words})`, words >= 1500 && words <= 2000);
for (const m of new Set(skill.match(/`((?:references|scripts|examples|evals|export)\/[^`\s]+)`/g) || [])) {
  const p = m.slice(1, -1);
  if (p === 'export/wugweb-voice.md') continue;
  t(`named file exists: ${p}`, existsSync(join(ROOT, p)));
}

// 6. Evals
let evals;
try { evals = JSON.parse(read('evals/evals.json')); } catch (e) { evals = null; }
t('evals.json parses', !!evals);
t('every eval has id, prompt, expected, status',
  !!evals && evals.evals.every((e) => e.id && e.prompt && Array.isArray(e.expected) && e.status));

// 7. Export
const exp = outputs['export/wugweb-voice.md'];
t('export built', exp.length > 1000);
for (const [path, content] of Object.entries(outputs)) {
  const full = join(ROOT, path);
  t(`generated file is fresh: ${path}`, existsSync(full) && readFileSync(full, 'utf8') === content, 'run node scripts/build.mjs');
}
t('export leaves out the corpus ledger', !exp.includes('# Calibration corpus'));
t('export leaves out tooling', !exp.includes('# Tooling'));
t('export carries the voice check', exp.includes('## The voice check'));
{
  const home = join(ROOT, '..', '..', '..', 'docs', 'skills', 'STANDING-RULES.md');
  const copy = readFileSync(join(ROOT, 'references', 'standing-rules.md'), 'utf8');
  t('export carries the marked copy of the standing rules', exp.includes('marked copy'));
  if (existsSync(home)) t('standing-rules copy matches the home file', copy.endsWith(readFileSync(home, 'utf8')));
}
t('export has no em or en dashes', !/[\u2014\u2013]/.test(exp));

// The persona system's overall confidence figure is not taken (owner, 2026-12-07, R-016).
{
  const overall = /overall confidence is \d|Persona confidence|confidenceDelta|confidenceScore|personaConfidence/;
  for (const f of ['references/persona.md', 'stats/README.md', 'stats/current.json']) {
    if (existsSync(join(ROOT, f))) t(`no overall persona figure in ${f}`, !overall.test(read(f)));
  }
  const src = read('scripts/persona.mjs').split('\n').filter((l) => !/^\s*(\/\/|\/\*\*)/.test(l)).join('\n');
  t('persona script does not read the overall figure from a snapshot', !/confidenceScore|confidenceDelta/.test(src));
  if (existsSync(join(ROOT, 'stats/current.json'))) {
    const cur = JSON.parse(read('stats/current.json'));
    t('current stats: persona part has no overall figure', !cur.persona || !('confidence' in cur.persona));
    t('current stats: rebuilds carry dates only', !cur.persona || (cur.persona.rebuilds || []).every((r) => Object.keys(r).join() === 'date'));
    const log = existsSync(join(ROOT, 'stats/ingestions.jsonl')) ? read('stats/ingestions.jsonl').split('\n').filter(Boolean).map((l) => JSON.parse(l)) : [];
    const old = log.filter((e) => e.persona && 'confidence' in e.persona).length;
    t('a log row recorded with the old figure is read and the figure dropped', old === 0 || (cur.ingestions === log.length && !('confidence' in (cur.persona || {}))));
  }
}

console.log(failed ? `\n${failed} failed` : '\nall passed');
process.exit(failed ? 1 : 0);
