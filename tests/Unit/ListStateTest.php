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

it('asks the site for the choices of a kind once', function () {
    $asked = [];
    $state = new ListState('events', ['tag' => ListState::ANY]);
    $state->loaded(9, 3, function (string $kind) use (&$asked): array {
        $asked[] = $kind;

        return ['a' => 'A'];
    });
    $state->choices('tag');
    $state->choices('tag');
    $state->choices('author'); // no filter of this list: not a question the address can make us ask

    expect($asked)->toBe(['tag']);
});

it('is new and empty until its items were queried', function () {
    $state = new ListState('events');

    expect($state->page)->toBe(1)->and($state->limit)->toBe(1)->and($state->total)->toBeNull()->and($state->paged)->toBeFalse()->and($state->modes)->toBe([])
        ->and($state->pages())->toBe(0)->and($state->shown())->toBe(0)->and($state->isFiltered())->toBeFalse();
});

it('counts a list without items as empty, not as unknown', function () {
    expect(state(-2, 3)->total)->toBe(0)->and(state(0, 3)->shown())->toBe(0);
});

it('is not filtered by a kind without a choice', function () {
    $state = state(9, 3);
    $state->chosen = ['tag' => [], 'category' => []];
    expect($state->isFiltered())->toBeFalse();
    $state->chosen = ['tag' => [], 'category' => ['x']];
    expect($state->isFiltered())->toBeTrue();
});

it('takes one choice out and keeps the order of the others', function () {
    $state = state(9, 3);
    $state->chosen = ['category' => ['x'], 'tag' => ['a', 'b', 'c']];

    expect($state->toggle('tag', 'a'))->toBe(['tag' => ['b', 'c'], 'category' => ['x']])
        ->and($state->toggle('author', '7'))->toBe(['author' => ['7'], 'category' => ['x'], 'tag' => ['a', 'b', 'c']]) // a kind nobody set up: one at a time
        ->and($state->limitsFor('author'))->toBe($state->chosen);
});

it('looks for further choices of "any" without the ones already chosen', function () {
    $state = new ListState('events', ['tag' => ListState::ANY, 'category' => ListState::ALL]);
    $state->chosen = ['tag' => ['a'], 'category' => ['x'], 'year' => ['2026']];

    expect($state->limitsFor('tag'))->toBe(['category' => ['x'], 'year' => ['2026']])->and($state->limitsFor('category'))->toBe($state->chosen)
        ->and($state->limitsFor('year'))->toBe(['tag' => ['a'], 'category' => ['x']]);
});
