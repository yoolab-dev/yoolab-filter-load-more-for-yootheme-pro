<?php

declare(strict_types=1);

namespace FilterLoadMore;

/** What the three templates share. Every method returns safe HTML. */
final class View
{
    /**
     * YOOtheme's text alignment setting for a flex list, which ignores the alignment class of its parent.
     *
     * @param array<string, mixed> $props
     */
    public static function align(array $props): string
    {
        $side = static fn(string $name): string => in_array($props[$name] ?? '', ['left', 'center', 'right'], true) ? $props[$name] : '';
        $breakpoint = in_array($props['text_align_breakpoint'] ?? '', ['s', 'm', 'l', 'xl'], true) ? "@{$props['text_align_breakpoint']}" : '';
        $align = $side('text_align');
        $fallback = $side('text_align_fallback');

        return $align === '' ? '' : " uk-flex-{$align}{$breakpoint}" . ($breakpoint !== '' && $fallback !== '' ? " uk-flex-{$fallback}" : '');
    }

    public static function text(mixed $value, string $default = ''): string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : $default;
    }

    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * A link that lists.js turns into a request in the background. "append" adds the items, "replace" swaps them.
     *
     * @param array<string, string> $attributes
     */
    public static function link(string $url, string $text, string $go, string $key, array $attributes = []): string
    {
        $html = '';
        foreach (['href' => $url, 'data-yoolab-go' => $go, 'data-yoolab-key' => $key] + $attributes as $name => $value) {
            $html .= " {$name}=\"" . self::escape($value) . '"';
        }

        return "<a{$html}>" . self::escape($text) . '</a>';
    }

    /**
     * Page numbers to print: the first, the last and those around the current one; null is a gap.
     *
     * @return list<int|null>
     */
    public static function pageNumbers(int $page, int $pages): array
    {
        $wanted = array_unique(array_filter([1, ...range($page - 2, $page + 2), $pages], static fn(int $n): bool => $n >= 1 && $n <= $pages));
        sort($wanted);
        $numbers = [];
        $last = 0;
        foreach ($wanted as $n) {
            if ($n === $last + 2) {
                $numbers[] = $n - 1; // a gap of one page is as wide as its number
            } elseif ($n > $last + 2) {
                $numbers[] = null;
            }
            $numbers[] = $last = $n;
        }

        return $numbers;
    }

    /** Fills {shown}, {total}, {page} and {pages}. Not escaped. */
    public static function status(string $text, ListState $list): string
    {
        return strtr($text, [
            '{shown}' => (string) $list->shown(),
            '{total}' => (string) $list->total,
            '{page}' => (string) $list->page,
            '{pages}' => (string) $list->pages(),
        ]);
    }

    /** Shown in the editor's preview only: an element without its list prints nothing on the site. */
    public static function hint(mixed $id, string $locale = ''): string
    {
        $text = Request::id($id) === ''
            ? Texts::get('Set the List ID: the ID (Advanced tab) of the element that shows the list. Letters, digits and hyphens.', $locale)
            : sprintf(Texts::get('No list with the ID "%s" in this layout. It must be the parent element (a Grid, for example) of items that use Custom Posts or Custom Articles.', $locale), Request::id($id));

        return '<div class="uk-alert uk-alert-warning">' . self::escape($text) . '</div>';
    }
}
