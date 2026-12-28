# End-to-end checks

Run against real WordPress and Joomla sites with YOOtheme Pro, so they run locally only (YOOtheme Pro is
commercial and never enters this repository or CI).

```bash
tests/e2e/lab/setup.sh        # WordPress :8680, Joomla 6 :8690, Joomla 5.4 / PHP 8.3 :8691
bin/build.sh all 0.0.0-dev
tests/e2e/run.sh              # what visitors see, on all three sites
tests/e2e/editor.sh           # the editor in a real browser, WordPress and Joomla 6
docker compose -f tests/e2e/lab/docker-compose.yml down -v   # remove the lab
```

- `setup.sh` needs `../yootheme/yootheme_{wp,j}_<version>.zip` next to the repository (default 5.0.60).
- `run.sh` installs the built zips and renders the 15 cases of `render.php` twice: with the plugin off, to prove that
  YOOtheme alone does not combine conditions, and with it on.
- `editor.sh` needs [`playwright-cli`](https://github.com/microsoft/playwright-cli) and the items that `run.sh`
  creates. It adds an OR condition, checks the preview and the public page, reloads, and turns the element into
  another type. `SHOT_DIR=<dir>` keeps a screenshot of the last screen. The admin language must be English.

Gaps: fresh sites without real content, no HTTPS, no page cache; the editor is not driven on Joomla 5.4; translated
labels were read by hand in Portuguese only; both suites also
passed with Yoolab Synced Elements 0.3.0 active on WordPress, but no synced element carried conditions; ZOOlanders
Essentials was not tested alongside.
