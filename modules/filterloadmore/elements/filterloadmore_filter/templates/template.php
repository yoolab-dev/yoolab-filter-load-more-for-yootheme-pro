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

$kind = is_string($props['kind'] ?? null) ? $props['kind'] : '';
$chosen = $list->chosen[$kind] ?? [];
$items = [];
$item = static function (string $value, string $text, bool $on, string $url) use ($kind, &$items): void {
    $link = View::link($url, $text, 'replace', "{$kind}:{$value}", ['rel' => 'nofollow'] + ($on ? ['aria-current' => 'true'] : []));
    $items[] = '<li class="el-item' . ($on ? ' uk-active' : '') . "\">{$link}</li>";
};

$choices = $list->choices($kind);
$all = View::text($props['all'] ?? null);
if ($all !== '' && ($choices !== [] || $chosen !== [])) {
    $item('', $all, $chosen === [], app(Lists::class)->url($list, 1, [$kind => []]));
}
foreach ($choices as $value => $text) {
    $item((string) $value, $text, in_array((string) $value, $chosen, true), app(Lists::class)->url($list, 1, $list->toggle($kind, (string) $value)));
}

$el = $this->el('nav', [
    'aria-label' => View::text($props['label'] ?? null, 'Filter'),
    'data-yoolab-list' => $list->id,
]);
$class = match ($props['style'] ?? '') {
    'pill' => 'uk-subnav uk-subnav-pill',
    'divider' => 'uk-subnav uk-subnav-divider',
    'tab' => 'uk-tab',
    default => 'uk-subnav',
};
$nav = '<ul class="' . $class . ' uk-margin-remove-bottom' . View::align($props) . '" data-yoolab-swap>' . implode('', $items) . '</ul>';

// YOOtheme's element builder escapes attributes; View::link() escapes every value.
echo $el($props, $attrs, $nav); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
