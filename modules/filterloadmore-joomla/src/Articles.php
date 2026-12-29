<?php

declare(strict_types=1);

namespace FilterLoadMore\Joomla;

use FilterLoadMore\Guard;
use YOOtheme\Builder\Joomla\Source\Model\ArticlesModel;

defined('_JEXEC') || exit;

/** Stands in for YOOtheme's article model, which has no hook of its own. */
final class Articles
{
    /** @param ArticlesModel $model or another plugin's stand-in for it */
    public static function wrap(object $model, callable $app): object
    {
        return Guard::run('articles', static function () use ($model, $app): self {
            $lists = $app(ArticleLists::class);

            return new self($model, $lists instanceof ArticleLists ? $lists : throw new \LogicException('ArticleLists is not registered'));
        }, $model);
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
        // After a fault, or with nothing to add: YOOtheme's own list. A fault of its own is not ours to hide.
        return Guard::run('list', fn(): ?array => $this->lists->getItems($this->model, $args)) ?? $this->model->getItems($args);
    }

    /** @param list<mixed> $arguments */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->model->$name(...$arguments);
    }
}
