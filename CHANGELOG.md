# Changelog

## 1.1.0 – 2026-11-29

- Renamed from Yearmfew Calendar to **Open Calendar**, published under the MIT licence.
- Slug, text domain and folder `open-calendar`; PHP prefix `opencal_` / `Open_Calendar_*`; meta keys `_opencal_*`.
- One-time, idempotent upgrade: copies `_ymc_*` meta, `ymc_settings` and the timezone hint flag to the new keys (old keys are kept). Upgraded sites keep their former defaults (feed `/termine.ics`, category, iCal UIDs). `wp open-calendar upgrade-legacy` runs it again.
- Shortcodes `[open_calendar]` and `[open_calendar_events]` with `limit`, `category`, `title`. `[ymc_kalender]`, `[ymc_termine]` and `anzahl`, `gruppe`, `titel` stay as deprecated aliases.
- iCal: `?category=` (alias `?gruppe=`), default address `/calendar.ics`, UTC times when WordPress only has a UTC offset.
- English source strings; German translation (`languages/open-calendar-de_DE.po/.mo`) and `.pot`.
- Dates via the WordPress locale with translatable formats; grid starts on the configured first weekday.
- Default import category `events` instead of `termine` on new installs.
- WP-CLI `wp open-calendar migrate-tribe`.
- readme.txt, README, CONTRIBUTING, CI (`php -l` on PHP 8.0–8.4). Tests are self-contained (fixtures in a rolled-back transaction).

## 1.0.1 – 2026-11-29

- Tools > Calendar Import: the same import as the WP-CLI command for sites without WP-CLI. Preview table, Import button, `manage_options` only, nonce, creates drafts only, safe to repeat.
- Import logic shared by CLI and admin page.
- Activation never changes the timezone; if WordPress has no city timezone a dismissible hint is shown.

## 1.0.0 – 2026-11-29

- Event box in the post editor, event meta via `register_post_meta`, month calendar and list shortcodes, iCal feed with VTIMEZONE, add-to-calendar box, Schema.org Event JSON-LD, WP-CLI import from The Events Calendar, settings page.
