# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use the repository's private vulnerability reporting: "Security" tab, then "Report a vulnerability".
- No GitHub account? Write to security@yoolab.dev.
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, and the
  steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Supported versions

Only the latest release gets security fixes.

## Scope notes

- **Input:** the visitor's choices come from the address (`?yl_<list>_…`). They are split and bounded, checked against
  the site's own terms, and reach the database only as prepared or bound values. They are added to the editor's query,
  so they can narrow a list, never widen it. A way around that is a vulnerability.
- **Sort fields** come from the page layout, which only people who may edit it in YOOtheme Pro can set. Column names come
  from an allow-list; the name or id of a custom field is a prepared or bound value.
- **Links** are built from the current address, always start with one slash, and are escaped.
- **Only what visitors may see:** items and counts come from the editor's own query, with the CMS's rules for status, dates
  and access still in it. Choices are terms of public taxonomies (WordPress) or published tags and categories the visitor
  may see (Joomla), and only those with at least one visible item.
- **Updates:** version, checksum and zip all come from this repository's releases over HTTPS. The checksum catches a
  damaged or swapped file, not a takeover of the repository itself. On WordPress the update file can only name a version:
  the plugin builds the download address, and it always points here.
- **Faults:** errors are caught at every entry point and logged as one line (`"event":"failed"`). Visitors get YOOtheme's
  own list; the error's text is never printed.
- **Surface:** no routes, no forms, no cookies, nothing stored; the only outbound request is WordPress's update check. `lists.js` requests only the
  page it runs on, with this plugin's own parameters changed, and uses only an HTML answer from that path.
- **Cost:** each controlled list adds a count query and one query per filter; the number of values and the length of the
  links are bounded. `tests/e2e/load.sh` keeps the worst address under 2 seconds with 20,000 items. Rate limits belong
  in front of the site.
- **Caches:** every combination of choices is an address of its own, so a page cache can store many copies, as with any
  parameter. Joomla's own view cache behaves the same with Joomla's own `filter` parameter.
