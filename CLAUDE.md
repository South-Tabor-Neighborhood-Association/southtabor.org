# southtabor.org — Project Context

## Overview
WordPress site for the South Tabor Neighborhood Association (STNA), hosted on DreamHost
Shared Unlimited. The repo is **public** on GitHub
(`South-Tabor-Neighborhood-Association/southtabor.org`), so nothing secret goes in it.

The site is being redesigned as a block theme (**South Tabor**). Production still runs the
legacy **Exciter** theme on DreamHost. The redesign is on DreamHost staging and on a
complete copy at Hostinger, where the site is moving. Next steps are tracked in
[TODO.md](TODO.md).

## Working Agreements
- Don't commit or push without asking.
- Show the error (for example `docker compose logs wordpress`) before changing anything
  to fix a fatal.
- Report what looks broken before fixing it, and leave content decisions to the user.
- Ask before running anything against production.
- Work locally first. Upload to Hostinger or staging only when the user says so.

## Repository Layout
```
southtabor.org/              ← workspace root
├── docker-compose.yml       ← local dev stack
├── CLAUDE.md                ← this file
├── TODO.md                  ← next steps
├── scripts/prod-to-redesign.sql ← applies the redesign's DB changes to a fresh production dump
├── southtabor.org/          ← WordPress document root (mounted into Docker)
│   ├── wp-config.php        ← local dev DB credentials + local URL overrides
│   ├── db_backup.sql        ← production DB dump, imported on first `up` (gitignored)
│   ├── wp-content/
│   │   ├── themes/southtabor/  ← redesign block theme (primary place for front-end work)
│   │   ├── themes/Exciter/     ← legacy theme, still active on production
│   │   ├── plugins/            ← plugins (see below)
│   │   ├── mu-plugins/         ← 0-worker.php, a leftover ManageWP loader
│   │   └── uploads/            ← media library (gitignored)
│   └── wp-includes/         ← WordPress core (do not edit)
└── logs/                    ← DreamHost server logs (gitignored, reference only)
```

## Local Development

### Stack
| Service   | Image                                     | Port |
|-----------|-------------------------------------------|------|
| WordPress | `wordpress:php8.3-apache` (matches DreamHost) | 8080 |
| Database  | `mysql:8.4` (matches DreamHost) | 3306 |

- The DB container has the network alias `mysql.southtabor.dreamhosters.com`, so the
  `DB_HOST` in `wp-config.php` works unchanged.
- Table prefix is `wp_fwtwtf_`.
- WordPress is 7.1.3.

### Start / Stop
```bash
docker compose up -d                          # start (first run imports db_backup.sql)
docker compose down                           # stop, keeping the DB volume
docker compose down -v && docker compose up -d   # reset the DB and re-import
```
The import only runs when the `db_data` volume is empty. After a reset, the
production dump comes back with Exciter active, which fatals on PHP 8. Switch the theme in
the DB:
```sql
UPDATE wp_fwtwtf_options SET option_value = 'southtabor' WHERE option_name IN ('template', 'stylesheet');
```
The Site Editor needs an administrator; production accounts may only be Editors.

### Local URL
[http://localhost:8080](http://localhost:8080). `wp-config.php` sets `WP_HOME` and
`WP_SITEURL` to it; those values are for local dev only and never go to a server.

### Security (detect-secrets)
A pre-commit hook runs Yelp's `detect-secrets` against `.secrets.baseline`. On a new machine:
```bash
pip install pre-commit detect-secrets
pre-commit install
```
The hook may rewrite `.secrets.baseline` (line numbers); stage it and commit again.
WordPress core and plugin updates trigger many false positives. Check the changed files
against the wordpress.org checksums, then commit with `git commit --no-verify`.

## South Tabor Theme
`wp-content/themes/southtabor/`, a block theme built from the South Tabor design system.
It does not depend on Exciter.
- `theme.json` — all design tokens (colors, fonts, sizes, spacing, radii)
- `style.css` — component styles (`st-*` classes and `is-style-*` block styles). Bump
  `Version` when changing CSS, since it's the cache-busting query string.
- `templates/`, `parts/`, `patterns/`, `inc/post-card.html` — layouts; volunteers can edit
  them in the Site Editor
- `functions.php`:
  - block styles (button secondary/event, group meeting-card/panel/notice, street label, link list)
  - hides a post's featured image on its own page when the same image is already in the content
  - `[stna_copyright]`
  - excerpts for posts without their own: the whole first paragraph if it is 20–80 words,
    its first 80 words if longer, or the first 50 words of the post if it is under 20
    (the post card's Post Excerpt block is set to 80 so it doesn't cut shorter). Bold,
    italic and other inline styling are kept: `render_block_core/post-excerpt` swaps the
    block's plain text for the HTML version, keeping the block's inline "Read more" link
    (given an `aria-label` with the post title)
  - site icon from `assets/icons/` (filters `get_site_icon_url`; turn off with `southtabor_use_theme_icon`)
  - page-weight trims: resized uploads saved as WebP at quality 80, no emoji script, Contact
    Form 7 assets only on pages with a form, heading and body fonts preloaded
- `inc/meetings.php` — board meetings:
  - the **Board Meetings** page in wp-admin (Editors and Administrators; capability filterable
    with `southtabor_meetings_capability`). It lists the next 7 regular meetings, each of
    which can be kept, changed (date, time, place, online link, note, and a label that
    replaces "Next board meeting") or cancelled; special events on dates with no regular
    meeting (e.g. a December happy hour); and the regular schedule and venue (default: third
    Thursday, 7–8:30pm, no December, St. Mark's Church). Changes stop applying once their
    date has passed and are pruned on the next save.
    Each meeting and event has a "Holiday lights" checkbox that strings CSS lights
    (`.st-lights`) across the top of the card while it is the next meeting.
    Stored in the `southtabor_meetings` option (`changes` keyed by regular date, `events` as
    a list); `southtabor_meeting_settings()` merges it over the defaults and is filterable
    with `southtabor_meeting_settings`. The option lives only in the database, so a fresh
    production dump replaces it.
  - the `southtabor/next-meeting` block (in `blocks/`, no build step; the editor shows a
    server-side render) and `[stna_next_meeting]` shortcode render the whole card body: date,
    time, change note, venue and schedule line. `patterns/meeting-card.php` adds the buttons.
  - the "Add to calendar" button: any Button block with class `stna-add-to-calendar`
- `inc/sidebar.php` — the **Sidebar** page in wp-admin (Editors and Administrators; capability
  filterable with `southtabor_sidebar_capability`): sections with a heading and a list of links,
  each to a page or to any address, with optional link text; sections and links can be added,
  moved and removed. Links to pages that aren't published are kept but hidden on the site.
  Stored in the `southtabor_sidebar` option (filterable with `southtabor_sidebar_settings`).
  Until that is saved, `southtabor_sidebar_defaults()` gives the old fixed sidebar, so a fresh
  production dump gets it again. The `southtabor/sidebar-links` block (in `blocks/`, used in
  `patterns/sidebar.php`) renders the sections.
- Fonts (Zilla Slab, Public Sans, OFL) are self-hosted in `assets/fonts/`.

## Plugins (in the repo)
| Plugin | Purpose |
|---|---|
| `akismet` | Comment spam filtering |
| `all-in-one-wp-migration` | Full-site backup/migration |
| `contact-form-7` | Contact forms |
| `contact-form-7-to-database-extension` | Saves form submissions to the DB (contains personal data) |
| `really-simple-captcha` | CAPTCHA for the forms |
| `email-address-encoder` | Hides email addresses from scrapers |
| `redirection` | 301 redirects (30 of them on production) |
| `pdf-viewer-block` | PDF embeds in posts |
| `duplicate-post` | Clone posts and pages |
| `dreamhost-panel-login.php` | DreamHost panel one-click login (DreamHost-specific) |

There is no analytics plugin for now; a replacement is in TODO.md. Production still has
plugins that were removed from the repo; see TODO.md too.

## Servers (DreamHost)
- SSH: `dh_southtabor@pdx1-shared-a3-03.dreamhost.com`, key-based.
- Production: `~/southtabor.org`. Staging: `~/staging.southtabor.org`.
- WP-CLI is installed. The CLI `php` is 8.2, so run it as
  `WP_CLI_PHP=/usr/local/php83/bin/php wp …` to match the web server.
- PHP 7.4 through 8.5 are available; the version is set per site in the panel.

### Staging (https://staging.southtabor.org)
Public, but sends no email and asks search engines not to index it. It is DreamHost's
one-click WordPress install with this repo's theme, plugins and uploads on top, plus a
copy of the local DB. Differences from local:
- Its `wp-config.php` is DreamHost's (own database, `wp_fwtwtf_` prefix, `WP_DEBUG_LOG` to
  `~/staging-debug.log`, `DISALLOW_FILE_EDIT`). It is not in the repo.
- A `mu-plugins/staging-no-email.php` plugin (`pre_wp_mail` → true) fakes success for all
  mail. It must never reach production.
- `blog_public` is 0.
- Originals of its config files are in `~/staging-backup/`.

## Hostinger (https://simple-hotpink-marten-57.hostingersite.com)
The new host: a temporary domain until southtabor.org is pointed at it. It has the theme,
the repo's plugins, production data from Nov 27, 2026 with the redesign applied, and the
media. Unlike staging, it **sends real email**.
- SSH: `ssh hostinger-stna` (alias in `~/.ssh/config` for `u193223161@217.21.76.88`,
  port 65002, key-based).
- Document root: `~/domains/simple-hotpink-marten-57.hostingersite.com/public_html`.
- PHP 8.5 (web and CLI). Database: MariaDB 11.8. WP-CLI 2.12 works as plain `wp`.
- Hostinger disables `proc_open`, so `wp db import`, `wp db export` and `wp db query` fail.
  Use `mysql`/`mysqldump` instead, with a temporary `~/.my.cnf` (mode 600, built from
  `wp config get DB_USER` etc.). Delete it afterwards.
- Its `wp-config.php` is Hostinger's (not in the repo), with `table_prefix` changed to
  `wp_fwtwtf_`.
- Its `.htaccess` is Hostinger's (not in the repo). Hostinger's `ExpiresDefault "access plus
  1 weeks"` made browsers keep pages for 7 days, so a "South Tabor caching" block after the
  WordPress block sets `text/html` and `application/json` to 0 seconds. The original is in
  `~/htaccess.bak-20261127`. Hostinger's CDN also caches pages: after a deploy, clear it with
  the MCP's `hosting_cache_clear` (or hPanel), and use `?nc=…` to check fresh output.
- Hostinger's own plugins (`hostinger`, `hostinger-ai-assistant`, `hostinger-easy-onboarding`,
  `hostinger-reach`) are installed but inactive. Its must-use plugins
  (`hostinger-preview-domain`, `hostinger-auto-updates`) are active.
- The Hostinger MCP can manage websites, PHP, DNS, SSL, caching and WordPress installs, and
  upload files, but it can't run SQL or WP-CLI.

### Importing a production dump into Hostinger
1. On DreamHost: `wp db export ~/<name>.sql --single-transaction`, gzip it, download it,
   delete it from the server. Check it with a local scratch DB first.
2. Upload it to Hostinger's home directory (not `public_html`) and load it with `mysql`.
3. Run `scripts/prod-to-redesign.sql`.
4. `wp search-replace` from `//southtabor.org` and `//www.southtabor.org` to the target
   domain, then `http://` → `https://` for it (`--all-tables-with-prefix --skip-columns=guid`).
5. `wp cache flush`, then delete the dump and `~/.my.cnf` from the server.

## Deploying files and data
- Exclude `*.swp`, `.DS_Store`, `wp-config.php` and any `.sql` files.
- SQL dumps are gitignored (`*.sql`, `*.sql.gz`, except `scripts/*.sql`); they contain
  personal data.
- When loading a dump into a database with another name, strip `CREATE DATABASE`/`USE`
  lines first. phpMyAdmin dumps contain them and would write into the original database.
- Don't sync the uploads folders `astra-sites/`, `ast-block-templates-json/`, `uag-plugin/`,
  `wpcf7_captcha/` or the Independent Analytics files (`iawp-*`).
- Upload DB dumps to the home directory, never a web root, and delete them after importing.
- Run rsync from bash, or brace remote paths as `${H}:path`. In zsh, `$H:s…` is parsed as a
  substitution modifier, and rsync then copies into a local folder.
- After importing, use `wp search-replace '//southtabor.org' '//staging.southtabor.org'
  --all-tables-with-prefix --skip-columns=guid`. The stored site URL is `http://southtabor.org`.

## Known Issues
- Exciter fatals under PHP 8 locally, so use the South Tabor theme locally.
- `.env.swp` was once deployed and blocked by Apache (`AH01630`). Always exclude `*.swp`.
- `wp_fwtwtf_logo_thumbnail_backup` holds the 62 logo featured images that were removed
  (local DB and staging). It has MySQL 8's `utf8mb4_0900_ai_ci` collation, which MariaDB
  rejects. Hostinger doesn't need it, because `scripts/prod-to-redesign.sql` removes the
  logo images (attachments 35 and 1635) from each fresh production dump.
- The local DB and Hostinger still have Independent Analytics' 27 tables (history from
  January to June 2026). The plugin is gone; drop the `wp_fwtwtf_independent_analytics_*`
  tables once nobody needs the data.
- Theme and plugins were tested on PHP 8.5: no errors, but some deprecation notices
  (Email Address Encoder, CFDB and its bundled Spout library).
