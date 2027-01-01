# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- **Brazilian Portuguese, Spanish and German everywhere in the administration.** WordPress's notices, the description in the list of
  plugins and, on Joomla, the description and the installer's messages are now in the administrator's language. The fields in the
  editor already were.

## [0.3.1] - 2026-12-31

### Changed

- **WordPress 7.2 or newer is required** (it was 6.7): only the newest WordPress version is supported from now on. A site
  below it keeps the version it has and gets no more updates of this plugin, security fixes included, until WordPress is
  updated. Joomla (5.4.12 on Joomla 5, 6.2.2 on Joomla 6) and PHP 8.4 stay.
- **Joomla:** the update is no longer offered to a site on Joomla 6.0 or 6.1, lines Joomla no longer maintains; such a site
  was offered it and then refused by the installer.
- The code is now checked against WordPress's and Joomla's own code, on both Joomla lines, and for functions they have
  deprecated; it was checked against signatures written by hand. Nothing changes on your site.
- Development: a deprecation or a notice now fails the unit tests on every PHP. The test lab has two more sites, WordPress on
  PHP 8.6 and Joomla 6 on PHP 8.5; the checks run on all five and fail when PHP reports anything about the plugin.
- Development: the browser checks now compare a page with shown and hidden elements with the page on which the hidden ones were
  never written, with the keyboard and axe-core, in Chrome, Firefox and WebKit: for a visitor they are the same. The plugin's
  fields in the editor are used with the keyboard alone.
- Development: the unit tests are now tested themselves. `composer mutate` puts some 570 small faults into the core and the
  update notice, one at a time, and fails when the tests notice fewer than 95 % of them.
- Development: the upgrade test proves the refusal of each CMS one patch below its minimum (WordPress 7.1.9, Joomla 5.4.11 and
  6.2.1). A browser run in which Chrome dropped a request, because a Docker network came or went on the machine, counts as
  void and is repeated, three times at most.

### Fixed

- **Editor:** the lists "Condition" and "Combine Conditions" of the extra conditions have a name for screen readers now, in the
  administrator's language, for example "Display Condition 2: Condition". They said "combo box" and not which one.

## [0.3.0] - 2026-12-30

### Changed

- **WordPress 6.7 or newer is required** (it was 6.4).
- **Author:** Yoolab (https://yoolab.dev, hello@yoolab.dev) in the plugin headers and the licence. Nothing changes on your site.
- Joomla can show when an update fixes a vulnerability.

## [0.2.0] - 2026-12-29

### Changed

- **PHP 8.4 or newer is now required** (it was 8.3). A site on PHP 8.3 keeps the version it has and gets no further
  updates: raise PHP first. Neither CMS installs this version on an older PHP.
- **A condition that cannot be checked no longer counts as met.** When a field is gone (the plugin that added it was
  removed) or reading it fails, "Is empty" and "Is not equal to" used to match, and the element showed. Now, with AND, the
  element stays hidden; with OR, another condition has to match. The PHP error log names the field. Elements with YOOtheme's
  own condition only are not affected. After updating, look at pages whose conditions use fields of a plugin you removed.

### Added

- **Notice of new versions on WordPress.** The plugins screen shows new releases, with WordPress's own "update now" and
  automatic updates (off until you turn them on). The downloaded file must match the checksum of the release, or nothing
  is installed. Version 0.1.0 does not look for updates on WordPress: install this one by hand, once. Joomla already
  shows new releases under *System → Update → Extensions*.
- Each release comes with a list of what is inside it (SBOM, CycloneDX format).

### Fixed

- **A fault in the plugin no longer takes the page down.** After an interrupted update, for example, visitors get the page
  without the elements that have extra conditions, because nobody could check those. The PHP error log gets one line that
  names the fault. Running out of memory or time cannot be caught this way.
- A saved condition with a value of the wrong kind, from an edited or imported layout, hides its element instead of
  taking the page down.
- With AND, YOOtheme's own condition without a saved operator now means "Is not empty", as the editor shows it.

## [0.1.0] - 2026-12-28

First release, for WordPress and Joomla. Tested with YOOtheme Pro 5.0.60 on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12.

### Added

- Up to four display conditions per element: YOOtheme Pro's own one plus three more, in the element's Advanced tab.
- "Combine Conditions": show the element when all conditions match (AND) or when any of them does (OR).
- The extra conditions survive "Transform into another element".
- Editor labels in German, Spanish, French and Brazilian Portuguese.
