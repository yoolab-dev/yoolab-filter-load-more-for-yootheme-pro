<?php

declare(strict_types=1);

namespace FilterLoadMore;

/** The CMS side: knows which dynamic content is a list and adds the visitor's choices to its query. */
interface ListSource
{
    /**
     * Called right before YOOtheme queries a source. $list is null when no element of ours points at it; the editor's extra
     * sort fields still apply then.
     *
     * @param array<string, mixed> $args the editor's settings for that source
     */
    public function prepare(string $source, array $args, ?ListState $list): void;

    /** Forgets what prepare() was told, in case the query never ran. */
    public function forget(): void;

    /**
     * Only the values that exist and that this visitor may see.
     *
     * @param list<string> $values
     *
     * @return list<string>
     */
    public function accept(string $kind, array $values): array;
}
