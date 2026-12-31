<?php

declare(strict_types=1);

use FilterLoadMore\Lists;
use FilterLoadMore\Request;

require_once dirname(__DIR__) . '/Support/lists.php';

it('takes from the address only what a control asks for', function () {
    $query = ['yl_events_page' => '2', 'yl_events_tag' => 'a,b,unknown', 'yl_events_category' => 'c'];

    $state = lists([node('filterloadmore_filter', ['list' => 'events', 'kind' => 'tag', 'mode' => 'all'])], $query)->get('events');
    expect($state?->page)->toBe(1)->and($state?->chosen)->toBe(['tag' => ['a', 'b']]);

    $state = lists([node('filterloadmore_filter', ['list' => 'events', 'kind' => 'tag']), node('filterloadmore_pages', ['list' => 'events'])], $query)->get('events');
    expect($state?->page)->toBe(2)->and($state?->chosen)->toBe(['tag' => ['a']]);
});

it('leaves lists without a working control alone', function (?array $props) {
    $source = new SourceFake();
    $lists = lists($props === null ? [] : [node('filterloadmore_pages', $props)], ['yl_events_page' => '2'], $source);

    expect($lists->get('events'))->toBeNull()->and($source->asked)->toBe([['posts.customPosts', null]]);
})->with([
    'no control' => [null],
    'another list' => [['list' => 'other']],
    'no list' => [[]],
    'disabled' => [['list' => 'events', 'status' => 'disabled']],
]);

it('treats only the first of two elements with the same id as the list', function () {
    $source = new SourceFake();
    $lists = lists([node('filterloadmore_pages', ['list' => 'events'])], [], $source);
    $lists->prerender(node('grid_item', [], [], 'posts.customPosts'), ['parent' => node('grid', ['id' => 'events'])]);

    expect(array_map(static fn(array $asked): bool => $asked[1] !== null, $source->asked))->toBe([true, false]);
});

it('starts again when the layout is rendered again', function () {
    $source = new SourceFake();
    $control = node('filterloadmore_pages', ['list' => 'events']);
    $item = node('grid_item', [], [], 'posts.customPosts');
    $grid = node('grid', ['id' => 'events'], [$item]);
    $lists = lists([$control], [], $source);
    $lists->prerender(node('layout', [], [$control, $grid]), []);
    $lists->prerender($item, ['parent' => $grid]);

    expect($source->asked[1][1])->not->toBeNull();
});

it('does not use "page" as a filter', function () {
    $state = lists([node('filterloadmore_filter', ['list' => 'events', 'kind' => 'page'])], ['yl_events_page' => '2'])->get('events');

    expect($state?->modes)->toBe([])->and($state?->page)->toBe(1);
});

it('builds the links', function () {
    $lists = lists([node('filterloadmore_filter', ['list' => 'events', 'kind' => 'tag', 'mode' => 'any']), node('filterloadmore_pages', ['list' => 'events'])], ['yl_events_tag' => 'a']);
    $state = $lists->get('events') ?? throw new LogicException();

    expect($lists->url($state, 2))->toBe('/?yl_events_tag=a&yl_events_page=2')
        ->and($lists->url($state, 1, $state->toggle('tag', '2026')))->toBe('/?yl_events_tag=a,2026')
        ->and($lists->url($state, 1, $state->toggle('tag', 'a')))->toBe('/')
        ->and($lists->resetUrl($state))->toBe('/');
});

it('hands the editor\'s settings on under their own names, whatever else the source is', function () {
    $source = new SourceFake();
    $item = (object) ['type' => 'grid_item', 'source' => (object) ['query' => (object) ['name' => 'customArticles', 'arguments' => (object) ['limit' => 3, '5' => 'x']]]];
    $lists = new Lists($source, new Request([], '/'));
    $lists->prerender($item, []);

    expect($source->asked)->toBe([['customArticles', null]])->and($source->arguments)->toBe([['limit' => 3, '5' => 'x']])
        ->and($source->forgotten)->toBe(1); // what an earlier element left is gone before the new question
});

it('asks nothing for an element without a source', function (mixed $source) {
    $fake = new SourceFake();
    (new Lists($fake, new Request([], '/')))->prerender((object) ['type' => 'grid_item', 'source' => $source], ['parent' => 'none']);

    expect($fake->asked)->toBe([])->and($fake->forgotten)->toBe(1);
})->with([null, 'a text', [(object) []], [(object) ['query' => 'customPosts']], [(object) ['query' => (object) ['name' => 5]]]]);

it('drops a question that was never asked at the end of a layout, and only there', function () {
    $source = new SourceFake();
    $lists = new Lists($source, new Request([], '/'));

    $lists->rendered(node('grid'));
    $lists->rendered((object) []);
    expect($source->forgotten)->toBe(0);
    $lists->rendered(node('layout'));
    expect($source->forgotten)->toBe(1);
});

it('finds controls at any depth, and takes the choice of the first filter of a kind', function () {
    $filter = static fn(string $kind, mixed $mode): object => node('filterloadmore_filter', ['list' => 'events', 'kind' => $kind] + ($mode === null ? [] : ['mode' => $mode]));
    $state = lists([
        node('section', [], [node('row', [], [$filter('tag', 'all'), $filter('tag', 'any')])]),
        $filter('category', 'any'), $filter('author', 'one'), $filter('year', 'x'), $filter('month', null), $filter('', 'any'),
        node('filterloadmore_filter', ['list' => 'events', 'kind' => ['tag']]), node('filterloadmore_filter', ['list' => 'events']),
        node('filterloadmore_status', ['list' => 'events', 'kind' => 'state']), node('button', ['list' => 'events', 'kind' => 'button']),
        node('filterloadmore_pages', ['list' => 'events', 'kind' => 'pages']),
    ])->get('events');

    expect($state?->modes)->toBe(['tag' => 'all', 'category' => 'any', 'author' => 'one', 'year' => 'one', 'month' => 'one'])
        ->and($state->paged)->toBeTrue();
});

it('has no list before its items were queried, and none under another or an impossible name', function () {
    $lists = new Lists(new SourceFake(), new Request([], '/'));
    $grid = node('grid', ['id' => 'events']);
    $lists->prerender(node('layout', [], [node('filterloadmore_status', ['list' => 'events']), $grid]), []);
    expect($lists->get('events'))->toBeNull();

    $lists->prerender(node('grid_item', [], [], 'posts.customPosts'), ['parent' => $grid]);
    expect($lists->get('events')?->id)->toBe('events')
        ->and($lists->get('other'))->toBeNull()->and($lists->get(['events']))->toBeNull()->and($lists->get(null))->toBeNull();
});

it('keeps the lists of a page while a widget brings a layout of its own', function () {
    $lists = lists([node('filterloadmore_pages', ['list' => 'events'])], ['yl_events_page' => '3']);
    $lists->prerender(node('layout', [], [node('filterloadmore_pages', ['list' => 'other'])]), []);

    expect($lists->get('events')?->page)->toBe(3);
});

it('builds links for one kind without touching the others', function () {
    $lists = lists([node('filterloadmore_filter', ['list' => 'events', 'kind' => 'tag']), node('filterloadmore_filter', ['list' => 'events', 'kind' => 'category'])], ['yl_events_tag' => 'a', 'yl_events_category' => 'c'], uri: '/news?yl_events_tag=a&yl_events_category=c&yl_events_page=4&q=1');
    $state = $lists->get('events') ?? throw new LogicException();

    expect($lists->url($state))->toBe('/news?q=1&yl_events_tag=a&yl_events_category=c')
        ->and($lists->url($state, 1, ['tag' => []]))->toBe('/news?q=1&yl_events_category=c')
        ->and($lists->resetUrl($state))->toBe('/news?q=1');
});

it('goes on after a child that is no element', function () {
    $lists = new Lists(new SourceFake(), new Request(['yl_events_page' => '2'], '/'));
    $item = node('grid_item', [], [], 'posts.customPosts');
    $grid = node('grid', ['id' => 'events'], [$item]);
    $layout = node('layout', [], [node('filterloadmore_pages', ['list' => 'events']), $grid]);
    array_unshift($layout->children, null, 'a text');
    $lists->prerender($layout, []);
    $lists->prerender($item, ['parent' => $grid]);

    expect($lists->get('events')?->page)->toBe(2);
});
