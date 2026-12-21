# Viewer score display (PR B of #757)

**Issue:** #895 (part B of #757)
**Builds on:** PR A, #893 (`2026-12-18-viewer-score-ingest-design.md`), which writes the meta this part reads. A is merged into `release/8.1.20`, and B goes there too.
**Design reference:** the app's `ViewerScore` (`resources/js/app/results/ViewerScore.tsx` in the pwa repo) and the PDF in #756

**Status:** agreed with Mika, 2026-12-21.

## Intent

Show the viewer score on lezwatchtv.com show pages, beside the LWTV, TMDB and TVMaze scores and never blended into them. Show editors the numbers behind it on the show edit screen.

## Decisions (Mika, 2026-12-21)

1. **Its own row under the score discs**, in the existing "Show Scores" section of the "Is it Worth Watching?" card. It isn't a disc: the discs are out of 100, and the viewer score is out of 5.
2. **Wording:** the app's word for the nearest face, then the number: "Like (4.2 / 5) · 312 ratings". Text only, no face icons. The top face's word is "Love", but the site never shows the heart-eyes face.
3. **Too few ratings:** the row stays and says "Not enough ratings yet", with no word or number.
4. **The whole row links to `/web-apps/`**, where people get the app to rate shows. It's one link, like each score disc.
5. **Edit screen:** a small read-only "Viewer Score" box in the sidebar. It isn't an ACF field, so saving a show can't overwrite what the weekly pull wrote.
6. **Only Editors and Administrators see that box.** Data Editors don't.

## Design

### The pure part: `LWTV\Grading\Viewer_Score`

`plugins/lwtv-plugin/php/grading/class-viewer-score.php`. No WordPress calls apart from the shimmed `_n()` and `number_format_i18n()`, so it's unit-tested first.

- `word( float $average ): string`: the nearest face's word, Hate, Dislike, Meh, Like or Love. Halves round up, and the value is clamped to 1 to 5. That's the app's `vibeOf()`.
- `summary( $score, $votes ): ?array`: `null` unless the score is a number from 1 to 5 and the vote count is a whole number of at least 1. Otherwise it returns `word`, `average` (one decimal, e.g. `4.2`), `votes`, and `text`, "Like (4.2 / 5) · 312 ratings" ("1 rating" for one).
- `editor_rows( $score, $votes, $low, $high, $controversial, $min_votes ): array`: label and value pairs for the edit-screen box.
  - Score: "Like (4.2 / 5)", or "Not published: fewer than {min} ratings".
  - Ratings: the vote count, when there's a published score.
  - Low (Hate, Dislike) and High (Like, Love): the counts. A stores these for every listed show, even under the minimum.
  - Controversial: Yes or No.
  - A show with no viewer meta at all gets one row: "No viewer ratings yet."
- `EDITOR_CAP = 'edit_others_pages'`: Editors and Administrators have it and Data Editors don't. Every show capability is shared with Data Editors, so none of them works here. C swaps this for `lwtv_approve_viewer_score` when it adds that capability.
- `WEB_APPS_PATH = '/web-apps/'`, through `site_url()`, so staging links to staging.

### Show page

- The `Grading` component gets a template tag, `get_viewer_score( $show_id )`. It reads `lezshows_viewer_score` and `lezshows_viewer_votes` with `get_post_meta()` and returns `Viewer_Score::summary()`. It reads nothing else and makes no request.
- New theme template part `template-parts/partials/shows/viewer-score.php`, included by `card-worthit.php` straight after `display_scores()`.
- Markup: one `<a class="lwtv-viewer-score">` to `/web-apps/`, holding the popcorn icon (`aria-hidden`), the label "Viewer score" and either the summary text or "Not enough ratings yet". The link's accessible name is its visible text.
- The popcorn icon is the app's own SVG, inline: it's three paths, so it isn't worth a symbolicon.
- Styles go in `scss/_layout.scss` beside `.lwtv-scores`, centred like the discs.

### Edit screen

- `LWTV\CPTs\Shows\Viewer_Score_Box`, started from `CPTs\Shows` like `Custom_Columns`.
- On `add_meta_boxes_post_type_shows`, it adds the side box only if `current_user_can( Viewer_Score::EDITOR_CAP )`. The render callback checks again.
- It reads the five meta keys and the `lwtv_pwa_viewer_min_votes` option, and renders `Viewer_Score::editor_rows()` as a `widefat striped` table (core admin styles, no new CSS), with one note: "Updated by the Sunday pull. Only editors see this."
- No inputs and no save handler, so there's nothing to post and no nonce.

## Anti-goals

- **A render-time call to the PWA.** Pages read meta and nothing else.
- **The controversial flag, or the low/high counts, on a public page.** Only the box reads them.
- **Stars, hearts or faces for the viewer score.** Stars are the Gold/Silver/Bronze tiers and hearts mean Shows We Love.
- **Blending it into the LWTV score**, or putting it in a /100 disc.
- **Any change to `lezshows_the_score` or scoring code.**

## Testing

Unit, test-first, no WordPress (`tests/unit/Grading/ViewerScoreTest.php`):

- `word()`: 1 → Hate, 2.49 → Dislike, 2.5 → Meh, 4.2 → Like, 4.5 → Love, 0 and 7 clamped.
- `summary()`: a good pair; one rating ("1 rating"); a large count with a thousands separator; either value missing, empty, non-numeric, 0 or out of range → `null`; a string score from post meta ("4.25") is accepted.
- `editor_rows()`: published; unpublished with low/high; no meta at all; controversial Yes and No.

On a running site:

- A show with a score shows "Viewer score Like (4.2 / 5) · 312 ratings" under the discs, and the row links to `/web-apps/`.
- A show without one shows "Not enough ratings yet".
- An Editor sees the sidebar box. A Data Editor doesn't, and neither does a logged-out visitor on the public page.

## Open

- None for B. C adds the hold guard, the capability and the switch that makes the controversial flag public.
