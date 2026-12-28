#!/usr/bin/env bash
# Uses the lists in a real browser like a visitor (browser.js), then sets them up in the editor (editor.js). Run after pages.py,
# which installs the plugin, creates the pages and writes their addresses.
#
# Usage: tests/e2e/browser.sh [wordpress|joomla|joomla54|all] [browser|editor|both]   needs playwright-cli (PLAYWRIGHT_CLI overrides its path)
set -euo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
session=filter-load-more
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

run() { # <browser|editor> <site> <json>
    local out result
    DATA="$3" python3 -Ic 'import os,sys; sys.stdout.write(open(sys.argv[1]).read().split("\n",1)[1].replace("__DATA__", os.environ["DATA"]))' "$here/$1.js" >"$work/$1.js"
    out="$(cd "$work" && "$cli" -s="$session" open --headed about:blank >/dev/null && "$cli" -s="$session" resize 1500 1000 >/dev/null \
        && "$cli" -s="$session" run-code --filename="$1.js" 2>&1; "$cli" -s="$session" screenshot --filename="${SHOT_DIR:-$work}/$2-$1.png" >/dev/null 2>&1; "$cli" -s="$session" close >/dev/null 2>&1 || true)"
    result="$(sed -n '/### Result/,/### Ran/p' <<<"$out")"
    if grep -q 'no JavaScript errors' <<<"$result"; then
        echo "$2 $1: $(grep -oE '"([^"\\]|\\.)*"' <<<"$result" | wc -l) passed"
    else
        echo "$2 $1: FAIL"
        grep -m3 -A8 -E 'Error|FAIL' <<<"$out" | cut -c1-400
        return 1
    fi
}

dc() { docker compose -f "$here/lab/docker-compose.yml" "$@"; }
editor() { # <site> <address of the page>: login form and editor address, as JSON
    if [[ "$1" == wordpress ]]; then
        jq -cn --arg url "$2" '{login: {url: "http://localhost:8760/wp-login.php", user: "#user_login", password: "#user_pass", submit: "#wp-submit"},
            editor: ("http://localhost:8760/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&site=" + ($url | @uri)), publicUrl: $url}'
        return
    fi
    local prefix style port=8761 database=joomla6
    [[ "$1" == joomla ]] || { port=8762 database=joomla54; }
    prefix="$(dc exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;')"
    # The welcome tour redirects out of the editor.
    style="$(dc exec -T db mariadb -uroot -plab-local "$database" -N -e "UPDATE ${prefix}guidedtours SET published = 0; SELECT id FROM ${prefix}template_styles WHERE template = 'yootheme' AND home = '1'")"
    jq -cn --arg url "$2" --arg base "http://localhost:$port/administrator/" --arg style "$style" '{login: {url: $base, user: "#mod-login-username", password: "#mod-login-password", submit: "#btn-login-submit"},
        editor: ($base + "index.php?option=com_ajax&templateStyle=" + $style + "&p=customizer&format=html&site=" + ($url | @uri)), publicUrl: $url}'
}

for site in "${sites[@]}"; do
    pages="$here/../../dist/e2e-$site.json"
    [[ -f "$pages" ]] || { echo "browser: run pages.py $site first" >&2; exit 2; }
    [[ "$steps" == editor ]] || run browser "$site" "$(<"$pages")" || failed=1
    [[ "$steps" == browser ]] || run editor "$site" "$(editor "$site" "$(jq -r .editor "$pages")")" || failed=1
done
exit "$failed"
