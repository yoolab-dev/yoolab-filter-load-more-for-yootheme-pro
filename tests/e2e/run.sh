#!/usr/bin/env bash
# Everything against real sites: installs the built packages on the lab's five sites, compares their pages with the expected
# result (pages.py), then uses them in a browser as a visitor and as an editor (browser.sh). In Chrome also what does not
# depend on the browser: the plugin's own faults (faults.sh) and addresses made to be expensive (load.sh, one site after the other
# when everything else is done: it measures time). PHP must report nothing about the plugin meanwhile; on the two sites with
# the newest PHP that includes deprecations and notices.
# Start the lab first: tests/e2e/lab/setup.sh
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/run.sh [all|"<site> <site>..."]   (several sites: at the same time)
#   Sites: wordpress joomla joomla54 wordpress-php86 joomla-php85 (all: these five)
# PLAYWRIGHT_CLI must drive that browser; for Firefox and WebKit "gate.sh record" sets it.
# VERSION=0.2.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="$all_sites"
for site in $sites; do [[ -n "${base[$site]:-}" ]] || { echo "run: unknown site '$site' ($all_sites)" >&2; exit 2; }; done
browser="${BROWSER:-chrome}"
if [[ "$browser" != chrome && -z "${PLAYWRIGHT_CLI:-}" ]]; then
    echo "run: BROWSER=$browser needs PLAYWRIGHT_CLI, or this would test Chrome again" >&2
    exit 2
fi
[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all 0.0.0-dev >/dev/null
export VERSION="${VERSION:-0.0.0-dev}"
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    LOAD=later side_by_side "$here/run.sh" $sites || failed=1
    if [[ "$browser" == chrome ]]; then
        for site in $sites; do "$here/load.sh" "$site" || failed=1; done
    fi
    exit "$failed"
fi
site="$sites"
runs "$site"
since="$(log_mark "$site")"
for try in 1 2 3; do # again from the pages when Chrome lost files of the lab to a change in this machine's network (75, see browser.sh)
    status=0
    python3 -I "$here/pages.py" "$site" "$VERSION" || failed=1
    "$here/browser.sh" "$site" || status=$?
    [[ $status == 75 && $try != 3 ]] || break
    echo "$site: run again"
done
[[ $status != 75 ]] || echo "FAIL $site: void three times, too many containers start and stop on this machine"
[[ $status == 0 ]] || failed=1
silent "$site" "on its pages and in the browser" "$since"
if [[ "$browser" == chrome ]]; then
    "$here/faults.sh" "$site" || failed=1
    [[ "${LOAD:-}" == later ]] || "$here/load.sh" "$site" || failed=1
fi
exit "$failed"
