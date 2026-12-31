<?php

declare(strict_types=1);

// The part of YOOtheme that the core talks to, written by hand after its public API. app() gives out what a test puts into
// $GLOBALS['yootheme_test'], by class name.

namespace YOOtheme {
    interface Translator
    {
        public function getLocale(): ?string;

        public function addResource(string $resource, ?string $locale = null): static;
    }

    final class Config
    {
        /** @param array<string, mixed> $values */
        public function __construct(private readonly array $values = []) {}

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->values[$key] ?? $default;
        }
    }

    final class Metadata
    {
        /** @var array<string, mixed> */
        public array $set = [];

        public function set(string $name, mixed $value): void
        {
            $this->set[$name] = $value;
        }
    }

    /** What the templates call $this: el() answers with a function that prints the element, values escaped once. */
    final class View
    {
        /** @param array<string, mixed> $own */
        public function el(string $name, array $own = []): \Closure
        {
            return static function (array $props, array $attrs, string $contents) use ($name, $own): string {
                $html = '';
                foreach ($own + $attrs as $key => $value) {
                    $html .= $value === null || $value === '' ? '' : " {$key}=\"" . htmlspecialchars((string) $value, ENT_COMPAT, 'UTF-8', false) . '"';
                }

                return "<{$name}{$html}>{$contents}</{$name}>";
            };
        }
    }

    function app(string $id): object
    {
        return $GLOBALS['yootheme_test'][$id] ?? throw new \LogicException("{$id} is not registered");
    }

    class Str
    {
        /** @param string|list<string> $string */
        public static function camelCase(string|array $string, bool $upper = false): string
        {
            $text = str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', implode(' ', (array) $string))));

            return $upper ? $text : lcfirst($text);
        }
    }
}

namespace YOOtheme\Builder\Wordpress\Source {
    /** A site with posts and a post type of its own. */
    final class Helper
    {
        /** @return array<string, object{name: string}> */
        public static function getPostTypes(): array
        {
            return ['post' => (object) ['name' => 'post'], 'event' => (object) ['name' => 'event']];
        }

        public static function getBase(object $type): string
        {
            return "{$type->name}s";
        }
    }
}
