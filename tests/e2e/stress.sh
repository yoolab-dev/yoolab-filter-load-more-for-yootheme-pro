#!/usr/bin/env bash
# Load on a filtered page, the plugin's heaviest work, with the plugin off and on in turns: requests must not fail, and the
# page must not get much slower. First checks that switching the plugin really adds and removes the controls.
# The load itself comes from stress.sh of the yootheme-plugin-repo skill (needs vegeta); STRESS is its path.
#
# Usage: tests/e2e/stress.sh <site>   (after run.sh or pages.py, which installs the plugin and the pages)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="${1:-}"
[[ -n "$site" && -n "${base[$site]:-}" ]] || { echo "stress: which site? ($all_sites)" >&2; exit 2; }
stress="${STRESS:?set STRESS to the load test script}"
[[ -x "$stress" ]] || { echo "stress: $stress not found; set STRESS" >&2; exit 2; }

if [[ "${2:-}" =~ ^(0|1)$ ]]; then # off or on: called by the load script between its rounds
    plugin "$site" "$([[ $2 == 1 ]] && echo on || echo off)"
    exit
fi
# The upgrade test can end without the plugin: say so, instead of stopping without a word (wp-cli's error is hidden).
is_installed "$site" || { echo "stress: the plugin is not installed on $site, run tests/e2e/run.sh $site first" >&2; exit 2; }
[[ -f "$root/dist/e2e-$site.json" ]] || { echo "stress: no pages for $site, run tests/e2e/run.sh $site first" >&2; exit 2; }

self="$(printf '%q' "$here/stress.sh")"
trap '"$here/stress.sh" "$site" 1' EXIT # never leave the site without the plugin
url="$(page_url "$site" main)&yl_events_category=$(choice "$site")"
for state in 0 1; do
    "$here/stress.sh" "$site" "$state"
    sleep 3 # OPcache
    if [[ $state == 0 ]]; then check "$site plugin off: no controls" lacks "$(curl -s "$url")" data-yoolab-list
    else check "$site plugin on: filtered" has "$(curl -s "$url")" '3 of 10'; fi
done
[[ $failed == 0 ]] || finish "$site load"
"$stress" --container "$(compose ps -q "$site")" --url "$url" --off "$self $site 0" --on "$self $site 1"
