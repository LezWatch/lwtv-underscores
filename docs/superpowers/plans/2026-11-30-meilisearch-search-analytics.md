# Meilisearch Search Analytics Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Log finished visitor searches (no personal data, other names masked) and report them on Search → Analytics (#774).

**Architecture:** The browser (modal, sidebar box, results page) sends one JSON beacon per finished search to a public REST route, which checks origin, skips editors, validates, masks, caps and dedupes before one INSERT/UPDATE into `{prefix}lwtv_search_logs`. Pure rules live in `meilisearch/build/` and are unit-tested; WordPress glue (table, REST, admin page, cron step) is verified on lwtv.local. The admin screen is a new React screen in the existing Search admin bundle.

**Tech Stack:** PHP 8.1+ (WordPress, `$wpdb`, `dbDelta`), PHPUnit (no WP), vanilla JS module (`inc/js/meili-search.js`), `@wordpress/scripts` React app (`plugins/lwtv-plugin/php/meilisearch/admin/`).

**Spec:** `docs/superpowers/specs/2026-11-30-meilisearch-search-analytics-design.md` (approved by Mika 2026-11-30).

## Global Constraints

- Never commit, merge or push without Mika's approval in the same turn. Steps below say "stop for commit approval", not "commit".
- Meilisearch writes only to `local_*` indexes (this feature makes none).
- Never print or log keys.
- No IP, user agent, user ID, cookie or token in the table or in any log line.
- Placeholder stored for masked terms: `(hidden name)` (constant `Search_Log_Mask::PLACEHOLDER`, untranslated).
- Scopes: `all`, `shows`, `characters`, `actors`, `content`.
- Finalise after 750 ms without typing; dedupe window 5 s; per-token transient 10 s; cap 120 rows per UTC minute; slow threshold `response_time_ms > 1500`; tables top 50; ranges 7/30/90 (default 7); prune older than 90 days.
- Term 1–191 characters (mb) after trim + whitespace collapse; hits 0–10,000,000; time 0–60,000; token `/^[a-f0-9]{32}$/`.
- `build/` classes touch no WordPress. SQL through `$wpdb->prepare` (or `$wpdb->insert/update/delete` with formats).
- Admin REST: `manage_options` + REST nonce. Log endpoint: public, always `204`, no body.
- Text domain `lwtv-underscores`; rem font sizes; WP admin components (admin colour schemes, phone width).
- `nvm use` (Node 24) before npm; JS formatting via `npm run fix:js` (or `npx wp-scripts lint-js --fix <file>`), never bare `npx prettier`.
- Keep shared-file edits small (#773 in parallel): `admin/src/index.js`, `class-meilisearch.php`, `docs/plugin-structure.txt`, Meilisearch docs. Don't touch the Status tab or the Rules app.
- New build classes need a `require_once` in `tests/bootstrap.php`.

## Review Focus

1. **A one-word other name that is also a common search word** ("alex") must mask only the exact search "alex", never "alex danvers": `SearchLogMaskTest::test_one_word_name_masks_only_whole_search` (Task 2).
2. **Unicode and accents in terms and names** ("Zoë", "ŁUKASZ", Japanese titles): folding matches regardless of case/accents, length counts characters not bytes: `SearchLogEntryTest::test_term_length_counts_characters`, `SearchLogMaskTest::test_accent_and_case_folding` (Tasks 1, 2).
3. **Backspacing and retyping within the window** ("supergirl" → "super" → "superman"): "super" updates the row, "superman" (starts with "super") updates it again — one row ends as "superman"; a different word ("batwoman") inserts: `SearchLogDedupeTest::test_backspace_then_new_branch_updates` (Task 3).
4. **Range boundaries in site time** (a search at 23:59 site time on the first day is in a 7-day range, one at 00:00 eight days back isn't; DST change inside the range): `SearchLogRangeTest::test_start_is_site_midnight_across_dst` (Task 4).
5. **Spreadsheet formula and comma/quote/newline terms in CSV** (`=HYPERLINK(...)`, `"x, y"`, a term with a newline is impossible after whitespace collapse): `SearchLogCsvTest::test_formula_terms_are_prefixed` (Task 4).

---

### Task 1: Entry validation, origin check, cap

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/build/class-search-log-entry.php`
- Create: `plugins/lwtv-plugin/php/meilisearch/build/class-search-log-cap.php`
- Modify: `tests/bootstrap.php` (two requires)
- Test: `tests/unit/Meilisearch/SearchLogEntryTest.php`, `tests/unit/Meilisearch/SearchLogCapTest.php`

**Interfaces:**
- Produces: `LWTV\Meilisearch\Build\Search_Log_Entry::SCOPES` (string[]), `::validate( mixed $body ): ?array` → `array{term:string, scope:string, hits:int, ms:int, fallback:bool, token:string}` or null; `::same_site( ?string $origin, ?string $referer, string $home_host ): bool`.
- Produces: `Search_Log_Cap::CAP = 120`, `::key( int $now ): string` (`'lwtv_search_log_rate_' . gmdate( 'YmdHi', $now )`), `::allow( int $count ): bool` (`$count < CAP`).

- [ ] **Step 1: Write failing tests.** Body keys sent by the browser: `q`, `scope`, `hits`, `ms`, `fallback`, `token`.
  - `test_valid_entry_is_cleaned`: `['q' => "  Kara \t Danvers ", 'scope' => 'shows', 'hits' => 3, 'ms' => 120, 'fallback' => false, 'token' => str_repeat('a', 32)]` → `term` `'Kara Danvers'`, others as given.
  - `test_rejects` (data provider), each returns null: non-array body; empty/space-only `q`; 192-char `q`; scope `'posts'`; hits `-1`, `10000001`, `'3'`, `3.5`; ms `60001`; fallback `'yes'`; token `'abc'`, 32 uppercase hex, missing.
  - `test_fallback_accepts_0_and_1`: `0`/`1` → false/true.
  - `test_term_length_counts_characters`: 191 × `'é'` accepted; 192 rejected.
  - `test_same_site`: origin `https://lezwatchtv.com` vs host `lezwatchtv.com` true; `https://evil.test` false; null origin + referer `https://lezwatchtv.com/?s=x` true; both null false; origin `null` (string) false; host compare case-insensitive; `https://lezwatchtv.com.evil.test` false.
  - Cap: `test_key_is_per_utc_minute` (`key( 1764460800 )` === `'lwtv_search_log_rate_202511300000'`), `test_allow_below_cap` (119 true, 120 false).
- [ ] **Step 2:** `vendor/bin/phpunit --filter 'SearchLogEntry|SearchLogCap'` → FAIL (class not found).
- [ ] **Step 3:** Implement both classes. Collapse whitespace with `preg_replace( '/\s+/u', ' ', … )`; length with `mb_strlen`; host from `wp`-free `parse_url( …, PHP_URL_HOST )`.
- [ ] **Step 4:** Same filter → PASS. Then `vendor/bin/phpunit` → all PASS.
- [ ] **Step 5:** Stop for commit approval (no commit without Mika).

### Task 2: Masking other names

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/build/class-search-log-mask.php`
- Modify: `tests/bootstrap.php`
- Test: `tests/unit/Meilisearch/SearchLogMaskTest.php`

**Interfaces:**
- Produces: `Search_Log_Mask::PLACEHOLDER = '(hidden name)'`; `::fold( string $s, ?callable $strip = null ): string` (mb lowercase, then `$strip` (WordPress passes `'remove_accents'`), whitespace collapsed, trimmed); `::names( array $raw, ?callable $strip = null ): string[]` (fold each, drop under 2 characters, unique, in order); `::masked( string $term, array $folded_names, ?callable $strip = null ): bool`.

- [ ] **Step 1: Failing tests.** Tests use a strip callable `fn( $s ) => strtr( $s, [ 'é' => 'e', 'ë' => 'e', 'ł' => 'l' ] )`.
  - `test_full_name_equal_masks`: names `['jane doe']`, term `'Jane Doe'` → true.
  - `test_multiword_name_inside_term_masks`: `'jane doe shows'`, `'the jane doe story'` → true; `'janedoe'`, `'jane does'`, `'jane'` → false.
  - `test_one_word_name_masks_only_whole_search`: names `['alex']`: `'alex'`, `' ALEX '` true; `'alex danvers'`, `'alexa'` false.
  - `test_accent_and_case_folding`: names from `names( ['Zoë Łane'], $strip )` → `['zoe lane']`; term `'ZOE LANE'` → true.
  - `test_names_skips_short_and_duplicates`: `['A', 'Jane Doe', 'jane  doe', '']` → `['jane doe']`.
  - `test_no_names_masks_nothing`: `masked( 'jane doe', [] )` → false.
- [ ] **Step 2:** `vendor/bin/phpunit --filter SearchLogMask` → FAIL.
- [ ] **Step 3:** Implement. Multi-word match: `str_contains( ' ' . $term . ' ', ' ' . $name . ' ' )` on folded strings; one-word name (no space): `$term === $name`.
- [ ] **Step 4:** Filter → PASS; full suite PASS.
- [ ] **Step 5:** Stop for commit approval.

### Task 3: Dedupe rule

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/build/class-search-log-dedupe.php`
- Modify: `tests/bootstrap.php`
- Test: `tests/unit/Meilisearch/SearchLogDedupeTest.php`

**Interfaces:**
- Produces: `Search_Log_Dedupe::WINDOW = 5`; `::decide( ?array $prev, string $term, int $now ): ?int` — `$prev` is `array{id:int, term:string, at:int}` from the token transient; returns the row id to update, or null to insert.

- [ ] **Step 1: Failing tests.**
  - `test_no_previous_inserts` (null → null).
  - `test_extension_within_window_updates`: prev `['id'=>7,'term'=>'super','at'=>100]`, `'supergirl'`, now 104 → 7.
  - `test_backspace_updates`: prev term `'supergirl'`, `'super'` → 7.
  - `test_backspace_then_new_branch_updates`: prev `'super'`, `'superman'` → 7.
  - `test_unrelated_term_inserts`: prev `'super'`, `'batwoman'` → null.
  - `test_window_edge`: now = at + 5 → null; at + 4 → 7.
  - `test_case_insensitive_prefix`: prev `'Super'`, `'supergirl'` → 7.
  - `test_masked_previous_never_merges`: prev term `Search_Log_Mask::PLACEHOLDER`, `'(hidden name) x'` → null.
- [ ] **Step 2:** Filter `SearchLogDedupe` → FAIL.
- [ ] **Step 3:** Implement with `mb_strtolower` and `str_starts_with` both ways.
- [ ] **Step 4:** PASS; full suite PASS.
- [ ] **Step 5:** Stop for commit approval.

### Task 4: Range, report shapes, CSV rows

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/build/class-search-log-range.php`, `class-search-log-report.php`, `class-search-log-csv.php`
- Modify: `tests/bootstrap.php`
- Test: `tests/unit/Meilisearch/SearchLogRangeTest.php`, `SearchLogReportTest.php`, `SearchLogCsvTest.php`

**Interfaces:**
- Produces: `Search_Log_Range::DAYS = [7, 30, 90]`; `::days( mixed $raw ): int` (not in DAYS → 7); `::bounds( int $days, int $now, \DateTimeZone $tz ): array{days:int, start:string, end:string}` (UTC `Y-m-d H:i:s`; start = site-time midnight of the day `days - 1` before today; end = `$now`).
- Produces: `Search_Log_Report::LIMIT = 50`, `::SLOW_MS = 1500`; `::summary( array $agg ): array{total:int, zero_rate:?float, avg_ms:?int, fallback_rate:?float}` from `$agg` = `{total, zero, non_fallback, fallback, avg_ms}` (strings from `$wpdb`): rates are percentages rounded to 1 decimal, null when their denominator is 0; `avg_ms` rounded int, null when total 0.
- Produces: `Search_Log_Report::rows( array $rows ): array` — each SQL row (`query_term, index_scope, searches, avg_hits?, avg_ms?, fallbacks?`) to `{term:string, scope:string, searches:int, avg_hits?:float (1 dp), avg_ms?:int, fallbacks?:int, masked:bool}`; keys present only when the SQL row has them.
- Produces: `Search_Log_Csv::HEADER = ['searched_at', 'term', 'scope', 'hits', 'response_ms', 'fallback']`; `::rows( array $rows, \DateTimeZone $tz ): array` — header first, then one list per DB row (`created_at` UTC → site `Y-m-d H:i:s`, fallback `'yes'`/`'no'`, terms starting with `=`, `+`, `-`, `@` prefixed with `'`).

- [ ] **Step 1: Failing tests.**
  - `test_days_normalises`: `'30'` → 30, `90` → 90, `14`, `null`, `'abc'` → 7.
  - `test_start_is_site_midnight`: tz `America/New_York`, now `2026-11-30 15:00:00 UTC`, 7 days → start `'2026-11-24 05:00:00'`, end `'2026-11-30 15:00:00'`.
  - `test_start_is_site_midnight_across_dst`: same tz, now `2026-11-05 12:00:00 UTC`, 7 days → start `'2026-10-30 04:00:00'` (EDT midnight).
  - `test_summary_rates`: agg `{total:'10', zero:'2', non_fallback:'8', fallback:'2', avg_ms:'345.6'}` → `{total:10, zero_rate:25.0, avg_ms:346, fallback_rate:20.0}`.
  - `test_summary_empty`: all zeros/null → `{total:0, zero_rate:null, avg_ms:null, fallback_rate:null}`.
  - `test_rows_shapes_and_flags_masked`: row with term `'(hidden name)'` → `masked` true; `avg_hits '2.345'` → 2.3; `avg_ms '1500.5'` → 1501 (round half up).
  - `test_csv_rows`: header; one row `created_at '2026-11-30 05:30:00'` in `America/New_York` → `'2026-11-30 00:30:00'`, fallback `1` → `'yes'`.
  - `test_formula_terms_are_prefixed`: `'=HYPERLINK("x")'` → `"'=HYPERLINK(\"x\")"`; `'+1'`, `'-x'`, `'@x'` prefixed; `'a=b'` untouched.
- [ ] **Step 2:** Filter `'SearchLogRange|SearchLogReport|SearchLogCsv'` → FAIL.
- [ ] **Step 3:** Implement with `DateTimeImmutable` (`setTimezone`, `modify( 'midnight' )`, `modify( '-' . ( $days - 1 ) . ' days' )`).
- [ ] **Step 4:** PASS; full suite PASS.
- [ ] **Step 5:** Stop for commit approval.

### Task 5: Table, store, mask list, pruning

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/class-search-log-store.php`
- Create: `plugins/lwtv-plugin/php/meilisearch/class-search-log-masks.php`
- Modify: `plugins/lwtv-plugin/php/meilisearch/class-meilisearch.php` (register the new classes, one block)
- Modify: `plugins/lwtv-plugin/php/wp-cli/cli-generate.php` (`run_cron_daily()`: prune step after the debug checker)
- Modify: `plugins/lwtv-plugin/php/wp-cli/cli-meili.php` (`@subcommand analytics` with actions `prune`, `masks`)

**Interfaces:**
- Consumes: Tasks 2, 4.
- Produces `Search_Log_Store` (all static, like `Relationships\Store`): `DB_VERSION = '1'`, `DB_VERSION_OPTION = 'lwtv_search_logs_db_version'`, `INSTALL_FAILED_TRANSIENT = 'lwtv_search_logs_install_failed'`, `RETENTION_DAYS = 90`; `table(): string`; `maybe_install(): void`; `insert( array $entry, string $term ): int` (entry from `Search_Log_Entry::validate()`, `$term` already masked; `created_at` = `gmdate( 'Y-m-d H:i:s' )`; returns id or 0); `update( int $id, array $entry, string $term ): bool`; `prune( int $now ): int`; `clear(): int`; `summary( string $start, string $end ): array`; `zero( $start, $end ): array`; `top( $start, $end ): array`; `slow( $start, $end ): array` (SQL rows for `Search_Log_Report`, `LIMIT` and `SLOW_MS` from it; order `searches DESC, query_term ASC`); `csv( $start, $end ): array` (raw rows, `created_at ASC`); `mask_existing( array $folded_names ): int`.
- Produces `Search_Log_Masks`: `OPTION = 'lwtv_search_log_masks'`; `names(): array` (folded list; builds when the option is missing); `rebuild(): void` (build; save with autoload off; if any name is new, `Search_Log_Store::mask_existing()`); `register(): void` hooks `acf/save_post` (priority 20, actors only), `transition_post_status` (actors), `deleted_post` (actors) → `rebuild()`.

- [ ] **Step 1:** Implement `maybe_install()` per the spec's schema, copying `Relationships\Store::maybe_install()`'s version option + `SHOW TABLES` check + failure transient. Hook it on `admin_init`, and call it from `insert()` when the version option is stale.
- [ ] **Step 2:** Implement queries per the spec ("Reports" section). `mask_existing()`: `SELECT DISTINCT query_term … WHERE query_term <> %s` (placeholder), `masked()` in PHP with `'remove_accents'`, then one `$wpdb->update()` per matching term.
- [ ] **Step 3:** Implement `Search_Log_Masks::build()`: actor IDs from `wp_postmeta` key `lezactors_other_names` with `meta_value > 0`, **joined to `wp_posts`** on `post_type = 'post_type_actors'` and `post_status <> 'auto-draft'` (revisions carry ACF meta too); names via `Actor_Document::other_names( get_field( 'lezactors_other_names', $id, false ), html_entity_decode( get_the_title( $id ) ) )`; then `Search_Log_Mask::names( …, 'remove_accents' )`.
- [ ] **Step 4:** Daily step in `run_cron_daily()`: `\WP_CLI::log( sprintf( 'Pruned %d search log rows.', Search_Log_Store::prune( time() ) ) );`. CLI: `wp lwtv meili analytics prune` (prints count), `wp lwtv meili analytics masks` (rebuilds; prints only the **count** of names, never names).
- [ ] **Step 5: Live check on lwtv.local** (after Mika points the symlink at this worktree; ask, don't change it): `wp eval` → table exists with the spec's columns and keys (`SHOW CREATE TABLE`); insert a row with `created_at` 91 days ago and one today via `$wpdb->insert`, run `wp lwtv meili analytics prune` → `Pruned 1`; `wp lwtv meili analytics masks` prints a count > 0; add a throwaway row whose term is a known other name (read it with `wp eval`, never print it to the transcript; compare by count), rebuild → `SELECT COUNT(*) … WHERE query_term = '(hidden name)'` went up by 1. Clean up throwaway rows.
- [ ] **Step 6:** `composer lint`, `TMPDIR=<scratch> composer analyse` → clean. Stop for commit approval.

### Task 6: Public log endpoint

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/class-search-log-endpoint.php`
- Modify: `class-meilisearch.php` (one register line)

**Interfaces:**
- Consumes: Tasks 1–3, 5.
- Produces: `POST lwtv/v1/search-log` (`Search_Log_Endpoint::ROUTE = 'search-log'`), `permission_callback` `__return_true`, callback returns `new \WP_REST_Response( null, 204 )` on every path. `Search_Log_Endpoint::url(): string` (`rest_url( 'lwtv/v1/search-log' )`) for Task 7.

- [ ] **Step 1:** Implement the order from the spec: `same_site()` with `$request->get_header( 'origin' )`, `get_header( 'referer' )`, `wp_parse_url( home_url(), PHP_URL_HOST )` → editor backstop (`$uid = wp_validate_auth_cookie( '', 'logged_in' ); if ( $uid && user_can( $uid, 'edit_posts' ) )` drop) → `validate( $request->get_json_params() )` → mask (`Search_Log_Masks::names()`) → cap (`get_transient( Search_Log_Cap::key( time() ) )`, `set_transient( …, $count + 1, 2 * MINUTE_IN_SECONDS )`) → dedupe (transient `'lwtv_search_log_t_' . $token`, 10 s, `{id, term, at}` where term is the stored, masked term) → insert or update.
- [ ] **Step 2: Live check** with `curl` against lwtv.local (after the symlink, Origin header set to the local site): one valid POST → 204 and 1 row; same token `super` then `supergirl` within 5 s → still 1 row, term `supergirl`; no Origin → 204, no row; `Origin: https://evil.test` → no row; bad scope → no row; logged-in editor cookie (user 12) → no row; 121 posts in one minute (loop with fresh tokens) → 120 rows. Clear test rows after.
- [ ] **Step 3:** `composer lint`, PHPStan clean. Stop for commit approval.

### Task 7: Browser logging (modal, sidebar, results page)

**Files:**
- Modify: `plugins/lwtv-plugin/php/meilisearch/class-search-modal.php` (`config_json()`: add `$config['log'] = current_user_can( 'edit_posts' ) ? '' : Search_Log_Endpoint::url();` before the filter)
- Modify: `plugins/lwtv-plugin/php/meilisearch/class-search-page.php` (record `?array $log_entry` `{q, scope, hits, fallback}` on page 1 after success or in `fail()`; `wp_footer` prints `<script type="application/json" id="lwtv-search-log">` with `wp_json_encode( …, JSON_HEX_TAG | JSON_HEX_AMP )` unless `current_user_can( 'edit_posts' )`)
- Modify: `inc/js/meili-search.js`

**Interfaces:**
- Consumes: Task 6 route; body `{q, scope, hits, ms, fallback, token}`.
- Produces (exported from `meili-search.js`): `logToken(): string` (32 hex: `crypto.randomUUID().replace( /-/g, '' )`, else `crypto.getRandomValues` hex); `createLogger( url, token, delay = 750 ): { hold( entry ), pause(), flush(), drop() }` — `hold` replaces the pending entry and restarts the timer; `flush` sends the pending entry once (beacon `Blob` of type `application/json`, fallback `fetch( url, { method: 'POST', keepalive: true, … } )`, errors swallowed) and clears it; `drop` clears it and the timer. A logger with an empty `url` does nothing. `sumTotals( results ): number`.

- [ ] **Step 1:** Modal: in `search()`, time with `performance.now()` around the fetch; after `draw()`, `logger.hold( { q, scope: 'all', hits: sumTotals( results ), ms, fallback: false } )` (have `draw()` return its `results`); in `fail()`, `hold` with `hits: 0, fallback: true` then `flush()`. On each `input` event, cancel the logger's timer without dropping the entry (add `pause()` to the logger: clears the timer only), so typing never sends a partial term; the next `hold` replaces the entry. Flush on: result row click (delegated `click` on `.lwtv-meili-row`), tab click/arrow selection, dialog `close`, `pagehide`. The modal's form `submit` → `logger.drop()`.
- [ ] **Step 2:** Sidebar (`startInline`): own logger per field (same token); `hold` after a completed `run()` with `scope: want || 'all'`, `hits` the picked scope's total or `sumTotals`; flush on result click, pill `change`, `hide()` from Escape/focus leaving; form `submit` → `drop()`.
- [ ] **Step 3:** Results page: after config parse, if `cfg.log` and `#lwtv-search-log` exists, parse it and send once with `ms` = `Math.round( performance.getEntriesByType( 'navigation' )[0]?.responseStart ?? 0 )` clamped to 60000.
- [ ] **Step 4:** `nvm use && npm run lint:js` and `npx wp-scripts lint-js inc/js/meili-search.js` → clean (fix with `--fix`).
- [ ] **Step 5: Live check** (logged out, private window, lwtv.local, Network panel): type "supergirl" steadily → no request until 750 ms after the last key, then exactly one `search-log` POST; type, then click a result inside 750 ms → one POST; Enter → modal sends none, results page sends one with its scope; page 2 of results → none; sidebar with a pill → one row with that scope; logged in as admin → no POST anywhere (config `log` is `''`, no `#lwtv-search-log`). `SELECT COUNT(*)` matches each step. Light and dark mode and 375 px width unchanged (no new front-end UI).
- [ ] **Step 6:** Stop for commit approval.

### Task 8: Search → Analytics page

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/class-search-analytics-page.php` (submenu `lwtv_meili_analytics`, title "Search Analytics", menu label "Analytics", `manage_options`, `admin_menu` priority 23, root `#lwtv-meili-analytics-root`, `Admin_App::enqueue( 'lwtvMeiliAnalytics', [ 'restPath' => 'lwtv/v1/meili-analytics', 'csvUrl' => <admin-post URL with nonce, no range>, 'rulesUrl', 'compareUrl' ] )`; `admin_post_lwtv_search_log_csv` handler: `check_admin_referer( 'lwtv_search_log_csv' )`, `manage_options`, range from `$_GET['range']`, `fputcsv` to `php://output` with `Content-Disposition: attachment; filename=search-log-<days>d-<Ymd>.csv`)
- Create: `plugins/lwtv-plugin/php/meilisearch/class-search-analytics-rest.php` (`GET lwtv/v1/meili-analytics?range=` → `{days, start, end, summary, zero, top, slow}`; `DELETE` → `{deleted:int}`)
- Create: `plugins/lwtv-plugin/php/meilisearch/admin/src/analytics/AnalyticsApp.js` (+ small components as needed), `admin/src/analytics/style.scss`
- Modify: `admin/src/index.js` (one screen line), `class-meilisearch.php` (one register line)
- Modify: `plugins/lwtv-plugin/php/meilisearch/assets/compare.js` (on load, `new URL( location.href ).searchParams.get( 'q' )` fills `#lwtv-meili-q` and runs the search once)

**Interfaces:**
- Consumes: Tasks 4, 5.

- [ ] **Step 1:** PHP page + REST + CSV handler. Range via `Search_Log_Range::bounds( Search_Log_Range::days( $raw ), time(), wp_timezone() )`.
- [ ] **Step 2:** React screen: range as a `SegmentedControl`-style radio group (7/30/90, kept in `&range=` like `SettingsApp`'s `&tab=`); four cards (Total searches; Zero-result rate; Average response time; Fallback rate — "—" for null); empty state "No searches logged in this range."; three `<table class="widefat striped">` with captions ("Top zero-result searches", "Top searches", "Slow and fallback searches"), `scope="col"` headers; masked rows show `__( '(hidden name)', 'lwtv-underscores' )` with no links; "+ Add synonym" → `rulesUrl`; "Test" → `compareUrl + '&q=' + encodeURIComponent( term )`; "Download CSV" link → `csvUrl + '&range=' + days`; "Clear all logs" → `confirm()` text "Delete every logged search? This can't be undone." then `DELETE`, announce via `useAnnounce`. Reuse `shared/useAnnounce`; no hard-coded colours (WP admin vars), rem font sizes; cards wrap at 375 px.
- [ ] **Step 3:** `npm run lint:js`, `npm run lint:css`, `npm run build:workspace` → clean; `composer lint`, PHPStan clean.
- [ ] **Step 4: Live check** with the rows from Task 7's check plus seeded throwaway rows (zero-hit, slow 1,600 ms, fallback, masked): cards and tables match `SELECT` counts for 7/30/90; masked line has no links; Add synonym opens Rules; Test opens Compare with the term searched; CSV opens with the header and site-time timestamps; Clear empties the table; editor gets no menu and 403 from the REST route; admin colour schemes (default + a dark one like Midnight) readable, 375 px no horizontal scroll; keyboard: range radios, links and Clear reachable, announcement once.
- [ ] **Step 5:** Stop for commit approval.

### Task 9: Docs and full gate

**Files:**
- Modify: `docs/architecture/meilisearch.md` (Search analytics section: what's logged and when, masking rules, endpoint checks and cap, no personal data), `docs/runbooks/meilisearch.md` (reading the page, CSV, Clear, `wp lwtv meili analytics prune|masks`), `docs/operations/cron-schedule.md` (new daily step, renumber the list), `docs/plugin-structure.txt` (new files; `npm run docs:structure` if the repo has a generator, else by hand)

- [ ] **Step 1:** Write the docs.
- [ ] **Step 2:** Gate: `vendor/bin/phpunit`, `npm run lint`, `composer lint`, `TMPDIR=<scratch> composer analyse`, `npm run docs:structure:check`, `npm run build:workspace` → all pass.
- [ ] **Step 3:** Final whole-branch review (fresh reviewer), fix findings, re-run the gate.
- [ ] **Step 4:** Remove any temporary `vendor`/`node_modules` symlinks; leave a hand-over note in the shared notes folder. Stop for commit approval.
