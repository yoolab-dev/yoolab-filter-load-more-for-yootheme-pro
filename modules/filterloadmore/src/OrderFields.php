<?php

declare(strict_types=1);

namespace FilterLoadMore;

/** Two "Then by" rows below YOOtheme's own Order setting. The names are saved in the site's layouts: never rename them. */
final class OrderFields
{
    private const SLOTS = ['yoolab_order_2', 'yoolab_order_3'];

    /**
     * Arguments and editor fields for a source. The editor gives a select no name of its own: a screen reader needs the label again.
     *
     * @param list<array<string, string>> $options YOOtheme's own order options of that source
     * @param int|null $position place among the source's fields, for sources that sort them
     *
     * @return array{args: array<string, array<string, string>>, metadata: array{fields: array<string, array<string, mixed>>}}
     */
    public static function config(array $options, ?int $position = null): array
    {
        $args = $fields = [];
        $show = "order != 'rand'";
        foreach (self::SLOTS as $i => $slot) {
            $args[$slot] = ['type' => 'String'];
            $args["{$slot}_direction"] = ['type' => 'String', 'defaultValue' => 'ASC'];
            $fields["_{$slot}"] = [
                'type' => 'grid',
                'width' => '1-2',
                'show' => $show,
                'fields' => [
                    $slot => ['label' => 'Then by', 'type' => 'select', 'options' => [['value' => '', 'text' => 'None'], ...$options], 'attrs' => ['aria-label' => 'Then by']],
                    "{$slot}_direction" => ['label' => 'Direction', 'type' => 'select', 'options' => ['Ascending' => 'ASC', 'Descending' => 'DESC'], 'attrs' => ['aria-label' => 'Direction']],
                ],
            ] + ($position === null ? [] : ['@order' => $position + $i]);
            $show = "{$slot} && order != 'rand'";
        }

        return ['args' => $args, 'metadata' => ['fields' => $fields]];
    }

    /**
     * The rows the editor filled in, in order. The names are not checked: each CMS module has its own allow-list.
     *
     * @param array<string, mixed> $args
     *
     * @return list<array{string, 'ASC'|'DESC'}>
     */
    public static function chosen(array $args): array
    {
        $chosen = [];
        foreach (($args['order'] ?? '') === 'rand' ? [] : self::SLOTS as $slot) {
            $order = $args[$slot] ?? '';
            if (!is_string($order) || $order === '') {
                break;
            }
            $chosen[] = [$order, ($args["{$slot}_direction"] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC'];
        }

        return $chosen;
    }

    /** Random order with pages needs the same order on every page, or items repeat. It changes once a day. */
    public static function seed(): int
    {
        return (int) gmdate('Ymd');
    }
}
