#!/usr/bin/env bash
# What a visitor sees when the plugin breaks: the page with its list, and one log line for the owner. Each fault is
# thrown at the start of one of the plugin's own functions, in the lab's copy, and undone again, also when the script stops.
#
# Usage: tests/e2e/faults.sh <wordpress|joomla|joomla54>   (after pages.py, which installs the plugin and the pages)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="$1"
plugin="${folder[$site]}"
adapter="modules/filterloadmore-$([[ $site == wordpress ]] && echo wordpress || echo joomla)"
filtered="$(page_url "$site" main)&yl_events_category=$(choice "$site")"

repair() { # puts every changed or hidden file back
    compose exec -T "$site" sh -c "find $plugin -name '*.fault' | while read -r f; do mv \"\$f\" \"\${f%.fault}\"; done"
}
trap repair EXIT
inject() { # <file> <function>
    # shellcheck disable=SC2016 # PHP code
    compose exec -T "$site" php -r '
        [, $file, $function] = $argv;
        $code = preg_replace("/(function {$function}\([^{;]*\{)/", "$1 throw new \\Error(\"injected fault\");", $old = file_get_contents($file), 1, $n);
        $n === 1 || exit(1);
        rename($file, "$file.fault"); file_put_contents($file, $code);' "$plugin/$1" "$2"
}
hide() { compose exec -T "$site" mv "$plugin/$1" "$plugin/$1.fault"; }
page() { curl -s -w '\nstatus=%{http_code}' "$1"; }
# shellcheck disable=SC2329 # called through check
served() { has "$1" status=200 && has "$1" '</html>' && [ "$(items "$1")" = 3 ] && lacks "$1" 'Fatal error' && lacks "$1" 'injected fault'; }

check "$site healthy: list and controls" served "$(page "$filtered")"
check "$site healthy: filtered" has "$(page "$filtered")" '3 of 10'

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
    "$adapter/src/$([[ $site == wordpress ]] && echo PostLists || echo ArticleLists).php prepare list"
    "$adapter/src/$([[ $site == wordpress ]] && echo PostLists || echo ArticleLists).php accept list"
    "$adapter/src/$([[ $site == wordpress ]] && echo PostLists || echo ArticleLists).php choices 3 of 10"
)
if [[ "$site" == wordpress ]]; then
    faults+=("$adapter/src/PostLists.php start list" "$adapter/src/PostLists.php order 3 of 10" "$adapter/src/PostLists.php found list" "$adapter/src/PostOrder.php field list")
else
    faults+=("$adapter/src/ArticleLists.php getItems list" "$adapter/src/ArticleLists.php filter list" "$adapter/src/Articles.php __construct list")
fi
for fault in "${faults[@]}"; do
    read -r file function stays <<<"$fault"
    name="$site fault in $(basename "$file" .php)::$function"
    since="$(now)"
    inject "$file" "$function" || { check "$name: the function exists" false; continue; }
    sleep 3 # OPcache looks at files again every 2 s
    out="$(page "$filtered")"
    check "$name: the page has its list" served "$out"
    if [[ "$stays" == list ]]; then check "$name: no controls" lacks "$(main_part "$out")" data-yoolab-list; else check "$name: the rest works" has "$out" "$stays"; fi
    sleep 1
    log="$(log_since "$site" "$since")"
    check "$name: the log names it" has "$log" '"event":"failed"'
    check "$name: no fatal error" lacks "$log" 'PHP Fatal'
    repair
done

for file in autoload.php modules/filterloadmore/bootstrap.php "$adapter/bootstrap.php" modules/filterloadmore/src/Guard.php; do # an update that stopped halfway
    since="$(now)"
    hide "$file"
    sleep 3
    check "$site without $file: the page has its list" served "$(page "$filtered")"
    sleep 1
    check "$site without $file: the log names it" has "$(log_since "$site" "$since")" 'Missing file'
    [[ "$site" != wordpress ]] || check "$site without $file: the owner is told" has "$(wp --user=admin eval 'do_action("admin_notices");')" 'could not start'
    repair
done
sleep 3
check "$site repaired: filtered again" has "$(page "$filtered")" '3 of 10'
finish
