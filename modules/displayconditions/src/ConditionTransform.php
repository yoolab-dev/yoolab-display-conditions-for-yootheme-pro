<?php

declare(strict_types=1);

namespace DisplayConditions;

/**
 * YOOtheme evaluates the "condition" filter of every mapped field, but only `_condition` hides the element. This
 * lets YOOtheme evaluate the extra conditions too, then combines the results.
 *
 * A condition that cannot be evaluated never matches: the field is gone, reading it failed, or the saved condition is
 * damaged. So AND hides the element, and OR shows it only when another condition matches.
 */
final class ConditionTransform
{
    /** @var array<string, true> reasons already in the log: a list repeats the same one for each item */
    private static array $logged = [];

    /**
     * Before the source is queried.
     *
     * @param \stdClass $node decoded from the layout's JSON
     * @param array<mixed> $params
     */
    public static function preload(object $node, array $params): void
    {
        $props = Slots::at($node, 'source', 'props');
        // Only while rendering: the editor loads layouts through the same transforms and must get them unchanged.
        if (($params['context'] ?? '') !== 'render' || !$props instanceof \stdClass) {
            return;
        }

        $settings = (array) ($node->props ?? []);
        if (($settings[Slots::MODE] ?? null) instanceof Prepared) {
            return; // a second run would take the moved condition for a removed one
        }

        $conditions = self::active($props);
        foreach (array_diff(Slots::EXTRA, array_keys($conditions)) as $slot) {
            unset($props->$slot);
        }
        if ($conditions === []) {
            return;
        }

        $valid = [];
        foreach ($conditions as $slot => $condition) {
            $condition = self::valid($condition);
            if ($condition === null) {
                self::log("The saved condition {$slot} is damaged");
                Slots::close($node);

                return;
            }
            $valid[$slot] = $condition;
        }

        $any = Slots::at($valid[Slots::EXTRA[0]] ?? null, 'filters', Slots::MODE_FILTER) === Slots::ANY;
        if ($any) { // or YOOtheme would drop the element before the other results are known
            unset($props->{Slots::NATIVE});
            $props->{Slots::FIRST} = $valid[Slots::NATIVE];
        }

        $settings[Slots::MODE] = new Prepared($any ? Slots::ANY : Slots::ALL, $valid);
        $node->props = $settings;
    }

    /**
     * After YOOtheme mapped the fields: each condition is now true or false in the element's props.
     *
     * @param \stdClass $node
     * @param array<mixed> $params
     *
     * @return false|null false removes the element
     */
    public static function prerender(object $node, array $params): ?bool
    {
        if (!Slots::pending($node)) {
            return null;
        }

        $props = (array) ($node->props ?? []);
        $prepared = $props[Slots::MODE] ?? null;
        $results = array_intersect_key($props, array_flip([Slots::FIRST, ...Slots::EXTRA]));
        $node->props = array_diff_key($props, $results, [Slots::MODE => true]);

        if (!$prepared instanceof Prepared) {
            // The element came in after preload, through another plugin.
            self::log('An element was rendered without its conditions being prepared');

            return false;
        }
        if ($prepared->conditions === []) {
            return false;
        }
        if ($results === [] && !Slots::at($node, 'source', 'query', 'name') && Slots::at($node, 'source', 'data') === null) {
            return null; // no source left to check: YOOtheme shows the element as static content, and so do we
        }

        $matches = [];
        foreach ($prepared->conditions as $slot => $condition) {
            // Read only now: YOOtheme renames a field when the same query needs it twice.
            $field = Slots::at($condition, 'name');
            $problem = self::problem(is_string($field) ? $field : '', $params['data'] ?? null);
            if ($problem !== null) {
                self::log($problem);
            }
            $result = match (true) {
                $slot !== Slots::NATIVE => $results[$slot] ?? null,
                $prepared->mode === Slots::ANY => $results[Slots::FIRST] ?? null,
                default => true, // YOOtheme has already removed the element if not
            };
            $matches[] = $problem === null && $result === true;
        }

        $show = $prepared->mode === Slots::ANY ? in_array(true, $matches, true) : !in_array(false, $matches, true);

        return $show ? null : false;
    }

    /**
     * YOOtheme's condition and the extra ones that count, or none. A condition counts only while every one before it is
     * set, because the editor hides the rest. "Show element only if dynamic content is empty" is about the whole source,
     * so nothing combines with it.
     *
     * @return array<string, mixed>
     */
    private static function active(\stdClass $props): array
    {
        $saved = get_object_vars($props);
        $native = $saved[Slots::NATIVE] ?? null;
        if (!self::isSet($native) || Slots::at($native, 'filters', 'show_empty')) {
            return [];
        }

        $active = [Slots::NATIVE => $native];
        foreach (Slots::EXTRA as $slot) {
            if (!self::isSet($saved[$slot] ?? null)) {
                break;
            }
            $active[$slot] = $saved[$slot];
        }

        return count($active) > 1 ? $active : [];
    }

    /** Anything that is not a condition without a field, which is how "None" may be saved. */
    private static function isSet(mixed $condition): bool
    {
        return $condition instanceof \stdClass ? ($condition->name ?? '') !== '' : !empty($condition);
    }

    /**
     * The condition in the shape YOOtheme expects, or null: YOOtheme takes the whole page down on some other types.
     * Adds the default operator, "is not empty": without one YOOtheme returns the field's text.
     */
    private static function valid(mixed $condition): ?\stdClass
    {
        if (!$condition instanceof \stdClass || !is_string($condition->name ?? null)) {
            return null;
        }
        $filters = $condition->filters ?? [];
        if (!is_array($filters) && !$filters instanceof \stdClass) {
            return null;
        }
        $filters = (array) $filters;
        $filters['condition'] ??= '!!';
        if (!is_string($filters['condition']) || !is_scalar($filters['condition_value'] ?? '')) {
            return null;
        }
        $condition->filters = (object) $filters;

        return $condition;
    }

    /**
     * Why the field's value cannot be known, or null. An empty value is known: an image that is not set, for example.
     *
     * @param mixed $data the item YOOtheme mapped
     */
    private static function problem(string $field, mixed $data): ?string
    {
        if (!is_array($data)) {
            return null;
        }

        $value = $data;
        foreach (array_key_exists($field, $data) ? [$field] : explode('.', $field) as $part) {
            if (!is_array($value)) {
                break;
            }
            if (!array_key_exists($part, $value)) {
                return "The dynamic content has no field \"{$field}\"";
            }
            $value = $value[$part];
        }

        return $value === null && SourceErrors::has($field) ? "Reading the field \"{$field}\" failed" : null;
    }

    private static function log(string $reason): void
    {
        if (!isset(self::$logged[$reason])) {
            self::$logged[$reason] = true;
            Guard::log('condition', new \UnexpectedValueException($reason . '. The condition counts as not met.'));
        }
    }
}
