#!/usr/bin/env bash
# What a visitor sees when the plugin breaks: the page with its list, and one log line for the owner. Each fault is
# thrown at the start of one of the plugin's own functions, or a file is missing or cut short, in the lab's copy. All of it
# is undone again, also when the script stops.
#
# Usage: tests/e2e/faults.sh <site>   (after pages.py, which installs the plugin and the pages)
# On the two sites with the newest PHP a deprecation in the plugin fails this too, also on a path only a fault reaches.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="$1"
[[ -n "${base[$site]:-}" ]] || { echo "faults: unknown site '$site' ($all_sites)" >&2; exit 2; }
plugin="$(folder "$site")"
adapter="modules/filterloadmore-$(cms "$site")"
lists="$adapter/src/$([[ $site == wordpress* ]] && echo PostLists || echo ArticleLists).php"
filtered="$(page_url "$site" main)&yl_events_category=$(choice "$site")"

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
page() { curl -s -w '\nstatus=%{http_code}' "$1"; }
# shellcheck disable=SC2329 # called through check
served() { has "$1" status=200 && has "$1" '</html>' && [ "$(items "$1")" = 3 ] && lacks "$1" 'Fatal error' && lacks "$1" 'injected fault'; }

look_at_files "$site" always
start="$(log_mark "$site")"
check "$site healthy: list and controls" served "$(page "$filtered")"
check "$site healthy: filtered" has "$(page "$filtered")" '3 of 10'
silent "$site" healthy "$start"

# file, function, what stays: "list" (YOOtheme's own list, no controls) or a text that proves what still works
faults=(
    'modules/filterloadmore/src/Lists.php prerender list'
    'modules/filterloadmore/src/Lists.php rendered 3 of 10'
    'modules/filterloadmore/src/Lists.php get list'
    'modules/filterloadmore/src/Assets.php add 3 of 10'
    'modules/filterloadmore/src/Request.php current list'
    'modules/filterloadmore/src/Request.php isFiltered 3 of 10'
    'modules/filterloadmore/src/OrderFields.php chosen list'
    'modules/filterloadmore/src/OrderFields.php config 3 of 10'
    "$lists prepare list"
    "$lists accept list"
    "$lists choices 3 of 10"
)
if [[ "$site" == wordpress* ]]; then
    faults+=("$adapter/src/PostLists.php start list" "$adapter/src/PostLists.php order 3 of 10" "$adapter/src/PostLists.php found list" "$adapter/src/PostOrder.php field list")
else
    faults+=("$adapter/src/ArticleLists.php getItems list" "$adapter/src/ArticleLists.php filter list" "$adapter/src/Articles.php __construct list")
fi
for fault in "${faults[@]}"; do
    read -r file function stays <<<"$fault"
    name="$site fault in $(basename "$file" .php)::$function"
    since="$(log_mark "$site")"
    inject "$file" "$function" || { check "$name: the function exists" false; continue; }
    out="$(page "$filtered")"
    check "$name: the page has its list" served "$out"
    if [[ "$stays" == list ]]; then check "$name: no controls" lacks "$(main_part "$out")" data-yoolab-list; else check "$name: the rest works" has "$out" "$stays"; fi
    log="$(log_since "$site" "$since")"
    check "$name: the log names it" has "$log" '"event":"failed"'
    check "$name: no fatal error" lacks "$log" 'PHP Fatal'
    repair
done

gone() { # <what happened>: nothing of the plugin is on the page, and the owner hears why
    local out log since
    since="$(log_mark "$site")"
    out="$(page "$filtered")"
    check "$site $1: the page has its list" served "$out"
    check "$site $1: no controls" lacks "$(main_part "$out")" data-yoolab-
    check "$site $1: no script" lacks "$out" assets/lists.js
    check "$site $1: not marked as filtered" lacks "$(curl -sI "$filtered" | tr '[:upper:]' '[:lower:]')" x-robots-tag
    log="$(log_since "$site" "$since")"
    check "$site $1: the log names it" has "$log" '"where":"boot"'
    check "$site $1: no fatal error" lacks "$log" 'PHP Fatal'
    [[ "$site" != wordpress* ]] || check "$site $1: the owner is told" has "$(wp --user=admin eval 'do_action("admin_notices");')" 'could not start'
    repair
}
mapfile -t files < <(cd "$root" && find modules/filterloadmore "$adapter" -name '*.php' ! -name Updates.php | sort)
files+=(autoload.php)
[[ "$site" == wordpress* ]] || files+=(src/Extension/FilterLoadMore.php)
for file in "${files[@]}" modules/filterloadmore/assets/lists.js modules; do # an update that stopped halfway
    hide "$file"
    gone "without $file"
done
for file in "${files[@]}"; do
    cut_short "$file"
    gone "with half of $file"
done
check "$site repaired: filtered again" has "$(page "$filtered")" '3 of 10'
silent "$site" "through all faults, deprecations" "$start" Deprecated # a damaged file explains a warning, never a deprecation
finish "$site faults"
