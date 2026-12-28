# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

First version, for WordPress and Joomla. Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12.

### Added

- **List Filter** element: visitors filter a dynamic list by category, tag or (WordPress) any public taxonomy. One choice
  at a time, or several combined with OR or AND. Only choices that leave at least one item are offered.
- **Load More** element: a button that adds the next items, or page numbers.
- **List Results** element: the number of results, a text for an empty list and a link that clears the filters.
- Two **Then by** settings below YOOtheme's Order setting of Custom Posts and Custom Articles.
- The choices live in the address, so links can be shared, Back works and everything works without JavaScript.
- Choices load in the background only through the plugin's own links, and only an HTML page from the same address is used. A
  link that somebody else gave the plugin's attributes opens like any other link. Before this, a WordPress author could
  run a script in a visitor's page that way. (Found in a review before the first release: nothing to do for a site owner.)
- `noindex` for filtered addresses.
- Works in YOOtheme templates, Builder widgets and Builder modules, also with Joomla's progressive caching, which would
  otherwise show the first page of a list in a module at every address.
- Editor labels in German, Spanish, French and Brazilian Portuguese.
