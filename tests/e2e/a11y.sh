#!/usr/bin/env bash
# The keyboard and axe-core on one site of the lab: a page whose conditions show some elements and hide others, against the
# same page without them (a11y.e2e.js); then the plugin's fields in the editor: their names, their order, conditions set
# without a mouse (panel.e2e.js). Run after render.sh, which installs the plugin. axe-core comes with `npm ci`. A run in which Chrome lost a
# file of the lab to a change in this machine's network is repeated (browser.js).
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/a11y.sh <a site of lib.sh>   (PLAYWRIGHT_CLI drives that browser)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="$1"
browser="${BROWSER:-chrome}"

address() { # <slug of a page of pages.py>
    if [[ "$site" == wordpress* ]]; then echo "${base[$site]}/?pagename=$1"; else echo "${base[$site]}/index.php?option=com_content&view=article&id=$(sql "$site" "SELECT id FROM #__content WHERE alias = '$1'")"; fi
}
forget() { sql "$site" "DELETE FROM $([[ "$site" == wordpress* ]] && echo "#__posts WHERE post_name" || echo "#__content WHERE alias") IN ('conditions-walk', 'conditions-plain', 'conditions-panel')"; }

browser_start 1280 800
forget
python3 -I "$here/pages.py" "$site" a11y | sql "$site"
walk="$(address conditions-walk)"
plain="$(address conditions-plain)"
# Without the plugin the elements to hide are on the page: otherwise "nothing is left of them" would prove nothing. Not the
# button: its first condition fails too, and that one YOOtheme checks itself.
switch "$site" off
check "$site page with conditions, plugin off: the elements to hide are there" [ "$(get "$walk" | grep -oE 'GONE (link|section|part|one|two|card)\b' | sort -u | wc -l)" = 6 ]
switch "$site" on
unless_void in_browser "$site a11y" a11y.e2e.js "$(jq -nc --arg walk "$walk" --arg plain "$plain" --arg browser "$browser" '{walk: $walk, plain: $plain, browser: $browser}')" || true
python3 -I "$here/pages.py" "$site" panel | sql "$site"
unless_void in_browser "$site editor" panel.e2e.js "$(jq -nc --argjson login "$(login_form "$site")" --arg editor "$(customizer "$site" "$(address conditions-panel)")" --arg browser "$browser" '{login: $login, editor: $editor, browser: $browser}')" || true
forget # or the page of faults.sh would list them
finish "$site a11y"
