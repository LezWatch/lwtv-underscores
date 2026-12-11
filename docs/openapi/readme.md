# OpenAPI JSON

In order to create and power the API page, we use a combination of a WP-CLI command and NPX, which means you need to run this from a localhost.

Example:

Open Local and go into Site Shell

Then run the following:

```bash
cd ~/Development/lezwatch/lwtv-underscores
WP_PATH="$HOME/Websites/Local/lwtv-new/app/public" npm run docs:api
```

This will create new `openapi.json` and `index.html` files in the `/docs/openapi/` folder.
