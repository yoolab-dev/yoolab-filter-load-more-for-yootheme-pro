<?php

declare(strict_types=1);

namespace FilterLoadMore\Joomla;

use YOOtheme\Builder\Joomla\Source\Model\ArticlesModel;

defined('_JEXEC') || exit;

/** Stands in for YOOtheme's article model, which has no hook of its own. */
final class Articles
{
    /** @param ArticlesModel $model or another plugin's stand-in for it */
    public static function wrap(object $model, callable $app): self
    {
        return new self($model, $app(ArticleLists::class));
    }

    /** @param ArticlesModel $model */
    private function __construct(private readonly object $model, private readonly ArticleLists $lists) {}

    /**
     * @param array<string, mixed> $args
     *
     * @return list<object>
     */
    public function getItems(array $args = []): array
    {
        return $this->lists->getItems($this->model, $args);
    }

    /** @param list<mixed> $arguments */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->model->$name(...$arguments);
    }
}
