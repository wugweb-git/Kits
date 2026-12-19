# Decisions

Each decision is final unless a later entry replaces it. Newest facts win.

1. **One repository, independent artifacts.** All plugins, the theme, shared packages, tooling and the design system live in `wugweb-git/Kits`. Every product builds, versions and releases alone.
2. **Plugins stand alone.** No plugin requires another at runtime. Kits Core is optional and adds extras when present. Since 29 Nov 2026 no plugin draws its screens with a Kits Core shell (see 15).
3. **Site-specific code stays out of plugins.** It lives in `sites/<tenant>/<plugin>/` as must-use plugins. Plugins expose neutral filters. A CI check fails on a site's name in plugin strings.
4. **Stored `aw_` keys are not renamed** (superseded for four plugins on 29 Nov 2026, see 16). Option, meta and REST names keep their prefix so stored data keeps working.
5. **Two builds.** Commercial keeps `Update URI` and updates from the registry; the WordPress.org build omits it. The Update URI header stays on the commercial build.
6. **The More from Kits page is commercial-only.** It makes no request on view; Install fetches the registry and the release zip and checks the SHA-256. It is not in the WordPress.org build.
7. **Releases come from `kits-suite`.** CI must be green on the exact commit; one product is released at a time; the registry rebuilds from the tags.
8. **Branches.** No pull requests for this repository; work merges directly. `kits-suite` is the default and `main` is kept equal to it by fast-forward. Merged branches are deleted.
9. **SourceWeb workers stay in their own repository** (`wugweb-git/sourceweb-workers`). SourceWeb starts them through the GitHub API with a token and repository set in `wp-config.php`. There is no `workers/` folder and no `animal-writes-core` plugin in this repository.
10. **No workspace tooling.** Each plugin owns its `package.json` and, where needed, `composer.json`.
11. **InsightWeb country figures come through Site Kit's `dimensions`.** The daily run stores clicks and impressions by country; the Country view appears once rows exist.
12. **PlanWeb drag to reschedule is deferred.** The Timeline and date range ship instead.
13. **Staging is changed only after the owner's go.** Nothing is deployed to staging or production on assumption.
14. **Animal Writes admin-layer values** (menu order, labels, edit-screen map) are not in this repository.
15. **Plugins draw their own screens (owner, 29 Nov 2026).** RankWeb, InsightWeb, PlanWeb, DirectoryWeb and MailWeb have no Kits shell, no React screen build and no calls into Kits Core; screens are native WordPress with one shared admin stylesheet. MailWeb gave up its bulk actions in the Inbox list, the Profiles editor and the FluentCRM feed switches as a result. SourceWeb's clean-up is in the working tree, not committed.
16. **Neutral stored names, no migration (29 Nov 2026).** RankWeb (`rankweb_*`), InsightWeb (`insightweb_*`) and PlanWeb (`planweb_*`) moved to neutral stored names with no migration from the old ones; DirectoryWeb also moved to neutral stored names (commit e5d5487; whether it migrates was not checked). Sites holding data under the old names need a data move before they take those builds.
17. **Only InsightWeb and RankWeb are worked on first (owner, 29 Nov 2026).** ~~MailWeb~~ (superseded: MailWeb was parked on 29 Nov and work resumed; 3.9.0 and later changes are on main, `plugins/mailweb/CHANGELOG.md`, 19 Dec 2026), PlanWeb, DirectoryWeb and SourceWeb are parked under their `PENDING.md`.
18. **Kits Core next (owner, 29 Nov 2026).** Remove its dependency on the other plugins and delete the files that only supported plugin screens.
19. **Plugins work together the WordPress way (owner, 1 Dec 2026).** We follow the WordPress.org rules (`docs/architecture/README.md`, "How plugins work together").
    - Another plugin is optional and is reached through its hooks first, then its guarded public functions.
    - No plugin writes another plugin's options or names its tables.
    - Content types come from WordPress's own registry; the owner picks each role in the plugin's settings, with the site's default offered first.
    - `tests/cross-plugin-rule-test.php` checks every plugin and replaced InsightWeb's `no-sourceweb-reference` test.
    - InsightWeb's numbers moved out of RankWeb's option into `insightweb_numbers`.
