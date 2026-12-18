# Variation 1: Website

The website variation of the Wugweb design system, as it runs on test.wugweb.com (the Kits by Wugweb theme) and wugweb.com.

Its files have not been moved here yet, because the token build reads them at their current paths:

- Tokens: `design-system/tokens/*.json` and `themes/kits-by-wugweb/tokens/tokens.json`
- Docs: `design-system/docs/` (`design.md`, `components.md`, `widgets.md`, `motion.md`, `tokens/`, `usage-guidelines.md`)
- Built CSS and JS: `design-system/build/`
- The theme that uses it: `themes/kits-by-wugweb/`

Moving them here means updating `style-dictionary.config.cjs`, `packages/design-tokens/build.mjs`, the token scripts in `scripts/` and `.github/CODEOWNERS` in the same change.
