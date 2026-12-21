# Viewer Score Review Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Hold big viewer-score swings on low-vote shows for approval, let editors approve and administrators tune thresholds and the per-show controversial switch, log every change, and send one Slack digest per Sunday pull.

**Architecture:**
- Two pure classes, `Viewer_Guard` (the decisions) and `Viewer_Digest` (the Slack text), sit beside `Viewer_Aggregates` and are unit-tested first.
- `Viewer_Score_Task` runs the guard between `plan()` and `apply()`, then sends the digest.
- One stateful class, `Viewer_Score_Review`, makes every editor and administrator change: capability check, write and log. B's edit-screen box and a new PWA Mgmt. → Viewer Scores page both call it.

**Tech Stack:** WordPress plugin PHP (WPCS), PHPUnit 13 with the shim-only bootstrap, Action Scheduler, the Settings API and `admin-post.php`.

**Spec:** `docs/superpowers/specs/2026-12-21-viewer-score-review-design.md`

## Global Constraints

- Defaults: hold delta `0.5`, hold votes `50`. Delta range 0.1–4.0, one decimal. Vote limit ≥ 0, where 0 means never hold.
- Capabilities: `lwtv_approve_viewer_score` (editor, administrator) and `lwtv_manage_viewer_thresholds` (administrator).
- The Slack constant is `LWTV_SLACK_EDITORS_WEBHOOK`. It's sent with `wp_remote_post`, a JSON `{"text": …}` body and a 10-second timeout.
- **New meta** goes in `class-post-meta.php` and the meta registry with `show_in_rest => false`, and never in `App_Json::CATALOGUE_META`:
  - `lezshows_viewer_held`
  - `lezshows_viewer_hold_delta`
  - `lezshows_viewer_hold_votes`
  - `lezshows_viewer_split_public`
  - `lezshows_viewer_log` (keep the newest 50)
- **New options:**
  - `lwtv_pwa_viewer_hold_delta` and `lwtv_pwa_viewer_hold_votes`, in the `lwtv_pwa_settings` group.
  - `lwtv_viewer_score_settings_log` (keep the newest 100).
- No change to `lezshows_the_score` or any scoring code. No render-time PWA call.
- Every save checks its capability and nonce on the server.
- Tabs and WPCS. `composer lint` must pass.
- Copy is in plain sentence case. Translatable strings use the `lwtv-underscores` text domain.
- Don't commit without Mika's go-ahead. Tasks end with "stage" instead of "commit".

## Review Focus

1. **Float edges:** a move of exactly 0.5 (e.g. 4.0 → 3.5) must publish, not hold. Compare in integer hundredths. Test: `test_exactly_the_delta_publishes`.
2. **Meta comes back as strings:** `get_post_meta()` returns `"4"` and `"22"`, and `decide()` must treat them like numbers. Test: `test_string_meta_from_wordpress_is_read`.
3. **A held show that drops below Minimum viewer ratings** is unpublished and its hold cleared. It must never be left "held" with nothing published. Test: `test_unpublish_releases_a_hold`.
4. **A Slack title with `&`, `<` or `>`** (e.g. "Love & Death") must not break the link. Test: `test_titles_are_escaped_for_slack`.
5. **An editor posting threshold fields**, by hand-crafting the edit form, must change nothing. `Viewer_Score_Review::set_limits()` checks the capability itself. Checked on the running site, Task 6.

---

### Task 1: `Viewer_Guard` (pure)

**Files:**
- Create: `plugins/lwtv-plugin/php/rest-api/build/class-viewer-guard.php` (namespace `LWTV\Rest_API\Build`)
- Modify: `tests/bootstrap.php`: `require_once` it after `class-viewer-aggregates.php`
- Test: `tests/unit/Rest_API/ViewerGuardTest.php`

**Interfaces (produces):**
- `const DEFAULT_DELTA = 0.5; const DEFAULT_VOTES = 50; const MIN_DELTA = 0.1; const MAX_DELTA = 4.0;`
- `static delta( $value ): ?float`: `''`/`null`/non-numeric → `null`. Otherwise round to one decimal and clamp to 0.1–4.0.
- `static vote_limit( $value ): ?int`: `''`/`null`/non-numeric/negative → `null`. Otherwise `(int)`.
- `static limits( $delta, $votes, float $default_delta, int $default_votes ): array{delta: float, votes: int}`
- `static decide( array $plan, array $current, array $held, array $limits, int $pull ): array`
  - `$plan` is `Viewer_Aggregates::plan()`'s result.
  - `$current` is `id => array{score: mixed, votes: mixed}`, the published meta, possibly strings or `''`.
  - `$held` is `id => array{score, votes, pull, was_score, was_votes}`.
  - `$limits` is `id => limits()`. A show missing from it uses the defaults.
  - Returns `$plan` with `publish` trimmed, plus `hold` (`id => array{score: float, votes: int, pull: int, was_score: float, was_votes: int}`), `release` (`int[]`, sorted) and `newly_held` (`int[]`, sorted).
- `static can_approve( $held, int $pull, string $score ): bool`: compares `number_format( (float) $x, 2, '.', '' )` on both sides, and `(int) $held['pull'] === $pull`.
- `static newly_controversial( array $split, array $was ): int[]`
  - `$split` is `plan()['split']`.
  - `$was` is `id => mixed`, the old `lezshows_viewer_controversial` meta.
  - Returns ids where `controversial` is true and `$was` isn't `1`/`'1'`, sorted.

- [ ] **Step 1: Write the failing tests** in `ViewerGuardTest` (style as `ViewerAggregatesTest`):
  - `test_holds_a_big_swing_on_a_small_show`: published 4.0/20, plan publishes 3.1/22, pull 1000 → `hold[7] == ['score'=>3.1,'votes'=>22,'pull'=>1000,'was_score'=>4.0,'was_votes'=>20]`, `7` not in `publish`, `newly_held == [7]`.
  - `test_exactly_the_delta_publishes`: 4.0 → 3.5 at 22 votes → in `publish`, `hold` empty.
  - `test_at_the_vote_limit_publishes`: 4.0 → 3.0 at 50 votes → published.
  - `test_a_first_score_is_never_held`: `$current[7]` is `['score'=>'','votes'=>'']` → published.
  - `test_a_zero_vote_limit_never_holds`: limits `['delta'=>0.5,'votes'=>0]` → published.
  - `test_per_show_limits_override_defaults`: limits `['delta'=>1.0,'votes'=>50]`, 4.0 → 3.2 → published. With the defaults, the same move is held.
  - `test_a_close_score_releases_an_old_hold`: held exists, the new move is 0.2 → published, `release == [7]`.
  - `test_unpublish_releases_a_hold`: `7` in `plan['unpublish']`, held exists → `release == [7]`.
  - `test_a_repeat_hold_is_not_newly_held`: the existing hold is the same score and votes → in `hold`, `newly_held == []`. A changed score → `newly_held == [7]`.
  - `test_string_meta_from_wordpress_is_read`: `$current[7] = ['score'=>'4','votes'=>'20']` → held as in the first test.
  - `test_split_and_clear_split_pass_through`
  - `test_can_approve`: a match (`'3.1'` vs stored `3.10`) → true; a wrong pull, a wrong score or `null` held → false.
  - `test_delta_and_vote_limit` (data provider): `''`→null, `'x'`→null, `'0.05'`→0.1, `'9'`→4.0, `'0.75'`→0.8; votes `'-1'`→null, `'0'`→0, `'30'`→30.
  - `test_newly_controversial`: true with `$was` `''` → listed; true with `$was` `'1'` → not; false → not.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter ViewerGuard`. Expected: FAIL, class not found. (Run `composer install` first if `vendor/` is missing.)
- [ ] **Step 3:** Implement the class. Compare moves as `abs( (int) round( $new * 100 ) - (int) round( $old * 100 ) ) > (int) round( $delta * 100 )`. A published score counts only if it's numeric and from 1 to 5.
- [ ] **Step 4:** Run `vendor/bin/phpunit --filter ViewerGuard`. Expected: PASS.
- [ ] **Step 5:** Stage.

### Task 2: `Viewer_Digest` (pure)

**Files:**
- Create: `plugins/lwtv-plugin/php/rest-api/build/class-viewer-digest.php`
- Modify: `tests/bootstrap.php`
- Test: `tests/unit/Rest_API/ViewerDigestTest.php`

**Interfaces:**
- Consumes: `LWTV\Grading\Viewer_Score::word()` (already required in the bootstrap).
- Produces:
  - `static escape( string $text ): string`: `&`→`&amp;`, `<`→`&lt;`, `>`→`&gt;`.
  - `static text( array $items, string $list_url ): string`. Each item is `array{title: string, url: string, votes: int, low: int, high: int, held: ?array{score: float, was_score: float}, controversial: bool}`. Empty items return `''`.

- [ ] **Step 1: Write the failing tests:**
  - `test_no_items_is_empty`
  - `test_a_held_line`: contains `• <https://x/edit|Show> — held: Meh (3.1 / 5), was Like (4.0 / 5) · 22 ratings · low 9 / high 8`.
  - `test_a_controversial_line`: contains `— newly controversial · 40 ratings · low 14 / high 16`.
  - `test_both_reasons_on_one_line`: one `•`, with `held: … ; newly controversial`.
  - `test_titles_are_escaped_for_slack`: `Love & <Death>` → `Love &amp; &lt;Death&gt;`.
  - `test_ends_with_the_list_link`: the last line contains `<https://x/list|Viewer Scores>`.
  - The first line is `*Viewer scores: N to check after Sunday's pull*` (`_n` for "1 show"/"N shows" is fine: `Viewer scores: 1 show to check after Sunday's pull`).
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter ViewerDigest`. Expected: FAIL.
- [ ] **Step 3:** Implement. Numbers go through `number_format_i18n()` (shimmed).
- [ ] **Step 4:** Run it again. Expected: PASS.
- [ ] **Step 5:** Stage.

### Task 3: The pull runs the guard and sends the digest

**Files:**
- Modify: `plugins/lwtv-plugin/php/schedulers/class-viewer-score-task.php`
- Modify: `plugins/lwtv-plugin/php/admin-menu/class-pwa-settings.php`: add `OPTION_HOLD_DELTA`, `OPTION_HOLD_VOTES` and the static getters `hold_delta(): float` and `hold_votes(): int` (falling back to the `Viewer_Guard` defaults). The fields come in Task 5.
- Modify: `plugins/lwtv-plugin/php/wp-cli/cli-viewerscore.php`: `status` prints `held`, `digest` and `pull`.

**Interfaces:**
- Consumes: Tasks 1 and 2.
- Produces:
  - Constants: `META_HELD = 'lezshows_viewer_held'`, `META_HOLD_DELTA`, `META_HOLD_VOTES`, `META_CONTROVERSIAL_PUBLIC = 'lezshows_viewer_split_public'` and `META_LOG = 'lezshows_viewer_log'`. `META_HELD` is added to `META_KEYS`.
  - The record gains `held: int`, `digest: string` and `pull: int`.
  - `public static function edit_link( int $id ): string` returns `admin_url( 'post.php?post=' . $id . '&action=edit' )`, so it works from cron, where `get_edit_post_link()` checks the user.

- [ ] **Step 1:** In `pull()`:
  - Set `$pull = time()` at the start.
  - After `plan()`, gather `$current`, `$held`, `$limits` and `$was_controversial` for `array_unique( listed ids + ids_with_meta )` with `get_post_meta()`.
  - Call `Viewer_Guard::decide()` and pass its result to `apply()`.
  - `apply()` also writes `hold`, deletes `META_HELD` for `release`, and clears `META_HELD` in `clear_split`.
- [ ] **Step 2:** Add `private function send_digest( array $decided, array $parsed_shows, array $was_controversial ): string`.
  - It builds the items for `newly_held` ∪ `Viewer_Guard::newly_controversial()`, using `get_the_title()` and `edit_link()`.
  - It returns `'none'` when `Viewer_Digest::text()` is `''`, and `'not configured'` when the constant is unset or empty.
  - Otherwise it calls `wp_remote_post()`. A `WP_Error` or a non-200 is logged through `lwtv_plugin()->error_log( 'viewer score', … )` and its message returned. Success returns `'sent'`.
  - Use the list URL `admin_url( 'admin.php?page=' . Viewer_Scores_Page::SLUG )` (Task 6). Use the literal `'lwtv_viewer_scores'` until that class exists.
- [ ] **Step 3:** Run `vendor/bin/phpunit` (the whole suite still passes) and `vendor/bin/phpcs` on the changed files. Expected: green.
- [ ] **Step 4:** Stage.

### Task 4: Capabilities and `Viewer_Score_Review`

**Files:**
- Modify: `plugins/lwtv-plugin/php/features/class-roles.php`: in `add_role_caps()`, add `lwtv_approve_viewer_score` to editor and administrator, and `lwtv_manage_viewer_thresholds` to administrator.
- Modify: `plugins/lwtv-plugin/php/grading/class-viewer-score.php`: `EDITOR_CAP = 'lwtv_approve_viewer_score'`, add `MANAGE_CAP = 'lwtv_manage_viewer_thresholds'`, and update the doc comment.
- Create: `plugins/lwtv-plugin/php/admin-menu/class-viewer-score-review.php` (`LWTV\Admin_Menu\Viewer_Score_Review`, all static)
- Modify: `plugins/lwtv-plugin/php/cpts/class-post-meta.php` and `plugins/lwtv-plugin/php/docs/build/class-meta-registry.php`: the five new meta keys.

**Interfaces (produces):**
- `static approve( int $show_id, int $pull, string $score ): true|\WP_Error`
- `static set_limits( int $show_id, $delta, $votes ): true|\WP_Error`. It uses `Viewer_Guard::delta()` and `vote_limit()`. `null` deletes the override. It logs `hold_delta` and `hold_votes` separately, and only when the value changed.
- `static set_controversial_public( int $show_id, bool $on ): true|\WP_Error`
- `static log( int $show_id, string $action, $old, $new, ?int $pull = null ): void`. It does `add_post_meta( …, META_LOG, row )`, then trims to the newest 50, oldest first, by `meta_id` (`get_post_meta()` returns rows in insert order, so delete all and re-add the last 50).
- `static history( int $show_id, int $limit = 5 ): array`, newest first.
- `static history_line( array $row ): string`, e.g. "20 Dec 2026, mika: approved 3.1 (was 4.0)". It uses `wp_date( get_option( 'date_format' ) )`.

Each method returns `WP_Error( 'lwtv_viewer_forbidden' )` without the capability, and `WP_Error( 'lwtv_viewer_not_show' )` unless `get_post_type( $id ) === 'post_type_shows'`. `approve()` returns `WP_Error( 'lwtv_viewer_stale', 'That score changed since you loaded this page.' )` when `can_approve()` is false.

- [ ] **Step 1:** Implement the above. `approve()` writes `META_SCORE` and `META_VOTES` with `update_post_meta()`, so the catalogue flush in `App_Json` fires, then deletes `META_HELD` and logs `approve` with `old` = `{score, votes}` before, `new` = held `{score, votes}`, and `pull`.
- [ ] **Step 2:** Run `vendor/bin/phpcs` on these files and `vendor/bin/phpunit`. Expected: green.
- [ ] **Step 3:** Stage.

### Task 5: The edit-screen box and Settings fields

**Files:**
- Modify: `plugins/lwtv-plugin/php/cpts/shows/class-viewer-score-box.php` and `templates/viewer-score-box.php`
- Modify: `plugins/lwtv-plugin/php/admin-menu/class-pwa-settings.php` and `templates/pwa-settings.php`

**Interfaces:**
- Consumes: Task 4.
- Produces:
  - The box posts `lwtv_viewer_approve` (a checkbox), `lwtv_viewer_held_pull`, `lwtv_viewer_held_score`, `lwtv_viewer_hold_delta`, `lwtv_viewer_hold_votes`, `lwtv_viewer_controversial_public` and the nonce `lwtv_viewer_score_box_nonce` (action `lwtv_viewer_score_box_{post_id}`).
  - `Viewer_Score_Box::NOTICE_TRANSIENT = 'lwtv_viewer_score_notice_'`, followed by the user id, with a 60-second lifetime.

- [ ] **Step 1: The box.** `render()` adds:
  - **The held row**, with the approve checkbox and the hidden fields, for `EDITOR_CAP`.
  - **For `MANAGE_CAP`:** the two number inputs (placeholders `Pwa_Settings::hold_delta()` and `hold_votes()`, `step="0.1" min="0.1" max="4"` and `min="0"`) and the public checkbox.
  - **History**, from `Viewer_Score_Review::history()`.
  - **The nonce.**

  Markup stays in the template. The class builds the data.
- [ ] **Step 2: Saving.** Add `save( int $post_id )` on `save_post_post_type_shows`.
  - It returns early on `wp_is_post_autosave()`, `wp_is_post_revision()`, or a missing or failing `wp_verify_nonce()`.
  - With the approve box checked, it calls `approve()`. A `WP_Error` sets the notice transient.
  - With `MANAGE_CAP`, and when the field is present, it calls `set_limits()` and `set_controversial_public()`. A missing checkbox counts as false only when the nonce is present.
  - `admin_notices` shows and deletes the transient.
- [ ] **Step 3: Settings.**
  - Register both options. Their sanitisers fall back to the default when the value is `null`: `Viewer_Guard::delta()` ?? 0.5, `vote_limit()` ?? 50.
  - Add the fields "Hold if it moves by more than" and "Hold if fewer ratings than", disabled for non-admins as the existing field is.
  - Hook `update_option_{$option}` for the three viewer options to append `{time, user_id, user_login, option, old, new}` to `lwtv_viewer_score_settings_log`, keeping the newest 100.
  - The template shows the newest 10.
  - When `hold_votes() > 0 && hold_votes() <= viewer_min_votes()`, it shows a warning: "The guard only holds shows with fewer ratings than its limit, so with this limit at or below Minimum viewer ratings it never holds anything."
  - The last-pull line adds held, digest and pull.
- [ ] **Step 4:** Run `vendor/bin/phpcs` and `vendor/bin/phpunit`. Expected: green.
- [ ] **Step 5:** Stage.

### Task 6: The Viewer Scores page

**Files:**
- Create: `plugins/lwtv-plugin/php/admin-menu/class-viewer-scores-page.php` and `templates/viewer-scores.php`
- Modify: `plugins/lwtv-plugin/php/admin-menu/class-pwa-menu.php`: construct it and call `init()` after `$this->settings->init()`.
- Modify: wherever `Pwa_Menu` and `Pwa_Settings::register()` are built (`_components/class-admin-menu.php`), so the `admin-post` hooks register on every admin request.

**Interfaces (produces):**
- `SLUG = 'lwtv_viewer_scores'`, with the menu capability `Viewer_Score::EDITOR_CAP`.
- `admin_post_lwtv_viewer_score_approve` takes `show_id`, `pull` and `score`, with the nonce action `lwtv_viewer_score_approve_{show_id}`.
- `admin_post_lwtv_viewer_score_limits` takes `show_id`, `hold_delta` and `hold_votes`, with the nonce action `lwtv_viewer_score_limits_{show_id}`.
- Both use `check_admin_referer()`, call `Viewer_Score_Review`, and redirect with `wp_safe_redirect( add_query_arg( 'lwtv_notice', approved|saved|stale|forbidden, page url ) )`.

- [ ] **Step 1:** Implement the page.
  - **Held scores:** `get_posts()` with a `lezshows_viewer_held` `EXISTS` meta query.
  - **Shows with their own thresholds:** administrators only, for shows where either override meta exists.
  - Tables are `widefat striped`. When nothing is held: "No scores are held."
- [ ] **Step 2:** Replace Task 3's literal with `Viewer_Scores_Page::SLUG`.
- [ ] **Step 3:** Run `vendor/bin/phpcs` and `vendor/bin/phpunit`. Expected: green.
- [ ] **Step 4:** Stage.

### Task 7: The public controversial line, and docs

**Files:**
- Modify: `plugins/lwtv-plugin/php/grading/class-viewer-score.php`: `static split_public( $controversial, $public, ?array $summary ): bool`, true only when both values are `1`/`'1'` and `$summary` isn't null.
- Modify: `tests/unit/Grading/ViewerScoreTest.php`
- Modify: `plugins/lwtv-plugin/php/_components/class-grading.php`: `viewer_score()` returns `split`.
- Modify: `template-parts/partials/shows/viewer-score.php` and `scss/_layout.scss` (`.lwtv-viewer-score__split`)
- Modify:
  - `docs/architecture/app-api.md` (the PWA Settings section)
  - `docs/operations/cron-schedule.md` (the pull now sends the digest)
  - the `LWTV_SLACK_EDITORS_WEBHOOK` mention wherever `LWTV_RATINGS_SECRET` is documented
  - `CHANGELOG.md` (Unreleased)

- [ ] **Step 1:** Write the failing test `test_split_public`: (1, 1, summary) → true; (1, '', summary) → false; ('', 1, summary) → false; (1, 1, null) → false.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter ViewerScore`. Expected: FAIL.
- [ ] **Step 3:** Implement it. The template adds `<span class="lwtv-viewer-score__split">Viewers are split on this show.</span>` inside the link when `split` is true.
- [ ] **Step 4:** Run `composer lint`, `composer analyse` and `vendor/bin/phpunit`. Expected: all green.
- [ ] **Step 5:** Stage. Ask Mika before committing.
