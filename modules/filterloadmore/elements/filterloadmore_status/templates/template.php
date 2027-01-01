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
echo Guard::run('status', function () use ($props, $attrs) {
    $list = app(Lists::class)->get($props['list'] ?? null);
    if ($list === null) {
        return app(YOOtheme\Config::class)->get('app.isCustomizer') ? $this->el('div')($props, $attrs, View::hint($props['list'] ?? null, Texts::locale())) : '';
    }

    $text = $list->shown() === 0
        ? Texts::field($props['empty'] ?? null, 'Nothing matches your choice.')
        : View::status(Texts::field($props['text'] ?? null, '{shown} of {total}'), $list);
    $reset = Texts::field($props['reset'] ?? null, 'Clear filters', optional: true);
    $link = $reset !== '' && ($list->isFiltered() || $list->shown() === 0 && $list->page > 1)
        ? ' ' . View::link(app(Lists::class)->resetUrl($list), $reset, 'replace', 'reset', ['class' => 'el-link'])
        : '';

    $el = $this->el('div', ['data-yoolab-list' => $list->id]);

    // The status region stays in the page and only its text changes, or screen readers would not announce it.
    return $el($props, $attrs, '<span role="status" data-yoolab-text>' . View::escape($text) . '</span><span data-yoolab-swap>' . $link . '</span>');
}, '');
// end
