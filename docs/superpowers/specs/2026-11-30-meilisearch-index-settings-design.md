# Meilisearch index settings in wp-admin — design

Issue: #768 (folds in #770, #771, #772). Milestone 8.0.1. Base branch: `release/8.0.1`.

## Why

Ranking, field priority, filter/sort fields and stop words today live only in `plugins/lwtv-plugin/php/meilisearch/config/{type}.json`. Every tweak needs a developer, a commit and a release. Synonyms (Search → Rules) and typo tolerance (Search → Settings → Typo tolerance) already moved to wp-admin. This moves the rest, so an admin can tune search the day a ranking looks wrong.

## Goals

- Admins can change these settings per index (Shows, Characters, Actors, Content) in Search → Settings, and apply them with an Apply job:
  - ranking rules: built-in rules and the site's own tie-breakers;
  - searchable fields;
  - filterable and sortable fields;
  - stop words.
- Defaults live in code (a pure PHP class), not JSON. The Meilisearch code reads no JSON config files at all. Only admin overrides are stored.
- Nothing an admin does can break reindexing, leak a private field or blank out the front end.

## Non-goals

- **Distinct attribute.** Each post is one document, so there are no duplicates to collapse.
- **`maxValuesPerFacet` and Meilisearch faceting.** Site facets come from FacetWP. Replacing FacetWP with Meilisearch facets is a possible later project, which is why today's unused filterable fields are kept.
- **Changing `displayedAttributes`.**
- **Adding new document fields from the UI.**
- **Access for editors.** The Search menu is already `manage_options`, so admins only. No new capability.

## Anti-goals (a failure even if it works)

- An admin change that silently stops reindexing from removing deleted posts.
- `other_names` (actors) or `body` (content) coming back in a search response.
- A result row on the front end losing its show list, character count or thumbnail because a field stopped being returned.
- A deploy overwriting what an admin set, or an admin setting disappearing on a copied database.

## Approaches considered

1. **Defaults in PHP plus stored overrides (chosen, Mika 2026-11-30).**
   - A pure `Build\Index_Defaults` class holds the defaults. A non-autoloaded option stores per-index overrides, and `Reindexer::settings_payload()` merges them.
   - It's the typo tolerance pattern (`Build\Typo_Tolerance::defaults()`).
   - Settings an admin never touched still pick up improvements a release makes to the defaults.
2. **The database holds the complete settings, seeded once from the PHP defaults.** Rejected.
   - It's easy to reason about, but a release could never improve ranking on its own.
   - Every change to the defaults would need an upgrade routine or an admin reset. A new field would be in the documents but unsearched until someone acted.
3. **Keep the JSON files as defaults.** Rejected: Mika wants the JSON files gone.
4. **Edit the JSON files from wp-admin.** Rejected: a deploy overwrites them, and the files aren't writable in production.

## Decisions (Mika, 2026-11-30)

1. **Built-in ranking rules:** admins can reorder and remove them. Editors can't reach the page at all.
2. **Distinct attribute:** out.
3. **`maxValuesPerFacet`:** out for now. Revisit if Meilisearch replaces FacetWP.
4. **Layout:** one tab, "Ranking & fields", with the same index rail as Typo tolerance (last-job icons included).
5. **Apply:** on save, through an Apply job. Changing filterable or sortable fields warns first that Meilisearch will reprocess the index.
6. **No more JSON.** Defaults move into PHP (approach 1). The four `config/{type}.json` files and `synonyms-starter.json` are deleted. Customised settings are flagged when the default they were based on changes.
7. **Status:** the Status tab and `wp lwtv meili status` mark each index whose settings differ from the defaults, e.g. "customised: ranking, stop words".
8. **Unused filterable fields** (`worth_it`, `stations`, `nations`, `role`, `queer`, `type`, `categories`) and the sortable `date` stay as they are in the defaults.

## Design

### What's editable, per index

| Setting | Meilisearch key | UI | Rules |
|---|---|---|---|
| Searchable fields | `searchableAttributes` | Ordered list: move up/down, switch on/off | At least one field. Only known fields. |
| Ranking rules | `rankingRules` | One ordered list: built-in rules plus tie-breakers. Move up/down, remove, add a tie-breaker (field + asc/desc) | Built-ins only from the fixed seven, each at most once. Tie-breaker fields only from the known fields. No duplicates. At least one rule. |
| Filterable fields | `filterableAttributes` | Checkbox per field | `id` always checked and disabled |
| Sortable fields | `sortableAttributes` | Checkbox per field | — |
| Stop words | `stopWords` | Word chips (reuse `WordChips.js`) | Same limits as Typo's exact words |

Each section has its own "Reset to default". The index has "Reset all".

### Locked (shown read-only, refused by REST)

- **Filterable `id` on every index.** Reindexing prunes with `id NOT IN [...]`. Without it, deleted posts stay searchable.
- **`displayedAttributes`.** It isn't in the UI at all. It comes from `Index_Defaults` and is completed by `Index_Settings::displayed()` as today.
- **The field list.** It comes from the document builders, not free text (see below).
- **Private fields are never filterable, sortable or tie-breakers.** That means `other_names` on actors and `body` on content. The browser holds the public search key and queries Meilisearch directly, so anyone can send their own `filter`. Something like `other_names = "<name>"` would confirm a dead name without the field ever being returned.
  - Each document declares a `PRIVATE` list next to `FIELDS`.
  - `Index_Overrides::validate()` refuses a private field in `filterableAttributes`, in `sortableAttributes` or as a tie-breaker.
  - The UI leaves private fields out of those three lists. They stay in the searchable list, because they're searchable on purpose.
  - Tests cover each refusal.

### The field list

Each document builder (`Show_Document`, `Character_Document`, `Actor_Document`, `Content_Document`) declares a `FIELDS` constant: every key its document has. A unit test builds a sample document and asserts its keys equal `FIELDS`, so the two can't drift. Every list in the UI, and every validation, uses this.

### Front-end fields move to PHP

`inc/js/meili-search.js` has its own `FIELDS` map of what each result row needs. Move that map into PHP (one constant, e.g. on `Modal_Config`, passed to the script through the config it already prints). A unit test then asserts every front-end field is in that index's displayed fields. That keeps a repo-side change to displayed fields from blanking a result row. It costs nothing at runtime.

### Defaults in code (replaces the JSON files)

- **`Build\Index_Defaults::for( string $type ): array`** returns today's values exactly: searchable, displayed, ranking rules, filterable, sortable and stop words. The `id` lock and the private-field rule live beside it, as `REQUIRED_FILTERABLE` and the documents' `PRIVATE` lists.
- **The seven readers** of `config/{type}.json` switch to it:
  - `Reindexer`, `Typo_Store`, `Search_Rules_Store`, `Compare_Page`, `Search_Settings_Rest`, `cli-meili.php`;
  - and `Index_Settings::path()` / `load()`, which are deleted. `Index_Settings` keeps `displayed()` and `PRIMARY_KEY`.
- **`Abstract_Index::settings_path()`** is deleted.
- **The starter synonyms** become a constant on `Build\Search_Rules`, read by `Search_Rules_Rest` instead of `synonyms-starter.json`.
- **Migration check:** a unit test pins `Index_Defaults` to the values the JSON files held on `release/8.0.1`. That proves the move changed nothing a live index sees. On lwtv.local, `wp lwtv meili status` must still report every index as matching after the switch, before any other change.
- **Tests that read the JSON** (`SearchRulesTest`, `IndexSettingsTest`) switch to the PHP defaults. The kdrama → nations test stays.

### Flagging a changed default

- **Each stored key carries a fingerprint** of the default it replaced: `{ value: [...], base: "<sha1 of the default's canonical JSON>" }`.
- **When the fingerprint no longer matches the current default**, the key is "customised, default changed since". In that state:
  - The override still applies. Nothing changes behind the admin's back.
  - The Status tab, `wp lwtv meili status` and the section on the tab all say so.
  - The tab offers "Show the new default" (a side-by-side diff), "Reset to default" and "Keep mine".
- **"Keep mine"** re-saves the key with the new fingerprint, which clears the flag.
- **A new document field** is reported the same way. It's part of the default, so the default's fingerprint changes.
- **Pure logic:** `Index_Overrides::stale( array $defaults, array $stored ): string[]` lists the flagged keys. It's tested with an unchanged default, a changed default and a key with no fingerprint (treated as stale).

### Storage

- **Option:** `lwtv_meili_index_settings`, not autoloaded.
- **Shape:** `{ version: 1, indexes: { <type>: { <key>: { value, base } } } }`, where `<key>` is one of `searchableAttributes`, `rankingRules`, `filterableAttributes`, `sortableAttributes`, `stopWords`.
- **Only what differs is stored.** A key is stored only when it differs from the default. A key equal to the default is removed on save. An index with no keys left is removed.
- **A bad stored block falls back.** If a stored key fails validation (for example a field was later removed from a document), that key falls back to the default. The Status tab says so; nothing breaks silently.

### Pure logic (`build/`, test-first)

`Build\Index_Overrides`:
- `validate( string $type, mixed $input, array $fields, array $defaults ): array` — returns the cleaned overrides or errors. Refuses unknown fields, unknown built-ins, duplicates and empty lists. A filterable list without `id` is refused, not repaired.
- `merge( array $defaults, array $overrides ): array` — each present key's `value` replaces the default whole.
- `stale( array $defaults, array $stored ): string[]` — see "Flagging a changed default".
- `customised( array $defaults, array $overrides ): string[]` — which keys differ, for Status and the CLI.

`Settings_Drift::differs()` keeps its shape but is given the merged settings, so drift means "the server doesn't match what the admin chose".

### Typo tolerance link

The Typo tab validates "no typos on these fields" against the index's searchable fields. That must be the merged list. If an admin switches off a field that typo tolerance names (shows: `nations`), the field is dropped from `disableOnAttributes` in the payload, and the Typo tab shows it as "not searchable any more". _Builder's call:_ drop rather than refuse the save, since the searchable change is the deliberate one.

### Wiring

- **Store:** `Index_Settings_Store`, a sibling of `Typo_Store`, with the same `values()`, `payload()`, `save()` and `reset()` shape.
- **REST:** `Index_Settings_Rest`, `manage_options` and the REST nonce, like `Typo_Rest`. Save runs validation, then queues an Apply job for that index.
- **Payload:** `Reindexer::settings_payload()` takes `Index_Defaults::for( $type )`, merges the overrides, then adds synonyms and typo tolerance as today.
- **CLI:** `wp lwtv meili settings` and `reindex --fresh` pick the overrides up automatically through `settings_payload()`. `wp lwtv meili status` adds the "customised" line.
- **Front end:** a new `RankingTab.js` in `admin/src/settings/`, reusing `Tabs`, `WordChips`, `usePoll` and `jobText`. Move up/down buttons rather than drag-and-drop, so it works by keyboard and screen reader without extra work.

## Constraints

- PHP 8.1+, WordPress-Extra phpcs and PHPStan (`composer analyse`, which CI runs).
- Pure logic in `build/`, test-first, with PHPUnit and no WordPress loaded.
- i18n text domain `lwtv-underscores`. rem for font sizes. Check dark mode.
- Write only to `local_*` indexes on lwtv.local. Staging and production need Mika's go-ahead.
- No commits or merges without Mika's approval in that turn.

## Left to the builder

- Exact component structure and copy, within the existing Typo tab's look.
- Whether `Index_Overrides` is one class or split by setting, if it gets long.
- Where the front-end field constant lives (`Modal_Config` or its own class).

## Done means

- Every acceptance box on #768 ticked (minus distinct and `maxValuesPerFacet`).
- Unit tests for validation, merge, customised, the document `FIELDS` and the front-end fields check.
- Checked live on lwtv.local with the defaults:
  - the Skins, Charmed and Night Court tie-breaks;
  - "Supergirl" ranks the show above its characters;
  - kdrama finds South Korea.
- Then one change of each kind, applied and confirmed with `status`, and reset back.
- No JSON config files left under `plugins/lwtv-plugin/php/meilisearch/config/`, and `status` matches on every index right after the switch.
- `docs/architecture/meilisearch.md` (the "Index settings" section becomes "defaults in code, admin changes in the database"), `docs/runbooks/meilisearch.md` and `docs/plugin-structure.txt` updated.
