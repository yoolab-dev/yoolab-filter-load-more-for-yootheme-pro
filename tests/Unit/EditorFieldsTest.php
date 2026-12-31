<?php

declare(strict_types=1);

/** YOOtheme's editor prints a text field with its label as its name, and a select without any: a screen reader says "combo box". */
it('gives every select of ours the name that is printed above it', function (string $file) {
    $selects = array_filter((require $file)['fields'], static fn(mixed $field): bool => is_array($field) && ($field['type'] ?? '') === 'select');

    foreach ($selects as $select) {
        expect($select['attrs'] ?? null)->toBe(['aria-label' => $select['label']]);
    }
    expect(count($selects))->toBe(['filterloadmore_filter' => 3, 'filterloadmore_pages' => 3, 'filterloadmore_status' => 0][basename(dirname($file))]);
})->with(glob(dirname(__DIR__, 2) . '/modules/filterloadmore/elements/*/element.php') ?: []);
