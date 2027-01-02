<?php

declare(strict_types=1);

namespace FilterLoadMore;

use YOOtheme\Translator;

/** Adds our labels to YOOtheme's translator, so the editor shows them in the administrator's language. */
final class Translations
{
    public function __construct(private readonly Translator $translator) {}

    public function handle(): void
    {
        Guard::run('translations', function (): void {
            $file = self::file((string) $this->translator->getLocale());
            if ($file !== null) {
                $this->translator->addResource($file);
            }
        });
    }

    /** The exact locale, else another region of the same language (pt_PT uses pt_BR), else null: English. */
    public static function file(string $locale, string $folder = 'languages'): ?string
    {
        if (preg_match('/^([a-z]{2,3})(?:[_-][A-Za-z]+)*$/', $locale, $match) !== 1) {
            return null;
        }

        $folder = dirname(__DIR__) . "/{$folder}/";
        $exact = $folder . str_replace('-', '_', $locale) . '.json';

        return is_file($exact) ? $exact : (glob("{$folder}{$match[1]}_*.json") ?: [null])[0];
    }
}
