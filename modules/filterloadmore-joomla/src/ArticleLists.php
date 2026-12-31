<?php

declare(strict_types=1);

namespace FilterLoadMore\Joomla;

use FilterLoadMore\ListSource;
use FilterLoadMore\ListState;
use FilterLoadMore\OrderFields;
use FilterLoadMore\Typed;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseQuery;
use YOOtheme\Builder\Joomla\Source\Model\ArticlesModel;

defined('_JEXEC') || exit;

/**
 * The "Custom Articles" source. YOOtheme builds its complete query; the visitor's choices are added to a copy of it, so a
 * visitor can narrow the list, never widen it. Choices are ids: Joomla's aliases are unique only inside their parent.
 */
final class ArticleLists implements ListSource
{
    public const CATEGORY = 'category';
    public const TAG = 'tag';

    /** More choices than this are no longer a filter. */
    private const MAX_CHOICES = 200;

    /** The list whose articles are queried next. */
    private ?ListState $next = null;

    public function __construct(private readonly DatabaseDriver $db) {}

    public function prepare(string $source, array $args, ?ListState $list): void
    {
        $this->next = $source === 'customArticles' ? $list : null;
    }

    public function forget(): void
    {
        $this->next = null;
    }

    public function accept(string $kind, array $values): array
    {
        // Unique as numbers: "5" and "05" are one tag, and filter() counts them.
        $ids = array_unique(array_map(intval(...), array_filter($values, static fn(string $value): bool => ctype_digit($value) && strlen($value) < 10)));
        if ($ids === [] || !in_array($kind, [self::CATEGORY, self::TAG], true)) {
            return [];
        }
        $query = $this->db->createQuery()->select('id')->from($kind === self::TAG ? '#__tags' : '#__categories')
            ->where('published = 1')->whereIn('id', array_values($ids))->whereIn('access', self::levels());

        return array_map(strval(...), array_values(array_intersect($ids, array_map(Typed::int(...), Typed::rows($this->db->setQuery($query)->loadColumn())))));
    }

    /**
     * @param ArticlesModel $model or another plugin's stand-in for it
     * @param array<string, mixed> $args
     *
     * @return list<object>|null null: nothing to add to YOOtheme's own list
     */
    public function getItems(object $model, array $args): ?array
    {
        $list = $this->next;
        $this->next = null;
        $fields = ArticleOrder::fields($args);
        if ($list === null && $fields === []) {
            return null;
        }

        // Let YOOtheme build its complete query, then only add to a copy of it.
        $model->getItems(['limit' => 1, 'offset' => 0] + $args);
        $query = $this->lastQuery();
        if (!$query instanceof DatabaseQuery || !str_contains((string) $query, '#__content AS a')) {
            return null; // another plugin's model asked for something else last
        }
        $query = clone $query;
        ArticleOrder::apply($query, $fields);

        $limit = max(1, Typed::int($args['limit'] ?? 10));
        $start = max(0, Typed::int($args['offset'] ?? 0));
        if ($list === null) {
            $items = Typed::rows($this->db->setQuery($query->setLimit($limit, $start))->loadObjectList());
        } else {
            $base = clone $query;
            $this->filter($query, $list->chosen, $list->modes);
            if (($args['order'] ?? '') === 'rand') {
                $query->clear('order')->order("MD5(CONCAT(a.id, '-" . OrderFields::seed() . "'))");
            } else {
                $query->order('a.id DESC'); // equal articles must not change places between two pages
            }
            $count = (clone $query)->clear('select')->clear('order')->select('COUNT(*)')->setLimit(0, 0);
            $total = Typed::int($this->db->setQuery($count)->loadResult()) - $start;
            $items = Typed::rows($this->db->setQuery($query->setLimit($limit, $start + ($list->page - 1) * $limit))->loadObjectList());
            // Last: until here a fault leaves a list that our elements do not know.
            $list->loaded($total, $limit, fn(string $kind): array => $this->choices($kind, $list, clone $base));
        }

        $items = array_values(array_filter($items, is_object(...)));

        return empty($args['order_reverse']) ? $items : array_reverse($items);
    }

    /** The query that was run last. Joomla promises an object, but before the first query there is none. */
    private function lastQuery(): mixed
    {
        return $this->db->getQuery();
    }

    /**
     * Binds the ids and returns their names in the query, separated by commas.
     *
     * @param list<int> $ids
     */
    private static function bound(DatabaseQuery $query, array $ids): string
    {
        return implode(',', array_map(Typed::string(...), $query->bindArray($ids)));
    }

    /**
     * @param array<string, list<string>> $chosen
     * @param array<string, string> $modes
     */
    private function filter(DatabaseQuery $query, array $chosen, array $modes): void
    {
        $categories = array_map(intval(...), $chosen[self::CATEGORY] ?? []);
        if ($categories !== []) { // an article has one category, so it can only match any of the chosen ones
            $query->andWhere('a.catid IN (' . self::bound($query, $categories) . ')');
        }

        $tags = array_map(intval(...), $chosen[self::TAG] ?? []);
        if ($tags !== []) {
            // One subquery that stands on its own, also when all tags are required: one per tag, or a lookup per article, keeps
            // the database busy for minutes on a large site, because Joomla's tag map has no index by article alone.
            $tagged = $this->db->createQuery()->select('content_item_id')->from('#__contentitem_tag_map')
                ->where("type_alias = 'com_content.article'")->where('tag_id IN (' . self::bound($query, $tags) . ')');
            if (count($tags) > 1 && ($modes[self::TAG] ?? '') === ListState::ALL) {
                $tagged->group('content_item_id')->having('COUNT(DISTINCT tag_id) = ' . count($tags));
            }
            $query->andWhere("a.id IN ({$tagged})");
        }
    }

    /**
     * The categories or tags of the articles that the list could show, so that no choice leads to an empty list.
     *
     * @return array<int|string, string>
     */
    private function choices(string $kind, ListState $list, DatabaseQuery $query): array
    {
        $this->filter($query, $list->limitsFor($kind), $list->modes);
        $query->clear('select')->clear('order');
        if ($kind === self::TAG) {
            // The list's articles first, in a table of their own: joined directly, the tag map is read again for every article.
            $articles = (string) $query->select('DISTINCT a.id')->setLimit(0, 0);
            foreach (['select', 'from', 'join', 'where', 'group', 'having'] as $clause) {
                $query->clear($clause); // the bound values stay
            }
            $query->select('DISTINCT yoolabKind.id, yoolabKind.title')->from("({$articles}) AS yoolabItem")
                ->innerJoin("#__contentitem_tag_map AS yoolabMap ON yoolabMap.content_item_id = yoolabItem.id AND yoolabMap.type_alias = 'com_content.article'")
                ->innerJoin('#__tags AS yoolabKind ON yoolabKind.id = yoolabMap.tag_id')->order('yoolabKind.title');
        } elseif ($kind === self::CATEGORY) {
            $query->select('DISTINCT yoolabKind.id, yoolabKind.title, yoolabKind.lft')
                ->innerJoin('#__categories AS yoolabKind ON yoolabKind.id = a.catid')->order('yoolabKind.lft');
        } else {
            return [];
        }
        $visible = 'yoolabKind.published = 1 AND yoolabKind.access IN (' . self::bound($query, self::levels()) . ')';
        $kind === self::TAG ? $query->where($visible) : $query->andWhere($visible);

        return array_map(Typed::string(...), Typed::rows($this->db->setQuery($query->setLimit(self::MAX_CHOICES, 0))->loadAssocList('id', 'title')));
    }

    /** @return list<int> */
    private static function levels(): array
    {
        return array_values(array_unique(array_map(Typed::int(...), Factory::getApplication()->getIdentity()?->getAuthorisedViewLevels() ?? [1])));
    }
}
