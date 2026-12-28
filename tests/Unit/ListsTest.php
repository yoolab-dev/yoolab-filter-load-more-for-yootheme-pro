<?php

declare(strict_types=1);

use FilterLoadMore\Lists;
use FilterLoadMore\ListSource;
use FilterLoadMore\ListState;
use FilterLoadMore\Request;

/** Remembers what it was asked and answers like a CMS with ten items. */
function source(): ListSource
{
    return new class implements ListSource {
        /** @var list<array{string, ?ListState}> */
        public array $asked = [];

        public function prepare(string $source, array $args, ?ListState $list): void
        {
            $this->asked[] = [$source, $list];
            $list?->loaded(10, 3, static fn(string $kind): array => ['a' => "{$kind} A", 2026 => "{$kind} 2026"]);
        }

        public function forget(): void {}

        public function accept(string $kind, array $values): array
        {
            return array_values(array_diff($values, ['unknown']));
        }
    };
}

function node(string $type, array $props = [], array $children = [], ?string $source = null): object
{
    return (object) (['type' => $type, 'props' => $props, 'children' => $children] + ($source === null ? [] : ['source' => (object) ['query' => (object) ['name' => $source]]]));
}

/** @param list<object> $controls */
function lists(array $controls, array $query, ?ListSource $source = null): Lists
{
    $lists = new Lists($source ?? source(), new Request($query, '/'));
    $item = node('grid_item', [], [], 'posts.customPosts');
    $grid = node('grid', ['id' => 'events'], [$item]);
    $lists->prerender(node('layout', [], [node('column', [], [...$controls, $grid])]), []);
    $lists->prerender($item, ['parent' => $grid]);

    return $lists;
}

it('takes from the address only what a control asks for', function () {
    $query = ['yl_events_page' => '2', 'yl_events_tag' => 'a,b,unknown', 'yl_events_category' => 'c'];

    $state = lists([node('filterloadmore_filter', ['list' => 'events', 'kind' => 'tag', 'mode' => 'all'])], $query)->get('events');
    expect($state?->page)->toBe(1)->and($state?->chosen)->toBe(['tag' => ['a', 'b']]);

    $state = lists([node('filterloadmore_filter', ['list' => 'events', 'kind' => 'tag']), node('filterloadmore_pages', ['list' => 'events'])], $query)->get('events');
    expect($state?->page)->toBe(2)->and($state?->chosen)->toBe(['tag' => ['a']]);
});

it('leaves lists without a working control alone', function (?array $props) {
    $source = source();
    $lists = lists($props === null ? [] : [node('filterloadmore_pages', $props)], ['yl_events_page' => '2'], $source);

    expect($lists->get('events'))->toBeNull()->and($source->asked)->toBe([['posts.customPosts', null]]);
})->with([
    'no control' => [null],
    'another list' => [['list' => 'other']],
    'no list' => [[]],
    'disabled' => [['list' => 'events', 'status' => 'disabled']],
]);

it('treats only the first of two elements with the same id as the list', function () {
    $source = source();
    $lists = lists([node('filterloadmore_pages', ['list' => 'events'])], [], $source);
    $lists->prerender(node('grid_item', [], [], 'posts.customPosts'), ['parent' => node('grid', ['id' => 'events'])]);

    expect(array_map(static fn(array $asked): bool => $asked[1] !== null, $source->asked))->toBe([true, false]);
});

it('starts again when the layout is rendered again', function () {
    $source = source();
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
