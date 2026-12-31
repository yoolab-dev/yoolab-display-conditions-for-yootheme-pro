#!/usr/bin/env bash
# What a visitor sees when the plugin breaks: the page, without the elements whose conditions nobody could check, and one
# log line for the owner. Each fault is thrown at the start of one of the plugin's own functions, or a file is missing or cut
# short, in the lab's copy. All of it is undone again, also when the script stops.
#
# Usage: tests/e2e/faults.sh <a site of lib.sh>   (after render.sh, which installs the plugin and the page)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="$1"
plugin="$(folder "$site")"
core=modules/displayconditions
url="$(page_url "$site")"

repair() { # puts every changed or hidden file back
    compose exec -T "$site" sh -c "find $plugin -depth -name '*.fault' | while read -r f; do rm -rf \"\${f%.fault}\"; mv \"\$f\" \"\${f%.fault}\"; done"
}
trap 'repair || true; look_at_files "$site" usual' EXIT
inject() { # <file> <function>
    # shellcheck disable=SC2016 # PHP code
    compose exec -T "$site" php -r '
        [, $file, $function] = $argv;
        $code = preg_replace("/(function {$function}\([^{;]*\{)/", "$1 throw new \\Error(\"injected fault\");", $old = file_get_contents($file), 1, $n);
        $n === 1 || exit(1);
        rename($file, "$file.fault"); file_put_contents($file, $code);' "$plugin/$1" "$2"
}
hide() { compose exec -T "$site" mv "$plugin/$1" "$plugin/$1.fault"; }
cut_short() { compose exec -T "$site" sh -c "mv '$plugin/$1' '$plugin/$1.fault' && head -c \$((\$(wc -c <'$plugin/$1.fault') / 2)) '$plugin/$1.fault' >'$plugin/$1'"; }
expect() { # <name> <marks> [text in the log]: one page view, its elements and its log
    local out log since
    since="$(log_mark "$site")"
    out="$(get "$url")"
    check "$site $1: $(marks "$out")" shows "$out" "$2"
    log="$(log_since "$site" "$since")"
    check "$site $1: no fatal error" lacks "$log" 'PHP Fatal'
    [[ -z "${3:-}" ]] || check "$site $1: the log names it" has "$log" "$3"
}

look_at_files "$site" always
expect healthy "$healthy" "$(debugs "$site" || echo 'no field')"
while read -r file function stays; do
    inject "$core/src/$file.php" "$function" || { check "$site $file::$function exists" false; continue; }
    expect "fault in $file::$function" "${!stays}" '"event":"failed"'
    repair
done <<'FAULTS'
ConditionTransform preload closed
ConditionTransform active closed
ConditionTransform valid closed
ConditionTransform prerender closed
ConditionTransform problem closed
EditorFields register healthy
EditorFields fieldset healthy
FAULTS

mapfile -t files < <(cd "$root" && find "$core" -name '*.php' | sort)
[[ "$site" == wordpress* ]] || files+=(src/Extension/DisplayConditions.php)
for file in "${files[@]}" modules; do # an update that stopped halfway
    hide "$file"
    expect "without $file" "$closed" '"where":"boot"'
    [[ "$site" != wordpress* ]] || check "$site without $file: the owner is told" has "$(wp --user=admin eval 'do_action("admin_notices");')" 'could not start'
    repair
done
for file in "${files[@]}"; do
    cut_short "$file"
    expect "with half of $file" "$closed" '"event":"failed"'
    repair
done
expect repaired "$healthy"
finish "$site faults"
