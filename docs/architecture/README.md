# Architecture

Repository: `wugweb-git/Kits`, default branch `kits-suite` (`main` is kept equal to it).

## One repository, independent products

The repository is the development and governance boundary. It is not a runtime boundary: each plugin and the theme has its own bootstrap, namespace, version, changelog, build, tests and release, and installs and runs alone. No plugin requires a sibling plugin. Since 29 Nov 2026 each plugin draws its own screens with WordPress and one shared admin stylesheet, and none of them calls into Kits Core; Kits Core is an optional add-on for its own extras (brand customizer, share bar, registry updater, blocks). Forms, ALTCHA, Google Tag Manager and Microsoft Clarity are not part of Kits Core (owner, 11 Dec 2026). SourceWeb's equivalent clean-up is on kits-suite too.

```
plugins/            kits-core, directoryweb, rankweb, sourceweb, insightweb, mailweb, planweb
themes/             kits-by-wugweb (block theme)
packages/           shared source: design-tokens, design-system, admin-shell, shared-php, shared-js,
                    automation-contracts, rankweb-core, and one shell per plugin
The Animal Writes site layer (one folder per plugin, loaded as must-use plugins) was removed from this repo on 11 Dec 2026 (owner); it runs on staging.animalwrites.in as `wp-content/mu-plugins/animalwrites-<plugin>/`, and the last copy in git is commit `e848737e`.
tools/              build, validate, release, playground, ci, package, tokens
.github/workflows/  ci-suite, release-product, pages, plugin-check, release-tokens, release
design-system/ skills/ tests/ scripts/ reports/ vendor/
src/ + index.html   Brand OS design-system app (Vite); Wugweb_Brand_OS_Foundation/ is its reference
docs/               this folder, the current status report, and history/
```

There is no `workers/` folder, no `animal-writes-core` plugin and no package-manager workspace. SourceWeb's scheduled jobs run in the separate repository `wugweb-git/sourceweb-workers`. Each plugin has its own `package.json` (and `composer.json` where it needs PHP packages). WordPress Playground tooling has its own `package.json` in `tools/playground/`. The root `package.json` serves only the Brand OS app and the token scripts.

## How plugins work together: the WordPress way (1 Dec 2026)

We follow the WordPress.org Plugin Handbook and what the popular plugins do (checked 1 Dec 2026 against the handbook, Yoast SEO, Rank Math, AIOSEO, WooCommerce, Site Kit, WPForms, Secure Custom Fields and The Events Calendar).

- **Content types and taxonomies.** The plugin that owns a post type or taxonomy registers it with core (`register_post_type`, `register_taxonomy`). Every other plugin reads WordPress's own registry (`get_post_types()`, `get_taxonomies()`) and narrows the list with its own filter or the owner's settings. Types made in Secure Custom Fields are in that registry too. Nobody keeps a private copy of another plugin's types. A taxonomy is shared through core's `$object_type` argument or `register_taxonomy_for_object_type()`.
- **Another plugin is optional.** Detect it at runtime with `function_exists()`, `class_exists()` or `defined()`, never with `is_plugin_active()`. One check may stand for the whole plugin (Site Kit's pattern). The `Requires Plugins` header is only for a hard dependency, and no Kits plugin has one.
- **Hooks first, then public functions.** Extend or read another plugin through its actions and filters. Call one of its public functions only behind a guard. Never use its internal classes.
- **Settings stay with their owner.** A plugin never writes, adds or deletes another plugin's option and never names its tables. It may read what the owner exposes, or hook in.
- **Schema: one graph.** When an SEO plugin owns the page head, add pieces through its filter (Yoast `wpseo_schema_graph_pieces`, Rank Math `rank_math/json_ld`, AIOSEO `aioseo_schema_output`) and turn your own separate output off. Two outputs give duplicates. WordPress core has no schema guidance; the SEO plugins' developer docs are the standard.

The rule is checked in CI by `tests/cross-plugin-rule-test.php` for DirectoryWeb, InsightWeb, MailWeb, PlanWeb, RankWeb and SourceWeb. In PHP code, a name of another Kits plugin may appear only as:

1. one of its hook names;
2. a call to one of its functions, in a file that checks that plugin is there;
3. one of its constants or classes, guarded with `defined()` or `class_exists()`;
4. WordPress data: a post type, taxonomy or meta key.

Comments are not read, and Kits Core keeps its own tests. SourceWeb's own test (`tests/no-other-plugin-test.php`) is stricter still: it names no InsightWeb name at all.

## Inside a plugin

`<slug>.php` (header, version constant, loader), `includes/` (PHP), `assets/admin.css` (the shared admin layout; the React `src/` and `build/` were removed from RankWeb, InsightWeb, PlanWeb, DirectoryWeb and ~~MailWeb~~ (superseded: MailWeb has `src/` and `build/` again, for the React Email Logs screen, commit 33fcb8d4, `plugins/mailweb/CHANGELOG.md` 3.9.0, 19 Dec 2026) on 29 Nov), `assets/`, `languages/`, `tests/`, `readme.txt`, `CHANGELOG.md`, `PENDING.md` (open work). Each plugin has its own REST namespace (`<slug>/v1`), its own admin menu (one item under Plugins, folded) and its own uninstall path.

## Shared code is copied, not required

Because a plugin must stand alone, shared behaviour is generated into each plugin with its own function prefix. `tools/build/gen-more-page.py` writes the More from Kits page into every plugin; `--check` fails CI if a copy drifts. Shared tooling (one build script, one validator set, one CI and release workflow) lives in `tools/`.

## Tenant neutrality

No plugin names a site. A plugin asks for a role or a value through a filter (for example `rankweb_post_type_roles`, `sourceweb_starter_sources`, `planweb_import_source`, `directoryweb_meta_fields`, `kits_features`) and a site supplies it. Everything specific to Animal Writes lives in that site's own must-use plugins, not in this repo. `tools/validate/check-visible-brand.py` fails CI if the site's name, its registration bodies or its domain appear in a plugin string. Stored option, meta and REST names that begin `aw_` are kept so existing data keeps working.

## Two build tracks

`tools/build/build-dist.py` builds each product twice: a commercial zip that keeps the `Update URI` header (sites update from the registry) and a WordPress.org zip without it. The More from Kits page is left out of the WordPress.org build, since that directory forbids installing code from other sources.

## Release and update path

Version bump, CI on the exact commit, `release-product.yml` for one product, a tag and two zips with SHA-256 sums, `pages.yml` rebuilds the product pages and `registry/index.json` on GitHub Pages. A site on the commercial build reads the registry (cached 12 hours), offers the update and checks the SHA-256 before it installs. Details: `docs/operations/README.md`.

## Verification tooling

`tools/playground/` builds WordPress Playground blueprints (`build-blueprints.py`, checked in CI), audits every server-rendered admin screen with a plugin installed alone (`admin-audit-standalone.py`), runs smoke, Plugin Check and Theme Check, and serves the whole suite locally (`serve-suite.py`).
