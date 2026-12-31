<?php

declare(strict_types=1);

namespace DisplayConditions;

use YOOtheme\Config;
use YOOtheme\Translator;

/** The extra conditions in the element's Advanced tab, built from YOOtheme's own field types. */
final class EditorFields
{
    /** YOOtheme's operator and value fields (packages/builder-source/config/builder.php). */
    private const NATIVE_FIELDS = 'builder.source.fields._sourceCondition.fields._sourceConditionArgs.fields._grid.fields';

    private const FIELDSET = 'builder.source.fields._yoolabConditions';

    /** @param ?\Closure(string): string $translate for the names of the selects; without it they are English */
    public static function register(Config $config, ?\Closure $translate = null): void
    {
        $native = $config->get(self::NATIVE_FIELDS);
        if (!is_array($native) || !isset($native['condition'], $native['condition_value'])) {
            // YOOtheme changed its own condition: show nothing rather than guess. Saved conditions keep working.
            if ($config->get('app.isCustomizer')) {
                error_log('event=displayconditions.native_fields_missing level=WARN theme=' . self::version($config->get('theme.version')));
            }

            return;
        }

        $config->set(self::FIELDSET, self::fieldset($native, $translate));
    }

    /**
     * Once more, when the administrator's language is loaded: YOOtheme translates a label in the browser, the name of a
     * select it takes as it is.
     */
    public static function translate(Config $config, Translator $translator): void
    {
        if (is_array($config->get(self::FIELDSET))) {
            self::register($config, static fn(string $text): string => $translator->trans($text));
        }
    }

    /**
     * "Transform into another element" deletes every mapped field the new type does not know, so each type gets to
     * know ours. The entries are in no fieldset: the editor never shows them.
     *
     * @param array<string, mixed> $type
     *
     * @return array<string, mixed>
     */
    public static function keepOnTransform(array $type): array
    {
        return Guard::run('element types', static function () use ($type): array {
            if (is_array($type['fields'] ?? null) && isset($type['fields']['source'])) {
                $type['fields'] += array_fill_keys(Slots::EXTRA, ['type' => 'hidden']);
            }

            return $type;
        }, $type);
    }

    /**
     * @param array<mixed> $native
     * @param ?\Closure(string): string $translate
     *
     * @return array<string, mixed>
     */
    public static function fieldset(array $native, ?\Closure $translate = null): array
    {
        $translate ??= static fn(string $text): string => $text;
        $prop = static fn(string $slot): string => "yootheme.builder.helpers.Source.getProp(this.node, '{$slot}')";
        $operator = static fn(string $condition): array => [
            'type' => 'grid',
            'width' => '1-2',
            'fields' => array_map(static function (mixed $field) use ($condition, $translate): mixed {
                // "Show only if empty" exists on YOOtheme's own condition only.
                if (is_array($field) && is_string($field['enable'] ?? null)) {
                    $field['enable'] = trim(str_replace('!show_empty', '', $field['enable']), ' &');
                    if ($field['enable'] === '') {
                        unset($field['enable']);
                    }
                }
                // YOOtheme names a text field, not a select: a screen reader would say "combo box" and not which one.
                if (is_array($field) && ($field['type'] ?? '') === 'select' && is_string($field['label'] ?? null)) {
                    $field['attrs'] = ['aria-label' => $translate($condition) . ': ' . $translate($field['label'])] + (array) ($field['attrs'] ?? []);
                }

                return $field;
            }, $native),
        ];

        $fields = [];
        $previous = Slots::NATIVE;
        foreach (Slots::EXTRA as $i => $slot) {
            $label = 'Display Condition ' . ($i + 2);
            $show = $prop($previous) . '.name && !' . $prop(Slots::NATIVE) . '.filters.show_empty';
            $fields["{$slot}_field"] = [
                'label' => $label,
                'prop' => $slot,
                'type' => 'source-prop-select',
                'show' => $show,
            ];
            $fields["{$slot}_filters"] = [
                'type' => 'source-prop-filters',
                'prop' => $slot,
                'fields' => ['_grid' => $operator($label)] + ($i === 0 ? [Slots::MODE_FILTER => self::mode($translate)] : []),
                'show' => $show . ' && ' . $prop($slot) . '.name',
            ];
            $previous = $slot;
        }

        return [
            'type' => 'fields',
            'fields' => $fields,
            'show' => 'yootheme.builder.helpers.Source.getSourceField(this.builder.path(this.node))',
        ];
    }

    /**
     * @param \Closure(string): string $translate
     *
     * @return array<string, mixed>
     */
    private static function mode(\Closure $translate): array
    {
        $label = 'Combine Conditions';

        return [
            'label' => $label,
            'attrs' => ['aria-label' => $translate($label)],
            'description' => 'Applies to all display conditions of this element. They are checked after the items are loaded, so a list can show fewer items than its limit.',
            'type' => 'select',
            'default' => Slots::ALL,
            'options' => [
                'All conditions must match (AND)' => Slots::ALL,
                'Any condition can match (OR)' => Slots::ANY,
            ],
        ];
    }

    private static function version(mixed $version): string
    {
        return is_string($version) && preg_match('/^[0-9A-Za-z.-]{1,32}$/', $version) === 1 ? $version : 'unknown';
    }
}
