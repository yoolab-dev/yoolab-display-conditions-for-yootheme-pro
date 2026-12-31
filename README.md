# Yoolab Display Conditions for YOOtheme Pro

YOOtheme Pro lets you show or hide an element depending on **one** dynamic field. This plugin lets you use up
to **four**, and choose whether all of them must match (AND) or one is enough (OR). WordPress and Joomla, open
source (MIT).

**Website:** [yoolab.dev/plugins/display-conditions](https://yoolab.dev/plugins/display-conditions/) · **Guide:** [yoolab.dev/docs/display-conditions](https://yoolab.dev/docs/display-conditions/)

**Status:** early (0.x), tested on real sites. Install the zip for your CMS from the
[latest release](https://github.com/yoolab-dev/yoolab-display-conditions-for-yootheme-pro/releases/latest).

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them; it only
uses YOOtheme Pro's extension points and ships no YOOtheme code.

Changes: [`CHANGELOG.md`](CHANGELOG.md).

## Requirements

| | Minimum |
|---|---|
| YOOtheme Pro | 5.0.60 (older 5.0.x have critical security flaws) |
| WordPress | 7.2 |
| Joomla | 5.4.12 on Joomla 5, 6.2.2 on Joomla 6 |
| PHP | 8.4 |

Without YOOtheme Pro active, the plugin does nothing. On Joomla, enable it after installing
(System → Plugins → "System - Yoolab Display Conditions for YOOtheme Pro").

## How to use it

1. Open an element that uses Dynamic Content and go to **Advanced**.
2. Set YOOtheme's own **Display Condition**. **Display Condition 2** appears below it.
3. Pick a field, an operator and a value. The next condition appears, up to four.
4. In **Combine Conditions**, choose "All conditions must match (AND)" or "Any condition can match (OR)".

Example: show a "New" label when the category is "News" **or** the title contains "launch".

## Updates

New releases show up where the CMS lists updates. For that, the site asks this repository on GitHub for a small file with
the newest version. GitHub sees the server's IP address, as with any request; on WordPress the site's address is not sent.
The downloaded zip must match the checksum in that file. Version 0.1.0 for WordPress does not look for updates: install
0.2.0 by hand, once. WordPress in a network (multisite): activate the plugin for the network, or the network admin
sees no notice.

## Good to know

- **AND or OR, not both** in the same element. For a mix, put one condition on the parent (a column, for
  example) and the others on the element inside it.
- **Lists can get shorter than their limit.** YOOtheme checks conditions after it loads the items: a list of 6 can
  show 4. To choose which items are loaded, use the filters of the Dynamic Content source.
- **Conditions hide, they do not protect.** Never use them to keep content secret. When you save a page, YOOtheme also stores
  its texts as plain content, without looking at any condition, its own included. That copy can appear in the site's
  search, feeds, excerpts, post lists and the WordPress REST API.
- **A condition that cannot be checked is not met:** the field is gone, or reading it failed. With AND the element stays
  hidden; with OR another condition has to match. The PHP error log then has a line with `"where":"condition"`.
- **If the plugin itself fails**, for example after an interrupted update, elements with extra conditions stay hidden and the
  rest of the page appears. The log line has `"event":"failed"`; installing the plugin again usually repairs it.
- **"Show element only if dynamic content is empty"** looks at the whole source, so the extra conditions are
  hidden and ignored while it is on.
- **Without the plugin** (switched off, removed, or its main file lost) only YOOtheme's own condition applies, so an element
  can appear that an extra condition would hide. The extra ones stay saved in the page, except in an element that is
  changed into another type meanwhile. Uninstalling leaves nothing in the database but these conditions.
- **Out of scope:** rules about the visitor, such as user, device, date or location.

## Development

```bash
composer install
composer check              # pint, PHPStan level 10 (PHP 8.4), Pest unit tests
composer mutate             # do the unit tests notice when the code is wrong? (needs Docker or pcov)
bin/build.sh all 0.0.0-dev  # dist/: both zips, their update files, SBOMs and SHA256SUMS
npm ci                      # axe-core, for the browser checks
tests/e2e/lab/setup.sh      # WordPress, Joomla 6 and 5.4 with YOOtheme Pro (needs its zips), two of them again on the newest PHP
tests/e2e/run.sh            # pages, the editor in a browser, the keyboard and axe-core, injected faults
tests/e2e/upgrade.sh        # published release -> this one -> a later one, through each CMS's updater
```

All the code is in `modules/displayconditions` and is the same on both CMSs (`-wordpress` holds only the update check); `build/` holds each CMS's entry
files. How to run the checks against real sites: [`tests/e2e/README.md`](tests/e2e/README.md).

PHPStan reads WordPress's and Joomla's own code: `composer check` downloads Joomla's `libraries/` of both supported lines on
its first run (`bin/joomla-source.sh`, pinned by checksum). A deprecation or a notice fails the unit tests on every PHP. The
unit tests are tested too: `composer mutate` puts small faults into the code, one at a time, and fails when the tests notice
too few of them ([`tests/mutation/README.md`](tests/mutation/README.md)).

## Licence

MIT, see [`LICENSE`](LICENSE) and [`NOTICE`](NOTICE).
