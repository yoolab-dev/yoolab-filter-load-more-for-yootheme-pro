<?php

declare(strict_types=1);

namespace FilterLoadMore\Wordpress;

use FilterLoadMore\ListSource;
use FilterLoadMore\Request;
use YOOtheme\Builder\BuilderConfig;

defined('ABSPATH') || exit;

// Directly, not through YOOtheme's 'filters': it would build WP objects of its own for typed parameters.
add_filter('wp_robots', static fn(array $robots): array => Request::current()->isFiltered() ? wp_robots_no_robots($robots) : $robots);
add_filter('wp_headers', static fn(array $headers): array => Request::current()->isFiltered() ? ['X-Robots-Tag' => 'noindex, follow'] + $headers : $headers);

return [
    'events' => [
        'source.init' => [PostOrder::class => ['register', -10]], // after YOOtheme's own types
        BuilderConfig::class => [ListKinds::class => 'handle'],
    ],

    'services' => [
        ListSource::class => static fn(): ListSource => new PostLists(),
    ],
];
