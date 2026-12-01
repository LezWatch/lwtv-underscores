# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [8.0.1] - 2026-12-01

### Added

- Search → Analytics, which logs each finished visitor search (header modal, sidebar box, results page) and reports it for 7, 30 or 90 days: summary cards, top searches, zero-result searches, slow and fallback searches, CSV export and Clear. No IP, user agent or user ID is stored, an actor's other names are stored as "(hidden name)", and rows older than 90 days are pruned by the daily cron or `wp lwtv meili analytics prune`.
- Search → MS Logs, listing the search server's last 15 tasks for this site's indexes, with the error for any task that failed.
- A Dictionary tab on Search → Settings for terms Meilisearch should treat as single words, applied to every index by an Apply job.
- A Ranking & fields tab on Search → Settings to change each index's searchable fields, ranking rules, filterable and sortable fields and stop words. A changed default is flagged until the override is kept or reset, and private fields (other names, post body) can never be filtered, sorted or ranked on.

### Changed

- Search → Rules is now Search → Synonyms, synonyms only, in two columns: save, test and export/import on the left, the editor on the right. Existing URLs keep working, and Apply again re-sends only the synonyms.
- Search → Compare now checks Meilisearch against WordPress's own search, and shows SearchWP only while that plugin is active.
- The header search modal's posts tab is now called Content.

### Fixed

- Archive keyword facets no longer stop at 1,000 results; the cap is now 10,000. After deploying, run `wp lwtv meili settings --type=<type>` for shows, characters and actors so the server picks it up.
- The jumbotron logo and tagline stay side by side on tablets instead of wrapping on portrait iPads.

## [8.0.0] - 2026-11-27

### Added

- Meilisearch search, built alongside SearchWP and switched on with `LWTV_MEILI_MODAL` (or the Search Settings page): `'editors'` for logged-in editors only, `'everyone'` for the whole site. SearchWP stays the default until the switch covers everyone.
- Four Meilisearch indexes, for characters, shows, actors, and posts and pages, kept in sync as content is published, edited, trashed or recalculated. `wp lwtv meili` sets them up, reindexes and reports their status.
- A header search modal with Shows, Characters, Actors and Posts tabs, result counts, alternate show names ("Also known as"), keyboard support, screen reader announcements and dark mode. It falls back to SearchWP, or to WordPress search, if Meilisearch can't be reached.
- The search results page (`/?s=`) served from Meilisearch for the people the switch covers, falling back to SearchWP when Meilisearch fails. The sidebar search keeps its scope tabs.
- Meilisearch engines for the FacetWP keyword facets ("Meilisearch – Shows" and so on), ready to pick in FacetWP → Facets.
- A **Search** admin menu:
  - **Settings**, with a Status tab (server connection, each index's document count, whether settings and synonyms match, reindex jobs), a General tab (the switch, the fallback, the search timeout, and Connection Settings for the Meilisearch URL and index prefix), and a Typo tolerance tab for each index.
  - **Rules**, for search synonyms.
  - **Compare**, for checking Meilisearch results against SearchWP side by side.
- An Other Names field on actors. Other names are searchable but never displayed. `wp lwtv migrate othernames` moves them out of the old excerpt field.

### Changed

- Same-name shows rank by Worth It, then score, so plain "skins" finds the UK original and "charmed" the 2018 one. Same-name actors rank queer actors first, then those with more characters.
- The Meilisearch URL and index prefix can be set on the Search Settings page instead of in `wp-config.php`. They default to `search.` plus the site's domain and to the environment type. A define still wins and greys out its field. The API keys stay in `wp-config.php`.
- Actors no longer have an excerpt ("Additional Notes") field; Other Names replaces it.

## Pervious Versions

- See [v7 Changelog](docs/changelogs/v7.md)
- See [v6 Changelog](docs/changelogs/v6.md)

*Versions prior to 6.0.2 are not covered in this changelog. See git history for full detail.*
