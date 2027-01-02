# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- **Brazilian Portuguese, Spanish and German for visitors.** The texts you left as they were, *Load more*, *All*, *Clear filters*,
  *{shown} of {total}*, *Nothing matches your choice.* and the names screen readers read, appear in the language of the page, in
  elements already in your layouts too. They were English on every page. A text of your own stays as you wrote it. In the editor the
  field keeps showing the English text. To keep the English on a page in one of these languages, write it a little differently.
- The same three languages for the hints in the editor's preview, WordPress's notices, the description in the list of plugins and, on
  Joomla, the description and the installer's messages. The elements' settings already had them.

### Fixed

- The description of *Type* names the list's *Quantity* field as YOOtheme Pro shows it in Portuguese, Spanish and German.

## [0.3.1] - 2026-12-31

### Changed

- **WordPress 7.2 or newer is required** (it was 6.7): only the newest WordPress version is supported from now on. A site
  below it keeps the version it has and gets no more updates of this plugin, security fixes included, until WordPress is
  updated. Joomla (5.4.12 on Joomla 5, 6.2.2 on Joomla 6) and PHP 8.4 stay.
- **Joomla:** the update is no longer offered to a site on Joomla 6.0 or 6.1, lines Joomla no longer maintains; such a site was
  offered it and then refused by the installer.
- When the database refuses a query of the plugin, visitors see YOOtheme's own list; it could show no items. The failure is
  written to the PHP error log.
- Development: the code is checked against WordPress's and Joomla's own code, on both Joomla lines. `composer mutate` puts some
  780 small faults into the core and the update notice, one at a time, and fails when the tests notice fewer than 90 % of
  them. The browser checks run on two more sites on the newest PHP, and use the keyboard and axe-core with and without the
  plugin. Nothing changes on your site.

### Fixed

- **The select fields of our elements have a name for a screen reader** in YOOtheme's editor: *Filter by*, *Choices*, *Style*,
  *Type*, *Size* and the two *Then by* rows with their *Direction*. A screen reader said "combo box" only.
- **Keyboard:** *Load more* puts the focus on the first new item, which could be outside the window when the button is above a
  long list: the page now follows. With the mouse it stays where it is, as before.
- **Keyboard:** the browser's *Back* button lost the focus, so the next Tab started at the top of the page. It stays on the
  filter that was used.

## [0.3.0] - 2026-12-30

### Changed

- **WordPress 6.7 or newer is required** (it was 6.4).
- **Author:** Yoolab (https://yoolab.dev, hello@yoolab.dev) in the plugin headers and the licence. Nothing changes on your site.

### Fixed

- **An update that stopped halfway no longer costs the page its list.** With one file of the plugin cut short, the list could
  disappear from the page, or the page kept the plugin's script and its "noindex" without the controls. Now the plugin checks all
  of its files first: visitors see YOOtheme's own list, and the PHP error log names the file.
- **Joomla shows when an update fixes a vulnerability**, also to a site that skipped the release with the fix.

## [0.2.0] - 2026-12-29

### Changed

- **PHP 8.4 or newer is now required** (it was 8.3). A site on PHP 8.3 keeps the version it has and gets no further
  updates: raise PHP first. Neither CMS installs this version on an older PHP.

### Added

- **Notice of new versions on WordPress.** The plugins screen shows new releases, with WordPress's own "update now" and
  automatic updates (off until you turn them on). The downloaded file must match the checksum of the release, or nothing
  is installed. Versions up to 0.1.1 do not look for updates on WordPress: install this one by hand, once. Joomla already
  shows new releases under *System → Update → Extensions*.
- Each release comes with a list of what is inside it (SBOM, CycloneDX format).

### Fixed

- **A fault in the plugin no longer takes the page down.** Whatever fails (an interrupted update, another plugin's
  filter), visitors get the page with YOOtheme's own list, and the PHP error log gets one line that names the fault.
  Running out of memory or time cannot be caught this way.

## [0.1.1] - 2026-12-29

### Security

Everyone who uses 0.1.0 should update. No unpublished, private or restricted items were shown.

- **Any visitor could slow the site down or take it offline**, without logging in. On a large site with many tags, one
  filter address kept the database busy: more than two minutes on Joomla and over two seconds on WordPress in a test with
  20,000 items. Repeated requests could use up the server. The same addresses now take about a second or less in that test.
- **Any visitor could make the server send very large pages.** Every link of a filter repeats the address, so a long
  address made a page with many choices grow from kilobytes to megabytes, and page caches stored each copy. The links now
  repeat only a limited part of the address.
- **WordPress: a filter could show the names of private terms.** This needs a page whose filter names a taxonomy that the
  site does not show to visitors, for example one made private later. Such a filter is now empty.

**What to do.** WordPress: 0.1.0 does not look for updates, so download the new zip, upload it under *Plugins → Add Plugin →
Upload Plugin* and choose to replace the current version. Joomla: *System → Update → Extensions*. Your pages and settings stay
as they are. Then clear your page cache.

## [0.1.0] - 2026-12-28

First release, for WordPress and Joomla. Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12.

### Added

- **List Filter** element: visitors filter a dynamic list by category, tag or (WordPress) any public taxonomy. One choice
  at a time, or several combined with OR or AND. Only choices that leave at least one item are offered.
- **Load More** element: a button that adds the next items, or page numbers.
- **List Results** element: the number of results, a text for an empty list and a link that clears the filters.
- Two **Then by** settings below YOOtheme's Order setting of Custom Posts and Custom Articles.
- The choices live in the address, so links can be shared, Back works and everything works without JavaScript.
- Choices load in the background only through the plugin's own links, and only an HTML page from the same address is used.
- `noindex` for filtered addresses.
- Works in pages, YOOtheme templates, Builder widgets and Builder modules. Pages with these elements in a Joomla module use
  Joomla's conservative caching when the site is set to progressive.
- Editor labels in German, Spanish, French and Brazilian Portuguese.

### Not supported yet

- The archive's own list in a template, related items, users, terms, and sources of other plugins.
