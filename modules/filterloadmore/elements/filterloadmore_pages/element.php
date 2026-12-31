<?php

declare(strict_types=1);

use FilterLoadMore\Assets;
use FilterLoadMore\Guard;

// Loaded by YOOtheme inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

return [
    'name' => 'filterloadmore_pages',
    'title' => 'Load More',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'width' => 500,
    'defaults' => [
        'variant' => 'more',
        'button' => 'Load more',
        'button_style' => 'default',
        'label' => 'Pages',
        'margin_top' => 'default',
        'margin_bottom' => 'default',
    ],
    'placeholder' => [],
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
        'content' => __DIR__ . '/templates/content.php',
    ],
    'transforms' => [
        'render' => static function (): void {
            Guard::run('script', Assets::add(...)); // the links work without it
        },
    ],
    'fields' => [
        'list' => ['label' => 'List ID', 'description' => 'The ID (Advanced tab) of the element that shows the list. Letters, digits and hyphens.'],
        'variant' => ['label' => 'Type', 'type' => 'select', 'attrs' => ['aria-label' => 'Type'], 'options' => ['Load more button' => 'more', 'Page numbers' => 'numbers'], 'description' => 'The Quantity of the list is the number of items per page.'],
        'button' => ['label' => 'Button', 'show' => "variant !== 'numbers'"],
        'button_style' => ['label' => 'Style', 'type' => 'select', 'attrs' => ['aria-label' => 'Style'], 'options' => ['Default' => 'default', 'Primary' => 'primary', 'Secondary' => 'secondary', 'Text' => 'text'], 'show' => "variant !== 'numbers'"],
        'button_size' => ['label' => 'Size', 'type' => 'select', 'attrs' => ['aria-label' => 'Size'], 'options' => ['Small' => 'small', 'Default' => '', 'Large' => 'large'], 'show' => "variant !== 'numbers' && button_style !== 'text'"],
        'label' => ['label' => 'Label', 'description' => 'Read by screen readers.', 'show' => "variant === 'numbers'"],
        'position' => '${builder.position}',
        'position_left' => '${builder.position_left}',
        'position_right' => '${builder.position_right}',
        'position_top' => '${builder.position_top}',
        'position_bottom' => '${builder.position_bottom}',
        'position_z_index' => '${builder.position_z_index}',
        'margin_top' => '${builder.margin_top}',
        'margin_bottom' => '${builder.margin_bottom}',
        'text_align' => '${builder.text_align}',
        'text_align_breakpoint' => '${builder.text_align_breakpoint}',
        'text_align_fallback' => '${builder.text_align_fallback}',
        'visibility' => '${builder.visibility}',
        'name' => '${builder.name}',
        'status' => '${builder.status}',
        'source' => '${builder.source}',
        'id' => '${builder.id}',
        'class' => '${builder.cls}',
        'attributes' => '${builder.attrs}',
        'transform' => '${builder.transform}',
        'css' => ['label' => 'CSS', 'type' => 'editor', 'editor' => 'code', 'mode' => 'css', 'attrs' => ['debounce' => 500, 'hints' => ['.el-element']]],
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                [
                    'title' => 'Settings',
                    'fields' => [
                        // Not in a group: YOOtheme shows no descriptions there.
                        'list', 'variant', 'button', 'button_style', 'button_size', 'label',
                        ['label' => 'General', 'type' => 'group', 'fields' => [
                            'position', 'position_left', 'position_right', 'position_top', 'position_bottom', 'position_z_index',
                            'margin_top', 'margin_bottom', 'text_align', 'text_align_breakpoint', 'text_align_fallback', 'visibility',
                        ]],
                    ],
                ],
                '${builder.advanced}',
            ],
        ],
    ],
];
