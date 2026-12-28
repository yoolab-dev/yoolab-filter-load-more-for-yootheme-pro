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
