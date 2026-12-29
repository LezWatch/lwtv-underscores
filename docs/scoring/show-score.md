# Show Score

How a show's LezWatch.TV score (`lezshows_the_score`) is built, stored and regenerated.

The score is the site's core data product. Change a weight here and every show's stored score is wrong until the whole corpus is recalculated (see [Regeneration](#regeneration)).

## Components

`Calculations::do_the_math()` in [`plugins/lwtv-plugin/php/cpts/shows/class-calculations.php`](../../plugins/lwtv-plugin/php/cpts/shows/class-calculations.php) averages four components with equal weight:

```
total = ( show_rating + tropes + alive + character ) / 4
```

| Component | Source | Range |
|---|---|---|
| Show rating | `Calculations::show_score()` → `Scoring\Show_Rating::score()` | −40 to 115, not clamped |
| Tropes | `Calculations::show_tropes_score()` → `Scoring\Show_Tropes::score()` | 0 to 100 |
| Alive ratio | `Calculations::show_character_score()` | 0 to 100 |
| Character score | `Calculations::count_queers_all_types()` → `Scoring\Character_Score::longevity()` | 0 up to (never reaching) 100 |

A null from any sub-calculation is logged to the `show-score` debug log and treated as 0, so the show still gets a score written.

### Show rating

[`scoring/class-show-rating.php`](../../plugins/lwtv-plugin/php/cpts/shows/scoring/class-show-rating.php). A sum of point tables:

| Input | Points |
|---|---|
| Realness + quality + screentime (`lezshows_*_rating`), each capped at 5 (`BASE_RATING_CAP`) | sum × 3 (`BASE_MULTIPLIER`), max 45 |
| Worth it (`lezshows_worthit_rating`) | Yes +10, Meh +5, No −10, TBD 0 |
| Star (`lez_stars` term, falling back to meta) | gold +20, silver +10, bronze +5, anti −15 |
| Trigger warning (`lez_triggers` term, falling back to `lezshows_triggerwarning`) | high −15, med −10, low −5 |
| Shows We Love (`lezshows_worthit_show_we_love` = `on`) | +40 |

Trigger warnings subtract points. The maximum is 115 (45 + 10 + 20 + 40, no trigger warning).

#### Trigger warnings

`Scoring\Trigger_Warning::normalize()` maps legacy aliases (`on` → `high`, `medium` → `med`) and returns `high`, `med`, `low` or `none`. Matching is exact-case on purpose. Case-folding would change stored scores for shows with legacy mixed-case trigger meta.

### Tropes

[`scoring/class-show-tropes.php`](../../plugins/lwtv-plugin/php/cpts/shows/scoring/class-show-tropes.php). The good/maybe/bad/ploy lists are passed in, and they're the same lists the statistics layer uses.

#### Where the categories come from

Since 8.3.0 each `lez_tropes` term stores its category in the **Trope Category** field (`lez_termsmeta_trope_category`). The value is `good`, `bad`, `maybe`, `ploy` or `na` (N/A), and N/A counts toward nothing.

- **Only administrators can change it.** Editors see it on the trope screen, but disabled. A save by a non-admin leaves it untouched, even if the value was posted by hand (`ACF::keep_trope_category()`).
- **Fallback.** A trope with no stored value uses its pre-8.3.0 category from `Trope_Categories::SEED`, or N/A if it isn't in the seed. Because of that, deploying the field changed no score, with one exception: the seed corrects two slugs from the old lists, which said `in-prison` and `background-queers`. No term has those, so In Prison (`prison`, Bad) and Background Queers (`background`, Ploy) never counted before 8.3.0. Counting them lowered the score of about 108 shows on lwtv.local, by 11.6 to 25 points. `wp lwtv migrate tropecategories [--dry-run]` writes the seed onto the terms and never overwrites a stored value.
- **Reading.** `CPTs\Shows\Trope_Category_Store::lists()` reads every trope's value in one query, resolves it with `Trope_Categories::resolve()`, and caches the map in the object cache (`lwtv_trope_category_map`) for up to a day. The cache is cleared when a trope is created, edited or deleted, or when the field changes. On production wp-cli doesn't share the web's Redis cache, so after changing a category from the CLI, flush the object cache from wp-admin. The app catalogue sends the same resolved category on each trope entry (#911; see [docs/architecture/app-api.md](../architecture/app-api.md#trope-categories)).
- **Changing a category rescores its shows on its own** (#909). `CPTs\Shows\Trope_Rescore` watches writes and deletes of the field's term meta, whether they come from the trope screen, ACF or WP-CLI. When the category it resolves to really changes (`Trope_Categories::changed()`), it queues one `lwtv_trope_rescore_task` for the term. That task (`Schedulers\Trope_Rescore_Task`) queues the normal per-show calculation task for every show tagged with the trope, in any status but trash. Writing a value that resolves to the same category queues nothing, so `wp lwtv migrate tropecategories` rescores nothing: it only writes the seed, which is what those tropes already resolved to. On the trope screen a notice says how many shows were queued; from WP-CLI it's logged instead. You don't need `wp lwtv calc --all` after changing a category.
- **Checking them.** **LezWatch.TV → Trope Categories** (`Admin_Menu\Trope_Categories_Page`, rows from the pure `Admin_Menu\Build\Trope_Category_Report`) lists every trope with its category, show count and whether the value is stored or comes from the seed. Category filter links show the total in each category. N/A tropes used by 50 or more shows (`GAP_THRESHOLD`) are flagged "Needs a category", except `none`. The page is read-only and open to anyone with `manage_categories`; the link to each trope reads "Edit" for administrators and "View" for everyone else (#910).
- The `dead-queers`, `happy-ending` and `none` slugs are special cases in the steps below, whatever their category.
- **Bury Your Queers is Bad, but untallied** (#910). `dead-queers` is in the seed's Bad list, so the label is honest for the statistics and the app. `Show_Tropes::UNTALLIED` keeps it out of step 3, because its penalty is the death multiplier in step 6. Tallying it as well would charge for the same death twice. The change moved no show score.


1. No tropes, or the `none` trope: 80 (`NO_TROPES_SCORE`).
2. Tropes, but none in any category: 70 (`UNCATEGORIZED_TROPES_SCORE`).
3. Otherwise, leaving out `Show_Tropes::UNTALLIED` (`dead-queers`): `( good + maybe − bad − ploy ) / categorised × 100`, or 0 if that numerator is not positive. If the show has `queer-for-ratings`, its Maybe tropes count as bad (`Show_Tropes::MAYBE_SPOILER`, #908). They stay categorised, so the denominator doesn't change.
4. Add 3 per `lez_intersections` term, up to 15.
5. Floor at 0.
6. If the show has the `dead-queers` trope and `lezshows_byq_override` is not set, multiply by 0.75 when it also has `happy-ending`, otherwise by 0.66.
7. Cap at 100.

### Alive ratio

`( characters − dead ) / characters × 100`, or 0 for a show with no characters.

"Dead" is decided per show by `Scoring\Death_Window::is_dead_for_show()`. A character with the `dead` cliché counts as dead for a show if their `lezchars_death_year` dates include either:

1. a death on or before the last year they appear in that show, or
2. an off-screen death during the show's run (on or before its finish year, or the current year while it is still airing), in a year when the character does not appear in a different show.

Anything else is not that show's death, so the show is not penalised: a death after the show ended, or one in a sequel or spin-off the character was appearing in that year (Sophie Deveraux died on *The Originals*, not *The Vampire Diaries*). Death dates are real-world air dates, and a death before a show started is dated to its first episode. With no usable death date, or no `appears` years, the character stays dead. With no usable finish year, only rule 1 applies. The same flag drives the alive ratio and the longevity `DEAD_FACTOR`. `lezshows_dead_count` is also written by `theme/class-show-characters.php` from the plain `dead` term, so the stored count can disagree with the score (#747).

### Character score

Longevity-weighted and saturating. See [character-score.md](character-score.md). It is asymptotic, so it never reaches 100.

## Clamped and uncapped meta

`do_the_math()` writes the total twice:

| Meta key | Value | Why |
|---|---|---|
| `lezshows_the_score_uncapped` | The raw average. It can go above 100 (theoretical max 103.75, because only the show rating is unclamped). Not exposed in REST. | Shows at the ceiling can still be ranked against each other. |
| `lezshows_the_score` | Clamped to 0 to 100. | Everything reads this: display, the stats SQL, `Grading`, of-the-day, the taxonomy queries. None of them should have to handle a 0 to 115 range. |

Keep new consumers on `lezshows_the_score` unless they specifically need to break ties at the top.

## Other meta written

| Meta key | Written by | Notes |
|---|---|---|
| `lezshows_char_count`, `lezshows_dead_count` | `show_character_score()` | Must stay two separate scalar meta fields. Merging them into an array breaks FacetWP. |
| `lezshows_queer_irl_count` | `show_character_score()` | Characters tagged `queer-irl` whose first-billed actor is actually queer (`Character_Score` field `queer_irl_scored`). Its only reader is the "actors" column of the Shows We Love comparison (`statistics/build/class-we-love.php`). |
| `lezshows_char_roles`, `lezshows_char_gender`, `lezshows_char_sexuality`, `lezshows_char_romantic` | `show_character_data()` | Per-show role and taxonomy tallies. |
| `lezshows_on_air` | `do_the_math()` | `yes` when the finish year is empty, `current`, or not yet passed. `Longevity::run_years_detail()` uses the same rule for "still airing". |

The key names returned by `count_queers()` (`count`, `dead`, `none`, `queer-irl`, `trans`, `trans-irl`, `score`) are public. Callers outside the class depend on them, so do not rename them.

`lezshows_score` and `lezshows_on_air_score` are only ever deleted, in the non-show branch of `do_the_math()`. Nothing writes or reads them.

## Memoisation and cache priming

- `count_queers_all_types()` is memoised per show in `Calculations::$counts_memo`, because `do_the_math()` reaches it twice: once through `count_queers()` and once through `show_character_score()`.
- `do_the_math()` calls `Show_Characters::flush_cache()` and `Calculations::flush_counts()` for the show before it starts, and calls `flush_counts()` again after `show_character_data()` rewrites `lezshows_char_roles` (which `Character_Score::gather()` reads). A long-running WP-CLI process must never score from data built before the change that triggered the recalculation.
- `prime_character_caches()` loads post meta and the `lez_cliches`, `lez_gender`, `lez_sexuality` and `lez_romantic` terms for all of a show's characters in batched queries before either character loop runs.
- `show_character_data()` builds the zero-filled taxonomy scaffold once per request (`$tax_scaffold`) and copies it for each show.

`wp lwtv calc --all` clears both memos wholesale every `BATCH` (50) posts; see `WP_CLI_LWTV_Calculate::free_memory()` in [`wp-cli/cli-calc.php`](../../plugins/lwtv-plugin/php/wp-cli/cli-calc.php). Wider caching rules are in [docs/architecture/caching.md](../architecture/caching.md).

## Third-party scores

After writing the score, `do_the_math()` calls `Grading::update_scores()`, which refreshes TMDB and TVMaze ratings into `lezshows_3rd_scores`. This runs only when the `lwtv_recalculate_third_party_scores` filter returns true (the default).

On a transient miss, each show makes a live `wp_remote_get()`. A corpus-wide sweep would fire thousands of unthrottled requests, well past TVMaze's documented 20 calls per 10 seconds, and the resulting 429 responses would be written into `lezshows_3rd_scores` as if they were data. So `wp lwtv calc --all` turns the filter off unless you pass `--with-third-party`. A change to our scoring does not affect their scores. See [docs/integrations/tvmaze.md](../integrations/tvmaze.md) for rate limits.

## Regeneration

The score lives in post meta, so a change to how it is calculated does nothing until the meta is rewritten. It is recalculated:

| Trigger | Path |
|---|---|
| Changing a trope's category | `Trope_Rescore` → `schedule_task( 'trope_rescore', $term_id )` → `Schedulers\Trope_Rescore_Task`, which queues the calculation task for each show with that trope |
| Saving a show, character or actor | `save_post_*` → `schedule_task( 'calculation', … )` → `Schedulers\Calculation_Task` (Action Scheduler), which also re-indexes the post in FacetWP |
| Recalculating a character | `CPTs\Characters\Calculations::do_the_math()` recalculates every show the character belongs to |
| Editor "Do the Math" button on the front end | `Theme\Do_Math::make( $post_id, true )` |
| WP-CLI, one post | `wp lwtv calc <post_id>` |
| WP-CLI, the whole corpus | `wp lwtv calc --all` (use `--dry-run` first, and `--offset` to resume) |

The daily cron (`wp lwtv generate cron daily`) does not recalculate show scores. After changing any scoring constant, run `wp lwtv calc --all`. Before that, run `wp lwtv score-preview` (read-only) to check the effect; see [calibration.md](calibration.md).

## Background

- [docs/plans/completed/show-score-longevity.md](../plans/completed/show-score-longevity.md) is the design plan and measurement log for the character-score rewrite. It is out of date: it says the model is switched off behind filters, but the model is live and those filters no longer exist.
- [docs/plans/completed/scoring-subfolder.md](../plans/completed/scoring-subfolder.md) covers the extraction into `cpts/shows/scoring/`.
