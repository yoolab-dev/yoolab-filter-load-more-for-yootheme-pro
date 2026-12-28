<?php

declare(strict_types=1);

namespace FilterLoadMore;

use YOOtheme\Config;
use YOOtheme\Metadata;

use function YOOtheme\app;

final class Assets
{
    /**
     * Adds lists.js. Called by the elements themselves, so other pages load nothing. Not in the editor's preview: the script
     * would fetch the saved page, not the one being edited.
     */
    public static function add(): void
    {
        if (app(Config::class)->get('app.isCustomizer')) {
            return;
        }
        $file = dirname(__DIR__) . '/assets/lists.js';
        app(Metadata::class)->set('script:yoolab-lists', ['src' => $file, 'type' => 'module', 'version' => self::version($file)]);
    }

    /** Changes exactly when the file changes; "0" if unreadable. */
    public static function version(string $file): string
    {
        return is_readable($file) ? (string) hash_file('crc32b', $file) : '0';
    }
}
