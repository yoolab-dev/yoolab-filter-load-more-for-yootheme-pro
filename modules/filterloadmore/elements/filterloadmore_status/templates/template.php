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

$text = $list->shown() === 0
    ? View::text($props['empty'] ?? null, 'Nothing matches your choice.')
    : View::status(View::text($props['text'] ?? null, '{shown} of {total}'), $list);
$reset = View::text($props['reset'] ?? null);
$link = $reset !== '' && ($list->isFiltered() || $list->shown() === 0 && $list->page > 1)
    ? ' ' . View::link(app(Lists::class)->resetUrl($list), $reset, 'replace', 'reset', ['class' => 'el-link'])
    : '';

$el = $this->el('div', ['data-yoolab-list' => $list->id]);

// The status region stays in the page and only its text changes, or screen readers would not announce it.
echo $el($props, $attrs, '<span role="status" data-yoolab-text>' . View::escape($text) . '</span><span data-yoolab-swap>' . $link . '</span>'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
