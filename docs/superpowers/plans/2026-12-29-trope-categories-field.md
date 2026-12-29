# Trope Categories Field Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move the good/maybe/bad/ploy trope lists from constants onto a `lez_termsmeta_trope_category` field on each `lez_tropes` term, editable only by administrators, with no show score changing.

**Architecture:** `Trope_Categories` becomes pure helpers plus today's lists as `SEED`. A glue class, `Trope_Category_Store`, reads term meta into a cached `slug => category` map. The scoring and coverage transforms take the resulting lists as a parameter. A missing stored value falls back to the seed, so scores are identical before and after seeding.

**Tech Stack:** PHP 8.1+, WordPress 6.5+, ACF Pro (local JSON in `plugins/lwtv-plugin/acf-json/`), PHPUnit (pure tests, no WP bootstrap), WP-CLI.

**Spec:** `docs/superpowers/specs/2026-12-29-trope-categories-field-design.md`

## Global Constraints

- Meta key `lez_termsmeta_trope_category`; ACF field key `field_lwtv_tropes_category`; taxonomy `lez_tropes`.
- Stored values exactly `good`, `bad`, `maybe`, `ploy`, `na`. Default `na`. Labels: Good, Bad, Maybe, Ploy, N/A.
- Only `manage_options` can change the value. Everyone else sees it disabled, and their saves keep the stored value.
- Slug special cases stay in code: `dead-queers`, `happy-ending`, `none`.
- No show score may change: `wp lwtv score-preview` must show zero deltas.
- Text domain is `lwtv-underscores`. Namespace `LWTV\`. Files are `class-*.php`.
- Never commit without the user's explicit approval in that turn. The user commits the whole change at the end, so skip the per-task commit steps unless told otherwise.

## Review Focus

1. **A trope that has never been saved through ACF** (no meta row) must use its seed category, not N/A. Otherwise every score moves.
2. **An editor saving a trope** (name, description, aliases) must not wipe or change the category, even though the disabled select posts nothing.
3. **A garbage stored value** (`'excellent'`, `'1'`) must count as `na`, not crash or leak into the lists.
4. **A stale cache after an admin changes a category** must not survive the term save. The next calc has to see the new value.
5. **Seeding run twice, or after an admin has set a value,** must not overwrite anything.

---

### Task 1: Pure category helpers

**Files:**
- Modify: `plugins/lwtv-plugin/php/cpts/shows/scoring/class-trope-categories.php`
- Test: `tests/unit/CPTs/TropeCategoriesTest.php` (new; bootstrap already requires the class)

**Interfaces:**
- Produces:
  - `const META_KEY = 'lez_termsmeta_trope_category'`, `const FIELD_KEY = 'field_lwtv_tropes_category'`
  - `const CATEGORIES = array( 'good', 'bad', 'maybe', 'ploy', 'na' )`, `const DEFAULT = 'na'`
  - `const SEED = array( 'good' => [...], 'maybe' => [...], 'bad' => [...], 'ploy' => [...] )`, holding today's four lists verbatim. Remove `GOOD`, `MAYBE`, `BAD` and `PLOY`.
  - `public static function resolve( array $stored ): array`, where `$stored` is `slug => raw meta value|null`. Returns `slug => category` for every slug given.
  - `public static function lists( array $map ): array` returns `[ 'good'=>string[], 'maybe'=>string[], 'bad'=>string[], 'ploy'=>string[] ]` (`na` dropped, slugs in input order).
  - `public static function category_for( string $slug, array $map ): string` returns the map value or `'na'`.

- [ ] **Step 1: Write failing tests**
  - `test_missing_value_uses_seed`: `resolve( [ 'happy-ending' => null, 'erasure' => '' ] )` → `[ 'happy-ending' => 'good', 'erasure' => 'ploy' ]`
  - `test_missing_value_not_in_seed_is_na`: `resolve( [ 'literary-inspired' => null ] )` → `[ 'literary-inspired' => 'na' ]`
  - `test_stored_value_wins_over_seed`: `resolve( [ 'happy-ending' => 'bad' ] )` → `[ 'happy-ending' => 'bad' ]`
  - `test_stored_na_wins_over_seed`: `resolve( [ 'subtext' => 'na' ] )` → `[ 'subtext' => 'na' ]`
  - `test_unknown_value_is_na`: `resolve( [ 'coming-out' => 'excellent' ] )` → `[ 'coming-out' => 'na' ]`
  - `test_lists_groups_and_drops_na`: `lists( [ 'a' => 'good', 'b' => 'na', 'c' => 'ploy', 'd' => 'good' ] )` → `[ 'good' => ['a','d'], 'maybe' => [], 'bad' => [], 'ploy' => ['c'] ]`
  - `test_seed_round_trips`: `lists( resolve( array_fill_keys( array_merge( ...array_values( Trope_Categories::SEED ) ), null ) ) )` === `Trope_Categories::SEED`
  - `test_category_for_unknown_slug_is_na`: `category_for( 'x', [] )` → `'na'`

- [ ] **Step 2: Run** `vendor/bin/phpunit --filter TropeCategoriesTest`. Expect FAIL: methods are undefined.
- [ ] **Step 3: Implement** the constants and methods above. Keep the class free of WordPress calls.
- [ ] **Step 4: Run** `vendor/bin/phpunit --filter TropeCategoriesTest`. Expect PASS. (ShowTropes and coverage tests will fail until Task 2. That's expected.)

### Task 2: Pass lists into the score and coverage transforms

**Files:**
- Modify: `plugins/lwtv-plugin/php/cpts/shows/scoring/class-show-tropes.php`
- Modify: `plugins/lwtv-plugin/php/statistics/build/class-trope-category-coverage.php`
- Test: `tests/unit/CPTs/ShowTropesTest.php`, `tests/unit/Statistics/TropeCategoryCoverageTest.php`

**Interfaces:**
- Consumes: `Trope_Categories::SEED` (the shape of `lists()`).
- Produces:
  - `Show_Tropes::score( array $trope_slugs, bool $death_override, int $intersection_count, array $lists ): float`
  - `Trope_Category_Coverage::count( array $object_terms, array $lists ): array`
  - `Trope_Category_Coverage::category_sets( array $object_terms, array $lists ): array`

- [ ] **Step 1: Update every existing call in both test files** to pass `Trope_Categories::SEED` as the new last argument. Add:
  - `test_lists_drive_the_tally`: `Show_Tropes::score( ['literary-inspired'], false, 0, [ 'good' => ['literary-inspired'], 'maybe' => [], 'bad' => [], 'ploy' => [] ] )` → `100.0`
  - `test_coverage_uses_given_lists`: `count( [ 1 => ['happy-ending'] ], [ 'good' => [], 'maybe' => [], 'bad' => ['happy-ending'], 'ploy' => [] ] )` → `bad` 1, `good` 0
- [ ] **Step 2: Run** `vendor/bin/phpunit --filter 'ShowTropesTest|TropeCategoryCoverageTest'`. Expect FAIL (an ArgumentCountError, or the new tests failing).
- [ ] **Step 3: Implement** by replacing the `Trope_Categories::GOOD/...` reads with `$lists['good'] ?? array()` and so on. Keep the `happy-ending`/`dead-queers`/`none` slug checks unchanged.
- [ ] **Step 4: Run** `vendor/bin/phpunit`. Expect the whole suite to PASS with existing expected values unchanged.

### Task 3: The ACF field, read-only for non-admins

**Files:**
- Modify: `plugins/lwtv-plugin/acf-json/group_lwtv_term_tropes.json` (add the select, bump `modified`). Rename the group title from "Terms - Trope Search" to "Terms - Tropes".
- Modify: `plugins/lwtv-plugin/php/plugins/class-acf.php`

**Interfaces:**
- Consumes: `Trope_Categories::FIELD_KEY`, `META_KEY`, `CATEGORIES`, `DEFAULT`.
- Produces: `ACF::lock_trope_category( $field )` and `ACF::keep_trope_category( $value, $post_id, $field )`.

- [ ] **Step 1: Add the field.** Type `select`, key `field_lwtv_tropes_category`, name `lez_termsmeta_trope_category`, label "Trope Category", choices `good: Good, bad: Bad, maybe: Maybe, ploy: Ploy, na: N/A`, `default_value: na`, `allow_null: 0`, `return_format: value`. Instructions: "How this trope counts toward the show score and the app. Only administrators can change it." Place it before Other Names.
- [ ] **Step 2: Hook the handlers.** Use `acf/prepare_field/key=field_lwtv_tropes_category` for `lock_trope_category`. For non-admins, set `$field['disabled'] = 1` and append " You can see this, but only administrators can change it." to the instructions. Use `acf/update_value/key=field_lwtv_tropes_category` for `keep_trope_category`. For non-admins, return the raw `get_term_meta( (int) str_replace( 'term_', '', $post_id ), Trope_Categories::META_KEY, true )`. When that's `''`, return `null` so no `na` row gets written over a seed fallback.
- [ ] **Step 3: Verify on lwtv.local** (see `reference_local_wpcli_setup`).
  - As an admin, the select is editable and saving `bad` stores `bad` (`wp term meta get <id> lez_termsmeta_trope_category`).
  - As an editor, the select is visible and disabled. Change the description and save: the description changes and the category doesn't.
  - As an editor, POST `acf[field_lwtv_tropes_category]=good` by hand from the browser console and save: the category is unchanged.
- [ ] **Step 4: Run** `composer lint && composer analyse`. Expect a clean run.

### Task 4: Category store and wiring

**Files:**
- Create: `plugins/lwtv-plugin/php/cpts/shows/class-trope-category-store.php` (`LWTV\CPTs\Shows\Trope_Category_Store`)
- Modify: `plugins/lwtv-plugin/php/cpts/class-shows.php` (add `new Trope_Category_Store();` beside the other `new` calls in `__construct`)
- Modify: `plugins/lwtv-plugin/php/cpts/shows/class-calculations.php:244-261`
- Modify: `plugins/lwtv-plugin/php/statistics/templates/shows/tropes.php:23,188` (and update the comment at lines 16-21)

**Interfaces:**
- Consumes: `Trope_Categories::resolve()`, `lists()`, `META_KEY`.
- Produces:
  - `Trope_Category_Store::map(): array` (`slug => category` for every `lez_tropes` term)
  - `Trope_Category_Store::lists(): array` (`Trope_Categories::lists( self::map() )`)
  - `Trope_Category_Store::flush(): void`
  - `const CACHE_KEY = 'lwtv_trope_category_map'`, `const CACHE_GROUP = 'lwtv'`

- [ ] **Step 1: Implement `map()`.** Do one `$wpdb` query over `term_taxonomy` and `terms`, LEFT JOIN `termmeta` on `META_KEY`, `taxonomy = 'lez_tropes'`, selecting slug and meta_value. Pass the result to `Trope_Categories::resolve()` and cache it in `wp_cache` (no expiry). The LEFT JOIN is what keeps terms without a meta row (Review Focus 1).
- [ ] **Step 2: Hook `flush()`** in the constructor on `created_lez_tropes`, `edited_lez_tropes`, `delete_lez_tropes`, and on `added_term_meta`, `updated_term_meta` and `deleted_term_meta` when the meta key is `META_KEY`.
- [ ] **Step 3: Wire the callers.** Pass `Trope_Category_Store::lists()` as the fourth argument in `show_tropes_score()`, and as the second argument to both `Trope_Category_Coverage` calls in `tropes.php`.
- [ ] **Step 4: Verify on lwtv.local.**
  - Run `wp lwtv score-preview` and expect zero score changes.
  - Check `wp eval 'print_r( LWTV\CPTs\Shows\Trope_Category_Store::lists() );'` matches `SEED`.
  - Set one trope to `bad` in wp-admin and re-run the `eval`: the trope moves (Review Focus 4).
  - Set it back, so the local data matches the seed again.
  - Load `/statistics/shows/?view=tropes`; it should render the same as before.
- [ ] **Step 5: Run** `vendor/bin/phpunit && composer lint && composer analyse`.

### Task 5: Seed migration

**Files:**
- Modify: `plugins/lwtv-plugin/php/wp-cli/cli-migrate.php` (new type `tropecategories` in `run_migrator()`, a `migrate_tropecategories()` method, and an EXAMPLES entry)

A deviation from the spec, noted: the spec named `wp lwtv tropes seed-categories`. The existing `wp lwtv migrate <type> [--dry-run]` already fits, so this uses `wp lwtv migrate tropecategories`.

**Interfaces:**
- Consumes: `Trope_Categories::SEED`, `FIELD_KEY`, `META_KEY`; `Trope_Category_Store::flush()`.

- [ ] **Step 1: Implement.** For each slug in `SEED`, look the term up with `get_term_by( 'slug', $slug, 'lez_tropes' )`:
  - missing term: report it as "not found"
  - stored meta not `''`: report "kept <value>"
  - otherwise: unless `--dry-run`, run `update_field( Trope_Categories::FIELD_KEY, $category, 'term_' . $term_id )`, then report "set <category>"

  Using `update_field` with the constant means no literal meta write, so `Meta_Registry` needs no entry. The ACF JSON documents the field. When done, call `flush()` and print a table with `--format`.
- [ ] **Step 2: Verify on lwtv.local.**
  - `wp lwtv migrate tropecategories --dry-run` lists 15 "set" rows and writes nothing.
  - Run it for real, then `wp lwtv score-preview` shows zero changes.
  - Re-run it: every row says "kept" (Review Focus 5).
- [ ] **Step 3: Run** `composer lint && composer analyse`.

### Task 6: Docs

**Files:**
- Modify: `docs/scoring/show-score.md` (where categories come from, admin-only, seed fallback, `wp lwtv migrate tropecategories`)
- Regenerate: data-architecture docs via `wp lwtv docs data-architecture` (check the new field appears under `lez_tropes`)
- Modify: `CLAUDE.md` only if it names the constants (it doesn't today; skip if so)

- [ ] **Step 1: Update** the docs. **Step 2: Run** the full check: `vendor/bin/phpunit && composer lint && composer analyse`. Expect all to pass.
- [ ] **Step 3: Release checklist note** for the PR body: "Post-deploy: `wp lwtv migrate tropecategories` on staging, then prod. Optional, because scores don't depend on it."
