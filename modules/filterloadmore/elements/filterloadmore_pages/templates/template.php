<?php

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var YOOtheme\View        $this
 */

use FilterLoadMore\Lists;
use FilterLoadMore\View;

use function YOOtheme\app;

// Loaded by YOOtheme inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

// Variables below are local to YOOtheme's View::render() scope, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$list = app(Lists::class)->get($props['list'] ?? null);
if ($list === null) {
    if (app(YOOtheme\Config::class)->get('app.isCustomizer')) {
        echo $this->el('div')($props, $attrs, View::hint($props['list'] ?? null)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    return;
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
    $content = View::link(app(Lists::class)->url($list, $list->page + 1), View::text($props['button'] ?? null, 'Load more'), 'append', 'more', ['class' => "el-button uk-button uk-button-{$style}{$size}"]);
}

$el = $this->el($numbers ? 'nav' : 'div', [
    'aria-label' => $numbers ? View::text($props['label'] ?? null, 'Pages') : null,
    'data-yoolab-list' => $list->id,
]);

// YOOtheme's element builder escapes attributes; View::link() escapes every value.
echo $el($props, $attrs, '<div data-yoolab-swap>' . $content . '</div>'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
