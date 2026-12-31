<?php

declare(strict_types=1);

use FilterLoadMore\Typed;

it('reads a number, or nothing', function (mixed $value, int $expected) {
    expect(Typed::int($value))->toBe($expected);
})->with([[5, 5], ['12', 12], [-3, -3], ['2.9', 2], ['', 0], ['5 OR 1=1', 0], [null, 0], [true, 0], [['5'], 0], [new stdClass(), 0]]);

it('reads a text, or an empty one', function (mixed $value, string $expected) {
    expect(Typed::string($value))->toBe($expected);
})->with([['a', 'a'], [5, '5'], [true, '1'], [null, ''], [['a'], ''], [new stdClass(), '']]);

it('reads the text of an object that has one', function () {
    expect(Typed::string(new class implements Stringable {
        public function __toString(): string
        {
            return 'text';
        }
    }))->toBe('text');
});

it('reads the rows of a query, with their keys, and takes a failed query for a fault', function () {
    expect(Typed::rows([5 => 'a', 'x' => null]))->toBe([5 => 'a', 'x' => null])->and(Typed::rows([]))->toBe([])
        ->and(fn() => Typed::rows(null))->toThrow(UnexpectedValueException::class, 'the database returned no rows')
        ->and(fn() => Typed::rows(false))->toThrow(UnexpectedValueException::class);
});
