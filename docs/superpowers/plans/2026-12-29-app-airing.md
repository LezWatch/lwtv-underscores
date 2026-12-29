# App Catalogue `airing` Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a top-level `airing` array (episodes airing today through the next 7 days, for catalogue shows) to `lwtv/v2/app/catalogue`, built from the TVmaze ICS plus cached TVmaze episode lookups.

**Architecture:** The daily `run_tvmaze()` step parses the ICS, looks each episode up at `/episodes/<id>?embed=show` (cached), and stores normalized rows in the option `lwtv_app_airing`, then flushes the catalogue. The catalogue build reads that option and passes it with a show map to the pure `App_Airing::build()`, which handles matching, the `all_day` rule C, `airs_at`/`air_date`, the window, dedupe and sorting.

**Tech Stack:** PHP 8.1+, WordPress 6.5+, WP-CLI, PHPUnit (pure tests, no WP bootstrap).

**Spec:** `docs/superpowers/specs/2026-12-29-app-airing-design.md`

## Global Constraints

- Branch: worktree branch based on `origin/release/8.3.0`. **Never commit.** The user commits the whole diff themselves at the end, so the plan has no commit steps.
- Pure classes live in `build/` folders and may not call WordPress functions. Each must be `require_once`d in `tests/bootstrap.php`.
- Namespace `LWTV\…`, file names `class-*.php`, WordPress-Extra phpcs, text domain `'lwtv-underscores'`.
- `airs_at` format is `Y-m-d\TH:i:s\Z` (UTC). `air_date` is `Y-m-d` in the show's timezone.
- `all_day` = (TVmaze `airtime` is empty) OR (the show has a `webChannel`).
- Window: `[today 00:00, today+8 days 00:00)` in `LWTV_TIMEZONE` (`America/New_York`), tested on `airs_at`.
- Sort: `airs_at`, then `show_id`, `season`, `episode` (null sorts first).
- Show timezone order: `lezshows_tvmaze_timezone` meta, then the embed's `network.country.timezone`, then `webChannel.country.timezone`, then `LWTV_TIMEZONE`.
- `episode_title`: `''` or `'TBA'` becomes null. Otherwise run it through `App_Envelope::plain_text()`.
- No schema version bump. `airing` stays inside the `data_version` hash, and `App_Envelope` doesn't change.
- Don't add `lezshows_tvmaze_id` or `lezshows_tvmaze_timezone` to `App_Json::CATALOGUE_META`.
- Respect the `TV_MAZE` define: no refresh when it's undefined or falsy.
- Before finishing, run `composer lint`, `composer analyse` and `vendor/bin/phpunit`, and all must pass. In a fresh worktree, run `composer install` first.

## Review Focus

1. **One TVmaze lookup fails (404/429/timeout).** That episode is skipped and not cached, the other episodes are still stored, and the run logs a count. If every lookup fails, the previous option is kept. Pinned by the Task 5 live check.
2. **An ICS show name that contains a colon** (`Star Trek: Discovery: 5x01`) keeps its full name. Pinned by a test in Task 1.
3. **An all-day episode on a DST change date** converts with that day's offset. Pinned by a test in Task 3.
4. **The same episode id appears twice in the stored rows** and is output once. Pinned by a test in Task 3.
5. **The option is missing or corrupt** (not an array). The catalogue still builds, with `airing: []`. Pinned by a test in Task 4 for the default, and by the Task 6 glue guard.

---

### Task 1: `Ics_Feed::episodes()`: ICS events → episode rows

**Files:**
- Modify: `plugins/lwtv-plugin/php/calendar/build/class-ics-feed.php`
- Test: `tests/unit/Calendar/IcsFeedTest.php`

**Interfaces:**
- Produces: `Ics_Feed::episodes( string $body, int $from, int $to ): array<int, array{episode_id: int, show_name: string, starts_at: int}>`. Only VEVENTs whose UID matches `episode(\d+)@` and whose DTSTART (UTC) satisfies `$from <= starts_at < $to` are included. Rows come back in file order.

- [ ] **Step 1: Write failing tests** in `IcsFeedTest`:
  - `test_episodes_reads_uid_summary_and_start`: a two-event body built from the real sample (`UID:episode3803444@ical.tvmaze.com`, `DTSTART:20261123T013100Z`, `SUMMARY:Animal Control: 5x08`) → `[ 'episode_id' => 3803444, 'show_name' => 'Animal Control', 'starts_at' => gmmktime(1,31,0,11,23,2026) ]`.
  - `test_episodes_unfolds_folded_lines`: a SUMMARY folded as `SUMMARY:Star Trek: Disc\r\n overy: 5x01` → `show_name` `'Star Trek: Discovery'`. This covers Review Focus 2.
  - `test_episodes_skips_non_episode_uids`: `UID:something-else@x` → `[]`.
  - `test_episodes_filters_by_range`: events at `$from - 1`, `$from` and `$to` → only the `$from` one.
  - `test_episodes_strips_only_trailing_episode_code`: `SUMMARY:9-1-1: Lone Star: 5x12` → `'9-1-1: Lone Star'`. A summary with no `: NxN` suffix keeps the whole text.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter IcsFeedTest`. Expected: the new tests FAIL (undefined method).
- [ ] **Step 3: Implement.** Unfold the lines first (RFC 5545: CRLF or LF followed by a space or tab is removed). Split the body on `BEGIN:VEVENT`. Read `UID`, `DTSTART` (the same `!Ymd His` UTC parse `upcoming_count()` uses) and `SUMMARY`, and strip `/:\s*\d+x\d+\s*$/` from the summary.
- [ ] **Step 4:** Run `vendor/bin/phpunit --filter IcsFeedTest`. Expected: PASS.

### Task 2: `Airing_Episode::normalize()`: TVmaze JSON → stored row

**Files:**
- Create: `plugins/lwtv-plugin/php/calendar/build/class-airing-episode.php` (namespace `LWTV\Calendar\Build`)
- Modify: `tests/bootstrap.php` (add a require after `class-ics-feed.php`)
- Test: `tests/unit/Calendar/AiringEpisodeTest.php`

**Interfaces:**
- Produces: `Airing_Episode::normalize( array $json, string $show_name ): ?array` returns
  `array{episode_id: int, tvmaze_show_id: int, show_name: string, airdate: string, airstamp: string, has_time: bool, web_channel: bool, season: ?int, number: ?int, title: ?string, show_tz: string}`.
  It returns null if `id`, `_embedded.show.id`, `airdate` (`Y-m-d`) or `airstamp` is missing or invalid. `title` is the raw `name`, or null when it isn't a string. `show_tz` is `network.country.timezone`, else `webChannel.country.timezone`, else `''`. This row shape is what the option stores and what `App_Airing::build()` takes.

- [ ] **Step 1: Write failing tests:**
  - `test_normalizes_streaming_episode`: the Dig fixture (`id` 3695782, `airdate` `2026-11-23`, `airtime` `''`, `airstamp` `2026-11-23T17:00:00+00:00`, season 1, number 1, `name` `Pilot`, show `id` 84536, `network` null, `webChannel` `{name: Peacock, country: {timezone: America/New_York}}`) → `has_time` false, `web_channel` true, `show_tz` `America/New_York`, `tvmaze_show_id` 84536.
  - `test_normalizes_broadcast_episode`: `airtime` `'21:00'`, a network with `country.timezone` `Europe/London`, `webChannel` null → `has_time` true, `web_channel` false, `show_tz` `Europe/London`.
  - `test_null_season_and_number_stay_null`: `season`/`number` null → null. Numeric strings become ints.
  - `test_missing_required_fields_returns_null`: one data-provider case each for no `id`, no embed show id, `airdate` `'2026-13-40'`, and an empty `airstamp`.
  - `test_webchannel_without_country_gives_empty_tz`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter AiringEpisodeTest`. Expected: FAIL (class not found).
- [ ] **Step 3: Implement** `normalize()` as specified, using `DateTimeImmutable::createFromFormat( '!Y-m-d', … )` with a round-trip check to validate `airdate`.
- [ ] **Step 4:** Run `vendor/bin/phpunit --filter AiringEpisodeTest`. Expected: PASS.

### Task 3: `App_Airing::build()`: rows + show map + window → `airing`

**Files:**
- Create: `plugins/lwtv-plugin/php/rest-api/build/class-app-airing.php` (namespace `LWTV\Rest_API\Build`)
- Modify: `tests/bootstrap.php` (require it after `class-app-envelope.php`)
- Test: `tests/unit/Rest_API/AppAiringTest.php`

**Interfaces:**
- Consumes: the Task 2 row shape and `App_Envelope::plain_text()`.
- Produces:
  - `App_Airing::build( array $episodes, array $show_map, int $now, string $site_tz ): array<int, array{show_id: int, airs_at: string, air_date: string, season: ?int, episode: ?int, episode_title: ?string, all_day: bool}>`, with the keys in exactly that order.
    - `$show_map` = `array{by_tvmaze: array<int,int>, by_name: array<string,int>, timezones: array<int,string>, catalogue: array<int,true>}`.
    - Match on `by_tvmaze[tvmaze_show_id]`, else `by_name[show_name]`. Drop the row if there's no match or the id isn't in `catalogue`.
    - Timezone for `all_day` = `timezones[show_id]` if it's a valid tz, else the row's `show_tz` if valid, else `$site_tz`.
    - Ignore rows that aren't arrays or that are missing keys.
  - `App_Airing::seconds_to_midnight( int $now, string $site_tz ): int`. Returns the seconds until the next 00:00 in `$site_tz`, at least 60.

- [ ] **Step 1: Write failing tests** (one show map fixture: tvmaze 100 → post 10, name `'Local Name'` → post 20, catalogue {10, 20}, timezones {10: `America/New_York`}). Fix `$now` = `2027-01-03 12:00 America/New_York`.
  - `test_timed_episode_uses_airstamp_in_utc`: airstamp `2027-01-03T21:00:00-05:00`, `has_time` true, `web_channel` false → `airs_at` `2027-01-04T02:00:00Z`, `air_date` = the row's `airdate` `2027-01-03`, `all_day` false.
  - `test_missing_airtime_is_all_day_at_show_midnight`: `has_time` false, airdate `2027-01-05`, show 10 → `airs_at` `2027-01-05T05:00:00Z`, `all_day` true.
  - `test_web_channel_is_all_day_even_with_time`: `has_time` true, `web_channel` true → `all_day` true, `airs_at` is airdate 00:00 in the show's tz.
  - `test_all_day_uses_row_tz_when_meta_missing`: show 20 with no meta tz, row `show_tz` `Australia/Sydney`, airdate `2027-01-05` → `airs_at` `2027-01-04T13:00:00Z`, `air_date` `2027-01-05`.
  - `test_all_day_on_dst_change_date` (Review Focus 3): `$now` = `2027-03-13 12:00 NY`, airdate `2027-03-15`, NY → `2027-03-15T04:00:00Z`. Airdate `2027-03-14` → `2027-03-14T05:00:00Z`.
  - `test_falls_back_to_name_then_drops_unmatched`: tvmaze 999 with `show_name` `'Local Name'` → show_id 20. Tvmaze 999 with an unknown name → dropped. `by_tvmaze` pointing at post 30 (not in the catalogue) → dropped.
  - `test_window_edges`: with `$now` as fixed, `airs_at` = `2027-01-03T05:00:00Z` is included, `2027-01-03T04:59:59Z` is excluded, `2027-01-11T04:59:59Z` is included, and `2027-01-11T05:00:00Z` is excluded.
  - `test_sorted_by_airs_at_then_show_season_episode`.
  - `test_dedupes_by_episode_id` (Review Focus 4): two rows with the same `episode_id` → one entry.
  - `test_title_tba_and_empty_become_null_and_html_is_stripped`: `'TBA'`, `''` and `'<b>Pilot</b>'` → null, null, `'Pilot'`.
  - `test_empty_input_returns_empty_list`, plus garbage rows (a string, an array with keys missing) are ignored.
  - `test_seconds_to_midnight`: `$now` = 23:59:30 NY → 60 (the floor). `$now` = 12:00 NY → 43200.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter AppAiringTest`. Expected: FAIL (class not found).
- [ ] **Step 3: Implement** both methods. Use `DateTimeImmutable` with `DateTimeZone` and convert to UTC for `airs_at`. Use `usort` with the comparison chain from Global Constraints, then `array_values`. Validate a timezone with `in_array( $tz, DateTimeZone::listIdentifiers(), true )`, or with `try`/`catch` around `new DateTimeZone`.
- [ ] **Step 4:** Run `vendor/bin/phpunit --filter AppAiringTest`. Expected: PASS.

### Task 4: Catalogue body and schema carry `airing`

**Files:**
- Modify: `plugins/lwtv-plugin/php/rest-api/build/class-app-catalogue.php`
- Modify: `plugins/lwtv-plugin/php/rest-api/schemas/class-app-schema.php`
- Test: `tests/unit/Rest_API/AppCatalogueTest.php`, `tests/unit/Rest_API/RouteSchemasTest.php`

**Interfaces:**
- Produces: `App_Catalogue::build( array $raws, array $airing = array() ): array{terms, shows, airing}`. It passes `$airing` through as-is (`array_values`), placed after `shows`.

- [ ] **Step 1: Write failing tests:**
  - `AppCatalogueTest::test_body_keys_are_terms_shows_airing`: `array_keys( App_Catalogue::build( array() ) )` is `array( 'terms', 'shows', 'airing' )`, and `airing` is `[]` (Review Focus 5).
  - `test_airing_passes_through`: a given list comes back identical.
  - In `RouteSchemasTest`, add `test_app_catalogue_schema_lists_airing`: `App_Schema::catalogue()`'s body properties include `airing`, with type `array`. Read the existing assertions to find the path through `Schema::route`/`envelope`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter 'AppCatalogueTest|RouteSchemasTest'`. Expected: the new tests FAIL.
- [ ] **Step 3: Implement.** Add the `$airing` parameter. In `App_Schema::catalogue()`, add `'airing' => Schema::list_of( Schema::scalar( 'object' ), __( 'Episodes airing today through the next 7 days (site time), sorted by airs_at. Field contract: docs/api/app-catalogue-v1.md in LezWatch/pwa.', 'lwtv-underscores' ) )` after `shows`, and update the route description so it mentions airing episodes.
- [ ] **Step 4:** Run `vendor/bin/phpunit`. Expected: the whole suite PASSES, including the existing PWA-sample test.

### Task 5: `Calendar\Airing` refresh, hooked into `run_tvmaze()`

**Files:**
- Create: `plugins/lwtv-plugin/php/calendar/class-airing.php` (namespace `LWTV\Calendar`). Check how `calendar/` classes are autoloaded (PSR-4 via composer classmap, or `class-plugin.php`) and register it the same way.
- Modify: `plugins/lwtv-plugin/php/wp-cli/cli-generate.php` (`run_tvmaze()`)

**Interfaces:**
- Consumes: `Ics_Feed::episodes()`, `Airing_Episode::normalize()`, `TVMaze::TVMAZE_URL`, `App_Json::flush_catalogue()`, `Calendar::get_tvmaze_ics()`.
- Produces:
  - `Airing::OPTION = 'lwtv_app_airing'`
  - `Airing::LOOKUP_PREFIX = 'lwtv_tvmaze_episode_'`
  - `Airing::LOOKUP_TTL = 20 * HOUR_IN_SECONDS`
  - `Airing::THROTTLE_US = 500000`
  - `Airing::refresh(): array{ok: bool, stored: int, failed: int}`
  - `Airing::stored(): array` (the `episodes` list, or `[]` when the option is missing or malformed)
  - The option value is `array{refreshed: int, episodes: list<row>}`, saved with `update_option( …, false )` (autoload off).

- [ ] **Step 1: Implement `refresh()`.**
  1. Return `ok: false` if `TV_MAZE` is off or there's no ICS.
  2. Read the ICS and run `Ics_Feed::episodes( $body, <yesterday 00:00 site tz>, <today+10 00:00 site tz> )`.
  3. For each unique `episode_id`: use the cached row from `lwtv_plugin()->get_transient( LOOKUP_PREFIX . id )` if there is one. Otherwise `usleep( THROTTLE_US )` (only between uncached calls), then `wp_remote_get( TVMAZE_URL . '/episodes/' . id . '?embed=show', array( 'timeout' => 10 ) )`. A non-200 response, a `WP_Error` or a null `normalize()` counts as failed and isn't cached. On success, `set_transient` the row for `LOOKUP_TTL`.
  4. If at least one row resolved, or there were no events at all, save the option and call `( new App_Json() )->flush_catalogue()`. Check how `App_Json` is instantiated elsewhere (for example `lwtv_plugin()` or its components) and reuse that instance, not a second `register()`.
  5. If every lookup failed, keep the old option.
  6. Log `failed > 0` through `lwtv_plugin()->error_log( 'tvmaze', … )` with the counts.
- [ ] **Step 2: Hook it in.** In `run_tvmaze()`, after the download block and before the returns, if `false !== $calendar->get_tvmaze_ics()`, call `( new Airing() )->refresh()`. Report it with `WP_CLI::log( 'Airing: stored N episodes (M failed).' )`, or `WP_CLI::warning` when `ok` is false. It must not change `run_tvmaze()`'s return value. Restructure so the airing step runs on both the success and failure paths.
- [ ] **Step 3: Live check on lwtv.local** (wp-cli recipe in the local wp-cli memory note; the worktree must be what lwtv.local serves, or test from the main checkout's symlink target):
  - Run `wp lwtv generate tvmaze`. Expected: "Airing: stored N episodes" with N > 0.
  - `wp option get lwtv_app_airing --format=json` → rows. The Dig row has `web_channel` true. A broadcast row has `has_time` true.
  - Run it again straight away. Expected: it finishes in a couple of seconds, because every lookup is a cache hit.
  - Review Focus 1: `wp eval` a refresh with `pre_http_request` filtered to return a 404 for one episode id. Expected: `failed` is 1 and the rest are stored. Filter every request to 404. Expected: the old option is unchanged.
  - Delete the `lwtv_app_catalogue_v1` transient, run a refresh, and check the transient is gone afterwards.
- [ ] **Step 4:** Run `composer lint` and `composer analyse`. Expected: clean. Regenerate the PHPStan baseline only if a new error is genuinely baseline-worthy, and say so.

### Task 6: Catalogue route builds `airing`; transient capped at site midnight

**Files:**
- Modify: `plugins/lwtv-plugin/php/rest-api/class-app-json.php` (`catalogue()`, `catalogue_raw()`)

**Interfaces:**
- Consumes: `Airing::stored()`, `App_Airing::build()`, `App_Airing::seconds_to_midnight()`, `Names::resolve()` (through `Calendar_Object_Pool::get_names()`), `App_Catalogue::build( $raws, $airing )`.

- [ ] **Step 1: Implement.**
  - Add `'tvmaze_id' => (int) get_post_meta( $id, 'lezshows_tvmaze_id', true )` and `'tvmaze_timezone' => (string) get_post_meta( $id, 'lezshows_tvmaze_timezone', true )` to `catalogue_raw()`. The meta is already primed per chunk. `App_Show_Record::build()` ignores unknown keys, so confirm that and leave it unchanged.
  - Add a private `airing( array $raws ): array` that:
    - builds `by_tvmaze` (lowest post id wins on duplicates), `timezones` and `catalogue` from the raws
    - builds `by_name` by calling `Names::resolve( show_name )['id']` once per distinct `show_name`, only for stored rows whose `tvmaze_show_id` isn't in `by_tvmaze`
    - returns `App_Airing::build( Airing::stored(), $map, time(), LWTV_TIMEZONE )`
  - In `catalogue()`, pass it as the second argument and set the transient TTL to `min( DAY_IN_SECONDS, App_Airing::seconds_to_midnight( time(), LWTV_TIMEZONE ) )`.
- [ ] **Step 2: Live check on lwtv.local.**
  - `curl -sk 'https://lwtv.local/wp-json/lwtv/v2/app/catalogue?schema=1' | jq '.airing | length, .[0:3]'`. Expected: the entries are sorted, Dig-like rows have `all_day` true and `airs_at` at a local midnight, and every `show_id` is in `.shows[].id` (`jq '[.shows[].id] as $s | .airing | map(select(.show_id as $i | $s | index($i) | not)) | length'` → 0).
  - Every `airs_at` is inside the window.
  - `wp transient get lwtv_app_catalogue_v1` exists, and its timeout is at the next site midnight or earlier (`wp option get _transient_timeout_lwtv_app_catalogue_v1`).
  - Review Focus 5: `wp option update lwtv_app_airing 'garbage'`, delete the catalogue transient and curl. Expected: `airing: []` and a 200. Then restore the option with a refresh.
- [ ] **Step 3:** `wp lwtv api-docs --namespace=lwtv/v2 | jq '.paths["/app/catalogue"]'` (adjust the key to the generator's path format). Expected: `airing` is listed with its description.
- [ ] **Step 4:** Run `composer lint` and `composer analyse`. Expected: clean.

### Task 7: Docs and final verification

**Files:**
- Modify: `docs/architecture/app-api.md`:
  - routes table: the catalogue returns `airing`
  - builders table: add `App_Airing`
  - new "Airing" section: source, matching order, rule C, `air_date`, window, sort, option `lwtv_app_airing`, lookup transient `lwtv_tvmaze_episode_<id>` (20 h)
  - caches table: the catalogue TTL is capped at site midnight
  - flush table: `Airing::refresh()` flushes the catalogue
- Modify: `docs/architecture/calendar.md` (the TVmaze step now refreshes airing) and `docs/operations/cron-schedule.md` (the daily-run step 3 mentions the airing refresh, which only warns)
- Check: `plugins/lwtv-plugin/php/docs/build/class-meta-registry.php` and the data-architecture CI check. The option isn't post meta, so expect no change, but if the generator or CI tracks literal `update_option` names, register `lwtv_app_airing` there.

- [ ] **Step 1:** Make the doc edits.
- [ ] **Step 2:** Run `vendor/bin/phpunit`, `composer lint` and `composer analyse`. Expected: all pass.
- [ ] **Step 3:** Leave a hand-over note in the shared notes folder for the parent session. It covers: files changed, the `airing` entry shape (with `air_date`) for the PWA contract doc, and the post-deploy step of running `wp lwtv generate tvmaze` on staging and prod so the option fills before the next daily run.
- [ ] **Step 4:** Stop, and ask the user whether to commit. Don't commit.
