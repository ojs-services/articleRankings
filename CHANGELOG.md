# Changelog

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
