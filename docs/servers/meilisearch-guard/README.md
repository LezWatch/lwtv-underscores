# Meilisearch guard

A small proxy that sits between nginx and Meilisearch on the search server (search.lezwatchtv.com), so the public search key can only make the searches the site itself makes.

## Why

Every page carries the public search key, and Meilisearch can't restrict which search parameters a key may use. Actors' `other_names` (dead names among them) are searchable but never displayed. Without this guard, a hand-made request could:

- list every actor who has an other name, with `attributesToSearchOn: ["other_names"]` and one-letter queries;
- rebuild one letter by letter, with `filter: "id = 123"`, prefix queries and `showRankingScoreDetails`;
- do either through a tenant token, which anyone can sign with the public key.

Searching a full other name and getting the actor back is intended ("Ellen Page" finds Elliot Page). Listing or rebuilding them is not. See `docs/architecture/meilisearch.md`, "Private fields".

## What it does

Every request to the search server goes through the guard, which sorts it by its `Authorization` header (`rules.js`):

| Request | What happens |
| --- | --- |
| No `Authorization` header (`/health`, CORS preflights) | Passed through. Meilisearch refuses anything else itself. |
| `Bearer` + one of `TRUSTED_KEYS` (the indexing keys), exactly | Passed through untouched and streamed, any size. |
| Anything else: the public search key, a tenant token, a malformed or doubled header | Only `POST /multi-search` or `POST /indexes/{uid}/search` (exact paths, no query string), up to 64 KB, with only the allowed parameters. Otherwise 403 (wrong call), 413 (too big) or 400 (parameter not allowed), before Meilisearch sees it. |

Allowed search parameters: `indexUid`, `q`, `limit`, `offset`, `matchingStrategy`, `showRankingScore`, `attributesToRetrieve`, `attributesToHighlight`. Between them, these cover the modal, Search Compare, the results page, FacetWP and the Rules test. **If the theme starts sending another parameter, add it to `ALLOWED` in `rules.js` first**, or those searches get a 400 (the modal then falls back to WordPress search).

An unknown key is checked, never trusted. If a new indexing key isn't added to `TRUSTED_KEYS`, its indexing requests are refused (it fails closed), and Search → Settings shows the error.

The guard logs nothing about requests except an upstream failure (method and path only): bodies hold search terms, and headers hold keys.

## Why not njs or Lua in nginx

The search server's nginx is 1.28.1 from DreamHost's Sury mirror (`apt.dreamcompute.com/nginx`). The only njs package available, `libnginx-mod-http-js` 0.8.2, is built for Ubuntu's nginx 1.24 and won't load into 1.28.1. A container doesn't depend on how nginx was built.

## Install

On the search server, next to the existing Meilisearch compose file (`docs/integrations/meilisearch.md`).

1. Copy this folder's `rules.js`, `server.js` and `package.json` to `/home/[USERNAME]/docker/meilisearch-lwtv/guard/`. The tests can stay behind.

2. Create `/home/[USERNAME]/docker/meilisearch-lwtv/guard.env`, readable by you only (`chmod 600`), listing **every indexing key that talks to this server**: production, staging and the local development site's (lwtv.local uses this server too). Comma-separated, no spaces needed. Never the search keys.

   ```text
   TRUSTED_KEYS=<production indexing key>,<staging indexing key>,<local indexing key>
   ```

3. Add the service to `docker-compose.yml`, under `services:` next to `meilisearch`:

   ```yaml
     meili-guard:
       image: node:24-alpine
       container_name: meilisearch-lwtv-guard
       user: "node"
       working_dir: /app
       command: ["node", "server.js"]
       network_mode: host
       volumes:
         - /home/[USERNAME]/docker/meilisearch-lwtv/guard:/app:ro
       env_file:
         - ./guard.env
       environment:
         - UPSTREAM=http://127.0.0.1:7701
         - HOST=127.0.0.1
         - PORT=7702
       read_only: true
       cap_drop:
         - ALL
       security_opt:
         - no-new-privileges:true
       depends_on:
         - meilisearch
       logging:
         driver: "json-file"
         options:
           max-size: "10m"
           max-file: "3"
       restart: always
   ```

   The guard uses the server's own network (`network_mode: host`) and has no `ports:` block, so Docker never has to change the firewall for it (see "If it won't start" below). `HOST=127.0.0.1` is load-bearing: with host networking the guard listens on the server itself, and without it port 7702 would be open on every interface, letting anyone skip nginx. It reaches Meilisearch through Meilisearch's existing loopback mapping (`127.0.0.1:7701:7700`); keep that mapping, it's also how you `curl` Meilisearch directly from the server (the commands in the integration doc).

4. Start it and check it:

   ```bash
   cd ~/docker/meilisearch-lwtv && docker compose up -d meili-guard
   ```

   ```bash
   docker logs meilisearch-lwtv-guard
   ```

   The log should say `listening on 127.0.0.1:7702, forwarding to http://127.0.0.1:7701, 3 trusted key(s)` (or however many keys you listed).

   ```bash
   curl -s http://127.0.0.1:7702/health
   ```

   That should answer `{"status":"available"}`. And from outside the server (your own machine), this should fail to connect:

   ```bash
   curl -s -m 5 http://search.lezwatchtv.com:7702/health
   ```

5. Point nginx at the guard. Find the search server block:

   ```bash
   sudo grep -rln '127.0.0.1:7701' /etc/nginx/
   ```

   In that file, change `proxy_pass http://127.0.0.1:7701` to `proxy_pass http://127.0.0.1:7702` (every occurrence in the search server block). Nothing else changes: TLS, headers and body size limits stay as they are. Then:

   ```bash
   sudo nginx -t && sudo systemctl reload nginx
   ```

## Check it

With the production search key (from `#lwtv-meili-config` in any page's source) in `$SEARCH_KEY`:

1. A normal search answers 200:

   ```bash
   curl -s -o /dev/null -w '%{http_code}\n' https://search.lezwatchtv.com/multi-search -H "Authorization: Bearer $SEARCH_KEY" -H 'Content-Type: application/json' -d '{"queries":[{"indexUid":"production_actors","q":"jorja","limit":1}]}'
   ```

2. A probing search answers 400:

   ```bash
   curl -s -o /dev/null -w '%{http_code}\n' https://search.lezwatchtv.com/multi-search -H "Authorization: Bearer $SEARCH_KEY" -H 'Content-Type: application/json' -d '{"queries":[{"indexUid":"production_actors","q":"a","attributesToSearchOn":["other_names"]}]}'
   ```

3. Anything but a search with the search key answers 403:

   ```bash
   curl -s -o /dev/null -w '%{http_code}\n' https://search.lezwatchtv.com/indexes/production_actors/documents -H "Authorization: Bearer $SEARCH_KEY"
   ```

4. On the site: the header search modal returns results, and the results page (`/?s=…`) works.
5. In wp-admin: Search → Settings → Status shows the server as reachable. Search → MS Logs lists tasks. Saving an actor still updates search (its task appears in MS Logs).
6. Repeat 4 and 5 on staging and lwtv.local, since all three use this server.

## If it won't start

`docker compose up` failing with `iptables failed: … -I DOCKER … No chain/target/match by that name` means Docker's firewall chain has been wiped, typically by the host's own firewall tooling reloading its rules after Docker started. On ds15712 the `DOCKER` chain is missing from both `iptables` and `iptables-legacy`. Containers that already have published ports keep working; new port mappings fail, and restarting Docker may not bring Meilisearch's own mapping back. That's why the guard uses host networking and publishes nothing. Don't switch it back to a `ports:` mapping on this server.

## Roll back

Change the nginx `proxy_pass` back to `127.0.0.1:7701` and reload nginx. Then, if you like:

```bash
cd ~/docker/meilisearch-lwtv && docker compose stop meili-guard
```

## Tests

```bash
cd docs/servers/meilisearch-guard && node --test
```

`rules.test.js` covers the rules. `server.test.js` runs `server.js` against a fake Meilisearch, checking that the public key can't probe or do anything but search, that tenant tokens are treated like it, that indexing-key requests (large bodies included) pass untouched, and that health checks and preflights pass. Needs Node 20 or later; no install step.
