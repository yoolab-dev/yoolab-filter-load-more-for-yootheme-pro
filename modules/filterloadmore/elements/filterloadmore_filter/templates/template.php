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
echo Guard::run('filter', function () use ($props, $attrs) {
    $list = app(Lists::class)->get($props['list'] ?? null);
    if ($list === null) {
        return app(YOOtheme\Config::class)->get('app.isCustomizer') ? $this->el('div')($props, $attrs, View::hint($props['list'] ?? null, Texts::locale())) : '';
    }

    $kind = is_string($props['kind'] ?? null) ? $props['kind'] : '';
    $chosen = $list->chosen[$kind] ?? [];
    $items = [];
    $item = static function (string $value, string $text, bool $on, string $url) use ($kind, &$items): void {
        $link = View::link($url, $text, 'replace', "{$kind}:{$value}", ['rel' => 'nofollow'] + ($on ? ['aria-current' => 'true'] : []));
        $items[] = '<li class="el-item' . ($on ? ' uk-active' : '') . "\">{$link}</li>";
    };

    $choices = $list->choices($kind);
    $all = Texts::field($props['all'] ?? null, 'All', optional: true);
    if ($all !== '' && ($choices !== [] || $chosen !== [])) {
        $item('', $all, $chosen === [], app(Lists::class)->url($list, 1, [$kind => []]));
    }
    foreach ($choices as $value => $text) {
        $item((string) $value, $text, in_array((string) $value, $chosen, true), app(Lists::class)->url($list, 1, $list->toggle($kind, (string) $value)));
    }

    $el = $this->el('nav', [
        'aria-label' => Texts::field($props['label'] ?? null, 'Filter'),
        'data-yoolab-list' => $list->id,
    ]);
    $class = match ($props['style'] ?? '') {
        'pill' => 'uk-subnav uk-subnav-pill',
        'divider' => 'uk-subnav uk-subnav-divider',
        'tab' => 'uk-tab',
        default => 'uk-subnav',
    };
    $nav = '<ul class="' . $class . ' uk-margin-remove-bottom' . View::align($props) . '" data-yoolab-swap>' . implode('', $items) . '</ul>';

    return $el($props, $attrs, $nav);
}, '');
// end
