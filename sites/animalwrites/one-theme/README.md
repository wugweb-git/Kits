# Animal Writes: one theme (base and site layer merged)

`kits-by-wugweb/` is the theme as it runs on staging.animalwrites.in (29 Nov 2026): the Kits theme and the Animal Writes site layer (`themes/kits-by-wugweb` + `sites/animalwrites/theme/site`) merged into one theme folder, with no `assets/site/` layer.

- `theme.json` is one merged file (WordPress's own merge of the base and the site file, with the block and button style mapping from wugweb-git/animalwrites 7fb5ece8..94f8b900), `styles/animal-writes.json` is that repo's style variation.
- `inc/site-layer.php` points the helpers at the theme root and no longer overlays templates, parts, patterns or theme.json; `site.php` loads from the root.
- Templates, patterns, template parts and the `theme.json` custom templates are labelled for the editor.
- Post type is `directoryweb_listing` (template `single-directoryweb_listing.html`).
- Not done: the Head band, `item-meta` and the other blocks that call Kits Core functions render empty without Kits Core; not looked at in a browser; not deployed to production.
