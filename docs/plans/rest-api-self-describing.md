# Self-describing REST API (`lwtv/v1`, `lwtv/v2`)

Status: **implemented, uncommitted** (2026-12-08). How it works now: [architecture/rest-api-reference.md](../architecture/rest-api-reference.md).

Decisions (made 2026-12-08):

- Public args are **documented only**: no core validation, so no behaviour change.
- Admin routes (Meilisearch, `/search-log`, `/actors/name-check`) get args and schemas and are **hidden from the index** (`show_in_index => false`). They only appear with `--include-private`.
- Where the docs and the code disagree, **the generated docs follow the code**. The code bugs get separate issues (see section 4).
- The reference comes from a WP-CLI dump to **OpenAPI 3.1** (`wp lwtv api-docs`).

Goal: every route declares its `args` and a response `schema`, so the API
reference on docs.lezwatchtv.com can be generated from code instead of written
by hand.

## 1. Route inventory

Taken from `rest_get_server()->get_routes()` on lwtv.local and from reading
each callback. 56 `register_rest_route` calls make 67 endpoints (routes ×
methods). No route declares a response `schema` today.

### Public data routes (`plugins/lwtv-plugin/php/rest-api/`, `permission_callback` `__return_true`)

All GET. None declares `args`. Parameters come from URL segments and are read
via `$request->get_params()`, so a query string with the same name works too
(`/stats/characters/complex?page=2` is the same as `/complex/2`).

| Route | Callback | Params the callback reads | In-callback validation |
|---|---|---|---|
| `/last-death` | `BYQ::last_death_rest_api_callback` | none | — |
| `/on-this-day`, `/on-this-day/{date}` | `BYQ::on_this_day_rest_api_callback` | `date` (`\d{2}-\d{2}`, **MM-DD**), default `today` | regex in route only |
| `/when-died`, `/when-died/{name}` | `BYQ::when_died_rest_api_callback` | `name` slug, default `no-name` | none; unknown → 200 "No Name" |
| `/export` … `/export/{type}/{item}/{tax}/{term}` (5 routes) | `Export_JSON::rest_api_callback` | `type` (actor(s)/character(s)/show(s)/list/wiki/raw/full), `item`, `tax` (cliches/gender/sexuality/romantic), `term` | switch → 400 `no_type`, 404 `not_found` |
| `/imdb`, `/imdb/{id}` | `IMDb_JSON::imdb_rest_api_callback` | `id` (`tt…`/`nm…`) | 400 `invalid` |
| `/list`, `/list/{type}` | `List_JSON::rest_api_callback` | `type` shows/characters/actors | 400 `invalid` |
| `/of-the-day`, `/of-the-day/{type}`, `/of-the-day/{type}/{format}` | `OTD_JSON::otd_rest_api_callback` | `type` birthday/character/show/death (unknown → character, silently), `format` default/socialmedia/json/table (`tweet` → socialmedia; unknown → default) | silent fallback |
| `/stats`, `/stats/{type}`, `/stats/{type}/{format}`, `/stats/{type}/{format}/{page}` | `Stats_JSON::stats_rest_api_callback` | `type` characters/actors/shows/death/years/first-year/stations/nations; `format` per type (below); `page` = page number, post ID, or show slug | 404 `not_found` per type/format whitelist |
| `/this-year`, `/this-year/{type}`, `/this-year/{year}`, `/this-year/{type}/{year}` | `This_Year_JSON::rest_api_callback` | `type` year/ten-years/characters/dead/shows/started/canceled; `year` int `LWTV_FIRST_YEAR`…now | 400 `invalid_year`, 404 |
| `/what-happened`, `/what-happened/{date}` (YYYY, YYYY-MM, YYYY-MM-DD) | `What_Happened_JSON::what_happened_rest_api_callback` | `date`, default current year | 400 `invalid_date` / `too_soon`; a future year silently becomes last year |
| `/whats-on`, `/whats-on/{when}`, `/whats-on/{when}/{name}` | `Whats_On_JSON::rest_api_callback` | `when` today/tomorrow/tonight/now/week/show/YYYY-MM-DD; `name` show slug or date | unknown → **200** `{"404":"No valid calendar found."}` |
| `/wikidata`, `/wikidata/{who_dat}` | `Wikidata::rest_api_callback` | `who_dat` nm…/q…/post ID/actor slug | — |

Stats formats per type: **characters** simple, complex, sexuality, gender,
romantic, cliches, on-air, id · **actors** simple, complex, sexuality, gender,
queer-irl, id · **shows** simple, complex, nations, formats, stars, triggers,
loved, we-love-it, worth-it, tropes, genres, intersections, on-air, id, name ·
**death** simple, complex, years, years-keyed, list · **stations / nations**
(list of `{slug, name, show_count, character_count, dead_count}`).

### Other routes

| Route | Methods | Callback | Permission | `args` today |
|---|---|---|---|---|
| `/actors/name-check` | GET | `Actor_Name_Check::rest_api_callback` | `edit_actors` | `name` (required string), `exclude` (int, default 0) |
| `lwtv/v2` `/app/catalogue`, `/app/availability` | GET | `App_JSON::catalogue` / `availability` | public | `schema` (integer, must be 1) |
| `/search-log` | POST | `Search_Log_Endpoint::receive` | public | **none on purpose**: must always answer 204 |
| `/meili-settings` (+ `/status`, `/tasks`, `/jobs`, `/jobs/{type}`, `/typo`, `/typo/reset`, `/dictionary`, `/index-settings` (+ `/reset`, `/keep`)) | GET/POST/DELETE | `Search_Settings_Rest`, `Typo_Rest`, `Dictionary_Rest`, `Index_Settings_Rest` | `manage_options` | partial: `jobs` (type, kind), `dictionary` (array); JSON-body routes read `get_json_params()` with no args |
| `/meili-rules` (+ `/apply`, `/import`, `/test`) | GET/POST | `Search_Rules_Rest` | `manage_options` | `synonyms`, `file` (objects), `q` |
| `/meili-compare/wordpress`, `/meili-compare/searchwp` | GET | `Compare_Page` | `manage_options` | `q` (required), `type` (enum) |
| `/meili-analytics` (+ `/dismissals`) | GET/POST/DELETE | `Search_Analytics_Rest` | `manage_options` | `range`, `term`, `scopes`/`scope` (enum) |

The `manage_options` routes are admin React-app backends. They appear in the
public `/wp-json/lwtv/v1` index today (they're listed but still permission-checked).

## 2. Where docs.lezwatchtv.com disagrees with the code

Checked live against lwtv.local, 2026-12-08.

1. **On This Day** is documented as `DD-MM`; the code reads **`MM-DD`**
   (`/on-this-day/12-25` finds deaths, `/25-12` returns "No One").
2. **This Year:** the documented alias `/lwtv/v1/year/{year}` doesn't exist
   (404 `rest_no_route`). The real alias is `/this-year/{year}`.
3. **Shows stats:** `/stats/stars/`, `/stats/triggers/`, `/stats/tropes/` are
   listed without `shows/` and 404. (Known doc typo.)
4. **What's On:** `month` and `year` are documented, but the code returns
   **200** `{"404":"No valid calendar found."}` for them. `tonight`, `now` and
   `YYYY-MM-DD` work but aren't documented. The 200-with-error body is the old
   style the docs' own changelog says was retired.
5. **What Happened:** only `YYYY` is documented. `YYYY-MM` and `YYYY-MM-DD`
   also work. A future year silently becomes last year.
6. **Of The Day:** `death` type and `socialmedia`/`json`/`table` formats are
   undocumented. The show variant has no example. An unknown type silently
   serves the character (`/of-the-day/actor` → 200 character).
7. **Stats:** undocumented types `first-year`, `stations`, `nations`; death
   formats `complex`, `years`, `years-keyed`, `list`; characters `on-air`, `id`;
   actors `queer-irl`; `actors/id/{#}` is used in an example but missing from
   the endpoint list.
8. **Export:** `full/characters/{tax}` also takes `cliches`, `romantic`, or no
   tax at all; the `wiki` type is undocumented. The `full` example shows a
   `lwtv.local` URL.
9. **When Died**, **IMDb**, **List**, **Wikidata**, and `lwtv/v2` **App** have
   no docs at all. `when-died/{unknown}` answers 200 "No Name", not the 404 the
   docs say invalid slugs now get.
10. Possible data bug, not a docs issue: `/what-happened/2016-05` reports
    `dead: 58` against `dead_year: 51` (more deaths in the month than in the
    year). Out of scope here; flagged as a follow-up.

## 3. Proposed design

### 3a. Declaring args: one pure helper, two modes

New pure class `LWTV\Rest_API\Build\Route_Args` (no WP calls, unit-tested):

```php
Route_Args::param( 'string', __( 'Statistics group.', 'lwtv-underscores' ), array(
	'enum'    => array( 'characters', 'actors', 'shows', /* … */ ),
	'default' => 'none',
) );
```

It returns a normal `args` entry. The catch is how WordPress treats it: an arg
with a `type` and no `sanitize_callback` gets `rest_parse_request_arg`, which
**validates and coerces**, so today's lenient behaviour would change (for
example `/stats/Characters` works now because the callback lowercases, but an
enum check would 400 it; an unknown stats type would become 400
`rest_invalid_param` instead of today's 404 `not_found`).

So the helper has two modes:

- **`documented` (the default for existing public routes):** sets
  `'sanitize_callback' => null` and no `validate_callback`. WordPress skips
  validation entirely (`WP_REST_Request::sanitize_params()` uses
  `array_key_exists`, so an explicit null opts out), but `type`, `enum`,
  `description`, `default` and `required` still show in the index and OPTIONS.
  The callbacks keep their own validation. **No behaviour change.**
- **`enforced`:** standard WordPress validation. Opt-in per arg, and only where
  you agree to the behaviour change. Each one gets called out to you.

`default` is only declared where it equals the callback's existing fallback,
because WordPress injects defaults into the request.

### 3b. Response schemas: per-class schema arrays

Each REST class gets a `get_item_schema(): array` (JSON Schema draft-04 as WP
uses it), passed as the route-level `'schema'` option. Routes whose shape
depends on `format` (stats, of-the-day, export) use `anyOf` (first proposed as `oneOf`; see section 4) with one titled
branch per format. The schema arrays live in pure classes under
`rest-api/schemas/`, so a PHPUnit test can assert that **every `enum` value has
a schema branch**, which is what keeps the docs from drifting again.

Schemas describe; they don't filter. I won't run `rest_filter_response_by_context`
on these responses, so the output bytes don't change.

### 3c. Generating the reference

WP-CLI command `wp lwtv api-docs`:

```
wp lwtv api-docs [--namespace=lwtv/v1] [--format=openapi|json] [--include-private] [--output=<file>]
```

It walks `rest_get_server()`, takes `get_data_for_route( …, 'help' )` for each
route, and hands that to a pure transform `Build\OpenAPI` (TDD), which emits
OpenAPI 3.1: `{param}` paths, path/query parameters from args, and response
schemas. Routes whose `permission_callback` isn't public are left out unless
you pass `--include-private`. The later sync job can push this file to the docs
site.

Alternative: a docs-plugin block reading the live
`/wp-json/lwtv/v1?context=help`, which already contains args and schemas once
this lands. I'd keep that as a consumer of the same data, not the primary path,
because the docs site would then depend on lezwatch.tv being up and on admin
routes being hidden.

## 4. Outcome and follow-ups

Verified on lwtv.local:

- **Bytes:** 103 public URLs, covering every route, type and format, plus error cases, are byte-identical before and after. Of-the-day and last-death change on every request, so those were compared by status.
- **Schemas:** every 2xx response validates against its route schema. That's 90 public responses (each checked against its own `anyOf` branch for stats and this-year) and 13 admin ones.
- **Admin routes:** read-only GETs and deliberately invalid writes give the same status and error code as before.
- **`lwtv/v2` app routes:** the same bytes once `generated_at` is ignored.

One change from the design: `oneOf` became `anyOf`. Branches share shapes, and `oneOf` would reject valid responses.

Behaviour changes, all deliberate:

1. The admin routes and `/search-log` no longer appear in `GET /wp-json/lwtv/v1`. That index went from 56 routes to 35. They still answer exactly as before. `/search-log` is public but an internal beacon, so it's hidden too.
2. `OPTIONS` on any route now also returns its schema. Core answers OPTIONS without a permission check, so anonymous users can read admin route schemas. Those list key names only, never data. Before this change, OPTIONS already showed their args.

Nothing else changed: no new 400s, no new defaults, no response filtering.

Pre-existing bugs found (not fixed here):

- `/export/raw/actors` and `/export/raw/characters` exhaust 256 MB and answer 500 on lwtv.local. They work at 2 GB.
- `/stats/{characters|actors|shows}/complex` is keyed by name, so two items with the same name overwrite each other. Page 1 of characters has 91 entries, not 100. Fixed in #816: keyed by slug, with the title in `name`.
- `/what-happened/2016-05` reports more deaths in the month (58) than in the year (51).
- `what-happened` logs `Undefined array key "for_year"` (`class-what-happened-json.php:251`), and `on_air.for_year` is always `null`.
- The doc-side fixes in section 2 are for the docs-site sync, which will replace those pages.
