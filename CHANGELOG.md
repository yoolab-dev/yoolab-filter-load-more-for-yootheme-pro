# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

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
