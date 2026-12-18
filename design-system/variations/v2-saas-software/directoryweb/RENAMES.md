# DirectoryWeb: renames (1 Dec 2026)

Files and functions renamed to the layout in `design-system/variations/v2-saas-software/NAMING.md`. Nothing stored or seen from outside changed: hook names, option/transient/meta keys, REST routes, admin-post actions, nonce actions, cron hooks, CSS classes and ids, post types, the `page=` values and block names are as before.

DirectoryWeb has no `tab=` values: each page has its own `page=` (`directoryweb`, `directoryweb-settings`, `directoryweb-types`, …). The page files are named after the screen slug of `directoryweb_ui_screens()` / `directoryweb_ui_url()` (dashboard, listings, types, schema, forms, claims, transfer, skills, settings) and Place intros (`place-intros`). Types, Schema & Fields, Form Integrations and Place intros sit under the Setup tab of the tab strip.

## Files

Paths are from `plugins/directoryweb/`.

| Old path | New path |
|---|---|
| `admin/pages/main-page.php` | `admin/pages/dashboard.php` (Dashboard); split out: `admin/pages/settings.php` (Settings), `admin/screen.php` (`directoryweb_ui_page()`, `directoryweb_missing_page()`), the Skills page callback into `admin/pages/skills.php` |
| `admin/pages/skills-page.php` | `admin/pages/skills.php` |
| `admin/pages/skills-entries.php` | `admin/sections/skills/entries.php` |
| `admin/pages/skills-own.php` | `admin/sections/skills/own.php` |
| `admin/pages/setup.php` | `admin/setup-forms.php` (the Setup frame, notice, form helpers, save and download handlers); split out: `admin/pages/types.php`, `admin/pages/schema.php`, `admin/pages/forms.php`, `admin/pages/transfer.php`, and the Claims list into `admin/pages/claims.php` |
| `includes/directory/place-intros.php` (the admin screen part) | `admin/pages/place-intros.php` (the store, the page text and WP-CLI stay in `includes/directory/place-intros.php`) |
| `admin/views/components.php` | `admin/components.php` |
| `admin/views/screen-model.php` | `includes/rest/routes-model.php` (pure logic used by the REST routes, the counts and the Claims list; not one page's view model) |
| `admin/dashboard/widget.php` | `admin/widgets/overview.php` |
| `admin/dashboard/parts.php` | `admin/widgets/overview-figures.php` |
| `includes/cron/dashboard-counts.php` | `includes/dashboard-counts.php` (alone in its folder) |
| `includes/claims/native.php` | `includes/claims/built-in-form.php` |
| `includes/claims/native-mail.php` | `includes/claims/emails.php` |
| `includes/claims/page.php` | `includes/claims/claim-page.php` |
| (new) | `includes/deprecated.php` (old names kept for callers outside the plugin) |

Folders removed: `admin/views/`, `admin/dashboard/`, `includes/cron/`.

## Functions

| Old function | New function | Note |
|---|---|---|
| `directoryweb_dashboard_page()` | `directoryweb_page_dashboard()` | |
| `directoryweb_dashboard_native_page()` | `directoryweb_page_dashboard()` | merged into the page callback |
| `directoryweb_settings_page()` | `directoryweb_page_settings()` | |
| `directoryweb_settings_native_page()` | `directoryweb_page_settings()` | merged into the page callback |
| `directoryweb_claim_status_card()` | `directoryweb_section_settings_claim_status()` | alias kept |
| `directoryweb_skills_page()` | `directoryweb_page_skills()` | |
| `directoryweb_skills_render()` | `directoryweb_page_skills()` | merged into the page callback |
| `directoryweb_skills_add_form()` | `directoryweb_section_skills_own()` | |
| `directoryweb_listings_page()` | `directoryweb_page_listings()` | |
| `directoryweb_claims_screen()` | `directoryweb_page_claims()` | |
| `directoryweb_claim_review_screen()` | `directoryweb_section_claims_review()` | alias kept |
| `directoryweb_native_claims_list()` | `directoryweb_section_claims_list()` | |
| `directoryweb_native_types_form()` | `directoryweb_page_types()` | |
| `directoryweb_native_schema_form()` | `directoryweb_page_schema()` | |
| `directoryweb_native_presets_library()` | `directoryweb_section_schema_presets()` | |
| `directoryweb_native_forms_form()` | `directoryweb_page_forms()` | |
| `directoryweb_native_transfer()` | `directoryweb_page_transfer()` | |
| `directoryweb_native_report()` | `directoryweb_section_transfer_report()` | |
| `directoryweb_place_intros_page()` | `directoryweb_page_place_intros()` | |
| `directoryweb_place_intros_list()` | `directoryweb_section_place_intros_list()` | |
| `directoryweb_place_intro_form()` | `directoryweb_section_place_intros_form()` | |
| (anonymous closure in the dashboard widget) | `directoryweb_widget_overview()` | |

Not renamed: components (`directoryweb_btn()`, `directoryweb_pill()`, `directoryweb_dash_cards()` and the rest), and helpers that draw no page or section (`directoryweb_native_screen()`, `directoryweb_native_flash()`, `directoryweb_native_back()`, `directoryweb_native_form_open()`, the `*_save()` functions, `directoryweb_ui_*()`, `directoryweb_missing_page()`).
