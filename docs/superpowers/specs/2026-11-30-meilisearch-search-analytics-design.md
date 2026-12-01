# Meilisearch search analytics (#774): design

Status: draft for Mika's approval, 2026-11-30. Target branch: `release/8.0.1`.

## Why

Self-hosted Meilisearch has no query analytics. LezWatch.TV wants to see which searches visitors finish, which ones find nothing (missing shows, acronyms, ship names), which are slow, and how often search falls back past the timeout. That tells editors what to add and which synonyms to write. The site serves a community where names can be sensitive, so the log must hold no personal data, and must never show or export an actor's other names (dead names).

## Goals

- Log one row per finished search from the three places search runs: the header modal, the sidebar box, and the `/?s=` results page.
- No IP, user agent, user ID, cookie or session ID in the table, ever.
- Skip searches by anyone who can `edit_posts`.
- Search → Analytics: 7/30/90-day range, four summary cards, three report tables, CSV export, Clear.
- Daily pruning of rows older than 90 days.
- Logging adds no latency to search.

## Non-goals

- Click-through tracking (which result was clicked, its position).
- Per-visitor history or anything that links two searches to one person beyond a 5-second dedupe window.
- Logging the admin tools (Rules "Test a search", Compare): they never call the log.
- Charts.

## Anti-goals (a failure even if it works)

- A dead name readable anywhere in the admin, the CSV, or the table.
- A public endpoint that lets one person grow the table without bound.
- Any added wait on a keystroke, a result click or the results page render.

## Decisions (Mika, 2026-11-30)

1. **Other names are masked, full-name match only.** A term is stored as the placeholder `(hidden name)` when, folded, it equals an actor's other name or contains one as whole words. "jane doe" and "jane doe shows" are masked; "jane" alone is not. Scope, hits, timing and fallback are kept, so totals stay right.
   - **One-word other names mask only the whole search** (Mika, option 2): with an other name "Alex", the search "alex" is masked, "alex danvers" is not. Names of two or more words mask any search containing them as whole words.
2. **The modal and sidebar log through a public endpoint** (`POST lwtv/v1/search-log`). Logging only the results page was considered and rejected: it misses the searches that end in the modal, including the abandoned zero-result ones.
3. **Abuse limit: no IP at all.** A site-wide ceiling of rows per minute; beyond it, rows are dropped silently.
4. **Reports live on their own page, Search → Analytics**, not a Settings tab.

## Approaches considered (where the reports live)

- **Own page, Search → Analytics (chosen).** A submenu next to Rules, Compare and Settings. Keeps clear of #773, which is editing the Settings tab list. Shares the admin bundle's entry (`admin/src/index.js`, one line).
- Tab in Search → Settings. The issue's first suggestion; reuses the tab shell. Rejected by Mika.

For the log path itself there was one sensible build: browser beacon → REST → one INSERT/UPDATE. Routing the modal's searches through WordPress (adds a hop per keystroke) and appending the term to result URLs (page cache means PHP never runs) were ruled out.

## How it works today (relevant facts)

- `inc/js/meili-search.js`: the modal sends one `/multi-search` across the four indexes (`shows`, `characters`, `actors`, `content`) from the browser with the public search key; its tabs only change what's shown. Search debounce `Modal_Config::DEBOUNCE` = 150 ms. Timeout is `cfg.timeout`, from Search → Settings (500–5,000 ms, default 2,000). On failure `fail()` hands over to the SearchWP modal if present, else shows "unavailable". Enter submits the modal's `<form>` to `/?s=`.
- `startInline()` in the same file: the sidebar box, narrowed by `type` radio pills, same debounce and timeout.
- `class-search-page.php`: the `/?s=` page runs its `multi_search` in PHP at `pre_get_posts`; `fail()` leaves the query to WordPress's own search. `?type=` picks the tab (`Search_Params::type()`), `?paged=` the page.
- `Modal_Switch` / `Search_Modal::enabled()`: Meilisearch serves everyone, editors only, or no one.
- Actors' other names: `lezactors_other_names` repeater, cleaned by `Actor_Document::other_names()`; marked private, never returned by search.
- Table pattern: `Relationships\Store::maybe_install()` (version option + `dbDelta` + failure transient).
- Daily job: `run_cron_daily()` in `wp-cli/cli-generate.php` (`wp lwtv generate cron daily`, server crontab).
- Compare page (`assets/compare.js`) has a search field `#lwtv-meili-q`; it doesn't read a query from the URL yet.

## Design

### Table `{$wpdb->prefix}lwtv_search_logs`

As in the issue: `id`, `query_term varchar(191)`, `index_scope varchar(32)` (default `all`), `hits_count int unsigned`, `response_time_ms int unsigned`, `used_fallback tinyint(1)`, `created_at datetime` (UTC, written by PHP with `gmdate()`, not `CURRENT_TIMESTAMP`, so it doesn't depend on the DB server's zone), plus keys on `created_at`, `(query_term, hits_count)`, `(used_fallback, created_at)`. Charset from `$wpdb->get_charset_collate()`. Created by `Search_Log_Store::maybe_install()` on `admin_init` and before the first write, following the char-links pattern (`lwtv_search_logs_db_version`).

### What counts as one search

| Where | Logged when | Scope | Hits | Time |
|---|---|---|---|---|
| Modal | 750 ms with no typing after a completed search; a result click; a tab click; the modal closing; `pagehide` | `all` | sum of the four totals | round trip, `performance.now()` around the fetch |
| Modal, on failure/timeout | at once | `all` | 0 | time until the failure |
| Sidebar box | same triggers (pill change instead of tab click; the list hiding instead of close) | picked pill, or `all` | the shown scope's total (picked) or sum (`all`) | round trip |
| `/?s=` page | from the browser on load, page 1 only, through the same endpoint | `?type=` value (`all` or one index) | the page's count for that scope, printed into the page | the visitor's wait for the page: `PerformanceNavigationTiming.responseStart` |

**Why the results page logs from the browser** (builder check, my call): production page-caches search URLs for logged-out visitors (`/?s=supergirl` answered `X-Cache-Status: MISS`, then `HIT`). PHP runs only on a miss, so PHP-side logging would drop every cached repeat. The page prints `{q, scope, hits, fallback}` for page 1 into a `<script type="application/json" id="lwtv-search-log">` (absent on later pages, for editors, and when the page wasn't served by Meilisearch or its fallback), and the theme script sends it with the visitor's token. On a cached page the hit count and fallback flag are those of the render that filled the cache; accepted.

- Each completed search replaces the one pending entry; a trigger sends the pending entry once and clears it. A new keystroke cancels the 750 ms timer.
- **Enter in the modal or the sidebar box** (my call for the sidebar) drops the pending entry: the results page logs that search. If the pending entry was already sent (the visitor paused, then pressed Enter), the same search is counted twice. Accepted: the results page is a new page load with a new token, and putting the token in the URL would put it in shared links.
- Fallback rows (`used_fallback = 1`) don't have a meaningful hit count and are left out of the zero-result rate and table.
- The browser sends with `navigator.sendBeacon()` (JSON blob), falling back to `fetch( …, { keepalive: true } )`. Neither is awaited.

### Skipping editors

- PHP adds `log: false` to the modal config (`#lwtv-meili-config`) when the current user can `edit_posts`. The script then never calls the endpoint. (Logged-in pages bypass the page cache, so a cached page always says `log: true`.)
- Backstop on the endpoint: `wp_validate_auth_cookie( '', 'logged_in' )` gives the user, and a user who can `edit_posts` is dropped. Beacons carry cookies but not the REST nonce, so `current_user_can()` alone would see a visitor.
- The results page doesn't print its log entry for a user who can `edit_posts` (logged-in pages aren't served from the page cache).

### Endpoint `POST lwtv/v1/search-log`

Public (`permission_callback` `__return_true`), always answers `204` with no body, whether the row was written, updated or dropped, so it reveals nothing. Steps, in order:

1. **Same site:** the `Origin` header (or `Referer` when there's no `Origin`) must be this site's host. Otherwise drop.
2. **Editor backstop** (above).
3. **Validate** (`Build\Search_Log_Entry::validate()`): term trimmed, internal whitespace collapsed, 1–191 characters (mb); scope in `all, shows, characters, actors, content`; hits integer 0–10,000,000; time integer 0–60,000; fallback boolean; token `/^[a-f0-9]{32}$/`. Anything else drops the whole entry.
4. **Mask** (`Build\Search_Log_Mask`): below.
5. **Cap:** a counter in a transient keyed by the current UTC minute (`lwtv_search_log_rate_<YmdHi>`, 2-minute expiry). At `Search_Log_Endpoint::CAP_PER_MINUTE` = 120 rows, drop. Approximate under races without a persistent object cache; that's fine for a ceiling. (changed during build: the cap counts this minute's rows in the table itself, `Search_Log_Store::count_since()`, an indexed `created_at >=` count, and drops at 120. The transient get/set raced: 200 parallel posts wrote 193 rows. With the table count the overshoot is bounded by the number of requests in flight at once; 200 parallel posts wrote 120. There is no cap transient. Dedupe updates add no row, so they don't count.)
6. **Dedupe** (`Build\Search_Log_Dedupe::decide()`): a transient per token (`lwtv_search_log_t_<token>`, 10-second expiry) holds `{id, term, at}` of the last row it wrote. If the new term starts with the stored term, or the stored term starts with the new one (backspacing), and less than 5 seconds have passed, **update** that row (term, scope, hits, time, fallback, created_at); else **insert**. A masked row stores the placeholder in the transient, so a later term can't be compared against the real name. The results page's entry comes with its own new token, so it never merges with the modal's rows.
7. Write through `$wpdb->insert()` / `$wpdb->update()` with formats.

The token is random per page load (`crypto.randomUUID()` without dashes), lives in memory only, and is never written to the table.

### Masking other names

- `Build\Search_Log_Mask::fold( string )`: lowercase (mb), accents stripped like `remove_accents()` (passed in, since `build/` can't call WordPress: the WordPress side folds names before caching, and the class takes a fold callable so tests can use a plain one), whitespace collapsed, trimmed. (changed during build: `fold()` also NFKC-normalises when `Normalizer` exists, removes format characters (`\p{Cf}`, zero-width), and turns every run of non-letter/mark/digit characters into one space, not just whitespace. Otherwise `jane-doe`, `(jane doe)` or `jane doe's` slipped past a whole-word match. So `alex's` folds to `alex s` and a one-word name doesn't mask it.)
- `Search_Log_Mask::masked( string $term, string[] $folded_names ): bool`: true when the folded term equals a name; or, for a name of two or more words, when the term contains it bounded by start/end or a space. A one-word name masks only an equal term.
- The folded name list is built from **every** actor's `lezactors_other_names` (any status except `auto-draft`, trash included: an actor unpublished for privacy is the case that matters; my call) through `Actor_Document::other_names()`, stored in an option (`lwtv_search_log_masks`, autoload off), and rebuilt on actor save, status change (`transition_post_status`) and delete. Built lazily if missing. Each name is folded and de-duplicated; names under 2 characters are skipped.
- **Rebuilding also masks old rows** (my call, from the anti-goal): when the list gains names, the store reads the distinct unmasked terms in the table (90 days at most), runs `masked()` on each in PHP, and updates the matching rows to the placeholder through `prepare`. Done in the same request as the rebuild; distinct terms over 90 days are expected in the low thousands.
- Masked rows store `(hidden name)` (a constant, not translated, so the stored value never varies). The admin shows the translated label "(hidden name)" in its place, with no Test or Add synonym link.

### Reports: Search → Analytics

A submenu page (`manage_options`), React screen in the existing admin bundle (`lwtv-meili-analytics-root`). Range picker 7 / 30 / 90 days (default 7, kept in the URL as `&range=`). Admin REST routes under `lwtv/v1/meili-analytics` with `manage_options` and the REST nonce.

- **Range maths** (`Build\Search_Log_Range::bounds( int $days, int $now, string $tz )`): start of the site-time day `days - 1` days ago to now, returned as UTC `Y-m-d H:i:s` for SQL. Any value other than 7/30/90 becomes 7.
- **Cards:** Total searches; Zero-result rate (zero-hit rows ÷ non-fallback rows); Average response time (ms, all rows); Fallback rate (fallback rows ÷ all rows). An empty range shows "No searches logged in this range." instead of 0%s.
- **Top zero-result queries:** non-fallback rows with 0 hits, grouped by term + scope, count descending, top 50. Link "+ Add synonym" → Search → Rules.
- **Top queries:** grouped by term + scope, count, average hits, top 50. (changed during build: average hits is taken over non-fallback rows only; a group that is all fallbacks has a null average, shown as a dash.) Link "Test" → Search → Compare with `&q=<term>` (Compare reads it once on load and runs the search).
- **Slow and fallback queries:** rows with `used_fallback = 1` or `response_time_ms > 1500`, grouped by term + scope, count, average time, fallback count, top 50.
- SQL does the grouping (`$wpdb->prepare`); `Build\Search_Log_Report` shapes rows (types, rounding, rates, masked flag).
- **CSV:** one row per logged search in the range: `created_at` (site time), term, scope, hits, time, fallback. Built by `Build\Search_Log_Csv::rows()`. Served by `admin-post.php?action=lwtv_search_log_csv` with a nonce and `manage_options`, so the browser downloads it as a file. A leading `=`, `+`, `-` or `@` in a term is prefixed with `'` (formula injection).
- **Clear:** deletes every row (`TRUNCATE` is avoided; `DELETE` keeps it simple with prepare), after a confirmation dialog. Also clears nothing else.

### Pruning

`Search_Log_Store::prune()` deletes rows with `created_at` older than 90 days (UTC, computed in PHP, passed through `prepare`). Called as a new step in `run_cron_daily()`, alongside the other maintenance. One DELETE, no HTTP, so it belongs with the daily run rather than a separate Action Scheduler action. Also available as `wp lwtv meili analytics prune` for checking.

## Pure classes (test-first, `tests/unit/Meilisearch/`)

`Search_Log_Entry` (validation), `Search_Log_Dedupe` (update vs insert), `Search_Log_Mask` (fold + match), `Search_Log_Range` (bounds), `Search_Log_Report` (cards and table shapes), `Search_Log_Csv` (rows + formula guard), `Search_Log_Cap` (allow at count/cap).

The JS finalisation (pending entry, 750 ms timer, triggers) is written as small exported pure helpers in `meili-search.js`, like `strongestTab()`, and checked in the browser on lwtv.local; the repo has no JS test runner.

## Constraints

- Logging never blocks: no awaited request, no work in the search path beyond setting a timer.
- `build/` classes touch no WordPress.
- All strings in `lwtv-underscores`; rem font sizes; WP admin components so the admin color schemes and phone width work.
- Keep edits to shared files small (#773 in parallel): `admin/src/index.js` (one screen line), `class-meilisearch.php` (one register line), `class-search-menu.php` if needed, `docs/plugin-structure.txt`, the Meilisearch docs.
- Never touch the Status tab or Rules app beyond the links.

## Docs

`docs/architecture/meilisearch.md` (analytics section: what's logged, masking, endpoint limits), `docs/runbooks/meilisearch.md` (reading the reports, Clear, prune by hand), `docs/operations/cron-schedule.md` (new daily step), `docs/plugin-structure.txt`.

## Left to the builder

- Exact component layout of the Analytics screen, within WP admin components.
- Naming of the non-build classes (`Search_Log_Store`, `Search_Log_Endpoint`, `Search_Analytics_Page`, `Search_Analytics_Rest`).
- Where the results page prints its log entry (search.php or a hook), as long as it's page 1 only and skipped for editors.
