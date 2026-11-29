# Open Calendar

[![CI](https://github.com/yearmfew/open-calendar/actions/workflows/ci.yml/badge.svg)](https://github.com/yearmfew/open-calendar/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

A small WordPress events plugin. Events are **normal posts**: no custom post type, no JavaScript, no build step, no external requests.

- Event box in the editor (block editor sidebar and classic editor)
- Month calendar and upcoming list via shortcode
- iCal feed to subscribe to (Apple, Outlook, Google)
- Add-to-calendar buttons and Schema.org Event JSON-LD
- Import from The Events Calendar (admin page or WP-CLI)
- Translation ready, German included

Requires WordPress 6.4+ and PHP 8.0+. Licence: [MIT](LICENSE).

## How it works

1. Write a post. Its **category** is the event's group.
2. In the **Event** box tick *This post is an event* and enter a **date**. Optional: start time, end, all day, location, registration link.
3. Publish. The event appears in the calendar, the list and the feed. Under the post a box shows date, location and the buttons *Add to calendar (.ics)* and *Google Calendar*.

Invalid input (impossible date, end before start, invalid link) is not saved; a notice above the box explains why. Past events stay as normal posts.

## Shortcodes

| Shortcode | What it shows |
|---|---|
| `[open_calendar category="slug" limit="5"]` | Month grid (navigation via `?opencal_month=YYYY-MM`), then *Upcoming events* and subscribe links. On screens ≤ 700 px the grid becomes a list of the month. |
| `[open_calendar_events limit="5" category="slug" title="..."]` | Upcoming events: date badge, linked title, time, location, group. |

`category` accepts several slugs (`a,b`); child categories are included.

The stylesheet (`assets/calendar.css`) inherits the theme's fonts and colours. To customise, override the `--opencal-*` CSS variables on `.opencal`.

## iCal feed

- All upcoming events: `https://example.com/calendar.ics`
- One category: `https://example.com/calendar.ics?category=<slug>`
- One event: `https://example.com/calendar.ics?event=<post ID>`

RFC 5545: VTIMEZONE, stable UIDs, escaping, line folding at 75 octets, CRLF. The address is configurable under **Settings > Calendar**. With plain permalinks the feed is at `/?opencal_ics=1`.

## Settings (Settings > Calendar)

Timezone (default: the WordPress timezone; the plugin never changes it and shows a hint if no city is set), category for imported events (`events`), categories not shown as group, feed address (`calendar` → `/calendar.ics`), calendar name and organizer (default: site title).

Filters: `opencal_timezone`, `opencal_hidden_categories`, `opencal_json_ld`.

## Data

Post meta, registered with `register_post_meta` and visible in the REST API to users who can edit the post:
`_opencal_is_event`, `_opencal_start_date` (Y-m-d), `_opencal_start_time` (H:i), `_opencal_end_date`, `_opencal_end_time`, `_opencal_all_day`, `_opencal_location`, `_opencal_signup_url`. Derived sort keys: `_opencal_start_sort`, `_opencal_end_sort`.

## Import from The Events Calendar

Without WP-CLI: **Tools > Calendar Import** (administrators only). The page shows a preview first. **Import** creates draft posts. Running it again is safe: imported events show as *Already imported*.

With WP-CLI:

```sh
wp open-calendar migrate-tribe --dry-run
wp open-calendar migrate-tribe          # defaults: --category=<setting> --status=draft
```

Each `tribe_events` entry becomes a draft post with title, content (without The Events Calendar blocks), excerpt, featured image, start/end/all-day and the venue's name and address. Originals stay untouched; copies are marked with `_opencal_migrated_from`.

## Upgrading from Yearmfew Calendar

Open Calendar 1.1.0 is the renamed Yearmfew Calendar 1.0.x. Deactivate and delete the old plugin, then install and activate Open Calendar. On activation it copies `_ymc_*` meta and the `ymc_settings` option to the new keys once (copy only, idempotent; `wp open-calendar upgrade-legacy` runs it again). The old feed address, the iCal UIDs and the shortcodes `[ymc_kalender]` / `[ymc_termine]` (with `anzahl`, `gruppe`, `titel`) keep working.

## Development

- Lint: `find . -name '*.php' -not -path './.git/*' -exec php -l {} \;` (also runs in CI on PHP 8.0–8.4).
- Tests run inside a WordPress install with WP-CLI. They create their own fixtures in a database transaction and roll back:
  ```sh
  wp eval-file tests/smoke-test.php
  wp eval-file tests/import-page-test.php
  ```
- Translation template: `wp i18n make-pot . languages/open-calendar.pot --exclude=tests`; compile: `wp i18n make-mo languages/`.
- Plugin zip: `git archive --prefix=open-calendar/ -o open-calendar-1.1.0.zip v1.1.0` (tests and CI files are excluded via `.gitattributes`).

See [CONTRIBUTING.md](CONTRIBUTING.md).

## Kısaca (Türkçe)

WordPress için küçük bir etkinlik eklentisi: etkinlikler normal yazıdır. Yazıda "Event" kutusunu işaretle, tarih gir, yayınla. Takvim için sayfaya `[open_calendar]` ekle. Arayüz İngilizce kaynaklı, Almanca çeviri dahil. Lisans MIT.
