# Checks against real sites

They need YOOtheme Pro (commercial), so they run on a developer's machine only, never in CI.

```bash
bin/build.sh all 0.0.0-dev
tests/e2e/lab/setup.sh     # WordPress :8760, Joomla 6 :8761, Joomla 5.4 :8762 (PHP 8.3), YOOtheme Pro from ../yootheme/
tests/e2e/run.sh           # everything below
```

Every run **replaces all posts and articles** of the lab sites.

| Script | What it does |
|---|---|
| `pages.py <site> [version]` | Installs the package, creates 28 items and about 25 pages, and compares each page with the result computed from the seed: pages, filters, counts, choices, two lists, random order, all supported elements, sort fields, hostile addresses, `noindex`; the same list in YOOtheme templates (archives, single, search, 404), with friendly addresses and in a Builder widget or module; Joomla's view, progressive and page cache |
| `browser.sh <site> browser` | A visitor: Load more, filters, keyboard, focus, Back, empty lists, two lists, page numbers, animations, masonry, lightbox, a failed request |
| `browser.sh <site> editor` | An editor: hint in the preview, setting up a filter, "Then by", saving, the element picker |

`<site>` is `wordpress`, `joomla` or `joomla54`. The browser scripts use `playwright-cli` in a session of their own.

**Gap to a real site:** no HTTPS, no CDN, WordPress cache plugins only by hand, no translation plugin, demo content only.

Stop the lab with `docker compose stop` in `tests/e2e/lab`; `docker compose down -v` deletes its sites.
