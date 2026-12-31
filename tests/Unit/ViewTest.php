<?php

declare(strict_types=1);

use FilterLoadMore\ListState;
use FilterLoadMore\View;

it('picks the page numbers', function (int $page, int $pages, array $expected) {
    expect(View::pageNumbers($page, $pages))->toBe($expected);
})->with([
    [1, 1, [1]],
    [1, 5, [1, 2, 3, 4, 5]],
    [1, 10, [1, 2, 3, null, 10]],
    [5, 10, [1, 2, 3, 4, 5, 6, 7, null, 10]],
    [6, 11, [1, null, 4, 5, 6, 7, 8, null, 11]],
    [10, 10, [1, null, 8, 9, 10]],
    [99, 10, [1, null, 10]],
    [4, 10, [1, 2, 3, 4, 5, 6, null, 10]],
    [7, 10, [1, null, 5, 6, 7, 8, 9, 10]],
    [1, 4, [1, 2, 3, 4]],
    [1, 2, [1, 2]],
    [1, 0, []],
]);

it('escapes links', function () {
    expect(View::link('/?a=1&b="', 'Q & <A>', 'replace', 'tag:"', ['rel' => 'nofollow']))
        ->toBe('<a href="/?a=1&amp;b=&quot;" data-yoolab-go="replace" data-yoolab-key="tag:&quot;" rel="nofollow">Q &amp; &lt;A&gt;</a>');
});

it('fills the status text', function () {
    $state = new ListState('events');
    $state->loaded(28, 3, static fn(): array => []);
    $state->page = 2;

    expect(View::status('{shown} of {total}, {page}/{pages} {other}', $state))->toBe('6 of 28, 2/10 {other}');
});

it('aligns flex lists', function (array $props, string $expected) {
    expect(View::align($props))->toBe($expected);
})->with([
    [[], ''],
    [['text_align' => 'justify'], ''],
    [['text_align' => 'center'], ' uk-flex-center'],
    [['text_align' => 'left', 'text_align_breakpoint' => 's'], ' uk-flex-left@s'],
    [['text_align' => 'right', 'text_align_breakpoint' => 'l', 'text_align_fallback' => 'center'], ' uk-flex-right@l uk-flex-center'],
    [['text_align' => 'right', 'text_align_breakpoint' => 'xl', 'text_align_fallback' => 'right'], ' uk-flex-right@xl uk-flex-right'],
    [['text_align_breakpoint' => 'm', 'text_align_fallback' => 'left'], ''],
    [['text_align' => 'right', 'text_align_breakpoint' => 'm', 'text_align_fallback' => 'left'], ' uk-flex-right@m uk-flex-left'],
    [['text_align' => 'right', 'text_align_breakpoint' => 'x"', 'text_align_fallback' => 'left'], ' uk-flex-right'],
]);

it('tells the editor what is wrong', function () {
    expect(View::hint('my_list'))->toContain('Set the List ID')->and(View::hint('events'))->toContain('&quot;events&quot;');
});

it('takes a text of the editor, or the default when there is none', function (mixed $value, string $expected) {
    expect(View::text($value, 'Load more'))->toBe($expected);
})->with([[' More ', 'More'], ['0', '0'], [5, '5'], ['', 'Load more'], ["  \n", 'Load more'], [null, 'Load more'], [['More'], 'Load more'], [new stdClass(), 'Load more']]);

it('has an empty default', function () {
    expect(View::text(null))->toBe('');
});

it('makes a text harmless in HTML, in double and single quotes too', function () {
    expect(View::escape('<a href="x" title=\'y\'>&amp;'))->toBe('&lt;a href=&quot;x&quot; title=&#039;y&#039;&gt;&amp;amp;')
        ->and(View::escape("a\xffb"))->toBe("a\u{FFFD}b"); // not an empty text, which would hide the choice
});

it('counts a page after the last one as nothing shown', function () {
    $state = new ListState('events');
    $state->loaded(28, 3, static fn(): array => []);
    $state->page = 11;

    expect(View::status('{shown} of {total}, {page}/{pages}', $state))->toBe('0 of 28, 11/10');
});

it('tells the editor exactly what is missing, without repeating what was typed when it is no ID', function () {
    expect(View::hint('<b>'))->toBe('<div class="uk-alert uk-alert-warning">Set the List ID: the ID (Advanced tab) of the element that shows the list. Letters, digits and hyphens.</div>')
        ->and(View::hint('events'))->toBe('<div class="uk-alert uk-alert-warning">No list with the ID &quot;events&quot; in this layout. It must be the parent element (a Grid, for example) of items that use Custom Posts or Custom Articles.</div>');
});
