<?php

declare(strict_types=1);

// The whole markup of the three elements, as a visitor's browser gets it: what is in it, and that nothing typed by a
// visitor, an editor or an author of the site gets out of its place.

use FilterLoadMore\Lists;
use YOOtheme\Config;
use YOOtheme\View;

require_once dirname(__DIR__) . '/Support/YoothemeFakes.php';
require_once dirname(__DIR__) . '/Support/lists.php';

/**
 * @param array<string, mixed> $props
 * @param array<string, mixed> $attrs
 */
function element(string $name, ?Lists $lists, array $props, array $attrs = [], bool $editor = false, string $locale = ''): string
{
    $GLOBALS['yootheme_test'] = [Config::class => new Config(['app.isCustomizer' => $editor, 'locale.code' => $locale])] + ($lists === null ? [] : [Lists::class => $lists]);
    $file = dirname(__DIR__, 2) . "/modules/filterloadmore/elements/filterloadmore_{$name}/templates/template.php";
    ob_start();
    (function () use ($file, $props, $attrs): void {
        require $file;
    })->call(new View());

    return (string) ob_get_clean();
}

/** @param array<string, mixed> $props */
function control(string $name, array $props = []): object
{
    return node("filterloadmore_{$name}", ['list' => 'events'] + $props);
}

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'filterloadmore');
    ini_set('error_log', $this->log);
});
afterEach(function () {
    unlink($this->log);
    unset($GLOBALS['yootheme_test']);
});

it('prints a filter as a named navigation with one link per choice', function () {
    $props = ['list' => 'events', 'kind' => 'tag', 'all' => 'All', 'label' => 'By topic'];
    $lists = lists([control('filter', $props), control('pages')], ['yl_events_tag' => 'a', 'yl_events_page' => '2'], uri: '/news/?yl_events_tag=a&yl_events_page=2');

    expect(element('filter', $lists, $props, ['class' => 'uk-margin']))->toBe(
        '<nav aria-label="By topic" data-yoolab-list="events" class="uk-margin"><ul class="uk-subnav uk-margin-remove-bottom" data-yoolab-swap>'
        . '<li class="el-item"><a href="/news/" data-yoolab-go="replace" data-yoolab-key="tag:" rel="nofollow">All</a></li>'
        . '<li class="el-item uk-active"><a href="/news/" data-yoolab-go="replace" data-yoolab-key="tag:a" rel="nofollow" aria-current="true">tag A</a></li>'
        . '<li class="el-item"><a href="/news/?yl_events_tag=2026" data-yoolab-go="replace" data-yoolab-key="tag:2026" rel="nofollow">tag 2026</a></li>'
        . '</ul></nav>',
    );
});

it('marks "All" while nothing is chosen, and leaves it out when its text is empty', function () {
    $lists = lists([control('filter', ['kind' => 'tag'])]);

    expect(element('filter', $lists, ['list' => 'events', 'kind' => 'tag', 'all' => 'All']))
        ->toContain('<li class="el-item uk-active"><a href="/" data-yoolab-go="replace" data-yoolab-key="tag:" rel="nofollow" aria-current="true">All</a></li><li class="el-item"><a href="/?yl_events_tag=a"');
    expect(element('filter', $lists, ['list' => 'events', 'kind' => 'tag', 'all' => ' ']))->toContain('data-yoolab-swap><li class="el-item"><a href="/?yl_events_tag=a"');
});

it('names a filter without a label, and shows no lone "All" for a kind without choices', function () {
    $lists = lists([control('filter', ['kind' => 'tag'])]);

    expect(element('filter', $lists, ['list' => 'events', 'kind' => 'other', 'all' => 'All', 'style' => 'tab', 'text_align' => 'center']))
        ->toBe('<nav aria-label="Filter" data-yoolab-list="events"><ul class="uk-tab uk-margin-remove-bottom uk-flex-center" data-yoolab-swap></ul></nav>')
        ->and(element('filter', $lists, ['list' => 'events', 'kind' => ['tag'], 'all' => 'All', 'style' => 'pill']))->toContain('<ul class="uk-subnav uk-subnav-pill uk-margin-remove-bottom" data-yoolab-swap></ul>')
        ->and(element('filter', $lists, ['list' => 'events', 'style' => 'divider']))->toContain('<ul class="uk-subnav uk-subnav-divider uk-margin-remove-bottom" ');
});

it('keeps a way out of a choice that no item has any more', function () {
    $props = ['list' => 'events', 'kind' => 'tag', 'all' => 'All'];

    expect(element('filter', lists([control('filter', $props)], ['yl_events_tag' => 'a'], new SourceFake(0, [])), $props))
        ->toContain('data-yoolab-swap><li class="el-item"><a href="/" data-yoolab-go="replace" data-yoolab-key="tag:" rel="nofollow">All</a></li></ul>');
});

it('keeps names and values inside their place', function () {
    $evil = '"><script>alert(1)</script>';
    $props = ['list' => 'events', 'kind' => 'tag', 'mode' => 'any', 'all' => $evil, 'label' => $evil, 'style' => $evil, 'text_align' => $evil];
    $html = element('filter', lists([control('filter', $props)], ['yl_events_tag' => $evil], new SourceFake(names: [$evil => $evil]), "/{$evil}?x={$evil}"), $props);
    $html .= element('pages', lists([control('pages')], ['yl_events_page' => $evil], uri: "/{$evil}"), ['list' => 'events', 'button' => $evil, 'button_style' => $evil, 'button_size' => $evil]);
    $html .= element('pages', lists([control('pages')]), ['list' => 'events', 'variant' => 'numbers', 'label' => $evil]);
    $html .= element('status', lists([control('status'), control('filter', $props)], ['yl_events_tag' => $evil]), ['list' => 'events', 'text' => $evil, 'reset' => $evil]);

    expect($html)->not->toContain('<script')->not->toContain('""')
        ->and(substr_count($html, '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;'))->toBeGreaterThan(8);
});

it('prints a button that leads to the next page, until there is none', function () {
    $props = ['list' => 'events', 'button' => 'More news', 'button_style' => 'primary', 'button_size' => 'large'];

    expect(element('pages', lists([control('pages')], ['yl_events_page' => '3'], uri: '/news/?yl_events_page=3'), $props))->toBe(
        '<div data-yoolab-list="events"><div data-yoolab-swap><a href="/news/?yl_events_page=4" data-yoolab-go="append" data-yoolab-key="more" class="el-button uk-button uk-button-primary uk-button-large">More news</a></div></div>',
    );
    // The last page, a page after it: the place stays, for the script to fill again.
    foreach (['4', '5'] as $page) {
        expect(element('pages', lists([control('pages')], ['yl_events_page' => $page]), $props))->toBe('<div data-yoolab-list="events"><div data-yoolab-swap></div></div>');
    }
});

it('takes button styles from a list', function (array $props, string $class) {
    expect(element('pages', lists([control('pages')]), ['list' => 'events'] + $props))->toContain("class=\"el-button uk-button {$class}\">Load more</a>");
})->with([
    [[], 'uk-button-default'], [['button_style' => 'x', 'button_size' => 'x'], 'uk-button-default'], [['button_size' => 'small'], 'uk-button-default uk-button-small'],
    [['button_style' => 'secondary'], 'uk-button-secondary'], [['button_style' => 'text', 'button_size' => 'large'], 'uk-button-text'],
]);

it('prints page numbers as a named navigation that says which page this is', function () {
    $lists = lists([control('pages')], ['yl_events_page' => '2'], new SourceFake(30));

    expect(element('pages', $lists, ['list' => 'events', 'variant' => 'numbers', 'text_align' => 'right']))->toBe(
        '<nav aria-label="Pages" data-yoolab-list="events"><div data-yoolab-swap><ul class="uk-pagination uk-margin-remove-bottom uk-flex-right">'
        . '<li><a href="/" data-yoolab-go="replace" data-yoolab-key="page:1">1</a></li>'
        . '<li class="uk-active"><span aria-current="page">2</span></li>'
        . '<li><a href="/?yl_events_page=3" data-yoolab-go="replace" data-yoolab-key="page:3">3</a></li>'
        . '<li><a href="/?yl_events_page=4" data-yoolab-go="replace" data-yoolab-key="page:4">4</a></li>'
        . '<li class="uk-disabled"><span>…</span></li>'
        . '<li><a href="/?yl_events_page=10" data-yoolab-go="replace" data-yoolab-key="page:10">10</a></li>'
        . '</ul></div></nav>',
    );
    expect(element('pages', lists([control('pages')], [], new SourceFake(3)), ['list' => 'events', 'variant' => 'numbers', 'label' => 'Pages of events']))
        ->toBe('<nav aria-label="Pages of events" data-yoolab-list="events"><div data-yoolab-swap></div></nav>');
});

it('says how many items there are, in a region that a screen reader follows', function () {
    $filter = control('filter', ['kind' => 'tag']);
    $props = ['list' => 'events', 'text' => '{shown} of {total}, page {page} of {pages}', 'empty' => 'Nothing found.', 'reset' => 'Clear'];
    $status = static fn(string $text, string $link = ''): string => "<div data-yoolab-list=\"events\"><span role=\"status\" data-yoolab-text>{$text}</span><span data-yoolab-swap>{$link}</span></div>";
    $clear = ' <a href="/" data-yoolab-go="replace" data-yoolab-key="reset" class="el-link">Clear</a>';

    expect(element('status', lists([control('status')]), $props))->toBe($status('3 of 10, page 1 of 4'))
        ->and(element('status', lists([control('status'), $filter], ['yl_events_tag' => 'a']), $props))->toBe($status('3 of 10, page 1 of 4', $clear))
        ->and(element('status', lists([control('status'), $filter], ['yl_events_tag' => 'a']), ['reset' => ''] + $props))->toBe($status('3 of 10, page 1 of 4'))
        ->and(element('status', lists([control('status'), control('pages')], ['yl_events_page' => '9']), $props))->toBe($status('Nothing found.', $clear))
        ->and(element('status', lists([control('status'), control('pages')], ['yl_events_page' => '2']), ['list' => 'events']))->toBe($status('6 of 10'))
        ->and(element('status', lists([control('status')], [], new SourceFake(0)), ['reset' => 'Clear', 'list' => 'events']))->toBe($status('Nothing matches your choice.'));
});

it('prints nothing without its list, and says why in the editor only', function (string $name) {
    $lists = lists([]);

    expect(element($name, $lists, ['list' => 'events']))->toBe('')
        ->and(element($name, $lists, ['list' => 'events'], ['class' => 'x'], true))->toBe('<div class="x">' . FilterLoadMore\View::hint('events') . '</div>')
        ->and(element($name, $lists, [], [], true))->toBe('<div>' . FilterLoadMore\View::hint(null) . '</div>')
        ->and(file_get_contents($this->log))->toBe('');
})->with(['filter', 'pages', 'status']);

it('prints nothing after a fault, and logs it', function (string $name) {
    expect(element($name, null, ['list' => 'events']))->toBe('')
        ->and((string) file_get_contents($this->log))->toContain("\"where\":\"{$name}\"");
})->with(['filter', 'pages', 'status']);

it('fills an empty field in the language of the page', function () {
    $lists = lists([control('pages'), control('filter', ['kind' => 'tag'])], [], new SourceFake(30));

    expect(element('pages', $lists, ['list' => 'events'], locale: 'de_DE'))->toContain('>Mehr laden</a>')
        ->and(element('pages', $lists, ['list' => 'events', 'variant' => 'numbers'], locale: 'es_ES'))->toContain('aria-label="Páginas"')
        ->and(element('filter', $lists, ['list' => 'events', 'kind' => 'tag'], locale: 'pt_BR'))->toContain('aria-label="Filtro"')
        ->and(element('status', $lists, ['list' => 'events'], locale: 'de_DE'))->toContain('3 von 30')
        ->and(element('status', lists([control('status')], [], new SourceFake(0)), ['list' => 'events'], locale: 'de_DE'))->toContain('Nichts entspricht Ihrer Auswahl.')
        ->and(element('pages', $lists, ['list' => 'nothing'], editor: true, locale: 'es_ES'))->toContain('No hay ninguna lista con el ID «nothing»');
});
