<?php

declare(strict_types=1);

use FilterLoadMore\ListState;

function state(int $total, int $limit, int $page = 1): ListState
{
    $state = new ListState('events', ['tag' => ListState::ALL, 'category' => ListState::ONE]);
    $state->loaded($total, $limit, static fn(string $kind): array => ['a' => $kind]);
    $state->page = $page;

    return $state;
}

it('counts pages and items', function (int $total, int $limit, int $page, int $pages, int $shown) {
    $state = state($total, $limit, $page);

    expect($state->pages())->toBe($pages)->and($state->shown())->toBe($shown);
})->with([[28, 3, 1, 10, 3], [28, 3, 10, 10, 28], [28, 3, 11, 10, 0], [0, 3, 1, 0, 0], [3, 3, 1, 1, 3], [-2, 3, 1, 0, 0]]);

it('adds, replaces and removes a choice', function () {
    $state = state(9, 3);
    $state->chosen = ['tag' => ['a'], 'category' => ['x']];

    expect($state->toggle('tag', 'b'))->toBe(['tag' => ['a', 'b'], 'category' => ['x']])
        ->and($state->toggle('category', 'y')['category'])->toBe(['y'])
        ->and($state->toggle('category', 'x')['category'])->toBe([])
        ->and($state->isFiltered())->toBeTrue();
});

it('looks for further choices without the kind they would replace', function () {
    $state = state(9, 3);
    $state->chosen = ['tag' => ['a'], 'category' => ['x']];

    expect($state->limitsFor('tag'))->toBe(['tag' => ['a'], 'category' => ['x']])->and($state->limitsFor('category'))->toBe(['tag' => ['a']]);
});

it('offers choices only for its own kinds', function () {
    expect(state(9, 3)->choices('tag'))->toBe(['a' => 'tag'])
        ->and(state(9, 3)->choices('author'))->toBe([])
        ->and((new ListState('events', ['tag' => ListState::ONE]))->choices('tag'))->toBe([]);
});
