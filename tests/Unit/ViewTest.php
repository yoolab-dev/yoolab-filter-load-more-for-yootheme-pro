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
    [['text_align' => 'right', 'text_align_breakpoint' => 'm', 'text_align_fallback' => 'left'], ' uk-flex-right@m uk-flex-left'],
    [['text_align' => 'right', 'text_align_breakpoint' => 'x"', 'text_align_fallback' => 'left'], ' uk-flex-right'],
]);

it('tells the editor what is wrong', function () {
    expect(View::hint('my_list'))->toContain('Set the List ID')->and(View::hint('events'))->toContain('&quot;events&quot;');
});
