<?php

declare(strict_types=1);

// The language files themselves: nothing missing, no placeholder lost, the WordPress files built from their source. What the
// core does with its own: TranslationsTest.

require_once dirname(__DIR__) . '/Support/language-files.php';

const LANGUAGE_ROOT = __DIR__ . '/../..';

it('ships every WordPress text in every language, in the file WordPress reads', function (string $locale) {
    $texts = wordpressTexts(LANGUAGE_ROOT . '/build/wordpress/yoolab-filter-load-more-for-yootheme-pro.php', ...(glob(LANGUAGE_ROOT . '/modules/filterloadmore-wordpress/src/*.php') ?: []));
    $file = LANGUAGE_ROOT . "/build/wordpress/languages/yoolab-filter-load-more-for-yootheme-pro-{$locale}";
    $strings = poTexts("{$file}.po");

    expect(count($texts))->toBeGreaterThanOrEqual(3)->and(array_keys($strings))->toEqualCanonicalizing($texts);
    foreach ($strings as $english => $text) {
        expect(trim($text))->not->toBe('', $english)->and(placeholders($text))->toBe(placeholders($english));
    }
    $built = moTexts("{$file}.mo");
    ksort($built);
    ksort($strings);
    expect($built)->toBe($strings); // msgfmt ran after the last change
})->with(['pt_BR', 'es_ES', 'de_DE']);

it('names every Joomla text in every language', function (string $tag, string $file) {
    $folder = LANGUAGE_ROOT . '/build/joomla/language';
    $english = parse_ini_file("{$folder}/en-GB/{$file}", false, INI_SCANNER_RAW) ?: [];
    $texts = parse_ini_file("{$folder}/{$tag}/{$file}", false, INI_SCANNER_RAW) ?: [];

    expect($english)->not->toBe([])->and(array_keys($texts))->toBe(array_keys($english));
    foreach ($texts as $key => $text) {
        expect(trim($text))->not->toBe('', $key)->and(placeholders($text))->toBe(placeholders($english[$key]));
    }
})->with(['pt-BR', 'es-ES', 'de-DE'])->with(['plg_system_filterloadmore.ini', 'plg_system_filterloadmore.sys.ini']);

it('has an English text for every name the manifest and the installer ask for, and puts the files into the package', function () {
    $manifest = (string) file_get_contents(LANGUAGE_ROOT . '/build/joomla/filterloadmore.xml');
    preg_match_all('/\bPLG_SYSTEM_\w+/', $manifest . file_get_contents(LANGUAGE_ROOT . '/build/joomla/script.php'), $asked);
    $english = parse_ini_file(LANGUAGE_ROOT . '/build/joomla/language/en-GB/plg_system_filterloadmore.sys.ini', false, INI_SCANNER_RAW) ?: [];

    expect(array_keys($english))->toEqualCanonicalizing(array_unique($asked[0]))->and($manifest)->toContain('<folder>language</folder>');
});

it('keeps the placeholders of the texts in the JSON files', function (string $file) {
    foreach (json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) as $english => $text) {
        expect(trim($text))->not->toBe('', $english)->and(placeholders($text))->toBe(placeholders($english));
    }
})->with(glob(LANGUAGE_ROOT . '/modules/filterloadmore/{languages,texts}/{pt_BR,es_ES,de_DE}.json', GLOB_BRACE) ?: []);
