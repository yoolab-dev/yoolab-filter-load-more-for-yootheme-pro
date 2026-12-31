<?php

declare(strict_types=1);

use FilterLoadMore\OrderFields;

it('reads the rows in order and stops at an empty one', function (array $args, array $expected) {
    expect(OrderFields::chosen($args))->toBe($expected);
})->with([
    [[], []],
    [['yoolab_order_2' => 'title'], [['title', 'ASC']]],
    [['yoolab_order_2' => 'title', 'yoolab_order_2_direction' => 'DESC', 'yoolab_order_3' => 'date', 'yoolab_order_3_direction' => 'x'], [['title', 'DESC'], ['date', 'ASC']]],
    [['yoolab_order_3' => 'date'], []],
    [['order' => 'rand', 'yoolab_order_2' => 'title'], []],
    [['yoolab_order_2' => ['title']], []],
]);

it('keeps the names that are saved in layouts', function () {
    $config = OrderFields::config([['evaluate' => 'x']], 61);

    expect(array_keys($config['args']))->toBe(['yoolab_order_2', 'yoolab_order_2_direction', 'yoolab_order_3', 'yoolab_order_3_direction'])
        ->and(array_column($config['metadata']['fields'], '@order'))->toBe([61, 62])
        ->and(array_column(OrderFields::config([])['metadata']['fields'], '@order'))->toBe([]);
});

it('gives the editor two more rows, each shown when the one before is set', function () {
    $options = [['value' => 'title', 'text' => 'Alphabetical']];
    $row = static fn(string $slot, string $show, int $place): array => [
        'type' => 'grid', 'width' => '1-2', 'show' => $show,
        'fields' => [
            $slot => ['label' => 'Then by', 'type' => 'select', 'options' => [['value' => '', 'text' => 'None'], ...$options], 'attrs' => ['aria-label' => 'Then by']],
            "{$slot}_direction" => ['label' => 'Direction', 'type' => 'select', 'options' => ['Ascending' => 'ASC', 'Descending' => 'DESC'], 'attrs' => ['aria-label' => 'Direction']],
        ],
        '@order' => $place,
    ];

    expect(OrderFields::config($options, 61))->toBe([
        'args' => [
            'yoolab_order_2' => ['type' => 'String'], 'yoolab_order_2_direction' => ['type' => 'String', 'defaultValue' => 'ASC'],
            'yoolab_order_3' => ['type' => 'String'], 'yoolab_order_3_direction' => ['type' => 'String', 'defaultValue' => 'ASC'],
        ],
        'metadata' => ['fields' => [
            '_yoolab_order_2' => $row('yoolab_order_2', "order != 'rand'", 61),
            '_yoolab_order_3' => $row('yoolab_order_3', "yoolab_order_2 && order != 'rand'", 62),
        ]],
    ]);
});

it('keeps one random order for a day', function () {
    $before = gmdate('Ymd');
    $seed = OrderFields::seed();

    expect([(int) $before, (int) gmdate('Ymd')])->toContain($seed)->and($seed)->toBeGreaterThan(20261230);
});
