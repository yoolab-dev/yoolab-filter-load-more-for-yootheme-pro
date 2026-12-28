# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use the repository's private vulnerability reporting: "Security" tab, then "Report a vulnerability".
- No GitHub account? Write to security@yoolab.dev.
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, and the
  steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Supported versions

There is no release yet. From the first one on, only the latest release gets security fixes.

## Scope notes

- **Input:** the visitor's choices come from the address (`?yl_<list>_…`). They are split and bounded, checked against
  the site's own terms, and reach the database only as prepared or bound values. They are added to the editor's query,
  so they can narrow a list, never widen it. A way around that is a vulnerability.
- **Sort fields** come from the page layout, which only people who may edit it in YOOtheme Pro can set. Column names come
  from an allow-list; the name or id of a custom field is a prepared or bound value.
- **Links** are built from the current address, always start with one slash, and are escaped.
- **Surface:** no routes, no forms, no cookies, no outbound requests, nothing stored. `lists.js` requests only the
  page it runs on, with this plugin's own parameters changed, and uses only an HTML answer from that path.
- **Cost:** each controlled list adds a count query and one query per filter. Rate limits belong in front of the site.
