#!/usr/bin/env bash
# Drives the YOOtheme editor in a real browser on WordPress, Joomla 6 and Joomla 5.4: adds an OR condition, saves, reloads and
# changes the element's type. Run after run.sh, which installs the plugin and the items.
#
# Usage: tests/e2e/editor.sh [wordpress|joomla|joomla54|all]   needs playwright-cli (PLAYWRIGHT_CLI overrides its path)
set -euo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cli="${PLAYWRIGHT_CLI:-playwright-cli}"
session="display-conditions-$$" # its own, so the sites can be tested at the same time
work="$(mktemp -d)"
mkdir "$work/.playwright" # its own workspace: other projects' browser sessions stay out of reach
trap '(cd "$work" && "$cli" -s="$session" close >/dev/null 2>&1) || true; rm -rf "$work"' EXIT

dc() { "$here/lab/compose.sh" "$@"; }
sql() { dc exec -T db mariadb -uroot -plab-local "$1" -N -e "$2"; }

layout() { # <source query name>
    printf '<!-- {"type":"layout","version":"5.0.60","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"headline","props":{"title_element":"h2"},"source":{"query":{"name":"%s","arguments":{"limit":100,"order":"title","order_direction":"ASC"}},"props":{"content":{"name":"title"},"_condition":{"name":"title","filters":{"condition":"~=","condition_value":"Team"}}}}}]}]}]}]} -->' "$1"
}

# Chrome gives up every request that still waits for a connection (net::ERR_NETWORK_CHANGED) when a network address appears or
# disappears on this machine, and one does whenever any Docker container starts or stops. An editor that lost a file of the lab
# this way proves nothing, pass or fail: that run is void and is repeated. No other failure is repeated.
watched() { # the test on stdin; prints it wrapped, so that a void run ends in "NETWORK CHANGED"
    cat <<'JS'
async page => {
  const dropped = [];
  page.context().on('requestfailed', request => {
    if (request.failure()?.errorText === 'net::ERR_NETWORK_CHANGED' && request.url().startsWith('http://localhost:')) dropped.push(request.url());
  });
  const test =
JS
    cat
    cat <<'JS'
  ;
  let result, error;
  try { result = await test(page); } catch (thrown) { error = thrown; }
  if (dropped.length) throw new Error(`NETWORK CHANGED: Chrome dropped ${dropped.length} requests, the first ${dropped[0]}`);
  if (error) throw error;
  return result;
}
JS
}

run() { # <cms> <config json>; status 75: void, see watched
    local out
    CONFIG="$2" python3 -Ic 'import os,sys; sys.stdout.write(open(sys.argv[1]).read().split("\n",1)[1].replace("__CONFIG__", os.environ["CONFIG"]))' "$here/editor.js" | watched >"$work/$1.js"
    out="$(cd "$work" && "$cli" -s="$session" open --headed about:blank >/dev/null && "$cli" -s="$session" resize 1500 1000 >/dev/null \
        && "$cli" -s="$session" run-code --filename="$1.js" 2>&1; "$cli" -s="$session" screenshot --filename="${SHOT_DIR:-$work}/$1.png" >/dev/null 2>&1; "$cli" -s="$session" close >/dev/null 2>&1 || true)"
    if grep -qE 'NETWORK CHANGED: Chrome dropped [0-9]+' <<<"$out"; then # with the number: the output repeats the code too
        echo "$1 editor: void, run again. $(grep -m1 -oE 'Chrome dropped [0-9]+ [^"]*' <<<"$out" | cut -c1-200)"
        return 75
    fi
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
wp() { dc exec -T wp-cli wp "$@" 2>/dev/null; }
wordpress() {
    local id old url
    mapfile -t old < <(wp post list --post_type=page --name=conditions --field=ID)
    [[ ${#old[@]} -eq 0 ]] || wp post delete "${old[@]}" --force >/dev/null
    id="$(wp post create --post_type=page --post_status=publish --post_name=conditions --post_title=Conditions --post_content="$(layout posts.customPosts)" --porcelain)"
    url="http://localhost:8870/?page_id=$id"
    run wordpress "{\"login\":{\"url\":\"http://localhost:8870/wp-login.php\",\"user\":\"#user_login\",\"password\":\"#user_pass\",\"submit\":\"#wp-submit\"},
        \"editor\":\"http://localhost:8870/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&site=$(jq -rn --arg u "$url" '$u|@uri')\",\"publicUrl\":\"$url\"}"
}
joomla() { # <service and result name> <database> <port>
    local prefix id status=0 style url
    prefix="$(dc exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;')"
    sql "$2" "UPDATE ${prefix}guidedtours SET published = 0" # the welcome tour redirects out of the editor
    sql "$2" "DELETE FROM ${prefix}content WHERE alias = 'conditions'"
    # This article is in its own list too; editor.js counts only the titles that run.sh created.
    id="$(sql "$2" "INSERT INTO ${prefix}content (title, alias, introtext, \`fulltext\`, state, catid, created, publish_up, modified, images, urls, attribs, metadata, metakey, metadesc, access, language)
        VALUES ('Conditions', 'conditions', '', '$(layout customArticles)', 1, 2, NOW(), NOW() - INTERVAL 1 DAY, NOW(), '{}', '{}', '{}', '{}', '', '', 1, '*'); SELECT LAST_INSERT_ID()")"
    style="$(sql "$2" "SELECT id FROM ${prefix}template_styles WHERE template = 'yootheme' AND home = '1'")"
    url="http://localhost:$3/index.php?option=com_content&view=article&id=$id&catid=2"
    run "$1" "{\"login\":{\"url\":\"http://localhost:$3/administrator/\",\"user\":\"#mod-login-username\",\"password\":\"#mod-login-password\",\"submit\":\"#btn-login-submit\"},
        \"editor\":\"http://localhost:$3/administrator/index.php?option=com_ajax&templateStyle=$style&p=customizer&format=html&site=$(jq -rn --arg u "$url" '$u|@uri')\",\"publicUrl\":\"$url\"}" || status=$?
    sql "$2" "DELETE FROM ${prefix}content WHERE alias = 'conditions'" # faults.sh counts the items of its own list
    return "$status"
}
for site in wordpress joomla joomla54; do
    [[ "$target" == "$site" || "$target" == all ]] || continue
    for try in 1 2 3; do
        status=0
        case "$site" in
            wordpress) wordpress || status=$? ;;
            joomla) joomla joomla joomla6 8871 || status=$? ;;
            joomla54) joomla joomla54 joomla54 8872 || status=$? ;;
        esac
        [[ $status == 75 && $try != 3 ]] || break # 75: void, see watched
    done
    [[ $status != 75 ]] || echo "$site editor: FAIL, void three times: too many containers start and stop on this machine"
    [[ $status == 0 ]] || failed=1
done
exit "$failed"
