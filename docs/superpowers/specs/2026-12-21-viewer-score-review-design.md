# Viewer score review: hold guard, approvals, Slack digest (PR C of #757)

**Issue:** #896 (part C of #757)
**Builds on:** PR A, #893 (`2026-12-18-viewer-score-ingest-design.md`), the weekly pull, and PR B, #897 (`2026-12-21-viewer-score-display-design.md`), the show page row and the editors' box. Both are merged into `release/8.1.20`, and C goes there too.
**PWA side:** LezWatch/pwa#191. The PWA fixes the floor at 5 and calls a show controversial at 30% at each end. It has no hold setting, so the guard's numbers are WordPress's own. The only coordination needed is that the guard's vote limit sits above the Minimum viewer ratings (10 by default).

**Status:** agreed with Mika, 2026-12-21.

## Intent

A show with few ratings can swing a whole face word in a week from a handful of votes. The guard keeps the last published score up and holds the new one for an editor to check. Editors approve a held score. Administrators tune the guard per show and decide, show by show, whether a controversial flag is shown publicly. Every one of those changes is logged. Editors hear about new holds and new controversial flags in one Slack message after the Sunday pull.

## Decisions (Mika, 2026-12-21)

1. **Guard defaults:** hold when the new score moves by **more than 0.5** from the published score **and** the show has **fewer than 50** ratings. Both are administrator-only settings on PWA Management → Settings, Viewer Score section.
2. **Approvals and thresholds in both places:** a new **Viewer Scores** page under PWA Management lists held scores, and B's Viewer Score box on the show edit screen gets the same actions.
3. **The "make controversial public" switch is per show**, administrator-only.
4. **The log lives with each show**, in its post meta, and is shown in its box. Changes to the global guard settings go to a capped option shown on the Settings page.
5. **Approach A:** one shared class does every change: capability check, value checks, write, log. The edit box saves through `save_post` when the show is updated, and the list page posts each row to `admin-post.php`. No JavaScript and no new REST routes.

## Design

### Capabilities

`Features\Roles::add_role_caps()` adds:

- `lwtv_approve_viewer_score` to `editor` and `administrator`.
- `lwtv_manage_viewer_thresholds` to `administrator` only.

`Viewer_Score::EDITOR_CAP` becomes `lwtv_approve_viewer_score`, as B planned, so the box is still hidden from Data Editors. The "make controversial public" switch uses `lwtv_manage_viewer_thresholds`, because it's an administrator's call.

### New meta and options

All new meta is registered in `class-post-meta.php` with `show_in_rest => false` and listed in the meta registry for the docs.

| Key | What it holds |
|---|---|
| `lezshows_viewer_held` | The held value: `score`, `votes`, `pull` (the pull's Unix time), and `was_score` and `was_votes` (what was published when it was held). Missing when nothing is held. |
| `lezshows_viewer_hold_delta` | This show's hold amount, from 0.1 to 4.0. Missing means the default. |
| `lezshows_viewer_hold_votes` | This show's vote limit, 0 or more. 0 means never hold this show. Missing means the default. |
| `lezshows_viewer_split_public` | `1` when an administrator has made this show's flag public. Missing means editor-only. |
| `lezshows_viewer_log` | Non-unique meta, one row per change: `time`, `user_id`, `user_login`, `action` (`approve`, `hold_delta`, `hold_votes` or `controversial_public`), `old`, `new`, and `pull` for approvals. Only the newest 50 rows are kept. |

New options: `lwtv_pwa_viewer_hold_delta` (default 0.5) and `lwtv_pwa_viewer_hold_votes` (default 50) are registered in the existing `lwtv_pwa_settings` group, so `manage_options` and the Settings API nonce already guard them. `lwtv_viewer_score_settings_log` keeps the newest 100 changes to those two settings and to Minimum viewer ratings, written from `update_option_{$option}`.

None of these keys joins `App_Json::CATALOGUE_META`. The held value never reaches the app. Every `lezshows_viewer_*` key is protected meta (`is_protected_meta`, through `Viewer_Score::is_protected_key()`), so the block editor's Custom Fields panel can't show or change them and skip the capability checks and the log.

### The guard: `Rest_API\Build\Viewer_Guard` (pure, tested first)

It sits next to `Viewer_Aggregates`, takes no WordPress calls and is tested the same way.

- `decide( array $plan, array $current, array $held, array $limits, int $pull ): array` takes `Viewer_Aggregates::plan()`'s result and returns it with `publish` trimmed, plus `hold` (id → held value), `release` (ids whose old hold is cleared) and `newly_held` (ids for the digest).
  - `$current` is each show's published `score` and `votes`. `$held` is each show's current held value. `$limits` is each show's `delta` and `votes`, with the per-show overrides already merged over the defaults.
  - A show in `publish` is held when **all** of these are true: it has a published score now; `abs( new − published ) > delta`, compared in whole hundredths so 0.5 is exactly 0.5; and its new vote count is below its vote limit. A vote limit of 0 never holds.
  - A held show keeps its published score and votes: it's taken out of `publish`. Its held value is the new score and votes from this pull.
  - A show that's published normally, and a show in `unpublish`, has any old hold released. The guard never holds an unpublish.
  - A first-ever score (nothing published yet) is never held.
  - `newly_held` lists held shows that had no hold before, or whose held score or votes differ from last week's. A show held at the same value two weeks running isn't news.
  - `split` and `clear_split` pass through unchanged. The guard only touches the score and votes.
- `limits( $delta, $votes, float $default_delta, int $default_votes ): array`: one show's effective limits from its meta, so a garbled value falls back to the default.
- `delta( $value ): ?float` and `vote_limit( $value ): ?int`: the sanitisers for the per-show fields and the settings. A blank value is `null` (use the default). A delta is rounded to one decimal and clamped to 0.1–4.0. A vote limit is a whole number of 0 or more.
- `can_approve( ?array $held, int $pull, string $score ): bool`: true only when something is held and both the posted pull and score match it exactly (the score compared as a two-decimal string, so `3.1` and `3.10` match). That makes an approval value-specific and one-time: once it's used, nothing is held, and a newer pull's hold has a different `pull`.
- `newly_controversial( array $split, array $was ): int[]`: ids whose `controversial` is true now and wasn't set before this pull.

### The pull

`Schedulers\Viewer_Score_Task::pull()` changes in five places:

1. Before `apply()`, it reads current scores, held values and limits for the listed and had-meta shows, and runs `Viewer_Guard::decide()`.
2. `apply()` also writes `hold` to `lezshows_viewer_held` and deletes it for `release`.
3. `META_KEYS` gains `lezshows_viewer_held`, so a held show that drops out of the list is cleaned up.
4. After `apply()`, it builds the digest and sends it.
5. The last-pull record gains `held` (shows held now), `digest` (`sent`, `none`, `not configured` or the error) and `pull` (the id). The Settings page and `wp lwtv viewer-score status` show them.

The pull id is the `time()` taken when the pull starts. It's the same value as the record's `time`.

### Slack digest

- Constant: **`LWTV_SLACK_EDITORS_WEBHOOK`** in `wp-config.php`, the incoming webhook for the editors' channel. If it isn't set, nothing is sent and the record says `not configured`.
- Pure `Rest_API\Build\Viewer_Digest::text( array $items ): string` builds the message, and returns `''` when there are no items. Each item has a title, an edit URL, `votes`, `low`, `high`, the reasons (`held`, `controversial` or both) and, when held, the held and was-published scores. It's tested first.
  - Each line reads: `• <edit-url|Title> — held: Meh (3.1 / 5), was Like (4.0 / 5) · 22 ratings · low 9 / high 8`, or `— newly controversial · 40 ratings · low 14 / high 16`.
  - A show in both lists gets one line with both reasons.
  - `&`, `<` and `>` in titles are escaped the way Slack needs.
  - It ends with a link to the Viewer Scores page.
- The task sends it with `wp_remote_post( LWTV_SLACK_EDITORS_WEBHOOK, … )`: a JSON body `{"text": …}` and a 10-second timeout. It's sent once, after the writes, and only when `text()` isn't empty. A failed send (a `WP_Error` or a non-200) goes to `error_log` and the record, and the pull still counts as a success.

### Making changes: `Admin_Menu\Viewer_Score_Review`

One class does every change. Each method checks the capability itself, writes, and logs only when the value actually changed:

- `approve( int $show_id, int $pull, string $score ): true|WP_Error`: needs `lwtv_approve_viewer_score` and `Viewer_Guard::can_approve()`. It writes the held score and votes to `lezshows_viewer_score` and `lezshows_viewer_votes`, deletes the hold, and logs the old and new values with the pull.
- `set_limits( int $show_id, $delta, $votes ): true|WP_Error`: needs `lwtv_manage_viewer_thresholds`. Blank deletes the override.
- `set_controversial_public( int $show_id, bool $on ): true|WP_Error`: needs `lwtv_manage_viewer_thresholds`.

Every change is refused unless the id is a `post_type_shows` post.

### Edit screen box

B's `Viewer_Score_Box` keeps its read-only rows and adds:

- **Held** (when there is a hold): "Meh (3.1 / 5) · 22 ratings, from the pull on 20 December 2026". Under it: a checkbox, "Approve this score", and hidden fields carrying the held pull and score.
- **For administrators:**
  - "Hold if it moves by more than" (a number with step 0.1; the placeholder shows the default).
  - "Hold if fewer ratings than" (the placeholder shows the default; 0 means never).
  - A checkbox, "Show 'Viewers are split on this show' publicly".
- **History:** the newest 5 log rows: "20 Dec 2026, mika: approved 3.1 (was 4.0)".
- A nonce field, `lwtv_viewer_score_box`.

It saves on `save_post_post_type_shows`. The save skips autosaves and revisions, verifies the nonce, and calls `Viewer_Score_Review` only for the fields that were posted and that the user may change. Shows use the block editor, which posts meta boxes to `post.php` after its own save, so `save_post` sees these fields. It doesn't redraw the box afterwards and hides admin notices, so an approval's result (approved, or refused because the hold changed) is kept in a short-lived per-user, per-show transient and shown inside the box on the next load. Updating the show again re-posts the still-ticked box: when nothing is held and the published score is the one being approved, that repeat is skipped quietly (`Viewer_Guard::repeat_approval()`).

### Viewer Scores page

PWA Management → **Viewer Scores**, after Settings. It needs `lwtv_approve_viewer_score`, so Data Editors don't see it.

- **Held scores:** one row per show with a hold: the title (linked to its edit screen), published, held, ratings, low/high, and the pull date. Each row has an Approve button: a form posting to `admin-post.php?action=lwtv_viewer_score_approve`, with a per-show nonce (`lwtv_viewer_score_approve_{id}`) and the hidden pull and score.
- **Administrators also see:**
  - The two threshold inputs on each held row, with their own Save button (`action=lwtv_viewer_score_limits`, per-show nonce).
  - A second table, **Shows with their own thresholds**, editable the same way.
- The handlers check the nonce and call `Viewer_Score_Review`, then redirect back with a notice: "Approved", "Saved", or "That score changed since you loaded this page."
- When nothing is held, the page says "No scores are held."

### Settings page

The Viewer Score section gains:

- "Hold if it moves by more than" (default 0.5).
- "Hold if fewer ratings than" (default 50).

Both are administrator-only on save, like the existing field. If the vote limit is at or below Minimum viewer ratings, the page shows a warning that the guard can only hold shows between the two (it still saves: a builder's call). Below the last-pull line, the newest 10 entries of `lwtv_viewer_score_settings_log`.

### Public controversial line

- `Grading::viewer_score()` also reads `lezshows_viewer_controversial` and `lezshows_viewer_split_public`. It returns `split => true` only when both are set and there's a published score.
- The theme part adds "Viewers are split on this show." inside the same link, after the score text.
- Part A's anti-goal is only about the flag being on a public page by default. #757 always meant for an administrator to be able to make it public.
- Low and high counts are never public.

## Anti-goals

- **A render-time call to the PWA.**
- **Holding or approving through a hidden field alone.** Every change checks its capability and nonce on the server.
- **An approval that outlives its value:** approving a pull's value after a newer pull replaced it.
- **A digest every Sunday.** It's silent when nothing is newly held or newly controversial.
- **A failed Slack post failing the pull.**
- **The held value, thresholds or log in the catalogue or any public page.**
- **Any change to `lezshows_the_score` or scoring code.**

## Testing

Unit, test-first, no WordPress:

- `tests/unit/Rest_API/ViewerGuardTest.php`:
  - holds above the amount below the vote limit
  - publishes at exactly 0.5, and at the vote limit
  - never holds a first score
  - a vote limit of 0 never holds
  - per-show limits override the defaults
  - a release when the next pull is close again
  - an unpublish clears a hold
  - `newly_held` for a new and a changed hold, but not a repeat
  - `can_approve`: matching, a wrong pull, a wrong score, nothing held
  - `delta` and `vote_limit`: blank, garbled, clamped
  - `newly_controversial`
- `tests/unit/Rest_API/ViewerDigestTest.php`:
  - empty → `''`
  - a held line and a controversial line
  - both reasons on one show
  - titles with `&`, `<` and `>`

On a running site:

- **The guard:** with a published 4.0 at 20 votes, a pull at 3.1 and 22 votes holds it. The page still says 4.0, and Slack gets one message.
- **A quiet re-run:** the same pull again sends nothing.
- **Approving from the box:** an Editor publishes 3.1, and the log row appears.
- **A stale approval:** approving an old pull after a new pull is refused.
- **Data Editors:** they see neither the box nor the Viewer Scores page. A direct POST to the `admin-post` actions from a Data Editor, or without a nonce, is refused.
- **Editors:** they don't see the threshold inputs or the switch. A POST of those fields from an Editor changes nothing.
- **The public switch:** once an Administrator turns it on, a controversial show's page shows "Viewers are split on this show."
- **Slack failures:** with no `LWTV_SLACK_EDITORS_WEBHOOK`, or a bad webhook, the pull still works and the record says why.

## Left to the builder

The exact wording of notices and labels; the layout of the Viewer Scores tables (core `widefat striped`, no new CSS beyond a line for the public sentence); the order of the box rows; the exact date format (the site's `date_format` option).

## Open

- None.
