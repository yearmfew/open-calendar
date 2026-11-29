# Contributing

Thanks for helping. Issues and pull requests are welcome at https://github.com/yearmfew/open-calendar.

- **Bugs:** open an issue with WordPress and PHP version, steps to reproduce and what you expected.
- **Pull requests:** keep them small and focused. Follow the [WordPress PHP coding standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/), escape all output, sanitise all input, prefix everything with `opencal_` / `Open_Calendar_`.
- **No new dependencies** and no front-end JavaScript unless there is a strong reason.
- **Strings:** English source, text domain `open-calendar`. If you change strings, regenerate `languages/open-calendar.pot` (`wp i18n make-pot . languages/open-calendar.pot --exclude=tests`).
- **Tests:** run `wp eval-file tests/smoke-test.php` and `wp eval-file tests/import-page-test.php` on a test site; both must end with `ALL PASS`. CI runs `php -l` on PHP 8.0–8.4.
- **Translations:** add `languages/open-calendar-<locale>.po` and compile the `.mo` with `wp i18n make-mo languages/`.

By contributing you agree that your contribution is licensed under the MIT licence.
