#!/usr/bin/env bash
# Installs the built packages on the lab's three sites and renders the cases of render.php, with the plugin off
# (control) and on, then looks at a real page with a widget or module (pages.py). Leaves the plugin on and the page there.
# Start the lab first: tests/e2e/lab/setup.sh
#
# Usage: tests/e2e/render.sh [version]   (default 0.0.0-dev, as built by bin/build.sh all)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
version="${1:-0.0.0-dev}"
titles=('Team wins the cup' 'Team loses at home' 'First Team news' 'New stadium lights' 'New coach' 'Open day' 'Summer camp' 'Ticket prices')

render() { compose exec -T -u www-data -e CMS="$2" -e PLUGIN="$3" "$1" php -d error_log=/dev/null <"$root/tests/e2e/render.php"; } # <service> <cms> <on|off>

for cms in wordpress joomla; do
    [[ -f "$root/dist/$slug-$cms-$version.zip" ]] || { echo "e2e: build first: bin/build.sh all $version" >&2; exit 2; }
done

mapfile -t old < <(wp post list --post_type=post,page --post_status=any --field=ID)
[[ ${#old[@]} -eq 0 ]] || wp post delete "${old[@]}" --force >/dev/null
for title in "${titles[@]}"; do wp post create --post_title="$title" --post_status=publish >/dev/null; done
for site in joomla joomla54; do
    sql "$site" "DELETE FROM #__content"
    for title in "${titles[@]}"; do
        sql "$site" "INSERT INTO #__content (title, alias, introtext, \`fulltext\`, state, catid, created, publish_up, modified, images, urls, attribs, metadata, metakey, metadesc, access, language)
            VALUES ('$title', '$(tr 'A-Z ' 'a-z-' <<<"$title")', '', '', 1, 2, NOW(), NOW() - INTERVAL 1 DAY, NOW(), '{}', '{}', '{}', '{}', '', '', 1, '*')"
    done
done

for site in wordpress joomla joomla54; do
    cms="$([[ $site == wordpress ]] && echo wordpress || echo joomla)"
    install_zip "$site" "$root/dist/$slug-$cms-$version.zip"
    switch "$site" off
    render "$site" "$cms" off || failed=1
    python3 -I "$here/pages.py" "$site" | sql "$site"
    out="$(get "$(page_url "$site")")"
    check "$site page without the plugin: $(marks "$out")" shows "$out" "$off"
    switch "$site" on
    sql "$site" "DELETE FROM $([[ $site == wordpress ]] && echo "#__posts WHERE post_name" || echo "#__content WHERE alias") = 'conditions-lab'" # not one of the eight titles
    render "$site" "$cms" on || failed=1
    python3 -I "$here/pages.py" "$site" | sql "$site"
    out="$(get "$(page_url "$site")")"
    check "$site page: $(marks "$out")" shows "$out" "$healthy"
    check "$site page: no script or style of a hidden element" lacks "$out" leaflet
done
finish
