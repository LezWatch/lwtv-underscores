# Scheduling

How LWTV defers work out of the request that triggered it: Action Scheduler first, WP-Cron as a fallback, and the queue patterns the background tasks share.

For what the server crontab runs each day, see [cron-schedule.md](../operations/cron-schedule.md).

## Action Scheduler and the WP-Cron fallback

`LWTV\_Components\Scheduler` ([class-scheduler.php](../../plugins/lwtv-plugin/php/_components/class-scheduler.php)) owns deferred work. `is_action_scheduler_available()` is simply `function_exists( 'as_schedule_single_action' )`.

`initialize_task_handlers()` registers two sets of handlers:

| Always registered | Only when Action Scheduler is available |
|---|---|
| `TMDB_Task`, `Cache_Queue`, `Calculation_Task`, `Trope_Rescore_Task`, `FixCharShows_Task`, `Facet_Reindex_Task`, `Statistics_Cache_Warming` | `TMDB_Batch_Task`, `Cache_Batch_Task`, `BYQ_Task`, `Imdb_Verify_Task`, `Watch_URLs_Task`, `Watch_Providers_Task`, `Wikidata_Qid_Task` |

Code that runs on `save_post` must not assume the second set exists. `CPTs\Characters` checks `is_action_scheduler_available()` before scheduling `BYQ_Task::AS_INVALIDATE_HOOK`. The `Scheduler::queue_*()` helpers guard themselves:

| Helper | Without Action Scheduler |
|---|---|
| `queue_tmdb_batch()` | Schedules a per-post `TMDB_Task` through `schedule_task( 'tmdb', … )` (WP-Cron). |
| `cache_queue()` | `queue_cache_batch()` returns `false`, so it falls back to `Cache_Queue` (purge on shutdown). |
| `queue_imdb_verify()`, `queue_wikidata_qid()` | Return `false`; nothing is queued. The next save with Action Scheduler present, or the CLI backfills, pick the posts up. |

The `get_*_status()` methods return their usual shape with `next_scheduled` set to `false`.

### schedule_task()

`lwtv_plugin()->schedule_task( $type, $post_id, $priority, $delay = 30 )`:

- **Action Scheduler:** one generic hook, `lwtv_<type>_task`, with the post ID as the argument. With `$unique` (the default), `schedule_task()` first asks `as_has_scheduled_action( $hook, array( $post_id ), $group )` and skips only when that post's task is already pending. It then schedules with Action Scheduler's own `unique` off. Before Action Scheduler 4.0.0 that flag ignored args, so one pending `calculation` task would silently drop every other post's (a character save schedules one per actor).
- **Fallback:** `wp_schedule_single_event()` on the same `lwtv_<type>_task` hook, with the post ID as the argument. WordPress refuses a duplicate hook-and-args event within ten minutes, which gives the same one-per-post behaviour.

Callers today: `calculation` (shows, characters, actors, and actors touched by a character's calculation), `fixcharshows` (characters), `facet_reindex` (renames, see [facetwp-indexing.md](facetwp-indexing.md)) and `tmdb` (the no-Action-Scheduler path of `queue_tmdb_batch()`).

Every task class hooks the generic name (for example `add_action( 'lwtv_calculation_task', ... )`), so both paths reach the same handler. Never schedule a per-post hook name: nothing listens on it.

## No HTTP in save_post

**Rule:** a `save_post` handler never makes a remote request. It records what needs doing and lets Action Scheduler do the asking.

- An HTTP call in a save hook blocks the editor until the remote end answers or times out.
- `save_post` fires far more often than "a human edited a post": autosaves, revisions, bulk edits, REST writes, and the plugin's own cron-driven recalculations.

The show and actor save handlers call `queue_tmdb_batch()`, `queue_imdb_verify()` and (actors) `queue_wikidata_qid()`. Each is cheap and synchronous-safe: it reads a few meta values and appends a post ID to a queue.

Statistics invalidation follows the same idea without HTTP: it is queued in memory and processed on `shutdown`, after the response is sent (see [caching.md](caching.md#statistics-cache-tiers)).

## Queue and drain

The background lookups share one shape:

1. `queue_post()` appends a post ID to a list stored in a non-autoloaded option (`_Helpers\Queue_Store`) and, if no run is pending, schedules one Action Scheduler action.
2. The handler takes `BATCH_SIZE` IDs off the front, processes them with a pause between requests, writes the rest back, and reschedules itself (`time() + 60`) while anything remains.

| Task | Hook | Batch | Pacing |
|---|---|---|---|
| `Imdb_Verify_Task` | `lwtv_imdb_verify_task` | 25 | `DELAY_US` 500 ms, sized for TVMaze's documented 20 calls per 10 seconds |
| `Wikidata_Qid_Task` | `lwtv_wikidata_qid_task` | 25 | `Identity::throttle()` |
| `TMDB_Batch_Task` | `lwtv_tmdb_batch_task` | 30 | `RATE_LIMIT_REQUESTS` 40 per `RATE_LIMIT_WINDOW` 10 s, 0.25 s between requests, backoff when rate limited |
| `Cache_Batch_Task` | `lwtv_cache_batch_task` | 75 URLs | `DELAY_BETWEEN_BATCHES`, reschedules every 30 s |

`Imdb_Verify_Task` and `Wikidata_Qid_Task` are deliberately the same shape. Two small queues that behave identically are easier to reason about during an incident than one clever shared one.

The queues are stores, so they live in options, not transients. See [caching.md](caching.md#cache-vs-store).

### Retry ceilings

A queue that reschedules itself every 60 seconds never drains on its own while anything is left in it. Without a ceiling, one post the remote end will never answer for keeps the whole queue alive and is re-requested roughly 1,400 times a day.

`Wikidata_Qid_Task` keeps a per-post failure count in a separate option (`ATTEMPTS`, `lwtv_wikidata_qid_attempts`) so the count survives the queue being rewritten each run:

- A transport failure or rate limit (`status` `error`) is not an answer. The post goes back on the queue and its count goes up.
- At `MAX_ATTEMPTS` (3) the post is dropped from the queue and logged. No checked-marker is written, so the next save or `wp lwtv wikidata backfill` still picks it up. The task gives up on the 60-second retry, not on the actor.
- Any real answer (including "ambiguous", which carries its own checked-marker) clears the count.

`Watch_Host_Names` applies the same idea to host-name enrichment: `fail()` counts attempts and `should_ask()` stops asking after `MAX_ATTEMPTS` (3). See [watch-providers.md](watch-providers.md#host-name-enrichment).

## Time budgets

Work that makes many HTTP requests from a single run is bounded by wall-clock time, and **stops before starting a request that could run past the budget**, rather than after one already has. Overshoot is then bounded by design rather than hoped for.

### Watch URL sweep

`Schedulers\Watch_URLs_Task` ([class-watch-urls-task.php](../../plugins/lwtv-plugin/php/schedulers/class-watch-urls-task.php)) runs the provider-URL sweep behind the Watch Term Check tab's Run Scan button. One HTTP request per provider URL is too many for a page load.

- `BUDGET` (240 s) per pass. `Debugger\Watch_URLs::find_bad_watch_urls()` only stores its findings at the end, so a pass killed by a PHP time limit would store nothing. Stopping itself first means every pass banks its work.
- Targets not reached are carried over as `watch-url-deferred` findings, unchanged, so a budget can never silently clear a real finding. If any were deferred, the task re-queues itself instead of looping, so each pass gets a fresh time limit and Action Scheduler controls the pacing.
- `set_time_limit( BUDGET * 2 )` is a backstop only.
- `queue()` is idempotent. Two concurrent passes would fetch every URL twice and race to write the findings.
- `DELAY` (10 s) lets the redirect back to the tab land before the scan starts competing for the database.

With a budget set, `find_bad_watch_urls()` skips the `Watch_URLs::SLEEP_US` pause between requests. The unbudgeted Sunday cron run keeps it.

### Stale sweep: watch providers

`Schedulers\Watch_Providers_Task` ([class-watch-providers-task.php](../../plugins/lwtv-plugin/php/schedulers/class-watch-providers-task.php)) keeps `lezshows_watch_providers` fresh from TMDB's `/tv/{id}/watch/providers`. It has no queue: the work list is published shows with a `lezshows_tmdb_id` whose `lezshows_watch_providers_checked` is missing or older than their tier's TTL, read from meta each run, never-checked first and then oldest.

- **Tiers.** `Schedulers\Watch_Providers_Tiers` ([class-watch-providers-tiers.php](../../plugins/lwtv-plugin/php/schedulers/class-watch-providers-tiers.php)) maps `lezshows_airdates_finish` to a lifetime. The rule is pure and unit-tested; the `CASE` in `stale_ids()` mirrors it, so change both together.

  | Tier | `lezshows_airdates_finish` | Due after |
  |---|---|---|
  | `on_air` | `current`, or a year ≥ this year | 7 days |
  | `ended` | a year < this year | 30 days |
  | `none` | empty or anything else | never (only `refresh`, or once if never checked) |

  A show that ends this year stays weekly until 1 January, which covers "recently ended" with no grace period. The year is the site's (`wp_date( 'Y' )`). Only the current ACF key is read, not the legacy serialized `lezshows_airdates`: every show with a TMDB ID has it.

- Hook `lwtv_watch_providers_task`, `BATCH_SIZE` 30, `DELAY_US` 250 ms between requests, `BUDGET` 120 s per run (checked before each request).
- **What counts as an answer.** A 200 or a 404 (TMDB does not know the ID) is stored, `{}` when there is nothing, with the checked time. A transport error or any other status writes nothing, so the show stays due.
- **Retry ceiling.** The run reschedules itself (`time() + 60`) only if it got at least one answer and shows are still due. During a TMDB outage or with a bad key every request fails, so it stops, and the next daily kick tries again. No per-post counter is needed, because a 404 is an answer and cannot keep the sweep alive.
- **Triggers.** `run_cron_daily()` calls `schedule()`, which does nothing if a run is pending. Adding or changing `lezshows_tmdb_id` (the `added_post_meta` and `updated_post_meta` hooks) deletes the checked time and calls `schedule()`, so a corrected ID is fetched within a minute. Changing `lezshows_airdates_finish` (`updated_post_meta`, which core fires only when the value really changes) does the same for a show with a TMDB ID, so a show that ends or comes back is fetched again rather than waiting out its old tier. No HTTP on any of these paths.
- **Rescheduling from inside the handler calls `as_schedule_single_action()` directly.** While the action runs, `as_next_scheduled_action()` reports it as pending, so the idempotent `schedule()` would always refuse.
- The constructor attaches its hooks once per process (a static flag). The CLI and cron make their own instances, and a second `process()` on the hook would fetch every show twice.
- CLI: `wp lwtv watchproviders status [--post=<id>]` (one row per tier) and `refresh [--post=<id>] [--all] [--limit=<n>] [--dry-run]`. `refresh` fetches in the CLI process, not on Action Scheduler.

### Admin-request lookups

Anything run inside an admin request is capped more tightly. The Watch Providers tab's name lookup uses `Watch_Hosts::UI_BATCH` (5 hosts), `UI_TIMEOUT` (3 s per request) and `UI_TIME_BUDGET` (15 s), well under a typical 30-second `max_execution_time` and 60-second gateway timeout. The unbounded version is `wp lwtv waystowatch enrich`.

## Facet re-index task

`Schedulers\Facet_Reindex_Task` re-indexes every character attached to a renamed actor or show. It runs deferred because one rename can fan out to every character on a long-running show. See [facetwp-indexing.md](facetwp-indexing.md).

## Missed schedule

Posts that miss their scheduled publish time are handled by `Features\Missed_Schedule`, on a recurring hourly Action Scheduler action. See [cron-schedule.md](../operations/cron-schedule.md#missed-schedule).

## Debugging

- `wp lwtv scheduler status`: which scheduler is active, plus TMDB batch and cache batch queue state.
- `wp lwtv scheduler tmdb trigger` / `wp lwtv scheduler missed trigger`: run now.
- Log topics `scheduler`, `caching`, `imdb-verify`, `wikidata` (enable in the Debugging settings page).
