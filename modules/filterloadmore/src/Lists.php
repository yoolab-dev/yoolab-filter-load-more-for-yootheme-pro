<?php

declare(strict_types=1);

namespace FilterLoadMore;

/**
 * The lists that our elements control. A list is an element with an HTML id whose items use a "Custom Posts" (WordPress) or
 * "Custom Articles" (Joomla) source. YOOtheme queries the items of a whole layout before it prints any of it, so our elements
 * may stand above or below their list.
 */
final class Lists
{
    private const FILTER = 'filterloadmore_filter';
    private const PAGES = 'filterloadmore_pages';
    private const STATUS = 'filterloadmore_status';

    /** @var array<string, ListState> */
    private array $lists = [];

    public function __construct(private readonly ListSource $source, private readonly Request $request) {}

    /** @param array<mixed> $params */
    public function prerender(object $node, array $params): void
    {
        $this->source->forget();
        if (($node->type ?? '') === 'layout') {
            $found = [];
            $this->collect($node, $found);
            $this->lists = $found + $this->lists;

            return;
        }
        $query = self::object(((array) ($node->source ?? []))['query'] ?? null);
        $source = $query->name ?? null;
        if (!is_string($source)) {
            return;
        }

        $parent = self::object($params['parent'] ?? null);
        $list = $this->lists[Request::id(((array) ($parent->props ?? []))['id'] ?? '')] ?? null;
        if ($list?->total !== null) {
            $list = null; // a second element with the same id: only the first one is the list
        }
        if ($list !== null) {
            $list->page = $list->paged ? $this->request->page($list->id) : 1;
            foreach ($list->modes as $kind => $mode) {
                $values = $this->source->accept($kind, $this->request->values($list->id, $kind));
                $list->chosen[$kind] = $mode === ListState::ONE ? array_slice($values, 0, 1) : $values;
            }
        }
        $arguments = [];
        foreach ((array) ($query->arguments ?? []) as $name => $value) {
            $arguments[(string) $name] = $value;
        }
        $this->source->prepare($source, $arguments, $list);
    }

    private static function object(mixed $value): ?object
    {
        return is_object($value) ? $value : null;
    }

    public function rendered(object $node): void
    {
        if (($node->type ?? '') === 'layout') {
            $this->source->forget();
        }
    }

    /** Null when the layout has no such list. */
    public function get(mixed $id): ?ListState
    {
        $list = $this->lists[Request::id($id)] ?? null;

        return $list?->total === null ? null : $list;
    }

    /** @param array<string, list<string>>|null $chosen null: as they are now */
    public function url(ListState $list, int $page = 1, ?array $chosen = null): string
    {
        return $this->request->url($list->id, $page, ($chosen ?? $list->chosen) + $list->chosen);
    }

    /** The address without any choice. */
    public function resetUrl(ListState $list): string
    {
        return $this->request->url($list->id, 1, array_map(static fn(): array => [], $list->chosen));
    }

    /** @param array<string, ListState> $found */
    private function collect(object $node, array &$found): void
    {
        foreach ((array) ($node->children ?? []) as $child) {
            if (!is_object($child)) {
                continue;
            }
            $props = (array) ($child->props ?? []);
            $type = $child->type ?? '';
            $id = in_array($type, [self::FILTER, self::PAGES, self::STATUS], true) && ($props['status'] ?? '') !== 'disabled' ? Request::id($props['list'] ?? '') : '';
            if ($id !== '') {
                $list = $found[$id] ??= new ListState($id);
                $kind = $props['kind'] ?? '';
                if ($type === self::PAGES) {
                    $list->paged = true;
                } elseif ($type === self::FILTER && is_string($kind) && $kind !== '' && $kind !== Request::PAGE) {
                    $mode = $props['mode'] ?? '';
                    $list->modes[$kind] ??= in_array($mode, [ListState::ANY, ListState::ALL], true) ? $mode : ListState::ONE;
                }
            }
            $this->collect($child, $found);
        }
    }
}
