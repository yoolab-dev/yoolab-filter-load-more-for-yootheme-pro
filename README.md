# Yoolab Filter & Load More for YOOtheme Pro

Filters, a "Load more" button and page numbers for the lists you already build with YOOtheme Pro: a Grid, Gallery,
List, Table, Description List or Panel Slider with a Custom Posts or Custom Articles source. No replacement grid to
learn. WordPress and Joomla, open source (MIT).

**Website:** [yoolab.dev/plugins/filter-load-more](https://yoolab.dev/plugins/filter-load-more/) · **Guide:** [yoolab.dev/docs/filter-load-more](https://yoolab.dev/docs/filter-load-more/)

**Status:** early (0.x), tested on real sites. Install the zip for your CMS from the
[latest release](https://github.com/yoolab-dev/yoolab-filter-load-more-for-yootheme-pro/releases/latest).

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them; it only
uses YOOtheme Pro's extension points and ships no YOOtheme code.

Changes: [`CHANGELOG.md`](CHANGELOG.md).

## Requirements

| | Minimum |
|---|---|
| YOOtheme Pro | 5.0.60 (older 5.0.x have critical security flaws) |
| WordPress | 7.2 |
| Joomla | 5.4.12 or 6.2.2 |
| PHP | 8.4 |

Without YOOtheme Pro active, the plugin does nothing. On Joomla, enable it after installing
(System → Plugins → "System - Yoolab Filter & Load More for YOOtheme Pro").

## How to use it

1. Give the element that shows the list an **ID** (Advanced tab), for example `events`. Letters, digits and hyphens.
   Its items use the **Custom Posts** or **Custom Articles** source; **Quantity** is the number of items per page.
2. Add our elements to the same page or template, above or below the list. They are in the "Yoolab" group. Enter the same
   ID in **List ID**.

| Element | What visitors get |
|---|---|
| **List Filter** | Choices for a category, a tag or (WordPress) another taxonomy. One at a time, or several with OR or AND. Add one per kind |
| **Load More** | A button that adds the next items, or page numbers |
| **List Results** | "3 of 28", a text when nothing matches, and a link that clears the filters |

**Ordering by several fields:** the source has two **Then by** settings below YOOtheme's Order. They work without our elements too.

## Updates

New releases show up where the CMS lists updates. For that, the site asks this repository on GitHub for a small file with
the newest version. GitHub sees the server's IP address, as with any request; on WordPress the site's address is not sent.
The downloaded zip must match the checksum in that file. Versions up to 0.1.1 for WordPress do not look for updates: install
0.2.0 by hand, once. WordPress in a network (multisite): activate the plugin for the network, or the network admin
sees no notice.

## Good to know

- **If the plugin fails**, visitors get the page with YOOtheme's own list, without the controls or without the part that
  failed. The PHP error log then has a line with `"event":"failed"` that names the fault.

- **A visitor can narrow your list, never widen it.** The choices are added to the conditions you set in the source.
- **Addresses:** the choices are in the address (`?yl_events_category=club&yl_events_page=2`), so a filtered list can be linked.
  Filtered addresses are marked `noindex`; pages are not.
- **Without JavaScript** every control is a normal link.
- **Random order** changes once a day in a list with our elements. Otherwise items would repeat from page to page.
- **Display conditions** hide items after they are loaded, so a page can show fewer items than its number says.
- **An article has one category** in Joomla, so several categories always mean "any of them".
- **Sort fields** sort custom fields as text (10 comes before 9). WooCommerce's price is not supported there.
- **Page caches** must keep addresses with different parameters apart. Joomla's own cache, WP Super Cache, W3 Total Cache, Cache
  Enabler and WP Fastest Cache do. If every page of your list looks the same, look for a setting that ignores parameters.
- **In a Joomla module:** Joomla's *progressive* caching keeps one copy of a module for all addresses. Pages with our elements
  in a module use the *conservative* caching instead; the rest of the site is not affected.
- **Templates, widgets and modules** work like pages: keep the list and its controls in the same layout.
- **Not supported yet:** the archive's own list in a template (YOOtheme has its own pagination for it), related items,
  users, terms, and sources of other plugins.
- **Without the plugin** the list shows its first page, sorted by YOOtheme's own Order. Uninstalling leaves nothing in the
  database but the elements in your layouts. With the site's debug mode on, YOOtheme refuses settings it does not know: a list
  with a **Then by** is then empty while the plugin is off.

For developers: after each change the page fires `yoolab:list` on `document`, with `detail.id` and `detail.action`
(`append` or `replace`).

## Development

```bash
composer install && npm ci  # npm: the type checker and axe-core, nothing of it is shipped
composer check              # pint, PHPStan level 10 (PHP 8.4), TypeScript check of the script, Pest and Node unit tests
composer mutate             # do the unit tests notice a wrong core? About a minute, see below
bin/build.sh all 0.0.0-dev  # dist/: both zips, their update files, SBOMs and SHA256SUMS
tests/e2e/lab/setup.sh      # WordPress, Joomla 6 and 5.4 with YOOtheme Pro (needs its zips); two more on the newest PHP
tests/e2e/run.sh            # pages, a visitor, the keyboard and axe-core, the editor, injected faults, expensive addresses;
                            # PHP must report nothing about the plugin
tests/e2e/upgrade.sh        # published release -> this one -> a later one, through each CMS's updater
```

`modules/filterloadmore` is the core without CMS calls; `-wordpress` and `-joomla` add the choices to each CMS's query;
`build/` holds the entry files. How to run the checks against real sites: [`tests/e2e/README.md`](tests/e2e/README.md).

- **PHPStan** reads the CMSs' own code: WordPress from `php-stubs/wordpress-stubs`, Joomla's libraries of every line it still
  maintains through `bin/joomla-source.sh`, one run per line. Only YOOtheme's signatures are written by hand (`stubs/`).
- **A deprecation or a notice fails the unit tests**, on every PHP; CI also runs them on the newest one.
- **Mutation testing:** `composer mutate` changes the core and the update notice one detail at a time (`>` becomes `>=`, a call
  is removed) and runs the unit tests against each of some 780 changes. A run below the minimum in `tests/mutation/settings`
  fails: a change came without a test that would notice it going wrong. How to read it, and which changes are known to stay:
  [`tests/mutation/README.md`](tests/mutation/README.md). It runs before every push of plugin code, and in CI in its own job.
- **At a release:** the WordPress version of `php-stubs/wordpress-stubs`, and the version and checksum of each Joomla line at the
  top of `bin/joomla-source.sh`. That script, the mutation runner and the tests of the update notice are the same files in every
  Yoolab plugin, generated from one source.

## Licence

MIT, see [`LICENSE`](LICENSE) and [`NOTICE`](NOTICE).
