#!/usr/bin/env bash
# Drives the YOOtheme editor in a real browser on WordPress, Joomla 6 and Joomla 5.4: adds an OR condition, saves, reloads and
# changes the element's type. Run after run.sh, which installs the plugin and the items.
#
# Usage: tests/e2e/editor.sh [wordpress|joomla|joomla54|all]   needs playwright-cli (PLAYWRIGHT_CLI overrides its path)
set -euo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
work="$(mktemp -d)"
mkdir "$work/.playwright" # its own workspace: other projects' browser sessions stay out of reach
trap '(cd "$work" && "$cli" -s=display-conditions close >/dev/null 2>&1) || true; rm -rf "$work"' EXIT

dc() { "$here/lab/compose.sh" "$@"; }
sql() { dc exec -T db mariadb -uroot -plab-local "$1" -N -e "$2"; }

layout() { # <source query name>
    printf '<!-- {"type":"layout","version":"5.0.60","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"headline","props":{"title_element":"h2"},"source":{"query":{"name":"%s","arguments":{"limit":100,"order":"title","order_direction":"ASC"}},"props":{"content":{"name":"title"},"_condition":{"name":"title","filters":{"condition":"~=","condition_value":"Team"}}}}}]}]}]}]} -->' "$1"
}

run() { # <cms> <config json>
    local out
    CONFIG="$2" python3 -Ic 'import os,sys; sys.stdout.write(open(sys.argv[1]).read().split("\n",1)[1].replace("__CONFIG__", os.environ["CONFIG"]))' "$here/editor.js" >"$work/$1.js"
    out="$(cd "$work" && "$cli" -s=display-conditions open --headed about:blank >/dev/null && "$cli" -s=display-conditions resize 1500 1000 >/dev/null \
        && "$cli" -s=display-conditions run-code --filename="$1.js" 2>&1; "$cli" -s=display-conditions screenshot --filename="${SHOT_DIR:-$work}/$1.png" >/dev/null 2>&1; "$cli" -s=display-conditions close >/dev/null 2>&1 || true)"
    if grep -q 'no JavaScript errors' <<<"$(sed -n '/### Result/,/### Ran/p' <<<"$out")"; then
        echo "$1 editor: ok"
        sed -n '/### Result/,/### Ran/p' <<<"$out" | grep -oE '"[^"]([^"\\]|\\.)*"' | sed 's/^/  /'
    else
        echo "$1 editor: FAIL"
        grep -m3 -A8 -E 'Error|FAIL' <<<"$out" | cut -c1-300
        return 1
    fi
}

target="${1:-all}"
[[ "$target" =~ ^(wordpress|joomla|joomla54|all)$ ]] || { echo "editor: unknown target '$target'" >&2; exit 2; }
failed=0
if [[ "$target" == wordpress || "$target" == all ]]; then
    wp() { dc run --rm -T wp-cli wp "$@" 2>/dev/null; }
    mapfile -t old < <(wp post list --post_type=page --name=conditions --field=ID)
    [[ ${#old[@]} -eq 0 ]] || wp post delete "${old[@]}" --force >/dev/null
    id="$(wp post create --post_type=page --post_status=publish --post_name=conditions --post_title=Conditions --post_content="$(layout posts.customPosts)" --porcelain)"
    url="http://localhost:8870/?page_id=$id"
    run wordpress "{\"login\":{\"url\":\"http://localhost:8870/wp-login.php\",\"user\":\"#user_login\",\"password\":\"#user_pass\",\"submit\":\"#wp-submit\"},
        \"editor\":\"http://localhost:8870/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&site=$(jq -rn --arg u "$url" '$u|@uri')\",\"publicUrl\":\"$url\"}" || failed=1
fi
joomla() { # <service and result name> <database> <port>
    local prefix id style url
    prefix="$(dc exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;')"
    sql "$2" "UPDATE ${prefix}guidedtours SET published = 0" # the welcome tour redirects out of the editor
    sql "$2" "DELETE FROM ${prefix}content WHERE alias = 'conditions'"
    # This article is in its own list too; editor.js counts only the titles that run.sh created.
    id="$(sql "$2" "INSERT INTO ${prefix}content (title, alias, introtext, \`fulltext\`, state, catid, created, publish_up, modified, images, urls, attribs, metadata, metakey, metadesc, access, language)
        VALUES ('Conditions', 'conditions', '', '$(layout customArticles)', 1, 2, NOW(), NOW() - INTERVAL 1 DAY, NOW(), '{}', '{}', '{}', '{}', '', '', 1, '*'); SELECT LAST_INSERT_ID()")"
    style="$(sql "$2" "SELECT id FROM ${prefix}template_styles WHERE template = 'yootheme' AND home = '1'")"
    url="http://localhost:$3/index.php?option=com_content&view=article&id=$id&catid=2"
    run "$1" "{\"login\":{\"url\":\"http://localhost:$3/administrator/\",\"user\":\"#mod-login-username\",\"password\":\"#mod-login-password\",\"submit\":\"#btn-login-submit\"},
        \"editor\":\"http://localhost:$3/administrator/index.php?option=com_ajax&templateStyle=$style&p=customizer&format=html&site=$(jq -rn --arg u "$url" '$u|@uri')\",\"publicUrl\":\"$url\"}" || failed=1
    sql "$2" "DELETE FROM ${prefix}content WHERE alias = 'conditions'" # faults.sh counts the items of its own list
}
[[ "$target" != joomla && "$target" != all ]] || joomla joomla joomla6 8871
[[ "$target" != joomla54 && "$target" != all ]] || joomla joomla54 joomla54 8872
exit "$failed"
