<?php

declare(strict_types=1);

namespace FilterLoadMore\Joomla;

use FilterLoadMore\Guard;
use FilterLoadMore\OrderFields;
use FilterLoadMore\Typed;
use Joomla\Database\DatabaseQuery;
use Joomla\Database\ParameterType;
use YOOtheme\Builder\Source;

defined('_JEXEC') || exit;

/** The editor's "Then by" fields for the "Custom Articles" source. */
final class ArticleOrder
{
    /** Article columns the editor may sort by (YOOtheme's own list), never the raw argument. */
    private const COLUMNS = ['publish_up', 'publish_down', 'created', 'modified', 'title', 'hits', 'ordering'];

    /** @param Source $source without a type: YOOtheme's container would resolve Source inside itself (HTTP 500) */
    public static function register($source): void
    {
        Guard::run('order fields', static fn() => $source->queryType(['fields' => ['customArticles' => OrderFields::config([['evaluate' => 'yootheme.builder.sources.articleOrderOptions']])]]));
    }

    /**
     * @param array<string, mixed> $args
     *
     * @return list<array{string|int, 'ASC'|'DESC'}> a column, or the id of a custom field
     */
    public static function fields(array $args): array
    {
        $fields = [];
        foreach (OrderFields::chosen($args) as [$order, $direction]) {
            if ($order === 'front' || in_array($order, self::COLUMNS, true)) {
                $fields[] = [$order, $direction];
            } elseif (preg_match('/^field:(\d+)$/', $order, $match) === 1) {
                $fields[] = [(int) $match[1], $direction];
            } else {
                break;
            }
        }

        return $fields;
    }

    /** @param list<array{string|int, 'ASC'|'DESC'}> $fields */
    public static function apply(DatabaseQuery $query, array $fields): void
    {
        foreach ($fields as $i => [$field, $direction]) {
            if (is_int($field)) {
                $query->leftJoin("#__fields_values AS yoolab{$i}", "yoolab{$i}.item_id = CONCAT(a.id) AND yoolab{$i}.field_id = :yoolabField{$i}")
                    ->bind(":yoolabField{$i}", $fields[$i][0], ParameterType::INTEGER);
                $query->order("yoolab{$i}.value {$direction}");
            } else {
                $query->order(Typed::string($query->quoteName($field === 'front' ? 'fp.ordering' : "a.{$field}")) . " {$direction}");
            }
        }
    }
}
