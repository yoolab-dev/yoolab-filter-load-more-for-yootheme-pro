<?php

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var YOOtheme\View        $this
 */

use FilterLoadMore\Guard;
use FilterLoadMore\Lists;
use FilterLoadMore\Texts;
use FilterLoadMore\View;

use function YOOtheme\app;

// Loaded by YOOtheme inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

// After a fault this element prints nothing; the page and the list stay.
// YOOtheme's element builder escapes attributes; View::link() escapes every value.
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
echo Guard::run('pages', function () use ($props, $attrs) {
    $list = app(Lists::class)->get($props['list'] ?? null);
    if ($list === null) {
        return app(YOOtheme\Config::class)->get('app.isCustomizer') ? $this->el('div')($props, $attrs, View::hint($props['list'] ?? null, Texts::locale())) : '';
    }

    $numbers = ($props['variant'] ?? '') === 'numbers';
    $content = '';
    if ($numbers && $list->pages() > 1) {
        $items = '';
        foreach (View::pageNumbers($list->page, $list->pages()) as $number) {
            $items .= match (true) {
                $number === null => '<li class="uk-disabled"><span>…</span></li>',
                $number === $list->page => '<li class="uk-active"><span aria-current="page">' . $number . '</span></li>',
                default => '<li>' . View::link(app(Lists::class)->url($list, $number), (string) $number, 'replace', "page:{$number}") . '</li>',
            };
        }
        $content = '<ul class="uk-pagination uk-margin-remove-bottom' . View::align($props) . "\">{$items}</ul>";
    } elseif (!$numbers && $list->page < $list->pages()) {
        $style = in_array($props['button_style'] ?? '', ['primary', 'secondary', 'text'], true) ? $props['button_style'] : 'default';
        $size = $style !== 'text' && in_array($props['button_size'] ?? '', ['small', 'large'], true) ? " uk-button-{$props['button_size']}" : '';
        $content = View::link(app(Lists::class)->url($list, $list->page + 1), Texts::field($props['button'] ?? null, 'Load more'), 'append', 'more', ['class' => "el-button uk-button uk-button-{$style}{$size}"]);
    }

    $el = $this->el($numbers ? 'nav' : 'div', [
        'aria-label' => $numbers ? Texts::field($props['label'] ?? null, 'Pages') : null,
        'data-yoolab-list' => $list->id,
    ]);

    return $el($props, $attrs, '<div data-yoolab-swap>' . $content . '</div>');
}, '');
// end
