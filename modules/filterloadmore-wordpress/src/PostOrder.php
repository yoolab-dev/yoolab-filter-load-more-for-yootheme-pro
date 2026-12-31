<?php

declare(strict_types=1);

namespace FilterLoadMore\Wordpress;

use FilterLoadMore\Guard;
use FilterLoadMore\OrderFields;
use YOOtheme\Builder\Source;
use YOOtheme\Builder\Wordpress\Source\Helper;
use YOOtheme\Str;

defined('ABSPATH') || exit;

/** The editor's "Then by" fields for "Custom Posts" sources. */
final class PostOrder
{
    /** YOOtheme's order names => post columns, never the raw argument. */
    private const COLUMNS = [
        'date' => 'post_date', 'modified' => 'post_modified', 'title' => 'post_title',
        'author' => 'post_author', 'menu_order' => 'menu_order', 'comment_count' => 'comment_count',
    ];

    /** @param Source $source without a type: YOOtheme's container would resolve Source inside itself (HTTP 500) */
    public static function register($source): void
    {
        Guard::run('order fields', static function () use ($source): void {
            foreach (Helper::getPostTypes() as $type) {
                $base = Helper::getBase($type);
                $options = [['evaluate' => 'yootheme.builder.sources.postTypeOrderOptions'], ['evaluate' => "yootheme.builder.sources['{$type->name}OrderOptions']"]];
                // YOOtheme registers these types only when the Query type is built, so ours must wait for the same moment.
                $source->queryType(static function () use ($source, $base, $options): array {
                    Guard::run('order fields', static function () use ($source, $base, $options): void {
                        // Built here, not in the closure: YOOtheme calls that one later, outside this guard.
                        // YOOtheme's Order row is at 60, its next field at 70.
                        $fields = [self::field($base) => OrderFields::config($options, 61)];
                        $source->objectType(Str::camelCase([$base, 'Query'], true), static fn(): array => ['fields' => $fields]);
                    });

                    return [];
                });
            }
        });
    }

    /** The name of the "Custom Posts" source of a post type. */
    public static function field(string $base): string
    {
        return 'custom' . Str::camelCase($base, true);
    }

    /**
     * Appended to the finished ORDER BY, so YOOtheme's own first field (and its alphanumeric option) stays as it is.
     *
     * @param array<string, mixed> $args
     */
    public static function sql(array $args): string
    {
        $wpdb = self::db();
        $sql = '';
        foreach (OrderFields::chosen($args) as [$order, $direction]) {
            if (isset(self::COLUMNS[$order])) {
                $sql .= ", {$wpdb->posts}." . self::COLUMNS[$order] . " {$direction}";
            } elseif (str_starts_with($order, 'field:') && $order !== 'field:') {
                // A subquery, not a join: a post without the field stays in the list.
                $sql .= $wpdb->prepare(', (SELECT meta_value FROM %i WHERE post_id = %i.ID AND meta_key = %s LIMIT 1)', $wpdb->postmeta, $wpdb->posts, substr($order, 6)) . " {$direction}";
            } else {
                break;
            }
        }

        return $sql;
    }

    public static function db(): \wpdb
    {
        global $wpdb;

        return $wpdb instanceof \wpdb ? $wpdb : throw new \LogicException('WordPress has no database object');
    }
}
