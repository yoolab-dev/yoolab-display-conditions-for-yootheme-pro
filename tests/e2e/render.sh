#!/usr/bin/env bash
# Installs the built package on one of the lab's sites and renders the cases of render.php, with the plugin off
# (control) and on, then looks at a real page with a widget or module (pages.py). Leaves the plugin on and the page there.
# PHP must report nothing about the plugin while the cases render; run.sh looks at the web server's log.
# Start the lab first: tests/e2e/lab/setup.sh
#
# Usage: tests/e2e/render.sh <a site of lib.sh> [version]   (default 0.0.0-dev, as built by bin/build.sh all)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="$1"
version="${2:-0.0.0-dev}"
titles=('Team wins the cup' 'Team loses at home' 'First Team news' 'New stadium lights' 'New coach' 'Open day' 'Summer camp' 'Ticket prices')

reported=/tmp/displayconditions-render.log # inside the container: what PHP says while it runs outside of the web server
render() { compose exec -T -u www-data -e CMS="$2" -e PLUGIN="$3" "$1" php -d log_errors=1 -d error_log="$reported" <"$root/tests/e2e/render.php"; } # <service> <cms> <on|off>

cms="$(cms "$site")"
zip="$root/dist/$slug-$cms-$version.zip"
[[ -f "$zip" ]] || { echo "e2e: build first: bin/build.sh all $version" >&2; exit 2; }

if [[ "$cms" == wordpress ]]; then
    mapfile -t old < <(wp post list --post_type=post,page --post_status=any --field=ID)
    [[ ${#old[@]} -eq 0 ]] || wp post delete "${old[@]}" --force >/dev/null
    for title in "${titles[@]}"; do wp post create --post_title="$title" --post_status=publish >/dev/null; done
else
    sql "$site" "DELETE FROM #__content"
    for title in "${titles[@]}"; do
        sql "$site" "INSERT INTO #__content (title, alias, introtext, \`fulltext\`, state, catid, created, publish_up, modified, images, urls, attribs, metadata, metakey, metadesc, access, language)
            VALUES ('$title', '$(tr 'A-Z ' 'a-z-' <<<"$title")', '', '', 1, 2, NOW(), NOW() - INTERVAL 1 DAY, NOW(), '{}', '{}', '{}', '{}', '', '', 1, '*')"
    done
fi

install_zip "$site" "$zip"
compose exec -T "$site" rm -f "$reported"
switch "$site" off
render "$site" "$cms" off || failed=1
python3 -I "$here/pages.py" "$site" | sql "$site"
out="$(get "$(page_url "$site")")"
check "$site page without the plugin: $(marks "$out")" shows "$out" "$(alone "$site")"
switch "$site" on
sql "$site" "DELETE FROM $([[ $cms == wordpress ]] && echo "#__posts WHERE post_name" || echo "#__content WHERE alias") = 'conditions-lab'" # not one of the eight titles
render "$site" "$cms" on || failed=1
said="$(compose exec -T "$site" cat "$reported")" # the lines of the cases that must leave one, at least
check "$site PHP's messages were kept" has "$said" 'Reading the field'
silent "$site" "while the cases render" "$said"
python3 -I "$here/pages.py" "$site" | sql "$site"
out="$(get "$(page_url "$site")")"
check "$site page: $(marks "$out")" shows "$out" "$healthy"
check "$site page: no script or style of a hidden element" lacks "$out" leaflet
finish "$site page"
