<?php

declare(strict_types=1);

use FilterLoadMore\Translations;

// YOOtheme's own vocabulary: it translates these words itself, or leaves them in English in its own elements.
const YOOTHEME = [
    'None', 'Label', 'Style', 'Pill', 'Divider', 'Tab', 'Settings', 'General', 'Type', 'Button', 'Default', 'Primary',
    'Secondary', 'Text', 'Size', 'Small', 'Large', 'Direction', 'Ascending', 'Descending',
];

it('picks the language file', function (string $locale, ?string $expected) {
    $file = Translations::file($locale);

    expect($file === null ? null : basename($file))->toBe($expected);
})->with([
    ['pt_BR', 'pt_BR.json'],
    ['pt_PT', 'pt_BR.json'],
    ['de_DE_formal', 'de_DE.json'],
    ['fr', 'fr_FR.json'],
    ['en_US', null],
    ['nl_NL', null],
    ['../de', null],
    ['', null],
]);

it('translates every text of ours in every language', function (string $file) {
    $translations = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $texts = array_values(array_diff(editorTexts(), YOOTHEME));

    expect(array_keys($translations))->toEqualCanonicalizing($texts)
        ->and(array_filter($translations))->toHaveCount(count($texts));
})->with(glob(dirname(__DIR__, 2) . '/modules/filterloadmore/languages/*.json') ?: []);
