# Meilisearch

Meilisearch indexes of **characters**, **shows**, **actors** and **content** (posts and pages), and the site search built on them ([#749](https://github.com/LezWatch/lwtv-underscores/issues/749)). Meilisearch has been the live search since 8.0.0, with the switch on for everyone: the header search modal ([Search modal](#search-modal)), the full results page ([Search results page](#search-results-page)) and the archives' keyword facets ([FacetWP keyword facets](#facetwp-keyword-facets)). When Meilisearch can't answer, each falls back to WordPress's own search. SearchWP is deactivated on production and its plugins are deleted on or after 2026-12-11 ([docs/runbooks/retiring-searchwp.md](../runbooks/retiring-searchwp.md)); until then the code still checks for it and uses it as the fallback if it's ever reactivated.

Code: `plugins/lwtv-plugin/php/meilisearch/`. Setup and 3am fixes: [docs/runbooks/meilisearch.md](../runbooks/meilisearch.md). Designs: `docs/superpowers/specs/2026-11-24-meilisearch-characters-design.md`, `docs/superpowers/specs/2026-11-25-meilisearch-shows-design.md`, `docs/superpowers/specs/2026-11-25-meilisearch-actors-design.md`, `docs/superpowers/specs/2026-11-26-meilisearch-search-modal-design.md`, `docs/superpowers/specs/2026-11-30-meilisearch-index-settings-design.md`, and the others under `docs/superpowers/specs/2026-11-2*-meilisearch-*`. The content index's decisions are recorded here (Mika, 2026-11-25).

## Configuration

Set in `wp-config.php`. The module registers nothing (no hooks, no admin page) until both keys are set. The URL and prefix are optional: each comes from its define, else a value saved on Search → Settings → General, else this site's default (`Build\Connection`, resolved by `Config::load()` for every consumer).

| Constant | Required | What it is |
| --- | --- | --- |
| `LWTV_MEILI_URL` | no | Server URL, e.g. `https://search.lezwatchtv.com`. Default: `https://search.` + the site's host, lowercased, without `www.` or a port (lwtv.local → `https://search.lwtv.local`). |
| `LWTV_MEILI_INDEX_KEY` | yes | Server-side key: documents, settings, tasks, index create/delete. Never leaves PHP. |
| `LWTV_MEILI_SEARCH_KEY` | yes | Search-only key. Public by design: the browser uses it. |
| `LWTV_MEILI_INDEX_PREFIX` | no | Per-environment prefix: `local`, `staging`, `production`. Default: `wp_get_environment_type()` as-is (so `development` stays `development`; an unset environment type reads as `production`). Defined as `''`, it means no prefix. |
| `LWTV_MEILI_MODAL` | no | Who gets Meilisearch search: `'editors'` (users who can `edit_posts`) or `'everyone'`; anything else is off. **Optional now:** the switch lives on Search → Settings (see Search settings); while this is defined it wins and the page shows it greyed out. Ignored until both keys are set. |

Index uids are `{PREFIX}_{type}`, or just `{type}` with no prefix (supported, but no environment uses it): production uses `production_*` (prefix `production`), lwtv.local uses `local_characters`, `local_shows`, `local_actors` and `local_content` (prefix `local`), staging `staging_*`. Keys can be scoped by pattern (`local_*`), so one indexing key and one search key per environment is enough.

Keys are never logged or printed. Errors show the HTTP status and Meilisearch's error code and message only.

A site that sets `WP_HTTP_BLOCK_EXTERNAL` (lwtv.local does) must list the search host in `WP_ACCESSIBLE_HOSTS`, or every request is refused.

## How the module is shaped

Each index is a class extending `Index` (`abstract-index.php`): `Characters_Index`, `Shows_Index`, `Actors_Index`, `Content_Index`. An index knows its type, post type(s) (`post_types()`, `holds()`; only content holds two), fields and how to build documents, and answers one question, `affected_by( $post_type, $post_id )`: "this post changed; which of my documents does that touch?" `Indexes` is the registry, the only list of types. Sync, the CLI, the admin notice and Search Compare all go through it, so adding an index is one new class plus its defaults in `Index_Defaults`.

| Change to… | characters index | shows index | actors index |
| --- | --- | --- | --- |
| a character | that character | its shows | its actors |
| a show | its characters | that show | its characters' actors |
| an actor | their characters | their shows (via their characters) | that actor |

The content index is outside this table: its documents quote no other post, and no other index quotes a post or page, so a post or page change only ever touches its own content document.

Every cell is a lookup on `lwtv_char_links` (`Store::characters_for_object()`, `Store::objects_for_character()`, published posts only).

Pure decisions live in `build/` and are unit-tested: the documents, title splitting, sync routing, index state, the `--type` option, the index defaults and overrides, the prune filter, and the search modal's switch (`Modal_Switch`) and browser config (`Modal_Config`).

## The documents

One per **published** post. Linked shows, characters and actors are named only when published; an actor with `hide_all` privacy is left out, as a document and as a name in others, even if their status hasn't caught up.

**Character** (`Build\Character_Document`):

```json
{ "id": 241, "name": "Adam Torres", "shows": ["Degrassi: The Next Generation"], "actors": ["Jordan Todosey"], "role": "regular", "role_rank": 3, "url": "…", "thumb": "…" }
```

`role` is the character's best role across their published shows; `role_rank` is regular 3, recurring 2, guest 1, none 0.

**Show** (`Build\Show_Document`):

```json
{ "id": 32399, "name": "Charmed", "qualifier": "2018", "alt_names": [], "characters": ["Mel Vera", "…"], "character_count": 3, "actors": ["Melonie Diaz", "…"], "years": "2018 2022", "worth_it": "Yes", "worth_it_rank": 3, "score": 64.45, "stations": ["The CW"], "nations": ["USA"], "url": "…", "thumb": "…" }
```

- `name` / `qualifier`: the title split on one trailing parenthetical (`Build\Show_Title`). Same-name shows then tie on `name`, instead of Meilisearch's exactness rule always ranking the plain title (*Charmed*) above the qualified one (*Charmed (2018)*). "charmed 2018" and "skins us" still match the qualifier.
- `alt_names`: from the `lezshows_show_names` repeater. SearchWP's `shows` engine never indexed the repeater, though it could still match an alternate name the write-up mentions (it found *Terra e Paixão* for "land of desire").
- `characters`: published characters on the show; `actors`: their visible actors. So "charmed mel" finds Charmed (2018).
- `character_count`: how many published characters, counted before `characters` drops repeated names, so two characters who share a name both count. The search modal shows it ("2014 · 4 characters"); before a shows reindex it falls back to the length of `characters`.
- `years`: start and finish years (via `Shows\Airdates::get()`), `"2024"` for a show still airing.
- `worth_it_rank`: Yes 3, Meh 2, TBD 1, No 0. `score`: `lezshows_the_score`.
- `stations`, `nations`: stored for filtering and display, not searched.

**Actor** (`Build\Actor_Document`):

```json
{ "id": 14089, "name": "Jorja Fox", "other_names": [], "characters": ["Sara Sidle", "…"], "shows": ["CSI: Crime Scene Investigation", "…"], "years": "1968", "bio": "…", "queer": 1, "character_count": 4, "url": "…", "thumb": "…" }
```

- `other_names`: the **Other Names** repeater (`lezactors_other_names`): former names including dead names, married names, stage names. Searchable, so "Ellen Page" finds Elliot Page, but **never displayed**: the index's `displayedAttributes` leave it out of hits, highlights and match positions, and the public search key can't fetch documents. Search Compare cuts its WordPress and SearchWP rows to the same fields. A name equal to the current title is dropped. These used to live in the excerpt; `wp lwtv migrate othernames` moves them (runbook).
- `characters`: the actor's published characters; `shows`: those characters' published shows.
- `years`: birth and death years only, never full dates (`lezactors_birth` / `lezactors_death`, stored as `Y-m-d`, `Y-n-j` or `Ymd`). **No birth year when the actor has Hide Date of Birth**; the death year stays.
- `bio`: post content as plain text (shortcodes and markup stripped), searched last.
- `queer`: `lezactors_queer` as 1/0; `character_count`: `lezactors_char_count`. Both written by `Actors\Calculations::do_the_math()`, which fires `lwtv_actor_calculated` afterwards so the document picks them up.
- Socials, IMDb/Wikidata IDs and privacy notes are never in the document, so Hide Social Media needs no rule.

**Content** (`Build\Content_Document`), posts and pages in one index:

```json
{ "id": 84567, "type": "post", "type_rank": 0, "title": "2023 Queer TV Predictions from Team LezWatchTV", "excerpt": "…", "body": "…", "categories": ["Commentary and Reviews"], "tags": ["New Year", "Predictions"], "date": 1672444800, "url": "…", "thumb": "…" }
```

- Only **published posts and pages with no password** (`Content_Document::eligible()`). Private, draft, scheduled and password-protected posts are left out; a post that gains a password loses its document.
- `type`: `post` or `page`, filterable. `type_rank`: page 1, post 0, the first tie-breaker.
- `excerpt`: the written excerpt; a post without one gets the first 55 words of its body.
- `body`: the **whole** post content as plain text (shortcodes, block comments, scripts and tags stripped; a space goes in before each tag so neighbouring blocks don't run together). Searchable, but **never displayed**: results show the excerpt. Posts average about 9k characters (max ~48k); the whole index is a few MB.
- `categories` (filterable) and `tags`: term names. Post tags are mostly show names, so they rank second.
- `date`: publish time, Unix seconds; sortable and the second tie-breaker.

## Index settings

**Defaults in code, admin changes in the database.** The defaults live in code (`Build\Index_Defaults`, one set per index type; the synonyms starter is `Search_Rules::STARTER`). There are no JSON config files. Each default set has five editable keys (`Index_Defaults::EDITABLE`): `searchableAttributes`, `rankingRules`, `filterableAttributes`, `sortableAttributes` and `stopWords`, plus `displayedAttributes`, which is not editable. `Index_Defaults::for()` returns the type's constant, and each constant carries all five editable keys (an empty list where a type has none, which is Meilisearch's own default), so every payload carries all five and sending "the defaults" really resets the server. Each document class declares its `FIELDS`, which is what an admin may choose from (`Index_Defaults::fields()`). Apply with `wp lwtv meili settings --type=<type>`; `wp lwtv meili status --type=<type>` says whether the server matches.

**Fixed settings.** `Index_Defaults::fixed()` holds what the site needs that no admin can change, so it is not in the defaults the Ranking & fields tab sees. Today that is `pagination.maxTotalHits`, set to `Facet_Search::LIMIT` (10,000) on shows, characters and actors, because Meilisearch never returns more hits than that (its default is 1,000) and the archive keyword facets would silently cut off there ([#777](https://github.com/LezWatch/lwtv-underscores/issues/777)). Content has none. `Index_Settings_Store::state()` adds them to the effective settings, so the payload and drift both cover them; drift reports `pagination` when the server is still on 1,000.

**What an admin can change** (Search → Settings → Ranking & fields, admins only): the five editable keys above, per index. An admin's changes are stored as overrides and laid over the defaults whole, key by key (`Index_Overrides::merge()`): a key that's overridden is replaced, not patched, and every other key stays as the code has it.

**The option.** `lwtv_meili_index_settings` (not autoloaded; `Index_Settings_Store`), shaped `{ version: 1, indexes: { <type>: { <key>: { value, base } } } }`. Only keys that differ from the default are stored, and the option is deleted when none are left. `base` is the fingerprint (`Index_Overrides::fingerprint()`, a hash of the value, sorted first for the keys that are sets) of the default the value replaced. Saving a value that means the same as the one already stored keeps its entry and its `base`.

**The fingerprint flag.** A key is *stale* when its `base` no longer matches the current default (the default changed in code since the admin customised it, or no `base` was recorded). The override **still applies**: the code never silently drops an admin's choice. Status, the CLI and the tab flag it, and the admin chooses **Keep mine** (`keep`: records the current default's fingerprint, applies nothing) or **Reset to default**. A stored key that no longer passes validation (a field that was removed from the documents, say) is reported as *invalid* and the default is used for that key; the other keys still apply.

**Private fields.** Some document fields are searchable but must never be shown: actors' `other_names` (it holds dead names) and content's `body`. Each document class lists them in `PRIVATE` (`Index_Defaults::private_fields()`). The browser holds the public search key and can send its own `filter`, so a private field that became filterable, sortable or a ranking tie-breaker would let anyone confirm a hidden value ("is this a dead name of that actor?"). `Index_Overrides::validate()` therefore refuses them in `filterableAttributes`, `sortableAttributes` and `rankingRules`; they may be searchable, and `displayedAttributes` (not editable) leaves them out. Searchable fields, filterable and sortable fields must be fields the type's documents have; a ranking rule is a built-in rule (`Index_Defaults::BUILT_IN_RULES`) or a `field:asc` / `field:desc` tie-breaker on a public field, each at most once, one tie-breaker per field. Bad values are refused (400 with errors by key), never repaired; any error means nothing is saved.

**`id` is locked.** `id` is always filterable (`Index_Defaults::REQUIRED_FILTERABLE`) because `reindex`'s prune deletes with `id NOT IN [...]`; a list without it is refused.

**Applying.** `Reindexer::settings_payload()` sends the effective settings (defaults plus overrides plus the fixed settings), the synonyms, the dictionary and the index's `typoTolerance`. Saving stores the override first, then applies it through the Apply job (`Index_Jobs::apply_now()`, shared with Typo tolerance); the response's `applied` says `started` or why not, and the override stays saved either way. **Drift** compares the server with the effective settings, so an admin's change is not drift ("Settings match the saved settings."). The Status tab and `wp lwtv meili status` list which keys are customised and warn about stale and invalid ones.

**REST** (`Index_Settings_Rest`, `lwtv/v1`, `manage_options`): `GET meili-settings/index-settings` (per index: defaults, effective values, which keys are customised, stale and invalid, the field lists and the job), `POST …/index-settings` `{ type, settings }`, `POST …/index-settings/reset` `{ type, key? }` (one key, or the whole index: with no `key`, or `"key": null`, every setting of that index is reset) and `POST …/index-settings/keep` `{ type, key }`.

**The defaults, per type**

**Characters:** searchable `name`, `shows`, `actors`; ranking v1.57 defaults then `role_rank:desc` (a name match wins, then the bigger role, then show-name matches); stop words `from`, `on` ("Mel from Slo-Pitch" searches as "Mel Slo-Pitch"); filterable `role`, `id`.

**Shows:** searchable `name`, `qualifier`, `alt_names`, `characters`, `actors`, `years`, `nations`; ranking v1.57 defaults then `worth_it_rank:desc`, `score:desc`; stop words `from`, `on`, `with`; no typos on `nations` (the shows default in `Build\Typo_Tolerance`; see Typo tolerance under Search settings); filterable `id`, `worth_it`, `stations`, `nations`. Nations are last, so a name match always outranks "made in": "japan" finds Japan Sinks first, then the Japanese shows. That's what lets the `kdrama` synonym group (with `south korea`) find Korean shows. A country word now lists that country's shows ("usa" ≈ 1,300 on lwtv.local).

**Content:** searchable `title`, `tags`, `excerpt`, `categories`, `body`; displayed: everything except `body` and `type_rank`; ranking v1.57 defaults then `type_rank:desc`, `date:desc` (Mika, 2026-11-25: on a tie, evergreen pages beat articles, then newer articles beat older); filterable `id`, `type`, `categories`; sortable `date`; no stop words. So "batwoman" finds the articles tagged or titled Batwoman before roundups that mention it, "show scores" and "contact" find their pages first.

**Actors:** searchable `name`, `other_names`, `characters`, `shows`, `years`, `bio`; displayed: everything except `other_names`; ranking v1.57 defaults then `queer:desc`, `character_count:desc` (Mika, 2026-11-25: when names tie, queer actors first, then more characters); stop words `from`, `on`, `in`; filterable `id`, `queer`.

The shows tie-breakers are Mika's call (2026-11-25). Plain "skins" should find the UK original (Worth It Yes beats the US remake's No), "charmed" and "night court" the new ones, "shameless" and "ghosts" the UK ones, "mistresses" the 2008 UK one, "gossip girl" the 2021 one. Score alone gets Skins wrong; recency gets Skins wrong; character count gets Night Court wrong.

**Front-end result fields.** `Modal_Config::RESULT_FIELDS` says which document fields each tab's results use; it is passed to `inc/js/meili-search.js` as `tabs[].fields`, and the modal sends them as `attributesToRetrieve`. A test keeps them inside each index's displayed set, so a private field can't be asked for.

Every search sends `matchingStrategy: "frequency"` (a per-request option, see the characters design).

## When an index isn't set up

Sync never creates an index. Meilisearch would create one on the first document add, with default settings, so the first editor save after a deploy would otherwise build a production index nobody approved.

- A queued task first checks the index exists (`Index::state()`, cached in transient `lwtv_meili_state_{uid}`: `exists` for an hour, `missing` for five minutes; any other error is `unknown`, not cached, and also skips). If it isn't, the task logs one line and returns.
- Admins (`manage_options`) see a warning on the Dashboard and LezWatch.TV screens naming each missing index and the command that creates it (`Admin_Notice`).
- Search Compare says "Index not set up on this environment".
- Only `wp lwtv meili settings` and `reindex --fresh` create an index. Running `settings --type=shows` is what switches shows on for an environment. A plain `reindex` (no `--fresh`) stops with an error on a missing index rather than creating one with default settings.
- While the server is unreachable, the admin notice re-checks at most every five minutes per index, so admin pages don't wait on a timeout each load.

When a front-end search is built on Meilisearch, it must fall back to regular WordPress search when the server or an index is unavailable (Mika, 2026-11-25).

## Commands

```
wp lwtv meili status   [--type=characters|shows|actors|content|all]
wp lwtv meili settings [--type=…]                     # create the index if missing, apply the defaults
wp lwtv meili reindex  [--type=…] [--dry-run] [--fresh] [--batch=500]
wp lwtv meili sync <id>                               # one post, in every index it affects
wp lwtv meili synonyms apply|show                     # the Search Rules page's synonyms, every index
wp lwtv meili dictionary apply|show                   # the dictionary (Search → Settings → Dictionary), every index (reprocesses each)
wp lwtv migrate othernames [--dry-run] [--show-review] [--clear=<ids>] [--yes]  # actor excerpts → Other Names (runbook)
```

`--type` defaults to `characters`, so commands from before the shows index do what they always did; a typo stops with the list of valid types. Every command prints `Index: <uid> on <host>` before touching an index. `reindex --fresh` deletes and recreates the index, then applies settings: that is also the upgrade path after a Meilisearch version change, since indexes are fully derived from WordPress and never backed up.

## Sync

Hooks only queue work through `lwtv_plugin()->schedule_task()` (Action Scheduler, 5-second delay, one pending task per post per index), so the search server can't slow or break a save. Which indexes an event queues is `Build\Sync_Routes`; which documents in each is worked out when the task runs.

| Change | Hook | Queues |
| --- | --- | --- |
| Character saved | `acf/save_post` (priority 30, after the link table) | characters, shows, actors |
| …and the shows and actors it had before the save (so one it left drops its name) | `acf/save_post` priority 5 records them | shows / actors, for each |
| Show saved (Worth It, alternate names, airdates, terms) | `acf/save_post` | shows only |
| Actor saved (privacy and other names are ACF meta) | `acf/save_post` | characters, shows, actors |
| Any of the three renamed while published (any path: quick edit, REST, CLI) | `post_updated` + `Build\Change_Filter` | characters, shows, actors |
| Any of the three in or out of publish (trash, unpublish, private, scheduled publish) | `transition_post_status` | characters, shows, actors |
| Character deleted | `before_delete_post` priority 5 (before the link table drops its rows at 10) | characters; shows and actors, for each of its shows and actors |
| Show deleted | `before_delete_post` | shows |
| Actor deleted | `before_delete_post` | actors |
| Show score recalculated (save, calculation task, `wp lwtv calc`) | `lwtv_show_score_updated`, fired in `Calculations::do_the_math()` | shows |
| Actor counts / queer flag recalculated (after an actor or character save, `wp lwtv calc`) | `lwtv_actor_calculated`, fired in `Actors\Calculations::do_the_math()` | actors |
| Post or page saved (any edit: the body is indexed; posts aren't ACF-driven). Revisions, autosaves and auto-drafts are skipped | `save_post` | content |
| Post or page renamed while published, or in or out of publish (trash, restore, unpublish, private) | `post_updated` / `transition_post_status` | content |
| Post or page deleted | `before_delete_post` | content |

Tasks are `lwtv_meili_characters_task`, `lwtv_meili_shows_task`, `lwtv_meili_actors_task` and `lwtv_meili_content_task`, each with the changed post's ID. A task re-syncs the post's own document in its own index (added if published, deleted otherwise, deleted if the post no longer exists), or fans out to `affected_by()` in 100-document requests.

Failures are logged to the `meilisearch` debug topic (tick it under LezWatch.TV → Debugging) and dropped. To repair drift, run `wp lwtv meili reindex --type=all`: it re-sends every published post, then deletes every document whose `id` isn't in that set (`POST /indexes/{uid}/documents/delete` with `id NOT IN [...]`, built by `Build\Prune_Filter`, which refuses an empty set). Search keeps working throughout; `--fresh` empties the index first.

Known gaps: force-deleting a published show or actor (skipping the trash) drops its link rows before any fan-out can read them, so dependent documents keep the old name until the next `reindex`. Deleting an actor removes their own document but doesn't update the characters and shows that named them. Renaming a tag or category doesn't re-sync the posts that carry it (no term hook): run `wp lwtv meili reindex --type=content`.

The content task reads terms 5 seconds after `save_post`, so terms and meta the block editor saves after that hook fires are picked up.

## Search Compare

**Search → Compare** (`manage_options`). A comparison tool: a Characters / Shows / Actors / Content switch and one search box, with one column per search backend, each showing rank order, result count and timing (round trip and server time). Columns sit side by side where they fit and stack at phone width.

- **Meilisearch** is queried straight from the browser with the search key.
- **WordPress** is WordPress's own search, what the site falls back to: `GET /wp-json/lwtv/v1/meili-compare/wordpress?q=&type=` runs a secondary `WP_Query` with `s` on the index's `post_types()` (shows, characters and actors each their own post type; content searches posts and pages), published only, top 20, relevance order. Being a secondary query, the search page's and SearchWP's main-query hooks leave it alone.
- **SearchWP** is drawn only while `class_exists( '\SearchWP\Query' )`: PHP decides, and the script draws only the columns it's given. `GET /wp-json/lwtv/v1/meili-compare/searchwp?q=&type=` runs SearchWP's engine of the same name (`characters`, `shows`, `actors`; content has no engine of its own, so it uses `default` via `Index::searchwp_engine()`). For content it is thin: `default` returns its top 20 across every post type, and only the posts and pages among them are shown. The column and route come out in the SearchWP cleanup PR ([runbook](../runbooks/retiring-searchwp.md)).

Both routes are read only and go through one helper (`Compare_Page::results()`): run the search for IDs, build the index's documents (which skips anything unpublished, password-protected or hidden), and cut them with `Build\Compare_Search::cut()`: the index's displayed fields, then minus its private fields (`Index_Defaults::private_fields()`), so an actor's `other_names` and a post's `body` never reach the browser, which also holds the public search key. Show rows add the qualifier, years, Worth It, score and the first few characters; actor rows add years, a queer marker and the first few characters; content rows add the type, year and first few tags.

## Search modal

The header search button opens a Meilisearch modal when the switch says so (Search → Settings, or `LWTV_MEILI_MODAL` while it's defined; `'everyone'` on production since 8.0.0). It searches all four indexes in one request and shows the results under four tabs with counts: Shows, Characters, Actors and Posts (the content index).

**Switch.** `Build\Modal_Switch::enabled( <effective switch>, configured, can edit_posts )`, where the effective switch is `LWTV_MEILI_MODAL` while it's defined, otherwise the Search Settings option (`Search_Settings_Store::effective()`): `'editors'` gives it to users who can edit posts, `'everyone'` to all. A typo, `true` or anything else is off. It's also off when the search key equals the indexing key (`Config::search_key_is_public()`), so a wp-config slip can't print the indexing key into every page. Logged-in users skip the page cache, so `'editors'` can't leak into cached pages; `'everyone'` prints the same markup for everyone. `Search_Modal` is the WordPress glue, exposed as the template tags `lwtv_plugin()->meili_modal_enabled()` and `meili_modal_config_json()`. Both exist even when the module isn't configured; they report off.

**Config.** `Build\Modal_Config::build()` shapes the JSON the browser reads: `url`, `key` (the search key; the indexing key is never passed in), `searchPage`, `limit` 10, `debounce` 150, `timeout` from Search Settings (default 2000; real JSON numbers, via `wp_json_encode`, never `wp_localize_script`), `tabs` in the fixed order shows, characters, actors, content (`type`, `uid`, `label`, singular and plural count patterns), and flat `strings`. It is printed as `<script type="application/json" id="lwtv-meili-config">` with `JSON_HEX_TAG | JSON_HEX_AMP`, so no string can close the script element. The `lwtv_meili_modal_config` filter can change it; it exists for debugging the fallback (a bad `url` or uid). Never add the indexing key.

**Markup.** `template-parts/header/searchbox-meili.php`. `navbar.php` uses it instead of `searchbox-searchwp.php` for both triggers (the compact one beside the hamburger and the bar-mode one) and, after `</nav>`, renders the dialog part once: a native `<dialog id="lwtv-meili-dialog">` with the input (inside a `<form>` to `/?s=`, so Enter goes to the results page), a `role="tablist"` of `role="tab"` buttons, one `role="tabpanel"` per tab, a polite `#lwtv-meili-status`, plus, outside the dialog, `#lwtv-meili-announce` (for the fallback message, heard after the dialog closes), one `<template id="lwtv-meili-icon-{type|page}">` per row icon, the config, and, only while SearchWP's Modal Search Form is active (`function_exists( 'searchwp_modal_form_trigger' )`), SearchWP's trigger inside `<span hidden data-lwtv-meili-fallback>` so its modal stays queued. With SearchWP deactivated there is no fallback span. Outside a `display: none` wrapper on purpose: the compact trigger's wrapper is hidden at xl.

**Preconnect.** While the modal is on for the request, `Search_Modal::resource_hints()` (on `wp_resource_hints`) adds `<link rel="preconnect" href="{origin}" crossorigin="anonymous">`, so DNS, TLS and the CORS preflight's connection are warm before the first search starts its 2-second clock. `crossorigin` matters: the search is a CORS fetch, which uses the anonymous connection pool. The origin comes from `Build\Modal_Config::origin()` (scheme, host and port; '' for anything but http(s)).

**Script.** `inc/js/meili-search.js`, a script module enqueued only when the modal is on. After a 150 ms pause it sends one `POST /multi-search` (not federated) with `limit: 10`, `matchingStrategy: 'frequency'`, `showRankingScore: true` and only the fields each row draws. Each search gets a sequence number; a newer search aborts the older request and stale responses are dropped. Until the visitor picks a tab (click or arrow keys), each response selects the tab whose top hit has the highest `_rankingScore` (ties in tab order, empty tabs never). That changes `aria-selected` and the visible panel, never focus. Index text reaches the page only through `textContent` and `setAttribute`. Shows add "Also known as" with `altNamesMatching()`, a port of `Alt_Names::matching()` with `remove_accents`: `fold()` strips combining marks and maps the letters that don't decompose (ø, ł, æ, œ, ß, đ, þ…) the way `remove_accents()` does. Languages aren't in the index, so names only. While focus is in the tabs or results, a response doesn't auto-select a tab, and a focused row keeps focus (same position) through the redraw. Keys pressed during IME composition are left to the IME. The pure helpers (`fold`, `altNamesMatching`, `strongestTab`, `statusText`) are exported, so they can be checked from the console: `await import( '/wp-content/themes/lwtv-underscores/inc/js/meili-search.js' )`. The module only starts when `#lwtv-meili-config` is on the page.

**Fallback.** A network error, any non-2xx (a missing index fails the whole multi-search with 400) or no answer within the Search Settings timeout (default 2 seconds) triggers it. With SearchWP deactivated (production since 8.0.0) there's no SearchWP modal on the page, so the modal stays open, says search is unavailable and links to `/?s=<query>`, the results page, which falls back to WordPress's own search in turn. Only while SearchWP's modal is on the page does the modal close and click the hidden SearchWP trigger instead, then put the query in SearchWP's input and fire `input` and `keyup` so its live search runs; from then on, for that page view, the search button opens SearchWP. Either way the console gets `LWTV search: falling back to SearchWP <status>` (the wording predates SearchWP's deactivation), never the key. An inline ES5 guard (`#lwtv-meili-guard`) sends the button to SearchWP's modal when it's there, otherwise to the search page, until the module sets `<html data-lwtv-meili-ready>`, so it never does nothing: not when the module doesn't load or parse, not without `dialog.showModal()`, not when the config is unreadable or `start()` fails. Modal searches don't reach SearchWP's search log; that's intentional.

## Search results page

When the modal's switch is on for the request (`Search_Modal::enabled()`, the same decision), the full results page (`search.php`) comes from Meilisearch too. Meilisearch decides the order and WordPress renders the rows: only IDs come back from the index, so nothing in the index changed for it.

**Hook order.** `Search_Page::maybe_search()` runs on `pre_get_posts` at -10, before SearchWP's `Native::init` (0) and FacetWP's request handler (999). It only acts on the front-end main search query with a non-empty `s`: not admin, feeds, admin-ajax (SearchWP's live search) or REST, and never on a secondary `WP_Query`. It reads `s` the way core's own search does: `wp_unslash()` (the query var still carries WordPress's slashes) and, for a pretty `/search/<term>/` URL, `urldecode()`. `type` goes through `Build\Search_Params::type()` (a known tab or null) and `paged` through `Search_Params::paged()`: the raw `?paged=` first, because WP_Query has already `absint()`ed its copy (-5 would become 5), capped at `Search_Params::MAX_PAGE` (1000) so the offset stays an int.

**The request.** One server-side `POST /multi-search` with the **search key** (`Client::multi_search()`; the indexing key has no `search` action), with the Search Settings timeout (default 2 s; `Search_Modal::timeout_seconds()`). `Build\Search_Request::body()` builds one query per index in tab order, each `matchingStrategy: 'frequency'`, `showRankingScore: true` and `attributesToRetrieve: [ 'id' ]`. The selected tab gets `limit` 20 at `offset ( paged - 1 ) × 20`; the others `limit` 1, enough for their counts. With no `type`, every index gets a first page, so one request both picks the tab and fills it, and `paged` is ignored. The term is data in the JSON body, never in a filter string. `Build\Search_Results::parse()` reads counts (`estimatedTotalHits`), the tab (the given one, or the modal's strongest-match rule), the IDs in order, and the page numbers; a response of the wrong shape throws. When `paged` is past the end, it asks for one retry at the last page's offset (`Search_Request::retry_body()`, `Search_Results::retry_ids()`).

**Loading the posts.** One `get_posts()` with the five post types, `post_status` publish, `post__in` the IDs and `orderby` `post__in`. An ID WordPress doesn't return (a stale index) is skipped; the page doesn't re-query to fill the gap. Each row also gets its index document, built fresh by that tab's `Index::documents()`, so the detail line uses the same values as the modal.

**The short-circuit.** Only once Meilisearch has answered, `hand_over()` adds three filters, each matching that one `WP_Query` by identity: `searchwp\native\short_circuit` (SearchWP's native search skips it), `facetwp_is_main_query` → false (FacetWP's SearchWP integration would otherwise run its own `SWP_Query` for the main search; the results page has no facets), and `posts_pre_query` at 1000, which hands the main query the loaded posts and sets `found_posts` and `max_num_pages`, so core's `LIKE` search doesn't run either. It also sets the query's `paged` to the clamped page (page 1 when no posts loaded), so an empty tab at `&paged=3`, or a later page whose hits are all stale, isn't a 404. Checked live: with the switch on, `did_action( 'searchwp\query\before' )` is 0 and no SQL contains the term.

**Template tag.** `lwtv_plugin()->meili_search_results()` returns null unless this request was served from Meilisearch; otherwise `q`, `type`, `counts`, `page`, `pages` and `rows` (`post`, `type`, `document`). `search.php` branches on it and renders `template-parts/search/meili-tabs.php` (a `<nav aria-label>` list of links, `aria-current="page"` on the current tab), `meili-row.php`, `meili-pagination.php` (`paginate_links()` in a `<nav aria-label>`, keeping `s` and `type`) and `meili-empty.php` (the empty-tab message with links to tabs that have hits, or `content/none` when nothing matches anywhere). Rows use `get_the_post_thumbnail()` at `character-img` (people) or `postloop-img` (shows, posts) with `alt=""` (the row forces it past the site's `auto_alt_fix`), and `Alt_Names::matching()` with language labels for "Also known as". Styles: `scss/addons/_meili-search-page.scss`, dark overrides in `_colors-dark.scss`. `searchform.php` drops its SearchWP scope radios while the switch is on.

**Debugging hooks.** `lwtv_meili_search_request` (the body, before sending; a bad uid exercises the fallback) and `lwtv_meili_search_ids` (the chosen tab's IDs, before loading; a fake ID shows the stale-hit path).

**Fallback.** A `WP_Error` (transport, non-2xx, timeout, or a 2xx without `results`) or a response `parse()` rejects is logged to the `meilisearch` debug topic (as `Search page fell back to SearchWP: …`, wording that predates SearchWP's deactivation), and nothing is hooked: the main query runs exactly as it does with the switch off, which is WordPress's own search now that SearchWP is deactivated (SearchWP's, if it were active again), and `search.php` renders its card grid. With the switch off or the module unconfigured, the page is byte-for-byte what it was. Search logging is dropped while the switch is on; SearchWP's own log is already off.

**Accepted gaps.** SearchWP Redirects and Custom Results Order only ran inside SearchWP's query, so they never applied while the switch was on. Both were dropped rather than ported (Mika, 2026-11-26; see the retiring-SearchWP runbook), which is what let the switch go to `'everyone'`, and both plugins are now deactivated with SearchWP.

## FacetWP keyword facets

`FacetWP_Engine` adds three engines to FacetWP's search-facet dropdown: `meili_shows`, `meili_characters` and `meili_actors` ("Meilisearch – Shows" and so on), through `facetwp_facet_search_engines`. It answers any search facet set to one of them through `facetwp_facet_filter_posts`, at priority 20, after FacetWP's own SearchWP integration, which ignores anything that isn't `swp_*`. Design: `docs/superpowers/specs/2026-11-26-meilisearch-facetwp-engine-design.md`.

- **The request.** One `/multi-search` query to that type's index, with the search key, the Search Settings timeout (default 2 s), `matchingStrategy: 'all'` (every word must match, so the box narrows the list), `limit: 10000` (`Facet_Search::LIMIT`), and only `id` retrieved. Built and read by `Build\Facet_Search`. The index's `pagination.maxTotalHits` is set to the same number (see Fixed settings under [Index settings](#index-settings)); with Meilisearch's default of 1,000 a common keyword ("the", or a prefix like "mar") lost every match past the first 1,000, which an A–Z sort hid.
- **The result.** The hit IDs, in Meilisearch's order, limited to `FWP()->unfiltered_post_ids`, so the archive's other facets keep narrowing. With "order by relevance" on, FacetWP keeps that order. An empty keyword returns `'continue'`.
- **The switch.** The Search Settings switch (or `LWTV_MEILI_MODAL` while defined), through `Search_Modal::enabled()`. A request it doesn't cover gets the fallback below.
- **The fallback.** Any failure (transport, non-2xx, timeout, malformed response) is logged to `meilisearch`, and the keyword goes to FacetWP's own WordPress search. SearchWP is deactivated; if it were active again, its same-type engine would run instead, the way FacetWP's SearchWP integration runs it.
- Registered only when the module is configured and FacetWP is active. Nothing changes until a facet's engine is switched in FacetWP's settings, which live in the database, not the repo.

## Search rules

**Search → Rules** (`manage_options` only) edits the synonyms that apply to all four indexes. The dictionary shares their option but is edited on **Search → Settings → Dictionary** (see [Search settings](#search-settings)), because every dictionary change reprocesses every index. Both are editorial, so they live in the database, not in the index defaults. Design: `docs/superpowers/specs/2026-11-26-meilisearch-search-rules-admin-design.md`; the dictionary: `docs/superpowers/specs/2026-11-30-meilisearch-tasks-dictionary-design.md` (it moved off Rules afterwards).

**The option.** `lwtv_meili_search_rules`, not autoloaded:

```
{ version: 1,
  synonyms: { two_way: [ [ "faq", "frequently asked questions" ], … ],
              one_way: [ { from: "tlw", to: [ "the l word" ] }, … ] },
  dictionary: [ "9-1-1", "sci-fi", … ],
  pins: [], redirects: [],          // reserved: kept on save, never read or shown
  applied: { at: <unix>, indexes: { <type>: { status, task } } },
  applied_dictionary: { … the same shape; only `wp lwtv meili dictionary apply` writes it … } }
```

`status` is `applying`, `ok`, `not set up`, or a log-safe error (Meilisearch's code and message, or the transport message; never a key).

**Validation.** `Build\Search_Rules` (pure, unit-tested). `normalize( $raw, $stop_words )` trims each word, collapses inner whitespace and lowercases it (`mb_strtolower`); it drops empty words, empty groups, blank one-way rows, non-string words (ints are cast) and invalid UTF-8, and ignores every key but `two_way` and `one_way`. Errors (they block the save): a group with fewer than 2 words, a one-way entry without a `from` or without a `to` other than itself, the same word in two groups (flagged on both rows), the same `from` twice, a word over 100 characters, a group of more than 20 words or an entry finding more than 20 (a group of n words becomes n keys, so this keeps the settings payload small), more than 500 groups or 500 one-way entries (one error with `row: -1`). A word that is a stop word in any index is a warning; the save goes through. Each message carries `kind` and `row`, the row's index in the input. `to_meilisearch()` turns the list into Meilisearch's map (a group of n words gives n keys, a one-way entry gives one; merged, de-duplicated, sorted), and `same()` compares two maps ignoring order. The stop words are the union of `stopWords` across the index defaults, read at runtime.

**The dictionary.** Meilisearch's `dictionary` setting keeps a term whole that the tokenizer would otherwise split at its spaces or punctuation ("9-1-1", "J. R. R."). It does nothing for a single word: "supercorp" and "WayHaught" already match as one word in any case, and linking a ship name to its characters is a synonyms job. `Build\Dictionary` (pure, unit-tested): `normalize( $raw )` trims and collapses whitespace, drops non-strings, empty strings and invalid UTF-8, de-duplicates case-insensitively (first spelling kept, spelling not lowercased); errors (they block the save) are more than 100 terms (`row: -1`) or a term over 64 characters; a term of only letters and digits gets the warning "Already searched as one word, so the dictionary won't change it." and still saves. `same()` compares two lists ignoring order and case. **Every dictionary change makes Meilisearch reprocess each index**, so the Dictionary tab saves only after a confirm that says so.

**Export and import** are synonyms only. `Build\Rules_Export` (pure, unit-tested). `export( $synonyms )` is the file: `{ version: 1, synonyms }`; `GET meili-rules` and every save return it as `export`, and Export downloads it. `parse()` reads a decoded file back (also bare `{ two_way, one_way }`), checking shape only, and returns `{ synonyms, ignored }`. Files exported while the dictionary was on Rules are `{ version, synonyms, dictionary }`: their synonyms import as usual and the dictionary is not imported; `ignored` is `{ dictionary: <term count> }` when it had terms (an empty or malformed one is ignored quietly). The Dictionary tab has no file export or import: it holds at most 100 terms, and its chips take a pasted comma-separated list, so the Rules import shows an old file's terms as one comma-separated line to paste there.

**Applying.** `Search_Rules_Store` (WordPress glue, shared by REST and the CLI). `save()` validates the synonyms, writes the option, then `apply( [ 'synonyms' ] )`, so saving synonyms never resends the dictionary (and never reprocesses an index). `import()` parses the file and goes through `save()` with its synonyms, adding `ignored`. `store_dictionary()` validates and writes the dictionary without applying it (the Dictionary tab applies it through each index's Apply job). `apply( $keys )` (default both; the Rules page's Apply again sends only synonyms, the CLI's `dictionary apply` only the dictionary) writes its result to each key's own block (`applied` for synonyms, `applied_dictionary` for the dictionary); `refresh( $key )` polls one block. It never waits: for each index it drops the cached state and checks again, and only an index that exists gets `PATCH /indexes/{uid}/settings` with just those keys (Meilisearch merges a partial update, so the rest stays; there is no `PATCH …/settings/dictionary`, the sub-route takes `PUT`) and `Client::SHORT_TIMEOUT`. The returned `taskUid` is stored as `applying`. A missing index is `not set up` and gets no request, because a settings update on a missing index creates a bare one. An index whose state can't be read (server down) gets an error and no request. `refresh()` polls each `applying` task once: `succeeded` → `ok`, `failed`/`canceled` → its code and message. Before writing it re-reads the option and only updates an entry whose stored task is still the task it polled, so an older save can't mark a newer one `ok`. Saving the option never depends on the server. The `lwtv_meili_search_rules_indexes` filter (`Index[]`) exists for live checks only.

**REST** (`Search_Rules_Rest`, `lwtv/v1`, every route `manage_options` plus the REST nonce):

| Route | Does |
| --- | --- |
| `GET meili-rules` | `{ rules: { synonyms }, applied (after refresh()), warnings, export, stop_words, indexes: [ { type, uid, label, state } ], starter }`. `starter` is `Search_Rules::STARTER`, or null once the list isn't empty. |
| `POST meili-rules` `{ synonyms }` | Validate, save, apply the synonyms. `200 { rules, export, applied, errors: [], warnings }`, or `400` `lwtv_meili_rules_invalid` with `data.errors` and `data.warnings`, saving nothing. |
| `POST meili-rules/import` `{ file }` | Validate, save and apply an export's synonyms. `200` with the POST shape plus `ignored` (`{}`, or `{ dictionary: <terms> }` for an older file), or `400` `lwtv_meili_import_invalid` with `data.errors` and `data.warnings` (a file that isn't an export is one error, `kind: 'file'`, `row: -1`). |
| `POST meili-rules/apply` | Re-apply the saved synonyms. `{ applied }`. |
| `GET meili-rules/test?q=` | One `multi-search` (search key, server-side) with a query per set-up index: `limit: 3`, `matchingStrategy: 'frequency'`, `id`/`name`/`title` only. `{ results: [ { type, label, hits: [ { id, title } ] } ] }`; a transport error is a 502. |

**CLI.** `wp lwtv meili settings` and `reindex --fresh` send the defaults plus the option's synonyms and dictionary, so neither wipes them. `status` checks each index's `synonyms` and `dictionary` against the option and, on a mismatch, says to run `wp lwtv meili synonyms apply` or `wp lwtv meili dictionary apply`. Each `apply` re-sends only its part to every index that exists and waits (up to 30 s); `show` prints the saved list.

**The app.** `meilisearch/admin/` is its own npm workspace (`@lwtv/meili-admin`), built by `wp-scripts build` into `admin/build/` (gitignored, built by CI's `npm run build:workspace`, like the blocks). React, `@wordpress/components`, `api-fetch` and `i18n` are WordPress's own (externals). **The menu.** `Search_Menu` adds the top-level **Search** admin menu (position 3, right after LezWatch.TV; icon `lwtv/meilisearch` from `assets/images/admin-icons/meilisearch.svg`, falling back to `dashicons-search` before WP 7.2). It opens Settings; its slug is `Search_Menu::PARENT` (`lwtv_meili_settings`), which Rules and Compare use as their parent. The order (Settings, Rules, MS Logs, Compare) comes from each page's `admin_menu` priority: 20, 21, 22, 23. Page URLs don't depend on the menu: `admin.php?page=lwtv_meili_settings`, `?page=lwtv_meili_rules`, `?page=lwtv_meili_logs` and `?page=lwtv_meili_compare`. `Search_Rules_Page` adds the Rules submenu item, prints `#lwtv-meili-rules-root`, and on that screen only enqueues `build/index.js`, `build/style-index.css` and `wp-components`, with `window.lwtvMeiliRules = { restPath, pollMs: 2000, pollMaxMs: 60000 }`. Without a build it shows a notice to run `npm run build:workspace`. Layout: two columns. On the left, three cards: Save and apply with the status line ("Applied to N of N set-up indexes · time"), Test a search, and Export and import; the column sticks below the admin bar while the list scrolls. On the right (up to 52rem), a **Synonyms** heading over tabs for Two-way groups and One-way (each tab shows its row count and error count; `Tabs.js` is a hand-rolled WAI-ARIA tablist so the app can switch to the tab holding an error before focusing it), and a second Save and apply at the bottom. All tab panels stay mounted. The app sends rows in the order it shows them, so the API's row numbers land on the right rows. It polls `GET` every 2 seconds while anything is `applying`, for up to 60 seconds. Text from the API is rendered as React text only. `.lwtv-rules` is a CSS size container: below 42rem of its own width (not the window's, since the admin menu takes a varying share) the columns stack, actions first, and nothing sticks. Export downloads the server's `export` file; import parses in the browser for a preview (group and one-way counts, plus an older file's dictionary terms as a comma-separated line with a link to the Dictionary tab), confirms in a modal, then sends the file to `POST meili-rules/import`. After an import that left terms out, the notice repeats them with an **Open the Dictionary tab** button.

## Search settings

**Search → Settings** (`manage_options` only), the first page under the Search menu (it's where the menu opens), followed by Rules and Compare. Five tabs: Status (opens first), General, where each section sits as a row with its heading beside its controls (stacked on phones), Typo tolerance, Ranking & fields (see [Index settings](#index-settings)), and Dictionary (`&tab=dictionary`). Design: `docs/superpowers/specs/2026-11-26-meilisearch-settings-page-design.md`.

**General.** The connection overrides, the switch and the fallback timeout, in one autoloaded option, `lwtv_meili_settings` = `{ version: 1, switch: off|editors|everyone, timeout_ms, url, prefix }` (default off, 2000, `''`, `''`). **Connection Settings** (the top row): the URL and prefix fields are greyed out while their define exists (a POST of that field gets 409). Only overrides are stored: an empty field, or a value equal to the default, saves `''`, so a copied database works out its own defaults instead of keeping another site's. `Build\Connection` checks them (URL: `https` with a host, or `http` only for a local host (`localhost`, `127.0.0.1`, `*.local`, `*.test`), because the indexing key goes to it; no spaces, user name, password, query or fragment; scheme and host lowercased, trailing `/` dropped; prefix: trimmed, lowercased, trailing `_` dropped, then `^[a-z0-9_-]{1,40}$`). A connection change while any index has a running job is held back (`lwtv_meili_settings_busy`, 409 when nothing else was sent): the rest of the same save still goes through, and the response's `connection_busy` says to save the connection again later. A define-locked field is refused as locked first, with `data.errors` by field. As a backstop, every job records a fingerprint of the URL and index uid when it starts (`Index_Job::fingerprint()`, no keys), and a step that finds a different one fails the job with "The search connection changed while this job ran." Validation messages are mapped to translatable strings by field in the REST classes; the pure classes stay English-only. After a connection change the response carries `health { ok, message, access, prefix }`: `/health` at the newly resolved URL (sent without any key), then, if it answered, one keyed `index_stats` call on that prefix's shows index, where 401/403 sets `access` false (the keys are scoped to another prefix). An unreachable server, or a prefix the keys can't reach, is still saved, with a warning. The Status tab shows where the host and prefix come from: (wp-config.php), (saved) or (default). `Search_Settings_Store` reads it; `Build\Search_Settings` (pure, unit-tested) validates it: the switch must be one of the three strings exactly, and the timeout an int from 500 to 5000 in steps of 100. Bad input is refused (400), never clamped. **The constant wins:** while `LWTV_MEILI_MODAL` is defined, the effective switch is its value (read by `Modal_Switch::mode()`), the page shows it greyed out with a note, and a POST of `switch` gets 409. On the first GET while it's defined with a valid value and the option has no switch, `seed()` copies it into the option, so removing the define later changes nothing for visitors. The timeout feeds the modal (`Modal_Config`, ms) and the results page and FacetWP engines (`Search_Modal::timeout_seconds()`, a float, so `Client::multi_search()` takes fractional seconds). The fallback line is read-only: SearchWP while `\SearchWP` exists, otherwise WordPress search. The page warns that a change to or from Everyone (or a timeout change while it's Everyone) reaches logged-out visitors only as nginx's cached pages expire; it never purges.

**Status.** One `GET …/status` call: server health (one `/health` call; when it fails, every index is `unknown` and nothing else is called), host and prefix with where each comes from (`host_source`, `prefix_source`), which keys are set (booleans only), the switch, the timeout, whether Action Scheduler is there, and per index: state, documents, indexing, settings drift (`Build\Settings_Drift::differs()`, the same comparison `wp lwtv meili status` uses, skipping `synonyms`, including `typoTolerance`) and whether its synonyms and its dictionary match the saved ones (`synonyms_match`, `dictionary_match`). **Layout** (design: `docs/superpowers/specs/2026-11-27-meilisearch-status-tab-design.md`): a 300px connection rail (a `<dl>`: Host, Prefix, Indexing key, Search key, Keys differ, Search, Timeout; each source shown under its value as wp-config.php, set on this page or default; Refresh status at the foot) beside an Indexes card, stacked below 782px. The card's header gives the total documents; each index is a `<li>` with its name, uid, count, a share-of-total bar (`aria-hidden`, at least 2% when the index isn't empty, none when it's empty or unknown, filled in `--wp-admin-theme-color`), a facts line (state, Indexing…, Settings match/differ: names, Synonyms match/differ, Dictionary matches/differs, the job via `shared/jobText.js` or No active job) and its actions: **Apply settings** (when it drifts), **Reindex** (when it exists), **Set up** (when it's missing) and **Cancel** (while a job runs). Set up and Reindex are off without Action Scheduler or the indexing key. Notices above the columns: a failed request or job, the server being unreachable (with its message), and Action Scheduler missing. Status is never colour alone; announcements (refreshed, job started, cancelled, finished) go through the screen's one live region. **Task history** is its own page, **Search → MS Logs** (`Search_Logs_Page`, `?page=lwtv_meili_logs`, `manage_options`; mounts `logs/LogsApp.js` from the same admin bundle with `window.lwtvMeiliSettings`). It loads `GET lwtv/v1/meili-settings/tasks` on open and on its Refresh button (announced in its live region); a failed load shows only the error, not older rows. The route calls `GET /tasks?indexUids=<this site's four uids>&limit=15` with the indexing key (`/tasks` covers every prefix on the server); `Build\Task_Rows` (pure, unit-tested) keeps only this site's indexes and only `uid`, index label and uid, `type`, `status`, `duration_ms` (from the ISO 8601 `duration`), `enqueued_at`, `finished_at` and `error { code, message }`. A task's `details` (a settings task carries the whole payload) and the error's `link` never leave the server. A server error comes back as `{ tasks: [], error }` with a 200. Nothing is cached. The table (Task, Index, Type, Status, Duration, Finished) shows status as a text pill and stacks into labelled blocks below 600px; a failed task's "Show error" reveals `code — message`. Jobs are what WordPress started; tasks are what the server did, including CLI runs and syncs on save.

**Typo tolerance.** The third tab: an Indexes rail beside one index's settings and a Test card (design: `docs/superpowers/specs/2026-11-27-meilisearch-typo-tab-design.md`). Option `lwtv_meili_typo` = `{ version: 1, indexes: { <type>: block } }` (**not** autoloaded; `Typo_Store`), where a block is `{ enabled, oneTypo, twoTypos, disableOnWords, disableOnAttributes, disableOnNumbers }`. Only blocks that differ from the defaults are stored, and the option is deleted when none are left. **The defaults live in code** (`Build\Typo_Tolerance::defaults()`), next to `Index_Defaults`, not in it. They equal what search did before: 1 typo from 5 letters, 2 from 9, and shows never allow typos on `nations`. `Build\Typo_Tolerance` (pure, unit-tested) checks a block (`oneTypo` 1–8, `twoTypos` above it and at most 20, up to 100 words of up to 100 characters, attributes only from the index's effective `searchableAttributes` (the defaults plus any Ranking & fields override; a field switched off as searchable is dropped from `disableOnAttributes` when applied and shown as "(removed: no longer searchable)"); refused, never clamped; one bad field in a stored block means the defaults for that block, after splitting off attributes the index no longer searches as `removed`). **Payload:** `Reindexer::settings_payload()` sends the effective settings, the synonyms and this index's `typoTolerance`, so Apply settings, Set up, Reindex and `wp lwtv meili settings` all carry it. **Drift:** `Settings_Drift::differs( $defaults, $live, $typo )` appends `typoTolerance` when the live object differs (key and list order ignored); the Status tab and `wp lwtv meili status` (its own warning line) both pass it. **Routes** (`Typo_Rest`, `manage_options`): `GET lwtv/v1/meili-settings/typo` (rows of `{ type, label, settings, removed, defaults, is_default, attributes, job }` plus `limits`), `POST …/typo` `{ type, settings }` and `POST …/typo/reset` `{ type }`. A save is stored first, then applied with the Apply job; `applied` says `started`, or why not: `job_running`, `unreachable` or `not_set_up` (decided in that order before starting anything), or `not_applied` with the job runner's `reason` when starting still fails. The tab reloads each time it's shown, so a job run from the Status tab shows up; a block's draft resets only when its saved values change, and unsaved-edit tracking compares lists sorted. The block stays saved either way; Status shows the drift and Apply settings catches it up. **The tab.** The rail lists the four indexes ("Using defaults", "Customised" or "Unsaved changes") with an icon for each index's *last job* from `GET …/typo` (Applying, Applied, Apply failed; none when there's no job or it was cancelled); it is not a live comparison, which is Status's job. The choice is kept in the URL as `typo_index` (the Ranking & fields tab uses `ranking_index`), and the page tab as `tab` (`status`, `general`, `typo`, `ranking` or `dictionary`, read and written by `SettingsApp.js`; anything else opens Status), so `admin.php?page=lwtv_meili_settings&tab=typo&typo_index=actors` opens straight to Actors. Every index's block stays mounted, so switching index never discards a draft, and a `beforeunload` guard covers any unsaved edits. New saved values from a reload or poll (another tab or admin) replace a draft only when it wasn't edited; otherwise the edits stay and a warning offers to load the saved settings. The form checks the server's limits as you type (one typo 1–8, two typos above it and at most 20) and blocks Save on an error; the example line is built from the two numbers; exact words are a chip input (`admin/src/settings/WordChips.js`: Enter or a comma adds, Backspace removes the last, each remove button names its word), cleaned the server's way (spaces collapsed, lowercased, de-duplicated, at most 100 of up to 100 characters). A sticky action bar counts unsaved settings. Reset confirms first: a customised index is reset and applied at once; one already on the defaults just drops its unsaved edits. While a job runs on the index the form and Test are disabled and the card is `aria-busy`; the tab polls and says when it finishes. The Test card uses the Rules test route and shows that index's top three.

**Dictionary.** The fifth tab (`&tab=dictionary`): one list of terms for every index, stored where it always was (`lwtv_meili_search_rules.dictionary`, validated by `Build\Dictionary`; see [Search rules](#search-rules)), so `settings_payload()`, Status's `dictionary_match`, `Settings_Drift` and the CLI see it unchanged. **Routes** (`Dictionary_Rest`, `manage_options`): `GET lwtv/v1/meili-settings/dictionary` → `{ terms, warnings, limits: { max_terms, max_length }, indexes: [ { type, label, job } ], applied: {} }`; `POST …/dictionary` `{ dictionary }` saves with `Search_Rules_Store::store_dictionary()`, then starts the Apply job on every index (`Index_Jobs::apply_now()`, as Typo tolerance does) and returns the same shape with `applied` per type (`{ applied, reason }`: `started`, `job_running`, `unreachable`, `not_set_up` or `not_applied`), or `400` `lwtv_meili_dictionary_invalid` with `data.errors` and `data.warnings` (rows are terms), saving nothing. **The tab** (`settings/DictionaryTab.js`): a Dictionary card with the shared `WordChips` (a comma also ends a term, so a pasted comma-separated list adds them all), cleaned in the browser the server's way, a term count, errors and warnings by term, and **Save and apply**, which first confirms that Meilisearch reprocesses every index; beside it an Indexes card with each index's last job (`JobIcon` and `jobText`). The tab reloads when shown, polls while a job runs (`usePoll`), keeps a draft until the saved terms change, guards unsaved edits with `beforeunload`, and says in the live region when the jobs finish (or which failed). The save's notice says how many indexes are applying and lists the others with what to do. It has no file export or import (see [Search rules](#search-rules)).

**Jobs.** `Index_Jobs`, one job per index at a time, stored in `lwtv_meili_jobs` (not autoloaded), with the state machine in `Build\Index_Job` (pure, unit-tested):

- apply: settings → wait → done (one PATCH from the request; `refresh()` sees the task finish)
- setup: check → create (→ wait) → settings → batch… → prune → wait → done
- reindex: batch… → prune → wait → done (refused on a missing index: use Set up)

Set up and Reindex run in Action Scheduler, one step per action (`lwtv_meili_job_task`, args `[ type ]`, group `lwtv`), 500 posts a batch. Batches page by post ID (`last_id`), not offset, because a job's pages can be minutes apart. `lwtv_meili_job_ids_<type>` keeps the IDs built, the IDs read and the job's own task uids until it ends: the prune keeps everything built plus anything published now that the job never read (`Build\Job_Checks::keep()`), so a post published mid-job survives, and "done" waits until none of the job's own tasks failed (`GET /tasks?uids=…&statuses=failed,canceled`), so a rejected batch fails the job. Only pending steps count as "already queued" (Action Scheduler's own check also counts the running one). A running Set up or Reindex with no step pending or running, 30 s after it started, is marked failed by `refresh()`, so a fatal never leaves it running and the CLI locked; `refresh()` drives only Apply jobs otherwise. No step waits on a task: a step that's waiting re-queues itself 2 s later. A step re-reads the job before it works and saves only if the stored job is still the one it read, so a Cancel made meanwhile wins and nothing is rescheduled. A step that finds its index gone fails the job; Set up treats "already exists" as "carry on with settings". `nudge()` starts Action Scheduler's own async runner (a non-blocking loopback) on job start and on each status poll while a job runs, because WP-Cron can be minutes away (lwtv.local disables it; production runs it every 10 minutes) and Action Scheduler's built-in trigger fires only on full admin page loads. **The CLI lock:** `wp lwtv meili reindex` (not `--dry-run`), `settings`, `synonyms apply` and `dictionary apply` refresh the index's job first (so a finished Apply doesn't hold it), then stop with an error while a page job holds an index they'd touch. The Rules page's Save and apply and per-post sync aren't blocked. The page-of-posts query, document building, settings payload (defaults plus synonyms) and prune are `Reindexer`, shared by the CLI and the jobs. The `lwtv_meili_job_index` filter (`?Index`, args type) swaps in a stand-in index for live checks only; REST still accepts only the four types.

**REST** (`Search_Settings_Rest`, `lwtv/v1`, `manage_options` plus the REST nonce):

| Route | Does |
| --- | --- |
| `GET meili-settings` | `{ settings, effective: { mode, source, raw }, constant: { defined, value }, fallback, limits, seeded, blocked }`; seeds first. `blocked` is `unconfigured` or `search_key_is_index_key` when search is off whatever the switch says. |
| `POST meili-settings` `{ switch?, timeout_ms? }` | 200 with the GET shape; 400 `lwtv_meili_settings_invalid` (`data.errors` by field); 409 `lwtv_meili_settings_locked`. |
| `GET meili-settings/status` | The dashboard above, each running job refreshed. |
| `POST meili-settings/jobs` `{ type, kind }` | 201 `{ job }`; 400 for an unknown type or kind; 409 when refused (running, wrong state, no Action Scheduler). |
| `DELETE meili-settings/jobs/<type>` | 200 `{ job }`; 404 when nothing runs. |

**One app.** The Rules and Settings screens are one bundle (`admin/build/index.js`, handle `lwtv-meili-admin`, enqueued by `Admin_App::enqueue()` with each page's window config). `src/index.js` mounts `rules/RulesApp` on `#lwtv-meili-rules-root` or `settings/SettingsApp` on `#lwtv-meili-settings-root`; `src/shared/` holds the tabs, the live region (`useAnnounce`) and `usePoll` (drops answers older than the last save or job start, retries a failed poll, stops at `pollMaxMs`: 60 s for Rules, 10 minutes for Settings). `Search_Settings_Page` adds the Settings submenu (`lwtv_meili_settings`).

## Search analytics

**Search → Analytics** (`manage_options` only, listed after Compare) shows what visitors search for, what finds nothing and what is slow. Not to be confused with **MS Logs** (#773), the Meilisearch task log: Analytics is the visitor search log. The log holds no personal data: no IP address, user agent, user, cookie or session ID. Design: `docs/superpowers/specs/2026-11-30-meilisearch-search-analytics-design.md` (#774).

**The table.** `{prefix}lwtv_search_logs`: `id`, `query_term` (191), `index_scope` (`all`, `shows`, `characters`, `actors`, `content`), `hits_count`, `response_time_ms`, `used_fallback`, `created_at` (UTC, written by PHP with `gmdate()`). Created by `Search_Log_Store::maybe_install()` on `admin_init` and before the first write (`lwtv_search_logs_db_version`). Old rows are pruned after 90 days (see Pruning).

### What's logged, and when

One row per finished search. The browser sends it, never the search itself, and nothing waits for it: `navigator.sendBeacon()` with a JSON blob, falling back to `fetch( …, { keepalive: true } )`, with every error swallowed.

| Where | Sent when | Scope | Hits | Time |
| --- | --- | --- | --- | --- |
| Header modal | 750 ms without typing after a completed search; a result click; a tab click (or arrow-key tab change); the modal closing; `pagehide` | `all` | the four totals summed | the round trip, `performance.now()` around the fetch |
| Modal, on a failure or timeout | at once, as a fallback (the modal hands off to WordPress search) | `all` | 0 | time until the failure |
| Sidebar box | the same triggers, with a pill change, Escape, a result click or focus leaving the box in place of tab and close | the picked pill, or `all` | that scope's total, or the sum | the round trip |
| Sidebar, on a failure | held like a success (the 750 ms pause or a trigger sends it), as a fallback; not at once, so an outage doesn't POST on every debounced keystroke | the picked pill, or `all` | 0 | time until the failure |
| `/?s=` page | on load, page 1 only | `?type=` or `all` | that scope's count (the four summed for `all`) | the visitor's wait for the page (`PerformanceNavigationTiming.responseStart`) |
| `/?s=` page, when Meilisearch failed (WordPress search served it) | on load, page 1 only | `?type=` or `all` | 0 | the same wait, as a fallback |

- `createLogger()` in `inc/js/meili-search.js` holds one pending entry. Each completed search replaces it and restarts the 750 ms timer. A keystroke pauses the timer without sending, so a half-typed term never goes out. A trigger sends the pending entry once and clears it. Emptying the box drops it.
- **Enter and "See all results" call `stop()`**, which drops the entry and ignores every later hold and flush on that page. The results page logs that search itself. This also closes a race: a debounced search that finishes after Enter can't leave an entry for `pagehide` to send, which would count the search twice. Because `stop()` never resets, a modified click on "See all results" (new tab) leaves the old page's logger off. That under-counts, never over-counts.
- If the visitor paused long enough for the entry to go, then pressed Enter, the search is counted twice (modal, then results page). Accepted: the token stays out of the URL so it can't end up in shared links.
- **The results page logs from the browser**, because production page-caches search URLs for logged-out visitors and PHP only runs on a cache miss. `Search_Page` keeps `{ q, scope, hits, fallback }` for page 1 and prints it into `<script type="application/json" id="lwtv-search-log">` in `wp_footer` (JSON-encoded with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`). It's absent on later pages and for editors. `logResultsPage()` sends it with a token of its own, so it never merges with a modal or sidebar row. A cached page repeats the hit count and fallback flag of the render that filled the cache.
- Rules "Test a search" and Search Compare never call the log.

**The token** is a random 32-hex string (`crypto.randomUUID()` without dashes) made once per page load, held in memory only, and never put in a cookie, storage, a URL or the table. The server uses it only as a 10-second transient key for dedupe.

### What's never stored

IP address, user agent, user ID, cookie, session, the token, or the request's headers. The endpoint's debug-log lines never carry a term. An actor's other name never reaches the table (see Masking). The admin REST payloads, the page and the CSV read only the table.

### Skipping editors

- `Search_Modal` puts `log` in the modal config (`#lwtv-meili-config`): the endpoint URL, or `''` for a user who can `edit_posts`. With `''` the script never sends. Logged-in pages bypass the page cache, so a cached page always carries the URL.
- `Search_Page::print_log_entry()` prints nothing for a user who can `edit_posts`.
- Backstop on the endpoint: `wp_validate_auth_cookie( '', 'logged_in' )` names the user and a user who can `edit_posts` is dropped. A beacon carries cookies but no REST nonce, so `current_user_can()` would see a visitor.

### The endpoint

`POST lwtv/v1/search-log` (`Search_Log_Endpoint`), public (`permission_callback` is `__return_true`). It always answers `204` with no body, whether it wrote, updated or dropped, so it tells a caller nothing. A `rest_post_dispatch` filter forces that for this route, so core's own early answers (a malformed JSON body, a bad nonce) and any error after the callback look the same. The route has no `args`, because WordPress would answer 400 with a reason. Steps, in order; any failure is a silent drop:

1. **Same site.** The `Origin` header, or `Referer` when there's no `Origin`, must be this site's host (`Search_Log_Entry::same_site()`). Origin is forgeable, so this only turns away casual cross-site posts; the cap is the real defence.
2. **Editor backstop** (above).
3. **Validate** (`Search_Log_Entry::validate()`): term trimmed and whitespace collapsed, 1 to 191 characters (multibyte); scope one of the five; hits an integer 0 to 10,000,000; time an integer 0 to 60,000; fallback a boolean; token 32 lowercase hex characters (anchored with `\A…\z`). Anything else drops the whole entry.
4. **Mask** (below). If the names list can't be built on this request, the entry is dropped (fail closed). From here on only the stored term (real or placeholder) is kept anywhere.
5. **Cap.** `Search_Log_Store::count_since()` counts the rows already in the table for the current UTC minute (an indexed `created_at >=` count); `Search_Log_Cap::allow()` drops the entry when that count has reached `CAP` = 120. Nothing is kept in a transient: a transient counter lost races under parallel requests (200 parallel posts wrote 193 rows). Counting the table is race-tolerant but not race-proof: each request counts before it writes, so requests in flight together can each see room. **The overshoot is bounded by the number of requests in flight at once**, not unbounded. Checked live: 200 parallel posts wrote 120 rows. Dedupe updates add no row, so they don't count.
6. **Dedupe.** See below.
7. **Write** with `$wpdb->insert()` / `$wpdb->update()` and formats. On success the token's transient (`lwtv_search_log_t_<token>`, 10 s) is set to `{ id, term, at }`, where `term` is the stored term (the placeholder for a masked row).

Without a persistent object cache, token transients are `wp_options` rows that core clears daily.

### Dedupe

`Search_Log_Dedupe::decide( prev, term, now )`. A visitor refining one search (typing more, or backspacing) should be one row. If the token's last row exists, was written under 5 seconds ago (`WINDOW`), and either term (lowercased) starts with the other, the row is **updated** (term, scope, hits, time, fallback, `created_at`). Otherwise a row is inserted. A previous row holding the placeholder never merges, so a masked row can't be compared against, and a real row that grows into a masked term is overwritten with the placeholder. A negative time delta (clock step) merges; harmless with a 10-second transient.

### Masking other names

An actor's other names (`lezactors_other_names`, which can be dead names) are never allowed into the log. A masked term is stored as `(hidden name)` (`Search_Log_Mask::PLACEHOLDER`, untranslated, so the stored value never varies). Scope, hits, time and fallback are kept, so totals stay right.

- **`Search_Log_Mask::fold( s, strip )`** (pure; WordPress passes `remove_accents` as `strip`): NFKC normalisation when the `Normalizer` class exists (full-width characters, NFC/NFD forms), lowercase (multibyte), remove format characters (`\p{Cf}`, which covers zero-width characters), strip accents, turn every run of anything that isn't a letter, mark or digit into one space (so `jane-doe`, `(jane doe)` and `jane doe's` fold into words), and trim.
- **`masked( term, names, strip )`**: the term is folded. A name of **two or more words** masks any term containing it as whole words (`jane doe` and `jane doe shows` are masked). A **one-word** name masks only a term that is exactly that word: with the name "alex", the search `alex` is masked and `alex danvers` is not. Folding turns `alex's` into `alex s`, two words, so a possessive of a one-word name isn't masked.
- **The list.** `Search_Log_Masks` builds it from every actor's `lezactors_other_names`, in any status except `auto-draft` (trash included, because an actor unpublished for privacy is the case that matters), through `Actor_Document::other_names()`. It joins to `wp_posts`, because ACF meta is copied onto revisions. Names are folded, de-duplicated, and any under 2 characters are dropped. It's stored in the option `lwtv_search_log_masks` (autoload off), rebuilt on `acf/save_post` (priority 20), `transition_post_status` and `deleted_post`, and built lazily when the option is missing. **Fails closed:** when ACF isn't loaded or the actor query fails, `build()` returns null, nothing is saved (no empty list is cached), `names()` returns null, and the endpoint drops the entry rather than store it unmasked. Removing an other name, or deleting the actor, drops it from the list, so later searches for it are stored as typed; rows already masked stay masked.
- **Retroactive masking.** When a rebuild on save adds a name, `Search_Log_Store::mask_existing()` reads the distinct stored terms (90 days at most), masks matches in PHP and updates their rows to the placeholder, in the same request. A failing statement is run quietly and logged without its SQL, which would hold the name.
- The admin shows the translated "(hidden name)" in its place, in italics, with no Test or Add synonym link. The CSV carries the stored placeholder.
- Never print or log the names list. `wp lwtv meili analytics masks` rebuilds the list and then **always** runs `mask_existing()`, whether or not the list changed, so it recovers from a failed mask pass or a restored table. It prints counts only: names held and rows masked.

### Reports

`Search_Analytics_Page` adds the submenu page (menu priority 24, after Compare at 23), prints `#lwtv-meili-analytics-root` and loads the one admin bundle on that screen. `Search_Analytics_Rest` serves `lwtv/v1/meili-analytics` (`manage_options` plus the REST nonce): `GET ?range=` returns `{ days, start, end, summary, zero, top, slow }`, `DELETE` clears the table and returns `{ deleted }`.

- **Range.** `Search_Log_Range::days()` accepts 7, 30 or 90 (anything else becomes 7). `bounds()` runs from site-time midnight `days - 1` days ago to now, as UTC `Y-m-d H:i:s`.
- **Cards** (`Search_Log_Report::summary()`):
  - Total searches: all rows.
  - Zero-result rate: rows with no hits **and not a fallback** ÷ rows that are not fallbacks, one decimal.
  - Average response time: mean of `response_time_ms` over all rows, whole ms.
  - Fallback rate: fallback rows ÷ all rows, one decimal.
  - A rate with no rows to measure is null. An empty range shows "No searches logged in this range." in place of the cards and tables.
- **Top zero-result searches:** non-fallback rows with 0 hits, grouped by term and scope, most searches first, top 50 (`Search_Log_Report::LIMIT`). "+ Add synonym" goes to Search → Rules (the list's page; it doesn't prefill the term).
- **Top searches:** grouped by term and scope, searches and average hits, top 50. **Average hits skips fallback rows** (a fallback's 0 isn't a real count); a group that is all fallbacks shows a dash. "Test" goes to Search → Compare with `&q=<term>`, plus `&type=<scope>` when the scope isn't `all`. Compare reads both once on load, picks the index if it has a radio for it, and runs the search.
- **Slow and fallback searches:** rows with `used_fallback = 1` or `response_time_ms > 1500` (`SLOW_MS`), grouped by term and scope, with searches, average time and fallback count, top 50.
- SQL does the grouping through `$wpdb->prepare()`; `Search_Log_Report::rows()` shapes the rows (types, rounding, the masked flag).

### CSV

`admin-post.php?action=lwtv_search_log_csv&range=<days>&_wpnonce=…` (`manage_options` and `check_admin_referer()`). The page builds the URL with `add_query_arg()`, not `wp_nonce_url()`, whose `&amp;` would survive into JSON and break the nonce. One row per logged search in the range, oldest first: `searched_at` (site time), `term`, `scope`, `hits`, `response_ms`, `fallback` (`yes`/`no`), written with `fputcsv()` as `search-log-<days>d-<Ymd>.csv`. **Formula guard:** `Search_Log_Csv::rows()` prefixes a term whose first character is `=`, `+`, `-` or `@` with `'`, so a spreadsheet won't run it. Only the first byte is checked, which is enough because `validate()` trims the term.

### Clear

The **Clear all logs** button, after a confirmation dialog, sends `DELETE` and runs `DELETE FROM` on the table (no `TRUNCATE`). It deletes every row in every range and nothing else.

### Pruning

`Search_Log_Store::prune()` deletes rows with `created_at` older than 90 days (UTC, through `prepare`). The daily run does it: `run_cron_daily()` in `wp-cli/cli-generate.php`, right after the debug checker. It's one DELETE with no HTTP, so it isn't an Action Scheduler action. `wp lwtv meili analytics prune` does the same by hand.

## Deferred

Language labels on the modal's "Also known as". Search rules pins and redirects (the option reserves their keys).
