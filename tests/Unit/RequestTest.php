<?php

declare(strict_types=1);

use FilterLoadMore\Request;
use FilterLoadMore\View;

it('accepts only ids that fit a parameter name', function (mixed $id, string $expected) {
    expect(Request::id($id))->toBe($expected);
})->with([
    ['events', 'events'], ['Events-2', 'Events-2'], ['my_list', ''], ['2nd', ''], ["events\n", ''], ['a b', ''], ['', ''], [null, ''], [['x'], ''],
    [str_repeat('a', 41), str_repeat('a', 41)], [str_repeat('a', 42), ''],
]);

it('reads the page', function (mixed $value, int $expected) {
    expect((new Request(['yl_events_page' => $value], '/'))->page('events'))->toBe($expected);
})->with([['3', 3], ['0', 1], ['-1', 1], ['1.5', 1], ['x', 1], ['', 1], [['3'], 1], ['99999999999999999999', 10000], ['10000', 10000], ['10001', 10000], ['9999', 9999], ['2', 2], ['+2', 1], [' 2', 1], [2, 1]]);

it('splits and bounds the values', function (mixed $value, array $expected) {
    expect((new Request(['yl_events_tag' => $value], '/'))->values('events', 'tag'))->toBe($expected);
})->with([
    ['a,b,a, ,c', ['a', 'b', 'c']],
    [['a'], []],
    ['', []],
    [implode(',', range(1, 20)), array_map(strval(...), range(1, 10))],
    [str_repeat('x', 201) . ',ok', ['ok']],
]);

it('knows its own parameters and what a filter is', function (array $query, array $names, bool $filtered) {
    $request = new Request($query, '/');

    expect($request->names())->toBe($names)->and($request->isFiltered())->toBe($filtered);
})->with([
    [['yl_events_page' => '2', 'p' => '1', 0 => 'x'], ['yl_events_page'], false],
    [['yl_events_post_tag' => 'a'], ['yl_events_post_tag'], true],
    [['yl_events_category' => ''], ['yl_events_category'], false],
    [['yl_events' => 'a', 'yl__x' => 'a', 'yl_events_<b>' => 'a'], [], false],
]);

it('builds addresses from the current one', function (string $uri, int $page, array $kinds, string $expected) {
    expect((new Request([], $uri))->url('events', $page, $kinds))->toBe($expected);
})->with([
    'nothing chosen' => ['/news/', 1, ['tag' => []], '/news/'],
    'page and values' => ['/news/', 2, ['tag' => ['a', '日本', 'x&y']], '/news/?yl_events_tag=a,%E6%97%A5%E6%9C%AC,x%26y&yl_events_page=2'],
    'own parameters replaced, others kept' => ['/?p=5&yl_events_tag=old&yl_events_page=4&yl_two_page=3&a.b=1', 1, ['tag' => ['new']], '/?p=5&yl_two_page=3&a.b=1&yl_events_tag=new'],
    'encoded names are recognised' => ['/?yl%5Fevents%5Ftag=old', 1, ['tag' => []], '/'],
    'campaign parameters dropped' => ['/?utm_source=x&gclid=1&s=y', 1, [], '/?s=y'],
    'another host cannot sneak in' => ['//evil.example/x', 1, [], '/evil.example/x'],
    'nor with a backslash' => ['/\\evil.example', 1, [], '/evil.example'],
    'absolute request line of a proxy' => ['http://host:80/news?x=1', 2, [], '/news?x=1&yl_events_page=2'],
    'no path' => ['', 1, [], '/'],
]);

it('keeps links short, whatever the current address', function (string $uri, string $expected) {
    $request = new Request([], $uri);
    $links = implode('', array_map(static fn(int $page): string => View::link($request->url('events', $page, []), 'x', 'replace', 'x'), range(1, 200)));

    expect(strlen($links))->toBeLessThan(200 * 2200)->and($request->url('events', 2, []))->toBe($expected);
})->with([
    'one long value' => ['/news/?p=5&z=' . str_repeat('x', 7900) . '&q=1', '/news/?p=5&q=1&yl_events_page=2'],
    'a value that grows when it is escaped' => ['/news/?p=5&z=' . str_repeat("'", 1900), '/news/?p=5&yl_events_page=2'],
    'many parameters' => ['/news/?p=5' . str_repeat('&a', 3900), '/news/?p=5' . str_repeat('&a', 332) . '&yl_events_page=2'],
    'a long path: the same page' => ['/' . str_repeat('x', 7900) . '?p=5', '?p=5&yl_events_page=2'],
]);

it('links to the same page without parameters when its path is long', function () {
    expect((new Request([], '/' . str_repeat('x', 7900)))->url('events', 1, []))->toBe('?');
});

it('reads the request of this visitor, and survives one without a usable address', function (mixed $uri, string $expected) {
    [$server, $get] = [$_SERVER, $_GET];
    try {
        $_SERVER['REQUEST_URI'] = $uri;
        $_GET = ['yl_events_page' => '3'];
        $request = Request::current();
    } finally {
        [$_SERVER, $_GET] = [$server, $get];
    }

    expect($request->page('events'))->toBe(3)->and($request->url('events', 2, []))->toBe($expected);
})->with([['/news/?q=1', '/news/?q=1&yl_events_page=2'], [null, '/?yl_events_page=2'], [['/x'], '/?yl_events_page=2']]);

it('is on page 1 when the address names none, and knows its own parameter only', function () {
    expect((new Request([], '/'))->page('events'))->toBe(1)
        ->and((new Request(['yl_other_page' => '4', 'yl_events_pages' => '5', 'page' => '6'], '/'))->page('events'))->toBe(1);
});

it('keeps each value whole, bounded in length and number', function () {
    $longest = str_repeat('x', 200);

    expect((new Request(['yl_events_tag' => " {$longest} ,{$longest}y,b"], '/'))->values('events', 'tag'))->toBe([$longest, 'b'])
        ->and((new Request(['yl_events_tag' => ',,a'], '/'))->values('events', 'tag'))->toBe(['a'])
        ->and((new Request([], '/'))->values('events', 'tag'))->toBe([])
        ->and((new Request(['yl_events_tag' => 'a,a,' . implode(',', range(1, 12))], '/'))->values('events', 'tag'))->toBe(['a', '1', '2', '3', '4', '5', '6', '7', '8', '9']); // ten different ones
});

it('knows its parameters by their exact form', function (string $name, bool $ours) {
    expect((new Request([$name => 'x'], '/'))->names())->toBe($ours ? [$name] : []);
})->with([
    ['yl_events_' . str_repeat('a', 32), true], ['yl_events_' . str_repeat('a', 33), false], ['yl_events_', false],
    ['yl_' . str_repeat('a', 41) . '_tag', true], ['yl_' . str_repeat('a', 42) . '_tag', false], ['yl_2nd_tag', false],
    ['yl_events_post-tag_2', true], ['yl_events_Tag', false], ['xyl_events_tag', false], ['yl_events_tag.x', false],
]);

it('is filtered as soon as one of several parameters is a filter', function () {
    expect((new Request(['yl_events_page' => '2', 'yl_events_tag' => '', 'yl_two_tag' => 'a'], '/'))->isFiltered())->toBeTrue()
        ->and((new Request(['yl_events_page' => '2', 'yl_events_tag' => ''], '/'))->isFiltered())->toBeFalse()
        ->and((new Request(['q' => 'a'], '/'))->isFiltered())->toBeFalse()
        ->and((new Request(['yl_events_tag' => ['a']], '/'))->isFiltered())->toBeTrue();
});

it('leaves campaign parameters out of links, by their exact names', function (string $name, bool $kept) {
    expect((new Request([], "/?{$name}=1"))->url('events', 1, []))->toBe($kept ? "/?{$name}=1" : '/');
})->with([
    ...array_map(static fn(string $name): array => [$name, false], ['utm_source', 'utm_x', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'srsltid', 'mc_cid', 'mc_eid', '_gl']),
    ...array_map(static fn(string $name): array => [$name, true], ['utm_', 'xgclid', 'gclids', 'mc_id', 'my_gl', '_glx', 'autm_source']),
]);

it('fills the room in a link to the last byte, and not beyond', function () {
    // As HTML: "&amp;a=" and the value, 2000 bytes fit and 2001 do not. The path has the same room of its own.
    [$fits, $path] = [str_repeat('x', 1993), '/' . str_repeat('p', 1999)];

    expect((new Request([], "/?a={$fits}"))->url('events', 1, []))->toBe("/?a={$fits}")
        ->and((new Request([], "/?a={$fits}x"))->url('events', 1, []))->toBe('/')
        ->and((new Request([], '/?b=1&a=' . substr($fits, 8)))->url('events', 1, []))->toBe('/?b=1&a=' . substr($fits, 8))
        ->and((new Request([], '/?b=1&a=' . substr($fits, 7)))->url('events', 1, []))->toBe('/?b=1')
        ->and((new Request([], $path))->url('events', 1, []))->toBe($path)
        ->and((new Request([], "{$path}p"))->url('events', 1, []))->toBe('?')
        ->and((new Request([], '/' . str_repeat("'", 334)))->url('events', 2, []))->toBe('?yl_events_page=2'); // 6 bytes each once escaped
});

it('reads the address as a browser does', function (string $uri, string $expected) {
    expect((new Request([], $uri))->url('events', 1, []))->toBe($expected);
})->with([
    'an anchor is no part of it' => ['/news/?a=1#top?b=2', '/news/?a=1'],
    'only the first question mark separates' => ['/news/?a=1?b=2', '/news/?a=1?b=2'],
    'a scheme in capitals' => ['HTTPS://host/news?x=1', '/news?x=1'],
    'a host without a path' => ['https://host?x=1', '/?x=1'],
    'an address inside a parameter stays' => ['/go?to=https://host/x', '/go?to=https://host/x'],
    'several slashes and backslashes' => ['/\\//\\evil.example/x', '/evil.example/x'],
    'empty parts are dropped, a name without a value stays' => ['/?&&a&=b&c=', '/?a&=b&c='],
]);

it('replaces every kind of its own list and none of another', function () {
    $request = new Request([], '/?yl_events_tag=a&yl_events_category=b&yl_events_page=2&yl_two_tag=c&yl_two_page=4');

    expect($request->url('events', 1, ['tag' => [], 'category' => ['x', 'y']]))->toBe('/?yl_two_tag=c&yl_two_page=4&yl_events_category=x,y')
        ->and($request->url('events', 0, ['tag' => []]))->toBe('/?yl_events_category=b&yl_two_tag=c&yl_two_page=4')
        ->and($request->url('two', 5, []))->toBe('/?yl_events_tag=a&yl_events_category=b&yl_events_page=2&yl_two_tag=c&yl_two_page=5');
});

it('finds its parameters among any others, a number as a name too', function () {
    // PHP turns "?5=x" into an integer key.
    $request = new Request([5 => 'x', 'q' => 'a', 'yl_events_page' => '2', 'yl_events_tag' => 'b'], '/');

    expect($request->names())->toBe(['yl_events_page', 'yl_events_tag'])->and($request->isFiltered())->toBeTrue();
});
