# Streaming Services Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a top-level **PWA Management** admin menu whose first page, **Streaming Services**, lists every service the companion app sees, along with each service's TMDB providers, how each provider was grouped, show and region counts, flags and a Ways to Watch term link.

**Architecture:** The page reads the app's own cached availability JSON, the same string `lwtv/v2/app/availability` serves. It decodes the JSON and hands it to a new pure builder, `Service_Report`. That builder asks `Service_Map` for each provider's grouping reason through a new `reasons()` method, which shares its fold logic with `build()` and leaves `build()`'s output unchanged. `App_JSON` gains two methods, `availability_json()` (cached-or-build) and `override_terms()` (service slug → term id). Its hooks move out of the constructor so the page can create an instance without registering them twice.

**Tech Stack:** PHP 8.1+, WordPress admin (`add_menu_page`/`add_submenu_page`, `widefat` tables), PHPUnit pure-unit tests (no WP bootstrap), phpcs WordPress-Extra, PHPStan.

**Spec:** `docs/superpowers/specs/2026-11-30-streaming-services-page-design.md`

## Global Constraints

- **No change to the app's output.** `lwtv/v2/app/availability` and `/catalogue` must stay byte-identical, so `data_version` must not move. Existing `ServiceMapTest` and `AppAvailabilityTest` cases stay green and unedited.
- **No editing on the page.** It links out to the Ways to Watch term (`lez_watch_urls`, post type `post_type_shows`).
- **Capability:** `manage_categories`, for both the menu and the page.
- **Text domain:** `lwtv-underscores`. Every user-facing string is i18n-wrapped, and all output is escaped.
- **Memory:** the decoded availability body costs about 90 MB. Only this admin page may decode it: never on the front end, never in a loop.
- **Pure classes in `rest-api/build/`:** no WordPress functions, `$wpdb` or output. They're required from `tests/bootstrap.php`.
- **Tooling:** PHP 8.1+, and `composer lint` (phpcs) plus `composer analyse` (PHPStan) both clean. CI runs both.
- **No commits** without the human's explicit approval in that turn. Commit steps below are *staging points*: run `git add` only, and the human commits.

## Review Focus

1. **A service with only `rent`/`buy` providers.** It's still listed, with `shows` 0 and `regions` 0, and it sorts after every service that has shows. Test in Task 2.
2. **A provider whose `service` is `null` in the payload.** The contract allows it. It appears in no row, is counted in `totals.unassigned`, and raises no warning. Test in Task 2.
3. **An all-digit service name such as "10".** Its slug is `service-10` because `Service_Map::slug()` prefixes it. That is *not* a fallback, so it must not be flagged `fallback`. Test in Task 2.
4. **An empty payload** (no shows; dictionaries decoded as `[]`). It gives zero totals, an empty `rows` array and no notices. Test in Task 2.
5. **Two terms claiming the same provider id.** `override_terms()` must pick the same winner as `service_overrides()` (the lower term id), or the link points at the wrong term. This is WordPress glue, so it's verified live in Task 3, not unit-tested.

---

### Task 1: `Service_Map::reasons()`

**Files:**
- Modify: `plugins/lwtv-plugin/php/rest-api/build/class-service-map.php` (the ad-tier fold loop inside `build()`, around lines 298–318)
- Test: `tests/unit/Rest_API/ServiceMapTest.php` (append; do not change existing cases)

**Interfaces:**
- Produces: `Service_Map::reasons( array $providers, array $overrides ): array<int, string>`. Its inputs are a provider id ⇒ `array{name: string}` (extra keys such as `logo` are ignored) and the same overrides shape `build()` takes. It returns provider id ⇒ one of `Service_Map::REASON_OVERRIDE` (`'override'`), `REASON_AD_TIER` (`'ad_tier'`) or `REASON_AUTOMATIC` (`'automatic'`), ksorted.
- Produces: the private `ad_tier_bases( array $providers, array $spaced, array $overrides ): array<int, int>` (provider id ⇒ base id), now called by both `build()` and `reasons()`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_reasons_name_how_each_provider_was_grouped(): void {
	$reasons = Service_Map::reasons(
		array(
			8    => $this->provider( 'Netflix' ),
			1796 => $this->provider( 'Netflix Standard with Ads' ),
			10   => $this->provider( 'AMC+ Amazon Channel' ),
			30   => $this->provider( 'AMC+' ),
			99   => $this->provider( 'Hulu' ),
		),
		array( 99 => array( 'slug' => 'hulu', 'name' => 'Hulu' ) )
	);

	$this->assertSame(
		array( 8 => 'automatic', 10 => 'automatic', 30 => 'automatic', 99 => 'override', 1796 => 'ad_tier' ),
		$reasons
	);
}

public function test_override_beats_ad_tier_fold(): void {
	$reasons = Service_Map::reasons(
		array( 8 => $this->provider( 'Netflix' ), 1796 => $this->provider( 'Netflix Standard with Ads' ) ),
		array( 1796 => array( 'slug' => 'netflix-ads', 'name' => 'Netflix Ads' ) )
	);

	$this->assertSame( 'override', $reasons[1796] );
}

public function test_reasons_accept_name_only_providers(): void {
	$reasons = Service_Map::reasons( array( 5 => array( 'name' => 'Max' ) ), array() );

	$this->assertSame( array( 5 => 'automatic' ), $reasons );
}
```

- [ ] **Step 2: Run them and confirm they fail**

Run: `vendor/bin/phpunit --filter ServiceMapTest`
Expected: the 3 new tests FAIL with "Call to undefined method …::reasons()". The existing cases pass.

- [ ] **Step 3: Implement**

Pull the fold loop out of `build()` into `ad_tier_bases()`, unchanged, and call it from `build()`. `reasons()` computes `$spaced` the same way `build()` does and calls `ad_tier_bases()`. Then, per provider: an override gives `override`, a base in the fold gives `ad_tier`, and anything else gives `automatic`. Add the three `REASON_*` constants.

- [ ] **Step 4: Run the whole suite**

Run: `vendor/bin/phpunit`
Expected: everything passes, including every untouched `ServiceMapTest` and `AppAvailabilityTest` case.

- [ ] **Step 5: Stage**

```bash
git add plugins/lwtv-plugin/php/rest-api/build/class-service-map.php tests/unit/Rest_API/ServiceMapTest.php
```

---

### Task 2: `Service_Report` builder

**Files:**
- Create: `plugins/lwtv-plugin/php/rest-api/build/class-service-report.php` (namespace `LWTV\Rest_API\Build`, class `Service_Report`)
- Modify: `tests/bootstrap.php` (add `require_once` for the new file after `class-app-availability.php`)
- Test: `tests/unit/Rest_API/ServiceReportTest.php`

**Interfaces:**
- Consumes: `Service_Map::reasons()`, `Service_Map::slug()`, `Tmdb_Providers::RESELLER_PATTERN`, `Tmdb_Providers::DISPLAY_TYPES` (`flatrate`, `free`, `ads`).
- Produces: `Service_Report::build( array $payload, array $overrides, array $override_terms ): array`. Its inputs are:
  - `$payload`: the availability response decoded with `json_decode( $json, true )`, envelope included;
  - `$overrides`: `App_JSON::service_overrides()`;
  - `$override_terms`: `App_JSON::override_terms()` (service slug ⇒ term id).

  Return shape:

```php
array{
	generated_at: string,                 // payload's generated_at, '' if missing
	totals: array{services: int, providers: int, regions: int, unassigned: int},
	rows: list<array{
		slug: string,
		name: string,
		shows: int,                       // distinct show ids with any DISPLAY_TYPES provider of this service, any region
		regions: int,                     // regions whose 'services' list contains slug
		term_id: ?int,                    // $override_terms[ slug ] ?? null
		flags: list<string>,              // subset, in this order: 'fallback', 'term_fallback', 'collision', 'no_term'
		providers: list<array{id: int, name: string, reason: string, reseller: bool}>, // ascending id
	}>
}
```

**Flag rules** (exact):
- `term_id` is not null and `Service_Map::slug( name ) === ''`: `term_fallback`.
- `term_id` is null and `Service_Map::slug( name ) === ''`: `fallback`.
- `term_id` is null, the name has a slug, and `slug !== Service_Map::slug( name )`: `collision`.
- `term_id` is null: `no_term`.

**Rows:** one row per key of `payload['services']`, including services with no shows. They're sorted by `shows` descending, then `strnatcasecmp` on `name`, then `slug`. `reseller` is a `RESELLER_PATTERN` match on the provider name.

- [ ] **Step 1: Write the failing tests**

Build each payload through the real pipeline: `App_Envelope::wrap( App_Availability::build( $stored, $overrides, $names ), 0 )`, then a `json_encode` → `json_decode( …, true )` round trip. Reuse the `provider()`/`region()` fixture helpers from `AppAvailabilityTest`. The tests:

- `test_rows_carry_providers_reasons_and_counts`: Netflix (8) plus Netflix Standard with Ads (1796), both flatrate, on shows 1 and 2 in `US`, and show 2 also in `GB`. The `netflix` row has `shows` 2, `regions` 2, providers `[8 automatic, 1796 ad_tier]` (`reseller` false), and flags `['no_term']`.
- `test_override_row_has_term_and_no_no_term_flag`: Hulu (15) overridden to slug `hulu`, with `override_terms` `['hulu' => 42]`. The row has `term_id` 42, flags `[]`, and provider reason `override`.
- `test_reseller_marked`: AMC+ (526) and AMC+ Amazon Channel (528) share `amc-plus`, and 528 has `reseller` true.
- `test_symbol_only_name_flags_fallback`: a provider named `★` (id 2311) gives a row with slug `service-2311` and flags `['fallback', 'no_term']`.
- `test_term_fallback_flag`: overrides `[7 => ['slug' => 'service-term-55', 'name' => '★']]` and `override_terms` `['service-term-55' => 55]` give flags `['term_fallback']`.
- `test_collision_flag`: `Café` (3) and `Cafe` (9) on different shows. The row for slug `cafe-9` has flags `['collision', 'no_term']`, and the `cafe` row has `['no_term']`.
- **Review Focus 3**, `test_all_digit_name_is_not_a_fallback`: provider "10" (id 77) gives slug `service-10` and flags `['no_term']` only.
- **Review Focus 1**, `test_rent_only_service_listed_last_with_zero_counts`: Apple TV (2) on `rent` only, plus Netflix flatrate on one show. The rows are in the order `netflix`, then `apple-tv`, and `apple-tv` has `shows` 0 and `regions` 0.
- **Review Focus 2**, `test_null_service_provider_counted_as_unassigned`: hand-edit the decoded payload to set `providers['8']['service'] = null`. Provider 8 is in no row, `totals.unassigned` is 1, and no PHP notice is raised (PHPUnit is configured to fail on notices; if it isn't, assert with `set_error_handler`).
- **Review Focus 4**, `test_empty_payload`: `App_Availability::build( [], [], [] )` gives totals of all zeros, `rows` `[]`, and `generated_at` `'1970-01-01T00:00:00Z'`.
- `test_sort_ties_break_on_name_then_slug`: two services with equal `shows` come back in `strnatcasecmp` name order.
- `test_totals`: `services` = number of rows, `providers` = number of payload providers, `regions` = number of payload regions.

- [ ] **Step 2: Run them and confirm they fail**

Run: `vendor/bin/phpunit --filter ServiceReportTest`
Expected: FAIL with "Class … Service_Report not found".

- [ ] **Step 3: Implement `Service_Report::build()`**

Index the shows once, as service slug ⇒ show id ⇒ true, walking `shows[id][region][type]` for `DISPLAY_TYPES` only and mapping each provider id through `payload['providers'][id]['service']`. Count regions from each region's `services` list. Any missing dictionary counts as `[]`.

- [ ] **Step 4: Run the suite**

Run: `vendor/bin/phpunit`
Expected: everything passes.

- [ ] **Step 5: Stage**

```bash
git add plugins/lwtv-plugin/php/rest-api/build/class-service-report.php tests/bootstrap.php tests/unit/Rest_API/ServiceReportTest.php
```

---

### Task 3: `App_JSON` refactor for a second consumer

**Files:**
- Modify: `plugins/lwtv-plugin/php/rest-api/class-app-json.php`
- Modify: `plugins/lwtv-plugin/php/_components/class-rest-api.php` (`new App_JSON();` becomes `( new App_JSON() )->register();`)

**Interfaces:**
- Produces: `App_JSON::register(): void`. It holds every `add_action`/`add_filter` that currently sits in `__construct()`, and the constructor becomes empty or is removed. Before changing it, run `grep -rn "new App_JSON" plugins/` to confirm `class-rest-api.php` is the only caller.
- Produces: `App_JSON::availability_json(): string`, the cached-or-build-and-cache block lifted verbatim from `availability()`. `availability()` becomes `return $this->respond( $this->availability_json(), $request );`.
- Produces: `App_JSON::override_terms(): array<string, int>`, service slug ⇒ term id, for every term with a non-empty `lezwatchurls_tmdb_providers`. The slug is derived exactly as in `service_overrides()`. When two terms produce the same slug, the lower term id wins. Both public methods read from one private helper, `override_term_rows(): list<array{term_id: int, slug: string, name: string, ids: list<int>}>` (one `get_terms` query, ascending term id), so they can't drift apart.

- [ ] **Step 1: Capture the before state on lwtv.local**

Run `wp eval 'echo wp_remote_retrieve_body( wp_remote_get( home_url( "/wp-json/lwtv/v2/app/availability" ) ) );' | md5`. Do the same for `/catalogue`, and record both hashes. Set up wp-cli for the site per the local setup notes (mysqli socket override). The theme on lwtv.local must point at this worktree for the check to mean anything.

- [ ] **Step 2: Make the refactor**

Do the refactor exactly as described in the Interfaces block above.

- [ ] **Step 3: Check that nothing changed**

Run `vendor/bin/phpunit`, `composer lint` and `composer analyse`: all must be clean. Then repeat Step 1. Both md5 hashes must match the before values, apart from the `generated_at` difference. Compare `data_version` values, or hash with `generated_at` stripped via `jq 'del(.generated_at)'`.

- [ ] **Step 4: Live check for Review Focus 5**

On lwtv.local, use `wp term meta update` to give two Ways to Watch terms the same provider id, temporarily. Confirm that `override_terms()` and `service_overrides()` (`wp eval` with `( new \LWTV\Rest_API\App_JSON() )->…`) both point at the lower term id. Then restore the meta.

- [ ] **Step 5: Stage**

```bash
git add plugins/lwtv-plugin/php/rest-api/class-app-json.php plugins/lwtv-plugin/php/_components/class-rest-api.php
```

---

### Task 4: PWA Management menu and Streaming Services page

**Files:**
- Create: `plugins/lwtv-plugin/php/admin-menu/class-pwa-menu.php` (`LWTV\Admin_Menu\Pwa_Menu`)
- Create: `plugins/lwtv-plugin/php/admin-menu/class-streaming-services.php` (`LWTV\Admin_Menu\Streaming_Services`)
- Create: `plugins/lwtv-plugin/php/admin-menu/templates/streaming-services.php` (markup and escaping only)
- Modify: `plugins/lwtv-plugin/php/_components/class-admin-menu.php` (in `add_settings_page()`, after `( new Validation() )->init();`, add `( new Pwa_Menu( new Streaming_Services() ) )->init();`)
- Modify: `docs/architecture/app-api.md` (new section "Streaming Services page"), `docs/plugin-structure.txt` (run `npm run docs:structure`, then replace its `TODO: describe` lines)

**Interfaces:**
- Consumes: `App_JSON::availability_json()`, `App_JSON::service_overrides()`, `App_JSON::override_terms()` (Task 3), and `Service_Report::build()` (Task 2).
- `Pwa_Menu`: `const PARENT = Streaming_Services::SLUG`, `const CAPABILITY = 'manage_categories'`, `const POSITION = 4` (after Search at 3). `init()` calls `add_menu_page( __( 'PWA Management', 'lwtv-underscores' ), __( 'PWA Management', 'lwtv-underscores' ), CAPABILITY, PARENT, array( $page, 'render' ), lwtv_plugin()->get_menu_icon( 'phone', 'dashicons-smartphone' ), POSITION )`. It then calls the page's `init()`, which adds the same-slug submenu titled `Streaming Services` so the first submenu item isn't labelled "PWA Management". If the `get_menu_icon` key `phone` doesn't exist in the icon collection, the dashicon fallback is fine; don't add SVGs.
- `Streaming_Services`: `const SLUG = 'lwtv_pwa_services'`, `const CAPABILITY = 'manage_categories'`, `init(): void`, `render(): void`. `render()` first checks `current_user_can( CAPABILITY )`, then builds the view data and includes the template.

**The page:**
- **Heading:** `Streaming Services`. Below it, a summary line: `%1$s services · %2$s providers · %3$s regions · data as of %4$s`. Each count is passed through `number_format_i18n`. The date is `generated_at` shown with `wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $generated_at ) )`. When `totals.unassigned > 0`, add `· %s providers without a service`.
- **Filter links:** `All (%d)` and `Flagged (%d)`, using the query arg `flagged=1`, read with `absint( wp_unslash( $_GET['flagged'] ?? 0 ) )` and no nonce (it's read-only). Flagged rows are those whose `flags` contain anything other than `no_term`. `no_term` alone is the normal state for auto services, and a flag that's always on isn't a flag.
- **Table:** a `widefat striped` table with the columns Service | Providers (how grouped) | Shows | Regions | Ways to Watch term.
  - **Service** shows the name, then the slug as `<code>`, then flag badges.
  - **Providers** lists one per line: `Name (id) — reason label`, plus `, reseller` when `reseller` is true.
  - **Reason labels:** `override` shows as "editor override", `ad_tier` as "ad tier", `automatic` as "automatic".
  - **Flag labels:** `fallback` shows as "fallback slug", `term_fallback` as "term fallback slug", `collision` as "name collision", `no_term` as "no term".
  - **Term column:** when `term_id` is set, the term name links to `get_edit_term_link( term_id, 'lez_watch_urls', 'post_type_shows' )`. Otherwise it shows "none · find" linking to `add_query_arg( array( 'taxonomy' => 'lez_watch_urls', 'post_type' => 'post_type_shows', 's' => rawurlencode( $name ) ), admin_url( 'edit-tags.php' ) )`.
- **Errors:** if `availability_json()` returns something that won't decode to an array, show a WordPress `notice notice-error` saying `The app's availability data couldn't be read.` instead of the table.

**Docs section:** what the page shows, where its data comes from (the cached availability JSON, so a term save is reflected on the next load), the 90 MB decode cost, the flag meanings, and that fixes happen on the term's TMDB provider IDs field.

- [ ] **Step 1: Build the classes, template and wiring as specified above**

- [ ] **Step 2: Lint, analyse and test**

Run `composer lint`, `composer analyse` and `vendor/bin/phpunit`. All must be clean. If PHPStan only flags the new files with baseline-style noise, fix the code; don't regenerate the baseline.

- [ ] **Step 3: Live check on lwtv.local** (the controller does this, not the implementer)

As an editor-role user:
- The **PWA Management** menu appears below Search. It opens Streaming Services, and the first submenu item reads "Streaming Services".
- The summary totals match `jq '{s:(.services|length),p:(.providers|length),r:(.regions|length)}'` run on the live availability JSON.
- The Flagged filter shows only rows with fallback, term-fallback or collision flags.
- Pick a service whose name contains `&` or `+` (for example `AMC+`). It renders once-escaped, and its "find" link searches for the right name.
- An overridden service links to its term's edit screen.
- A Subscriber-role user gets no menu, and a direct `admin.php?page=lwtv_pwa_services` is refused.
- Saving that term and reloading the page reflects the change, because the cache was flushed and rebuilt.

- [ ] **Step 4: Check structure-doc drift**

Run: `npm run docs:structure:check`
Expected: no drift.

- [ ] **Step 5: Stage**

```bash
git add plugins/lwtv-plugin/php/admin-menu/class-pwa-menu.php plugins/lwtv-plugin/php/admin-menu/class-streaming-services.php plugins/lwtv-plugin/php/admin-menu/templates/streaming-services.php plugins/lwtv-plugin/php/_components/class-admin-menu.php docs/architecture/app-api.md docs/plugin-structure.txt
```
