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
  hidden by a condition may still be reachable elsewhere: YOOtheme Pro saves a page's texts as plain content without checking
  any condition, and WordPress and Joomla use that copy in search, feeds, excerpts, post lists and the REST API. The item's
  own page is another way. That is not a vulnerability of this plugin.
- **Fails closed, per element:** a condition that cannot be checked (field gone, reading failed, damaged value) is not met.
  After a fault of the plugin, or with files missing, elements with extra conditions stay hidden and the rest of the page
  appears. Not covered: the plugin switched off or its main file lost (Joomla: `services/provider.php`). Then YOOtheme Pro
  runs alone and knows only its own condition.
- **Surface:** no routes, no forms, no database queries, no cookies; the only outbound request is WordPress's update check. The conditions are part
  of the page layout and can be set only by people who may edit it in YOOtheme Pro.
- **Evaluation:** YOOtheme Pro compares the values, including the "Matches a RegExp" operator. This plugin only
  combines the results.
- **Updates:** version, checksum and zip all come from this repository's releases over HTTPS. The checksum catches a
  damaged or swapped file, not a takeover of the repository itself. On WordPress the update file can only name a version:
  the plugin builds the download address, and it always points here.
- **Logs:** faults and conditions that cannot be checked, with the name of the field, never its value; the YOOtheme Pro
  version when its editor changed. Nothing about the visitor.
