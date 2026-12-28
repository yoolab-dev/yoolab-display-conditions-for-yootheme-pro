<?php

declare(strict_types=1);

namespace DisplayConditions;

/**
 * YOOtheme evaluates the "condition" filter of every mapped field, but only `_condition` hides the element. This
 * lets YOOtheme evaluate the extra conditions too, then combines the results.
 */
final class ConditionTransform
{
    /**
     * Before the source is queried.
     *
     * @param \stdClass $node decoded from the layout's JSON
     * @param array<string, mixed> $params
     */
    public static function preload(object $node, array &$params): void
    {
        $props = $node->source->props ?? null;
        // Only while rendering: the editor loads layouts through the same transforms and must get them unchanged.
        if (($params['context'] ?? '') !== 'render' || !$props instanceof \stdClass) {
            return;
        }

        $node->props = (array) ($node->props ?? []);
        if (isset($node->props[Slots::MODE])) {
            return; // already prepared: a second run would take the moved condition for a removed one
        }

        $extra = self::active($props);
        foreach (array_diff(Slots::EXTRA, $extra) as $slot) {
            unset($props->$slot);
        }
        if ($extra === []) {
            return;
        }

        $any = ($props->{$extra[0]}->filters->{Slots::MODE_FILTER} ?? Slots::ALL) === Slots::ANY;
        foreach ($extra as $slot) {
            self::addDefaultOperator($props->$slot);
        }
        if ($any) { // or YOOtheme would drop the element before the other results are known
            $first = $props->{Slots::NATIVE};
            self::addDefaultOperator($first);
            unset($props->{Slots::NATIVE});
            $props->{Slots::FIRST} = $first;
        }

        $node->props[Slots::MODE] = $any ? Slots::ANY : Slots::ALL;
    }

    /**
     * After YOOtheme mapped the fields: each condition is now true or false in the element's props.
     *
     * @param \stdClass $node
     * @param array<string, mixed> $params
     *
     * @return false|null false removes the element
     */
    public static function prerender(object $node, array &$params): ?bool
    {
        $props = (array) ($node->props ?? []);
        $mode = $props[Slots::MODE] ?? null;
        if ($mode === null) {
            return null;
        }

        $results = [];
        foreach ([Slots::FIRST, ...Slots::EXTRA] as $slot) {
            if (array_key_exists($slot, $props)) {
                $results[] = $props[$slot] === true;
            }
            unset($props[$slot]);
        }
        unset($props[Slots::MODE]);
        $node->props = $props;
        if ($results === []) {
            return null; // no source left to check: YOOtheme shows the element as static content, and so do we
        }

        $show = $mode === Slots::ANY ? in_array(true, $results, true) : !in_array(false, $results, true);

        return $show ? null : false;
    }

    /**
     * A condition counts only while every one before it is set, because the editor hides the rest. "Show element
     * only if dynamic content is empty" is about the whole source, so nothing combines with it.
     *
     * @param \stdClass $props
     *
     * @return list<string>
     */
    private static function active(object $props): array
    {
        $native = $props->{Slots::NATIVE} ?? null;
        if (!isset($native->name) || !empty($native->filters->show_empty)) {
            return [];
        }

        $active = [];
        foreach (Slots::EXTRA as $slot) {
            if (!isset($props->$slot->name)) {
                break;
            }
            $active[] = $slot;
        }

        return $active;
    }

    /**
     * The editor does not save the default operator, "is not empty". Without one YOOtheme returns the field's text.
     *
     * @param \stdClass $prop
     */
    private static function addDefaultOperator(object $prop): void
    {
        $prop->filters = (object) ($prop->filters ?? []);
        $prop->filters->condition ??= '!!';
    }
}
