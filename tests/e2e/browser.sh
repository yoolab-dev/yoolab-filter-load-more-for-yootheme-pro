#!/usr/bin/env bash
# Uses the lists in a real browser like a visitor (browser.js), then sets them up in the editor (editor.js). Run after pages.py,
# which installs the plugin, creates the pages and writes their addresses.
#
# Usage: tests/e2e/browser.sh [wordpress|joomla|joomla54|all] [browser|editor|both]   needs playwright-cli (PLAYWRIGHT_CLI overrides its path)
set -euo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cli="${PLAYWRIGHT_CLI:-playwright-cli}"
session="filter-load-more-$$" # its own, so the sites can be tested at the same time
target="${1:-all}"
[[ "$target" =~ ^(wordpress|joomla|joomla54|all)$ ]] || { echo "browser: unknown target '$target'" >&2; exit 2; }
sites=("$target")
[[ "$target" != all ]] || sites=(wordpress joomla joomla54)
work="$(mktemp -d)"
mkdir "$work/.playwright" # its own workspace: other projects' browser sessions stay out of reach
trap '(cd "$work" && "$cli" -s="$session" close >/dev/null 2>&1) || true; rm -rf "$work"' EXIT
steps="${2:-both}"
[[ "$steps" =~ ^(browser|editor|both)$ ]] || { echo "browser: unknown steps '$steps'" >&2; exit 2; }
failed=0

# Chrome gives up every request that still waits for a connection (net::ERR_NETWORK_CHANGED) when a network address appears or
# disappears on this machine, and one does whenever any Docker container starts or stops. A page that lost a file of the lab this
# way proves nothing, pass or fail: that run is void (status 75) and run.sh starts the site again. No other failure is repeated.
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

run() { # <browser|editor> <site> <json>; status 75: void, see watched
    local out result
    DATA="$3" python3 -Ic 'import os,sys; sys.stdout.write(open(sys.argv[1]).read().split("\n",1)[1].replace("__DATA__", os.environ["DATA"]))' "$here/$1.js" | watched >"$work/$1.js"
    out="$(cd "$work" && "$cli" -s="$session" open --headed about:blank >/dev/null && "$cli" -s="$session" resize 1500 1000 >/dev/null \
        && "$cli" -s="$session" run-code --filename="$1.js" 2>&1; "$cli" -s="$session" screenshot --filename="${SHOT_DIR:-$work}/$2-$1.png" >/dev/null 2>&1; "$cli" -s="$session" close >/dev/null 2>&1 || true)"
    if grep -qE 'NETWORK CHANGED: Chrome dropped [0-9]+' <<<"$out"; then # with the number: the output repeats the code too
        echo "$2 $1: void. $(grep -m1 -oE 'Chrome dropped [0-9]+ [^"]*' <<<"$out" | cut -c1-200)"
        return 75
    fi
    result="$(sed -n '/### Result/,/### Ran/p' <<<"$out")"
    if grep -q 'no JavaScript errors' <<<"$result"; then
        echo "$2 $1: $(grep -oE '"([^"\\]|\\.)*"' <<<"$result" | wc -l) passed"
    else
        echo "$2 $1: FAIL"
        grep -m3 -A8 -E 'Error|FAIL' <<<"$out" | cut -c1-400
        return 1
    fi
}

dc() { "$here/lab/compose.sh" "$@"; }
editor() { # <site> <address of the page>: login form and editor address, as JSON
    if [[ "$1" == wordpress ]]; then
        jq -cn --arg url "$2" '{login: {url: "http://localhost:8840/wp-login.php", user: "#user_login", password: "#user_pass", submit: "#wp-submit"},
            editor: ("http://localhost:8840/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&site=" + ($url | @uri)), publicUrl: $url}'
        return
    fi
    local prefix style port=8841 database=joomla6
    [[ "$1" == joomla ]] || { port=8842 database=joomla54; }
    prefix="$(dc exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;')"
    # The welcome tour redirects out of the editor.
    style="$(dc exec -T db mariadb -uroot -plab-local "$database" -N -e "UPDATE ${prefix}guidedtours SET published = 0; SELECT id FROM ${prefix}template_styles WHERE template = 'yootheme' AND home = '1'")"
    jq -cn --arg url "$2" --arg base "http://localhost:$port/administrator/" --arg style "$style" '{login: {url: $base, user: "#mod-login-username", password: "#mod-login-password", submit: "#btn-login-submit"},
        editor: ($base + "index.php?option=com_ajax&templateStyle=" + $style + "&p=customizer&format=html&site=" + ($url | @uri)), publicUrl: $url}'
}

for site in "${sites[@]}"; do
    pages="$here/../../dist/e2e-$site.json"
    [[ -f "$pages" ]] || { echo "browser: run pages.py $site first" >&2; exit 2; }
    for step in browser editor; do
        [[ "$steps" == "$step" || "$steps" == both ]] || continue
        status=0
        if [[ "$step" == browser ]]; then
            run browser "$site" "$(<"$pages")" || status=$?
        else
            run editor "$site" "$(editor "$site" "$(jq -r .editor "$pages")")" || status=$?
        fi
        [[ $status != 75 ]] || exit 75 # the editor test changes its page: a new start needs the pages of pages.py again
        [[ $status == 0 ]] || failed=1
    done
done
exit "$failed"
