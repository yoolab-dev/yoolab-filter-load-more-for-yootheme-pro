<?php

declare(strict_types=1);

namespace FilterLoadMore\Joomla;

use FilterLoadMore\ListSource;
use Joomla\Database\DatabaseDriver;
use YOOtheme\Builder\BuilderConfig;
use YOOtheme\Builder\Joomla\Source\Model\ArticlesModel;

defined('_JEXEC') || exit;

return [
    'events' => [
        'source.init' => [ArticleOrder::class => ['register', -10]], // after YOOtheme's own types
        BuilderConfig::class => [ListKinds::class => 'handle'],
    ],

    'services' => [
        ArticleLists::class => static fn(DatabaseDriver $db): ArticleLists => new ArticleLists($db),
        ListSource::class => static fn(ArticleLists $lists): ListSource => $lists,
    ],

    'extend' => [
        // Wrapped, not replaced: YOOtheme (or another plugin) still builds the query.
        ArticlesModel::class => Articles::wrap(...),
    ],
];
