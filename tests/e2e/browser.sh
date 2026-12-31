#!/usr/bin/env bash
# Uses the lists in a real browser like a visitor (browser.js), then with the keyboard alone and with axe-core, on pages without
# and with the plugin (a11y.e2e.js; axe-core comes with `npm ci`), then sets them up in the editor (editor.js). Run after
# pages.py, which installs the plugin, creates the pages and writes their addresses.
#
# Usage: tests/e2e/browser.sh [<site>|all] [browser|a11y|editor|every]   needs playwright-cli (PLAYWRIGHT_CLI overrides its path)
#   Sites: wordpress joomla joomla54 wordpress-php86 joomla-php85
#   BROWSER is the browser that PLAYWRIGHT_CLI drives (chrome); a11y.e2e.js fails when it runs in another.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
cli="${PLAYWRIGHT_CLI:-playwright-cli}"
session="filter-load-more-$$" # its own, so the sites can be tested at the same time
target="${1:-all}"
[[ "$target" == all || -n "${base[$target]:-}" ]] || { echo "browser: unknown target '$target'" >&2; exit 2; }
read -ra sites <<<"$([[ $target == all ]] && echo "$all_sites" || echo "$target")"
work="$(mktemp -d)"
mkdir "$work/.playwright" # its own workspace: other projects' browser sessions stay out of reach
off= # the site whose plugin the accessibility test has switched off
trap '[[ -z "$off" ]] || plugin "$off" on || true; (cd "$work" && "$cli" -s="$session" close >/dev/null 2>&1) || true; rm -rf "$work"' EXIT
steps="${2:-every}"
[[ "$steps" =~ ^(browser|a11y|editor|every)$ ]] || { echo "browser: unknown step '$steps'" >&2; exit 2; }
if [[ "$steps" == a11y || "$steps" == every ]]; then
    axe="$root/node_modules/axe-core/axe.min.js"
    [[ -f "$axe" ]] || { echo "browser: $axe is missing, run: npm ci" >&2; exit 2; }
    cp "$axe" "$work/" # the browser reads files under the runner's folder only
fi

# Chrome gives up every request that still waits for a connection (net::ERR_NETWORK_CHANGED) when a network address appears or
# disappears on this machine, and one does whenever any Docker container starts or stops. A page that lost a file of the lab this
# way proves nothing, pass or fail: that run is void (status 75) and run.sh starts the site again. No other failure is repeated.
watched() { # the test on stdin; prints it wrapped, so that a void run ends in "NETWORK CHANGED". A test that opens a context of its own hands it to e2eWatch
    cat <<'JS'
async page => {
  const dropped = [];
  page.e2eWatch = context => context.on('requestfailed', request => {
    if (request.failure()?.errorText === 'net::ERR_NETWORK_CHANGED' && request.url().startsWith('http://localhost:')) dropped.push(request.url());
  });
  page.e2eWatch(page.context());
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

in_browser() { # <script> <site> <json>: $out is what the browser tool prints; status 75: void, see watched
    printf '%s' "$3" >"$work/data.json"
    python3 -Ic 'import sys; sys.stdout.write(open(sys.argv[1]).read().split("\n",1)[1].replace("__DATA__", open(sys.argv[2]).read()))' "$here/$1" "$work/data.json" | watched >"$work/$1"
    out="$(cd "$work" && "$cli" -s="$session" open --headed about:blank >/dev/null && "$cli" -s="$session" resize 1500 1000 >/dev/null \
        && "$cli" -s="$session" run-code --filename="$1" 2>&1; "$cli" -s="$session" screenshot --filename="${SHOT_DIR:-$work}/$2-${1%%.*}.png" >/dev/null 2>&1; "$cli" -s="$session" close >/dev/null 2>&1 || true)"
    if grep -qE 'NETWORK CHANGED: Chrome dropped [0-9]+' <<<"$out"; then # with the number: the output repeats the code too
        echo "$2 ${1%%.*}: void. $(grep -m1 -oE 'Chrome dropped [0-9]+ [^"]*' <<<"$out" | cut -c1-200)"
        return 75
    fi
}

run() { # <browser|editor> <site> <json>; status 75: void
    local result
    in_browser "$1.js" "$2" "$3" || return $?
    result="$(sed -n '/### Result/,/### Ran/p' <<<"$out")"
    if grep -q 'no JavaScript errors' <<<"$result"; then
        echo "$2 $1: $(grep -oE '"([^"\\]|\\.)*"' <<<"$result" | wc -l) passed"
    else
        echo "$2 $1: FAIL"
        grep -m3 -A8 -E 'Error|FAIL' <<<"$out" | cut -c1-400
        return 1
    fi
}

accessible() { # <site> <pages as JSON>: a11y.e2e.js with the plugin off, which is the measure, then with it on; status 75: void
    local mode json saw=null status=0 bad=0
    for mode in without with; do
        if [[ $mode == without ]]; then off="$1"; plugin "$1" off; else plugin "$1" on; off=; fi
        in_browser a11y.e2e.js "$1" "$(jq -cn --arg site "$1" --arg browser "${BROWSER:-chrome}" --arg mode "$mode" --argjson pages "$2" --argjson before "$saw" '$ARGS.named')" || status=$?
        if [[ $status == 75 ]]; then
            [[ -z "$off" ]] || { plugin "$1" on; off=; }
            return 75
        fi
        if ! json="$(grep -m1 -E '^"\{' <<<"$out" | jq -r fromjson)" || [[ -z "$json" ]]; then
            echo "$1 a11y $mode the plugin: FAIL, no result from the browser"
            grep -m3 -A8 -E 'Error|FAIL' <<<"$out" | cut -c1-400 || true
            return 1
        fi
        jq -r '.notes[] | "note \(.)"' <<<"$json"
        jq -r '.results[] | select(.pass | not) | "FAIL \(.name) \(.detail)"' <<<"$json" | cut -c1-900
        echo "$1 a11y $mode the plugin: $(jq '[.results[] | select(.pass)] | length' <<<"$json") passed of $(jq '.results | length' <<<"$json")"
        jq -e '.results | length > 0 and all(.pass)' <<<"$json" >/dev/null || bad=1
        saw="$(jq -c .seen <<<"$json")"
    done
    return "$bad"
}

editor() { # <site> <address of the page>: login form and editor address, as JSON
    if [[ "$1" == wordpress* ]]; then
        jq -cn --arg url "$2" --arg base "${base[$1]}" '{login: {url: ($base + "/wp-login.php"), user: "#user_login", password: "#user_pass", submit: "#wp-submit"},
            editor: ($base + "/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&site=" + ($url | @uri)), publicUrl: $url}'
        return
    fi
    local style
    # The welcome tour redirects out of the editor.
    style="$(sql "$1" "UPDATE #__guidedtours SET published = 0; SELECT id FROM #__template_styles WHERE template = 'yootheme' AND home = '1'")"
    jq -cn --arg url "$2" --arg base "${base[$1]}/administrator/" --arg style "$style" '{login: {url: $base, user: "#mod-login-username", password: "#mod-login-password", submit: "#btn-login-submit"},
        editor: ($base + "index.php?option=com_ajax&templateStyle=" + $style + "&p=customizer&format=html&site=" + ($url | @uri)), publicUrl: $url}'
}

for site in "${sites[@]}"; do
    pages="$root/dist/e2e-$site.json"
    [[ -f "$pages" ]] || { echo "browser: run pages.py $site first" >&2; exit 2; }
    for step in browser a11y editor; do
        [[ "$steps" == "$step" || "$steps" == every ]] || continue
        status=0
        case "$step" in
            browser) run browser "$site" "$(<"$pages")" || status=$? ;;
            a11y) accessible "$site" "$(<"$pages")" || status=$? ;;
            editor) run editor "$site" "$(editor "$site" "$(jq -r .editor "$pages")")" || status=$? ;;
        esac
        [[ $status != 75 ]] || exit 75 # the editor test changes its page: a new start needs the pages of pages.py again
        [[ $status == 0 ]] || failed=1
    done
done
exit "$failed"
