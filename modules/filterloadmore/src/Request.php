<?php

declare(strict_types=1);

namespace FilterLoadMore;

/**
 * The visitor's choices, which live in the URL: ?yl_<list id>_page=2&yl_<list id>_<kind>=club,events
 * Everything here comes from the visitor: values are only split and bounded, the CMS module checks that they exist.
 */
final class Request
{
    public const PAGE = 'page';

    /** A list's HTML id. No underscore: it separates the id from the kind in a parameter's name. */
    private const ID = '[A-Za-z][A-Za-z0-9-]{0,40}';

    /** The kind is "page" or what to filter by; WordPress allows 32 characters in a taxonomy's name. */
    private const NAME = '/^yl_(' . self::ID . ')_([a-z0-9_-]{1,32})$/';

    private const MAX_PAGE = 10000;
    private const MAX_VALUES = 10;
    private const MAX_LENGTH = 200;

    /** Campaign parameters: links built from the current address would spread them over the site. */
    private const TRACKING = '/^(utm_\w+|gclid|gbraid|wbraid|fbclid|msclkid|srsltid|mc_[ce]id|_gl)$/';

    /**
     * Room in each link for the rest of the address, in bytes of HTML. A page can have hundreds of links, so without a limit one
     * long address (8 KB) makes an answer of many megabytes, and page caches keep one for every such address.
     */
    private const MAX_REST = 2000;

    /** @var array{string, list<array{string, string}>}|null see rest() */
    private ?array $rest = null;

    /** @param array<mixed> $query */
    public function __construct(private readonly array $query, private readonly string $uri) {}

    public static function current(): self
    {
        // Read only: the values are validated by page(), values() and the CMS module, the address is escaped in the templates.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return new self($_GET, is_string($uri) ? $uri : '/');
    }

    /** The id if a list can have it, else ''. */
    public static function id(mixed $value): string
    {
        return is_string($value) && preg_match('/^' . self::ID . '$/D', $value) === 1 ? $value : '';
    }

    public function page(string $id): int
    {
        $value = $this->query["yl_{$id}_" . self::PAGE] ?? '1';

        return is_string($value) && ctype_digit($value) ? min(max(1, (int) $value), self::MAX_PAGE) : 1;
    }

    /** @return list<string> */
    public function values(string $id, string $kind): array
    {
        $value = $this->query["yl_{$id}_{$kind}"] ?? '';
        if (!is_string($value)) {
            return [];
        }
        $values = array_filter(array_map(trim(...), explode(',', $value)), static fn(string $v): bool => $v !== '' && strlen($v) <= self::MAX_LENGTH);

        return array_slice(array_values(array_unique($values)), 0, self::MAX_VALUES);
    }

    /**
     * Names of our parameters in this request. Joomla's view cache must know them.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_values(array_filter(array_map(strval(...), array_keys($this->query)), static fn(string $name): bool => preg_match(self::NAME, $name) === 1));
    }

    /** Is a filter set? Every combination is one more address with the same items, so search engines should skip it. */
    public function isFiltered(): bool
    {
        foreach ($this->names() as $name) {
            if (preg_match(self::NAME, $name, $match) === 1 && $match[2] !== self::PAGE && ($this->query[$name] ?? '') !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * The current address with other choices for one list; a page of 1 and an empty kind leave the address.
     * Not escaped for HTML.
     *
     * @param array<string, list<string>> $kinds every kind of the list, chosen or not
     */
    public function url(string $id, int $page, array $kinds): string
    {
        $own = ["yl_{$id}_" . self::PAGE => true];
        foreach ($kinds as $kind => $values) {
            $own["yl_{$id}_{$kind}"] = true;
        }

        [$path, $rest] = $this->rest ??= $this->rest();
        $pairs = [];
        foreach ($rest as [$name, $pair]) {
            if (!isset($own[$name])) {
                $pairs[] = $pair;
            }
        }
        foreach ($kinds as $kind => $values) {
            if ($values !== []) {
                $pairs[] = "yl_{$id}_{$kind}=" . implode(',', array_map(rawurlencode(...), $values));
            }
        }
        if ($page > 1) {
            $pairs[] = "yl_{$id}_" . self::PAGE . "={$page}";
        }

        return $path . ($pairs === [] ? ($path === '' ? '?' : '') : '?' . implode('&', $pairs));
    }

    /**
     * The current address without campaign parameters: its path, and the parameters that fit into a link, by decoded name.
     *
     * @return array{string, list<array{string, string}>}
     */
    private function rest(): array
    {
        [$path, $query] = explode('?', (string) preg_replace('~^https?://[^/?]+~i', '', explode('#', $this->uri, 2)[0]), 2) + ['', ''];
        // Always a path on this site: "//host" and "/\host" would lead to another one. Too long: "?…" means the same page.
        $path = '/' . ltrim($path, '/\\');
        $size = static fn(string $part): int => strlen(View::escape($part));

        $rest = [];
        $room = self::MAX_REST;
        foreach (explode('&', $query) as $pair) {
            $name = urldecode(explode('=', $pair, 2)[0]);
            if ($pair === '' || strlen($pair) > $room || preg_match(self::TRACKING, $name) === 1) {
                continue;
            }
            $bytes = $size("&{$pair}");
            if ($bytes <= $room) {
                $rest[] = [$name, $pair];
                $room -= $bytes;
            }
        }

        return [$size($path) > self::MAX_REST ? '' : $path, $rest];
    }
}
