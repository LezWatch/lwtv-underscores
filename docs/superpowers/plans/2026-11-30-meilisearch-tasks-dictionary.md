# Meilisearch task history and dictionary (#773) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a "recent search server tasks" drawer to Search → Settings → Status, and a small custom dictionary to Search → Rules that reaches all four indexes and the export/import file.

**Architecture:**
- Pure transforms in `meilisearch/build/` do the work: `Task_Rows` (task whitelisting), `Dictionary` (validation and comparison) and `Rules_Export` (the file shape).
- The existing stores, REST controllers and CLI call them.
- The dictionary is stored in the Search Rules option next to the synonyms. It reaches the indexes through the same `PATCH /indexes/{uid}/settings` the synonyms use, and also through `Reindexer::settings_payload()`. That way `settings`, `reindex`, Apply jobs, the drift check and `status` all see it.

**Tech Stack:** PHP 8.1+ (WordPress plugin, PSR-4 `LWTV\`), PHPUnit pure unit tests, React through `@wordpress/element` and `@wordpress/components` in the `admin/` workspace, and SCSS.

**Spec:** `docs/superpowers/specs/2026-11-30-meilisearch-tasks-dictionary-design.md`

Paths below are relative to `plugins/lwtv-plugin/php/meilisearch/` (written `M/`) unless they start with `tests/`, `docs/` or `plugins/`.

## Global Constraints

- Text domain `lwtv-underscores` for every user-facing string. Messages built in `build/` are English and not wrapped, because `build/` stays WordPress-free; this is the same ruling as `Search_Rules`.
- Use rem for font sizes. Dark mode must pass WCAG AA. Use the WP admin palette already used in `admin/src/settings/style.scss`.
- REST routes need `current_user_can( 'manage_options' )` and the standard REST nonce, which `@wordpress/api-fetch` sends.
- The indexing key and task `details` never reach the browser.
- Meilisearch writes go to `local_*` indexes only.
- Never commit, merge or push without Mika's approval in that same turn. Each task's "Commit" step means: **stop and ask**.
- Run `nvm use` (Node 24) before npm. Fix JS formatting with `npm run fix:js`.
- Limits: dictionary `MAX_TERMS = 100`, `MAX_LENGTH = 64` characters. Task drawer `LIMIT = 15`.
- Reprocess copy, verbatim: "Saving makes Meilisearch reprocess every index. Search keeps working, but changes take a few minutes to show."
- One-word warning, verbatim: "Already searched as one word, so the dictionary won't change it."

## Review Focus

1. **The search server is down** when the drawer loads. Expected: the drawer shows the error text, and the Status tab otherwise renders as usual. Test: `test_rows_of_a_non_array_response_are_empty` (Task 1), plus a live check (Task 3).
2. **A task from another prefix** (`staging_shows`, `local_nope`) appears in the response. Expected: it's never shown. Test: `test_tasks_of_other_indexes_are_dropped` (Task 1).
3. **An older export with no `dictionary` key.** Expected: the import keeps the current dictionary. Test: `test_parse_without_dictionary_returns_null_dictionary` (Task 5), and the store keeps the saved dictionary when given null (Task 6, live).
4. **Hostile or odd dictionary input:** non-strings, nested arrays, invalid UTF-8, 10,000 terms. Expected: they're dropped or rejected without blowing up, and nothing is saved past the limits. Tests: `test_non_strings_are_dropped`, `test_too_many_terms_is_an_error`, `test_a_huge_list_does_not_blow_up` (Task 4).
5. **The live dictionary order differs from the saved order.** Meilisearch returns sets sorted. Expected: no false "Dictionary differs". Test: `test_same_ignores_order_and_case_of_list` (Task 4).

---

### Task 1: `Build\Task_Rows` (pure)

**Files:**
- Create: `M/build/class-task-rows.php`
- Modify: `tests/bootstrap.php` (add `require_once` after `class-compare-search.php`)
- Test: `tests/unit/Meilisearch/TaskRowsTest.php`

**Interfaces:**
- Produces: `Task_Rows::LIMIT = 15`, and `Task_Rows::rows( mixed $response, array $labels ): array`.
  - `$labels` maps uid to label.
  - It returns a list of `array{uid:int, index:string, index_uid:string, type:string, status:string, duration_ms:int|null, enqueued_at:string, finished_at:string|null, error:array{code:string,message:string}|null}`.
- Produces: `Task_Rows::duration_ms( mixed $iso ): ?int`, which parses `PT0.007971117S` and `PT1M2.5S` (also H). It returns null for anything else.

- [ ] **Step 1: Write the failing tests**

  The fixture is a realistic `/tasks` response, captured on lwtv.local:
  - `{"uid":546,"batchUid":546,"indexUid":"local_content","status":"failed","type":"documentAdditionOrUpdate","details":{…},"error":{"message":"…","code":"invalid_document_id","type":"invalid_request","link":"…"},"duration":"PT0.007971117S","enqueuedAt":"…","startedAt":"…","finishedAt":"…"}`
  - plus a succeeded `settingsUpdate` on `local_shows` whose `details` holds `synonyms`;
  - plus an `enqueued` task with `duration: null`;
  - plus a task on `local_nope`.

  Tests:
  - `test_rows_keep_only_whitelisted_fields`: `array_keys` of each row are exactly the nine keys above. No row has `details`, `batchUid` or `link` anywhere; check with `assertStringNotContainsString` on the `json_encode` of the rows.
  - `test_tasks_of_other_indexes_are_dropped`: the `local_nope` task is absent.
  - `test_index_label_comes_from_labels`: `local_content` becomes `'Content'`.
  - `test_failed_task_has_code_and_message`: `error === ['code'=>'invalid_document_id','message'=>'…']`.
  - `test_succeeded_task_has_null_error`.
  - `test_duration_is_parsed_to_ms`: `PT0.007971117S` → 8, `PT1M2.5S` → 62500, `PT1H` → 3600000, `null` → null, `'garbage'` → null.
  - `test_order_is_kept`: uids come out in input order.
  - `test_rows_of_a_non_array_response_are_empty`: `rows( null, … )`, `rows( ['results'=>'x'], … )` and `rows( ['results'=>[ 'x', 5 ]], … )` all return `[]`.
  - `test_missing_fields_get_safe_defaults`: a task with only `uid` and `indexUid` gives type `''`, status `''` and `finished_at` null.

- [ ] **Step 2: Run** `vendor/bin/phpunit --filter TaskRows`. Expected: it fails with "Class … Task_Rows not found".
- [ ] **Step 3: Implement** in `M/build/class-task-rows.php`, using namespace `LWTV\Meilisearch\Build` and the `ABSPATH` guard. Round `duration_ms` to the nearest integer, and cast every scalar.
- [ ] **Step 4: Run** `vendor/bin/phpunit --filter TaskRows`. Expected: PASS.
- [ ] **Step 5: Commit.** Ask Mika first.

### Task 2: Tasks REST route

**Files:**
- Modify: `M/class-search-settings-rest.php` (a new route in `routes()`, and a new `tasks()` method)

**Interfaces:**
- Consumes: `Task_Rows::rows()`, `Task_Rows::LIMIT`, `Client::list_tasks()`, `Indexes::all()`, `Index::uid()`, `Index::label()`.
- Produces: `GET lwtv/v1/meili-settings/tasks`, which returns `{ tasks: Row[], error: string }`. `error` is `''` on success, or the client's error message, with HTTP 200 either way.

- [ ] **Step 1: Implement `public function tasks(): \WP_REST_Response`.**
  - Build the uid → label map from `$this->indexes->all()`, using the same `$this->jobs->index( $type ) ?? $registered` as `status()` so the debug filter matches.
  - Call `list_tasks( [ 'indexUids' => implode( ',', uids ), 'limit' => Task_Rows::LIMIT ] )`.
  - Register it with `permission_callback => array( $this, 'allowed' )`.
- [ ] **Step 2: Live verify** (read-only) with `wp eval`. Do it with `wp_set_current_user( 1 )` and `rest_do_request( new WP_REST_Request( 'GET', '/lwtv/v1/meili-settings/tasks' ) )`, and print only `count`, the `index_uid`s, and whether `details` appears.
  - Expected: at most 15 rows, all with `index_uid` in `local_{shows,characters,actors,content}`, and no `details`.
  - As user 0 the route returns 401. As an editor it returns 403.
- [ ] **Step 3:** Run `composer lint` and `TMPDIR=<scratchpad>/phpstan-tmp composer analyse`. Both must pass cleanly.
- [ ] **Step 4: Commit.** Ask Mika first.

### Task 3: Status tab drawer

**Files:**
- Create: `M/admin/src/settings/TasksDrawer.js`
- Modify: `M/admin/src/settings/StatusTab.js` (render `<TasksDrawer>` after the index list, and pass a `refreshKey` that changes on every completed `refreshNow()` and on load)
- Modify: `M/admin/src/settings/style.scss` (a new `.lwtv-settings__tasks` block)

**Interfaces:**
- Consumes: `GET meili-settings/tasks` (Task 2).
- Produces: `export default function TasksDrawer( { refreshKey } )`.

- [ ] **Step 1: Build `TasksDrawer`.**
  - It fetches on mount and whenever `refreshKey` changes, with a generation guard so a stale response is dropped.
  - It's collapsed by default. The toggle is a `Button` with `aria-expanded` and `aria-controls`.
    - Its label is "Recent search server tasks", plus the count once loaded.
    - Under the toggle sits the hint "What the search server did for this site's indexes, including command-line runs and syncs on save. Jobs above are what WordPress started."
  - The table has a caption (screen-reader text) and columns Task, Index, Type, Status, Duration and Finished.
    - **Duration:** `< 1000` ms shows as "N ms", otherwise as "N.N s". Null shows as "—".
    - **Finished:** `toLocaleString()`, or "—" when null.
    - **Status** is a badge. It's text, with a modifier class per status (`is-succeeded`, `is-failed`, `is-processing`, `is-enqueued`, `is-canceled`).
  - A failed row has a "Show error" button with `aria-expanded`, which reveals `<code>{code}</code> — {message}` as text, never as HTML.
  - When the server is down, the drawer shows an error notice with the message. When the list is empty, it shows "No recent tasks for this site's indexes."
- [ ] **Step 2: Style.**
  - The badges use admin palette colours. Check contrast in light and dark mode, using the tab's existing dark-mode pattern.
  - Below 600px, `thead` is hidden and each `td` shows its label through `data-label` and `::before`.
  - Font sizes are in rem.
- [ ] **Step 3:** `nvm use && npm run fix:js && npm run lint:js && npm run lint:css && npm run build:workspace`. All must pass.
- [ ] **Step 4: Commit.** Ask Mika first. The live browser check is in Task 8.

### Task 4: `Build\Dictionary` (pure)

**Files:**
- Create: `M/build/class-dictionary.php`
- Modify: `tests/bootstrap.php`
- Test: `tests/unit/Meilisearch/DictionaryTest.php`

**Interfaces:**
- Produces: `Dictionary::MAX_TERMS = 100` and `Dictionary::MAX_LENGTH = 64`.
- Produces: `Dictionary::normalize( mixed $raw ): array{terms: string[], errors: array<int, array{row:int, message:string}>, warnings: array<int, array{row:int, message:string}>}`. `row` is the index in the returned `terms`. For errors it's the index in the cleaned input, and `-1` for list-level errors.
- Produces: `Dictionary::same( array $a, array $b ): bool`, an order-insensitive and case-insensitive set compare.

Rules:
- Each entry is trimmed and its inner whitespace collapsed (with `/u`).
- Non-strings, empty strings and invalid UTF-8 are dropped.
- Duplicates are removed case-insensitively (`mb_strtolower`), and the first spelling is kept.
- More than `MAX_TERMS` terms after cleaning is one error at row `-1`.
- A term longer than `MAX_LENGTH` (`mb_strlen`) is an error at its row.
- A term matching `/^[\p{L}\p{N}]+$/u` gets the one-word warning.
- When there are errors, `terms` still holds the cleaned list, so the caller can show the rows. The caller doesn't save it.

- [ ] **Step 1: Write the failing tests.**
  - `test_terms_are_trimmed_and_collapsed`: `['  sci-fi ', "J. R.\tR."]` → `['sci-fi','J. R. R.']`.
  - `test_duplicates_are_removed_case_insensitively_keeping_first`: `['Sci-Fi','sci-fi']` → `['Sci-Fi']`.
  - `test_non_strings_are_dropped`: `[ 'x-y', 5, null, ['a'], "\xB1\x31" ]` → `['x-y']`. A non-array `$raw` gives `[]`.
  - `test_one_word_terms_get_a_warning`: for `['Supercorp','9-1-1']`, warnings is `[ ['row'=>0,'message'=>"Already searched as one word, so the dictionary won't change it."] ]`.
  - `test_too_long_term_is_an_error`: a term of 65 characters gives an error with that row. A term of 64 characters is fine.
  - `test_too_many_terms_is_an_error`: 101 distinct terms give an error at row -1. 100 terms are fine.
  - `test_a_huge_list_does_not_blow_up`: 10,000 terms finish in under 1 second, with one error.
  - `test_same_ignores_order_and_case_of_list`: `same(['b-c','A-b'],['a-b','b-c'])` is true, and `same(['a-b'],['a-b','c-d'])` is false.
- [ ] **Step 2: Run** `vendor/bin/phpunit --filter Dictionary`. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit.** Ask Mika first.

### Task 5: `Build\Rules_Export` (pure)

**Files:**
- Create: `M/build/class-rules-export.php`
- Modify: `tests/bootstrap.php`
- Test: `tests/unit/Meilisearch/RulesExportTest.php`

**Interfaces:**
- Produces: `Rules_Export::VERSION = 1`.
- Produces: `Rules_Export::export( array $synonyms, array $dictionary ): array{version:int, synonyms:array, dictionary:string[]}`.
- Produces: `Rules_Export::parse( mixed $data ): ?array{synonyms: array{two_way:array, one_way:array}, dictionary: string[]|null}`.
  - It takes decoded JSON. It accepts `{version, synonyms, dictionary?}`, as well as bare synonyms, as `parseImport` does today.
  - It returns null for anything that isn't a rules file.
  - `dictionary` is null when the key is absent.
  - It checks shape only, because `Search_Rules::normalize` and `Dictionary::normalize` validate on save.

- [ ] **Step 1: Write the failing tests.**
  - `test_export_shape`: the keys are exactly `version, synonyms, dictionary`.
  - `test_parse_round_trips_export`.
  - `test_parse_without_dictionary_returns_null_dictionary`.
  - `test_parse_accepts_bare_synonyms`.
  - `test_parse_rejects_non_rules`: `null`, `[1,2]`, `'x'`, `{synonyms: {two_way: 'x'}}`, `{foo: 1}` and `{synonyms:{…}, dictionary: 'x'}` all return null.
- [ ] **Step 2: Run** `vendor/bin/phpunit --filter RulesExport`. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit.** Ask Mika first.

### Task 6: The dictionary in the store, payload, status and CLI

**Files:**
- Modify: `M/class-search-rules-store.php`
- Modify: `M/class-reindexer.php` (`settings_payload()`)
- Modify: `M/class-search-settings-rest.php` (`status()` row gains `dictionary_match`)
- Modify: `M/admin/src/settings/StatusTab.js` (a "Dictionary matches" / "Dictionary differs" fact next to the synonyms one, using the same pattern and the same drift highlighting at line ~456)
- Modify: `plugins/lwtv-plugin/php/wp-cli/cli-meili.php` (a dictionary line in `status`, and a new `dictionary` subcommand)

**Interfaces:**
- Consumes: `Dictionary::normalize()`, `Dictionary::same()`, `Rules_Export::parse()`.
- Produces on `Search_Rules_Store`:
  - `get()` gains `dictionary: string[]`, defaulting to `[]`.
  - `dictionary(): string[]`.
  - `dictionary_warnings(): array`, from `Dictionary::normalize( saved )['warnings']`.
  - `save_dictionary( mixed $raw ): array{ok:bool, errors:array, warnings:array, applied:array}`. It mirrors `save()` and applies `['dictionary']`.
  - `import( mixed $data ): array{ok:bool, errors:array, dictionary_errors:array, warnings:array, dictionary_warnings:array, applied:array}`.
    - It parses with `Rules_Export::parse` and returns `ok=false` with errors `[['kind'=>'file','row'=>-1,'message'=>"That file isn't a search rules export."]]` on null.
    - It validates both parts, and saves nothing if either has errors.
    - When the file's dictionary is null, it keeps the saved dictionary.
    - It saves both in one `update_option`, then calls `apply( ['synonyms','dictionary'] )` once.
  - `apply( array $keys = array( 'synonyms', 'dictionary' ) ): array`. It sends only those keys in one PATCH per index.
  - `save()` now calls `apply( ['synonyms'] )`.
- Produces: `settings_payload()` includes `'dictionary' => $this->rules->dictionary()`.
- Produces: the status row field `dictionary_match: bool|null`, using `Dictionary::same( live['dictionary'] ?? [], store->dictionary() )`.
- Produces CLI:
  - `wp lwtv meili dictionary <apply|show>`. `show` prints the JSON list. `apply` mirrors `synonyms apply`, with keys `['dictionary']`.
  - `status` prints "Dictionary matches the Search Rules page." or warns "Settings differ from the Search Rules page: dictionary. Run `wp lwtv meili dictionary apply`."

- [ ] **Step 1: Implement** the store, the payload, the status row and the CLI.
- [ ] **Step 2: Run** `vendor/bin/phpunit`. Expected: the whole suite passes. `settings_payload` has no unit test today; if one exercises the payload keys, update it.
- [ ] **Step 3: Live verify on `local_*`** with `wp eval` as admin.
  - `save_dictionary( ['sci-fi','Supercorp'] )` gives ok, with one warning (row 1) and four entries "applying".
  - `wp lwtv meili status --type=all` shows "Dictionary matches" on all four once the tasks finish.
  - Hand-edit `local_shows` `dictionary` to `[]` with `update_settings`. `status` then warns on shows only. `dictionary apply` brings all four back to matching.
  - `wp lwtv meili settings --type=shows` sends the dictionary, and `status` stays matching.
  - `save()` of the current synonyms doesn't send `dictionary`. Check the resulting task's `details` keys through `get_task`.
- [ ] **Step 4:** Run `composer lint` and `composer analyse` (TMPDIR as above). Both must pass cleanly.
- [ ] **Step 5: Commit.** Ask Mika first.

### Task 7: Rules REST and Rules UI

**Files:**
- Modify: `M/class-search-rules-rest.php`
- Create: `M/admin/src/rules/Dictionary.js`
- Modify: `M/admin/src/rules/RulesApp.js`, `M/admin/src/rules/ImportExport.js`, `M/admin/src/rules/rules.js` (`parseImport` returns `{ synonyms, dictionary|null }`), `M/admin/src/rules/style.scss`
- Reuse: `M/admin/src/settings/WordChips.js` (import it from `../settings/WordChips`)

**Interfaces:**
- Consumes: the store methods from Task 6, and `Rules_Export::export()`.
- Produces REST:
  - `GET meili-rules` gains `rules.dictionary`, `dictionary_warnings` and `export` (`Rules_Export::export( saved synonyms, saved dictionary )`).
  - `POST meili-rules/dictionary { dictionary: array }` returns 400 `lwtv_meili_dictionary_invalid` with `data.errors`/`data.warnings`, or 200 `{ rules, applied, warnings }`.
  - `POST meili-rules/import { file: object }` returns 400 `lwtv_meili_import_invalid` with both error lists, or 200 with the GET shape.

- [ ] **Step 1: REST.**
  - Add the routes with `allowed` as the permission callback.
  - Live check with `rest_do_request`: admin gets 200 or 400 as above, the editor gets 403, and anonymous gets 401.
  - Posting 101 terms gives 400, and the option is unchanged.
- [ ] **Step 2: `Dictionary.js` section,** placed under the synonyms sections and before Export and import.
  - An `<h2>Dictionary</h2>` heading, with the hint: "Terms Meilisearch should keep whole even though they contain spaces or punctuation, like “9-1-1” or “sci-fi”. To make a ship name find its characters, add a synonym group instead."
  - `WordChips` with id `lwtv-rules-dictionary`, named "Dictionary terms". The cap is 100 (`full`), and terms over 64 characters are announced and not added.
  - Errors and warnings appear under the chips, tied to the box with `aria-describedby`. Warnings are listed per term ("“Supercorp”: Already searched…").
  - A **Save dictionary** button opens a `Modal` with the reprocess copy, plus Save and Cancel.
  - Saving POSTs, then reuses the app's existing applied-status polling and announcements.
  - The section has its own dirty flag, which feeds the existing `beforeunload` guard.
- [ ] **Step 3: Export and import.**
  - Export downloads the server's `export` object instead of building one in the browser. The filename is unchanged.
  - Import: `parseImport` gives a preview.
    - The modal adds "%d dictionary terms", or "No dictionary in this file; the current dictionary is kept."
    - When the file has a dictionary, the modal also shows the reprocess copy.
  - Confirm POSTs `meili-rules/import` with the parsed file. Errors appear through the existing message paths.
- [ ] **Step 4:** `nvm use && npm run fix:js && npm run lint:js && npm run lint:css && npm run build:workspace`. All must pass.
- [ ] **Step 5: Commit.** Ask Mika first.

### Task 8: Docs, gate and live check

**Files:**
- Modify: `docs/architecture/meilisearch.md` (the Status paragraph gets the drawer; Search Rules gets the dictionary, export shape and apply keys; settings payload and drift get the dictionary)
- Modify: `docs/runbooks/meilisearch.md` (`wp lwtv meili dictionary apply|show`; the status dictionary line and its fix; reading the task drawer when a job fails)
- Modify: `docs/theme-structure.txt` and any pin lists, only if `npm run docs:structure:check` asks for them

- [ ] **Step 1: Write the docs.**
- [ ] **Step 2: Run the gate:** `vendor/bin/phpunit && composer lint && TMPDIR=<scratchpad>/phpstan-tmp composer analyse && npm run lint && npm run docs:structure:check`. Everything must pass.
- [ ] **Step 3: Live check on lwtv.local.**
  - **Ask the parent session before changing the theme symlink.** It points at the main checkout.
  - **Status:** the drawer opens and lists at most 15 local tasks; failed rows expand; Refresh reloads it; the server-down message shows (fake it with an apiFetch middleware).
  - **Rules:** add "sci-fi" and "Supercorp", save, then confirm the warning appears, Applied reaches 4 of 4, and Status shows the dictionary matching.
  - **Searches:** "supercorp" still returns the 11 Supergirl posts; "sci-fi" and "9-1-1" are recorded before and after.
  - **Export and import:** export holds `dictionary`; importing an old file keeps the dictionary.
  - Repeat in light and dark mode, at 375px, and with the keyboard only.
  - **Afterwards:** reset the dictionary to what Mika wants (default empty) and re-apply to `local_*`.
- [ ] **Step 4: Remove** any temporary `vendor` or `node_modules` symlinks in the worktree.
- [ ] **Step 5: Final review** by a fresh reviewer on the whole diff, then ask Mika about committing.
