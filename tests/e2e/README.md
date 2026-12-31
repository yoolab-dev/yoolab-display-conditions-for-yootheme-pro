# End-to-end checks

Run against real WordPress and Joomla sites with YOOtheme Pro, so they run locally only (YOOtheme Pro is
commercial and never enters this repository or CI).

```bash
npm ci                        # axe-core, for a11y.sh
tests/e2e/lab/setup.sh        # WordPress :8870, Joomla 6 :8871, Joomla 5.4 :8872 on PHP 8.4; WordPress :8873 on 8.6, Joomla 6 :8874 on 8.5
tests/e2e/run.sh              # builds, then everything below except the load and upgrade tests, the five sites at the same time
tests/e2e/upgrade.sh          # published release -> this one -> a later one
tests/e2e/lab/compose.sh down -v   # remove the lab
```

`BROWSER=firefox` or `webkit` runs all but `faults.sh`, which needs no browser: Chrome's run covers it.

| Script | What it proves |
|---|---|
| `render.sh <site>` | Installs the zip. 29 cases of `render.php` with the plugin off (YOOtheme alone does not combine conditions) and on; then a real page with a widget or module (`pages.py`) |
| `editor.sh <site>` | In a browser: adds an OR condition, checks preview and public page, reloads, turns the element into another type. `SHOT_DIR=<dir>` keeps a screenshot |
| `a11y.sh <site>` | In a browser, with the keyboard and axe-core. A page with shown and hidden elements is the same for a visitor as the page on which the hidden ones were never written (`a11y.e2e.js`). In the editor, each control of the plugin has a name, takes the focus and works with the keyboard alone, and axe-core finds nothing in them but YOOtheme's colours (`panel.e2e.js`) |
| `faults.sh <site>` | A fault in each function, each file missing or cut in half: the page appears without the unchecked elements, and the log says why |
| `stress.sh <site>` | Load on a page with 40 lists of four conditions, compared with the plugin off. Needs `vegeta` and the load script of the workspace (`STRESS`) |
| `upgrade.sh` | Each CMS refuses the zip one patch below the minimum; layouts and conditions survive both updates; a zip that does not match its checksum is refused. Needs `gh` |

While all this runs, PHP must log nothing about the plugin. The two sites on the newest PHP report everything, deprecations and
notices too; what PHP says about other code is printed as a note. WordPress on PHP 8.6 has `WP_DEBUG` on. YOOtheme then refuses the
whole query of an element that asks for a field that is gone, so there "a field was removed" proves only that nothing is shown.

- `setup.sh` needs `yootheme/yootheme_{wp,j}_<version>.zip` in a folder above the repository (default 5.0.60), or `YOOTHEME_ZIPS`.
- `editor.sh` and `a11y.sh` need [`playwright-cli`](https://github.com/microsoft/playwright-cli). The admin language must be English.
- A browser run in which Chrome lost a file of the lab to a change in this machine's network (`net::ERR_NETWORK_CHANGED`: a Docker
  container started or stopped) is void: it is repeated, three times at most, and says so (`browser.js`). No other failure is repeated.

Checked by hand: conditions inside a synced element of Yoolab Synced Elements 0.3.0 (WordPress, for 0.1.0); `render.sh` and
`editor.sh` with Yoolab Builder Popups 0.10.2 and Yoolab Client Mode 0.2.0 active (WordPress and Joomla 6, for 0.2.0).

Gaps: fresh sites without real content, no HTTPS, no page cache; translated labels were read by hand in Portuguese
only; Joomla's templates of YOOtheme are not covered here; ZOOlanders Essentials was not tested alongside; no screen reader was
used, and WebKit on Linux is not Safari.
