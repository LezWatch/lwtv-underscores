# Meilisearch Index Settings in wp-admin Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move each index's ranking rules, searchable/filterable/sortable fields and stop words out of `config/{type}.json` into PHP defaults, and let admins override them per index from Search → Settings → "Ranking & fields", applied by an Apply job (issue #768, folding in #770, #771, #772).

**Architecture:** Two phases. **Phase A (Tasks 1–4)** is a pure refactor: a `Build\Index_Defaults` class holds today's values, the seven JSON readers switch to it, the five JSON files are deleted, and `wp lwtv meili status` on lwtv.local proves nothing a live index sees has changed. **Phase B (Tasks 5–13)** adds the overrides: document field lists with private fields, pure `Build\Index_Overrides` (validate / merge / customised / stale), an `Index_Settings_Store` option merged into `Reindexer::settings_payload()`, a REST route, a React tab, and Status/CLI reporting. Every piece of logic is in `build/` and test-first; WordPress glue stays thin and copies the Typo tolerance pattern (`Typo_Store`, `Typo_Rest`, `TypoTab.js`).

**Tech Stack:** PHP 8.1+ (WordPress-Extra phpcs, PHPStan), PHPUnit pure-unit tests (no WP bootstrap), React via `@wordpress/scripts` (`@wordpress/api-fetch`, `@wordpress/components`), WP-CLI, Meilisearch v1.57 settings API.

**Spec:** `docs/superpowers/specs/2026-11-30-meilisearch-index-settings-design.md` (approved by Mika 2026-11-30; its decisions are not reopened here).

## Global Constraints

- Base branch `release/8.0.1`; work happens in this worktree's branch `claude/meili-index-settings-768-d7b068`.
- **No commits, pushes or merges** without Mika's explicit approval in that turn. Mika commits the whole change as one diff at the end, so tasks end with "stop, don't commit", never a `git commit`.
- PHP 8.1+, WordPress-Extra via `phpcs.xml.dist`, PHPStan via `composer analyse` (CI runs it). Run PHPStan as `TMPDIR=<scratchpad>/phpstan-tmp composer analyse` so parallel sessions don't corrupt its cache.
- Pure logic in `plugins/lwtv-plugin/php/meilisearch/build/`, test-first, PHPUnit, no WordPress loaded. Every new `build/` class gets a `require_once` in `tests/bootstrap.php` (next to the other Meilisearch lines, ~180–208).
- Pure classes that need JSON use `json_encode()` with `// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- pure class, no WordPress calls.`
- i18n text domain `'lwtv-underscores'`. `rem` font sizes. Check dark mode in any new SCSS.
- `nvm use` (Node 24) before any JS work; run `npm run fix:js` rather than hand-matching wp-prettier.
- Admins only: every REST route uses `manage_options` and the REST nonce, like `Typo_Rest`. No new capability.
- Editable keys, exactly: `searchableAttributes`, `rankingRules`, `filterableAttributes`, `sortableAttributes`, `stopWords`.
- Built-in ranking rules, exactly: `words`, `typo`, `proximity`, `attributeRank`, `sort`, `wordPosition`, `exactness`.
- Locked: `id` is always filterable (`REQUIRED_FILTERABLE = array( 'id' )`); `displayedAttributes` isn't editable; private fields (`other_names` on actors, `body` on content) are never filterable, sortable or a tie-breaker.
- Option `lwtv_meili_index_settings`, not autoloaded, shape `{ version: 1, indexes: { <type>: { <key>: { value, base } } } }`.
- Stop words use the Typo tab's exact-words limits (`Typo_Tolerance::WORDS_MAX`, `Typo_Tolerance::WORD_MAX`) and `Search_Rules::word()` normalisation.
- Write only to `local_*` Meilisearch indexes on lwtv.local. Never touch staging or production. Never print or log Meilisearch keys.
- Never `git stash`, `reset` or `checkout` in the main checkout (`/Users/ipstenu/Development/lezwatch/lwtv-underscores`, on `release/8.0.1`).
- Leave `plugins/lwtv-plugin/php/meilisearch/class-search-page.php.orig` alone (stray file on `release/8.0.1`; reported separately).
- Full gate before calling any task done: `vendor/bin/phpunit`, `composer lint`, PHPStan; plus `npm run lint:js`, `npm run lint:css`, `npm run build:workspace` for JS tasks; plus `npm run docs:structure:check` at the end.

## Review Focus

1. **Typo tolerance names a field the admin stops searching** (shows: `nations`, a *default* typo value, nothing stored). Expected: the field is dropped from `disableOnAttributes` in the payload, Apply succeeds, the Typo tab lists it as "not searchable any more". Today `Typo_Tolerance::effective()` returns the unfiltered defaults when nothing is stored, so this would send a non-searchable attribute. Test in Task 9.
2. **Resetting a key the index never had before** (admin adds sortable `score` to shows, then resets). Expected: the payload still sends `sortableAttributes: []`, so Meilisearch drops `score`; PATCH leaves unsent keys untouched. Handled by `Index_Defaults::for()` always returning all editable keys (Task 1); pinned by a merge test in Task 8.
3. **A stored option that no longer validates** (a field later removed from a document, a hand-edited option that's a list, a `value` that's a string, no `base`). Expected: that key alone falls back to the default, is reported as `invalid` on Status and in the CLI, and nothing throws. Test in Task 8.
4. **Malformed tie-breakers** (`score:DESC`, `score`, `:desc`, `score:desc:x`, ` score:desc`, `score:asc` next to `score:desc`, `Other_Names:desc`). Expected: each refused with an error on `rankingRules`; field names are exact-case. Test in Task 7.
5. **Saving a set equal to the default in another order** (characters filterable `["id","role"]` vs default `["role","id"]`). Expected: treated as the default, nothing stored, rail says "Using defaults". Ordered keys (`searchableAttributes`, `rankingRules`) compare in order. Test in Task 8.

---

## Phase A — move the defaults into PHP, change nothing

### Task 1: `Build\Index_Defaults` and the starter synonyms, pinned to the 8.0.1 JSON

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/build/class-index-defaults.php`
- Modify: `plugins/lwtv-plugin/php/meilisearch/build/class-search-rules.php` (add `STARTER`)
- Modify: `tests/bootstrap.php`
- Test: `tests/unit/Meilisearch/IndexDefaultsTest.php`

**Interfaces:**
- Produces:
  - `Index_Defaults::TYPES = array( 'shows', 'characters', 'actors', 'content' )`
  - `Index_Defaults::EDITABLE` = the five editable keys, in the order in Global Constraints.
  - `Index_Defaults::BUILT_IN_RULES` = the seven built-ins, in that order.
  - `Index_Defaults::REQUIRED_FILTERABLE = array( 'id' )`
  - `Index_Defaults::for( string $type ): array<string, string[]>`. Keys: the five editable keys plus `displayedAttributes`. Throws `\InvalidArgumentException` for an unknown type.
  - `Search_Rules::STARTER`: the `{ two_way, one_way }` array from `synonyms-starter.json`.

- [ ] **Step 1: Write the failing pin test.** `IndexDefaultsTest::test_matches_the_8_0_1_json()` has one data-provider row per type. The expected arrays are literals copied from `config/{type}.json` on `release/8.0.1` (searchable, ranking, filterable, stop words, and displayed and sortable where the file has them). Each row asserts `assertSame( $json_value, Index_Defaults::for( $type )[ $key ] )` for every key that file has. Key order inside lists must match too.
- [ ] **Step 2: Add the test for keys the JSON leaves out.** `test_missing_keys_are_meilisearch_defaults()`: for each key a file lacked, `for()` returns Meilisearch's own default. That's `displayedAttributes === array( '*' )` for shows and characters, `sortableAttributes === array()` for shows, characters and actors, and `stopWords === array()` for content. Explain why in a comment: every editable key is always sent, so resetting a key really resets it on the server (Review Focus 2). It equals what the server already holds, so `status` still matches.
- [ ] **Step 3: Add more tests.**
  - `test_every_type_has_every_key()`.
  - `test_unknown_type_throws()`.
  - `test_starter_synonyms_match_the_8_0_1_json()`: literal copy of `synonyms-starter.json`, `assertSame` against `Search_Rules::STARTER`.
  - `test_starter_is_normalized_and_clean()`: the body of today's `SearchRulesTest::test_starter_list_is_valid`, with stop words taken from `Index_Defaults::for()` across `TYPES` instead of globbing JSON. Keep the 4 two-way groups, the 12 one-way rules and the kdrama → south korea assertion.
- [ ] **Step 4: Run them and watch them fail.** `vendor/bin/phpunit --filter IndexDefaults` should fail with "Class … Index_Defaults not found".
- [ ] **Step 5: Implement.** Write `Index_Defaults` with the values as private constants per type, and `for()` returning them. Add `Search_Rules::STARTER`. Add the bootstrap `require_once`.
- [ ] **Step 6: Run the tests again.** `vendor/bin/phpunit --filter 'IndexDefaults|SearchRules'` should pass.
- [ ] **Step 7: Stop.** Don't commit.

### Task 2: Switch the seven readers to `Index_Defaults`

**Files:**
- Modify: `plugins/lwtv-plugin/php/meilisearch/class-reindexer.php:167-185` (`settings_payload`)
- Modify: `plugins/lwtv-plugin/php/meilisearch/class-typo-store.php:31-41` (`searchable`)
- Modify: `plugins/lwtv-plugin/php/meilisearch/class-search-rules-store.php:84-103` (`stop_words`)
- Modify: `plugins/lwtv-plugin/php/meilisearch/class-compare-page.php:240-248` (`displayed`)
- Modify: `plugins/lwtv-plugin/php/meilisearch/class-search-settings-rest.php:350-356` (drift)
- Modify: `plugins/lwtv-plugin/php/meilisearch/class-search-rules-rest.php:263-275` (`starter`)
- Modify: `plugins/lwtv-plugin/php/wp-cli/cli-meili.php:401, 509-522` (`repo_settings`)
- Modify: `plugins/lwtv-plugin/php/meilisearch/build/class-index-settings.php` (delete `path()`, `load()`, `REQUIRED`; keep `PRIMARY_KEY`, `displayed()`)
- Modify: `plugins/lwtv-plugin/php/meilisearch/abstract-index.php:115-122` (delete `settings_path()`)
- Modify: `tests/unit/Meilisearch/IndexSettingsTest.php`, `tests/unit/Meilisearch/SearchRulesTest.php`

**Interfaces:**
- Consumes: `Index_Defaults::for()`, `Search_Rules::STARTER` (Task 1).
- Produces: no new names. After this task nothing calls `Index_Settings::load/path` or `settings_path()`.

- [ ] **Step 1: Update the tests first.** In `IndexSettingsTest`, delete the four `test_*_file_loads` tests (Task 1's pin test replaces them), `test_bad_json_throws` and `test_missing_searchable_throws`. `test_displayed_actors_file_hides_other_names` reads `Index_Defaults::for( 'actors' )`, and gets a content sibling for `body`. In `SearchRulesTest`, delete `test_starter_list_is_valid` (moved in Task 1).
- [ ] **Step 2: Switch each reader to `Index_Defaults::for( $index->type() )`.**
  - Keep each existing `catch ( \InvalidArgumentException )`, because `for()` throws for an unknown type.
  - `Search_Rules_Rest::starter()` returns `Search_Rules::normalize( Search_Rules::STARTER, array() )['synonyms']`.
  - In `cli-meili.php`, rename `repo_settings()` to `defaults()` and keep the `\WP_CLI::error` on a throw.
  - `Search_Settings_Rest`'s catch label becomes `'defaults'`.
- [ ] **Step 3: Delete the dead code.** Remove `Index_Settings::path()`, `load()` and `REQUIRED`, and `Abstract_Index::settings_path()`. Then `grep -rn "settings_path\|Index_Settings::load\|Index_Settings::path\|synonyms-starter" plugins tests` should print nothing.
- [ ] **Step 4: Run the gate.** `vendor/bin/phpunit && composer lint && TMPDIR=… composer analyse` should be all green.
- [ ] **Step 5: Stop.** Don't commit.

### Task 3: Delete the JSON files and fix the words that described them

**Files:**
- Delete: `plugins/lwtv-plugin/php/meilisearch/config/{shows,characters,actors,content,synonyms-starter}.json` and the `config/` directory.
- Modify: user-facing strings and docblocks that say "repo file" or "repo settings file":
  - `cli-meili.php:105-111` ("Settings match the repo file." → "Settings match the defaults.", and so on);
  - `class-settings-drift.php` docblocks;
  - `class-reindexer.php` docblock;
  - `admin/src/settings/StatusTab.js` drift copy, if it says "repo".
- Modify: `docs/architecture/meilisearch.md` "Index settings" section. This is a short interim edit; Task 13 rewrites it.

- [ ] **Step 1: Delete the files.** `git rm -r plugins/lwtv-plugin/php/meilisearch/config`. This only stages a deletion; it isn't a commit.
- [ ] **Step 2: Check nothing still points at them.** `grep -rn "config/\(shows\|characters\|actors\|content\)\.json\|synonyms-starter\|repo file" plugins inc docs/architecture docs/runbooks _build_scripts` should only show what this task is about to edit.
- [ ] **Step 3: Fix the copy and run the gate.** `vendor/bin/phpunit && composer lint && TMPDIR=… composer analyse`, then `nvm use && npm run lint:js && npm run build:workspace` should be all green.
- [ ] **Step 4: Stop.** Don't commit.

### Task 4: Live proof on lwtv.local that nothing changed (gate for Phase B)

lwtv.local's theme symlink points at the main checkout, not this worktree. This task needs one of the following, and **Mika chooses which before it runs**:
- **(a) Merge.** Mika approves merging Phase A into `release/8.0.1` in the main checkout.
- **(b) Side-by-side test theme**, as in the 7.5.0 sessions.
  - Add a symlink `wp-content/themes/lwtv-768`, pointing at this worktree. Copy in the gitignored `plugins/lwtv-plugin/php/blocks/build/`, and run `composer install` in `plugins/lwtv-plugin`.
  - Add a temporary mu-plugin `lwtv-768-test-theme.php` that filters `pre_option_stylesheet`, `pre_option_template` and `pre_option_theme_mods_lwtv-768`. It does that only when the cookie `lwtv_test_theme=lwtv-768` is set, or for WP-CLI when `getenv( 'LWTV_TEST_THEME' ) === 'lwtv-768'`.
  - Remove all of it at the end of the work.

`lwtv-811` belongs to another lane; don't reuse it.

**Files:** none in the repo. Notes go in the shared notes folder (`meilisearch-index-settings.md`).

- [ ] **Step 1: Capture the before payload from the main checkout** (8.0.1 code), using the socket-override `wp` command from the local wp-cli memory:
  `wp eval-file <scratchpad>/dump-payload.php > <scratchpad>/payload-before.jsonl`
  The script builds `Indexes`, `Search_Rules_Store`, `Typo_Store` and `Reindexer` the way `cli-meili.php` `boot()` (~449-462) does, then prints one `wp_json_encode( [ $type => $reindexer->settings_payload( $index ) ] )` line per index. Keep the script outside the repo. The payload carries no keys. **Expected:** four lines, written to the scratchpad only.
- [ ] **Step 2: Capture the after payload.** Run the same command against the Phase A code, using whichever route Mika chose above. Write it to `payload-after.jsonl`.
- [ ] **Step 3: Diff the two.** A small `php -r` script decodes both files and removes the keys that Task 1 Step 2 added at Meilisearch defaults from the after file. **Expected:** the two decoded payloads are identical, key for key and in the same order.
- [ ] **Step 4: Run** `wp lwtv meili status --type=all`. **Expected:** "Settings match the defaults." and "Synonyms match the Search Rules page." for every index, with no typo warning. This is read-only, and nothing is applied.
- [ ] **Step 5: Record and stop.** Write the results in the notes file. If anything differs, stop and report it before Phase B. Don't commit.

---

## Phase B — admin overrides

### Task 5: Document `FIELDS` and `PRIVATE`, exposed through `Index_Defaults`

**Files:**
- Modify: `build/class-show-document.php`, `build/class-character-document.php`, `build/class-actor-document.php`, `build/class-content-document.php`
- Modify: `build/class-index-defaults.php`
- Test: `tests/unit/Meilisearch/{Show,Character,Actor,Content}DocumentTest.php`, `tests/unit/Meilisearch/IndexDefaultsTest.php`

**Interfaces:**
- Produces:
  - `Show_Document::FIELDS`: the keys `build()` returns, in that order. That's `id, name, qualifier, alt_names, characters, character_count, actors, years, worth_it, worth_it_rank, score, stations, nations, url, thumb`. Confirm the order against `build()`.
  - `Character_Document::FIELDS`: `id, name, shows, actors, role, role_rank, url, thumb`.
  - `Actor_Document::FIELDS`: `id, name, other_names, characters, shows, years, bio, queer, character_count, url, thumb`.
  - `Content_Document::FIELDS`: `id, type, type_rank, title, excerpt, body, categories, tags, date, url, thumb`.
  - `PRIVATE`: `array()` on Show and Character, `array( 'other_names' )` on Actor, `array( 'body' )` on Content.
  - `Index_Defaults::fields( string $type ): string[]` and `Index_Defaults::private_fields( string $type ): string[]`. Both throw for an unknown type.

- [ ] **Step 1: Write the failing tests.**
  - Each document test gets `test_keys_match_fields()`. It builds the sample document the test already uses and asserts `assertSame( Xxx_Document::FIELDS, array_keys( $doc ) )`.
  - `IndexDefaultsTest` gets three tests, each looping over every type:
    - `test_defaults_only_name_known_fields()`: every searchable, filterable and sortable entry, and every tie-breaker's field, is in `fields()`;
    - `test_defaults_never_expose_private_fields()`: none of `private_fields()` is in filterable, sortable, a tie-breaker or displayed (unless displayed is `*`; then assert the type has no private fields);
    - `test_id_is_filterable()`.
- [ ] **Step 2: Run them and watch them fail.** They fail because the constants are undefined.
- [ ] **Step 3: Implement.** Add the constants, then have `fields()` and `private_fields()` map type to document class.
- [ ] **Step 4: Run the tests again.** `vendor/bin/phpunit --filter 'Document|IndexDefaults'` should pass.
- [ ] **Step 5: Stop.** Don't commit.

Shows and characters show `*`, and they have no private fields, so the `*` branch holds. If a private field is ever added to them, the test forces an explicit displayed list.

### Task 6: Front-end result fields move to PHP

**Files:**
- Modify: `plugins/lwtv-plugin/php/meilisearch/build/class-modal-config.php` (add `RESULT_FIELDS`; `build()` adds `'fields'` to each tab)
- Modify: `inc/js/meili-search.js:15-30, 723, 1011` (delete the `FIELDS` map and read `t.fields`)
- Test: `tests/unit/Meilisearch/ModalConfigTest.php`

**Interfaces:**
- Produces:
  - `Modal_Config::RESULT_FIELDS` has the exact values of today's JS map:
    - `shows`: `id, name, qualifier, years, characters, character_count, alt_names, url, thumb`
    - `characters`: `id, name, shows, actors, url, thumb`
    - `actors`: `id, name, characters, character_count, url, thumb`
    - `content`: `id, type, title, date, url, thumb`
  - Each tab in `build()['tabs']` gains `'fields' => string[]`.

- [ ] **Step 1: Write the failing tests.**
  - `test_tabs_carry_result_fields()` asserts the `fields` array on a built tab.
  - `test_result_fields_are_displayed()` takes each type and asserts every `RESULT_FIELDS[ $type ]` entry is in `Index_Defaults::fields( $type )`. When the defaults' `displayedAttributes` isn't `*`, it also asserts each entry is in that list.
  - `test_result_fields_never_private()`.
- [ ] **Step 2: Run them and watch them fail.**
- [ ] **Step 3: Implement the PHP side.** Then change `meili-search.js` to `attributesToRetrieve: t.fields`, with no fallback map. `Modal_Config::build()` always sets it.
- [ ] **Step 4: Run** `vendor/bin/phpunit --filter ModalConfig` and `nvm use && npm run lint:js`. Both should pass.
- [ ] **Step 5: Stop.** Don't commit.

### Task 7: `Build\Index_Overrides::validate()`

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/build/class-index-overrides.php`
- Modify: `tests/bootstrap.php`
- Test: `tests/unit/Meilisearch/IndexOverridesTest.php`

**Interfaces:**
- Consumes: `Index_Defaults::{EDITABLE, BUILT_IN_RULES, REQUIRED_FILTERABLE, private_fields}`, `Search_Rules::word()`, `Typo_Tolerance::{WORDS_MAX, WORD_MAX}`.
- Produces:
  - `Index_Overrides::validate( string $type, mixed $input, array $fields, array $defaults ): array{values: array<string, string[]>, errors: array<string, string>}`.
    - `$input` is an object holding any subset of `EDITABLE`. Unknown keys are ignored.
    - Any error means `values` is `array()`. Error messages are English and keyed by setting, as `Typo_Tolerance` does.
    - `$defaults` is accepted so a later rule can compare against it; validate itself doesn't read it.
  - `Index_Overrides::TIE_BREAKER = '/^([A-Za-z0-9_]+):(asc|desc)$/'`.

Rules, per key:
- `searchableAttributes`: a non-empty list of strings, each in `$fields`, no duplicates. Order is kept, and private fields are allowed.
- `rankingRules`:
  - a non-empty list;
  - each entry is a built-in or matches `TIE_BREAKER`, with its field in `$fields` and not private;
  - no entry twice, and no field used by two tie-breakers.
- `filterableAttributes`: a list of strings in `$fields`, not private, no duplicates, and it **must contain `id`**. It's refused without `id`, never repaired.
- `sortableAttributes`: a list of strings in `$fields`, not private, no duplicates. Empty is fine.
- `stopWords`: normalised with `Search_Rules::word()`, empties dropped, de-duplicated, at most `WORDS_MAX` words of at most `WORD_MAX` characters each. Empty is fine.
- Not an object (a list, a scalar): the error goes on `settings`.

- [ ] **Step 1: Write the failing tests.** `$fields` is `Index_Defaults::fields()`, so the tests run against the real documents.
  - `test_accepts_the_defaults()` loops over every type.
  - `test_refuses_unknown_searchable_field()`, `test_refuses_empty_searchable()`, `test_refuses_duplicate_searchable()`.
  - `test_allows_private_field_searchable()`: actors `other_names`.
  - `test_refuses_unknown_built_in()`: `attribute`, which was renamed in Meilisearch v1.x.
  - `test_refuses_duplicate_rule()`.
  - `test_refuses_malformed_tie_breakers()` uses a data provider with every string from Review Focus 4.
  - `test_refuses_two_tie_breakers_on_one_field()`.
  - `test_refuses_private_tie_breaker()`: actors `other_names:desc` and content `body:asc`.
  - `test_refuses_private_filterable()`: actors `other_names`, content `body`.
  - `test_refuses_private_sortable()`.
  - `test_refuses_filterable_without_id()`: it asserts the error, and that `values` is empty.
  - `test_allows_empty_sortable_and_stop_words()`.
  - `test_normalises_stop_words()`: `' The '` and `'the'` give `['the']`.
  - `test_refuses_too_many_or_too_long_stop_words()`.
  - `test_refuses_non_object_input()`.
  - `test_ignores_unknown_keys()`.
  - `test_reports_every_bad_key_at_once()`.
- [ ] **Step 2: Run them and watch them fail.** `vendor/bin/phpunit --filter IndexOverrides` fails because the class isn't found.
- [ ] **Step 3: Implement `validate()`.** Use one private checker per key, returning `string[]|null`. Then add the bootstrap line.
- [ ] **Step 4: Run them again.** They should pass.
- [ ] **Step 5: Stop.** Don't commit.

### Task 8: `Index_Overrides` merge, customised, stale, fingerprint, effective

**Files:**
- Modify: `build/class-index-overrides.php`
- Test: `tests/unit/Meilisearch/IndexOverridesTest.php`

**Interfaces:**
- Produces:
  - `Index_Overrides::SETS = array( 'filterableAttributes', 'sortableAttributes', 'stopWords' )`. These compare order-free; the other two editable keys compare in order.
  - `Index_Overrides::LABELS`: English labels for the CLI, keyed by setting. `searchableAttributes` is "searchable fields", `rankingRules` "ranking", `filterableAttributes` "filterable fields", `sortableAttributes` "sortable fields", `stopWords` "stop words".
  - `fingerprint( string $key, array $value ): string`. It's the sha1 of `json_encode()` of the value, with SETS sorted first.
  - `same( string $key, array $a, array $b ): bool`. Two values are the same when their fingerprints are.
  - `merge( array $defaults, array $overrides ): array`. Here `$overrides` maps key to value, with no `base`. Each present key replaces the default whole. Every key of `$defaults` is kept, so all editable keys are always sent.
  - `customised( array $defaults, array $overrides ): string[]`. These are the keys, in `EDITABLE` order, whose value isn't `same()` as the default.
  - `stale( array $defaults, array $stored ): string[]`. These are the keys whose stored `base` isn't `fingerprint( key, defaults[key] )`, or which have no `base` at all.
  - `effective( string $type, mixed $stored, array $fields, array $defaults ): array{overrides: array<string, string[]>, stored: array<string, array{value: string[], base: string}>, invalid: string[]}`.
    - It validates each stored key on its own.
    - A key that fails, or isn't shaped `{value: list, base: string}`, goes in `invalid` and is left out of `overrides`.
    - A missing `base` isn't invalid; `stale()` reports it.
    - A non-array `$stored` gives an empty result.
  - `to_store( array $defaults, array $values ): array<string, array{value, base}>`. It drops keys that are `same()` as the default, and stamps `base = fingerprint( key, defaults[key] )` on the rest.

- [ ] **Step 1: Write the failing tests.**
  - `test_merge_replaces_whole_key_and_keeps_the_rest()`.
  - `test_merge_with_no_overrides_is_the_defaults()`.
  - `test_reset_sends_empty_sortable()`: merging `{}` over the shows defaults still carries `sortableAttributes => []` (Review Focus 2).
  - `test_customised_lists_changed_keys_in_order()`.
  - `test_sets_compare_without_order()`: characters filterable `['id','role']` isn't customised, and `to_store()` drops it (Review Focus 5).
  - `test_ordered_keys_compare_with_order()`: swapping two searchable fields counts as customised.
  - `test_stale_unchanged_default()`, `test_stale_changed_default()` and `test_stale_missing_base()` are the three cases the spec names.
  - `test_new_document_field_makes_searchable_stale()`. It fingerprints a default, then adds a field to the default list, and the key goes stale.
  - `test_effective_drops_invalid_key_only()`. Its stored value has bad `searchableAttributes` (a field not in `$fields`) and good `stopWords`: `invalid` is `['searchableAttributes']` and stop words still apply (Review Focus 3).
  - `test_effective_handles_garbage()`, with a data provider of `null`, `'x'`, `[1, 2]`, `['stopWords' => 'the']` and `['stopWords' => ['value' => 'the']]`.
  - `test_to_store_stamps_base()`.
- [ ] **Step 2: Run them and watch them fail.**
- [ ] **Step 3: Implement.** If the class goes past about 400 lines, splitting it is the builder's call (spec, "Left to the builder"). Any split has to keep these public names.
- [ ] **Step 4: Run them again.** `vendor/bin/phpunit --filter IndexOverrides` should pass.
- [ ] **Step 5: Stop.** Don't commit.

### Task 9: `Index_Settings_Store` wired into every reader, plus the typo link

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/class-index-settings-store.php`
- Modify:
  - `build/class-typo-tolerance.php` (`effective()`: filter the default `disableOnAttributes` too)
  - `class-typo-store.php` (`searchable()` reads the merged list)
  - `class-search-rules-store.php` (`stop_words()` reads the merged lists)
  - `class-reindexer.php` (`settings_payload()` merges the overrides)
  - `class-search-settings-rest.php` and `cli-meili.php` (drift compares against the merged settings)
  - `class-meilisearch.php:40-59` (construction order)
- Test: `tests/unit/Meilisearch/TypoToleranceTest.php`

**Interfaces:**
- Consumes: Task 7–8 `Index_Overrides`, Task 1/5 `Index_Defaults`.
- Produces: `Index_Settings_Store` with:
  - `OPTION = 'lwtv_meili_index_settings'`, `VERSION = 1`
  - `defaults( Index $index ): array`, which is `Index_Defaults::for( type )`
  - `state( Index $index ): array{settings: array, overrides: array, customised: string[], stale: string[], invalid: string[]}`. `settings` is the merged result. `stale` is limited to keys that are both stored and valid.
  - `settings( Index $index ): array`, which is `state()['settings']`
  - `save( Index $index, mixed $input ): array{values: array, errors: array<string, string>}`. It validates, then calls `to_store()`, writes, and unsets an empty type.
  - `keep( Index $index, string $key ): void`. This is "Keep mine": it re-stamps that key's `base` with the current fingerprint.
  - `reset( string $type, ?string $key = null ): void`. With a key it resets that one setting; without, all of them.
  - private `indexes()` / `write()`, the same as `Typo_Store`'s. `write()` deletes the option when it's empty, and saves with autoload `false`.
- Changed constructors:
  - `Typo_Store( Index_Settings_Store $settings )`
  - `Search_Rules_Store( Indexes $indexes, Client $client, Index_Settings_Store $settings )`
  - `Reindexer( Client $client, Search_Rules_Store $rules, Typo_Store $typo, Index_Settings_Store $settings )`. Update every `new` call (`class-meilisearch.php`, `cli-meili.php` `boot()`, and any others `grep -rn "new Reindexer\|new Typo_Store\|new Search_Rules_Store"` finds).

- [ ] **Step 1: Write the failing typo test.** Add `TypoToleranceTest::test_effective_filters_default_attributes()`. Call `Typo_Tolerance::effective( 'shows', null, $searchable_without_nations )` and assert `values['disableOnAttributes'] === []` and `removed === ['nations']` (Review Focus 1). Add `test_effective_keeps_default_attributes_when_searchable()` as the companion.
- [ ] **Step 2: Run it and watch it fail.** Then change `effective()` so the null path filters `defaults()['disableOnAttributes']` the same way the stored path does. Run `--filter TypoTolerance` again; it should pass.
- [ ] **Step 3: Implement `Index_Settings_Store`.** Then wire it:
  - `settings_payload()` starts from `$this->settings->settings( $index )`;
  - `Typo_Store::searchable()` is `settings()['searchableAttributes']`;
  - `Search_Rules_Store::stop_words()` unions `settings()['stopWords']` over the indexes;
  - `Search_Settings_Rest` and the CLI pass `settings()` to `Settings_Drift::differs()`, and the CLI's `defaults()` helper becomes `settings()`.
  - `Compare_Page` and the CLI `$shown` keep reading `Index_Defaults::for()`, because displayed isn't editable.
- [ ] **Step 4: Check by hand.** In `wp shell` against the test theme, using `local_*` only:
  1. With nothing stored, `settings_payload()` equals Task 4's after payload.
  2. Save shows `searchableAttributes` without `nations`. The payload's `typoTolerance.disableOnAttributes` is `[]`.
  3. Reset. The option is gone (`get_option` returns `false`).
- [ ] **Step 5: Run the gate.** `vendor/bin/phpunit && composer lint && TMPDIR=… composer analyse` should be green.
- [ ] **Step 6: Stop.** Don't commit.

### Task 10: `Index_Settings_Rest`, with the apply-after-save logic shared

**Files:**
- Create: `plugins/lwtv-plugin/php/meilisearch/class-index-settings-rest.php`
- Modify: `class-index-jobs.php` (add `apply_now()` and its constants), `class-typo-rest.php` (use it), `class-meilisearch.php` (register the new route)

**Interfaces:**
- Produces:
  - `Index_Jobs::apply_now( Index $index ): array{applied: string, reason: string}`. This is the body of today's `Typo_Rest::applied()`, minus the response.
  - `Index_Jobs` constants `APPLY_STARTED = 'started'`, `APPLY_JOB_RUNNING = 'job_running'`, `APPLY_UNREACHABLE = 'unreachable'`, `APPLY_NOT_SET_UP = 'not_set_up'` and `APPLY_NOT_APPLIED = 'not_applied'`. `Typo_Rest`'s constants become aliases of these, so the JS is unchanged.
  - Routes under `lwtv/v1`:
    - `GET  /meili-settings/index-settings` returns `{ indexes: row[], limits: { words_max, word_max }, built_in: string[] }`.
    - `POST /meili-settings/index-settings` takes the body `{ type, settings }` and returns `{ index: row, applied, reason }`, or a 400 `lwtv_meili_index_settings_invalid` with `errors` keyed by setting.
    - `POST /meili-settings/index-settings/reset` takes `{ type, key? }` and returns the same as a save.
    - `POST /meili-settings/index-settings/keep` takes `{ type, key }`. It returns `{ index: row }` and doesn't apply anything, because the value doesn't change.
  - `row` is `{ type, label, settings, defaults, customised, stale, invalid, fields, private, required_filterable, is_default, job }`. `is_default` is `empty( customised )`, so the rail can reuse `RailItem`.

- [ ] **Step 1: Move the apply logic.** Move `Typo_Rest::applied()`'s decision tree into `Index_Jobs::apply_now()`, and point `Typo_Rest` at it. Run `vendor/bin/phpunit`; nothing pure should change.
- [ ] **Step 2: Implement `Index_Settings_Rest`.**
  - Copy `Typo_Rest`'s shape: `register()`, `routes()`, `allowed()`, `index_from()`, `row()`.
  - `translate()` turns each `Index_Overrides` error key into a translatable message: "Choose at least one field.", "Choose only this index's fields.", "Filtering on id can't be turned off: reindexing needs it to remove deleted posts.", "That field can't be used for filtering, sorting or tie-breaks.", "Each rule once, and one tie-break per field.", the stop-words message with WORDS_MAX/WORD_MAX, and "Send the settings as an object.".
  - An unknown `key` on reset or keep is a 400.
- [ ] **Step 3: Check by hand** with `curl -sk -b <admin cookie + lwtv_test_theme>` and a nonce from the settings page, against `local_*` indexes:
  - a GET returns four rows;
  - a POST of actors `filterableAttributes: ["id","other_names"]` gets a 400 with an error on `filterableAttributes`, and the option is unchanged;
  - a POST of `filterableAttributes: ["queer"]` gets a 400;
  - a valid stop-words change returns `applied: started`;
  - a request without a nonce gets a 401.
- [ ] **Step 4: Run the gate.** It should be green.
- [ ] **Step 5: Stop.** Don't commit.

### Task 11: The "Ranking & fields" tab

**Files:**
- Create:
  - `admin/src/settings/RankingTab.js` (the rail, load, poll and dirty tracking, copying `TypoTab.js`)
  - `admin/src/settings/RankingBlock.js` (one index's form)
  - `admin/src/settings/OrderedList.js` (move up/down, plus remove or switch on/off)
- Create: `admin/src/shared/IndexRail.js`. Move `RailItem` and `JobIcon` here from `TypoTab.js`, and import them in both tabs.
- Modify: `admin/src/settings/SettingsApp.js:91-120` (add the tab after Typo tolerance, `id: 'ranking'`); `admin/src/settings/style.scss`

**Interfaces:**
- Consumes: Task 10 routes and row shape; `WordChips`, `Tabs`, `usePoll`, `jobText`, `useAnnounce`.
- Produces: `RankingTab( { active, say } )`, the same props as `TypoTab`. It uses the URL param `ranking_index`.

Behaviour the implementer can't infer:
- The sections, in order:
  1. Searchable fields: an `OrderedList` with an on/off switch per row. Private fields carry a "searched, never shown" note.
  2. Ranking rules: an `OrderedList` with remove, and an "Add a tie-breaker" row holding a field select (fields minus private) and an asc/desc select.
  3. Filterable fields: checkboxes, minus private fields. `id` is checked and disabled, with the note "Needed to remove deleted posts".
  4. Sortable fields: checkboxes, minus private fields.
  5. Stop words: `WordChips`.
- Each section has its own "Reset to default". It sets the draft to `row.defaults[key]`, and saving then removes the stored key. The block also has "Reset all", which calls `/reset`.
- A stale section shows a notice saying the default changed since this was customised. The notice offers "Show the new default" (a two-column list of the current value next to the default), "Reset to default" and "Keep mine" (calls `/keep`).
- An invalid section shows "Your saved value no longer fits this index and isn't being used; it's back to the default."
- When the draft changes `filterableAttributes` or `sortableAttributes`, Save first opens a confirm: "Meilisearch will reprocess the whole index. Search keeps working, but changes take a few minutes to show." It offers Save and Cancel.
- Move up/down are real buttons, with `aria-label`s like "Move name up". The first row's "up" and the last row's "down" are disabled. Focus stays on the moved item's button, and `say()` announces the new position. There's no drag-and-drop.
- After a save the tab announces through `say()` and polls, the way `TypoTab` does.

- [ ] **Step 1: Extract `IndexRail.js`.** Then run `nvm use && npm run build:workspace` and check that the Typo tab looks the same in wp-admin, on the test theme.
- [ ] **Step 2: Build the three components and add the tab.**
- [ ] **Step 3: Run** `npm run fix:js && npm run lint:js && npm run lint:css && npm run build:workspace`. All should be clean.
- [ ] **Step 4: Check it in a browser** against the test theme, keyboard only:
  - move a field, add and remove a tie-breaker, change a stop word, save, watch the Apply job finish, then reset;
  - check that the private fields never appear in the tie-breaker, filterable or sortable lists for actors and content;
  - check the dark mode toggle in wp-admin, and that contrast is readable in both themes.
- [ ] **Step 5: Stop.** Don't commit.

### Task 12: Status tab and CLI report what's customised

**Files:**
- Modify: `class-search-settings-rest.php` (add `customised`, `stale` and `invalid` to each index row)
- Modify: `admin/src/settings/StatusTab.js` (around 456–490)
- Modify: `cli-meili.php` `status()`

**Interfaces:**
- Consumes: `Index_Settings_Store::state()`, `Index_Overrides::LABELS`.
- Produces: Status rows gain `customised: string[]`, `stale: string[]` and `invalid: string[]`, all holding setting keys.

- [ ] **Step 1: Add the fields to the REST row.**
- [ ] **Step 2: StatusTab.** Under each index it shows "Customised: ranking, stop words", using translated labels kept in a JS map of the same five keys. Each stale key gets "(default changed since)". An invalid key gets "saved value not in use". Each links to `?tab=ranking&ranking_index=<type>`.
- [ ] **Step 3: CLI.** After the drift lines, print `Customised: <labels>`, or `Customised: none`. Each stale key gets a `\WP_CLI::warning( '<label>: the default changed since this was customised. Review it in Search → Settings → Ranking & fields.' )`, and each invalid key a warning that the saved value isn't in use.
- [ ] **Step 4: Check it.** Run `wp lwtv meili status --type=all` on the test theme. With nothing stored it says `Customised: none` everywhere. Save one stop-word change and it says `Customised: stop words` on that index, then reset. The Status tab shows the same.
- [ ] **Step 5: Run the gate** with the JS lint and build. It should be green.
- [ ] **Step 6: Stop.** Don't commit.

### Task 13: Docs, full gate, live verification

**Files:**
- Modify: `docs/architecture/meilisearch.md`. Rewrite the "Index settings" section as "defaults in code, admin changes in the database". It covers the option shape, the private-field rule and why it exists, the fingerprint flag, and that `id` is locked.
- Modify: `docs/runbooks/meilisearch.md` (how to customise, reset and read the `status` lines), and `docs/plugin-structure.txt` (`npm run docs:structure`).

- [ ] **Step 1: Update the docs.** Then `npm run docs:structure:check` should pass.
- [ ] **Step 2: Run the full gate.** `vendor/bin/phpunit && composer lint && TMPDIR=… composer analyse && npm run lint:js && npm run lint:css && npm run build:workspace && npm run docs:structure:check` should be all green.
- [ ] **Step 3: Check live on lwtv.local with the defaults.** That's on the test theme, or after Mika approves a merge.
  - **Tie-breaks:**
    - "Skins": same-name shows ordered by Worth It, then score;
    - "Charmed": the same;
    - "Night Court": the same.
  - "Supergirl" ranks the show above its characters.
  - "kdrama" finds South Korean shows.
- [ ] **Step 4: Change and reset one setting of each kind.** For each of the five keys, on one index, make one change in the tab, let it apply, and confirm `status` shows `Customised: …` with settings matching. Then reset, and confirm `Customised: none` and the settings still match.
- [ ] **Step 5: Look at the leftovers.** `ls plugins/lwtv-plugin/php/meilisearch/config` should fail because the directory is gone. `status --type=all` should match everywhere.
- [ ] **Step 6: Clean up lwtv.local.** Remove the `lwtv-768` symlink, the mu-plugin and the test cookie, and leave the hand-over notes in the shared notes folder.
- [ ] **Step 7: Report to Mika for review.** Don't commit.
