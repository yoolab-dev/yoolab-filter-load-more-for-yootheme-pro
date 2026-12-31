# Checks against real sites

They need YOOtheme Pro (commercial), so they run on a developer's machine only, never in CI.

```bash
npm ci                     # axe-core for a11y.e2e.js
tests/e2e/lab/setup.sh     # the five sites below, with YOOtheme Pro from ../yootheme/
tests/e2e/run.sh           # everything below except the stress and upgrade tests, all sites at the same time
tests/e2e/upgrade.sh       # needs gh, to download the published release
```

| `<site>` | Address | PHP |
|---|---|---|
| `wordpress` | http://localhost:8840 | 8.4, the minimum |
| `joomla` | http://localhost:8841, Joomla 6 | 8.4 |
| `joomla54` | http://localhost:8842, Joomla 5.4 | 8.4 |
| `wordpress-php86` | http://localhost:8843 | 8.6, the newest; it reports everything |
| `joomla-php85` | http://localhost:8844, Joomla 6 | 8.5, the newest of Joomla's image; it reports everything |

On every site `run.sh` fails when PHP reported anything about the plugin meanwhile. Only the last two sites also report
deprecations and notices: the official images hide them.

`BROWSER=firefox` or `webkit` runs `pages.py` and `browser.sh` only: the rest needs no browser, so Chrome's run covers it.
Every run **replaces all posts and articles** of the lab sites.

| Script | What it does |
|---|---|
| `pages.py <site> [version]` | Installs the package, creates 28 items and about 25 pages, and compares each page with the result computed from the seed: pages, filters, counts, choices, two lists, random order, all supported elements, sort fields, hostile addresses, `noindex`; the same list in YOOtheme templates (archives, single, search, 404), with friendly addresses and in a Builder widget or module; Joomla's view, progressive and page cache |
| `browser.sh <site> browser` | A visitor: Load more, filters, keyboard, focus, Back, empty lists, two lists, page numbers, animations, masonry, lightbox, a failed request |
| `browser.sh <site> a11y` | The keyboard and assistive technology, at desktop and phone width: the same pages with the plugin off, which is the measure, then with it on. axe-core finds nothing in the controls and nothing more around them, Tab reaches every link in its order, each has a name and shows its focus. Then Load more, filters, Back, the reset link and page numbers with the keyboard alone: after each step the focus is on something that shows, inside the window, and the live region says the new count once. Colours are the theme's: a colour that axe also finds on the same UIkit component in the author's own text is told, not counted |
| `browser.sh <site> editor` | An editor: hint in the preview, setting up a filter, "Then by", saving, the element picker, a name for each of our select fields |
| `faults.sh <site>` | Makes one function of the plugin fail at a time, or hides a file or cuts it short, and expects the page with its list, no fatal error and one log line |
| `load.sh <site>` | Adds 20,000 items and half a million tag entries, and expects every address within 2 seconds. Removes them again |
| `stress.sh <site>` | A filtered page under load, with the plugin off and on in turns. Needs `stress.sh` of the `yootheme-plugin-repo` skill |
| `upgrade.sh [site]` | The published release; this build, refused while the CMS says it is one patch below the plugin's minimum, then installed over it; then a made-up later one through the CMS's own updater; a changed zip is refused. The sites on PHP 8.4 only |

The browser scripts use `playwright-cli` in a session of their own.
A run in which Chrome lost a file of the lab to a change in this machine's network (`net::ERR_NETWORK_CHANGED`: a Docker
container started or stopped) is void: `run.sh` says so and starts that site again. No other failure is repeated.

**Gap to a real site:** no HTTPS, no CDN, WordPress cache plugins only by hand, no translation plugin, demo content only. No screen reader was used: the live region and the focus are read from the page.

Stop the lab with `docker compose stop` in `tests/e2e/lab`; `docker compose down -v` deletes its sites.
