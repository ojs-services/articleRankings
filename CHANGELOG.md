# Changelog

## 2.0.0.5

For OJS 3.4 and 3.5.

- A count of one takes the singular in English and Spanish: "1 view", "1 download", "Up 1 place", "1 article with usage".
- PHP's built-in web server (local tests and demos) answers one request at a time. There the ranking page no longer stays empty while the first rankings are built: it shows the "being prepared" message, and the rankings follow when it reloads. Other web servers work as before.
- Turkish texts use the menu names of the OJS interface ("Yönlendirme Menüleri").
- While the first rankings are prepared, the ranking page says that it reloads itself; the management page asks for a reload.
- README: the menu path as OJS shows it, and when the Apply and Clear filters controls appear.

## 2.0.0.4 — First public release

For OJS 3.4 and 3.5.

- Ranking page at `/index.php/<journal>/rankings` with four lists: most read, most downloaded, total and rising articles.
- Periods (this month, last 30 days, this year, last year, all time, earlier years) and filters by section, publication year or issue, and language. The period and year / issue lists offer only choices with usage in each other, and a choice applies at once.
- Five layouts: ranking table, podium and list, card grid, bar chart, editorial top list; colourful or theme-matched, with the theme's or a chosen accent colour.
- Optional sidebar block and a navigation menu item; the page title can be set for each journal language.
- Management page in the left menu with a live preview.
- The statistics are read only while the cache is refreshed, never while a visitor waits. No cron job or scheduled task is needed.
- "Refresh the cache now" runs in the background; the management page shows the result, or the reason a refresh failed.
- English, Turkish and Spanish; in any other interface language the plugin's texts appear in English.
