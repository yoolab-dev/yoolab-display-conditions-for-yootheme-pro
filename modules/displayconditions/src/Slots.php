<?php

declare(strict_types=1);

namespace DisplayConditions;

/**
 * Names used in saved layouts (`source.props`), next to YOOtheme's own `_condition`. They must never change after
 * a release: existing pages would lose their conditions. The leading underscore is YOOtheme's mark for a mapped
 * field that is not an element setting.
 */
final class Slots
{
    /** YOOtheme's own condition, always the first one. */
    public const NATIVE = '_condition';

    /** Extra conditions, in the order the editor shows them. */
    public const EXTRA = ['_yoolab_condition_2', '_yoolab_condition_3', '_yoolab_condition_4'];

    /** Filter of the first extra condition that holds "all" (default) or "any". */
    public const MODE_FILTER = 'yoolab_mode';

    public const ALL = 'all';

    public const ANY = 'any';

    /** Render time only, never saved: YOOtheme's condition while "any" is active. */
    public const FIRST = '_yoolab_condition_1';

    /** Render time only, never saved. */
    public const MODE = '_yoolab_condition_mode';

    /**
     * Does this element have extra conditions? Asked outside of any guard: keep it trivial.
     *
     * @param \stdClass $node
     */
    public static function used(object $node): bool
    {
        return array_any(self::EXTRA, static fn(string $slot): bool => self::at($node, 'source', 'props', $slot) !== null);
    }

    /**
     * Does prerender() have to decide about this element? Outside of any guard too.
     *
     * @param \stdClass $node
     */
    public static function pending(object $node): bool
    {
        $props = (array) ($node->props ?? []);

        return isset($props[self::MODE]) || array_any(self::EXTRA, static fn(string $slot): bool => isset($props[$slot]));
    }

    /**
     * The element stays hidden, and nothing of its conditions reaches YOOtheme.
     *
     * @param \stdClass $node
     */
    public static function close(object $node): void
    {
        $node->props = [self::MODE => new Prepared(self::ALL, [])] + (array) ($node->props ?? []);
        if (($node->source ?? null) instanceof \stdClass) {
            $node->source->props = new \stdClass();
        }
    }

    /** A value inside of decoded JSON, whose shape is never certain; null when there is none. */
    public static function at(mixed $value, string ...$path): mixed
    {
        foreach ($path as $key) {
            $value = $value instanceof \stdClass ? $value->$key ?? null : null;
        }

        return $value;
    }
}
