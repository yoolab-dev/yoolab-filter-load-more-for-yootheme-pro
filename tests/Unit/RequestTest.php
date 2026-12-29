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
})->with([['3', 3], ['0', 1], ['-1', 1], ['1.5', 1], ['x', 1], ['', 1], [['3'], 1], ['99999999999999999999', 10000]]);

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
