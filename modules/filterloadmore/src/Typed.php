<?php

declare(strict_types=1);

namespace FilterLoadMore;

/** Values from saved layouts and from the CMS, whose own code promises no type for them. */
final class Typed
{
    /** The number, or 0 for anything else. */
    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** The text, or an empty one for anything that has none. */
    public static function string(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    /**
     * The rows of a database answer. A failed query is a fault, not an empty list: Guard then leaves YOOtheme's own.
     *
     * @return array<mixed>
     */
    public static function rows(mixed $answer): array
    {
        return is_array($answer) ? $answer : throw new \UnexpectedValueException('the database returned no rows');
    }
}
