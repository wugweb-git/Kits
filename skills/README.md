# Wugweb skills

The Wugweb skill system: seven skills, one job each. Every skill is a complete package that works alone, in Claude and in the other mainstream coding agents.

| Skill | Version | What it does | Plan | Download |
|---|---|---|---|---|
| [`wugweb-brand-os`](wugweb/wugweb-brand-os/) | 0.3.3 | Says who Wugweb is and what its visuals must mean, and checks visuals and claims against that. | [plan](../docs/skills/wugweb-brand-os/PLAN.md) | [zip](packages/wugweb-brand-os-0.3.3.zip), [Claude app](packages/wugweb-brand-os.skill) |
| [`wugweb-engineer`](wugweb/wugweb-engineer/) | 0.3.2 | Govern every change to the data behind wugweb.com: Sanity documents, the Sanity schema, the Notion to Sanity sync scripts, backups and undo. | [plan](../docs/skills/wugweb-engineer/PLAN.md) | [zip](packages/wugweb-engineer-0.3.2.zip), [Claude app](packages/wugweb-engineer.skill) |
| [`wugweb-kits`](wugweb/wugweb-kits/) | 2.1.4 | The Wugweb Kits design system skill. | [plan](../docs/skills/wugweb-kits/PLAN.md) | [zip](packages/wugweb-kits-2.1.4.zip), [Claude app](packages/wugweb-kits.skill) |
| [`wugweb-seo`](wugweb/wugweb-seo/) | 2.5.1 | Plan, audit and report on how Wugweb pages are found in search engines and AI answers. | [plan](../docs/skills/wugweb-seo/PLAN.md) | [zip](packages/wugweb-seo-2.5.1.zip), [Claude app](packages/wugweb-seo.skill) |
| [`wugweb-strategy`](wugweb/wugweb-strategy/) | 0.1.5 | Decides what Wugweb says, to whom and when, and hands wugweb-work a brief. | [plan](../docs/skills/wugweb-strategy/PLAN.md) | [zip](packages/wugweb-strategy-0.1.5.zip), [Claude app](packages/wugweb-strategy.skill) |
| [`wugweb-voice`](wugweb/wugweb-voice/) | 0.4.0 | Holds the one Wugweb voice, which is also the owner's voice, and runs the voice check on visible Wugweb copy. | [plan](../docs/skills/wugweb-voice/PLAN.md) | [zip](packages/wugweb-voice-0.4.0.zip), [Claude app](packages/wugweb-voice.skill) |
| [`wugweb-work`](wugweb/wugweb-work/) | 0.6.1 | A standard and a step-by-step procedure for producing every Wugweb piece in two tracks: client work (case studies, portfolio, showcase) and Wugweb's own content (blog posts, service pages, site copy), plus the social, deck, Behance and Dribbble forms of either. | [plan](../docs/skills/wugweb-work/PLAN.md) | [zip](packages/wugweb-work-0.6.1.zip), [Claude app](packages/wugweb-work.skill) |

## Where things are in this repository

| What | Where |
|---|---|
| Each skill | `skills/wugweb/<name>/` |
| Plans, the owner's standing rules, model and secrets notes, the full guide | `docs/skills/` |
| Packaged zips and Claude app files, with checksums | `skills/packages/` |
| The marketplace file | `.claude-plugin/marketplace.json` |
| Links for agents that read the Agent Skills layout | `.agents/skills/<name>` |

## Install

| Agent | How |
|---|---|
| Claude Code | `claude plugin marketplace add wugweb-git/Kits`, then `claude plugin install <skill>@wugweb-skills` |
| Claude app | Upload `skills/packages/<name>.skill` under Settings, Plugins |
| Codex, Gemini CLI, Windsurf, Roo Code | Copy `skills/wugweb/<name>/` to `.agents/skills/<name>/` in a project, or to `~/.agents/skills/<name>/` for every project |
| Cursor | Copy the folder to `.cursor/skills/<name>/`, or use the rule in the skill's `adapters/cursor/` |
| GitHub Copilot | Copy the folder to `.github/skills/<name>/` |
| A custom GPT or a ChatGPT project | Paste the skill's `adapters/chatgpt/instructions.md` and upload its `AGENTS.md` |
| Any other model | Paste the skill's `export/<name>.md` |

The full guide, with what is confirmed for each agent and the eval results, is `docs/skills/README.md`.

## Where this copy comes from

This folder is a copy of the skill system as it stood at commit `256270bd` (2026-12-07) of https://github.com/wugweb-git/wugweb_site, where the skills are edited for now. It is written by `node scripts/skills.mjs mirror` in that repository. Do not edit a skill here: the next copy replaces these folders whole.

Inside the skills and in `docs/skills/`, paths are written for that repository. Read `.claude/skills/<name>/` as `skills/wugweb/<name>/` here, and `dist-skills/` as `skills/packages/`. The command `node scripts/skills.mjs` exists only there.

The other folders under `skills/` (`accessibility`, `design-system`, `frontend`, `release`, `security`, `testing`, `wordpress`) are this repository's own and are not touched by the copy.
