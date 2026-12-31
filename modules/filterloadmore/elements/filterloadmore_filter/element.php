<?php

declare(strict_types=1);

use FilterLoadMore\Assets;
use FilterLoadMore\Guard;

// Loaded by YOOtheme inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

return [
    'name' => 'filterloadmore_filter',
    'title' => 'List Filter',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'width' => 500,
    'defaults' => [
        'mode' => 'one',
        'style' => 'pill',
        'all' => 'All',
        'label' => 'Filter',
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
        'kind' => ['label' => 'Filter by', 'type' => 'select', 'attrs' => ['aria-label' => 'Filter by'], 'options' => [['value' => '', 'text' => 'None'], ['evaluate' => 'yootheme.builder.yoolabListKinds']], 'description' => 'Only choices that leave at least one item are shown.'],
        'mode' => ['label' => 'Choices', 'type' => 'select', 'attrs' => ['aria-label' => 'Choices'], 'options' => ['One at a time' => 'one', 'Several, any can match (OR)' => 'any', 'Several, all must match (AND)' => 'all']],
        'all' => ['label' => 'Text for no choice', 'description' => 'The link that removes the choice. Leave empty to hide it.'],
        'label' => ['label' => 'Label', 'description' => 'Read by screen readers, for example "Filter by category".'],
        'style' => ['label' => 'Style', 'type' => 'select', 'attrs' => ['aria-label' => 'Style'], 'options' => ['Pill' => 'pill', 'Divider' => 'divider', 'Tab' => 'tab', 'Plain' => '']],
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
                        'list', 'kind', 'mode', 'style', 'all', 'label',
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
