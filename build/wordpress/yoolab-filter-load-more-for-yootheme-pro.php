<?php
/**
 * Plugin Name: Yoolab Filter & Load More for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-filter-load-more-for-yootheme-pro
 * Description: Filters, Load more and page numbers for YOOtheme Pro's own dynamic lists, and ordering by several fields. Not affiliated with YOOtheme GmbH.
 * Version: {{VERSION}}
 * Author: Lucas C.S.
 * Author URI: https://github.com/lucascouts
 * License: MIT
 * Text Domain: yoolab-filter-load-more-for-yootheme-pro
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */

defined('ABSPATH') || exit();

use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert, tell administrators why.
    if (!class_exists(Application::class, false)) {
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

    require_once __DIR__ . '/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/{filterloadmore,filterloadmore-wordpress}/bootstrap.php');
}, 20);
