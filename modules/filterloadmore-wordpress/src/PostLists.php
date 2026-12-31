<?php

declare(strict_types=1);

namespace FilterLoadMore\Wordpress;

use FilterLoadMore\Guard;
use FilterLoadMore\ListSource;
use FilterLoadMore\ListState;
use FilterLoadMore\OrderFields;
use FilterLoadMore\Typed;
use YOOtheme\Builder\Wordpress\Source\Helper;

defined('ABSPATH') || exit;

/**
 * "Custom Posts" sources. YOOtheme runs its own complete query; the visitor's choices are added to that running query, so a
 * visitor can narrow the list, never widen it.
 */
final class PostLists implements ListSource
{
    /** More choices than this are no longer a filter. */
    private const MAX_CHOICES = 200;

    /** @var array{type: string, args: array<string, mixed>, list: ?ListState}|null the query that comes next */
    private ?array $next = null;

    /** @var \WeakMap<\WP_Query, array{order: string, start: int, limit: int<1, max>, base: array<mixed>, list: ?ListState}> */
    private \WeakMap $running;

    /** @var array<string, string>|null source name => post type */
    private ?array $types = null;

    private bool $hooked = false;

    public function __construct()
    {
        $this->running = new \WeakMap();
    }

    public function prepare(string $source, array $args, ?ListState $list): void
    {
        $type = $this->types()[substr((string) strrchr(".{$source}", '.'), 1)] ?? null; // "posts.customPosts"
        if ($type === null || $list === null && OrderFields::chosen($args) === []) {
            return;
        }

        if (!$this->hooked) {
            $this->hooked = true;
            // Every query of the page passes here. "mixed": what another plugin's filter returns must not become our type error.
            add_action('pre_get_posts', function (\WP_Query $query): void {
                Guard::run('list', fn() => $this->start($query));
            });
            add_filter('posts_orderby', fn(mixed $orderby, \WP_Query $query): mixed => Guard::run('order', fn(): mixed => $this->order($orderby, $query), $orderby), 20, 2); // after YOOtheme's alphanumeric option
            add_filter('found_posts', fn(mixed $found, \WP_Query $query): mixed => Guard::run('count', fn(): mixed => $this->found($found, $query), $found), 10, 2);
            add_filter('posts_results', fn(mixed $posts, \WP_Query $query): mixed => Guard::run('empty page', fn(): mixed => $this->nothing($posts, $query), $posts), 10, 2);
        }
        $this->next = ['type' => $type, 'args' => $args, 'list' => $list];
    }

    public function forget(): void
    {
        $this->next = null;
    }

    public function accept(string $kind, array $values): array
    {
        if (!is_taxonomy_viewable($kind)) {
            return [];
        }
        $slugs = [];
        foreach ($values as $value) {
            $term = get_term_by('slug', sanitize_title($value), $kind);
            if ($term instanceof \WP_Term) {
                $slugs[] = urldecode($term->slug); // stored as "%e6%97%a5" when it is not ASCII
            }
        }

        return array_values(array_unique($slugs));
    }

    private function start(\WP_Query $query): void
    {
        if ($this->next === null || $query->get('post_type') !== $this->next['type'] || $query->get('suppress_filters')) {
            return;
        }
        ['args' => $args, 'list' => $list] = $this->next;
        $this->next = null;

        $order = PostOrder::sql($args);
        $limit = max(1, Typed::int($args['limit'] ?? 10));
        $start = max(0, Typed::int($args['offset'] ?? 0));
        $base = $query->query_vars;
        $changes = [];
        if ($list !== null) {
            $changes = [
                'no_found_rows' => false,
                'offset' => $start + ($list->page - 1) * $limit,
                'tax_query' => self::terms($base['tax_query'] ?? [], $list->chosen, $list->modes),
            ];
            if (($args['order'] ?? '') === 'rand') {
                $changes['orderby'] = 'RAND(' . OrderFields::seed() . ')';
            } else {
                $order .= ', ' . PostOrder::db()->posts . '.ID DESC'; // equal posts must not change places between two pages
            }
        }
        // All at once: a fault above leaves YOOtheme's query as it was.
        foreach ($changes as $name => $value) {
            $query->set($name, $value);
        }
        $this->running[$query] = ['order' => $order, 'start' => $start, 'limit' => $limit, 'base' => $base, 'list' => $list];
    }

    private function order(mixed $orderby, \WP_Query $query): mixed
    {
        $order = ($this->running[$query] ?? null)['order'] ?? '';
        if ($order === '' || !is_string($orderby)) {
            return $orderby;
        }

        return $orderby === '' ? ltrim($order, ', ') : $orderby . $order;
    }

    private function found(mixed $found, \WP_Query $query): mixed
    {
        $run = $this->running[$query] ?? null;
        if ($run !== null && $run['list'] !== null) {
            ['list' => $list, 'base' => $base] = $run;
            $list->loaded(Typed::int($found) - $run['start'], $run['limit'], static fn(string $kind): array => self::choices($kind, $list, $base));
        }

        return $found;
    }

    /**
     * WordPress does not count when a page is empty, so a page after the last one looks like a list without posts.
     */
    private function nothing(mixed $posts, \WP_Query $query): mixed
    {
        $run = $this->running[$query] ?? null;
        $list = $run['list'] ?? null;
        if ($run !== null && $list !== null && $posts === [] && $list->total === null) {
            $sql = self::ids($run['base'], $list->chosen, $list->modes);
            // phpcs:ignore WordPress.DB -- SQL that WP_Query has just prepared
            $this->found($sql === '' ? 0 : PostOrder::db()->get_var("SELECT COUNT(*) FROM ({$sql}) yoolab"), $query);
        }

        return $posts;
    }

    /**
     * SQL for the ids of all posts a list could show. Built by WordPress, not run: as a subquery it spares a large site from
     * sending thousands of ids around.
     *
     * @param array<mixed> $base
     * @param array<string, list<string>> $chosen
     * @param array<string, string> $modes
     */
    private static function ids(array $base, array $chosen, array $modes): string
    {
        $probe = new \WP_Query();
        $skip = static fn(mixed $posts, \WP_Query $query): mixed => $query === $probe ? [] : $posts;
        add_filter('posts_pre_query', $skip, 10, 2);
        try {
            $probe->query([
                'fields' => 'ids', 'nopaging' => true, 'offset' => 0, 'orderby' => 'none', 'no_found_rows' => true, 'cache_results' => false,
                'tax_query' => self::terms($base['tax_query'] ?? [], $chosen, $modes),
            ] + $base);
        } finally {
            remove_filter('posts_pre_query', $skip, 10);
        }

        return (string) $probe->request;
    }

    /**
     * The editor's own conditions and one clause per kind, or per choice when a post needs all of them.
     *
     * @param array<string, list<string>> $chosen
     * @param array<string, string> $modes
     *
     * @return array<int|string, mixed>
     */
    private static function terms(mixed $base, array $chosen, array $modes): array
    {
        $clauses = is_array($base) && $base !== [] ? [$base] : []; // nested: its own relation may be OR
        foreach ($chosen as $taxonomy => $slugs) {
            foreach ($slugs === [] ? [] : (($modes[$taxonomy] ?? '') === ListState::ALL ? array_chunk($slugs, 1) : [$slugs]) as $terms) {
                $clauses[] = ['taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => $terms];
            }
        }

        return $clauses === [] ? [] : ['relation' => 'AND', ...$clauses];
    }

    /**
     * The terms of the posts that the list could show, so that no choice leads to an empty list.
     *
     * @param array<mixed> $base
     *
     * @return array<int|string, string>
     */
    private static function choices(string $taxonomy, ListState $list, array $base): array
    {
        $wpdb = PostOrder::db();
        // The editor offers public taxonomies only, but a saved layout can name any, and a taxonomy can become private later.
        $ids = is_taxonomy_viewable($taxonomy) ? self::ids($base, $list->limitsFor($taxonomy), $list->modes) : '';
        if ($ids === '') {
            return [];
        }

        // phpcs:disable WordPress.DB -- $ids is SQL that WP_Query has just prepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT DISTINCT t.slug, t.name FROM %i t
                INNER JOIN %i tt ON tt.term_id = t.term_id AND tt.taxonomy = %s
                INNER JOIN %i tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
                INNER JOIN (',
                $wpdb->terms,
                $wpdb->term_taxonomy,
                $taxonomy,
                $wpdb->term_relationships,
                // A table of its own: as "object_id IN (…)" one filter took seconds on a site with 20,000 posts.
            ) . $ids . ') yoolab ON yoolab.ID = tr.object_id ORDER BY t.name LIMIT ' . self::MAX_CHOICES,
        );
        // phpcs:enable

        $choices = [];
        foreach ($rows ?: [] as $row) {
            if ($row instanceof \stdClass) {
                $choices[urldecode(Typed::string($row->slug ?? null))] = html_entity_decode(Typed::string($row->name ?? null), ENT_QUOTES, 'UTF-8');
            }
        }

        return $choices;
    }

    /** @return array<string, string> */
    private function types(): array
    {
        if ($this->types === null) {
            $this->types = [];
            foreach (Helper::getPostTypes() as $type) {
                $this->types[PostOrder::field(Helper::getBase($type))] = $type->name;
            }
        }

        return $this->types;
    }
}
