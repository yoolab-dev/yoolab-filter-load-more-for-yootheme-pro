#!/usr/bin/env bash
# Addresses that a stranger can make expensive, on a site with 20,000 more posts or articles, 220 more tags and half a
# million tag entries. Each answer must come within LIMIT seconds (best of two). Removes what it added.
# 0.1.0 fails here: more than two minutes on Joomla, 2.6 s on WordPress.
#
# Usage: [LIMIT=2] tests/e2e/load.sh <site>   (after pages.py)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="$1"
[[ -n "${base[$site]:-}" ]] || { echo "load: unknown site '$site' ($all_sites)" >&2; exit 2; }
limit="${LIMIT:-2}"

clean() {
    if [[ "$site" == wordpress* ]]; then
        sql "$site" "DELETE r FROM #__term_relationships r JOIN #__posts p ON p.ID = r.object_id WHERE p.post_name LIKE 'bulk-%';
            DELETE r FROM #__term_relationships r JOIN #__term_taxonomy x USING (term_taxonomy_id) JOIN #__terms t USING (term_id) WHERE t.slug LIKE 'bulk-%';
            DELETE FROM #__posts WHERE post_name LIKE 'bulk-%'; DELETE t, x FROM #__terms t JOIN #__term_taxonomy x USING (term_id) WHERE t.slug LIKE 'bulk-%';"
    else
        sql "$site" "DELETE FROM #__content WHERE id > 5000; DELETE FROM #__contentitem_tag_map WHERE content_item_id > 5000; DELETE FROM #__tags WHERE id > 1000;"
    fi
}
trap clean EXIT
clean
if [[ "$site" == wordpress* ]]; then
    sql "$site" <<'SQL' >/dev/null
INSERT INTO #__posts (post_author, post_date, post_date_gmt, post_modified, post_modified_gmt, post_title, post_name, post_status, post_type, post_content, post_excerpt, to_ping, pinged, post_content_filtered)
    SELECT 1, NOW() - INTERVAL seq MINUTE, NOW() - INTERVAL seq MINUTE, NOW(), NOW(), CONCAT('Bulk ', seq), CONCAT('bulk-', seq), 'publish', 'post', 'x', '', '', '', '' FROM seq_1_to_20000;
INSERT INTO #__terms (name, slug) SELECT CONCAT('Bulk ', seq), CONCAT('bulk-', seq) FROM seq_1_to_220;
INSERT INTO #__term_taxonomy (term_id, taxonomy, description) SELECT term_id, 'post_tag', '' FROM #__terms WHERE slug LIKE 'bulk-%';
INSERT INTO #__term_relationships (object_id, term_taxonomy_id) SELECT p.ID, x.term_taxonomy_id FROM #__posts p JOIN #__terms t ON t.slug LIKE 'bulk-%' JOIN #__term_taxonomy x USING (term_id)
    WHERE p.post_name LIKE 'bulk-%' AND (CAST(SUBSTR(t.slug, 6) AS INT) <= 16 OR MOD(p.ID + x.term_taxonomy_id, 20) = 0);
INSERT INTO #__term_relationships (object_id, term_taxonomy_id) SELECT p.ID, x.term_taxonomy_id FROM #__posts p JOIN #__terms t ON t.slug IN ('club', 'events', 'q-a') JOIN #__term_taxonomy x USING (term_id)
    WHERE p.post_name LIKE 'bulk-%' AND MOD(p.ID, 3) = MOD(x.term_taxonomy_id, 3);
ANALYZE TABLE #__posts, #__terms, #__term_taxonomy, #__term_relationships;
SQL
    kind=post_tag ten="$(seq -s, -f 'bulk-%g' 10)" one=bulk-1 few=bulk-100 categories=club,events,q-a
else
    sql "$site" <<'SQL' >/dev/null
INSERT INTO #__content (id, title, alias, introtext, `fulltext`, state, catid, created, publish_up, modified, images, urls, attribs, metadata, metakey, metadesc, access, language, hits)
    SELECT 5000 + seq, CONCAT('Bulk ', seq), CONCAT('b', seq), '', '', 1, 101 + MOD(seq, 3), NOW(), NOW() - INTERVAL 1 DAY, NOW(), '{}', '{}', '{}', '{}', '', '', 1, '*', 0 FROM seq_1_to_20000;
INSERT INTO #__tags (id, parent_id, lft, rgt, level, path, title, alias, note, description, published, access, params, metadesc, metakey, metadata, created_time, modified_time, images, urls, language)
    SELECT 1000 + seq, 1, 2000 + 2 * seq, 2001 + 2 * seq, 1, CONCAT('b', seq), CONCAT('Bulk ', seq), CONCAT('b', seq), '', '', 1, 1, '{}', '', '', '{}', NOW(), NOW(), '{}', '{}', '*' FROM seq_1_to_220;
INSERT INTO #__contentitem_tag_map (type_alias, core_content_id, content_item_id, tag_id, tag_date, type_id)
    SELECT 'com_content.article', c.id, c.id, t.id, NOW(), 1 FROM #__content c JOIN #__tags t ON t.id > 1000 WHERE c.id > 5000 AND (t.id <= 1016 OR MOD(c.id + t.id, 20) = 0);
ANALYZE TABLE #__content, #__contentitem_tag_map, #__tags;
SQL
    kind=tag ten="$(seq -s, 1001 1010)" one=1001 few=1100 categories=101,102,103
fi

worst=0
measure() { # <name> <page> <parameters>
    local url best=999 status=0 time
    url="$(page_url "$site" "$2")$3"
    for _ in 1 2; do
        read -r status time <<<"$(curl -s -m 20 -o /dev/null -w '%{http_code} %{time_total}' "$url" || true)"
        best="$(awk -v a="$best" -v b="$time" 'BEGIN { print (b < a) ? b : a }')"
        if awk -v t="$time" 'BEGIN { exit !(t > 15) }'; then break; fi
    done
    worst="$(awk -v a="$worst" -v b="$best" 'BEGIN { print (b > a) ? b : a }')"
    check "$site $1: ${best}s, HTTP $status" awk -v t="$best" -v l="$limit" -v s="$status" 'BEGIN { exit !(t < l && s == 200) }'
}
measure "no choice" main ''
measure "a far page" main '&yl_events_page=6000'
measure "one common tag" main "&yl_events_$kind=$one"
measure "one rarer tag" main "&yl_events_$kind=$few"
measure "ten tags, all required" main "&yl_events_$kind=$ten"
measure "ten tags and a category" main "&yl_events_$kind=$ten&yl_events_category=$(choice "$site")"
measure "ten tags, any" any "&yl_events_$kind=$ten"
measure "ten tags and three categories, any" any "&yl_events_$kind=$ten&yl_events_category=$categories"
measure "random order" random '&yl_events_page=5000'
echo "$site: slowest answer ${worst}s"
finish "$site load"
