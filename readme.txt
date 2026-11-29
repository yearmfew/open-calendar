=== Open Calendar ===
Contributors: yearmfew
Tags: calendar, events, ical, event calendar, schema
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Events as normal posts: month calendar, upcoming list, iCal feed, add-to-calendar buttons and Schema.org Event data. No JavaScript, no build step.

== Description ==

Open Calendar turns ordinary WordPress posts into events. There is no separate post type: you write a post as usual, tick "This post is an event" in the **Event** box and enter a date. The post's category is the event's group.

**Features**

* **Event box in the editor** (block editor sidebar and classic editor): date, start time, end, all day, location, registration link. Input is validated; invalid values are not saved and a notice explains why.
* **Month calendar** `[open_calendar]`: month grid with previous/next navigation, an "Upcoming events" list and subscribe links. On small screens the grid becomes a list of the month.
* **Event list** `[open_calendar_events]`: upcoming events with date badge, time, location and group.
* **iCal feed** at `/calendar.ics` (address configurable): all upcoming events, one category (`?category=slug`) or one event (`?event=ID`). RFC 5545 with VTIMEZONE, escaping and line folding. Subscribe with Apple Calendar, Outlook or Google Calendar.
* **Add to calendar** under every event post: `.ics` download and Google Calendar button, plus a "Register now" button when a registration link is set.
* **Schema.org Event** JSON-LD for search engines.
* **Import from The Events Calendar**: Tools > Calendar Import (with preview) or `wp open-calendar migrate-tribe`. Originals stay untouched; running it again creates no duplicates.
* Uses your theme's fonts and colours. No JavaScript on the front end, no external requests, no tracking.
* Translation ready. German translation included.

**Shortcodes**

* `[open_calendar category="slug" limit="5"]`: month calendar plus the next `limit` events.
* `[open_calendar_events limit="5" category="slug" title="Upcoming"]`: list of upcoming events.

`category` accepts several slugs separated by commas; child categories are included.

**Developers**

Filters: `opencal_timezone`, `opencal_hidden_categories`, `opencal_json_ld`. Event data is stored as post meta (`_opencal_is_event`, `_opencal_start_date`, `_opencal_start_time`, `_opencal_end_date`, `_opencal_end_time`, `_opencal_all_day`, `_opencal_location`, `_opencal_signup_url`) and exposed in the REST API to users who can edit the post.

Source code and issues: https://github.com/yearmfew/open-calendar

== Installation ==

1. Upload the `open-calendar` folder to `/wp-content/plugins/` or install the zip via Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Check Settings > General > Timezone: choose a city (for example "Berlin") so that daylight saving time is handled correctly.
4. Create a page and add the shortcode `[open_calendar]`.
5. Write a post, tick "This post is an event" in the Event box, enter a date and publish.

Optional: Settings > Calendar for the feed address, calendar name, organizer name and categories that should not be shown as group.

== Frequently Asked Questions ==

= Why are events normal posts? =

Because posts already have everything an event needs: title, text, featured image, categories, authors, revisions, search and archives. Your theme displays them without extra templates, and past events simply remain as posts.

= How do visitors subscribe? =

The calendar shortcode shows "Apple / Outlook" (webcal link) and "Google Calendar" buttons and the feed address. In Google Calendar the address can also be added via "Other calendars > From URL".

= Can I change the feed address? =

Yes, under Settings > Calendar. The default is `/calendar.ics`. Permalinks must not be "Plain"; with plain permalinks the feed is available at `/?opencal_ics=1`.

= Does it support recurring events? =

Not yet. Create one post per date.

= I used The Events Calendar before. =

Open Tools > Calendar Import. The page shows a preview of what will be created. "Import" creates draft posts in the category set under Settings > Calendar (default "events"); review them and publish. With WP-CLI: `wp open-calendar migrate-tribe --dry-run`, then `wp open-calendar migrate-tribe`.

= I used this plugin under its former name "Yearmfew Calendar". =

On activation, Open Calendar copies the old data (`_ymc_*` meta, settings) to the new keys once. Old shortcodes `[ymc_kalender]` and `[ymc_termine]` and the old feed address keep working. Deactivate and delete the old plugin before activating Open Calendar.

== Screenshots ==

1. Month calendar with upcoming events and subscribe links.
2. Event box in the block editor sidebar.
3. Event details and add-to-calendar buttons under a post.
4. Tools > Calendar Import preview.

== Changelog ==

= 1.1.0 =
* Renamed to Open Calendar and published under the MIT licence.
* English source strings, German translation included.
* New shortcodes `[open_calendar]` and `[open_calendar_events]` with English attributes (`limit`, `category`, `title`). `[ymc_kalender]`, `[ymc_termine]` and the German attributes stay as deprecated aliases.
* Feed parameter `?category=` (`?gruppe=` still works). Default feed address `/calendar.ics`; existing installs keep their address.
* Dates and times use the WordPress locale; the week starts on the day set under Settings > General.
* Sites without a city timezone get UTC times in the feed instead of an invalid TZID.
* WP-CLI: `wp open-calendar migrate-tribe` and `wp open-calendar upgrade-legacy`.
* One-time, idempotent upgrade that copies `_ymc_*` meta and settings to the new keys.

= 1.0.1 =
* Tools > Calendar Import for sites without WP-CLI. Timezone hint after activation.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.0 =
New name and keys. Existing data is copied automatically on activation; old shortcodes keep working.
