<?php

declare(strict_types=1);

use FilterLoadMore\Texts;
use FilterLoadMore\Translations;
use FilterLoadMore\View;
use YOOtheme\Config;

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
    ['de-AT', 'de_DE.json'],
    ['es_MX', 'es_ES.json'],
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

it('has every text for visitors and every hint in our three languages', function (string $locale) {
    $root = dirname(__DIR__, 2) . '/modules/filterloadmore';
    $texts = [];
    foreach ([$root . '/src/View.php', ...(glob($root . '/elements/*/templates/template.php') ?: [])] as $file) {
        preg_match_all("/Texts::get\\('([^']+)'/", (string) file_get_contents($file), $found);
        array_push($texts, ...$found[1]);
    }
    foreach (glob($root . '/elements/*/element.php') ?: [] as $file) {
        // A default that is no text is a choice of ours or YOOtheme's, all lower case.
        array_push($texts, ...array_values(array_filter((require $file)['defaults'], static fn(mixed $value): bool => is_string($value) && preg_match('/^(?:[A-Z]|\{)/', $value) === 1)));
    }
    $translations = json_decode((string) file_get_contents("{$root}/texts/{$locale}.json"), true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys($translations))->toEqualCanonicalizing(array_values(array_unique($texts)));
})->with(['pt_BR', 'es_ES', 'de_DE']);

it('answers in the language of the page, else in English', function () {
    expect(Texts::get('Load more', 'de_DE'))->toBe('Mehr laden')
        ->and(Texts::get('Load more', 'es-MX'))->toBe('Cargar más')
        ->and(Texts::get('Load more', 'pt_PT'))->toBe('Carregar mais')
        ->and(Texts::get('Load more', 'nl_NL'))->toBe('Load more')
        ->and(Texts::get('Not one of ours', 'de_DE'))->toBe('Not one of ours')
        ->and(View::hint('events', 'de_DE'))->toContain('Keine Liste mit der ID „events“')
        ->and(View::hint('', 'pt-BR'))->toContain('Defina o ID da Lista');
});

it('prefers the exact region to another one of the same language', function (string $locale, string $expected) {
    $dir = sys_get_temp_dir() . '/texts-' . bin2hex(random_bytes(4));
    mkdir($dir);
    touch("{$dir}/pt_BR.json");
    touch("{$dir}/pt_PT.json");
    $folder = str_repeat('../', 40) . ltrim($dir, '/'); // the folder is named from the module; ".." of the root is the root

    try {
        expect(basename((string) Translations::file($locale, $folder)))->toBe($expected);
    } finally {
        array_map(unlink(...), glob("{$dir}/*.json") ?: []);
        rmdir($dir);
    }
})->with([['pt_PT', 'pt_PT.json'], ['pt-PT', 'pt_PT.json'], ['pt_BR', 'pt_BR.json'], ['pt_AO', 'pt_BR.json']]);

it('stays English when a language file is damaged', function (string $region, string $content) {
    // A language of this process alone: the runs of the mutation test use one folder at the same time.
    $locale = 'q' . chr(97 + intdiv(getmypid(), 26) % 26) . chr(97 + getmypid() % 26) . "_{$region}";
    $file = dirname(__DIR__, 2) . "/modules/filterloadmore/texts/{$locale}.json";
    file_put_contents($file, $content);
    try {
        expect(Texts::get('Pages', $locale))->toBe('Pages');
    } finally {
        unlink($file);
    }
})->with(['empty' => ['AA', ''], 'cut short' => ['AB', '{"Pages": "x'], 'no map' => ['AC', '7'], 'not a text' => ['AD', '{"Pages": ["x"]}'], 'no translation' => ['AE', '{"Pages": ""}']]);

it('shows a text nobody changed in the language of the page, and never touches a text of the owner', function () {
    $GLOBALS['yootheme_test'] = [Config::class => new Config(['locale.code' => 'de_DE'])];
    try {
        // YOOtheme fills an untouched field with the element's English default before it renders.
        expect(Texts::field('Load more', 'Load more'))->toBe('Mehr laden')
            ->and(Texts::field(' Load more ', 'Load more'))->toBe('Mehr laden')
            ->and(Texts::field('', 'Load more'))->toBe('Mehr laden')
            ->and(Texts::field(null, 'Load more'))->toBe('Mehr laden')
            ->and(Texts::field('More events', 'Load more'))->toBe('More events')
            // Our text, but not the default of this field: the owner wrote it.
            ->and(Texts::field('Pages', 'Load more'))->toBe('Pages')
            ->and(Texts::field('All', 'All', optional: true))->toBe('Alle')
            ->and(Texts::field('', 'All', optional: true))->toBe('')
            ->and(Texts::field(null, 'All', optional: true))->toBe('');
    } finally {
        unset($GLOBALS['yootheme_test']);
    }
});
