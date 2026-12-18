# Governance

Rules for every change in this repository. They come from the owner and override any default.

## Commits
- Every commit message ends with exactly this trailer and no other attribution line:

  `Co-Authored-By: Wugweb <admin@wugweb.com>`

- No pull requests unless the owner asks. Work on `kits-suite`.
- Stage explicit paths. Never `git add -A` or `commit -a`.

## Plugins
- Every plugin is standalone: no dependency on Kits Core, and the words "Kits Core" never appear in a plugin's screens.
- Plugins ship neutral: no Animal Writes or any other tenant's names, wording, defaults, post types, fields or stored names.
- Stored names are the plugin's own (`insightweb_*`, `rankweb_*`). There is no migration from, and no layer for, any tenant's old names (owner, 29 Nov 2026). Nothing on a staging or live site is deleted or changed without the owner's explicit go.

## Release
- No release, version bump, WordPress.org zip, push to main or production change without the owner's explicit go.
- Production moves one plugin at a time, and only after staging works.
