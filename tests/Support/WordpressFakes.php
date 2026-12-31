<?php

declare(strict_types=1);

// WordPress as the tests of the lists need it, written by hand after its public API. Functions keep what they get in
// $GLOBALS['wp_test'], the same place and form as the doubles of UpdatesTest, which stand in the namespace of our classes and
// so come first when both files are loaded.

defined('ABSPATH') || define('ABSPATH', '/');

final class WP_Term
{
    public function __construct(public string $slug) {}
}

/** Runs no SQL: `request` is what it would send, and a query that nobody stopped is a mistake of ours. */
class WP_Query
{
    public string $request = '';

    /** @param array<string, mixed> $query_vars */
    public function __construct(public array $query_vars = []) {}

    public function get(string $name, mixed $default = ''): mixed
    {
        return $this->query_vars[$name] ?? $default;
    }

    public function set(string $name, mixed $value): void
    {
        $this->query_vars[$name] = $value;
    }

    /** @param array<string, mixed> $query */
    public function query(array $query): mixed
    {
        if ($GLOBALS['wp_test']['broken'] ?? false) {
            throw new RuntimeException('another plugin failed');
        }
        $this->query_vars = $query;
        $this->request = 'SELECT ID ' . json_encode($query, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $other = ($GLOBALS['wp_test']['filters']['posts_pre_query'])('kept', new self()); // a query of somebody else goes on
        $posts = ($GLOBALS['wp_test']['filters']['posts_pre_query'])(null, $this);

        return $posts === [] && $other === 'kept' ? $posts : throw new LogicException('the query was run');
    }
}

class wpdb
{
    public string $posts = 'wp_posts';
    public string $postmeta = 'wp_postmeta';
    public string $terms = 'wp_terms';
    public string $term_taxonomy = 'wp_term_taxonomy';
    public string $term_relationships = 'wp_term_relationships';

    /** @var list<string> every query that was run */
    public array $run = [];

    /** @var list<object>|null */
    public ?array $rows = [];

    public ?string $count = '0';

    /** A value that was prepared stands in the text as {value}, a name in backticks. */
    public function prepare(string $sql, mixed ...$values): string
    {
        return vsprintf(str_replace(['%s', '%i'], ['{%s}', '`%s`'], $sql), $values);
    }

    public function get_var(string $sql): ?string
    {
        $this->run[] = $sql;

        return $this->count;
    }

    /** @return list<object>|null */
    public function get_results(string $sql): ?array
    {
        $this->run[] = (string) preg_replace('/\s+/', ' ', $sql);

        return $this->rows;
    }
}

function add_action(string $hook, callable $callback, int $priority = 10, int $arguments = 1): true
{
    return add_filter($hook, $callback, $priority, $arguments);
}

function add_filter(string $hook, callable $callback, int $priority = 10, int $arguments = 1): true
{
    $GLOBALS['wp_test']['filters'][$hook] = $callback;
    $GLOBALS['wp_test']['added'][] = [$hook, $callback, $priority, $arguments];

    return true;
}

function remove_filter(string $hook, callable $callback, int $priority = 10): bool
{
    unset($GLOBALS['wp_test']['filters'][$hook]);
    $GLOBALS['wp_test']['removed'][] = [$hook, $callback, $priority];

    return true;
}

/** "internal" is a taxonomy that only the site's own staff may see. */
function is_taxonomy_viewable(string $taxonomy): bool
{
    return in_array($taxonomy, ['category', 'post_tag'], true);
}

function get_term_by(string $field, string $value, string $taxonomy): WP_Term|false
{
    $GLOBALS['wp_test']['terms'][] = [$field, $value, $taxonomy];

    return in_array($value, ['club', 'news', '%e6%97%a5'], true) ? new WP_Term($value) : false;
}

function sanitize_title(string $title): string
{
    return strtolower(rawurlencode(trim($title)));
}
