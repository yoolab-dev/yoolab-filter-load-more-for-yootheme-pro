# shellcheck shell=bash disable=SC2034,SC2016
# Shared by run.sh, faults.sh, load.sh and upgrade.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-filter-load-more-for-yootheme-pro
declare -A base=([wordpress]=http://localhost:8840 [joomla]=http://localhost:8841 [joomla54]=http://localhost:8842)
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54)
declare -A folder=([wordpress]="wp-content/plugins/$slug" [joomla]=plugins/system/filterloadmore [joomla54]=plugins/system/filterloadmore)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { compose run --rm -T wp-cli wp "$@" 2>/dev/null; }
prefix() { if [[ "$1" == wordpress ]]; then echo wp_; else compose exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;'; fi; }
sql() { # <site> [statement]: the statement, or stdin; #__ is the site's prefix
    local statement="${2-}"
    [[ $# -gt 1 ]] || statement="$(cat)"
    compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N <<<"${statement//#__/$(prefix "$1")}"
}
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "checks: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

page_url() { # <site> <page of pages.py>; WordPress without index.php, which it redirects
    local url
    url="$(jq -r --arg name "$2" '.[$name]' "$root/dist/e2e-$1.json")"
    [[ "$1" != wordpress ]] || url="${url/index.php/}"
    echo "$url"
}
choice() { if [[ "$1" == wordpress ]]; then echo club; else echo 101; fi; } # the category "Club"
main_part() { sed -n '/<main/,/<\/main>/p' <<<"$1"; }
items() { main_part "$1" | grep -oE 'Item [0-9]{2}' | wc -l; }
install_zip() { # <site> <zip on this machine>, through the CMS's own installer
    if [[ "$1" == wordpress ]]; then
        compose cp "$2" wordpress:/var/www/html/filterloadmore-test.zip >/dev/null 2>&1
        wp plugin install /var/www/html/filterloadmore-test.zip --force --activate >/dev/null
        compose exec -T wordpress rm -f filterloadmore-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n >/dev/null
    fi
}
log_since() { compose logs --since "$2" "$1" 2>&1; } # <site> <time>: the web server's and PHP's log
now() { date -u +%FT%TZ; }
