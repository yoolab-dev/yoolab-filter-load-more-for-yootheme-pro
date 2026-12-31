<?php

declare(strict_types=1);

use FilterLoadMore\Translations;

require_once dirname(__DIR__) . '/Support/YoothemeFakes.php';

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
    ['pt-BR', 'pt_BR.json'],
    ['pt_PT', 'pt_BR.json'],
    ['es-419', null], // not a form the CMSs use
    ['de_DE_formal', 'de_DE.json'],
    ['fr', 'fr_FR.json'],
    ['en_US', null],
    ['nl_NL', null],
    ['../de', null],
    ['de/../../de_DE', null],
    ['de_DE.', null],
    ['DE', null],
    ['', null],
]);

it('translates every text of ours in every language', function (string $file) {
    $translations = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $texts = array_values(array_diff(editorTexts(), YOOTHEME));

    expect(array_keys($translations))->toEqualCanonicalizing($texts)
        ->and(array_filter($translations))->toHaveCount(count($texts));
})->with(glob(dirname(__DIR__, 2) . '/modules/filterloadmore/languages/*.json') ?: []);

/** A translator in one language that remembers the files it was given. */
function translator(?string $locale): YOOtheme\Translator
{
    return new class ($locale) implements YOOtheme\Translator {
        /** @var list<string> */
        public array $files = [];

        public function __construct(private readonly ?string $locale) {}

        public function getLocale(): ?string
        {
            return $this->locale;
        }

        public function addResource(string $resource, ?string $locale = null): static
        {
            $this->files[] = basename($resource);

            return $this;
        }
    };
}

it('gives the editor our labels in its language, and nothing in a language we do not have', function (?string $locale, array $files) {
    $translator = translator($locale);
    (new Translations($translator))->handle();

    expect($translator->files)->toBe($files);
})->with([['de_DE', ['de_DE.json']], ['en_US', []], [null, []]]);
