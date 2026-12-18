# wugweb-web-engineering: status and pending

> Status 17 Dec 2026: every item checked against git (wugweb_site origin/main `256270bd`), the Notion page "test.wugweb.com: WordPress build record and pending" (https://app.notion.com/p/426bb710b9ab8114a8a2da1c3e64fa80) and read-only requests to the public sites. wugweb.com has been a WordPress site (Hostinger, theme wugweb-kits, repo wugweb-git/test) since 11 Dec 2026 and reads no Sanity data; uat.wugweb.com still serves the old Astro build. Done items are removed, Sanity and Astro items are listed as obsolete, three items stay open. The full earlier text is in git history and in the Notion backup of 17 Dec.

> Moved here on 2026-11-19 from `docs/skills/wugweb-web-engineering/PLAN.md`. It is the status note of a working session, not a skill and not a plan for one. The skill for this work is `wugweb-engineer`, whose plan is `PLAN.md` beside this file.

> Notion record: https://app.notion.com/p/41abb710b9ab812e8370da0ebf13f46f
> Registry: https://app.notion.com/p/41abb710b9ab81a38ca7fbd947b47298

## 1. What this is

| Field | Value |
|---|---|
| Name | `wugweb-web-engineering` |
| Type | Not a skill. A working session for Sanity, data and site-code changes that the skill work throws up. |
| Decided | Owner, 2026-11-16: engineering is not a skill for now. Build, deploy and git rules stay in `CLAUDE.md`. |
| Owns | Sanity schema and data fixes, the Notion to Sanity sync scripts, R2 media rules, tests, build guards, preview and deploy, free-tier limits, git workflow. |
| Does not own | What a page says (`wugweb-work`), planning (`wugweb-strategy`), voice (`wugweb-voice`), brand (`wugweb-brand-os`), tokens and layout (`wugweb-kits`), search rules (`wugweb-seo`). |
| Part 2 of the case-study plan | Not here. It runs as an ordinary build plan in another session, on its own branch. |

## 2. Decisions on record

| Date | Decision | By |
|---|---|---|
| 2026-11-16 | Engineering is not a skill for now. | Owner |
| 2026-11-16 | FAQ blocks on service pages and blog posts only; never on case studies. Schema types fixed: `CreativeWork` for case studies, `BlogPosting` for posts. | Owner, `wugweb-seo` |
| 2026-11-17 | Sanity and data questions: "let strategy decide". | Owner |
| 2026-11-17 | Stored `aiSummary` and `schemaType` on the 44 case studies and 91 posts are kept; nothing deleted. No new `aiSummary` until a page shows it. | `wugweb-strategy` |
| 2026-11-17 | No `faqs` field on posts until a post has an owner-approved question list. | `wugweb-strategy` |
| 2026-11-17 | The 10 `/faq` questions stay typed in `src/pages/faq.astro`; only service-page FAQs move to Sanity. | `wugweb-strategy` |
| 2026-11-17 | `/kits` is exempt from the FAQ rule (design-system documentation). | `wugweb-strategy` |
| 2026-11-17 | Training bots are allowed on wugweb.com. | Owner, via `wugweb-seo` |
| 2026-11-19 | Option (b): the skill `wugweb-engineer`, built, named and registered. No key rotation, never. | Owner |

Status 17 Dec 2026: the 2026-11-16 and 2026-11-19 decisions stand. The 2026-11-17 decisions about stored Sanity fields, `faq.astro` and `/kits` are obsolete since the 11 Dec WordPress launch. Schema types still hold on wugweb.com: a case study outputs `CreativeWork` and a post `BlogPosting` (checked 17 Dec). The home page now carries FAQ markup without visible questions (owner, 11 Dec, WordPress record). Training bots: the WordPress record's 11 Dec audit found robots.txt open to search, citation and training bots.

## 3. Done

Done items removed 17 Dec 2026; history in git (wugweb_site) and the backup.

## 4. Pending (status 17 Dec 2026)

- [ ] Committed Neon connection string in scripts/apply-schema.cjs (owner decision: no rotation). Still in the file on origin/main.
- [ ] P. Five R2 folders no case study claims: bodyshop, hyatt-restaurants, others, pvr-cinemas, tecnotree. Still relevant: R2 serves the live media through cdn.wugweb.com, and under the owner's media hold of 8 Dec nothing is deleted until he decides. Folders not re-listed on 17 Dec.
- [ ] Sign in to the Cloudflare plugin connector: still signed out in a session on 17 Dec. Cloudflare runs the live DNS and cache. The Sanity connector is no longer needed for the live site.

## 5. Obsolete since the 11 Dec WordPress launch

The live site no longer reads Sanity, the Notion to Sanity syncs or the Astro code, so these need no action. Each line says why.

- B. FAQPage option in the site-page type list: Sanity schema only; still in `sanity/schemaTypes/singletonPage.ts`, not removed.
- A. `schemaType` `TechArticle` to `BlogPosting` on 19 posts: Sanity data; live posts output `BlogPosting` from WordPress.
- G. `service.faqs` on the six service documents: Sanity data; the live service pages are WordPress pages.
- H. `NOTION_TOKEN` for the three `sync-notion-*.mjs` scripts: the syncs fed the old site.
- I. Test for the 60 second page cache in `src/middleware.ts`: Astro code; wugweb.com is cached by Cloudflare.
- J. `pg` in `package.json` and the `CLAUDE.md` line that calls it unused: old site repo; the line is still uncorrected.
- K. Unused brand files in `public/brand/`: old site repo.
- L. Content flags from the September spec: old site; case study media is tracked in the WordPress record.
- N. Asset registry address with a hash sign (`scripts/sync-asset-registry.mjs`): Sanity asset registry script.
- O. Six dead links in Notion case-study bodies: the WordPress bodies were rebuilt; on 17 Dec 57 internal links on wugweb.com were checked, none broken.
- Q. Four pages over the 25 MB budget (Inkompass, Axis Bank, Plufo, Sadhan): old Astro pages.
- R. `npm audit` findings after the Studio merge: old site dependencies.
- S, remainder: the stale lines in `governance.md` (local assets, dual-serve, upload scripts; still there): old site doc.
- Go or no on B, A, G, I, J, K, L: see the lines above.
- Footer year from Sanity site settings: wugweb.com reads "Copyright 2020 to 2026"; uat still reads 2020-2025.
- Em dash in the home page title: the wugweb.com title has no dash; uat still has it.
- Softening "always" in the Brand FAQ answer: Sanity and Astro FAQ copy.
- "Resizing is allowed": an Astro image pipeline question; WordPress makes its own sizes.
- Approval of the embedded Studio at `/admin` (`c223ac6f`, on main): Studio only, not part of the live site.
- Sanity CORS for uat and the Studio deploy after B: Studio only.
- Part 2 of the case-study plan (parser, sync v2, thin `/work/[slug]` template): Astro build.
- Facts gathered on 2026-11-17 (Sanity schema and data, site code and tooling, tokens): all describe the Sanity and Astro build.
- Open leftovers found in the `pending.md` history, 1 to 9 (blog sync, Pages deploy 404, subscription page and Neon write, content checks, Studio media, accent token, landmarks, deferred items, Neon test rows): all Sanity and Astro; leftover 6 was already closed by ruling.

## 6. Working rules this session followed

- One item at a time, each on the owner's go in this session. One branch per item: build, tests, local preview, the same page requested twice, merge to main, confirm on uat.
- Tell the coordinator before each site-code push and send the commit id after.
- Sanity and Notion writes: dry run first, JSON backup in `backups/`, patch a field, never replace a document, never delete.
- No Neon sync, no token rotation, no uploads, unless the owner asks.

## The data work now has a skill (2026-11-19)

Sanity and Notion data changes, schema edits, the sync scripts and backups are owned by the skill `wugweb-engineer` (0.3.2; plan at `docs/skills/wugweb-engineer/PLAN.md`). No key rotation: the owner's standing rule since 2026-11-19 is that key rotation is his call and is never done from a session.
