# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use the repository's private vulnerability reporting: "Security" tab, then "Report a vulnerability".
- No GitHub account? Write to security@yoolab.dev.
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, and the
  steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Supported versions

Only the latest release gets security fixes. Update before you report, if you can.

## Scope notes

- **Not access control:** display conditions decide what is rendered, like YOOtheme Pro's own condition. Content
  hidden by a condition may still be reachable elsewhere (feeds, REST, the item's own page). That is not a
  vulnerability of this plugin.
- **Surface:** no routes, no forms, no database queries, no cookies, no outbound requests. The conditions are part
  of the page layout and can be set only by people who may edit it in YOOtheme Pro.
- **Evaluation:** YOOtheme Pro compares the values, including the "Matches a RegExp" operator. This plugin only
  combines the results.
- **Logs:** one warning on the PHP error log, with the YOOtheme Pro version and nothing about the user.
