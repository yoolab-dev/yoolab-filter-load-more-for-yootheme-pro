<?php

declare(strict_types=1);

// PSR-4 autoloader for the plugin's own classes: the packages have no third-party code, so this replaces Composer's vendor/.
spl_autoload_register(static function (string $class): void {
    // Longest prefix first: FilterLoadMore\ also matches the other two.
    $folders = [
        'FilterLoadMore\\Wordpress\\' => __DIR__ . '/modules/filterloadmore-wordpress/src/',
        'FilterLoadMore\\Joomla\\' => __DIR__ . '/modules/filterloadmore-joomla/src/',
        'FilterLoadMore\\' => __DIR__ . '/modules/filterloadmore/src/',
    ];

    foreach ($folders as $prefix => $folder) {
        if (str_starts_with($class, $prefix)) {
            $file = $folder . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
