# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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

## [7.5.1] - 2026-11-23

### Added

- Duplicate checks on the Contact Us form. When every character a submission names is already linked to a published show, or is already waiting on the Content to Add sheet, the notification email is skipped and the submitter sees a message saying it's already on the site or already on the to-do list. The entry is kept, noted and marked read, and isn't queued for the sheet again. Show alternate titles are matched, and errors or timeouts fall back to the normal behaviour.
- `wp lwtv links purge-shadow`, which deletes the retired shadow taxonomy data (terms, relationships, termmeta, AIOSEO term rows and shadow term postmeta) in batches. It's a dry run unless `--execute` is passed, and it refuses to run if a character link exists only as a shadow term. The runbook is in `docs/operations/migrations/shadow-taxonomy-purge.md`.
- A Site Pulse dashboard widget with unread Gravity Forms messages, shows, characters and actors published this week vs last, and, for admins, the API routes with the most errors and overdue or failed background jobs.
- A "Last 5xx" column on the API Usage page, so a route fixed partway through the 30-day range no longer looks broken until its old failures age out. The report also counts 404s.

### Changed

- The LezWatch.TV Tools dashboard widget is now a Data Health view that groups validation problems into Fix now, Needs attention and Backlog, links each row to its Data Validation tab, shows each check's trend, and flags checks that missed their weekly run. It reads the same counts as the Data Validation screen.
- The Gravity Forms approvals add-on is now `GF_Slack_Approvals`, and its dashboard widget is "Pending Slack Applications". The feed slug is unchanged, so existing feeds and entries are untouched.
- Tooling config (gitleaks, PHPStan, OSV, Stylelint, cssnano) moved out of the theme root into `.github/` and `package.json`, and the deploy workflows use exclude patterns instead of a 48-entry list.
- Documentation refreshed and reorganized.

## [7.5.0] - 2026-11-18

### Added

- A classic-theme `theme.json` that mirrors the SCSS design tokens (brand palette, rem font sizes, font families, content and wide widths) and turns off custom colors, gradients, font sizes and the default palette in the editor. Text inputs get focus, invalid and placeholder states that meet WCAG AA in light and dark mode.
- An `lwtv` admin icon collection for WordPress 7.2, which renders admin icons as inline SVG. Shows, Characters, Actors, TVMaze and the LezWatch.TV menu use Bootstrap Icons that follow the admin color scheme, and the At a Glance dashboard widget shows the same icons. Before 7.2 the previous Dashicons are used.
- A non-blocking PHP 8.6 CI job.

### Changed

- Editor blocks apply the block wrapper props their API version requires, so they select and focus properly in the iframed editor under React 19 and WordPress 7.2.
- Admin scripts and styles declare their dependencies explicitly, since WordPress 7.2 no longer concatenates admin assets. Block editor styles load only in the admin, and public pages no longer load eight core editor stylesheets (about 477 KB).
- Shows, Characters, Actors, TVMaze and posts each opt out of WordPress 7.2 random content redirects, in addition to the global filter (#741).
- The character link table is now the only source of show and actor ↔ character links. `wp lwtv shadow` and `wp lwtv links source` are gone, and `wp lwtv links diff` checks the table against ACF (#745).

### Removed

- The shadow taxonomy library, its dual-write on character save, and its drift check and admin notice (#745).

### Fixed

- Characters killed off-screen by a show after their last appearance now count as dead for that show's score, unless they were appearing in a different show that year (#747).
- The statistics CSV export no longer triggers a PHP 8.4+ deprecation and writes RFC 4180 output.

## [7.4.7] - 2026-11-13

### Added

- LezWatch.TV > API Usage admin page showing who calls the `lwtv/v1` REST API, which routes they call, and which are failing. Hits are grouped by route and by consumer, with a zero-hit route list, an internal-traffic toggle, a stale-data warning, and editable known consumers. The CSV location comes from the `LWTV_API_USAGE_CSV` constant in `wp-config.php`; see `docs/operations/api-usage.md`.
- A daily `cron/api-roundup.sh` job that rolls the nginx access logs into a long-term API usage CSV.

### Changed

- Cron scripts no longer hardcode server paths, and stop early if the home directory is missing.

### Fixed

- Broken REST API endpoints, including the character export and the statistics and This Year routes. Error responses now return proper HTTP status codes instead of 200.
- Dark mode colors on search results (#736).
- Spacing of the shows list sub header on iPad (#734).

### Security

- Upgrade `minimatch` 10.x to 11 via a scoped override to address GHSA-g3hv-75wg-m249.

## [7.4.6] - 2026-11-12

### Changed

- Refresh TMDB watch providers based on a show's on-air status rather than a uniform weekly schedule: currently airing shows refresh weekly, ended shows monthly, and shows with no finish date only through the CLI. Updating a show's finish date marks its providers stale immediately.
- `wp lwtv watchproviders status` reports show counts grouped by refresh tier.

### Fixed

- Contact Us triage now copies data validation dropdowns from the first data row to newly appended rows in the Google Sheet, preserving dropdowns on blank fields.
- This Year page pill toggles (By Name, By Format, By Country, By Show, By Date) and overview metric tiles switch panes properly under Bootstrap 6.

## [7.4.5] - 2026-11-10

### Added

- Contact Us submissions about a new show or character are triaged automatically into the LWTV: Content to Add sheet. Gemini pulls the characters out of the free text, and each one is checked against the live site and the sheet: it is skipped if already known, appended to its existing To Add row, or added as a new row marked Needs Verification. Spam and moderated entries are held until released from the entry screen.
- `wp lwtv triage` to run or retry triage for a single form entry.
- A character link table that can replace the shadow taxonomy as the show and actor ↔ character index. Show and actor pages, cache purges, FacetWP, score calculations and character relationships all read through it. Reads still come from the shadow taxonomy until `wp lwtv links` switches the source, and switching back is lossless.

### Changed

- Sheet triage needs `LWTV_GEMINI_API_KEY`, `LWTV_GOOGLE_SERVICE_ACCOUNT` and `LWTV_CONTENT_SHEET_ID` in `wp-config.php`. There is no default sheet, so a site missing any of them leaves the feature off instead of writing to the live sheet. `LWTV_GEMINI_MODEL` and `LWTV_GEMINI_API_BASE` optionally override the Gemini model and endpoint.
- Dev sites no longer send any email.
- WordPress's random content redirect is turned off for privacy.

### Fixed

- Relationship chart links saved by the old CMB2 field held taxonomy term IDs, not character IDs, and are now mapped to the right characters instead of being dropped.

## [7.4.4] - 2026-11-04

### Added

- Show pages list where to stream the show, from TMDB with JustWatch data: a strip of provider logos that links to the show's TMDB watch page. Readers pick their country, which is remembered, and the page guesses it from the browser's language. Subscription, free and ad-supported services count; rentals and purchases don't.
- The strip shows each service once. Copies of a service sold through Amazon, Apple TV or Roku channels, ad tiers, and other spellings of the same name are folded into one logo.
- The strip reads "Where to watch in [country]", with the country picker in the heading, and groups logos under Stream (subscription) and Free (free and ad-supported). One "See all options on TMDB" link sits beside the attribution.
- `wp lwtv watchproviders status|refresh` to check or fetch a show's providers. They refresh in the background each week, and within a minute of a show's TMDB ID changing.

### Changed

- A show's curated Ways to Watch links now appear only when TMDB has no streaming service for it, or when the show's "Always Use These Links" setting is on.

### Removed

- The unused JustWatch widget integration. JustWatch never issued a key, so it never went live. `JUSTWATCH_API_KEY` can come out of `wp-config.php`.

### Fixed

- Social hashtags are built from the title instead of the slug, so non-Latin names no longer post percent-encoded tags. Mixed-script titles get one tag per script, and accented Latin names also get an unaccented tag. Tags sent to Postiz no longer contain spaces.
- Front-end scripts are deferred with WordPress's own loading strategy. The old method added broken query strings to script URLs and never deferred anything.

## [7.4.3] - 2026-10-29

### Fixed

- A character's death only counts against a show if it happened while they were on that show. A death in a later sequel or reboot no longer lowers the original show's alive ratio, character score or dead count.

### Security

- Update `body-parser` to 2.4.0 to patch GHSA-27r3-jxmh-p828.
- Update npm and Composer dependencies from Dependabot.

## [7.4.2] - 2026-10-28

### Removed

- The "Editor Tools" Refresh Data button is gone from the show, character and actor sidebars. Scores still recalculate on save and with `wp lwtv calc`.

### Fixed

- In the Wikidata Actor panel, copying a value works in Safari. If the browser blocks the clipboard, it falls back to a manual copy, and the error message is translatable.

### Security

- Update `serialize-javascript` to 7.1.4 to patch GHSA-m5mm-p8h7-m29v.

## [7.4.1] - 2026-10-27

### Fixed

- On the front page, the recent-post cards keep each image flush with its text, and the 5/7 image-to-text split only applies once the cards sit side by side instead of while they're stacked.

## [7.4.0] - 2026-10-23

### Added

- `wp lwtv migrate bootstrap6` rewrites Bootstrap 5 alert, button and `text-bg` classes in hand-written post content to their v6 equivalents. It does a dry run first, asks to confirm, and saves a revision before each change. A companion browser tool re-saves Spoiler, Grade and Screener blocks through the editor. See `docs/operations/migrations/bootstrap-6.md`.
- Below 1280px, a search icon sits beside the menu button.

### Changed

- Avatars use Bootstrap 6's Avatar component.
- The navbar expands at `xl` (1280px) instead of `lg`, and menu items in the mobile drawer are full-width and left-aligned.
- Spoiler, Grade and Screener blocks save Bootstrap 6 classes. Existing blocks still validate and upgrade the next time they're saved.
- The admin cache is busted along with the frontend, so admin screens no longer fall back to Times New Roman.

### Fixed

- Avatars are full size again instead of shrinking to 2.5rem.
- The navbar is back to 50px tall and no longer covers the top of the first element on each page. Between 1024px and 1280px the menu no longer runs off the right edge and clips the color-mode toggle. Links no longer overhang the bar or have rounded hover corners.
- On Windows, the drawer-mode styles switch at the same width as the menu button instead of about 15px later.
- The actor overlays and the Suggest an Edit form scroll, so content and the submit button past the fold can be reached, and the actor overlays go fullscreen on phones.
- FacetWP's loading indicator shows a spinner (it had rendered nothing), and its "Loading…" label is translatable.
- Screener blocks saved with Bootstrap 4's `data-toggle` no longer show as invalid, and their star and trigger icons render.
- The sidebar search button has matching corners, and the header search bar's columns no longer stack.
- Close an unterminated `class` attribute in the non-HTML5 comment walker.

## [7.3.3] - 2026-10-21

### Changed

- Update the block build tooling to `@wordpress/scripts` 37 and the block packages to their latest major versions.
- Update the CI and deploy GitHub Actions (`setup-node`, `setup-php`, `upload-artifact`, `download-artifact`, OSV Scanner), and pin the OSV Scanner workflows to a commit like the other actions.

### Fixed

- The block editor canvas picks up the theme's editor styles and fonts again (Open Sans and Oswald), and the editor stylesheet no longer loads on the frontend.

## [7.3.2] - 2026-10-20

### Changed

- Upgrade the theme and bundled plugin from Bootstrap 5.3.8 to 6.0.0-alpha.1. Bootstrap now comes from npm and loads as a WordPress script module, and a compatibility shim keeps v5 classes in saved post content styled.
- Modals (Suggest an Edit, Related Articles, Character Statistics) and the mobile menu are native `<dialog>` elements, and character-page accordions are `<details>`/`<summary>`.
- Tooltips start on first hover or focus, so they also work on markup that renders after page load.
- The theme's layout breakpoints switch at Bootstrap 6's `lg` (1024px) and `xl` (1280px), and the 1140px container starts at 1280px.
- Move the Airing Details tab to the top of the Show Details edit screen.
- phpcs enforces `lwtv-underscores` as the only text domain, and every string that used a missing or wrong domain is fixed. The `[thismonth]` shortcode builds whole translatable sentences.

### Fixed

- Character, actor and show headshots wrap their details again.
- Restore the "/" dividers in show and actor table-of-contents breadcrumbs, and the carets on nav items with submenus.
- On phones, the page title no longer hides behind the navbar, and the menu button is a plain icon instead of a pink button.
- Dark-mode table of contents, Ways to Watch, affiliate and section-heading boxes have readable text (WCAG AAA contrast).
- Restore borders on sidebar lists.
- phpcs checks files in checkouts under `.claude/worktrees/`, which it had been skipping entirely.
- The build no longer prints 126 minifier warnings, stops with a clear message when the installed Bootstrap doesn't match `package.json`, and no longer drops the theme version when the blocks version changes in the same build.

## [7.3.1] - 2026-10-13

### Security

- Patch the smol-toml, js-yaml and katex advisories in the markdownlint build tooling by overriding the versions it pinned.
- Add an OSV-Scanner config that ignores the dev-only braces and postcss-selector-parser advisories until 2027-01-09, each with its reason, so they come back up for review.

## [7.3.0] - 2026-10-09

### Added

- Live search shows an "Also known as" line on show results that matched an alternate name, with the name's language (for example "Cable Girls (English)").
- Pull requests into `development` and `production` must pass CI (lint, PHPStan, PHPUnit and a full asset build), a dependency advisory and secrets scan, and a risk-tier check that holds high-risk changes until a named human approves them.
- PHPStan at level 5, with existing errors kept in a baseline so only new ones fail.

### Changed

- Blog post announcements to Postiz read as title, excerpt and link, fitted to Bluesky's 300-character limit by keeping the link and title whole and shortening the excerpt at a word boundary.
- Deploys now ship the artifact CI built and tested, instead of rebuilding on the server workflow, and only after every CI job passes on the branch tip.
- Dependabot targets `production`, so its bumps are measured against what is live.
- Bump simple-git to 4.0.2 (patches the `VISUAL` editor environment variable vulnerability), ics-parser to 3.6.0, PHPUnit to 13.4.1, and other build dependencies.
- `npm run symbolicons:dev` / `symbolicons:prod` reset the cached icon clone before switching branches and write lint-clean SCSS into the theme.

### Fixed

- Blog post announcements now include the post's link, and multibyte excerpts are no longer cut to half length or split mid-character.
- The symbolicons script no longer crashes on a fresh checkout before the icon cache exists.
- Removed an invalid third argument from `get_the_terms()` calls in the JSON export and actor/character templates.

## [7.2.8] - 2026-09-25

### Added

- New Shows auto-posting: a show is announced through Postiz once it is published and has at least one character, within 30 days of first publish. Off unless "New Shows" is ticked in the Auto Posting settings.
- `cron/daily.sh`, running `wp lwtv generate cron daily`, so the daily BYQ cache refresh, debug-log rotation and full statistics warm actually run.
- Reference documentation under `docs/` (scoring, statistics, architecture, integrations, operations, design, testing), indexed in `docs/README.md`.

### Changed

- `wp lwtv waystowatch merge` moves the dropped term's posts to the kept term before deleting it, and reports how many moved.
- Background work queues (TMDB, IMDb verification, WikiData QIDs, page-cache purges) are stored in options instead of transients, so they survive with transients disabled.
- Debugger findings, status, baselines, the work queues and host names always read from the database, so values written by cron are visible in wp-admin straight away.
- Long explanatory code comments moved into `docs/`; stale TODOs and change-history comments removed.

### Fixed

- Editing a published blog post no longer sends it to Postiz again.
- With the default setting on, background tasks for many posts at once (for example the recalculation for each actor after a character save) are no longer dropped after the first on older versions of Action Scheduler.
- The WP-Cron fallback now runs scheduled tasks; saving a show or actor without Action Scheduler no longer errors.
- The calendar shows new TVMaze listings as soon as the nightly download lands, instead of up to a day later.
- Genre Load, Intersection Load and Cliché Load legend colours match their waffle when a bucket is empty.
- The Most Clichés leaderboards clear when shows, characters or actors are saved.
- FacetWP markup no longer leaks into `wp lwtv scheduler` and `wp lwtv sweep` output.
- Removed dead Digg share styles.

## [7.2.7] - 2026-09-23

### Added

- Duplicate actor warning on the Add/Edit Actor screen, matching names regardless of word order, accents, punctuation, or hyphenation.
- Publishing is blocked on a strong name match until the editor confirms the actors are different people; looser matches only warn.
- "Not a duplicate of" field on actors to permanently mark specific same-name pairs as different people.
- `wp lwtv namekeys backfill` command to prepare existing actors for duplicate matching.

### Changed

- Actor and show IMDb IDs must now be unique; saving an ID another post already uses is refused.
- Duplicate debugger now finds actors entered under different spellings of the same name, not just identical titles.
- Switched JavaScript formatting to the WordPress fork of Prettier.
- Updated Node requirement to 24.15+.

### Removed

- Unused pre-publish checklist block, which was never loaded.

## [7.2.6] - 2026-09-17

### Added

- Improved updater code.
- New plan to handle caching smarter.

### Changed

- Updated node libraries.
- Updated CSS to meet new lint specs.

## [7.2.5] - 2026-09-16

### Added

- OSV Scanning support.
- Actor auditing (checks if they're dead).

### Changed

- Improved show-audit tools.
- Turned actor wikidata ignore toggle into a qid write-lock.
- Improved 'is the actor queer' checker to be more accurate and performant.

### Fixed

- TMDB scores now work properly when using TMDB ID and not search.
- Actor DoB no longer leaks when set private.

## [7.2.4] - 2026-09-14

### Changed

- Fixed show-ended tool to consider if we already gave it an end year.

## [7.2.3] - 2026-09-10

### Added

- Add a maintenance page that takes the front end offline with a 503 response when Advanced Custom Fields Pro is missing or deactivated, instead of showing broken pages.

### Changed

- Reduce log noise by turning off SearchWP's own statistics logging.

### Fixed

- Fix character saving so it skips cache invalidation instead of erroring when Action Scheduler is unavailable.
- Fix cache clearing to correctly detect whether Nginx Helper is active on front-end, REST, and cron requests.
- Fix a stale compatibility check that prevented the custom card display format from registering with Related Posts by Taxonomy.
- Fix the Watch URLs report so it stops re-checking, and correctly clears, URLs that have already been removed from their term.

## [7.2.2] - 2026-09-09

### Fixed

- Corrected weird FacetWP quick where it wasn't syncing everyone properly.

### Added

- Add filter to re-sync characters in FacetWP when an actor name is changed.

## [7.2.1] - 2026-08-28

### Changed

- Character scoring now permanently uses the longevity-weighted model instead of the retired legacy one; no stored show scores changed as a result.
- `wp lwtv calc` no longer reports scoring feature-flag state, since those flags have been retired.

### Fixed

- Fixed `wp lwtv score-preview` fatally erroring on every run.

## [7.2.0] - 2026-08-28

### Added

- Add IMDb staleness detection that flags stored IMDb IDs disagreeing with TVMaze/TMDB, with a new `wp lwtv imdb` command for review.
- Add an opt-in longevity-weighted character scoring preview, not yet applied to live scores.
- Add per-finding repair buttons and a `--fix-it` CLI flag so debugger findings can be fixed directly instead of just reported.
- Add new/open/resolved tracking and debug log rotation with a CLI viewer to the debugger.
- Add a background "Run Scan" option for the Watch Term Check URL sweep, so it no longer requires the command line.
- Add existing-term suggestions to the Watch Providers tab before offering to create a duplicate term.

### Changed

- Watch-provider terms are now matched by normalized host instead of exact URL, and host collisions between terms are now detected.
- Hosts that repeatedly fail to answer are now retried a limited number of times instead of being checked forever.
- Consolidated character scoring into a single implementation shared by the live calculator and the CLI preview tool.

### Fixed

- Fixed trigger warnings adding to a show's score instead of subtracting from it.
- Fixed several long-standing copy-paste bugs in the admin validator tabs, including stale labels, missing translations, and mismatched security tokens.

## [7.1.15] - 2026-08-24

### Added

- Add a term-scoped watch-URL health check that classifies each provider link as ok, broken, blocked, or needing review (parking pages, off-domain redirects, or a mismatched provider name).
- Add a `wp lwtv debug watchurls` command that runs a full watch-URL health sweep.
- The Watch Term Check admin tab can now re-check just the flagged URLs instead of re-running a full scan.

### Changed

- Watch-URL health checks now run once per provider instead of once per show, cutting the number of requests needed to validate links.

### Removed

- Removed the old show-by-show URL validator and its unreachable tab.

## [7.1.14] - 2026-08-21

### Added

- Add a "Watch Providers" tool that lists hosts not yet registered in the provider taxonomy, ranked by real show usage, and registers them as terms in one click.
- Add a `wp lwtv waystowatch enrich` command that discovers a provider's display name directly from the host.
- Add `wp lwtv tmdb status` and `wp lwtv tmdb backfill` commands to fill in missing TMDB IDs for shows and actors from their existing IMDb IDs.

### Changed

- Ways to Watch link matching now trusts the provider taxonomy as the source of truth for display names, instead of a hardcoded guess table, and matches host/www/scheme variants in priority order so the most specific match always wins.
- The Watch Providers taxonomy admin screen now shows a per-term URL count.
- The validator's tab row is now a dropdown instead of a row of links.
- Shows with a score of 0 now render that score instead of hiding it.

### Fixed

- Fixed provider hostname matching that mangled names like watch.amazon.com into "Mazon".
- Fixed the show airdate check only reading the legacy meta key, which incorrectly flagged migrated shows as missing airdates.
- Fixed duplicate-show and duplicate-actor detection treating two entries with no IMDb ID as a match, and a dupe-override comparison that could never be true.
- Fixed a PHP deprecation warning from the debugger status option on fresh installs.
- Fixed escaping gaps in debugger and Ways to Watch link output.
- Fixed grammar in the actor/show IMDb "all clear" messages.

### Removed

- Removed unused actor wiki code and a dead admin hook.

## [7.1.13] - 2026-08-19

### Added

- The airdate calendar gains a sticky header carrying the timezone, a jump-to-today control, and a strip of the seven weekdays that links straight to any day with episodes.
- Each episode's dot now greys out once that episode has actually aired, so an episode earlier in today's schedule reads as past while the rest of the day still reads as upcoming.
- The post link under a single post can now be copied to the clipboard in place, announcing the result to screen readers, and falls back to an ordinary link when the clipboard is unavailable.
- Statistics phrasing gains "Fewer than an eighth", "Fewer than a fifth", and "Nearly all" so the shortfall wording tracks the real figure more closely.

### Changed

- The airdate calendar is now one day-grouped agenda instead of three competing views, with the Last and Next Week pagination and the "Week of…" heading retained.
- Days with no episodes are left out of the calendar rather than listed as empty rows, since the weekday strip already shows which days are quiet.
- The calendar now loads only the week it displays instead of fetching three weeks and rendering one, which removes two schedule parses from every page load.
- Categories and tags under a single post now sit together in a bordered card, categories as accent text and tags as outline pills, with the post link demoted below it.
- Style and script linting now covers every stylesheet and script in the theme and plugin; previously it reached only a handful of files, and the style autofixer could rewrite bundled Bootstrap sources.

### Fixed

- The calendar widget in the sidebar built its show links from an internal ID, which produced links that went nowhere.
- The current day's row in the calendar never picked up its highlight, so "Today" was badged but never tinted.
- A day with more than one episode emitted broken table markup, which was the likely source of odd row spacing.
- Anchor links to individual days used two different naming schemes depending on whether the day had episodes.
- The "Today" marker was a link nested inside a disabled button, so it could not be focused.
- The native-timezone display on the calendar had never rendered at all.
- Menu keyboard navigation leaked two variables into the global scope.
- The shortfall phrase ladder had rungs whose thresholds overstated the fraction they named, which could make the phrasing false.
- Several small style bugs surfaced by the wider lint sweep: a cancelled margin in the search form, a redundant duplicate rule in the statistics styles, and inconsistent spacing on the social share and search scope controls.
- Fixed dangling ACF issue where the custom TVMaze name wasn't linking up to the show.
- Fixed esc_html calls that should have been wp_kses_post.

### Removed

- The calendar's Grid and Calendar views, along with the tab strip and the `tvview` URL parameter that switched between them. Old tab links still land on the agenda.
- The calendar's tab script, and with it a jQuery dependency on that page.
- Dead calendar preloading code that had never run, including the thumbnail machinery only the removed Grid view used.

## [7.1.12] - 2026-08-13

### Added

- A single nation or station page gains a pullstats banner on its Sexuality, Gender, Formats, and Tropes views, counting the distinct terms tracked and the leading term's share.
- Those same four views each gain a leaders section suited to what their data supports: the show with the most characters of a given identity, the highest-scored show of each format, and the single most trope-heavy show.
- The Death → Characters view gains a Standout Numbers row: how many characters have died and come back more than once, which one has done it most often, and the deadliest single day on record.
- The Death → Characters view gains a Deaths by Decade row anchored to when each death was recorded, so a character who died in more than one decade appears in each of them.
- The Death → Shows view gains a Standout Numbers row covering the share of shows that have killed at least one queer character, the most lethal show by body count, and the highest death rate among shows with a real cast.
- The Death → Nations and → Stations views gain a Standout Numbers row with the total deaths on record, the share of countries or networks with any recorded death, and the deadliest of them by rate rather than by raw show count.

### Changed

- The Tropes view on a single nation or station page moves from ranked bars to the same donut its sibling views use, and now states that its shares are of total tags rather than of the shows themselves.
- Show death highlights read each show's own character and death counts instead of relying on the manually applied "dead queers" tag, so a show with recorded deaths that was never tagged is no longer missed.
- Death rate figures only count shows, countries, and networks with at least five tracked characters, so a lone small show can no longer read as totally lethal.
- The decade rows across the statistics section now sit inside a single bordered card rather than a loose grid.

### Fixed

- Tiles on the "by decade" rows drew a second nested box inside their own card.

## [7.1.11] - 2026-08-13

### Added

- The Actors section gains a Roles view, breaking every tagged show appearance down as Regular, Recurring, or Guest, with a most-prolific-actor card for each type.
- The Actors section gains an Unknown Actor view, which turns characters with no confirmed performer into a tracked figure instead of a silent gap: how many characters and shows are affected, their gender, sexuality, and role mix, the oldest and newest still-uncredited character, the shows carrying the most of them, and a dead-or-alive count.
- The Actors → Sexuality and → Gender views each gain a pullstats banner, an "Overlap" callout for actors whose orientation or gender tag alone understates their queerness, and a most-prolific-actor card per tracked term.
- The Actors overview gains a headline index of its own, with the count of actors who have a character on the air this year promoted to the lead spot since it has no page of its own.
- The Characters → Queer IRL view gains a Firsts row naming the oldest and newest character played by a queer actor and the oldest played by a trans actor.

### Changed

- The Characters → Queer IRL view replaces its donut and two progress bars, which showed the same split three times over, with a single waffle chart and legend.
- The Firsts lists on the Characters → Gender, → Sexuality, and → Queer IRL views now render as stat cards with the character named inline beside the year, matching the new prolific-actor cards.
- The "Who Plays the Roles" cards on the Actors overview now show proportional charts of each figure's share of all actors.
- The Actors → Sexuality and → Gender donuts move from pink to amber so the whole Actors section reads as one color family.
- The Actors → Gender donut is now a share of every actor rather than only cisgender ones, and shows Unknown as its own slice.

### Fixed

- The longest-running character record counted the calendar span between a character's first and last credited year, so a character written out mid-run was credited for years they were never on screen. It now counts only the years actually credited, which lowers the count for characters with gaps.
- The placeholder "Unknown" actor could win most-prolific and firsts leaderboards; it is now excluded from all of them.
- Stat cards in the characters color family fell back to amber in dark mode instead of their own green.

## [7.1.10] - 2026-08-11

### Added

- The Shows overview gains a headline index: one figure per statistics subpage, ordered to match the subnav and linking through to the full view, so the page doubles as a visual table of contents.
- The Shows overview gains a library band showing total seasons and episodes, displayed only when episode coverage is high enough to be meaningful.
- The Shows → Genres view gains a working Genre by Decade section, with one tile per decade showing that decade's top three genres.
- The Shows → Genres view gains a Genre Load breakdown of how many genres a show carries, a Common Genre Pairings panel, and a "Still Largely Uncharted" section reframing the long tail as genres queer TV has barely reached.
- The Shows → Tropes view gains a Trope Alignment row counting shows that carry at least one good, maybe, bad, or ploy trope, a Trope Load breakdown with a spotlight on the most trope-loaded show, a Mixed Alignment donut, and a Common Pairings list.
- The Shows → Intersectionality view gains an Intersection Load breakdown, a Single vs Multiple donut, and an Intersections by Decade grid.
- The Shows → Formats view gains a Format Mix by Decade row of compact donut tiles and a long tail callout naming the two smallest formats and their combined share.
- The Characters → Gender and → Sexuality views each gain a decade-by-decade identity mix and a "Firsts" list naming the earliest recorded character for every tracked identity.
- The Characters → Clichés view gains a Cliché Load breakdown with a spotlight on the most-clichéd character, and a Common Pairings panel for clichés that appear together on the same character.

### Changed

- The Characters → Most Clichés view becomes "Most" and expands from one leaderboard into five character records: most clichés, most shows, most actors, most resurrected, and longest-running. Each shows its record holder plus a top-five table, and categories with too little data leave ranks blank rather than padding them.
- The Characters overview is rebuilt with a headline index of its own; "Stories We Keep Telling" is replaced by "The Cliché Gap," which pairs the Dead cliché against characters written with no cliché at all, and "Played by Queer Actors" grows into a Casting Gap section stating how many times more often straight or cisgender actors are cast in queer roles.
- The Trope Gap cards on the Shows overview now show proportional charts and a computed callout of how much more likely a queer character is to be killed off than given a happy ending.
- Common Pairings on the Shows → Intersectionality view now link straight to the matching filtered shows archive.
- The Shows → Stars view now reads its gold, silver, bronze, and anti tier descriptions from the star terms themselves instead of hardcoded copy.
- Several headline and description sentences across the statistics views were reworded to read as complete sentences on their own.

### Fixed

- The "subtext" trope was counted in two scoring groups at once, where it canceled itself out in the show score while still counting against the total. It now counts only as a maybe trope, which changes the trope score for shows carrying it.
- Character death and longest-running records no longer double-count characters whose entries have been edited.
- Genre Load's chart legend rendered pink dots instead of matching its own bucket colors.
- Decade grouping miscounted which decade some shows and characters belonged to.
- The donut chart icon and the Trope Gap description text were too low-contrast in dark mode.

### Removed

- The Top Tropes and Top Genres panels and the decorative sparkline are gone from the Shows overview, since the headline index now carries that information.

## [7.1.9] - 2026-08-06

### Added

- Shows statistics gains a Scores tab with a score distribution histogram and median/90+/failing pull-stats, plus a Score Trend band on the main statistics page showing the average score of on-air shows per year.
- The statistics page gains a "Common Pairings" section showing which intersections most often co-occur on the same show.
- The Shows We Love It view now compares loved shows against the rest of the archive on average cast size, happy-ending rate, and death rate.

### Changed

- The Shows → Stars view replaces its donut chart with a medal podium and a callout rail of star totals, leading-tier share, and star rate.
- The Shows → Triggers view replaces its donut chart with a callout rail and true-scale bars showing the flagged-show rate and severity mix.
- The Shows → Worth It view is rebuilt as a hundred-square grid with score bars.
- Intersectionality is visible on show pages again: the single-show sidebar card and excerpt intersection icons now render correctly.
- Nations and stations with only a show or two now show an adaptive narrative and per-show catalog card instead of a near-empty chart.

### Fixed

- A missing or unregistered intersections taxonomy no longer causes a fatal error on the show intersectionality view.

## [7.1.8] - 2026-07-30

### Changed

- Statistics cache warming now collapses a burst of edits into a single, debounced comprehensive warm that trails the last edit, replacing the previous broken and death-only warming; a daily run keeps stats fresh even with no edits.
- The cliche leaderboard is now included in cache warming.
- Statistics and This Year pages load faster thanks to bulk slug resolution and cache priming that eliminate repeated per-row database queries.

### Fixed

- A failed statistics database query now degrades to empty output instead of throwing a fatal error across the nations, stations, on-air, this-year, and shared-format views.
- Canceled shows, new shows, and dead characters no longer silently drop from the current-year views when a year value's type differs.

### Removed

- Hid the not-yet-ready responsive settings from the UI.

## [7.1.7] - 2026-07-30

### Changed

- The Deaths by Month view now summarizes empty months as a count ("X months had no deaths") once more than three months recorded none, instead of listing every month name.

### Fixed

- The Deaths by Month graph and timeline no longer show future months of the current year as having recorded no deaths; past years still show the full calendar.
- CSS display for Faceted Search and CloudFlare Turnstile no longer overflows.

## [7.1.6] - 2026-07-29

### Added

- This Year Characters On Air view: an interactive A–Z bar graph that jumps to an alphabetized character directory, plus a By Show tab listing each show's cast.
- This Year Dead Characters (By Date) view: a deaths-by-month graph feeding an ordered death timeline.
- Single Nation and Station Overview fact-sheets, with a narrative summary, ratio and death-rate facts, a best-year callout, composition bars, and a top-show link.
- Google Analytics tracking for statistics CSV downloads, including the nation or station slug so single-term exports stay distinct.

### Changed

- Rebuilt the This Year Overview with cached statistics for faster page loads.
- Reworked the On Air / New / Canceled shows lists into a sticky A–Z jump bar over a two-column list, filing titles under their first significant word.
- "At a glance" metric rows now collapse to a 2×2 grid on tablet widths and a single column on phones.
- Font sizes across the statistics pages scale with the reader's root font size, and dark-mode colors were refreshed.

### Fixed

- Non-Latin character names are now counted in the Characters On Air graph instead of being silently dropped.
- Character listings no longer leak phantom, nameless cast members from draft revisions.

## [7.1.5] - 2026-07-24

### Added

- Improved the death callouts for the list, now including dates.

### Fixed

- Corrected erroneous death count, caused by counting drafts.
- Made indication of multiple deaths on a date more clear.

## [7.1.4] - 2026-07-24

### Added

- Run-to-run tracking for `wp lwtv audit`: each finding is tagged new, open, or resolved against the previous run.
- Acknowledge findings with `wp lwtv audit ignore` so known-acceptable flags stop recurring, and list them with `wp lwtv audit ignores`.
- Triage summary at the end of each audit run, broken down by issue type and status.
- `wp lwtv audit reset` to clear the stored audit baseline.

### Changed

- The audit run summary now prints to STDERR so `--format=csv`/`json` output can be redirected cleanly.

## [7.1.3] - 2026-07-24

- Add "last calculated" stats note with Redis-aware cache eviction
- New wp lwtv cache check and wp lwtv cache verify commands

## [7.1.2] - 2026-07-23

### Security

- Unpublished and privacy-hidden actor, show, and character records no longer leak through the public REST, stats, export, wikidata, or actor birthday endpoints.
- The public wikidata endpoint is now read-only for anonymous callers; live WikiData refreshes and metadata writes require an editor, closing an unauthenticated write and request-amplification path.
- A single blank-slug request can no longer trigger a full-table wikidata scan.
- Untrusted values are escaped across the calendar, author box, author social links, and related-posts archive to prevent stored cross-site scripting.
- Admin-only profile and ACF fields are enforced when saved, not just hidden in the interface.
- Outbound TVMaze and TMDB requests use HTTPS and validate response links against the expected host to prevent server-side request forgery, and stored TMDB ids are restricted to digits.

### Changed

- The anonymous wikidata endpoint response is now keyed by actor ID, matching the authenticated response shape.
- Updated the admin monitoring dashboard link.

## [7.1.1] - 2026-07-22

### Added

- Year-bar charts now reveal each year's value in a corner readout on hover.
- Coverage, average, and median per-show callouts on the intersectionality, stars, and triggers views.

### Changed

- On-air views now highlight the biggest year-over-year drop instead of a meaningless low-count year, and exclude the in-progress current year.
- The "Where queer TV lives" panel is now a proportional stacked-share bar with a legend naming the top networks and aggregating the rest to 100%.
- Year-bar charts label only the peak year on its bar; every other year's count appears in the hover readout.
- Shows with a known future end date are no longer counted as on air in years that haven't happened yet.
- Trope overview card links are restyled as buttons.
- Color tokens are normalized onto one consistent naming scheme, which slightly shifts some greys and reds.

## [7.1.0] - 2026-07-22

### Added

- Complete redesign of the statistics section, covering the Overview, Shows, Characters, Actors, Nations, Stations, Death, and This Year views.
- Most-Clichéd Characters leaderboard view.
- Average and median per-item callouts on the clichés, genres, and tropes views.
- CSV download for supported statistics views.
- Single-nation and single-station profiles alongside all-nations and all-stations counters and leaderboards.
- Light/Dark/Auto dark-mode switcher.

### Changed

- Statistics now render server-side with count-up and bar-grow animations instead of relying on JavaScript charts.
- Donut chart headlines and descriptions are now written from the real underlying data.
- Dark Mode toggle is now a true navbar toggle.

### Fixed

- Nation and station character and death totals are no longer understated when shows share the same counts.
- Statistics counts, cache invalidation, and query-variable escaping are corrected, and the builders now hold up when a query returns nothing.

### Removed

- Chart.js and its trendline and palette assets (replaced with inline SVGs).

### Updated

- NPM and Composer Packages

## [7.0.13] - 2026-07-14

### Added

- New Shows, Characters, and Actors no longer reuse a slug that an active AIOSEO redirect still points away from.

### Changed

- "Of the Day" content is now safe when the same cron runs on more than one server at once, so duplicate entries for the same day are no longer created.

### Fixed

- The actor WikiData debugger now matches birth and death dates regardless of storage format, and copied URLs keep their `https://` scheme so they can be pasted in directly.

### Updated

- @wordpress/scripts: ^32.6.0 -> ^33.0.0
- Bumped terser from 5.48.0 to 5.49.0.

## [7.0.12] - 2026-07-03

### Changed

- `lezactors_saved_wikidata` is no longer exposed via the REST API.

### Fixed

- Legacy "Ways to Watch" URLs now migrate correctly into the ACF repeater format instead of being dumped into the repeater's raw count field.
- Actor birth/death dates in invalid or unparsable formats no longer break the actor profile page.
- Death-date lookups (death count shortcode, "What Happened Today", Born/Died on This Day, and dead-character-by-year statistics) now match dates regardless of legacy or current storage format.
- Show alternate names now read correctly from ACF.

### Updated

- @wordpress/api-fetch: ^7.49.0 -> ^7.50.0
- @wordpress/babel-plugin-import-jsx-pragma: ^5.49.0 -> ^5.50.0
- @wordpress/block-editor: ^15.22.1 -> ^15.23.0
- @wordpress/blocks: ^15.22.0 -> ^15.23.0
- @wordpress/components: ^36.0.1 -> ^36.1.0
- @wordpress/data: ^10.49.0 -> ^10.50.0
- @wordpress/editor: ^14.49.1 -> ^14.50.0
- @wordpress/element: ^8.1.0 -> ^8.2.0
- @wordpress/i18n: ^6.22.0 -> ^6.23.0
- @wordpress/icons: ^15.0.0 -> ^15.1.0
- @wordpress/plugins: ^7.49.1 -> ^7.50.0
- @wordpress/scripts: ^32.5.1 -> ^32.6.0
- @wordpress/server-side-render: ^6.25.1 -> ^6.26.0

## [7.0.11] - 2026-06-30

### Changed

- Server side blocks (`author-box`, `glossary`, `tvshow-calendar`, `private-note`) now correctly declare `api_version` at the block-registration level rather than as a block attribute.

### Fixed

- Character/Show of the Day no longer runs twice during the daily cron.
- Saving only the "None!" trope no longer silently clears trope data; mixed selections correctly drop "None!" and keep the real tropes.
- Glossary block no longer throws a JavaScript error due to incorrect `this.props` usage.

### Removed

- Stale Gutenberg meta-box CSS workarounds that are no longer needed.

### Updated

- @wordpress/block-editor: ^15.22.0 -> ^15.22.1
- @wordpress/components: ^36.0.0 -> ^36.0.1
- @wordpress/editor: ^14.49.0 -> ^14.49.1
- @wordpress/plugins: ^7.49.0 -> ^7.49.1
- @wordpress/scripts: ^32.5.0 -> ^32.5.1
- @wordpress/server-side-render: ^6.25.0 -> ^6.25.1

## [7.0.10] - 2026-06-26

### Fixed

- Dead character role-type counts (regular/recurring/guest) now return correct results after ACF migrated repeater data from a single serialized meta value to individual sub-field meta rows.
- Taxonomy statistics pages now correctly count characters and deaths per show.
- "This Year" character lists now populate for shows airing in the current year.
- Actor excerpt cards on taxonomy archive pages now render with the correct post context.

## [7.0.9] - 2026-06-25

### Changed

- WP-CLI weekly debug cron consolidates actor checks (problems + iMDB) on Thursdays and shows checks (problems + iMDB) on Saturdays; Sundays now trigger a FacetWP force re-index instead.

### Fixed

- "Shows We Love" FacetWP facet now correctly indexes shows flagged as loved; ACF stores the `true_false` field as `1` rather than the legacy `on` value, which had caused all loved shows to be indexed as `no`.

## [7.0.8] - 2026-06-19

### Fixed

- Restored Summary
- Administrators can now actually enable ACF field group
- ACF Number Slider
- Accessibility colors
- Prevent two characters of the day.

### Removed

- Unused references to Postiz Plugin
- Unused integration with WP Rocket

## [7.0.7] - 2026-06-18

### Fixed

- Updated character details ACF group and improve show linking logic
- Improve Accessibility colors

## [7.0.6] - 2026-06-18

### Added

- Administrators can now enable ACF field group editing on production via a new "Enable ACF UX" toggle in Debugging Tools

### Changed

- Debugging Tools options page consolidates debug mode, log topics, and the new ACF UX toggle into a single ACF field group

### Removed

- Separate character queerness ACF field group removed; fields now live within the consolidated Characters field group

## [7.0.5] - 2026-06-17

### Added

- ACF field groups for Actors, Characters, and Shows consolidated into unified tabbed layouts, replacing multiple separate metabox panels
- Improved show search in the Character Appearances field: relevance ordering on search, exact-title matching for short terms

### Changed

- Post editor meta boxes restored to visible and scrollable layout under WordPress 7.0's revised block editor

### Removed

- CMB2 compatibility shim removed now that the ACF migration is complete

## [7.0.4] - 2026-06-17

### Fixed

- Failed Action Scheduler actions now respect the configured 3-day retention period after the Action Scheduler update introduced a dedicated `action_scheduler_retention_period_for_failed` filter

## [7.0.3] - 2026-06-16

### Fixed

- Cron Scripts (`--verbose` isn't a thing)
- OTD now knows how to handle ACF fields.

## [7.0.2] - 2026-06-16

### Added

- Draggable number slider for show Quality, Realness, and Screentime ratings, replacing radio buttons (0–5 scale)
- Actor Gender and Sexuality fields default to "Cisgender" and "Unknown" on new actor posts

### Fixed

- JSON export SQL queries now use prepared statements instead of raw value interpolation
- Taxonomy term shortcode output now escapes slugs, URLs, and term names against XSS
- Actor statistics overlay restored with loading spinner
- NPM Update

### Removed

- Deprecated IP-based Gravity Forms location population, superseded by NGINX

## [7.0.1] — 2026-06-15

### Added

- WP-CLI `migrate acf airdates` subcommand to backfill legacy CMB2 airdate data into ACF-compatible separate meta keys for all shows

### Changed

- ACF field editor is now hidden on production environments, preventing accidental field group edits outside of development

### Fixed

- Shows with a `current` finish date were incorrectly marked as off-air due to the value being cast to an integer (`0`) before the string check
- BYQ death list endpoint returned an empty array on page load and REST API requests due to an overly broad `wp_current_filter` guard

## [7.0.0] — 2026-06-15

### Added

- SearchWP integration with a search scope selector in the search modal, allowing users to choose which search engine to query
- Linear and exponential trendlines on charts via chartjs-plugin-trendline
- Post editor single-scroll layout for small screens in the block editor
- WP-CLI commands to migrate CMB2 data to ACF for show names, similar shows, auto-posting settings, watch term URLs, and debug logging

### Changed

- All CPT custom fields for actors, characters, and shows migrated from CMB2 to ACF Pro
- Plugin settings (auto-posting, debug logging, watch URLs) migrated from CMB2 to ACF
- TVMaze integration refactored to use ACF fields instead of CMB2 metaboxes

### Fixed

- Duplicate posts appearing in character and show queries
- Character image display: rounded styling is now configurable, alt text uses attachment IDs directly, and tab navigation IDs are consistent

### Removed

- CMB2 metaboxes for actors, characters, shows, and TVMaze (fully replaced by ACF Pro)
- Deprecated `Taxsync_Task` class

## [6.x.x] - 2024-03-18 to 2026-06-03

- See [v6 Changelog](docs/changelogs/v6.md)

## Prior to 2024-03-18

*Versions prior to 6.0.2 are not covered in this changelog. See git history for full detail.*
