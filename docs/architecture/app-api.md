# App API

The two read-only routes the LezWatch.TV companion app (the PWA, `LezWatch/pwa`) loads at start-up: a catalogue of every published show (with the episodes airing this week), and where each show streams.

The contract is owned by the app: `docs/api/app-catalogue-v1.md` in [LezWatch/pwa](https://github.com/LezWatch/pwa). The app also ships a checker, `tests/Support/AppCatalogueContract.php`, which validates a response against that document. When this page and the contract disagree, the contract wins.

## Routes

| Route | Body |
|---|---|
| `GET /wp-json/lwtv/v2/app/catalogue` | `terms` (tropes, genres, formats, countries, stations, each only the terms a returned show uses), `shows` (sorted by id) and `airing` (episodes airing today through the next 7 days, sorted by `airs_at`; see [Airing](#airing)) |
| `GET /wp-json/lwtv/v2/app/availability` | `attribution`, `services`, `providers`, `regions` and `shows` (show id, then region, then offer type, then provider ids) |

Both are public and carry `Cache-Control: public, max-age=3600`. Every response starts with the envelope: `schema_version` (`1`), `generated_at` (UTC, `Y-m-d\TH:i:s\Z`) and `data_version`.

**Privacy: the only parameter is `schema`.** Missing or `1` serves v1; anything else is a 400 `rest_invalid_param`. Nothing about the request (who, what, where) is read, stored or logged beyond what WordPress already logs.

Conventions the builders enforce: missing values are `null` (never `""`, `0` or `false`); ids are integers and dictionary keys are those ids as strings; an empty dictionary encodes as `{}`, never `[]`; text is plain UTF-8 with entities decoded.

## Code

`plugins/lwtv-plugin/php/rest-api/class-app-json.php` (`LWTV\Rest_API\App_JSON`) is the WordPress glue: routes, queries, cache, invalidation and raw serving. The shaping lives in pure classes in `rest-api/build/`, unit-tested without WordPress (`tests/unit/Rest_API/`).

| Class | Owns |
|---|---|
| `App_Envelope` | The envelope, `data_version`, and plain-text helpers |
| `App_Show_Record` | One show in contract field order: `added` (ISO 8601 UTC or null), terms to ids, `trigger`, `star`, `queer_death`, score rounding, years, similar ids as ints, `we_love` (`'on'` only) and `seasons` (positive int or null) |
| `App_Catalogue` | Records sorted by id, similar ids that point at no catalogue show dropped, the used-terms-only dictionaries, and the `airing` list passed through. Dictionary entries are `{ slug, name }`; trope entries add `category` (`good`, `bad`, `maybe`, `ploy` or `na`, from `Trope_Category_Store::map()`, the same resolution the show score uses; a trope missing from the map is `na`). See [Trope categories](#trope-categories) |
| `App_Airing` | The `airing` list from the stored TVMaze episodes (see [Airing](#airing)), and `seconds_to_midnight()` for the catalogue cache lifetime |
| `Service_Map` | Provider-to-service grouping (see [Grouping](#grouping-providers-into-services)) |
| `App_Availability` | Stored provider meta compacted into ids, with provider, service and region dictionaries; empty types, regions and shows left out; ranks each region's services by streamable shows (`flatrate`, `free`, `ads` only) |
| `Service_Report` | Rows for the [Streaming Services page](#streaming-services-page), read from the decoded availability payload |

Each region's `services` list is uncapped: every service with at least one streamable show there, ranked by LWTV show count. The app truncates it for its A1 grid.

Password-protected shows are excluded from both routes. `year_end` is `null` while a show is on air (and when the finish is `current` or unknown), even if a finish year is stored.

Show `added` is the post's `post_date_gmt` (WordPress sets it on first publish, so it means "reached LezWatch.TV"), in the envelope's `Y-m-d\TH:i:s\Z` format. A zero or unreadable date is `null`. It is not `post_modified_gmt`, which every edit changes. Added in 8.1.6 for the app's "Recently added" order (lwtv-underscores#828, LezWatch/pwa#160); still schema 1, and the field changing every record changed `data_version` with it. It needs no `CATALOGUE_META` entry: changing the date is a post save, which already flushes both caches.

Show `trigger` uses the same lookup as `Theme\Content_Warning` (the `lez_triggers` term slug, else `lezshows_triggerwarning`, through `Trigger_Warning::normalize()`, `none` as `null`). `viewer_score` (1 to 5, two places) and `viewer_votes` come from `lezshows_viewer_score` and `lezshows_viewer_votes`, which `Schedulers\Viewer_Score_Task` writes weekly from the PWA's ratings (#757). Both are `null` below the **Minimum viewer ratings** setting, or if either is missing. The low/high split and the controversial flag are stored too, for editors, and never reach the catalogue. See [the viewer score spec](../superpowers/specs/2026-12-18-viewer-score-ingest-design.md).

## Airing

`airing` feeds the app's "On air this week" list. Each entry is one episode:

| Field | Value |
|---|---|
| `show_id` | A catalogue `shows[].id` |
| `airs_at` | UTC, `Y-m-d\TH:i:s\Z` |
| `air_date` | `Y-m-d`, the date in the show's timezone (TVMaze `airdate`). The phone places all-day entries by this, because their UTC instant can fall on the previous day in the viewer's zone |
| `season`, `episode` | Integers, or `null` |
| `episode_title` | Plain text, or `null` (empty and TVMaze's `TBA` placeholder are `null`) |
| `all_day` | `true` when TVMaze has no airtime **or** the show is a web channel (streaming) release. `airs_at` is then 00:00 on `air_date` in the show's timezone, in UTC |
| `all_day_reason` | Why an entry is all-day: `"streaming"` for a web channel release (even one with no airtime), `"no_time"` when a broadcast episode has no airtime, `null` when `all_day` is `false`. Added in 8.4.1 (#947); older phones ignore it, and the app reads a missing field as unknown |

TVMaze's times for streaming drops are made up (a batch at the same hour), so a web channel episode is all-day even when TVMaze gives it a time. The show's timezone is `lezshows_tvmaze_timezone`, else TVMaze's network or web channel country timezone, else `LWTV_TIMEZONE`.

The window is today plus the next 7 days in `LWTV_TIMEZONE`, worked out when the catalogue is built: timed entries by `airs_at` (today 00:00 to eight days later), all-day entries by `air_date` (today's date to seven days ahead), because a London or Sydney drop's local midnight is the evening before in New York. Nothing is filtered by station or country; the phone adds "Also on [service]" from availability. Entries are sorted by `airs_at`, then show, season and episode.

**Where it comes from.** The ICS (`wp-content/uploads/tvmaze.ics`) has no show id, no web channel and no way to tell a real airtime from a filled-in one, so after each download `Calendar\Airing::refresh()` (run by `wp lwtv generate tvmaze` and the daily run) looks every episode from yesterday to ten days ahead up at TVMaze's `/episodes/<id>?embed=show`, normalizes it (`Calendar\Build\Airing_Episode`), and stores the rows in the option `lwtv_app_airing` (not autoloaded, read and written through `_Helpers\Uncached_Option`, because the refresh runs in CLI; see [caching.md](caching.md#cli-and-web-cache-tiers)). Each lookup is cached in `lwtv_tvmaze_episode_<id>` for 20 hours, so a daily run fetches fresh titles and times but one run never asks twice; uncached calls are spaced half a second apart for TVMaze's rate limit. A failed lookup is skipped and retried the next day, never filled in from the ICS. After three outage-shaped failures in a row (no response, or a 5xx) the run stops calling TVMaze and counts the rest as failed, so an outage can't add a timeout per episode to the daily cron. If every lookup fails, the stored list is kept. The refresh then flushes the catalogue. On production that CLI flush can't reach the Redis copy web requests read, so the catalogue also stores the option's `refreshed` stamp beside itself (`lwtv_app_catalogue_v1_airing`) and rebuilds when the stored stamp has moved on. It runs whenever an ICS file exists, even when that day's download failed, and a failure only warns.

**Matching.** The catalogue build matches each stored episode by TVMaze show id against `lezshows_tvmaze_id` (the lowest post id wins a shared id), then falls back to the ICS show name through `Calendar\Names::resolve()`, the calendar page's lookup. Episodes that match no catalogue show are dropped. Binge drops stay one entry per episode.

## data_version

`data_version` is the first 12 hex characters of the md5 of the JSON body, **excluding** `generated_at` (and the other envelope fields). It is deliberately not `MAX(post_modified)`: the watch-provider refresh and score recalculation write post meta and never touch `post_modified`, so a modified-date version would stay put while the data changed. Hashing the payload changes exactly when the app would see different data, and not when only the clock moved.

## Cache

| Transient | Holds |
|---|---|
| `lwtv_app_catalogue_v1` | The encoded catalogue JSON string |
| `lwtv_app_catalogue_v1_airing` | The airing `refreshed` stamp the cached catalogue was built from; a mismatch rebuilds it |
| `lwtv_tvmaze_episode_<id>` | One resolved TVMaze episode for [airing](#airing), 20 hours |
| `lwtv_app_availability_v1` | The encoded availability JSON string |

Both last 24 hours (`DAY_IN_SECONDS`) and go through `lwtv_plugin()->get_transient()` / `set_transient()`. The catalogue ends at the next midnight in `LWTV_TIMEZONE` if that comes sooner, so a cold rebuild moves the `airing` window on.

**The transient holds the encoded string, not an array.** On a real HTTP request, `rest_pre_serve_request` echoes that string untouched, so a hit costs no decode and no re-encode. Consequence, on purpose: core's `_fields`, `_pretty` and `_envelope` are ignored on these routes. A `rest_do_request()` call (internal use, tests) is not an HTTP request, so it gets the decoded object instead, with empty dictionaries still `{}`.

### Invalidation

A flush deletes the transient immediately and again on `shutdown`. The second delete means a long batch (an import, a bulk recalculation) cannot leave a cache that a mid-batch request rebuilt from half-updated data. Each transient is flushed at most once per request.

| Event | Flushes |
|---|---|
| Save, trash, untrash or delete of a show | Both |
| Term created, edited or deleted in a catalogue taxonomy (`lez_formats`, `lez_country`, `lez_stations`, `lez_genres`, `lez_tropes`, `lez_triggers`, `lez_stars`) | Catalogue |
| Term created, edited or deleted in `lez_watch_urls` | Availability |
| Meta added, updated or deleted on a show for `lezshows_the_score`, `lezshows_on_air`, `lezshows_triggerwarning`, `lezshows_similar_shows`, `lezshows_tmdb_id`, `lezshows_worthit_show_we_love`, `lezshows_seasons` and the three Airdates keys | Catalogue |
| Meta written for the watch-provider data key (`Watch_Providers_Task::META_DATA`) | Availability |
| Term meta added, updated or deleted for `lez_termsmeta_trope_category` (a trope's category, from the trope screen, WP-CLI or `wp lwtv migrate tropecategories`) | Catalogue |
| `Calendar\Airing::refresh()` stores new airing rows (daily, after the TVMaze download) | Catalogue |

**Known gaps.** `wp_set_object_terms()` called without a save, and `delete_post_meta_by_key()`, fire none of these hooks, so they do not flush. The 24 hour TTL covers them.

### Trope categories

Each `terms.tropes` entry carries `category` (#911), placed after `name`. App side: LezWatch/pwa#228.

- It's the same flag the show score uses: `good` and `maybe` count in a show's favour, and `bad` and `ploy` count against. A Maybe trope counts against on a show with `queer-for-ratings`. `na` is descriptive and doesn't count either way.
- Bury Your Queers (`dead-queers`) is `bad`, and `none` is `na`. The score treats both specially; see [docs/scoring/show-score.md](../scoring/show-score.md#where-the-categories-come-from).
- Adding the field doesn't break anything, so `schema_version` stays 1. A category change flushes the catalogue (above), so `data_version` changes and the app re-syncs. Changing it back restores the old `data_version`.

### Memory

Measured on lwtv.local with 2,266 shows:

| | Cold build | Response | Cached hit |
|---|---|---|---|
| Catalogue | 62 MB | 0.92 MB | under 30 MB |
| Availability | 152 MB | 2.42 MB (226 KB gzipped) | under 30 MB |

The catalogue is built in chunks of 200 ids (`CATALOGUE_CHUNK`), priming caches per chunk. A cold build calls `wp_cache_delete( $id, 'post_meta' )` for each show once it has been read, which also evicts those entries from a persistent object cache. The provider meta is about 22 MB of JSON site-wide, so availability reads it in pages of 250 rows (`META_PAGE`) straight from postmeta instead of loading it through `get_post_meta()`.

### Local testing and production

- lwtv.local sets `LWTV_DISABLE_TRANSIENTS`, so every local request is a cold build. That is the worst case; it also means local timing says nothing about cache hits.
- **Production (checked 2026-12-01):** the object cache is Redis, which takes values up to 512 MB, so the 2.4 MB availability transient stores fine. A second request is served from cache. PHP has 640 MB and `intl` is loaded.

### Page cache

nginx's page cache sits in front of these routes too: production responses carry `X-Cache-Status: HIT`, keyed by URL (each query string is its own entry) with a separate copy per `Accept-Encoding`. Dropping the transient alone would leave nginx serving the old JSON until its copy expires. So when a transient is flushed, the `shutdown` callback also purges that route's page-cache URLs through `Plugins\Cache::clean_any_urls()`, which uses Nginx Helper and does nothing when Nginx Helper isn't active (lwtv.local). `Rest_API\Build\App_Purge::urls()` lists them: the bare route URL and one per valid `?schema=` value.

Two consequences worth knowing:

- **A deploy can leave a cached 404.** Requesting a route before it exists caches WordPress's 404. Until that copy expires, the route looks missing after the deploy. Purge it (or wait) before pointing the app at a new route.
- **Unknown parameters** (`?foo=1`) are ignored, as everywhere in the REST API, and return 200. Each one is a separate page-cache entry that the purge doesn't cover, so the app must only ever send the bare URL or `?schema=1`.

## Grouping providers into services

TMDB lists "Netflix" and "Netflix Standard with Ads", or "AMC+" and "AMC+ Amazon Channel", as separate providers. A person picks one service, so `Service_Map` groups providers into the `services` dictionary and tags each provider with its `service` slug. Order of precedence:

1. **Editor override.** A `lez_watch_urls` term can list TMDB provider ids in its **TMDB provider IDs** field (`lezwatchurls_tmdb_providers`, comma-separated). Those providers form one service, named and slugged from the term name. If two terms claim the same provider id, the lower term id wins.
2. **Ad-tier fold.** A provider named `<base> [standard|basic|essential|premium|ad-supported] with ads` joins the service named `<base>`. Only those tier words fold, so "Apple TV" (the store) and "Apple TV Plus" stay separate, and "Max" does not swallow "maxdome Store".
3. **`service_key`.** Otherwise providers group by `Tmdb_Providers::service_key()`: the name without a reseller suffix ("Amazon Channel" and similar), letters and digits only. A group made only of resellers takes the reseller-stripped name, so its slug stays stable if a direct provider appears later.

The contract allows a provider's `service` to be `null`, but this server always assigns one: symbol-only and non-Latin names get `service-<id>` (see the fallbacks below).

Service slugs are ASCII only (`[a-z0-9-]`) and identical on every server. `Service_Map::slug()` folds Latin diacritics through one fixed table (`Service_Map::ASCII_FOLD`: Latin-1 Supplement and Latin Extended-A, plus ß, æ, ø, œ, ł, đ, þ), not intl or iconv, whose output differs by platform and locale. So "Canal+ Séries" is `canal-plus-series` and "Straßen TV" is `strassen-tv`. Letters outside the table (Cyrillic, CJK) and symbols drop out. Fallbacks, so a key is never empty or numeric:

- An all-digit slug gets a `service-` prefix ("10" is `service-10`), because clients that decode JSON to arrays turn numeric keys into integers.
- An automatic group whose slug is empty (a name like "ТНТ" or a symbol) becomes `service-<lowest provider id>`, keeping its original name.
- An override term whose slug is empty becomes `service-term-<term id>`.
- Two groups that slug alike ("Café" and "Cafe"): the group with the lower provider id keeps `cafe`, the other gets `cafe-<its lowest provider id>`.

### Fixing a wrong grouping

Open the term for the service in **Watch URLs** (`lez_watch_urls`) and put every TMDB provider id that is that service into **TMDB provider IDs**, for example `8, 1796` for Netflix. Saving the term flushes availability. Provider ids are the keys of the `providers` dictionary in the availability response.

**Caveat.** The override slug comes from the term's name. If that slug differs from the slug a provider group would get automatically, the service can split: the listed ids move to the override service while an unlisted sibling stays in the automatic one. List all of the service's provider ids on the one term to avoid this.

## Streaming Services page

**PWA Management → Streaming Services** (the menu's second page; `admin.php?page=lwtv_pwa_services`, `manage_categories`, so editors and up) shows what the app shows for where to watch. For each service it lists:

- the TMDB providers grouped into it, with their ids;
- how each provider got there: editor override, ad tier or automatic, marked "reseller" for a reseller channel;
- how many LWTV shows it carries (`flatrate`, `free` and `ads` only, any region) and in how many regions;
- the Ways to Watch term that claims it, linked to that term's edit screen. With no term, a **find** link searches the term list by the service name.

The page is read-only. Fixes happen on the term's **TMDB provider IDs** field ([Fixing a wrong grouping](#fixing-a-wrong-grouping)).

**Where the data comes from.** The page reads the app's own cached availability JSON through `App_JSON::availability_json()`, the same method the route uses, so it shows exactly what the app downloads. A term save flushes that cache, so the page reflects a fix on its next load. `Rest_API\Build\Service_Report` (pure, unit-tested) turns the decoded payload, `service_overrides()` and `override_terms()` into rows. It asks `Service_Map::reasons()` how each provider was grouped. Neither changes the app's output.

| Flag | Meaning |
|---|---|
| fallback slug | An automatic service whose name has nothing slug-able, so it's `service-<id>` |
| term fallback slug | The same, for an override term: `service-term-<term id>` |
| name collision | Two groups slugged alike; this one got the `-<id>` suffix |
| no term | No Ways to Watch term claims it. This is normal for an automatic service, so **Flagged** ignores it |

**When the terms and the app's cache disagree.** The grouping reasons come from today's term meta, but the payload can be up to a day old. Term meta written without a term save (for example `wp term meta update`) doesn't flush the cache. So `Service_Report` regroups the payload's providers with today's overrides through `Service_Map::build()`. Any provider whose service differs from the payload is marked **(not in the app yet)**, and the page shows a notice with the count. A term link only appears when the app already has that term's override.

**Memory.** Decoding the availability JSON costs about 67 MB on top of the page (measured on lwtv.local, 471 providers in 139 regions). On a cold cache the page first pays the build, about 131 MB, before the decode. That's fine for an admin page under `WP_MAX_MEMORY_LIMIT`, but never decode this payload on the front end or in a loop.

`App_JSON` registers its hooks in `register()`, called once by the `Rest_API` component, so the page can make its own instance without hooking anything twice.

## PWA Settings page

**PWA Management → Settings** (labelled **PWA Mgmt.** in the sidebar; the menu's first page, which a click on the menu opens; `admin.php?page=lwtv_pwa_settings`, `manage_categories`, so editors and up) holds site options for the app. `Admin_Menu\Pwa_Settings` registers them with the Settings API and saves through `options.php`. Editors can open the page and see every value, but the fields are disabled for them and there's no Save button: the `option_page_capability_lwtv_pwa_settings` filter returns `Pwa_Settings::SAVE_CAPABILITY` (`manage_options`), so `options.php` refuses a save from anyone but an administrator.

| Option | Type | Default | Effect |
|---|---|---|---|
| `lwtv_pwa_show_banner` | boolean | on | **Show Banner?** When off, the theme loads neither the web app banner markup (`template-parts/header/app-banner.php`) nor `inc/js/app-banner.min.js`, on any page. |
| `lwtv_pwa_display_viewer_scores` | boolean | off | **Display Viewer Scores.** The Viewer Score section's first field. When off, the show page leaves out the viewer score line under the Show Scores (`template-parts/partials/shows/viewer-score.php`). Only the show page: the weekly pull, the hold review and the app catalogue's `viewer_score` and `viewer_votes` are unchanged. |
| `lwtv_pwa_viewer_min_votes` | integer | 10 | **Minimum viewer ratings.** A show needs at least this many ratings before `Viewer_Score_Task` publishes its viewer score. Saved through `Viewer_Aggregates::min_votes()`, so it's never below 5, the PWA's own floor. |
| `lwtv_pwa_viewer_hold_delta` | number | 0.5 | **Hold if it moves by more than.** The hold guard keeps a new viewer score back for an editor when it moves by more than this from the published one, on a show with fewer ratings than the next setting. 0.1 to 4.0. |
| `lwtv_pwa_viewer_hold_votes` | integer | 50 | **Hold if fewer ratings than.** Shows with this many ratings or more are never held; 0 turns the guard off. A show's own values, set on its edit screen or PWA Management → Viewer Scores by an administrator, override both. |

The Viewer Score section also shows the last pull (`lwtv_viewer_score_last_pull`): when it ran, how many shows the PWA listed, how many have a published score, how many are held for review and how the Slack digest went, or the error if it failed. Changes to the four viewer settings are logged in `lwtv_viewer_score_settings_log` (the newest 100), and the newest 10 are listed on the page. Held scores, approvals and per-show thresholds are in [the review spec](../superpowers/specs/2026-12-21-viewer-score-review-design.md).

The banner check is the theme's `lwtv_show_app_banner()`, which ends with the `lwtv_show_app_banner` filter. `Pwa_Settings::filter_banner()` hooks that filter: it can hide the banner, never show it where the theme already hides it (the `web-apps` page and its children). A site that has never saved the page has no option row, so the banner stays on.

The viewer score works the same way: the partial asks the `lwtv_show_viewer_score` filter (with the show ID) and `Pwa_Settings::filter_viewer_score()` returns false unless **Display Viewer Scores** is checked. Its missing-option default is off, the opposite of the banner's.

**Admin styles.** `Pwa_Menu::PARENT` is the Settings slug, so Settings' screen hook is `toplevel_page_lwtv_pwa_settings` and Streaming Services' is `pwa-mgmt_page_lwtv_pwa_services`. WordPress builds that prefix from the sanitized menu title, so renaming **PWA Mgmt.** changes it. Both hooks are in `Admin_Menu::admin_enqueue_scripts()`'s list for `lwtv-tools.css`.

## Deferred

Not in 8.1.0:

- Characters per show (#755 item 4).
- Per-region availability files, only if the single availability file proves too large.

## Related

- [Watch Providers](watch-providers.md#app-service-grouping): the term field.
- [TMDB Watch Providers](../integrations/tmdb-watch-providers.md): where the stored provider data comes from.
- [Caching](caching.md): the transient helpers.
