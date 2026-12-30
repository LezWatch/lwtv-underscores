# REST API reference

Every `lwtv/v1` and `lwtv/v2` route declares its `args` and a response `schema`, so the API reference is generated from code instead of written by hand. `wp lwtv api-docs` dumps it as OpenAPI 3.1.

The route inventory and the doc-versus-code differences found when this was added are in [plans/rest-api-self-describing.md](../plans/rest-api-self-describing.md).

## Generating the reference

```bash
wp lwtv api-docs > openapi.json
wp lwtv api-docs --server=https://lezwatchtv.com/wp-json --output=openapi.json
wp lwtv api-docs --namespace=lwtv/v1 --output=lwtv-v1.json
wp lwtv api-docs --include-private --output=lwtv-all.json
```

- Only **public** routes are included by default. A route counts as public when every endpoint's `permission_callback` is `__return_true` and it is listed in the REST index.
- `--include-private` adds the admin routes, each operation marked `x-lwtv-private: true`.
- `info.version` is the theme version (`LWTV_THEME_VERSION['lwtv-underscores']`, from `package.json`). `servers[0].url` is the site's `rest_url()`, so a local run says `lwtv.local`. Pass `--server=https://lezwatchtv.com/wp-json` when building docs to publish.
- An operation's `summary` (the sidebar label) is the route schema's title plus its path parameters: `/export/{type}/{item}` becomes "Export by type and item". Every route in a family shares one title, so this is what tells them apart. A route whose schema has no title gets no summary.
- Each operation is tagged with the first path segment after the namespace (`stats`, `export`, ...). The command's `tags()` and `groups()` methods in `wp-cli/cli-api-docs.php` give those tags readable names (`x-displayName`) and sidebar groups (`x-tagGroups`), which Redoc reads. Add a new route's tag there; a tag left out still renders, with its slug title-cased, under an "Other" group.

The same data is live in WordPress: `OPTIONS /wp-json/lwtv/v1/stats/characters` returns that route's args and schema. `GET /wp-json/lwtv/v1?context=help` returns every listed route's args and schema.

## Code

| Class | Owns |
|---|---|
| `Rest_API\Build\Route_Args` | `documented()`, `path()` and `enforced()` arg builders |
| `Rest_API\Build\Schema` | Small builders for response schemas: `route()`, `obj()`, `keyed()`, `list_of()`, `scalar()`, `variants()` |
| `Rest_API\Build\OpenAPI` | Route descriptors to an OpenAPI 3.1 document; draft-04 to 2020-12 schema conversion |
| `Rest_API\Schemas\Stats_Schema` | `/stats/`: `TYPES` and `FORMATS`, which `Stats_JSON` validates against |
| `Rest_API\Schemas\This_Year_Schema` | `/this-year/` |
| `Rest_API\Schemas\BYQ_Schema` | `/last-death`, `/on-this-day`, `/when-died` |
| `Rest_API\Schemas\Global_Schema` | `/export`, `/imdb`, `/list`, `/of-the-day`, `/what-happened`, `/whats-on`, `/wikidata` |
| `Rest_API\Schemas\App_Schema` | `lwtv/v2/app/*`: envelope and top-level keys only. The field contract lives in LezWatch/pwa (see [App API](app-api.md)) |
| `Rest_API\Schemas\Admin_Schema` | Meilisearch admin routes, `/search-log`, `/actors/name-check` |
| `wp-cli/cli-api-docs.php` | `wp lwtv api-docs`: reads the REST server and hands it to `OpenAPI::build()` |

Everything in `build/` and `schemas/` is pure and unit-tested (`tests/unit/Rest_API/`). The schema tests check that every enum value has a response branch (`StatsSchemaTest`, `ThisYearSchemaTest`) and that `This_Year_Schema::SLICES` matches `This_Year_JSON::SLICES`.

## Adding or changing a route

1. Put the args and schema in a `schemas/` class, not inline in `register_rest_route()`.
2. Register the schema as a **route option**, next to the handler arrays, not inside one:

   ```php
   register_rest_route(
   	'lwtv/v1',
   	'/thing/(?P<slug>[a-z0-9-]+)',
   	array(
   		array(
   			'methods'             => 'GET',
   			'callback'            => array( $this, 'thing' ),
   			'permission_callback' => '__return_true',
   			'args'                => Thing_Schema::args(),
   		),
   		'schema' => array( Thing_Schema::class, 'schema' ),
   	)
   );
   ```

   WordPress turns a single handler with a `callback` key into a one-item list. A `schema` key inside that handler is then a handler key, and OPTIONS never shows it.
3. Admin-only routes add `'show_in_index' => false` to each handler. That hides them from `/wp-json/lwtv/v1` and keeps them out of the default reference, while access and permission checks stay the same.
4. If one route answers several shapes (by format, type or method), use `Schema::variants()`. It produces `anyOf` branches, each titled with the request that produces it. It's `anyOf`, not `oneOf`, because many branches share a shape and `oneOf` would reject a valid response.
5. A success status other than 200 goes in the schema as `'x-lwtv-status' => 204`. The builder uses it, and a 204 has no body schema.

## Documented args vs enforced args

**Declaring an arg can change what the API answers.** If an arg has a `type` but no `sanitize_callback`, WordPress runs `rest_parse_request_arg()` on it, which validates and coerces the value. An `enum` value outside the list then answers 400 `rest_invalid_param`, and so does a wrong type. A `required` arg that's missing answers 400 `rest_missing_callback_param`. Any `default` gets injected into the request.

So:

- **`Route_Args::documented()` / `path()`** set `sanitize_callback` and `validate_callback` to `null`. `WP_REST_Request::sanitize_params()` checks for the key with `array_key_exists()`, so an explicit null means no sanitizing. The arg still shows up in the index, in OPTIONS and in the reference. All the public `lwtv/v1` route args use this, because their callbacks already validate and answer their own 404s and 400s. Lowercase input matters here too: `/stats/Characters` works because the callback lowercases it.
- **`Route_Args::enforced()`** leaves core validation on. Use it only when the stricter answer is what you want, and say so in the PR.
- Declare a `default` only when it equals the callback's own fallback.
- Body args for admin routes are never `required`. The callbacks answer their own 400 with field errors, and a core `required` would answer first with a different error.
- Existing enforced args (Meilisearch, name check, the app `schema` arg) keep their validation exactly as before. `Admin_Schema::describe()` only adds a `description`.

## What the schemas describe

They describe what the endpoints answer **today**, quirks included: counts sent as strings, IDs as strings in some places, and `"None"` placeholders. The reference documents behaviour; it doesn't promise a cleaner contract. Two quirks worth knowing:

- An object keyed by slug, ID or year is encoded as `[]` when empty (PHP's `json_encode` of an empty array).
- The WordPress validator accepts numeric strings as `integer`, so checking a response against its schema won't catch a count that should be a string. It does catch the opposite.

Responses aren't filtered by their schemas: nothing calls `rest_filter_response_by_context()`, so declaring a schema never changes the bytes sent.

## Verifying a change

Run the unit suite. Then, on lwtv.local:

- Capture every documented URL before the change, apply it, capture again and compare the bytes. Of-the-day and last-death change on every request.
- Validate each live response against its route's schema with `rest_validate_value_from_schema()`, picking the `anyOf` branch for the request.
- Run `wp lwtv api-docs` and read the output for the route you changed.

## Publishing the reference

The docs site renders the file with [Redoc](https://github.com/Redocly/redoc) as one static page. Redocly's CLI is not a dependency: `npx` fetches the pinned version (`@redocly/cli@2.88.0`) each run. Use Node from `.nvmrc`.

```bash
nvm use
npm run docs:api         # both steps below
npm run docs:api:spec    # wp lwtv api-docs -> docs/openapi/openapi.json (needs a WordPress install, see below)
npm run docs:api:build   # Redoc -> docs/openapi/index.html (needs only Node)
```

`wp lwtv api-docs` only exists inside a WordPress install that runs this theme and plugin, and this repo is not one. Point the script at your local site with `WP_PATH`, which defaults to the current directory:

```bash
WP_PATH="$HOME/Websites/Local/lwtv-new/app/public" npm run docs:api
```

Run it from Local's Site Shell, or homebrew `wp` can't find Local's MySQL socket and fails with `Error establishing a database connection`. To run it from any terminal instead, see `docs/openapi/readme.md`.

Both files in `docs/openapi/` are committed; `docs/` is not deployed to the servers. Upload `index.html` to the docs site. Run this when routes change, a couple of times a year, and bump the pinned Redocly version on purpose: Redoc 3's output differs from Redoc 2's.

`docs:api:spec` hard-codes the live server URL, so a local run still writes `https://lezwatchtv.com/wp-json`.
