<?php

declare(strict_types=1);

// Loaded inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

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

// All of it or nothing: an update that stopped halfway leaves files out or cuts them short. The entry files catch this, and
// the page keeps YOOtheme's own list. Nothing of the plugin is registered before this has passed.
(static function (): void {
    $cms = defined('ABSPATH') ? 'wordpress' : 'joomla';
    $classes = ['Assets', 'Guard', 'ListSource', 'ListState', 'Lists', 'OrderFields', 'Request', 'Texts', 'Translations', 'Typed', 'View',
        ...($cms === 'wordpress' ? ['Wordpress\\ListKinds', 'Wordpress\\PostLists', 'Wordpress\\PostOrder'] : ['Joomla\\ArticleLists', 'Joomla\\ArticleOrder', 'Joomla\\Articles', 'Joomla\\ListKinds'])];
    foreach ($classes as $name) {
        class_exists('FilterLoadMore\\' . $name) || interface_exists('FilterLoadMore\\' . $name) || throw new RuntimeException("Missing file: {$name}.php");
    }

    $core = __DIR__ . '/modules/filterloadmore';
    is_file("{$core}/assets/lists.js") || throw new RuntimeException('Missing file: lists.js');
    foreach (['filter', 'pages', 'status'] as $name) {
        $element = "{$core}/elements/filterloadmore_{$name}";
        is_file("{$element}/element.php") && is_array(require "{$element}/element.php") || throw new RuntimeException("Missing file or part of it: {$name}/element.php");
        // YOOtheme loads these while it renders, where nothing of ours could catch a parse error. Their last line says they are whole.
        foreach (['content', 'template'] as $template) {
            $file = "{$element}/templates/{$template}.php";
            is_file($file) && str_ends_with(rtrim((string) file_get_contents($file)), '// end') || throw new RuntimeException("Missing file or part of it: {$name}/{$template}.php");
        }
    }
    foreach ([$core, "{$core}-{$cms}"] as $module) {
        is_file("{$module}/bootstrap.php") && is_array(require "{$module}/bootstrap.php") || throw new RuntimeException('Missing file or part of it: ' . basename($module) . '/bootstrap.php');
    }
})();
