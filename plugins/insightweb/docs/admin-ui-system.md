# InsightWeb Admin UI System

Status: design and implementation guide for the InsightWeb admin UI pass  
Scope: plugin-owned admin screens only; all CSS must remain scoped to `body.pw-ui` (Dashboard box rules are generated from the same admin layer).

## Intent

InsightWeb is an operational SEO and site-insights console. Its UI should make the current site state, data freshness, next useful action, and supporting evidence legible before exposing dense controls. Prefer compact, consistent surfaces over decorative cards; use available width for data, and use disclosure for secondary configuration.

## Design-system layers

The plugin uses the shared vanilla admin CSS template and InsightWeb extras. Do not create a second token system or hard-code one-off values when a token exists.

1. **Primitives:** grayscale palette, spacing scale, radii, type scale and roles, font families, line heights, weights, focus, motion, shadows, z-index.
2. **Aliases:** surface/text/border/accent/focus, gap/padding/width/control-height aliases, semantic type roles.
3. **Semantic states:** success, error, warning, info, neutral; each has text, background, border and icon colors.
4. **Components:** buttons, icon buttons, tabs, fields, check/radio groups, notices, pills/status, cards/panels, rows, tables, toolbar, pagination, empty/loading/error states, chart primitives, file picker, disclosure.
5. **Layouts:** page shell, header/meta, tab navigation, section stack, 12-column grid, responsive cards, settings form, connection list, table viewport, dashboard widget.

Rules:
- Keep CSS selectors under `body.pw-ui`; never style a generic WordPress selector globally.
- Do not add plugin tokens to the shared template unless every plugin should adopt them.
- Keep `tools/build/vanilla-css/extras/insightweb.admin.css` and `insightweb.admin.layout.css` as source. Regenerate `assets/admin.css` and `assets/dashboard.css` with `python3 tools/build/gen-vanilla-css.py`; do not hand-edit generated output.
- Use the existing 4px spacing rhythm and semantic token names.
- Use one primary action per surface. Secondary actions are neutral; destructive actions use the danger variant.
- Long data and labels wrap or scroll within their own container; never push the page wider.
- Prefer disclosure for advanced/rare settings. Keep required configuration open when missing or when a user is returned to resolve an error.
- Preserve WordPress accessibility semantics: labels, headings, table headers, focus indicators, status/live regions, and native keyboard behavior.

## Component contract

| Component | Required states / behavior |
|---|---|
| Button / icon button | default, hover, focus-visible, pressed, disabled, busy, done, danger; accessible name for icon-only actions |
| Field | label, required/optional marker, control, hint, validation error; input width constrained by container |
| Checkbox / radio / choices | native control, aligned label, visible focus, checked state |
| Tabs / subnav | active/current page, hover, focus; horizontally scroll or wrap without clipping |
| Card / panel / postbox | consistent border, radius, inner padding, header/body separation; no nested card unless hierarchy requires it |
| Status / pill / notice | semantic state color pair; text remains readable without relying on color alone |
| Data table | sortable headers, row actions, empty state, pagination, responsive horizontal viewport; numeric values use tabular figures |
| Connection row | mark + name/description + status + action group; status/actions move below the description at tablet/mobile widths |
| File input / import preview | bounded file control, selected filename, processing status, preview, skipped/error rows, explicit commit action |
| Disclosure | native `details/summary`, clear summary, focus ring, expanded content separated by spacing |
| Chart / metric | labeled metric, comparison period, freshness/source context, accessible text alternative; empty/loading/stale states |
| Loading / empty / error | skeleton or explicit state; explain what is missing and expose a recovery action where possible |

## Global page wireframe

```text
WordPress admin chrome
└─ InsightWeb page gutter
   ├─ Page header
   │  ├─ InsightWeb
   │  └─ Current tab · site/data state · last updated
   ├─ Primary tabs (Overview | Keywords | Settings | extension tabs)
   └─ Active page content
      ├─ Section heading + concise context
      ├─ Primary action / filters
      ├─ Main data surface (cards, rows, chart or table)
      └─ Supporting detail / help / disclosure
```

## Screen wireframes

### Overview

```text
[Header: Overview · site identity · data freshness]
[Period selector] [Refresh / run action]
[Summary metrics: auto-fit cards; consistent value + delta + label]
[Main trend chart                         ] [Priority / next actions]
[Performance or visibility breakdown       ] [Data source status]
[Recent findings / notable changes table]
```

The first viewport answers: what changed, how reliable/current is the data, and what should be inspected next. Do not let six fixed cards force narrow columns; cards auto-fit available width.

### Keywords

```text
[Header: Keywords]
[Search] [Status / intent / source filters] [Import / add]
[Counts / selected filters]
[Keyword table: keyword | intent/source | volume | position/trend | priority | actions]
[Bulk action row] [Pagination / per-page]
```

Keep primary keyword text readable. Secondary metadata can wrap beneath it. Avoid a forced mobile card transformation when the table is more useful as a horizontal viewport.

### Settings

```text
[Header: Settings · configuration state]
[Connections]
  [Service mark + service name/description] [Status] [Connect / Test / actions]
  [Expandable API key / credentials section]
[Custom integrations]
  [Integration summary] [Edit / test / remove]
[Brand logos / source identity]
[Jobs / schedules / run history]
[Import / export and data management]
```

Configuration sections should have predictable headings and compact spacing. Credentials stay in their own disclosure, not in the service description column.

### Import

```text
[Header: Import]
[Data type selector]
[File picker] OR [Paste data]
[Client-side parse status]
[Preview: first rows + interpretation]
[Skipped rows / validation messages]
[Explicit Import button] [Cancel / reset]
```

Preview precedes persistence. Errors identify the row/field and the next recovery step.

### Keywords / Pages / Links / Clarity / Server checks

```text
[Header: report title + date/source context]
[Search/filter toolbar] [Export / refresh]
[Summary figures, only when meaningful]
[Scrollable table with consistent header, row, status and action styles]
[Empty / stale / partial / unavailable state]
[Pagination]
```

Each report uses the same table contract; report-specific columns are not standardized away.

### Checklist / Skills / Help / More

```text
[Header + short purpose]
[Grouped task or resource rows]
[Completion / availability state]
[Primary action]
[Secondary detail in disclosure or side panel]
```

Use the same section, row, status and action primitives rather than custom card styling per screen.

## Responsive layout rules

- **Wide desktop:** page content uses the available WordPress content width with a consistent gutter; charts and secondary panels may share a grid.
- **Desktop / narrow admin viewport (<= 1100px):** connection status and actions stack below the service description; cards auto-fit; controls wrap; tables remain in a bounded horizontal viewport.
- **WordPress mobile breakpoint (<= 782px):** page gutters tighten; connection row uses mark + main followed by status/actions; field labels stack; cards use two columns where viable.
- **Small mobile (<= 420px):** cards become one column; action groups wrap; no fixed-width form control or filename can cause horizontal page overflow.
- **At every width:** no clipped page title, no overlap between tabs and header, no arbitrary sticky final table column, no forced page-wide overflow.

## Visual QA checklist

- Compare Overview, Keywords, Settings → Connections, Settings → Import, custom integrations, and each report table at 1440, 1280, 1024, 782, 430 and 375 CSS px.
- Verify the WordPress left admin menu expanded/collapsed and browser zoom at 200%.
- Check default, hover, focus-visible, disabled, busy, success, warning, error, empty, loading, stale and partial states.
- Confirm API-key disclosure keyboard operation and missing-key auto-open behavior.
- Confirm file input, preview and table overflow are contained.
- Check headings and labels, focus visibility, contrast, touch targets and reduced-motion behavior.
- Run `python3 tools/build/gen-vanilla-css.py --check`, the InsightWeb PHP test suite, and the full Kits Suite CI before merging.
- Do not mark the visual pass complete until rendered screenshots have been reviewed; CSS source inspection alone is not visual verification.


## Semantic tokens and component styling

The generated CSS already defines the primitive palette, 4px spacing, typography roles, radii, control heights, widths and accessible semantic state colors. This extension adds component aliases mapped to those tokens; it does not create a second token scale.

- Token aliases: state success/error/warning/info/neutral foreground, background, border and icon; stroke, radius, icon size, hit area, component/layout gap and content/control width.
- Color hierarchy: semantic state colors differentiate status, but each state must also retain a visible label or icon.
- Type hierarchy: display/title/heading/subheading/strong label/body/meta/caption/code roles are reused for page titles, content blocks and table primary/meta values.
- Components: buttons and icon buttons; pills, tags, chips and labels; status/state; tabs, subnav and menus; title/content blocks; table cells and row actions; notices, import feedback, empty/loading/error and progress.
- Table behavior: primary values use strong label type, metadata is muted, numeric data uses tabular figures and right alignment, row actions wrap, and scrolling remains within the table viewport.
- Import/failure states: info while parsing, success on completion, warning for partial/skipped rows, error for validation or transport failure. Pair each state with a message and recovery/retry action when available.
- Interaction motion: color/border/background transitions, restrained pressed feedback, optional skeleton shimmer and progress animation. Reduced-motion preferences disable animation and transitions.

## PHP component mapping

| PHP surface | Shared CSS contract |
|---|---|
| admin/header.php and admin/tab-nav.php | .insightweb-head, .insightweb-tabs, WordPress .nav-tab-wrapper/.nav-tab |
| admin/settings-ui/connections.php | .insightweb-row, __main, __status, __actions, __keys; responsive status/action placement |
| admin/settings-ui/keys.php | .insightweb-keyrow, .insightweb-key-input, .insightweb-actions, .insightweb-btn |
| Status/action helpers | .insightweb-pill, .insightweb-status, .insightweb-state, .insightweb-btn, .insightweb-act, .insightweb-ibtn |
| WordPress list tables/custom tables | .wp-list-table, .insightweb-table, .insightweb-table-wrap, .insightweb-toolbar |
| Import/file forms | .insightweb-field, .insightweb-import-state, .insightweb-feedback, .insightweb-empty-state |

The title-block/content-block classes are reusable PHP template contracts; the CSS does not add wrapper markup to existing screens automatically.


Implementation note: the PHP helpers use BEM modifiers such as `insightweb-status--success/error/warning/info/neutral`, `insightweb-pill--count/choice/tag/brand`, and `insightweb-btn--primary/danger/done/sm/lg`. The component extension explicitly maps these existing modifiers to semantic tokens. The existing `.insightweb-state` is a full-width feedback panel, not an inline status; its established layout is preserved.
