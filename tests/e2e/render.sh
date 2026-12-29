#!/usr/bin/env bash
# Installs the built packages on the lab's three sites and renders the cases of render.php, with the plugin off
# (control) and on. Start the lab first: tests/e2e/lab/setup.sh
#
# Usage: tests/e2e/run.sh [version]   (default 0.0.0-dev, as built by bin/build.sh all)
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
version="${1:-0.0.0-dev}"
slug=yoolab-display-conditions-for-yootheme-pro
titles=('Team wins the cup' 'Team loses at home' 'First Team news' 'New stadium lights' 'New coach' 'Open day' 'Summer camp' 'Ticket prices')

dc() { docker compose -f "$root/tests/e2e/lab/docker-compose.yml" --profile tools "$@"; }
wp() { dc run --rm -T wp-cli wp "$@" 2>/dev/null; }
sql() { dc exec -T db mariadb -uroot -plab-local "$1" -N -e "$2"; }
render() { dc exec -T -u www-data -e CMS="$2" -e PLUGIN="$3" "$1" php <"$root/tests/e2e/render.php"; } # <service> <cms> <on|off>

for cms in wordpress joomla; do
    [[ -f "$root/dist/$slug-$cms-$version.zip" ]] || { echo "e2e: build first: bin/build.sh all $version" >&2; exit 2; }
done
failed=0

mapfile -t old < <(wp post list --post_status=any --field=ID)
[[ ${#old[@]} -eq 0 ]] || wp post delete "${old[@]}" --force >/dev/null
for title in "${titles[@]}"; do wp post create --post_title="$title" --post_status=publish >/dev/null; done
wp plugin install "/dist/$slug-wordpress-$version.zip" --force >/dev/null
wp plugin deactivate "$slug" >/dev/null || true
render wordpress wordpress off || failed=1
wp plugin activate "$slug" >/dev/null
render wordpress wordpress on || failed=1

for site in joomla:joomla6 joomla54:joomla54; do
    service="${site%%:*}" db="${site##*:}"
    joomla() { dc exec -T -u www-data "$service" php cli/joomla.php "$@" -n; }
    prefix="$(dc exec -T "$service" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;')"
    sql "$db" "DELETE FROM ${prefix}content"
    for title in "${titles[@]}"; do
        sql "$db" "INSERT INTO ${prefix}content (title, alias, introtext, \`fulltext\`, state, catid, created, publish_up, modified, images, urls, attribs, metadata, metakey, metadesc, access, language)
            VALUES ('$title', '$(tr 'A-Z ' 'a-z-' <<<"$title")', '', '', 1, 2, NOW(), NOW() - INTERVAL 1 DAY, NOW(), '{}', '{}', '{}', '{}', '', '', 1, '*')"
    done
    dc cp "$root/dist/$slug-joomla-$version.zip" "$service:/var/www/html/tmp/plugin.zip" 2>/dev/null
    dc exec -T "$service" chown www-data:www-data tmp/plugin.zip
    joomla extension:install --path=tmp/plugin.zip >/dev/null || { echo "e2e: installing on $service failed" >&2; exit 1; }
    dc exec -T "$service" rm -f tmp/plugin.zip
    # Straight in the database: Joomla 5.4 has no extension:enable command.
    enable() { sql "$db" "UPDATE ${prefix}extensions SET enabled = $1 WHERE element = 'displayconditions' AND folder = 'system'"; }
    enable 0
    render "$service" joomla off || failed=1
    enable 1
    render "$service" joomla on || failed=1
done
exit "$failed"
