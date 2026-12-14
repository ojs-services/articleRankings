# Article Rankings

[Türkçe](README_TR.md)

Open source generic plugin for **OJS 3.4 and 3.5** (one package for both). A separate package of the same plugin is available for OJS 3.3.

Article Rankings adds a page to your journal that lists its most read, most downloaded and fastest rising articles. Readers can change the period and filter the list by section, year or issue, and language.

## Screenshots

![The management page of Article Rankings with the live preview](docs/screenshots/management.png)

![The ranking page in the ranking table layout](docs/screenshots/ranking-table.png)

The other four layouts of the same page, chosen on the management page:

| Podium and list | Card grid |
|:---:|:---:|
| ![The ranking page in the podium and list layout](docs/screenshots/podium.png) | ![The ranking page in the card grid layout](docs/screenshots/cards.png) |
| **Bar chart** | **Editorial top list** |
| ![The ranking page in the bar chart layout](docs/screenshots/bars.png) | ![The ranking page in the editorial top list layout](docs/screenshots/editorial.png) |

## Features

- **Ranking page** at `/index.php/<journal>/rankings`, drawn inside your theme's header and footer.
- **Four rankings:** most read (abstract page views), most downloaded (galley file downloads), total (both), and rising (last 30 days compared with the 30 days before).
- **Periods:** this month, last 30 days, this year, last year, all time, and any earlier year with usage.
- **Filters:** section, publication year or issue, and article language. Filters with a single choice are hidden. The period and the year / issue lists offer only choices with usage in each other, and a choice applies at once. Without JavaScript the same form has an **Apply** button. While a section, year / issue or language is chosen, **Clear filters** returns to the full list.
- **Five layouts** you choose in the settings: ranking table (default), podium and list, card grid, bar chart, and editorial top list (with rank changes ▲ ▼ NEW).
- **Two colour modes:** colourful (default), and theme-matched (plain: transparent background, thin frames, the theme's own text colour; suits light and dark themes).
- **Accent colour** taken from your theme's link colour, or a colour you choose.
- **Navigation Menu Type "Article Rankings"**, ready in *Settings › Website › Setup › Navigation*. Optionally, the plugin adds a link to the end of the primary menu once.
- **Management page** in the left menu of the editorial interface, with a live preview that updates as you change a setting.
- **Optional sidebar block** with the first articles of one ranking and a "See all" link. It does not replace any other block.
- **English, Turkish and Spanish** interface. In any other interface language the plugin's texts appear in English, never as raw keys; OJS's own texts stay in that language.

## What the numbers mean

The counts are the abstract page views and galley file downloads that OJS records in its usage statistics. They are **not** numbers of unique readers. The page says so in a short note, together with the time of the last update.

Articles are listed only while they are published. Trend lines show the last 12 complete months; the current month is left out so that a line does not end with a false drop.

## Performance

- The page never adds up the statistics table while a visitor waits. Results are kept in a cache (in the OJS `cache` folder) and refreshed when they are older than the lifetime you choose (1, 6, 12 or 24 hours; default 24).
- When the cache has expired, visitors still see the cached rankings; the refresh runs after the response.
- "Refresh the cache now" on the management page also runs after its response: the editor does not wait, and the page shows the result when the refresh ends.
- Changing tabs and filters only re-sorts the cached data. Unknown or invented parameters fall back to the default list. Each valid filter combination is sorted once and kept as a small list; at most 400 such lists are kept (the least recently used go first), and the default list of each tab is never removed, so a crawler walking the filters cannot push out what most visitors read.
- If a refresh fails or the server stops it (PHP time or memory limit), the next automatic attempt waits 15 minutes, then 30, 60 and so on, at most a day. A refresh that comes close to the PHP time limit stops on its own. The management page shows the reason; "Refresh the cache now" tries again at once.
- Where PHP cannot finish a response early (mod_php, CGI), the refresh is handed to a short request to the site itself. It goes only to the host of `base_url` in `config.inc.php`, and only when that host is this server; otherwise the refresh runs after the page has been sent.
- **No cron job and no scheduled task** are needed. Enabling the plugin is enough.
- Right after the plugin is enabled, the page shows "The rankings are being prepared" for the short time the first calculation takes, then reloads itself.

## Requirements

- OJS 3.4.0.x with PHP 8.1 or 8.2, or OJS 3.5.0.x with PHP 8.2 (tested: OJS 3.4 on PHP 8.1 and 8.2, OJS 3.5 on PHP 8.2).
- Usage statistics enabled in OJS (OJS processes the access logs as usual; the plugin reads the same article statistics OJS shows).

## Installation

1. *Settings › Website › Plugins › Upload a New Plugin*, choose `articleRankings-ojs3.4-3.5-<version>.tar.gz`. (For OJS 3.3 use `articleRankings-ojs3.3-<version>.tar.gz`. A package for the other OJS line shows as "Article Rankings: wrong package" in the plugin list; delete it there and upload the right one. After upgrading OJS from 3.3 the old package shows like this too; replace it the same way.)
2. Enable **Article Rankings** in the list of generic plugins.
3. Open **Article Rankings** in the left menu (or *Settings* next to the plugin) to choose the layout, colours and options.
4. Add the page to your menu: in *Settings › Website › Setup › Navigation*, add a menu item with the Navigation Menu Type **Article Rankings** (or switch on "Add a link to the primary menu" on the management page).

## Settings

On the management page (journal managers and site administrators):

| Setting | Choices |
|---|---|
| Layout | ranking table, podium and list, card grid, bar chart, editorial top list |
| Colour mode | colourful, theme-matched (plain) |
| Accent colour | from the theme, or a custom colour |
| Articles per list | 10, 20, 50 |
| Tabs shown | most read, most downloaded, total, rising |
| Tab and period shown first | any tab; this month, last 30 days, this year, last year, all time |
| Filters | show or hide section, year / issue and language filters |
| Page title | one field per journal language |
| Primary menu link | add once / remove the link the plugin added |
| Cache lifetime | 1, 6, 12, 24 hours; "Refresh the cache now" button |
| Sidebar block | ranking, period, number of articles (3–10) |

The block is placed like any other block: *Settings › Website › Appearance › Sidebar*.

## Disabling and removal

Disabling the plugin removes the menu link it added itself and the journal's cached files. If you added an "Article Rankings" item to a menu by hand, remove it under *Navigation* too: OJS keeps showing items of a disabled plugin's type.

The settings stay in the database (table `plugin_settings`, plugin name `articlerankingsplugin`), so enabling the plugin again restores them. After deleting the plugin you may also delete the folder `cache/articleRankings/` and, for no trace at all, those settings rows. When a journal is deleted, its folder `cache/articleRankings/<journal id>/` can go too.

The menu link the plugin added follows changes of the page title, in each language where it was not renamed under *Navigation*.

## Privacy

The plugin reads only aggregated counts. It stores no personal data and sends nothing to other sites.

## License

Article Rankings is open source software, released under the GNU General Public License v3. See [LICENSE](LICENSE).

Developed by [OJS Services](https://ojs-services.com).

Support: https://ojs-services.com · open an issue in this repository.
