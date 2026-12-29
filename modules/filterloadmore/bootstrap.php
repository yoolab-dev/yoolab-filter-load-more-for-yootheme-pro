<?php

declare(strict_types=1);

namespace FilterLoadMore;

use YOOtheme\Builder;
use YOOtheme\Path;

use function YOOtheme\app;

// Loaded by YOOtheme inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

return [
    'events' => [
        // Before YOOtheme sends its locales to the editor (priority -20).
        'customizer.init' => [Translations::class => ['@handle', -10]],
    ],

    'services' => [
        Request::class => static fn(): Request => Request::current(),
        // ListSource comes from the CMS module.
        Lists::class => static fn(ListSource $source, Request $request): Lists => new Lists($source, $request),
    ],

    'extend' => [
        Builder::class => static function (Builder $builder): void {
            $builder->addTypePath(Path::get('./elements/*/element.php', __DIR__));

            // First in "prerender", so it runs before YOOtheme's own source transform queries the items. A closure: the CMS
            // module registers ListSource after this one.
            $builder->addTransform('prerender', static function (object $node, array $params): void {
                // After a fault the list is YOOtheme's own, and our elements find no list to control.
                Guard::run('list', static fn() => app(Lists::class)->prerender($node, $params));
            }, 0);
            $builder->addTransform('render', static function (object $node): void {
                Guard::run('layout', static fn() => app(Lists::class)->rendered($node));
            });
        },
    ],
];
