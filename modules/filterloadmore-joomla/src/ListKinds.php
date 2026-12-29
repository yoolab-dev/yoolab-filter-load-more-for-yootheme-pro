<?php

declare(strict_types=1);

namespace FilterLoadMore\Joomla;

use FilterLoadMore\Guard;
use Joomla\CMS\Language\Text;
use YOOtheme\Builder\BuilderConfig;

defined('_JEXEC') || exit;

/** What a List Filter can filter by, in the administrator's language. */
final class ListKinds
{
    /** @param BuilderConfig $config without a type: YOOtheme's container would build BuilderConfig inside itself, without end */
    public static function handle($config): void
    {
        Guard::run('kinds', static fn() => $config->merge(['yoolabListKinds' => [
            ['text' => Text::_('JCATEGORY'), 'value' => ArticleLists::CATEGORY],
            ['text' => Text::_('JTAG'), 'value' => ArticleLists::TAG],
        ]]));
    }
}
