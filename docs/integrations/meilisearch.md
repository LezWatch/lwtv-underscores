# Meilisearch

* Host: DreamHost Dedicated Server
* User: See Mika

Meilisearch is a fast, open-source search and retrieval engine built in Rust for websites, applications, and AI workflows. It delivers sub-50ms search-as-you-type results with built-in typo tolerance, faceted filtering, geosearch, and hybrid keyword-and-semantic search.

Due to the growing size of the database, a Meilisearch self-hosted instance is being used to optimize speed and results.

* [Official Self Hosting Docs](https://www.meilisearch.com/docs/resources/self_hosting)

## Installation

1. Log in to the dedicated server as the admin account.
2. Create folder: `mkdir docker/meilisearch-lwtv/`
3. Create compose file: `touch docker/meilisearch-lwtv/docker-compose.yml`
4. Create a master key: `openssl rand -base64 32`

The docker compose file will look like this:

```yaml
services:
  meilisearch:
    image: getmeili/meilisearch:v1.57.0
    container_name: meilisearch-lwtv
    ports:
      - "127.0.0.1:7701:7700"
    volumes:
      - /home/[USERNAME]/docker/meilisearch-lwtv/data:/meili_data
    environment:
      - MEILI_MASTER_KEY=[MASTER_KEY]
      - MEILI_NO_ANALYTICS=true
      - MEILI_LOG_LEVEL=INFO
      - MEILI_UPGRADE_DB=true
      - MEILI_ENV=production
    logging:
      driver: "json-file"
      options:
        max-size: "100m"      # Keeps logs to a reasonable 100MB
        max-file: "3"
    restart: always
```

While normally you would save the docker data in a base level folder (i.e. `/docker/data/meilisearch-lwtv/`), we save it local to the image here in order to associate the data with the user. If the server is ever rebuilt by Dreamhost, the user data will be migrated automatically. This reduces the chances of lost data.

### Search guard

nginx doesn't talk to Meilisearch directly. It proxies to a small guard container (`meili-guard`, on `127.0.0.1:7702`) that lets the indexing keys through untouched and lets the public search key only search, with only the parameters the site sends. Install, checks and rollback: [docs/servers/meilisearch-guard/README.md](../servers/meilisearch-guard/README.md). Why: [docs/architecture/meilisearch.md](../architecture/meilisearch.md), "Private fields".

**The guard uses host networking, and must stay that way on this server.** Its compose service has `network_mode: host` with `HOST=127.0.0.1` and `PORT=7702`, and no `ports:` block. That's because something on the server (DreamHost's firewall tooling, as far as we can tell) wipes Docker's `DOCKER` iptables chain after Docker starts. The chain is missing from both `iptables` and `iptables-legacy`, and `iptables -L` answers "Incompatible with this kernel". Containers whose ports were published before the wipe keep working. Publishing a **new** port fails:

```text
failed to set up container networking: driver failed programming external connectivity on endpoint …
(iptables failed: iptables --wait -t filter -I DOCKER … -j ACCEPT: iptables: No chain/target/match by that name.
```

With host networking, Docker never touches the firewall for the guard. Two things follow:

- **`HOST=127.0.0.1` is load-bearing.** Without it, the guard listens on every interface, and port 7702 would let anyone skip nginx (and TLS). From outside the server, `curl -m 5 http://search.lezwatchtv.com:7702/health` must fail to connect.
- **It reaches Meilisearch at `UPSTREAM=http://127.0.0.1:7701`**, Meilisearch's own loopback mapping, not by the compose service name (host networking isn't on the compose network). Keep that mapping.

Meilisearch itself still publishes `127.0.0.1:7701` the normal way, so it has the same exposure whenever its container is **recreated**: an upgrade, or a compose change. See "Upgrading Meilisearch" below.

## API keys

The master key never leaves the server. WordPress gets two keys minted from it, per environment:

| Key | Goes in | Who sees it |
| --- | --- | --- |
| Indexing key | `LWTV_MEILI_INDEX_KEY` | WordPress (PHP) only. Never the browser, never a log. |
| Search key | `LWTV_MEILI_SEARCH_KEY` | Public by design: the browser uses it to search. |

Each environment gets its own pair, scoped to its own indexes, so a local save can never touch production:

| Environment | `LWTV_MEILI_INDEX_PREFIX` | Index names | Key `indexes` |
| --- | --- | --- | --- |
| Production | `production` | `production_characters`, `production_shows`, `production_actors`, `production_content` | `["production_*"]` |
| Staging | `staging` | `staging_characters`, `staging_shows`, `staging_actors`, `staging_content` | `["staging_*"]` |
| Local (lwtv.local) | `local` | `local_characters`, `local_shows`, `local_actors`, `local_content` | `["local_*"]` |

Every environment, production included, has a prefix, so every key is scoped by one `*` pattern and a new index type is covered without re-minting. The code still allows an empty prefix (bare `characters`, …), but don't use it: a key for bare names has to list each index one by one.

### Minting a pair

Run these **on the server**, against the loopback port, so the master key never crosses the network. Swap in the environment's name and `indexes` from the table.

1. Log in to the dedicated server as the admin account.
2. Load the master key into the shell (it's in `docker/meilisearch-lwtv/docker-compose.yml`): `export MEILI_MASTER_KEY='…'`
3. Create the indexing key:

   ```bash
   curl -s -X POST 'https://search.lezwatchtv.com/keys' \
     -H "Authorization: Bearer $MEILI_MASTER_KEY" \
     -H 'Content-Type: application/json' \
     --data-binary '{
       "name": "lwtv-local-indexing",
       "description": "LezWatch.TV lwtv.local: WordPress indexing",
       "actions": ["documents.add", "documents.delete", "indexes.create", "indexes.delete", "indexes.get", "settings.get", "settings.update", "stats.get", "tasks.get"],
       "indexes": ["local_*"],
       "expiresAt": null
     }'
   ```

4. Create the search key:

   ```bash
   curl -s -X POST 'https://search.lezwatchtv.com/keys' \
     -H "Authorization: Bearer $MEILI_MASTER_KEY" \
     -H 'Content-Type: application/json' \
     --data-binary '{
       "name": "lwtv-local-search",
       "description": "LezWatch.TV lwtv.local: public search",
       "actions": ["search"],
       "indexes": ["local_*"],
       "expiresAt": null
     }'
   ```

5. Each response has a `key` field. **It is shown only once**, so copy it straight into `wp-config.php` (below).
6. `unset MEILI_MASTER_KEY` and log out.

Why those actions: `indexes.delete` is what `wp lwtv meili reindex --fresh` needs, and `tasks.get` lets the CLI wait for each step to finish. Nothing on the list can read or create other keys.

Don't add `version` or any other global action (`keys.*`, `dumps.*`, `snapshots.*`, …): Meilisearch refuses them on a key scoped to `indexes` (`index_scoped_api_key_with_global_action`). Check the server version on the server with the master key instead (see Upgrading).

### Listing and revoking keys

```bash
curl -s 'http://127.0.0.1:7701/keys' -H "Authorization: Bearer $MEILI_MASTER_KEY"
curl -s -X DELETE 'http://127.0.0.1:7701/keys/<uid>' -H "Authorization: Bearer $MEILI_MASTER_KEY"
```

The list shows each key's `uid`, `name` and scope, but never the key value again. A leaked search key only lets someone search; still, revoke and re-mint. A leaked **indexing** key can delete the index: revoke it, mint a new one, update `wp-config.php`, then `wp lwtv meili reindex --type=all --fresh`.

## WordPress setup

Add the two keys to each environment's `wp-config.php`. They stay there: they're never stored in the database or shown on a page.

```php
define( 'LWTV_MEILI_INDEX_KEY', '…' );        // indexing key
define( 'LWTV_MEILI_SEARCH_KEY', '…' );       // search key
```

The URL and the index prefix are optional. With nothing set, the URL is `https://search.` plus the site's host (lwtv.local → `https://search.lwtv.local`), and the prefix is the environment type (`WP_ENVIRONMENT_TYPE`, which reads as `production` when unset). To use something else, set it on **Search → Settings → General → Connection Settings**, or define it, which wins and greys the field out:

```php
define( 'LWTV_MEILI_URL', 'https://search.lezwatchtv.com' );
define( 'LWTV_MEILI_INDEX_PREFIX', 'local' ); // staging: 'staging'; production: 'production'
```

Check what's in effect on the Status tab, which shows each value's source. A database copied from another environment keeps only the overrides saved there, never that site's defaults, so look at the Status tab after copying one.

If the site sets `WP_HTTP_BLOCK_EXTERNAL` (lwtv.local does), let the search host through, or every request is refused with "User has blocked requests through HTTP":

```php
define( 'WP_ACCESSIBLE_HOSTS', 'search.lezwatchtv.com' ); // comma-separate if there are others already
```

Until the first three constants are set, the Meilisearch code does nothing at all: no hooks, no admin page. That's also the off switch: comment them out to stop all syncing.

To see sync failures, tick **meilisearch** under LezWatch.TV → Debugging → log topics.

### First run on an environment

Do this once per index: characters, then shows, then actors (actors have extra steps first: see [Actors: other names](#actors-other-names)), then content. Sync never creates an index, so until `settings` or `reindex --fresh` runs for a type, saves skip it and admins see "the Shows index … isn't set up on this site" on the Dashboard. That notice is the reminder; running these steps clears it.

```bash
wp lwtv meili status --type=shows            # server up? right index? (expect an index_not_found warning)
wp lwtv meili reindex --type=shows --dry-run # builds every document, sends nothing; count should match published shows
wp lwtv meili reindex --type=shows --fresh   # creates the index, applies settings, sends everything
wp lwtv meili status --type=shows            # document count, and "Settings match the saved settings"
```

Swap `--type=shows` for `--type=characters` (or leave it off: characters is the default) for the characters index, or `--type=content` for posts and pages. `--type=all` does every index.

For content, the dry-run count should match published posts plus published pages, minus any with a password (930 on lwtv.local, 2026-11-25: 909 posts, 21 pages). Private, draft and password-protected posts never go in.

Every command prints `Index: <name> on <host>` before it touches each index. **Read that line before anything that writes.**

Then open **Search → Compare** in wp-admin, pick Characters, Shows, Actors or Content, and try a few names (for Content: a show name like "batwoman", or a page like "show scores"). Compare shows Meilisearch next to WordPress's own search. A SearchWP column appears only while SearchWP is active (it's deactivated on production); its Content column has few rows, because SearchWP has no content engine, so it uses `default` and only the posts and pages in its top 20 show.

### Actors: other names

Actors' former, married and stage names used to live in the excerpt ("Additional Notes"), a workaround from Jetpack Search. They now have their own field, **Other Names** (`lezactors_other_names`), which is searchable but never shown on the site or returned by Meilisearch. Moving them is a manual command, and the order matters on each environment, because while SearchWP is the live search it finds dead names through the excerpt until the move. Steps 2 and 6 are for SearchWP only: skip them where it's deactivated.

1. Deploy the code.
2. In SearchWP → Engines → Actors, add the custom field `lezactors_other_names_*_lezactors_other_name` (SearchWP's wildcard is `*`, which matches every row; a `%` is taken literally and matches nothing). Save.
3. See what would happen. Nothing is written, and no names are printed:

   ```bash
   wp lwtv migrate othernames --dry-run
   ```

   Each actor with an excerpt gets a decision: `move` (a list of names), `clear` (blank text), `review` (prose, a URL, a quote: a human decides) or `skip` (Other Names already has rows; nothing is merged).
4. Run it: `wp lwtv migrate othernames`. It moves the `move` rows into Other Names and empties their excerpts, each only after the names read back from the new field; one that doesn't is reported as failed and keeps its excerpt. `review` and `skip` are left alone. It refuses to start if the Other Names field isn't loaded (old theme code). The report lists every actor by name, private ones included (the status column says which), so keep it to the terminal.
5. Deal with the leftovers by hand. Editors can't see the excerpt any more, so the terminal is the way in:

   ```bash
   wp lwtv migrate othernames --dry-run --show-review   # prints each leftover excerpt in full, with an edit link
   wp lwtv migrate othernames --clear=123,456           # empties those excerpts once handled
   ```

   `--show-review` output can contain dead names: don't paste it anywhere public.
6. Rebuild SearchWP's index (the Rebuild Index button on SearchWP's Engines screen), because the migration writes straight to the database and SearchWP doesn't notice.
7. `wp lwtv meili settings --type=actors`, then `wp lwtv meili reindex --type=actors`.

A second dry run should report nothing to move.

Good to know:

- With SearchWP's highlighting on, a search for a former name can show that name in the result's excerpt on the search results page. Accepted (Mika, 2026-11-25): these names aren't secret, and the search is meant to find them.
- Old names stay in actor revisions (WordPress copies the excerpt into each one). Only editors can see revisions, and they can see Other Names anyway, so revisions aren't scrubbed.
- An actor marked **Hide All** never has a document. **Hide Date of Birth** drops the birth year from the document; the death year stays.

## Search modal

The header search button opens a Meilisearch modal (tabs for Shows, Characters, Actors and Content). Who gets it is set on **Search → Settings** (see [Search settings](#search-settings)). The old `wp-config.php` switch still works, and wins while it's there:

```php
define( 'LWTV_MEILI_MODAL', 'editors' );  // users who can edit posts
define( 'LWTV_MEILI_MODAL', 'everyone' ); // every visitor
```

Use one line, not both; better, remove it and use the Settings page. It only works once the three required `LWTV_MEILI_*` constants are set. Anything else (unset, `false`, a typo like `'Editor'`) is off: the header gets SearchWP's modal while SearchWP is active, and no search button once it's deactivated. To turn it off, delete the line or comment it out. Production has been on `'everyone'` since 8.0.0 (2026-11-27); changing that is Mika's call.

**The redirect and pinned-results steps in [retiring-searchwp.md](retiring-searchwp.md) are settled (both dropped, 2026-11-26), so they didn't block `'everyone'`.** The same switch moves the full results page to Meilisearch (see [Search results page](#search-results-page)). SearchWP's search redirect and its Custom Results Order pins never applied to the people it covers, and both plugins are now deactivated with SearchWP.

**Which modal am I seeing?** The Meilisearch one has a row of tabs with counts under the search box. SearchWP's has the Everything / TV Shows / Characters / Actors pills above a "Search the Database" box. In the page source, the Meilisearch one is `<dialog id="lwtv-meili-dialog">`.

**When Meilisearch is down or slow** (an error, or no answer within the Settings timeout, 2 seconds by default), the modal says "Search is unavailable right now" with a link to the search page, which falls back to WordPress's own search (see [Search results page](#search-results-page)). That's what happens with SearchWP deactivated. Only while SearchWP's modal plugin is active does the modal close and SearchWP's open with the same words in it instead, with the button opening SearchWP for the rest of that page view. Either way the browser console shows `LWTV search: falling back to SearchWP` (the wording is older than SearchWP's deactivation) with the HTTP status, `TypeError` (couldn't connect) or `timeout`. A `400` usually means one index is missing on this environment: run `wp lwtv meili status`.

Pages with the modal on also carry `<link rel="preconnect" href="https://search.lezwatchtv.com" crossorigin="anonymous">` in the head, so slow phones don't spend the 2-second budget connecting.

With `'everyone'`, the search key is printed into cached pages: after rotating `LWTV_MEILI_SEARCH_KEY`, purge the page cache, or cached pages fall back (403) until they expire. If the search key is ever set to the indexing key, the modal switches itself off.

To test the fallback, add a throwaway mu-plugin and delete it afterwards:

```php
add_filter( 'lwtv_meili_modal_config', function ( $c ) {
	$c['url'] = 'https://127.0.0.1:9'; // or: $c['tabs'][2]['uid'] = 'local_nope';
	return $c;
} );
```

## Search results page

The same switch (Search → Settings, or `LWTV_MEILI_MODAL` while defined) moves `/?s=` (`search.php`) to Meilisearch for the people it covers: pressing Enter in the modal, "See all results", and the sidebar search card all land there. It shows the modal's four tabs with counts. Each tab is a link (`/?s=supergirl&type=characters&paged=2`), so the page works without JavaScript. With no `type`, it opens on the strongest-match tab, the same rule as the modal. A `paged` past the end shows the last page. Results are 20 per page, and pages stay `noindex`. While the switch is on, the sidebar card has no Shows / Characters / Actors radios: the tabs replace them.

**Which page am I seeing?** The Meilisearch page has a row of tabs with counts under the heading, a count line ("14 characters") under "Search Results for:", and one result per row with an excerpt. The fallback (WordPress's own search, or SearchWP's while it's active) is a grid of cards. In the page source, the Meilisearch one has `<div class="lwtv-meili-page">`.

**When Meilisearch is down or slow** (an error, a non-2xx, or no answer within the Settings timeout, 2 seconds by default), the page quietly falls back to WordPress's own search (SearchWP's, if it were active again) and its card grid. Visitors see no error. The `meilisearch` debug topic logs `Search page fell back to SearchWP: …` (older wording; it means the fallback, whichever runs) with Meilisearch's error code (never a key); tick the topic under LezWatch.TV → Debugging to see it. A `400 index_not_found` means an index is missing on this environment: run `wp lwtv meili status`.

**A hit WordPress no longer has** (unpublished or deleted while a sync failed) is skipped, so a page can show 19 rows instead of 20. `wp lwtv meili reindex` fixes it.

To test the fallback, add a throwaway mu-plugin and delete it afterwards:

```php
add_filter( 'lwtv_meili_search_request', function ( $body ) {
	$body['queries'][0]['indexUid'] = 'local_nope';
	return $body;
} );
```

## FacetWP keyword facets

The keyword boxes on the shows, characters and actors archives are FacetWP search facets. Each one picks its engine in FacetWP's settings, in the database.

**To switch one:** FacetWP → Facets → `search_characters` (or `search_shows`, `search_actors`) → **Search engine** → "Meilisearch – Characters" (or Shows, Actors) → Save. Then check that archive: type a name, add a typo, and combine it with another facet.

- **Who gets Meilisearch:** the people the switch (Search → Settings, or `LWTV_MEILI_MODAL` while defined) covers: everyone on production. Anyone it doesn't cover gets the fallback below, as if Meilisearch were down.
- **Every word must match.** "alex danvers" finds Alex Danvers, not every Alex. Words under 5 letters get no typo tolerance (a Meilisearch default), so "alx" won't find "alex".
- **If Meilisearch is down,** the box uses FacetWP's own WordPress search (SearchWP's engine for that type only if SearchWP were active again), and the failure is logged under the **meilisearch** debug topic.
- **Up to 10,000 matches.** The box asks for at most 10,000 hits, and each archive index has `pagination.maxTotalHits` 10,000 to match (Meilisearch's default is 1,000). If `wp lwtv meili status` says `Settings differ from the saved settings: pagination`, the server is still on the old limit: run `wp lwtv meili settings --type=<type>` (a settings update, not a reindex). Check: actors archive, search "mar", sort A–Z, the count should be the full number of matches, not 1,000.
- **To switch back:** set the engine to FacetWP's default (WordPress search). The "SearchWP – Characters" (and so on) engines are only in the list while SearchWP is active.

## Search settings

wp-admin → **Search → Settings** (admins only).

**General tab.**

- **Who gets Meilisearch search:** Off, Editors (users who can edit posts) or Everyone. This replaces the `LWTV_MEILI_MODAL` line in `wp-config.php`. **While that line is there, it wins:** the choice is greyed out and says "Set in wp-config.php".
- **Moving an environment off wp-config:** after the deploy, open Search → Settings once (that saves the line's value on the page, and the note says "also saved here"), then remove the `LWTV_MEILI_MODAL` line from `wp-config.php`. Nothing changes for visitors. From then on, change it on the page.
- **Fallback timeout:** how long search waits for Meilisearch before falling back (500–5000 ms, default 2000). The line under it says what it falls back to: SearchWP while it's active, WordPress search after that.
- **Page cache:** logged-out visitors get pages cached by nginx (Redis). A change to or from **Everyone**, or a timeout change while it's Everyone, reaches them only as those pages expire. To apply it now, purge the page cache yourself; the page never does.

**Status tab.** The server, keys (set or not, never their values), and each index: whether it's set up, its documents, and whether its settings, synonyms and dictionary match. "Settings match" compares the server with the defaults plus whatever you customised, so a change made on the Ranking & fields tab is not a difference. The buttons per index:

- **Apply settings** (when something differs): re-sends the saved settings (the defaults plus any Ranking & fields changes), the synonyms and typo tolerance. Takes a few seconds.
- **Reindex**: the same repair as `wp lwtv meili reindex`, in the background, with progress ("500 of 930 sent"). Search keeps working while it runs.
- **Set up** (when the index isn't set up here): creates it, applies its settings and fills it. Same as `wp lwtv meili reindex --type=<type> --fresh` on an index that doesn't exist.
- **Cancel**: stops a running job after its current batch. What was already sent stays; run Reindex again later.

**Search → MS Logs** (admins only): the last 15 things the search server did for this site's indexes, newest first; **Refresh** reloads it. It covers what jobs started and also CLI runs and the syncs that happen when a post is saved; other environments' indexes on the same server aren't shown. When a job or save fails and the reason isn't clear, open it: a **Failed** task has **Show error** with Meilisearch's own code and message (`invalid_document_id — …`). If the page says it couldn't load the tasks, the server is down or the indexing key can't read tasks.

**Typo tolerance tab.** One block per index: allow typos, the word lengths for one and two typos, fields and words that must match exactly, and numbers. **Save and apply** stores it and applies it to that index in the background; **Reset to defaults** goes back. The defaults are what search did before this tab existed (1 typo from 5 letters, 2 from 9; shows: no typos on nations), so after a deploy nothing changes on any index until someone saves. On an environment that already ran `wp lwtv meili settings --type=shows`, `wp lwtv meili status --type=all` shows no drift with nothing saved. If a save can't be applied (a job running, the server down, or the index not set up), it's still saved, and the Status tab shows that index's typo tolerance as differing: use **Apply settings** when it can run. A wrong first letter counts as two typos, so "alex canvers" finds Alex Danvers only with two typos allowed at 7 letters or fewer.

**Ranking & fields tab.** One block per index, for the five settings behind how search finds and orders results: searchable fields (their order is their priority), ranking (Meilisearch's built-in rules plus tie-breakers), filterable fields, sortable fields and stop words. Admins only. **Save and apply** stores the change and applies it to that index in the background; the index then shows **Customised** with the settings it differs on.

- **To customise:** pick the index in the rail, change a setting, **Save and apply**. Nothing is sent to the server until you save. Search keeps working while it applies.
- **What it won't let you do:** the actors' Other Names and a post's body can be searched, but never made filterable or sortable or used as a tie-breaker (anyone with the public key could use that to confirm a hidden name), and `id` always stays filterable (reindex needs it). The tab says why when it refuses; nothing is saved until every setting passes.
- **To go back:** **Reset to default** on one setting puts the default back in the form; review it, then **Save and apply** to use it. **Reset all** resets the whole index and saves and applies at once.
- **Typo tolerance link:** the "no typos on these fields" list only offers fields that are still searchable. If you switch a field off as searchable, it's dropped from that list and the Typo tolerance tab shows it as "(removed: no longer searchable)".
- **If a save can't be applied** (a job running, the server down, or the index not set up), it's still saved. Status shows the settings as differing, and **Apply settings** catches the server up when it can run.

**"The default changed since" (Keep mine or Reset).** If a release changes the built-in default for a setting you customised, your choice keeps applying, but the tab flags it. Read what the new default is, then choose **Keep mine** (your value stays, the flag clears, nothing is sent) or **Reset to default** (puts the new default in the form; **Save and apply** to use it). Nothing is dropped unless you reset it.

**"Saved value isn't in use".** A saved setting no longer passes the checks (usually it names a field the documents no longer have), so search is using the default for it and ignoring your value. Open the tab, review it, then save a valid value, or choose **Clear the saved value** (or Reset to default). Other settings on that index still apply.

**Reading `wp lwtv meili status`.** After the document count it prints one of two settings lines: "Settings match the saved settings." (the server equals the defaults plus any Ranking & fields changes) or a warning naming the keys that differ, with the command to fix it (`wp lwtv meili settings --type=<type>`). Then `Customised: none`, or `Customised: ranking, stop words` (the labels are searchable fields, ranking, filterable fields, sortable fields, stop words). Two more warnings can follow, one per setting:

- `<setting>: the default changed since this was customised. Review it in Search → Settings → Ranking & fields.` The override still applies; use **Keep mine** or **Reset to default** on the tab (above).
- `<setting>: the saved value isn't in use. Review it in Search → Settings → Ranking & fields.` The default is in force for that setting; fix or reset it on the tab.

Emptying an index first (`--fresh`) is CLI-only on purpose. Jobs run in Action Scheduler (Tools → Scheduled Actions, hook `lwtv_meili_job_task`). While one runs on an index, the CLI's `reindex` and `settings` refuse to touch that index ("A reindex job is running on …"); so do `synonyms apply` and `dictionary apply`: cancel it on the page or wait.

## Search rules (synonyms)

wp-admin → **Search → Synonyms** (admins only). One list applies to all four indexes. The page has two columns: **Save and apply** (with its "Applied to N of N set-up indexes" line), **Test a search** and **Export and import** on the left, the synonyms on the right. On a narrow screen they stack, the actions first.

- **Two-way groups:** every word means the same thing ("nonbinary, non-binary, non binary, enby").
- **One-way:** typing the first word also finds the others, not the reverse ("tlw" → "the l word").

**To edit:** change the list, then **Save and apply**. The line under the button goes from "applying" to "Applied to N of N set-up indexes" within a few seconds. Errors (a word in two groups, a group of one word, the same one-way word twice) block the save and show under their row; **Go to the first error** moves there. A stop word ("from", "on", "with", "in") is a warning: it saves, but search ignores that word, so the synonym won't do anything. Use **Test a search** to check a word against every index.

**"X isn't set up here"** means that index doesn't exist on this environment yet, so it was skipped (on purpose: sending it settings would create an empty one). Once `wp lwtv meili reindex --type=<type> --fresh` (or `settings`) builds it, it gets the synonyms too.

**"not applied (…)"** means the search server didn't take the list. The list is saved anyway. Fix the server, then **Apply again** (or `wp lwtv meili synonyms apply`).

**Starter list.** On an empty list the page offers **Load starter list** (built into the plugin: the abbreviations and spellings found in testing). It loads into the editor unsaved, so review it, then save.

**Staging → production.** On staging: **Export** downloads `lwtv-search-rules-<host>-<date>.json` (`{ version, synonyms }`: no status, no keys). On production: **Import…**, check the counts in the dialog ("This replaces the current list"), then **Replace and save**. The file goes through the same checks as a normal save; if it has an error, nothing is imported.

## Dictionary

wp-admin → **Search → Settings → Dictionary** (admins only; `admin.php?page=lwtv_meili_settings&tab=dictionary`). Terms Meilisearch should keep whole even though they contain spaces or punctuation ("9-1-1", "sci-fi", "J. R. R."), for all four indexes. Up to 100 terms of up to 64 characters. Type a term and press Enter, or paste a comma-separated list. Then **Save and apply** and confirm. **Every dictionary change makes Meilisearch reprocess all four indexes**: search keeps working, but the change takes a few minutes to show. The save starts the Apply job on each index (the Indexes card beside the list shows each one's last job; Search → MS Logs shows the reprocessing tasks). An index with a job already running, or that isn't set up, or a server that can't be reached, is named in the notice: use **Apply settings** on the Status tab once it's clear. A single word ("Supercorp", "WayHaught") gets a warning that the dictionary won't change it: those already match as one word. To make a ship name find its characters, add a synonym group on Search → Synonyms ("supercorp, kara danvers, lena luthor") instead.

There's no export file for the dictionary: to copy it to another environment, `wp lwtv meili dictionary show` prints it, or retype it (it's short).

**From the CLI:**

```bash
wp lwtv meili synonyms show    # the saved list, as JSON
wp lwtv meili synonyms apply   # re-send it to every index and wait (after a restore, or if status reports drift)
wp lwtv meili dictionary show  # the saved dictionary, as JSON
wp lwtv meili dictionary apply # re-send it to every index and wait; each index is reprocessed
```

`wp lwtv meili settings` and `reindex --fresh` keep the synonyms and dictionary: they send the defaults plus the saved lists. `status` prints "Dictionary matches Search > Settings > Dictionary." per index, or a warning to run `wp lwtv meili dictionary apply`.

## Search analytics

wp-admin → **Search → Analytics** (admins only) shows what visitors searched for. It keeps no personal data: no IP address, user, cookie or browser details. Searches by anyone who can edit posts are never logged, so testing your own searches won't show up. How it works: [architecture](../architecture/meilisearch.md#search-analytics).

**Reading the page.** It's built for a weekly look. Pick **7, 30 or 90 days** (the URL keeps `&range=`; 7 is the default). At the top, one line:

- **Searches:** every logged search. One visitor refining a search within 5 seconds counts once.
- **Found nothing:** searches that found nothing, out of searches Meilisearch answered. Searches that fell back to WordPress search aren't counted either way.
- **Typical response:** the median time in the visitor's browser, in ms (for the results page, the wait for the page), with the time 95% of searches beat.
- **Fell back:** searches where Meilisearch failed or timed out and WordPress search took over, out of all searches.

Each says how it changed since the same length of time before (for 7 days, the 7 days before that).

Below it, two charts: **searches per day** and **found nothing per day**. Past 30 days each bar is a week. Hover a day, or tab to the chart and use the arrow keys, to read its numbers.

**To review** is the worklist: every search that found nothing, one row per term, most searched first. Each row says where it found nothing and, if somewhere else found it, where. Filter by:

- **Found elsewhere:** nothing in the scope picked (say Shows), but another scope finds it. Often a show that's missing, or a network or genre searched as a show. **Search shows** opens TV Shows searched for the term, drafts included.
- **Never found:** nothing anywhere it was searched. A typo, another language, or something not in the database yet. **Add synonym** opens Search → Synonyms with a new one-way entry for the term ready to fill in; **Search shows** is there too.
- **Likely noise:** fewer than 3 letters. **Dismiss all noise** clears them in one go.

**New** means it didn't fail in the period before. **Dismiss** takes a row off the list in every scope it failed in; a row that failed in several scopes also has a button per scope. A dismissed search comes back if it fails again more than 30 days after it was dismissed. **N dismissed** lists them, with who dismissed each and when, and **Undo**.

Beside the list: the **top 10 searches** (each opens Search → Compare with the term, and the index when it wasn't "All", already searched) and a **Speed** count of slow and fallback searches. Below, the full tables (top 50 each):

- **Top searches:** the most common, with average hits (a dash when every search for it fell back). **Test** opens Compare.
- **Slow and fallback searches:** over 1,500 ms or fell back, with average time and fallback count. A term here more than once is worth a look.

**Clear all logs** is inside **Manage logs** at the bottom. It deletes every logged search and keeps dismissals.

A term in *italics* as "(hidden name)" was an actor's other name, replaced before it was saved. It has no Test link. The counts are real.

An empty range says "No searches logged in this range." A fresh install has nothing until visitors search.

**Download CSV** saves one row per search in the range (site time, term, scope, hits, ms, fallback), for a spreadsheet. Terms that start with `=`, `+`, `-` or `@` get a `'` in front so the spreadsheet won't treat them as formulas.

**Clear all logs** asks first, then deletes every logged search in every range. It can't be undone.

**Retention.** Rows older than 90 days are deleted by the daily cron. By hand:

```bash
wp lwtv meili analytics prune   # delete rows older than 90 days
wp lwtv meili analytics masks   # rebuild the other-names list and always re-mask old rows
```

`masks` prints only counts: how many names it holds and how many old rows it masked (never the names). It re-masks every time, even when no name changed. Saving, trashing or deleting an actor rebuilds the list by itself, and adding a name masks the old rows that match, so you only need this after a restore, an import that bypassed saving, or a mask pass that failed. If it says the list couldn't be built, ACF isn't active.

If the list can't be built on a request (ACF not loaded and no saved list), searches are dropped, never logged unmasked. Removing an other name, or deleting the actor, stops masking new searches for it; rows already masked stay hidden.

### Checking that logging works

1. Open the site in a private window (logged out: editors are skipped on purpose), DevTools → **Network**, filter on `search-log`.
2. Open the search modal and type a search, then **stop for a second**. One `POST …/wp-json/lwtv/v1/search-log` should appear, status **204**, no body, at the page's own scheme (`https://`). Typing on should not send more until you pause again. While Meilisearch is down the sidebar box behaves the same: one POST per pause, not one per keystroke.
3. Press Enter instead: the modal sends nothing, and the results page sends one POST on load (page 1 only).
4. **Search → Analytics** shows the search at the 7-day range straight away (reload the page).

If nothing is sent: the modal isn't Meilisearch's here, you're logged in as an editor, or the page's `#lwtv-meili-config` has `"log": ""`. If it's sent but the page stays empty, the origin may not be this site's host (the endpoint answers 204 and drops it). Check the request's `Origin` header.

### Limits

The endpoint always answers 204, so a rejected search looks the same as a saved one. At most 120 rows are written a minute site-wide, so a burst of searches during a spike or an attack won't all show. Raise that in code (`Search_Log_Cap::CAP`), not on the page.

## When something's wrong

Start with `wp lwtv meili status`. It answers most of the questions below.

| Symptom | Likely cause | Fix |
| --- | --- | --- |
| `Meilisearch is not configured. Missing in wp-config.php: …` | Constants missing on this environment | Add the ones it names. |
| `User has blocked requests through HTTP` | `WP_HTTP_BLOCK_EXTERNAL` without the host allowed | Add `WP_ACCESSIBLE_HOSTS` (above). |
| `Server unreachable: cURL error 7` / `28` | Container down, or nginx not proxying | On the server: `docker ps`, then `cd docker/meilisearch-lwtv && docker compose up -d`. Check `curl -s http://127.0.0.1:7701/health` says `available`. |
| `HTTP 403: lwtv_guard_forbidden` on saves, reindexes or `status` | This environment's indexing key isn't in the guard's `TRUSTED_KEYS` (new or rotated key), so the guard treats it like the public key | Add it to `guard.env` on the server, then `sudo docker compose up -d meili-guard`. |
| Searches answer `HTTP 400: lwtv_search_param_not_allowed`; the modal falls back to WordPress search | The theme sends a search parameter the guard doesn't allow | Add it to `ALLOWED` in the guard's `rules.js` on the server, then `sudo docker compose restart meili-guard`. |
| `docker compose up` fails: `iptables failed: … -I DOCKER … No chain/target/match by that name` | The server's firewall tooling wiped Docker's chain (see "Search guard") | For the guard: make sure its service uses `network_mode: host`, not `ports:`. For Meilisearch: see "Upgrading Meilisearch". |
| `HTTP 401` / `HTTP 403: invalid_api_key` | Wrong key, revoked key, or a key scoped to another environment's indexes | Check the prefix matches the key's `indexes`; re-mint if needed. |
| `HTTP 403: invalid_api_key` on **one** line of `status` (e.g. `Index stats:`) while the others work | The key is valid but lacks that action (Meilisearch words a missing permission as "invalid") | Compare the key's `actions` (`GET /keys`) with the list above. Actions can't be added to a key: mint a new one and delete the old. |
| `index_not_found`, or the Dashboard says "the … index isn't set up on this site" | Index never built on this environment (saves are skipping it) | `wp lwtv meili reindex --type=<type> --fresh`. The notice can lag up to five minutes. |
| `Unknown --type "show"` | Typo | Use `characters`, `shows`, `actors`, `content` or `all`. |
| The switch on Search → Settings is greyed out | `LWTV_MEILI_MODAL` is defined in `wp-config.php`; it wins | Open the page once so the value is saved there, then remove the line. |
| A Reindex or Set up on the Status tab sits at "0 of …" | Action Scheduler isn't running (the page starts it while it's open; otherwise WP-Cron's next run) | Keep the page open, or run `wp action-scheduler run --hooks=lwtv_meili_job_task --group=lwtv`. Check Tools → Scheduled Actions for a failed `lwtv_meili_job_task`. |
| A job on the Status tab says "The background step stopped before the job finished" | Its Action Scheduler step died (a PHP fatal or a failed action) | Look at Tools → Scheduled Actions for the failed `lwtv_meili_job_task` and its log, fix the cause, then press Reindex (or Set up) again. |
| A job says `Task … failed: …` | Meilisearch rejected one of the job's batches (the message is Meilisearch's own) | Fix what it names, then Reindex again. `wp lwtv meili reindex --type=<type>` stops on the same error. |
| `A reindex job is running on …` from the CLI | A Search → Settings job holds that index | Cancel it on the Status tab, or wait for it to finish. |
| A synonym doesn't work | The index didn't take the list (status says `Settings differ from the Search Synonyms page: synonyms`), or a word in it is a stop word | `wp lwtv meili synonyms apply`; if it still doesn't work, check the page for a stop-word warning on that row. Synonyms only match words in the index's searchable fields (shows: names, alternate names, characters, actors, years and nations, not genres or stations). |
| A term with a hyphen or dot is still split | The index didn't take the dictionary (status says `Settings differ from Search > Settings > Dictionary`), or it's still reprocessing | `wp lwtv meili dictionary apply`, then check Search → MS Logs until the `settingsUpdate` tasks succeed. |
| `Settings differ from the saved settings: …` | The defaults changed (for example after pulling a code update), a Ranking & fields change wasn't applied, or the server was reset | `wp lwtv meili settings --type=<type>` (the warning names the type). |
| An actor marked Hide All is still findable | Their sync failed (server down) and their status hasn't caught up | `wp lwtv meili reindex --type=actors`: it prunes every document it didn't build, Hide All actors included. |
| `reindex` stops at "Stale-document cleanup" saying `id` isn't filterable | Settings are older than the code | `wp lwtv meili settings --type=<type>`, then `reindex` again. |
| A post's new tag or category name isn't searchable | Renaming a term doesn't re-sync the posts that carry it | `wp lwtv meili reindex --type=content` (about 5 seconds). |
| A private, draft or password-protected post shows up in content results | Its sync failed while the server was down | `wp lwtv meili sync <id>`, or `reindex --type=content`, which prunes it. |
| A character, show, actor, post or page is missing, named wrong, or a deleted one still shows up | A sync failed while the server was down (failures are logged and dropped, never retried) | One post: `wp lwtv meili sync <id>` (fixes it in every index it affects). Lots, or unsure: `wp lwtv meili reindex --type=all`. It re-sends every published post and removes entries that aren't published any more, without emptying the index. |
| Search button opens SearchWP although `LWTV_MEILI_MODAL` is set | Not logged in with `'editors'`, the value is misspelled, the module isn't configured, or the modal fell back on this page view | Check the console for `LWTV search: falling back`; check the constant's spelling. |
| Search Compare: Meilisearch column says "Request failed" | Browser can't reach the server, or the search key is wrong | Check the browser's network tab: the request goes straight to `search.lezwatchtv.com`. |

Saving posts never waits on Meilisearch: syncs are queued in Action Scheduler (`lwtv_meili_characters_task`, `lwtv_meili_shows_task`, `lwtv_meili_actors_task`, `lwtv_meili_content_task`, group `lwtv`). If the search server is down, editors won't notice. Search just goes stale until it's back and you reindex.

The index holds nothing that isn't in WordPress, so there are no backups to restore. Two ways to rebuild:

- `wp lwtv meili reindex --type=all`: the everyday repair. Search keeps working while it runs. About 17 seconds for 7,357 characters, and 4 seconds for 930 posts and pages, on lwtv.local (2026-11-25).
- `wp lwtv meili reindex --fresh`: deletes and recreates the index first, so search is empty until it finishes. Use it after a Meilisearch upgrade, or if the index itself looks broken.

## Upgrading Meilisearch

1. Change the image tag in `docker-compose.yml` (e.g. `v1.57.0` → the new version). Read the release notes for breaking changes first.
2. `cd docker/meilisearch-lwtv && sudo docker compose pull && sudo docker compose up -d`. `MEILI_UPGRADE_DB=true` migrates the data in place.

   This recreates the Meilisearch container, which publishes `127.0.0.1:7701` again, and that can hit the wiped `DOCKER` chain (see "Search guard"). If `up -d` fails with `No chain/target/match by that name`, search is down until it's fixed. Run `sudo systemctl restart docker`, which rebuilds Docker's chains as it starts, then run `sudo docker compose up -d` again straight away, before the firewall tooling has a chance to wipe them. So do upgrades at a quiet time. If this keeps happening, move Meilisearch to host networking as well: `network_mode: host`, `MEILI_HTTP_ADDR=127.0.0.1:7701`, and no `ports:`. Nothing else changes, because the guard and the `curl` commands already use `127.0.0.1:7701`.
3. `curl -s http://127.0.0.1:7701/version -H "Authorization: Bearer $MEILI_MASTER_KEY"` to confirm.
4. On each environment: `wp lwtv meili status --type=all`. If anything looks off, `wp lwtv meili reindex --type=all --fresh`: the indexes are fully derived from WordPress, so rebuilding is always safe.

Each show's score is part of its search document, so `wp lwtv calc --all` queues one small `lwtv_meili_shows_task` per show (about 2,300). That's expected; they drain on their own. Actor calculations do the same for actors (`lwtv_meili_actors_task`, one per actor recalculated), since the queer flag and character count rank same-name actors.

How it works under the hood (documents, ranking, sync hooks): [docs/architecture/meilisearch.md](../architecture/meilisearch.md).
