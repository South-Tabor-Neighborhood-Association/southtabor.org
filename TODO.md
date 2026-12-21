# TODO

Next steps for the southtabor.org redesign. The redesign work is on the
`claude/sharp-mayer-oxgae9` branch, on https://staging.southtabor.org (DreamHost) and
on the Hostinger copy at https://simple-hotpink-marten-57.hostingersite.com.

## Review on staging
- [ ] Walk through staging: homepage, news, minutes, a few old posts, the 390px mobile menu.
- [ ] Log in to staging wp-admin and check the Site Editor.
- [ ] Submit the contact form on staging. It should say "sent" without delivering anything.
- [ ] Share staging with the board or volunteers for feedback.

## Content decisions (for the board or volunteers)
- [ ] Main Nav menu: fix the garbled labels.
- [ ] "Projects & Events" is out of the main nav; "The Crow" (the Newsletter page) took its
      place. The page still exists at `/projects-events/` but its event list is years old:
      update it, link it from somewhere else, or retire it.
- [ ] Tell whoever posts the Crow: upload each new issue's PDF to the Media Library with
      "Crow-Issue" and the number in its file name (e.g. `South-Tabor-Crow-Issue-12.pdf`).
      It then shows on the Newsletter page by itself; no page editing.
- [ ] Minutes posts show up in News; decide whether to keep them there or filter them out.
- [ ] About page lists a different meeting venue than the meeting card (St. Mark's Church).
- [ ] Decide where the `/#meetings` link should go.
- [ ] Decide who gets administrator access. The Site Editor needs it, and some accounts
      are Editors. Production has five administrators (list them with
      `wp user list --role=administrator`).
- [ ] Tell whoever updates meeting info about the new **Board Meetings** page in wp-admin
      (Editors can use it). It replaces the old "Meeting Info" widget (a `pt-widget` post from
      Widget Entries, which the new theme doesn't use); on Nov 17, 2026 someone used that widget
      to say a meeting had moved to Tuesday 11/17 on Zoom. Check the regular schedule and venue
      there after launch.
- [ ] Tell them about the new **Sidebar** page in wp-admin too. Like the meeting settings, it
      lives only in the database: sidebar changes made on Hostinger before launch are replaced
      by the defaults when the fresh production dump goes in, so redo them after the import.

## Analytics
- [ ] Pick a replacement for Independent Analytics, which has been removed from the repo
      (Koko Analytics was the front-runner; Umami Cloud or GoatCounter if analytics should
      live outside WordPress). Nothing is being recorded meanwhile; it was already
      inactive on production.
- [ ] On production, export the Independent Analytics history if wanted, then delete the plugin,
      `uploads/iawp-geo-db.mmdb` and `uploads/iawp-favicons/`.

## Launch on production (if staying on DreamHost)
- [ ] Merge `claude/sharp-mayer-oxgae9` into `main` (open a PR).
- [ ] Back up production (DB and files).
- [ ] Run the logo featured image removal SQL (backs up to `wp_fwtwtf_logo_thumbnail_backup`).
- [ ] Switch production PHP to 8.3 in the panel.
- [ ] Upload the South Tabor theme and activate it.
- [ ] Deactivate and delete the plugins removed from the repo: `advanced-accordion-block`,
      `any-mobile-theme-switcher`, `google-analytics-for-wordpress` (inactive),
      `independent-analytics` (inactive),
      `velvet-blues-update-urls`, `widget-entries`, `wp-edit`.
- [ ] ManageWP: `worker` is active on production, and the `0-worker.php` loader is in the repo.
      Confirm nobody uses ManageWP, then remove both.
- [ ] Delete the unused themes on production (`mobile-edition-mTheme`, old Twenty* themes).
      Remove Exciter once the new theme is settled.
- [ ] Confirm contact form email still arrives after launch.

## Hostinger
The Hostinger copy at https://simple-hotpink-marten-57.hostingersite.com is complete:
theme, plugins, production data from Nov 27, 2026 with the redesign applied, and media.
SSH: `ssh hostinger-stna` (alias in `~/.ssh/config`: `u193223161@217.21.76.88`, port 65002).

Done (Nov 27, 2026):
- [x] WordPress 7.1.5 installed on the temporary domain; PHP set to 8.5 (theme and all
      plugins tested on 8.5 locally: no errors, only deprecation notices).
- [x] Theme and the 9 repo plugins uploaded (`dreamhost-panel-login.php` left out).
- [x] Production DB exported from DreamHost (MySQL 8.4; its collations are MariaDB-safe),
      checked against live southtabor.org (685 posts, pages and media items match) and
      imported into Hostinger's MariaDB 11.8.
- [x] `table_prefix` set to `wp_fwtwtf_` in Hostinger's `wp-config.php`; the fresh
      install's 19 `wp_` tables dropped.
- [x] `scripts/prod-to-redesign.sql` run: logo featured images removed, South Tabor theme
      and repo plugins activated.
- [x] `wp search-replace` from `//southtabor.org` and `//www.southtabor.org` to the
      `https://` temporary domain (`--all-tables-with-prefix --skip-columns=guid`).
- [x] Uploads synced (1,993 files). Crow Issue 10 (Aug 2026) pulled from DreamHost first.
      Left out: Independent Analytics files and the old Astra/Spectra caches (moved to
      the Trash locally).
- [x] Verified: all 301 sitemap URLs load, every image checked loads, 5 administrators.

Before launch:
- [ ] Log in to wp-admin with a production account and check the Site Editor.
- [ ] Submit the contact form. Unlike staging, Hostinger really sends email.
- [ ] Plan the email move: MX is at DreamHost, and the forms send as communications@southtabor.org.
- [ ] Set up SMTP for the forms, since Hostinger's `mail()` is capped at 100 emails a day.
- [ ] Turn page caching back on once the redesign changes settle. The "South Tabor caching"
      block in Hostinger's `.htaccess` sets HTML to `max-age=0` so changes show up at once,
      but that also stops the CDN from caching pages (`x-hcdn-cache-status: DYNAMIC`), so
      every visit runs PHP (~0.2 s). Try `Cache-Control: public, max-age=0, s-maxage=300`
      (browsers check every time, the CDN keeps pages 5 minutes) and confirm the CDN reports
      a HIT. The meeting card is then at most 5 minutes behind.
- [ ] Exclude the homepage meeting card from LiteSpeed's page cache, or the date goes stale.
- [ ] Decide about Hostinger's own plugins (`hostinger`, `hostinger-ai-assistant`,
      `hostinger-easy-onboarding`, `hostinger-reach`): installed but inactive after the import.
- [ ] Remove `dreamhost-panel-login.php` from the repo once DreamHost is retired.
- [ ] Switch the local Docker database to MariaDB to match.

Launch day:
- [ ] Merge `claude/sharp-mayer-oxgae9` into `main` (open a PR).
- [ ] Take a fresh production dump and redo the import: load it (with `mysql`, since
      Hostinger disables `proc_open` and `wp db import` fails), run
      `scripts/prod-to-redesign.sql`, then `wp search-replace` to the final domain.
- [ ] Rsync any uploads added since Nov 27.
- [ ] Point southtabor.org at Hostinger (domain, DNS, SSL), then switch the site URL from
      the temporary domain.
- [ ] Confirm contact form email arrives.

## Cleanup
- [ ] When staging is no longer needed: remove the site and its database in the DreamHost
      panel, and delete `~/staging-backup/` and `~/staging-debug.log`.
- [ ] Delete the unused local MariaDB volume: `docker volume rm southtabororg_db_data_mariadb`.
- [ ] Drop the Independent Analytics tables once nobody needs the data: locally, and on
      Hostinger, where they came along with the production dump.
- [ ] Drop `wp_fwtwtf_logo_thumbnail_backup` from the local DB and staging. It isn't needed
      for Hostinger, because the logo removal runs on each fresh dump.
- [ ] Optional, after DreamHost is retired: change the table prefix from `wp_fwtwtf_` to `wp_`.
      This also means renaming the prefixed rows (the `wp_fwtwtf_user_roles` option and the
      `wp_fwtwtf_capabilities` / `wp_fwtwtf_user_level` usermeta keys), or every account
      loses its role.
