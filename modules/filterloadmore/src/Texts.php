<?php

declare(strict_types=1);

namespace FilterLoadMore;

use YOOtheme\Config;

use function YOOtheme\app;

/**
 * The texts visitors read when a field is left empty or as it was, in the language of the page, and the hints of the editor's preview.
 * The editor's labels: see Translations.
 */
final class Texts
{
    /** @var array<string, array<mixed>> */
    private static array $loaded = [];

    /** A text without a translation stays English. Not escaped. */
    public static function get(string $english, string $locale): string
    {
        $text = (self::$loaded[$locale] ??= self::load($locale))[$english] ?? null;

        return is_string($text) && $text !== '' ? $text : $english;
    }

    /** The language of the page; in the editor, the administrator's. */
    public static function locale(): string
    {
        return Typed::string(app(Config::class)->get('locale.code'));
    }

    /**
     * What a visitor reads for a text field. YOOtheme fills a field nobody touched with the element's English default, and stores
     * it, so that text counts as untouched: it follows the page. Any other text is the owner's and stays.
     *
     * @param bool $optional an empty field hides the text instead of showing the default
     */
    public static function field(mixed $value, string $english, bool $optional = false): string
    {
        $text = View::text($value, $optional ? '' : $english);

        return $text === $english ? self::get($english, self::locale()) : $text;
    }

    /** @return array<mixed> */
    private static function load(string $locale): array
    {
        $file = Translations::file($locale, 'texts');
        $texts = $file !== null ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($texts) ? $texts : [];
    }
}
