# shellcheck shell=bash disable=SC2034,SC2016
# Shared by render.sh, places.sh, faults.sh and upgrade.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-display-conditions-for-yootheme-pro
declare -A base=([wordpress]=http://localhost:8870 [joomla]=http://localhost:8871 [joomla54]=http://localhost:8872)
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54)
declare -A folder=([wordpress]="wp-content/plugins/$slug" [joomla]=plugins/system/displayconditions [joomla54]=plugins/system/displayconditions)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { compose run --rm -T wp-cli wp "$@" 2>/dev/null; }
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
finish() { echo "checks: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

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
log_since() { compose logs --since "$2" "$1" 2>&1; } # <site> <time>: the web server's and PHP's log
now() { date -u +%FT%TZ; }
