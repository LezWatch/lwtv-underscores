# Trope categories as a field on each trope (#907)

Milestone 8.3.0. Approved 2026-12-29.

## Why

The good/maybe/bad/ploy trope lists are hard-coded constants in `cpts/shows/scoring/class-trope-categories.php`. Moving them onto each `lez_tropes` term gives one source of truth that the show score, the stats views and (in #911) the PWA catalogue all read. The rest of 8.3.0 builds on this: rescoring on change (#909), the overview page (#910) and the catalogue field (#911). The Maybe fix is #908.

## Goals

- Each trope carries its own category: Good, Bad, Maybe, Ploy or N/A (default).
- Only administrators can change it. Editors and anyone else who can edit tropes see it read-only.
- The show score and stats read categories from the terms, not from constants.
- Shipping this changes **no** show score.

## Non-goals

- Rescoring when a category changes (#909), the admin overview page (#910), the catalogue field (#911), the Maybe behaviour change (#908).
- Slug special cases stay in code: `dead-queers` (death deduction), `happy-ending` (softer death factor), `none` (no-tropes score).

## Anti-goals

- Any window in which scores drift because the terms haven't been seeded yet.
- Editors able to change a category with a hand-built POST.

## Approaches considered

1. **Term meta, falling back to today's lists when a trope has no stored value** (picked). A deploy can't change scores even before seeding, and seeding just makes the values explicit.
2. **Term meta with a required seeding step.** Simpler code, but a deploy without the seed, or a recalc before it, turns every categorised trope into N/A and moves every score.
3. **An ACF options page holding the four lists.** Keeps it in one place, but puts the flag away from the trope and makes a separate admin-only screen. The issue already chose term meta.

## Design

- **Field:** an ACF select in `group_lwtv_term_tropes` (on `lez_tropes`), meta key `lez_termsmeta_trope_category`. Choices are `good` Good, `bad` Bad, `maybe` Maybe, `ploy` Ploy and `na` N/A, with `na` as the default.
- **Read-only for non-admins:** `acf/prepare_field` sets the select to disabled and adds a note that only administrators can change it, for users without `manage_options`. `acf/update_value` keeps the stored raw term meta for non-admins, whatever was submitted. The existing `ADMIN_ONLY_FIELDS` pattern hides fields from non-admins, so it doesn't fit and this field gets its own pair of handlers. Editors still save the trope's other fields.
- **Pure layer:** `Trope_Categories` keeps today's lists as seed data (`SEED`) and gains pure helpers:
  - `resolve( array $stored, array $slugs ): array` builds `slug => category` from the stored meta. A missing or empty value uses the seed's category, or `na` if the slug isn't in the seed. An unknown stored value counts as `na`.
  - `lists( array $map ): array` turns a map into `[ 'good' => [...], 'maybe' => [...], 'bad' => [...], 'ploy' => [...] ]`.
  - `category_for()` takes the map.
- `Show_Tropes::score()` and `Trope_Category_Coverage` take the lists as a parameter. The tests pass the seed lists.
- **Glue:** a new `Trope_Category_Store` reads every `lez_tropes` term's slug and meta in one query and caches the result in the object cache (group `lwtv`). The cache is cleared on `created_lez_tropes`, `edited_lez_tropes`, `delete_lez_tropes` and on any update of the meta key. `Calculations::show_tropes_score()` and `statistics/templates/shows/tropes.php` get their lists from the store.
- **Seeding:** `wp lwtv migrate tropecategories [--dry-run]` (fits the existing migrate command) writes the seed category onto each matching term that has no stored value. Terms that already have a value are left alone, so running it twice changes nothing. It reports what it wrote and any seed slug with no matching term.
- **Housekeeping:** writes go through `update_field()` with the field-key constant, so there's no literal meta write and no `Meta_Registry` entry is needed; the ACF JSON documents the field. Regenerate the data-architecture docs and update `docs/scoring/show-score.md`.

## Verification

- Unit tests (test-first): `resolve()` fallback cases, `lists()`, and the existing ShowTropes and TropeCategoryCoverage cases unchanged when given the seed lists.
- On lwtv.local: `wp lwtv score-preview` shows no changes before and after seeding. As an editor, the field is visible and disabled, and a crafted POST leaves it unchanged. As an admin, it can be changed.
- `composer lint`, `composer analyse` and `vendor/bin/phpunit` all pass.

## Left to the builder

- Exact cache key name, notice wording and the WP-CLI command's class location (following the existing `wp lwtv` command layout).
