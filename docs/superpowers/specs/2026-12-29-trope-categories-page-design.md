# Trope Categories admin page, and Bury Your Queers as Bad (#910)

## Why

There are 38 tropes, and right now the only way to check their categories is to open each one. The page puts every trope on one screen, so the gaps show up: on lwtv.local, Background Queers (105 shows) and In Prison (27 shows) sit on N/A because the old lists expected the slugs `background-queers` and `in-prison`.

Bury Your Queers is on N/A too. That's correct for scoring today, but the label is wrong, and #911 sends these labels to the app. One flag is meant to be the truth for both, so BYQ becomes Bad.

## Goals

- **LezWatch.TV → Trope Categories**: a read-only table of every `lez_tropes` term.
- Bury Your Queers labelled Bad, with no change to any show score.

## Non-goals

- Editing categories from the page. Changes stay on the trope's own edit screen, which is admin-only (#907) and triggers the rescore (#909).
- Fixing the `prison` / `background` slug mismatch. The page surfaces it; the fix is a category change by an admin.

## Approaches

1. **Pure build class + thin admin class + template** (chosen). This is the Streaming Services pattern: rows and totals come from a unit-tested transform, and WordPress glue stays at the edge.
2. `WP_List_Table`. It brings sorting and paging, which 38 rows don't need, and it's harder to unit-test.
3. A column on the trope list screen. That's cheaper, but the issue asks for a page with totals and a gaps highlight.

## The page

- **Who can see it:** `manage_categories`, so editors and up. The page checks the capability itself, so a typed URL is refused.
- **Totals and filter links**, like `All (38) | Good (2) | Bad (4) | Maybe (3) | Ploy (5) | N/A (24)`. Each link filters the table using a `category` query arg. Because the page is read-only, there's no nonce, and an unknown value means All.
- **Columns:**
  - Trope name.
  - Category.
  - Shows: the term count, which is published shows only.
  - A link to the term edit screen: "Edit" for administrators (`activate_plugins`), "View" for everyone else.
- **Order:** most shows first, then by name.
- **"Needs a category":** shown on N/A tropes used by 50 or more shows (`GAP_THRESHOLD = 50`, my call). `none` never gets it, because N/A is correct for "no tropes".
- **"Own rule" note:** shown on `dead-queers`, `happy-ending` and `none`, whose effect on the score goes beyond their category. The wording says what each one does.
- **Source:** whether the category is stored or comes from the seed fallback. This tells you if `wp lwtv migrate tropecategories` has run.
- All strings use the `lwtv-underscores` domain, and all output is escaped.

## Bury Your Queers → Bad

- `Trope_Categories::SEED`: add `dead-queers` to `bad`.
- `Show_Tropes::score()`: leave `dead-queers` out of the Good/Maybe/Bad/Ploy tally and its denominator. Its only effect stays the existing multiplier (×0.66, or ×0.75 with Happy Ending, skipped when the death override is set).
- Result: no score changes. This is checked with `wp lwtv score-preview` before and after, and with a unit test that a show with BYQ scores the same whether BYQ is Bad or N/A.
- **Visible effect, intended:** the stats Tropes view's Trope Alignment counts shows by category, so shows with BYQ start counting under Bad, and the Mixed Alignment split shifts. The page's code comment already says that view groups tropes the same way the score does. With this change that stops being strictly true for BYQ, so the comment gets updated.
- On production, `wp lwtv migrate tropecategories` writes `bad` onto the term after deploy. Before it runs, the seed fallback already reads it as Bad.

## Left to the builder

The exact class names, the markup, and any CSS, which should reuse the admin tools stylesheet where possible.
