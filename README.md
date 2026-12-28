# Yoolab Display Conditions for YOOtheme Pro

YOOtheme Pro lets you show or hide an element depending on **one** dynamic field. This plugin lets you use up
to **four**, and choose whether all of them must match (AND) or one is enough (OR). WordPress and Joomla, open
source (MIT).

**Status:** 0.1.0, first release. Install the zip for your CMS from the
[releases page](https://github.com/yoolab-dev/yoolab-display-conditions-for-yootheme-pro/releases).

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with them; it only
uses YOOtheme Pro's extension points and ships no YOOtheme code.

Changes: [`CHANGELOG.md`](CHANGELOG.md).

## Requirements

| | Minimum |
|---|---|
| YOOtheme Pro | 5.0.60 (older 5.0.x have critical security flaws) |
| WordPress | 6.4 |
| Joomla | 5.4.12 or 6.2.2 |
| PHP | 8.3 |

Without YOOtheme Pro active, the plugin does nothing. On Joomla, enable it after installing
(System → Plugins → "System - Yoolab Display Conditions for YOOtheme Pro").

## How to use it

1. Open an element that uses Dynamic Content and go to **Advanced**.
2. Set YOOtheme's own **Display Condition**. **Display Condition 2** appears below it.
3. Pick a field, an operator and a value. The next condition appears, up to four.
4. In **Combine Conditions**, choose "All conditions must match (AND)" or "Any condition can match (OR)".

Example: show a "New" label when the category is "News" **or** the title contains "launch".

## Good to know

- **AND or OR, not both** in the same element. For a mix, put one condition on the parent (a column, for
  example) and the others on the element inside it.
- **Lists can get shorter than their limit.** YOOtheme checks conditions after it loads the items: a list of 6 can
  show 4. To choose which items are loaded, use the filters of the Dynamic Content source.
- **Conditions hide, they do not protect.** Never use them to keep content secret.
- **"Show element only if dynamic content is empty"** looks at the whole source, so the extra conditions are
  hidden and ignored while it is on.
- **Without the plugin** only YOOtheme's own condition applies. The extra ones stay saved in the page, except in
  an element that is changed into another type meanwhile.
- **Out of scope:** rules about the visitor, such as user, device, date or location.

## Development

```bash
composer install
composer check              # pint, PHPStan (PHP 8.3 floor), Pest unit tests
bin/build.sh all 0.0.0-dev  # zips in dist/
```

All the code is in `modules/displayconditions` and is the same on both CMSs; `build/` holds each CMS's entry
files. How to run the checks against real sites: [`tests/e2e/README.md`](tests/e2e/README.md).

## Licence

MIT, see [`LICENSE`](LICENSE) and [`NOTICE`](NOTICE).
