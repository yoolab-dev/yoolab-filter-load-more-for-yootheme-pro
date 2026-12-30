<?php

declare(strict_types=1);

namespace FilterLoadMore\Wordpress;

use FilterLoadMore\ListSource;
use YOOtheme\Builder\BuilderConfig;

defined('ABSPATH') || exit;

return [
    'events' => [
        'source.init' => [PostOrder::class => ['register', -10]], // after YOOtheme's own types
        BuilderConfig::class => [ListKinds::class => 'handle'],
    ],

    'services' => [
        ListSource::class => static fn(): ListSource => new PostLists(),
    ],
];
