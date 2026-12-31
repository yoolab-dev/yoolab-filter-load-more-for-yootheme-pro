<?php

declare(strict_types=1);

// The WordPress side of the public address: which of the visitor's choices are let into the query, that they can only narrow
// what the editor chose, and that no name of a private taxonomy is offered. The real database is asked in tests/e2e/pages.py.

use FilterLoadMore\ListState;
use FilterLoadMore\Wordpress\PostLists;
use FilterLoadMore\Wordpress\PostOrder;

require_once dirname(__DIR__) . '/Support/YoothemeFakes.php';
require_once dirname(__DIR__) . '/Support/WordpressFakes.php';

/** What YOOtheme put into its query before our turn: an OR of its own, which our condition must not become part of. */
const EDITORS = ['relation' => 'OR', ['taxonomy' => 'category', 'field' => 'term_id', 'terms' => [8]], ['taxonomy' => 'post_tag', 'field' => 'term_id', 'terms' => [9]]];

/**
 * A list of three posts a page, after YOOtheme's query has started.
 *
 * @param array<string, list<string>> $chosen
 * @param array<string, string> $modes
 * @param array<string, mixed> $args
 * @param array<string, mixed> $vars
 * @return array{WP_Query, ListState}
 */
function started(array $chosen = [], array $modes = [], array $args = [], array $vars = [], int $page = 1): array
{
    $lists = new PostLists();
    $list = new ListState('events', $modes, true);
    $list->chosen = $chosen;
    $list->page = $page;
    $lists->prepare('posts.customPosts', $args + ['limit' => 3], $list);
    $query = new WP_Query($vars + ['post_type' => 'post', 'tax_query' => EDITORS, 'posts_per_page' => 3]);
    filter('pre_get_posts', $query);

    return [$query, $list];
}

/** Calls what the plugin registered for a hook. */
function filter(string $hook, mixed ...$arguments): mixed
{
    return $GLOBALS['wp_test']['filters'][$hook](...$arguments);
}

beforeEach(function () {
    $GLOBALS['wp_test'] = [];
    $GLOBALS['wpdb'] = $this->db = new wpdb();
    $this->log = (string) tempnam(sys_get_temp_dir(), 'filterloadmore');
    ini_set('error_log', $this->log);
});
afterEach(function () {
    unlink($this->log);
    unset($GLOBALS['wp_test'], $GLOBALS['wpdb']);
});

it('lets in only terms that exist, by the slug WordPress stored', function () {
    expect((new PostLists())->accept('category', ['Club', 'nope', 'club', "' OR 1=1", '日', 'news']))->toBe(['club', '日', 'news'])
        ->and($GLOBALS['wp_test']['terms'][0])->toBe(['slug', 'club', 'category']);
});

it('takes no choice of a taxonomy that visitors may not see, and does not even look', function () {
    expect((new PostLists())->accept('internal', ['club']))->toBe([])->and($GLOBALS['wp_test'])->toBe([]);
});

it('adds the choices to all of the editor\'s conditions, never beside them', function (array $chosen, array $modes, array $clauses) {
    [$query] = started($chosen, $modes);

    expect($query->query_vars)->toBe(['post_type' => 'post', 'tax_query' => ['relation' => 'AND', EDITORS, ...$clauses], 'posts_per_page' => 3, 'no_found_rows' => false, 'offset' => 0]);
})->with([
    'nothing chosen' => [['category' => []], ['category' => 'one'], []],
    'one' => [['category' => ['club']], ['category' => 'one'], [['taxonomy' => 'category', 'field' => 'slug', 'terms' => ['club']]]],
    'one of two' => [['post_tag' => ['a', 'b']], ['post_tag' => 'any'], [['taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => ['a', 'b']]]],
    'both of two' => [['post_tag' => ['a', 'b']], ['post_tag' => 'all'], [['taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => ['a']], ['taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => ['b']]]],
]);

it('needs no condition of the editor', function (mixed $none) {
    [$query] = started(vars: ['tax_query' => $none]);
    expect($query->query_vars['tax_query'])->toBe([]);

    [$query] = started(['category' => ['club']], vars: ['tax_query' => $none]);
    expect($query->query_vars['tax_query'])->toBe(['relation' => 'AND', ['taxonomy' => 'category', 'field' => 'slug', 'terms' => ['club']]]);
})->with([[[]], [''], [null]]);

it('asks for the page the visitor is on, from the editor\'s start', function () {
    expect(started(args: ['offset' => 20], page: 3)[0]->query_vars['offset'])->toBe(26)
        ->and(started(args: ['offset' => -5], page: 2)[0]->query_vars['offset'])->toBe(3)
        ->and(started(args: ['offset' => 'x', 'limit' => 0], page: 2)[0]->query_vars['offset'])->toBe(1)
        ->and(started(args: ['limit' => null], page: 2)[0]->query_vars['offset'])->toBe(10);
});

it('counts the posts of the list, not those before its start', function () {
    [$query, $list] = started(args: ['offset' => 20]);

    expect(filter('found_posts', 28, $query))->toBe(28)->and([$list->total, $list->limit])->toBe([8, 3])
        ->and(filter('found_posts', 'x', new WP_Query()))->toBe('x'); // another query
});

it('leaves every other query of the page alone', function (array $vars) {
    $lists = new PostLists();
    $lists->prepare('posts.customPosts', ['limit' => 3], new ListState('events'));
    $query = new WP_Query($vars);
    filter('pre_get_posts', $query);

    expect($query->query_vars)->toBe($vars)->and(filter('posts_orderby', 'post_date DESC', $query))->toBe('post_date DESC')->and(filter('posts_results', [], $query))->toBe([]);
    // The one it waits for still comes.
    $own = new WP_Query(['post_type' => 'post']);
    filter('pre_get_posts', $own);
    expect($own->query_vars)->toHaveKey('offset');
})->with([[['post_type' => 'event']], [['post_type' => ['post']]], [[]], [['post_type' => 'post', 'suppress_filters' => true]]]);

it('changes one query per preparation', function () {
    started();
    $second = new WP_Query(['post_type' => 'post']);
    filter('pre_get_posts', $second);

    expect($second->query_vars)->toBe(['post_type' => 'post']);
});

it('forgets a query that never came', function () {
    $lists = new PostLists();
    $lists->prepare('posts.customPosts', [], new ListState('events'));
    $lists->forget();
    $query = new WP_Query(['post_type' => 'post']);
    filter('pre_get_posts', $query);

    expect($query->query_vars)->toBe(['post_type' => 'post']);
});

it('stays out of a page without anything of ours', function (string $source, array $args, ?ListState $list) {
    (new PostLists())->prepare($source, $args, $list);

    expect($GLOBALS['wp_test'])->toBe([]);
})->with([['posts.customPosts', ['order' => 'date'], null], ['posts.customPages', [], new ListState('events')], ['site.title', [], new ListState('events')], ['', [], new ListState('events')]]);

it('registers its hooks once, after YOOtheme\'s own sorting', function () {
    $lists = new PostLists();
    $lists->prepare('posts.customPosts', [], new ListState('events'));
    $lists->prepare('customEvents', [], new ListState('more'));

    expect(array_map(static fn(array $hook): array => [$hook[0], $hook[2], $hook[3]], $GLOBALS['wp_test']['added']))
        ->toBe([['pre_get_posts', 10, 1], ['posts_orderby', 20, 2], ['found_posts', 10, 2], ['posts_results', 10, 2]]);
});

it('offers only names of taxonomies that visitors may see, of posts the list could show', function () {
    $modes = ['category' => 'one', 'post_tag' => 'all', 'internal' => 'one'];
    [$query, $list] = started(['category' => ['club'], 'post_tag' => ['a']], $modes);
    filter('found_posts', 5, $query);
    $this->db->rows = [(object) ['slug' => 'club', 'name' => 'Q &amp; A'], (object) ['slug' => '%e6%97%a5', 'name' => '日']];

    expect($list->choices('internal'))->toBe([])->and($this->db->run)->toBe([]);
    expect($list->choices('category'))->toBe(['club' => 'Q & A', '日' => '日'])->and($GLOBALS['wp_test']['filters'])->not->toHaveKey('posts_pre_query');

    $sql = static fn(string $taxonomy, array $clauses): string => "SELECT DISTINCT t.slug, t.name FROM `wp_terms` t INNER JOIN `wp_term_taxonomy` tt ON tt.term_id = t.term_id AND tt.taxonomy = {{$taxonomy}} INNER JOIN `wp_term_relationships` tr ON tr.term_taxonomy_id = tt.term_taxonomy_id INNER JOIN (SELECT ID "
        . json_encode(['fields' => 'ids', 'nopaging' => true, 'offset' => 0, 'orderby' => 'none', 'no_found_rows' => true, 'cache_results' => false, 'tax_query' => ['relation' => 'AND', EDITORS, ...$clauses], 'post_type' => 'post', 'posts_per_page' => 3]) . ') yoolab ON yoolab.ID = tr.object_id ORDER BY t.name LIMIT 200';
    $tag = ['taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => ['a']];
    expect($this->db->run)->toBe([$sql('category', [$tag])]); // a second category would replace the first

    $this->db->rows = null; // the database failed
    expect($list->choices('post_tag'))->toBe([])
        ->and($this->db->run[1])->toBe($sql('post_tag', [['taxonomy' => 'category', 'field' => 'slug', 'terms' => ['club']], $tag]));
});

it('stops hiding queries also when building one failed', function () {
    [$query, $list] = started(modes: ['category' => 'one']);
    filter('found_posts', 5, $query);
    $GLOBALS['wp_test']['broken'] = true;

    expect(fn() => $list->choices('category'))->toThrow(RuntimeException::class)->and($GLOBALS['wp_test']['filters'])->not->toHaveKey('posts_pre_query');
});

it('counts a page after the last one, which WordPress does not', function () {
    [$query, $list] = started(['category' => ['club']], ['category' => 'one'], ['offset' => 2], page: 9);
    $this->db->count = '6';

    expect(filter('posts_results', [], $query))->toBe([])->and([$list->total, $list->shown()])->toBe([4, 0])
        ->and($this->db->run[0])->toStartWith('SELECT COUNT(*) FROM (SELECT ID {"fields":"ids"')->toEndWith(') yoolab')->toContain('"terms":["club"]');

    // Counted before, or posts on the page: nothing to ask.
    filter('posts_results', [], $query);
    [$query, $list] = started();
    filter('posts_results', ['a post'], $query);
    expect($this->db->run)->toHaveCount(1)->and($list->total)->toBeNull();
});

it('sorts by the editor\'s further fields after YOOtheme\'s own, and by the post at last', function () {
    $args = ['yoolab_order_2' => 'comment_count', 'yoolab_order_2_direction' => 'DESC', 'yoolab_order_3' => "field:ra'nk"];
    $further = ", wp_posts.comment_count DESC, (SELECT meta_value FROM `wp_postmeta` WHERE post_id = `wp_posts`.ID AND meta_key = {ra'nk} LIMIT 1) ASC";

    [$query] = started(args: $args);
    expect(filter('posts_orderby', 'wp_posts.post_title ASC', $query))->toBe("wp_posts.post_title ASC{$further}, wp_posts.ID DESC")
        ->and(filter('posts_orderby', '', $query))->toBe(substr($further, 2) . ', wp_posts.ID DESC')
        ->and(filter('posts_orderby', null, $query))->toBeNull(); // another plugin's answer

    // Without our elements only the further fields, and YOOtheme's query as it was.
    (new PostLists())->prepare('customEvents', $args, null);
    $query = new WP_Query(['post_type' => 'event']);
    filter('pre_get_posts', $query);
    expect($query->query_vars)->toBe(['post_type' => 'event'])->and(filter('posts_orderby', 'x', $query))->toBe("x{$further}")
        ->and(filter('found_posts', 7, $query))->toBe(7)->and(filter('posts_results', [], $query))->toBe([])->and($this->db->run)->toBe([]);
});

it('keeps a random order for a day in a list with pages', function () {
    [$query] = started(args: ['order' => 'rand', 'yoolab_order_2' => 'title']);

    expect((string) $query->query_vars['orderby'])->toMatch('/^RAND\(\d{8}\)$/')->and(filter('posts_orderby', 'RAND(20261231)', $query))->toBe('RAND(20261231)');
});

it('takes sort fields from a list, never the raw text', function (string $order, string $sql) {
    expect(PostOrder::sql(['yoolab_order_2' => $order, 'yoolab_order_3' => 'title']))->toBe($sql);
})->with([
    ['date', ', wp_posts.post_date ASC, wp_posts.post_title ASC'], ['modified', ', wp_posts.post_modified ASC, wp_posts.post_title ASC'],
    ['author', ', wp_posts.post_author ASC, wp_posts.post_title ASC'], ['menu_order', ', wp_posts.menu_order ASC, wp_posts.post_title ASC'],
    ['field:x', ', (SELECT meta_value FROM `wp_postmeta` WHERE post_id = `wp_posts`.ID AND meta_key = {x} LIMIT 1) ASC, wp_posts.post_title ASC'],
    ['title); DROP TABLE x; --', ''], ['field:', ''], ['xfield:a', ''], ['post_password', ''],
]);

it('leaves YOOtheme\'s query as it was after a fault, and logs it', function () {
    $lists = new PostLists();
    $lists->prepare('posts.customPosts', ['yoolab_order_2' => 'title'], new ListState('events'));
    unset($GLOBALS['wpdb']);
    $query = new WP_Query(['post_type' => 'post']);
    filter('pre_get_posts', $query);

    expect($query->query_vars)->toBe(['post_type' => 'post'])->and((string) file_get_contents($this->log))->toContain('"where":"list"')->toContain('no database object');
});
