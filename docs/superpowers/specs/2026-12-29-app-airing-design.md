# App catalogue `airing` — design

Date: 2026-12-29 · Milestone: 8.3.0 · Branch: off `release/8.3.0`

## Why

The PWA is adding an "On air this week" list to its Tonight home screen. It needs to know which catalogue shows have episodes airing soon, and when, without calling TVmaze itself. WordPress already downloads the TVmaze calendar (`wp-content/uploads/tvmaze.ics`) for the site's own calendar page, so WordPress works the episodes out and ships them in the catalogue the app already loads.

## Goals

- A new top-level `airing` array in the `lwtv/v2/app/catalogue` body, next to `terms` and `shows`.
- One entry per episode airing from today through the next 7 days (site time), for shows that are in the catalogue.
- Honest times. TVmaze invents a time for streaming drops and for episodes with no time, so those entries are `all_day`.
- Refreshed every day with the calendar, and the catalogue cache is flushed when that happens.

## Non-goals

- No filtering by station, country or service. The phone adds "Also on [service]" from its own availability data.
- No grouping of binge drops. Ten episodes released at once are ten entries, and the app can group them.
- No schema version bump. The field is additive, and `schema=1` stays the only version.
- No change to the site's own calendar page or its name matching.
- No coverage of shows the TVmaze account doesn't follow. If it isn't in the ICS, it isn't in `airing`. That's the same as the calendar page.

## Anti-goals (failure even if it "works")

- A TVmaze HTTP call inside a REST request. The catalogue must build from stored data only.
- Shipping TVmaze's made-up times as if they were real.
- A failed TVmaze day that empties `airing` or the calendar.

## Facts this rests on (checked 2026-12-29)

- `tvmaze.ics` events carry `UID:episode<ID>@ical.tvmaze.com`, `DTSTART:<Ymd>T<His>Z` (always UTC, always with a time), `SUMMARY:<Show name>: <S>x<E>` and `DESCRIPTION:<episode title>`. They carry no show id, network or web channel.
- `GET https://api.tvmaze.com/episodes/<ID>?embed=show` returns `airdate` (local date), `airtime` (`""` when TVmaze has no time), `airstamp` (ISO with offset), `season`, `number` (either can be null), `name`, and `_embedded.show` with `id`, `network` (object or null, with `country.timezone`) and `webChannel` (object or null, with an optional `country.timezone`). Example: Dig 1x01 (Peacock) has `airtime: ""`, while the ICS shows it at `17:00Z`.
- The catalogue `shows` are published `post_type_shows`. Their `id` is the WordPress post id. Shows store `lezshows_tvmaze_id` and `lezshows_tvmaze_timezone`.
- `LWTV_TIMEZONE` is `America/New_York` and is what the calendar uses as "site time".
- The ICS is downloaded only by `wp lwtv generate tvmaze` and by the daily `wp lwtv generate cron daily`. Both go through `Generate::run_tvmaze()`.

## Approaches

1. **Resolve when the calendar downloads (chosen).** After `run_tvmaze()`, read the ICS, look up each episode with `/episodes/<ID>?embed=show` (cached per episode), store the resolved episodes in one option, and flush the catalogue. The catalogue build reads the option, and a pure transform shapes `airing`. There's no HTTP in the request path, and a bad TVmaze day keeps yesterday's data.
2. **Resolve during the catalogue build.** Simpler wiring, but a cold build (any show save flushes it) would make up to about 100 TVmaze calls inside a REST request. Rejected.
3. **Ask TVmaze about each show and skip the ICS.** Covers unfollowed shows, but means hundreds of calls a day and stops matching the calendar page. Rejected.

The user picked 1.

## Decisions made by the user

- **`all_day` rule (option C):** an entry is `all_day` when TVmaze's `airtime` is empty **or** the show has a `webChannel` (a streaming or web release), even if TVmaze gives a time.
- Target milestone 8.3.0, on `release/8.3.0`.
- Approach 1.
- Add `air_date` to every entry.
- Keep `airing` inside the `data_version` hash, so `data_version` changes daily. `App_Envelope` is unchanged.

## The contract (`airing` entry)

```json
{
  "show_id": 1234,
  "airs_at": "2027-01-04T02:00:00Z",
  "air_date": "2027-01-03",
  "season": 5,
  "episode": 8,
  "episode_title": "Boas and Spiders",
  "all_day": false
}
```

- `show_id`: int, a catalogue `shows[].id`.
- `airs_at`: string, ISO 8601 UTC with a `Z` suffix and seconds (`Y-m-d\TH:i:s\Z`).
  - Timed: TVmaze `airstamp` converted to UTC.
  - `all_day`: TVmaze `airdate` at 00:00 in the show's timezone, converted to UTC.
- `air_date`: string, `Y-m-d`, the date in the show's timezone (TVmaze `airdate`), on every entry. The phone uses it to place `all_day` entries, because converting their UTC instant to the viewer's zone can land on the wrong day. Timed entries carry it too and the phone may ignore it there. (User decision.)
- `season`, `episode`: int or null.
- `episode_title`: string or null. An empty string or TVmaze's `"TBA"` becomes null. Plain text, through `App_Envelope::plain_text()` like other catalogue strings.
- `all_day`: bool, per rule C.
- Sorted by `airs_at`, then `show_id`, then `season`, then `episode`, so the order is stable.
- Window: today plus the next 7 days in `LWTV_TIMEZONE`, evaluated when the catalogue is built. A timed entry is in when `airs_at` ≥ today 00:00 and < 00:00 eight days later. An all-day entry is in when `air_date` is from today's date up to seven days ahead, because the phone places it by `air_date` and its `airs_at` for a show east of New York is the evening before. (Changed after the final review.)
- If nothing matches, `airing` is `[]` and the key is always present.

**Show timezone** (used for `all_day`), in this order: `lezshows_tvmaze_timezone` meta, then the embed's `network.country.timezone`, then `webChannel.country.timezone`, then `LWTV_TIMEZONE`.

## Matching an episode to a catalogue show

1. The embed's TVmaze show `id` → the catalogue show whose `lezshows_tvmaze_id` equals it.
2. If there's no match, fall back to the ICS show name through `Calendar\Names::resolve()`, the same lookup the calendar page uses (the `post_type_tvmaze` alias, then the show slug).
3. If the resulting post id isn't a catalogue show id, drop the episode.

If two catalogue shows share one TVmaze id, the lower post id wins. The data health checks are where duplicates get fixed.

## Pieces

Pure (`build/`, unit-tested first under `tests/unit/`):

- **`Calendar\Build\Ics_Feed::episodes( string $body ): array`.** ICS body → rows of `{ episode_id: int, show_name: string, starts_at: int (UTC ts) }`, for VEVENTs whose UID matches `episode<ID>@`. It handles folded lines (the `URL` line is folded in real data; `SUMMARY` can be too) and strips the trailing `: <S>x<E>` from the summary to get `show_name`.
- **`Calendar\Build\Airing_Episode::normalize( array $json ): ?array`.** TVmaze episode+embed JSON → `{ episode_id, tvmaze_show_id, airdate, airstamp, has_time, web_channel, season, number, title, show_tz }`, or null when it's missing the id, show id, airdate or airstamp.
- **`Rest_API\Build\App_Airing::build( array $episodes, array $show_map, int $now, string $site_tz ): array`.** `$episodes` are stored rows (normalized episode plus `show_name`). `$show_map` comes from the glue: `{ by_tvmaze: [tvmaze_id => post_id], by_name: [show_name => post_id], timezones: [post_id => tz], catalogue: [post_id => true] }`. Applies matching, rule C, the `airs_at` conversion, the window, dedupe by episode id, and the sort. Returns the `airing` list.
- **`App_Catalogue::build()`** gains an optional `$airing` argument (default `[]`) and emits `'airing'` after `'shows'`.

WordPress glue (verified on lwtv.local, not unit-tested):

- **`Calendar\Airing` (new).** `refresh(): bool`.
  1. Read the ICS.
  2. Take events from yesterday to today + 9 days (site tz) to allow for build lag.
  3. For each episode id, use the transient `lwtv_tvmaze_episode_<id>` if present, else `wp_remote_get( TVMaze::TVMAZE_URL . '/episodes/<id>?embed=show', timeout 10 )`, then normalize. Successes are cached for 20 hours, so each daily run refetches and picks up title and time changes, but one run never asks twice. Requests are throttled to stay under TVmaze's 20 calls per 10 seconds (sleep 0.5 seconds between uncached calls).
  4. A failed or invalid lookup is skipped and counted, not cached, and is retried the next day. Fake ICS times never ship.
  5. Store the rows in the option `lwtv_app_airing` (autoload off), along with when it was refreshed.
  6. Call `App_Json::flush_catalogue()`.

  It returns false, and keeps the old option, when the ICS is missing or every lookup failed. It logs through `error_log( 'tvmaze', … )` with counts.
- **`Generate::run_tvmaze()`.** After the download step, call `Airing::refresh()` whenever an ICS file exists, even if today's download failed, so the catalogue still gets its daily flush. Report it with `WP_CLI::log`/`warning`. An airing failure is a warning and doesn't fail the daily run (judgement call; see below).
- **`App_Json::catalogue()`.** Read `lwtv_app_airing`, build `$show_map` from the catalogue shows (the `lezshows_tvmaze_id` and `lezshows_tvmaze_timezone` meta, already primed in `catalogue_raws()` chunks, so add them to `catalogue_raw()` or collect them alongside), resolve the name fallbacks with `Names::resolve()` only for rows with no TVmaze match, then pass `App_Airing::build( …, time(), LWTV_TIMEZONE )` into `App_Catalogue::build()`.

Schema and docs:

- `App_Schema::catalogue()`: add `'airing' => Schema::list_of( Schema::scalar( 'object' ), 'Episodes airing today through the next 7 days (site time), sorted by airs_at. Field contract in LezWatch/pwa.' )`. Then regenerate the OpenAPI output with `wp lwtv api-docs` and update its unit test if it snapshots keys.
- `docs/architecture/app-api.md`: the route table, the builders table, the cache/flush table (the calendar refresh flushes the catalogue), and a short "airing" section covering matching, rule C and the window.
- `docs/architecture/calendar.md`: note the airing refresh step.
- Data Architecture: if the option needs registering in `Meta_Registry` / the generator, do it so CI passes.

## Testing

- Unit (TDD, no WP):
  - `Ics_Feed::episodes` (folded lines, non-episode UIDs, summaries with colons in the show name)
  - `Airing_Episode::normalize` (null season/number, empty airtime, webChannel vs network, missing fields)
  - `App_Airing::build` (match by TVmaze id, name fallback, drop non-catalogue shows, rule C in all its branches, `air_date` equal to the show-tz date (for example an Australian show whose UTC instant falls on the previous day), the all-day UTC conversion across DST, window edges at both ends in site tz, sort, dedupe, empty input)
  - `App_Catalogue` emits `airing`
  - `App_Schema` lists `airing`
- lwtv.local:
  - Run `wp lwtv generate tvmaze`.
  - Check that the option is filled, that `GET /wp-json/lwtv/v2/app/catalogue` has `airing` with sensible entries (Dig → `all_day: true`, a broadcast show → a real time), that the catalogue transient was flushed, and that a second run makes no repeat calls within the same run.
- `composer lint`, `composer analyse`, `vendor/bin/phpunit`.

## Calls made by Claude (the user can override)

- The window is [today 00:00, +8 days 00:00) in `LWTV_TIMEZONE`.
- TVmaze id first, then the `Names::resolve()` name fallback.
- Binge drops stay as separate entries.
- A failed episode lookup is skipped, not filled in from the ICS.
- Episode lookups are cached for 20 hours (fresh each day).
- `airing` refreshes and the catalogue flushes daily even when the download fails, as long as an ICS exists.
- An airing failure is a warning, not a daily-run failure.
- `"TBA"` titles become null.
- Cache lag: the daily cron runs at server midnight, which may not be site midnight, so the window can be up to a day behind. The user accepted catalogue lag in the brief. To keep it small, the catalogue transient's expiry is capped at the next site midnight (`LWTV_TIMEZONE`), so a cold rebuild after site midnight recomputes "today". The nginx page cache and `max-age=3600` lag stay as they are.
- `Airing::refresh()` respects the existing `TV_MAZE` switch: it does nothing when that's off.
- `lezshows_tvmaze_id` and `lezshows_tvmaze_timezone` are **not** added to the catalogue's flush-on-meta list. The calendar page writes them while it renders (`calendar/class-tvmaze.php`), so listing them would flush the catalogue on ordinary page views.
- The PWA side updates `docs/api/app-catalogue-v1.md` and its contract checker (stated in the brief), so the WordPress side ships the field as specified here.
- The sort tiebreakers are show_id, season, episode.
- After 3 outage-shaped failures in a row (`WP_Error` or a 5xx), the refresh stops calling TVmaze for that run (added after the final review).

## Left to the builder

- Exact class and file names within the conventions above.
- How the TVmaze/timezone meta are collected in `catalogue_raws()` without extra queries.
- Log wording.
