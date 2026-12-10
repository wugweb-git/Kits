# Naming: files and functions in the six plugins

One layout for InsightWeb, DirectoryWeb, RankWeb, SourceWeb, MailWeb and PlanWeb, so a page, section, widget, block or component has the same kind of name and the same place in every plugin. A file or function is named after the thing it draws or does in the product, never after where it happened to be written ("main", "screens", "ui", "native", "parts", "home").

## The words

| Word | What it is in the product | Example |
|---|---|---|
| page | one tab of the plugin's admin screen (`?page={slug}&tab={tab}`) | Overview, Keywords, Settings |
| section | one box inside a page | Overview → Priorities |
| widget | a box on the WordPress Dashboard (wp-admin home) | the InsightWeb dashboard widget |
| table | a WP_List_Table on a page | the Keywords table |
| component | a shared building block drawn on many pages | card, pill, button, empty state |
| block | a block-editor block on the front end | Breadcrumbs, Listing finder |
| screen | the frame around the pages: header, tab strip, notices, then the page | one per plugin |

## Where files go

```
plugins/{slug}/
  {slug}.php                         bootstrap only
  uninstall.php
  admin/
    menu.php                         the admin menu and the tab list
    screen.php                       the frame: header, tab strip, notices, then the current page
    header.php, tab-nav.php          parts of the frame (keep these names)
    components.php                   the shared building blocks
    pages/{tab}.php                  one file per tab, named after the tab's slug
    sections/{tab}/{section}.php     one file per section, when a page has sections in their own files
    tables/class-{slug}-{tab}-table.php
    widgets/{widget}.php             WordPress Dashboard widgets
    ajax/{tab}.php                   admin-ajax handlers, grouped by the page that calls them
    assets.php, help-tab.php, plugin-links.php
  blocks/{block}/                    block.json, render.php
  includes/{area}/{thing}.php        logic only, no HTML; named after what it does
  public/{thing}.php                 front-end output
```

Rules:

- A page file is named after its tab slug: `pages/overview.php`, not `main-page.php`; `pages/checklist.php`, not `checklist-page.php`. No `-page` suffix inside `pages/`.
- A file that draws more than one page is split, one page per file.
- A section that has its own file sits under `sections/{tab}/`.
- Settings is a page like any other: its parts are sections, `sections/settings/{part}.php` (was `settings-ui/`).
- The Skills page keeps its three files as sections: `pages/skills.php`, `sections/skills/entries.php`, `sections/skills/own.php`.
- `views/` goes away: `views/components.php` and `views/ui.php` become `admin/components.php`; a view model that only feeds one page goes next to that page.
- `includes/` files are named after what they do. One file alone in a folder moves up a level or joins a folder of its kind.

## Function names

| Thing | Name |
|---|---|
| a page | `{slug}_page_{tab}()` |
| a section | `{slug}_section_{tab}_{section}()` |
| a widget | `{slug}_widget_{widget}()` |
| a table class | `{Slug}_{Tab}_Table` |
| a component | `{slug}_{component}()`, as all six already do (`insightweb_btn()`, `rankweb_pill()`) |
| logic | `{slug}_{area}_{thing}()` |

Legacy short prefixes inside one plugin (`insightweb_si_`) go where the function draws a page or section.

## Never renamed

These are stored, called from outside, or seen by other software, so a rename would break sites or saved data:

- hook names (`do_action`, `apply_filters`)
- option, transient, meta and user-meta keys
- REST routes, admin-ajax action names, admin-post actions, nonce actions
- cron hook names
- CSS classes and element ids
- database tables and columns, post types, taxonomies
- the `page=` and `tab=` values in admin URLs
- block names

## Callers outside the plugin

A function renamed in a plugin that is called from `sites/*`, another plugin, a test or a tool keeps its old name as a one-line wrapper, marked `@deprecated` with the new name, in `includes/deprecated.php`. `sites/` files are not edited.

## Per-plugin rename lists

Each plugin's old → new list is in `design-system/variations/v2-saas-software/{plugin}/RENAMES.md`.
