# Streaming Services page (PWA Management) — design

**Date:** 2026-11-30
**Follows:** LezWatch/lwtv-underscores#755 (app catalogue API, release/8.1.0)
**Size:** small change (short design)

## Intent

The companion app gets its "where to watch" services from `lwtv/v2/app/availability`. There, TMDB providers are grouped into services automatically, and editors can override a grouping on a Ways to Watch term.

Every show has an IMDb id, so every show gets TMDB providers, and the automatic grouping is right almost all the time. What's missing is a place to **see what the app shows** and spot the rare wrong grouping. This is not a problems report on Data Validation.

## Goals

- A new top-level **PWA Management** admin menu. Later app screens go here too, such as viewer score (#757): held scores, approvals and thresholds.
- Its first page, **Streaming Services**, lists every service the app sees, and for each one:
  - the TMDB providers grouped into it, each with its id and *how* it got there: editor override, ad-tier fold or automatic;
  - how many LWTV shows it carries (streamable: `flatrate`, `free` or `ads`, in any region), and in how many regions;
  - a link to the Ways to Watch term that claims it, when one does.
- Quiet flags on the rare oddities: a `service-<id>` / `service-term-<id>` fallback slug, a collision `-<id>` suffix, and a service with no claiming term. A filter shows only flagged rows.

## Non-goals and anti-goals

- **No editing on the page.** Fixes happen on the term's TMDB provider IDs field. The page links out.
- **No change to the app's output.** The availability JSON stays byte-identical, so `data_version` must not move because of this work. `Service_Map::build()` output is untouched.
- Not a Data Validation tab. No findings store and no Data Health count.

## Approaches

1. **Read the app's own cached availability response (chosen).** The page uses the same cached JSON the phone downloads (`App_JSON::CACHE_AVAILABILITY`), building it the usual way on a cold cache. A new pure function explains each provider's grouping from that payload's provider dictionary plus the term overrides.
   - *Why chosen:* the page shows exactly what the app sees. A term save already flushes the availability cache, so the next page load reflects an editor's fix straight away.
2. **Rebuild from show postmeta on every load.** Rejected: every visit pays the full cold build (about 152 MB peak), and the page could drift from what the app has cached.
3. **Nightly snapshot via Action Scheduler.** Rejected: an extra job, and it's stale right after a fix, which is exactly when someone checks.

## Decided

- **Data source:** approach 1. Getting the JSON (cached, or built and cached on a miss) moves into one public `App_JSON` method that the route and the page share. The route's behaviour is unchanged.
- **Grouping reasons:** a new pure, test-first class in `rest-api/build/` (for example `Service_Report`). Its inputs are the decoded availability payload and the `service_overrides()` map. Its output is one row per service with providers, reasons, show count, region count and flags. For the reasons, it repeats `Service_Map`'s order of precedence (override, then ad-tier fold, then automatic) without changing `Service_Map`'s public output. If the builder adds a helper to `Service_Map`, `build()` must still return identical arrays (the existing `ServiceMapTest` cases stay green).
- **Term links:** an overridden service links to its term's edit screen. A service with no claiming term links to the Ways to Watch list, searched by the service name (`edit-tags.php?taxonomy=lez_watch_urls&post_type=post_type_shows&s=…`), so an editor can find or create the term.
- **Menu:** built like the Search menu (`meilisearch/class-search-menu.php`), with Streaming Services as the top-level page's landing screen.

## Proposed calls (correct any)

- **Capability:** `manage_categories`. Editors have it, and it's the right needed to fix a grouping on the term, so anyone who can act on the page can see it.
- **Header line:** service, provider and region totals, plus the payload's `generated_at` ("data as of …"), so a stale cache is visible.
- **Sorting:** services by show count, descending, then name.
- **Strings:** i18n with the `lwtv-underscores` text domain. Output escaped in a template; no logic in the template.

## Constraints

- The decoded availability body costs about 90 MB of PHP arrays (see `App_JSON::serve_cached()`). That's acceptable on an admin page under the 256 MB limit, but this path must never run on the front end or in a loop.
- `lwtv.local` has `LWTV_DISABLE_TRANSIENTS` on, so every local page load is a cold build. Expect it to be slow locally.
- PHP 8.1+, WordPress-Extra phpcs, PHPStan (`composer analyse`) clean.

## Sketch

```
PWA Management › Streaming Services
214 services · 3,104 providers · 141 regions · data as of 30 Nov 2026 09:12
[ All | Flagged (3) ]

Service        Providers (how grouped)                         Shows  Regions  Term
Netflix        Netflix (8) — override                            812      98   Netflix ↗
               Netflix Standard with Ads (1796) — override
AMC+           AMC+ (526) — automatic                             64      12   none · find ↗
               AMC+ Amazon Channel (528) — automatic (reseller)
service-2311 ⚑ ジャンプ (2311) — automatic, fallback slug            1       1   none · find ↗
```

## Left to the builder

- Class and file names, the page's markup and CSS (WordPress admin `widefat` table styling is fine), and how the filter is wired (a query arg is enough; no JavaScript is needed).
- Unit tests for the pure class: one case per reason (override, ad-tier fold, automatic, reseller-only), each flag (fallback, term fallback, collision, no term), the show and region counts, and the sort order.
