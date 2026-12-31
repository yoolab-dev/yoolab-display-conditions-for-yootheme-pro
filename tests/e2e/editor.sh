#!/usr/bin/env bash
# Drives the YOOtheme editor in a real browser on one site of the lab: adds an OR condition, saves, reloads and changes the
# element's type (editor.js). Run after render.sh, which installs the plugin and the items. A run in which Chrome lost a file
# of the lab to a change in this machine's network is repeated (browser.js).
#
# Usage: tests/e2e/editor.sh <a site of lib.sh>   needs playwright-cli (PLAYWRIGHT_CLI overrides its path)
#   SHOT_DIR=<folder>: keeps a screenshot of the end
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="$1"

# shellcheck disable=SC2329 # called by editor
layout() { # <source query name>
    printf '<!-- {"type":"layout","version":"5.0.60","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"headline","props":{"title_element":"h2"},"source":{"query":{"name":"%s","arguments":{"limit":100,"order":"title","order_direction":"ASC"}},"props":{"content":{"name":"title"},"_condition":{"name":"title","filters":{"condition":"~=","condition_value":"Team"}}}}}]}]}]}]} -->' "$1"
}
# shellcheck disable=SC2329 # called by editor
forget() { # the page of this test, also one that an earlier run left
    local old
    if [[ "$site" == wordpress* ]]; then
        mapfile -t old < <(wp post list --post_type=page --name=conditions --field=ID)
        [[ ${#old[@]} -eq 0 ]] || wp post delete "${old[@]}" --force >/dev/null
    else
        sql "$site" "DELETE FROM #__content WHERE alias = 'conditions'" # faults.sh counts the items of its own list
    fi
}
# shellcheck disable=SC2329 # called by unless_void
editor() { # every try starts with a new page
    local id url status=0
    forget
    if [[ "$site" == wordpress* ]]; then
        id="$(wp post create --post_type=page --post_status=publish --post_name=conditions --post_title=Conditions --post_content="$(layout posts.customPosts)" --porcelain)"
        url="${base[$site]}/?page_id=$id"
    else
        # This article is in its own list too; editor.js counts only the titles that render.sh created.
        id="$(sql "$site" "INSERT INTO #__content (title, alias, introtext, \`fulltext\`, state, catid, created, publish_up, modified, images, urls, attribs, metadata, metakey, metadesc, access, language)
            VALUES ('Conditions', 'conditions', '', '$(layout customArticles)', 1, 2, NOW(), NOW() - INTERVAL 1 DAY, NOW(), '{}', '{}', '{}', '{}', '', '', 1, '*'); SELECT LAST_INSERT_ID()")"
        url="${base[$site]}/index.php?option=com_content&view=article&id=$id&catid=2"
    fi
    in_browser "$site editor" editor.js "$(jq -nc --argjson login "$(login_form "$site")" --arg editor "$(customizer "$site" "$url")" --arg url "$url" '{login: $login, editor: $editor, publicUrl: $url}')" || status=$?
    forget
    return "$status"
}

browser_start 1500 1000
unless_void editor || true
finish "$site editor"
