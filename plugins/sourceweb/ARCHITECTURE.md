# SourceWeb: how it is organised

## What SourceWeb is for (owner, 26 Nov 2026)

1. **Source** things,
2. **from** defined origins, by any method: feeds (RSS, Atom, Google News), keyword and press searches, APIs (GDELT, Openverse, DOI, Google Places), pages the site fetches itself, social posts, a link added by hand, or a keyword pushed by another plugin (the action `sourceweb_push_keywords`). Keywords are one method among these, not the model,
3. **via** workers,
4. **within** a defined guardrail or perimeter (what is in scope, what is allowed),
5. **to** a dedicated place, chosen in settings: a plugin (DirectoryWeb, Resources, any plugin that registers), a workflow (automation, webhook, queue, worker job), an AI generator, stats, research, a picture gallery, reviews, and so on, and
6. **enhance** them to fit in, **for that place**: what fits a directory listing is not what fits a gallery or a stats feed, so each place declares its own enhancements. Enhancement comes after routing, not before.

Everything in `includes/` serves one of those six steps, and `includes/` is grouped that way (the load order in `sourceweb.php` is unchanged; hooks and tab order depend on it).

| Step | Folders |
|---|---|
| 1 and 2. Source, from origins | `sources/` (feeds, hosts, icons, site-fetched pages), `keywords/` (one search method: terms, press queries, pushed candidates). Other methods (APIs, manual link, social) live with their worker or screen today and should be listed as source types |
| 3. Via workers | `workers/` (registry, tick, relay, ingest) |
| 4. Within a guardrail | `rules/` (relevance, auto-review, section rules), `review/` (what a person still decides), `ai/` (the models behind relevance) |
| 5. To dedicated outputs | no folder of its own yet: the routing is spread over `workers/ingest.php`, `rules/` (section rules) and `output/content-helpers.php` (section lists) |
| 6. Enhance, for the place | `enhance/` (today one set for every place; it should become per place): summaries (rules, rewrite), titles, attribution, images, Library PDFs, issuer, research citation; `enhance/directory/`: directory enrichment |
| Around all steps | `admin/`, `rest/` (screens and routes), `lifecycle/` (migrations, uninstall), `compat/` |

## The pipeline model: small standard blocks

The six steps are built from a few standard operations, each a plain function that takes an item and returns a result, so any step can use any of them and a place can choose its own mix.

| Block | Meaning | Where it shows up today |
|---|---|---|
| **Boolean test** (`and`, `or`, `not`, `in`, `matches`, `>=`) | A yes or no about an item or a value. Every guardrail and every route is one or a combination | Keyword check, blocked publishers, "not News" reasons, section rules, auto-review and auto-resolve rules |
| **Route** | Choose the place from the item and the settings | Hard-coded content type in ingest |
| **Enhance** (per place) | Make the item fit its place | Summary rules and rewrite, titles, attribution, images, directory enrichment |
| **Eval** | Score or judge an item or a result, giving a number and a pass or fail with a reason | The relevance gate; the Rejected log records the reason |
| **Upscale** | Raise quality: a better summary, a larger or cleaner picture, more complete facts | Summary rewrite, CC0 image fetch, directory enrichment |
| **Open loop** | Send an item out and do not wait for a result | Publishing a draft; a worker run |
| **Closed loop** | The result comes back and changes the next run: a review decision, an eval score, a stats figure adjusts a source's trust, a keyword's weight or a rule | Per-keyword stats (which search brought each item in), the trust order, auto-resolve rules learned from review. Not yet joined into one loop |

Rules for these blocks: they are pure where possible (no WordPress call) so they can be tested alone; every decision records its reason; a place may list which blocks run for it and in what order; a closed loop never changes stored data on its own, it proposes and a person or a rule approves.

## The flow

```
sources ──> workers ──> rules ──> review ──> enrichment / output
 (what)      (who,       (is it     (a person    (directory facts,
              arrival)    wanted?)   decides)     what the site shows)
                 ▲                                     │
 keywords ───────┘  (search terms in, SEO stats out)   ▼
                                              admin + rest (screens, routes)
```

| Folder | Purpose | Takes in | Puts out |
|---|---|---|---|
| `sources/` | The lists the workers fetch: feeds, publishers, hosts, their icons, the policy over them, opportunity pages the site fetches itself | The Sources and Press screens, the `sourceweb_starter_sources` filter | Option `sourceweb_sources`; the lists the workers read over REST |
| `workers/` | The Python workers (repo `sourceweb-workers`): their registry, status, the 15-minute tick that keeps GitHub's late schedules on time, the relay for publishers that block GitHub, and **ingest**, the endpoint where items arrive | Worker POSTs (`sourceweb/v1/*`), hPanel cron, WP-CLI | New items as drafts; run records; worker status |
| `rules/` | The gate: relevance (is it about the site's subject? an Include word, a Context word when that list has words, no Exclude word), auto-review (places only through the filter `sourceweb_title_places`), auto-resolve of queued values (generic address, postal code, phone, social, website and email rules), section rules, same-story grouping | An ingested item or a queued value | Accept, hold for review, or reject, each with a logged reason |
| `review/` | The To review queue: everything that came in automatically and still needs a person | Items the rules held | A decision: publish, edit or reject |
| `enhance/` | Making an item fit in. **Summarising is enhancement:** the summary rules and the rewrite pass. Also sentence-case titles, attribution and source row, CC0 images, Library PDFs, issuer label, research citation. `enhance/directory/` is directory enrichment: what the directory worker found for a listing, review of changes, clean-up proposals, the listing-page output | Items that passed the gate; worker results per listing | Final summary, title, image, credit; listing field changes with provenance |
| `keywords/` | SourceWeb's own keyword table (`keyword-store.php`, `{prefix}sourceweb_keywords`) and its screens, pushed keyword candidates, routing on approval, per-keyword stats, suggestions, the keyword results report | Pushed candidates, owner approvals | Keyword lists for the workers; stats |
| `ai/` | AI provider keys and icons for the workers' relevance and summary passes | Pasted keys | Provider and mode per worker |
| `compat/` | Which content type plays which role (`post-type-roles.php`) | Every feature | The `sourceweb_post_type_roles` filter |

## Search data (optional handshake)

SourceWeb has no search data of its own and calls no other plugin. A plugin that has search figures (a Search Console importer, an SEO plugin, a script) answers WordPress filters; SourceWeb asks them. Nothing is required: with no provider no column, sort or field below exists and nothing else changes. The shape is the same as how an SEO plugin hooks another plugin's filters.

Code: `includes/integrations/search-model.php` (pure: cleaning, path rule, CSV parser) and `search-data.php` (the filters' callers, the Manual import, the Settings section).

**Windows.** `'28d'` is the last 28 days and `'3m'` the last 90 days. Any other value means `'28d'`. A provider may leave a window empty.

**Path rule.** A page is its path: the address without scheme, host, query or fragment, with a leading slash (`/news/a-story/`). A trailing slash is kept as the permalink has it, but matching ignores it. SourceWeb sends paths it took from `get_permalink()`.

**Keyword rule.** A keyword is the normal form of `sourceweb_kw_norm()`: lower case, dots and apostrophes dropped, other punctuation as one space, plural s folded on English words of four letters or more that are not on a short exception list.

| Filter | Arguments | Answer |
| --- | --- | --- |
| `sourceweb_search_providers` | `array $providers` (empty) | Add `[ 'id' => 'my-tool', 'label' => 'My tool' ]` for each provider that is ready. Not ready means do not add it. |
| `sourceweb_search_page_metrics` | `array $metrics`, `string[] $paths`, `string $window` | Return `$metrics` with `path => [ 'impressions' => int, 'clicks' => int ]` added for the paths you have. |
| `sourceweb_search_keyword_metrics` | `array $metrics`, `string[] $norms`, `string $window` | Return `$metrics` with `norm => [ 'impressions' => int, 'clicks' => int, 'position' => float ]` added. |
| `sourceweb_search_demand_terms` | `?array $terms` | (Existing, for suggestions.) Add rows `q`, `impr`, `clicks`, `pos`, `brand`, `rising`. |

Rules for a provider: list yourself in `sourceweb_search_providers` only while your data is ready; **add** rows, never replace the array and never remove another provider's rows; leave out a path or keyword you have no figure for (a missing row is shown as a dash, a row of zeros means zero); do your own caching. SourceWeb casts every figure on receipt (whole numbers at 0 or more, positions as decimals from 0 to 1000), keeps only the paths and keywords it asked for, ignores rows that are not arrays, and never uses an answer as HTML (labels are plain text).

**Merging.** The filters are chained: each callback receives what the earlier ones gave. The convention is "add only what is missing", so the provider that runs first (lower priority number, default 10) wins per path and per keyword. The built-in Manual import is registered at priority 100 and only fills gaps, so a live provider always wins over pasted rows. `sourceweb_search_providers` lists every provider in the same order, and Settings, Search data shows them ("Search data: provided by ...", or "none connected").

**What shows when a provider answers.** Sources: a "Search value" column (impressions and clicks of the host's published items' pages, 28 days and 3 months; REST `sources` rows `search`, `impr`, `impr3`, the `search` sort and `searchData`; kept in the hourly host stats transient, which is dropped when the manual import changes). Keyword results report: keyword impressions (28 days) and page impressions and clicks (28 days and 3 months), sortable. Keywords list (REST `keywords`): `impr` and its sort. Keyword suggestions read `sourceweb_search_demand_terms` as before.

**Manual import.** Settings, Search data (administrators, `manage_options`; admin-post handlers `sourceweb_search_import` and `sourceweb_search_clear`, each with capability and nonce; a file goes through `wp_handle_upload()`, is read and deleted at once). CSV, UTF-8, comma separated, first row is the headers, in any order, nothing extra:

- Pages: `path,impressions,clicks,window`. `path` starts with `/` or is a web address (the path is kept). Example: `/news/a-story/,1200,34,28d`.
- Keywords: `keyword,impressions,clicks,position,window`. Example: `example phrase,900,21,7.4,28d`. The keyword is stored in its normal form.
- `impressions` and `clicks` are whole numbers (clicks not above impressions), `position` is 0 to 1000 (it may have decimals), `window` is `28d` or `3m`, and a page or keyword appears once per window.
- At most 5,000 rows and 1 MB. One bad row refuses the whole file with its row number; nothing is partly imported. An import replaces what was stored for that kind (pages or keywords); Clear deletes both. Stored in the option `sourceweb_search_manual` (autoload off), and deleted on uninstall when the data-delete switch is on.

**Example provider** (the whole of a small adapter, in another plugin or a theme's `functions.php`):

```php
add_filter( 'sourceweb_search_providers', function ( $providers ) {
	if ( my_tool_has_data() ) {
		$providers[] = array( 'id' => 'my-tool', 'label' => 'My tool' );
	}
	return $providers;
} );
add_filter( 'sourceweb_search_page_metrics', function ( $metrics, $paths, $window ) {
	foreach ( my_tool_pages( $paths, '3m' === $window ? 90 : 28 ) as $path => $row ) { // $row: impressions, clicks
		if ( ! isset( $metrics[ $path ] ) ) {
			$metrics[ $path ] = array( 'impressions' => (int) $row['impressions'], 'clicks' => (int) $row['clicks'] );
		}
	}
	return $metrics;
}, 10, 3 );
add_filter( 'sourceweb_search_keyword_metrics', function ( $metrics, $norms, $window ) {
	// the same, with 'position' => (float) $row['position']
	return $metrics;
}, 10, 3 );
```

## Rules this layout keeps

- A file belongs to the folder of the thing it is **for**, not of the screen that shows it. The screen part of a feature is `admin/` or `rest/`; its model and logic stay with the feature.
- `*-model.php` files are pure (no WordPress calls) so `tests/run.php` can load them alone. Keep new logic pure where it can be.
- Every stored name is `sourceweb_*` (options, meta, hooks, cron events, the `sourceweb/v1` routes). There is no migration from earlier names.

## Still scattered (next steps, not done)

- **Summaries in ingest.** `workers/ingest.php` still trims the summary to whole sentences, strips the legal-review flag and checks the section minimum while an item arrives. That is enhancement: move it to `enhance/` and have ingest call it.
- **Step 5 has no home.** Where an item goes should be one `outputs/` folder with a registry of destinations. A destination has a kind (content type, plugin, or workflow), a label, a test for "is it available", and a handler that takes the finished item. Settings choose which kind of item goes to which destination; today's routing is the default. Adding a destination (another plugin, a webhook, a workflow) touches one registration, not the intake. Today the routing is spread across the three files above and assumes a content type.
- **Step 1 has no list of source types.** Feed, keyword search, API, site-fetched page, manual link, social and pushed candidate are handled in different places. A source-type registry (type, label, which worker or screen runs it) would let Sources show them all in one place.
- Names: `sourcing-*`, `sourceweb-*` and plain names mix inside folders; `sourcing-basics.php` is loaded first and used everywhere.
- `rest/pages.php` is now the route list; the callbacks are split into `rest/workers.php`, `sources.php`, `keywords.php` and `rules.php`. Moving each next to its model is still open.
- `rules/` and `keywords/` each hold a model, an admin file and a WP side with overlapping helpers; they could share one small settings layer.
- The workers repo (`sourceweb-workers`) is separate. `workers/workers-registry.php` mirrors its workflow list by hand and can drift; a generated registry would remove that.

## Information architecture today, against the six steps (26 Nov 2026)


**Menu:** Overview, To review, Enrichment review, then nine tabs of one page: Sources, Keywords, Rules, AI models, Workers, Rejected, Relay log, Change log, Settings. Twelve items, flat.

| Screen | Sections inside it | Steps it really serves |
|---|---|---|
| Overview | Pipeline and trends, Worker runs, Reports, Commands | all (monitoring) |
| To review | To review list, Add by link, Proposed details, Listing details | 4 (a person decides); **Add by link is step 1** |
| Enrichment review | Waiting values per listing, Listing details | 6 (review of an enhancement) |
| Sources | Sources (hosts), Feeds (per host) | 1 and 2 |
| Keywords | Keyword check, Press discovery, Test a headline, the keyword list (Roles, Categories, Sections), Search suggestions, Auto-approve rules | 2 (what to look for), 4 (keyword check is a gate), plus pushed candidates |
| Rules | Section rules (allowed categories and tags per content type), Tag rules, Summary rules, Directory enrichment (field rules, trust order), Review-queue rules | **4, 5 and 6 in one tab** |
| AI models | At a glance, Daily caps, Keys by group, Keys, Used by, Keys overview | infrastructure for 4 (relevance) and 6 (summaries, enrichment) |
| Workers | Workers, Run now log, Keys | 3 (its Keys block repeats AI models) |
| Rejected / Relay log / Change log | read-only reports | 4 / 3 / all |
| Settings | Workers use these lists, Directory enrichment live cap, Social posts, Connected services, Backfill, links to the other screens | 3, 6, **5 (Social posts is a destination)**, and a drawer of leftovers |

### What does not fit

1. **Rules mixes three steps.** Section rules decide where an item lands (step 5), Summary rules and Directory enrichment shape it (step 6), Review-queue rules and Tag rules guard it (step 4). Someone changing how summaries read must open the same tab as someone changing what is rejected.
2. **Settings is a drawer.** It holds one switch for workers, one cap for enrichment, a destination (Social posts), connected services and Backfill. None belongs to "settings of the plugin" except Backfill-style switches.
3. **Step 5 has no screen.** Destinations appear only as "Section rules" and as the Social posts switch, and the code assumes every destination is a content type. There is nowhere to see or choose where each kind of item goes, or to add a plugin or a workflow as a destination.
4. **Reports are scattered.** Rejected (the guardrail's output) and Relay log (the workers' output) are top-level tabs beside settings, and the Overview has a fourth reports block.
5. **Two review screens** (To review, Enrichment review) do one job for two kinds of item.
6. **Add by link** (a manual source) is inside To review.
7. **Keywords** is both a sourcing list and an SEO tool (pushed suggestions, headline test).
8. **Keys appear twice** (AI models and Workers).
9. **Twelve flat items** with no grouping by what the person is doing.

### Proposed layout (one place per step)

| Tab | Holds | Moves from |
|---|---|---|
| Overview | Pipeline, worker runs, what needs attention | as now |
| Sources (1, 2) | Every source type in one list: hosts and feeds, keyword and press searches, APIs, site-fetched pages, social, **Add by link**, pushes from other plugins | Sources, Keywords, To review, Settings |
| Workers (3) | Workers, runs, relay and its log, the "workers use these lists" switch, worker keys | Workers, Relay log, Settings |
| Guardrails (4) | Keyword check, Review-queue rules, Tag rules, Rejected log, relevance model choice | Keywords, Rules, Rejected |
| Outputs (5) | Each destination, whether a content type, a plugin or a workflow, with its section rules and allowed categories and tags; which kind of item goes where | Rules (Section rules), Settings (Social posts) |
| Enhance (6) | Summary rules, titles, images, Directory enrichment rules, trust order, live cap | Rules, Settings |
| Review | One queue for items and enrichment values, filter by kind | To review, Enrichment review |
| Settings and logs | Backfill, connected services, AI keys and caps, change log | Settings, AI models, Change log |

Eight items instead of twelve, and each answers one question: what do we look for, who fetches, what is allowed, where does it go, how is it improved, what needs a person.

### What stays put

