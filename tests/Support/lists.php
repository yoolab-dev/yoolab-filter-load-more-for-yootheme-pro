<?php

declare(strict_types=1);

// Layouts and the CMS side for the tests of Lists and of the three templates.

use FilterLoadMore\Lists;
use FilterLoadMore\ListSource;
use FilterLoadMore\ListState;
use FilterLoadMore\Request;

/** Remembers what it was asked and answers like a CMS with ten items, three on a page. */
final class SourceFake implements ListSource
{
    /** @var list<array{string, ?ListState}> */
    public array $asked = [];

    /** @var list<array<string, mixed>> the editor's settings, as prepare() got them */
    public array $arguments = [];

    public int $forgotten = 0;

    /** @param array<int|string, string>|null $names the choices of every kind, value => label; null: two of them */
    public function __construct(public int $total = 10, private readonly ?array $names = null) {}

    public function prepare(string $source, array $args, ?ListState $list): void
    {
        $this->asked[] = [$source, $list];
        $this->arguments[] = $args;
        $list?->loaded($this->total, 3, fn(string $kind): array => $this->names ?? ['a' => "{$kind} A", 2026 => "{$kind} 2026"]);
    }

    public function forget(): void
    {
        $this->forgotten++;
    }

    public function accept(string $kind, array $values): array
    {
        return array_values(array_diff($values, ['unknown']));
    }
}

/**
 * @param array<string, mixed> $props
 * @param list<object> $children
 */
function node(string $type, array $props = [], array $children = [], ?string $source = null): object
{
    return (object) (['type' => $type, 'props' => $props, 'children' => $children] + ($source === null ? [] : ['source' => (object) ['query' => (object) ['name' => $source]]]));
}

/**
 * The lists of a layout with these controls above a grid with the id "events", after its items were queried.
 *
 * @param list<object> $controls
 * @param array<string, mixed> $query the visitor's address
 */
function lists(array $controls, array $query = [], ?SourceFake $source = null, string $uri = '/'): Lists
{
    $lists = new Lists($source ?? new SourceFake(), new Request($query, $uri));
    $item = node('grid_item', [], [], 'posts.customPosts');
    $grid = node('grid', ['id' => 'events'], [$item]);
    $lists->prerender(node('layout', [], [node('column', [], [...$controls, $grid])]), []);
    $lists->prerender($item, ['parent' => $grid]);

    return $lists;
}
