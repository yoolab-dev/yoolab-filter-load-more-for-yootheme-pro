<?php

declare(strict_types=1);

// Joomla as the tests need it, written by hand after its public API: what the installer script (build/joomla/script.php)
// names, the visitor's access levels, and a database that keeps the queries it gets and answers what a test tells it to.

namespace Joomla\CMS\Installer {
    defined('_JEXEC') || define('_JEXEC', 1);
    defined('JVERSION') || define('JVERSION', '4.4.14'); // a site the script refuses

    class InstallerAdapter {}

    interface InstallerScriptInterface
    {
        public function install(InstallerAdapter $adapter): bool;

        public function update(InstallerAdapter $adapter): bool;

        public function uninstall(InstallerAdapter $adapter): bool;

        public function preflight(string $type, InstallerAdapter $adapter): bool;

        public function postflight(string $type, InstallerAdapter $adapter): bool;
    }
}

namespace Joomla\DI {
    interface ServiceProviderInterface
    {
        public function register(Container $container): void;
    }

    /** Keeps what the script registers, so a test can call it. */
    class Container
    {
        /** @var array<string, mixed> */
        public array $services = [];

        public function set(string $key, mixed $value): static
        {
            $this->services[$key] = $value;

            return $this;
        }
    }
}

namespace Joomla\CMS {
    /** The application: it collects the installer's messages and knows who the visitor is. */
    class Factory
    {
        /** @var list<array{string, string}> */
        public static array $messages = [];

        /** @var list<array{string, string}> the language files the script asked for, and where */
        public static array $loaded = [];

        /** @var list<int|string>|null the visitor's access levels; null: Joomla does not know the visitor yet */
        public static ?array $levels = null;

        public static function getApplication(): object
        {
            return new class {
                public function enqueueMessage(string $message, string $type = 'message'): void
                {
                    Factory::$messages[] = [$message, $type];
                }

                public function getLanguage(): object
                {
                    return new class {
                        public function load(string $extension, string $base): bool
                        {
                            Factory::$loaded[] = [$extension, $base];

                            return true;
                        }
                    };
                }

                public function getIdentity(): ?object
                {
                    return Factory::$levels === null ? null : new class (Factory::$levels) {
                        /** @param list<int|string> $levels */
                        public function __construct(private readonly array $levels) {}

                        /** @return list<int|string> */
                        public function getAuthorisedViewLevels(): array
                        {
                            return $this->levels;
                        }
                    };
                }
            };
        }
    }
}

namespace Joomla\CMS\Language {
    /** Reads the package's own texts, as Joomla has by the time it runs the installer script. */
    class Text
    {
        public static string $language = 'en-GB';

        public static function _(string $key): string
        {
            return (string) parse_ini_file(dirname(__DIR__, 2) . '/build/joomla/language/' . self::$language . '/plg_system_filterloadmore.sys.ini', false, INI_SCANNER_RAW)[$key];
        }

        public static function sprintf(string $key, string ...$values): string
        {
            return vsprintf(self::_($key), $values);
        }
    }
}

namespace Joomla\Database {
    final class ParameterType
    {
        public const INTEGER = 'int';
    }

    /** Builds the text as Joomla does; a bound value stands in it as {value}. */
    class DatabaseQuery
    {
        /** @var array<string, list<string>> */
        private array $parts = ['select' => [], 'from' => [], 'join' => [], 'where' => [], 'group' => [], 'having' => [], 'order' => []];

        private string $limit = '';

        public function __toString(): string
        {
            $text = '';
            foreach (['select' => ['SELECT ', ','], 'from' => ['FROM ', ','], 'join' => ['', ' '], 'where' => ['WHERE ', ' AND '], 'group' => ['GROUP BY ', ','], 'having' => ['HAVING ', ' AND '], 'order' => ['ORDER BY ', ',']] as $part => [$name, $glue]) {
                $text .= $this->parts[$part] === [] ? '' : " {$name}" . implode($glue, $this->parts[$part]);
            }

            return ltrim($text) . $this->limit;
        }

        public function select(string $columns): static
        {
            return $this->add('select', $columns);
        }

        public function from(string $table): static
        {
            return $this->add('from', $table);
        }

        public function innerJoin(string $table, ?string $condition = null): static
        {
            return $this->add('join', "INNER JOIN {$table}" . ($condition === null ? '' : " ON {$condition}"));
        }

        public function leftJoin(string $table, ?string $condition = null): static
        {
            return $this->add('join', "LEFT JOIN {$table}" . ($condition === null ? '' : " ON {$condition}"));
        }

        public function where(string $conditions): static
        {
            return $this->add('where', $conditions);
        }

        /** What was there goes into brackets first, so an OR in it cannot let anything past the new condition. */
        public function andWhere(string $conditions): static
        {
            $this->parts['where'] = ['(' . implode(' AND ', $this->parts['where']) . ')', "({$conditions})"];

            return $this;
        }

        /** @param list<int> $values */
        public function whereIn(string $name, array $values): static
        {
            return $this->where("{$name} IN (" . implode(',', $this->bindArray($values)) . ')');
        }

        public function group(string $columns): static
        {
            return $this->add('group', $columns);
        }

        public function having(string $conditions): static
        {
            return $this->add('having', $conditions);
        }

        public function order(string $columns): static
        {
            return $this->add('order', $columns);
        }

        public function clear(string $clause): static
        {
            $this->parts[$clause] = [];

            return $this;
        }

        public function setLimit(int $limit = 0, int $offset = 0): static
        {
            $this->limit = $limit === 0 ? '' : " LIMIT {$limit} OFFSET {$offset}";

            return $this;
        }

        public function quoteName(string $name): string
        {
            return '`' . str_replace('.', '`.`', $name) . '`';
        }

        public function bind(string $key, int &$value, string $type): static
        {
            $this->parts['join'] = str_replace($key, "{{$value}}", $this->parts['join']);

            return $this;
        }

        /**
         * @param list<int> $values
         * @return list<string>
         */
        public function bindArray(array $values): array
        {
            return array_map(static fn(int $value): string => "{{$value}}", $values);
        }

        private function add(string $part, string $text): static
        {
            $this->parts[$part][] = $text;

            return $this;
        }
    }

    class DatabaseDriver
    {
        /** @var list<string> every query that was run */
        public array $run = [];

        private mixed $query = null;

        /** @param \Closure(string): mixed $answer */
        public function __construct(private readonly \Closure $answer) {}

        public function createQuery(): DatabaseQuery
        {
            return new DatabaseQuery();
        }

        public function getQuery(): mixed
        {
            return $this->query;
        }

        public function setQuery(mixed $query): static
        {
            $this->query = $query;

            return $this;
        }

        public function loadResult(): mixed
        {
            return $this->answer();
        }

        public function loadColumn(): mixed
        {
            return $this->answer();
        }

        public function loadObjectList(): mixed
        {
            return $this->answer();
        }

        public function loadAssocList(string $key, string $column): mixed
        {
            return $this->answer();
        }

        private function answer(): mixed
        {
            $this->run[] = (string) $this->query;

            return ($this->answer)((string) $this->query);
        }
    }
}
