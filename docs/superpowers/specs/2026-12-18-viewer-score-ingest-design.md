# Viewer score ingest (PR A of #757)

**Issue:** #757 (viewer score), part A of three
**PWA side:** LezWatch/pwa#18 (the aggregates endpoint, LezWatch/pwa#191) and its spec, `docs/superpowers/specs/2026-12-18-ratings-aggregates-design.md` in the pwa repo
**Builds on:** the app catalogue API (#755, `docs/architecture/app-api.md`), PWA Management and its Settings page, the Sunday cron slot (`docs/operations/cron-schedule.md`)

**Status:** agreed with Mika, 2026-12-18. Built in this PR.

## Intent

Viewer ratings live in the PWA. This part brings them to LezWatch.TV once a week and passes them on to the app through the catalogue. It ends with phones showing real viewer scores. Showing the score on the website is PR B, and the hold guard, approvals and the Slack digest are PR C.

## Decisions (Mika, 2026-12-18)

1. **Minimum viewer ratings** is a setting on PWA Management → Settings, default 10. A value below 5 saves as 5, to match the PWA's floor.
2. **Every setting on that page is for administrators.** Editors can still open the page and see the values, but the fields are disabled for them and saving needs `manage_options`, checked server-side. That includes the existing "Show Banner?" checkbox.
3. **The controversial flag is editor-only until an administrator makes it public.** This PR only stores it. Showing it to editors, and the administrator's switch, come in PR B and C. It never goes into the catalogue.

## Split of #757

- **A (this):** settings, the pull, the meta, the catalogue values, a WP-CLI command.
- **B:** the viewer score on show pages, and the controversial flag on the show edit screen for editors.
- **C:** the hold guard, `lwtv_approve_viewer_score`, approvals and their log, per-show hold thresholds (`lwtv_manage_viewer_thresholds`), the administrator's "make controversial public" switch, and the Slack digest.

A keeps the pull and the publish as two steps, so C's hold guard can sit between them without rework.

## Design

### Settings page

`Pwa_Settings` keeps its page and its `manage_categories` menu access, so editors can still open it.

- Saving the group needs `manage_options`: `option_page_capability_lwtv_pwa_settings` returns it.
- Every field renders `disabled` for a user without `manage_options`, and the page then shows one line: "Only administrators can change these settings."
- New section "Viewer Score", one field: **Minimum viewer ratings**, option `lwtv_pwa_viewer_min_votes`, a number input with `min="5"`, default 10. Its sanitize callback is the pure `Viewer_Aggregates::min_votes()`, `max( 5, (int) $value )`, so a blank or garbled value can't drop it below 5.
- Editors get no Save button, just "Only administrators can change these settings."
- Below the field, read-only: when the last pull ran, whether it worked, and how many shows it listed, from the option `lwtv_viewer_score_last_pull`.

### Constants (`wp-config.php`)

- `LWTV_RATINGS_SECRET`: the same value as the PWA's `RATINGS_AGGREGATES_SECRET`. If it's missing, the pull does nothing and records "not configured".
- `LWTV_RATINGS_URL`: optional, default `https://pwa.lezwatchtv.com`. Set it to point a staging site at a local PWA.

### The pull

`Schedulers\Viewer_Score_Task`, on Action Scheduler. The daily cron schedules it on Sundays (it makes no request itself, like `Watch_Providers_Task::schedule()`), and `wp lwtv viewer-score pull` runs it at once. `wp lwtv viewer-score status` shows the last outcome without a request.

1. `wp_remote_get( LWTV_RATINGS_URL . '/api/ratings/aggregates' )`, with `Authorization: Bearer LWTV_RATINGS_SECRET` and a 30-second timeout.
2. `Rest_API\Build\Viewer_Aggregates::parse()`, a pure transform tested first, checks the shape: `schema_version` 1, `floor` an int of at least 5, `shows` a list where each entry has the six fields with the right types, `votes` at or above `floor`, and `average` from 1 to 5. Anything else is a failed pull.
3. A failed pull (network, non-200, bad shape) writes nothing to shows, keeps every show's last values, and records the error in `lwtv_viewer_score_last_pull`.

### Publishing

`Viewer_Aggregates::plan( $parsed, $min_votes, $current )`, also pure, decides per show what to write:

- A listed show with `votes >= min_votes` gets `lezshows_viewer_score = average` and `lezshows_viewer_votes = votes`.
- A listed show below `min_votes`, or a show that has a score now but isn't listed, has both deleted. That covers a show that fell below the floor after "Delete my data".
- Every listed show gets `lezshows_viewer_low`, `lezshows_viewer_high` and `lezshows_viewer_controversial` (`1` or deleted), for editors and for C's digest. A show that isn't listed has all three deleted.
- An id that isn't a published show is skipped.

The task then applies the plan with `update_post_meta` and `delete_post_meta`, and records the result.

### Catalogue

- `App_Json::catalogue_raw()` reads `lezshows_viewer_score` and `lezshows_viewer_votes`.
- `App_Show_Record::build()` sends them: `viewer_score` as a float from 1 to 5 or `null`, `viewer_votes` as an int or `null`, and both `null` if either is missing. That's what the PWA's contract already allows.
- Both keys join `CATALOGUE_META`, so writing them flushes the catalogue cache.
- `lezshows_viewer_low`, `_high` and `_controversial` are never read by `App_Json`.

### Meta registration

The five keys go in `class-post-meta.php` with `show_in_rest => false`, and in the meta registry for the docs.

## Anti-goals

- **A render-time call to the PWA.** Pages and the catalogue only read meta.
- **The controversial flag, or the low/high counts, in the catalogue or on a public page.**
- **A failed pull clearing scores.**
- **An editor saving a setting** by posting to `options.php` directly. The capability check is server-side, so a disabled field isn't the only thing in the way.
- **Any change to `lezshows_the_score` or scoring code.**

## Testing

Unit, test-first, no WordPress:

- `Viewer_Aggregates::parse()`: a good body, and each kind of bad one (wrong `schema_version`, `floor` under 5, a missing field, a string `votes`, `average` 0 or 6, `votes` below `floor`).
- `Viewer_Aggregates::plan()`: at, above and below `min_votes`; a show that drops out; the controversial flag set and cleared; a non-show id skipped.
- `Viewer_Aggregates::min_votes()`: 4 → 5, `''` → 5, `'garbled'` → 5, `'10'` → 10.
- `App_Show_Record::build()`: score and votes passed through, either missing → both `null`.

On a running site:

- An editor sees the page with the fields disabled, and a direct POST to `options.php` from an editor is refused.
- `wp lwtv viewer-score pull` against a local PWA with test votes writes meta, and `/wp-json/lwtv/v2/app/catalogue` shows the values.
- With the PWA stopped, a pull leaves every value as it was and the Settings page shows the error.

## Open

- None for A.
