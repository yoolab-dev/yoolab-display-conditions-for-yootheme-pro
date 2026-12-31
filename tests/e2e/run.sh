#!/usr/bin/env bash
# Everything against real sites: installs the built packages on the lab's five sites and compares what they show with the
# plugin off and on (render.sh), sets conditions in the editor with a browser (editor.sh), then looks at a page with shown
# and hidden elements and at the plugin's fields in the editor with the keyboard and axe-core (a11y.sh; axe-core comes with
# `npm ci`). In Chrome also what does not depend on the browser: the plugin's own faults (faults.sh). PHP must report
# nothing about the plugin meanwhile; on the two sites with the newest PHP that includes deprecations and notices.
# Start the lab first: tests/e2e/lab/setup.sh
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/run.sh [all|"<site> <site>..."]   (several sites: at the same time)
#   Sites: wordpress joomla joomla54 wordpress-php86 joomla-php85
# PLAYWRIGHT_CLI must drive that browser; for Firefox and WebKit "gate.sh record" sets it.
# VERSION=0.2.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="$all_sites"
browser="${BROWSER:-chrome}"
if [[ "$browser" != chrome && -z "${PLAYWRIGHT_CLI:-}" ]]; then
    echo "run: BROWSER=$browser needs PLAYWRIGHT_CLI, or this would test Chrome again" >&2
    exit 2
fi
[[ -f "$axe" ]] || { echo "run: $axe is missing, run: npm ci" >&2; exit 2; }
[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all 0.0.0-dev >/dev/null
export VERSION="${VERSION:-0.0.0-dev}"
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    side_by_side "$here/run.sh" $sites
    exit
fi
site="$sites"
[[ -n "${base[$site]:-}" ]] || { echo "run: unknown site '$site', the lab has $all_sites" >&2; exit 2; }
runs "$site"
since="$(log_mark "$site")"
"$here/render.sh" "$site" "$VERSION" || failed=1
"$here/editor.sh" "$site" || failed=1
"$here/a11y.sh" "$site" || failed=1
if [[ "$browser" == chrome ]]; then "$here/faults.sh" "$site" || failed=1; fi
logged="$(log_since "$site" "$since")" # on its own: when it fails, the run stops here
silent "$site" "in all of it" "$logged"
finish "$site, PHP's messages"
