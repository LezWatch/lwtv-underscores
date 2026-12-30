# OpenAPI JSON

In order to create and power the API page, we use a combination of a WP-CLI command and NPX, which means you need to run this from a localhost.

You need two things, or `wp` fails:

- **`WP_PATH`** set to the Local site's WordPress root. Without it the script uses `--path=.`, the theme folder, and you get `'lwtv' is not a registered wp command`.
- **Local's MySQL socket.** Homebrew `wp` looks for `/tmp/mysql.sock`, which Local doesn't use, and you get `Error establishing a database connection`.

### Option 1: Local's Site Shell

Open Local, right-click the site and choose **Open Site Shell**. It already points PHP at the right socket. Then run:

```bash
cd ~/Development/lezwatch/lwtv-underscores
WP_PATH="$HOME/Websites/Local/lwtv-new/app/public" npm run docs:api
```

### Option 2: Any terminal

Create a small PHP settings file once. `aCt09KKZS` is Local's ID for this site (see `~/Library/Application Support/Local/sites.json`); it changes if the site is recreated.

```bash
mkdir -p ~/.config/php-local && printf 'mysqli.default_socket="%s"\nerror_reporting=0\n' "$HOME/Library/Application Support/Local/run/aCt09KKZS/mysql/mysqld.sock" > ~/.config/php-local/local.ini
```

Then add that folder to the ones PHP scans for settings, keeping Homebrew's own:

```bash
cd ~/Development/lezwatch/lwtv-underscores
WP_PATH="$HOME/Websites/Local/lwtv-new/app/public" PHP_INI_SCAN_DIR="$(php --ini | awk -F': *' '/Scan for additional/{print $2}'):$HOME/.config/php-local" npm run docs:api
```

This will create new `openapi.json` and `index.html` files in the `/docs/openapi/` folder.
