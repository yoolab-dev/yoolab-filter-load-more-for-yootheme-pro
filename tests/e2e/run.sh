#!/usr/bin/env bash
# Everything against real sites: installs the built packages on the lab's three sites, compares their pages with the expected
# result (pages.py), then uses them in a browser as a visitor and as an editor (browser.sh).
# Start the lab first: tests/e2e/lab/setup.sh
#
# Usage: tests/e2e/run.sh [version]   (default 0.0.0-dev, as built by bin/build.sh all)
set -euo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
failed=0
for site in wordpress joomla joomla54; do
    python3 -I "$here/pages.py" "$site" "${1:-0.0.0-dev}" || failed=1
done
"$here/browser.sh" all || failed=1
exit "$failed"
