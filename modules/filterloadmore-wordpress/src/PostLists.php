<?php

declare(strict_types=1);

namespace FilterLoadMore\Wordpress;

use FilterLoadMore\ListSource;
use FilterLoadMore\ListState;
use FilterLoadMore\OrderFields;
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

    /** @var \WeakMap<\WP_Query, array{order: string, start: int, limit: int<1, max>, base: array<string, mixed>, list: ?ListState}> */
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
            add_action('pre_get_posts', $this->start(...));
            add_filter('posts_orderby', $this->order(...), 20, 2); // after YOOtheme's alphanumeric option
            add_filter('found_posts', $this->found(...), 10, 2);
            add_filter('posts_results', $this->nothing(...), 10, 2);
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
        $limit = max(1, (int) ($args['limit'] ?? 10));
        $start = max(0, (int) ($args['offset'] ?? 0));
        $base = $query->query_vars;
        if ($list !== null) {
            $query->set('no_found_rows', false);
            $query->set('offset', $start + ($list->page - 1) * $limit);
            $query->set('tax_query', self::terms($base['tax_query'] ?? [], $list->chosen, $list->modes));
            if (($args['order'] ?? '') === 'rand') {
                $query->set('orderby', 'RAND(' . OrderFields::seed() . ')');
            } else {
                $order .= ', ' . self::posts() . '.ID DESC'; // equal posts must not change places between two pages
            }
        }
        $this->running[$query] = ['order' => $order, 'start' => $start, 'limit' => $limit, 'base' => $base, 'list' => $list];
    }

    private function order(string $orderby, \WP_Query $query): string
    {
        $order = ($this->running[$query] ?? null)['order'] ?? '';

        return $orderby === '' ? ltrim($order, ', ') : $orderby . $order;
    }

    private function found(int|string $found, \WP_Query $query): int
    {
        $run = $this->running[$query] ?? null;
        if ($run !== null && $run['list'] !== null) {
            ['list' => $list, 'base' => $base] = $run;
            $list->loaded((int) $found - $run['start'], $run['limit'], static fn(string $kind): array => self::choices($kind, $list, $base));
        }

        return (int) $found;
    }

    /**
     * WordPress does not count when a page is empty, so a page after the last one looks like a list without posts.
     *
     * @param array<mixed>|null $posts
     *
     * @return array<mixed>|null
     */
    private function nothing(?array $posts, \WP_Query $query): ?array
    {
        $list = ($this->running[$query] ?? null)['list'] ?? null;
        if ($list !== null && $posts === [] && $list->total === null) {
            global $wpdb;
            $sql = self::ids($this->running[$query]['base'], $list->chosen, $list->modes);
            // phpcs:ignore WordPress.DB -- SQL that WP_Query has just prepared
            $this->found($sql === '' ? 0 : (string) $wpdb->get_var("SELECT COUNT(*) FROM ({$sql}) yoolab"), $query);
        }

        return $posts;
    }

    /**
     * SQL for the ids of all posts a list could show. Built by WordPress, not run: as a subquery it spares a large site from
     * sending thousands of ids around.
     *
     * @param array<string, mixed> $base
     * @param array<string, list<string>> $chosen
     * @param array<string, string> $modes
     */
    private static function ids(array $base, array $chosen, array $modes): string
    {
        $probe = new \WP_Query();
        $skip = static fn(?array $posts, \WP_Query $query): ?array => $query === $probe ? [] : $posts;
        add_filter('posts_pre_query', $skip, 10, 2);
        $probe->query([
            'fields' => 'ids', 'nopaging' => true, 'offset' => 0, 'orderby' => 'none', 'no_found_rows' => true, 'cache_results' => false,
            'tax_query' => self::terms($base['tax_query'] ?? [], $chosen, $modes),
        ] + $base);
        remove_filter('posts_pre_query', $skip, 10);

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
     * @param array<string, mixed> $base
     *
     * @return array<int|string, string>
     */
    private static function choices(string $taxonomy, ListState $list, array $base): array
    {
        global $wpdb;
        // The editor offers public taxonomies only, but a saved layout can name any, and a taxonomy can become private later.
        $ids = is_taxonomy_viewable($taxonomy) ? self::ids($base, $list->limitsFor($taxonomy), $list->modes) : '';
        if ($ids === '') {
            return [];
        }

        // phpcs:disable WordPress.DB -- $ids is SQL that WP_Query has just prepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT t.slug, t.name FROM {$wpdb->terms} t
                INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id AND tt.taxonomy = %s
                INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
                INNER JOIN (",
                $taxonomy,
                // A table of its own: as "object_id IN (…)" one filter took seconds on a site with 20,000 posts.
            ) . $ids . ') yoolab ON yoolab.ID = tr.object_id ORDER BY t.name LIMIT ' . self::MAX_CHOICES,
        );
        // phpcs:enable

        $choices = [];
        foreach ($rows ?: [] as $row) {
            $choices[urldecode($row->slug)] = html_entity_decode($row->name, ENT_QUOTES, 'UTF-8');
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

    private static function posts(): string
    {
        global $wpdb;

        return $wpdb->posts;
    }
}
