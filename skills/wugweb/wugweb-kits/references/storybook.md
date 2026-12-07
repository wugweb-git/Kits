# Storybook, the living reference

Checked 2026-11-17 on main. `.storybook/main.ts` uses `@storybook-astro/framework`, stories at `src/**/*.stories.ts`, addons a11y and Chromatic. `preview.ts` loads `global.css`, runs the scroll animations through `RevealDecorator`, and sets a dark background `#0b0b0b`, which matches no token (the page canvas is `--color-surface-page` `#050505`; finding, report only). `npm run storybook` serves on 6006; `npm run storybook:build` builds (passed 2026-11-17). It is not deployed: `wugweb.pages.dev/storybook/` returns 404.

Re-checked 2026-12-07: Storybook is now published at `https://wugweb-git.github.io/wugweb_site/` (returns 200), built from `main` by `.github/workflows/storybook.yml`. `src/components/` now holds 41 story files: the 19 in the map below, `JsonLd`, `PostCard`, and 20 under `work/` for the case-study components, whose block doc is `blocks/case-study.md`. Later the same day the map below was brought up to all 41: the 22 new rows were set by reading each component for the elements the rules apply to (images, video, lists, buttons, headings, labels).

## How to use it in an audit

1. Run `npm run storybook` and open the component's story.
2. Check states, variants and reduced motion there, and the a11y panel; record the result as measured, not claimed.
3. Check the story against its block doc or `components.md` entry. A story is evidence of the component, not its spec: the doc wins.
4. Measure layout at 375, 768 and 1200 with the viewport tool.

## Story map

| Story | Spec | Rules most in play |
|---|---|---|
| BentoBlock | `blocks/bento-block.md` | `kits-bento-never-even`, `kits-animated-block-lint` |
| ButtonShowcase | `components.md` | `kits-button-tiers`, `kits-states-on-btn`, `kits-radius-by-role` |
| ClientAssemblyGrid | `blocks/client-assembly-grid.md` | `kits-animated-block-lint`, `label-lists-are-lists` |
| CookieBannerShowcase | none | `label-skip-and-landmarks`, `kits-tokens-only` |
| FaqAccordion | none | `label-heading-order`, `kits-states-on-btn` |
| FooterCTA | `components.md` | `kits-yellow-budget`, `shell-rhythm-exemption` |
| InsightsBlock | `components.md` | `label-lists-are-lists`, `label-alt-always` |
| PortableTextRenderer | none | `kits-tokens-only`, `label-heading-order` |
| ProcessMap | `blocks/process-map.md` | `kits-animated-block-lint` |
| SectorShowcase | `blocks/sector-showcase.md` | `label-id-and-name` |
| ServiceSpotlightPanel | `blocks/service-spotlight-panel.md` | `kits-gsap-owns-motion` (loops), `label-alt-always`, `shell-no-retired-values` |
| ServiceTagField | `blocks/service-tag-field.md` | `kits-animated-block-lint` |
| SiteFooter | `components.md` | `label-skip-and-landmarks` |
| SiteHeader | `components.md` | `shell-header-derived`, `shell-mobile-menu` |
| TeamGrid | none | `label-lists-are-lists`, `label-alt-always` |
| TokenGallery | `components.md` | showcase file, exempt from token findings |
| TrustBadges | `components.md` | `label-alt-always` |
| industries/IndustriesHero | `blocks/industries-directory.md` | `shell-safe-areas-and-hero` |
| industries/SectorRow | `blocks/industries-directory.md` | `label-lists-are-lists` |
| JsonLd | none | no visual output; the story shows the markup only |
| PostCard | `blocks/blog-post.md` | `label-alt-always`, `label-heading-order`, `kits-icons-currentcolor` |
| work/CaseBlocks | `blocks/case-study.md` | the switch that renders the others; `label-labelledby-stable-heading` |
| work/CaseChapter | `blocks/case-study.md` | `label-heading-order`, `label-labelledby-stable-heading` |
| work/CaseCredits | `blocks/case-study.md` | `label-lists-are-lists`, `label-labelledby-stable-heading` |
| work/CaseFigure | `blocks/case-study.md` | `kits-case-media-layout`, `label-alt-always`, `kits-media-poster-first` |
| work/CaseHero | `blocks/case-study.md` | `shell-safe-areas-and-hero`, `label-alt-always`, `kits-media-poster-first` |
| work/CaseLoop | `blocks/case-study.md` | `kits-media-poster-first`, `kits-widget-guards` |
| work/CaseMosaic | `blocks/case-study.md` | `kits-case-media-layout`, `label-alt-always` |
| work/CasePair | `blocks/case-study.md` | `kits-case-media-layout`, `label-alt-always` |
| work/CasePoints | `blocks/case-study.md` | `label-lists-are-lists`, `label-heading-order` |
| work/CasePresence | `blocks/case-study.md` | `label-lists-are-lists`, `label-labelledby-stable-heading` |
| work/CaseQuote | `blocks/case-study.md` | `kits-tokens-only` |
| work/CaseRail | `blocks/case-study.md` | `kits-case-media-layout`, `kits-states-on-btn`, `label-lists-are-lists` |
| work/CaseRelated | `blocks/case-study.md` | `label-lists-are-lists`, `label-alt-always`, `label-heading-order` |
| work/CaseScreens | `blocks/case-study.md` | `kits-media-viewer`, `shell-filters-are-toolbars`, `label-alt-always` |
| work/CaseSplit | `blocks/case-study.md` | `kits-case-media-layout`, `label-alt-always` |
| work/CaseStats | `blocks/case-study.md` | `label-lists-are-lists`, `label-labelledby-stable-heading` |
| work/CaseTable | `blocks/case-study.md` | `kits-tokens-only` |
| work/CaseTimeline | `blocks/case-study.md` | `label-lists-are-lists` |
| work/CaseVideo | `blocks/case-study.md` | `kits-media-poster-first`, `kits-widget-guards`, `kits-states-on-btn` |
| work/CaseWall | `blocks/case-study.md` | `kits-case-media-layout`, `label-alt-always` |

Components with no story: none (checked 2026-12-07; `JsonLd` and `PostCard` have stories now). Stories with no spec: CookieBannerShowcase, FaqAccordion, JsonLd, PortableTextRenderer, TeamGrid. The block doc `blocks/blog-post.md` is a page template; `PostCard` is the one story that points to it.
