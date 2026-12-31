# shellcheck shell=bash disable=SC2034,SC2016
# Shared by the scripts of this folder. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-display-conditions-for-yootheme-pro
lab=displayconditions-hardening-lab
# A name that starts with "wordpress" is a WordPress site, any other a Joomla site. The last two run the newest PHP.
all_sites="wordpress joomla joomla54 wordpress-php86 joomla-php85"
declare -A base=([wordpress]=http://localhost:8870 [joomla]=http://localhost:8871 [joomla54]=http://localhost:8872
    [wordpress-php86]=http://localhost:8873 [joomla-php85]=http://localhost:8874)
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54 [wordpress-php86]=wordpress86 [joomla-php85]=joomla85)
axe="$root/node_modules/axe-core/axe.min.js" # npm ci
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
cms() { if [[ "$1" == wordpress* ]]; then echo wordpress; else echo joomla; fi; } # <site>
folder() { if [[ "$1" == wordpress* ]]; then echo "wp-content/plugins/$slug"; else echo plugins/system/displayconditions; fi; } # <site>: where the plugin is
wp() { wp_on "${site:-wordpress}" "$@"; } # on the site the script works on
wp_on() { docker exec -i "$lab-wp-cli${1#wordpress}-1" wp "${@:2}" 2>/dev/null; } # <site> <arguments>; wp-cli stays on: a new container per command takes a second
prefix() { if [[ "$1" == wordpress* ]]; then echo wp_; else compose exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;'; fi; }
sql() { # <site> [statement]: the statement, or stdin; #__ is the site's prefix
    local statement="${2-}"
    [[ $# -gt 1 ]] || statement="$(cat)"
    compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N <<<"${statement//#__/$(prefix "$1")}"
}
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "$1: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

page_url() { [[ "$1" == wordpress* ]] && echo "${base[$1]}/?pagename=conditions-lab" || echo "${base[$1]}/index.php?option=com_content&view=article&id=$(sql "$1" "SELECT id FROM #__content WHERE alias = 'conditions-lab'")"; }
get() { curl -sL -w '\nstatus=%{http_code}' "$1"; }
# The marks of pages.py that the page shows, with how often: "AND-YES:1 …". Same order each time.
marks() { grep -oE '\b(PAGE|MODULE)-[A-Z-]+\b' <<<"$1" | LC_ALL=C sort | uniq -c | awk '{printf "%s%s:%s", (NR > 1 ? " " : ""), $2, $1}'; }
# What pages.py expects: healthy, closed (our conditions cannot be checked), off (YOOtheme alone)
healthy='MODULE-ALWAYS:1 MODULE-AND-YES:1 PAGE-ALWAYS:1 PAGE-AND-YES:1 PAGE-ITEM:5 PAGE-NATIVE-YES:1 PAGE-OR-YES:1'
closed='MODULE-ALWAYS:1 PAGE-ALWAYS:1 PAGE-NATIVE-YES:1'
off='MODULE-ALWAYS:1 MODULE-AND-NO:1 MODULE-AND-YES:1 PAGE-ALWAYS:1 PAGE-AND-NO:5 PAGE-AND-YES:1 PAGE-GONE:1 PAGE-ITEM:3 PAGE-NATIVE-YES:1'
# The WordPress site on the newest PHP has WP_DEBUG on, and with it YOOtheme refuses the whole query of an element that asks for a
# field that is gone: the element is hidden before the plugin has to decide, and nothing about it is in the log.
debugs() { [[ "$1" == wordpress-php86 ]]; } # <site>
alone() { if debugs "$1"; then echo "${off/ PAGE-GONE:1/}"; else echo "$off"; fi; } # <site>: what YOOtheme alone shows
shows() { # <html> <expected marks>: a whole page with exactly these elements, no fault visible and none of our names left in it
    has "$1" status=200 && has "$1" '</html>' && [ "$(marks "$1")" = "$2" ] && lacks "$1" 'Fatal error' && lacks "$1" 'injected fault' && lacks "$1" _yoolab_condition
}
install_zip() { # <site> <zip on this machine>, through the CMS's own installer; $said is what the installer answered
    said=
    if [[ "$1" == wordpress* ]]; then
        compose cp "$2" "$1:/var/www/html/displayconditions-test.zip" >/dev/null 2>&1
        said="$(docker exec -i "$lab-wp-cli${1#wordpress}-1" wp plugin install /var/www/html/displayconditions-test.zip --force --activate 2>&1)"
        compose exec -T "$1" rm -f displayconditions-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        said="$(compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n 2>&1)"
    fi
}
switch() { # <site> <on|off>; Joomla in the database, because 5.4 has no extension:enable command
    if [[ "$1" == wordpress* ]]; then
        wp_on "$1" plugin "$([[ $2 == on ]] && echo activate || echo deactivate)" "$slug" >/dev/null || true
    else
        sql "$1" "UPDATE #__extensions SET enabled = $([[ $2 == on ]] && echo 1 || echo 0) WHERE element = 'displayconditions' AND folder = 'system'"
    fi
}
runs() { # <site>: the versions under test, for the record of a run
    if [[ "$1" == wordpress* ]]; then
        echo "$1: WordPress $(wp_on "$1" core version), YOOtheme Pro $(wp_on "$1" theme get yootheme --field=version), PHP $(compose exec -T "$1" php -r 'echo PHP_VERSION;')"
    else
        # shellcheck disable=SC2016 # PHP code
        compose exec -T "$1" php -r 'define("_JEXEC", 1); require "libraries/src/Version.php";
            echo $argv[1], ": Joomla ", (new Joomla\CMS\Version())->getShortVersion(), ", YOOtheme Pro ", simplexml_load_file("templates/yootheme/templateDetails.xml")->version, ", PHP ", PHP_VERSION, "\n";' "$1"
    fi
}
log_mark() { # <site>: writes a line of its own into the site's log, and prints it
    local line="e2e-$EPOCHSECONDS-$RANDOM$RANDOM$RANDOM"
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c 'echo "$1" >/proc/1/fd/2' sh "$line"
    echo "$line"
}
log_since() { # <site> <that line>: what the web server and PHP logged after it. Docker collects the output with a delay: a second line, written now, shows that nothing is missing
    local end from="${2#e2e-}" text
    end="$(log_mark "$1")"
    for _ in $(seq 200); do
        if text="$(docker logs --since "${from%%-*}" "$lab-$1-1" 2>&1 | awk -v from="$2" -v to="$end" \
            'index($0, to) { end = 1 } start && !end { print } index($0, from) { start = 1 } END { exit !(start && end) }')"; then
            echo "$text"
            return
        fi
        sleep 0.05
    done
    echo "FAIL $1: the log does not show the lines written into it" >&2
    return 1
}
silent() { # <site> <when> <what PHP logged meanwhile> [kinds]: nothing in it is about this plugin (its files, its name).
    # Counted: every kind, or only those named. What PHP says about other code is printed as a note. Only the sites on the
    # newest PHP report everything; the others keep their images' list, without notices and deprecations.
    local said ours kinds="${4:-Deprecated|Notice|Warning|Fatal error|Parse error|Recoverable fatal error}" plugin='display-?conditions'
    said="$({ grep -oE 'PHP (Deprecated|Notice|Warning|Fatal error|Parse error|Recoverable fatal error):.*' || true; } <<<"$3" | sed -E 's/, referer: .*//' | sort | uniq -c | sort -rn)"
    ours="$({ grep -iE "$plugin" || true; } <<<"$said" | { grep -E "PHP ($kinds):" || true; })"
    { grep -viE "$plugin" || true; } <<<"$said" | sed -E "/^\$/d; s/^ *([0-9]+) /note $1 $2, PHP about other code, \\1 times: /"
    check "$1 $2: PHP reports nothing about the plugin" [ -z "$ours" ]
    [[ -z "$ours" ]] || sed -E 's/^ *([0-9]+) /    \1 times: /' <<<"$ours"
}
look_at_files() { # <site> <always|usual>: PHP looks at changed files every 2 s; a script that changes them all the time lets it look at every request.
    # Everything else runs with that default, as real sites do: it counts in the load test and in an update.
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c '
        old="$(cat /proc/1/task/1/children)" ini=/usr/local/etc/php/conf.d/zz-e2e.ini
        if [ "$1" = always ]; then echo opcache.revalidate_freq=0 >"$ini"; else rm -f "$ini"; fi
        apache2ctl graceful 2>/dev/null
        for process in $old; do # done when the last process with the old setting is gone
            n=0
            while [ -d "/proc/$process" ] && [ "$n" -lt 200 ]; do n=$((n + 1)); sleep 0.05; done
        done' sh "$2"
}
side_by_side() { # <script> <sites...>: one job per site, each with its own container, database and browser; the output comes site by site
    local script="$1" out site status=0
    local -A jobs=()
    shift
    out="$(mktemp -d)"
    # Cut off: stops every process of each job, then waits until the site is cleaned up.
    trap 'kill -- "${jobs[@]/#/-}" 2>/dev/null; while kill -0 -- "${jobs[@]/#/-}" 2>/dev/null; do sleep 0.2; done; exit 1' INT TERM
    for site in "$@"; do
        setsid "$script" "$site" </dev/null >"$out/$site" 2>&1 &
        jobs[$site]=$!
    done
    for site in "$@"; do
        wait "${jobs[$site]}" || status=1
        cat "$out/$site"
    done
    rm -rf "${out:?}"
    return "$status"
}

# --- The browser: one session per script. PLAYWRIGHT_CLI is the playwright-cli to use, or its stand-in for Firefox and WebKit.
cli="${PLAYWRIGHT_CLI:-playwright-cli}"
browser_start() { # <width> <height>; the browser, not in a window, and $work are gone when the script ends
    session="display-conditions-$$" # its own, so the sites can be tested at the same time
    work="$(mktemp -d)"
    mkdir "$work/.playwright" # its own workspace: other projects' browser sessions stay out of reach
    cp "$axe" "$work/"        # a page reads files under this folder only
    trap '(cd "$work" && "$cli" -s="$session" close >/dev/null 2>&1) || true; rm -rf "${work:?}"' EXIT
    (cd "$work" && "$cli" -s="$session" open about:blank && "$cli" -s="$session" resize "$1" "$2") >/dev/null
}
in_browser() { # <label> <script of this folder> <its settings as JSON>: tells what the script checked. Status 75: void, see browser.js
    local out answer
    CONFIG="$3" python3 -Ic 'import os, sys
around, script = (open(path).read() for path in sys.argv[1:])
sys.stdout.write(around.replace("__SCRIPT__", script.strip()).replace("__CONFIG__", os.environ["CONFIG"]))' "$here/browser.js" "$here/$2" >"$work/$2"
    out="$(cd "$work" && "$cli" -s="$session" --raw run-code --filename="$2" 2>&1)" || true
    [[ -z "${SHOT_DIR:-}" ]] || (cd "$work" && "$cli" -s="$session" screenshot --filename="$SHOT_DIR/${1//[^A-Za-z0-9]/-}.png" >/dev/null 2>&1) || true
    if grep -qE 'NETWORK CHANGED: Chrome dropped [0-9]+' <<<"$out"; then # with the number: an error can repeat the code too
        echo "$1: void, run again. $(grep -m1 -oE 'Chrome dropped [0-9]+ [^"]*' <<<"$out" | cut -c1-200)"
        return 75
    fi
    # A string with JSON in it: {"results": [{"name", "pass", "detail"}], "notes": []}
    if ! answer="$(jq -ec 'fromjson | select(.results | length > 0)' <<<"$out" 2>/dev/null)"; then
        echo "FAIL $1: $({ grep -m1 -A6 -E 'Error|FAIL' <<<"$out" || echo "no answer: $out"; } | cut -c1-400)"
        failed=1
        return 1
    fi
    jq -r --arg label "$1" '(.notes[] | "note \($label): \(.)"), (.results[] | select(.pass | not) | "FAIL \($label): \(.name) \(.detail)")' <<<"$answer"
    passed=$((passed + $(jq '[.results[] | select(.pass)] | length' <<<"$answer")))
    jq -e 'all(.results[]; .pass)' <<<"$answer" >/dev/null || { failed=1; return 1; }
}
unless_void() { # <command...>: once more while it answers 75, three times at most
    local try status
    for try in 1 2 3; do
        status=0
        "$@" || status=$?
        [[ $status == 75 ]] || return "$status"
    done
    echo "FAIL $site: void three times: too many containers start and stop on this machine"
    failed=1
    return 1
}
login_form() { # <site>: where an administrator signs in, for signIn in browser.js
    if [[ "$1" == wordpress* ]]; then
        jq -nc --arg base "${base[$1]}" '{url: "\($base)/wp-login.php", user: "#user_login", password: "#user_pass", submit: "#wp-submit"}'
    else
        jq -nc --arg base "${base[$1]}" '{url: "\($base)/administrator/", user: "#mod-login-username", password: "#mod-login-password", submit: "#btn-login-submit"}'
    fi
}
customizer() { # <site> <address of a page>: YOOtheme's editor with that page in it
    local style
    if [[ "$1" == wordpress* ]]; then
        echo "${base[$1]}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&site=$(jq -rn --arg u "$2" '$u|@uri')"
    else
        sql "$1" "UPDATE #__guidedtours SET published = 0" # the welcome tour redirects out of the editor
        style="$(sql "$1" "SELECT id FROM #__template_styles WHERE template = 'yootheme' AND home = '1'")"
        echo "${base[$1]}/administrator/index.php?option=com_ajax&templateStyle=$style&p=customizer&format=html&site=$(jq -rn --arg u "$2" '$u|@uri')"
    fi
}
