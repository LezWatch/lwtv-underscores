# Meilisearch task history and dictionary (#773): design

Issue: https://github.com/LezWatch/lwtv-underscores/issues/773. Target: `release/8.0.1`.

## Why

- **Task history.** When a background reindex, sync or settings update fails, admins can't see why without reading server logs. The Status tab shows the last job WordPress started, not what the search server did.
- **Dictionary.** Mika has seen real failed searches. Ship names aren't set up across the board yet, and this should help show what's needed.
  - Checks on `local_*` (2026-11-30) found that single-word ship names already work: "supercorp" and "WayHaught" find the same posts in any case.
  - A dictionary only changes terms that contain separators, such as "9-1-1", "sci-fi" or "J.R.R.".
  - Linking a ship name to its characters is a synonyms job. The Rules page already does that.
  - So the dictionary is built **small**, and it tells the admin when a term won't change anything.

## Goals

- Status shows this site's last 15 Meilisearch tasks: UID, index, type, a status badge, duration and when it ran. A failed task's error can be expanded.
- Rules has a short dictionary list, sent to all four indexes as `dictionary`, and included in the JSON export and import.
- `status` (CLI and Status tab), drift checks, `settings` and `reindex` all know about the dictionary, the same way they know about synonyms.

## Non-goals

- Paging through older tasks, filtering, or cancelling tasks from the drawer.
- A starter dictionary, or analytics on failed searches (#774 is a separate lane).
- Tasks from other environments' prefixes.

## Anti-goals

- The indexing key, or any task `details`, reaching the browser. Settings tasks carry the full settings (synonyms and so on) in `details`.
- A dictionary change that silently reprocesses every index. The UI must say so before saving.

## Approaches considered

1. **Build the issue as written.** A full dictionary feature, plus the drawer.
   - Costs about as much as option 2.
   - Promises a fix for ship names that the dictionary doesn't deliver.
2. **Drawer now, small dictionary (chosen by Mika).** Same plumbing, but no starter list and a hard cap. A note on each term says whether it does anything.
3. **Drawer only; dictionary later from #774's data.** The cheapest option, but it leaves the issue's acceptance criteria half done.

## Design

### Part 1: task history

> **Changed after the build (Mika, 2026-11-30):** the task history is its own page, **Search → MS Logs**, not a drawer on the Status tab. Menu order: Settings, Rules, MS Logs, Compare. It loads on open and on its own Refresh button. The rest of this part (route, `Task_Rows`, table) is unchanged.

- **Route.** `GET lwtv/v1/meili-settings/tasks`. It requires `manage_options` and checks the REST nonce through `@wordpress/api-fetch`, like the other `meili-settings` routes.
- **Server side.**
  - Calls `Client::list_tasks( [ 'indexUids' => <the four uids, comma-separated>, 'limit' => 15 ] )` with the indexing key, as `request()` already does.
  - Uses the same `Indexes` set as the Status rows, so it covers this prefix only.
- **Pure `Build\Task_Rows::rows( array $response, array $labels )`**, test-first:
  - Keeps only tasks whose `indexUid` is in `$labels` (uid → label). The filter already does this; this is defence in depth.
  - Whitelists the fields: `uid`, `index` (its label), `index_uid`, `type`, `status`, `duration_ms` (from the ISO 8601 `duration`, null while it's enqueued or processing), `enqueued_at`, `finished_at` and `error` (`{code, message}` or null). `details` and `error.link` are dropped.
  - Unknown statuses pass through as text.
  - Newest first. Meilisearch already returns them that way, and the class doesn't re-sort.
- **Errors.** If the server is unreachable, the route returns `{ tasks: [], error: <message> }` with status 200, so the drawer can show the message.
- **Caching.** None. The drawer fetches on page load and on **Refresh status**, in its own request so a slow `/tasks` never holds up the main status.
- **UI (StatusTab).**
  - A collapsed disclosure under the index cards, labelled "Recent search server tasks", with a button that sets `aria-expanded`.
  - Inside is a table with columns Task, Index, Type, Status, Duration and Finished.
  - Status is a badge with text, never colour alone. Colours come from the WP admin palette the tab already uses, and pass AA in light and dark.
  - A failed row has "Show error", which reveals `code — message`.
  - At phone width, each row stacks into a labelled block.
  - Polling isn't added, since Refresh is enough.
- **Next to Jobs.** Jobs are what WordPress started; tasks are what the server did, including CLI runs and on-save syncs. A short hint says this. No cross-linking.

### Part 2: dictionary

- **Storage.** A `dictionary: string[]` key in the existing `lwtv_meili_search_rules` option. `get()` fills in `[]`.
- **Pure `Build\Dictionary::normalize( mixed $raw ): {terms, errors, warnings}`**, test-first:
  - Trims, collapses inner whitespace and drops empty or invalid-UTF-8 entries.
  - De-duplicates case-insensitively and keeps the first spelling.
  - **Limits:** 100 terms and 64 characters per term. Going over either is an error, and nothing is saved.
  - **Warning:** a term with no separator (letters and digits only, like "Supercorp") gets "Already searched as one word, so the dictionary won't change it." It's still saved. This is how the list teaches what's needed.
  - The output is in saved order, not sorted.
- **Applying.**
  - `Search_Rules_Store::apply( array $keys )` sends only the given keys: `synonyms`, `dictionary` or both.
  - Saving synonyms sends `synonyms`, saving the dictionary sends `dictionary`, and **Apply again** sends both.
  - It uses the same `PATCH /indexes/{uid}/settings`, the same per-index applied block and the same `refresh()` polling. The issue's `PATCH …/settings/dictionary` isn't a real route; the sub-route takes PUT.
- **Payload and drift.**
  - `Reindexer::settings_payload()` adds `dictionary` from the option, so `settings`, `reindex` and Apply jobs send it.
  - The Status tab row gains `dictionary_match`, and `wp lwtv meili status` gains a dictionary line, both compared without order and like synonyms.
  - `wp lwtv meili synonyms apply` stays as it is, and a new `wp lwtv meili dictionary apply|show` mirrors it.
- **Route.** `POST lwtv/v1/meili-rules/dictionary { dictionary }` validates, saves and applies. The response is 400 with per-term errors, or 200 with warnings and applied. `GET meili-rules` also returns `dictionary` and its warnings.
- **UI (Rules).**
  - A "Dictionary" section under the synonyms, using `WordChips` with its own **Save dictionary** button.
  - The hint says what the dictionary is for, with examples like "9-1-1" and "sci-fi", and that ship names belong in synonyms.
  - Saving opens a confirm modal: "Saving makes Meilisearch reprocess every index. Search keeps working, but changes take a few minutes to show." The wording matches Ranking & fields.
  - Warnings show under the chips.
- **Export and import.**
  - Export writes `{ version: 1, synonyms, dictionary }`. The pure `Build\Rules_Export` builds that shape on the server.
  - Import accepts files without `dictionary` (older exports) and then leaves the current dictionary alone, saying so in the confirm modal.
  - Import goes through one `POST meili-rules/import`. It validates both parts, saves both or neither, and applies once. (This changed from "two routes" while writing the plan, so a file can't half-import.)

## Constraints

- Pure logic goes in `build/` with PHPUnit tests in `tests/unit/` and no WordPress loaded.
- The text domain is `lwtv-underscores`, and font sizes use rem.
- Meilisearch writes go to `local_*` only until Mika says otherwise.
- Done means phpunit, `npm run lint`, `composer lint`, `composer analyse` and `docs:structure:check` all pass.
  - The page has to be checked live on lwtv.local in light and dark mode and at phone width.
  - `docs/architecture/meilisearch.md` and `docs/runbooks/meilisearch.md` must be updated.

## Left to the builder

- The exact copy, and the badge colours within the admin palette.
- How the drawer's table is laid out at phone width.
