<?php

declare(strict_types=1);

// The Joomla side of the public address: which of the visitor's choices are let into the query, that they can only narrow what
// the editor chose, and that no name is offered that this visitor may not see. The real database is asked in tests/e2e/pages.py.

use FilterLoadMore\Joomla\ArticleLists;
use FilterLoadMore\Joomla\ArticleOrder;
use FilterLoadMore\ListState;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;

require_once dirname(__DIR__) . '/Support/JoomlaFakes.php';

/** YOOtheme's article model: it leaves its own complete query in the database object. */
final class ArticlesModelFake
{
    /** @var list<array<string, mixed>> */
    public array $asked = [];

    public function __construct(private readonly DatabaseDriver $db, private readonly string $table = '#__content AS a') {}

    /**
     * @param array<string, mixed> $args
     * @return list<object>
     */
    public function getItems(array $args): array
    {
        $this->asked[] = $args;
        $query = $this->db->createQuery()->select('a.id, a.title')->from($this->table)->where('a.state = 1')->where('a.access IN (1) OR a.featured = 1')->order('a.title ASC')->setLimit(1);
        $this->db->setQuery($query)->loadObjectList();

        return [(object) ['title' => 'YOOtheme']];
    }
}

const BASE = "SELECT a.id, a.title FROM #__content AS a";
const OWN = "a.state = 1 AND a.access IN (1) OR a.featured = 1";

/** @param \Closure(string): mixed|null $answer */
function database(?\Closure $answer = null): DatabaseDriver
{
    return new DatabaseDriver($answer ?? static fn(string $sql): mixed => str_contains($sql, 'COUNT(*)') ? '10' : [(object) ['title' => 'Item']]);
}

beforeEach(function () {
    Factory::$levels = [1, '1', 5];
});
afterEach(function () {
    Factory::$levels = null;
});

it('lets in only ids of published categories and tags that this visitor may see', function (string $kind, string $table) {
    $db = database(static fn(): array => ['7', '5', '9']); // 9 was not asked for

    expect((new ArticleLists($db))->accept($kind, ['5', '05', '6', '7']))->toBe(['5', '7'])
        ->and($db->run)->toBe(["SELECT id FROM {$table} WHERE published = 1 AND id IN ({5},{6},{7}) AND access IN ({1},{5})"]);
})->with([['category', '#__categories'], ['tag', '#__tags']]);

it('takes a visitor whom Joomla does not know for a guest', function () {
    Factory::$levels = null;
    $db = database(static fn(): array => []);
    (new ArticleLists($db))->accept('tag', ['5']);

    expect($db->run[0])->toEndWith('AND access IN ({1})');
});

it('asks the database nothing about a value that is no id, or a kind it does not know', function (string $kind, array $values) {
    $db = database(static fn(): array => ['5']);

    expect((new ArticleLists($db))->accept($kind, $values))->toBe([])->and($db->run)->toBe([]);
})->with([
    ['tag', []], ['tag', ['x', '-5', '5.0', ' 5', '5 OR 1=1', '1234567890', '']], ['author', ['5']], ['', ['5']], ['categories', ['5']],
]);

it('takes ids up to nine digits', function () {
    $db = database(static fn(): array => ['999999999']);

    expect((new ArticleLists($db))->accept('tag', ['999999999']))->toBe(['999999999']);
});

it('adds the choices to all of the editor\'s conditions, never beside them', function (array $chosen, array $modes, string $added) {
    $db = database();
    $lists = new ArticleLists($db);
    $list = new ListState('events', $modes, true);
    $list->chosen = $chosen;
    $list->page = 3;
    $lists->prepare('customArticles', [], $list);
    $items = $lists->getItems($model = new ArticlesModelFake($db), ['limit' => 4, 'offset' => 2, 'catid' => ['8']]);

    $where = $added === '' ? OWN : '(' . OWN . ") AND ({$added})";
    expect($items)->toEqual([(object) ['title' => 'Item']])
        ->and($model->asked)->toBe([['limit' => 1, 'offset' => 0, 'catid' => ['8']]])
        ->and(array_slice($db->run, 1))->toBe([
            "SELECT COUNT(*) FROM #__content AS a WHERE {$where}",
            BASE . " WHERE {$where} ORDER BY a.title ASC,a.id DESC LIMIT 4 OFFSET 10",
        ])
        ->and([$list->total, $list->limit])->toBe([8, 4]);
})->with([
    'nothing chosen' => [['tag' => [], 'category' => []], ['tag' => 'one', 'category' => 'one'], ''],
    'a category' => [['category' => ['5']], ['category' => 'one'], 'a.catid IN ({5})'],
    'one of two tags' => [['tag' => ['5', '6']], ['tag' => 'any'], "a.id IN (SELECT content_item_id FROM #__contentitem_tag_map WHERE type_alias = 'com_content.article' AND tag_id IN ({5},{6}))"],
    'both of two tags' => [['tag' => ['5', '6']], ['tag' => 'all'], "a.id IN (SELECT content_item_id FROM #__contentitem_tag_map WHERE type_alias = 'com_content.article' AND tag_id IN ({5},{6}) GROUP BY content_item_id HAVING COUNT(DISTINCT tag_id) = 2)"],
    'all of one tag' => [['tag' => ['5']], ['tag' => 'all'], "a.id IN (SELECT content_item_id FROM #__contentitem_tag_map WHERE type_alias = 'com_content.article' AND tag_id IN ({5}))"],
]);

it('offers only names that this visitor may see, of articles the list could show', function (string $kind, string $expected) {
    $db = database(static fn(string $sql): mixed => str_contains($sql, 'yoolabKind') ? [5 => 'Club'] : (str_contains($sql, 'COUNT(*)') ? '10' : []));
    $lists = new ArticleLists($db);
    $list = new ListState('events', ['tag' => ListState::ALL, 'category' => ListState::ONE]);
    $list->chosen = ['tag' => ['6'], 'category' => ['5']];
    $lists->prepare('customArticles', [], $list);
    $lists->getItems(new ArticlesModelFake($db), []);
    $db->run = [];

    expect($list->choices($kind))->toBe([5 => 'Club'])->and($db->run)->toBe([$expected]);
})->with([
    // A second category would replace the first, a second tag narrows further: only the tags' question keeps both choices.
    'categories' => ['category', "SELECT DISTINCT yoolabKind.id, yoolabKind.title, yoolabKind.lft FROM #__content AS a INNER JOIN #__categories AS yoolabKind ON yoolabKind.id = a.catid"
        . ' WHERE ((' . OWN . ") AND (a.id IN (SELECT content_item_id FROM #__contentitem_tag_map WHERE type_alias = 'com_content.article' AND tag_id IN ({6}))))"
        . ' AND (yoolabKind.published = 1 AND yoolabKind.access IN ({1},{5})) ORDER BY yoolabKind.lft LIMIT 200 OFFSET 0'],
    'tags' => ['tag', 'SELECT DISTINCT yoolabKind.id, yoolabKind.title FROM (SELECT DISTINCT a.id FROM #__content AS a WHERE ((' . OWN . ") AND (a.catid IN ({5}))) AND (a.id IN (SELECT content_item_id FROM #__contentitem_tag_map WHERE type_alias = 'com_content.article' AND tag_id IN ({6})))) AS yoolabItem"
        . " INNER JOIN #__contentitem_tag_map AS yoolabMap ON yoolabMap.content_item_id = yoolabItem.id AND yoolabMap.type_alias = 'com_content.article' INNER JOIN #__tags AS yoolabKind ON yoolabKind.id = yoolabMap.tag_id"
        . ' WHERE yoolabKind.published = 1 AND yoolabKind.access IN ({1},{5}) ORDER BY yoolabKind.title LIMIT 200 OFFSET 0'],
]);

it('has no choices of a kind it does not know, whatever a layout says', function () {
    $db = database();
    $lists = new ArticleLists($db);
    $list = new ListState('events', ['author' => ListState::ONE]);
    $lists->prepare('customArticles', [], $list);
    $lists->getItems(new ArticlesModelFake($db), []);
    $db->run = [];

    expect($list->choices('author'))->toBe([])->and($db->run)->toBe([]);
});

it('leaves every other list to YOOtheme', function (Closure $before, array $args, string $table) {
    $db = database();
    $lists = new ArticleLists($db);
    $list = new ListState('events');
    $before($lists, $list);

    expect($lists->getItems(new ArticlesModelFake($db, $table), $args))->toBeNull()->and($list->total)->toBeNull();
})->with([
    'nothing was prepared' => [static fn() => null, [], '#__content AS a'],
    'another source' => [static fn(ArticleLists $lists, ListState $list) => $lists->prepare('customUsers', [], $list), [], '#__content AS a'],
    'forgotten' => [static function (ArticleLists $lists, ListState $list): void {
        $lists->prepare('customArticles', [], $list);
        $lists->forget();
    }, [], '#__content AS a'],
    'another plugin\'s query' => [static fn(ArticleLists $lists, ListState $list) => $lists->prepare('customArticles', [], $list), [], '#__users AS a'],
]);

it('takes a failed query for a fault, and leaves a list that our elements do not know', function () {
    $db = database(static fn(string $sql): mixed => str_contains($sql, 'LIMIT 10') ? null : (str_contains($sql, 'COUNT(*)') ? '10' : [(object) []]));
    $lists = new ArticleLists($db);
    $lists->prepare('customArticles', [], $list = new ListState('events'));

    expect(fn() => $lists->getItems(new ArticlesModelFake($db), []))->toThrow(UnexpectedValueException::class)->and($list->total)->toBeNull();
    expect(fn() => (new ArticleLists(database(static fn() => null)))->accept('tag', ['5']))->toThrow(UnexpectedValueException::class);
});

it('answers one question per preparation', function () {
    $db = database();
    $lists = new ArticleLists($db);
    $lists->prepare('customArticles', [], new ListState('events'));

    expect($lists->getItems(new ArticlesModelFake($db), []))->not->toBeNull()->and($lists->getItems(new ArticlesModelFake($db), []))->toBeNull();
});

it('sorts by the editor\'s further fields, also without our elements, and reverses the page like YOOtheme', function () {
    [$a, $b] = [(object) ['title' => 'a'], (object) ['title' => 'b']];
    $db = database(static fn(): array => [$a, $b]);
    $args = ['yoolab_order_2' => 'field:301', 'yoolab_order_2_direction' => 'DESC', 'yoolab_order_3' => 'front', 'limit' => 0, 'offset' => -3, 'order_reverse' => true];

    expect((new ArticleLists($db))->getItems(new ArticlesModelFake($db), $args))->toBe([$b, $a])
        ->and($db->run[1])->toBe(BASE . ' LEFT JOIN #__fields_values AS yoolab0 ON yoolab0.item_id = CONCAT(a.id) AND yoolab0.field_id = {301} WHERE ' . OWN . ' ORDER BY a.title ASC,yoolab0.value DESC,`fp`.`ordering` ASC LIMIT 1 OFFSET 0');
});

it('keeps a random order for a day in a list with pages', function () {
    $db = database();
    $lists = new ArticleLists($db);
    $lists->prepare('customArticles', [], new ListState('events', paged: true));
    $lists->getItems(new ArticlesModelFake($db), ['order' => 'rand', 'yoolab_order_2' => 'title']);

    expect(preg_replace("/'-\d{8}'/", "'-day'", $db->run[2]))->toBe(BASE . ' WHERE ' . OWN . " ORDER BY MD5(CONCAT(a.id, '-day')) LIMIT 10 OFFSET 0");
});

it('takes sort fields from a list, never the raw text', function (string $order, array $expected) {
    expect(ArticleOrder::fields(['yoolab_order_2' => $order, 'yoolab_order_3' => 'title']))->toBe($expected);
})->with([
    ['hits', [['hits', 'ASC'], ['title', 'ASC']]], ['front', [['front', 'ASC'], ['title', 'ASC']]], ['field:12', [[12, 'ASC'], ['title', 'ASC']]],
    ['alias', []], ['title); DROP TABLE x; --', []], ['field:1 OR 1', []], ['field:', []], ['xfield:1', []], ['Hits', []],
]);
