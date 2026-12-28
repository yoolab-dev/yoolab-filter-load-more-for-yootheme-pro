<?php

declare(strict_types=1);

namespace FilterLoadMore\Wordpress;

use YOOtheme\Builder\BuilderConfig;
use YOOtheme\Builder\Wordpress\Source\Helper;

defined('ABSPATH') || exit;

/** What a List Filter can filter by: the taxonomies that YOOtheme offers for its own content. */
final class ListKinds
{
    /** @param BuilderConfig $config without a type: YOOtheme's container would build BuilderConfig inside itself, without end */
    public static function handle($config): void
    {
        $kinds = [];
        foreach (Helper::getTaxonomies() as $name => $taxonomy) {
            $kinds[] = ['text' => "{$taxonomy->label} ({$name})", 'value' => (string) $name];
        }
        $config->merge(['yoolabListKinds' => $kinds]);
    }
}
