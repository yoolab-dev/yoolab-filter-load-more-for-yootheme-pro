<?php

declare(strict_types=1);

// Element files and bootstraps exit outside a CMS.
defined('_JEXEC') || define('_JEXEC', 1);

/** @return list<string> every text the editor shows from our elements and sort fields */
function editorTexts(): array
{
    $texts = [];
    $walk = static function (mixed $value) use (&$walk, &$texts): void {
        foreach (is_array($value) ? $value : [] as $key => $item) {
            if (in_array($key, ['title', 'label', 'description', 'text'], true) && is_string($item)) {
                $texts[] = $item;
            }
            if ($key === 'options' && is_array($item)) {
                array_push($texts, ...array_filter(array_keys($item), is_string(...)));
            }
            $walk($item);
        }
    };
    foreach (glob(dirname(__DIR__) . '/modules/filterloadmore/elements/*/element.php') ?: [] as $file) {
        $element = require $file;
        unset($element['defaults']);
        $walk($element);
    }
    $walk(FilterLoadMore\OrderFields::config([]));

    return array_values(array_unique(array_filter($texts, static fn(string $text): bool => $text !== 'CSS')));
}
