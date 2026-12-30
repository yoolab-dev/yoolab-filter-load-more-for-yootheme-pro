<?php

declare(strict_types=1);

// autoload.php starts the plugin only when all of its files are there. A new file has to be in its lists.

it('knows every class, element and template of the plugin', function () {
    $root = dirname(__DIR__, 2);
    $check = (string) file_get_contents($root . '/build/shared/autoload.php');

    foreach (['' => 'filterloadmore', 'Wordpress\\\\' => 'filterloadmore-wordpress', 'Joomla\\\\' => 'filterloadmore-joomla'] as $prefix => $module) {
        foreach (glob("{$root}/modules/{$module}/src/*.php") ?: [] as $file) {
            // The update notice runs first and on its own.
            if (basename($file) !== 'Updates.php') {
                expect($check)->toContain("'" . $prefix . basename($file, '.php') . "'");
            }
        }
    }
    foreach (glob($root . '/modules/filterloadmore/elements/*') ?: [] as $element) {
        expect($check)->toContain("'" . str_replace('filterloadmore_', '', basename($element)) . "'");
        foreach (glob($element . '/templates/*.php') ?: [] as $template) {
            expect($check)->toContain("'" . basename($template, '.php') . "'")
                ->and(rtrim((string) file_get_contents($template)))->toEndWith('// end');
        }
    }
});
