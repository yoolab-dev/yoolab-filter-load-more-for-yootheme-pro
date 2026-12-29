<?php

declare(strict_types=1);

namespace FilterLoadMore;

/** One list on the page: what the visitor chose and, once its items are loaded, how many there are. */
final class ListState
{
    /** One choice at a time. */
    public const ONE = 'one';
    /** Several choices, an item needs one of them. */
    public const ANY = 'any';
    /** Several choices, an item needs all of them. */
    public const ALL = 'all';

    public int $page = 1;

    /** @var array<string, list<string>> what the visitor chose, per kind; every kind of the list is in here */
    public array $chosen = [];

    /** @var int<1, max> items per page */
    public int $limit = 1;

    /** Matching items on all pages, null until the list has been queried. */
    public ?int $total = null;

    /** @var array<string, array<int|string, string>> */
    private array $choices = [];

    /** @var (\Closure(string): array<int|string, string>)|null */
    private ?\Closure $load = null;

    /** @param array<string, self::ONE|self::ANY|self::ALL> $modes per kind */
    public function __construct(public readonly string $id, public array $modes = [], public bool $paged = false) {}

    /**
     * @param int<1, max> $limit
     * @param \Closure(string): array<int|string, string> $choices choices of a kind: value => label
     */
    public function loaded(int $total, int $limit, \Closure $choices): void
    {
        $this->total = max(0, $total);
        $this->limit = $limit;
        $this->load = $choices;
    }

    public function pages(): int
    {
        return (int) ceil(($this->total ?? 0) / $this->limit);
    }

    /** Items up to and including this page; 0 on a page after the last one. */
    public function shown(): int
    {
        return $this->page > $this->pages() ? 0 : min($this->total ?? 0, $this->page * $this->limit);
    }

    public function isFiltered(): bool
    {
        return array_filter($this->chosen) !== [];
    }

    /**
     * Choices that leave at least one item. PHP turns a value like "2026" into an integer key.
     *
     * @return array<int|string, string>
     */
    public function choices(string $kind): array
    {
        return $this->choices[$kind] ??= $this->load === null || !isset($this->modes[$kind]) ? [] : ($this->load)($kind);
    }

    /**
     * The choices of a kind after a click on one of them.
     *
     * @return array<string, list<string>>
     */
    public function toggle(string $kind, string $value): array
    {
        $chosen = $this->chosen[$kind] ?? [];
        if (in_array($value, $chosen, true)) {
            $chosen = array_values(array_diff($chosen, [$value]));
        } else {
            $chosen = ($this->modes[$kind] ?? self::ONE) === self::ONE ? [$value] : [...$chosen, $value];
        }

        return [$kind => $chosen] + $this->chosen;
    }

    /**
     * What limits the items while the choices of $kind are collected. A second choice of the same kind replaces the first one
     * or adds items, unless an item needs all of them.
     *
     * @return array<string, list<string>>
     */
    public function limitsFor(string $kind): array
    {
        return ($this->modes[$kind] ?? self::ONE) === self::ALL ? $this->chosen : array_diff_key($this->chosen, [$kind => true]);
    }
}
