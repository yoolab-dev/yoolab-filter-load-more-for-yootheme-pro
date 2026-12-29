#!/usr/bin/env bash
# Everything against real sites: installs the built packages on the lab's three sites, compares their pages with the expected
# result (pages.py), then uses them in a browser as a visitor and as an editor (browser.sh). In Chrome also what does not
# depend on the browser: the plugin's own faults (faults.sh) and addresses made to be expensive (load.sh).
# Start the lab first: tests/e2e/lab/setup.sh
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/run.sh
# PLAYWRIGHT_CLI must drive that browser; for Firefox and WebKit "gate.sh record" sets it.
# VERSION=0.2.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
set -euo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
browser="${BROWSER:-chrome}"
if [[ "$browser" != chrome && -z "${PLAYWRIGHT_CLI:-}" ]]; then
    echo "run: BROWSER=$browser needs PLAYWRIGHT_CLI, or this would test Chrome again" >&2
    exit 2
fi
[[ -n "${VERSION:-}" ]] || "$here/../../bin/build.sh" all 0.0.0-dev >/dev/null
failed=0
for site in wordpress joomla joomla54; do
    python3 -I "$here/pages.py" "$site" "${VERSION:-0.0.0-dev}" || failed=1
done
"$here/browser.sh" all || failed=1
if [[ "$browser" == chrome ]]; then
    for site in wordpress joomla joomla54; do
        "$here/faults.sh" "$site" || failed=1
        "$here/load.sh" "$site" || failed=1
    done
fi
exit "$failed"
