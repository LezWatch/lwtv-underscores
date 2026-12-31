# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [8.4.1] - 2026-12-31

### Added

- Add `all_day_reason` to each app catalogue airing entry (`"streaming"`, `"no_time"` or `null`), so the app can word streaming drops differently from broadcasts with no airtime (#947)

### Fixed

- Fix missing space under lists and galleries, and list bullets sitting outside the text, in the block editor

## [8.4.0] - 2026-12-31

### Added

- Send edit suggestions from show, character and actor pages to the Content to Add sheet, with an AI-proposed list of field changes checked against the post's current data (#921)
- Add a hidden Post ID field to the Suggest an Edit form so each sheet row links back to its post
- Add an Already Exists column (Yes/No) to the Content to Add sheet for edit suggestions and new-content submissions
- Add a Display Viewer Scores setting to PWA Mgmt. > Settings (off by default) that controls whether show pages show the viewer score

### Changed

- Count characters on the sheet's Completed tab as Already Added in the Contact Us duplicate check (#922)
- Skip the Gemini call in the duplicate check when the show is neither on LWTV nor on the sheet, and raise the submit-time limit to 20 seconds (#923)
- Note on the entry when the submit-time duplicate check times out or fails, and save its timing for review

### Fixed

- Fix unreadable Gravity Forms labels, descriptions and character counters in dark mode

## [8.3.2] - 2026-12-30

### Added

- Ask whether each uploaded image is AI-generated, with an optional attribution; images whose metadata flags them as AI must be answered
- Add an AI Images check to Data Check and Data Health, listing flagged images and who answered
- Print a reminder to upload the API reference after `npm run docs:api`

### Changed

- Reorder the LezWatch.TV admin submenu so Scheduled Actions comes last
- Update the OpenAPI reference for the new media route
- Explain the `WP_PATH` and MySQL socket setup needed to run `docs:api`

### Removed

- Remove the retired shadow character taxonomy, `wp lwtv links purge-shadow` and `wp lwtv links rebuild --legacy-characters`

## [8.3.1] - 2026-12-29

### Changed

- Upgrading phpcsstandards/phpcsutils (1.2.3 => 1.2.4)
- Upgrading phpunit/php-code-coverage (14.6.4 => 14.7.3)
- Upgrading phpunit/phpunit (13.5.4 => 13.5.7)
- Upgrading sebastian/diff (9.0.1 => 9.0.2)
- Upgrading sebastian/global-state (9.0.1 => 9.0.3)
- Upgrading staabm/side-effects-detector (1.0.5 => 1.0.6)
- Upgrading szepeviktor/phpstan-wordpress (v2.0.5 => v2.0.6)
- Upgrading phpstan/phpstan (2.4.0 => 2.4.1): Extracting archive
- Upgrading sebastian/global-state (9.0.1 => 9.0.3): Extracting archive
- Upgrading phpunit/php-code-coverage (14.6.4 => 14.7.3): Extracting archive
- Upgrading phpunit/phpunit (13.5.4 => 13.5.7): Extracting archive
- Upgrading szepeviktor/phpstan-wordpress (v2.0.5 => v2.0.6): Extracting archive
- Upgrading phpcsstandards/phpcsutils (1.2.3 => 1.2.4): Extracting archive
- Upgrading @wordpress/api-fetch: ^8.3.0 -> ^8.4.1
- Upgrading @wordpress/babel-plugin-import-jsx-pragma: ^6.2.0 -> ^6.4.1
- Upgrading @wordpress/blocks: ^17.2.0 -> ^17.4.1
- Upgrading @wordpress/components: ^45.1.0 -> ^45.2.1
- Upgrading @wordpress/data: ^11.2.0 -> ^11.4.1
- Upgrading @wordpress/editor: ^16.2.0 -> ^16.4.1
- Upgrading @wordpress/element: ^10.2.0 -> ^10.4.1
- Upgrading @wordpress/hooks: ^5.3.0 -> ^5.4.1
- Upgrading @wordpress/i18n: ^7.3.0 -> ^7.4.1
- Upgrading @wordpress/icons: ^21.1.0 -> ^21.2.1
- Upgrading @wordpress/plugins: ^8.3.0 -> ^8.4.1
- Upgrading @wordpress/server-side-render: ^7.2.0 -> ^7.4.1
- bump google/osv-scanner-action/.github/workflows/osv-scanner-reusable-pr.yml from 2.8.0 to 2.8.1

## [8.3.0] - 2026-12-29

### Added

- Add a **Trope Category** field to each trope: Good, Bad, Maybe, Ploy or N/A. It's the one flag the show score, the statistics and the app all use. Only administrators can change it; editors see it disabled. (#907)
- Add `wp lwtv migrate tropecategories [--dry-run]`, which writes each trope's pre-8.3.0 category onto the term. It never overwrites a stored value, so it's safe to run again. (#907)
- Rescore every show with a trope when that trope's category changes, from the trope screen or WP-CLI. Saving the same category queues nothing. The trope screen says how many shows were queued. (#909)
- Add **LezWatch.TV → Trope Categories**, a read-only list of every trope with its category, show count and whether the value is stored. Filter by category, and N/A tropes used by 50 or more shows are flagged "Needs a category". Editors can view it; the Edit links are for administrators. (#910)
- Send each trope's category in the app catalogue, as `category` on every `terms.tropes` entry. A category change updates the catalogue without a manual flush. (#911)
- Add an `airing` list to the app catalogue: episodes of catalogue shows airing today through the next 7 days, for the app's "On air this week". (#925)

### Changed

- Count a show's Maybe tropes as bad when it also has Queer-for-Ratings. (#908)
- Label Bury Your Queers as Bad. Its effect on the show score is still only the death penalty, so no score changes, but the Tropes statistics now count those shows under Bad. (#910)
- Update `@wordpress/scripts` to 38, `@wordpress/block-editor` to 20.3, webpack, postcss, lint-staged and phpstan, plus the setup-php and osv-scanner workflow actions. (#926)

### Fixed

- Count In Prison (Bad) and Background Queers (Ploy) toward show scores. The old trope lists used slugs no term had, so they never counted. About 108 shows score lower as a result. (#907)

## [8.1.21] - 2026-12-23

### Added

- Warn admins in the Data Health widget when the TVMaze calendar file is missing or more than 25 hours old, so a stopped cron shows up on the dashboard. Editors don't see it. (#901)
- Check each Meilisearch index's document count against the published posts it should hold, every day, and say which index is off and by how much. Changes saved in the last 10 minutes are allowed for. (#902)
- Add `wp lwtv meili counts [--type=…]` to run the index count check by hand. (#902)
- Show each index's count on the **Search → Settings** Status tab: "Count matches published", "N missing of M published" or "N extra over M published". (#902)

### Changed

- Make `wp lwtv generate cron daily` exit non-zero when the BYQ cache refresh, the TVMaze download, the Meilisearch count check or the statistics warm-up fails, so the `run-daily` ping reports it. The other steps still run, and one error at the end names every step that failed. (#900, #902, #903)
- Make `wp lwtv generate tvmaze` exit non-zero unless the run actually updated the calendar file. The warning says when the file was last updated and whether it's stale. (#900)

### Fixed

- Keep the TVMaze calendar when a download fails. An error status, an error page, a cut-off file or a feed with no upcoming episodes no longer replaces it, and a missing file is created again. (#900)
- Fix the check that said the TVMaze calendar had been updated when it hadn't. (#900)
- Fix the daily statistics warm-up running out of memory. The This Year character counts no longer load every character to find one year's. (#904)
- Fix Monday's queer-character debug check running out of memory and stopping the daily cron. The debug scans now release each batch's caches. (#905)
- Sort characters with the same name, and busiest-actor ties, the same way every time on the This Year pages. (#904)

## [8.1.20] - 2026-12-21

### Added

- Pull viewer scores from the app every Sunday. Shows with enough ratings (10 by default, never fewer than 5) get a viewer score and rating count. The app catalogue publishes both, and shows that drop below the minimum are unpublished. The low/high split and the controversial flag are stored for editors only. Needs `LWTV_RATINGS_SECRET` in `wp-config.php`. (#894)
- Add `wp lwtv viewer-score pull` and `wp lwtv viewer-score status`. (#894)
- Show the viewer score on show pages, under the LWTV, TMDB and TVMaze scores: "Viewer score: Like (4.2 / 5) · 312 ratings", linking to the web apps page. Shows without a published score say "Not enough ratings yet". (#895)
- Add a read-only Viewer Score box on the show edit screen for Editors and Administrators, with the score, rating count, low/high split and controversial flag. (#895)
- Hold big viewer score swings for review. A new score that moves by more than 0.5 on a show with fewer than 50 ratings is held, and the page keeps the old score until an Editor or Administrator approves it. Approvals match the held value and the pull it came from. (#896)
- Add **PWA Mgmt. → Viewer Scores**, listing held scores with Approve buttons and shows with their own hold thresholds. (#896)
- Let Administrators set per-show hold thresholds and choose, show by show, whether a controversial show's page says "Viewers are split on this show." Every approval, threshold change and switch is logged. (#896)
- Send one Slack digest to the editors' channel after each pull, listing newly held and newly controversial shows. Nothing is sent when nothing changed. Needs `LWTV_SLACK_EDITORS_WEBHOOK` in `wp-config.php`. (#896)

### Changed

- Make PWA Settings administrator-only to change. Editors can still view the page. (#894)
- Add **Viewer Score** settings to PWA Settings: the minimum rating count and the two hold thresholds, plus the status of the last pull. (#894, #896)
- Protect every `lezshows_viewer_*` meta key so the Custom Fields panel can't change them. (#896)

## [8.1.9] - 2026-12-18

### Added

- Add a **Roles** view to the character statistics (`/statistics/characters/roles/`). It counts each character once, by their biggest role (regular, then recurring, then guest), so the total matches every published character. A callout shows characters who have had more than one kind of role, and the Characters overview gets a Roles card. (#874)
- Send searches for "regular", "recurring", "guest" and their plurals ("main characters", "guest stars") to the new Roles view. (#874)
- Add **Add as alias…** to the Search Analytics worklist. Admins pick a taxonomy and term, and the search becomes one of that term's Other Names. The form warns about duplicates, existing names, and multi-word phrases whose first word would match on its own. Remove alias undoes it. Hidden actor names are never offered. (#880)

### Changed

- Allow outdated words (transsexual for Transgender) and other languages (lesbienne for Lesbian) as Other Names on identities and intersections, so those searches lead to the current term. Slurs are still never allowed, because every alias is public in the `lwtv/v1/search-terms` response. The field instructions now say so. (#881)
- Send "trigger warning", "content warnings", "triggers" and "safe shows" to the FAQ entry that explains trigger warnings (`/about/faq/#aioseo-triggers`) instead of the triggers statistics. Searches for a level ("high trigger warning") still go to the statistics. (#875)
- Update `@wordpress/api-fetch` and `@wordpress/plugins` to 8.4, plus `lint-staged`, `simple-git` and `@types/node`. (#886, #887, #888, #889, #890)

### Fixed

- Clear every actor statistics cache when a show, character or actor changes. Actors → Roles, Sexuality and Gender, the Unknown report, the overview headlines, the actor CSV and two Queer IRL figures could lag an edit by up to a week. (#884)

## [8.1.8] - 2026-12-16

### Added

- Searching for a gender, sexuality or romantic orientation by name ("non-binary", "enby", "bisexual", "bi", "asexual", "trans") shows a result for that term first: "Non-Binary characters" and "Non-Binary actors", with the count and links to the term archive and its statistics, followed by the normal results. Unknown and Undefined are left out. Identity terms have a new **Other Names** field for aliases, which is never shown on the site. (#862)
- Searching for a trope, genre, format, cliché or intersection by name ("bury your gays", "anime", "web series", "lawyer", "disabled") shows a result for that term above the normal results. Each of these taxonomies has an **Other Names** field for aliases. (#863)
- Phrase searches go straight to the matching page: "dead characters" and "killed off" go to the Death statistics, "shows we love" to Shows We Love, "queer actors" to the actor statistics, "trigger warnings" and "high trigger warnings" to the trigger statistics and archives, and "new shows 2025", "canceled shows" and "on air" to that year's This Year pages. (#863)
- When a search scoped to one tab has no term result of its own, it shows the other tabs' term results, so "non binary" in Shows still points to the Non-Binary characters and actors. (#862)

### Changed

- Term results replace the station-only result from 8.1.7, and show at most 3 rows per taxonomy and 6 in all. Station searches work as before. The modal and sidebar now read the public `lwtv/v1/search-terms` route, which replaces `lwtv/v1/search-stations`. (#862, #863)
- Search Analytics counts every term and phrase result as a hit. (#862, #863)

### Fixed

- The show score buttons (LezWatch.TV, TMDB, TVMaze) are now one link each, with no button nested inside. Each one's name says it opens in a new tab, and they open with `rel="noopener"`. TMDB's label no longer reads "The The Movie Database". (#859)
- The sidebar search scope pills use the dark palette in dark mode, for unchecked, checked, hover and focus. (#864)
- Dark-mode contrast now meets WCAG AA for character card links (from 4.36:1 to 4.52:1, and white on hover) and for the actor page's Character Statistics and Related Articles buttons. Those buttons' hover was 1.79:1. (#867, #868)

## [8.1.7] - 2026-12-14

### Added

- Searching for a network or streaming service by name ("BBC", "Netflix", "BBC One") shows a "Shows on …" result first, with the show count and links to the station's archive and statistics page, followed by the normal results. It appears in the header search, on the search page and in the sidebar search. Station terms have a new **Other Names** field for aliases such as BBC1, and station names are now searchable in the shows index at the lowest rank. Search Analytics counts a station match as a hit. (#847)
- Search Analytics' "To review" list merges spellings that differ only by a leading "the", "a" or "an", and each row has a **Search Google** button. (#846)

### Changed

- **PWA Mgmt.** opens on Settings, with Streaming Services second. (#843)
- Bootstrap 6's primary colour tokens are LWTV pink on `:root`, so links, focus rings, checkboxes, radios, nav pills, progress bars and the datepicker no longer fall back to Bootstrap blue. Redundant per-component pink overrides are removed. (#845)
- PHP dev dependencies: `php-stubs/wp-cli-stubs` 3.0.0 and `szepeviktor/phpstan-wordpress` 2.0.5, with the PHPStan fixes they needed and a regenerated baseline. (#842)

### Removed

- The SearchWP integration code: the modal and live-search templates, styles, the plugin class, and the SearchWP column on Search → Compare. Meilisearch has been the live search since 8.0.0. (#749)
- Unit tests and methods that only the tests used. (#844)

### Fixed

- Share buttons encode the post title and URL, so a title containing `&`, `#` or `?` is no longer cut short. Bluesky and Mastodon send the title and link as one message. (#851)
- wp-cli no longer fatals with `Class "ActionScheduler_Logger" not found` when Action Scheduler isn't loaded. (#852)
- Three WCAG AA contrast failures: show-card titles in dark mode, the breadcrumb link in light mode, and the TMDB score button. (#855)

## [8.1.6] - 2026-12-10

### Added

- Each show in the PWA catalogue (`/lwtv/v2/app/catalogue`) has an `added` date: when it was first published, as ISO 8601 UTC. It stays schema 1, and `data_version` changes once because every record gains the field. (#828)
- A dismissible banner points visitors to the LezWatch.TV web app. Desktop Chrome 158+ gets a one-click "Install the app" button, Android gets a link to the app, and iPhone and iPad get the Share → Add to Home Screen steps. It's hidden in the installed app, on the web-apps pages, and for good after "No thanks", which is stored only in that browser. (#827)
- PWA Mgmt. → Settings has a **Show Banner?** switch that editors can use to turn the banner off site-wide. The banner stays on until someone saves the page. (#827)
- `npm run docs:api` builds the OpenAPI reference in `docs/openapi/` from `wp lwtv api-docs`, which now takes `--server=<url>` and groups routes into named sections.

### Fixed

- Spacing in the block editor.

### Security

- Override `npm-packlist`'s nested `glob` to the patched 14.x line, for GHSA-c6wh-w8c3-cv3g (Dependabot #163). This is a development dependency only.

## [8.1.5] - 2026-12-08

### Added

- Editors can open Search Analytics (LezWatch.TV → Search Analytics) read-only. Dismissing, undoing, clearing the log, the CSV download, Add synonym and Test stay admin-only, and the REST routes refuse those actions from editors. (#798)
- Every `lwtv/v1` and `lwtv/v2` REST route declares its arguments and a response schema. `wp lwtv api-docs` writes the API reference as OpenAPI 3.1 JSON. (#812)
- `wp lwtv docs data-architecture` generates the Data Architecture page from the ACF field groups. (#809)
- Two text-shadow presets for paragraphs and headings, Lift and Pink, readable in light and dark mode. They replace core's defaults in the editor. (#804)

### Changed

- **API response shape change:** `/lwtv/v1/stats/actors/complex`, `/stats/characters/complex` and `/stats/shows/complex` are now keyed by post slug instead of post title, and each entry has a new `name` field holding the title. Read the title from `name`, not from the key.
- The Site Pulse dashboard widget has been redesigned. Each section is a card with a status pill, Added this week shows stat tiles, and API rows wrap on narrow screens. The `(unmatched)` row no longer appears in the widget but stays on the API Usage page. (#800)
- The LezWatch.TV Tools (Data Health) widget matches Site Pulse. Each tier is a card, Backlog is styled as less urgent than Fix now, and the trend shows as "new" and "fixed" chips. (#801)
- The Search Analytics action links (Add synonym, Search shows, Test) open in a new tab, with a screen-reader notice, so you keep your place in the worklist. (#799)
- The death record list on `/statistics/death/` sorts without jQuery, replacing TableSorter ahead of jQuery 4. (#805)
- The admin routes and `/search-log` are no longer listed in the `/wp-json/lwtv/v1` index. They still answer as before. (#812)

### Removed

- The unused `lezshows_dead_list`, `lezshows_genres_primary` and `lezshows_tvmaze` post meta registrations. No data is deleted. (#810, #811)

### Fixed

- Those `complex` routes no longer drop posts that share a title. Page 1 of `/stats/characters/complex` returned 91 characters instead of 100. (#816)
- `/export/raw/actors` and `/export/raw/characters` no longer run out of memory at a 256 MB limit. (#815)
- What's On caches each show's TVMaze details until 01:00 the next day, instead of calling TVMaze on every request. (#811)
- `/what-happened/YYYY-MM` no longer reports more deaths for a month than for its year. (#817)
- `/what-happened/` returns `on_air.for_year` as the requested year, and no longer logs an undefined-key warning. (#818)
- The private-actor note on character pages no longer registers the character hooks again on every call. (#822)
- BYQ reads death dates strictly as `Ymd` or `Y-m-d` and rejects impossible dates. (#823)
- The PWA catalogue's CORS headers are always sent before the cached body on WordPress 7.2. (#803)

## [8.1.4] - 2026-12-07

### Added

- The app catalogue (`/lwtv/v2/app/catalogue`) sends `we_love` (whether a show is a Show We Love) and `seasons` (its season count, or `null` when unknown) for every show. Saving either value refreshes the catalogue.
- LezWatch.TV → Watch Data Check (`admin.php?page=lwtv_watch_data_check`), an admin-only page for Watch Providers, Contested Watch Hosts and Watch Term Check.

### Changed

- The watch checks moved off Data Validation. Old Data Validation links to them take admins to Watch Data Check, and the dashboard Tools widget links each check to its own page.
- Data Validation and the dashboard Tools widget share one capability, so editors' access can't drift between them.

### Security

- Creating, assigning, rechecking, confirming and retiring watch provider terms is admin-only. Editors could previously post to those actions directly.

## [8.1.3] - 2026-12-07

### Added

- Search → Analytics has a weekly review worklist. Each term is grouped as found elsewhere, never found, or likely noise, with Search shows and Add synonym actions. New terms since the previous period are flagged.
- Dismiss a term per scope on the worklist. A dismissed scope comes back if it fails again more than 30 days later, and the dismissed list has Undo.
- A summary line on Search → Analytics with median and p95 search times and the change since the previous period.
- Daily searches and zero-result charts, keyboard-operable, grouped into weeks for ranges over 30 days.
- Search → Synonyms opens a one-way synonym entry for a term passed from the worklist.

### Changed

- Clearing search logs moved into a Manage logs section on Search → Analytics.
- The Search Analytics tables size to their columns, with number headings right-aligned over their values.

## [8.1.2] - 2026-12-02

### Added

- A guard for the search server (`docs/servers/meilisearch-guard/`): a small Node proxy between nginx and Meilisearch. The indexing keys pass through untouched; anything else (the public search key, tenant tokens) may only search, with only the parameters the site sends, so it can't be used to list or rebuild actors' other names. It's installed on the search server as a container, not by deploying the theme.

### Fixed

- Saving a show, character or actor without ACF (quick edit, bulk edit, REST, WP-CLI) now updates its search document.
- A save that lands while that post's search sync is running is no longer dropped.
- Show results on the search page count characters who share a name, matching the search modal.
- Search Analytics still finishes a visitor's in-progress search once a minute's log cap is full.
- The Search Analytics CSV export streams in chunks, so a large 90-day range no longer runs out of memory.
- Reindex jobs check their search-server tasks in batches, so a large job can't outgrow a URL.

### Security

- Misspelled searches for an actor's other name are now stored as "(hidden name)" too, following the actors index's typo settings.
- The search results page no longer shows a hidden actor or a password-protected post while the index catches up.
- On staging and production, Search → Settings refuses a connection URL on a local host, so the indexing key can't be sent to the server's own ports. Saved https URLs keep working.
- Search → Compare never sends a search key that matches the indexing key, and search result thumbnails and Compare links accept only http and https URLs.

## [8.1.1] - 2026-12-01

### Fixed

- Of the Day and new-post social posts now carry the featured image. It's uploaded to Postiz once and shared by every channel, with the attachment's alt text or "Character from Show" as the fallback. Each channel also gets its provider's own settings. When there's no image, or the upload fails, the post goes out as text only, and Instagram is skipped.
- Author boxes (`[author-box users=...]`) show the chosen authors to logged-out visitors again, instead of falling back to the post's author.
- The companion app routes purge their nginx page-cache copies when their data refreshes, so the app no longer gets a stale cached response.

## [8.1.0] - 2026-12-01

### Added

- Two public REST routes for the LezWatch.TV companion app, `lwtv/v2/app/catalogue` and `lwtv/v2/app/availability`, built to the agreed v1 contract (#755). The catalogue lists every public show with its tropes, genres, formats, countries, stations, years, death flag, trigger level, star tier, LWTV score and curated similar shows. Availability lists where each show streams, by region, with TMDB providers grouped into services and JustWatch attribution. Both carry `schema_version` and a `data_version` that changes only when the data does, are cached as finished JSON, and refresh when a show, term or relevant meta changes.
- A TMDB provider IDs field on Ways to Watch terms, so an editor can fix how the app groups TMDB providers into one service.
- PWA Mgmt. → Streaming Services, a read-only admin page for editors that lists every service the app sees: its TMDB providers and how each was grouped, how many shows and regions it covers, a link to its Ways to Watch term, and flags for groupings worth a look. It marks groupings the app hasn't picked up yet.

### Removed

- A stray backup copy of the search page class.

## [8.0.1] - 2026-12-01

### Added

- Search → Analytics, which logs each finished visitor search (header modal, sidebar box, results page) and reports it for 7, 30 or 90 days: summary cards, top searches, zero-result searches, slow and fallback searches, CSV export and Clear. No IP, user agent or user ID is stored, an actor's other names are stored as "(hidden name)", and rows older than 90 days are pruned by the daily cron or `wp lwtv meili analytics prune`.
- Search → MS Logs, listing the search server's last 15 tasks for this site's indexes, with the error for any task that failed.
- A Dictionary tab on Search → Settings for terms Meilisearch should treat as single words, applied to every index by an Apply job.
- A Ranking & fields tab on Search → Settings to change each index's searchable fields, ranking rules, filterable and sortable fields and stop words. A changed default is flagged until the override is kept or reset, and private fields (other names, post body) can never be filtered, sorted or ranked on.

### Changed

- Search → Rules is now Search → Synonyms, synonyms only, in two columns: save, test and export/import on the left, the editor on the right. Existing URLs keep working, and Apply again re-sends only the synonyms.
- Search → Compare now checks Meilisearch against WordPress's own search, and shows SearchWP only while that plugin is active.
- The header search modal's posts tab is now called Content.

### Fixed

- Archive keyword facets no longer stop at 1,000 results; the cap is now 10,000. After deploying, run `wp lwtv meili settings --type=<type>` for shows, characters and actors so the server picks it up.
- The jumbotron logo and tagline stay side by side on tablets instead of wrapping on portrait iPads.

## [8.0.0] - 2026-11-27

### Added

- Meilisearch search, built alongside SearchWP and switched on with `LWTV_MEILI_MODAL` (or the Search Settings page): `'editors'` for logged-in editors only, `'everyone'` for the whole site. SearchWP stays the default until the switch covers everyone.
- Four Meilisearch indexes, for characters, shows, actors, and posts and pages, kept in sync as content is published, edited, trashed or recalculated. `wp lwtv meili` sets them up, reindexes and reports their status.
- A header search modal with Shows, Characters, Actors and Posts tabs, result counts, alternate show names ("Also known as"), keyboard support, screen reader announcements and dark mode. It falls back to SearchWP, or to WordPress search, if Meilisearch can't be reached.
- The search results page (`/?s=`) served from Meilisearch for the people the switch covers, falling back to SearchWP when Meilisearch fails. The sidebar search keeps its scope tabs.
- Meilisearch engines for the FacetWP keyword facets ("Meilisearch – Shows" and so on), ready to pick in FacetWP → Facets.
- A **Search** admin menu:
  - **Settings**, with a Status tab (server connection, each index's document count, whether settings and synonyms match, reindex jobs), a General tab (the switch, the fallback, the search timeout, and Connection Settings for the Meilisearch URL and index prefix), and a Typo tolerance tab for each index.
  - **Rules**, for search synonyms.
  - **Compare**, for checking Meilisearch results against SearchWP side by side.
- An Other Names field on actors. Other names are searchable but never displayed. `wp lwtv migrate othernames` moves them out of the old excerpt field.

### Changed

- Same-name shows rank by Worth It, then score, so plain "skins" finds the UK original and "charmed" the 2018 one. Same-name actors rank queer actors first, then those with more characters.
- The Meilisearch URL and index prefix can be set on the Search Settings page instead of in `wp-config.php`. They default to `search.` plus the site's domain and to the environment type. A define still wins and greys out its field. The API keys stay in `wp-config.php`.
- Actors no longer have an excerpt ("Additional Notes") field; Other Names replaces it.

## Pervious Versions

- See [v7 Changelog](docs/changelogs/v7.md)
- See [v6 Changelog](docs/changelogs/v6.md)

*Versions prior to 6.0.2 are not covered in this changelog. See git history for full detail.*
