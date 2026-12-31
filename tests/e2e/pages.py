"""Installs the built package on a lab site, seeds 28 items and compares real pages with the result computed from the seed.

Usage: python3 -I tests/e2e/pages.py <wordpress|joomla|joomla54|wordpress-php86|joomla-php85> [version]
Replaces all posts/articles of that lab site.
"""
import base64, html, json, re, subprocess, sys, urllib.error, urllib.parse, urllib.request
from pathlib import Path

site = sys.argv[1]
version = sys.argv[2] if len(sys.argv) > 2 else "0.0.0-dev"
root = Path(__file__).resolve().parents[2]
slug = "yoolab-filter-load-more-for-yootheme-pro"
wordpress = site.startswith("wordpress")
port = {"wordpress": 8840, "joomla": 8841, "joomla54": 8842, "wordpress-php86": 8843, "joomla-php85": 8844}[site]
DATABASE = {"wordpress": "wordpress", "joomla": "joomla6", "joomla54": "joomla54", "wordpress-php86": "wordpress86", "joomla-php85": "joomla85"}[site]
base = f"http://localhost:{port}"
package = root / "dist" / f"{slug}-{'wordpress' if wordpress else 'joomla'}-{version}.zip"
if not package.is_file():
    sys.exit(f"e2e: build first: bin/build.sh all {version}")


def dc(*args, data=None, user=None, service=site):
    command = [root / "tests/e2e/lab/compose.sh", "exec", "-T", *(["-u", user] if user else []), service, *args]
    done = subprocess.run(command, input=data, capture_output=True)
    if done.returncode:
        sys.exit(f"e2e: {args[:3]} failed: {done.stdout.decode()[-500:]} {done.stderr.decode()[-500:]}")
    return done.stdout.decode()


# ---------------------------------------------------------------- the seed

KINDS = ("category", "post_tag" if wordpress else "tag")
CAT, TAG = KINDS
QA = "Q & A" if wordpress else "Q & <A>"  # WordPress strips tags from names
CATS = {"club": "Club", "events": "Events", "q-a": QA}
TAGS = {"even": "Even", "third": "Third", "日本": "日本"}
if wordpress:
    value = lambda slug_: slug_
else:
    ids = {name: n for n, name in enumerate(CATS, 101)} | {name: n for n, name in enumerate(TAGS, 201)}
    value = lambda slug_: str(ids[slug_])
items = [dict(title=f"Item {i:02d}", cat=list(CATS)[i % 3], tags=[t for t, ok in (("even", i % 2 == 0), ("third", i % 3 == 0), ("日本", i == 5)) if ok],
              hits=i // 4, rank=str(i % 5) if i % 5 else None) for i in range(28)]
HITS = "comment_count" if wordpress else "hits"
RANK = "field:rank" if wordpress else "field:301"
QUERY = "posts.customPosts" if wordpress else "customArticles"
ITEM = {"grid": "grid_item", "gallery": "gallery_item", "list": "list_item", "table": "table_item", "description_list": "description_list_item", "panel-slider": "panel-slider_item"}


def lst(id_="events", type_="grid", **arguments):
    arguments = {"limit": 3, "order": "title", "order_direction": "ASC"} | ({} if wordpress else {"catid": ["101", "102", "103"]}) | arguments
    field = "content" if type_ == "list" else "title"
    return {"type": type_, "props": {"id": id_, "show_title": True, "title_element": "h3"}, "children": [
        {"type": ITEM[type_], "props": {"image": "images/none.png"} if type_ == "gallery" else {}, "source": {"query": {"name": QUERY, "arguments": arguments}, "props": {field: {"name": "title"}}}}]}


def flt(kind, mode="one", id_="events", **props):
    return {"type": "filterloadmore_filter", "props": {"list": id_, "kind": kind, "mode": mode, "all": "All", "label": f"By {kind}", "style": "pill"} | props}


def more(id_="events", **props):
    return {"type": "filterloadmore_pages", "props": {"list": id_, "button": "Load more"} | props}


def status(id_="events"):
    return {"type": "filterloadmore_status", "props": {"list": id_, "text": "{shown} of {total}, page {page} of {pages}", "empty": "Nothing found.", "reset": "Clear"}}


def layout(*column):
    return {"type": "layout", "version": "5.0.60", "children": [{"type": "section", "children": [{"type": "row", "children": [{"type": "column", "children": list(column)}]}]}]}


ties = dict(order=HITS, order_direction="DESC", yoolab_order_2="title", yoolab_order_2_direction="DESC")
pages = {
    # Every control above its list: the totals must be known before anything is printed.
    "main": layout(status(), flt(CAT), flt(TAG, "all"), more(), lst(**ties)),
    "any": layout(flt(CAT, "any"), flt(TAG, "any"), lst(), more(variant="numbers"), status()),
    "numbers": layout(lst(limit=2), more(variant="numbers", label="Pages of events"), status()),
    "random": layout(lst(order="rand"), more(), status()),
    "equal": layout(lst(order=HITS), more(), status()),
    "offset": layout(lst(offset=20), more(), status()),
    "two": layout(flt(CAT), lst(), more(), status(), flt(CAT, id_="second"), lst("second", limit=5), more("second"), status("second")),
    "twice": layout(lst(), lst(limit=4, order_direction="DESC"), more(), status()),
    "uncontrolled": layout(lst()),
    "lost": layout(flt(CAT), more(), status(), lst("other")),
    "reverse": layout(lst(**ties, order_reverse=True), more(), status()),
    "field-first": layout(lst(limit=28, order=RANK, yoolab_order_2=HITS, yoolab_order_2_direction="DESC", yoolab_order_3="title")),
    "field-second": layout(lst(limit=28, order=HITS, yoolab_order_2=RANK, yoolab_order_2_direction="DESC", yoolab_order_3="title")),
    "bad-order": layout(lst(limit=28, **ties | {"yoolab_order_2": "title); DROP TABLE x; --"})),
    "quote-order": layout(lst(limit=28, **ties | {"yoolab_order_2": "field:x' OR '1'='1", "yoolab_order_3": "title"})),
} | {f"as-{type_}": layout(lst(type_=type_), more(), status()) for type_ in ITEM}
# For browser.js: what UIkit does with items that arrive later.
animated = layout(lst(limit=6), more(), status())
animated["children"][0]["props"] = {"animation": "slide-bottom-small"}
animated["children"][0]["children"][0]["children"][0]["children"][0]["props"] |= {"grid_masonry": "pack", "grid_default": "1-3"}
pages["animated"] = animated
own_filter = lst()
own_filter["props"] |= {"filter": True}
own_filter["children"][0]["props"] = {"tags": "One,Two"}
pages["blank"] = layout({"type": "headline", "props": {"content": "Nothing here"}})
pages["own-filter"] = layout(own_filter, more(), status())
lightbox = lst()
lightbox["props"] |= {"lightbox": True}
lightbox["children"][0]["props"] = {"image": "images/none.png"}
lightbox["children"][0]["source"]["props"]["link"] = {"name": "title", "filters": {"before": "images/", "after": ".png"}}  # UIkit counts equal links once
pages["lightbox"] = layout(lightbox, more(), status())
# For a11y.e2e.js: every control, a list with a link in each item, and the same UIkit components as an author writes them, which
# show what the theme's own colours are.
MEASURE = ('<div id="measure"><ul class="uk-subnav uk-subnav-pill"><li class="uk-active"><a href="#measure">Pill, chosen</a></li><li><a href="#measure">Pill</a></li></ul>'
    '<ul class="uk-tab"><li class="uk-active"><a href="#measure">Tab, chosen</a></li><li><a href="#measure">Tab</a></li></ul>'
    '<ul class="uk-pagination"><li><a href="#measure">Page</a></li><li class="uk-active"><span>Page, this one</span></li><li class="uk-disabled"><span>Gap</span></li></ul>'
    '<p><a class="uk-button uk-button-default" href="#measure">Button</a></p></div>')


def linked(**arguments):
    list_ = lst(**arguments)
    list_["props"] |= {"title_link": True, "link_text": ""}
    list_["children"][0]["source"]["props"]["link"] = {"name": "link"}
    return list_


measure = {"type": "text", "props": {"content": MEASURE}}
pages["a11y"] = layout(flt(CAT), flt(TAG, "all", style="tab"), status(), linked(), more(), measure)
pages["a11y-numbers"] = layout(linked(limit=2), more(variant="numbers", label="Pages of events"), status(), measure)
# For editor.js: a new filter that is not set up yet, and a source on an element of its own.
pages["editor"] = layout(flt("", id_=""), status(), lst(), {"type": "headline", "props": {"title_element": "h3"}, "source": {"query": {"name": QUERY, "arguments": {
    "limit": 4, "order": HITS, "order_direction": "DESC"} | ({} if wordpress else {"catid": ["101", "102", "103"]})}, "props": {"content": {"name": "title"}}}})
# For browser.js: an author's own text with our attributes. WordPress' filter leaves both parts as they are; read as a page, the JSON
# answer that holds the first one runs its script, because "alt" ends at the escaped quote.
AUTHOR_TEXT = '<div id="evil"><p>Loaded <img src="x" alt="x onerror=window.pwned=true y"></p></div>'
if wordpress:
    evil = "\\&quot;evil\\&quot;"
    pages["author"] = layout(lst(), more(), {"type": "text", "props": {"content": f'<div id="{evil}">Nothing yet</div><div data-yoolab-list="{evil}">'
        '<a data-yoolab-go="set" data-yoolab-key="x" href="?rest_route=/wp/v2/pages&amp;slug=author-text">Read on</a></div>'}})
    # A layout can name a taxonomy that the editor does not offer, or one that became private later.
    pages["private"] = layout(flt("yoolab_internal"), flt(CAT), lst(), status())
    pages["alphanum"] = layout(lst(limit=28, **ties, order_alphanum=True))
else:
    pages |= {
        "editor-tag": layout(lst(tags=["201"], tag_operator="IN"), flt(TAG, "all"), more(), status()),
        "editor-not": layout(lst(tags=["201"], tag_operator="NOT IN", offset=2), flt(TAG, "all"), more(), status()),
    }


def seed_wordpress():
    dc("sh", "-c", "cat > /tmp/plugin.zip", data=package.read_bytes(), user="www-data")
    code = r"""<?php
$_SERVER['HTTP_HOST'] = 'localhost'; define('WP_ADMIN', true); require '/var/www/html/wp-load.php'; global $wpdb; wp_set_current_user(1);
foreach (['file', 'plugin', 'misc', 'class-wp-upgrader'] as $f) { require_once ABSPATH . "wp-admin/includes/$f.php"; }
$in = json_decode(base64_decode('%s'), true); $out = [];
wp_mkdir_p(WPMU_PLUGIN_DIR); file_put_contents(WPMU_PLUGIN_DIR . '/yoolab-internal.php', "<?php add_action('init', fn() => register_taxonomy('yoolab_internal', 'post', ['public' => false]));");
register_taxonomy('yoolab_internal', 'post', ['public' => false]);
$up = new Plugin_Upgrader(new Automatic_Upgrader_Skin()); $ok = $up->install('/tmp/plugin.zip', ['overwrite_package' => true]);
if ($ok !== true) { fwrite(STDERR, 'install failed'); exit(1); }
if ($e = activate_plugin("{$in['slug']}/{$in['slug']}.php")) { fwrite(STDERR, $e->get_error_message()); exit(1); }
foreach (get_posts(['post_type' => ['post', 'page'], 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids']) as $id) { wp_delete_post($id, true); }
foreach (['category' => $in['cats'], 'post_tag' => $in['tags']] as $tax => $terms) { foreach ($terms as $slug => $name) {
    $term = get_term_by('slug', sanitize_title($slug), $tax);
    if ($term) { wp_update_term($term->term_id, $tax, ['name' => $name]); }
    $ids[$slug] = $term ? $term->term_id : wp_insert_term($name, $tax, ['slug' => $slug])['term_id'];
} }
foreach ($in['items'] as $a) {
    $id = wp_insert_post(['post_title' => $a['title'], 'post_status' => 'publish', 'post_date' => '2026-12-01 10:00:00', 'post_category' => [$ids[$a['cat']]]]);
    wp_set_object_terms($id, array_map(fn($t) => $ids[$t], $a['tags']), 'post_tag');
    wp_set_object_terms($id, 'Confidential', 'yoolab_internal');
    $wpdb->update($wpdb->posts, ['comment_count' => $a['hits']], ['ID' => $id]);
    if ($a['rank'] !== null) { update_post_meta($id, 'rank', $a['rank']); }
}
update_option('permalink_structure', ''); update_option('sidebars_widgets', ['bottom' => []] + (array) get_option('sidebars_widgets')); // left by an interrupted run
wp_insert_post(['post_title' => 'Item 98 draft', 'post_status' => 'draft', 'post_category' => [$ids['club']]]);
wp_insert_post(['post_type' => 'page', 'post_title' => 'Author text', 'post_name' => 'author-text', 'post_status' => 'publish', 'post_content' => wp_slash(wp_kses_post($in['author']))]);
foreach ($in['pages'] as $name => $l) { $out[$name] = wp_insert_post(['post_type' => 'page', 'post_title' => $name, 'post_name' => $name, 'post_status' => 'publish', 'post_content' => wp_slash('<!-- ' . json_encode($l) . ' -->')]); }
wp_cache_flush(); echo 'IDS', json_encode($out);
"""
    data = base64.b64encode(json.dumps({"slug": slug, "items": items, "pages": pages, "cats": CATS, "tags": TAGS, "author": AUTHOR_TEXT}).encode()).decode()
    ids_ = json.loads(dc("php", data=(code % data).encode(), user="www-data").split("IDS")[-1])
    return {name: {"page_id": id_} for name, id_ in ids_.items()}


def seed_joomla():
    prefix = dc("php", "-r", 'include "configuration.php"; echo (new JConfig)->dbprefix;')
    dc("sh", "-c", "cat > /var/www/html/tmp/plugin.zip", data=package.read_bytes(), user="www-data")
    dc("php", "cli/joomla.php", "extension:install", "--path=tmp/plugin.zip", "-n", user="www-data")
    text = lambda s: "'" + s.replace("\\", "\\\\").replace("'", "''") + "'"
    q = ["UPDATE #__extensions SET enabled = 1 WHERE element = 'filterloadmore' AND folder = 'system';",
         "DELETE FROM #__content; DELETE FROM #__contentitem_tag_map; DELETE FROM #__fields_values; DELETE FROM #__fields WHERE id = 301; DELETE FROM #__categories WHERE id > 100; DELETE FROM #__tags WHERE id > 200;",
         "UPDATE #__categories SET rgt = 999 WHERE id = 1; UPDATE #__tags SET rgt = 999 WHERE id = 1;"]  # the root must enclose what follows
    for n, (name, title) in enumerate(CATS.items()):
        q.append(f"INSERT INTO #__categories (id, parent_id, lft, rgt, level, path, extension, title, alias, description, published, access, params, metadesc, metakey, metadata, created_time, modified_time, language) VALUES ({ids[name]}, 1, {900+2*n}, {901+2*n}, 1, '{name}', 'com_content', {text(title)}, '{name}', '', 1, 1, '{{}}', '', '', '{{}}', NOW(), NOW(), '*');")
    for n, (id_, title, access) in enumerate([(ids[name], title, 1) for name, title in TAGS.items()] + [(299, "Secret", 3)]):
        q.append(f"INSERT INTO #__tags (id, parent_id, lft, rgt, level, path, title, alias, note, description, published, access, params, metadesc, metakey, metadata, created_time, modified_time, images, urls, language) VALUES ({id_}, 1, {900+2*n}, {901+2*n}, 1, 't{id_}', '{title}', 't{id_}', '', '', 1, {access}, '{{}}', '', '', '{{}}', NOW(), NOW(), '{{}}', '{{}}', '*');")
    q.append("INSERT INTO #__fields (id, asset_id, context, group_id, title, name, label, default_value, type, note, description, state, required, params, fieldparams, language, created_time, created_user_id, modified_time, access) VALUES (301, 0, 'com_content.article', 0, 'Rank', 'rank', 'Rank', '', 'text', '', '', 1, 0, '{}', '{}', '*', NOW(), 1, NOW(), 1);")

    def article(id_, title, cat, body="", state=1, access=1, hits=0, tags=()):
        q.append(f"INSERT INTO #__content (id, title, alias, introtext, `fulltext`, state, catid, created, publish_up, modified, images, urls, attribs, metadata, metakey, metadesc, access, language, hits) VALUES ({id_}, '{title}', 'a{id_}', '', {text(body)}, {state}, {cat}, NOW(), NOW() - INTERVAL 1 DAY, NOW(), '{{}}', '{{}}', '{{}}', '{{}}', '', '', {access}, '*', {hits});")
        for t in tags:
            q.append(f"INSERT INTO #__contentitem_tag_map (type_alias, core_content_id, content_item_id, tag_id, tag_date, type_id) VALUES ('com_content.article', {id_}, {id_}, {t}, NOW(), 1);")

    for i, a in enumerate(items):
        article(1000 + i, a["title"], ids[a["cat"]], hits=a["hits"], tags=[ids[t] for t in a["tags"]] + ([299] if i == 0 else []))
        if a["rank"] is not None:
            q.append(f"INSERT INTO #__fields_values (field_id, item_id, value) VALUES (301, '{1000 + i}', '{a['rank']}');")
    article(1100, "Item 98 unpublished", 101, state=0, hits=99, tags=[201])
    article(1101, "Item 99 special", 101, access=3, hits=99, tags=[201])
    for n, (name, l) in enumerate(pages.items(), 1):
        article(n, name, 2, f"<!-- {json.dumps(l)} -->")
    q.append("DELETE FROM #__modules_menu WHERE moduleid = 901; DELETE FROM #__modules WHERE id = 901;")  # left by an interrupted run
    dc("mariadb", "-uroot", "-plab-local", "--default-character-set=utf8mb4", DATABASE, data="\n".join(q).replace("#__", prefix).encode(), service="db")
    return {name: {"option": "com_content", "view": "article", "id": n, "catid": 2} for n, name in enumerate(pages, 1)}


def joomla_cache(mode):
    """0 = off, 1 = conservative, 2 = progressive."""
    dc("sed", "-i", f"s/\\$caching = .*/\\$caching = {mode};/", "configuration.php")
    # PHP takes up to two seconds to see the change, a restarted web server none.
    subprocess.run(["bash", "-c", 'source "$1"; look_at_files "$2" usual', "sh", root / "tests/e2e/lib.sh", site], check=True)
    dc("php", "cli/joomla.php", "cache:clean", "-n", user="www-data")


address = seed_wordpress() if wordpress else seed_joomla()

# ---------------------------------------------------------------- reading pages


class Page:
    def __init__(self, url, area=("<main", "</main>"), code=200):
        try:
            response = urllib.request.urlopen(url)
        except urllib.error.HTTPError as error:
            response = error
        if response.status != code:
            sys.exit(f"FAIL {url[:200]}: HTTP {response.status}")
        self.url, self.area, self.code = response.url, area, code
        self.headers = response.headers
        self.html = response.read().decode()
        self.main = self.html[self.html.find(area[0]):self.html.find(area[1])]
        self.items = re.findall(r"Item \d\d", self.main)
        self.status = [html.unescape(s) for s in re.findall(r'<span role="status"[^>]*>([^<]*)</span>', self.main)]
        self.links = {}
        for tag, text in re.findall(r"<a([^>]*data-yoolab-go[^>]*)>([^<]*)</a>", self.main):
            attributes = {k: html.unescape(v) for k, v in re.findall(r'([\w-]+)="([^"]*)"', tag)}
            self.links.setdefault(html.unescape(text), []).append(attributes)

    def choices(self, kind):
        return [text for text, all_ in self.links.items() for a in all_ if a["data-yoolab-key"].startswith(f"{kind}:") and text != "All"]

    def follow(self, text, nth=0):
        return Page(urllib.parse.urljoin(self.url, self.links[text][nth]["href"]), self.area, self.code)


def get(name, id_="events", **choices):
    query = address[name] | {f"yl_{id_}_{k}": v for k, v in choices.items()}
    return Page(f"{base}/index.php?{urllib.parse.urlencode(query)}")


failed = passed = 0


def check(name, ok, detail=""):
    global failed, passed
    failed += not ok
    passed += bool(ok)
    if not ok:
        print(f"  FAIL {name}: {detail}")


def by(seq, *keys):
    seq = list(seq)
    for key, reverse in reversed(keys):
        seq.sort(key=lambda a: a[key] or "" if key == "rank" else a[key], reverse=reverse)
    return [a["title"] for a in seq]


def expect(name, page, want, p=1, limit=3, start=0):
    """The items, the count and the button of one page of `want`."""
    want = want[start:]
    part = want[(p - 1) * limit:p * limit]
    text = f"{min(p * limit, len(want))} of {len(want)}, page {p} of {-(-len(want) // limit)}" if part else "Nothing found."
    check(name, page.items == part and page.status[-1:] == [text] and ("Load more" in page.links) == (p * limit < len(want)),
          f"got {page.items} {page.status} {list(page.links)}; want {part} {text}")


K = [("hits", True), ("title", True)]
T = [("title", False)]
cat = lambda *c: [a for a in items if a["cat"] in c]
tag = lambda *t: [a for a in items if set(t) <= set(a["tags"])]
order = by(items, *K)
titles = by(items, *T)

# ---------------------------------------------------------------- pages and filters

first = get("main")
expect("page 1, controls above the list", first, order)
expect("page 2, by its link", first.follow("Load more"), order, 2)
expect("last page has no button", get("main", page=10), order, 10)
expect("one page too far", get("main", page=11), order, 11)
check("one page too far offers a way back", "Clear" in get("main", page=11).links)
expect("no page 0, no negative page, no text", get("main", page="-1"), order)
expect("all pages exist only as whole numbers", get("main", page="2abc"), order)
check("choices of the list's items only", first.choices(CAT) == ["Club", "Events", QA] and first.choices(TAG) == ["Even", "Third", "日本"], f"{first.choices(CAT)} {first.choices(TAG)}")
check("nothing unpublished or restricted", "Item 9" not in first.main and "Secret" not in first.main)
check("no reset link without a filter", "Clear" not in first.links)

club = first.follow("Club")
expect("one category", club, by(cat("club"), *K))
check("chosen link", club.links["Club"][0].get("aria-current") == "true" and "aria-current" not in club.links["All"][0], str(club.links["Club"]))
check("the other categories stay on offer (one at a time)", club.choices(CAT) == ["Club", "Events", QA], str(club.choices(CAT)))
check("tags of that category only", club.choices(TAG) == ["Even", "Third"], str(club.choices(TAG)))
expect("another category replaces it", club.follow("Events"), by(cat("events"), *K))
expect("a second click removes it", club.follow("Club"), order)
expect("All removes it", club.follow("All"), order)
even = club.follow("Even")
expect("category and tag", even, by([a for a in cat("club") if "even" in a["tags"]], *K))
expect("page 2 keeps the filters", even.follow("Load more"), by([a for a in cat("club") if "even" in a["tags"]], *K), 2)
expect("a filter starts at page 1", even.follow("Load more").follow("Third"), by([a for a in cat("club") if {"even", "third"} <= set(a["tags"])], *K))
expect("reset link", even.follow("Clear"), order)
expect("two tags: both", first.follow("Even").follow("Third"), by(tag("even", "third"), *K))
check("no choice leads to an empty list", all(first.follow(t).items for t in ("Club", "Events", QA, "Even", "Third", "日本")))
expect("a name with & and <, a choice outside ASCII", first.follow(QA).follow("日本"), by([a for a in cat("q-a") if "日本" in a["tags"]], *K))
expect("a combination without items", get("main", **{CAT: value("club"), TAG: value("日本")}), [])
expect("one at a time takes the first of several", get("main", **{CAT: f"{value('club')},{value('events')}"}), by(cat("club"), *K))
expect("unknown and invalid choices are ignored", get("main", **{CAT: "nope,999,' OR 1=1,\"><i>", TAG: "299"}), order)
check("no reflected input", "\"><i>" not in get("main", **{CAT: "\"><i>"}).main)
expect("an unknown kind is ignored", get("main", post_format="x", author="1"), order)
either = get("any", **{CAT: f"{value('club')},{value('events')}", TAG: f"{value('third')},{value('日本')}"})
want = by([a for a in cat("club", "events") if {"third", "日本"} & set(a["tags"])], *T)
check("several, any can match", either.items == want[:3] and either.status == [f"3 of {len(want)}, page 1 of {-(-len(want) // 3)}"], f"{either.items} {either.status}")

numbers = get("numbers", page=7)
check("page numbers", re.findall(r"<li[^>]*>(?:<a[^>]*>|<span[^>]*>)([^<]+)<", numbers.main) == ["1", "…", "5", "6", "7", "8", "9", "…", "14"], str(re.findall(r"<li[^>]*>(?:<a[^>]*>|<span[^>]*>)([^<]+)<", numbers.main)))
check("page by number", numbers.follow("9").items == by(items, *T)[16:18] and 'aria-label="Pages of events"' in numbers.main)

for name in ("random", "equal"):
    seen, page = [], get(name)
    seen += page.items
    while "Load more" in page.links:
        page = page.follow("Load more")
        seen += page.items
    check(f"{name} order: each item once", sorted(seen) == by(items, *T), str(seen))
    check(f"{name} order", seen != by(items, *T), str(seen))
expect("start at 21", get("offset", page=3), by(items, *T), 3, start=20)

two = get("two", "second", page=2, **{CAT: value("events")})
check("two lists: each its own page and filter", two.items == by(items, *T)[:3] + by(cat("events"), *T)[5:10] and two.status == ["3 of 28, page 1 of 10", "9 of 9, page 2 of 2"], f"{two.items} {two.status}")
both = two.follow("Club")
check("two lists: a choice in one keeps the other", both.items == by(cat("club"), *T)[:3] + by(cat("events"), *T)[5:10], f"{both.items}")
twice = get("twice", page=2)
check("the same ID twice: only the first is the list", twice.items == by(items, *T)[3:6] + by(items, ("title", True))[:4], str(twice.items))
alone = get("uncontrolled", page=2, **{CAT: value("club")})
check("a list without controls ignores the address", alone.items == by(items, *T)[:3] and "yoolab" not in alone.main, str(alone.items))
lost = get("lost")
check("controls without their list print nothing", lost.items == by(items, *T)[:3] and "yoolab" not in lost.main and "uk-alert" not in lost.main)

for type_ in ITEM:
    page = get(f"as-{type_}", page=2)
    check(f"in a {type_}", [t for t in dict.fromkeys(page.items)] == by(items, *T)[3:6] and page.status == ["6 of 28, page 2 of 10"], f"{page.items} {page.status}")

# ---------------------------------------------------------------- ordering

rev = get("reverse")
check("reverse results: same page, reversed", rev.items == order[:3][::-1], str(rev.items))
if wordpress:
    first_field = by([a for a in items if a["rank"]], ("rank", False), ("hits", True), ("title", False))  # YOOtheme's own first field drops posts without it
else:
    first_field = by(items, ("rank", False), ("hits", True), ("title", False))
check("custom field first", get("field-first").items == first_field, f"{get('field-first').items}\n{first_field}")
want = by(items, ("hits", False), ("rank", True), ("title", False))
check("custom field second, items without it stay", get("field-second").items == want, f"{get('field-second').items}\n{want}")
got = get("bad-order").items
check("an unknown sort field is ignored", len(got) == 28 and [int(t[5:]) // 4 for t in got] == sorted((i // 4 for i in range(28)), reverse=True), str(got))
check("a quote in a field name is data, not SQL", len(get("quote-order").items) == 28)

# ---------------------------------------------------------------- the CMS's own side

check("filtered pages: noindex", "noindex" in club.headers.get("X-Robots-Tag", "") and "X-Robots-Tag" not in first.headers and "X-Robots-Tag" not in get("main", page=2).headers, str(club.headers))
tracked = Page(f"{base}/index.php?{urllib.parse.urlencode(address['main'] | {'utm_source': 'x', 'keep': 'me'})}")
href = tracked.links["Load more"][0]["href"]
check("links drop campaign parameters, keep others", "utm_" not in href and "keep=me" in href, href)
if wordpress:  # Joomla answers 404 to a double slash
    odd = Page(f"{base}//index.php?{urllib.parse.urlencode(address['main'])}").links["Load more"][0]["href"]
    check("links stay on the site", re.match(r"/[^/\\]", odd) is not None, odd)
script = re.findall(r'<script[^>]*lists\.js[^>]*>', first.html)
check("lists.js once, only with controls", len(script) == 1 and "lists.js" not in alone.html, str(script))
check("no PHP messages", not re.search(r"(Warning|Notice|Deprecated|Fatal error)</b>:|on line <b>", first.html))

long = {"main": first, "a long value": Page(f"{first.url}&z={chr(39) * 7000}"), "many parameters": Page(first.url + "&a" * 3500)}
check("a long address does not make a long page", max(len(page.html) for page in long.values()) < len(first.html) + 100_000, str({name: len(page.html) for name, page in long.items()}))
check("its links still work", all(page.follow("Load more").items == order[3:6] for page in long.values()))

if wordpress:
    private = get("private", yoolab_internal="confidential")
    check("the names of a private taxonomy stay private", "Confidential" not in private.main and private.choices(CAT) != [], private.main)
    check("alphanumeric first field, then title", get("alphanum").items == order, str(get("alphanum").items))
else:
    expect("editor's tag (IN) and the visitor's", get("editor-tag", tag="202"), by(tag("even", "third"), *T))
    expect("editor's tag (NOT IN), start 3, visitor's tag", get("editor-not", tag="202"), by([a for a in tag("third") if "even" not in a["tags"]], *T), start=2)
    expect("all of 201 and 0201, which is the same tag", get("main", tag="201,0201"), by(tag("even"), *K))
    expect("a category outside the editor's is no way in", get("main", category="2"), [])
    # Joomla's view cache on: each page must keep its own items, and the script.
    joomla_cache(2)
    try:
        read = lambda: [(p.items, "lists.js" in p.html) for p in (get("main"), get("main", page=2), get("main", category="102"))]
        read()
        again = read()
        check("view cache on: pages do not mix", again == [(order[:3], True), (order[3:6], True), (by(cat("events"), *K)[:3], True)], str(again))
    finally:
        joomla_cache(0)

# ---------------------------------------------------------------- other places: YOOtheme templates, a builder widget or module

# The controlled list of page "main" everywhere: the page's own query (the archive, the search) must not touch it.
PLACE = layout(status(), flt(CAT), flt(TAG, "all"), more(), lst())


def places_wordpress(permalinks):
    """Templates for every kind of page and a Builder widget; returns their addresses."""
    types = ["taxonomy-category", "taxonomy-post_tag", "single-post", "archive-post", "search", "error-404"]
    code = r"""<?php
$_SERVER['HTTP_HOST'] = 'localhost:%d'; require '/var/www/html/wp-load.php'; global $wp_rewrite;
$in = json_decode(base64_decode('%s'), true);
if (get_option('permalink_structure') !== $in['permalinks']) { $wp_rewrite->set_permalink_structure($in['permalinks']); exit; }
flush_rewrite_rules(false);
$config = json_decode((string) get_option('yootheme'), true) ?: [];
$config['templates'] = $in['templates']; update_option('yootheme', wp_json_encode($config), false);
update_option('widget_builderwidget', [1 => ['title' => '', 'content' => wp_json_encode($in['place'])], '_multiwidget' => 1]);
update_option('sidebars_widgets', ['bottom' => $in['templates'] ? ['builderwidget-1'] : []] + (array) get_option('sidebars_widgets'));
$post = get_posts(['title' => 'Item 03', 'numberposts' => 1])[0];
echo 'URLS', json_encode(['taxonomy-category' => get_term_link('club', 'category'), 'taxonomy-post_tag' => get_term_link('even', 'post_tag'), 'single-post' => get_permalink($post),
    'archive-post' => home_url('/'), 'search' => get_search_link('Item'), 'error-404' => home_url($in['permalinks'] ? '/index.php/nope/' : '?page_id=999999'), 'widget' => get_permalink(get_page_by_path('blank'))]);
"""
    templates = {f"t{n}": {"name": type_, "type": type_, "query": {}, "layout": PLACE} for n, type_ in enumerate(types)} if permalinks is not None else {}
    data = base64.b64encode(json.dumps({"permalinks": permalinks or "", "templates": templates, "place": PLACE}).encode()).decode()
    run = lambda: dc("php", data=(code % (port, data)).encode(), user="www-data")
    return json.loads((run() or run()).split("URLS")[-1])  # taxonomies get their addresses at the start of the request after a change


def sql(statements):
    prefix = dc("php", "-r", 'include "configuration.php"; echo (new JConfig)->dbprefix;')
    return dc("mariadb", "-uroot", "-plab-local", "--default-character-set=utf8mb4", "-N", DATABASE,
              data=statements.replace("#__", prefix).encode(), service="db")


def places_joomla(on):
    """Templates for every kind of page, a menu item with a search-engine friendly address and a Builder module."""
    text = lambda s: "'" + s.replace("\\", "\\\\").replace("'", "''") + "'"
    types = {"com_content.category": {"catid": ["101"]}, "com_content.article": {"catid": ["101"]}, "com_tags.tag": {}, "com_content.featured": {}, "error-404": {}}
    templates = {f"t{n}": {"name": type_, "type": type_, "query": query, "layout": PLACE} for n, (type_, query) in enumerate(types.items())} if on else {}
    q = [f"UPDATE #__extensions SET custom_data = JSON_SET(IF(custom_data = '', '{{}}', custom_data), '$.templates', JSON_EXTRACT({text(json.dumps(templates))}, '$')) WHERE element = 'yootheme' AND folder = 'system';",
         "DELETE FROM #__menu WHERE id = 901; DELETE FROM #__modules_menu WHERE moduleid = 901; DELETE FROM #__modules WHERE id = 901;"]
    if on:
        q.append("INSERT INTO #__menu (id, menutype, title, alias, note, path, link, type, published, parent_id, level, component_id, browserNav, access, img, template_style_id, params, lft, rgt, home, language, client_id) "
                 "SELECT 901, 'mainmenu', 'Club blog', 'club-blog', '', 'club-blog', 'index.php?option=com_content&view=category&layout=blog&id=101', 'component', 1, 1, 1, extension_id, 0, 1, '', 0, '{}', 9001, 9002, 0, '*', 0 "
                 "FROM #__extensions WHERE element = 'com_content' AND type = 'component';")
        q.append(f"INSERT INTO #__modules (id, title, note, content, ordering, position, published, module, access, showtitle, params, client_id, language) VALUES (901, 'Lists', '', {text(json.dumps(PLACE))}, 1, 'bottom', 1, 'mod_yootheme_builder', 1, 0, '{{}}', 0, '*');")
        q.append("INSERT INTO #__modules_menu (moduleid, menuid) VALUES (901, 0);")
    sql("\n".join(q))
    content = f"{base}/index.php?option=com_content&view="
    return {"com_content.category": f"{base}/index.php/club-blog", "com_content.category, plain address": f"{content}category&layout=blog&id=101", "com_content.article": f"{content}article&id=1003&catid=101",
            "com_tags.tag": f"{base}/index.php?option=com_tags&view=tag&id=201", "com_content.featured": f"{content}featured", "error-404": f"{content}article&id=99999", "widget": f"{content}article&catid=2&id={address['blank']['id']}"}


def visit(name, url):
    if name == "widget":
        page = Page(url, ('id="builderwidget-1"' if wordpress else 'id="module-901"', "</body>"))
    else:
        page = Page(url, code=404 if name == "error-404" else 200)
    expect(f"{name}: page 1", page, titles)
    expect(f"{name}: page 2", page.follow("Load more"), titles, 2)
    club = page.follow("Club")
    expect(f"{name}: a filter", club, by(cat("club"), *T))
    expect(f"{name}: a filter on page 2", club.follow("Load more"), by(cat("club"), *T), 2)
    expect(f"{name}: clear", club.follow("Even").follow("Clear"), titles)
    check(f"{name}: lists.js once", len(re.findall(r'<script[^>]*lists\.js[^>]*>', page.html)) == 1)


try:
    for mode in ("", "/index.php/%postname%/") if wordpress else (True,):
        found = places_wordpress(mode) if wordpress else places_joomla(mode)
        for name, url in found.items():
            visit(name, url)
    if not wordpress:
        # The progressive cache keeps module positions, whatever the address: fill it from another page first.
        joomla_cache(2)
        try:
            for _ in range(2):
                Page(f"{base}/index.php")
                visit("widget", found["widget"])
        finally:
            joomla_cache(0)
finally:
    places_wordpress(None) if wordpress else places_joomla(False)

if not wordpress:
    # Joomla's own page cache plugin: one copy per address, and really a copy.
    cached = lambda on: sql(f"UPDATE #__extensions SET enabled = {int(on)} WHERE element = 'cache' AND folder = 'system' AND type = 'plugin';")
    cached(True)
    try:
        dc("php", "cli/joomla.php", "cache:clean", "-n", user="www-data")
        read = lambda: [p.items for p in (get("main"), get("main", page=2), get("main", category="102"), get("main", category="102", page=2))]
        before = read()
        sql("UPDATE #__content SET title = REPLACE(title, 'Item', 'Changed') WHERE id BETWEEN 1000 AND 1099;")
        again = read()
        check("page cache on: one copy per address", again == before and all(before) and len({*map(tuple, before)}) == 4, f"{before} {again}")
    finally:
        cached(False)
        sql("UPDATE #__content SET title = REPLACE(title, 'Changed', 'Item') WHERE id BETWEEN 1000 AND 1099;")
        dc("php", "cli/joomla.php", "cache:clean", "-n", user="www-data")

(root / "dist" / f"e2e-{site}.json").write_text(json.dumps({name: f"{base}/index.php?{urllib.parse.urlencode(query)}" for name, query in address.items()}))  # for browser.sh
print(f"{site}: {passed} passed, {failed} failed")
sys.exit(failed > 0)
