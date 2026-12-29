# Maybe tropes count as bad with Queer-for-Ratings (#908)

Milestone 8.3.0. Approved 2026-12-29.

## Why

Maybe tropes were always meant to be good only when the show doesn't have Queer-for-Ratings. The old code comment said so, but `Show_Tropes::score()` counted every Maybe trope as good. This makes the score do what was intended.

## Decision

When a show has the `queer-for-ratings` trope, every Maybe trope counts as **Bad**: it moves from the positive side of the tally to the negative side. The number of categorised tropes is unchanged. Without Queer-for-Ratings, Maybe still counts as good. (The user decided Bad, not neutral, on 2026-12-23.)

The check uses the `queer-for-ratings` slug, not the Ploy category. "Maybe" means whichever tropes have the Maybe category (#907).

## Approaches

There's only one sensible place for this: the scoring function. The stats Trope Alignment view counts which categories a show's tropes belong to, not how they score, so it stays the same. A Maybe trope still shows under Maybe there. Handling it anywhere else would split one scoring rule across two places.

## Effect

On lwtv.local, 9 of the 57 published Queer-for-Ratings shows also have a Maybe trope. Only those can move, and only downward. In practice none move today: each of the 9 has at most one Maybe trope alongside Queer-for-Ratings (itself a Ploy), so its trope tally was already 0 or below. `score-preview --all` before and after showed 0 of 2,323 shows changed. The rule matters for future tagging, for example a show with two Maybe tropes and Queer-for-Ratings.

## Verification

- Unit tests, written first:
  - Maybe with Queer-for-Ratings counts as bad.
  - Without it, Maybe still counts as good.
  - `coming-out` + `subtext` + `queer-for-ratings` gives 0 (it was 33.3).
  - `happy-ending` + `coming-out` + `subtext` + `queer-for-ratings` gives 0 (it was 50).
- On lwtv.local, `wp lwtv score-preview --all` before and after. Result: no show changed (see Effect).
- Docs: step 3 of the trope score in `docs/scoring/show-score.md`.
- After deploy: run `wp lwtv calc --all`.
