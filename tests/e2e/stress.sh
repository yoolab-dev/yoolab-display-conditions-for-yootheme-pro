#!/usr/bin/env bash
# Load on a page with 40 lists of four conditions each, the plugin's heaviest work, with the plugin off and on in turns:
# requests must not fail, and the page must not get much slower. All conditions match, so both states show the same page.
# The load itself comes from stress.sh of the yootheme-plugin-repo skill (needs vegeta); STRESS is its path.
#
# Usage: STRESS=<path of the load test script> tests/e2e/stress.sh <a site of lib.sh>   (after run.sh or render.sh, which installs the plugin)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="${1:-}"
[[ -n "$site" && -n "${base[$site]:-}" ]] || { echo "stress: name one of $all_sites" >&2; exit 2; }
stress="${STRESS:?set STRESS to the load test script}"
[[ -x "$stress" ]] || { echo "stress: $stress not found; set STRESS" >&2; exit 2; }

if [[ "${2:-}" =~ ^(on|off)$ ]]; then # called by the load script between its rounds
    switch "$site" "$2"
    [[ "$site" == wordpress* ]] || compose exec -T -u www-data "$site" php cli/joomla.php cache:clean -n >/dev/null
    exit
fi

installed() {
    if [[ "$site" == wordpress* ]]; then wp plugin is-installed "$slug"; else
        [[ "$(sql "$site" "SELECT COUNT(*) FROM #__extensions WHERE element = 'displayconditions' AND folder = 'system'")" == 1 ]]
    fi
}
# A new lab has no plugin yet: say so, instead of a check that fails for another reason.
installed || { echo "stress: the plugin is not installed on $site, run tests/e2e/run.sh $site first" >&2; exit 2; }

self="$(printf '%q' "$here/stress.sh")"
trap '"$here/stress.sh" "$site" on' EXIT # never leave the site without the plugin
python3 -I "$here/pages.py" "$site" stress | sql "$site"
if [[ "$site" == wordpress* ]]; then
    url="${base[$site]}/?pagename=conditions-stress"
else
    url="${base[$site]}/index.php?option=com_content&view=article&id=$(sql "$site" "SELECT id FROM #__content WHERE alias = 'conditions-stress'")"
fi
# The load is only worth something when switching really adds and removes the plugin.
"$here/stress.sh" "$site" off
sleep 3 # OPcache
check "$site plugin off: YOOtheme alone" shows "$(get "$(page_url "$site")")" "$(alone "$site")"
"$here/stress.sh" "$site" on
sleep 3
check "$site plugin on: conditions apply" shows "$(get "$(page_url "$site")")" "$healthy"
check "$site the page of the load test answers" has "$(get "$url")" status=200
[[ $failed == 0 ]] || finish "$site load"
"$stress" --container "$(compose ps -q "$site")" --url "$url" --off "$self $site off" --on "$self $site on"
