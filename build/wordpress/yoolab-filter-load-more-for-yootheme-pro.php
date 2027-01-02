<?php
/**
 * Plugin Name: Yoolab Filter & Load More for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-filter-load-more-for-yootheme-pro
 * Description: Filters, Load more and page numbers for YOOtheme Pro's own dynamic lists, and ordering by several fields. Not affiliated with YOOtheme GmbH.
 * Version: {{VERSION}}
 * Author: Yoolab
 * Author URI: https://yoolab.dev
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-filter-load-more-for-yootheme-pro
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Update URI: https://github.com/yoolab-dev/yoolab-filter-load-more-for-yootheme-pro
 */

defined('ABSPATH') || exit();

// WordPress reads the .mo file of the exact language only: German (formal), Mexican Spanish and the like get ours.
add_filter('load_textdomain_mofile', static function ($file, $domain) {
    if ($domain !== 'yoolab-filter-load-more-for-yootheme-pro' || !is_string($file) || is_file($file) || preg_match('/-(de|es|pt)_\w+\.mo$/D', $file, $language) !== 1) {
        return $file;
    }

    return __DIR__ . '/languages/yoolab-filter-load-more-for-yootheme-pro-' . ['de' => 'de_DE', 'es' => 'es_ES', 'pt' => 'pt_BR'][$language[1]] . '.mo';
}, 10, 2);

// First and on its own, so a release that breaks can still be replaced from the dashboard. Not in a WordPress.org build.
if (is_file(__DIR__ . '/modules/filterloadmore-wordpress/src/Updates.php')) {
    require_once __DIR__ . '/modules/filterloadmore-wordpress/src/Updates.php';
    (new \FilterLoadMore\Wordpress\Updates(
        plugin_basename(__FILE__),
        'https://github.com/yoolab-dev/yoolab-filter-load-more-for-yootheme-pro',
        'yoolab-filter-load-more-for-yootheme-pro',
        'Yoolab Filter & Load More for YOOtheme Pro',
    ))->register();
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert, tell administrators why.
    if (!class_exists(\YOOtheme\Application::class, false)) {
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-warning"><p>%s</p></div>',
                    esc_html__('Yoolab Filter & Load More for YOOtheme Pro does nothing: YOOtheme Pro is not the active theme.', 'yoolab-filter-load-more-for-yootheme-pro'),
                );
            }
        });

        return;
    }

    try {
        // Requiring a missing file ends the request; no catch would see it. autoload.php checks the others.
        is_file(__DIR__ . '/autoload.php') || throw new \RuntimeException('Missing file: autoload.php');
        require_once __DIR__ . '/autoload.php';

        \YOOtheme\Application::getInstance()->load(__DIR__ . '/modules/{filterloadmore,filterloadmore-wordpress}/bootstrap.php');

        // Directly, not through YOOtheme's 'filters': it would build WP objects of its own for typed parameters.
        $filtered = static fn(): bool => \FilterLoadMore\Request::current()->isFiltered();
        add_filter('wp_robots', static fn(array $robots): array => \FilterLoadMore\Guard::run('robots', static fn(): array => $filtered() ? array_merge($robots, wp_robots_no_robots([])) : $robots, $robots));
        add_filter('wp_headers', static fn(array $headers): array => \FilterLoadMore\Guard::run('headers', static fn(): array => $filtered() ? ['X-Robots-Tag' => 'noindex, follow'] + $headers : $headers, $headers));
    } catch (\Throwable $e) {
        // A damaged installation: the site goes on without the plugin. No class of ours can be relied on here.
        error_log('filterloadmore ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-error"><p>%s</p></div>',
                    esc_html__('Yoolab Filter & Load More could not start, so lists are shown without its filters and buttons. The PHP error log has the reason; installing the plugin again usually repairs it.', 'yoolab-filter-load-more-for-yootheme-pro'),
                );
            }
        });
    }
}, 20);
