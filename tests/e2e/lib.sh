# shellcheck shell=bash disable=SC2034,SC2016
# Shared by render.sh, places.sh, faults.sh and upgrade.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-display-conditions-for-yootheme-pro
lab=displayconditions-hardening-lab
declare -A base=([wordpress]=http://localhost:8870 [joomla]=http://localhost:8871 [joomla54]=http://localhost:8872)
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54)
declare -A folder=([wordpress]="wp-content/plugins/$slug" [joomla]=plugins/system/displayconditions [joomla54]=plugins/system/displayconditions)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { docker exec -i "$lab-wp-cli-1" wp "$@" 2>/dev/null; } # stays on: a new container per command takes a second
prefix() { if [[ "$1" == wordpress ]]; then echo wp_; else compose exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;'; fi; }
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

page_url() { [[ "$1" == wordpress ]] && echo "${base[$1]}/?pagename=conditions-lab" || echo "${base[$1]}/index.php?option=com_content&view=article&id=$(sql "$1" "SELECT id FROM #__content WHERE alias = 'conditions-lab'")"; }
get() { curl -sL -w '\nstatus=%{http_code}' "$1"; }
# The marks of pages.py that the page shows, with how often: "AND-YES:1 …". Same order each time.
marks() { grep -oE '\b(PAGE|MODULE)-[A-Z-]+\b' <<<"$1" | LC_ALL=C sort | uniq -c | awk '{printf "%s%s:%s", (NR > 1 ? " " : ""), $2, $1}'; }
# What pages.py expects: healthy, closed (our conditions cannot be checked), off (YOOtheme alone)
healthy='MODULE-ALWAYS:1 MODULE-AND-YES:1 PAGE-ALWAYS:1 PAGE-AND-YES:1 PAGE-ITEM:5 PAGE-NATIVE-YES:1 PAGE-OR-YES:1'
closed='MODULE-ALWAYS:1 PAGE-ALWAYS:1 PAGE-NATIVE-YES:1'
off='MODULE-ALWAYS:1 MODULE-AND-NO:1 MODULE-AND-YES:1 PAGE-ALWAYS:1 PAGE-AND-NO:5 PAGE-AND-YES:1 PAGE-GONE:1 PAGE-ITEM:3 PAGE-NATIVE-YES:1'
shows() { # <html> <expected marks>: a whole page with exactly these elements, no fault visible and none of our names left in it
    has "$1" status=200 && has "$1" '</html>' && [ "$(marks "$1")" = "$2" ] && lacks "$1" 'Fatal error' && lacks "$1" 'injected fault' && lacks "$1" _yoolab_condition
}
install_zip() { # <site> <zip on this machine>, through the CMS's own installer
    if [[ "$1" == wordpress ]]; then
        compose cp "$2" wordpress:/var/www/html/displayconditions-test.zip >/dev/null 2>&1
        wp plugin install /var/www/html/displayconditions-test.zip --force --activate >/dev/null
        compose exec -T wordpress rm -f displayconditions-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n >/dev/null
    fi
}
switch() { # <site> <on|off>; Joomla in the database, because 5.4 has no extension:enable command
    if [[ "$1" == wordpress ]]; then
        wp plugin "$([[ $2 == on ]] && echo activate || echo deactivate)" "$slug" >/dev/null || true
    else
        sql "$1" "UPDATE #__extensions SET enabled = $([[ $2 == on ]] && echo 1 || echo 0) WHERE element = 'displayconditions' AND folder = 'system'"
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
