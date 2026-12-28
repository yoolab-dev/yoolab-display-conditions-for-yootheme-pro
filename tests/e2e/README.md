# End-to-end checks

Run against real WordPress and Joomla sites with YOOtheme Pro, so they run locally only (YOOtheme Pro is
commercial and never enters this repository or CI).

```bash
tests/e2e/lab/setup.sh        # WordPress :8740, Joomla 6 :8750, Joomla 5.4 / PHP 8.3 :8751
bin/build.sh all 0.0.0-dev
tests/e2e/run.sh              # what visitors see, on all three sites
tests/e2e/editor.sh           # the editor in a real browser, on all three sites
docker compose -f tests/e2e/lab/docker-compose.yml down -v   # remove the lab
```

- `setup.sh` needs `../yootheme/yootheme_{wp,j}_<version>.zip` next to the repository (default 5.0.60).
- `run.sh` installs the built zips and renders the 18 cases of `render.php` twice: with the plugin off, to prove that
  YOOtheme alone does not combine conditions, and with it on.
- `editor.sh` needs [`playwright-cli`](https://github.com/microsoft/playwright-cli) and the items that `run.sh`
  creates. It adds an OR condition, checks the preview and the public page, reloads, and turns the element into
  another type. `SHOT_DIR=<dir>` keeps a screenshot of the last screen. The admin language must be English.

Checked by hand for 0.1.0, WordPress only: conditions inside a synced element of Yoolab Synced Elements 0.3.0, with its
own source and with the parent's (AND and OR; YOOtheme's own result with the plugin off).

Gaps: fresh sites without real content, no HTTPS, no page cache; translated labels were read by hand in Portuguese
only; ZOOlanders Essentials was not tested alongside.
